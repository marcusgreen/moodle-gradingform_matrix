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
 * Empties the demonstration course before the demo video is recorded again.
 *
 * Deletes every activity except the announcements forum.
 *
 *   php public/grade/grading/form/matrix/tools/demo/reset-course.php [--course=MATRIXDEMO]
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');

[$options] = cli_get_params(['course' => 'MATRIXDEMO']);

$course = $DB->get_record('course', ['shortname' => $options['course']], '*', MUST_EXIST);

foreach (get_fast_modinfo($course)->get_cms() as $cm) {
    if ($cm->modname === 'forum' && $DB->get_field('forum', 'type', ['id' => $cm->instance]) === 'news') {
        continue;
    }
    course_delete_module($cm->id);
    cli_writeln("Deleted {$cm->modname} '{$cm->name}'");
}
cli_writeln("Course '{$course->shortname}' (id {$course->id}) is ready for recording.");
