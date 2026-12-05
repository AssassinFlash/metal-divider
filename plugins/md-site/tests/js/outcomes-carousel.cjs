'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const runtime = fs.readFileSync(path.resolve(__dirname, '../../assets/js/md-chrome.js'), 'utf8');
const bind = runtime.match(/  function bindCarousel\(track, options\) \{[\s\S]*?\n  \}/)[0];

function element() {
  const attrs = new Map();
  const listeners = new Map();
  return {
    addEventListener(type, handler) { listeners.set(type, handler); },
    fire(type, event = {}) { if (listeners.has(type)) listeners.get(type)(event); },
    hasAttribute: key => attrs.has(key),
    setAttribute: (key, value) => attrs.set(key, value),
    getAttribute: key => attrs.get(key)
  };
}

for (const rtl of [false, true]) {
  const sign = rtl ? -1 : 1;
  let width = 200;
  let desktop = true;
  const requests = [];
  const tasks = [];
  const view = Object.assign(element(), { setTimeout(fn) { tasks.push(fn); return 1; }, matchMedia: () => ({ matches: false }) });
  const track = Object.assign(element(), {
    tabIndex: 0,
    scrollLeft: 0,
    scrollTo({ left }) {
      if (left !== 0) assert.equal(Math.sign(left), sign, 'the destination follows the writing direction');
      requests.push(Math.abs(left));
    }
  });
  const dot = Array.from({ length: 4 }, element);
  const prev = element();
  const next = element();
  const counter = {};
  const cards = Array.from({ length: 5 }, (_, i) => Object.assign(element(), {
    getClientRects: () => i === 4 && !desktop ? [] : [{}],
    getBoundingClientRect() {
      const logical = i * width - Math.abs(track.scrollLeft);
      const left = rtl ? track.clientWidth - logical - width : logical;
      return { width, left, right: left + width };
    }
  }));
  track.firstElementChild = cards[0];
  track.lastElementChild = cards[4];
  cards[4].setAttribute('inert', '');
  cards[4].previousElementSibling = cards[3];
  track.getBoundingClientRect = () => ({ left: 0, right: track.clientWidth });
  function layout() {
    track.clientWidth = width * (desktop ? 2 : 1);
    track.scrollWidth = width * (desktop ? 5 : 4);
  }
  function scrollToOffset(offset) {
    track.scrollLeft = sign * offset;
    track.fire('scroll');
    while (tasks.length) tasks.shift()();
  }
  layout();
  vm.runInNewContext(bind + '\nbindCarousel(track, settings);', {
    track, settings: { dots: dot, counter, prev, next }, window: view,
    getComputedStyle: () => ({ direction: rtl ? 'rtl' : 'ltr', columnGap: '0' }),
    each: (items, handler) => items.forEach(handler)
  });

  next.fire('click'); next.fire('click'); next.fire('click');
  assert.deepEqual(requests, [200, 400, 600], 'three clicks before scrolling reaches even the second card');
  assert.equal(next.disabled, true);
  assert.equal(counter.textContent, '4');
  assert.equal(dot[3].getAttribute('aria-current'), 'true');
  scrollToOffset(600);
  prev.fire('click'); prev.fire('click'); prev.fire('click');
  assert.deepEqual(requests.slice(-3), [400, 200, 0]);
  assert.equal(prev.disabled, true);
  scrollToOffset(0);

  dot[2].fire('click'); next.fire('click');
  assert.equal(requests.at(-1), 600, 'an arrow continues from the selected dot');
  for (const type of ['wheel', 'pointerdown', 'keydown']) {
    dot[3].fire('click'); track.fire(type, { key: 'ArrowLeft' }); scrollToOffset(200);
    assert.equal(counter.textContent, '2', type + ' reports the visible card');
    next.fire('click'); assert.equal(requests.at(-1), 400, type + ' hands the visible card to the arrows');
  }
  dot[3].fire('click'); desktop = false; width = 320; layout(); view.fire('resize');
  assert.equal(requests.at(-1), 960, 'a pending fourth stop follows the one-card breakpoint');
  scrollToOffset(960); assert.equal(next.disabled, true);
  prev.fire('click'); assert.equal(requests.at(-1), 640);
}
