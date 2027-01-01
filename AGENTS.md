# Working on gradingform_matrix

Guidance for AI coding assistants, and for people new to the code. Keep it short, and correct it when the code changes.

## What this is

A Moodle advanced grading method: criteria with levels, like core's rubric, which it was forked from. Its main purpose is
to be a **base for new grading methods** that is easier to change than core's rubric and marking guide. So prefer the
change that keeps the parts separate over the shortest one.

It is alpha, needs Moodle 5.1 or later (`version.php`), and lives in `public/grade/grading/form/matrix`.

## Rules

- **Never edit Moodle core.** If core is in the way, work around it in the plugin and say so in a comment.
- **Validate on the server.** Web services save fillings without the form's checks, so limits in HTML or JavaScript are not
  enough. Put them in `filling_validator` (grading) or `definition_validator` (editing).
- **`classes/local/framework/` is shared code.** Use neutral names there (`criterion`, `level`, `filling`, `definition`),
  and pass in table names and the language component. Don't mention Matrix or its tables.
- **Calculators are pure:** no database, no formatting, no `get_string()`.
- **Don't make another grading method depend on this plugin.** Core offers every installed `gradingform` plugin to teachers
  and has no way to disable one. Depend on the library [`local_gradinglib`](https://github.com/marcusgreen/moodle-local_gradinglib)
  for the code it has, and copy the rest.
- **This plugin needs `local_gradinglib`,** in `public/local/gradinglib`. Its rules are in its own `AGENTS.md`. Other methods
  use it too, so a change there must not break them, and needs its own commit and version.
- **Don't add a framework for one case.** Add a class, field or option when something uses it.
- Text on screen comes from `lang/en/gradingform_matrix.php`. Keep the strings in alphabetical order.
- Escape what users typed. Criteria and levels are Markdown and go through `format_text()`; remarks are Markdown
  too, but HTML in them is shown as typed, so use `remark_html()` in `renderer.php`.

## Words

| Word | Meaning |
|---|---|
| definition | A grading form: its name, options and criteria. Core stores it in `grading_definitions` |
| criterion, level | A row of the form, and one of the choices in it, with a score |
| instance | One marking of one item with the form. Core stores it in `grading_instances` |
| filling | What was chosen and written for one criterion in an instance |
| item | What is graded. Its id is an `assign_grades` or `forum_grades` id, **not** a user id. See `item_resolver` |
| `NEWID1` | Key of a criterion or level in the editor that isn't saved yet |

## Where things are

| To change | Edit |
|---|---|
| How the grade is calculated | `grade_calculator()` in `classes/controller.php`: return your own `grade_calculator`. See the traps below |
| What a complete or valid marking is | `classes/local/framework/filling_validator.php` |
| What makes a form ready to use | `classes/local/framework/definition_validator.php` |
| Which edits need regrading | `definition_diff` and `change_level` in the library, `gradefields` in `criteria_repository()` in `classes/controller.php` |
| Reading and saving criteria and levels | `criteria_repository` in the library |
| Reading and saving markings | `filling_repository` in the library, `classes/instance.php` |
| Frequently used comments | `comment_repository()` in `classes/controller.php`, `comments_context()` in `renderer.php`, `amd/src/local/comments.js`. The chooser is `commentchooser.js` in the library |
| Options of a form | `get_default_options()` in `classes/controller.php`, `options_context()` in `renderer.php` |
| HTML of the form | `renderer.php` (data), `templates/` (markup), `styles.css` |
| Which parts show in which mode | `classes/local/framework/display_mode.php` |
| Editor | `edit.php`, `edit_form.php`, `matrixeditor.php`, `amd/src/matrixeditor.js` |
| Grading in the browser | `amd/src/matrix.js` |
| Popout's maximise button and resize grip, text previews in the editor | `popout.js`, `repository.js` and `external/render_text.php` in the library |
| Grading panel (whole forum grading) | `classes/grades/.../fetch.php` and `store.php`, `templates/grades/grader/gradingpanel.mustache` |
| Import and export | `definition_exporter.php`, `definition_importer.php`, `definition_transfer.php`, `spreadsheet_reader.php` in the framework |
| Site settings | `settings.php`. The library shows them, see the traps below |
| AI assistant | `classes/local/ai_form.php`: the instructions to the AI, the check of a proposal, its preview, and how it is saved. The rest is `classes/ai/`, `classes/external/ai_*.php` and `aiassistant.js` in the library |
| Results page | `results.php`, `classes/reportbuilder/` |

`lib.php` is only a stub that core includes. The controller and instance classes are in `classes/`.

What happens:

- **Saving a form:** `matrixeditor.php` tidies and validates the submitted data, then `update_or_check_matrix()` in the
  controller compares it with the stored form (`definition_diff`) and saves it (`criteria_repository`).
- **Grading:** core calls `update()` on the instance, which filters the data (`filling_validator`) and saves it
  (`filling_repository`), then `get_grade()`, which asks the calculator.

## Traps

- **The lists of criterion and level fields are in one place:** the constructor arguments of `criteria_repository`, set in
  `criteria_repository()` in the controller. A field that isn't in the list is not loaded, compared or saved, and there is
  no error. Get the comparison from `criteria_repository()->diff()`, not with `new definition_diff()`.
- **A change to a new field counts as a text change,** which doesn't ask for regrading. If the field affects the grade, such
  as a weight, also name it in the `gradefields` argument of `criteria_repository`.
- **Replacing the calculator is not enough** if the possible range changes. `get_min_max_score()` in the controller,
  `score_mapping_summary()` in the renderer and the results report call `level_sum_calculator` directly.
- **The score-to-grade summary is calculated twice,** in PHP (`level_sum_calculator::lowest_grade_fraction()`) and in
  `amd/src/local/scoremapping.js`. Change both.
- **`definition_validator` is created directly** in `matrixeditor.php` and `definition_transfer.php`, so a subclass has to be
  used in both.
- **-1 means "no grade",** not a grade of minus one.
- **`FORMAT_MOODLE` is 0.** Test a text format for null or an empty string, not with `empty()`.
- **Scores typed by users are in their language's number format.** Use `unformat_float()` and `format_float()`.
- **Core doesn't load `settings.php` of grading methods.** `method_settings` in the library puts them in Site
  administration, and code must cope with a setting that was never saved.
- `matrix` is also a keyword in the GitHub workflow file. Leave that one alone when renaming a copy.

## Adding a field to a criterion or level

Check each of these. A missing one usually loses data without an error. `tests/field_routes_test.php` reads the fields from
the database, so it finds a new field that is lost when a form is saved, edited, copied, exported and imported, or backed
up and restored. It doesn't check the editor, the web services, the grading panel or the grade: write tests for those.

1. `db/install.xml`, a step in `db/upgrade.php`, and `version.php`
2. The field list in `criteria_repository()` in `classes/controller.php`
3. `matrixeditor.php` (default for a new criterion or level), `renderer.php`, `templates/`, `amd/src/matrixeditor.js`
4. `definition_validator`, if some values are wrong. A number that users type also needs `normalise_scores()` in
   `classes/controller.php`, or a decimal comma such as "1,5" passes the validator and then fails in the database
5. `external_structures` and the grading panel's `fetch.php`
6. `backup/moodle2/`: the field lists in the backup class
7. `definition_exporter`, `definition_importer` and `import()` in `definition_transfer`, which list the fields one by one.
   Give the field a default: CSV files, older exports and AI replies don't have it
8. The AI assistant's `classes/local/ai_form.php`, if it should suggest values: `prompt_builder()` and `preview()`
9. `classes/privacy/provider.php`, for a field of a filling
10. If it affects the grade: the calculator, everything that calls `level_sum_calculator` directly, `scoremapping.js` and
    `gradefields` in `criteria_repository()`. See the traps above
11. Tests: `behaviour_test`, `import_export_test`, and the generator in `tests/generator/`

## Checks

Run these from the Moodle root, the folder that contains `public/`. Set up the test sites first, and again after a change
to `version.php`:

```bash
php public/admin/tool/phpunit/cli/init.php
php public/admin/tool/behat/cli/init.php
```

```bash
P=public/grade/grading/form/matrix

# Quick, after each change to the framework classes.
vendor/bin/phpunit $P/tests/local/framework --test-suffix _test.php

# Everything. The Behat run takes about 20 minutes.
vendor/bin/phpunit $P/tests --test-suffix _test.php
vendor/bin/behat --config <behat dataroot>/behatrun/behat/behat.yml --tags=@gradingform_matrix

# Style, and build of the JavaScript.
phpcs --standard=moodle --extensions=php --ignore=node_modules $P
npx grunt amd stylelint gherkinlint --root=$P --max-lint-warnings=0
```

- `tests/behaviour_test.php` pins how grades are calculated and when regrading is asked for. If it fails, assume the change
  is wrong, not the test.
- Commit `amd/build/` with changes to `amd/src/`. Never edit the built files.
- After changing strings, styles, templates or JavaScript, run `php admin/cli/purge_caches.php`.
- CI runs on the oldest and newest supported Moodle, with PostgreSQL and MariaDB. Write SQL that works on both.

## More

- `docs/devdocs.md`: the classes in detail, and how to build a new method on them
- `docs/userdocs.md`: what teachers see. Update it, and `docs/devdocs.md`, with each feature
- Other files in `docs/` are plans and research. They may describe things that were never built, so check the code.
