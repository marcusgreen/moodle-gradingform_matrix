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
use gradingform_controller;
use gradingform_matrix_controller;
use local_gradinglib\change_level;
use tests\gradingform_matrix\generator\{criterion, matrix};

/**
 * Tests for the frequently used comments of a form.
 *
 * @package    gradingform_matrix
 * @category   test
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(gradingform_matrix_controller::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\gradingform_matrix_renderer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\MoodleQuickForm_matrixeditor::class)]
final class comments_test extends \advanced_testcase {
    /** @var string[] comments with characters that are easily damaged */
    private const COMMENTS = ['**Name** your source & its "date".', "Two\nlines <b>"];

    /** @var \stdClass the course */
    private \stdClass $course;

    #[\Override]
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/grade/grading/lib.php');
        require_once($CFG->dirroot . '/grade/grading/form/matrix/lib.php');
        require_once($CFG->dirroot . '/grade/grading/form/matrix/edit_form.php');
    }

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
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
     * Creates a form with comments.
     *
     * @param string[]|null $comments null to leave them out of the saved data
     * @return gradingform_matrix_controller
     */
    private function create_form(?array $comments = self::COMMENTS): gradingform_matrix_controller {
        $this->getDataGenerator()->get_plugin_generator('gradingform_matrix');
        $matrix = new matrix('Form', 'Description');
        $matrix->add_criteria(new criterion('Criterion', ['Low' => 0, 'High' => 1]));
        $definition = $matrix->get_definition();
        $definition->status = gradingform_controller::DEFINITION_STATUS_READY;
        foreach ($comments ?? [] as $i => $text) {
            $definition->matrix['comments']['NEWID' . ($i + 1)] = ['description' => $text];
        }
        $controller = $this->new_controller();
        $controller->update_definition($definition);
        return $controller;
    }

    /**
     * Returns the stored comments in order.
     *
     * @param gradingform_matrix_controller $controller
     * @return string[]
     */
    private function stored(gradingform_matrix_controller $controller): array {
        return array_column($controller->get_definition(true)->matrix_comments, 'description');
    }

    public function test_save_and_edit(): void {
        $controller = $this->create_form(['One', '  ', 'Two', 'Three']);
        $this->assertSame(['One', 'Two', 'Three'], $this->stored($controller));

        // Move the last to the top, change one, empty one and add one.
        $definition = $controller->get_definition_for_editing();
        [$one, $two, $three] = array_keys($definition->matrix['comments']);
        $definition->matrix['comments'] = [
            $three => ['description' => 'Three'],
            $one => ['description' => 'One, changed'],
            $two => ['description' => ''],
            'NEWID1' => ['description' => 'Four'],
        ];
        $controller->update_definition($definition);
        $this->assertSame(['Three', 'One, changed', 'Four'], $this->stored($controller));
        $this->assertSame([$three, $one], array_slice(array_keys($controller->get_definition()->matrix_comments), 0, 2));

        // Data without comments, for example from the AI assistant, leaves them alone. An empty list deletes them.
        $definition = $controller->get_definition_for_editing();
        unset($definition->matrix['comments']);
        $controller->update_definition($definition);
        $this->assertCount(3, $this->stored($controller));
        $definition->matrix['comments'] = [];
        $controller->update_definition($definition);
        $this->assertSame([], $this->stored($controller));
    }

    public function test_changed_comments_never_ask_for_regrading(): void {
        global $DB;
        $controller = $this->create_form();
        // Saving once as the editor does fills in what the generator leaves out.
        $controller->update_definition($controller->get_definition_for_editing());
        $definition = $controller->get_definition_for_editing();
        $this->assertSame(change_level::NONE->value, $controller->update_or_check_matrix($definition));
        $DB->set_field('grading_definitions', 'timemodified', 1, ['id' => $definition->id]);

        $definition->matrix['comments'] = ['NEWID1' => ['description' => 'New']];
        $this->assertSame(change_level::NONE->value, $controller->update_or_check_matrix($definition));
        $this->assertSame(self::COMMENTS, $this->stored($controller));
        $controller->update_definition($definition);
        $this->assertSame(['New'], $this->stored($controller));
        $this->assertGreaterThan(1, $controller->get_definition()->timemodified);
    }

    public function test_comment_of_another_form_is_refused(): void {
        $other = array_key_first($this->create_form()->get_definition()->matrix_comments);
        $controller = $this->create_form(['Mine']);
        $definition = $controller->get_definition_for_editing();
        $definition->matrix['comments'][$other] = ['description' => 'Changed'];
        $this->expectException(\moodle_exception::class);
        $controller->update_definition($definition);
    }

    public function test_copy(): void {
        $target = $this->new_controller();
        $target->update_definition($this->create_form()->get_definition_copy($target));
        $this->assertSame(self::COMMENTS, $this->stored($target));
    }

    public function test_export_and_import(): void {
        $source = $this->create_form();
        $json = $source->export_definition();
        $target = $this->create_form(['Replaced']);
        $target->import_definition($target->definition_importer()->from_json($json), 'Imported');
        $this->assertSame(self::COMMENTS, $this->stored($target));

        // An export from before there were comments keeps the ones in the form.
        $data = json_decode($json, true);
        unset($data['comments']);
        $target = $this->create_form(['Kept']);
        $target->import_definition($target->definition_importer()->from_json(json_encode($data)), 'Imported');
        $this->assertSame(['Kept'], $this->stored($target));

        $data['comments'] = [['not a text']];
        $this->expectExceptionMessage(get_string('importerrorstructure', 'gradingform_matrix'));
        $target->definition_importer()->from_json(json_encode($data));
    }

    public function test_backup_and_restore(): void {
        $cmid = $this->create_form()->get_context()->instanceid;
        $actions = \core_courseformat\formatactions::cm($this->course);
        // Moodle 5.1 only has duplicate_module(), which is deprecated from 5.2.
        $copy = method_exists($actions, 'duplicate')
            ? $actions->duplicate($cmid)
            : duplicate_module($this->course, get_fast_modinfo($this->course)->get_cm($cmid));
        $manager = get_grading_manager(context_module::instance($copy->id), 'mod_assign', 'submissions');
        $this->assertSame(self::COMMENTS, $this->stored($manager->get_controller('matrix')));
    }

    public function test_delete(): void {
        global $DB;
        $kept = $this->create_form(['Kept']);
        $controller = $this->create_form();
        $controller->delete_definition();
        $this->assertSame(['Kept'], $DB->get_fieldset_select('gradingform_matrix_comments', 'description', ''));
        $this->assertSame(['Kept'], $this->stored($kept));
    }

    /**
     * Who sees the comments, in each way of showing the form.
     */
    public function test_only_graders_and_managers_see_them(): void {
        global $PAGE;
        $PAGE->set_url('/');
        $definition = $this->create_form(['Good use of evidence.'])->get_definition();
        $options = gradingform_matrix_controller::get_default_options();
        $render = fn(int $mode, array $options) => $PAGE->get_renderer('gradingform_matrix')
            ->display_matrix($definition->matrix_criteria, $options, $mode, 'm', null, $definition->matrix_comments);

        $shown = [
            gradingform_matrix_controller::DISPLAY_EDIT_FULL,
            gradingform_matrix_controller::DISPLAY_EDIT_FROZEN,
            gradingform_matrix_controller::DISPLAY_PREVIEW,
            gradingform_matrix_controller::DISPLAY_EVAL,
        ];
        for ($mode = 1; $mode <= 8; $mode++) {
            $html = $render($mode, $options);
            $this->assertSame(in_array($mode, $shown), str_contains($html, 'Good use of evidence.'), "Mode $mode");
            $this->assertSame(
                $mode === gradingform_matrix_controller::DISPLAY_EVAL,
                str_contains($html, 'local_gradinglib-opencomments'),
                "Button in mode $mode"
            );
        }

        // Without remarks there is nowhere to put a comment.
        $html = $render(gradingform_matrix_controller::DISPLAY_EVAL, ['enableremarks' => 0] + $options);
        $this->assertStringNotContainsString('Good use of evidence.', $html);
        $this->assertStringNotContainsString('local_gradinglib-opencomments', $html);
    }

    /**
     * Core's web service gives a student everything that the controller describes, so the comments must not be in it.
     */
    public function test_web_service_leaves_them_out(): void {
        $this->assertSame(['matrix_criteria'], array_keys(gradingform_matrix_controller::get_external_definition_details()));
    }

    /**
     * The buttons of the list without JavaScript.
     */
    public function test_buttons_without_javascript(): void {
        $submit = function (array $comments): array {
            $element = new \MoodleQuickForm_matrixeditor('matrix');
            $values = ['matrix' => ['criteria' => [], 'comments' => $comments]];
            $pressed = $element->non_js_button_pressed($values['matrix']);
            $element = new \MoodleQuickForm_matrixeditor('matrix');
            return [$pressed, array_map(fn($c) => $c['description'], $element->exportValue($values)['comments'])];
        };
        $a = ['description' => 'A'];
        $b = ['description' => 'B'];
        $this->assertSame([false, [5 => 'A', 'NEWID1' => 'B']], $submit([5 => $a, 'NEWID1' => $b]));
        $this->assertSame(
            [true, [5 => 'A', 'NEWID1' => 'B', 'NEWID2' => '']],
            $submit([5 => $a, 'NEWID1' => $b, 'addcomment' => 1])
        );
        $this->assertSame([true, ['NEWID1' => 'B']], $submit([5 => $a + ['delete' => 1], 'NEWID1' => $b]));
        $this->assertSame([true, ['NEWID1' => 'B', 5 => 'A']], $submit([5 => $a + ['movedown' => 1], 'NEWID1' => $b]));
        $this->assertSame([true, ['NEWID1' => 'B', 5 => 'A']], $submit([5 => $a, 'NEWID1' => $b + ['moveup' => 1]]));
        $this->assertSame([true, [5 => 'A', 'NEWID1' => 'B']], $submit([5 => $a + ['moveup' => 1], 'NEWID1' => $b]));
        $this->assertSame([false, []], $submit([5 => 'not an array', 6 => ['description' => ['x']]]));
    }
}
