# Evaluation: multiple markers with advanced grading

Tracker request: Moodle's assignment supports multiple markers, but only with
simple direct grading. The request is to add the same support for rubrics and
marking guides.

## Summary

The request is valid and worth doing, but the issue as written is
underspecified. It is a core change: it can't be done from a grading-form
plugin such as matrix. Findings below were checked against the mdl52 code
(Moodle 5.2).

## Why advanced grading is blocked today

### 1. The assignment settings form excludes it on purpose

`mod/assign/mod_form.php:250-253` hides and disables `markercount` whenever
`advancedgradingmethod_submissions` is not empty. On save,
`mod/assign/locallib.php:1640-1655` resets `markercount` to 1 unless simple
grading is in use. The restriction is deliberate, not an oversight.

### 2. The grading API keeps only one active instance per item

`grade/grading/form/lib.php:397`:

```php
if (false) {
    // TODO MDL-31237 should be: if ($manager->allow_multiple_raters())
    $select .= ' and raterid=:raterid';
    $params['raterid'] = $raterid;
}
```

`get_current_instance()` ignores `raterid`. When marker B submits a rubric,
`make_active()` (`lib.php:916-927`) archives marker A's instance for the same
`itemid` (the `assign_grades.id`). Each marker's fill would overwrite the
previous one. This is the real blocker, and it has been open since 2012
(MDL-31237).

### 3. `assign_mark` stores only a number

The table holds `gradeid`, `marker`, `mark` and `workflowstate`, with no link to
a `grading_instances` row. Aggregating final numbers is easy. Keeping each
marker's criterion choices and feedback needs either a new column (for example
`gradinginstanceid`) or `raterid`-scoped grading instances.

### 4. The save path needs a branch for advanced grading

`mod/assign/locallib.php:9339` calls
`submit_and_get_grade($formdata->advancedgrading, $grade->id)` once per grade.
The multi-mark logic around `locallib.php:3282-3370` (upsert into
`assign_mark`, then average, max or min) is fed from the simple `mark` field.
Advanced grading would need to produce a mark per marker, store it, and only
then aggregate.

## Questions the issue doesn't answer

- **How are marks combined?** Averaging the final rubric scores is simple.
  Combining per criterion (for example, the average level for each criterion)
  is more useful but much harder, and the result is no longer a valid rubric
  fill.
- **What does the student see?** One combined rubric, each marker's rubric, or
  only the final grade? This affects the privacy provider and
  `render_grading_element()`.
- **What about moderation?** With multiple markers, someone usually reconciles
  disagreements. Is there a moderator fill on top of the markers' fills?
- **What if the definition changes?** The behaviour of the NEEDUPDATE status
  across several instances is undefined.
- **How do other grading methods behave?** The gate is in shared code, so every
  method's `get_grade()` and `render_grading_element()` would need to cope with
  multiple instances, including third-party methods such as matrix.
- **Backup, restore and gradebook.** Multiple instances per item have to
  survive backup and restore.

## Problems with the issue itself

- It names rubrics and marking guides only. It should ask for all advanced
  grading methods, because the gate is in shared code.
- It gives no use case: how many markers, how marks are combined, what students
  see.
- It doesn't link MDL-31237 (multi-rater support in the grading API), which it
  depends on.
- It is a new feature, not a bug. The empty testing, pre-check and workaround
  fields are acceptable at this stage.

## Rough size

A medium-to-large core change in two parts.

1. **Grading API (`core_grading`):** enable `raterid`-scoped instances (the
   `allow_multiple_raters()` from MDL-31237), add a manager flag, and fix
   `make_active()` and `get_current_instance()`.
2. **mod_assign:** remove the form gate, link `assign_mark` to
   `grading_instances`, change the save and aggregation flow, show each
   marker's fill in the grader UI, and update privacy, backup/restore and Behat
   coverage.

A minimal first version is possible: each marker fills their own rubric, and
only the numeric results are aggregated with the existing `multimarkmethod`.
Per-criterion combining can follow later.

## Implications for matrix

This can't be fixed from the plugin, and core is not patched on mdl52. The aim
is to keep matrix ready for when core supports it:

- Don't assume one active instance per `itemid`; look instances up by
  `raterid` where possible.
- Keep `get_grade()` free of side effects.

If those hold, matrix should work without changes once core adds multi-rater
support.

## Suggested tracker reply

> Valid request. It depends on MDL-31237, because the grading API currently
> allows only one active grading instance per item. Please clarify how marks
> should be combined (final grade only, or per criterion) and what students
> should see.
