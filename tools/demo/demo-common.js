// Shared helpers for the demo video recordings: settings, login, the pointer, captions, title cards
// and highlights drawn over the page, and saving the video.
//
// The overlays are for the viewer only; the page itself is not changed.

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

// Captions sit at the top, or at the bottom right with side set, and never take clicks.
const OVERLAY_CSS = `
  .demo-caption { position: fixed; z-index: 2147483646; left: 50%; top: 76px; transform: translateX(-50%);
    width: min(1000px, 86%); padding: 14px 24px; border-radius: 10px; background: rgba(17,24,39,.94); color: #fff;
    font: 500 21px/1.4 system-ui, sans-serif; text-align: left; box-shadow: 0 8px 24px rgba(0,0,0,.3);
    pointer-events: none; }
  .demo-caption.demo-side { left: auto; right: 32px; top: auto; bottom: 32px; transform: none; width: 520px; }
  .demo-caption.demo-low { top: auto; bottom: 96px; }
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
  .demo-ring { position: fixed; z-index: 2147483646; border: 4px solid #f59e0b; border-radius: 50%;
    box-shadow: 0 0 0 4px rgba(245,158,11,.3); pointer-events: none; animation: demo-pulse 1s ease-in-out infinite; }
  .demo-ring-label { position: fixed; z-index: 2147483646; padding: 6px 12px; border-radius: 8px; background: #f59e0b;
    color: #111827; font: 700 18px/1.2 system-ui, sans-serif; pointer-events: none; white-space: nowrap; }
  @keyframes demo-pulse { 50% { transform: scale(1.15); } }
`;

// Moodle logo for the title cards, embedded so no request is needed.
const LOGO = 'data:image/svg+xml;base64,' +
  fs.readFileSync(path.resolve(__dirname, '../../../../../../pix/moodlelogo.svg')).toString('base64');

const pause = (page, ms = 1200) => page.waitForTimeout(ms);

// When the recording started, and when the first title card was on screen: the video is cut to start there.
let recordingStart = 0;
let firstCardShown = 0;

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
 * Returns a caption function for a demo with these steps.
 *
 * The caption shows html labelled with its step, or is removed when html is empty. Where is
 * '' (top), 'side' (bottom right) or 'low' (bottom centre), to keep clear of what is being shown.
 */
function captions(steps) {
  return async (page, html, step = 0, where = '') => {
    await overlayStyles(page);
    const label = step ? `Step ${step} of ${steps.length} · ${steps[step - 1]}` : '';
    await page.evaluate(([html, label, where]) => {
      document.querySelector('.demo-caption')?.remove();
      if (html) {
        const div = document.createElement('div');
        div.className = 'demo-caption' + (where ? ' demo-' + where : '');
        div.innerHTML = (label ? `<span class="demo-step">${label}</span>` : '') + html;
        document.body.appendChild(div);
      }
    }, [html, label, where]);
  };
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
  // Wait until the card, logo included, has been painted before it counts as the first frame.
  await page.evaluate(() => Promise.all([...document.querySelectorAll('.demo-card img')].map(img => img.decode())));
  await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
  if (!firstCardShown) {
    firstCardShown = Date.now();
  }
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
 * Removes the outlines added by highlight().
 */
async function unhighlight(page) {
  await page.evaluate(() => document.querySelectorAll('.demo-hl').forEach(el => el.classList.remove('demo-hl')));
}

/**
 * Draws a pulsing ring, with a label beside it, around a point on the screen; empty x removes it.
 */
async function ring(page, x, y, radius = 22, label = '') {
  await overlayStyles(page);
  await page.evaluate(([x, y, radius, label]) => {
    document.querySelectorAll('.demo-ring, .demo-ring-label').forEach(el => el.remove());
    if (x === null) {
      return;
    }
    const div = document.createElement('div');
    div.className = 'demo-ring';
    Object.assign(div.style, { left: `${x - radius}px`, top: `${y - radius}px`, width: `${2 * radius}px`, height: `${2 * radius}px` });
    document.body.appendChild(div);
    if (label) {
      const text = document.createElement('div');
      text.className = 'demo-ring-label';
      text.textContent = label;
      Object.assign(text.style, { left: `${x + radius + 10}px`, top: `${y - 16}px` });
      document.body.appendChild(text);
    }
  }, [x, y, radius, label]);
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

/**
 * Logs in as the demo teacher and returns the session for the recording context.
 *
 * The login page is loaded until idle first: its password show/hide toggle swaps the input,
 * and filling it too early fails at random.
 */
async function login(browser) {
  if (!process.env.MU || !process.env.MP) {
    throw new Error('Set MU and MP, or create tools/demo/.env, see README.md.');
  }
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

function courseurl() {
  return BASE + '/course/view.php?' + (/^\d+$/.test(COURSE) ? 'id=' : 'name=') + encodeURIComponent(COURSE);
}

/**
 * Records record(page) as the demo teacher, and saves it as out/<name>.webm and out/<name>.mp4.
 */
async function recordVideo(name, record) {
  fs.mkdirSync(OUTDIR, { recursive: true });
  const browser = await chromium.launch();
  const storageState = await login(browser);

  const context = await browser.newContext({ viewport: SIZE, storageState, recordVideo: { dir: OUTDIR, size: SIZE } });
  await context.addInitScript(POINTER);
  const page = await context.newPage();
  recordingStart = Date.now();
  try {
    await record(page);
  } catch (e) {
    await page.screenshot({ path: path.join(OUTDIR, 'failure.png') });
    throw e;
  } finally {
    await context.close();
  }
  await browser.close();

  // Cut the frames before the first title card, so the video opens on the card, not on a loading page.
  const start = firstCardShown ? ((firstCardShown - recordingStart) / 1000 + 0.3).toFixed(2) : '0';
  const raw = path.join(OUTDIR, name + '.raw.webm');
  fs.renameSync(await page.video().path(), raw);
  const webm = path.join(OUTDIR, name + '.webm');
  const mp4 = path.join(OUTDIR, name + '.mp4');
  execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-ss', start, '-i', raw, '-c:v', 'libx264', '-pix_fmt', 'yuv420p',
    '-crf', '20', '-movflags', '+faststart', mp4]);
  execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-ss', start, '-i', raw, '-c:v', 'libvpx-vp9', '-crf', '32',
    '-b:v', '0', '-deadline', 'realtime', '-cpu-used', '8', webm]);
  fs.unlinkSync(raw);
  console.log('Saved', webm, 'and', mp4);
}

module.exports = {
  BASE, COURSE, SIZE, pause, captions, card, highlight, unhighlight, ring, click, clickAndLoad, type,
  courseurl, login, recordVideo,
};
