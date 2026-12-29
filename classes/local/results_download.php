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

use core\dataformat;
use core_reportbuilder\system_report;
use core_reportbuilder\table\system_report_table;

/**
 * Downloads a system report, keeping text that looks like HTML.
 *
 * Core's own download decodes each cell and then removes anything that looks like a tag, so a remark such as
 * "Use a <section> tag" would lose a word. Here the tags are removed first and the text is decoded last.
 *
 * The file has the columns, filters and sort order that the user has on the page.
 *
 * @package    gradingform_matrix
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class results_download {
    /** @var system_report_table */
    protected readonly system_report_table $table;

    /**
     * Constructor.
     *
     * @param system_report $report created with the parameters for a file; core reuses it for the table
     * @param string $dataformat name of a dataformat plugin
     */
    public function __construct(
        system_report $report,
        /** @var string name of a dataformat plugin */
        protected readonly string $dataformat,
    ) {
        // Creating the table checks again that the user may view the report.
        $this->table = system_report_table::create(
            (int)$report->get_report_persistent()->get('id'),
            $report->get_parameters()
        );
        $this->table->guess_base_url();
        $this->table->setup();
    }

    /**
     * Sends the file.
     *
     * @param string $filename without extension
     */
    public function send(string $filename): void {
        dataformat::download_data(
            $filename,
            $this->dataformat,
            $this->columns(),
            $this->rows(),
            fn(array $row, bool $supportshtml): array => $supportshtml ? $row : array_map(self::to_text(...), $row)
        );
    }

    /**
     * The column names, as plain text.
     *
     * @return string[] keyed by column alias
     */
    public function columns(): array {
        return array_map(self::to_text(...), array_combine(array_keys($this->table->columns), $this->table->headers));
    }

    /**
     * The rows, with cells as HTML or numbers.
     *
     * @return \Generator arrays keyed by column alias
     */
    public function rows(): \Generator {
        // One page that holds everything, whichever page the user is on. Core's download mode would start the file here.
        $this->table->set_page_number(1);
        $this->table->query_db(max(1, $this->table->get_total_row_count()), false);
        try {
            foreach ($this->table->rawdata as $record) {
                $row = $this->table->format_row($record);
                yield array_map(fn($alias) => $row[$alias], array_combine(
                    array_keys($this->table->columns),
                    array_keys($this->table->columns)
                ));
            }
        } finally {
            $this->table->close_recordset();
        }
    }

    /**
     * Converts a cell to plain text. Numbers are left as they are.
     *
     * @param mixed $cell
     * @return mixed
     */
    public static function to_text(mixed $cell): mixed {
        return is_string($cell) ? html_entity_decode(strip_tags($cell), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $cell;
    }
}
