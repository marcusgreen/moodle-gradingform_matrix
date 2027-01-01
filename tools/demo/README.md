# Demo video: drafting a matrix with the AI assistant

`record-demo.js` records a teacher, in an empty course, adding an assignment, choosing Matrix as its
grading method and letting the AI assistant draft the grading form from the assignment description,
then applying the draft and making it ready.

It opens with a title card (Moodle logo, purpose, the seven steps) and closes with a summary card.
Each step is narrated by a caption labelled with its step number, including the Markdown in the levels:
formatted in the AI preview and the editor, as source when a level is edited, the help that lists the
Markdown syntax, and the formatted ready form. About 2½ minutes; the length depends on the AI provider.

Output: `out/matrix-ai-demo.webm` and `out/matrix-ai-demo.mp4`.

## Setup (once)

- Playwright from `<moodleroot>/node_modules`, with its Chromium and ffmpeg (`npx playwright install chromium`),
  and `ffmpeg` on the path for the mp4.
- A site whose wwwroot is local, e.g. `http://localhost/mdl52`.
- AI enabled for the plugin (`gradingform_matrix | enableai`) with a working provider.
- A course with shortname `MATRIXDEMO` and an editing teacher in it, who has accepted the AI policy and
  completed the user tours, so neither pops up in the video.
- `tools/demo/.env` with the teacher's test login (not committed):

  ```
  MU=matrixdemo
  MP=<password>
  ```

## Recording

From the Moodle dirroot:

```
php public/grade/grading/form/matrix/tools/demo/reset-course.php
NODE_PATH=$PWD/node_modules node public/grade/grading/form/matrix/tools/demo/record-demo.js
```

`reset-course.php` deletes the activities a previous recording added.

# Demo video: marking with a matrix

`record-grading.js` records the teacher marking Alex Rivera's essay, handed in as a PDF. The grader shows the
document in its main panel and the grading form in its narrow side panel. The video first opens the same essay
in a copy of the assignment graded with a core Rubric with the same criteria, whose columns are squeezed until
words break, then in the Matrix, which stays readable. Then it pops the Matrix out, resizes it by dragging and
with the keyboard, makes it full screen, selects a level for each criterion (a ring points out the tick that
marks the selection), adds a remark and saves the grade (87.50). About 3 minutes.

Output: `out/matrix-grading-demo.webm` and `out/matrix-grading-demo.mp4`.

`setup-grading.php` prepares it, and is run again before each recording. It enrols three students
(`matrixdemo_s1` to `_s3`), makes each one's essay a PDF and submits it as a file, and removes grades from an
earlier recording. It makes the core Rubric copy of the assignment, named "… (core Rubric)", if it is missing.
In both assignments it turns on file submissions and the PDF annotator, turns off online text, and makes the
annotator's page images in advance. Don't run `reset-course.php` before this one: it deletes the assignments.

```
php public/grade/grading/form/matrix/tools/demo/setup-grading.php
NODE_PATH=$PWD/node_modules node public/grade/grading/form/matrix/tools/demo/record-grading.js
```

The overlay helpers shared with future recordings are in `demo-common.js`. `BASE` and `COURSE` override the
wwwroot and the course. On failure the script saves `out/failure.png`.

# Demo video: downloading each criterion's results

`record-results.js` records the teacher opening the Matrix assignment's grading form, selecting **Download
results**, choosing CSV and downloading the file. A browser download isn't visible, so the file's contents are
then shown as a table over the page: one row per student, three columns (level, points, remark) for each
criterion, then the total and the grade as a percentage. About 1¼ minutes.

Output: `out/matrix-results-demo.webm` and `out/matrix-results-demo.mp4`.

`setup-results.php` prepares it, and can be run again before each recording. It replaces the three demo
students' grades in the Matrix assignment with fixed levels and remarks, given by the demo teacher. It needs the
students from `setup-grading.php`.

```
php public/grade/grading/form/matrix/tools/demo/setup-results.php
NODE_PATH=$PWD/node_modules node public/grade/grading/form/matrix/tools/demo/record-results.js
```

# Screenshots of the user guide

`take-screenshots.js` takes the screenshots in `docs/images`, which `docs/userdocs.md` shows. Take them again when
the look of a page in the guide changes. Name one or more groups (`setup`, `editor`, `grader`, `remarks`, `results`,
`ai`) to take only those. The `ai` group asks the site's AI provider for a real proposal.

`setup-screenshots.php` prepares it. It adds two temporary assignments to the course, one without a grading form and one
with a copy of the demo matrix and some frequently used comments. Run it with `--delete` afterwards to remove them. It
needs the students and grades from `setup-grading.php` and `setup-results.php`, and doesn't change them.

```
php public/grade/grading/form/matrix/tools/demo/setup-screenshots.php
NODE_PATH=$PWD/node_modules node public/grade/grading/form/matrix/tools/demo/take-screenshots.js
php public/grade/grading/form/matrix/tools/demo/setup-screenshots.php --delete
```
