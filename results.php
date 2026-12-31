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
 * Shows the grading results, and downloads them, with the level, points and remark for each criterion.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core_reportbuilder\system_report_factory;
use gradingform_matrix\form\results_columns_form;
use gradingform_matrix\local\results_columns;
use gradingform_matrix\local\results_download;
use gradingform_matrix\reportbuilder\local\systemreports\results;

require_once(__DIR__ . '/../../../../config.php');
require_once(__DIR__ . '/lib.php');
require_once($CFG->dirroot . '/grade/grading/lib.php');

$areaid = required_param('areaid', PARAM_INT);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);
// Whether to list students without a grade too.
$ungraded = optional_param('ungraded', null, PARAM_BOOL);

$manager = get_grading_manager($areaid);

[$context, $course, $cm] = get_context_info_array($manager->get_context()->id);

require_login($course, true, $cm);
require_capability('moodle/grade:viewall', $context);

$controller = $manager->get_controller('matrix');
if (!$controller->is_form_defined()) {
    throw new moodle_exception('exportnothing', 'gradingform_matrix');
}

$url = new moodle_url('/grade/grading/form/matrix/results.php', ['areaid' => $areaid]);
$PAGE->set_url($url);

$resolver = $controller->item_resolver();
// In a large course, ungraded students are only listed when asked for.
$large = $ungraded === null && $resolver->count_participants() > results::UNGRADED_LIMIT;
$ungraded = (int)($resolver->has_participants() && ($ungraded ?? !$large));
$parameters = ['ungraded' => $ungraded] + ($dataformat === '' ? [] : ['forfile' => 1]);
$report = system_report_factory::create(results::class, $context, 'gradingform_matrix', '', $areaid, $parameters);

if ($dataformat !== '') {
    $filename = clean_filename($controller->get_download_name() . ' ' . get_string('results', 'gradingform_matrix'));
    (new results_download($report, $dataformat))->send($filename);
    die();
}

$columnsform = new results_columns_form($url->out(false), ['kinds' => $report->column_kinds()]);
$columnsform->set_data(['areaid' => $areaid, 'ungraded' => $ungraded]);
$shown = $columnsform->get_shown();
if ($shown !== null) {
    results_columns::save($report->column_kinds(), $shown);
    redirect(new moodle_url($url, ['ungraded' => $ungraded]));
}

$PAGE->set_title(get_string('results', 'gradingform_matrix'));
$PAGE->set_heading($course->fullname);
if ($manager->get_active_method() !== 'matrix') {
    // Otherwise the activity's menu has a link to this page, and core adds that to the breadcrumb.
    $PAGE->navbar->add(get_string('results', 'gradingform_matrix'));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('results', 'gradingform_matrix'));
echo html_writer::tag('p', get_string('resultsintro', 'gradingform_matrix'));
if (!$resolver->is_supported()) {
    echo $OUTPUT->notification(get_string('resultsunsupported', 'gradingform_matrix'), 'info');
}
if ($large) {
    echo $OUTPUT->notification(get_string('resultsungradedlarge', 'gradingform_matrix', results::UNGRADED_LIMIT), 'info');
}
echo html_writer::start_div('d-flex flex-wrap align-items-center gap-2 mb-2');
if ($resolver->has_participants()) {
    echo $OUTPUT->single_button(
        new moodle_url($url, ['ungraded' => 1 - $ungraded]),
        get_string($ungraded ? 'resultsungradedhide' : 'resultsungradedshow', 'gradingform_matrix'),
        'get'
    );
}
echo html_writer::tag('button', get_string('resultscolumns', 'gradingform_matrix'), [
    'type' => 'button',
    'class' => 'btn btn-secondary',
    'data-bs-toggle' => 'collapse',
    'data-bs-target' => '#gradingform_matrix-columns',
    'aria-controls' => 'gradingform_matrix-columns',
    'aria-expanded' => 'false',
]);
echo $OUTPUT->download_dataformat_selector(
    get_string('downloadas', 'table'),
    $url,
    'dataformat',
    ['areaid' => $areaid, 'ungraded' => $ungraded]
);
echo html_writer::end_div();
echo html_writer::div($columnsform->render(), 'collapse', ['id' => 'gradingform_matrix-columns']);
echo $report->output();
echo $OUTPUT->single_button($manager->get_management_url(), get_string('back'), 'get');
echo $OUTPUT->footer();
