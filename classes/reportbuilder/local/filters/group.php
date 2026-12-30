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

namespace gradingform_matrix\reportbuilder\local\filters;

use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\database;

/**
 * Filters people by group. The filter's field is a user id, and its options are group ids and perhaps NO_GROUP.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class group extends select {
    /** @var int option for people in none of the groups */
    public const NO_GROUP = 0;

    /**
     * Returns the options. Unlike core, doesn't keep them for the request, because they differ between activities.
     *
     * @return array
     */
    protected function get_select_options(): array {
        return (array)$this->filter->get_options();
    }

    /**
     * Returns the filter's SQL. People can be in several groups.
     *
     * @param array $values
     * @return array [string $sql, array $params]
     */
    public function get_sql_filter(array $values): array {
        global $DB;
        $operator = (int)($values["{$this->name}_operator"] ?? self::ANY_VALUE);
        $value = $values["{$this->name}_value"] ?? null;
        $options = $this->get_select_options();
        // A saved group may have been deleted, or be hidden from this user now.
        if (!in_array($operator, [self::EQUAL_TO, self::NOT_EQUAL_TO]) || !is_numeric($value) || !isset($options[$value])) {
            return ['', []];
        }

        $nogroup = (int)$value === self::NO_GROUP;
        $groupids = $nogroup ? array_diff(array_keys($options), [self::NO_GROUP]) : [(int)$value];
        [$insql, $params] = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED, database::generate_param_name('_'));
        $not = $nogroup === ($operator === self::EQUAL_TO) ? 'NOT' : '';
        $sql = "{$this->filter->get_field_sql()} {$not} IN (
            SELECT gm.userid
              FROM {groups_members} gm
             WHERE gm.groupid {$insql})";
        return [$sql, $this->filter->get_field_params() + $params];
    }
}
