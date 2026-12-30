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

namespace gradingform_matrix\form;

use gradingform_matrix\local\results_columns;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form to choose the columns of the grading results. Its custom data has the 'kinds' to offer.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class results_columns_form extends \moodleform {
    /**
     * Form element definition.
     */
    public function definition() {
        $form = $this->_form;
        $form->disable_form_change_checker();

        $form->addElement('hidden', 'areaid');
        $form->setType('areaid', PARAM_INT);
        $form->addElement('hidden', 'ungraded');
        $form->setType('ungraded', PARAM_BOOL);

        // One group, so that the boxes are next to each other.
        $elements = [];
        foreach ($this->_customdata['kinds'] as $kind) {
            $elements[] = $form->createElement('advcheckbox', "show_{$kind}", '', results_columns::name($kind));
            $form->setDefault("show_{$kind}", !in_array($kind, results_columns::hidden()));
        }
        $elements[] = $form->createElement('submit', 'savecolumns', get_string('savechanges'));
        $form->addGroup($elements, 'columns', get_string('resultscolumns', 'gradingform_matrix'), null, false);
    }

    /**
     * Returns the kinds that were chosen.
     *
     * @return string[]|null null if the form was not submitted
     */
    public function get_shown(): ?array {
        $data = $this->get_data();
        return $data ? array_filter($this->_customdata['kinds'], fn($kind) => !empty($data->{"show_{$kind}"})) : null;
    }
}
