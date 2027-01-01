# Matrix grading method (gradingform_matrix)

An advanced grading method for Moodle, forked from core **Rubric**
(`gradingform_rubric`). It behaves like the standard rubric — a grid of criteria and
scored levels used to grade activities such as assignments — with a set of presentation
and front-end changes layered on top.

- **Component:** `gradingform_matrix`
- **Type:** Grading method (`grade/grading/form/`)
- **Based on:** core `gradingform_rubric`
- **Requires:** Moodle 5.x (`$plugin->requires = 2025092600`)
- **Maturity:** Stable

## What it does

Lets a teacher define a matrix of **criteria** (rows), each with a set of scored
**levels** (cells). Students are graded by selecting one level per criterion; the points
map onto the activity's grade range. Supports drafts, re-grading prompts, per-criterion
remarks, and the same display options as core rubric (show/hide scores and descriptions
to teacher/student, sort order, lock zero points).

## How it differs from core rubric

This is a fork, not a configuration of rubric. The functional changes:

### 1. Markdown rendering of criteria and levels
Criterion descriptions and level definitions are rendered as **Markdown** in all display
modes (preview, evaluate, review, view) instead of being plain-text escaped.
- `renderer.php` — `format_text($criterion['description'], FORMAT_MARKDOWN)` and
  `format_text($level['definition'], FORMAT_MARKDOWN)` (core rubric uses `s()`).
- Edit-mode textareas and frozen hidden inputs still round-trip the **raw** text;
  aria-labels stay plain text.
- Note: per-field input formats are not stored yet (MDL-31235), so the format is
  hardcoded to Markdown rather than read from `descriptionformat` / `definitionformat`.

### 2. Front-end grading JavaScript migrated to AMD, with popout support
The student-facing grading interaction was migrated from the legacy YUI module
(`js/rubric.js`, `M.gradingform_rubric.init`) to an AMD module.
- `amd/src/matrix.js` (`gradingform_matrix/matrix`), loaded via
  `js_call_amd('gradingform_matrix/matrix', 'init', ...)` in `lib.php`.
- Handles level cell click / keyboard toggling and **popout-aware sizing** — it observes
  the `.popout` / `.felement` container so the matrix resizes correctly when the grading
  panel is popped out.
- The **editor** UI (add/delete/reorder criteria and levels) still uses the legacy YUI
  module `js/matrixeditor.js`.

### 3. Fits narrow panels; follows the theme's colours
When grading, reviewing, viewing and previewing, the criteria reflow to fit the space: a grid
when wide, stacked in the grader's side panel, and levels listed one above another when there
are too many to fit side by side. Addresses complaint 8 in `docs/complaints.md` (MDL-70250,
MDL-30780).
- `classes/local/framework/display_mode.php` — `css_class()` adds `reflow` to the modes that fold, or `reflow-popout` when
  the site setting `stacknarrow` (`classes/local/layout_settings.php`) is off, so only the popout folds
- `styles.css` — the `matrix` and `matrixlevels` size containers; colours from Bootstrap variables, so dark mode works
- `tests/behat/accessibility.feature` — axe checks on the editor, grading form and student view

### 4. Live score-to-grade summary in the editor
Above the criteria, the editor shows what share of the maximum grade the lowest and highest
possible totals give, and updates it as scores, levels, criteria or `lockzeropoints` change.
It addresses Rubric's most common complaint: a grade of 0 for the lowest levels when those
levels are worth points (see `docs/complaints.md`, item 1).
- `renderer.php` — `score_mapping_summary()` (first render, no-JS)
- `classes/local/framework/level_sum_calculator.php` — `lowest_grade_fraction()`
- `amd/src/local/scoremapping.js` — live updates (repeats the calculation)

### 5. Per-criterion results
`results.php`, linked from the editor as **View results**, shows and downloads one row per graded
item with the level, points and remark for each criterion, as a Report Builder table with sorting and filters. Core
grade exports hold only the final grade (see `docs/complaints.md`, item 11).
- `classes/reportbuilder/local/systemreports/results.php` — columns, filters and query
- `classes/hook_callbacks.php` — **Grading results** link in the activity's menu
- `classes/reportbuilder/local/filters/group.php` — group filter of the results
- `classes/local/results_columns.php` — which columns of the results a user has hidden
- `classes/local/results_download.php` — the file, in any core data format
- `classes/local/framework/item_resolver.php` — item id → user (assign, forum)

### 6. Import criteria from a spreadsheet
The Import page also takes `.csv`, `.xlsx` and `.ods`: one row per criterion, then a definition
and points column for each level, with an optional header row. Addresses complaints 9 and 10 in
`docs/complaints.md`.
- `classes/local/framework/spreadsheet_reader.php` — reads CSV, or the first sheet with core's PhpSpreadsheet (values only)
- `classes/local/framework/definition_importer.php` — `from_rows()`
- `cli/import.php` — the same import from the command line, for scripted set-up of many activities

### 7. Multi-language text
Criteria, levels, remarks, accessible names and downloads go through Moodle's text filters,
so multi-language content shows in the reader's language. Rubric escapes them with `s()`, so
its readers see every language at once.
- `renderer.php` — `plain_text()`, `remark_html()`
- `classes/controller.php` — `get_download_name()`

### 8. Frequently used comments
Each form can have a list of comments, as in core's Marking guide. When grading, **Insert frequently used
comment** under a remark adds one of them to it. Students never see the list.
- `classes/controller.php` — `comment_repository()`, saving without asking for regrading
- `renderer.php` — `comments_context()`, `templates/comments.mustache`, `amd/src/local/comments.js` — the list in the editor
- `local_gradinglib/commentchooser` — the button and the list to choose from

### 9. Markdown in remarks
The person graded sees a remark's Markdown formatted, and the marker can preview it. HTML in a remark shows as typed.
- `renderer.php` — `remark_html()`, `remark_plain_text()`
- `local_gradinglib\text_formatter`, `local_gradinglib/remarkpreview` — the formatting and the **Preview** button

### 10. Naming / packaging
All identifiers, language strings, tests and backup classes are renamed
`rubric` → `matrix` (e.g. `gradingform_matrix_controller`,
`backup_gradingform_matrix_plugin`, `edit_matrix.feature`).

## Layout

```
edit.php / preview.php            Editor and preview entry pages
edit_form.php / matrixeditor.php  Editor form + custom QuickForm element
lib.php                           Controller + instance classes (grade calc, DB)
renderer.php                      HTML rendering for all display modes
amd/src/matrix.js                 Front-end grading (AMD, popout-aware)
js/matrixeditor.js                Editor UI (legacy YUI)
templates/grades/grader/...       Grading panel Mustache templates
classes/grades/.../external/      fetch + store web services (grading panel)
classes/privacy/provider.php      GDPR provider (fillings table)
backup/moodle2/                   Backup / restore
db/services.php, db/upgrade.php   WS definitions, upgrade steps
tests/                            PHPUnit + Behat + data generators
```

## Database tables

- `gradingform_matrix_criteria` — criteria (description, sortorder)
- `gradingform_matrix_levels` — levels per criterion (score, definition)
- `gradingform_matrix_fillings` — per-grade selections + remarks

## Installation

First install [`local_gradinglib`](https://github.com/marcusgreen/moodle-local_gradinglib) in
`local/gradinglib`. It holds code shared with other grading methods, and Matrix doesn't install without it. **If you are
upgrading from a version before 2027010100, install the library before you upgrade.**

Copy this directory to `grade/grading/form/matrix` in the Moodle tree and visit
**Site administration → Notifications** to install. Then select **Matrix** as the
grading method on a gradable activity (e.g. Assignment → *Advanced grading*).


## Licence

GNU GPL v3 or later — same as Moodle core.
