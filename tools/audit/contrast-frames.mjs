/* Paint the same text four ways on one OpenCLI tab while its backdrop stays still. */
import { writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

const [pageModule, session, target, width, height, selector, destination] = process.argv.slice(2);
const { Page } = await import(pathToFileURL(pageModule));
const page = new Page(session, undefined, undefined, 'foreground');
if (target) page.setActivePage(target);

function prepare(selector) {
  const doc = document, seen = new Set(), controls = new Set(), items = [], scrolls = new Map();
  if (doc.visibilityState !== 'visible') throw new Error('The OpenCLI tab must be in the foreground.');
  const animations = new Set(), videos = new Set();
  const sheet = new CSSStyleSheet();
  // Colour transitions must not interpolate between the calibration frames.
  sheet.insertRule('[data-md-pixel-ink], [data-md-pixel-ink]::placeholder { transition: none !important; }');
  const modes = {
    hidden: 'transparent',
    black: '#000',
    white: '#fff',
  };
  for (const [mode, ink] of Object.entries(modes)) {
    const paint = '[data-md-pixel-ink="' + mode + '"]';
    sheet.insertRule(paint + ' { -webkit-text-fill-color: ' + ink + ' !important; text-shadow: none !important; -webkit-text-stroke-color: transparent !important; }');
    sheet.insertRule(paint + '::placeholder { -webkit-text-fill-color: ' + ink + ' !important; opacity: 1 !important; text-shadow: none !important; }');
    sheet.insertRule(paint + '[data-md-pixel-clip] { background-image: none !important; background-color: transparent !important; }');
  }

  function register(el, text, node) {
    if (!text.trim() || el.closest('script,style,noscript,option,template,[aria-hidden="true"],[hidden],svg')) return;
    const cs = getComputedStyle(el);
    if (cs.visibility !== 'visible' || !el.getClientRects().length) return;
    let range;
    if (node) {
      range = doc.createRange();
      range.selectNodeContents(node);
      if (![...range.getClientRects()].some(r => r.width >= 1 && r.height >= 1)) return;
    }
    const label = text.trim().replace(/\s+/g, ' ').slice(0, 90);
    const lines = range ? range.getClientRects().length : 1;
    for (let line = 0; line < lines; line++) items.push({el, range, text: label, line});
  }
  for (const root of doc.querySelectorAll(selector)) {
    if (seen.has(root)) continue;
    seen.add(root);
    const walker = doc.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const node = walker.currentNode;
      if (seen.has(node)) continue;
      seen.add(node);
      register(node.parentElement, node.data, node);
    }
    const controlSelector = 'select, input[placeholder], textarea[placeholder]';
    for (const el of [root, ...root.querySelectorAll(controlSelector)]) {
      if (!el.matches(controlSelector) || controls.has(el)) continue;
      controls.add(el);
      if (el.tagName === 'SELECT') register(el, el.selectedOptions[0]?.textContent || '');
      else if (!el.value) register(el, el.placeholder);
    }
  }
  const pending = new Set(items.map((_item, index) => index));
  let marked = [];
  const originalScroll = [scrollX, scrollY];
  function rects(item) {
    if (item.range) {
      const rect = item.range.getClientRects()[item.line];
      return rect ? [rect] : [];
    }
    const box = item.el.getBoundingClientRect(), cs = getComputedStyle(item.el);
    const x = box.left + parseFloat(cs.paddingLeft) + parseFloat(cs.borderLeftWidth);
    const y = box.top + parseFloat(cs.borderTopWidth);
    return [new DOMRect(x, y, box.right - parseFloat(cs.paddingRight) - x, box.height - parseFloat(cs.borderBottomWidth))];
  }
  function intersects(a, b) {
    return a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;
  }
  function visibleRects(item) {
    return rects(item).filter(r => r.width > 1 && r.height > 1 && r.left >= -1 && r.right <= innerWidth + 1 && r.top >= 0 && r.bottom <= innerHeight);
  }
  function hiddenByClip(item, rectangles) {
    for (let n = item.el; n && n !== doc.body; n = n.parentElement) {
      const css = getComputedStyle(n);
      if (Number(css.opacity) === 0 || css.visibility !== 'visible') return true;
      if (css.overflowX === 'visible' && css.overflowY === 'visible') continue;
      const clip = n.getBoundingClientRect();
      if (!rectangles.some(r => (css.overflowX === 'visible' || r.left < clip.right && r.right > clip.left) &&
                                (css.overflowY === 'visible' || r.top < clip.bottom && r.bottom > clip.top))) return true;
    }
    return false;
  }
  async function settleMedia(boxes) {
    const media = [...doc.querySelectorAll('img,video')].filter(el => {
      const r = el.getBoundingClientRect();
      return r.width && r.height && r.left < innerWidth && r.right > 0 && r.top < innerHeight && r.bottom > 0 &&
             boxes.some(box => intersects(r, box)) && !hiddenByClip({el}, [r]);
    });
    const deadline = performance.now() + 6000;
    for (;;) {
      const missing = media.filter(el => el.tagName === 'IMG'
        ? Boolean(el.currentSrc || el.src) && !(el.complete && el.naturalWidth)
        : !el.poster && el.readyState < HTMLMediaElement.HAVE_CURRENT_DATA);
      if (!missing.length) return;
      if (performance.now() >= deadline) {
        const el = missing[0], source = el.currentSrc || el.src || el.querySelector('source')?.src || el.tagName;
        throw new Error('No rendered frame for visible media ' + source.split('/').pop());
      }
      await new Promise(resolve => setTimeout(resolve, 80));
    }
  }
  function freeze() {
    for (const animation of doc.getAnimations()) {
      if (animation.playState === 'running') { animations.add(animation); animation.pause(); }
    }
    for (const video of doc.querySelectorAll('video')) {
      if (!video.paused && !video.ended) { videos.add(video); video.pause(); }
    }
  }
  const painted = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  function clearInk() {
    for (const el of marked) { el.removeAttribute('data-md-pixel-ink'); el.removeAttribute('data-md-pixel-clip'); }
    marked = [];
  }
  function thaw() {
    for (const animation of animations) animation.play();
    for (const video of videos) video.play().catch(() => {});
    animations.clear(); videos.clear();
  }
  doc.adoptedStyleSheets = [...doc.adoptedStyleSheets, sheet];
  window.__mdPixelContrast = {
    async group() {
      clearInk(); thaw();
      if (!pending.size) return null;
      const first = pending.values().next().value, item = items[first], el = item.el;
      if (!visibleRects(item).length) {
        for (let parent = el.parentElement; parent; parent = parent.parentElement) {
          if (!scrolls.has(parent) && (parent.scrollHeight > parent.clientHeight || parent.scrollWidth > parent.clientWidth))
            scrolls.set(parent, [parent.scrollLeft, parent.scrollTop]);
        }
        el.scrollIntoView({block: 'center', inline: 'nearest', behavior: 'instant'});
        const line = rects(item)[0];
        if (line && (line.top < 0 || line.bottom > innerHeight)) {
          window.scrollBy({top:line.y - (innerHeight-line.height)/2, behavior:'instant'});
        }
      }
      await doc.fonts.ready;
      await settleMedia([...pending].flatMap(id => visibleRects(items[id])));
      await painted();
      const transitions = doc.getAnimations().filter(a => {
        const timing = a.effect?.getComputedTiming();
        return a.playState === 'running' && timing?.endTime <= 3000;
      });
      await Promise.allSettled(transitions.map(a => a.finished));
      freeze();
      await painted();
      const group = [], skipped = [], hidden = [];
      for (const id of pending) {
        const row = items[id], rs = visibleRects(row);
        if (!rs.length) continue;
        if (hiddenByClip(row, rs)) {
          hidden.push({id, text:row.text, reason:'hidden in the current interaction state'});
          pending.delete(id);
          continue;
        }
        const css = getComputedStyle(row.el), heading = row.el.closest('h1,h2,h3,h4,h5,h6,[role="heading"]');
        let opacity = 1;
        for (let n = row.el; n; n = n.parentElement) opacity *= Number(getComputedStyle(n).opacity);
        if (!opacity) continue;
        group.push({id, text: row.text, tag: row.el.localName, opacity,
          largeHeading: Boolean(heading) && (parseFloat(css.fontSize) >= 24 || (parseFloat(css.fontSize) >= 18.66 && parseFloat(css.fontWeight) >= 700)),
          control: Boolean(row.el.closest('button,a,[role="button"]')), rects: rs.map(r => [r.left,r.top,r.right,r.bottom])});
        if (!marked.includes(row.el)) {
          marked.push(row.el);
          if (css.backgroundClip.includes('text')) row.el.setAttribute('data-md-pixel-clip','');
        }
        pending.delete(id);
      }
      if (pending.has(first)) {
        skipped.push({id:first, text:item.text, reason:'outside the viewport after scrolling to the line'});
        pending.delete(first);
      }
      return {group, skipped, hidden, x:scrollX, y:scrollY, viewport:[innerWidth,innerHeight]};
    },
    async mode(name) {
      for (const el of marked) el.setAttribute('data-md-pixel-ink',name);
      await painted();
    },
    async restore() {
      clearInk(); thaw(); doc.adoptedStyleSheets = doc.adoptedStyleSheets.filter(s => s !== sheet);
      for (const [el,[x,y]] of scrolls) el.scrollTo({left:x,top:y,behavior:'instant'});
      window.scrollTo({left:originalScroll[0],top:originalScroll[1],behavior:'instant'});
      delete window.__mdPixelContrast;
    },
  };
  return {title:doc.title, path:location.pathname, total:items.length, width:innerWidth, height:innerHeight};
}

let metricsSet = false, prepared = false;
try {
  const initial = await page.evaluate('({width:innerWidth,height:innerHeight})');
  const w = Number(width) || initial.width, h = Number(height) || initial.height;
  if (initial.width !== w || initial.height !== h) {
    await page.cdp('Emulation.setDeviceMetricsOverride', {width:w,height:h,deviceScaleFactor:1,mobile:false});
    metricsSet = true;
  }
  const metadata = await page.evaluate('(' + prepare.toString() + ')(' + JSON.stringify(selector) + ')');
  prepared = true;
  if (metadata.width !== w || metadata.height !== h) throw new Error('The requested viewport was not applied.');
  const groups = [];
  for (;;) {
    const result = await page.evaluate('window.__mdPixelContrast.group()');
    if (!result) break;
    result.frame = groups.length;
    groups.push(result);
    if (!result.group.length) continue;
    for (const mode of ['normal','hidden','black','white']) {
      if (mode !== 'normal') await page.evaluate('window.__mdPixelContrast.mode(' + JSON.stringify(mode) + ')');
      await page.screenshot({format:'png',path:join(destination,result.frame + '-' + mode + '.png')});
    }
  }
  await writeFile(join(destination,'rectangles.json'),JSON.stringify({...metadata,groups}));
} finally {
  try { if (prepared) await page.evaluate('window.__mdPixelContrast.restore()'); }
  finally { if (metricsSet) await page.cdp('Emulation.clearDeviceMetricsOverride'); }
}
