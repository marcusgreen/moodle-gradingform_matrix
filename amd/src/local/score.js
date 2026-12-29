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
 * Reading and writing the scores typed in the editor.
 *
 * @module     gradingform_matrix/local/score
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Reads a score as PHP's unformat_float() does, so a decimal comma works in languages that use one.
 *
 * @param {String} text
 * @param {String} decsep the decimal separator of the current language
 * @return {Number|null} null if the text is blank or not a number
 */
export const parseScore = (text, decsep) => {
    const value = text.trim().replace(/ /g, '').replace(decsep, '.');
    return value !== '' && isFinite(value) ? Number(value) : null;
};

/**
 * Writes a score with the language's decimal separator, rounded to the five decimal places that are stored.
 *
 * @param {Number} score
 * @param {String} decsep the decimal separator of the current language
 * @return {String}
 */
export const formatScore = (score, decsep) => String(Math.round(score * 1e5) / 1e5).replace('.', decsep);
