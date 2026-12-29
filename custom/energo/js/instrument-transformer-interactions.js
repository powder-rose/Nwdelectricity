(() => {
  const root = document.querySelector('.instrument-transformer-content');
  if (!root) return;
  const panel = root.querySelector('.diagram-card');
  if (!panel) return;
  const pages = Array.from(panel.querySelectorAll('.diagram-page'));
  const tabs = Array.from(panel.querySelectorAll('[data-tab]'));
  function choosePart(page, number) {
    page.querySelectorAll('[data-part]').forEach(el => el.setAttribute('aria-pressed',String(el.dataset.part===number)));
    page.querySelectorAll('[data-schem-part]').forEach(el => el.classList.toggle('is-active',el.dataset.schemPart===number));
    page.querySelectorAll('[data-marker]').forEach(el => el.classList.toggle('is-active',el.dataset.marker===number));
  }
  function chooseTab(kind) {
    tabs.forEach(el=>{el.setAttribute('aria-selected',String(el.dataset.tab===kind));el.tabIndex=el.dataset.tab===kind?0:-1;});
    pages.forEach(el=>{el.hidden=el.id!=='drawing-'+kind;});
  }
  pages.forEach(page=>{
    choosePart(page,'1');
    page.querySelectorAll('[data-part]').forEach(el=>el.addEventListener('click',()=>choosePart(page,el.dataset.part)));
    page.querySelectorAll('[data-marker]').forEach(el=>{
      el.addEventListener('click',()=>choosePart(page,el.dataset.marker));
      el.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();choosePart(page,el.dataset.marker);}});
    });
  });
  tabs.forEach((tab,i)=>{
    tab.addEventListener('click',()=>chooseTab(tab.dataset.tab));
    tab.addEventListener('keydown',e=>{if(e.key==='ArrowRight'||e.key==='ArrowLeft'){e.preventDefault();const other=tabs[1-i];chooseTab(other.dataset.tab);other.focus();}});
  });
  chooseTab('ct');
  const dialog=root.querySelector('.diagram-modal');
  const zoom=panel.querySelector('.zoom');
  if (dialog && typeof dialog.showModal==='function') {
  zoom.addEventListener('click',()=>{
    const active=pages.find(el=>!el.hidden);
    const clonePage=active.cloneNode(true);
    clonePage.removeAttribute('id');clonePage.removeAttribute('role');clonePage.removeAttribute('aria-labelledby');
    const clone=clonePage.querySelector('svg');
    // Keep SVG gradient/pattern identifiers unique in the document.
    clone.querySelectorAll('[id]').forEach(el=>{
      const old=el.id,updated='zoom-'+old;
      clone.querySelectorAll('*').forEach(node=>Array.from(node.attributes).forEach(attr=>{if(attr.value.includes('url(#'+old+')')) node.setAttribute(attr.name,attr.value.split('url(#'+old+')').join('url(#'+updated+')'));}));
      el.id=updated;
    });
    clonePage.querySelectorAll('[data-part]').forEach(el=>el.addEventListener('click',()=>choosePart(clonePage,el.dataset.part)));
    clonePage.querySelectorAll('[data-marker]').forEach(el=>{el.addEventListener('click',()=>choosePart(clonePage,el.dataset.marker));el.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();choosePart(clonePage,el.dataset.marker);}});});
    const host=dialog.querySelector('.modal-drawing'); host.textContent=''; host.appendChild(clonePage);
    dialog.showModal(); dialog.querySelector('.modal-close').focus();
  });
  dialog.querySelector('.modal-close').addEventListener('click',()=>dialog.close());
  dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close();});
  dialog.addEventListener('close',()=>{dialog.querySelector('.modal-drawing').textContent='';zoom.focus();});
  } else { zoom.hidden=true; }
  const formBlock=root.querySelector('.form-block');
  const form=root.querySelector('[data-fn-form]');
  const header=document.querySelector('.page-header');
  function fitSticky(){
    const top=(header?header.getBoundingClientRect().height:0)+20;
    root.style.setProperty('--it-anchor-top',top+'px');
    [[panel,'--it-diagram-top'],[formBlock,'--it-form-top']].forEach(([el,key])=>{
      if(!el)return;
      const enabled=window.innerWidth>900;
      el.classList.toggle('can-stick',enabled);
      el.style.setProperty(key,Math.min(top,window.innerHeight-el.offsetHeight-16)+'px');
    });
  }
  if(typeof ResizeObserver==='function'){const ro=new ResizeObserver(fitSticky);[panel,formBlock,header].filter(Boolean).forEach(el=>ro.observe(el));}
  window.addEventListener('resize',fitSticky);window.addEventListener('load',fitSticky);fitSticky();
  function interest(name,yandex,relatedId){
    if(navigator.globalPrivacyControl || navigator.doNotTrack==='1')return;
    if(yandex && typeof window.ym==='function'){
      const params={service_id:'035',service_name:"Испытания измерительных трансформаторов тока и напряжения",service_category:'Электролаборатория',service_type:'electrical_testing',url:location.origin+location.pathname};
      if(relatedId){params.source_service_id='035';params.target_service_id=relatedId;}
      window.ym(114341229,'reachGoal',name,params);
    }
    document.dispatchEvent(new CustomEvent('nwd:instrument-transformer-interest',{detail:relatedId?{name:name,target_service_id:relatedId}:name}));
  }
  document.addEventListener('click',event=>{
    if(!event.isTrusted || !event.target || !event.target.closest)return;
    const target=event.target;
    if(target.closest('.instrument-transformer-content [data-fn-price]'))interest('click_calculate',false);
    else if(target.closest('.instrument-transformer-content a[href="#sostav-ispytaniy"]'))interest('click_service_details',false);
    else if(target.closest('[data-it-related]'))interest('click_related_service',true,target.closest('[data-it-related]').getAttribute('data-it-related'));
    else if(target.closest('a[href^="tel:"]'))interest('click_phone',false);
    else if(target.closest('a[href^="mailto:"]'))interest('click_email',true);
    else {const summary=target.closest('.instrument-transformer-content .faq-list summary');if(summary&&!summary.parentElement.open)interest('faq_open',true);}
  },true);
  let started=false;
  if(form)form.addEventListener('input',event=>{if(!started&&event.isTrusted){started=true;interest('form_start',true);}});
})();
