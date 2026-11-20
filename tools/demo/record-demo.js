// Records a demonstration video of the matrix grading method's AI assistant.
//
// In an empty course it adds an assignment, makes Matrix its grading method, asks the AI assistant
// to draft a grading form from the assignment description, applies the proposal and makes the form ready.
//
// Requirements:
// - Playwright, from <moodleroot>/node_modules (with its Chromium and ffmpeg installed).
// - A local site (wwwroot http://localhost/...), the course MATRIXDEMO and a teacher in it, see README.md.
// - The course empty: php public/grade/grading/form/matrix/tools/demo/reset-course.php
//
// Run from the Moodle dirroot:
//
//   NODE_PATH=/var/www/mdl52/node_modules node public/grade/grading/form/matrix/tools/demo/record-demo.js
//
// Env (or tools/demo/.env): MU / MP the teacher's username / password, BASE the wwwroot,
// COURSE the course id or shortname. Output: tools/demo/out/matrix-ai-demo.webm and .mp4.

const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');
const path = require('path');

// Values from .env, unless already set in the environment.
const envfile = path.join(__dirname, '.env');
if (fs.existsSync(envfile)) {
  for (const line of fs.readFileSync(envfile, 'utf8').split('\n')) {
    const m = line.match(/^\s*([A-Z]+)=(.*)$/);
    if (m && process.env[m[1]] === undefined) {
      process.env[m[1]] = m[2];
    }
  }
}

const BASE = process.env.BASE || 'http://localhost/mdl52';
const COURSE = process.env.COURSE || 'MATRIXDEMO';
const OUTDIR = path.join(__dirname, 'out');
const SIZE = { width: 1440, height: 900 };

const ASSIGNMENT = 'Persuasive essay: renewable energy';
const DESCRIPTION = 'Write a 500-word persuasive essay arguing whether your country should switch to 100% ' +
  'renewable energy by 2040. State a clear position, support it with at least three pieces of evidence ' +
  'from credible sources, organise your argument with an introduction, body and conclusion, and write ' +
  'in a formal, persuasive style.';
const INSTRUCTION = 'Draft a grading matrix for this assignment with four criteria and three levels ' +
  'for each, worth 0, 2 and 4 points. Use Markdown: start every level definition with its key quality in bold.';
const FOLLOWUP = 'Use Markdown in the level definitions: put the key quality at the start of each one in **bold**.';

// Shows the mouse pointer and clicks in the video, which Playwright does not record.
const POINTER = `
  window.addEventListener('DOMContentLoaded', () => {
    const dot = document.createElement('div');
    dot.style.cssText = 'position:fixed;z-index:2147483647;width:22px;height:22px;margin:-11px 0 0 -11px;' +
      'border-radius:50%;background:rgba(220,38,38,.35);border:2px solid rgba(220,38,38,.9);' +
      'pointer-events:none;transition:transform .15s;left:-50px;top:-50px';
    document.body.appendChild(dot);
    document.addEventListener('mousemove', e => { dot.style.left = e.clientX + 'px'; dot.style.top = e.clientY + 'px'; }, true);
    document.addEventListener('mousedown', () => { dot.style.transform = 'scale(.6)'; }, true);
    document.addEventListener('mouseup', () => { dot.style.transform = ''; }, true);
  });
`;

// Captions, title cards and highlights drawn over the page for the viewer; the page itself is not changed.
// Captions sit at the top, because the form's Save buttons stick to the bottom, and never take clicks.
const OVERLAY_CSS = `
  .demo-caption { position: fixed; z-index: 2147483646; left: 50%; top: 76px; transform: translateX(-50%);
    width: min(1000px, 86%); padding: 14px 24px; border-radius: 10px; background: rgba(17,24,39,.94); color: #fff;
    font: 500 21px/1.4 system-ui, sans-serif; text-align: left; box-shadow: 0 8px 24px rgba(0,0,0,.3);
    pointer-events: none; }
  .demo-caption.demo-side { left: auto; right: 32px; top: auto; bottom: 32px; transform: none; width: 520px; }
  .demo-caption .demo-step { display: block; margin-bottom: 4px; color: #f98012;
    font: 700 14px/1.2 system-ui, sans-serif; letter-spacing: .08em; text-transform: uppercase; }
  .demo-caption code { font: 600 19px ui-monospace, monospace; color: #fde68a; }
  .demo-card { position: fixed; inset: 0; z-index: 2147483645; display: flex; flex-direction: column;
    align-items: center; justify-content: center; gap: 22px; padding: 40px; background: #fff; color: #1d2125;
    font: 400 22px/1.5 system-ui, sans-serif; transition: opacity .6s; }
  .demo-card img { height: 96px; }
  .demo-card h1 { margin: 0; font: 700 44px/1.2 system-ui, sans-serif; }
  .demo-card p { margin: 0; max-width: 900px; text-align: center; color: #4b5563; }
  .demo-card ol { margin: 0; padding-left: 1.4em; max-width: 820px; }
  .demo-card li { margin: 6px 0; }
  .demo-card li::marker { color: #f98012; font-weight: 700; }
  .demo-hl { outline: 3px solid #f59e0b !important; outline-offset: 2px; background: rgba(250,204,21,.35) !important; }
`;

// Moodle logo for the title cards, embedded so no request is needed.
const LOGO = 'data:image/svg+xml;base64,' +
  fs.readFileSync(path.resolve(__dirname, '../../../../../../pix/moodlelogo.svg')).toString('base64');

// The demo in seven steps, shown on the opening card and above each step.
const STEPS = [
  'Add an assignment to the course',
  'Describe the task and choose Matrix as the grading method',
  'Start a new grading form',
  'Ask the AI assistant to draft the form',
  'Review the proposal, written in Markdown, and apply it',
  'Check the draft in the editor: Markdown source and help',
  'Make the grading form ready',
];

const pause = (page, ms = 1200) => page.waitForTimeout(ms);

/**
 * Adds the overlay styles to the page, once per page load.
 */
async function overlayStyles(page) {
  await page.evaluate(css => {
    if (!document.getElementById('demo-css')) {
      const style = document.createElement('style');
      style.id = 'demo-css';
      style.textContent = css;
      document.head.appendChild(style);
    }
  }, OVERLAY_CSS);
}

/**
 * Shows a caption, labelled with its step, or removes it when html is empty.
 *
 * It sits at the top, or at the bottom right with side set, to keep clear of something shown at the top.
 */
async function caption(page, html, step = 0, side = false) {
  await overlayStyles(page);
  const label = step ? `Step ${step} of ${STEPS.length} · ${STEPS[step - 1]}` : '';
  await page.evaluate(([html, label, side]) => {
    document.querySelector('.demo-caption')?.remove();
    if (html) {
      const div = document.createElement('div');
      div.className = 'demo-caption' + (side ? ' demo-side' : '');
      div.innerHTML = (label ? `<span class="demo-step">${label}</span>` : '') + html;
      document.body.appendChild(div);
    }
  }, [html, label, side]);
}

/**
 * Shows a full-screen title card with the Moodle logo for a while, then fades it out.
 */
async function card(page, html, ms) {
  await overlayStyles(page);
  await page.evaluate(([html, logo]) => {
    const div = document.createElement('div');
    div.className = 'demo-card';
    div.innerHTML = `<img src="${logo}" alt="Moodle">` + html;
    document.body.appendChild(div);
  }, [html, LOGO]);
  await pause(page, ms);
  await page.evaluate(() => {
    const div = document.querySelector('.demo-card');
    div.style.opacity = '0';
    setTimeout(() => div.remove(), 700);
  });
  await pause(page, 800);
}

/**
 * Outlines the elements matching a selector, and returns how many there are.
 */
async function highlight(page, selector) {
  return page.evaluate(([selector]) => {
    const els = [...document.querySelectorAll(selector)];
    els.forEach(el => el.classList.add('demo-hl'));
    return els.length;
  }, [selector]);
}

/**
 * Moves the pointer to an element in visible steps, then clicks it.
 */
async function click(page, locator, options = {}) {
  await locator.scrollIntoViewIfNeeded();
  const box = await locator.boundingBox();
  if (box) {
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2, { steps: 20 });
    await pause(page, 300);
  }
  await locator.click(options);
}

/**
 * Clicks an element and waits for the page it loads.
 */
async function clickAndLoad(page, locator) {
  await Promise.all([page.waitForNavigation(), click(page, locator)]);
  await page.waitForLoadState('networkidle');
}

/**
 * Types like a person, so the viewer can follow.
 */
async function type(page, locator, text, delay = 25) {
  await click(page, locator);
  await locator.pressSequentially(text, { delay });
}

async function login(browser) {
  const context = await browser.newContext({ viewport: SIZE });
  const page = await context.newPage();
  await page.goto(BASE + '/login/index.php', { waitUntil: 'networkidle' });
  await page.fill('#username', process.env.MU);
  await page.fill('#password', process.env.MP);
  await Promise.all([page.waitForURL(u => !u.pathname.includes('/login/')), page.click('#loginbtn')]);
  const state = await context.storageState();
  await context.close();
  return state;
}

async function courseurl() {
  return BASE + '/course/view.php?' + (/^\d+$/.test(COURSE) ? 'id=' : 'name=') + encodeURIComponent(COURSE);
}

async function record(page) {
  await page.goto(await courseurl(), { waitUntil: 'networkidle' });
  if (await page.locator('.activity.modtype_assign').count()) {
    throw new Error('The course already has an assignment: run reset-course.php first.');
  }

  // Opening card: what the demo is about.
  await card(page, `
    <h1>Matrix grading with the AI assistant</h1>
    <p>Matrix is an advanced grading method for Moodle assignments: a grid of criteria, each with levels
      worth a number of points. Its AI assistant drafts the grid from your course material.</p>
    <ol>${STEPS.map(step => `<li>${step}</li>`).join('')}</ol>`, 11000);

  // Step 1: add an assignment through the activity chooser.
  await caption(page, 'We start in an empty course. Turn on <b>Edit mode</b> to add activities.', 1);
  await pause(page, 3500);
  await clickAndLoad(page, page.locator('input[name="setmode"]'));
  await caption(page, 'The <b>+</b> in a section adds content. <b>Activity or resource</b> opens the activity chooser.', 1);
  await pause(page, 3000);
  await click(page, page.locator('#section-1 [data-action="open-addingcontent"]'));
  await pause(page, 800);
  await click(page, page.locator('.dropdown-menu.show [data-action="open-chooser"]'));
  const chooser = page.locator('.modal.show');
  await chooser.locator('[data-action="search"]').waitFor();
  await caption(page, 'Search for <b>Assignment</b>, select it and click <b>Add</b>.', 1);
  await pause(page, 1500);
  await type(page, chooser.locator('[data-action="search"]'), 'Assign', 120);
  await pause(page, 1000);
  await click(page, chooser.locator('[data-internal="assign"] [data-action="add-chooser-option"]').first());
  await pause(page, 800);
  await clickAndLoad(page, chooser.locator('.modal-footer').getByRole('button', { name: 'Add', exact: true }));

  // Step 2: the assignment settings.
  await caption(page, 'Give the assignment a name and describe the task. ' +
    'The AI assistant reads this description when it drafts the grading form.', 2);
  await pause(page, 3500);
  await type(page, page.locator('#id_name'), ASSIGNMENT, 40);
  await type(page, page.frameLocator('#id_introeditor_ifr').locator('body'), DESCRIPTION, 8);
  await pause(page);
  await caption(page, 'Under <b>Grade</b>, set the <b>Grading method</b> to <b>Rubric (Matrix)</b>, then save.', 2);
  await click(page, page.locator('#id_modstandardgrade a[data-bs-toggle="collapse"], #id_modstandardgrade legend a').first());
  await pause(page, 1500);
  const method = page.locator('#id_advancedgradingmethod_submissions');
  await click(page, method);
  await method.selectOption('matrix');
  await pause(page, 2000);
  await clickAndLoad(page, page.locator('#id_submitbutton'));

  // Step 3: Advanced grading.
  await caption(page, 'Saving opens <b>Advanced grading</b>. The assignment has no grading form yet, ' +
    'so start one <b>from scratch</b>.', 3);
  await pause(page, 4000);
  await clickAndLoad(page, page.getByText('Define new grading form from scratch'));

  // Step 4: the AI assistant drafts the form.
  await caption(page, 'This is the grading form editor. Instead of typing every criterion and level, ' +
    'open the <b>AI assistant</b>.', 4);
  await pause(page, 4000);
  await click(page, page.locator('[data-action="gradingform_matrix-aiassistant"]'));
  const ai = page.locator('.modal.show [data-region="gradingform_matrix-ai"]');
  await ai.waitFor({ timeout: 20000 });
  await caption(page, 'The assignment is already ticked as material to read; other course pages can be added. ' +
    'Then say what kind of form you want, here asking for <b>Markdown</b> in the levels.', 4);
  await pause(page, 4500);
  await type(page, ai.locator('[data-region="ai-instruction"]'), INSTRUCTION, 30);
  await pause(page, 800);
  await caption(page, 'The site\'s AI provider drafts the form. Nothing changes until you apply it.', 4);
  await send(page, ai);

  // The proposal uses Markdown; ask again if the AI did not.
  const preview = ai.locator('[data-region="ai-preview"]');
  const FORMATTED = '[data-region="ai-preview"] .gradingform_matrix strong, ' +
    '[data-region="ai-preview"] .gradingform_matrix em, [data-region="ai-preview"] .gradingform_matrix li';
  if (!(await page.locator(FORMATTED).count())) {
    await caption(page, 'The draft has no Markdown yet, so ask again: the conversation continues from the last proposal.', 4);
    await type(page, ai.locator('[data-region="ai-instruction"]'), FOLLOWUP, 30);
    await send(page, ai);
  }
  if (!(await page.locator(FORMATTED).count())) {
    throw new Error('The AI did not use Markdown in the proposal.');
  }

  // Step 5: review the proposal and apply it.
  await pause(page, 1000);
  await highlight(page, FORMATTED);
  await page.locator(FORMATTED).first().scrollIntoViewIfNeeded();
  await caption(page, 'The proposal appears on the right. The AI wrote the levels in <b>Markdown</b>: ' +
    'the highlighted words are <code>**bold**</code>, shown formatted.', 5);
  await pause(page, 5500);
  await preview.hover();
  for (let i = 0; i < 4; i++) {
    await page.mouse.wheel(0, 250);
    await pause(page, 700);
  }
  await caption(page, '<b>Apply as draft</b> puts the proposal into the editor, saved as a draft for you to check.', 5);
  await pause(page, 3000);
  await click(page, ai.locator('[data-action="ai-apply"]'));
  await pause(page, 1500);
  await clickAndLoad(page, page.locator('.modal.show .modal-footer [data-action="save"]'));

  // Step 6: the draft in the editor, its Markdown source and the help.
  await pause(page, 1500);
  const level = page.locator('.gradingform_matrix .criterion .level .definition').first();
  await level.scrollIntoViewIfNeeded();
  await page.mouse.wheel(0, -150);
  await caption(page, 'The draft is now in the editor, with every criterion and level formatted. ' +
    'Click a level to edit it…', 6);
  await pause(page, 4000);
  await click(page, level);
  const source = page.locator('.gradingform_matrix .criterion .level .definition textarea').first();
  await source.waitFor();
  await pause(page, 600);
  await highlight(page, '.gradingform_matrix .criterion .level .definition textarea:focus');
  const firstline = (await source.inputValue()).split('\n')[0].slice(0, 60)
    .replace(/[&<>]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]);
  await caption(page, `…and its Markdown source appears, here <code>${firstline}</code>. ` +
    'Edit the text as needed; it is formatted again when you click away.', 6);
  await pause(page, 6000);
  await click(page, page.locator('#id_name'));

  const help = page.locator('#fitem_id_matrix [data-bs-toggle="popover"]').first();
  await help.scrollIntoViewIfNeeded();
  await page.mouse.wheel(0, -200);
  await caption(page, 'Not sure which Markdown you can use? The help next to <b>Grading form</b> lists it, with an example.', 6);
  await pause(page, 2500);
  await click(page, help);
  await page.locator('.popover.show').waitFor();
  await caption(page, 'The help lists the Markdown for bold, italic, paragraphs, lists, links and code, ' +
    'with an example level definition.', 6, true);
  await pause(page, 7000);
  await page.keyboard.press('Escape');
  await pause(page, 800);

  // Step 7: make it ready.
  await caption(page, 'Check the rest of the criteria and the grading form options, ' +
    'then <b>Save grading form and make it ready</b>.', 7);
  await pause(page, 2000);
  for (let i = 0; i < 6; i++) {
    await page.mouse.wheel(0, 300);
    await pause(page, 700);
  }
  await pause(page, 1500);
  await clickAndLoad(page, page.locator('#id_saveform'));
  await pause(page, 1000);
  const rendered = '.gradingform_matrix .definition strong, .gradingform_matrix .definition em, .gradingform_matrix .description strong';
  if (await highlight(page, rendered)) {
    await page.locator(rendered).first().scrollIntoViewIfNeeded();
  }
  await caption(page, 'The form is <b>ready for use</b>. Teachers grading with it, and students viewing their grades, ' +
    'see the Markdown formatted.', 7);
  await pause(page, 6500);
  await caption(page, '');

  // Closing card.
  await card(page, `
    <h1>Ready to grade</h1>
    <p>From an empty course to a ready grading form in a few minutes: the AI assistant drafts it from
      your course material, and you review and edit it before anything is used for grading.</p>`, 6000);
}

/**
 * Sends the instruction and waits for the reply.
 */
async function send(page, ai) {
  await pause(page, 800);
  await click(page, ai.locator('[data-action="ai-send"]'));
  await ai.locator('[data-region="ai-busy"]:not(.d-none)').waitFor({ timeout: 10000 }).catch(() => null);
  await ai.locator('[data-region="ai-busy"].d-none').waitFor({ state: 'attached', timeout: 180000 });
  await ai.locator('[data-action="ai-apply"]:not([disabled])').waitFor({ timeout: 10000 });
}

(async () => {
  if (!process.env.MU || !process.env.MP) {
    throw new Error('Set MU and MP, or create tools/demo/.env, see README.md.');
  }
  fs.mkdirSync(OUTDIR, { recursive: true });
  const browser = await chromium.launch();
  const storageState = await login(browser);

  const context = await browser.newContext({ viewport: SIZE, storageState, recordVideo: { dir: OUTDIR, size: SIZE } });
  await context.addInitScript(POINTER);
  const page = await context.newPage();
  try {
    await record(page);
  } catch (e) {
    await page.screenshot({ path: path.join(OUTDIR, 'failure.png') });
    throw e;
  } finally {
    await context.close();
  }
  await browser.close();

  const webm = path.join(OUTDIR, 'matrix-ai-demo.webm');
  fs.renameSync(await page.video().path(), webm);
  const mp4 = webm.replace(/\.webm$/, '.mp4');
  execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-i', webm, '-c:v', 'libx264', '-pix_fmt', 'yuv420p',
    '-crf', '20', '-movflags', '+faststart', mp4]);
  console.log('Saved', webm, 'and', mp4);
})().catch(e => { console.error('ERR', e.message); process.exit(1); });
