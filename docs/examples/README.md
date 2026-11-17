# Example grading forms to import

Each file here can be imported with the **Import** button on the grading form editing page, or
with `cli/import.php` (see `docs/userdocs.md`, *For site administrators*). Importing replaces the
current criteria and levels and saves the form as a draft.

| File | Shows |
|---|---|
| `essay-full-export.json` | A complete export, as **Export** writes it: name, HTML description, every display option, and four criteria with four levels each. Level definitions use Markdown: a bold level name, a blank line, then a sentence. |
| `lab-report-minimal.json` | The least a file needs: `formatversion` and `criteria`. With no name, description or options, the import keeps the form's current ones, or uses the file name for a new form. Criteria can have different numbers of levels. |
| `programming-decimal-scores.json` | Decimal scores (half points), a criterion with five levels, a Markdown description (`descriptionformat` 4), and remarks hidden from students (`showremarksstudent` 0). |
| `presentation-multilang-span.json` | English, German and French with the core **Multi-language content** filter's `<span>` syntax. Each paragraph has its own set of spans, because a span can't cross a blank line. |
| `reflection-multilang-mlang2.json` | English and German with the `{mlang}` syntax of the Multi-Language Content (v2) filter. Every text ends with an `{mlang other}` block, so readers of any other language don't see an empty cell. |
| `grading-form-import-example.xlsx` | A spreadsheet: one row per criterion, then a definition and points column for each level. |

The multi-language examples only show one language per reader when the matching filter is on.
Without it, every language is shown at once.

## The JSON format

```json
{
    "formatversion": 1,
    "name": "Optional form name",
    "description": "Optional description",
    "descriptionformat": 1,
    "options": {"enableremarks": 1},
    "criteria": [
        {"description": "Criterion", "levels": [{"score": 0, "definition": "Level text"}]}
    ]
}
```

- `formatversion` must be `1`. `criteria` is required, and each criterion needs a `description`
  and a list of `levels`, each with a `score` and a `definition`.
- `descriptionformat`: 0 Moodle auto-format, 1 HTML (the default), 2 plain text, 4 Markdown.
- `options` not in the file take their defaults. The keys are the display options on the
  editing page: `sortlevelsasc`, `lockzeropoints`, `alwaysshowdefinition`,
  `showdescriptionteacher`, `showdescriptionstudent`, `showscoreteacher`, `showscorestudent`,
  `enableremarks` and `showremarksstudent`, each 0 or 1.
- `method` and `files` are written by **Export** and can be left out. `files` holds images
  embedded in the description.
