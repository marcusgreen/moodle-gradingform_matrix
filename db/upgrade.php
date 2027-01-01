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
 * This file keeps track of upgrades to plugin gradingform_matrix
 *
 * @package    gradingform_matrix
 * @copyright  2011 David Mudrak <david@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Keeps track or matrix plugin upgrade path
 *
 * @param int $oldversion the DB version of currently installed plugin
 * @return bool true
 */
function xmldb_gradingform_matrix_upgrade($oldversion) {
    global $DB;

    // Automatically generated Moodle v4.4.0 release upgrade line.
    // Put any upgrade step following this.

    // Automatically generated Moodle v4.5.0 release upgrade line.
    // Put any upgrade step following this.

    // Automatically generated Moodle v5.0.0 release upgrade line.
    // Put any upgrade step following this.

    // Automatically generated Moodle v5.1.0 release upgrade line.
    // Put any upgrade step following this.

    if ($oldversion < 2026111800) {
        // Criteria and levels are written in Markdown but were stored as Moodle format.
        $DB->set_field('gradingform_matrix_criteria', 'descriptionformat', FORMAT_MARKDOWN);
        $DB->set_field('gradingform_matrix_levels', 'definitionformat', FORMAT_MARKDOWN);
        upgrade_plugin_savepoint(true, 2026111800, 'gradingform', 'matrix');
    }

    if ($oldversion < 2027010102) {
        // Frequently used comments.
        $table = new xmldb_table('gradingform_matrix_comments');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('definitionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('description', XMLDB_TYPE_TEXT);
        $table->add_field('descriptionformat', XMLDB_TYPE_INTEGER, '2');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('fk_definitionid', XMLDB_KEY_FOREIGN, ['definitionid'], 'grading_definitions', ['id']);
        if (!$DB->get_manager()->table_exists($table)) {
            $DB->get_manager()->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2027010102, 'gradingform', 'matrix');
    }

    if ($oldversion < 2027010105) {
        // The results page is now a separate plugin, report_criteriagrades. Remove which columns users had hidden, and
        // the records and saved filters of the old report.
        $DB->delete_records('user_preferences', ['name' => 'gradingform_matrix_results_hidden']);
        $source = 'gradingform_matrix\\reportbuilder\\local\\systemreports\\results';
        $reportids = $DB->get_fieldset('reportbuilder_report', 'id', ['source' => $source]);
        $DB->delete_records_list('reportbuilder_user_filter', 'reportid', $reportids);
        $DB->delete_records_list('reportbuilder_report', 'id', $reportids);
        upgrade_plugin_savepoint(true, 2027010105, 'gradingform', 'matrix');
    }

    return true;
}
