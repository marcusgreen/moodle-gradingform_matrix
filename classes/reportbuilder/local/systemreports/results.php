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
     * Sets up the query, columns and filters.
     */
    protected function initialise(): void {
        global $PAGE;
        // Checked again by the parent, but only after this method has read the form.
        $this->require_can_view();
        // Text is formatted below. When the table is loaded with AJAX, core only sets the context later.
        $PAGE->set_context($this->get_context());

        $resolver = $this->controller()->item_resolver();
        $this->set_main_table('grading_instances', 'gi');
        $this->add_instance_conditions();
        $this->annotate_entity(self::ENTITY, new lang_string('results', 'gradingform_matrix'));

        $join = $resolver->grade_join('gi.itemid', 'ig');
        if ($join !== null) {
            $this->add_join($join);
        }
        $this->add_group_condition($resolver);
        $this->add_student_columns($resolver);
        $this->add_grading_columns();
        $this->add_criterion_columns();
        $this->add_total_columns();
        $this->set_default_per_page(30);
    }

    /**
     * Limits the report to the latest instance that counts of each item.
     */
    private function add_instance_conditions(): void {
        global $DB;
        $this->add_base_condition_simple('gi.definitionid', $this->controller()->get_definition()->id);
        [$statussql, $params] = $DB->get_in_or_equal(self::STATUSES, SQL_PARAMS_NAMED, database::generate_param_name('_'));
        $this->add_base_condition_sql("gi.status $statussql", $params);
        [$statussql, $params] = $DB->get_in_or_equal(self::STATUSES, SQL_PARAMS_NAMED, database::generate_param_name('_'));
        $this->add_base_condition_sql("NOT EXISTS (
            SELECT 1
              FROM {grading_instances} newer
             WHERE newer.definitionid = gi.definitionid AND newer.itemid = gi.itemid AND newer.status $statussql
                   AND (newer.timemodified > gi.timemodified
                        OR (newer.timemodified = gi.timemodified AND newer.id > gi.id)))", $params);
    }

    /**
     * With separate groups, limits the report to users in the current user's groups.
     *
     * Items that can't be matched to a user are then left out, because there is no way to tell whether they may be seen.
     *
     * @param item_resolver $resolver
     */
    private function add_group_condition(item_resolver $resolver): void {
        global $DB;
        $visible = $resolver->visible_user_ids();
        if ($visible === null) {
            return;
        }
        if (!$visible || !$resolver->supported()) {
            $this->add_base_condition_sql('1 = 0');
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($visible, SQL_PARAMS_NAMED, database::generate_param_name('_'));
        $this->add_base_condition_sql("ig.userid $insql", $params);
    }

    /**
     * Adds the columns and filters that say whose result it is.
     *
     * @param item_resolver $resolver
     */
    private function add_student_columns(item_resolver $resolver): void {
        if (!$resolver->supported()) {
            $this->add_result_column('itemid', new lang_string('resultsitemid', 'gradingform_matrix'), column::TYPE_INTEGER)
                ->add_field('gi.itemid')
                ->set_is_sortable(true);
            $this->set_initial_sort_column(self::ENTITY . ':itemid', SORT_ASC);
            return;
        }
        if ($resolver->anonymous()) {
            // Not sortable: the order would say something about who the users are.
            $this->add_result_column('participant', new lang_string('fullnameuser'), column::TYPE_INTEGER)
                ->add_field('ig.userid')
                ->add_callback(fn($userid): string => $userid ? s($resolver->anonymous_names([$userid])[$userid]) : '');
            return;
        }
        $user = new user();
        $useralias = $user->get_table_alias('user');
        $user->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = ig.userid");
        $this->add_entity($user);
        $this->add_column_from_entity('user:fullname');
        $this->add_filter_from_entity('user:fullname');
        foreach ($user->get_identity_columns($this->get_context()) as $column) {
            $this->add_column($column);
        }
        foreach ($user->get_identity_filters($this->get_context()) as $filter) {
            $this->add_filter($filter);
        }
        $this->set_initial_sort_column('user:fullname', SORT_ASC);
    }

    /**
     * Adds who graded the item, when, and whether the grade still counts.
     */
    private function add_grading_columns(): void {
        $grader = (new user())->set_entity_name('grader')
            ->set_entity_title(new lang_string('resultsgrader', 'gradingform_matrix'));
        $graderalias = $grader->get_table_alias('user');
        $grader->add_join("LEFT JOIN {user} {$graderalias} ON {$graderalias}.id = gi.raterid");
        $this->add_entity($grader);
        $this->add_column_from_entity('grader:fullname')->set_title(new lang_string('resultsgrader', 'gradingform_matrix'));

        $this->add_result_column(
            'timemodified',
            new lang_string('resultstimemodified', 'gradingform_matrix'),
            column::TYPE_TIMESTAMP
        )
            ->add_field('gi.timemodified')
            ->set_is_sortable(true)
            ->add_callback(fn($time): string => userdate($time, get_string('strftimedatetimeshort', 'langconfig')));

        $statuses = [
            gradingform_instance::INSTANCE_STATUS_ACTIVE => get_string('resultsgraded', 'gradingform_matrix'),
            gradingform_instance::INSTANCE_STATUS_NEEDUPDATE => get_string('resultsneedregrade', 'gradingform_matrix'),
        ];
        $title = new lang_string('resultsstatus', 'gradingform_matrix');
        $this->add_result_column('status', $title, column::TYPE_INTEGER)
            ->add_field('gi.status')
            ->set_is_sortable(true)
            ->add_callback(fn($status): string => $statuses[$status]);
        $this->add_filter(new filter(select::class, 'status', $title, self::ENTITY, 'gi.status'))->set_options($statuses);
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

            $this->add_result_column("c{$id}level", new lang_string('resultslevel', 'gradingform_matrix', $name))
                ->add_join($join)
                ->add_field("{$alias}.levelid")
                ->add_callback(fn($levelid): string => $levels[$levelid ?? 0] ?? '');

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

            if ($enableremarks) {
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
        // Both columns use the same SQL, because the grade rises with the total.
        $totalsql = "(SELECT COALESCE(SUM(lev.score), 0)
                        FROM {gradingform_matrix_fillings} fil
                        JOIN {gradingform_matrix_levels} lev ON lev.id = fil.levelid AND lev.criterionid = fil.criterionid
                       WHERE fil.instanceid = gi.id)";
        $this->add_result_column('total', new lang_string('resultstotal', 'gradingform_matrix'), column::TYPE_FLOAT)
            ->add_field($totalsql, 'total')
            ->set_is_sortable(true)
            ->add_callback($this->number(...));

        $bounds = level_sum_calculator::score_bounds($this->controller()->get_definition()->matrix_criteria);
        $options = $this->controller()->get_options();
        $this->add_result_column('grade', new lang_string('resultsgrade', 'gradingform_matrix'), column::TYPE_FLOAT)
            ->add_field($totalsql, 'grade')
            ->set_is_sortable(true)
            ->add_callback(function ($total) use ($bounds, $options): string|float {
                $grade = level_sum_calculator::scale_score((float)$total, $bounds, [0, 100], $options, true);
                return $this->number($grade < 0 ? null : round($grade, 2));
            });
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
