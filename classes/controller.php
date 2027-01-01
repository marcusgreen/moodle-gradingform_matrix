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
 * Grading method controller for the Matrix plugin.
 *
 * @package    gradingform_matrix
 * @copyright  2011 David Mudrak <david@moodle.com>
 * @copyright  2026 Marcus Green (changes for Matrix)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use gradingform_matrix\local\framework\ai\assistant;
use gradingform_matrix\local\framework\ai\backend;
use gradingform_matrix\local\framework\ai\prompt_builder;
use gradingform_matrix\local\framework\ai\reply_parser;
use gradingform_matrix\local\framework\definition_exporter;
use gradingform_matrix\local\framework\definition_importer;
use gradingform_matrix\local\framework\definition_transfer;
use gradingform_matrix\local\framework\display_mode;
use gradingform_matrix\local\framework\external_structures;
use gradingform_matrix\local\framework\filling_validator;
use gradingform_matrix\local\framework\item_resolver;
use gradingform_matrix\local\framework\level_sum_calculator;
use gradingform_matrix\local\framework\spreadsheet_reader;
use local_gradinglib\change_level;
use local_gradinglib\criteria_repository;
use local_gradinglib\filling_repository;
use local_gradinglib\grade_calculator;

defined('MOODLE_INTERNAL') || die();

// The base classes are not autoloaded. This file may be autoloaded inside a function, so $CFG must be global.
global $CFG;
require_once($CFG->dirroot . '/grade/grading/form/lib.php');
require_once($CFG->dirroot . '/lib/filelib.php');

/**
 * This controller encapsulates the matrix grading logic
 *
 * @package    gradingform_matrix
 * @copyright  2011 David Mudrak <david@moodle.com>
 * @copyright  2026 Marcus Green (changes for Matrix)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gradingform_matrix_controller extends gradingform_controller {
    /** Grading method name, used to compare against a grade item's advanced grading method. */
    const METHOD = 'matrix';

    // Modes of displaying the matrix, kept as integers for existing callers. See display_mode for what each means.
    /** Display mode: editing the definition. */
    const DISPLAY_EDIT_FULL = display_mode::EDIT_FULL->value;
    /** Display mode: confirming changes to the definition. */
    const DISPLAY_EDIT_FROZEN = display_mode::EDIT_FROZEN->value;
    /** Display mode: previewing the definition, for people who can manage it. */
    const DISPLAY_PREVIEW = display_mode::PREVIEW->value;
    /** Display mode: the person graded previewing the form. */
    const DISPLAY_PREVIEW_GRADED = display_mode::PREVIEW_GRADED->value;
    /** Display mode: grading. */
    const DISPLAY_EVAL = display_mode::EVAL->value;
    /** Display mode: confirming a grade. */
    const DISPLAY_EVAL_FROZEN = display_mode::EVAL_FROZEN->value;
    /** Display mode: a grader reviewing a grade. */
    const DISPLAY_REVIEW = display_mode::REVIEW->value;
    /** Display mode: the person graded viewing their grade. */
    const DISPLAY_VIEW = display_mode::VIEW->value;

    /**
     * Extends the module settings navigation with the matrix grading settings
     *
     * This function is called when the context for the page is an activity module with the
     * FEATURE_ADVANCED_GRADING, the user has the permission moodle/grade:managegradingforms
     * and there is an area with the active grading method set to 'matrix'.
     *
     * @param settings_navigation $settingsnav {@see settings_navigation}
     * @param navigation_node|null $node {@see navigation_node}
     */
    public function extend_settings_navigation(settings_navigation $settingsnav, ?navigation_node $node = null) {
        $node->add(
            get_string('defineform', 'gradingform_matrix'),
            $this->get_editor_url(),
            settings_navigation::TYPE_CUSTOM,
            null,
            null,
            new pix_icon('icon', '', 'gradingform_matrix')
        );
    }

    /**
     * Extends the module navigation
     *
     * This function is called when the context for the page is an activity module with the
     * FEATURE_ADVANCED_GRADING and there is an area with the active grading method set to the given plugin.
     *
     * @param global_navigation $navigation {@see global_navigation}
     * @param navigation_node|null $node {@see navigation_node}
     */
    public function extend_navigation(global_navigation $navigation, ?navigation_node $node = null) {
        if (has_capability('moodle/grade:managegradingforms', $this->get_context())) {
            // No need for preview if user can manage forms, they have a link to manage.php in settings instead.
            return;
        }
        if ($this->is_form_defined() && ($options = $this->get_options()) && !empty($options['alwaysshowdefinition'])) {
            $node->add(
                get_string('gradingof', 'gradingform_matrix', get_grading_manager($this->get_areaid())->get_area_title()),
                new moodle_url(
                    '/grade/grading/form/' . $this->get_method_name() . '/preview.php',
                    ['areaid' => $this->get_areaid()]
                ),
                settings_navigation::TYPE_CUSTOM
            );
        }
    }

    /**
     * Saves the matrix definition into the database
     *
     * @see parent::update_definition()
     * @param stdClass $newdefinition matrix definition data as coming from gradingform_matrix_editmatrix::get_data()
     * @param int|null $usermodified optional userid of the author of the definition, defaults to the current user
     */
    public function update_definition(stdClass $newdefinition, $usermodified = null) {
        $this->update_or_check_matrix($newdefinition, $usermodified, true);
        if (isset($newdefinition->matrix['regrade']) && $newdefinition->matrix['regrade']) {
            $this->mark_for_regrade();
        }
    }

    /**
     * Either saves the matrix definition into the database or check if it has been changed.
     * Returns the level of changes:
     * 0 - no changes
     * 1 - only texts or criteria sortorders are changed, students probably do not require re-grading
     * 2 - added levels but maximum score on matrix is the same, students still may not require re-grading
     * 3 - removed criteria or added levels or changed number of points, students require re-grading but may be
     *     re-graded automatically
     * 4 - removed levels - students require re-grading and not all students may be re-graded automatically
     * 5 - added criteria - all students require manual re-grading
     *
     * @param stdClass $newdefinition matrix definition data as coming from gradingform_matrix_editmatrix::get_data()
     * @param int|null $usermodified optional userid of the author of the definition, defaults to the current user
     * @param boolean $doupdate if true actually updates DB, otherwise performs a check
     *
     */
    public function update_or_check_matrix(stdClass $newdefinition, $usermodified = null, $doupdate = false) {
        global $DB;

        if ($this->definition === false) {
            if (!$doupdate) {
                // If we create the new definition there is no such thing as re-grading anyway.
                return change_level::CRITERIA_ADDED->value;
            }
            // If definition does not exist yet, create a blank one (we need id to save files embedded in description).
            parent::update_definition(new stdClass(), $usermodified);
            parent::load_definition();
        }
        if (!isset($newdefinition->matrix['options'])) {
            $newdefinition->matrix['options'] = self::get_default_options();
        }
        $newdefinition->options = json_encode($newdefinition->matrix['options']);
        $editoroptions = self::description_form_field_options($this->get_context());
        $newdefinition = file_postupdate_standard_editor(
            $newdefinition,
            'description',
            $editoroptions,
            $this->get_context(),
            'grading',
            'description',
            $this->definition->id
        );

        // Reload the definition from the database.
        $currentdefinition = $this->get_definition(true);
        $currentcriteria = $currentdefinition->matrix_criteria;
        $newcriteria = empty($newdefinition->matrix['criteria']) ? [] : self::normalise_scores($newdefinition->matrix['criteria']);

        $calculationchanged = !empty($newdefinition->matrix['options']['lockzeropoints'])
            !== !empty($this->get_options()['lockzeropoints']);
        $summary = $this->criteria_repository()->diff()->compare(
            $currentdefinition,
            $currentcriteria,
            $newdefinition,
            $newcriteria,
            $usermodified,
            $calculationchanged
        );
        // Comments are only a help for graders, so a change to them is saved but never counts as a change to the form.
        $currentcomments = $currentdefinition->matrix_comments;
        $newcomments = isset($newdefinition->matrix['comments'])
            ? self::clean_comments($newdefinition->matrix['comments'])
            : $currentcomments;
        $commentschanged = $this->comment_repository()->diff()
            ->compare($currentdefinition, $currentcomments, $currentdefinition, $newcomments)->has_changes();
        if (!$summary->has_changes() && !$commentschanged) {
            return change_level::NONE->value;
        }
        if ($doupdate) {
            $transaction = $DB->start_delegated_transaction();
            $this->criteria_repository()->save($this->definition->id, $newcriteria, $currentcriteria);
            $this->comment_repository()->save($this->definition->id, $newcomments, $currentcomments);
            parent::update_definition($newdefinition, $usermodified);
            $transaction->allow_commit();
            $this->load_definition();
        }
        return $summary->level()->value;
    }

    /**
     * Converts submitted level scores from the user's number format to floats.
     *
     * @param array $criteria submitted criteria with levels
     * @return array
     */
    protected static function normalise_scores(array $criteria): array {
        foreach ($criteria as $cid => $criterion) {
            foreach ($criterion['levels'] ?? [] as $lid => $level) {
                if (isset($level['score'])) {
                    $criteria[$cid]['levels'][$lid]['score'] = unformat_float($level['score']);
                }
            }
        }
        return $criteria;
    }

    /**
     * Returns the repository for this method's criteria and levels.
     *
     * @return criteria_repository
     */
    protected function criteria_repository(): criteria_repository {
        return new criteria_repository('gradingform_matrix_criteria', 'gradingform_matrix_levels');
    }

    /**
     * Returns the repository for the frequently used comments, which are stored like criteria without levels.
     *
     * @return criteria_repository
     */
    protected function comment_repository(): criteria_repository {
        return new criteria_repository('gradingform_matrix_comments', null);
    }

    /**
     * Drops empty comments, and numbers the others in the order they are in.
     *
     * @param array $comments submitted comments, keyed by id or NEWIDn, each with a 'description'
     * @return array comments keyed the same way
     */
    protected static function clean_comments(array $comments): array {
        $clean = [];
        foreach ($comments as $id => $comment) {
            $text = is_array($comment) ? ($comment['description'] ?? '') : '';
            if (!is_string($text) || trim($text) === '') {
                continue;
            }
            $clean[$id] = [
                'sortorder' => count($clean) + 1,
                'description' => $text,
                'descriptionformat' => FORMAT_PLAIN,
            ];
        }
        return $clean;
    }

    /**
     * Returns the repository for this method's fillings.
     *
     * @return filling_repository
     */
    public function filling_repository(): filling_repository {
        return new filling_repository('gradingform_matrix_fillings');
    }

    /**
     * Returns the calculator that turns a filling into a grade.
     *
     * @return grade_calculator
     */
    public function grade_calculator(): grade_calculator {
        return new level_sum_calculator();
    }

    /**
     * Returns the form name for a download filename.
     *
     * Filters run, so a multi-language name gives the viewer's language and no markup.
     *
     * @return string at most 100 characters, 'gradingform' when the name is empty
     */
    public function get_download_name(): string {
        $name = format_string($this->get_definition()->name, true, ['context' => $this->get_context()]);
        $name = trim(html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return core_text::substr($name, 0, 100) ?: 'gradingform';
    }

    /**
     * Returns the resolver that matches this area's graded items to users.
     *
     * @return item_resolver
     */
    public function item_resolver(): item_resolver {
        return new item_resolver($this->get_component(), $this->get_area(), $this->get_context());
    }

    /**
     * Returns the validator for submitted fillings.
     *
     * @return filling_validator
     */
    public function filling_validator(): filling_validator {
        return new filling_validator();
    }

    /**
     * Returns the writer for exported definitions.
     *
     * @return definition_exporter
     */
    public function definition_exporter(): definition_exporter {
        return new definition_exporter($this->get_method_name());
    }

    /**
     * Returns the reader for imported definitions.
     *
     * @return definition_importer
     */
    public function definition_importer(): definition_importer {
        return new definition_importer(self::get_default_options(), 'gradingform_matrix');
    }

    /**
     * Returns the AI assistant for this method, which proposes forms with scored levels and Markdown definitions.
     *
     * @param backend $backend
     * @return assistant
     */
    public function ai_assistant(backend $backend): assistant {
        $rules = implode("\n", [
            '- Give each criterion between 2 and 6 levels. The lowest level usually scores 0.',
            '- Scores are numbers, and higher levels score more.',
            '- Level definitions may use Markdown. Start each one with the name of the level in bold, for example',
            '  "**Competent**", then a blank line, then one or two sentences.',
            '- Criterion descriptions are short headings, such as "Use of evidence".',
        ]);
        return new assistant($backend, new prompt_builder($rules), $this->ai_reply_parser());
    }

    /**
     * Returns the reader for the AI assistant's replies and proposals.
     *
     * @return reply_parser
     */
    public function ai_reply_parser(): reply_parser {
        return new reply_parser($this->definition_importer());
    }

    /**
     * Returns the reader for spreadsheets imported as definitions.
     *
     * @return spreadsheet_reader
     */
    public function spreadsheet_reader(): spreadsheet_reader {
        return new spreadsheet_reader('gradingform_matrix');
    }

    /**
     * Returns the exporter and importer of this controller's definition.
     *
     * @return definition_transfer
     */
    public function definition_transfer(): definition_transfer {
        return new definition_transfer(
            $this,
            $this->definition_exporter(),
            $this->get_method_name(),
            'gradingform_matrix'
        );
    }

    /**
     * Exports the current definition.
     *
     * @return string JSON
     */
    public function export_definition(): string {
        return $this->definition_transfer()->export();
    }

    /**
     * Whether an import may replace the definition, see {@see definition_transfer::can_import()}.
     *
     * @return bool
     */
    public function can_import(): bool {
        return $this->definition_transfer()->can_import();
    }

    /**
     * Replaces the definition with imported data and saves it, see {@see definition_transfer::import()}.
     *
     * @param array $data result of {@see definition_importer::from_json()}
     * @param string $fallbackname name to use when neither the import nor the current definition has one
     * @param int|null $usermodified optional userid of the author of the definition, defaults to the current user
     * @param bool $ready make the form ready for grading instead of a draft
     */
    public function import_definition(array $data, string $fallbackname, $usermodified = null, bool $ready = false): void {
        $this->definition_transfer()->import($data, $fallbackname, $usermodified, $ready);
    }

    /**
     * What stops imported data from being made ready for grading, see {@see definition_transfer::ready_errors()}.
     *
     * @param array $data result of {@see definition_importer::from_json()}
     * @return string[] error messages, empty when the form can be made ready
     */
    public function import_ready_errors(array $data): array {
        return $this->definition_transfer()->ready_errors($data);
    }

    /**
     * Marks all instances filled with this matrix with the status INSTANCE_STATUS_NEEDUPDATE
     */
    public function mark_for_regrade() {
        global $DB;
        if ($this->has_active_instances()) {
            $conditions = ['definitionid'  => $this->definition->id,
                        'status'  => gradingform_instance::INSTANCE_STATUS_ACTIVE];
            $DB->set_field('grading_instances', 'status', gradingform_instance::INSTANCE_STATUS_NEEDUPDATE, $conditions);
        }
    }

    /**
     * Loads the matrix form definition if it exists
     *
     * There are new arrays called 'matrix_criteria' and 'matrix_comments' appended to the list of parent's definition
     * properties.
     */
    protected function load_definition() {
        $loaded = $this->criteria_repository()->load($this->areaid, $this->get_method_name());
        if ($loaded === null) {
            $this->definition = false;
            return;
        }
        [$this->definition, $criteria] = $loaded;
        $this->definition->matrix_criteria = $criteria;
        $this->definition->matrix_comments = $this->comment_repository()->load($this->areaid, $this->get_method_name())[1];
        if (!$this->get_options()['sortlevelsasc']) {
            foreach (array_keys($this->definition->matrix_criteria) as $rcid) {
                $this->definition->matrix_criteria[$rcid]['levels'] =
                    array_reverse($this->definition->matrix_criteria[$rcid]['levels'], true);
            }
        }
    }

    /**
     * Returns the default options for the matrix display
     *
     * @return array
     */
    public static function get_default_options() {
        $options = [
            'sortlevelsasc' => 1,
            'lockzeropoints' => 1,
            'alwaysshowdefinition' => 1,
            'showdescriptionteacher' => 1,
            'showdescriptionstudent' => 1,
            'showscoreteacher' => 1,
            'showscorestudent' => 1,
            'enableremarks' => 1,
            'showremarksstudent' => 1,
        ];
        return $options;
    }

    /**
     * Gets the options of this matrix definition, fills the missing options with default values
     *
     * The only exception is 'lockzeropoints' - if other options are present in the json string but this
     * one is absent, this means that the matrix was created before Moodle 3.2 and the 0 value should be used.
     *
     * @return array
     */
    public function get_options() {
        $options = self::get_default_options();
        if (!empty($this->definition->options)) {
            $thisoptions = json_decode($this->definition->options, true); // Assoc. array is expected.
            foreach ($thisoptions as $option => $value) {
                $options[$option] = $value;
            }
            if (!array_key_exists('lockzeropoints', $thisoptions)) {
                // Matrices created before Moodle 3.2 don't have 'lockzeropoints' option. In this case they should not
                // assume default value 1 but use "legacy" value 0.
                $options['lockzeropoints'] = 0;
            }
        }
        return $options;
    }

    /**
     * Converts the current definition into an object suitable for the editor form's set_data()
     *
     * @param boolean $addemptycriterion whether to add an empty criterion if the matrix is completely empty (just being created)
     * @return stdClass
     */
    public function get_definition_for_editing($addemptycriterion = false) {

        $definition = $this->get_definition();
        $properties = new stdClass();
        $properties->areaid = $this->areaid;
        if ($definition) {
            foreach (['id', 'name', 'description', 'descriptionformat', 'status'] as $key) {
                $properties->$key = $definition->$key;
            }
            $options = self::description_form_field_options($this->get_context());
            $properties = file_prepare_standard_editor(
                $properties,
                'description',
                $options,
                $this->get_context(),
                'grading',
                'description',
                $definition->id
            );
        }
        $properties->matrix = ['criteria' => [], 'options' => $this->get_options()];
        if (!empty($definition->matrix_criteria)) {
            $properties->matrix['criteria'] = $definition->matrix_criteria;
        } else if (!$definition && $addemptycriterion) {
            $properties->matrix['criteria'] = ['addcriterion' => 1];
        }
        $properties->matrix['comments'] = $definition->matrix_comments ?? [];

        return $properties;
    }

    /**
     * Returns the form definition suitable for cloning into another area
     *
     * @see parent::get_definition_copy()
     * @param gradingform_controller $target the controller of the new copy
     * @return stdClass definition structure to pass to the target's {@see update_definition()}
     */
    public function get_definition_copy(gradingform_controller $target) {

        $new = parent::get_definition_copy($target);
        $old = $this->get_definition_for_editing();
        $new->description_editor = $old->description_editor;
        $new->matrix = ['criteria' => [], 'options' => $old->matrix['options']];
        $newcritid = 1;
        $newlevid = 1;
        foreach ($old->matrix['criteria'] as $oldcritid => $oldcrit) {
            unset($oldcrit['id']);
            if (isset($oldcrit['levels'])) {
                foreach ($oldcrit['levels'] as $oldlevid => $oldlev) {
                    unset($oldlev['id']);
                    $oldcrit['levels']['NEWID' . $newlevid] = $oldlev;
                    unset($oldcrit['levels'][$oldlevid]);
                    $newlevid++;
                }
            } else {
                $oldcrit['levels'] = [];
            }
            $new->matrix['criteria']['NEWID' . $newcritid] = $oldcrit;
            $newcritid++;
        }
        $new->matrix['comments'] = [];
        foreach (array_values($old->matrix['comments']) as $i => $comment) {
            unset($comment['id']);
            $new->matrix['comments']['NEWID' . ($i + 1)] = $comment;
        }

        return $new;
    }

    /**
     * Options for displaying the matrix description field in the form
     *
     * @param object $context
     * @return array options for the form description field
     */
    public static function description_form_field_options($context) {
        global $CFG;
        return [
            'maxfiles' => -1,
            'maxbytes' => get_user_max_upload_file_size($context, $CFG->maxbytes),
            'context'  => $context,
        ];
    }

    /**
     * Formats the definition description for display on page
     *
     * @return string
     */
    public function get_formatted_description() {
        if (!isset($this->definition->description)) {
            return '';
        }
        $context = $this->get_context();

        $options = self::description_form_field_options($this->get_context());
        $description = file_rewrite_pluginfile_urls(
            $this->definition->description,
            'pluginfile.php',
            $context->id,
            'grading',
            'description',
            $this->definition->id,
            $options
        );

        $formatoptions = [
            'noclean' => false,
            'trusted' => false,
            'filter' => true,
            'context' => $context,
        ];
        return format_text($description, $this->definition->descriptionformat, $formatoptions);
    }

    /**
     * Returns the matrix plugin renderer
     *
     * @param moodle_page $page the target page
     * @return gradingform_matrix_renderer
     */
    public function get_renderer(moodle_page $page) {
        return $page->get_renderer('gradingform_' . $this->get_method_name());
    }

    /**
     * Returns the HTML code displaying the preview of the grading form
     *
     * @param moodle_page $page the target page
     * @return string
     */
    public function render_preview(moodle_page $page) {

        if (!$this->is_form_defined()) {
            throw new coding_exception('It is the caller\'s responsibility to make sure that the form is actually defined');
        }

        $criteria = $this->definition->matrix_criteria;
        $options = $this->get_options();
        $matrix = '';
        if (has_capability('moodle/grade:managegradingforms', $page->context)) {
            $showdescription = true;
        } else {
            if (empty($options['alwaysshowdefinition'])) {
                // Ensure we don't display unless show matrix option enabled.
                return '';
            }
            $showdescription = $options['showdescriptionstudent'];
        }
        $output = $this->get_renderer($page);
        if ($showdescription) {
            $matrix .= $output->box($this->get_formatted_description(), 'gradingform_matrix-description');
        }
        if (has_capability('moodle/grade:managegradingforms', $page->context)) {
            if (!$options['lockzeropoints']) {
                // Warn about using grade calculation method where minimum number of points is flexible.
                $matrix .= $output->display_matrix_mapping_explained($this->get_min_max_score());
            }
            $matrix .= $output->display_matrix(
                $criteria,
                $options,
                self::DISPLAY_PREVIEW,
                'matrix',
                comments: $this->definition->matrix_comments
            );
        } else {
            $matrix .= $output->display_matrix($criteria, $options, self::DISPLAY_PREVIEW_GRADED, 'matrix');
        }

        return $matrix;
    }

    /**
     * Deletes the matrix definition and all the associated information
     */
    protected function delete_plugin_definition() {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $this->filling_repository()->delete_for_definition($this->definition->id);
        $DB->delete_records('grading_instances', ['definitionid' => $this->definition->id]);
        $this->criteria_repository()->delete_for_definition($this->definition->id);
        $this->comment_repository()->delete_for_definition($this->definition->id);
        $transaction->allow_commit();
    }

    /**
     * If instanceid is specified and grading instance exists and it is created by this rater for
     * this item, this instance is returned.
     * If there exists a draft for this raterid+itemid, take this draft (this is the change from parent)
     * Otherwise new instance is created for the specified rater and itemid
     *
     * @param int $instanceid
     * @param int $raterid
     * @param int $itemid
     * @return gradingform_instance
     */
    public function get_or_create_instance($instanceid, $raterid, $itemid) {
        global $DB;
        $conditions = ['id' => $instanceid, 'raterid' => $raterid, 'itemid' => $itemid];
        if ($instanceid && $instance = $DB->get_record('grading_instances', $conditions, '*', IGNORE_MISSING)) {
            return $this->get_instance($instance);
        }
        if ($itemid && $raterid) {
            $params = ['definitionid' => $this->definition->id, 'raterid' => $raterid, 'itemid' => $itemid];
            if ($rs = $DB->get_records('grading_instances', $params, 'timemodified DESC', '*', 0, 1)) {
                $record = reset($rs);
                $currentinstance = $this->get_current_instance($raterid, $itemid);
                if (
                    $record->status == gradingform_matrix_instance::INSTANCE_STATUS_INCOMPLETE &&
                        (!$currentinstance || $record->timemodified > $currentinstance->get_data('timemodified'))
                ) {
                    $record->isrestored = true;
                    return $this->get_instance($record);
                }
            }
        }
        return $this->create_instance($raterid, $itemid);
    }

    /**
     * Returns html code to be included in student's feedback.
     *
     * @param moodle_page $page
     * @param int $itemid
     * @param array $gradinginfo result of function grade_get_grades
     * @param string $defaultcontent default string to be returned if no active grading is found
     * @param boolean $cangrade whether current user has capability to grade in this context
     * @return string
     */
    public function render_grade($page, $itemid, $gradinginfo, $defaultcontent, $cangrade) {
        return $this->get_renderer($page)->display_instances($this->get_active_instances($itemid), $defaultcontent, $cangrade);
    }

    // Full-text search support.

    /**
     * Prepare the part of the search query to append to the FROM statement
     *
     * @param string $gdid the alias of grading_definitions.id column used by the caller
     * @return string
     */
    public static function sql_search_from_tables($gdid) {
        return " LEFT JOIN {gradingform_matrix_criteria} rc ON (rc.definitionid = $gdid)
                 LEFT JOIN {gradingform_matrix_levels} rl ON (rl.criterionid = rc.id)";
    }

    /**
     * Prepare the parts of the SQL WHERE statement to search for the given token
     *
     * The returned array cosists of the list of SQL comparions and the list of
     * respective parameters for the comparisons. The returned chunks will be joined
     * with other conditions using the OR operator.
     *
     * @param string $token token to search for
     * @return array
     */
    public static function sql_search_where($token) {
        global $DB;

        $subsql = [];
        $params = [];

        // Search in matrix criteria description.
        $subsql[] = $DB->sql_like('rc.description', '?', false, false);
        $params[] = '%' . $DB->sql_like_escape($token) . '%';

        // Search in matrix levels definition.
        $subsql[] = $DB->sql_like('rl.definition', '?', false, false);
        $params[] = '%' . $DB->sql_like_escape($token) . '%';

        return [$subsql, $params];
    }

    /**
     * Calculates and returns the possible minimum and maximum score (in points) for this matrix
     *
     * @return array
     */
    public function get_min_max_score() {
        if (!$this->is_form_available()) {
            return null;
        }
        return level_sum_calculator::score_bounds($this->get_definition()->matrix_criteria);
    }

    /**
     * Describes the definition details returned by core_grading_external::get_definitions().
     *
     * @return array An array containing a single key/value pair with the 'matrix_criteria' external_multiple_structure.
     * @see gradingform_controller::get_external_definition_details()
     * @since Moodle 2.5
     */
    public static function get_external_definition_details() {
        return external_structures::definition(self::METHOD);
    }

    /**
     * Returns an array that defines the structure of the matrix's filling. This function is used by
     * the web service function core_grading_external::get_gradingform_instances().
     *
     * @return array An array containing a single key/value pair with the 'criteria' external_multiple_structure
     * @see gradingform_controller::get_external_instance_filling_details()
     * @since Moodle 2.6
     */
    public static function get_external_instance_filling_details() {
        return external_structures::filling();
    }
}
