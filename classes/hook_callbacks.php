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

use core\hook\output\before_http_headers;
use moodle_page;
use moodle_url;
use navigation_node;

/**
 * Hook callbacks.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Adds a link to the grading results to the menu of an activity that is graded with Matrix.
     *
     * Core only lets report plugins add to an activity's menu (extend_navigation_module), and its hook for the
     * menu runs on course pages only. This hook runs just before the theme builds the menu from the settings navigation.
     *
     * @param before_http_headers $hook
     */
    public static function add_results_link(before_http_headers $hook): void {
        global $PAGE;
        if (!during_initial_install()) {
            self::extend_activity_menu($PAGE);
        }
    }

    /**
     * Adds the link to a page's settings navigation.
     *
     * Runs on every page, so it leaves as early as it can.
     *
     * @param moodle_page $page
     */
    public static function extend_activity_menu(moodle_page $page): void {
        global $DB;
        if (
            !$page->cm || !$page->has_secondary_navigation() || $page->context->contextlevel != CONTEXT_MODULE
                || !has_capability('moodle/grade:viewall', $page->context)
        ) {
            return;
        }
        $areaids = $DB->get_fieldset_sql(
            "SELECT a.id
               FROM {grading_areas} a
               JOIN {grading_definitions} d ON d.areaid = a.id AND d.method = a.activemethod
              WHERE a.contextid = :contextid AND a.activemethod = :method
           ORDER BY a.id",
            ['contextid' => $page->context->id, 'method' => 'matrix']
        );
        $menu = $areaids ? $page->settingsnav->find('modulesettings', navigation_node::TYPE_SETTING) : false;
        if (!$menu) {
            return;
        }
        foreach ($areaids as $areaid) {
            $menu->add(
                get_string('results', 'gradingform_matrix'),
                new moodle_url('/grade/grading/form/matrix/results.php', ['areaid' => $areaid]),
                navigation_node::TYPE_SETTING,
                null,
                'gradingform_matrix_results' . $areaid
            );
        }
    }
}
