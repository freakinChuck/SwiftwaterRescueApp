// Verwaltung: Statusmeldungen der Einsatzkräfte (Issue #306). Klassisches Skript, eingebunden in admin.html vor bereiche.js.
/* ---------- Status (Verwaltung → Einsatz → «Status», Recht cfg_inc) ----------
   Liste pstatus (Name, Farbe, Reihenfolge, «zählt als verfügbar»; Systemstatus nur umbenennbar und färbbar), Eintreffzeit (Umwegfaktor, Rückfallgeschwindigkeit,
   optionaler eigener Routingdienst) und je Einsatztyp: ausgeblendete Status, Radius je Zielart, Warnung «Ziel unbekannt». Einstellung status über status/cfg/save.
   Die Ziele je Einrückoption stehen im Dialog der Einrückoption (admin/einsatz.js, stTgtFields). */
let ST_CFG=null; // zuletzt geladene Angaben (auch für den Dialog der Einrückoptionen)
async function loadSt(D){const el=$('#sSt');let r;try{r=D||await api('status/cfg')}catch(e){return secErr(el,'Status',e)}ST_CFG=r;
  const c=r.cfg,L=r.list,act=L.filter(x=>x.active),off=L.filter(x=>!x.active);
  const card=(x,i)=>ent({t:x.name,c:x.color,off:!x.active,ic:`<span style="color:${hexCol(x.color)}">●</span>`,ch:(x.sys?chip(r.sys[x.sys]||'System','','Wird von der App verwendet und lässt sich nicht deaktivieren'):'')+(x.avail?chip('verfügbar','','Zählt im Einsatz als verfügbar'):''),ed:['ste',x.id],mv:x.active?['stm',x.id,i,act.length]:null});
  const kOf=k=>{const v=c.kinds[k.id]||{};return{off:v.off||[],r:{...r.kdef.r,...(v.r||{})},warn:v.warn||0}};
  const kCard=k=>{const v=kOf(k);return`<details class="lgd" data-stk="${k.id}"><summary><span style="color:${hexCol(k.color)}">●</span> ${esc(k.name)}${k.on?'':' <span class="mut">(Funktion ausgeschaltet)</span>'}</summary>
    <div class="anums">${Object.entries(r.rkeys).map(([rk,l])=>numCard(`stR_${k.id}_${rk}`,'Radius '+l,v.r[rk],'m',20,5000,10,r.kdef.r[rk])).join('')}</div>
    <label class="row" style="align-items:center"><input type="checkbox" data-stw="${k.id}" style="flex:0 0 auto" ${v.warn?'checked':''}> <span>Warnung «Unterwegs / Ziel unbekannt», wenn sich jemand vor Ort mehr als den doppelten Radius vom Ziel entfernt (sieht nur die Einsatzleitung)</span></label>
    <div class="mut">Angebotene Status</div><div class="chks">${act.filter(x=>!['lost','nopos'].includes(x.sys)).map(x=>`<label class="chk"><input type="checkbox" data-sto="${k.id}:${esc(x.code)}" ${v.off.includes(x.code)?'':'checked'}> ${esc(x.name)}</label>`).join('')}</div></details>`};
  el.innerHTML=`<h2>Status</h2><div class="mut">Einsatzkräfte melden im Einsatz ihren Status; die Einsatzleitung sieht, wer unterwegs ist, wann jemand voraussichtlich eintrifft und wer vor Ort verfügbar ist. Jede Einrückoption gibt ein Ziel vor (unter «Einrückoptionen»): Bis die Person dort ist, gilt «Unterwegs» mit Eintreffzeit, danach «Vor Ort». Ob die Funktion je Einsatztyp angeboten wird, steht unter «Funktionen» («Statusmeldungen»).</div>
    ${newBar('stA','Neuer Status')}
    ${grpH('Status',act.length)}${act.map(card).join('')}${offGrp(off.map(card))}
    <div class="scard"><h3>Eintreffzeit</h3><div class="mut">Die App schätzt die Ankunft aus der Luftlinie zum Ziel mal Umwegfaktor, geteilt durch die Geschwindigkeit aus den letzten Standortmeldungen. Steht die Person, gilt die Rückfallgeschwindigkeit.</div>
      <div class="anums">${numCard('stDt','Umwegfaktor',c.detour,'×',1,3,0.05,r.def.detour)}${numCard('stV0','Rückfallgeschwindigkeit',c.v0,'km/h',5,150,1,r.def.v0)}</div>
      <h4>Eigener Routingdienst (optional)</h4><div class="mut">Statt der Luftlinie die Fahrzeit eines selbst betriebenen Routingdienstes (OSRM oder Valhalla, z. B. auf dem PostGIS-Server). Der Dienst erhält dabei die Standorte der Einsatzkräfte und ihr Ziel; ohne Antwort gilt die Luftlinie. Leer = aus.</div>
      <div class="row"><select id="stRk" aria-label="Art des Routingdienstes" style="flex:0 0 auto;width:auto"><option value="osrm" ${c.route.kind==='osrm'?'selected':''}>OSRM</option><option value="valhalla" ${c.route.kind==='valhalla'?'selected':''}>Valhalla</option></select><input id="stRu" value="${esc(c.route.url)}" placeholder="https://routing.example.ch" aria-label="Adresse des Routingdienstes"></div>${sbar('stS1','Speichern','<button id="stRt">Verbindung testen</button>')}<div class="mut" id="stRr"></div></div>
    <div class="scard"><h3>Je Einsatztyp</h3><div class="mut">Radius, ab dem ein Ziel als erreicht gilt, die Warnung «Ziel unbekannt» und welche Status man von Hand wählen kann. «Kein Standort» und «Ziel unbekannt» setzt nur die App.</div>${r.kinds.map(kCard).join('')}${sbar('stS2')}</div>`;dirtyWire(el);
  const gather=()=>{const n={detour:+$('#stDt').value,v0:+$('#stV0').value,route:{kind:$('#stRk').value,url:$('#stRu').value.trim()},kinds:{}};
    r.kinds.forEach(k=>{const v={off:[],r:{},warn:el.querySelector(`[data-stw="${k.id}"]`).checked?1:0};Object.keys(r.rkeys).forEach(rk=>v.r[rk]=+$(`#stR_${k.id}_${rk}`).value);
      el.querySelectorAll(`[data-sto^="${k.id}:"]`).forEach(i=>{if(!i.checked)v.off.push(i.dataset.sto.split(':').slice(1).join(':'))});n.kinds[k.id]=v});return n};
  const save=()=>api('status/cfg/save',{cfg:gather()}).then(()=>{toast('Gespeichert.','ok');loadSt()}).catch(fail);['stS1','stS2'].forEach(k=>$('#'+k).onclick=save);
  $('#stRt').onclick=async e=>{const b=e.target,o=$('#stRr');b.disabled=true;o.textContent='Wird getestet …';
    try{const x=await api('status/route/test',{cfg:{kind:$('#stRk').value,url:$('#stRu').value.trim()}});o.innerHTML=x.ok?`✓ Antwort in ${x.ms} ms. Beispiel Bern → Thun: ${Math.round(x.s/60)} min${x.m?', '+(x.m/1000).toLocaleString(LOC,{maximumFractionDigits:1})+' km':''}. Noch nicht gespeichert, falls geändert.`:'✗ '+esc(x.err||'Fehler')}
    catch(x){o.textContent='✗ '+x.message}b.disabled=false};
  const edit=x=>dlg(x.id?'Status bearbeiten':'Neuer Status',`<label class="mut">Name<input id="stN" value="${esc(x.name||'')}" placeholder="z. B. Materialtransport"></label><label class="mut">Farbe<input id="stC" type="color" value="${hexCol(x.color||'#6b7280')}"></label>
      <label class="chk"><input type="checkbox" id="stV" ${x.avail?'checked':''}> Zählt als verfügbar (vor Ort und einsatzbereit)</label>${x.id&&!x.sys?`<label class="chk"><input type="checkbox" id="stAc" ${x.active?'checked':''}> Aktiv</label>`:''}${x.sys?`<div class="mut">Systemstatus: ${esc(r.sys[x.sys]||'')}. Name und Farbe sind frei wählbar.</div>`:''}`,
    async d=>{await api('status/save',{id:x.id||0,name:$('#stN',d).value,color:$('#stC',d).value,avail:$('#stV',d).checked?1:0,active:$('#stAc',d)?($('#stAc',d).checked?1:0):1});loadSt()});
  $('#stA').onclick=()=>edit({color:'#6b7280',active:1});
  el.querySelectorAll('[data-ste]').forEach(b=>b.onclick=()=>edit(L.find(x=>x.id==b.dataset.ste)));
  el.querySelectorAll('[data-stm]').forEach(b=>b.onclick=()=>{const ids=moveIds(act,+b.dataset.stm,+b.dataset.d);if(ids)api('status/order',{ids}).then(()=>loadSt()).catch(fail)})}
// Felder im Dialog der Einrückoption: Ziel, Folgeziel, Anfangsstatus (ST_CFG aus status/cfg)
function stTgtFields(x,S){if(!S)return'';const sel=(id,v,none)=>`<select id="${id}">${none?`<option value="">${none}</option>`:''}${Object.entries(S.tgts).filter(([k])=>!(none&&k==='none')).map(([k,l])=>`<option value="${k}" ${v===k?'selected':''}>${esc(l)}</option>`).join('')}</select>`;
  const pl=(id,v)=>`<select id="${id}"><option value="">– fester Standort wählen –</option>${S.places.map(p=>`<option value="${p.id}" ${v==p.id?'selected':''}>${esc(p.name)}</option>`).join('')}</select>`;
  return`<h4>Ziel (Statusmeldungen)</h4><div class="mut">Wohin die Person mit dieser Einrückoption zuerst fährt. Bis sie dort ist, gilt «Unterwegs» mit Eintreffzeit; mit Folgeziel danach «Am Stützpunkt» und beim Verlassen weiter zum Folgeziel.</div>
    <label class="mut">Ziel${sel('oT',x.tgt||'pls')}</label><label class="mut" id="oTPw">Fester Standort${pl('oTP',x.tgt_id)}</label>
    <label class="mut" id="oT2w">Folgeziel${sel('oT2',x.tgt2||'','– keines –')}</label><label class="mut" id="oT2Pw">Fester Standort des Folgeziels${pl('oT2P',x.tgt2_id)}</label>
    <label class="mut">Anfangsstatus<select id="oS0"><option value="">Automatisch (Unterwegs, ohne Ziel «Vor Ort», ohne Standort «Kein Standort»)</option>${S.list.filter(s=>s.active&&!['lost','nopos'].includes(s.sys)).map(s=>`<option value="${esc(s.code)}" ${x.st0===s.code?'selected':''}>${esc(s.name)}</option>`).join('')}</select></label>`}
function stTgtWire(d){const t=$('#oT',d);if(!t)return;const f=()=>{$('#oTPw',d).hidden=t.value!=='place';$('#oT2w',d).hidden=t.value==='none';$('#oT2Pw',d).hidden=t.value==='none'||$('#oT2',d).value!=='place'};t.onchange=f;$('#oT2',d).onchange=f;f()}
function stTgtVals(d){const t=$('#oT',d);if(!t)return{};return{tgt:t.value,tgt_id:t.value==='place'?+$('#oTP',d).value||null:null,tgt2:t.value==='none'?'':$('#oT2',d).value,tgt2_id:$('#oT2',d).value==='place'?+$('#oT2P',d).value||null:null,st0:$('#oS0',d).value}}
// After Action Review (Issue #306): Zeile des Statusverlaufs [Zeit, Name, Status, Ziel]
const aarStRow=w=>[aarTm(w.at),w.name,w.st+(w.auto?' (automatisch)':''),w.tgt||''];
