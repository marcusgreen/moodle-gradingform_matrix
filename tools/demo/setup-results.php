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
 * Prepares the grades for the screenshots: the three demo students graded with the matrix, with remarks.
 *
 * Uses the matrix assignment and the students that setup-grading.php made. Replaces any grades
 * they have in it with the grades below, given by the demo teacher.
 *
 *   php public/grade/grading/form/matrix/tools/demo/setup-results.php [--course=MATRIXDEMO] [--teacher=matrixdemo]
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');

/** Name suffix of the assignment graded with a core rubric, which is left alone. */
const RUBRIC_SUFFIX = ' (core Rubric)';

/** For each student: the points chosen for each criterion, in order, and remarks by criterion number. */
const GRADES = [
    'matrixdemo_s1' => [[4, 4, 4, 2], [3 => 'Mostly formal, but a few phrases are informal, such as "Critics say".']],
    'matrixdemo_s2' => [[2, 0, 2, 2], [1 => 'Name your sources: "I read online" is not evidence.',
        0 => 'Your conclusion doubts the target. Take one side.']],
    'matrixdemo_s3' => [[4, 4, 2, 4], [2 => 'Give the last paragraph the same weight as the others.']],
];

[$options] = cli_get_params(['course' => 'MATRIXDEMO', 'teacher' => 'matrixdemo']);

$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
$teacher = $DB->get_record('user', ['username' => $options['teacher'], 'mnethostid' => $CFG->mnet_localhost_id], '*', MUST_EXIST);
\core\session\manager::set_user($teacher);

$assign = null;
foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
    if (!str_ends_with($cm->name, RUBRIC_SUFFIX)) {
        $assign = new assign(context_module::instance($cm->id), $cm, $course);
        break;
    }
}
if (!$assign) {
    cli_error('The course has no matrix assignment: record record-demo.js first.');
}
$controller = get_grading_manager($assign->get_context(), 'mod_assign', 'submissions')->get_active_controller();
if (!$controller || !$controller->is_form_available() || !isset($controller->get_definition()->matrix_criteria)) {
    cli_error('The assignment has no ready matrix.');
}
$instance = $assign->get_instance();
$controller->set_grade_range(make_grades_menu($instance->grade), $instance->grade > 0);
$criteria = array_values($controller->get_definition()->matrix_criteria);

foreach (GRADES as $username => [$points, $remarks]) {
    $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
    if (!$user) {
        cli_error("The student $username is missing: run setup-grading.php first.");
    }

    // Start from no grade, so the download shows one current grade per student.
    if ($old = $DB->get_record('assign_grades', ['assignment' => $instance->id, 'userid' => $user->id])) {
        $instanceids = $DB->get_fieldset_select('grading_instances', 'id', 'itemid = ?', [$old->id]);
        if ($instanceids) {
            $DB->delete_records_list('gradingform_matrix_fillings', 'instanceid', $instanceids);
            $DB->delete_records_list('grading_instances', 'id', $instanceids);
        }
        $DB->delete_records('assign_grades', ['id' => $old->id]);
    }

    $fillings = [];
    foreach ($criteria as $i => $criterion) {
        $levelid = null;
        foreach ($criterion['levels'] as $level) {
            if ((float)$level['score'] == $points[$i]) {
                $levelid = $level['id'];
            }
        }
        if ($levelid === null) {
            cli_error("Criterion '{$criterion['description']}' has no level worth {$points[$i]} points.");
        }
        $fillings[$criterion['id']] = ['levelid' => $levelid, 'remark' => $remarks[$i] ?? '', 'remarkformat' => FORMAT_MARKDOWN];
    }

    $grade = $assign->get_user_grade($user->id, true);
    $gradinginstance = $controller->get_or_create_instance(0, $teacher->id, $grade->id);
    $grade->grade = $gradinginstance->submit_and_get_grade(['criteria' => $fillings], $grade->id);
    $grade->grader = $teacher->id;
    $assign->update_grade($grade);
    cli_writeln("Graded {$user->firstname} {$user->lastname}: {$grade->grade}");
}
