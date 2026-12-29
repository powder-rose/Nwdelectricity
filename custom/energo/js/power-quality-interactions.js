(() => {
  const root=document.querySelector('.power-quality-content');
  if(!root)return;
  const panel = root.querySelector('.chart-panel');
  const dialog = root.querySelector('.chart-modal');
  if (!panel) return;
  const phases = [...panel.querySelectorAll('[data-phase]')];
  const events = [...panel.querySelectorAll('[data-event]')];
  function updateEvent(id) {
    events.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.event === id)));
    panel.querySelectorAll('[data-chart-event]').forEach(z => z.classList.toggle('active',z.dataset.chartEvent===id));
    panel.querySelectorAll('[data-event-description]').forEach(p => p.hidden = p.dataset.eventDescription !== id);
  }
  updateEvent('dip');
  events.forEach(b => b.addEventListener('click',() => updateEvent(b.dataset.event)));
  phases.forEach(b => b.addEventListener('click',() => {
    const active = b.getAttribute('aria-pressed') === 'true';
    if (active && phases.filter(x=>x.getAttribute('aria-pressed')==='true').length===1) return;
    b.setAttribute('aria-pressed',String(!active));
    panel.querySelector('[data-phase-line="'+b.dataset.phase+'"]').style.display = active ? 'none' : '';
  }));
  const zoom=panel.querySelector('.zoom');
  if(dialog && typeof dialog.showModal==='function'){
  zoom.addEventListener('click',() => {
    dialog.querySelector('.modal-graph').replaceChildren(panel.querySelector('svg.monitor-chart').cloneNode(true));
    dialog.showModal();
  });
  dialog.querySelector('.modal-close').addEventListener('click',() => dialog.close());
  dialog.addEventListener('click',e => { if(e.target === dialog) dialog.close(); });
  dialog.addEventListener('close',()=>{dialog.querySelector('.modal-graph').textContent='';zoom.focus();});
  } else {zoom.hidden=true;}
  const formBlock=root.querySelector('.form-block');
  const form=root.querySelector('[data-fn-form]');
  const header=document.querySelector('.page-header');
  function fitSticky(){
    const top=(header?header.getBoundingClientRect().height:0)+20;
    root.style.setProperty('--pq-anchor-top',top+'px');
    [[panel,'--pq-chart-top'],[root.querySelector('.report-visual'),'--pq-report-top'],[formBlock,'--pq-form-top']].forEach(([el,key])=>{
      if(!el)return;
      const enabled=window.innerWidth>900;
      el.classList.toggle('can-stick',enabled);
      el.style.setProperty(key,Math.min(top,window.innerHeight-el.offsetHeight-16)+'px');
    });
  }
  if(typeof ResizeObserver==='function'){const ro=new ResizeObserver(fitSticky);[panel,root.querySelector('.report-visual'),formBlock,header].filter(Boolean).forEach(el=>ro.observe(el));}
  window.addEventListener('resize',fitSticky);window.addEventListener('load',fitSticky);fitSticky();
  function interest(name,yandex,relatedId){
    if(navigator.globalPrivacyControl || navigator.doNotTrack==='1')return;
    if(yandex && typeof window.ym==='function'){
      const params={service_id:'040',service_name:"Измерение показателей качества электроэнергии (ПКЭ)",service_category:'Электролаборатория',service_type:'power_quality',url:location.origin+location.pathname};
      if(relatedId){params.source_service_id='040';params.target_service_id=relatedId;}
      window.ym(114341229,'reachGoal',name,params);
    }
    document.dispatchEvent(new CustomEvent('nwd:power-quality-interest',{detail:relatedId?{name:name,target_service_id:relatedId}:name}));
  }
  document.addEventListener('click',event=>{
    if(!event.isTrusted || !event.target || !event.target.closest)return;
    const target=event.target;
    if(target.closest('[data-fn-price]'))interest('click_calculate',false);
    else if(target.closest('.power-quality-content a[href="#pokazateli-kachestva"]'))interest('click_test_scope',false);
    else if(target.closest('[data-pq-related]'))interest('click_related_service',true,target.closest('[data-pq-related]').getAttribute('data-pq-related'));
    else if(target.closest('a[href^="tel:"]'))interest('click_phone',false);
    else if(target.closest('a[href^="mailto:"]'))interest('click_email',true);
    else {const summary=target.closest('.power-quality-content .faq-list summary');if(summary&&!summary.parentElement.open)interest('faq_open',true);}
  },true);
  if (typeof IntersectionObserver==='function' && formBlock) {
    const request=document.querySelector('.page-power-quality .nwd-service-callback');
    if (request) new IntersectionObserver(([entry])=>request.classList.toggle('is-form-visible',entry.isIntersecting),{threshold:0.1}).observe(root.querySelector('#commercial'));
  }
  let started=false;
  if(form)form.addEventListener('input',event=>{if(!started&&event.isTrusted){started=true;interest('form_start',true);}});
})();
