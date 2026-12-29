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

declare(strict_types=1);

namespace gradingform_matrix\grades\grader\gradingpanel\external;

use advanced_testcase;
use coding_exception;
use core_grades\component_gradeitem;
use core_external\external_api;
use mod_forum\local\entities\forum as forum_entity;
use moodle_exception;

/**
 * Unit tests for core_grades\component_gradeitems;
 *
 * @package   gradingform_matrix
 * @category  test
 * @copyright 2019 Mathew May <mathew.solutions>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(store::class)]
final class store_test extends advanced_testcase {
    /**
     * Ensure that an execute with an invalid component is rejected.
     */
    public function test_execute_invalid_component(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage("The 'foo' item is not valid for the 'mod_invalid' component");
        store::execute('mod_invalid', 1, 'foo', 2, false, 'formdata');
    }

    /**
     * Ensure that an execute with an invalid itemname on a valid component is rejected.
     */
    public function test_execute_invalid_itemname(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $this->expectException(coding_exception::class);
        $this->expectExceptionMessage("The 'foo' item is not valid for the 'mod_forum' component");
        store::execute('mod_forum', 1, 'foo', 2, false, 'formdata');
    }

    /**
     * Ensure that an execute against a different grading method is rejected.
     */
    public function test_execute_incorrect_type(): void {
        $this->resetAfterTest();

        $forum = $this->get_forum_instance([
            'grade_forum' => 5,
        ]);
        $course = $forum->get_course_record();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($teacher);

        $gradeitem = component_gradeitem::instance('mod_forum', $forum->get_context(), 'forum');

        $this->expectException(moodle_exception::class);
        store::execute('mod_forum', (int) $forum->get_context()->id, 'forum', (int) $student->id, false, 'formdata');
    }

    /**
     * Ensure that an execute against a different grading method is rejected.
     */
    public function test_execute_disabled(): void {
        $this->resetAfterTest();

        $forum = $this->get_forum_instance();
        $course = $forum->get_course_record();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($teacher);

        $gradeitem = component_gradeitem::instance('mod_forum', $forum->get_context(), 'forum');

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage("Grading is not enabled");
        store::execute('mod_forum', (int) $forum->get_context()->id, 'forum', (int) $student->id, false, 'formdata');
    }

    /**
     * Ensure that an execute against the correct grading method returns the current state of the user.
     */
    public function test_execute_store_graded(): void {
        $this->resetAfterTest();
        $generator = \testing_util::get_data_generator();
        $matrixgenerator = $generator->get_plugin_generator('gradingform_matrix');

        [
            'forum' => $forum,
            'controller' => $controller,
            'definition' => $definition,
            'student' => $student,
            'teacher' => $teacher,
        ] = $this->get_test_data();

        $this->setUser($teacher);

        $gradeitem = component_gradeitem::instance('mod_forum', $forum->get_context(), 'forum');
        $grade = $gradeitem->get_grade_for_user($student, $teacher);
        $instance = $gradeitem->get_advanced_grading_instance($teacher, $grade);

        $submissiondata = $matrixgenerator->get_test_form_data(
            $controller,
            (int) $student->id,
            0,
            'Too many mistakes. Please try again.',
            2,
            'Great number of pictures. Well done.'
        );

        $formdata = http_build_query((object) [
            'instanceid' => $instance->get_id(),
            'advancedgrading' => $submissiondata,
        ], '', '&'); // Moodle 5.1 sets arg_separator.output to &amp;, which parse_str() does not split on.

        $result = store::execute('mod_forum', (int) $forum->get_context()->id, 'forum', (int) $student->id, false, $formdata);
        $result = external_api::clean_returnvalue(store::execute_returns(), $result);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('templatename', $result);

        $this->assertEquals('gradingform_matrix/grades/grader/gradingpanel', $result['templatename']);

        $this->assertArrayHasKey('warnings', $result);
        $this->assertIsArray($result['warnings']);
        $this->assertEmpty($result['warnings']);

        // Test the grade array items.
        $this->assertArrayHasKey('grade', $result);
        $this->assertIsArray($result['grade']);
        $this->assertIsInt($result['grade']['timecreated']);

        $this->assertArrayHasKey('timemodified', $result['grade']);
        $this->assertIsInt($result['grade']['timemodified']);

        $this->assertArrayHasKey('usergrade', $result['grade']);
        $this->assertEquals('1.00 / 2.00', $result['grade']['usergrade']);

        $this->assertArrayHasKey('maxgrade', $result['grade']);
        $this->assertIsInt($result['grade']['maxgrade']);
        $this->assertEquals(2, $result['grade']['maxgrade']);

        $this->assertArrayHasKey('gradedby', $result['grade']);
        $this->assertEquals(fullname($teacher), $result['grade']['gradedby']);

        $this->assertArrayHasKey('criteria', $result['grade']);
        $criteria = $result['grade']['criteria'];
        $this->assertCount(count($definition->matrix_criteria), $criteria);
        foreach ($criteria as $criterion) {
            $this->assertArrayHasKey('id', $criterion);
            $criterionid = $criterion['id'];
            $sourcecriterion = $definition->matrix_criteria[$criterionid];

            $this->assertArrayHasKey('description', $criterion);
            $expected = format_text($sourcecriterion['description'], $sourcecriterion['descriptionformat']);
            $this->assertEquals($expected, $criterion['description']);

            $this->assertArrayHasKey('remark', $criterion);

            $this->assertArrayHasKey('levels', $criterion);

            $levels = $criterion['levels'];
            foreach ($levels as $level) {
                $levelid = $level['id'];
                if (!isset($levelid)) {
                    continue;
                }
                $sourcelevel = $sourcecriterion['levels'][$levelid];

                $this->assertArrayHasKey('criterionid', $level);
                $this->assertEquals($criterionid, $level['criterionid']);

                $this->assertArrayHasKey('checked', $level);

                $this->assertArrayHasKey('definition', $level);
                $expected = format_text($sourcelevel['definition'], $sourcelevel['definitionformat']);
                $this->assertEquals($expected, $level['definition']);

                $this->assertArrayHasKey('score', $level);
                $this->assertEquals($sourcelevel['score'], $level['score']);
            }
        }

        $this->assertEquals(1, $criteria[0]['levels'][1]['checked']);
        $this->assertEquals('Too many mistakes. Please try again.', $criteria[0]['remark']);
        $this->assertEquals(1, $criteria[1]['levels'][3]['checked']);
        $this->assertEquals('Great number of pictures. Well done.', $criteria[1]['remark']);
    }

    /**
     * Ensure that values that don't fit the definition are not stored.
     */
    public function test_execute_store_ignores_foreign_values(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = \testing_util::get_data_generator();
        $matrixgenerator = $generator->get_plugin_generator('gradingform_matrix');

        [
            'forum' => $forum,
            'controller' => $controller,
            'definition' => $definition,
            'student' => $student,
            'teacher' => $teacher,
        ] = $this->get_test_data();

        $this->setUser($teacher);

        $gradeitem = component_gradeitem::instance('mod_forum', $forum->get_context(), 'forum');
        $grade = $gradeitem->get_grade_for_user($student, $teacher);
        $instance = $gradeitem->get_advanced_grading_instance($teacher, $grade);

        $submissiondata = $matrixgenerator->get_test_form_data(
            $controller,
            (int) $student->id,
            0,
            'Spelling remark',
            0,
            'Pictures remark'
        );
        [$spellingid, $picturesid] = array_keys($definition->matrix_criteria);
        // Pictures gets the highest level of Spelling, and a criterion that isn't in the definition is added.
        $spellinglevels = $definition->matrix_criteria[$spellingid]['levels'];
        $submissiondata['criteria'][$picturesid]['levelid'] = array_key_last($spellinglevels);
        $submissiondata['criteria'][$spellingid + $picturesid + 1000] = ['levelid' => 1, 'remark' => 'Foreign'];

        $formdata = http_build_query((object) [
            'instanceid' => $instance->get_id(),
            'advancedgrading' => $submissiondata,
        ], '', '&'); // Moodle 5.1 sets arg_separator.output to &amp;, which parse_str() does not split on.
        store::execute('mod_forum', (int) $forum->get_context()->id, 'forum', (int) $student->id, false, $formdata);

        $fillings = $DB->get_records(
            'gradingform_matrix_fillings',
            ['instanceid' => $instance->get_id()],
            '',
            'criterionid, levelid, remark'
        );
        $this->assertEqualsCanonicalizing([$spellingid, $picturesid], array_keys($fillings));
        $this->assertNull($fillings[$picturesid]->levelid);
        $this->assertEquals('Pictures remark', $fillings[$picturesid]->remark);
        $this->assertEquals(array_key_first($spellinglevels), $fillings[$spellingid]->levelid);
    }

    /**
     * Ensure that choosing "Not set" clears a level saved earlier, and keeps the remark.
     */
    public function test_execute_store_clears_level(): void {
        global $DB;
        $this->resetAfterTest();
        $matrixgenerator = \testing_util::get_data_generator()->get_plugin_generator('gradingform_matrix');
        [
            'forum' => $forum,
            'controller' => $controller,
            'definition' => $definition,
            'student' => $student,
            'teacher' => $teacher,
        ] = $this->get_test_data();
        $this->setUser($teacher);

        $contextid = (int) $forum->get_context()->id;
        $gradeitem = component_gradeitem::instance('mod_forum', $forum->get_context(), 'forum');
        $instance = $gradeitem->get_advanced_grading_instance($teacher, $gradeitem->get_grade_for_user($student, $teacher));
        $submission = $matrixgenerator->get_test_form_data($controller, (int) $student->id, 2, 'Spelling', 2, 'Pictures');
        $store = fn(int $instanceid, array $data) => store::execute(
            'mod_forum',
            $contextid,
            'forum',
            (int) $student->id,
            false,
            http_build_query(['instanceid' => $instanceid, 'advancedgrading' => $data], '', '&')
        );
        $result = $store((int) $instance->get_id(), $submission);
        $this->assertEquals('2.00 / 2.00', $result['grade']['usergrade']);

        // The panel submits an empty value for "Not set".
        [, $picturesid] = array_keys($definition->matrix_criteria);
        $submission['criteria'][$picturesid]['levelid'] = '';
        $result = $store((int) $result['grade']['instanceid'], $submission);

        $this->assertNotEquals('2.00 / 2.00', $result['grade']['usergrade']);
        $criterion = $result['grade']['criteria'][$picturesid];
        $this->assertSame('Pictures', $criterion['remark']);
        $checked = array_filter($criterion['levels'], fn($level) => $level['checked']);
        $this->assertSame([null], array_column($checked, 'id'));
        $this->assertNull($DB->get_field('gradingform_matrix_fillings', 'levelid', [
            'instanceid' => $result['grade']['instanceid'],
            'criterionid' => $picturesid,
        ]));
    }

    /**
     * Get a forum instance.
     *
     * @param array $config
     * @return forum_entity
     */
    protected function get_forum_instance(array $config = []): forum_entity {
        $this->resetAfterTest();

        $datagenerator = $this->getDataGenerator();
        $course = $datagenerator->create_course();
        $forum = $datagenerator->create_module('forum', array_merge($config, ['course' => $course->id]));

        $vaultfactory = \mod_forum\local\container::get_vault_factory();
        $vault = $vaultfactory->get_forum_vault();

        return $vault->get_from_id((int) $forum->id);
    }

    /**
     * Get test data for forums graded using a matrix.
     *
     * @return array
     */
    protected function get_test_data(): array {
        global $DB;

        $this->resetAfterTest();

        $generator = \testing_util::get_data_generator();
        $matrixgenerator = $generator->get_plugin_generator('gradingform_matrix');

        $forum = $this->get_forum_instance();
        $course = $forum->get_course_record();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $controller = $matrixgenerator->get_test_matrix($forum->get_context(), 'forum', 'forum');
        $definition = $controller->get_definition();

        $DB->set_field('forum', 'grade_forum', count($definition->matrix_criteria), ['id' => $forum->get_id()]);
        return [
            'forum' => $forum,
            'controller' => $controller,
            'definition' => $definition,
            'student' => $student,
            'teacher' => $teacher,
        ];
    }
}
