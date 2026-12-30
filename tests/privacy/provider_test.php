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
 * Privacy tests for gradingform_matrix
 *
 * @package    gradingform_matrix
 * @category   test
 * @copyright  2018 Adrian Greeve <adriangreeve.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradingform_matrix\privacy;

use core_privacy\tests\provider_testcase;
use core_privacy\local\request\writer;
use gradingform_matrix\local\results_columns;
use gradingform_matrix\privacy\provider;
use gradingform_matrix_controller;
use context_module;

/**
 * Privacy tests for gradingform_matrix
 *
 * @copyright  2018 Adrian Greeve <adriangreeve.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        provider::export_user_preferences($user->id);
        $writer = writer::with_context(\context_system::instance());
        $this->assertFalse($writer->has_any_data());

        results_columns::save(['level', 'total'], ['total']);
        provider::export_user_preferences($user->id);
        $preferences = $writer->get_user_preferences('gradingform_matrix');
        $this->assertSame('level', $preferences->{results_columns::PREFERENCE}->value);
    }

    /**
     * Test the export of matrix data.
     */
    public function test_get_gradingform_export_data(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('assign', ['course' => $course]);
        $modulecontext = context_module::instance($module->cmid);
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        // Generate a test matrix and get its controller.
        $controller = $this->get_test_matrix($modulecontext, 'assign', 'submissions');

        // In the situation of mod_assign this would be the id from assign_grades.
        $itemid = 1;
        $instance = $controller->create_instance($user->id, $itemid);

        $data = $this->get_test_form_data(
            $controller,
            $itemid,
            1,
            'This user made several mistakes.',
            0,
            'Please add more pictures.'
        );

        // Update this instance with data.
        $instance->update($data);
        $instanceid = $instance->get_data('id');

        // Let's try the method we are testing.
        provider::export_gradingform_instance_data($modulecontext, $instance->get_id(), ['Test']);
        $data = (array) writer::with_context($modulecontext)->get_data(['Test', 'Grading form', $instanceid]);
        $this->assertCount(2, $data);
        $this->assertEquals('Spelling is important', $data[0]->description);
        $this->assertEquals('This user made several mistakes.', $data[0]->remark);
        $this->assertEquals('Pictures', $data[1]->description);
        $this->assertEquals('Please add more pictures.', $data[1]->remark);
    }

    /**
     * Every remark is exported, even when criteria share a description or have no level selected.
     */
    public function test_export_keeps_every_remark(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('assign', ['course' => $course]);
        $modulecontext = context_module::instance($module->cmid);
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $controller = $this->get_test_matrix($modulecontext, 'assign', 'submissions');
        $DB->set_field('gradingform_matrix_criteria', 'description', 'Same');
        $criteria = $controller->get_definition(true)->matrix_criteria;
        [$first, $second] = array_keys($criteria);

        $instance = $controller->create_instance($user->id, 1);
        $instance->update(['criteria' => [
            $first => ['levelid' => array_key_first($criteria[$first]['levels']), 'remark' => 'With level'],
            $second => ['remark' => 'Without level'],
        ]]);
        provider::export_gradingform_instance_data($modulecontext, $instance->get_id(), ['Test']);
        $data = (array) writer::with_context($modulecontext)->get_data(['Test', 'Grading form', $instance->get_id()]);

        $this->assertSame(['With level', 'Without level'], array_column($data, 'remark'));
        $this->assertNotNull($data[0]->score);
        $this->assertNull($data[1]->score);
    }

    /**
     * Test the deletion of matrix user information via the instance ID.
     */
    public function test_delete_gradingform_for_instances(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $module = $this->getDataGenerator()->create_module('assign', ['course' => $course]);
        $modulecontext = context_module::instance($module->cmid);
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        // Generate a test matrix and get its controller.
        $controller = $this->get_test_matrix($modulecontext, 'assign', 'submissions');

        // In the situation of mod_assign this would be the id from assign_grades.
        $itemid = 1;
        $instance = $controller->create_instance($user->id, $itemid);

        $data = $this->get_test_form_data(
            $controller,
            $itemid,
            1,
            'This user made several mistakes.',
            0,
            'Please add more pictures.'
        );

        // Update this instance with data.
        $instance->update($data);

        // Second instance.
        $itemid = 2;
        $instance = $controller->create_instance($user->id, $itemid);

        $data = $this->get_test_form_data(
            $controller,
            $itemid,
            0,
            'Too many mistakes. Please try again.',
            2,
            'Great number of pictures. Well done.'
        );

        // Update this instance with data.
        $instance->update($data);

        // Check how many records we have in the fillings table.
        $records = $DB->get_records('gradingform_matrix_fillings');
        $this->assertCount(4, $records);
        // Let's delete one of the instances (the last one would be the easiest).
        provider::delete_gradingform_for_instances([$instance->get_id()]);
        $records = $DB->get_records('gradingform_matrix_fillings');
        $this->assertCount(2, $records);
        foreach ($records as $record) {
            $this->assertNotEquals($instance->get_id(), $record->instanceid);
        }
    }

    /**
     * Generate a matrix controller with sample data required for testing of this class.
     *
     * @param context_module $context
     * @param string $component
     * @param string $area
     * @return gradingform_matrix_controller
     */
    protected function get_test_matrix(context_module $context, string $component, string $area): gradingform_matrix_controller {
        $generator = \testing_util::get_data_generator();
        $matrixgenerator = $generator->get_plugin_generator('gradingform_matrix');

        return $matrixgenerator->get_test_matrix($context, $component, $area);
    }

    /**
     * Fetch a set of sample data.
     *
     * @param gradingform_matrix_controller $controller
     * @param int $itemid
     * @param float $spellingscore
     * @param string $spellingremark
     * @param float $picturescore
     * @param string $pictureremark
     * @return array
     */
    protected function get_test_form_data(
        gradingform_matrix_controller $controller,
        int $itemid,
        float $spellingscore,
        string $spellingremark,
        float $picturescore,
        string $pictureremark
    ): array {
        $generator = \testing_util::get_data_generator();
        $matrixgenerator = $generator->get_plugin_generator('gradingform_matrix');

        return $matrixgenerator->get_test_form_data(
            $controller,
            $itemid,
            $spellingscore,
            $spellingremark,
            $picturescore,
            $pictureremark
        );
    }
}
