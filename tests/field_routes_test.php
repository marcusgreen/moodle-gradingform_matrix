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

namespace gradingform_matrix;

use context_module;
use gradingform_matrix_controller;
use tests\gradingform_matrix\generator\{criterion, matrix};

/**
 * Checks that every stored field of a criterion and a level survives each way a form is saved or copied.
 *
 * The fields are read from the database, so a new column is covered without changing this test.
 * If it fails after you added a column, see "Adding a field to a criterion or level" in AGENTS.md.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(gradingform_matrix_controller::class)]
final class field_routes_test extends \advanced_testcase {
    /** @var string[] columns that link records, which differ in each copy */
    private const KEYS = ['id', 'definitionid', 'criterionid'];

    /** @var \stdClass the course */
    private \stdClass $course;

    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        require_once($CFG->dirroot . '/grade/grading/form/matrix/lib.php');
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
    }

    /**
     * Returns a value for each column of a table, without the keys.
     *
     * @param string $table
     * @param int $number gives a different set of values for each number
     * @param array $fixed values for columns that can't hold just anything
     * @return array
     */
    private function values(string $table, int $number, array $fixed): array {
        global $DB;
        $values = [];
        foreach ($DB->get_columns($table) as $name => $column) {
            if (!in_array($name, self::KEYS)) {
                $isnumber = in_array($column->meta_type, ['I', 'N', 'F', 'L']);
                $values[$name] = $fixed[$name] ?? ($isnumber ? $number : "$name $number");
            }
        }
        return $values;
    }

    /**
     * Returns the values of the criterion.
     *
     * @param int $number
     * @return array
     */
    private function criterion_values(int $number): array {
        return $this->values('gradingform_matrix_criteria', $number, ['sortorder' => 1, 'descriptionformat' => FORMAT_MARKDOWN]);
    }

    /**
     * Returns the values of the highest level.
     *
     * @param int $number
     * @return array
     */
    private function level_values(int $number): array {
        return $this->values('gradingform_matrix_levels', $number, ['definitionformat' => FORMAT_MARKDOWN]);
    }

    /**
     * Returns the controller of a new assignment.
     *
     * @return gradingform_matrix_controller
     */
    private function new_controller(): gradingform_matrix_controller {
        $assign = $this->getDataGenerator()->create_module('assign', ['course' => $this->course]);
        $manager = get_grading_manager(context_module::instance($assign->cmid), 'mod_assign', 'submissions');
        $manager->set_active_method('matrix');
        return $manager->get_controller('matrix');
    }

    /**
     * Creates a form with one criterion, which has a value in every field.
     *
     * @return gradingform_matrix_controller
     */
    private function create_form(): gradingform_matrix_controller {
        $this->getDataGenerator()->get_plugin_generator('gradingform_matrix');
        $matrix = new matrix('Form', 'Description');
        $matrix->add_criteria(new criterion('Criterion', ['Low' => 0, 'High' => 1]));
        $definition = $matrix->get_definition();
        $criterion =& $definition->matrix['criteria']['NEWID1'];
        $criterion = $this->criterion_values(3) + $criterion;
        $criterion['levels']['NEWID2'] = $this->level_values(3);

        $controller = $this->new_controller();
        $controller->update_definition($definition);
        return $controller;
    }

    /**
     * Asserts that the stored criterion and its highest level have the expected values.
     *
     * @param int $number the number the values were made with
     * @param gradingform_matrix_controller $controller
     */
    private function assert_stored(int $number, gradingform_matrix_controller $controller): void {
        global $DB;
        $definitionid = $controller->get_definition(true)->id;
        $criterion = $DB->get_record('gradingform_matrix_criteria', ['definitionid' => $definitionid], '*', MUST_EXIST);
        $levels = $DB->get_records('gradingform_matrix_levels', ['criterionid' => $criterion->id], 'score DESC');
        $this->assertCount(2, $levels);

        $keys = array_flip(self::KEYS);
        $this->assertEquals($this->criterion_values($number), array_diff_key((array)$criterion, $keys), 'Criterion fields');
        $this->assertEquals($this->level_values($number), array_diff_key((array)reset($levels), $keys), 'Level fields');
    }

    /**
     * A new form is saved with all its fields.
     */
    public function test_save(): void {
        $this->assert_stored(3, $this->create_form());
    }

    /**
     * A change to a single field is saved, for each field.
     */
    public function test_edit_each_field(): void {
        $controller = $this->create_form();
        foreach (['criterion' => $this->criterion_values(5), 'level' => $this->level_values(5)] as $type => $values) {
            foreach ($values as $name => $value) {
                $definition = $controller->get_definition_for_editing();
                $criterionid = array_key_first($definition->matrix['criteria']);
                $criterion =& $definition->matrix['criteria'][$criterionid];
                if ($type === 'criterion') {
                    $criterion[$name] = $value;
                } else {
                    $scores = array_column($criterion['levels'], 'score', 'id');
                    $criterion['levels'][array_search(max($scores), $scores)][$name] = $value;
                }
                unset($criterion);
                $controller->update_definition($definition);
            }
        }
        $this->assert_stored(5, $controller);
    }

    /**
     * Copying a form to another activity keeps all fields.
     */
    public function test_copy(): void {
        $target = $this->new_controller();
        $target->update_definition($this->create_form()->get_definition_copy($target));
        $this->assert_stored(3, $target);
    }

    /**
     * Exporting and importing a form keeps all fields.
     */
    public function test_export_and_import(): void {
        $source = $this->create_form();
        $target = $this->new_controller();
        $target->import_definition($source->definition_importer()->from_json($source->export_definition()), 'Imported');
        $this->assert_stored(3, $target);
    }

    /**
     * Backup and restore, here by duplicating the activity, keep all fields.
     */
    public function test_backup_and_restore(): void {
        $cmid = $this->create_form()->get_context()->instanceid;
        $actions = \core_courseformat\formatactions::cm($this->course);
        // Moodle 5.1 only has duplicate_module(), which is deprecated from 5.2.
        $copy = method_exists($actions, 'duplicate')
            ? $actions->duplicate($cmid)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($cmid));
        $manager = get_grading_manager(context_module::instance($copy->id), 'mod_assign', 'submissions');
        $this->assert_stored(3, $manager->get_controller('matrix'));
    }
}
