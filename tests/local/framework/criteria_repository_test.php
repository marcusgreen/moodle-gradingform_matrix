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

    /**
     * Criteria without levels, such as those of a marking guide, are saved, loaded, compared and deleted.
     */
    public function test_criteria_without_levels(): void {
        global $DB;
        $this->resetAfterTest();
        // Matrix has no table without levels, so this makes one like that of a marking guide.
        $name = 'gradingform_matrix_nolevels';
        $table = new \xmldb_table($name);
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('definitionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        foreach (['description', 'markers'] as $field) {
            $table->add_field($field, XMLDB_TYPE_TEXT);
            $table->add_field($field . 'format', XMLDB_TYPE_INTEGER, '2');
        }
        $table->add_field('maxscore', XMLDB_TYPE_NUMBER, '10, 5', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $DB->get_manager()->create_temp_table($table);
        try {
            $this->check_criteria_without_levels($name);
        } finally {
            $DB->get_manager()->drop_table($table);
        }
    }

    /**
     * Checks saving, loading, comparing and deleting criteria without levels.
     *
     * @param string $table criteria table, without prefix
     */
    protected function check_criteria_without_levels(string $table): void {
        global $DB;
        $fields = ['sortorder', 'description', 'descriptionformat', 'markers', 'markersformat', 'maxscore'];
        $repository = new criteria_repository($table, null, $fields, gradefields: ['maxscore']);
        $definition = ['method' => 'matrix', 'timecreated' => 1, 'usercreated' => 2, 'timemodified' => 1, 'usermodified' => 2];
        $definitionid = $DB->insert_record('grading_definitions', ['areaid' => 1001] + $definition);
        $otherid = $DB->insert_record('grading_definitions', ['areaid' => 1002] + $definition);
        $load = fn(int $areaid = 1001): array => $repository->load($areaid, 'matrix')[1];
        $this->assertSame([], $load());

        $repository->save($definitionid, [
            'NEWID1' => ['sortorder' => 2, 'description' => 'B', 'maxscore' => 5],
            'NEWID2' => ['sortorder' => 1, 'description' => 'A', 'markers' => 'For markers', 'maxscore' => 10],
        ], []);
        $repository->save($otherid, ['NEWID1' => ['sortorder' => 1, 'description' => 'Other', 'maxscore' => 1]], []);
        $stored = $load();
        $this->assertSame(['A', 'B'], array_column($stored, 'description'));
        $first = array_key_first($stored);
        $second = array_key_last($stored);
        $this->assertArrayNotHasKey('levels', $stored[$first]);
        // Every text without a format is stored as Markdown.
        $this->assertEquals(FORMAT_MARKDOWN, $stored[$first]['descriptionformat']);
        $this->assertEquals(FORMAT_MARKDOWN, $stored[$first]['markersformat']);

        $compare = fn(array $new): change_level => $repository->diff()
            ->compare(new \stdClass(), $stored, true, new \stdClass(), $new, true)->level();
        $this->assertSame(change_level::NONE, $compare($stored));
        $new = $stored;
        $new[$first]['description'] = 'Changed';
        $this->assertSame(change_level::TEXT, $compare($new));
        $new[$first]['maxscore'] = 20;
        $this->assertSame(change_level::SCORES_CHANGED, $compare($new));
        $this->assertSame(change_level::CRITERIA_ADDED, $compare($stored + ['NEWID1' => ['maxscore' => 1]]));
        unset($new[$second]);
        $this->assertSame(change_level::SCORES_CHANGED, $compare(array_diff_key($stored, [$second => true])));

        // Another definition's criterion and any level are refused, and nothing is written.
        $refused = [
            'foreign criterion' => $new + [array_key_first($load(1002)) => ['description' => 'Changed']],
            'new level' => [$first => $new[$first] + ['levels' => ['NEWID1' => ['score' => 1]]]],
            'level by id' => [$first => $new[$first] + ['levels' => [1 => ['score' => 1]]]],
        ];
        foreach ($refused as $name => $submitted) {
            try {
                $repository->save($definitionid, $submitted, $stored);
                $this->fail("Not rejected: $name");
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidrecordunknown', $e->errorcode, $name);
            }
            $this->assertEquals($stored, $load(), $name);
        }

        // Changes the first criterion and removes the second.
        $repository->save($definitionid, $new, $stored);
        $saved = $load();
        $this->assertSame([$first], array_keys($saved));
        $this->assertSame('Changed', $saved[$first]['description']);
        $this->assertEquals(20, $saved[$first]['maxscore']);

        $repository->delete_for_definition($definitionid);
        $this->assertSame([], $load());
        $this->assertCount(1, $load(1002));
    }
}
