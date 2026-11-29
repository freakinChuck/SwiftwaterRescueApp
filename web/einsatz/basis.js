// Einsatz-App: Konfiguration, Helfer und Alarm. Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Konfiguration ---------- */
// Kartenanbieter (MAP_PROVIDERS, DEFAULT_BASE) in common.js, gemeinsam mit dem Replay der Verwaltung
// Gewässernetz (OpenStreetMap via Overpass). Austauschbar: Funktion loadNet() liefert Wege als {id,nodes[],geometry[{lat,lon}]} in Fliessrichtung.
// BANK_M (Ufergebiet) und SNAP_M (max. Distanz PLS zum Gewässer) in common.js
const WATER_M=80;  // Standort so nahe an der Gewässerachse gilt als «auf dem Gewässer» (Boot); zählt im Einsatzlog nicht als Fahrt
// Einrückoptionen kommen vom Server (Verwaltung → Einrückoptionen); share_location=0: Standort wird nicht geteilt
let modes=[];
const modeOf=k=>modes.find(x=>x.code===k)||{code:k,name:k,share_location:1,active:0,lead_rights:0,counts:1},shares=k=>!!modeOf(k).share_location;
const leadMode=k=>!!modeOf(k).lead_rights; // Rechte der Einsatzleitung ohne Spezialrolle (z. B. Koordinator KP Rück)
// Einrückoptionen und Spezialrollen der Kategorie des laufenden Einsatzes (Primär/Sekundär, Feedback zu #164); Nachschlagen per ID weiterhin über alle
// Kategorie: 0 Primäreinsatz, 1 Sekundäreinsatz (ohne Alarm), 2 Freies Ereignis
const incCat=()=>(st&&st.incident&&st.incident.kind&&st.incident.kind.sec)||0,iModes=()=>modes.filter(x=>(x.sec||0)===incCat()),iRoles=()=>roles.filter(r=>(r.sec||0)===incCat());
const roleSel=(id,cur,attr)=>`<select ${attr}><option value="">Keine Spezialrolle</option>${iRoles().map(r=>`<option value="${r.id}" ${r.id==cur?'selected':''}>${esc(r.name)}</option>`).join('')}</select>`;
/* ---------- Helfer ($, esc, api, fail, fmtT, fmtC in common.js) ---------- */
// Koordinaten im gewählten System: eigene Wahl (Einstellungen) oder Standard der Verwaltung
const csys=()=>(me&&(me.coord_sys||me.coord_default))||'lv95',fc=(lat,lon)=>fmtC(lat,lon,csys());
// mit Trennzeichen, leer wenn ausgeblendet (persönliche Einstellung «Keine Koordinaten anzeigen», coord_sys none)
const fcs=(lat,lon,pre=' · ',post='')=>{const t=fc(lat,lon);return t?pre+t+post:''};
let msgData=[],msgInit=false,areaShape=null,areaLogged={},creating=false,locStatus='',lastPos=null,herePos=null,hereErr='',manual=false,hb=null,me=null,roles=[],st=null,map,layers={},lastMsg=0,lastIncId=null,lastEnded=null,watchId=null,lastSent=0,fitted=null;
onUnauth=()=>render();
/* ---------- Alarm ---------- */
let actx;function tone(f,ms){try{actx=actx||new(window.AudioContext||webkitAudioContext)();const o=actx.createOscillator();o.frequency.value=f;o.connect(actx.destination);o.start();o.stop(actx.currentTime+ms/1000)}catch(e){}}
function ping(){tone(660,250);navigator.vibrate&&navigator.vibrate(200)}
function alarmTone(){[0,600,1200].forEach(t=>setTimeout(()=>tone(880,400),t));navigator.vibrate&&navigator.vibrate([300,100,300,100,300])}
// Alarmstufe des Einsatztyps (Issue #90, ALARM_LEVELS). Im Web kein Vollbild mehr (Feedback zu #108): crit/high rote Benachrichtigung, bleibt bis zum Antippen (crit dreifacher, high einfacher Ton),
// normal Hinweis mit kurzem Ton, low Hinweis still, none nichts. Nachrichten und Einsatzende mit eigener Stufe je Einsatztyp (msg_level, end_level, Issue #168). Antippen eines Alarms oder einer Nachricht im Einsatz zeigt das Einsatzgebiet (focusArea).
// Issue #226: Alarm eines Einsatzes (i:) und Testalarm (t:) erscheinen bei jeder Stufe als rote Benachrichtigung mit den Einrückoptionen, auch bei none (dann nur in der App, ohne Ton und Systemmeldung);
// Ton und Systemmeldung folgen weiter der Stufe.
function notify(t,b,key,lvl){const ia=!!key&&/^[it]:/.test(key);if(lvl==='none'&&!ia)return false;if(key){if(ackGet().includes(key))return false;ackAdd(key)}const al=ia||lvl==='crit'||lvl==='high';
  const d=document.createElement('div');d.className='toast'+(al?' al':'');d.setAttribute('role',al?'alert':'status');d.innerHTML=`<b>${esc(t)}</b><div>${esc(b)}</div>`;
  const ai=al&&key&&/^i:(\d+)$/.exec(key);if(ai)d.insertAdjacentHTML('beforeend',`<div class="alj" data-alinc="${ai[1]}"></div>`); // Annehmen direkt im Alarm (alJoinSync)
  d.onclick=()=>{d.remove();if(key&&/^[imk]:/.test(key))focusArea()};$('#toasts').appendChild(d);if(!al)setTimeout(()=>d.remove(),20000);if(ai)setTimeout(alJoinSync);
  if(lvl==='crit')alarmTone();else if(lvl!=='low'&&lvl!=='none')ping();
  if(lvl!=='none')sysNote(t,b,key,lvl==='crit'||lvl==='high',lvl==='low');return true}
// Alarm-Benachrichtigung: Einrückoptionen zum Annehmen, solange der Einsatz angezeigt wird und man nicht teilnimmt (nicht für die Übungsleitung);
// wie die Karte «Teilnahme» (join), Antippen daneben quittiert wie bisher. Bei jedem paint() nachgeführt, weil notify vor dem neuen Stand läuft.
function alJoinSync(){document.querySelectorAll('#toasts .alj').forEach(e=>{const i=st&&st.incident,ok=i&&i.id==e.dataset.alinc&&!(st.me&&!st.me.left_at&&st.me.mode!=='declined')&&!st.ex_lead&&!st.blocked,
    ms=ok?iModes().filter(x=>x.active):[],k=ms.map(x=>x.code).join();if(e.dataset.k===k)return;e.dataset.k=k;
  e.innerHTML=ms.map(x=>`<button class="btn" data-almode="${esc(x.code)}">Annehmen: ${esc(x.name)}${x.share_location?'':' (ohne Standort)'}</button>`).join('');
  e.querySelectorAll('[data-almode]').forEach(b=>b.onclick=ev=>{ev.stopPropagation();e.closest('.toast').remove();join(b.dataset.almode)})})}
const ackGet=()=>{try{return JSON.parse(localStorage.getItem('sw_acked')||'[]')}catch(e){return[]}};
function ackAdd(k){try{const a=ackGet();if(!a.includes(k)){a.push(k);localStorage.setItem('sw_acked',JSON.stringify(a.slice(-300)))}}catch(e){}swNative('swAck',k)} // native App: ihre Meldung dazu schliessen
// Systembenachrichtigung über den Service Worker (Issue #67), mit demselben tag wie die Push-Nachricht des Servers: ersetzt sie statt sie zu verdoppeln
function sysNote(t,b,tag,crit,silent){if(!('Notification'in window)||Notification.permission!=='granted')return;if(DEMO){t='DEMO – '+t;tag=tag&&'demo:'+tag} // Demo-Modus (Issue #74): als Demo erkennbar, eigener tag (ersetzt keine echte Meldung)
  const o={body:b,tag:tag||undefined,requireInteraction:!!crit,silent:!!silent,icon:'img/icon-192.png'};
  (navigator.serviceWorker?navigator.serviceWorker.getRegistration():Promise.resolve(null)).then(r=>r?r.showNotification(t,o):new Notification(t,o)).catch(()=>{try{new Notification(t,o)}catch(e){}})}
// Einsatzende (Issue #174): Systemmeldungen des Einsatzes (Alarm, Nachrichten, Durchsagen) schliessen, wie der Service Worker beim Push «beendet»
// Meldungen des beendeten Einsatzes schliessen: Alarm i:<id>, entfernt k:<id>:…; Nachrichten (m:) und Durchsagen (v:) tragen keinen Einsatz und gehen mit (Issue #167)
function incNotesClose(id){if(!navigator.serviceWorker)return;const re=new RegExp('^(i:'+id+'$|k:'+id+':|[mv]:)');navigator.serviceWorker.getRegistration().then(r=>r&&r.getNotifications()).then(ns=>(ns||[]).forEach(n=>{if(re.test(n.tag||''))n.close()})).catch(()=>{})}
