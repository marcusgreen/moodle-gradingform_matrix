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

namespace gradingform_matrix\local;

use local_gradinglib\ai\form;
use local_gradinglib\method_settings;

/**
 * Tests for the site settings of the plugin.
 *
 * @package    gradingform_matrix
 * @category   test
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(layout_settings::class)]
final class settings_test extends \advanced_testcase {
    /**
     * The settings on the plugin's page in Site administration.
     *
     * @return \admin_setting[] keyed by name of the setting
     */
    protected function settings(): array {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        // Only this part of the admin tree, as settings of other plugins on the site could break the test.
        $admin = new \admin_root(true);
        $admin->add('root', new \admin_category('grades', 'Grades'));
        method_settings::add_pages($admin);
        $page = $admin->locate(method_settings::section('matrix'));
        $this->assertInstanceOf(\admin_settingpage::class, $page);
        $settings = [];
        foreach ($page->settings as $setting) {
            $this->assertSame('gradingform_matrix', $setting->plugin);
            $settings[$setting->name] = $setting;
        }
        return $settings;
    }

    public function test_settings_are_in_site_administration(): void {
        $this->assertSame(['enableai', 'stacknarrow'], array_keys($this->settings()));
    }

    public function test_code_treats_a_setting_without_a_value_as_its_default(): void {
        $this->resetAfterTest();
        unset_config('enableai', 'gradingform_matrix');
        unset_config('stacknarrow', 'gradingform_matrix');
        // The defaults in settings.php.
        $this->assertFalse(form::enabled('gradingform_matrix'));
        $this->assertTrue(layout_settings::stack_narrow());
    }

    public function test_saved_values_are_used(): void {
        $settings = $this->settings();
        foreach ([true, false] as $value) {
            $this->assertSame('', $settings['enableai']->write_setting((string)(int)$value));
            $this->assertSame('', $settings['stacknarrow']->write_setting((string)(int)$value));
            $this->assertSame($value, form::enabled('gradingform_matrix'));
            $this->assertSame($value, layout_settings::stack_narrow());
        }
    }
}
