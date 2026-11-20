// Records a demonstration video of downloading each criterion's results from a matrix.
//
// The teacher opens the grading form's editing page, selects Download results, chooses CSV and
// downloads the file. The file's contents are then shown as a table over the page, because a
// download isn't visible in the browser: one row per student, with the level, points and remark
// for each criterion, the total and the grade.
//
// Requirements: as for record-grading.js (see README.md), and the grades made by
//
//   php public/grade/grading/form/matrix/tools/demo/setup-results.php
//
// Run from the Moodle dirroot:
//
//   NODE_PATH=/var/www/mdl52/node_modules node public/grade/grading/form/matrix/tools/demo/record-results.js
//
// Output: tools/demo/out/matrix-results-demo.webm and .mp4.

const fs = require('fs');
const {
  pause, captions, card, highlight, unhighlight, click, clickAndLoad, courseurl, recordVideo,
} = require('./demo-common');

const STEPS = [
  'Open the grading form',
  'Download results',
  'Choose a file format',
  'What the file holds',
];

const RUBRIC_SUFFIX = '(core Rubric)';

const caption = captions(STEPS);

/**
 * Parses CSV text into rows of cells.
 */
function parseCsv(text) {
  const rows = [];
  let row = [];
  let cell = '';
  let quoted = false;
  text = text.replace(/^﻿/, '');
  for (let i = 0; i < text.length; i++) {
    const ch = text[i];
    if (quoted) {
      if (ch === '"' && text[i + 1] === '"') {
        cell += '"';
        i++;
      } else if (ch === '"') {
        quoted = false;
      } else {
        cell += ch;
      }
    } else if (ch === '"') {
      quoted = true;
    } else if (ch === ',') {
      row.push(cell);
      cell = '';
    } else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && text[i + 1] === '\n') {
        i++;
      }
      row.push(cell);
      rows.push(row);
      row = [];
      cell = '';
    } else {
      cell += ch;
    }
  }
  if (cell !== '' || row.length) {
    row.push(cell);
    rows.push(row);
  }
  return rows;
}

/**
 * Shows the downloaded file as a table in a panel over the page.
 *
 * Each criterion's three columns share a background, so they read as a group.
 */
async function showFile(page, name, rows) {
  await page.evaluate(([name, rows]) => {
    const style = document.createElement('style');
    style.id = 'demo-file-css';
    style.textContent = `
      .demo-file { position: fixed; inset: 190px 32px 32px; z-index: 2147483640; display: flex; flex-direction: column;
        background: #fff; border-radius: 12px; box-shadow: 0 12px 40px rgba(0,0,0,.35); overflow: hidden;
        font: 400 15px/1.35 system-ui, sans-serif; color: #1d2125; }
      .demo-file-title { padding: 12px 18px; background: #1f2937; color: #fff; font: 600 16px system-ui, sans-serif; }
      .demo-file-title span { color: #9ca3af; font-weight: 400; margin-left: 10px; }
      .demo-file-scroll { overflow: auto; flex: 1; scroll-behavior: smooth; }
      .demo-file table { border-collapse: collapse; }
      .demo-file th, .demo-file td { border: 1px solid #d1d5db; padding: 8px 10px; vertical-align: top; text-align: left;
        max-width: 260px; }
      .demo-file th { position: sticky; top: 0; background: #f3f4f6; font-weight: 600; white-space: nowrap; }
      .demo-file td.demo-crit-0, .demo-file th.demo-crit-0 { background: #eff6ff; }
      .demo-file td.demo-crit-1, .demo-file th.demo-crit-1 { background: #f0fdf4; }
      .demo-file td.demo-num { text-align: right; white-space: nowrap; }
      .demo-file .demo-col-hl { outline: 3px solid #f59e0b; outline-offset: -3px; background: rgba(250,204,21,.3) !important; }
    `;
    document.head.appendChild(style);
    const header = rows[0];
    // Criterion columns come in threes after the first five; colour them alternately.
    const group = i => (i >= 5 && i < header.length - 2) ? Math.floor((i - 5) / 3) % 2 : -1;
    const cls = i => (group(i) >= 0 ? `demo-crit-${group(i)}` : '');
    const esc = s => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const html = `
      <div class="demo-file-title">${esc(name)}<span>opened as a table</span></div>
      <div class="demo-file-scroll"><table>
        <thead><tr>${header.map((h, i) => `<th class="${cls(i)}" data-col="${i}">${esc(h)}</th>`).join('')}</tr></thead>
        <tbody>${rows.slice(1).map(r => `<tr>${r.map((c, i) =>
          `<td class="${cls(i)} ${/^[\d.]+$/.test(c) ? 'demo-num' : ''}" data-col="${i}">${esc(c)}</td>`).join('')}</tr>`).join('')}
        </tbody></table></div>`;
    const div = document.createElement('div');
    div.className = 'demo-file';
    div.innerHTML = html;
    document.body.appendChild(div);
  }, [name, rows]);
}

/**
 * Outlines the file's columns whose header matches a pattern, and scrolls the first into view.
 */
async function highlightColumns(page, pattern) {
  await page.evaluate(([source]) => {
    const re = new RegExp(source);
    document.querySelectorAll('.demo-col-hl').forEach(el => el.classList.remove('demo-col-hl'));
    const cols = [...document.querySelectorAll('.demo-file th')].filter(th => re.test(th.textContent))
      .map(th => th.dataset.col);
    cols.forEach(col => document.querySelectorAll(`.demo-file [data-col="${col}"]`)
      .forEach(el => el.classList.add('demo-col-hl')));
    const first = document.querySelector(`.demo-file th[data-col="${cols[0]}"]`);
    const scroller = document.querySelector('.demo-file-scroll');
    if (first) {
      scroller.scrollLeft = Math.max(0, first.offsetLeft - 40);
    }
  }, [pattern.source]);
}

/**
 * Scrolls the file's table sideways to a fraction of its width.
 */
async function scrollFile(page, fraction) {
  await page.evaluate(fraction => {
    const scroller = document.querySelector('.demo-file-scroll');
    scroller.scrollLeft = fraction * (scroller.scrollWidth - scroller.clientWidth);
  }, fraction);
}

async function record(page) {
  await page.goto(courseurl(), { waitUntil: 'networkidle' });
  const activity = page.locator('.activity.modtype_assign a.aalink').filter({ hasNotText: RUBRIC_SUFFIX }).first();
  if (!(await activity.count())) {
    throw new Error('The course needs the matrix assignment: record record-demo.js first.');
  }

  // Opening card.
  await card(page, `
    <h1>Downloading each criterion's results</h1>
    <p>Moodle's grade export gives only the final grade. Three essays have been marked with a Matrix, with
      remarks. Here is how to download the level, points and remark each student got for every criterion.</p>
    <ol>${STEPS.map(step => `<li>${step}</li>`).join('')}</ol>`, 9000);

  // Step 1: the grading form's editing page.
  await caption(page, 'Open the assignment, then <b>Advanced grading</b>.', 1);
  await pause(page, 2000);
  await clickAndLoad(page, activity);
  // On narrower screens the link is in the More menu.
  const advanced = page.locator('.secondary-navigation a', { hasText: 'Advanced grading' }).first();
  if (!(await advanced.isVisible())) {
    await click(page, page.locator('.secondary-navigation .moremenu .dropdownmoremenu > a, ' +
      '.secondary-navigation .moremenu [data-toggle="dropdown"], .secondary-navigation .moremenu [data-bs-toggle="dropdown"]')
      .filter({ hasText: 'More' }).first());
    await pause(page, 1000);
  }
  await clickAndLoad(page, page.locator('.secondary-navigation a:visible', { hasText: 'Advanced grading' }).first());
  await caption(page, 'Edit the current grading form.', 1);
  await pause(page, 1500);
  await clickAndLoad(page, page.getByText('Edit the current form definition'));

  // Step 2: the Download results button.
  await caption(page, 'Above the form, next to <b>Export</b>, is <b>Download results</b>. ' +
    'It appears once the form is saved, for anyone who can view all grades.', 2, 'low');
  await highlight(page, '.gradingform_matrix-importexport a[href*="results.php"]');
  await pause(page, 5000);
  await unhighlight(page);
  await clickAndLoad(page, page.getByRole('link', { name: 'Download results' }));

  // Step 3: the results page and its file formats.
  await caption(page, 'The download holds everyone\'s <b>current</b> grade. Drafts and earlier grades are left out.', 3,
    'low');
  await pause(page, 4500);
  const select = page.locator('select[name="dataformat"]');
  await caption(page, 'Choose a file format: CSV, Excel, OpenDocument, HTML, JSON or PDF. ' +
    'Here: <b>CSV</b>, to open in a spreadsheet.', 3, 'low');
  await highlight(page, 'select[name="dataformat"]');
  await click(page, select);
  await pause(page, 600);
  await select.selectOption('csv');
  await pause(page, 3000);
  await unhighlight(page);
  const [download] = await Promise.all([
    page.waitForEvent('download'),
    click(page, page.getByRole('button', { name: 'Download', exact: true })),
  ]);
  const rows = parseCsv(fs.readFileSync(await download.path(), 'utf8'));
  await caption(page, 'The file downloads.', 3, 'low');
  await pause(page, 2000);

  // Step 4: the file's contents.
  await showFile(page, download.suggestedFilename(), rows);
  await caption(page, 'One row for each student, with who graded them, when, and whether the grade still counts ' +
    'or needs regrading.', 4);
  await pause(page, 6000);
  await highlightColumns(page, /^Clear Position:/);
  await caption(page, 'Then three columns for each criterion: the <b>level</b> chosen, its <b>points</b>, ' +
    'and the grader\'s <b>remark</b>.', 4);
  await pause(page, 6500);
  await highlightColumns(page, /^Use of Evidence: remark$/);
  await caption(page, 'Remarks go with the criterion they were written for, so feedback can be checked ' +
    'criterion by criterion.', 4);
  await pause(page, 5500);
  await highlightColumns(page, /^(Total points|Grade \(% of maximum\))$/);
  await scrollFile(page, 1);
  await caption(page, 'Last come the total points and the grade, as a percentage of the activity\'s maximum grade.', 4);
  await pause(page, 6000);
  await highlightColumns(page, /^$/);
  await scrollFile(page, 0);
  await caption(page, '');
  await pause(page, 1500);

  // Closing card.
  await card(page, `
    <h1>Every criterion, not just the final grade</h1>
    <p>Download results gives one row per student with the level, points and remark for each criterion, in any
      format Moodle can export. Use it for moderation, external examiners, or records your department keeps.</p>`, 7000);
}

recordVideo('matrix-results-demo', record).catch(e => { console.error('ERR', e.message); process.exit(1); });
