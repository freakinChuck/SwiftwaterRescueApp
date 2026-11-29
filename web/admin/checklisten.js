/* ---------- Checklisten und Mängel (Issue #248) ---------- */
// Verwaltung → Einsatz → «Checklisten» (Vorlagen, Routen checks/cfg, check/save, check/move, check/remove) und «Mängel» (je Fahrzeug offene Mängel,
// nicht einsatzbereit, Stand der periodischen Kontrollen; checks/defects, defect/save, defect/fix, vehicle/ready). Recht checks. Ausfüllen: checks.js
let chkCfg=null;
async function loadChk(){const el=$('#sChk');let c;try{c=chkCfg=await api('checks/cfg')}catch(e){return secErr(el,'Checklisten',e)}
  const nm=(l,ids)=>(ids||[]).map(i=>(l.find(x=>x.id===i)||{}).name).filter(Boolean).join(', ');
  const who=l=>l.tgt==='all'?'Alle Einsatzkräfte':l.tgt==='role'?'Spezialrollen: '+nm(c.roles,l.roles):'Fahrzeugarten: '+nm(c.vkinds,l.vkinds);
  const card=(l,i,n)=>ent({t:l.name,off:!l.active,ch:chip(c.phases[l.phase][0])+chip(l.items.length+(l.items.length===1?' Punkt':' Punkte')),d:l.descr,
    rows:[['Gilt für',`<span>${esc(who(l))}</span>`],['Einsatztypen',l.phase==='period'?'':`<span>${esc(l.kinds?nm(c.kinds,l.kinds):'alle')}</span>`],
      ['Intervall',l.phase==='period'?`<span>alle ${l.every_d} Tage${l.grps?' · zuständig: '+esc(nm(c.groups,l.grps)):' · zuständig: alle mit dem Recht «Checklisten und Mängel verwalten»'}</span>`:''],
      ['Ausgefüllt',l.runs?`<span>${l.runs}-mal</span>`:'']],ed:['cke',l.id],mv:['ckm',l.id,i,n],del:['ckx',l.id,l.runs?'Deaktivieren':'Entfernen']});
  const act=c.lists.filter(l=>l.active),off=c.lists.filter(l=>!l.active);
  el.innerHTML=`<h2>Checklisten</h2><div class="mut">Vorlagen für Material und Fahrzeuge: im Einsatz beim Annehmen, vor der Abfahrt oder nach dem Einsatzende, ohne Einsatz als periodische Kontrolle je Fahrzeug. Die Einsatzkräfte sehen im Register «Einsatz» die Listen ihrer Spezialrolle und ihres Fahrzeugs; Mängel erscheinen unter «Mängel».</div>
    ${c.feat?'':'<div class="mut"><b>Die Funktion «Checklisten» ist bei keinem Einsatztyp eingeschaltet</b> (Verwaltung → Funktionen).</div>'}
    ${newBar('ckA','Neue Checkliste')}
    ${Object.keys(c.phases).map(p=>{const l=act.filter(x=>x.phase===p);return grpH(esc(c.phases[p][0]),l.length)+(l.length?l.map(x=>card(x,act.indexOf(x),act.length)).join(''):empty(esc(c.phases[p][1])))}).join('')}
    ${offGrp(off.map(x=>card(x,0,1)))}`;
  $('#ckA').onclick=()=>chkEdit({phase:'accept',tgt:'all',items:[{t:'',k:'chk'}],active:1});
  el.onclick=async e=>{const b=e.target.closest('button');if(!b)return;const x=b.dataset;
    try{if(x.ckm)await api('check/move',{id:+x.ckm,dir:+x.d}).then(loadChk);else if(x.cke)chkEdit(c.lists.find(l=>l.id===+x.cke));
      else if(x.ckx){const l=c.lists.find(y=>y.id===+x.ckx);if(await ask(l.runs?`Checkliste «${l.name}» deaktivieren?\n\nSie wurde schon ausgefüllt; Log, After Action Review und Mängel behalten sie.`:`Checkliste «${l.name}» entfernen?`))
        await api('check/remove',{id:l.id}).then(r=>{toast(r.off?'Deaktiviert':'Entfernt','ok');loadChk()})}}catch(er){fail(er)}}}
function chkEdit(l){const c=chkCfg,its=(l.items||[]).map(x=>({...x}));
  const opts=(o,v)=>Object.entries(o).map(([k,t])=>`<option value="${k}" ${k===v?'selected':''}>${esc(Array.isArray(t)?t[0]:t)}</option>`).join('');
  const boxes=(k,list,sel)=>list.length?`<div class="chkbx">${list.map(x=>`<label class="chk"><input type="checkbox" data-${k}="${x.id}" ${(sel||[]).includes(x.id)?'checked':''}> ${x.sym?x.sym+' ':''}${esc(x.name)}</label>`).join('')}</div>`:'<div class="mut">Noch keine angelegt.</div>';
  // Rollen nach Kategorie (roles.sec, Issue #164) gruppiert; sichtbar nur die Kategorien der gewählten Einsatztypen (keiner gewählt = alle)
  const cats=Object.keys(c.cats||{0:0}).map(Number),rg=cats.map(k=>{const r=c.roles.filter(x=>(x.sec||0)===k);return r.length?`<div data-ckc="${k}">${cats.length>1?`<div class="ckcat">${esc((c.cats[k]||[])[1]||'')}</div>`:''}${boxes('ckr',r,l.roles)}</div>`:''}).join('');
  const d=dlg(l.id?'Checkliste bearbeiten':'Neue Checkliste',`<div class="ckg2"><label class="mut">Name<input id="ckN" maxlength="120" value="${esc(l.name||'')}" placeholder="z. B. Persönliche Ausrüstung"></label>
    <div><label class="mut">Zeitpunkt<select id="ckP">${opts(c.phases,l.phase)}</select></label><div class="mut" id="ckPh"></div></div></div>
    <label class="mut">Beschreibung (optional)<textarea id="ckD" rows="2" maxlength="1000">${esc(l.descr||'')}</textarea></label>
    <div data-ckb="inc"><div class="mut">Einsatztypen (keine gewählt = alle)</div>${boxes('ckk',c.kinds.map(k=>({...k,name:k.name+(k.on?'':' (Funktion aus)')})),l.kinds)}</div>
    <div class="ckg2"><label class="mut">Gilt für<select id="ckT">${opts(c.tgts,l.tgt)}</select></label></div>
    <div data-ckb="role"><div class="mut">Spezialrollen</div>${c.roles.length?rg:'<div class="mut">Noch keine angelegt.</div>'}<div class="mut" id="ckRn" hidden>Für die gewählten Einsatztypen gibt es keine Spezialrollen.</div></div>
    <div data-ckb="veh"><div class="mut">Fahrzeugarten</div>${boxes('ckv',c.vkinds,l.vkinds)}</div>
    <div data-ckb="per"><label class="mut">Intervall in Tagen<input id="ckE" type="number" min="1" max="730" value="${l.every_d||30}"></label>
      <div class="mut">Zuständige Einsatzgruppen (keine gewählt = alle mit dem Recht «Checklisten und Mängel verwalten»)</div>${boxes('ckg',c.groups,l.grps)}</div>
    <h3 style="margin:.6rem 0 0">Punkte</h3><div id="ckI"></div><div class="row"><button id="ckIA">+ Punkt</button></div>
    ${l.id?`<label class="chk"><input type="checkbox" id="ckO" ${l.active?'':'checked'}> Deaktiviert (erscheint nicht mehr)</label>`:''}`,
    async d=>{rd();const ids=k=>[...d.querySelectorAll(`[data-${k}]`)].filter(x=>x.checked&&!x.closest('[hidden]')).map(x=>+x.dataset[k]);
      await api('check/save',{id:l.id||0,name:$('#ckN',d).value.trim(),descr:$('#ckD',d).value.trim(),phase:$('#ckP',d).value,tgt:$('#ckT',d).value,roles:ids('ckr'),vkinds:ids('ckv'),kinds:ids('ckk'),grps:ids('ckg'),
        every_d:+$('#ckE',d).value,items:its.filter(x=>x.t.trim()),active:$('#ckO',d)&&$('#ckO',d).checked?0:1});toast('Gespeichert','ok');loadChk()});
  const box=$('#ckI',d);
  function rd(){box.querySelectorAll('[data-it]').forEach(r=>{const x=its[+r.dataset.it];x.t=r.querySelector('input').value;x.k=r.querySelector('select').value})}
  function drI(){box.innerHTML=its.map((x,i)=>`<div class="row ckit" data-it="${i}"><input maxlength="200" value="${esc(x.t)}" placeholder="z. B. Helm, Treibstoff voll" aria-label="Punkt ${i+1}"><select aria-label="Art">${opts(c.types,x.k)}</select>
      <button data-iu="${i}" ${i?'':'disabled'} title="Nach oben" aria-label="Nach oben">↑</button><button data-ix="${i}" title="Punkt entfernen" aria-label="Punkt entfernen">✕</button></div>`).join('')||'<div class="mut">Noch keine Punkte.</div>';
    box.querySelectorAll('[data-iu]').forEach(b=>b.onclick=()=>{rd();const i=+b.dataset.iu;[its[i-1],its[i]]=[its[i],its[i-1]];drI()});
    box.querySelectorAll('[data-ix]').forEach(b=>b.onclick=()=>{rd();its.splice(+b.dataset.ix,1);drI()})}
  $('#ckIA',d).onclick=()=>{rd();if(its.length>=100)return toast('Höchstens 100 Punkte','info');its.push({t:'',k:'chk'});drI();const r=box.querySelectorAll('input');r[r.length-1].focus()};
  const vis=()=>{const p=$('#ckP',d).value,t=$('#ckT',d);if(p==='period'&&t.value!=='veh')t.value='veh';[...t.options].forEach(o=>o.disabled=p==='period'&&o.value!=='veh');
    $('#ckPh',d).textContent=c.phases[p][1];const tv=t.value;
    d.querySelectorAll('[data-ckb]').forEach(b=>b.hidden=!({role:tv==='role',veh:tv==='veh',inc:p!=='period',per:p==='period'})[b.dataset.ckb]);
    const kk=[...d.querySelectorAll('[data-ckk]')].filter(x=>x.checked).map(x=>+x.dataset.ckk),sc=new Set((kk.length?c.kinds.filter(k=>kk.includes(k.id)):c.kinds).map(k=>k.sec||0));
    let n=0;d.querySelectorAll('[data-ckc]').forEach(g=>{g.hidden=!sc.has(+g.dataset.ckc);if(!g.hidden)n++});$('#ckRn',d).hidden=!!n||!c.roles.length};
  $('#ckP',d).onchange=vis;$('#ckT',d).onchange=vis;d.querySelectorAll('[data-ckk]').forEach(x=>x.onchange=vis);d.querySelector('.card').classList.add('ckdlg');vis();drI()}
async function loadDefects(){const el=$('#sMg');let D;try{D=await api('checks/defects')}catch(e){return secErr(el,'Mängel',e)}
  const kd=Object.fromEntries((D.kinds||[]).map(k=>[k.id,k])),dt=ts=>ts?chkFmtD(ts):'';
  const def=x=>`<div class="mgd${x.fixed_at?' fixed':''}"><span>${x.rel?'<b>einsatzrelevant</b> · ':''}${x.item?`<span translate="no">${esc(x.item)}</span>: `:''}<span translate="no">${esc(x.note)}</span>
    <small class="mut"> · ${esc(dt(x.created))}${x.by_name?' · <span translate="no">'+esc(x.by_name)+'</span>':''}${x.list_name?' · <span translate="no">'+esc(x.list_name)+'</span>':''}${x.inc_msg?' · Einsatz <span translate="no">'+esc(x.inc_msg)+'</span>':''}
    ${x.fixed_at?` · behoben ${esc(dt(x.fixed_at))}${x.fix_name?' · <span translate="no">'+esc(x.fix_name)+'</span>':''}${x.fix_note?' · <span translate="no">'+esc(x.fix_note)+'</span>':''}`:''}</small></span>
    ${x.fixed_at?`<button data-mgu="${x.id}">Wieder offen</button>`:`<button data-mge="${x.id}">Bearbeiten</button><button class="pri" data-mgf="${x.id}">Behoben</button>`}</div>`;
  const all=[...D.vehicles.flatMap(v=>v.defects),...D.other],byId=Object.fromEntries(all.map(x=>[x.id,x]));
  const list=ds=>{const o=ds.filter(x=>!x.fixed_at),f=ds.filter(x=>x.fixed_at);return (o.length?o.map(def).join(''):'<div class="mut">Keine offenen Mängel.</div>')+(f.length?`<details class="lgd"><summary>Behoben in den letzten 90 Tagen (${f.length})</summary>${f.map(def).join('')}</details>`:'')};
  const card=v=>{const o=v.defects.filter(x=>!x.fixed_at).length,k=kd[v.kind_id]||{};
    return ent({t:v.name,ic:k.sym||'',off:!v.active,ch:(v.unready?chip('⛔ nicht einsatzbereit','#c62828',v.unready_note||''):'')+(o?chip(`${o} ${o===1?'Mangel':'Mängel'}`,'#d9822b'):''),
      dh:v.unready?`Nicht einsatzbereit seit ${esc(dt(v.unready_at))}${v.unready_note?': <span translate="no">'+esc(v.unready_note)+'</span>':''}`:'',
      rows:v.periodic.map(p=>[esc(p.name),`<span${p.over?' class="mgover"':''}>${p.over?'fällig seit ':'fällig am '}${esc(dt(p.due_at))}${p.last_at?' · zuletzt '+esc(dt(p.last_at)):' · noch nie'}</span>`]),
      sub:`<div class="mgl">${list(v.defects)}</div>`,btns:`<button data-mga="${v.id}">Mangel erfassen</button><button data-mgr="${v.id}">${v.unready?'Wieder einsatzbereit':'Nicht einsatzbereit'}</button>`})};
  const act=D.vehicles.filter(v=>v.active),off=D.vehicles.filter(v=>!v.active);
  el.innerHTML=`<h2>Mängel</h2><div class="mut">Offene Mängel je Fahrzeug aus den Checklisten oder hier erfasst. Einsatzrelevante Mängel und «nicht einsatzbereit» erscheinen im Einsatz beim Fahrzeug, alle übrigen nur hier. Darunter je Fahrzeug die periodischen Kontrollen.</div>
    ${grpH('Fahrzeuge',act.length)}${act.length?act.map(card).join(''):empty('Noch keine Fahrzeuge (Verwaltung → Karte & Daten → Fahrzeuge).')}
    ${grpH('Material ohne Fahrzeug',D.other.filter(x=>!x.fixed_at).length)}<div class="mgl">${list(D.other)}</div><div class="row"><button data-mga="0">Mangel erfassen</button></div>
    ${offGrp(off.map(card))}`;
  const edit=(x,vid)=>{const v=D.vehicles.find(y=>y.id===vid);dlg(x?'Mangel bearbeiten':'Mangel erfassen',`${v?`<div class="mut">Fahrzeug <b translate="no">${esc(v.name)}</b></div>`:''}${x?'':'<label class="mut">Material oder Punkt (optional)<input id="mgI" maxlength="200" placeholder="z. B. Wurfsack"></label>'}
    <label class="mut">Beschreibung<textarea id="mgN" rows="3" maxlength="1000">${esc(x?x.note:'')}</textarea></label>${v||(x&&x.veh_id)?`<label class="chk"><input type="checkbox" id="mgR" ${x&&x.rel?'checked':''}> Einsatzrelevant (im Einsatz beim Fahrzeug anzeigen)</label>`:''}`,
    async d=>{const n=$('#mgN',d).value.trim();if(!n)throw new Error('Bitte den Mangel beschreiben');const r=$('#mgR',d);
      await api('defect/save',x?{id:x.id,note:n,rel:r&&r.checked?1:0}:{veh_id:vid||null,note:n,rel:r&&r.checked?1:0,item:$('#mgI',d).value.trim()});toast('Gespeichert','ok');loadDefects()})};
  el.onclick=async e=>{const b=e.target.closest('button');if(!b)return;const x=b.dataset;
    try{if(x.mga!=null)edit(null,+x.mga);else if(x.mge)edit(byId[+x.mge],byId[+x.mge].veh_id);
      else if(x.mgf){const m=byId[+x.mgf];dlg('Mangel behoben',`<div class="mut" translate="no">${esc(m.note)}</div><label class="mut">Bemerkung (optional)<input id="mgF" maxlength="1000" placeholder="z. B. ersetzt, repariert"></label>`,
        async d=>{await api('defect/fix',{id:m.id,note:$('#mgF',d).value.trim()});toast('Als behoben markiert','ok');loadDefects()},'Behoben')}
      else if(x.mgu){if(await ask('Mangel wieder öffnen?',{ok:'Öffnen'}))await api('defect/fix',{id:+x.mgu,undo:1}).then(loadDefects)}
      else if(x.mgr){const v=D.vehicles.find(y=>y.id===+x.mgr);if(v.unready){if(await ask(`«${v.name}» wieder als einsatzbereit markieren?`,{ok:'Einsatzbereit'}))await api('vehicle/ready',{id:v.id,unready:0}).then(loadDefects)}
        else dlg(`«${v.name}» nicht einsatzbereit`,'<label class="mut">Grund (optional)<input id="mgU" maxlength="300" placeholder="z. B. in Reparatur"></label><div class="mut">Im Einsatz erscheint das Fahrzeug mit diesem Hinweis.</div>',
          async d=>{await api('vehicle/ready',{id:v.id,unready:1,note:$('#mgU',d).value.trim()});toast('Gespeichert','ok');loadDefects()},'Markieren')}}catch(er){fail(er)}}}
