# Matrix grading method: user guide

This guide is for teachers. It explains how the **Matrix** grading method differs from
Moodle's standard **Rubric**. In the list of grading methods it's called **Rubric (Matrix)**.

> **Status:** Matrix is in development (alpha). Its main purpose is to serve as the base for
> other grading methods, so don't use it for real assessment on a production site yet.
>
> It needs Moodle 5.1 or later.

## Same as Rubric

If you know how to use Rubric, you already know how to use Matrix. These all work the same
way:

- **The grid:** criteria are rows, and each criterion has a set of levels. Each level has a
  definition and a number of points.
- **Editing:** you can add, delete, move and duplicate criteria, and add and delete levels.
  Duplicating a criterion copies its description and all its levels and points.
- **Grading:** for each criterion, you click the level the student reached. You can add a
  remark (feedback) for each criterion.
- **Calculating the grade:** the points for the selected levels are added up and scaled to
  the activity's maximum grade, the same way Rubric does it.
- **Options:** sort levels by points, lock zero points, show or hide the definitions, show or
  hide the points to teachers and students, enable remarks, show remarks to students.
- **Drafts and saving:** you can save a form as a draft and save it as ready when it's
  finished.
- **Changing a form after grading:** if you change a form that has already been used, you're
  asked whether existing grades should be marked for regrading.
- **Templates:** you can share a form as a template and reuse your own forms or shared ones.
- **Backup and restore, the grader view and the grading panel:** all work as they do with
  Rubric.

Some wording is different. Matrix says "grading form" where Rubric says "rubric", for
example "Save grading form and make it ready" and "Define grading form".

## What's different

### 1. Formatted criteria and level definitions (Markdown)

In Rubric, criterion descriptions and level definitions are shown as plain text. In Matrix
they're written in **Markdown**, so you can format them:

| You type | Students and graders see |
|---|---|
| `**must** include a bibliography` | **must** include a bibliography |
| `*italic*` | *italic* |
| `* clear aim`<br>`* method described` | a bulleted list |
| `1. first step` | a numbered list |
| `[marking notes](https://example.org)` | a link |

A blank line starts a new paragraph. The help icon next to **Grading form** on the editing
page lists all the formatting you can use.

The formatting is shown wherever the form is displayed: the preview, while grading, and when
students view their feedback. On the editing page, too, criteria and levels you aren't
editing show the formatting. Click one to edit it, and you see the text you typed.

![Two criteria in the editor. The level being edited shows its Markdown, and the other levels show their formatting.](images/editor-markdown.png)

### 2. The form fits the space it has

Rubric's grid is a wide table. In the assignment grader it's squeezed into the narrow panel
beside the student's work, and with many levels it can push the rest of the page out of shape.

Matrix rearranges itself to fit, when grading, reviewing, viewing and previewing:

- **Wide:** the criteria form a grid as in Rubric, with the remark box at the end of each row.
- **Narrow,** for example the grader's side panel: each criterion's name, levels and remark
  are stacked, and the levels are listed one above another, so nothing needs scrolling
  sideways.
- **Many levels:** a criterion's levels are listed one above another once each would be
  narrower than about 120 pixels, so a criterion with 8 levels switches sooner than one with 3.
  With three levels, the form keeps them side by side even when the review panel is collapsed
  in the assignment grader, where Moodle limits the grade panel to about 800 pixels.

![The assignment grader with a student's essay, and the grading form in the narrow side panel with its levels listed one above another.](images/grader-side-panel.png)

Levels listed one above another are separated by a clear line, so you can see where one ends
and the next begins.

If you set a larger text size in your browser's settings, the form rearranges sooner, so
longer words still fit. Zooming the page has the same effect.

The editor keeps its grid; it's meant for a full-width page.

A site administrator can turn the stacking off (see *For site administrators*). The form then
keeps its grid and scrolls sideways in narrow spaces, as Rubric does, but still rearranges when
you pop it out.

Colours follow the theme, so the form also reads well with a dark colour scheme.

### 3. A resizable pop-out grading panel

When you grade an assignment, you can pop the grading form out of the panel into its own
box. In Matrix, that box can be changed to suit you:

- **Resize it** by dragging the **Resize grading form** handle in its bottom-right corner.
  The grid rearranges itself to fit.
- **Resize it with the keyboard:** Tab to the same handle, then use the arrow keys. Hold
  Shift for bigger steps. Home makes it as small as possible and End as large as possible.
  Screen readers announce the new size.
- **Maximise it** with the **Maximise grading form** button, to use the whole window.
- The size you choose is kept while you move between students.

On a small screen, the popped-out form fills the screen.

![The grading form popped out over the essay as a grid, with the maximise button at the top right and the resize handle at the bottom right.](images/grader-popout.png)

### 4. Choosing levels with the keyboard and screen readers

Each criterion's levels work as a group of radio buttons:

- Tab moves to the selected level of a criterion, or to its first level if none is selected.
- The arrow keys move the selection between that criterion's levels. Home and End go to the
  first and last level.
- Space or Enter selects the level you're on.

Screen readers announce each criterion's name with its levels, and say which level is
selected.

The editor, the grading form and the graded form are checked with the axe accessibility rules
for WCAG 2.2 level AA, and text stays readable when its spacing is increased (WCAG 1.4.12).

### 5. Import and export grading forms

The editing page has **Export** and **Import** buttons. Rubric has neither.

![The buttons at the top of the editing page: Import, Export, View results and AI assistant.](images/editor-buttons.png)

- **Export** downloads the whole grading form as a file: its name, description (including
  any images), options, criteria and levels. You can keep it as a backup or move it to
  another course or another Moodle site.
- **Import** replaces the current form with one from an exported file.
  - The imported form is saved as a **draft**. Check it, then save it to make it ready.
  - You can't import into a form that has already been used for grading, because the
    existing grades depend on its levels. Create a new form instead.
  - If the file isn't a valid export (for example, a score that isn't a number), the import
    is refused with a message that tells you where the problem is.

![The import page, with a box to drop a file in and the accepted file types: CSV, Excel, JSON and OpenDocument.](images/import.png)

Rubric's only way to reuse a form is the template system, and that works only within one
site. Export and import also work between sites.

To try import, use the example files in `docs/examples`: complete and minimal exports, decimal
scores, two forms in several languages, and a spreadsheet. Its `README.md` describes each one
and the JSON format.

**Import from a spreadsheet.** Import also accepts a CSV file, an Excel workbook (.xlsx) or an
OpenDocument spreadsheet (.ods), so you can write the criteria in a spreadsheet and bring them
in. Lay it out like this:

| Criterion | Level 1 | Points | Level 2 | Points | Level 3 | Points |
|---|---|---|---|---|---|---|
| Clear position | Absent | 0 | Partial | 2 | Explicit | 4 |
| Use of evidence | None | 0 | Limited | 2 | Strong | 4 |

- Each row is a criterion. The first column is its description, then each level takes two
  columns: its definition, then its points.
- A criterion can have fewer levels than the others; leave the extra cells empty.
- A first row of headings is optional and is skipped.
- Only the first sheet is read. Formulas are fine: the result your spreadsheet program saved
  is used.
- CSV files can use commas, semicolons or tabs.
- The form's name, description and options stay as they are. A new form is named after the
  file.
- Old Excel files (.xls) can't be read. Save them as .xlsx first.
- A level with text but no points, or points that aren't a number, stops the import with a
  message naming the row and level.

### 6. An AI assistant for writing grading forms

The editing page can have an **AI assistant** button. The assistant reads course material
you choose and drafts a grading form with you in a conversation.

1. Select **AI assistant**.
2. Under **Course material to read**, tick the material the assistant should base the form
   on. It can read pages, labels, books, lessons, and folders and files that contain plain
   text, HTML or CSV. It can't read PDFs or images.
3. In **Instruction**, say what you want, for example "Draft a form with 4 criteria and 3
   levels", then select **Send** (or press Ctrl+Enter).
4. The proposed form appears under **Proposed grading form**. Ask for changes, for example
   "Make the presentation criterion stricter", as many times as you like. **Start again**
   clears the conversation.
5. When you're happy, select **Apply as draft**. This replaces the current form with the
   proposal and saves it as a draft. Check it, then save it to make it ready.

![The AI assistant, with the course material and the conversation on the left and the proposed grading form on the right.](images/ai-assistant.png)

Things to know:

- The material you select is sent to the site's AI provider. AI can make mistakes, so check
  the form before you use it.
- Material written in several languages (see *Text in several languages*) is sent in your
  language only, the same text you see on the course page.
- Like import, applying a proposal isn't possible once the form has been used for grading.
- The first time you use AI on the site, you're asked to accept its AI policy.
- If the button is missing, the assistant is turned off for the site, or you don't have
  permission to use it.
- If the assistant says it isn't available, AI tools may be turned off for the course or
  activity, or no AI provider may be set up for generating text. Ask your site
  administrator.

### 7. A live summary of how points become a grade

Above the criteria, the editing page shows what grade the lowest and highest possible totals
give, for example:

> Lowest possible total: 3 points, which gives 30% of the maximum grade. Highest possible
> total: 10 points, which gives the maximum grade.

The summary updates as you change points, add or delete levels and criteria, or tick and
untick **Calculate grade having a minimum score of the minimum achievable grade for the
grading form**. The lowest total is the sum of each criterion's lowest level.

![The summary above the first criterion. Every lowest level is worth 1 point, so the lowest possible total is 4 points, or 25% of the maximum grade.](images/score-summary.png)

This is there because Rubric's most common complaint is grades that look wrong when no level
is worth 0. With that option unticked, a student who gets the lowest level everywhere gets
**0**, even if those levels are worth points. The summary shows **0%** in that case, so you
see it before grading starts. The option is ticked by default for new forms.

The summary gives a percentage rather than a grade, because the activity's maximum grade can
change after the form is made. With a scale, the result is rounded to a scale item. The
summary is hidden while it can't be worked out, for example while every level has the same
points.

### 8. See and download each criterion's results

Select **Grading results** in the activity's menu (it may be under **More**), or **View results** on
the form's editing page. A table opens with one row for each person graded with the form:

- their name and the identity fields your site shows, such as email address
- who graded them, when, and whether the grade needs regrading after a change to the form
- for each criterion: the level chosen, its points and the remark
- the total points, and the grade as a percentage of the activity's maximum grade

![The results table, with the level, points and remark of each criterion for three students, and the buttons to choose columns, filter and download.](images/results.png)

Select a column heading to sort, or **Filters** to show only some people, or only grades that need
regrading. To get a file, choose a format above the table (for example CSV or Excel) and select
**Download**. The file has the same columns, filters and order as the table, and all its pages.

In an assignment, students without a grade from this form are listed too, with the status **Not graded**.
To see who is left to grade, filter by that status. It doesn't say whether they have submitted. Select
**Hide ungraded students** to list only graded people. If the assignment has more than 2000 students,
ungraded ones are hidden until you select **Show ungraded students**. The download follows what you chose.
If markers are allocated to students, markers only get their own ungraded students.

If the activity has groups, there is a **Groups** column, and you can filter by group.

The names stay in place when you scroll the table sideways. If it is too wide, select **Choose columns** above it, untick what you don't need and select
**Save changes**. **Level**, **Points** and **Remark** each apply to every criterion. The name is always shown.
Your choice is remembered for all your Matrix results, also applies to downloads, and changes nothing for other
people. You can still filter by a column you have hidden.

Only each person's current grade is included, not drafts or earlier grades. Rubric has no
way to do this: Moodle's grade export gives only the final grade.

If the assignment uses anonymous submissions, people are listed as "Participant 12" until
identities are revealed, and can't be sorted or filtered by name. Groups are left out then, because a small group could
tell who somebody is. With separate groups, you only get the results of your own groups,
unless you can access all groups.

You need permission to view all grades (`moodle/grade:viewall`). This works for assignments
and forums. Forums list graded people only. In other activities, people are listed by item ID instead of by name.

### 9. Text in several languages

If your site has the **Multi-language content** filter turned on, you can write a criterion or
level in several languages, and each person sees their own:

```
<span lang="en" class="multilang">Spelling</span><span lang="de" class="multilang">Rechtschreibung</span>
```

The `{mlang en}Spelling{mlang}{mlang de}Rechtschreibung{mlang}` syntax of the separate
Multi-Language Content (v2) filter works too. This applies wherever the form is read:
criteria, levels and the form's description when grading, previewing and viewing feedback,
the names screen readers announce, the column headings and cells of the results, and
the name of a downloaded file.

- The editor shows every language, so you can edit them all. The formatted preview below each
  box shows yours.
- HTML in remarks shows as text. Filters still run on them: the `{mlang}` syntax works in a remark, but the `<span>`
  syntax does not.
- With the `{mlang}` syntax, someone whose language has no block sees nothing: an empty
  criterion or level. End each text with an `{mlang other}…{mlang}` block, which is shown to
  everyone else:
  `{mlang en}Spelling{mlang}{mlang de}Rechtschreibung{mlang}{mlang other}Spelling{mlang}`.
  The `<span>` syntax doesn't have this problem: it falls back to the first language.
- The name of a downloaded file follows your language only when the filter is set to apply to
  **content and headings**. Otherwise every language ends up in the file name.
- `{mlang}` blocks can hold several paragraphs, a list or a bold level name with a sentence
  below it. A `<span>` can't cross a blank line, so with that syntax, give each paragraph its
  own set of spans.
- An exported form keeps every language, so importing it elsewhere loses none.
- Markdown can show an image from a web address (`![description](https://…)`), but you can't
  upload images into a criterion or level.

Rubric shows criteria, levels and remarks as plain text, so it shows every language at once.

### 10. Formatted remarks (Markdown)

Remarks can have Markdown, as criteria and levels can: `**bold**`, `*italics*`, lists and links. The person graded sees
the remark formatted. **Preview**, under each remark, shows how it will look before you save.

![A criterion being graded, with a level selected, a remark written in Markdown, and the Preview and Insert frequently used comment buttons.](images/remark.png)

![The preview of the same remark, with bold text and a bulleted list.](images/remark-preview.png)

- Line breaks are kept. Put an empty line before a list.
- HTML is shown as you typed it, so you can write about a `<section>` tag.
- For mathematics use `$$...$$`. Markdown removes the backslashes of `\(...\)`.
- The results page shows remarks formatted, and its downloads have them as plain text.

### 11. Frequently used comments

A form can have a list of comments that markers use often, as in core's Marking guide.

- **To write them:** in the editor, under the criteria, press **Add frequently used comment**. You can change,
  move and delete comments at any time. This never asks for work to be graded again.

  ![Three frequently used comments in the editor, each with buttons to move and delete it.](images/comments-editor.png)

- **To use them:** when grading, press **Insert frequently used comment** under a remark and choose one. It is
  added on a new line after anything already there, and you can then change it like any other text.

  ![The list of frequently used comments to choose from when grading.](images/insert-comment.png)

Comments are inserted exactly as written, so Markdown in them works as in any remark. Students don't see the
list, only the remarks. The button only shows if the form has comments and allows remarks.

Comments are copied with the form, and are included in backups and in `.json` exports. Spreadsheets and the AI
assistant leave the form's comments as they are. Whole forum grading doesn't have the button.

## Choosing Matrix for an activity

1. Open the activity (for example an assignment), then go to **Advanced grading**.
2. Under **Change active grading method to**, choose **Rubric (Matrix)**.

   ![The Advanced grading page with Rubric (Matrix) chosen, and the choices to define a new form from scratch or from a template.](images/choose-method.png)

3. Choose **Define new grading form from scratch**, or start from a template.
4. Add criteria and levels, set the options, then select **Save grading form and make it
   ready**.

## For site administrators

Matrix's settings are in **Site administration > Grades > Grading methods > Rubric (Matrix)**.
Site administrators also see a **Matrix grading method settings** link to them on the grading
form editing page.

- **Enable the AI assistant** is off by default, because the assistant sends course material
  to the site's AI provider. AI providers themselves are set up in **Site administration >
  AI**, and generating text must be enabled there too.
- Who may use the assistant is controlled by the capability **Use the AI assistant to write
  grading forms** (`gradingform/matrix:useaiassistant`). By default, editing teachers and
  managers have it.
- **Stack the grading form to fit narrow spaces** is on by default. Turn it off to keep the grid
  everywhere, for example the assignment grader's side panel, scrolling sideways when it doesn't
  fit. The form still rearranges when a teacher pops it out.
- **Importing from the command line.** To set up grading forms for many activities, import a
  JSON export or a spreadsheet with `cli/import.php`. It follows the same rules as the Import
  button: the form is replaced, saved as a draft, and refused once it has been used for
  grading. Run it with `--help` for the options. For example, from Moodle's `public` folder:

  ```
  php grade/grading/form/matrix/cli/import.php --cmid=267 --file=/tmp/essay.xlsx --activate --ready
  ```

  `--activate` makes Matrix the activity's grading method, `--ready` makes the form ready for
  grading at once (a form with errors, such as a criterion with one level, is refused), and `--dry-run` checks the file without saving anything.
