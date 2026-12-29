<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Imports a grading form from a JSON export or a spreadsheet into a grading area, as import.php does.
 *
 * The import replaces the criteria and levels and is saved as a draft, unless --ready is given. A form that
 * the editor would not make ready is refused with --ready, and nothing is saved.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use gradingform_matrix\local\framework\spreadsheet_reader;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

$usage = <<<USAGE
Imports a grading form from a JSON export (.json) or a spreadsheet (.csv, .xlsx, .ods) into a
grading area. The import replaces the area's matrix criteria and levels, and is saved as a draft.

Usage:
    php grade/grading/form/matrix/cli/import.php --file=PATH (--areaid=ID | --cmid=ID [--area=NAME]) [options]

Options:
    --file=PATH     The file to import. Its extension says how it is read.
    --areaid=ID     The grading area to import into.
    --cmid=ID       The activity to import into, instead of --areaid.
    --area=NAME     The activity's grading area, when it has more than one (for example
                    "submissions" for an assignment). Without it, the only area is used.
    --activate      Make Matrix the area's grading method, if it is not already.
    --ready         Mark the imported form as ready for grading instead of a draft. Refused, without
                    saving anything, if the form has errors that the editor would not accept.
    --user=USERNAME Record this user as the form's author. Defaults to the main administrator.
    --dry-run       Read and check the file, and say what would be imported, without saving.
    -h, --help      Print this help.

Example:
    php grade/grading/form/matrix/cli/import.php --cmid=267 --file=/tmp/essay.xlsx --activate --ready

USAGE;

[$options, $unrecognised] = cli_get_params([
    'file' => '',
    'areaid' => 0,
    'cmid' => 0,
    'area' => '',
    'activate' => false,
    'ready' => false,
    'user' => '',
    'dry-run' => false,
    'help' => false,
], ['h' => 'help']);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'admin', implode("\n  ", $unrecognised)) . "\n\n" . $usage);
}
if ($options['help']) {
    echo $usage;
    exit(0);
}
if ($options['file'] === '' || (!$options['areaid'] && !$options['cmid']) || ($options['areaid'] && $options['cmid'])) {
    cli_error("Give --file, and either --areaid or --cmid.\n\n" . $usage);
}

$path = $options['file'];
// Moodle's setup changes to the script's directory, so resolve a relative path against the shell's.
if (!str_starts_with($path, '/') && !empty($_SERVER['PWD'])) {
    $path = $_SERVER['PWD'] . '/' . $path;
}
if (!is_readable($path) || !is_file($path)) {
    cli_error("Can't read the file {$path}.");
}

if ($options['user'] !== '') {
    $user = $DB->get_record('user', ['username' => $options['user'], 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0]);
    if (!$user) {
        cli_error("There is no user {$options['user']}.");
    }
} else {
    $user = get_admin();
}
\core\session\manager::set_user($user);

// Find the grading area.
if ($options['areaid']) {
    $area = $DB->get_record('grading_areas', ['id' => $options['areaid']]);
    if (!$area) {
        cli_error("There is no grading area {$options['areaid']}.");
    }
    $manager = get_grading_manager($area->id);
} else {
    $cm = get_coursemodule_from_id('', $options['cmid']);
    if (!$cm) {
        cli_error("There is no activity {$options['cmid']}.");
    }
    $manager = get_grading_manager(context_module::instance($cm->id), 'mod_' . $cm->modname);
    $areas = $manager->get_available_areas();
    if (!$areas) {
        cli_error("The {$cm->modname} activity {$cm->id} has no advanced grading areas.");
    }
    if ($options['area'] === '') {
        if (count($areas) > 1) {
            cli_error("The activity has several grading areas; choose one with --area: " . implode(', ', array_keys($areas)) . '.');
        }
        $options['area'] = array_key_first($areas);
    } else if (!array_key_exists($options['area'], $areas)) {
        cli_error("The activity has no grading area {$options['area']}; it has: " . implode(', ', array_keys($areas)) . '.');
    }
    $manager->set_area($options['area']);
}

/** @var gradingform_matrix_controller $controller */
$controller = $manager->get_controller('matrix');
if (!$controller->can_import()) {
    cli_error(get_string('importerrorused', 'gradingform_matrix'));
}

// Read the file, as import.php does.
$filename = basename($path);
try {
    $importer = $controller->definition_importer();
    if (spreadsheet_reader::supports($filename)) {
        $imported = $importer->from_rows($controller->spreadsheet_reader()->read($path, $filename));
    } else if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'json') {
        $imported = $importer->from_json((string)file_get_contents($path));
    } else {
        throw new moodle_exception('importerrortype', 'gradingform_matrix');
    }
} catch (moodle_exception $e) {
    cli_error($e->getMessage());
}

$levels = array_sum(array_map(fn($criterion) => count($criterion['levels']), $imported['criteria']));
$active = $manager->get_active_method();
mtrace("Area {$controller->get_areaid()} ({$manager->get_component()}/{$manager->get_area()}), "
    . "grading method " . ($active ?: 'simple direct grading') . '.');
mtrace(count($imported['criteria']) . " criteria, {$levels} levels"
    . ($imported['name'] !== null ? ", name \"{$imported['name']}\"" : '') . '.');
if ($controller->is_form_defined()) {
    mtrace("This replaces the area's current matrix.");
}
if ($active !== 'matrix' && !$options['activate']) {
    mtrace('Matrix is not the grading method for this area: the form is saved but not used. Add --activate to use it.');
}

if ($options['ready'] && ($errors = $controller->import_ready_errors($imported))) {
    cli_error(get_string('importerrornotready', 'gradingform_matrix', implode('; ', $errors)));
}

if ($options['dry-run']) {
    mtrace('Dry run: nothing was saved.');
    exit(0);
}

try {
    $controller->import_definition($imported, pathinfo($filename, PATHINFO_FILENAME), $user->id, (bool)$options['ready']);
} catch (moodle_exception $e) {
    cli_error($e->getMessage());
}
if ($options['activate'] && $active !== 'matrix') {
    $manager->set_active_method('matrix');
    mtrace('Matrix is now the grading method for this area.');
}
$definition = $controller->get_definition(true);
if ($options['ready']) {
    mtrace("Imported and ready for grading (definition {$definition->id}).");
} else {
    mtrace("Imported as a draft (definition {$definition->id}). Check it, then save it to make it ready.");
}
mtrace((new moodle_url('/grade/grading/form/matrix/edit.php', ['areaid' => $controller->get_areaid()]))->out(false));
