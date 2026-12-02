'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const script = fs.readFileSync(process.argv[2], 'utf8');
const site = 'https://metal-divider.com';
const number = 'https://wa.me/8613068660419';
const greetings = {
  en: 'Hi Metal Divider', zh: '您好 Metal Divider', de: 'Hallo Metal Divider',
  ar: 'مرحباً Metal Divider', fr: 'Bonjour Metal Divider', es: 'Hola Metal Divider',
  id: 'Halo Metal Divider', vi: 'Xin chào Metal Divider', 'pt-br': 'Olá Metal Divider'
};

function anchor(href, attributes = {}) {
  return {
    href,
    getAttribute(key) { return key === 'href' ? this.href : attributes[key] ?? null; },
    setAttribute(key, value) { if (key === 'href') this.href = value; },
    matches(selector) {
      return selector.split(',').some(part => {
        if (!/^(?:a)?\[/.test(part.trim())) return false;
        const conditions = [...part.matchAll(/\[([\w-]+)(?:([*^]?=)"([^"]*)")?\]/g)];
        return conditions.every(([, key, operator, value]) => {
          const actual = this.getAttribute(key);
          if (actual === null) return false;
          if (operator === '*=') return actual.includes(value);
          if (operator === '^=') return actual.startsWith(value);
          return !operator || actual === value;
        });
      });
    },
    closest(selector) { return this.matches(selector) ? this : null; }
  };
}

for (const [lang, greeting] of Object.entries(greetings)) {
  const plain = anchor(number);
  const custom = anchor(number + '?text=Hi%2C%20send%20shop%20drawings.');
  const unrelated = anchor('https://wa.me/12025550132');
  const source = anchor('#open-quote', { 'data-pattern-slug': 'agave', 'data-pattern-code': 'Agave', 'data-pattern-name': 'Agave' });
  const thumb = site + '/agave-thumbnail.webp';
  const clicks = [];
  const records = new Map();
  const noop = () => {};
  const window = {
    location: new URL(site + (lang === 'en' ? '' : '/' + lang) + '/patterns/'),
    addEventListener: noop, requestAnimationFrame: noop,
    matchMedia: () => ({ matches: false, addEventListener: noop }),
    sessionStorage: { setItem: (key, value) => records.set(key, JSON.parse(value)) }
  };
  const document = {
    readyState: 'complete', body: {},
    documentElement: { lang, classList: { add: noop, remove: noop, toggle: noop }, getAttribute: () => null },
    getElementById: () => null,
    querySelectorAll: selector => selector.startsWith('a[href') ? [plain, custom, unrelated].filter(a => a.matches(selector)) : [],
    querySelector(selector) {
      if (selector === 'a.md-inquiry-whatsapp') return custom;
      if (selector === '[x-data^="quoteModal"]') return {};
      if (selector.startsWith('.pdp-hero ') && source.matches(selector.slice('.pdp-hero '.length))) return source;
      if (selector === '#md-quote-modal [data-md-inquiry-pattern-thumb]') return { getAttribute: () => thumb };
      return null;
    },
    addEventListener(type, listener) { if (type === 'click') clicks.push(listener); }
  };
  vm.runInNewContext(script, { window, document, URL, navigator: {}, requestAnimationFrame: noop });

  const message = new URL(plain.href).searchParams.get('text');
  assert.ok(message && message.startsWith(greeting), lang + ' greeting');
  assert.ok(message.endsWith('\nRef: patterns/contact/whatsapp'), lang + ' reference');
  if (lang === 'en') assert.equal(new URL(custom.href).searchParams.get('text'), 'Hi, send shop drawings.');
  assert.equal(unrelated.href, 'https://wa.me/12025550132');

  function navigate(link) {
    const event = { target: link, preventDefault() { assert.fail('Navigation intercepted: ' + link.href); } };
    clicks.forEach(listener => listener(event));
  }
  navigate(anchor('/project-gallery/', { 'data-quote-source': 'expanded-hero' }));
  navigate(anchor(lang === 'en' ? '/inquiry/' : '/' + lang + '/inquiry/', {
    'data-source-page': 'pattern-pdp', 'data-source-module': 'hero',
    'data-source-button': 'request_quote', 'data-pattern-slug': 'agave'
  }));
  assert.deepEqual(records.get('md_inquiry_source'), {
    page: 'pattern-pdp', module: 'hero', button: 'request_quote',
    patternSlug: 'agave', patternCode: 'Agave', patternName: 'Agave', patternThumb: thumb
  });
}
