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

/**
 * The kinds of column in the grading results, and which of them the current user has hidden.
 *
 * One choice for all forms, kept as a user preference. It holds the hidden kinds, so that a new kind is shown at first.
 * This is only for a tidier table: it doesn't keep anything from anyone.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class results_columns {
    /** Name of the user preference, a comma-separated list of hidden kinds. */
    public const PREFERENCE = 'gradingform_matrix_results_hidden';

    /** The kinds, in the order of the table. The name of the person is always shown, so it isn't one. */
    public const KINDS = [
        'identity', 'groups', 'grader', 'timemodified', 'status', 'level', 'points', 'remark', 'total', 'grade',
    ];

    /**
     * Returns the kinds that the current user has hidden.
     *
     * @return string[]
     */
    public static function hidden(): array {
        return array_values(array_intersect(self::KINDS, explode(',', get_user_preferences(self::PREFERENCE, ''))));
    }

    /**
     * Saves the current user's choice.
     *
     * @param string[] $offered the kinds the user could choose from; the others stay as they were
     * @param string[] $shown the kinds that the user chose
     */
    public static function save(array $offered, array $shown): void {
        $hidden = array_merge(array_diff(self::hidden(), $offered), array_diff($offered, $shown));
        // Null removes the preference.
        set_user_preference(self::PREFERENCE, implode(',', array_intersect(self::KINDS, $hidden)) ?: null);
    }

    /**
     * Returns the name of a kind.
     *
     * @param string $kind
     * @return string
     */
    public static function name(string $kind): string {
        return match ($kind) {
            'groups' => get_string('groups'),
            'identity', 'level', 'points', 'remark' => get_string("resultscolumns{$kind}", 'gradingform_matrix'),
            default => get_string("results{$kind}", 'gradingform_matrix'),
        };
    }
}
