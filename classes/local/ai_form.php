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

use gradingform_matrix\local\framework\definition_exporter;
use gradingform_matrix_controller;
use local_gradinglib\ai\prompt_builder;

/**
 * What the AI assistant has to know about Matrix's grading forms: criteria with scored levels and Markdown definitions.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_form extends \local_gradinglib\ai\form {
    #[\Override]
    public function prompt_builder(): prompt_builder {
        return new prompt_builder(
            'A grading form is a list of criteria. Each criterion' . "\n"
                . 'has levels, and each level has a score and a definition that says what work at that level looks like.',
            '{"name": "...", "description": "...", "criteria": '
                . '[{"description": "...", "levels": [{"score": 0, "definition": "..."}]}]}',
            implode("\n", [
                '- Order levels from the lowest score to the highest.',
                '- Give each criterion between 2 and 6 levels. The lowest level usually scores 0.',
                '- Scores are numbers, and higher levels score more.',
                '- Level definitions may use Markdown. Start each one with the name of the level in bold, for example',
                '  "**Competent**", then a blank line, then one or two sentences.',
                '- Criterion descriptions are short headings, such as "Use of evidence".',
            ])
        );
    }

    /**
     * Checks a proposal as an import is checked. The AI may not set options or comments, or add files.
     *
     * @param string $json
     * @return array ['name' => string|null, 'description' => string|null, 'criteria' => list]
     * @throws \moodle_exception if the form is not valid
     */
    #[\Override]
    public function validate(string $json): array {
        $data = json_decode($json, true);
        if (is_array($data)) {
            unset($data['options'], $data['files']);
            $data['formatversion'] = definition_exporter::FORMAT_VERSION;
            $data['descriptionformat'] = FORMAT_MARKDOWN;
            $json = json_encode($data);
        }
        $imported = $this->controller->definition_importer()->from_json($json);
        return [
            'name' => $imported['name'],
            'description' => $imported['description'],
            'criteria' => $imported['criteria'],
        ];
    }

    #[\Override]
    public function saved(): ?array {
        if (!$this->controller->is_form_defined()) {
            return null;
        }
        $export = json_decode($this->controller->export_definition(), true);
        return ['name' => $export['name'], 'description' => $export['description'], 'criteria' => $export['criteria']];
    }

    #[\Override]
    public function can_apply(): bool {
        return $this->controller->can_import();
    }

    #[\Override]
    public function apply(array $proposal): void {
        $this->controller->import_definition([
            'name' => $proposal['name'],
            'description' => $proposal['description'],
            'descriptionformat' => $proposal['description'] === null ? null : FORMAT_MARKDOWN,
            'options' => null,
            'criteria' => $proposal['criteria'],
            'files' => [],
        ], get_string('aiformname', 'gradingform_matrix'));
    }

    #[\Override]
    public function preview(array $proposal): string {
        global $PAGE;
        $criteria = [];
        $levelid = 1;
        foreach ($proposal['criteria'] as $index => $criterion) {
            $levels = [];
            foreach ($criterion['levels'] as $level) {
                $levels[$levelid++] = ['score' => $level['score'], 'definition' => $level['definition']];
            }
            $criteria[$index + 1] = [
                'sortorder' => $index + 1,
                'description' => $criterion['description'],
                'levels' => $levels,
            ];
        }
        $html = '';
        if (!empty($proposal['description'])) {
            $html .= \html_writer::div(format_text(
                $proposal['description'],
                FORMAT_MARKDOWN,
                ['context' => $this->controller->get_context()]
            ), 'gradingform_matrix-description');
        }
        return $html . $PAGE->get_renderer('gradingform_matrix')->display_matrix(
            $criteria,
            $this->controller->get_options(),
            gradingform_matrix_controller::DISPLAY_PREVIEW,
            'aipreview'
        );
    }

    #[\Override]
    public function edit_url(): \moodle_url {
        return new \moodle_url('/grade/grading/form/matrix/edit.php', ['areaid' => $this->controller->get_areaid()]);
    }

    #[\Override]
    public function instruction_help(): string {
        return get_string('aiinstruction_help', 'gradingform_matrix');
    }

    #[\Override]
    public function apply_warning(): string {
        return get_string('aiapplyconfirm', 'gradingform_matrix');
    }
}
