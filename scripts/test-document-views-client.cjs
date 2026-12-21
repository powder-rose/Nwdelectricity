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
const link = { hasAttribute() { return false; }, querySelector() { return selected; } };
const relatedArticle = 'd5d9c752-512c-4f90-bd4a-9f4f20006003';
// Deliberately reuse the first document ID in another article to verify that
// the recommendation uses the destination article, not the owner of the source page.
const relatedLink = {
  dataset: { documentViewArticle: relatedArticle, documentViewId: d },
  hasAttribute(name) { return name === 'data-document-view-link'; },
  closest() { return owner; },
  querySelector() { throw new Error('Related links have no visible counter'); }
};
class Element {
  constructor(kind = 'summary') { this.kind = kind; }
  closest(selector) {
    if (selector === 'a[data-library-document], a[data-document-view-link]') return this.kind === 'link' ? link : (this.kind === 'related' ? relatedLink : null);
    if (selector === '.nwd-document__details > summary') return this.kind === 'summary' ? summary : null;
    return null;
  }
}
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
  assert.equal(opt.keepalive, true);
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
  handlers.click({ target: new Element(), button: 0, isTrusted: trusted, defaultPrevented: prevented });
  details.open = openAfter;
}
function opens() { return calls.filter(p=>p.action==='open'); }
function libraryClick({type='click', button=0, trusted=true, prevented=false, kind='link', ...modifiers} = {}) {
  const event={target:new Element(kind),button,isTrusted:trusted,defaultPrevented:prevented,...modifiers,
    preventDefault(){throw new Error('Navigation must not be prevented');}};
  handlers[type](event);
}
// The traffic counter has its own private context; no request reaches the site.
async function testTrafficClient() {
  const script=fs.readFileSync(path.join(__dirname,'../redaktsiya/assets/traffic.js'),'utf8');
  const key='nwd.traffic.v1', local=persistentStorage(), tab=persistentStorage();
  const original=local.setItem;
  const reject=()=>{throw new Error('Storage unavailable');};
  const calls=[], timers=[];
  let clock=10000000;
  async function bootTraffic(options={}) {
    const listeners={}, docListeners={};
    const nav=options.navigator || {};
    const doc={currentScript:{getAttribute:()=>'/articles/example/'}, referrer:'',
      prerendering:!!options.prerendering, addEventListener:(name,fn)=>{docListeners[name]=fn;}};
    const request=(url,opt)=>{
      assert.equal(url,'/redaktsiya/traffic.php');
      assert.equal(opt.credentials,'omit');
      assert.equal(opt.keepalive,true);
      assert.equal(opt.referrerPolicy,'no-referrer');
      assert.equal(opt.mode,'same-origin');
      const body=JSON.parse(opt.body);
      assert.match(body.session,/^[a-f0-9]{32}$/);
      assert.match(body.event,/^[a-f0-9]{32}$/);
      assert.equal(body.page,'/articles/example/');
      assert.equal(body.source,'direct');
      calls.push({body,raw:opt.body});
      return Promise.resolve({status:options.status || 204});
    };
    const win={crypto:crypto.webcrypto, fetch:request, localStorage:options.local || local,
      sessionStorage:options.tab || tab, addEventListener:(name,fn)=>{listeners[name]=fn;}};
    win.top=win.self=win;
    vm.runInNewContext(script,{window:win, document:doc, navigator:nav,
      location:{hostname:'example.test',search:''}, URL, URLSearchParams, fetch:request,
      crypto:crypto.webcrypto, Date:{now:()=>clock}, setTimeout:(fn,delay)=>{assert.equal(delay,900);timers.push(fn);} });
    await Promise.resolve();
    return {listeners,docListeners};
  }
  const last=()=>calls.at(-1).body.session;
  // Shared storage and sliding 30-minute inactivity window.
  await bootTraffic(); const id=last();
  clock+=1000; await bootTraffic(); assert.equal(last(),id);
  assert.notEqual(calls[0].body.event,calls[1].body.event);
  // Readable but unwritable local storage must fall back across full navigations.
  local.setItem=reject;
  clock+=1799000; await bootTraffic(); assert.equal(last(),id);
  clock+=1799000; await bootTraffic(); assert.equal(last(),id);
  assert.equal(JSON.parse(tab.getItem(key)).at,clock);
  local.setItem=original;
  clock+=1000; await bootTraffic(); assert.equal(last(),id);
  assert.equal(JSON.parse(local.getItem(key)).at,clock);
  clock+=1800000; await bootTraffic(); assert.notEqual(last(),id);
  // Corrupt local JSON is repaired rather than permanently disabling it.
  local.setItem(key,'not-json');
  tab.setItem(key,JSON.stringify({id:['a'.repeat(32)],at:clock}));
  await bootTraffic(); assert.equal(JSON.parse(local.getItem(key)).id,last());
  assert.notEqual(last(),'a'.repeat(32));
  local.setItem(key,JSON.stringify({id:'b'.repeat(32),at:String(clock)}));
  await bootTraffic(); assert.notEqual(last(),'b'.repeat(32));
  // With both storages inaccessible, restore in the same document from memory.
  const unavailable={getItem:reject,setItem:reject};
  const restored=await bootTraffic({local:unavailable,tab:unavailable});
  const memoryId=last(); clock+=1000;
  restored.listeners.pageshow({persisted:true}); assert.equal(last(),memoryId);
  let before=calls.length;
  restored.listeners.pageshow({persisted:false}); assert.equal(calls.length,before);
  // Retry one identical event; 204 does not retry and privacy flags prevent collection.
  await bootTraffic({status:503}); assert.equal(timers.length,1);
  const retry=calls.at(-1).raw; timers.shift()(); await Promise.resolve();
  assert.equal(calls.at(-1).raw,retry); assert.equal(timers.length,0);
  before=calls.length;
  await bootTraffic({navigator:{globalPrivacyControl:true}});
  await bootTraffic({navigator:{doNotTrack:'1'}});
  const prerender=await bootTraffic({prerendering:true}); assert.equal(calls.length,before);
  prerender.docListeners.prerenderingchange(); assert.equal(calls.length,before+1);
  console.log('TRAFFIC_CLIENT_OK');
}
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
  // A fresh visitor clicks in the library. Assert that the request has
  // already started before the click handler returns (before navigation).
  window.localStorage=persistentStorage();
  markers=[first]; selected=first;
  const before=opens().length;
  libraryClick({trusted:false});
  libraryClick({prevented:true});
  libraryClick({kind:'filter'});
  libraryClick({altKey:true});
  libraryClick({type:'auxclick',button:2});
  assert.equal(opens().length,before);
  libraryClick();
  assert.equal(opens().length,before+1);
  const libraryViewer=opens()[before].viewer;
  await flush(); assert.equal(first.number.textContent,'5');
  // Landing in the article automatically expands the sample, but doesn't
  // generate another event. A subsequent manual reopening uses the same ID.
  details.open=true; boot(); await flush();
  assert.equal(opens().length,before+1);
  click(false); await flush(); click(true); await flush();
  assert.equal(opens().length,before+2);
  assert.equal(opens()[before+1].viewer,libraryViewer);
  assert.equal(first.number.textContent,'5');
  // Returning to the library, ctrl/cmd + click and middle click obey
  // the same cooldown. At precisely 30 min one additional view is counted.
  libraryClick({ctrlKey:true}); await flush();
  assert.equal(first.number.textContent,'5');
  now+=1799; libraryClick({type:'auxclick',button:1}); await flush();
  assert.equal(first.number.textContent,'5');
  now++; libraryClick({type:'auxclick',button:1}); await flush();
  assert.equal(first.number.textContent,'6');
  // Dynamically replaced search results have the same delegated handler.
  markers=[added];selected=added;
  observer([{addedNodes:[{nodeType:1,matches:()=>true}]}]); await flush();
  libraryClick({metaKey:true}); await flush();
  assert.equal(added.number.textContent,'9');
  assert.equal(opens().at(-1).viewer,libraryViewer);
  // A subsequent article reopening of that second sample is also deduped.
  details.open=false; click(true); await flush();
  assert.equal(added.number.textContent,'9');
  const last=opens().length;
  window.navigator.globalPrivacyControl=true; libraryClick();
  window.navigator.globalPrivacyControl=false;
  window.navigator.doNotTrack='1'; libraryClick();
  window.navigator.doNotTrack='0';
  window.localStorage={getItem(){throw new Error('Storage disabled');}};
  libraryClick(); await flush(); assert.equal(opens().length,last);
  // Recommendations send the same keepalive request without interrupting navigation.
  window.localStorage=persistentStorage();
  const relatedClick = (options = {}) => libraryClick({kind:'related',...options});
  const relatedKey=relatedArticle+':'+d;
  server[relatedKey]=10; markers=[first]; selected=first; details.open=false;
  const sourceCount=server[a+':'+d], relatedBefore=opens().length;
  relatedClick({trusted:false}); relatedClick({prevented:true}); relatedClick({altKey:true});
  relatedClick({type:'auxclick',button:2}); libraryClick({kind:'filter'});
  relatedLink.dataset.documentViewArticle=''; relatedClick();
  relatedLink.dataset.documentViewArticle=relatedArticle;
  relatedLink.dataset.documentViewId='invalid'; relatedClick();
  relatedLink.dataset.documentViewId=d;
  assert.equal(opens().length,relatedBefore);
  relatedClick(); assert.equal(opens().length,relatedBefore+1);
  const target=opens()[relatedBefore];
  assert.equal(target.article,relatedArticle); assert.equal(target.document,d);
  await flush(); assert.equal(server[relatedKey],11); assert.equal(server[a+':'+d],sourceCount);
  // The destination is opened via an anchor, with no second event. Its counter is read normally.
  const destination=marker(d,relatedArticle); markers=[destination]; selected=destination;
  details.open=true; boot(); await flush();
  assert.equal(opens().length,relatedBefore+1); assert.equal(destination.number.textContent,'11');
  click(false); await flush(); click(true); await flush();
  assert.equal(opens().at(-1).viewer,target.viewer); assert.equal(destination.number.textContent,'11');
  // Both modified clicks and middle clicks use the very same cooldown.
  relatedClick({ctrlKey:true}); await flush(); relatedClick({metaKey:true}); await flush();
  assert.equal(server[relatedKey],11);
  now+=1799; relatedClick({type:'auxclick',button:1}); await flush(); assert.equal(server[relatedKey],11);
  now++; relatedClick({type:'auxclick',button:1}); await flush();
  assert.equal(server[relatedKey],12); assert.equal(destination.number.textContent,'12');
  assert.equal(server[a+':'+d],sourceCount);
  const relatedLast=opens().length;
  window.navigator.globalPrivacyControl=true; relatedClick(); window.navigator.globalPrivacyControl=false;
  window.navigator.doNotTrack='1'; relatedClick(); window.navigator.doNotTrack='0';
  window.localStorage={getItem(){throw new Error('Storage disabled');}};
  relatedClick(); await flush(); assert.equal(opens().length,relatedLast);
  await testTrafficClient();
  console.log('DOCUMENT_RELATED_CLICKS_OK');
  console.log('DOCUMENT_VIEWS_CLIENT_OK=17');
  console.log('DOCUMENT_LIBRARY_CLICKS_OK');
})().catch(err=>{console.error(err);process.exitCode=1;});
