'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = fs.readFileSync(path.resolve(__dirname, '../../assets/js/md-chrome.js'), 'utf8');
const setup = script.match(/  function setupBlogArticleMap\(\) \{[\s\S]*?\n  \}/)[0];
const events = new Map();
const links = [];
const link = (href) => ({
  href,
  get hash() { return this.href; },
  setAttribute(name, value) { this[name] = value; },
  removeAttribute(name) { delete this[name]; },
  insertAdjacentElement(where, next) { links.splice(links.indexOf(this) + 1, 0, next); }
});
const target = (id, top, margin = '0px') => ({
  id, textContent: id, top, scrollMarginTop: margin,
  getBoundingClientRect() { return { top: this.top }; }
});
const first = target('first', 500);
const second = target('second', 880, '12px');
const meta = target('md-blog-single-meta', 1250);
const viewport = { scrollPaddingTop: '102px' };
links.push(link('#md-blog-single-body'), link('#md-blog-single-meta'), link('#md-blog-single-related'));
const nav = {
  querySelector(selector) { return links.find(a => selector.includes('"' + a.hash + '"')); },
  querySelectorAll() { return links; }
};
const root = {
  querySelector(selector) {
    if (selector === '[data-journal-content]') return { querySelectorAll: () => [first, second] };
    if (selector === '[data-journal-toc]') return nav;
    if (selector === '#md-blog-single-meta') return meta;
    return {};
  }
};
const document = { scrollingElement: viewport, getElementById: () => root, createElement: () => link('') };
let repaint;
const window = {
  location: { hash: '' },
  matchMedia: () => ({ matches: true, addEventListener() {} }),
  addEventListener: (event, fn) => events.set(event, fn),
  requestAnimationFrame(fn) { repaint = fn; return 1; }
};
vm.runInNewContext(setup + '\nsetupBlogArticleMap()', { window, document, getComputedStyle: el => el });
const current = () => links.filter(a => a['aria-current'] === 'location').map(a => a.hash);
function scroll() { events.get('scroll')(); repaint(); }

assert.deepEqual(current(), ['#md-blog-single-body']);
window.location.hash = '#second';
events.get('hashchange')();
assert.deepEqual(current(), ['#second']);
first.top = -265;
second.top = 114;
scroll();
assert.deepEqual(current(), ['#second'], 'anchor landing includes viewport scroll-padding and the target scroll-margin');
second.top = 190;
scroll();
assert.deepEqual(current(), ['#first'], 'scrolling back into section one updates the reading position');
