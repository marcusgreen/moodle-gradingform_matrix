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
 * Prepares the screenshots of the user guide: two temporary assignments, and their grading area ids in out/screenshots.json.
 *
 * The first has no grading form yet. The second has a copy of the demo matrix, with frequently used comments, that has
 * not been used for grading. The demo assignments and their grades are left alone.
 *
 *   php public/grade/grading/form/matrix/tools/demo/setup-screenshots.php [--course=MATRIXDEMO] [--delete]
 *
 * With --delete, only deletes the temporary assignments of an earlier run.
 *
 * @package    gradingform_matrix
 * @copyright  2027 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

/** Marks the temporary assignments, in the course module's ID number. Only these are ever deleted. */
const IDNUMBERS = ['matrix-screenshots-new', 'matrix-screenshots-form'];

/** Name suffix of the assignment graded with a core rubric. */
const RUBRIC_SUFFIX = ' (core Rubric)';

[$options] = cli_get_params(['course' => 'MATRIXDEMO', 'delete' => false]);

$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
\core\session\manager::set_user(get_admin());

$source = null;
foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
    if (in_array($cm->idnumber, IDNUMBERS, true)) {
        // The name can't be read once the module is gone.
        $name = $cm->name;
        course_delete_module($cm->id);
        cli_writeln("Deleted '{$name}' ({$cm->idnumber})");
    } else if (!$source && !str_ends_with($cm->name, RUBRIC_SUFFIX)) {
        $source = $cm;
    }
}
if ($options['delete']) {
    exit(0);
}
if (!$source) {
    cli_error('The course has no matrix assignment: record record-demo.js first.');
}
$sourcemanager = get_grading_manager($source->context, 'mod_assign', 'submissions');
$controller = $sourcemanager->get_active_controller();
if (!$controller || !$controller->is_form_available() || !isset($controller->get_definition()->matrix_criteria)) {
    cli_error('The assignment has no ready matrix.');
}
$instance = $DB->get_record('assign', ['id' => $source->instance], '*', MUST_EXIST);

$result = [
    'sourcearea' => $DB->get_field('grading_areas', 'id', ['contextid' => $source->context->id], MUST_EXIST),
    'sourcecmid' => $source->id,
    'student' => $DB->get_field('user', 'id', ['username' => 'matrixdemo_s1'], MUST_EXIST),
];
foreach (IDNUMBERS as $idnumber) {
    $moduleinfo = create_module((object) [
        'modulename' => 'assign',
        'course' => $course->id,
        'section' => $source->sectionnum,
        'visible' => 1,
        'cmidnumber' => $idnumber,
        'name' => $instance->name,
        'introeditor' => ['text' => $instance->intro, 'format' => $instance->introformat, 'itemid' => 0],
        'alwaysshowdescription' => 1,
        'allowsubmissionsfromdate' => 0,
        'duedate' => 0,
        'cutoffdate' => 0,
        'gradingduedate' => 0,
        'grade' => $instance->grade,
        'submissiondrafts' => 0,
        'requiresubmissionstatement' => 0,
        'sendnotifications' => 0,
        'sendlatenotifications' => 0,
        'sendstudentnotifications' => 0,
        'teamsubmission' => 0,
        'requireallteammemberssubmit' => 0,
        'blindmarking' => 0,
        'markingworkflow' => 0,
        'markingallocation' => 0,
        'assignsubmission_onlinetext_enabled' => 1,
    ]);
    $context = context_module::instance($moduleinfo->coursemodule);
    $manager = get_grading_manager($context, 'mod_assign', 'submissions');
    $manager->set_active_method('matrix');
    $key = $idnumber === 'matrix-screenshots-new' ? 'new' : 'form';
    $result[$key . 'area'] = $manager->get_controller('matrix')->get_areaid();
    $result[$key . 'cmid'] = $moduleinfo->coursemodule;
}

// The copy of the form, through the same import that teachers use.
$definition = $controller->get_definition();
$export = [
    'formatversion' => 1,
    'method' => 'matrix',
    'name' => $definition->name,
    'description' => $definition->description,
    'descriptionformat' => (int) $definition->descriptionformat,
    'options' => $controller->get_options(),
    'criteria' => array_map(fn($criterion) => [
        'description' => $criterion['description'],
        'levels' => array_map(
            fn($level) => ['score' => (float) $level['score'], 'definition' => $level['definition']],
            array_values($criterion['levels'])
        ),
    ], array_values($definition->matrix_criteria)),
    'comments' => [
        'Name your **source** and its date.',
        'Good use of evidence. Now explain *how* it supports your position.',
        'Start each paragraph with its main point.',
    ],
];
$file = make_request_directory() . '/form.json';
file_put_contents($file, json_encode($export));
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../cli/import.php') .
    ' --cmid=' . $result['formcmid'] . ' --file=' . escapeshellarg($file) . ' --activate --ready', $status);
if ($status !== 0) {
    cli_error('The copy of the form could not be imported.');
}

check_dir_exists(__DIR__ . '/out');
file_put_contents(__DIR__ . '/out/screenshots.json', json_encode($result));
cli_writeln('Ready: ' . json_encode($result));
