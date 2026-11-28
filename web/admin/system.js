// Verwaltung: Applikationslog und Versionen (Issue #139, #175). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Technisches Applikationslog (Issue #139) ---------- */
// Neueste zuerst, Filter Stufe/Bereich/Text pro Gerät gemerkt (sw_alf), «Automatisch aktualisieren» holt alle 10 s nur die neuen (after), «Ältere laden» blättert (before).
let alF=(()=>{try{return JSON.parse(localStorage.getItem('sw_alf')||'{}')||{}}catch(e){return{}}})(),alD=null,alT=null,alOpen=new Set();
const alSave=()=>{try{localStorage.setItem('sw_alf',JSON.stringify(alF))}catch(e){}};
const alQ=(x={})=>({lvl:alF.lvl||'',cat:alF.cat||'',q:alF.q||'',...x});
const alDt=t=>new Date(t*1000).toLocaleString(LOC,{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit'});
async function loadAppLog(){const el=$('#sAL');clearInterval(alT);alT=null;
  try{alD=await api('applog',alQ())}catch(e){return secErr(el,'Applikationslog',e)}
  alOpen=new Set();renderAL();alAuto()}
function alAuto(){clearInterval(alT);alT=null;if(!alF.auto)return;
  alT=setInterval(async()=>{const el=$('#sAL');if(!el||el.hidden||!alD){clearInterval(alT);alT=null;return}
    try{const r=await api('applog',alQ({after:alD.rows.length?alD.rows[0].id:0}));alD.day=r.day;if(r.rows.length){alD.rows=r.rows.concat(alD.rows);renderAL(true)}else alDay()}catch(e){}},10000)}
const alDay=()=>{const d=$('#alDay');if(d)d.innerHTML=`<span class="alc e">${alD.day.err} Fehler</span><span class="alc w">${alD.day.warn} Warnungen</span><span class="alc i">${alD.day.info} Ereignisse</span><span class="mut">in den letzten 24 Stunden</span>`};
const alCtx=c=>c==null?'':esc(JSON.stringify(c,null,2));
function alRow(r){const o=alOpen.has(r.id),has=r.ctx!=null;
  return `<div class="alr ${r.lvl}${o?' open':''}" data-al="${r.id}"><span class="alt">${alDt(r.at)}</span><span class="alv">${esc(alD.lvls[r.lvl]||r.lvl)}</span><span class="alk">${esc(alD.cats[r.cat]||r.cat)}</span>
    <span class="alm">${esc(r.msg)}${has?' <span class="mut">▾</span>':''}</span><span class="alu mut">${r.user_id?esc(r.uname||'Person '+r.user_id):'–'}${r.route?' · '+esc(r.route):''}</span>${o&&has?`<pre class="alx">${alCtx(r.ctx)}</pre>`:''}</div>`}
function alCsv(){const q=v=>'"'+String(v==null?'':v).replace(/"/g,'""')+'"';
  const l=[['Zeit','Stufe','Bereich','Meldung','Person','Route','Angaben']].concat(alD.rows.map(r=>[alDt(r.at),alD.lvls[r.lvl]||r.lvl,alD.cats[r.cat]||r.cat,r.msg,r.uname||(r.user_id||''),r.route||'',r.ctx==null?'':JSON.stringify(r.ctx)]));
  saveBlob(new Blob(['﻿'+l.map(x=>x.map(q).join(';')).join('\r\n')],{type:'text/csv;charset=utf-8'}),'applikationslog.csv')}
function renderAL(keep){const el=$('#sAL'),D=alD;
  if(keep&&$('#alL')){$('#alL').innerHTML=D.rows.map(alRow).join('')||'<div class="mut">Keine Einträge.</div>';alDay();return}
  el.innerHTML=`<h2>Applikationslog</h2><div class="mut">Technisches Protokoll des Servers und der Geräte: Ereignisse (Anmeldungen, Einsätze starten und beenden, geänderte Benutzer und Einstellungen), Warnungen (z. B. Datenquellen ohne Antwort, abgelehnte Push-Nachrichten, fehlgeschlagene Anmeldungen) und Fehler (Serverfehler, Skriptfehler im Browser). Für die Fehlersuche, nicht fürs Einsatzlog; ohne Passwörter, Schlüssel und Einsatzinhalte. Einträge werden nach ${D.days} Tagen gelöscht.</div>
    <div class="row" id="alDay"></div>
    <div class="row alf"><select id="alLv" aria-label="Stufe"><option value="">Alle Stufen</option><option value="warn">Warnungen und Fehler</option><option value="err">Nur Fehler</option><option value="info">Nur Ereignisse</option></select>
      <select id="alCa" aria-label="Bereich"><option value="">Alle Bereiche</option>${Object.entries(D.cats).map(([k,v])=>`<option value="${k}">${esc(v)}</option>`).join('')}</select>
      <input id="alQ" type="search" placeholder="Suchen (Meldung, Angaben, Route, Person)" value="${esc(alF.q||'')}">
      <label class="alau"><input type="checkbox" id="alAu"${alF.auto?' checked':''}> Automatisch aktualisieren</label><button id="alRe">Aktualisieren</button><button id="alEx" title="Angezeigte Einträge als CSV">CSV</button></div>
    <div id="alL" class="all">${D.rows.map(alRow).join('')||'<div class="mut">Keine Einträge.</div>'}</div>
    <div class="row"${D.more?'':' hidden'} id="alMoW"><button id="alMo">Ältere laden</button></div>
    <h3>Aufbewahrung</h3><div class="row alf"><label>Einträge löschen nach <input id="alDays" type="number" min="1" max="365" value="${D.days}" style="width:5.5rem"> Tagen <span class="mut">(1–365, Standard 30)</span></label><button id="alDs" class="pri">Speichern</button></div>`;
  alDay();$('#alLv').value=alF.lvl||'';$('#alCa').value=alF.cat||'';
  const set=(k,v)=>{alF[k]=v;alSave();loadAppLog()};
  $('#alLv').onchange=e=>set('lvl',e.target.value);$('#alCa').onchange=e=>set('cat',e.target.value);
  let qt;$('#alQ').oninput=e=>{clearTimeout(qt);qt=setTimeout(()=>set('q',e.target.value.trim()),400)};
  $('#alAu').onchange=e=>{alF.auto=e.target.checked?1:0;alSave();alAuto()};$('#alRe').onclick=loadAppLog;$('#alEx').onclick=alCsv;
  $('#alL').onclick=e=>{const r=e.target.closest('[data-al]');if(!r||getSelection().toString())return;const id=+r.dataset.al,x=D.rows.find(y=>y.id===id);if(!x||x.ctx==null)return;
    alOpen.has(id)?alOpen.delete(id):alOpen.add(id);r.outerHTML=alRow(x)};
  $('#alMo').onclick=async()=>{const b=$('#alMo');b.disabled=true;try{const r=await api('applog',alQ({before:D.rows[D.rows.length-1].id}));D.rows=D.rows.concat(r.rows);D.more=r.more;renderAL(true);$('#alMoW').hidden=!r.more}catch(e){fail(e)}b.disabled=false};
  $('#alDs').onclick=()=>api('settings/save',{applog_days:+$('#alDays').value}).then(()=>{toast('Gespeichert','ok');loadAppLog()}).catch(fail)}
/* ---------- Versionen (Issue #175) ---------- */
// Ausgelieferter Stand des Servers (api/data/version.json, deploy.ps1), Mindestversion der App (app_min: nur Hinweis «Bitte App aktualisieren», nie gesperrt)
// und die Gerätesitzungen der Apps aktiver Personen mit ihrer Version (aus der Anmeldung bzw. dem Header X-App-Version; ältere Apps melden keine)
const VPF={android:'Android',ios:'iOS'};
async function loadVer(){const el=$('#sVer');let D;try{D=await api('versions')}catch(e){return secErr(el,'Versionen',e)}
  const sv=D.server,base=a=>(a.app_ver||'').split('+')[0],old=a=>!!(D.app_min&&a.app_ver&&verCmp(a.app_ver,D.app_min)<0);
  const g=new Map();D.apps.forEach(a=>{const k=(a.platform||'')+'|'+base(a),x=g.get(k)||{pf:a.platform||'',v:base(a),old:old(a),n:0,ppl:new Set(),last:0};x.n++;x.ppl.add(a.user_id);x.last=Math.max(x.last,a.last_seen);g.set(k,x)});
  const gs=[...g.values()].sort((a,b)=>verCmp(b.v||'0',a.v||'0')||a.pf.localeCompare(b.pf)),vt=v=>v?esc(v):'<span class="mut">unbekannt (ältere App)</span>';
  const nOld=D.apps.filter(old).length;
  el.innerHTML=`<h2>Versionen</h2><div class="mut">Web-App, Server und App haben eine gemeinsame Version (MAJOR.MINOR.PATCH, vor dem Produktivstart 0.x). Ein Release entsteht auf GitHub mit dem Workflow «Release» (Tag vX.Y.Z); dazwischen zeigen Test und DEV den Abstand zum letzten Release und den Commit, z. B. 0.1.0+12.abc1234.</div>
    <h3>Server</h3><div class="tw"><table><tbody>${[['Version',esc(sv.full)],['Release',esc(sv.version)],['Commit',esc(sv.commit||'–')],['System',esc(sv.env_name+(sv.pr?' · PR '+sv.pr:''))],['Ausgeliefert',sv.at?esc(alDt(sv.at)):'–'],['API-Stufe',String(D.api)]].map(([k,v])=>`<tr><th>${k}</th><td>${v}</td></tr>`).join('')}</tbody></table></div>
    <div class="row"><button id="vChg">Was ist neu</button></div>
    <h3>Mindestversion der App</h3><div class="mut">Ältere Apps zeigen den Hinweis «Bitte App aktualisieren». Alarmierung und Einsatz funktionieren weiter, gesperrt wird nie. Leer = kein Hinweis.</div>
    <div class="row"><input id="vMin" placeholder="z. B. ${esc(sv.version)}" value="${esc(D.app_min)}" style="width:9rem" aria-label="Mindestversion der App"><button id="vMinS" class="pri">Speichern</button>${D.app_min?`<span class="mut">${nOld} von ${D.apps.length} Gerätesitzungen darunter</span>`:''}</div>
    <h3>Angemeldete Apps</h3>${gs.length?`<div class="tw"><table><thead><tr><th>Plattform</th><th>Version</th><th>Geräte</th><th>Personen</th><th>Zuletzt</th></tr></thead><tbody>${gs.map(x=>`<tr${x.old?' class="vold"':''}><td>${esc(VPF[x.pf]||x.pf||'–')}</td><td>${vt(x.v)}${x.old?' <b>veraltet</b>':''}</td><td>${x.n}</td><td>${x.ppl.size}</td><td>${esc(alDt(x.last))}</td></tr>`).join('')}</tbody></table></div>
    <details><summary>Alle Gerätesitzungen (${D.apps.length})</summary><div class="tw"><table><thead><tr><th>Person</th><th>Gerät</th><th>Plattform</th><th>Version</th><th>Zuletzt</th></tr></thead><tbody>${D.apps.map(a=>`<tr${old(a)?' class="vold"':''}><td>${nmG(a.name,a.user_id)}</td><td>${esc(a.device)}</td><td>${esc(VPF[a.platform]||a.platform||'–')}</td><td>${vt(a.app_ver)}</td><td>${esc(alDt(a.last_seen))}</td></tr>`).join('')}</tbody></table></div></details>`:'<div class="mut">Keine App angemeldet.</div>'}`;
  $('#vChg').onclick=()=>changesDlg();
  $('#vMinS').onclick=()=>api('settings/save',{app_min:$('#vMin').value.trim()}).then(()=>{toast('Gespeichert','ok');loadVer()}).catch(fail)}
