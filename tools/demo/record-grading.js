// Records a demonstration video of a teacher marking a document submission with a matrix.
//
// The grader shows the student's document in its main panel and the grading form in its narrow side
// panel. The video first shows a core rubric with the same criteria in that panel, where its columns
// are squeezed until words break, then the matrix, which stays readable. Then the teacher pops the
// matrix out, resizes it, makes it full screen, selects a level for each criterion (a tick marks the
// selection) and saves the grade.
//
// Requirements: as for record-demo.js (see README.md), and the submissions and the core rubric
// assignment made by
//
//   php public/grade/grading/form/matrix/tools/demo/setup-grading.php
//
// Run from the Moodle dirroot:
//
//   NODE_PATH=/var/www/mdl52/node_modules node public/grade/grading/form/matrix/tools/demo/record-grading.js
//
// Output: tools/demo/out/matrix-grading-demo.webm and .mp4.

const {
  pause, captions, card, highlight, unhighlight, ring, click, clickAndLoad, type, courseurl, recordVideo,
} = require('./demo-common');

const STEPS = [
  'Open the submissions',
  'The core Rubric in the grader',
  'The Matrix in the grader',
  'Pop out the grading form',
  'Resize the pop-out',
  'Make it full screen',
  'Select a level for each criterion',
  'Save the grade',
];

// The level chosen for each criterion: 0, 1 or 2 for the 0, 2 or 4 points level.
const CHOICES = [2, 2, 2, 1];
const REMARK = 'Mostly formal, but a few phrases are informal, such as "Critics say".';
const RUBRIC_SUFFIX = '(core Rubric)';

const caption = captions(STEPS);

/**
 * The centre of an element on the screen.
 */
async function centre(locator) {
  const box = await locator.boundingBox();
  return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
}

/**
 * Drags from one point to another in visible steps.
 */
async function drag(page, from, to, steps = 40) {
  await page.mouse.move(from.x, from.y, { steps: 15 });
  await pause(page, 400);
  await page.mouse.down();
  await page.mouse.move(to.x, to.y, { steps });
  await page.mouse.up();
}

/**
 * Where the tick of a selected level is drawn: at its top right corner, see .level.checked::after in styles.css.
 */
async function tick(level) {
  const box = await level.boundingBox();
  return { x: box.x + box.width - 13, y: box.y + 15 };
}

/**
 * Opens an assignment from the course page, then Alex Rivera's submission in the grader.
 *
 * The grader opens at the student it showed last, so his submission is opened from his row.
 */
async function openGrader(page, activity, form) {
  await clickAndLoad(page, activity);
  await clickAndLoad(page, page.locator('.secondary-navigation a', { hasText: 'Submissions' }));
  const row = page.locator('table.generaltable tbody tr').filter({ hasText: 'Alex Rivera' });
  await pause(page, 1500);
  await click(page, row.locator('[aria-label="Grade actions"]'));
  await pause(page, 1000);
  await clickAndLoad(page, row.locator('a.dropdown-item[href*="action=grader"]'));
  await page.locator(`[data-region="grade-panel"] ${form}`).first().waitFor({ timeout: 20000 });
  // The document's page images load after the page.
  await page.locator('[data-region="review-panel"] .drawingcanvas, [data-region="review-panel"] img').first()
    .waitFor({ timeout: 20000 }).catch(() => null);
  await pause(page, 1500);
  // Bring the grading form to the top of the side panel.
  await page.locator('[data-region="grade-panel"] .fitem.has-popout').first()
    .evaluate(el => el.scrollIntoView({ block: 'start', behavior: 'smooth' }));
  await pause(page, 1200);
}

async function record(page) {
  await page.goto(courseurl(), { waitUntil: 'networkidle' });
  const assignments = page.locator('.activity.modtype_assign a.aalink');
  const rubricActivity = assignments.filter({ hasText: RUBRIC_SUFFIX }).first();
  const matrixActivity = assignments.filter({ hasNotText: RUBRIC_SUFFIX }).first();
  if (!(await rubricActivity.count()) || !(await matrixActivity.count())) {
    throw new Error('The course needs the matrix assignment and its core Rubric copy: run setup-grading.php first.');
  }

  // Opening card.
  await card(page, `
    <h1>Marking with a Matrix</h1>
    <p>Three students have handed in their essays as documents. In the grader the document fills the main
      panel and the grading form gets a narrow side panel. Here is how a core Rubric and the Matrix
      cope with that panel, and how the Matrix can pop out, resize and go full screen.</p>
    <ol>${STEPS.map(step => `<li>${step}</li>`).join('')}</ol>`, 12000);

  // Step 1: the submissions.
  await caption(page, 'The course has the same essay assignment twice, with the same four criteria and levels: ' +
    'one graded with a <b>core Rubric</b>, one with the <b>Matrix</b>.', 1);
  await highlight(page, '.activity.modtype_assign .activity-item');
  await pause(page, 6000);
  await unhighlight(page);
  await caption(page, 'Start with the core Rubric. Each essay was handed in as a PDF document.', 1);
  await pause(page, 2500);

  // Step 2: the core rubric in the grader's side panel.
  await openGrader(page, rubricActivity, '.gradingform_rubric');
  await highlight(page, '[data-region="grade-panel"] .gradingform_rubric');
  await caption(page, 'The grader shows Alex Rivera\'s essay in the main panel, and the core Rubric in the side panel.', 2, 'low');
  await pause(page, 5000);
  await caption(page, 'The Rubric squeezes every level into the narrow panel: the columns are a few letters wide ' +
    'and words break in the middle. It is hard to read, let alone compare the levels.', 2, 'low');
  await pause(page, 7000);
  await unhighlight(page);

  // Step 3: the matrix in the grader's side panel.
  await caption(page, 'Now the same essay with the Matrix.', 3, 'low');
  await pause(page, 2000);
  await clickAndLoad(page, page.locator('[data-region="assignment-info"] a', { hasText: 'Course:' }));
  await openGrader(page, matrixActivity, '.gradingform_matrix');
  const matrix = page.locator('[data-region="grade-panel"] .gradingform_matrix').first();
  await highlight(page, '[data-region="grade-panel"] .gradingform_matrix');
  await caption(page, 'In the same panel the Matrix keeps its columns wide enough to read: whole words, ' +
    'with each level\'s name in bold.', 3, 'low');
  await pause(page, 7000);
  await unhighlight(page);
  // Scroll the form sideways to the level that does not fit.
  await caption(page, 'Levels that don\'t fit are a sideways scroll away…', 3, 'low');
  const scroller = await matrix.evaluateHandle(el => {
    for (let node = el; node; node = node.parentElement) {
      if (node.scrollWidth > node.clientWidth + 2 && /auto|scroll/.test(getComputedStyle(node).overflowX)) {
        return node;
      }
    }
    return el;
  });
  await scroller.evaluate(el => el.scrollBy({ left: 400, behavior: 'smooth' }));
  await pause(page, 3000);
  await scroller.evaluate(el => el.scrollTo({ left: 0, behavior: 'smooth' }));
  await pause(page, 1500);
  await caption(page, '…but to see the whole form at once, pop it out.', 3, 'low');
  await pause(page, 3000);

  // Step 4: pop out.
  const fitem = page.locator('[data-region="grade-panel"] .fitem.has-popout').first();
  const zoom = fitem.locator('[data-region="popout-button"]');
  const zc = await centre(zoom);
  await ring(page, zc.x, zc.y, 22, 'Pop out');
  await caption(page, 'The <b>pop-out</b> button opens the grading form in a box over the document.', 4, 'low');
  await pause(page, 3500);
  await ring(page, null);
  await click(page, zoom);
  await pause(page, 1500);
  await caption(page, 'The form floats over the document, wider than the side panel.', 4, 'low');
  await pause(page, 3500);

  // Step 5: resize.
  const grip = fitem.locator('.gradingform_matrix-resizegrip');
  const gc = await centre(grip);
  await ring(page, gc.x, gc.y, 20, 'Resize');
  await caption(page, 'The grip in the bottom right corner resizes the pop-out. Drag it to make room for the form…', 5, 'side');
  await pause(page, 3500);
  await ring(page, null);
  await drag(page, gc, { x: 1400, y: 860 });
  await pause(page, 1500);
  await caption(page, '…or smaller, to keep part of the document in view. ' +
    'The grip works with the keyboard too: focus it and use the arrow keys.', 5, 'side');
  const gc2 = await centre(grip);
  await drag(page, gc2, { x: gc2.x - 260, y: gc2.y - 140 });
  await pause(page, 2000);
  await grip.focus();
  for (let i = 0; i < 6; i++) {
    await page.keyboard.press('Shift+ArrowRight');
    await pause(page, 250);
  }
  for (let i = 0; i < 3; i++) {
    await page.keyboard.press('Shift+ArrowDown');
    await pause(page, 250);
  }
  await pause(page, 2000);

  // Step 6: full screen.
  const maximise = fitem.locator('.gradingform_matrix-maximise');
  const mc = await centre(maximise);
  await ring(page, mc.x, mc.y, 22, 'Full screen');
  await caption(page, 'The <b>full screen</b> button, next to the pop-out button, makes the form fill the window.', 6, 'side');
  await pause(page, 3500);
  await ring(page, null);
  await click(page, maximise);
  await pause(page, 1200);
  await caption(page, 'Now every criterion and level is in view at once, with no scrolling.', 6, 'side');
  await pause(page, 4000);

  // Step 7: select a level for each criterion.
  const criteria = matrix.locator('.criterion');
  const first = criteria.nth(0).locator('.level').nth(CHOICES[0]);
  await caption(page, 'Click the level that matches the essay. The first criterion: Alex states a clear position, so <b>Explicit</b>.', 7, 'side');
  await pause(page, 3500);
  await click(page, first);
  await pause(page, 700);
  const t = await tick(first);
  await ring(page, t.x, t.y, 20, 'Tick');
  await caption(page, 'A <b>tick</b> appears in the selected level, as well as the green colour, ' +
    'so the choice does not rely on colour alone.', 7, 'side');
  await pause(page, 6000);
  await ring(page, null);

  await caption(page, 'Select a level in each of the other criteria. Each choice gets its tick.', 7, 'side');
  for (let i = 1; i < CHOICES.length; i++) {
    const level = criteria.nth(i).locator('.level').nth(CHOICES[i]);
    await click(page, level);
    await pause(page, 500);
    const p = await tick(level);
    await ring(page, p.x, p.y, 18);
    await pause(page, 1500);
  }
  await ring(page, null);
  await highlight(page, '[data-region="grade-panel"] .gradingform_matrix .level.checked');
  await pause(page, 2500);
  await unhighlight(page);
  await caption(page, 'A remark explains a level to the student.', 7, 'side');
  await type(page, criteria.nth(CHOICES.length - 1).locator('.remark textarea'), REMARK, 30);
  await pause(page, 1500);

  // Back from full screen and into the side panel.
  await caption(page, 'Click <b>full screen</b> again to go back to the size you chose. ' +
    'That size is kept while you move on to the next student.', 7, 'side');
  await pause(page, 2000);
  await click(page, maximise);
  await pause(page, 4000);
  await caption(page, 'The <b>pop-out</b> button puts the form back in the side panel.', 7, 'side');
  await pause(page, 2000);
  await click(page, zoom);
  await pause(page, 2000);

  // Step 8: save.
  await caption(page, 'Save the grade. The Matrix adds up the points of the selected levels: ' +
    '4 + 4 + 4 + 2 = 14 of 16, so 87.50 out of 100.', 8, 'low');
  const notify = page.locator('[data-region="grading-actions-form"] input[name="sendstudentnotifications"]');
  if (await notify.isChecked()) {
    await notify.uncheck();
  }
  await pause(page, 4000);
  await click(page, page.locator('[data-region="grading-actions-form"] button[name="savechanges"]'));
  await page.locator('.toast, .alert-success').first().waitFor({ timeout: 15000 }).catch(() => null);
  await pause(page, 3000);

  await clickAndLoad(page, page.locator('[data-region="assignment-info"] a', { hasText: 'View all submissions' }));
  const graded = await page.evaluate(() => {
    const cell = [...document.querySelectorAll('table.generaltable td')].find(td => /^\s*87\.50/.test(td.textContent));
    cell?.classList.add('demo-hl');
    cell?.scrollIntoView({ block: 'start' });
    return !!cell;
  });
  if (!graded) {
    throw new Error('The saved grade of 87.50 is not on the Submissions page.');
  }
  await page.mouse.wheel(0, -120);
  await caption(page, 'Back on the <b>Submissions</b> page, Alex has a grade of <b>87.50</b>.', 8, 'side');
  await pause(page, 6000);
  await caption(page, '');

  // Closing card.
  await card(page, `
    <h1>Readable in the side panel, roomy when popped out</h1>
    <p>The Matrix stays legible beside the student's document where a core Rubric breaks its words apart.
      Pop it out, size it to suit, or make it full screen to see every criterion at once.
      A tick marks each selected level, and the grade is worked out for you.</p>`, 7000);
}

recordVideo('matrix-grading-demo', record).catch(e => { console.error('ERR', e.message); process.exit(1); });
