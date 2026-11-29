// Checklisten für Material und Fahrzeuge (Issue #248): gemeinsam für die Einsatz-App (Karte «Checklisten» im Register «Einsatz», Route incident/check)
// und «Meine Einsätze» (offene Listen nach Einsatzende und fällige periodische Kontrollen, Routen my/checks und my/check).
// Ein Eintrag (chkEntry im Server): list_id, veh_id, veh, name, descr, phase_name, items [{id, t, k: chk|num|txt}], vals {Punkt-ID: Wert}, defects, n, total, done_at, done_by, inc?, due_at?
// Jede Änderung speichert sofort; die Antwort ist der aktualisierte Eintrag.
const chkFmtD=ts=>new Date(ts*1000).toLocaleDateString(LOC,{day:'2-digit',month:'2-digit',year:'numeric'});
function chkChip(e){const open=(e.defects||[]).filter(d=>!d.fixed_at).length;
  return `<span class="chkc${e.done_at?' ok':''}">${e.done_at?'✓ erledigt':`${e.n}/${e.total}`}</span>${open?` <span class="chkc dng">⚠ ${open} ${open===1?'Mangel':'Mängel'}</span>`:''}`}
// eine Zeile in einer Liste: Name, Fahrzeug, Zeitpunkt, Stand; data-chk = Index in der Liste
function chkRow(e,i,sub=''){return `<div class="mli"><span><b translate="no">${esc(e.name)}</b>${e.veh?` · <span translate="no">${esc(e.veh)}</span>`:''} ${chkChip(e)}<small class="mut"> · ${esc(e.phase_name)}${sub}</small></span><button data-chk="${i}">${e.done_at?'Ansehen':'Ausfüllen'}</button></div>`}
// Dialog zum Ausfüllen: send(body) → Promise {item}; onCh(item) nach jeder Änderung (z. B. Polling bzw. Liste neu laden)
function chkOpen(e,send,onCh){let cur=e;
  const run=async b=>{try{const r=await send(b);cur=r.item;draw();onCh&&onCh(cur);return true}catch(x){fail(x);draw();return false}};
  const val=x=>cur.vals[x.id],defs=x=>(cur.defects||[]).filter(d=>d.item_id===x.id);
  const d=dlg(e.name,'<div class="chkb"></div>',async()=>{if(cur.done_at)return;
    const miss=cur.total-cur.n;if(miss>0&&!await ask(`Checkliste als erledigt markieren?\n\n${miss===1?'Ein Punkt ist':miss+' Punkte sind'} noch offen.`,{ok:'Erledigt'}))throw new Error('');
    if(!await run({done:1}))throw new Error('')},e.done_at?'Schliessen':'Erledigt','Schliessen');
  // fail('') zeigt nichts; der Dialog bleibt offen, wenn «Erledigt» abgebrochen wurde
  const box=d.querySelector('.chkb'),ok=d.querySelector('[data-ok]');
  function draw(){const dn=!!cur.done_at;ok.textContent=dn?'Schliessen':'Erledigt';d.querySelector('[data-x]').hidden=dn;
    box.innerHTML=(cur.veh?`<div class="mut">Fahrzeug <b translate="no">${esc(cur.veh)}</b>${cur.veh_id?' · gemeinsam für alle':''}</div>`:'')
      +(cur.inc?`<div class="mut">Einsatz ${esc(chkFmtD(cur.inc.alarm_at))}${cur.inc.message?` · <span translate="no">${esc(cur.inc.message)}</span>`:''}</div>`:'')
      +(cur.due_at?`<div class="mut">Fällig seit ${esc(chkFmtD(cur.due_at))}${cur.last_at?` · zuletzt ${esc(chkFmtD(cur.last_at))}`:' · noch nie kontrolliert'}</div>`:'')
      +(cur.descr?`<div class="mut" translate="no">${esc(cur.descr)}</div>`:'')
      +cur.items.map(x=>{const v=val(x),ds=defs(x);
        const inp=x.k==='chk'?`<input type="checkbox" data-ci="${x.id}" ${v?'checked':''} ${dn?'disabled':''} aria-label="${esc(x.t)}">`
          :`<input type="${x.k==='num'?'number':'text'}" ${x.k==='num'?'step="any" inputmode="decimal"':'maxlength="500"'} data-ci="${x.id}" value="${v==null?'':esc(String(v))}" ${dn?'disabled':''} aria-label="${esc(x.t)}">`;
        return `<div class="chki${v!=null&&v!==''?' ok':''}${ds.length?' def':''}">${x.k==='chk'?`<label>${inp} <span translate="no">${esc(x.t)}</span></label>`:`<label><span translate="no">${esc(x.t)}</span>${inp}</label>`}
          ${dn?'':`<button data-cd="${x.id}" title="Mangel zu diesem Punkt melden">⚠ Mangel</button>`}
          ${ds.map(m=>`<div class="chkd">⚠ <span translate="no">${esc(m.note)}</span>${m.rel?' <b>einsatzrelevant</b>':''}${m.fixed_at?' <span class="mut">(behoben)</span>':dn?'':` <button data-cu="${m.id}">Zurückziehen</button>`}</div>`).join('')}</div>`}).join('')
      +`<div class="mut">${cur.n} von ${cur.total} Punkten${dn?` · erledigt ${esc(fmtDT(cur.done_at))}${cur.done_by?' von <span translate="no">'+esc(cur.done_by)+'</span>':''}`:' · jede Änderung wird sofort gespeichert'}</div>`
      +(dn&&cur.inc_id!==null&&cur.due_at==null?'<div class="mbtns"><button data-cr>Wieder öffnen</button></div>':'');
    box.querySelectorAll('[data-ci]').forEach(el=>el.onchange=()=>{const x=cur.items.find(y=>y.id===+el.dataset.ci);run({item:x.id,v:x.k==='chk'?el.checked:el.value.trim()})});
    box.querySelectorAll('[data-cd]').forEach(b=>b.onclick=()=>{const x=cur.items.find(y=>y.id===+b.dataset.cd);
      dlg('Mangel melden',`<div class="mut" translate="no">${esc(x.t)}</div><label>Beschreibung<textarea id="chkDn" rows="3" maxlength="1000"></textarea></label>`
        +(cur.veh_id?'<label class="row" style="align-items:center"><input type="checkbox" id="chkDr" style="flex:0 0 auto"> <span>Einsatzrelevant (im Einsatz beim Fahrzeug anzeigen)</span></label>':''),
        async m=>{const n=m.querySelector('#chkDn').value.trim();if(!n)throw new Error('Bitte den Mangel beschreiben');const r=m.querySelector('#chkDr');
          if(!await run({defect:{item:x.id,note:n,rel:r&&r.checked?1:0}}))throw new Error('')},'Melden')});
    box.querySelectorAll('[data-cu]').forEach(b=>b.onclick=async()=>{if(await ask('Mangel zurückziehen?\n\nDer Eintrag wird entfernt.',{ok:'Zurückziehen'}))run({undefect:+b.dataset.cu})});
    const cr=box.querySelector('[data-cr]');if(cr)cr.onclick=()=>run({done:0})}
  draw();return d}
// Einsatz-App: Karte im Register «Einsatz» (st.checks aus incident/state): eigene Listen (alle, Spezialrolle), Listen des eigenen bzw. schon geprüfter Fahrzeuge;
// weitere Fahrzeuge passender Arten lassen sich öffnen (more)
function chkCard(){const C=st.checks;if(!feat('check')||!C)return'';const L=C.list||[],M=C.more||[];if(!L.length&&!M.length)return'';
  const open=L.filter(e=>!e.done_at).length;
  return mcard(`Checklisten${open?` <span class="cnt n">${open}</span>`:''}`,(L.length?L.map((e,i)=>chkRow(e,i)).join(''):'<div class="mut">Für dich und dein Fahrzeug gibt es keine Checkliste.</div>')
    +(M.length&&C.can?`<div class="mrow"><label class="mut">Checkliste eines weiteren Fahrzeugs<select id="chkMore"><option value="">Fahrzeug wählen …</option>${M.map(v=>v.lists.map(l=>`<option value="${l.id}:${v.veh_id}" translate="no">${esc(v.name)} – ${esc(l.name)} (${esc(l.phase_name)})</option>`).join('')).join('')}</select></label></div>`:'')
    +'<div class="mut">Jede Änderung wird sofort gespeichert. Listen «nach Einsatzende» bleiben danach unter «Meine Einsätze», bis sie erledigt sind.</div>')}
function chkBind(s){const C=st.checks;if(!C)return;const send=e=>b=>api('incident/check',Object.assign({list_id:e.list_id,veh_id:e.veh_id},b));
  s.querySelectorAll('[data-chk]').forEach(b=>b.onclick=()=>{const e=(C.list||[])[+b.dataset.chk];if(e)chkOpen(e,send(e),()=>poll())});
  const m=s.querySelector('#chkMore');if(m)m.onchange=async()=>{const [l,v]=m.value.split(':').map(Number);m.value='';m.blur();if(!l)return;
    try{const r=await api('incident/check',{list_id:l,veh_id:v});chkOpen(r.item,send(r.item),()=>poll())}catch(e){fail(e)}}}
