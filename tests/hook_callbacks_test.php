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

/**
 * Tests for the hook callbacks.
 *
 * @package    gradingform_matrix
 * @category   test
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
final class hook_callbacks_test extends \advanced_testcase {
    /**
     * Returns the menu links to results on the activity's page, for the current user.
     *
     * @param \stdClass $module
     * @return string[]
     */
    private function links(\stdClass $module): array {
        global $PAGE;
        // The navigation reads the global page.
        $PAGE = new \moodle_page();
        [$course, $cm] = get_course_and_cm_from_cmid($module->cmid);
        $PAGE->set_cm($cm, $course);
        $PAGE->set_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]);
        hook_callbacks::extend_activity_menu($PAGE);
        $links = [];
        foreach ($PAGE->secondarynav->get_children_key_list() as $key) {
            if (str_starts_with((string)$key, 'gradingform_matrix_results')) {
                $links[] = $PAGE->secondarynav->get($key)->action->out(false);
            }
        }
        return $links;
    }

    public function test_link_in_activity_menu(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $assign = $generator->create_module('assign', ['course' => $course->id]);
        $other = $generator->create_module('assign', ['course' => $course->id]);
        $this->setAdminUser();
        $controller = $generator->get_plugin_generator('gradingform_matrix')->create_instance(
            context_module::instance($assign->cmid),
            'mod_assign',
            'submissions',
            'Essay',
            'Description',
            ['Spelling' => ['Poor' => 0, 'Good' => 2]]
        );
        $area = ['id' => $controller->get_areaid()];
        $DB->set_field('grading_areas', 'activemethod', 'matrix', $area);
        $url = new \moodle_url('/grade/grading/form/matrix/results.php', ['areaid' => $area['id']]);

        // Non-editing teachers can't open the form's editing page, which has the other link.
        $this->setUser($generator->create_and_enrol($course, 'teacher'));
        $this->assertSame([$url->out(false)], $this->links($assign));
        $this->assertSame([], $this->links($other));

        $this->setUser($generator->create_and_enrol($course, 'student'));
        $this->assertSame([], $this->links($assign));

        $this->setAdminUser();
        $DB->set_field('grading_areas', 'activemethod', 'rubric', $area);
        $this->assertSame([], $this->links($assign));
    }

    public function test_pages_without_an_activity(): void {
        global $DB, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/');
        $reads = $DB->perf_get_reads();
        hook_callbacks::extend_activity_menu($PAGE);
        $this->assertSame($reads, $DB->perf_get_reads());
    }
}
