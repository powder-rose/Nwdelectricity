const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const crypto = require('node:crypto');
const path = require('node:path');
const a = 'd5d9c752-512c-4f90-bd4a-9f4f20006002', d = 'a'.repeat(32), second = 'b'.repeat(32);
const owner = { dataset: { documentViewOwner: a } };
function marker(id, article = '') {
  const number = { textContent: '' };
  return { dataset: { documentViewArticle: article, documentViewId: id }, hidden: true, number,
    closest() { return owner; }, querySelector() { return number; }, setAttribute() {} };
}
const first = marker(d);
let markers = [first], details = { open: false }, observer, selected = first;
const summary = { parentElement: details, querySelector() { return selected; } };
class Element { closest() { return summary; } }
const calls = [], handlers = {}, server = { [a + ':' + d]: 0, [a + ':' + second]: 7 };
const windows = new Map();
let now = 100000;
const flush = () => new Promise(resolve => setTimeout(resolve, 20));
const document = { querySelectorAll() { return markers; }, getElementById() { return {}; },
  addEventListener(name, fn) { handlers[name] = fn; } };
function persistentStorage() {
  const values = new Map();
  return { getItem(key) { return values.get(key) || null; }, setItem(key, value) { values.set(key, value); } };
}
const window = { crypto: crypto.webcrypto, localStorage: persistentStorage(),
  navigator: { locks: { request(name, callback) { return Promise.resolve(callback()); } } },
  addEventListener(name, fn) { handlers[name] = fn; } };
async function fetch(url, opt) {
  const item = JSON.parse(opt.body); calls.push(item);
  assert.equal(url, '/redaktsiya/document-views.php');
  if (item.action === 'counts') {
    assert.equal(item.viewer, undefined);
    return { ok: true, json: async () => ({counts: Object.fromEntries(item.documents.map(p => [p.article + ':' + p.document, server[p.article + ':' + p.document] || 0]))}) };
  }
  assert.match(item.viewer, /^[a-f0-9]{32}$/);
  const id = item.article + ':' + item.document;
  const windowKey = id + ':' + item.viewer;
  // Simulated API cooldown; the real InnoDB implementation is separately
  // exercised by scripts/test-document-views.php --database.
  if (!windows.has(windowKey) || now - windows.get(windowKey) >= 1800) {
    windows.set(windowKey, now);
    server[id] = (server[id] || 0) + 1;
  }
  return { ok: true, json: async () => ({ count: server[id] || 0 }) };
}
class MutationObserver { constructor(callback) { observer = callback; } observe() {} }
const source=fs.readFileSync(path.join(__dirname,'../redaktsiya/assets/document-views.js'),'utf8');
function boot() {
  vm.runInNewContext(source,{ window, document, fetch, setTimeout, MutationObserver, Element, Intl, Uint8Array, Map, Number });
}
boot();
function click(openAfter, trusted = true, prevented = false) {
  handlers.click({ target: new Element(), isTrusted: trusted, defaultPrevented: prevented });
  details.open = openAfter;
}
function opens() { return calls.filter(p=>p.action==='open'); }
(async () => {
  await flush(); assert.equal(first.number.textContent,'0'); assert.equal(first.hidden,false);
  details.open=true; await flush(); assert.equal(opens().length,0); // direct automatic open
  click(false); await flush(); assert.equal(opens().length,0);
  click(true,false); await flush(); assert.equal(opens().length,0);
  details.open=false; click(true,true,true); await flush(); assert.equal(opens().length,0);
  details.open=false; click(true); await flush(); assert.equal(first.number.textContent,'1');
  click(false); await flush(); assert.equal(first.number.textContent,'1');
  click(true); await flush(); assert.equal(first.number.textContent,'1');
  assert.equal(opens().length,2); assert.notEqual(opens()[0].event,opens()[1].event);
  const initialViewer=opens()[0].viewer;
  assert.equal(opens()[1].viewer,initialViewer);
  // A new page/tab context with persistent same-origin storage.
  now+=1799; details.open=false; boot(); await flush();
  click(true); await flush(); assert.equal(first.number.textContent,'1');
  assert.equal(opens()[2].viewer,initialViewer);
  now++; click(false); await flush(); click(true); await flush();
  assert.equal(first.number.textContent,'2'); assert.equal(opens()[3].viewer,initialViewer);
  const added=marker(second,a);markers=[added];selected=added;
  observer([{addedNodes:[{nodeType:1,matches:()=>true}]}]); await flush();
  assert.equal(added.number.textContent,'7'); assert.equal(added.hidden,false);
  details.open=false; click(true); await flush(); assert.equal(added.number.textContent,'8');
  assert.equal(opens()[4].viewer,initialViewer); // separate document can count immediately
  // New browser/profile can count the first document while the initial one is still cooling down.
  window.localStorage=persistentStorage();markers=[first];selected=first;details.open=false;
  boot(); await flush(); click(true); await flush();
  assert.equal(first.number.textContent,'3'); assert.notEqual(opens()[5].viewer,initialViewer);
  // Storage disabled: no disposable per-page identity and no artificial counts.
  window.localStorage={getItem(){throw new Error('Storage disabled');}};
  click(false); await flush(); click(true); await flush(); assert.equal(opens().length,6);
  window.localStorage=persistentStorage();window.navigator.doNotTrack='1';
  click(false); await flush(); click(true); await flush(); assert.equal(opens().length,6);
  window.navigator.doNotTrack='0';
  server[a+':'+d]=4;
  handlers.pageshow({persisted:true}); await flush(); assert.equal(first.number.textContent,'4');
  console.log('DOCUMENT_VIEWS_CLIENT_OK=17');
})().catch(err=>{console.error(err);process.exitCode=1;});
