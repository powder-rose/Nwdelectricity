(() => {
  'use strict';
  const key = 'nwd-library-return-v1';
  const catalog = '/biblioteka/';
  const getReturn = () => {
    try {
      const data = JSON.parse(sessionStorage.getItem(key) || 'null');
      if (!data || Date.now() - data.at > 3600000 || !/^\/biblioteka\/(?:\?[^#]*)?$/.test(data.url)) return null;
      return data;
    } catch (_) { return null; }
  };
  const storeReturn = (data) => { try { sessionStorage.setItem(key, JSON.stringify(data)); } catch (_) {} };
  const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const catalogPage = document.querySelector('.nwd-library-page');
  if (catalogPage) {
    const form = document.querySelector('.nwd-library-search');
    const input = document.getElementById('nwd-library-q');
    const results = document.getElementById('nwd-library-results');
    if (!form || !input || !results) return;
    let timer, pending, sequence = 0;
    const setFilters = () => {
      const filters = results.querySelector('.nwd-library-filters');
      if(filters && window.matchMedia('(max-width:800px)').matches) filters.open = false;
    };
    setFilters();
    const search = async () => {
      const id = ++sequence;
      if (pending) pending.abort();
      pending = new AbortController();
      const params = new URLSearchParams(new FormData(form));
      for (const [k,v] of params) if (!v.trim()) params.delete(k);
      const query = params.toString();
      const url = catalog + (query ? '?' + query : '');
      results.setAttribute('aria-busy','true');
      try {
        const response = await fetch(url, {signal:pending.signal, credentials:'same-origin'});
        if (!response.ok) throw new Error('Search failed');
        const html = new DOMParser().parseFromString(await response.text(),'text/html');
        const updated = html.getElementById('nwd-library-results');
        if (!updated) throw new Error('Search result missing');
        if (id !== sequence) return;
        results.replaceChildren(...updated.childNodes);
        const hint = form.querySelector('.nwd-library-search__hint');
        const newHint = html.querySelector('.nwd-library-search__hint');
        if(hint && newHint) hint.replaceChildren(...newHint.childNodes);
        const suggestions=form.querySelector('.nwd-library-suggestions');
        const newSuggestions=html.querySelector('.nwd-library-suggestions');
        if(suggestions && newSuggestions) suggestions.replaceChildren(...newSuggestions.childNodes);
        form.classList.remove('nwd-library-search--retry');
        setFilters();
        history.replaceState(null,'',url);
      } catch (error) {
        // A normal form submission remains available after a connection error.
        if (error.name !== 'AbortError' && id === sequence) form.classList.add('nwd-library-search--retry');
      } finally { if (id === sequence) results.removeAttribute('aria-busy'); }
    };
    if ('fetch' in window && 'AbortController' in window && 'replaceChildren' in Element.prototype) {
      input.addEventListener('input', () => {
        clearTimeout(timer);
        // Immediately invalidate any previous request, including during the debounce.
        sequence++;
        if (pending) pending.abort();
        timer = setTimeout(search,260);
      });
    }
    results.addEventListener('change', event => {
      if (event.target.id === 'nwd-library-sort') event.target.form.submit();
    });
    // Keep the submit fallback when JavaScript is unavailable.
    results.classList.add('nwd-library-sort-ready');
    document.addEventListener('click', event => {
      const link = event.target.closest('a[data-library-document]');
      if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      const target = new URL(link.href,location.href);
      storeReturn({url:location.pathname+location.search, y:window.scrollY, target:target.pathname+target.hash, at:Date.now(), returning:false});
    });
    const restore = () => {
      const data = getReturn();
      if (data && data.returning && data.url === location.pathname+location.search) {
        storeReturn({...data,returning:false});
        requestAnimationFrame(() => window.scrollTo(0,Math.max(0,Number(data.y)||0)));
      }
    };
    window.addEventListener('pageshow',restore);
    restore();
    return;
  }
  let highlighted, timeout;
  function openDocument() {
    const hash = location.hash.slice(1);
    if (!/^(?:doc-[a-f0-9]{32}|nwd-document-\d+)$/.test(hash)) return;
    const anchor = document.getElementById(hash);
    const card = anchor && anchor.closest('.nwd-document');
    const details = card && card.querySelector('.nwd-document__details');
    if (!details) {
      if (/^doc-[a-f0-9]{32}$/.test(hash)) {
        const head = document.querySelector('.nwd-blog-article__head');
        if (head && !head.querySelector('.nwd-library-missing')) {
          const note = document.createElement('p');
          note.className='nwd-library-missing';
          note.textContent='Этот образец больше недоступен. ';
          const a=document.createElement('a');a.href=catalog;a.textContent='Перейти в библиотеку';
          note.append(a);head.append(note);note.scrollIntoView({block:'start'});
        }
      }
      return;
    }
    details.open = true;
    if (highlighted) highlighted.classList.remove('nwd-library-highlight');
    clearTimeout(timeout);
    highlighted = card;
    card.classList.add('nwd-library-highlight');
    const data = getReturn();
    if (data && data.target === location.pathname+location.hash && !(card.previousElementSibling && card.previousElementSibling.classList.contains('nwd-library-return'))) {
      const back = document.createElement('a');
      back.className = 'nwd-library-return';
      back.href = data.url;
      back.textContent = '← Вернуться к результатам поиска';
      back.addEventListener('click', () => storeReturn({...data,returning:true}));
      card.before(back);
    }
    requestAnimationFrame(() => {
      // Respect the sticky site header and leave room for the return link.
      const back = card.previousElementSibling;
      const target = back && back.classList.contains('nwd-library-return') ? back : card;
      target.scrollIntoView({block:'start',behavior:reduced()?'auto':'smooth'});
      // A late-loading cover can shift an anchored card. Correct only before user interaction.
      if(document.readyState!=='complete'){
        let cancelled=false;
        const cancel=()=>{cancelled=true;};
        window.addEventListener('wheel',cancel,{once:true,passive:true});
        window.addEventListener('touchstart',cancel,{once:true,passive:true});
        window.addEventListener('keydown',cancel,{once:true});
        window.addEventListener('load',()=>{
          window.removeEventListener('wheel',cancel);
          window.removeEventListener('touchstart',cancel);
          window.removeEventListener('keydown',cancel);
          if(!cancelled && location.hash.slice(1)===hash) target.scrollIntoView({block:'start',behavior:'auto'});
        },{once:true});
      }
    });
    timeout = setTimeout(() => card.classList.remove('nwd-library-highlight'),6500);
  }
  window.addEventListener('hashchange',openDocument);
  window.addEventListener('pageshow', event => { if (event.persisted) openDocument(); });
  if (location.hash) openDocument();
})();
