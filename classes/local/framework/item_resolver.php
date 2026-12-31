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

namespace gradingform_matrix\local\framework;

/**
 * Finds the user each graded item belongs to, and what the current user may know about them.
 *
 * Core stores an item id for each grading instance, and what it points at depends on the
 * activity: in an assignment it is an assign_grades id, in a forum a forum_grades id. Core
 * has no API for this, so the known areas are listed here. Add an area by extending
 * {@see TABLES} in a subclass.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class item_resolver {
    /** Grade table, with id and userid fields, for each "component/area". */
    protected const TABLES = [
        'mod_assign/submissions' => 'assign_grades',
        'mod_forum/forum' => 'forum_grades',
    ];

    /** @var \stdClass|null|false the activity, null if there is none, false until loaded */
    private \stdClass|null|false $cm = false;

    /**
     * Constructor.
     *
     * @param string $component the grading area's component, for example mod_assign
     * @param string $area the grading area's name, for example submissions
     * @param \context $context the grading area's context, which decides whose results the current user may see
     */
    public function __construct(
        /** @var string the grading area's component */
        protected readonly string $component,
        /** @var string the grading area's name */
        protected readonly string $area,
        /** @var \context the grading area's context */
        protected readonly \context $context,
    ) {
    }

    /**
     * Whether items in this area can be matched to users.
     *
     * @return bool
     */
    public function is_supported(): bool {
        return $this->table() !== null;
    }

    /**
     * Returns the join to the table that holds the user each item belongs to, in its userid field.
     *
     * @param string $itemfield SQL of the item id
     * @param string $alias alias for the joined table
     * @return string|null null for an unsupported area
     */
    public function grade_join(string $itemfield, string $alias): ?string {
        $table = $this->table();
        return $table === null ? null : "LEFT JOIN {{$table}} {$alias} ON {$alias}.id = {$itemfield}";
    }

    /**
     * Whether the graded users must stay anonymous to the current user, as in an assignment with anonymous submissions.
     *
     * Follows the assignment's grading table: names are hidden until identities are revealed, except from people
     * who can view them.
     *
     * @return bool
     */
    public function is_anonymous(): bool {
        global $DB;
        $cm = $this->course_module();
        if ($this->component !== 'mod_assign' || !$cm || has_capability('mod/assign:viewblinddetails', $this->context)) {
            return false;
        }
        return $DB->record_exists('assign', ['id' => $cm->instance, 'blindmarking' => 1, 'revealidentities' => 0]);
    }

    /**
     * Returns the join to the table that has the number of each anonymous user in its id field.
     *
     * Numbers are given out first to those users who have none. Core does that at random, so they say nothing about
     * who the users are.
     *
     * @param int[] $userids the users who need a number
     * @param string $userfield SQL of the user id
     * @param string $alias alias for the joined table
     * @return string
     */
    public function anonymous_join(array $userids, string $userfield, string $alias): string {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $assignid = (int)$this->course_module()->instance;
        $numbered = fn(): array => $DB->get_fieldset_select('assign_user_mapping', 'userid', 'assignment = ?', [$assignid]);
        // The first call numbers everyone enrolled, so that usually leaves nobody.
        while ($missing = array_diff($userids, $numbered())) {
            \assign::get_uniqueid_for_user_static($assignid, reset($missing));
        }
        return "LEFT JOIN {assign_user_mapping} {$alias} ON {$alias}.userid = {$userfield} AND {$alias}.assignment = {$assignid}";
    }

    /**
     * Returns the name of an anonymous user, such as "Participant 12".
     *
     * @param int $number
     * @return string
     */
    public function anonymous_name(int $number): string {
        return get_string('hiddenuser', 'assign') . $number;
    }

    /**
     * Returns the activity's groups that the current user may see.
     *
     * @return string[] group id => name as HTML
     */
    public function groups(): array {
        $cm = $this->course_module();
        $groups = $cm ? groups_get_activity_allowed_groups($cm) : [];
        return array_map(fn($group) => format_string($group->name, true, ['context' => $this->context]), $groups);
    }

    /**
     * Returns the groups of each user.
     *
     * @param int[] $groupids the groups to look in
     * @return array[] user id => [group id => true]
     */
    public function groups_by_user(array $groupids): array {
        global $DB;
        $members = [];
        $recordset = $DB->get_recordset_list('groups_members', 'groupid', $groupids, '', 'userid, groupid');
        foreach ($recordset as $member) {
            $members[$member->userid][$member->groupid] = true;
        }
        $recordset->close();
        return $members;
    }

    /**
     * Whether the people who can be graded in this area are known, graded or not.
     *
     * @return bool
     */
    public function has_participants(): bool {
        return $this->component === 'mod_assign' && $this->is_supported() && $this->course_module();
    }

    /**
     * Returns the users whom the current user could grade, whether they are graded or not.
     *
     * Follows the assignment's grading table, including marking allocation and access restrictions, but not groups:
     * see {@see visible_user_ids()}.
     *
     * @return int[] user ids
     */
    public function participant_ids(): array {
        global $CFG;
        if (!$this->has_participants()) {
            return [];
        }
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $assign = new \assign($this->context, null, null);
        return array_map('intval', array_keys($assign->list_participants(0, true)));
    }

    /**
     * Returns about how many participants there are, without loading them.
     *
     * @return int
     */
    public function count_participants(): int {
        return $this->has_participants() ? count_enrolled_users($this->context, 'mod/assign:submit') : 0;
    }

    /**
     * Returns the users whose results the current user may see, when separate groups limit them.
     *
     * @return int[]|null user ids, or null when there is no limit
     */
    public function visible_user_ids(): ?array {
        global $DB;
        $cm = $this->course_module();
        if (
            !$cm || groups_get_activity_groupmode($cm) != SEPARATEGROUPS
                || has_capability('moodle/site:accessallgroups', $this->context)
        ) {
            return null;
        }
        $groups = groups_get_activity_allowed_groups($cm);
        if (!$groups) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($groups));
        return array_map('intval', $DB->get_fieldset_select('groups_members', 'DISTINCT userid', "groupid $insql", $params));
    }

    /**
     * Returns the activity the grading area belongs to.
     *
     * @return \stdClass|null null when the area is not in an activity
     */
    protected function course_module(): ?\stdClass {
        if ($this->cm === false) {
            $this->cm = $this->context->contextlevel == CONTEXT_MODULE
                ? get_coursemodule_from_id('', $this->context->instanceid, 0, false, MUST_EXIST)
                : null;
        }
        return $this->cm;
    }

    /**
     * Returns the grade table for this area.
     *
     * @return string|null
     */
    protected function table(): ?string {
        return static::TABLES[$this->component . '/' . $this->area] ?? null;
    }
}
