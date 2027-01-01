// Takes the screenshots of the user guide, docs/userdocs.md, and saves them in docs/images.
//
// Nothing is saved on the site: levels, remarks and edits are only made in the browser.
//
// Requirements: as for record-grading.js (see README.md), and the temporary assignments made by
//
//   php public/grade/grading/form/matrix/tools/demo/setup-screenshots.php
//
// Run from the Moodle dirroot, for all of them or only the named groups:
//
//   NODE_PATH=$PWD/node_modules node public/grade/grading/form/matrix/tools/demo/take-screenshots.js [group ...]
//
// The groups run at the same time. The ai group sends the demo assignment's description to the site's AI provider.

const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');
const { BASE, login } = require('./demo-common');

const IMAGES = path.resolve(__dirname, '../../docs/images');
const ids = JSON.parse(fs.readFileSync(path.join(__dirname, 'out/screenshots.json'), 'utf8'));

const INSTRUCTION = 'Draft a grading form for this assignment with 4 criteria and 3 levels for each, worth 0, 2 and 4 ' +
  'points. Start every level definition with its key quality in bold.';

// Hides what belongs to the site or to other plugins, and would distract in the guide.
const CSS = `
  .drawer-left, .drawer-toggles, .drawer-left-toggle, .btn-footer-popover, .local-accessibility-launcher, #page-footer
    { display: none !important; }
  #page.drawers { margin-left: 0 !important; }
  * { transition: none !important; animation: none !important; caret-color: transparent !important; }
`;

const EDITOR = '/grade/grading/form/matrix/edit.php?areaid=';
const FORM = '.gradingform_matrix';

async function open(page, url) {
  await page.goto(BASE + url, { waitUntil: 'networkidle' });
  await page.addStyleTag({ content: CSS });
  await page.waitForTimeout(500);
}

/**
 * Saves the part of the page that holds all the elements, with a margin around them.
 */
async function shot(page, name, locators, margin = 12) {
  await page.evaluate(() => window.scrollTo(0, 0));
  const boxes = [];
  for (const locator of locators) {
    const box = await locator.boundingBox();
    if (!box) {
      throw new Error(`${name}: an element to show is not visible`);
    }
    boxes.push(box);
  }
  const x = Math.max(0, Math.min(...boxes.map(b => b.x)) - margin);
  const y = Math.max(0, Math.min(...boxes.map(b => b.y)) - margin);
  const clip = {
    x, y,
    width: Math.max(...boxes.map(b => b.x + b.width)) + margin - x,
    height: Math.max(...boxes.map(b => b.y + b.height)) + margin - y,
  };
  await page.screenshot({ path: path.join(IMAGES, name + '.png'), clip, fullPage: true });
}

/**
 * Opens a student's work in the assignment grader, with the grading form at the top of the side panel.
 */
async function openGrader(page, cmid) {
  await open(page, `/mod/assign/view.php?id=${cmid}&action=grader&userid=${ids.student}`);
  await page.locator(`[data-region="grade-panel"] ${FORM}`).first().waitFor();
  await page.locator('[data-region="grade-panel"] .fitem.has-popout').first()
    .evaluate(el => el.scrollIntoView({ block: 'start' }));
}

const levels = (page, criterion) => page.locator(`${FORM} .criterion`).nth(criterion).locator('.level');

const GROUPS = {
  // Choosing the method, and importing into an activity without a form.
  async setup(page) {
    await open(page, `/grade/grading/manage.php?areaid=${ids.newarea}`);
    await shot(page, 'choose-method', [
      page.getByRole('heading', { name: /^Advanced grading/ }).first(),
      page.getByRole('link', { name: 'Define new grading form from scratch' }),
      page.getByRole('link', { name: 'Create new grading form from a template' }),
      page.locator('select').first(),
    ]);
    await open(page, `/grade/grading/form/matrix/import.php?areaid=${ids.newarea}`);
    await shot(page, 'import', [page.locator('#region-main form.mform').first()]);
  },

  // The editor: buttons, Markdown, the summary of points and the comments.
  async editor(page) {
    await open(page, EDITOR + ids.formarea);
    await page.locator('.tox-tinymce').first().waitFor();
    await shot(page, 'editor-buttons', [
      page.getByRole('link', { name: 'Import' }), page.getByRole('button', { name: 'AI assistant' }),
    ]);
    const criteria = page.locator(`${FORM} .criterion`);
    await levels(page, 0).nth(1).locator('.definition').click();
    await levels(page, 0).nth(1).locator('textarea').waitFor();
    await shot(page, 'editor-markdown', [criteria.nth(0), criteria.nth(1)], 0);
    // No level worth 0, so the lowest total is above 0.
    for (let i = 0; i < await criteria.count(); i++) {
      await levels(page, i).nth(0).locator('.definition').click();
      await levels(page, i).nth(0).locator('.score input[type="text"]').fill('1');
    }
    await page.locator('#id_name').click();
    await page.waitForTimeout(500);
    await shot(page, 'score-summary', [page.locator('.alert', { hasText: 'Lowest possible total' }), criteria.nth(0)], 0);
    await shot(page, 'comments-editor', [page.locator(`${FORM} .comments, .comments`).first()]);
  },

  // The form beside a document, then popped out over it.
  async grader(page) {
    await openGrader(page, ids.sourcecmid);
    await page.locator('[data-region="review-panel"] .drawingcanvas').first().waitFor();
    await page.waitForTimeout(1500);
    await page.screenshot({ path: path.join(IMAGES, 'grader-side-panel.png') });
    const fitem = page.locator('[data-region="grade-panel"] .fitem.has-popout').first();
    await fitem.locator('[data-region="popout-button"]').click();
    const grip = fitem.locator('.local_gradinglib-resizegrip');
    await grip.waitFor();
    const box = await grip.boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await page.mouse.down();
    await page.mouse.move(1240, 800, { steps: 10 });
    await page.mouse.up();
    await page.waitForTimeout(800);
    await page.screenshot({ path: path.join(IMAGES, 'grader-popout.png') });
  },

  // Remarks: the preview and the frequently used comments.
  async remarks(page) {
    await openGrader(page, ids.formcmid);
    const fitem = page.locator('[data-region="grade-panel"] .fitem.has-popout').first();
    await fitem.locator('[data-region="popout-button"]').click();
    await fitem.locator('.local_gradinglib-maximise').click();
    await page.waitForTimeout(500);
    const criterion = page.locator(`${FORM} .criterion`).nth(1);
    await levels(page, 1).nth(1).click();
    await criterion.locator('.remark textarea').fill(
      '**Good start.** To reach the next level:\n\n* name each source\n* say *how* it supports your position');
    await criterion.locator('.remark textarea').evaluate(el => {
      el.style.height = '14rem';
      el.scrollTop = 0;
    });
    await shot(page, 'remark', [criterion], 0);
    const dialogue = page.locator('.modal.show .modal-content');
    await criterion.locator('[data-action="local_gradinglib-previewremark"]').click();
    await dialogue.locator('li').first().waitFor();
    await page.waitForTimeout(500);
    await shot(page, 'remark-preview', [dialogue], 0);
    await page.keyboard.press('Escape');
    await dialogue.waitFor({ state: 'hidden' });
    await criterion.locator('[data-action="local_gradinglib-opencomments"]').click();
    await dialogue.locator('.local_gradinglib-comments').waitFor();
    await page.waitForTimeout(500);
    await shot(page, 'insert-comment', [dialogue], 0);
  },

  async results(page) {
    await open(page, `/grade/grading/form/matrix/results.php?areaid=${ids.sourcearea}&ungraded=0`);
    await page.locator('table tbody tr').first().waitFor();
    await shot(page, 'results', [
      page.getByRole('button', { name: 'Download', exact: true }),
      page.getByRole('button', { name: 'Filters' }),
      page.locator('.reportbuilder-table').first().locator('xpath=ancestor::*[contains(@class,"reportbuilder-wrapper") or ' +
        'contains(@class,"table-responsive")][1]'),
    ], 0);
  },

  async ai(page) {
    await open(page, EDITOR + ids.formarea);
    await page.locator('[data-action="gradingform_matrix-aiassistant"]').click();
    const ai = page.locator('.modal.show [data-region="gradingform_matrix-ai"]');
    await ai.waitFor();
    await ai.locator('[data-region="ai-instruction"]').fill(INSTRUCTION);
    await ai.locator('[data-action="ai-send"]').click();
    await ai.locator('[data-action="ai-apply"]:not([disabled])').waitFor({ timeout: 180000 });
    await page.waitForTimeout(500);
    await shot(page, 'ai-assistant', [page.locator('.modal.show .modal-content')], 0);
  },
};

async function main() {
  const names = process.argv.length > 2 ? process.argv.slice(2) : Object.keys(GROUPS);
  fs.mkdirSync(IMAGES, { recursive: true });
  const browser = await chromium.launch();
  let failed = false;
  await Promise.all(names.map(async name => {
    // Each group has its own login, because Moodle handles one request of a session at a time.
    const context = await browser.newContext({
      viewport: { width: 1280, height: 860 }, deviceScaleFactor: 1.5, storageState: await login(browser),
    });
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    try {
      await GROUPS[name](page);
      console.log('Done:', name);
    } catch (e) {
      failed = true;
      console.error('Failed:', name, e.message);
      await page.screenshot({ path: path.join(__dirname, 'out', `failure-${name}.png`) });
    }
    await context.close();
  }));
  await browser.close();
  process.exit(failed ? 1 : 0);
}

main().catch(e => { console.error('ERR', e.message); process.exit(1); });
