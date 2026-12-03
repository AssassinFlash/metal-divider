const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync(process.argv[2], 'utf8');
const english = "Hi — I'm Metal Divider's AI assistant. Ask about our patterns.";

function element(attributes = {}) {
  return {
    getAttribute: key => attributes[key] || null,
    setAttribute: (key, value) => { attributes[key] = value; },
    querySelector: () => element(),
    appendChild() {},
    addEventListener() {}
  };
}

function message(kind, text) {
  const row = element();
  const body = Object.assign(element(), { textContent: text, childElementCount: 0 });
  row.classList = { contains: name => kind.split(' ').includes(name) };
  row.querySelector = selector => selector === '.msg-body' ? body : null;
  row.querySelectorAll = selector => selector === '.msg-body' ? [body] : [];
  return row;
}

const typingCopy = {
  en: 'Typing', zh: '正在输入…', es: 'Escribiendo…', 'pt-br': 'Digitando…',
  de: 'Schreibt…', fr: 'En train d’écrire…', ar: 'جارٍ الكتابة…', id: 'Sedang mengetik…', vi: 'Đang nhập…'
};

for (const [lang, typingLabel] of Object.entries(typingCopy)) {
  const welcome = message('message-admin', english);
  const rows = [message('response', 'Agave?'), welcome];
  let card, refresh;
  const block = {
    querySelectorAll: selector => selector.includes('message-admin')
      ? rows.filter(row => row.classList.contains('message-admin')) : rows,
    parentNode: { insertBefore(node) { card = node; } }
  };
  const head = element({ 'data-chat-id': '1', 'data-chat-hash': 'receipt-test', 'data-mdv-lang': lang, 'data-mdv-typing-labels': JSON.stringify(typingCopy) });
  const document = {
    documentElement: element(),
    readyState: 'complete',
    querySelector: selector => selector === '.mdv-chat-head' ? head : null,
    querySelectorAll: () => [],
    getElementById: id => id === 'messagesBlock' ? block : null,
    createElement: () => element(),
    addEventListener() {}
  };
  class MutationObserver {
    constructor(callback) { refresh = callback; }
    observe() {}
  }
  const window = {
    location: new URL('https://metal-divider.com/chat/'),
    MutationObserver,
    addEventListener() {}
  };
  vm.runInNewContext(source, { window, document, URL, URLSearchParams, MutationObserver });
  const text = welcome.querySelector('.msg-body').textContent;
  assert.equal(welcome.getAttribute('data-mdv-greeting'), '1', lang);
  if (lang === 'en') assert.equal(text, english);
  else assert.notEqual(text, english, lang);
  if (lang === 'vi') assert.match(text, /^Xin chào — Tôi là trợ lý AI của Metal Divider/);
  assert.equal(card.hidden, true, lang);
  const visitor = message('response', 'Typing');
  const status = message('message-admin ignore-auto-scroll', 'Typing');
  rows.push(visitor, status);
  refresh();
  assert.equal(status.querySelector('.msg-body').textContent, typingLabel, lang);
  assert.equal(visitor.querySelector('.msg-body').textContent, 'Typing', lang);
  assert.equal(card.hidden, true, 'A typing status is not an answer in ' + lang);
  const answer = message('message-admin', 'Agave: 17%');
  rows.push(answer);
  refresh();
  assert.equal(card.hidden, false, lang);
  assert.equal(answer.querySelector('.msg-body').textContent, 'Agave: 17%');
}
