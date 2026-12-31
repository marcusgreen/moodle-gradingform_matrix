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

namespace gradingform_matrix\reportbuilder\local\systemreports;

use core_reportbuilder\local\entities\user;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use core_reportbuilder\system_report;
use gradingform_instance;
use gradingform_matrix\local\framework\item_resolver;
use gradingform_matrix\local\framework\level_sum_calculator;
use gradingform_matrix\local\results_columns;
use gradingform_matrix\reportbuilder\local\filters\group;
use gradingform_matrix_controller;
use gradingform_matrix_renderer;
use lang_string;

defined('MOODLE_INTERNAL') || die();

// Core doesn't load the grading classes when it reloads the table with AJAX.
global $CFG;
require_once($CFG->dirroot . '/grade/grading/form/lib.php');

/**
 * Grading results of one grading area: a row per graded item, with the level, points and remark for each criterion.
 *
 * Shows the instance that counts (active, or waiting for a regrade); drafts and history are left out. Core doesn't
 * store the grade a grading form gave, so the grade is a percentage of the maximum grade.
 *
 * Only shows what the current user may see, see {@see item_resolver}: with separate groups, the items of users in
 * their groups, and with anonymous submissions no names or identity fields, also not as a filter or sort order.
 *
 * The report is not marked as downloadable, because core's download removes text that looks like a tag, such as
 * "<section>", from remarks. {@see \gradingform_matrix\local\results_download} downloads it instead.
 *
 * The report's item id is the grading area, so each area has its own saved filters. Set the parameter 'forfile' when
 * the rows are for a file.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class results extends system_report {
    /** @var string entity name of the columns about the grading */
    private const ENTITY = 'result';

    /** @var int[] statuses of instances that count */
    private const STATUSES = [
        gradingform_instance::INSTANCE_STATUS_ACTIVE,
        gradingform_instance::INSTANCE_STATUS_NEEDUPDATE,
    ];

    /** @var int with more participants than this, the page only lists ungraded ones when asked */
    public const UNGRADED_LIMIT = 2000;

    /** @var int status of people without a grade from this form */
    private const STATUS_UNGRADED = -1;

    /** @var string SQL of the id of the user a row is about */
    private string $useridfield = 'ig.userid';

    /** @var string[] kinds of column this report can have, see {@see results_columns} */
    private array $kinds = [];

    /** @var gradingform_matrix_controller|null|false the area's controller, null if there is none, false until loaded */
    private gradingform_matrix_controller|null|false $controller = false;

    /**
     * Report name, used as the table's caption.
     *
     * @return string
     */
    public static function get_name(): string {
        return get_string('results', 'gradingform_matrix');
    }

    /**
     * Whether the current user may see the results.
     *
     * The area must belong to the context the capability is checked in.
     *
     * @return bool
     */
    protected function can_view(): bool {
        return $this->controller() !== null && has_capability('moodle/grade:viewall', $this->get_context());
    }

    /**
     * Returns the controller of the report's grading area.
     *
     * @return gradingform_matrix_controller|null null if the area is not in the report's context or has no form
     */
    private function controller(): ?gradingform_matrix_controller {
        global $CFG, $DB;
        if ($this->controller === false) {
            require_once($CFG->dirroot . '/grade/grading/lib.php');
            $this->controller = null;
            $area = ['id' => (int)$this->get_report_persistent()->get('itemid'), 'contextid' => $this->get_context()->id];
            if ($DB->record_exists('grading_areas', $area)) {
                $controller = get_grading_manager($area['id'])->get_controller('matrix');
                $this->controller = $controller->is_form_defined() ? $controller : null;
            }
        }
        return $this->controller;
    }

    /**
     * Whether the rows are for a file. Numbers are then left unformatted, and remarks have no line breaks.
     *
     * @return bool
     */
    private function for_file(): bool {
        return $this->get_parameter('forfile', false, PARAM_BOOL);
    }

    /**
     * Whether to list people who aren't graded with this form too. Only possible where the participants are known.
     *
     * @return bool
     */
    private function with_ungraded(): bool {
        return $this->get_parameter('ungraded', false, PARAM_BOOL) && $this->controller()->item_resolver()->has_participants();
    }

    /**
     * Returns the kinds of column that this report can have, hidden ones included.
     *
     * @return string[]
     */
    public function column_kinds(): array {
        return array_values(array_intersect(results_columns::KINDS, $this->kinds));
    }

    /**
     * Notes that the report can have a kind of column, and says whether to show it.
     *
     * @param string $kind
     * @return bool
     */
    private function register_kind(string $kind): bool {
        $this->kinds[] = $kind;
        return !in_array($kind, results_columns::hidden());
    }

    /**
     * Sets up the query, columns and filters.
     */
    protected function initialise(): void {
        global $PAGE;
        // Checked again by the parent, but only after this method has read the form.
        $this->require_can_view();
        // Text is formatted below. When the table is loaded with AJAX, core only sets the context later.
        $PAGE->set_context($this->get_context());

        $resolver = $this->controller()->item_resolver();
        if ($this->with_ungraded()) {
            $this->start_from_people($resolver);
        } else {
            $this->start_from_instances($resolver);
        }
        $this->annotate_entity(self::ENTITY, new lang_string('results', 'gradingform_matrix'));
        $this->add_student_columns($resolver);
        $this->add_grading_columns();
        $this->add_criterion_columns();
        $this->add_total_columns();
        $this->set_default_per_page(30);
    }

    /**
     * Makes a row of each graded item.
     *
     * @param item_resolver $resolver
     */
    private function start_from_instances(item_resolver $resolver): void {
        $this->set_main_table('grading_instances', 'gi');
        $this->add_base_condition_sql(...$this->instance_conditions('gi'));
        $join = $resolver->grade_join('gi.itemid', 'ig');
        if ($join !== null) {
            $this->add_join($join);
        }
        $this->add_group_condition($resolver);
    }

    /**
     * Makes a row of each graded item, and of each participant without one.
     *
     * People who were graded are listed even if they are no longer participants.
     *
     * @param item_resolver $resolver
     */
    private function start_from_people(item_resolver $resolver): void {
        $this->useridfield = 'stu.id';
        $this->set_main_table('user', 'stu');

        [$where, $params] = $this->instance_conditions('inst');
        $this->add_join("LEFT JOIN (
            SELECT ig.userid, inst.id, inst.itemid, inst.raterid, inst.timemodified, inst.status
              FROM {grading_instances} inst
              {$resolver->grade_join('inst.itemid', 'ig')}
             WHERE {$where}) gi ON gi.userid = stu.id", $params);

        $userids = array_unique(array_merge($resolver->participant_ids(), $this->graded_user_ids($resolver)));
        $visible = $resolver->visible_user_ids();
        if ($visible !== null) {
            $userids = array_intersect($userids, $visible);
        }
        $this->add_user_condition($userids);
    }

    /**
     * Returns the conditions for the latest instance that counts of each item.
     *
     * @param string $alias alias of the grading_instances table
     * @return array [string $where, array $params]
     */
    private function instance_conditions(string $alias): array {
        global $DB;
        $definitionid = database::generate_param_name();
        [$statussql, $params] = $DB->get_in_or_equal(self::STATUSES, SQL_PARAMS_NAMED, database::generate_param_name('_'));
        // Not a NOT EXISTS: item ids have no index in core's table, so that is slow with thousands of instances.
        $where = "{$alias}.id IN (
            SELECT ranked.id
              FROM (SELECT gri.id, ROW_NUMBER() OVER (PARTITION BY gri.itemid ORDER BY gri.timemodified DESC, gri.id DESC) AS place
                      FROM {grading_instances} gri
                     WHERE gri.definitionid = :{$definitionid} AND gri.status {$statussql}) ranked
             WHERE ranked.place = 1)";
        return [$where, [$definitionid => $this->controller()->get_definition()->id] + $params];
    }

    /**
     * Returns the users with an instance that counts.
     *
     * @param item_resolver $resolver
     * @return int[] user ids
     */
    private function graded_user_ids(item_resolver $resolver): array {
        global $DB;
        [$where, $params] = $this->instance_conditions('gi');
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT ig.userid
               FROM {grading_instances} gi
               {$resolver->grade_join('gi.itemid', 'ig')}
              WHERE {$where} AND ig.userid IS NOT NULL",
            $params
        ));
    }

    /**
     * Limits the report to these users.
     *
     * @param int[] $userids
     */
    private function add_user_condition(array $userids): void {
        global $DB;
        if (!$userids) {
            $this->add_base_condition_sql('1 = 0');
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, database::generate_param_name('_'));
        $this->add_base_condition_sql("{$this->useridfield} $insql", $params);
    }

    /**
     * With separate groups, limits the report to users in the current user's groups.
     *
     * Items that can't be matched to a user are then left out, because there is no way to tell whether they may be seen.
     *
     * @param item_resolver $resolver
     */
    private function add_group_condition(item_resolver $resolver): void {
        $visible = $resolver->visible_user_ids();
        if ($visible !== null) {
            $this->add_user_condition($resolver->is_supported() ? $visible : []);
        }
    }

    /**
     * Adds the columns and filters that say whose result it is.
     *
     * @param item_resolver $resolver
     */
    private function add_student_columns(item_resolver $resolver): void {
        if (!$resolver->is_supported()) {
            $this->add_result_column('itemid', new lang_string('resultsitemid', 'gradingform_matrix'), column::TYPE_INTEGER)
                ->add_field('gi.itemid')
                ->set_is_sortable(true);
            $this->set_initial_sort_column(self::ENTITY . ':itemid', SORT_ASC);
            return;
        }
        if ($resolver->is_anonymous()) {
            // Sorted by the number on the screen. The order of the user ids would say something about who the users are.
            $userids = $this->graded_user_ids($resolver);
            if ($this->with_ungraded()) {
                $userids = array_unique(array_merge($userids, $resolver->participant_ids()));
            }
            $this->add_result_column('participant', new lang_string('fullnameuser'), column::TYPE_INTEGER)
                ->add_join($resolver->anonymous_join($userids, $this->useridfield, 'anon'))
                ->add_field('anon.id')
                ->set_is_sortable(true)
                ->add_callback(fn($number): string => $number ? s($resolver->anonymous_name($number)) : '');
            $this->set_initial_sort_column(self::ENTITY . ':participant', SORT_ASC);
            return;
        }
        $user = new user();
        $useralias = $user->get_table_alias('user');
        $user->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$this->useridfield}");
        $this->add_entity($user);
        $this->add_column_from_entity('user:fullname');
        $this->add_filter_from_entity('user:fullname');
        $identitycolumns = $user->get_identity_columns($this->get_context());
        if ($identitycolumns && $this->register_kind('identity')) {
            foreach ($identitycolumns as $column) {
                $this->add_column($column);
            }
        }
        foreach ($user->get_identity_filters($this->get_context()) as $filter) {
            $this->add_filter($filter);
        }
        $this->set_initial_sort_column('user:fullname', SORT_ASC);
        $this->add_groups($resolver);
    }

    /**
     * Adds a column and a filter for the groups that the current user may see, if there are any.
     *
     * Not used for anonymous users, because a small group could tell who they are.
     *
     * @param item_resolver $resolver
     */
    private function add_groups(item_resolver $resolver): void {
        $groups = $resolver->groups();
        if (!$groups) {
            return;
        }
        $title = new lang_string('groups');
        if ($this->register_kind('groups')) {
            $members = $resolver->groups_by_user(array_keys($groups));
            $this->add_result_column('groups', $title, column::TYPE_INTEGER)
                ->add_field($this->useridfield, 'groupsuserid')
                ->add_callback(fn($userid): string => implode(', ', array_intersect_key($groups, $members[$userid] ?? [])));
        }
        $this->add_filter(new filter(group::class, 'groups', $title, self::ENTITY, $this->useridfield))
            ->set_options($groups + [group::NO_GROUP => get_string('nogroup', 'group')]);
    }

    /**
     * Adds who graded the item, when, and whether the grade still counts.
     */
    private function add_grading_columns(): void {
        if ($this->register_kind('grader')) {
            $grader = (new user())->set_entity_name('grader')
                ->set_entity_title(new lang_string('resultsgrader', 'gradingform_matrix'));
            $graderalias = $grader->get_table_alias('user');
            $grader->add_join("LEFT JOIN {user} {$graderalias} ON {$graderalias}.id = gi.raterid");
            $this->add_entity($grader);
            $this->add_column_from_entity('grader:fullname')->set_title(new lang_string('resultsgrader', 'gradingform_matrix'));
        }

        if ($this->register_kind('timemodified')) {
            $this->add_result_column(
                'timemodified',
                new lang_string('resultstimemodified', 'gradingform_matrix'),
                column::TYPE_TIMESTAMP
            )
                ->add_field('gi.timemodified')
                ->set_is_sortable(true)
                ->add_callback(fn($time): string => $time
                    ? userdate($time, get_string('strftimedatetimeshort', 'langconfig'))
                    : '');
        }

        $statuses = [
            gradingform_instance::INSTANCE_STATUS_ACTIVE => get_string('resultsgraded', 'gradingform_matrix'),
            gradingform_instance::INSTANCE_STATUS_NEEDUPDATE => get_string('resultsneedregrade', 'gradingform_matrix'),
        ];
        if ($this->with_ungraded()) {
            $statuses[self::STATUS_UNGRADED] = get_string('resultsungraded', 'gradingform_matrix');
        }
        $statussql = 'COALESCE(gi.status, ' . self::STATUS_UNGRADED . ')';
        $title = new lang_string('resultsstatus', 'gradingform_matrix');
        if ($this->register_kind('status')) {
            $this->add_result_column('status', $title, column::TYPE_INTEGER)
                ->add_field($statussql, 'status')
                ->set_is_sortable(true)
                ->add_callback(fn($status): string => $statuses[$status]);
        }
        // The filter has its own name when it has more options, so that a saved "Not graded" can't empty the list of graded
        // people. Core also keeps the options by name for the whole request.
        $filtername = $this->with_ungraded() ? 'statusall' : 'status';
        $this->add_filter(new filter(select::class, $filtername, $title, self::ENTITY, $statussql))->set_options($statuses);
    }

    /**
     * Adds the level, points and, if the form has them, remark of each criterion.
     *
     * A level that no longer exists counts as no level. Uses one join for each criterion.
     */
    private function add_criterion_columns(): void {
        global $PAGE;
        /** @var gradingform_matrix_renderer $renderer */
        $renderer = $PAGE->get_renderer('gradingform_matrix');
        $totext = fn(array $item, string $field): string => s($renderer->plain_text(
            $item[$field] ?? '',
            gradingform_matrix_renderer::text_format($item[$field . 'format'] ?? null)
        ));
        $enableremarks = !empty($this->controller()->get_options()['enableremarks']);

        foreach (array_values($this->controller()->get_definition()->matrix_criteria) as $index => $criterion) {
            $alias = "f{$index}";
            $id = (int)$criterion['id'];
            $join = "LEFT JOIN {gradingform_matrix_fillings} {$alias}
                            ON {$alias}.instanceid = gi.id AND {$alias}.criterionid = {$id}";
            $name = $totext($criterion, 'description');
            $levels = array_map(fn($level) => $totext($level, 'definition'), $criterion['levels']);

            if ($this->register_kind('level')) {
                $this->add_result_column("c{$id}level", new lang_string('resultslevel', 'gradingform_matrix', $name))
                    ->add_join($join)
                    ->add_field("{$alias}.levelid")
                    ->add_callback(fn($levelid): string => $levels[$levelid ?? 0] ?? '');
            }

            if ($this->register_kind('points')) {
                $this->add_result_column(
                    "c{$id}points",
                    new lang_string('resultspoints', 'gradingform_matrix', $name),
                    column::TYPE_FLOAT
                )
                    ->add_join($join)
                    ->add_field("(SELECT lev.score
                                    FROM {gradingform_matrix_levels} lev
                                   WHERE lev.id = {$alias}.levelid AND lev.criterionid = {$id})", 'points')
                    ->set_is_sortable(true)
                    ->add_callback($this->number(...));
            }

            if ($enableremarks && $this->register_kind('remark')) {
                $this->add_result_column("c{$id}remark", new lang_string('resultsremark', 'gradingform_matrix', $name))
                    ->add_join($join)
                    ->add_field("{$alias}.remark")
                    ->add_callback(fn($remark): string => $this->for_file()
                        ? s($renderer->remark_plain_text($remark ?? ''))
                        : $renderer->remark_html($remark ?? ''));
            }
        }
    }

    /**
     * Adds the total points and the grade.
     */
    private function add_total_columns(): void {
        // Both columns use the same SQL, because the grade rises with the total. It is null for people without a grade.
        $totalsql = "CASE WHEN gi.id IS NOT NULL THEN (
                        SELECT COALESCE(SUM(lev.score), 0)
                          FROM {gradingform_matrix_fillings} fil
                          JOIN {gradingform_matrix_levels} lev ON lev.id = fil.levelid AND lev.criterionid = fil.criterionid
                         WHERE fil.instanceid = gi.id) END";
        if ($this->register_kind('total')) {
            $this->add_result_column('total', new lang_string('resultstotal', 'gradingform_matrix'), column::TYPE_FLOAT)
                ->add_field($totalsql, 'total')
                ->set_is_sortable(true)
                ->add_callback($this->number(...));
        }

        if ($this->register_kind('grade')) {
            $bounds = level_sum_calculator::score_bounds($this->controller()->get_definition()->matrix_criteria);
            $options = $this->controller()->get_options();
            $this->add_result_column('grade', new lang_string('resultsgrade', 'gradingform_matrix'), column::TYPE_FLOAT)
                ->add_field($totalsql, 'grade')
                ->set_is_sortable(true)
                ->add_callback(function ($total) use ($bounds, $options): string|float {
                    if ($total === null) {
                        return '';
                    }
                    $grade = level_sum_calculator::scale_score((float)$total, $bounds, [0, 100], $options, true);
                    return $this->number($grade < 0 ? null : round($grade, 2));
                });
        }
    }

    /**
     * Creates and adds a column about the grading, not sortable unless the caller changes that.
     *
     * Columns are sortable by default from Moodle 5.3, and not before.
     *
     * @param string $name
     * @param lang_string $title
     * @param int $type
     * @return column
     */
    private function add_result_column(string $name, lang_string $title, int $type = column::TYPE_TEXT): column {
        return $this->add_column(new column($name, $title, self::ENTITY))->set_type($type)->set_is_sortable(false);
    }

    /**
     * Formats a number for the screen in the user's language, or leaves it a number for a file.
     *
     * @param float|null $value
     * @return string|float
     */
    private function number(?float $value): string|float {
        if ($value === null) {
            return '';
        }
        return $this->for_file() ? $value : format_float($value, 5, true, true);
    }
}
