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
 * Tests for the criteria repository.
 *
 * @package    gradingform_matrix
 * @category   test
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(criteria_repository::class)]
final class criteria_repository_test extends \advanced_testcase {
    /**
     * Creates a definition with one criterion and two levels.
     *
     * @param criteria_repository $repository
     * @param int $areaid
     * @return array [definition id, stored criteria]
     */
    protected function create_definition(criteria_repository $repository, int $areaid): array {
        global $DB;
        $definitionid = $DB->insert_record('grading_definitions', [
            'areaid' => $areaid,
            'method' => 'matrix',
            'timecreated' => 1,
            'usercreated' => 2,
            'timemodified' => 1,
            'usermodified' => 2,
        ]);
        $repository->save($definitionid, ['NEWID1' => [
            'sortorder' => 1,
            'description' => 'Original',
            'levels' => [
                'NEWID1' => ['score' => 0, 'definition' => 'Low'],
                'NEWID2' => ['score' => 5, 'definition' => 'High'],
            ],
        ]], []);
        return [$definitionid, $repository->load($areaid, 'matrix')[1]];
    }

    /**
     * Criteria and levels of another definition, or of another criterion, are refused and nothing is written.
     */
    public function test_save_rejects_unknown_ids(): void {
        global $DB;
        $this->resetAfterTest();
        $repository = new criteria_repository('gradingform_matrix_criteria', 'gradingform_matrix_levels');
        [, $foreign] = $this->create_definition($repository, 1001);
        [$definitionid, $own] = $this->create_definition($repository, 1002);
        $foreignid = array_key_first($foreign);
        $foreignlevelid = array_key_first($foreign[$foreignid]['levels']);
        $ownid = array_key_first($own);
        $ownlevelid = array_key_first($own[$ownid]['levels']);
        $level = ['score' => 99, 'definition' => 'Changed'];

        // Each case also holds a valid change, which must not be written either.
        $changed = $own;
        $changed[$ownid]['description'] = 'Changed';

        $cases = [];
        $cases['foreign criterion'] = $changed + [$foreignid => ['description' => 'Changed', 'levels' => []]];
        $cases['foreign level'] = $changed;
        $cases['foreign level'][$ownid]['levels'][$foreignlevelid] = $level;
        $cases['existing level in a new criterion'] = $changed
            + ['NEWID1' => ['sortorder' => 2, 'description' => 'New', 'levels' => [$ownlevelid => $level]]];
        $cases['malformed criterion id'] = $changed + ['NEWIDx' => ['description' => 'Changed', 'levels' => []]];

        $criteria = $DB->get_records('gradingform_matrix_criteria');
        $levels = $DB->get_records('gradingform_matrix_levels');
        foreach ($cases as $name => $submitted) {
            try {
                $repository->save($definitionid, $submitted, $own);
                $this->fail("Not rejected: $name");
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidrecordunknown', $e->errorcode, $name);
            }
            $this->assertEquals($criteria, $DB->get_records('gradingform_matrix_criteria'), $name);
            $this->assertEquals($levels, $DB->get_records('gradingform_matrix_levels'), $name);
        }
    }

    /**
     * A method's own fields are compared too, so that a change to only such a field is noticed.
     */
    public function test_diff_uses_the_fields_of_the_repository(): void {
        $repository = new criteria_repository('criteria', 'levels', ['description', 'weight'], ['score', 'status']);
        $stored = [1 => ['description' => 'A', 'weight' => 1, 'levels' => [2 => ['score' => 0, 'status' => 'fail']]]];
        $compare = fn(array $new): change_level => $repository->diff()
            ->compare(new \stdClass(), $stored, true, new \stdClass(), $new, true)->level();
        $this->assertSame(change_level::NONE, $compare($stored));

        $new = $stored;
        $new[1]['weight'] = 2;
        $this->assertSame(change_level::TEXT, $compare($new));

        $new = $stored;
        $new[1]['levels'][2]['status'] = 'pass';
        $this->assertSame(change_level::TEXT, $compare($new));
    }

    /**
     * A change to a field that affects the grade counts as a score change, and other fields still don't.
     */
    public function test_grade_fields_count_as_score_changes(): void {
        $repository = new criteria_repository(
            'criteria',
            'levels',
            ['description', 'weight'],
            ['score', 'definition', 'factor'],
            ['weight', 'factor']
        );
        $levels = [2 => ['score' => 1, 'definition' => 'a', 'factor' => 1]];
        // The database returns numbers as strings with all their decimals.
        $stored = [1 => ['description' => 'A', 'weight' => '1.00000', 'levels' => $levels]];
        $compare = fn(array $new): change_level => $repository->diff()
            ->compare(new \stdClass(), $stored, true, new \stdClass(), $new, true)->level();

        $new = $stored;
        $new[1]['weight'] = 1.0;
        $this->assertSame(change_level::NONE, $compare($new));
        $new[1]['weight'] = 2;
        $this->assertSame(change_level::SCORES_CHANGED, $compare($new));

        $expected = [
            'factor' => change_level::SCORES_CHANGED,
            'score' => change_level::SCORES_CHANGED,
            'definition' => change_level::TEXT,
        ];
        foreach ($expected as $field => $level) {
            $new = $stored;
            $new[1]['levels'][2][$field] = 5;
            $this->assertSame($level, $compare($new), $field);
        }

        $new = $stored;
        $new[1]['description'] = 'B';
        $this->assertSame(change_level::TEXT, $compare($new));
    }

    /**
     * A misspelt field name is reported, as regrading would otherwise never be asked for.
     */
    public function test_unknown_grade_field(): void {
        $repository = new criteria_repository('criteria', 'levels', ['description', 'weight'], ['score'], ['wieght']);
        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('wieght');
        $repository->diff();
    }
}
