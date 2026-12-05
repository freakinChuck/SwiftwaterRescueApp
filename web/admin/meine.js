// Verwaltung: Meine Einsätze und Anonymisierung (Issue #61, #54, #87). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Meine Einsätze (Issue #61): Log und Replay der beendeten Einsätze, an denen man teilgenommen hat ---------- */
// my_runs (Einstellung der Verwaltung): anon = alle anderen anonym, die eigene Person mit Namen (forced, ohne Umschalter); full = alle Daten.
// Endgültig Anonymisiertes (rp_anon, log_anon) bleibt in jedem Fall ganz anonym.
// Meine Statistik (Issue #87): die eigenen Teilnahmen (my/stats) mit Art und Zeitraum, Filter pro Gerät gemerkt (sw_mysf)
let myPs=null,myF=(()=>{try{return Object.assign({art:'all',per:'all',from:'',to:''},JSON.parse(localStorage.getItem('sw_mysf')||'{}'))}catch(e){return{art:'all',per:'all',from:'',to:''}}})();
function renderMyPs(){const el=$('#myStat');if(!el||!myPs)return;const f=myF,[a,b]=psRange(f),save=()=>{try{localStorage.setItem('sw_mysf',JSON.stringify(myF))}catch(_){}};
  const years=[...new Set(myPs.map(x=>new Date(x.alarm_at*1000).getFullYear()))].sort((x,y)=>y-x);
  const rows=myPs.filter(x=>isArt(x,f.art)&&x.alarm_at>=a&&x.alarm_at<b),acc=rows.filter(r=>!r.declined),sum=k=>acc.reduce((s,r)=>s+(r[k]||0),0),re=acc.map(r=>r.react).filter(x=>x!=null);
  const modes={};acc.forEach(r=>{if(r.mode_name)modes[r.mode_name]=(modes[r.mode_name]||0)+1});
  el.innerHTML=`<h3>Meine Statistik</h3>
    <div class="row psf"><label class="mut">Art<select id="myArt">${artOpts(myPs,f.art)}</select></label>
      <label class="mut">Zeitraum<select id="myPer"><option value="all">Gesamte Zeit</option>${years.map(y=>`<option value="${y}" ${String(y)===f.per?'selected':''}>${y}</option>`).join('')}<option value="custom" ${f.per==='custom'?'selected':''}>Von – bis …</option></select></label>
      ${f.per==='custom'?`<label class="mut">Von<input type="date" id="myFrom" value="${esc(f.from)}"></label><label class="mut">Bis<input type="date" id="myTo" value="${esc(f.to)}"></label>`:''}</div>
    <div class="ssum"><div style="--k:var(--ex)"><div class="kv">${kindCounts(acc,acc)}
      <span><small>Einsatzzeit</small>${psHrs(sum('dur'))}</span><span><small>Ø Reaktionszeit</small>${psHrs(re.length?re.reduce((s,x)=>s+x,0)/re.length:null)}</span><span><small>Suchgebiet erreicht</small>${acc.filter(r=>r.area!=null).length}</span>
      <span><small>Fahrten</small>${sum('trips')?sum('trips')+' · '+psKm(sum('km')):'–'}</span><span><small>Weg (Aufzeichnung)</small>${sum('track_km')?psKm(sum('track_km')):'–'}</span>${sum('wt')?`<span><small>Wasserzeit</small>${psHrs(sum('wt'))}</span>`:''}${rows.length>acc.length?`<span><small>Abgelehnt</small>${rows.length-acc.length}</span>`:''}</div>
      ${Object.keys(modes).length?`<div class="fl" style="margin-top:.3rem">${Object.entries(modes).sort((x,y)=>y[1]-x[1]).map(([k,v])=>`<span>${esc(k)} ${v}×</span>`).join('')}</div>`:''}</div></div>
    ${psMonths(acc)||'<div class="mut">Keine Teilnahmen im gewählten Zeitraum.</div>'}
    <div class="mut" style="font-size:.8rem">Einsatzzeit: ab Annahme bis Verlassen bzw. Einsatzende. Reaktionszeit: Alarm bis Annahme. Fahrten: erkannte Fahrten mit Fahrzeug (Luftlinie). Weg: nur bei Einsätzen mit Aufzeichnung. Zählt auch laufende und endgültig anonymisierte Einsätze.</div>`;
  const set=(k,v)=>{myF[k]=v;save();renderMyPs()};
  $('#myArt').onchange=e=>set('art',e.target.value);$('#myPer').onchange=e=>set('per',e.target.value);
  if($('#myFrom')){$('#myFrom').onchange=e=>set('from',e.target.value);$('#myTo').onchange=e=>set('to',e.target.value)}
  psTips(el)}
// Offene Feedback-Anfragen an mich (Issue #103): zuoberst in «Meine Einsätze», auch wenn die Einsicht ausgeschaltet ist; Antwort änderbar bis zur Frist
function myFb(box,F){if(!box)return;if(!F||!F.items.length){box.innerHTML='';return}const Q=F.fields;
  const inp=(f,v,n)=>{const a=`data-fq="${f.id}" id="fq${n}_${f.id}"`;v=v??'';switch(f.type){case'area':return`<textarea ${a} rows="3">${esc(v)}</textarea>`;
    case'date':return`<input type="date" ${a} value="${esc(v)}">`;case'time':return`<input type="time" ${a} value="${esc(v)}">`;case'number':return`<input type="number" step="any" ${a} value="${esc(v)}">`;
    case'select':return`<select ${a}><option value="">–</option>${f.opts.map(o=>`<option ${o===v?'selected':''}>${esc(o)}</option>`).join('')}</select>`;
    case'check':return`<select ${a}><option value="">–</option><option value="1" ${v==='1'?'selected':''}>Ja</option><option value="0" ${v==='0'?'selected':''}>Nein</option></select>`;
    default:return`<input ${a} value="${esc(v)}" maxlength="2000">`}};
  box.innerHTML=`<h3>Feedback zu deinen Einsätzen</h3>${F.items.map(x=>`<details class="inc fbmy" ${kindCss(x)} ${x.answered?'':'open'} data-fbi="${x.id}"><summary>${kindBadge(x)} <b>${esc(x.message)}</b> <span class="mut">${aarDt(x.alarm_at)} · ${x.answered?'beantwortet am '+aarDt(x.answered)+', änderbar':'offen'} bis ${aarDt(x.until_at)}</span></summary>
    ${F.intro?`<div class="mut">${esc(F.intro)}</div>`:''}${x.note?`<div><b>Mitteilung:</b> ${esc(x.note)}</div>`:''}${F.anon?'<div class="mut">Deine Antworten erscheinen im Review ohne deinen Namen.</div>':''}
    ${Q.map(f=>f.type==='head'?`<h4>${esc(f.label)}</h4>`:`<label class="mut" for="fq${x.id}_${f.id}">${esc(f.label)}${inp(f,x.data[f.id],x.id)}${f.hint?`<small>${esc(f.hint)}</small>`:''}</label>`).join('')}
    <div class="row"><button class="pri" data-fbs="${x.id}">${x.answered?'Antwort ändern':'Feedback senden'}</button></div></details>`).join('')}`;
  box.querySelectorAll('[data-fbs]').forEach(b=>b.onclick=async()=>{if(b.disabled)return;const c=b.closest('[data-fbi]'),data={};c.querySelectorAll('[data-fq]').forEach(e=>data[e.dataset.fq]=e.value);b.disabled=true;
    try{await api('my/fb/save',{id:+b.dataset.fbs,data});toast('Danke für dein Feedback.','ok');myFb(box,await api('my/fb'))}catch(e){fail(e);b.disabled=false}})}
// Offene Checklisten (Issue #248): nach Einsatzende bzw. fällige periodische Kontrollen, ausfüllen mit chkOpen (checks.js); erledigte verschwinden
function myChk(box,C){if(!box)return;const L=(C&&C.items)||[];if(!L.length){box.innerHTML='';return}
  box.innerHTML=`<h3>Offene Checklisten</h3><div class="mut">Listen nach Einsatzende und fällige Kontrollen, bis sie erledigt sind.</div><div class="scard">${L.map((e,i)=>chkRow(e,i,e.inc?` · Einsatz ${esc(chkFmtD(e.inc.alarm_at))}${e.inc.message?' <span translate="no">'+esc(e.inc.message)+'</span>':''}`:e.due_at?` · fällig seit ${esc(chkFmtD(e.due_at))}`:'')).join('')}</div>`;
  const re=()=>api('my/checks').then(c=>myChk(box,c)).catch(fail);
  box.querySelectorAll('[data-chk]').forEach(b=>b.onclick=()=>{const e=L[+b.dataset.chk];chkOpen(e,x=>api('my/check',Object.assign({list_id:e.list_id,veh_id:e.veh_id,inc_id:e.inc_id},x)),it=>{if(it.done_at)re()})})}
async function loadMy(){const el=$('#sMy');let r;const F=await api('my/fb').catch(()=>null),CK=await api('my/checks').catch(()=>null),RE=await api('me/reach').catch(()=>null);
  try{r=await api('my/incidents');myPs=await api('my/stats').then(x=>x.rows).catch(()=>null);if(r.incidents.some(x=>x.aar_rel))aarC=await api('aar/cfg')}catch(e){el.innerHTML='<h2>Meine Einsätze</h2><div id="myReach"></div><div id="myChk"></div><div id="myFb"></div>'+(F&&F.items.length||CK&&CK.items.length?'':'<div class="mut">Nicht verfügbar: '+esc(e.message)+'</div>');myFb($('#myFb'),F);myChk($('#myChk'),CK);myReach($('#myReach'),RE);return}
  const dt=t=>new Date(t*1000).toLocaleString(LOC,{day:'numeric',month:'numeric',year:'numeric',hour:'2-digit',minute:'2-digit'}),forced=r.mode==='anon';myB=r.btns;const B=myB,bAar=B.aar||B.docx||B.pdf;
  const anyAn=x=>x.view_anon||x.rp_anon||x.log_anon||x.txt_anon;
  const card=x=>{const fl=stRows([['Anonymisierung',anyAn(x)?'<span>anonymisiert</span>':''],['AAR',x.aar_at?`<span class="rv" title="Freigegeben am ${aarDt(x.aar_at)}">freigegeben</span>`:'']]),aa=(x.aar_rel&&aarC?(B.aar?`<button data-mv="${x.id}">Ansehen</button>`:'')+aarDlBtns(x.id,'m','rel',k=>B[k]):'')+(x.aar_arch?`<button data-mc="${x.id}" title="Als PDF herunterladen">PDF</button>`:'');
    return`<div class="inc stc" ${kindCss(x)}><div class="ih">${kindBadge(x)} <span class="mut">${dt(x.alarm_at)}</span><b>${esc(x.message)}</b>${fl}</div>
      <div class="kv"><span><small>Dauer</small>${Math.round((x.ended_at-x.alarm_at)/60)} min</span>${x.mode_name?`<span><small>Eingerückt</small>${esc(x.mode_name)}</span>`:''}</div>
      ${(B.log||(B.replay&&x.recorded)||aa)?`<div class="ia">${B.log||(B.replay&&x.recorded)?`<span class="bg">${B.log?`<button data-ml="${x.id}">Log</button>`:''}${B.replay&&x.recorded?`<button data-mr="${x.id}">Replay</button>`:''}</span>`:''}${aa?`<span class="bg stad"><span class="bl">After Action Review</span>${aa}</span>`:''}</div>`:''}</div>`};
  el.innerHTML=`<h2>Meine Einsätze</h2><div class="mut">Beendete Einsätze und Übungen, an denen du teilgenommen hast. ${forced?'Andere Personen erscheinen anonymisiert (z. B. «Einsatzkraft 3»), du selbst mit deinem Namen.':'Es werden alle Daten gezeigt, sofern sie nicht endgültig anonymisiert wurden.'} ${B.replay?'Ein Replay gibt es nur bei aufgezeichneten Einsätzen. ':''}${bAar?'Ein After Action Review gibt es nur, wenn es freigegeben und noch nicht anonymisiert wurde.':''}</div>
    <div id="myReach"></div><div id="myChk"></div><div id="myFb"></div><div id="myStat"></div><h3>Einsätze</h3>
    ${r.incidents.map(card).join('')||'<div class="mut">Noch keine beendeten Einsätze mit deiner Teilnahme.</div>'}`;
  renderMyPs();myFb($('#myFb'),F);myChk($('#myChk'),CK);myReach($('#myReach'),RE);
  const X=id=>r.incidents.find(x=>x.id==id);
  el.querySelectorAll('[data-ml]').forEach(b=>b.onclick=()=>{const x=X(b.dataset.ml);openLog(x.id,`Log (${kindOf(x).name}) – `+x.message,!!x.log_anon,forced||!!anyAn(x),x)});
  el.querySelectorAll('[data-mr]').forEach(b=>b.onclick=()=>openReplay(+b.dataset.mr));
  el.querySelectorAll('[data-mv]').forEach(b=>b.onclick=()=>aarShow(+b.dataset.mv,true));
  el.querySelectorAll('[data-mw]').forEach(b=>b.onclick=()=>aarDl(+b.dataset.mw,'docx','',true));
  el.querySelectorAll('[data-mp]').forEach(b=>b.onclick=()=>aarDl(+b.dataset.mp,'pdf','',true));
  el.querySelectorAll('[data-mc]').forEach(b=>b.onclick=()=>aarArchGet(+b.dataset.mc))}
// Erreichbarkeit (Issue #308): Hinweis, solange eine eigene App Probleme hat (z. B. letzten stillen Test nicht erhalten, Push aus), mit Weg zum persönlichen Testalarm (#218).
// Geprüft werden nur die Apps; ohne App ein ruhiger Hinweis.
function myReach(el,R){if(!el)return;if(!R){el.innerHTML='';return}
  const bad=R.devices.filter(d=>d.lvl!=='ok'),ta=NATIVE?'Prüfe es mit einem persönlichen Testalarm: in der App unter Profil → «Testalarm».':'Prüfe es mit einem persönlichen <a href="index.html#einstellungen">Testalarm</a> (Einsatz-App → Einstellungen).';
  const nx=R.drill_next?`<div class="mut">Nächster Probealarm: ${esc(new Date(R.drill_next*1000).toLocaleString(LOC,{weekday:'long',day:'numeric',month:'numeric',hour:'2-digit',minute:'2-digit'}))}</div>`:'';
  if(!R.devices.length){el.innerHTML=`<div class="rhint warn"><b>Keine App angemeldet.</b> Alarme kommen am zuverlässigsten über die App Swiftwater Rescue. Installiere sie auf dem Gerät, mit dem du alarmiert werden willst, melde dich an und erlaube Benachrichtigungen.</div>${nx}`;return}
  if(!bad.length){el.innerHTML=nx;return}
  el.innerHTML=`<div class="rhint${R.lvl==='ok'?' warn':''}"><b>${R.lvl==='ok'?'Nicht alle deine Apps sind erreichbar.':'Deine App erhält Alarme möglicherweise nicht.'}</b>
    <ul>${bad.map(d=>`<li><span translate="no">${esc(d.name||d.kind)}</span>${d.cur?' (diese App)':''}: ${d.why.filter(w=>w[0]!=='info').map(w=>esc(w[1])).join(', ')||'eingeschränkt'}</li>`).join('')}</ul><div>${ta}</div></div>${nx}`}
// Einstellung der Verwaltung: ob und wie Einsatzkräfte ihre Einsätze einsehen (my_runs), sofort gespeichert
async function loadMyS(){const el=$('#sMyS');let s;try{s=await api('settings')}catch(e){return secErr(el,'Einsicht für Einsatzkräfte',e)}
  el.innerHTML=`<h2>Einsicht für Einsatzkräfte</h2><div class="mut">Wer an einem Einsatz teilgenommen hat (angenommen, auch wenn später ausgetreten), sieht nach dem Einsatzende unter «Meine Einsätze» die unten gewählten Knöpfe. ${instH}</div><div data-inst>
    <label class="mut">Einsicht<select id="myS">${Object.entries(s.my_runs_opts).map(([k,v])=>`<option value="${k}" ${k===s.my_runs?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    <div class="mut">«Anonymisiert»: alle anderen Einsatzkräfte, Rettlinge und Externen erscheinen mit Bezeichnungen wie «Einsatzkraft 3», die Person selbst mit Namen. «Mit allen Daten»: wie in der Verwaltung, mit Umschalter «Anonym». Anonymisierte Einsätze (Auswertung → Anonymisierung) sind in jedem Fall nur noch anonym zu sehen, bei «Anzeige anonymisieren» die Person selbst weiterhin mit Namen.</div>
    ${s.my_runs==='off'?'':`<h3>Knöpfe in «Meine Einsätze»</h3><div class="myb">${Object.entries(s.my_btns_opts).map(([k,l])=>`<label class="chk"><input type="checkbox" data-myb="${k}" ${s.my_btns[k]?'checked':''}> ${esc(l)}</label>`).join('')}</div>
    <div class="mut">Ein Replay gibt es nur bei aufgezeichneten Einsätzen. Ein After Action Review gibt es nur, wenn es freigegeben und noch nicht anonymisiert ist. Ohne «Log» fehlt das Einsatzlog auch im Replay und im After Action Review. Word und PDF entstehen im Browser: Der Server kann sie nur sperren, wenn alle drei Knöpfe zum After Action Review aus sind.</div>`}`;
  el.querySelectorAll('[data-myb]').forEach(c=>c.onchange=()=>{c.disabled=true;api('settings/save',{my_btns:{[c.dataset.myb]:c.checked?1:0}}).then(()=>{toast('Gespeichert.','ok');loadMyS()}).catch(x=>{fail(x);loadMyS()})});
  $('#myS').onchange=e=>{const v=e.target.value;e.target.disabled=true;api('settings/save',{my_runs:v}).then(()=>{me.my_runs=v;toast('Gespeichert.','ok');loadMyS()}).catch(x=>{fail(x);loadMyS()})}}
/* ---------- Anonymisierung (Issue #54, konfigurierbar und mehrstufig seit #87) ---------- */
// Stufen (anon/cfg → steps): view = Anzeige anonymisieren (umkehrbar), replay/log = pseudonymisieren, texts = Personenangaben und Freitexte entfernen, track = Aufzeichnung löschen (endgültig).
// Je Stufe einstellbar: angeboten (on) und automatisch nach N Tagen ab Einsatzende, je Einsatztyp (leer = nie). Anwenden auch für viele Einsätze (anon/apply).
const anonTodoJ=(x,k)=>k==='view'?!x.view_anon:k==='voice'?!!x.voice_todo:k==='photos'?!!x.photo_todo:k==='replay'?!!x.recorded&&!x.rp_anon:k==='log'?!x.log_anon:k==='texts'?!x.txt_anon:k==='parts'?!x.part_anon:k==='track'?!!x.recorded:false;
const stRows=R=>{const h=R.filter(r=>r[1]).map(([l,c])=>`<small>${l}</small><div class="fl">${c}</div>`).join('');return h?`<div class="sts">${h}</div>`:''}; // Stand einer Karte: je Thema eine Zeile, Leeres fehlt
const anonChips=x=>[x.view_anon?'<span class="wip">Anzeige anonymisiert</span>':'',x.voice_anon?'<span>Sprachaufnahmen gelöscht</span>':'',x.photo_anon?'<span>Fotos gelöscht</span>':'',x.rp_anon?'<span>Replay anonymisiert</span>':'',x.log_anon?'<span>Protokoll anonymisiert</span>':'',x.txt_anon?'<span>Freitexte entfernt</span>':'',x.part_anon?'<span>Teilnahmen gelöst</span>':''].join('');
const anonDays=v=>v==null?'nie':v===0?'beim Einsatzende':v+(v===1?' Tag':' Tage')+' nach dem Einsatzende';
// Stufen auf Einsätze anwenden; endgültige erst nach Rückfrage mit der Anzahl betroffener Einsätze
async function anonApply(incs,steps,D){const fin=steps.filter(k=>D.steps.find(s=>s.key===k).final),nm=k=>D.steps.find(s=>s.key===k).name;
  const n=steps.map(k=>[k,incs.filter(x=>anonTodoJ(x,k)).length]).filter(([,c])=>c);
  if(!n.length){toast('Bei den gewählten Einsätzen ist mit diesen Stufen nichts mehr zu tun.','info');return false}
  if(!await ask(`${incs.length===1?'«'+incs[0].message+'»':incs.length+' Einsätze'} anonymisieren:\n\n${n.map(([k,c])=>'• '+nm(k)+(incs.length>1?` (${c} Einsätze)`:'')).join('\n')}${fin.length?'\n\n'+fin.filter(k=>n.some(([j])=>j===k)).map(nm).join(', ')+': lässt sich nicht rückgängig machen.':''}${n.some(([k])=>k!=='track')?'\n\nNicht freigegebene After Action Reviews sind danach nicht mehr möglich.':''}`))return false;
  const r=await api('anon/apply',{ids:incs.map(x=>x.id),steps});toast(`Anonymisiert: ${r.incidents} ${r.incidents===1?'Einsatz':'Einsätze'}`,'ok');return true}
let anonD=null,anonSel=new Set(),anonF=(()=>{try{return Object.assign({art:'all',per:'all',from:'',to:'',st:[]},JSON.parse(localStorage.getItem('sw_anf')||'{}'))}catch(e){return{art:'all',per:'all',from:'',to:'',st:[]}}})();
async function loadAnon(){const el=$('#sAnon');try{anonD=await api('anon/cfg')}catch(e){return secErr(el,'Anonymisierung',e)}
  const ok=new Set(anonD.incidents.map(x=>x.id));anonSel=new Set([...anonSel].filter(id=>ok.has(id)));renderAnon();aarArchSync()}
function renderAnon(){const el=$('#sAnon'),D=anonD,C=D.cfg,f=anonF,[a,b]=psRange(f),save=()=>{try{localStorage.setItem('sw_anf',JSON.stringify(anonF))}catch(_){}};
  const dt=t=>new Date(t*1000).toLocaleString(LOC,{day:'numeric',month:'numeric',year:'numeric',hour:'2-digit',minute:'2-digit'}),now=Date.now()/1000;
  const years=[...new Set(D.incidents.map(x=>new Date(x.alarm_at*1000).getFullYear()))].sort((x,y)=>y-x);
  const list=D.incidents.filter(x=>isArt(x,f.art)&&x.alarm_at>=a&&x.alarm_at<b),sel=D.incidents.filter(x=>anonSel.has(x.id));
  const on=D.steps.filter(s=>C[s.key].on),st=f.st.filter(k=>on.some(s=>s.key===k));
  const day=v=>`<input type="number" min="0" max="36500" step="1" inputmode="numeric" value="${v??''}" placeholder="nie">`;
  el.innerHTML=`<h2>Anonymisierung</h2>
    <div class="mut">Personendaten beendeter Einsätze lassen sich in Stufen anonymisieren: von Hand je Einsatz (Einsatzstatistik → «Anonymisieren»), unten für viele Einsätze auf einmal oder automatisch eine bestimmte Zeit nach dem Einsatzende. Nur «Anzeige anonymisieren» lässt sich aufheben, alle anderen Stufen sind endgültig. Ab der ersten Stufe (ausser «Aufzeichnung löschen») gibt es kein After Action Review mehr: Ein freigegebenes bleibt als gesichertes PDF, ein nicht freigegebenes ist nicht mehr möglich, auch automatisch. Die Statistik pro Person bleibt erhalten, ausser nach «Teilnahmen vom Konto lösen». Die im After Action Review erfassten Angaben bleiben unverändert. Ein freigegebenes Review wird vor der ersten Stufe (ausser «Aufzeichnung löschen») vollständig als PDF gesichert und ist ab dann nur noch so verfügbar: mit dem Recht «Gesicherte After Action Reviews abrufen», in «Meine Einsätze» nicht mehr. Ohne eigene Einstellung gelten die Vorgaben.</div>
    <div class="scard"><h3>Stufen</h3>
    <div id="anCfg">${D.steps.map((s,i)=>`<div class="inc anst ${s.final?'fin':''}" data-k="${s.key}"><div class="ansh"><div class="anst1"><span class="mut">Stufe ${i+1}</span><b>${esc(s.name)}</b><div class="fl">${s.final?'<span class="on">endgültig</span>':'<span class="rv">umkehrbar</span>'}</div></div><label class="chk"><input type="checkbox" class="anOn" ${C[s.key].on?'checked':''}> Angeboten</label></div>
      <div class="mut">${esc(s.descr)}${Object.keys(s.def||{}).length?' Vorgabe: '+D.kinds.filter(k=>s.def[k.id]!=null).map(k=>`${s.def[k.id]} Tage bei «${esc(k.name)}»`).join(', ')+'.':''}</div>
      <div class="ansr"><span class="mut">Automatisch nach dem Einsatzende:</span>
        ${D.kinds.map(k=>`<label class="mut">${day(C[s.key].days[k.id]).replace('<input',`<input class="anD" data-kk="${k.id}"`)}<span>Tage bei «${esc(k.name)}»</span></label>`).join('')}</div></div>`).join('')}</div>
    <div class="inc anst fin"><div class="ansh"><div class="anst1"><b>Einsatzarchiv vor dem Anonymisieren</b></div></div>
      <div class="mut">Vor der ersten endgültigen Stufe wird der Einsatz vollständig gesichert (alle Daten mit Namen, Standortverläufe und Sprachaufnahmen), auch bei automatischer Anonymisierung. Die Sicherung bleibt bis zum endgültigen Löschen des Einsatzes und lässt sich in der Einsatzstatistik mit «Archiv» exportieren${D.arch_perm?'':' (Recht «Einsatzarchiv exportieren»)'}. Ohne Sicherung keine Anonymisierung: Schlägt sie fehl, bleibt der Einsatz unverändert.</div>
      <div class="ansr">${D.kinds.map(k=>`<label class="chk"><input type="checkbox" class="anArc" data-kk="${k.id}" ${(D.arch||{})[k.id]!==0?'checked':''}> «${esc(k.name)}»</label>`).join('')}</div></div>
    ${sbar('anSave','Speichern','<button id="anDef">Vorgaben einsetzen</button>')}
    <div class="mut" style="font-size:.8rem">Leer = nie automatisch, 0 = beim Einsatzende. Automatisch angewendet wird nur, was angeboten ist; die Prüfung läuft höchstens alle 10 Minuten bei einem Aufruf der App. Mehrstufig z. B.: Anzeige nach 30 Tagen anonymisieren, Aufzeichnung nach 90 Tagen löschen, Protokoll nach einem Jahr pseudonymisieren. Einträge im Einsatzlog halten jede Stufe fest.</div>
    </div><h3>Mehrere Einsätze anonymisieren</h3>
    <div class="row psf"><label class="mut">Art<select id="anArt">${artOpts(D.incidents,f.art)}</select></label>
      <label class="mut">Zeitraum<select id="anPer"><option value="all">Gesamte Zeit</option>${years.map(y=>`<option value="${y}" ${String(y)===f.per?'selected':''}>${y}</option>`).join('')}<option value="custom" ${f.per==='custom'?'selected':''}>Von – bis …</option></select></label>
      ${f.per==='custom'?`<label class="mut">Von<input type="date" id="anFrom" value="${esc(f.from)}"></label><label class="mut">Bis<input type="date" id="anTo" value="${esc(f.to)}"></label>`:''}</div>
    <div class="row anbar"><button class="sec" id="anAll">Alle im Zeitraum wählen (${list.length})</button><button class="sec" id="anNone" ${anonSel.size?'':'disabled'}>Auswahl aufheben</button><span class="mut">${sel.length} gewählt</span></div>
    <div class="anlist">${list.map(x=>`<label class="inc anit" ${kindCss(x)}><input type="checkbox" data-i="${x.id}" ${anonSel.has(x.id)?'checked':''}><span><span class="ih">${kindBadge(x)} <span class="mut">${dt(x.alarm_at)} · beendet vor ${Math.max(0,Math.floor((now-x.ended_at)/86400))} Tagen · ${x.accepted} Teilnehmende</span><b>${esc(x.message)}</b></span><span class="fl">${x.recorded?'<span>● aufgezeichnet</span>':'<span>keine Aufzeichnung</span>'}${anonChips(x)}</span></span></label>`).join('')||'<div class="mut">Keine beendeten Einsätze im gewählten Zeitraum.</div>'}</div>
    <div class="anstp"><b>Stufen anwenden</b>${on.map(s=>{const c=sel.filter(x=>anonTodoJ(x,s.key)).length;return`<label class="chk"><input type="checkbox" class="anSt" value="${s.key}" ${st.includes(s.key)?'checked':''}> ${esc(s.name)} <span class="mut">${sel.length?`(${c} von ${sel.length} betroffen)`:''}${s.final?' · endgültig':''}</span></label>`}).join('')||'<div class="mut">Keine Stufe angeboten.</div>'}
      <div class="row"><button class="pri" id="anGo" ${sel.length&&st.length?'':'disabled'}>Anwenden</button>${C.view.on||sel.some(x=>x.view_anon)?`<button class="sec" id="anUndo" ${sel.some(x=>x.view_anon)?'':'disabled'}>Anonymisierte Anzeige aufheben (${sel.filter(x=>x.view_anon).length})</button>`:''}</div></div>`;
  const re=()=>{save();renderAnon()},set=(k,v)=>{anonF[k]=v;re()};
  $('#anArt').onchange=e=>set('art',e.target.value);$('#anPer').onchange=e=>set('per',e.target.value);
  if($('#anFrom')){$('#anFrom').onchange=e=>set('from',e.target.value);$('#anTo').onchange=e=>set('to',e.target.value)}
  $('#anAll').onclick=()=>{list.forEach(x=>anonSel.add(x.id));renderAnon()};$('#anNone').onclick=()=>{anonSel.clear();renderAnon()};
  el.querySelectorAll('[data-i]').forEach(c=>c.onchange=()=>{c.checked?anonSel.add(+c.dataset.i):anonSel.delete(+c.dataset.i);renderAnon()});
  el.querySelectorAll('.anSt').forEach(c=>c.onchange=()=>{anonF.st=[...el.querySelectorAll('.anSt:checked')].map(x=>x.value);re()});
  $('#anGo').onclick=async e=>{e.target.disabled=true;try{if(await anonApply(sel,st,D))anonSel.clear();await loadAnon()}catch(x){fail(x);renderAnon()}};
  if($('#anUndo'))$('#anUndo').onclick=async e=>{const l=sel.filter(x=>x.view_anon);if(!await ask(`Anonymisierte Anzeige bei ${l.length===1?'«'+l[0].message+'»':l.length+' Einsätzen'} aufheben?\n\nLog, Replay und After Action Review zeigen danach wieder Namen, soweit sie nicht endgültig anonymisiert sind.`))return;
    e.target.disabled=true;try{const r=await api('anon/undo',{ids:l.map(x=>x.id)});toast(`Aufgehoben: ${r.incidents} ${r.incidents===1?'Einsatz':'Einsätze'}`,'ok');await loadAnon()}catch(x){fail(x);renderAnon()}};
  $('#anDef').onclick=()=>{el.querySelectorAll('.anst[data-k]').forEach(d=>{const s=D.steps.find(x=>x.key===d.dataset.k);if(!s||!s.def)return;$('.anOn',d).checked=true;d.querySelectorAll('.anD').forEach(i=>{if(s.def[i.dataset.kk]!==undefined)i.value=s.def[i.dataset.kk]})});toast('Vorgaben eingesetzt, noch nicht gespeichert','info')};
  $('#anSave').onclick=async e=>{const cfg={},v=i=>i.value.trim();
    el.querySelectorAll('.anst[data-k]').forEach(d=>{const days={};d.querySelectorAll('.anD').forEach(i=>days[i.dataset.kk]=v(i));cfg[d.dataset.k]={on:$('.anOn',d).checked?1:0,days}});
    for(const c of Object.values(cfg))for(const t of Object.values(c.days))if(t!==''&&!(/^\d+$/.test(t)&&+t<=36500))return toast('Tage: ganze Zahl von 0 bis 36500 oder leer (nie).','err');
    // Rückfrage, wenn eine neue oder kürzere Frist schon bestehende Einsätze betrifft (Anwendung bei der nächsten Prüfung)
    const hit=D.steps.map(s=>{const c=cfg[s.key];if(!c.on)return null;const n=D.incidents.filter(x=>{const d=c.days[x.kind_id];return d!==undefined&&d!==''&&x.ended_at<=now-+d*86400&&anonTodoJ(x,s.key)}).length;return n?`• ${s.name}: ${n} ${n===1?'Einsatz':'Einsätze'}${s.final?' (endgültig)':''}`:null}).filter(Boolean);
    if(hit.length&&!await ask('Mit diesen Fristen werden bei der nächsten Prüfung (innert weniger Minuten) automatisch anonymisiert:\n\n'+hit.join('\n')+'\n\nSpeichern?'))return;
    const arch={};el.querySelectorAll('.anArc').forEach(i=>arch[i.dataset.kk]=i.checked?1:0); // Einsatzarchiv je Einsatztyp (Issue #250)
    e.target.disabled=true;try{await api('anon/cfg/save',{cfg,arch});toast('Gespeichert','ok');await loadAnon()}catch(x){fail(x);e.target.disabled=false}}}
// einzelner Einsatz aus der Einsatzstatistik: angebotene Stufen mit Stand, endgültige nach Rückfrage
async function anonDlg(x){let D;try{D=await api('anon/cfg')}catch(e){return fail(e)}const i=D.incidents.find(y=>y.id===x.id);if(!i)return toast('Nur beendete Einsätze lassen sich anonymisieren.','err');
  const norec=k=>(k==='replay'||k==='track')&&!i.recorded&&!i.rec_del||k==='voice'&&!i.voice_todo&&!i.voice_anon||k==='photos'&&!i.photo_todo&&!i.photo_anon,done=k=>!anonTodoJ(i,k)&&!norec(k),why=k=>norec(k)?(k==='voice'?' (keine Aufnahmen)':k==='photos'?' (keine Fotos)':' (keine Aufzeichnung)'):k==='replay'&&done(k)&&!i.recorded?' (Aufzeichnung gelöscht)':done(k)?' (bereits erledigt)':''; // nie aufgezeichnet: nichts zu tun, also nicht erledigt
  const steps=D.steps.filter(s=>D.cfg[s.key].on);
  const dA=dlg('Anonymisieren',`<div class="mut">«${esc(i.message)}»</div>${anonChips(i)?`<div class="fl" style="margin:.4rem 0">${anonChips(i)}</div>`:''}
    ${x.aar_st===1?'<div class="mut" style="font-size:.85rem">Das freigegebene After Action Review wird vorher vollständig als PDF gesichert und ist danach nur noch als dieses PDF verfügbar, auch wenn die Stufe wieder aufgehoben wird. «Aufzeichnung löschen» allein ist davon ausgenommen.</div>':x.aar_seal||x.aar_lock?'':'<div class="mut" style="font-size:.85rem">Danach ist kein After Action Review mehr möglich, auch bereits Erfasstes ist nicht mehr abrufbar. Nur «Aufzeichnung löschen» ist davon ausgenommen.</div>'}
    ${steps.map(s=>`<label class="anit"><input type="checkbox" class="anS" value="${s.key}" ${done(s.key)?'checked disabled':norec(s.key)?'disabled':''}><span><b style="display:inline">${esc(s.name)}</b>${why(s.key)}${s.final?' · <span class="mut">endgültig</span>':''}<span class="mut" style="display:block;font-size:.85rem">${esc(s.descr)}${D.cfg[s.key][i.is_exercise?'ex':'real']!=null?` Automatisch ${anonDays(D.cfg[s.key][i.is_exercise?'ex':'real'])}.`:''}</span></span></label>`).join('')||'<div class="mut">Keine Stufe angeboten (Verwaltung → Auswertung → Anonymisierung).</div>'}
    ${i.view_anon?'<div class="row"><button class="sec" id="anU">Anonymisierte Anzeige aufheben</button></div>':''}`,
    async d=>{const st=[...d.querySelectorAll('.anS:checked:not(:disabled)')].map(c=>c.value);if(!st.length)throw new Error('Bitte mindestens eine Stufe wählen.');
      if(!await anonApply([i],st,D))throw new Error('Abgebrochen.');loadStats()},'Anwenden');
  dA.firstElementChild.classList.add('anond');
  const u=$('#anU');if(u)u.onclick=async()=>{if(!await ask('Anonymisierte Anzeige aufheben? Log, Replay und After Action Review zeigen danach wieder Namen, soweit sie nicht endgültig anonymisiert sind. Ein bereits gesichertes After Action Review bleibt nur als PDF verfügbar.'))return;
    try{await api('anon/undo',{ids:[i.id]});toast('Aufgehoben','ok');u.closest('.dlg').remove();loadStats()}catch(e){fail(e)}}}
