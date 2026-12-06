// Einsatz-App: Statusmeldungen und Eintreffzeit (Issue #306). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Status der Einsatzkräfte ----------
   st.status (Server stState): list = Status des Einsatztyps (code, name, color, sys, avail, pick), p = je user_id {st, at, auto, eta, eta_src, tgt {k, name, lat, lon}, next}, r = Radien, warn.
   Eigener Status in der Karte «Mein Status» (Register Einsatz), die Einsatzleitung setzt Status und Ziel anderer im Fenster «Einsatzkräfte» und in der Personeninfo.
   Die Automatik (Ziel erreicht, Eintreffzeit) läuft auf dem Server mit den Standortmeldungen; die Eintreffzeit zählt hier zwischen den Abfragen herunter (wtNow = Serverzeit). */
const ST_OFF=['travel','base','nopos','lost','relieved']; // zählen nicht als «vor Ort»
let stPpl=null; // Gruppierung im Fenster «Einsatzkräfte»: 'st' (Status) oder 'role'
try{stPpl=localStorage.getItem('sw_pplby')}catch(e){}
const stOn=()=>!!(st&&st.incident&&feat('status')&&st.status);
const stDef=c=>stOn()&&st.status.list.find(x=>x.code===c)||null;
const stOf=uid=>stOn()?(st.status.p||{})[uid]||null:null;
const stSysU=uid=>{const x=stOf(uid),d=x&&stDef(x.st);return d?d.sys:null};
const stGrp=()=>stOn()&&stPpl!=='role';
// Eintreffzeit als Text («~12 min»), gemeldet von Hand mit «gemeldet»
function stEta(x){if(!x||x.eta==null)return'';const m=Math.round((x.eta-wtNow())/60);return(x.eta_src==='manual'?'gemeldet ':'')+(m<=0?'jetzt':'~'+m+' min')}
// Zeile bei der Person: «● Unterwegs → PLS, ~12 min»
function stTxt(x){const d=x&&stDef(x.st);if(!d)return'';const tr=['travel','lost'].includes(d.sys);return d.name+(d.sys==='travel'&&x.tgt?' → '+x.tgt.name:'')+(d.sys==='base'&&x.next?' (danach '+x.next+')':'')+(tr&&x.eta!=null?', '+stEta(x):'')}
function stLine(p){if(!stOn()||p.ext||p.jk)return'';const x=stOf(p.user_id),d=x&&stDef(x.st);if(!d)return'';
  return`<small class="stl${d.sys==='lost'&&st.can_manage?' warn':''}" data-stu="${p.user_id}"><i style="background:${hexCol(d.color)||'#888'}"></i><span data-stt>${esc(stTxt(x))}</span>${x.auto?'':' <span class="mut">· gemeldet '+fmtT(x.at)+'</span>'}</small>`}
function stBtn(p){if(!stOn()||p.ext||p.jk||!st.can_manage||p.user_id==me.id||p.left_at||p.mode==='declined')return'';return`<button data-stp="${p.user_id}" title="Status oder Ziel von ${esc(p.name)} ändern">Status</button>`}
// Punkt am Marker in der Statusfarbe (eine Person bzw. bei Gruppen der erste Status in der Reihenfolge der Liste)
function stMk(items){if(!stOn())return'';const ds=items.filter(p=>!p.ext&&!p.jk).map(p=>{const x=stOf(p.user_id);return x&&stDef(x.st)}).filter(Boolean);if(!ds.length)return'';
  const d=ds.reduce((a,b)=>st.status.list.indexOf(b)<st.status.list.indexOf(a)?b:a);return`<span class="stm${d.sys==='lost'&&st.can_manage?' warn':''}" style="background:${hexCol(d.color)||'#888'}" title="${esc(d.name)}"></span>`}
// Zähler: «8 vor Ort (5 verfügbar) · 3 unterwegs (nächste ~4 min)»; nur Einrückoptionen, die zählen
function stCount(){if(!stOn())return null;const n={site:0,avail:0,travel:0,next:null,lost:0};
  activePeople().filter(p=>modeOf(p.mode).counts).forEach(p=>{const x=stOf(p.user_id),d=x&&stDef(x.st);if(!d)return;
    if(['travel','base','lost'].includes(d.sys)){n.travel++;if(d.sys==='lost')n.lost++;if(x.eta!=null&&(n.next==null||x.eta<n.next))n.next=x.eta}else if(!ST_OFF.includes(d.sys)){n.site++;if(d.avail)n.avail++}});return n}
function stSum(short){const n=stCount();if(!n)return'';const nx=n.next!=null?Math.max(0,Math.round((n.next-wtNow())/60)):null;
  return`${n.site} vor Ort${!short&&n.avail!==n.site?` (${n.avail} verfügbar)`:''} · ${n.travel} unterwegs${nx!=null?` (${short?'':'nächste '}~${nx} min)`:''}${n.lost&&st.can_manage?` · ${n.lost} Ziel unbekannt`:''}`}
// Karte im Register «Einsatz»
function stCard(){if(!stOn())return'';const m=st.me,joined=!!(m&&!m.left_at&&m.mode!=='declined');if(!joined&&!st.can_manage)return'';let h='';
  if(joined){const x=stOf(me.id),d=x&&stDef(x.st);
    h+=mkv([['Status',d?`<span class="stl"><i style="background:${hexCol(d.color)||'#888'}"></i>${esc(d.name)}</span>${x.auto?' <span class="mut">(automatisch)</span>':''}`:'–'],...(x&&x.tgt?[['Ziel',esc(x.tgt.name)+(x.next?` <span class="mut">(danach ${esc(x.next)})</span>`:'')]]:[]),...(x&&x.eta!=null?[['Eintreffen',esc(stEta(x))]]:[])]);
    h+=`<div class="stbtns">${st.status.list.filter(s=>s.pick).map(s=>`<button data-stset="${esc(s.code)}" aria-pressed="${!!(x&&x.st===s.code)}" style="--sc:${hexCol(s.color)||'#888'}">${esc(s.name)}</button>`).join('')}</div>`;
    if(!shares(m.mode)||d&&d.sys==='nopos')h+=`<div class="mrow"><label class="mut">Eintreffen in (Minuten)<input id="stEm" type="number" min="1" max="600" step="1" inputmode="numeric"></label><button id="stEs">Melden</button></div>`;
    if(x&&x.tgt)h+=`<div class="mbtns">${navBtn(x.tgt.lat,x.tgt.lon,x.tgt.name,'Zum Ziel')}<button id="stTx">Ziel entfernen</button></div>`}
  if(st.can_manage)h+=`<div class="mut">${esc(stSum())}. Status und Ziel anderer änderst du im Fenster «Einsatzkräfte» (Knopf «Status»).</div>`;
  return mcard('Mein Status',h+(joined?'<div class="mut">«Unterwegs» wechselt beim Ziel automatisch auf «Vor Ort». Mit 🧭 zu einem Ort navigieren setzt diesen als Ziel.</div>':''))}
function stBind(s){if(!stOn())return;const go=(r,b)=>api(r,b).then(poll).catch(fail);
  if($('#stEs'))$('#stEs').onclick=()=>{const v=+$('#stEm').value;if(!(v>=1&&v<=600))return toast('Minuten eingeben (1 bis 600).','info');const x=stOf(me.id);go('incident/status',{code:x?x.st:(st.status.list.find(l=>l.sys==='nopos')||{}).code,eta_min:v})};
  if($('#stTx'))$('#stTx').onclick=()=>go('incident/status/target',{kind:'none'})}
// Status setzen (eigener oder, mit user_id, durch die Einsatzleitung); «Abgelöst» fragt nach dem Verlassen
async function stSet(code,uid){const d=stDef(code);try{await api('incident/status',{code,...(uid?{user_id:uid}:{})});
    if(d&&d.sys==='relieved'&&!uid&&await ask('Einsatz auch verlassen?\n\nDu bist abgelöst. Mit «Verlassen» erhältst du keine Meldungen dieses Einsatzes mehr und dein Standort wird nicht mehr geteilt.',{ok:'Verlassen'})){window.selfLeft=true;await api('incident/leave',{});stop();await poll();window.selfLeft=false;return}
    await poll()}catch(e){window.selfLeft=false;fail(e)}}
// Einsatzleitung: Status und Ziel einer Person
function stDlg(u){const p=(st.participants||[]).find(x=>x.user_id===u);if(!p)return;const x=stOf(u)||{},pls=st.incident.lat!=null;
  const pois=(st.pois||[]).filter(q=>q.kind!=='line'),pl=(st.places||[]).filter(q=>q.lat!=null);
  const opt=(v,t)=>`<option value="${esc(v)}">${esc(t)}</option>`;
  dlg(`Status von ${p.name}`,`<label class="mut">Status<select id="stDs">${st.status.list.filter(s=>s.pick).map(s=>`<option value="${esc(s.code)}" ${x.st===s.code?'selected':''}>${esc(s.name)}</option>`).join('')}</select></label>
    <label class="mut">Neues Ziel<select id="stDt">${opt('','– unverändert'+(x.tgt?' ('+x.tgt.name+')':'')+' –')}${pls?opt('pls','PLS'):''}${feat('cc')?opt('cc','Posten gemäss Einsatzkonzept'):''}${pois.length?`<optgroup label="Markierungen">${pois.map(q=>opt('poi:'+q.id,q.name||'Markierung')).join('')}</optgroup>`:''}${pl.length?`<optgroup label="Feste Standorte">${pl.map(q=>opt('place:'+q.id,q.name)).join('')}</optgroup>`:''}${opt('pt','Punkt auf der Karte wählen …')}${x.tgt?opt('none','Kein Ziel'):''}</select></label>
    <div class="mut">Ein neues Ziel setzt «Unterwegs» mit Eintreffzeit; ${esc(p.name)} erhält eine Nachricht mit der Markierung.</div>`,async d=>{const t=$('#stDt',d).value,c=$('#stDs',d).value;
      if(t){const[k,id]=t.split(':');let b={user_id:u,kind:k};if(id)b.id=+id;
        if(k==='pt'){d.remove();const q=await pickPoint(`Tippe auf die Karte, um das Ziel von «${p.name}» zu setzen.`);b={...b,lat:q.lat,lon:q.lng,name:'Kartenpunkt'}}
        await api('incident/status/target',b)}
      else if(c!==x.st)await api('incident/status',{code:c,user_id:u});
      await poll()},'Übernehmen')}
document.addEventListener('click',e=>{const b=e.target.closest('[data-stset],[data-stp],[data-stgrp]');if(!b||!stOn())return;
  if(b.dataset.stset)return stSet(b.dataset.stset);
  if(b.dataset.stgrp){stPpl=stPpl==='role'?'st':'role';try{localStorage.setItem('sw_pplby',stPpl)}catch(x){}return renderPeople()}
  stDlg(+b.dataset.stp)});
// Navigationsabsprung (Knopf 🧭): Punkt als eigenes Ziel, ohne zu warten (navGo muss im Klick bleiben)
function stNav(lat,lon,name){if(!stOn())return;const m=st.me;if(!m||m.left_at||m.mode==='declined')return;api('incident/status/nav',{lat:+lat,lon:+lon,name:name||''}).then(poll).catch(()=>{})}
// Ortung verweigert: Status «Kein Standort» (nur solange er automatisch ist)
function stNoPos(){if(!stOn())return;const m=st.me;if(!m||m.left_at||m.mode==='declined')return;const s=stSysU(me.id);if(s==='travel'||s==='lost')api('incident/status/nopos',{}).then(poll).catch(()=>{})}
// Gruppen im Fenster «Einsatzkräfte» nach Status (Reihenfolge der Liste), ohne Status zuletzt
const byStatus=list=>stOn()?[...st.status.list.map(d=>({d,items:list.filter(p=>{const x=stOf(p.user_id);return x&&x.st===d.code})})),{d:null,items:list.filter(p=>{const x=stOf(p.user_id);return!x||!stDef(x.st)})}]
  .filter(g=>g.items.length).map(g=>({d:g.d,items:g.items.sort((a,b)=>a.name.localeCompare(b.name,'de'))})):[];
// Eintreffzeiten sekundengenau nachführen (nur Text, ohne Neuzeichnen)
setInterval(()=>{if(!stOn())return;document.querySelectorAll('[data-stu]').forEach(el=>{const x=stOf(+el.dataset.stu);if(!x||x.eta==null)return;const t=el.querySelector('[data-stt]');if(t)t.textContent=stTxt(x)})},15000);
