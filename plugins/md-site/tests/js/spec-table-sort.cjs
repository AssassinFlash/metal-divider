'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const plugin = path.resolve(__dirname, '../..');
const runtime = fs.readFileSync(path.join(plugin, 'assets/js/md-chrome.js'), 'utf8');
const setup = runtime.match(/  function setupSpecTableSort\(\) \{[\s\S]*?\n  \}/)[0];
const collator = new Intl.Collator('en', { numeric: true });

for (const template of ['family-laser-cut-panels', 'family-perforated-panels', 'family-expanded-metal']) {
  const html = fs.readFileSync(path.join(plugin, 'content/livecanvas', template + '.html'), 'utf8');
  const table = html.match(/<table class="spec-table"[^>]*>([\s\S]*?)<\/table>/)[1];
  const headers = [...table.matchAll(/<th data-sort="([^"]+)"[^>]*>/g)].map(([, name]) => {
    const attributes = new Map([['data-sort', name]]);
    const handles = new Map();
    return {
      getAttribute: (key) => attributes.get(key),
      setAttribute: (key, value) => attributes.set(key, value),
      removeAttribute: (key) => attributes.delete(key),
      addEventListener: (type, callback) => handles.set(type, callback),
      click: () => handles.get('click')(),
      press: (key) => handles.get('keydown')({ key, preventDefault() {} })
    };
  });
  const original = [...table.matchAll(/<tr data-original-order="(\d+)">([\s\S]*?)<\/tr>/g)].map(([, id, markup]) => ({
    id,
    cells: [...markup.matchAll(/<td\b[^>]*>([\s\S]*?)<\/td>/g)].map(([, cell]) => ({ textContent: cell.replace(/<[^>]+>/g, '').trim() }))
  }));
  assert.equal(headers.length, 4);
  assert.ok(original.length > 1);
  let rows = original.slice();
  const body = { querySelectorAll: () => rows, appendChild(row) { rows.splice(rows.indexOf(row), 1); rows.push(row); } };
  const document = { documentElement: { lang: 'en' }, querySelectorAll: () => [{ querySelectorAll: () => headers, querySelector: () => body }] };
  vm.runInNewContext(setup + '\nsetupSpecTableSort();', { document, each: (items, fn) => items.forEach(fn) });

  function check(active, order) {
    const column = headers.indexOf(active);
    const expected = original.slice();
    if (order !== 'none') expected.sort((a, b) => (order === 'ascending' ? 1 : -1) * collator.compare(a.cells[column].textContent, b.cells[column].textContent));
    assert.deepEqual(rows.map(row => row.id), expected.map(row => row.id), template + ' row order');
    for (const header of headers) {
      const selected = header === active && order !== 'none';
      assert.equal(header.getAttribute('aria-sort'), selected ? order : 'none');
      assert.equal(header.getAttribute('data-sorted'), selected ? (order === 'ascending' ? 'asc' : 'desc') : undefined);
    }
  }

  check(null, 'none');
  for (const header of headers) {
    header.click(); check(header, 'ascending');
    header.press('Enter'); check(header, 'descending');
    header.press(' '); check(null, 'none');
  }
  headers[0].click();
  headers[1].click(); check(headers[1], 'ascending');
  headers[0].click(); check(headers[0], 'ascending');
}
