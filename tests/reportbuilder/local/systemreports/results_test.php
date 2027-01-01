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

namespace gradingform_matrix\reportbuilder\local\systemreports;

use context_module;
use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\manager;
use core_reportbuilder\system_report;
use core_reportbuilder\system_report_factory;
use gradingform_instance;
use gradingform_matrix\local\framework\item_resolver;
use gradingform_matrix\local\results_columns;
use gradingform_matrix\local\results_download;
use gradingform_matrix\reportbuilder\local\filters\group;
use gradingform_matrix_controller;
use tests\gradingform_matrix\generator\criterion;
use tests\gradingform_matrix\generator\matrix;

/**
 * Tests for the grading results report, its download and the item resolver.
 *
 * @package    gradingform_matrix
 * @category   test
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(results::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(group::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(item_resolver::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(results_columns::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(results_download::class)]
final class results_test extends \advanced_testcase {
    /** @var \stdClass the assignment */
    protected $assign;

    /** @var context_module */
    protected $context;

    /** @var \stdClass */
    protected $teacher;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/grade/grading/form/matrix/lib.php');
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        // Loads the generator classes used below.
        $generator->get_plugin_generator('gradingform_matrix');
        $course = $generator->create_course();
        $this->assign = $generator->create_module('assign', ['course' => $course]);
        $this->context = context_module::instance($this->assign->cmid);
        $this->teacher = $generator->create_user(['firstname' => 'Tess', 'lastname' => 'Teacher']);
        $generator->enrol_user($this->teacher->id, $course->id, 'editingteacher');
        $this->setUser($this->teacher);
    }

    /**
     * Creates the definition: two criteria, each with levels of 0, 1 and 2 points.
     *
     * @param string $component
     * @param string $area
     * @param int $enableremarks
     * @return gradingform_matrix_controller
     */
    protected function create_controller(
        string $component = 'mod_assign',
        string $area = 'submissions',
        int $enableremarks = 1
    ): gradingform_matrix_controller {
        $controller = $this->getDataGenerator()->get_plugin_generator('core_grading')
            ->create_instance($this->context, $component, $area, 'matrix');
        $matrix = new matrix('Test', 'Description');
        $matrix->set_option('enableremarks', $enableremarks);
        $matrix->add_criteria(new criterion('**Spelling**', ['Poor' => 0, 'Fair' => 1, 'Good' => 2]));
        $matrix->add_criteria(new criterion('Layout', ['Poor' => 0, 'Fair' => 1, 'Good' => 2]));
        $controller->update_definition($matrix->get_definition());
        $controller->set_grade_range(array_combine(range(0, 100), range(0, 100)), true);
        return $controller;
    }

    /**
     * Returns [criterion description => [score => levelid]].
     *
     * @param gradingform_matrix_controller $controller
     * @return array
     */
    protected function level_ids(gradingform_matrix_controller $controller): array {
        $result = [];
        foreach ($controller->get_definition()->matrix_criteria as $criterion) {
            foreach ($criterion['levels'] as $level) {
                $result[$criterion['description']][(int)$level['score']] = $level['id'];
            }
        }
        return $result;
    }

    /**
     * Grades an item and returns the instance.
     *
     * @param gradingform_matrix_controller $controller
     * @param int $itemid
     * @param array $scores criterion description => score
     * @param array $remarks criterion description => remark
     * @return gradingform_instance
     */
    protected function grade(
        gradingform_matrix_controller $controller,
        int $itemid,
        array $scores,
        array $remarks = []
    ): gradingform_instance {
        $ids = $this->level_ids($controller);
        $criteria = [];
        foreach ($controller->get_definition()->matrix_criteria as $cid => $criterion) {
            $description = $criterion['description'];
            $criteria[$cid] = ['levelid' => $ids[$description][$scores[$description]], 'remark' => $remarks[$description] ?? ''];
        }
        $instance = $controller->create_instance($this->teacher->id, $itemid);
        $instance->submit_and_get_grade(['criteria' => $criteria], $itemid);
        return $instance;
    }

    /**
     * Creates a student with an assignment grade record and returns the record's id.
     *
     * @param string $firstname
     * @param string $lastname
     * @return int
     */
    protected function assign_item(string $firstname, string $lastname): int {
        global $DB;
        $user = $this->getDataGenerator()->create_user(['firstname' => $firstname, 'lastname' => $lastname]);
        return $DB->insert_record('assign_grades', [
            'assignment' => $this->assign->id,
            'userid' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
            'grader' => $this->teacher->id,
            'grade' => -1,
            'attemptnumber' => 0,
        ]);
    }

    /**
     * Creates the report for the current user.
     *
     * @param gradingform_matrix_controller $controller
     * @param bool $forfile
     * @param bool $ungraded
     * @return system_report
     */
    protected function report(
        gradingform_matrix_controller $controller,
        bool $forfile = false,
        bool $ungraded = false
    ): system_report {
        // Core keeps one instance for each user in a request.
        manager::reset_caches();
        $context = $controller->get_context();
        $params = ($forfile ? ['forfile' => 1] : []) + ($ungraded ? ['ungraded' => 1] : []);
        $areaid = $controller->get_areaid();
        return system_report_factory::create(results::class, $context, 'gradingform_matrix', '', $areaid, $params);
    }

    /**
     * Returns the rows of the results download for the current user, as plain text keyed by column title.
     *
     * @param gradingform_matrix_controller $controller
     * @param bool $ungraded
     * @return array[]
     */
    protected function rows(gradingform_matrix_controller $controller, bool $ungraded = false): array {
        $download = new results_download($this->report($controller, true, $ungraded), 'csv');
        $titles = $download->columns();
        $rows = [];
        foreach ($download->rows() as $row) {
            $this->assertSame(array_keys($titles), array_keys($row));
            $rows[] = array_combine($titles, array_map(results_download::to_text(...), $row));
        }
        return $rows;
    }

    /**
     * Returns the names in the results download for the current user.
     *
     * @param gradingform_matrix_controller $controller
     * @param bool $ungraded
     * @return string[]
     */
    protected function names(gradingform_matrix_controller $controller, bool $ungraded = false): array {
        return array_column($this->rows($controller, $ungraded), get_string('fullname'));
    }

    /**
     * Enrols a new student who has no grade.
     *
     * @param string $firstname
     * @param string $lastname
     * @return \stdClass
     */
    protected function student(string $firstname, string $lastname): \stdClass {
        $record = ['firstname' => $firstname, 'lastname' => $lastname];
        return $this->getDataGenerator()->create_and_enrol(get_course($this->assign->course), 'student', $record);
    }

    /**
     * Ungraded students have a row without a grade, and people who were graded keep theirs after they leave the course.
     */
    public function test_ungraded_students(): void {
        $controller = $this->create_controller();
        // Amy is not enrolled. Bob only has a draft.
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 0, 'Layout' => 0]);
        $controller->create_instance($this->teacher->id, $this->assign_item('Bob', 'Badger'));
        $this->student('Cat', 'Civet');

        $this->assertSame(['Amy Aardvark'], $this->names($controller));
        $rows = $this->rows($controller, true);
        $this->assertSame(['Amy Aardvark', 'Cat Civet'], array_column($rows, 'Full name'));
        $this->assertSame('Graded', $rows[0]['Status']);
        $this->assertSame(0.0, $rows[0]['Total points']);
        $this->assertSame('Not graded', $rows[1]['Status']);
        unset($rows[1]['Full name'], $rows[1]['Email address'], $rows[1]['Status']);
        $this->assertSame([''], array_values(array_unique($rows[1])));
    }

    public function test_filter_ungraded_students(): void {
        $controller = $this->create_controller();
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 0, 'Layout' => 0]);
        $this->student('Cat', 'Civet');
        $this->report($controller, false, true)->set_filter_values([
            'result:statusall_operator' => select::EQUAL_TO,
            'result:statusall_value' => -1,
        ]);
        $this->assertSame(['Cat Civet'], $this->names($controller, true));
        // The saved filter doesn't empty the table when ungraded students are hidden.
        $this->assertSame(['Amy Aardvark'], $this->names($controller));
    }

    public function test_ungraded_students_respect_separate_groups(): void {
        global $DB;
        $controller = $this->create_controller();
        $course = get_course($this->assign->course);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->assign->cmid]);
        rebuild_course_cache($course->id, true);
        $generator = $this->getDataGenerator();
        $group = $generator->create_group(['courseid' => $course->id]);
        $marker = $generator->create_and_enrol($course, 'teacher');
        $cat = $this->student('Cat', 'Civet');
        $this->student('Dan', 'Dingo');

        $this->setUser($marker);
        $this->assertSame([], $this->names($controller, true));
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $marker->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $cat->id]);
        // Cat's other group is not one of the marker's, so its name stays hidden.
        $other = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $other->id, 'userid' => $cat->id]);
        $rows = $this->rows($controller, true);
        $this->assertSame(['Cat Civet'], array_column($rows, 'Full name'));
        $this->assertSame([$group->name], array_column($rows, 'Groups'));
    }

    public function test_groups(): void {
        $controller = $this->create_controller();
        $this->assertArrayNotHasKey('result:groups', $this->report($controller)->get_columns());

        $generator = $this->getDataGenerator();
        $courseid = $this->assign->course;
        $red = $generator->create_group(['courseid' => $courseid, 'name' => 'Red & co']);
        $blue = $generator->create_group(['courseid' => $courseid, 'name' => 'Blue']);
        $amy = $this->student('Amy', 'Aardvark');
        $bob = $this->student('Bob', 'Badger');
        $this->student('Cat', 'Civet');
        foreach ([[$red, $amy], [$blue, $amy], [$blue, $bob]] as [$group, $user]) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        }
        $this->setAdminUser();
        $this->assertSame(['Blue, Red & co', 'Blue', ''], array_column($this->rows($controller, true), 'Groups'));

        $filter = function (int $operator, int $value) use ($controller): array {
            $this->report($controller, false, true)->set_filter_values([
                'result:groups_operator' => $operator,
                'result:groups_value' => $value,
            ]);
            return $this->names($controller, true);
        };
        $this->assertSame(['Amy Aardvark'], $filter(select::EQUAL_TO, $red->id));
        $this->assertSame(['Bob Badger', 'Cat Civet'], $filter(select::NOT_EQUAL_TO, $red->id));
        $this->assertSame(['Amy Aardvark', 'Bob Badger'], $filter(select::EQUAL_TO, $blue->id));
        $this->assertSame(['Cat Civet'], $filter(select::EQUAL_TO, group::NO_GROUP));
        $this->assertSame(['Amy Aardvark', 'Bob Badger'], $filter(select::NOT_EQUAL_TO, group::NO_GROUP));
        // A group that no longer exists doesn't filter.
        $this->assertCount(3, $filter(select::EQUAL_TO, 999999));
    }

    /**
     * Ungraded students are anonymous too, and listed by participant number.
     */
    public function test_ungraded_students_are_anonymous(): void {
        global $DB;
        $controller = $this->create_controller();
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $this->assign->id]);
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 1, 'Layout' => 1]);
        for ($i = 0; $i < 5; $i++) {
            $this->student('Cat', 'Civet');
        }
        $this->getDataGenerator()->create_group(['courseid' => $this->assign->course]);
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($this->assign->course), 'teacher'));

        $rows = $this->rows($controller, true);
        $this->assertCount(6, $rows);
        // A small group could tell who somebody is.
        $this->assertArrayNotHasKey('Groups', $rows[0]);
        $this->assertDoesNotMatchRegularExpression('/Aardvark|Civet|@/', json_encode($rows));
        $numbers = array_map(fn($row) => (int)preg_replace('/^Participant /', '', reset($row)), $rows);
        $sorted = $numbers;
        sort($sorted);
        $this->assertSame($sorted, $numbers);
        $this->assertEqualsCanonicalizing($DB->get_fieldset('assign_user_mapping', 'id'), $numbers);
    }

    /**
     * With marking allocation, markers don't get the ungraded students of other markers.
     */
    public function test_ungraded_students_respect_marking_allocation(): void {
        global $DB;
        $controller = $this->create_controller();
        $this->student('Cat', 'Civet');
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($this->assign->course), 'teacher'));
        $this->assertSame(['Cat Civet'], $this->names($controller, true));
        $DB->update_record('assign', ['id' => $this->assign->id, 'markingworkflow' => 1, 'markingallocation' => 1]);
        $this->assertSame([], $this->names($controller, true));
    }

    /**
     * The download is one query for all rows, so ungraded students don't each add some.
     */
    public function test_number_of_queries_does_not_grow(): void {
        global $DB;
        $controller = $this->create_controller();
        $DB->set_field('assign', 'blindmarking', 1, ['id' => $this->assign->id]);
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($this->assign->course), 'teacher'));
        $count = function () use ($DB, $controller): int {
            $this->rows($controller, true);
            $reads = $DB->perf_get_reads();
            $this->rows($controller, true);
            return $DB->perf_get_reads() - $reads;
        };
        $this->student('Cat', 'Civet');
        $before = $count();
        for ($i = 0; $i < 10; $i++) {
            $this->student('Dan', 'Dingo');
        }
        $this->assertSame($before, $count());
    }

    public function test_columns(): void {
        $columns = array_values((new results_download($this->report($this->create_controller(), true), 'csv'))->columns());
        // Criterion names are plain text, not Markdown.
        $this->assertSame(['Full name', 'Email address', 'Grader', 'Graded on', 'Status', 'Spelling: level', 'Spelling: points',
            'Spelling: remark', 'Layout: level', 'Layout: points', 'Layout: remark', 'Total points',
            'Grade (% of maximum)'], $columns);
    }

    public function test_columns_without_remarks(): void {
        $controller = $this->create_controller('mod_assign', 'submissions', 0);
        $columns = (new results_download($this->report($controller, true), 'csv'))->columns();
        $this->assertCount(0, preg_grep('/remark$/', $columns));
    }

    /**
     * Returns the column titles in the file for the current user.
     *
     * @param gradingform_matrix_controller $controller
     * @return string[]
     */
    protected function titles(gradingform_matrix_controller $controller): array {
        return array_values((new results_download($this->report($controller, true), 'csv'))->columns());
    }

    public function test_hidden_columns(): void {
        global $DB;
        $this->setUser($this->teacher);
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->assign->course, 'editingteacher');
        $controller = $this->create_controller();
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 2, 'Layout' => 1]);
        $all = $this->titles($controller);
        $kinds = $this->report($controller)->column_kinds();
        // The course has no groups.
        $this->assertSame(array_values(array_diff(results_columns::KINDS, ['groups'])), $kinds);

        results_columns::save($kinds, ['points', 'grade']);
        $this->assertSame(
            ['Full name', 'Spelling: points', 'Layout: points', 'Grade (% of maximum)'],
            $this->titles($controller)
        );
        $this->assertSame(['Amy Aardvark', 2.0, 1.0, 75.0], array_values($this->rows($controller)[0]));
        // Hidden columns are still offered, and can still be filtered by.
        $this->assertSame($kinds, $this->report($controller)->column_kinds());
        $this->assertArrayHasKey('result:status', $this->report($controller)->get_filters());

        // Only the name.
        results_columns::save($kinds, []);
        $this->assertSame(['Amy Aardvark'], array_values($this->rows($controller)[0]));

        // The choice is the user's own.
        $this->setAdminUser();
        $this->assertSame($all, $this->titles($controller));

        $this->setUser($this->teacher);
        results_columns::save($kinds, $kinds);
        $this->assertSame($all, $this->titles($controller));
        $this->assertFalse($DB->record_exists('user_preferences', ['name' => results_columns::PREFERENCE]));
    }

    /**
     * Each kind of column can be hidden by itself.
     */
    public function test_hide_each_kind(): void {
        $this->setAdminUser();
        $this->getDataGenerator()->create_group(['courseid' => $this->assign->course]);
        $controller = $this->create_controller();
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 2, 'Layout' => 1]);
        $all = $this->titles($controller);
        $hidden = [
            'identity' => ['Email address'],
            'groups' => ['Groups'],
            'grader' => ['Grader'],
            'timemodified' => ['Graded on'],
            'status' => ['Status'],
            'level' => ['Spelling: level', 'Layout: level'],
            'points' => ['Spelling: points', 'Layout: points'],
            'remark' => ['Spelling: remark', 'Layout: remark'],
            'total' => ['Total points'],
            'grade' => ['Grade (% of maximum)'],
        ];
        $this->assertSame(results_columns::KINDS, array_keys($hidden));
        foreach ($hidden as $kind => $titles) {
            $this->assertNotSame('', results_columns::name($kind));
            results_columns::save(results_columns::KINDS, array_diff(results_columns::KINDS, [$kind]));
            $this->assertSame(array_values(array_diff($all, $titles)), $this->titles($controller));
            $this->assertCount(1, $this->rows($controller));
        }
    }

    /**
     * A kind that a form doesn't have keeps its setting when the user chooses columns there.
     */
    public function test_choice_keeps_kinds_not_offered(): void {
        $this->setAdminUser();
        results_columns::save(results_columns::KINDS, array_diff(results_columns::KINDS, ['remark']));
        $controller = $this->create_controller('mod_assign', 'submissions', 0);
        $kinds = $this->report($controller)->column_kinds();
        $this->assertNotContains('remark', $kinds);
        results_columns::save($kinds, array_diff($kinds, ['level']));
        $this->assertSame(['level', 'remark'], results_columns::hidden());

        set_user_preference(results_columns::PREFERENCE, 'nonsense,total');
        $this->assertSame(['total'], results_columns::hidden());
    }

    public function test_rows(): void {
        global $DB;
        $controller = $this->create_controller();
        $zoe = $this->assign_item('Zoe', 'Zebra');
        $amy = $this->assign_item('Amy', 'Aardvark');
        $bob = $this->assign_item('Bob', 'Badger');

        // Amy's first grade becomes history when she is graded again.
        $this->grade($controller, $amy, ['**Spelling**' => 0, 'Layout' => 0]);
        $remark = 'Use a <section> tag: if a<b then stop &amp; "think"';
        $this->grade($controller, $amy, ['**Spelling**' => 2, 'Layout' => 1], ['Layout' => $remark]);
        $regrade = $this->grade($controller, $zoe, ['**Spelling**' => 1, 'Layout' => 1]);
        $needupdate = gradingform_instance::INSTANCE_STATUS_NEEDUPDATE;
        $DB->set_field('grading_instances', 'status', $needupdate, ['id' => $regrade->get_id()]);
        // Bob only has a draft.
        $controller->create_instance($this->teacher->id, $bob);

        $rows = $this->rows($controller);
        $this->assertSame(['Amy Aardvark', 'Zoe Zebra'], array_column($rows, 'Full name'));
        $this->assertStringContainsString('@', $rows[0]['Email address']);
        $this->assertSame('Tess Teacher', $rows[0]['Grader']);
        $this->assertSame('Graded', $rows[0]['Status']);
        $this->assertSame('Needs regrading', $rows[1]['Status']);
        $this->assertSame(['Good', 2.0, '', 'Fair', 1.0, $remark, 3.0, 75.0], array_values(array_slice($rows[0], 5)));
        $this->assertSame(50.0, $rows[1]['Grade (% of maximum)']);
    }

    /**
     * If an item has more than one instance that counts, only the latest is shown.
     */
    public function test_only_the_latest_instance_is_shown(): void {
        global $DB;
        $controller = $this->create_controller();
        $amy = $this->assign_item('Amy', 'Aardvark');
        $first = $this->grade($controller, $amy, ['**Spelling**' => 0, 'Layout' => 0]);
        $this->grade($controller, $amy, ['**Spelling**' => 2, 'Layout' => 2]);
        $DB->set_field('grading_instances', 'status', gradingform_instance::INSTANCE_STATUS_ACTIVE, ['id' => $first->get_id()]);
        $DB->set_field('grading_instances', 'timemodified', 1000, []);

        $rows = $this->rows($controller);
        $this->assertCount(1, $rows);
        $this->assertSame(4.0, $rows[0]['Total points']);
    }

    /**
     * The page escapes remarks and formats numbers, and core's own download, which loses text, is not offered.
     */
    public function test_page(): void {
        global $PAGE;
        $PAGE->set_url('/');
        $controller = $this->create_controller();
        $remarks = ['Layout' => "Use a <script>alert(1)</script> tag\nor not"];
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 2, 'Layout' => 1], $remarks);

        $report = $this->report($controller);
        $html = $report->output();
        $this->assertStringContainsString('Amy Aardvark', $html);
        $this->assertStringContainsString('Use a &lt;script&gt;alert(1)&lt;/script&gt; tag<br />', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertFalse($report->can_be_downloaded());
        $this->assertStringNotContainsString('reportbuilder/download.php', $html);
    }

    /**
     * Criterion and level text can't add HTML to the page through a column title or a cell.
     */
    public function test_criterion_text_is_escaped(): void {
        $controller = $this->getDataGenerator()->get_plugin_generator('core_grading')
            ->create_instance($this->context, 'mod_assign', 'submissions', 'matrix');
        $matrix = new matrix('Test', 'Description');
        // phpcs:disable moodle.Strings.ForbiddenStrings.Found -- Markdown code spans.
        $matrix->add_criteria(new criterion('Is `<b>` used', ['No `<i>`' => 0, 'Yes `<i>`' => 2]));
        $controller->update_definition($matrix->get_definition());
        $controller->set_grade_range([0 => 0, 100 => 100], true);
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['Is `<b>` used' => 2]);
        // phpcs:enable

        $download = new results_download($this->report($controller, true), 'csv');
        $this->assertContains('Is <b> used: level', $download->columns());
        $rows = iterator_to_array($download->rows());
        $this->assertContains('Yes &lt;i&gt;', $rows[0]);
        $titles = array_map(fn($column) => $column->get_title(), $this->report($controller)->get_columns());
        $this->assertContains('Is &lt;b&gt; used: level', $titles);
    }

    /**
     * Anonymous submissions stay anonymous until identities are revealed, also in the filters and sort order.
     */
    public function test_names_are_hidden_with_anonymous_submissions(): void {
        global $DB;
        $controller = $this->create_controller();
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 1, 'Layout' => 1]);
        $marker = $this->getDataGenerator()->create_and_enrol(get_course($this->assign->course), 'teacher');
        $this->setUser($marker);
        $this->assertNotEmpty(preg_grep('/^user:/', array_keys($this->report($controller)->get_filters())));

        $DB->set_field('assign', 'blindmarking', 1, ['id' => $this->assign->id]);
        $rows = $this->rows($controller);
        $this->assertCount(1, $rows);
        $this->assertMatchesRegularExpression('/^Participant \d+$/', reset($rows[0]));
        $this->assertStringNotContainsString('Aardvark', implode(' ', $rows[0]));
        $this->assertStringNotContainsString('@', implode(' ', $rows[0]));
        $report = $this->report($controller);
        $this->assertSame(['result:status'], array_keys($report->get_filters()));
        $this->assertSame([], preg_grep('/^user:/', array_keys($report->get_columns())));
        // Sorting uses the participant number, which is on the page.
        $this->assertSame(['anon.id'], array_values(array_map(
            fn($field) => preg_replace('/ AS .*/', '', $field),
            $report->get_column('result:participant')->get_fields()
        )));

        // People who can view the identities in the assignment see them here too.
        $this->setAdminUser();
        $this->assertSame(['Amy Aardvark'], $this->names($controller));

        $this->setUser($marker);
        $DB->set_field('assign', 'revealidentities', 1, ['id' => $this->assign->id]);
        $this->assertSame(['Amy Aardvark'], $this->names($controller));
    }

    /**
     * With separate groups, teachers without access to all groups only get the results of their own groups.
     */
    public function test_rows_respect_separate_groups(): void {
        global $DB;
        $generator = $this->getDataGenerator();
        $controller = $this->create_controller();
        $unsupported = $this->create_controller('mod_assign', 'unknownarea');
        $amy = $this->assign_item('Amy', 'Aardvark');
        $zoe = $this->assign_item('Zoe', 'Zebra');
        $this->grade($controller, $amy, ['**Spelling**' => 1, 'Layout' => 1]);
        $this->grade($controller, $zoe, ['**Spelling**' => 1, 'Layout' => 1]);
        $this->grade($unsupported, $amy, ['**Spelling**' => 1, 'Layout' => 1]);

        $course = get_course($this->assign->course);
        $marker = $generator->create_and_enrol($course, 'teacher');
        $amyid = $DB->get_field('assign_grades', 'userid', ['id' => $amy]);
        $generator->enrol_user($amyid, $course->id, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $amyid]);
        $this->setUser($marker);

        $this->assertCount(2, $this->rows($controller));
        $this->assertCount(1, $this->rows($unsupported));

        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $this->assign->cmid]);
        rebuild_course_cache($course->id, true);
        $this->assertSame([], $this->rows($controller));

        $generator->create_group_member(['groupid' => $group->id, 'userid' => $marker->id]);
        $this->assertSame(['Amy Aardvark'], $this->names($controller));
        // Items that can't be matched to users can't be checked against groups.
        $this->assertSame([], $this->rows($unsupported));

        $this->setAdminUser();
        $this->assertCount(2, $this->rows($controller));
    }

    /**
     * The file has every row, with the filters and sort order chosen on the page.
     */
    public function test_download_uses_filters_and_has_all_pages(): void {
        global $DB;
        $controller = $this->create_controller();
        for ($i = 1; $i <= 31; $i++) {
            $itemid = $this->assign_item(sprintf('Amy%02d', $i), 'Aardvark');
            $last = $this->grade($controller, $itemid, ['**Spelling**' => 1, 'Layout' => $i % 3]);
        }
        $_GET['page'] = 1;
        $names = $this->names($controller);
        unset($_GET['page']);
        $this->assertCount(31, $names);
        $this->assertSame('Amy01 Aardvark', $names[0]);

        $needupdate = gradingform_instance::INSTANCE_STATUS_NEEDUPDATE;
        $DB->set_field('grading_instances', 'status', $needupdate, ['id' => $last->get_id()]);
        $this->report($controller)->set_filter_values([
            'result:status_operator' => select::EQUAL_TO,
            'result:status_value' => $needupdate,
        ]);
        $this->assertSame(['Amy31 Aardvark'], $this->names($controller));
    }

    /**
     * Sorting, filtering and paging reload the table with a web service, which sets up the page after the report.
     */
    public function test_reload_with_web_service(): void {
        $controller = $this->create_controller();
        foreach (['Amy' => 0, 'Bob' => 2] as $name => $score) {
            $this->grade($controller, $this->assign_item($name, 'Badger'), ['**Spelling**' => $score, 'Layout' => 1]);
        }
        $reportid = (int)$this->report($controller)->get_report_persistent()->get('id');

        $html = $this->reload($reportid, []);
        $this->assertStringContainsString('Spelling: level', $html);
        $this->assertLessThan(strpos($html, 'Bob Badger'), strpos($html, 'Amy Badger'));

        // The number in a column's alias differs between Moodle versions, so read it from the page.
        $this->assertSame(1, preg_match('/data-sortby="(c\d+_total)"/', $html, $matches));
        $html = $this->reload($reportid, [['sortby' => $matches[1], 'sortorder' => SORT_DESC]]);
        $this->assertLessThan(strpos($html, 'Amy Badger'), strpos($html, 'Bob Badger'));
    }

    /**
     * Reloads the table as the browser does.
     *
     * @param int $reportid
     * @param array $sortdata
     * @return string HTML
     */
    private function reload(int $reportid, array $sortdata): string {
        global $PAGE;
        manager::reset_caches();
        $PAGE = new \moodle_page();
        $result = \core_table\external\dynamic\get::execute(
            'core_reportbuilder',
            'system_report_table',
            'system-report-table-' . $reportid,
            $sortdata,
            [
                ['name' => 'reportid', 'jointype' => 1, 'values' => [$reportid]],
                ['name' => 'parameters', 'jointype' => 1, 'values' => ['[]']],
            ],
            '1',
            '',
            '',
            1,
            30,
            [],
            false
        );
        return $result['html'];
    }

    /**
     * The CSV file has a remark as it was typed, apart from the Markdown.
     */
    public function test_send(): void {
        $controller = $this->create_controller();
        $remarks = ['Layout' => '**Use** a <section> tag'];
        $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 2, 'Layout' => 1], $remarks);

        $this->expectOutputRegex('/Layout: remark.*\n"Amy Aardvark",.*,Good,2,,Fair,1,"Use a <section> tag",3,75\s*$/s');
        (new results_download($this->report($controller, true), 'csv'))->send('results');
    }

    public function test_viewall_is_required(): void {
        $controller = $this->create_controller();
        $this->report($controller);
        $this->setUser($this->getDataGenerator()->create_and_enrol(get_course($this->assign->course), 'student'));
        $this->expectException(report_access_exception::class);
        $this->report($controller);
    }

    /**
     * An area of another activity is refused, whoever asks.
     */
    public function test_area_must_be_in_the_context(): void {
        $controller = $this->create_controller();
        $other = $this->getDataGenerator()->create_module('assign', ['course' => $this->assign->course]);
        $this->setAdminUser();
        $this->expectException(report_access_exception::class);
        $context = context_module::instance($other->cmid);
        system_report_factory::create(results::class, $context, 'gradingform_matrix', '', $controller->get_areaid());
    }

    public function test_missing_level_counts_as_no_level(): void {
        global $DB;
        $controller = $this->create_controller();
        $instance = $this->grade($controller, $this->assign_item('Amy', 'Aardvark'), ['**Spelling**' => 2, 'Layout' => 2]);
        $layout = array_key_last($controller->get_definition()->matrix_criteria);
        $DB->set_field('gradingform_matrix_fillings', 'levelid', 999999, [
            'instanceid' => $instance->get_id(), 'criterionid' => $layout,
        ]);

        $row = $this->rows($controller)[0];
        $this->assertSame('', $row['Layout: level']);
        $this->assertSame('', $row['Layout: points']);
        $this->assertSame(2.0, $row['Total points']);
        $this->assertSame(50.0, $row['Grade (% of maximum)']);
    }

    public function test_unsupported_area_lists_item_ids(): void {
        $controller = $this->create_controller('mod_assign', 'unknownarea');
        $this->grade($controller, 42, ['**Spelling**' => 1, 'Layout' => 1]);
        $this->assertFalse($controller->item_resolver()->is_supported());

        $rows = $this->rows($controller);
        $this->assertCount(1, $rows);
        $this->assertArrayNotHasKey('Full name', $rows[0]);
        $this->assertEquals(42, $rows[0]['Item ID']);
    }

    public function test_forum(): void {
        global $DB;
        $forum = $this->getDataGenerator()->create_module('forum', ['course' => $this->assign->course]);
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Fay', 'lastname' => 'Forum']);
        $itemid = $DB->insert_record('forum_grades', [
            'forum' => $forum->id,
            'itemnumber' => 1,
            'userid' => $user->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $this->context = context_module::instance($forum->cmid);
        $controller = $this->create_controller('mod_forum', 'forum');
        $this->grade($controller, $itemid, ['**Spelling**' => 1, 'Layout' => 1]);
        $this->assertSame(['Fay Forum'], $this->names($controller));
    }

    public function test_columns_show_the_current_language(): void {
        filter_set_global_state('multilang', TEXTFILTER_ON);
        \filter_manager::reset_caches();
        $controller = $this->getDataGenerator()->get_plugin_generator('core_grading')
            ->create_instance($this->context, 'mod_assign', 'submissions', 'matrix');
        $matrix = new matrix('Test', 'Description');
        $matrix->add_criteria(new criterion(
            '<span lang="en" class="multilang">Spelling</span><span lang="de" class="multilang">Rechtschreibung</span>',
            ['Poor' => 0, 'Good' => 2]
        ));
        $controller->update_definition($matrix->get_definition());

        $columns = (new results_download($this->report($controller, true), 'csv'))->columns();
        $this->assertContains('Spelling: level', $columns);
        $this->assertStringNotContainsString('Rechtschreibung', implode(' ', $columns));
    }
}
