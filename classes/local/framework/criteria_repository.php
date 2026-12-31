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
 * Reads and writes a definition's criteria, and their levels if the grading method has them.
 *
 * Table names are passed in because each grading method owns its own tables.
 * They must be trusted constants, never user input.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class criteria_repository {
    /** Fields copied from {grading_definitions}. */
    private const DEFINITION_FIELDS = ['id', 'name', 'description', 'descriptionformat', 'status', 'copiedfromid',
        'timecreated', 'usercreated', 'timemodified', 'usermodified', 'timecopied', 'options'];

    /**
     * Constructor.
     *
     * @param string $criteriatable criteria table, without prefix
     * @param string|null $levelstable levels table, without prefix, or null if criteria have no levels
     * @param string[] $criterionfields criterion fields besides id and definitionid
     * @param string[] $levelfields level fields besides id and criterionid
     * @param string[] $gradefields which of these fields affect the grade, besides a level's score. Changing one asks for
     *     regrading
     */
    public function __construct(
        /** @var string criteria table, without prefix */
        protected readonly string $criteriatable,
        /** @var string|null levels table, without prefix, or null if criteria have no levels */
        protected readonly ?string $levelstable,
        /** @var string[] criterion fields besides id and definitionid */
        protected readonly array $criterionfields = ['sortorder', 'description', 'descriptionformat'],
        /** @var string[] level fields besides id and criterionid */
        protected readonly array $levelfields = ['score', 'definition', 'definitionformat'],
        /** @var string[] which of these fields affect the grade, besides a level's score */
        protected readonly array $gradefields = [],
    ) {
    }

    /**
     * Returns the comparison for the fields that this repository saves.
     *
     * @return definition_diff
     */
    public function diff(): definition_diff {
        return new definition_diff(
            $this->criterionfields,
            $this->levelstable === null ? [] : $this->levelfields,
            $this->gradefields
        );
    }

    /**
     * Loads the active definition of an area with its criteria and levels in one query.
     *
     * @param int $areaid
     * @param string $method grading method name
     * @return array|null [definition record, criteria keyed by id], or null. If the method has levels, each criterion
     *     has 'levels' keyed by id
     */
    public function load(int $areaid, string $method): ?array {
        global $DB;

        $columns = array_map(fn($f) => "c.$f AS c_$f", array_merge(['id'], $this->criterionfields));
        $leveljoin = '';
        $levelorder = '';
        if ($this->levelstable !== null) {
            $columns = array_merge($columns, array_map(fn($f) => "l.$f AS l_$f", array_merge(['id'], $this->levelfields)));
            $leveljoin = "LEFT JOIN {{$this->levelstable}} l ON l.criterionid = c.id";
            $levelorder = ', l.score, l.id';
        }
        $columns = implode(', ', $columns);
        $sql = "SELECT gd.*, $columns
                  FROM {grading_definitions} gd
             LEFT JOIN {{$this->criteriatable}} c ON c.definitionid = gd.id
                       $leveljoin
                 WHERE gd.areaid = :areaid AND gd.method = :method
              ORDER BY c.sortorder, c.id$levelorder";
        $rs = $DB->get_recordset_sql($sql, ['areaid' => $areaid, 'method' => $method]);

        $definition = null;
        $criteria = [];
        foreach ($rs as $record) {
            if ($definition === null) {
                $definition = new \stdClass();
                foreach (self::DEFINITION_FIELDS as $field) {
                    $definition->$field = $record->$field;
                }
            }
            $cid = $record->c_id;
            if (!empty($cid) && !isset($criteria[$cid])) {
                foreach (array_merge(['id'], $this->criterionfields) as $field) {
                    $criteria[$cid][$field] = $record->{'c_' . $field};
                }
                if ($this->levelstable !== null) {
                    $criteria[$cid]['levels'] = [];
                }
            }
            if (!empty($record->l_id)) {
                foreach (array_merge(['id'], $this->levelfields) as $field) {
                    $value = $record->{'l_' . $field};
                    if ($field === 'score') {
                        // Avoids displaying 1.00000.
                        $value = (float)$value;
                    }
                    $criteria[$cid]['levels'][$record->l_id][$field] = $value;
                }
            }
        }
        $rs->close();

        return $definition === null ? null : [$definition, $criteria];
    }

    /**
     * Writes submitted criteria and levels: inserts new ones, updates changed fields, deletes removed ones.
     *
     * Call inside a transaction. Level scores must already be normalised to numbers. New criteria
     * and levels without a format are stored as Markdown, the format the editor writes in.
     *
     * @param int $definitionid
     * @param array $newcriteria submitted criteria keyed by id or NEWIDn
     * @param array $currentcriteria stored criteria
     * @throws \moodle_exception if a submitted criterion or level is neither new nor part of this definition
     */
    public function save(int $definitionid, array $newcriteria, array $currentcriteria): void {
        global $DB;
        $this->require_known_ids($newcriteria, $currentcriteria);
        $diff = $this->diff();

        foreach ($newcriteria as $id => $criterion) {
            $levels = $criterion['levels'] ?? [];
            if (definition_diff::is_new_id($id)) {
                $data = array_intersect_key($criterion, array_flip($this->criterionfields))
                    + ['definitionid' => $definitionid, 'descriptionformat' => FORMAT_MARKDOWN]
                    + array_fill_keys(preg_grep('/format$/', $this->criterionfields), FORMAT_MARKDOWN);
                $id = $DB->insert_record($this->criteriatable, $data);
            } else {
                $stored = $currentcriteria[$id];
                $changed = $diff->changed_fields($this->criterionfields, $criterion, $stored);
                if ($changed) {
                    $DB->update_record($this->criteriatable, ['id' => $id] + array_intersect_key($criterion, array_flip($changed)));
                }
                $removed = array_diff(array_keys($stored['levels'] ?? []), array_keys($levels));
                if ($removed) {
                    $DB->delete_records_list($this->levelstable, 'id', $removed);
                }
            }
            foreach ($levels as $levelid => $level) {
                if (definition_diff::is_new_id($levelid)) {
                    $data = array_intersect_key($level, array_flip($this->levelfields))
                        + ['criterionid' => $id, 'definitionformat' => FORMAT_MARKDOWN];
                    $DB->insert_record($this->levelstable, $data);
                } else {
                    $stored = $currentcriteria[$id]['levels'][$levelid];
                    $changed = $diff->changed_fields($this->levelfields, $level, $stored);
                    if ($changed) {
                        $record = ['id' => $levelid] + array_intersect_key($level, array_flip($changed));
                        $DB->update_record($this->levelstable, $record);
                    }
                }
            }
        }

        $removed = array_diff(array_keys($currentcriteria), array_keys($newcriteria));
        if ($removed) {
            if ($this->levelstable !== null) {
                $DB->delete_records_list($this->levelstable, 'criterionid', $removed);
            }
            $DB->delete_records_list($this->criteriatable, 'id', $removed);
        }
    }

    /**
     * Fails if a submitted criterion or level is neither new nor part of the stored definition.
     *
     * Any level is refused if criteria have no levels.
     *
     * The ids come from the browser, so without this check a request could change another definition's records.
     *
     * @param array $newcriteria submitted criteria keyed by id or NEWIDn
     * @param array $currentcriteria stored criteria
     * @throws \moodle_exception
     */
    protected function require_known_ids(array $newcriteria, array $currentcriteria): void {
        foreach ($newcriteria as $id => $criterion) {
            if (!definition_diff::is_new_id($id) && !array_key_exists($id, $currentcriteria)) {
                throw new \moodle_exception('invalidrecordunknown', 'error', '', null, "Unknown criterion id: $id");
            }
            // A level must belong to the criterion it was submitted under, so a new criterion only takes new levels.
            $storedlevels = $currentcriteria[$id]['levels'] ?? [];
            foreach (array_keys($criterion['levels'] ?? []) as $levelid) {
                $isnew = $this->levelstable !== null && definition_diff::is_new_id($levelid);
                if (!$isnew && !array_key_exists($levelid, $storedlevels)) {
                    throw new \moodle_exception('invalidrecordunknown', 'error', '', null, "Unknown level id: $levelid");
                }
            }
        }
    }

    /**
     * Deletes all criteria of a definition, with their levels.
     *
     * @param int $definitionid
     */
    public function delete_for_definition(int $definitionid): void {
        global $DB;
        if ($this->levelstable !== null) {
            $DB->delete_records_select(
                $this->levelstable,
                "criterionid IN (SELECT id FROM {{$this->criteriatable}} WHERE definitionid = :definitionid)",
                ['definitionid' => $definitionid]
            );
        }
        $DB->delete_records($this->criteriatable, ['definitionid' => $definitionid]);
    }
}
