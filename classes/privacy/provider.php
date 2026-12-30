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
 * Privacy class for requesting user data.
 *
 * @package    gradingform_matrix
 * @copyright  2018 Sara Arjona <sara@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace gradingform_matrix\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;
use gradingform_matrix\local\results_columns;

/**
 * Privacy class for requesting user data.
 *
 * @copyright  2018 Sara Arjona <sara@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_grading\privacy\gradingform_provider_v2,
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Returns meta data about this system.
     *
     * @param  collection $collection The initialised collection to add items to.
     * @return collection A listing of user data stored through this system.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('gradingform_matrix_fillings', [
            'instanceid' => 'privacy:metadata:instanceid',
            'criterionid' => 'privacy:metadata:criterionid',
            'levelid' => 'privacy:metadata:levelid',
            'remark' => 'privacy:metadata:remark',
        ], 'privacy:metadata:fillingssummary');
        // With the core AI subsystem, core_ai declares what it sends; the other backends send the prompt themselves.
        $collection->add_external_location_link('aiprovider', [
            'prompt' => 'privacy:metadata:aiprovider:prompt',
        ], 'privacy:metadata:aiprovider');
        $collection->add_user_preference(results_columns::PREFERENCE, 'privacy:metadata:preference:resultshidden');
        return $collection;
    }

    /**
     * Export the user's preferences.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        $hidden = get_user_preferences(results_columns::PREFERENCE, null, $userid);
        if ($hidden !== null) {
            writer::export_user_preference(
                'gradingform_matrix',
                results_columns::PREFERENCE,
                $hidden,
                get_string('privacy:metadata:preference:resultshidden', 'gradingform_matrix')
            );
        }
    }

    /**
     * Export user data relating to an instance ID.
     *
     * @param  \context $context Context to use with the export writer.
     * @param  int $instanceid The instance ID to export data for.
     * @param  array $subcontext The directory to export this data to.
     */
    public static function export_gradingform_instance_data(\context $context, int $instanceid, array $subcontext) {
        global $DB;
        // One record per criterion. Descriptions need not be unique, and a criterion may have a remark but no level.
        $params = ['instanceid' => $instanceid];
        $sql = "SELECT rf.id, rc.description, rl.definition, rl.score, rf.remark
                  FROM {gradingform_matrix_fillings} rf
                  JOIN {gradingform_matrix_criteria} rc ON rc.id = rf.criterionid
             LEFT JOIN {gradingform_matrix_levels} rl ON rf.levelid = rl.id
                 WHERE rf.instanceid = :instanceid
              ORDER BY rc.sortorder, rf.id";
        $records = $DB->get_records_sql($sql, $params);
        if ($records) {
            $records = array_values($records);
            foreach ($records as $record) {
                unset($record->id);
            }
            $subcontext = array_merge($subcontext, [get_string('gradingform', 'gradingform_matrix'), $instanceid]);
            writer::with_context($context)->export_data($subcontext, (object) $records);
        }
    }

    /**
     * Deletes all user data related to the provided instance IDs.
     *
     * @param  array  $instanceids The instance IDs to delete information from.
     */
    public static function delete_gradingform_for_instances(array $instanceids) {
        global $DB;
        $DB->delete_records_list('gradingform_matrix_fillings', 'instanceid', $instanceids);
    }
}
