# Common complaints about Moodle rubrics

A survey of recurring complaints about the core Rubric advanced grading
method (`gradingform_rubric`), collected from the Moodle tracker, the
Moodle in English forums, university help pages and the plugins
directory. The aim is to inform the design of the matrix grading method
and the methods built on it (see `REFACTORING.md`).

Notes on sources:

- Tracker links use `tracker.moodle.org`, which now redirects to
  `moodle.atlassian.net`.
- Issue statuses were taken from search summaries in November 2026 and
  may have changed. Check the issue before quoting a status.
- Forum threads are user reports. A thread being listed here means the
  complaint was raised, not that it was confirmed as a bug.

## 1. Grade calculation surprises when no level is worth 0

The most common complaint. The rubric total is scaled from the rubric's
own range, not from zero:

```
grade = sum(g_i - min_i) / sum(max_i - min_i) * maxgrade
```

If the lowest level of each criterion is worth 1 point, a student who
gets the lowest level everywhere receives 0, not 1/max. Teachers then
report that the rubric is "giving the wrong grade".

- MoodleDocs, Rubrics, "Grade calculation" section, which advises adding
  a 0-point level or enabling "Calculate grade based on the rubric having
  a minimum score of 0": https://docs.moodle.org/503/en/Rubrics
- "Rubric giving the wrong Grade.":
  https://moodle.org/mod/forum/discuss.php?d=258819
- "Minimum Grades": https://moodle.org/mod/forum/discuss.php?d=256575
- "Rubrics Grading 0 so student fails if not":
  https://moodle.org/mod/forum/discuss.php?d=323832
- "Marks Level Grade as Zero":
  https://moodle.org/mod/forum/discuss.php?d=280569
- "Minimum Score for Each Rubric Criteria":
  https://moodle.org/mod/forum/discuss.php?d=376763
- MNHS EDS Helpdesk, "Rubric adding grades incorrectly (using negative
  grades)":
  https://medelearning.jitbit.com/helpdesk/KB/View/23411148-question-rubric-adding-grades-incorrectly-using-negative-grades-

**Matrix (November 2026):** "Calculate grade based on the rubric having
a minimum score of 0" (`lockzeropoints`) is on by default for new forms. The editor shows a
live summary of the share of the maximum grade that the lowest and highest possible totals
give, so a lowest total giving 0% is visible before grading starts. Code:
`gradingform_matrix_renderer::score_mapping_summary()`,
`level_sum_calculator::lowest_grade_fraction()`, `amd/src/local/scoremapping.js`. Tests:
`tests/matrixeditor_test.php`, `tests/local/framework/level_sum_calculator_test.php`,
`tests/behat/score_mapping_summary.feature`.

## 2. No explicit criterion weighting

Weighting can only be done indirectly, by scaling level points (for
example 0/1/2/3 against 0/2/4/6). Teachers want to give each criterion a
percentage weight, and weighted rubrics built by hand often total in ways
teachers don't expect.

- MDL-66440, "Formative Rubric With Criteria Weighting" (open):
  https://tracker.moodle.org/browse/MDL-66440
- MDL-60519, "Rubric criterion row weighting" (closed, linked to
  MDL-66440): https://tracker.moodle.org/browse/MDL-60519
- "Final grade not summing correctly using weighted rubric":
  https://moodle.org/mod/forum/discuss.php?d=458125
- "Help with marking - Marking Guide with weighting? Is there an
  alternative?": https://moodle.org/mod/forum/discuss.php?d=437964

## 3. Each level is a single fixed score; no point ranges

A grader can only award the exact points of the chosen level. Other
platforms allow a range per level (for example 60-69). Core declined
this; Catalyst IT maintain a separate plugin for it.

- MDL-33742, "Rubrics - ability to use a point range instead of just a
  single point value" (Won't Fix):
  https://tracker.moodle.org/browse/MDL-33742
- Ranged rubric plugin (`gradingform_rubric_ranges`), Catalyst IT /
  Dmitrii Metelkin: https://moodle.org/plugins/gradingform_rubric_ranges
  and https://github.com/catalyst/moodle-gradingform_rubric_ranges
- Known gap in that plugin: forum grading doesn't allow a value within
  the range: https://github.com/catalyst/moodle-gradingform_rubric_ranges/issues/21
- University of Bath, "Rubrics and Ranged Rubrics in Moodle":
  https://teachinghub.bath.ac.uk/guide/rubrics-ranged-rubrics/
- Monash University, "Grade using ranged rubrics":
  https://www.monash.edu/learning-teaching/teachhq/moodle/assignment/how-to/grade-using-ranged-rubrics

## 4. No overriding or typing the final grade

The grade comes only from the rubric. Graders cannot adjust it or type a
value, and cannot combine the rubric with a manual mark.

- "How to override Rubric grade?":
  https://moodle.org/mod/forum/discuss.php?d=445799
- "Grading using Rubrics + manual grade":
  https://moodle.org/mod/forum/discuss.php?d=443777
- "Rubric Grading": https://moodle.org/mod/forum/discuss.php?d=455120
- LSUA IET Knowledge Base, "Editing a Rubric Based Grade in Moodle -
  4.5":
  https://helpdesk.lsua.edu/support/solutions/articles/48001277276-editing-a-rubric-based-grade-in-moodle-4-5

## 5. Rounding and decimals

Users report that the final rubric grade is rounded, and that decimal
level scores only behave sensibly when every criterion has a 0 level.

- "Rubrics with decimal numbers in the final grade?":
  https://moodle.org/mod/forum/discuss.php?d=230528

## 6. Editing a rubric after marking has started

Once marking starts, structural changes (adding or removing criteria or
levels) force a regrade. Students can't see the rubric until each
submission is opened and saved again. Teachers find the warning
confusing, and regrading a whole cohort is tedious.

- "Moodle 3.3 Rubric definition was changed...":
  https://moodle.org/mod/forum/discuss.php?d=364792
- "Advanced grading and changing the grading form after grading":
  https://moodle.org/mod/forum/discuss.php?d=452827
- "Crossed out grade after regrade":
  https://moodle.org/mod/forum/discuss.php?d=361453
- "reset rubric Moodle 2.2":
  https://moodle.org/mod/forum/discuss.php?d=193873
- "Advanced grading problems with the rubric tool in Moodle 2.4":
  https://moodle.org/mod/forum/discuss.php?d=254690

## 7. Students can't see the rubric or their marked rubric

Several separate complaints:

- Students can't see the rubric definition before they submit.
- In forum grading, students can't see the rubric or how they were
  graded.
- Hiding the grade item in the gradebook also hides the marked rubric and
  feedback.

Sources:

- MDL-30771, "Students unable to view rubric definition prior to
  submission": https://tracker.moodle.org/browse/MDL-30771
- MDL-68133, rubric not visible to students in forum grading (cited in
  the forum thread below): https://tracker.moodle.org/browse/MDL-68133
- "Rubrics in the Forums: The student cannot see the rubric or how it
  was graded": https://moodle.org/mod/forum/discuss.php?d=453580
- "Students can see the rubric, but not the grades":
  https://moodle.org/mod/forum/discuss.php?d=460944

## 8. Layout, responsiveness and accessibility

The rubric is a wide HTML table. In the assignment grader it is squeezed
into a narrow side panel. It also handles many levels, small screens and
increased text spacing badly.

- MDL-70250, "Rebuild the rubric to be more responsive" (open):
  https://tracker.moodle.org/browse/MDL-70250
- MDL-30780, "Rubrics criterion with many levels":
  https://tracker.moodle.org/browse/MDL-30780
- MDL-74812, "Accessibility issues found on assignment with rubrics"
  (fixed 3.11.8 / 4.0.2; text clipping, overlap, green text contrast):
  https://tracker.moodle.org/browse/MDL-74812
- "Rubric much too small/narrow on grading interface page - solution":
  https://moodle.org/mod/forum/discuss.php?d=435238

**Matrix (November 2026):** when grading, reviewing, viewing and previewing, the form reflows
with CSS container queries: a grid when wide, criteria stacked in the grader's side panel, and
levels stacked once each would be narrower than about 120px, earlier for criteria with many
levels (MDL-30780). Colours come from the theme, so dark mode works. axe (WCAG 2.2 AA) passes on
the editor, grading form and student view, and text-spacing overrides (WCAG 1.4.12) clip
nothing. Code: `styles.css`, `display_mode::css_class()`. Tests:
`tests/behat/accessibility.feature`.

## 9. Clunky rubric editor

Building large rubrics in the form is slow. A long-standing request to
duplicate criteria was fixed in 3.0, but users still ask for easier
editing and for building rubrics from spreadsheets.

- MDL-50283, "Improve Rubric interface to include the ability to
  duplicate rows" (fixed 3.0):
  https://tracker.moodle.org/browse/MDL-50283
- Third-party "Moodle Rubric Importer" Chrome extension (fills the
  editor from Excel):
  https://chromewebstore.google.com/detail/moodle-rubric-importer/mibgeikbmhnmicoopgofmcaebkoplpch

## 10. No import/export of rubric definitions

You can't export a rubric as a file and import it elsewhere. The
workarounds are shared templates (site-wide, needs a manager) or backing
up and restoring a dummy assignment that holds the rubric.

- MDL-41296, "Export and import rubric definitions" (open):
  https://tracker.moodle.org/browse/MDL-41296
- "Rubrics Import / Export values":
  https://moodle.org/mod/forum/discuss.php?d=192332
- "How about a block for import/export BTEC/rubric/advanced grading?":
  https://moodle.org/mod/forum/discuss.php?d=322952

**Matrix (November 2026):** grading forms can be exported as JSON and imported on any site.
Import also accepts a spreadsheet (.csv, .xlsx, .ods) with one row per criterion and a
definition and points column for each level, which covers the "build rubrics from
spreadsheets" request in item 9 without a browser extension. Code: `import.php`,
`classes/local/framework/spreadsheet_reader.php`, `definition_importer::from_rows()`. Tests:
`tests/local/framework/spreadsheet_reader_test.php`, `definition_importer_test.php`,
`tests/import_export_test.php`, `tests/behat/import_spreadsheet.feature`.

## 11. Poor reporting of criterion-level results

Core grade exports contain only the final grade and summary feedback,
not the level chosen or the remark for each criterion. Departments
needing per-criterion records rely on third-party reports.

- MDL-32089, exporting rubric levels and feedback:
  https://tracker.moodle.org/browse/MDL-32089
- Advanced Grading report (`report_advancedgrading`), Marcus Green:
  https://github.com/marcusgreen/moodle-report_advancedgrading and
  https://marketplace.moodle.com/plugins/report_advancedgrading
- Rubrics report (`gradereport_rubrics`):
  https://moodle.org/plugins/gradereport_rubrics
- Rubric grading report (`report_rubricgrading`), cwarwicker:
  https://github.com/cwarwicker/moodle-report_rubricgrading
- Component grades export (`report_componentgrades`), pauln:
  https://github.com/pauln/moodle-report_componentgrades

**Matrix (November 2026):** **View results** on the editing page shows and downloads one row per
graded person with the level, points and remark for each criterion, the total and the grade
as a percentage, in any core data format. Assign and forum items are matched to users. Code:
`results.php`, `classes/reportbuilder/local/systemreports/results.php`,
`classes/local/framework/item_resolver.php`. Tests:
`tests/reportbuilder/local/systemreports/results_test.php`, `tests/behat/view_results.feature`.

## 12. Scales and negative scores

With a scale as the grade type, the rubric score is mapped onto the scale
automatically and the grader can't pick a scale item. Negative level
scores (penalties) need the "minimum score of 0" option, or the results
are unexpected.

- "Using a Scale and a Rubric for Grading":
  https://moodle.org/mod/forum/discuss.php?d=432658
- MDL-54111, "Allow negative numbers in Rubric Tool Descriptors for
  grading": https://tracker.moodle.org/browse/MDL-54111

## 13. No formatting, line breaks or filters in rubric text

Rubric criteria, levels and remarks are plain text. Line breaks are lost, so a long level
or remark reads as "one big line", and bold, italics and lists aren't possible. Text filters
don't run, so multi-language sites can't give each reader their own language, and glossary
links and maths don't work. HTML was removed for security reasons (MDL-46223). The marking
guide got filters and simple HTML in Moodle 4.2 (MDL-31235); rubric did not.

- MDL-77404, "Support text format for rubrics criteria and levels" (open):
  https://moodle.atlassian.net/browse/MDL-77404
- MDL-31235, the marking guide change: https://moodle.atlassian.net/browse/MDL-31235
- MDL-50414, "Filters not applied to rubric text" (closed as a duplicate; sites still apply
  its patch): https://moodle.atlassian.net/browse/MDL-50414
- MDL-85382, "Rubric formatting with editor" (duplicate):
  https://moodle.atlassian.net/browse/MDL-85382

**Matrix (November 2026):** criteria and levels are Markdown, with a live preview in the
editor, so bold, italics, lists and line breaks work without an HTML editor. Everything shown
goes through Moodle's text filters, including multi-language content, accessible names and
downloads. Remarks keep their line breaks and run through filters, but HTML in them is shown
as typed. Code: `renderer.php` (`plain_text()`, `remark_html()`), `render_text` in `local_gradinglib`,
`classes/controller.php` (`get_download_name()`). Tests: `tests/renderer_test.php`,
`tests/behat/multilang.feature`. Plan: `docs/multilang-filter-plan.md`.

## Related grading-method plugins

Other plugins that address some of these complaints:

- Grading methods category in the plugins directory:
  https://moodle.org/plugins/browse.php?list=category&id=39
- Developer docs for advanced grading methods:
  https://docs.moodle.org/dev/Advanced_grading_methods
- Learning Analytics Enriched Rubric:
  https://docs.moodle.org/402/en/Learning_Analytics_Enriched_Rubric
