// Einsatz-App: Offline, Web-Push und Installation (Issue #67). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Offline (Issue #67) ---------- */
// Letzter Stand pro Gerät in localStorage: sw_last = {at, uid, st (mit allen Nachrichten)}, sw_boot = {uid, me, roles, modes}. Ohne Verbindung zeigt die App
// diesen Stand mit einem Hinweis oben (Zeitpunkt der letzten Verbindung) und versucht es bei jedem Polling weiter. Aktionen schlagen offline fehl (Meldung in fail).
let bootOff=false,offAt=null;
const lsGet=k=>{try{return JSON.parse(localStorage.getItem(k)||'null')}catch(e){return null}},lsSet=(k,v)=>{try{localStorage.setItem(k,JSON.stringify(v))}catch(e){}};
function saveLast(){if(me&&st)lsSet('sw_last',{at:Date.now(),uid:me.id,st:{...st,messages:msgData}})}
function setOffline(on){const b=$('#offline');if(!b)return;document.body.classList.toggle('off',on);if(!on){b.hidden=true;offAt=null;return}
  const l=lsGet('sw_last');offAt=offAt||(l&&me&&l.uid===me.id?l.at:Date.now());const m=Math.round((Date.now()-offAt)/60000);
  b.textContent=`⚠ Offline – letzter Stand von ${new Date(offAt).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'})}${m?` (vor ${m} min)`:''}. Wird aktualisiert, sobald die Verbindung zurück ist.`;b.hidden=false;
  document.body.style.setProperty('--offH',b.offsetHeight+'px')}
// Start ohne Verbindung: gemerkte Anmeldung und letzten Stand anzeigen (nur derselben Person)
function bootOffline(){const b=lsGet('sw_boot'),l=lsGet('sw_last');if(!b||!b.me)return false;me=b.me;roles=b.roles||[];modes=b.modes||[];bootOff=true;shell();
  if(l&&l.uid===me.id&&l.st){st=l.st;msgData=st.messages||[];msgInit=true;lastMsg=msgData.reduce((a,m)=>Math.max(a,m.id),0);lastIncId=st.incident?st.incident.id:null}
  setOffline(true);paint();draw();timer=setInterval(poll,4000);return true}
/* ---------- Web-Push und Installation (Issue #67) ---------- */
// Push: pro Gerät ein Abonnement beim Push-Dienst des Browsers, beim Server unter der angemeldeten Person (push/subscribe). Der Server sendet Alarm, Nachrichten an einen selbst
// und Einsatzende, auch wenn die App geschlossen ist. iPhone/iPad: nur als installierte App (Home-Bildschirm, ab iOS 16.4).
let pushSt='?',instEv=null;
const pushCan=()=>'serviceWorker'in navigator&&'PushManager'in window&&'Notification'in window;
const isIos=/iPad|iPhone|iPod/.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1),standalone=matchMedia('(display-mode: standalone)').matches||navigator.standalone;
async function pushSub(){try{const r=await navigator.serviceWorker.getRegistration();return r?await r.pushManager.getSubscription():null}catch(e){return null}}
// Zustand prüfen und ein bestehendes Abonnement dem Server melden (z. B. nach Anmeldung einer anderen Person auf diesem Gerät)
async function pushSync(){if(NATIVE){pushSt='native';return}if(DEMO){pushSt='demo';return} // Demo-Modus (Issue #74): kein Push // in der App-Hülle (Issue #108): Push kommt über die App
  if(!pushCan()){pushSt='no';return}if(Notification.permission==='denied'){pushSt='denied';return}
  const sub=await pushSub();pushSt=sub?'on':'off';if(sub)api('push/subscribe',sub.toJSON()).catch(()=>{})}
async function pushOn(){try{if(await Notification.requestPermission()!=='granted'){pushSt=Notification.permission==='denied'?'denied':'off';return draw()}
    const k=await api('push/key');if(!k.enabled)throw new Error('Push ist auf diesem Server nicht verfügbar.');
    const r=await navigator.serviceWorker.ready,raw=atob(k.key.replace(/-/g,'+').replace(/_/g,'/'));
    const sub=await r.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:Uint8Array.from(raw,c=>c.charCodeAt(0))});
    await api('push/subscribe',sub.toJSON());pushSt='on'}catch(e){fail(e)}draw()}
async function pushOff(quiet){const sub=await pushSub();if(!sub)return;try{await api('push/unsubscribe',{endpoint:sub.endpoint})}catch(e){}try{await sub.unsubscribe()}catch(e){}pushSt='off';if(!quiet)draw()}
function pushHtml(){if(NATIVE)return'<h5>Benachrichtigungen</h5><div class="mut">Benachrichtigungen kommen über die App. Ein- und ausschalten in den Einstellungen der App bzw. des Geräts.</div>';
  const t={on:'<b>Aktiv</b> auf diesem Gerät: Alarme, Nachrichten an dich und Einsatzende kommen auch bei geschlossener App.',off:'Aus. Ohne Push erfährst du von Alarmen nur, solange die App offen ist.',
    denied:'Vom Browser blockiert. Benachrichtigungen in den Einstellungen des Browsers bzw. Geräts für diese Seite erlauben.',
    demo:'Im Demo-Modus gibt es keine Push-Benachrichtigungen. Alarme und Nachrichten erscheinen, solange die App offen ist.',no:isIos&&!standalone?'Auf dem iPhone/iPad zuerst über «Teilen → Zum Home-Bildschirm» installieren und die App von dort öffnen (ab iOS 16.4).':'Dieser Browser unterstützt keine Push-Benachrichtigungen.','?':'Wird geprüft …'}[pushSt];
  return`<h5>Push-Benachrichtigungen</h5><div class="mut">${t}</div><div class="pbtns">${pushSt==='off'?'<button id="bPushOn" class="pri">Push einschalten</button>':pushSt==='on'?'<button id="bPushOff">Push ausschalten</button>':''}${instEv?'<button id="bInst">App installieren</button>':''}</div>`
    +(!standalone&&!instEv&&isIos?'<div class="mut">Installieren: «Teilen → Zum Home-Bildschirm».</div>':'')}
// Hinweis zuoberst im Menü, solange Push auf diesem Gerät aus ist: sonst merkt man erst beim verpassten Alarm, dass man es in den Einstellungen einschalten muss
function pushNag(){if(NATIVE)return'';let later=0;try{later=+localStorage.getItem('sw_pushlater')||0}catch(e){}if(Date.now()-later<7*864e5)return'';
  const t=pushSt==='off'?'Push ist auf diesem Gerät aus: Alarme kommen nur, solange die App offen ist.':pushSt==='no'&&isIos&&!standalone?'Für Alarme bei geschlossener App: «Teilen → Zum Home-Bildschirm», dann die App von dort öffnen und Push einschalten.':'';
  return t?`<div class="pushNag"><span>${t}</span><span class="row" style="margin:0">${pushSt==='off'?'<button id="bPushNag" class="pri">Push einschalten</button>':''}<button id="bPushLater">Später</button></span></div>`:''}
function bindPush(){if($('#bPushOn'))$('#bPushOn').onclick=pushOn;if($('#bPushNag'))$('#bPushNag').onclick=pushOn;if($('#bPushLater'))$('#bPushLater').onclick=()=>{try{localStorage.setItem('sw_pushlater',Date.now())}catch(e){}draw()};if($('#bPushOff'))$('#bPushOff').onclick=()=>pushOff();if($('#bInst'))$('#bInst').onclick=async()=>{const e=instEv;instEv=null;e.prompt();await e.userChoice.catch(()=>{});draw()}}
window.addEventListener('beforeinstallprompt',e=>{e.preventDefault();if(NATIVE)return;instEv=e;if(me)draw()}); // eigener Knopf «App installieren» in den Einstellungen
window.addEventListener('appinstalled',()=>{instEv=null;if(me)draw()});
if('serviceWorker'in navigator)navigator.serviceWorker.register('sw.js').catch(e=>console.warn('Service Worker',e));
