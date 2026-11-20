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
 * Prepares the grading demo video: students with document submissions, none of them graded.
 *
 * Uses the assignment that record-demo.js made, with its ready matrix. Enrols three demo students and
 * submits each one's essay as a PDF, so the grader shows the document in its main panel, with the PDF
 * annotator, and the grading form in the side panel. Removes any grades from an earlier recording.
 *
 * For comparison it also makes a second assignment that grades the same essays with a core rubric,
 * with the same criteria and levels as the matrix.
 *
 *   php public/grade/grading/form/matrix/tools/demo/setup-grading.php [--course=MATRIXDEMO]
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/pdflib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/assign/locallib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->dirroot . '/grade/grading/form/rubric/lib.php');

/** Name suffix of the assignment graded with a core rubric. */
const RUBRIC_SUFFIX = ' (core Rubric)';

[$options] = cli_get_params(['course' => 'MATRIXDEMO']);

$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);
$admin = get_admin();
\core\session\manager::set_user($admin);

$matrixassign = null;
$rubricassign = null;
foreach (get_fast_modinfo($course)->get_instances_of('assign') as $cm) {
    $assign = new assign(context_module::instance($cm->id), $cm, $course);
    if (str_ends_with($cm->name, RUBRIC_SUFFIX)) {
        $rubricassign = $assign;
    } else if (!$matrixassign) {
        $matrixassign = $assign;
    }
}
if (!$matrixassign) {
    cli_error('The course has no assignment: record record-demo.js first.');
}
$matrix = get_grading_manager($matrixassign->get_context(), 'mod_assign', 'submissions')->get_active_controller();
if (!$matrix || !$matrix->is_form_available() || !isset($matrix->get_definition()->matrix_criteria)) {
    cli_error('The assignment has no ready matrix.');
}
$instance = $matrixassign->get_instance();

if (!$rubricassign) {
    $rubricassign = create_rubric_assignment($course, $instance, $matrix->get_definition());
    cli_writeln("Created the assignment '{$rubricassign->get_instance()->name}'");
}

foreach ([$matrixassign, $rubricassign] as $assign) {
    $assign->get_submission_plugin_by_type('file')->enable();
    $assign->get_submission_plugin_by_type('onlinetext')->disable();
    $assign->get_feedback_plugin_by_type('editpdf')->enable();
    remove_grades($assign);
}

$essays = [
    ['Alex', 'Rivera', <<<'EOT'
<p>Our country should commit to running on 100% renewable energy by 2040. The technology is ready,
it is now the cheapest way to make electricity, and every year of delay makes climate damage more expensive.</p>
<p>First, cost. According to the International Energy Agency, new solar and onshore wind farms now produce
power more cheaply than new coal or gas plants in most of the world. Building them is no longer a sacrifice:
it lowers bills over the life of the plant.</p>
<p>Second, reliability. Critics say the sun and wind are unpredictable, but battery storage has fallen in price
by almost 90% in a decade (BloombergNEF), and South Australia now runs for days at a time on renewables alone.</p>
<p>Third, health. The World Health Organization links millions of early deaths each year to air pollution,
much of it from burning fossil fuels. Cleaner power means cleaner air in our own towns.</p>
<p>Some argue that 2040 is too soon. Yet the grid we build in the next fifteen years will run for decades, so
building it clean now avoids paying twice. The target is ambitious, affordable and urgent, and we should adopt it.</p>
EOT],
    ['Priya', 'Shah', <<<'EOT'
<p>Renewable energy is good and we should use more of it. Solar panels and wind turbines do not pollute and they
will never run out, unlike oil and coal.</p>
<p>A lot of countries are already using renewable energy. I read online that some countries get most of their power
from wind. Electric cars are also getting more popular, which shows people want to be greener.</p>
<p>However, switching everything by 2040 might be hard. It costs a lot of money to build new power stations and
some people would lose their jobs in the coal industry. Also it is not always sunny or windy.</p>
<p>In conclusion, I think renewable energy is important for the planet and we should try our best to switch,
but maybe 2040 is too early. We should still do as much as we can.</p>
EOT],
    ['Sam', 'Okafor', <<<'EOT'
<p>Should our country switch to 100% renewable energy by 2040? I believe the answer is yes, because the economic
case is now as strong as the environmental one.</p>
<p>The strongest evidence is jobs. The International Renewable Energy Agency reports that renewable energy already
employs more than 13 million people worldwide, more than the fossil fuel industries in many regions.</p>
<p>In addition, energy independence matters. When gas prices rose sharply in 2022, countries that relied on imports
suffered most. Wind and sunlight cannot be cut off by another country.</p>
<p>Opponents point to the cost of upgrading the grid. This is a real challenge, but the cost of extreme weather
caused by climate change is higher, and rising every year.</p>
<p>Therefore, 2040 is a realistic and responsible goal.</p>
EOT],
];

$studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
$enrol = enrol_get_plugin('manual');
$enrolinstance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
$fs = get_file_storage();

foreach ($essays as $i => [$firstname, $lastname, $text]) {
    $username = 'matrixdemo_s' . ($i + 1);
    $user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id]);
    if (!$user) {
        $userid = user_create_user((object) [
            'username' => $username,
            'password' => random_string(20) . 'A1!',
            'firstname' => $firstname,
            'lastname' => $lastname,
            'email' => $username . '@example.com',
            'auth' => 'manual',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
        ]);
        $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
    }
    $enrol->enrol_user($enrolinstance, $user->id, $studentrole);
    $pdf = essay_pdf("{$firstname} {$lastname}", $instance->name, $text);
    $filename = 'essay-' . strtolower($firstname) . '-' . strtolower($lastname) . '.pdf';

    foreach ([$matrixassign, $rubricassign] as $assign) {
        // Submit as the student, so the submission is made the way Moodle makes it.
        \core\session\manager::set_user($user);
        $draftid = file_get_unused_draft_itemid();
        $fs->create_file_from_string([
            'contextid' => context_user::instance($user->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => $filename,
        ], $pdf);
        $notices = [];
        if (!$assign->save_submission((object) ['files_filemanager' => $draftid], $notices)) {
            cli_error("Could not save the submission for {$username}: " . implode(' ', $notices));
        }
        if ($assign->get_instance()->submissiondrafts) {
            $assign->submit_for_grading((object) ['submissionstatement' => 1], $notices);
        }
        \core\session\manager::set_user($admin);

        // Make the annotator's page images now, so the grader does not wait for them in the video.
        \assignfeedback_editpdf\document_services::get_page_images_for_attempt($assign, $user->id, -1, false);
    }
    cli_writeln("Submitted the essay of {$firstname} {$lastname} ({$username}) as {$filename}");
}

foreach ([$matrixassign, $rubricassign] as $assign) {
    cli_writeln("Assignment '{$assign->get_instance()->name}' (cmid {$assign->get_course_module()->id}) has " .
        count($essays) . ' ungraded submissions.');
}

/**
 * Removes every grade of an assignment, with its grading form fillings and feedback.
 *
 * @param assign $assign
 */
function remove_grades(assign $assign): void {
    global $DB;
    $instance = $assign->get_instance();
    foreach ($DB->get_records('assign_grades', ['assignment' => $instance->id]) as $grade) {
        $instanceids = $DB->get_fieldset_select('grading_instances', 'id', 'itemid = ?', [$grade->id]);
        if ($instanceids) {
            $DB->delete_records_list('gradingform_matrix_fillings', 'instanceid', $instanceids);
            $DB->delete_records_list('gradingform_rubric_fillings', 'instanceid', $instanceids);
            $DB->delete_records_list('grading_instances', 'id', $instanceids);
        }
        $DB->delete_records('assignfeedback_comments', ['grade' => $grade->id]);
        $DB->delete_records('assignfeedback_editpdf_annot', ['gradeid' => $grade->id]);
        $DB->delete_records('assignfeedback_editpdf_cmnt', ['gradeid' => $grade->id]);
    }
    $DB->delete_records('assign_grades', ['assignment' => $instance->id]);
    $DB->delete_records('assign_user_flags', ['assignment' => $instance->id]);
    grade_update('mod/assign', $instance->course, 'mod', 'assign', $instance->id, 0, null, ['reset' => true]);
}

/**
 * Makes a PDF of an essay.
 *
 * @param string $author
 * @param string $title
 * @param string $html the essay
 * @return string the PDF
 */
function essay_pdf(string $author, string $title, string $html): string {
    $pdf = new pdf();
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(25, 25, 25);
    $pdf->SetCreator('Moodle');
    $pdf->SetAuthor($author);
    $pdf->SetTitle($title);
    $pdf->AddPage();
    $pdf->SetFont('helvetica', '', 12);
    $pdf->writeHTML('<h1 style="font-size:18pt">' . s($title) . '</h1><p><i>' . s($author) . '</i></p>' .
        str_replace('<p>', '<p style="line-height:1.6">', $html));
    return $pdf->Output('', 'S');
}

/**
 * Makes the assignment that grades the same essays with a core rubric, with the matrix's criteria and levels.
 *
 * @param stdClass $course
 * @param stdClass $instance the matrix assignment
 * @param stdClass $definition the matrix definition
 * @return assign
 */
function create_rubric_assignment(stdClass $course, stdClass $instance, stdClass $definition): assign {
    $cm = get_fast_modinfo($course)->get_cm(get_coursemodule_from_instance('assign', $instance->id)->id);
    $moduleinfo = create_module((object) [
        'modulename' => 'assign',
        'course' => $course->id,
        'section' => $cm->sectionnum,
        'visible' => 1,
        'name' => $instance->name . RUBRIC_SUFFIX,
        'introeditor' => ['text' => $instance->intro, 'format' => $instance->introformat, 'itemid' => 0],
        'showdescription' => 0,
        'alwaysshowdescription' => 1,
        'allowsubmissionsfromdate' => $instance->allowsubmissionsfromdate,
        'duedate' => $instance->duedate,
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
        'teamsubmissiongroupingid' => 0,
        'preventsubmissionnotingroup' => 0,
        'blindmarking' => 0,
        'hidegrader' => 0,
        'markingworkflow' => 0,
        'markingallocation' => 0,
        'markinganonymous' => 0,
        'attemptreopenmethod' => 'untilpass',
        'maxattempts' => -1,
        'timelimit' => 0,
        'submissionattachments' => 0,
        'assignsubmission_file_enabled' => 1,
        'assignsubmission_file_maxfiles' => 1,
        'assignsubmission_file_maxsizebytes' => 0,
        'assignsubmission_file_filetypes' => '',
        'assignsubmission_onlinetext_enabled' => 0,
        'assignfeedback_comments_enabled' => 1,
        'assignfeedback_editpdf_enabled' => 1,
        'cmidnumber' => '',
        'groupmode' => 0,
        'groupingid' => 0,
    ]);
    [, $newcm] = get_course_and_cm_from_cmid($moduleinfo->coursemodule, 'assign');
    $context = context_module::instance($newcm->id);

    // The rubric shows plain text, so the level's bold name, **Name**, becomes "Name: ".
    $criteria = [];
    foreach (array_values($definition->matrix_criteria) as $c => $criterion) {
        $levels = [];
        foreach (array_values($criterion['levels']) as $l => $level) {
            $text = preg_replace('/^\*\*(.+?)\*\*\s*/', '$1: ', trim($level['definition']));
            $levels['NEWID' . ($l + 1)] = ['score' => $level['score'], 'definition' => $text, 'definitionformat' => FORMAT_PLAIN];
        }
        $criteria['NEWID' . ($c + 1)] = [
            'sortorder' => $c + 1,
            'description' => $criterion['description'],
            'descriptionformat' => FORMAT_PLAIN,
            'levels' => $levels,
        ];
    }

    $manager = get_grading_manager($context, 'mod_assign', 'submissions');
    $manager->set_active_method('rubric');
    $manager->get_controller('rubric')->update_definition((object) [
        'name' => str_replace('Matrix', 'Rubric', $definition->name),
        'description_editor' => ['text' => $definition->description, 'format' => $definition->descriptionformat, 'itemid' => 0],
        'status' => gradingform_controller::DEFINITION_STATUS_READY,
        'rubric' => ['criteria' => $criteria, 'options' => gradingform_rubric_controller::get_default_options()],
    ]);
    return new assign($context, $newcm, $course);
}
