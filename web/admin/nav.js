// Verwaltung: Navigation, Konto-Menü und einheitliche Bausteine (Issue #32, #95, #128). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* Verwaltung: jede Person sieht die Bereiche, für die eine ihrer Benutzerrollen das Recht hat (Issue #63, NAV_PERM). Die API prüft die Berechtigung bei jedem Aufruf.
   Alle anderen sehen nur «Meine Einsätze» (Issue #61, Log und Replay der eigenen beendeten Einsätze), sofern die Verwaltung das nicht ausgeschaltet hat (my_runs). */
let me=null,users=[],roles=[],uroles=null;
onUnauth=()=>start();
// Benutzerrollen (Issue #63): mehrere je Person, Rechte = alle Rechte aller Rollen. Vergeben/entziehen nur Rollen, deren Rechte man selbst hat (prüft auch der Server)
const UR=id=>(uroles&&uroles.roles.find(r=>r.id===id))||{name:'?',perms:[]};
const ROLE_LABEL=u=>u.uroles.length?u.uroles.map(id=>esc(UR(id).name)).join(', '):'<span class="mut">keine</span>';
const urOk=r=>r.perms.every(can);
// Rollenauswahl: je Rolle eine Karte zum Antippen (aria-pressed) mit den enthaltenen Rechten
const urPermTxt=r=>r.sys==='admin'?'Alle Rechte, auch künftige':r.perms.map(k=>(uroles.perms.find(p=>p.k===k)||{name:k}).name).join(' · ')||'keine Rechte';
const roleChecks=u=>`<div class="urh"><span class="mut">Benutzerrollen <span class="urn"></span></span>${uroles.roles.length>8?'<input type="search" class="urf" placeholder="Rolle oder Recht suchen" aria-label="Rollen filtern">':''}</div><div class="urg" role="group" aria-label="Benutzerrollen">${uroles.roles.map(r=>{const on=u?u.uroles.includes(r.id):!!r.def&&urOk(r),lock=!urOk(r)||u&&u.id===me.id&&r.sys==='admin'&&on;
  return`<button type="button" class="urb" data-ur="${r.id}" aria-pressed="${on}" ${lock?'disabled':''} title="${esc(urPermTxt(r))}${lock?(urOk(r)?' – die eigene Rolle Systemadministrator bleibt':' – enthält Rechte, die du selbst nicht hast'):''}"><b>${esc(r.name)}</b><small>${esc(urPermTxt(r))}</small></button>`}).join('')}</div>`;
const pwField=(id,label)=>`<label class="mut">${label}<span class="pwr"><input id="${id}" autocomplete="off" spellcheck="false" value="${genPw()}"><button type="button" data-pwn title="Neues Passwort erzeugen">↻</button><button type="button" data-pwc>Kopieren</button></span></label>`;
const pwWire=d=>{const i=d.querySelector('.pwr input');d.querySelector('[data-pwn]').onclick=()=>i.value=genPw();
  d.querySelector('[data-pwc]').onclick=()=>navigator.clipboard.writeText(i.value).then(()=>toast('Startpasswort kopiert.','ok'),()=>{i.select();toast('Kopieren nicht möglich, bitte von Hand kopieren.','info')})};
const roleWire=el=>{const bs=[...el.querySelectorAll('.urb')],n=el.querySelector('.urn'),f=el.querySelector('.urf');
  const cnt=()=>{const k=bs.filter(b=>b.getAttribute('aria-pressed')==='true').length;n.textContent=k?`(${k} gewählt)`:'(keine gewählt)'};cnt();
  bs.forEach(b=>b.onclick=()=>{b.setAttribute('aria-pressed',b.getAttribute('aria-pressed')!=='true');cnt()});
  if(f)f.oninput=()=>{const q=f.value.trim().toLowerCase();bs.forEach(b=>b.hidden=!!q&&!b.textContent.toLowerCase().includes(q))}};
const roleVal=el=>[...el.querySelectorAll('[data-ur]')].filter(c=>c.getAttribute('aria-pressed')==='true').map(c=>+c.dataset.ur);
async function start(){const a=$('#app');if(!token)return loginView(a,'Swiftwater Rescue – Verwaltung',start);
  try{me=(await api('me')).me}catch(e){if(token)a.innerHTML=`<div class="card"><p>${esc(e.message)}</p></div>`;return}
  mapsSet(me.maps,me.map_def); // Kartenanbieter für die kleinen Karten (Issue #106)
  if(me.must_change){a.innerHTML='';return pwDialog(me.pw_weak?'weak':true,start)}
  whatsNew(me.version); // nach einem Update einmal «Was ist neu» (Issue #175)
  CALV=false;if(calMode())return calView(a); // Kalender (Issue #181): für alle Angemeldeten
  if(!nav().length&&me.my_runs==='off'&&location.hash!=='#meine'){a.innerHTML=`<div class="card"><h1>Kein Zugriff</h1><p>Deine Benutzerrollen geben dir keinen Zugriff auf die Verwaltung.</p><div class="row"><a class="btn" href="./">Zur Einsatz-App</a><button id="bOut">Abmelden</button></div></div>`;$('#bOut').onclick=()=>{logout();start()};return}
  MY=myMode();VPLAY_Q=MY?'&my=1':'';const adm=nav().length>0; // VPLAY_Q: Durchsagen im Log abspielen (Funk, Issue #113)
  if(MY){a.innerHTML=`<header>${orgHd()}<h1>Swiftwater Rescue – Meine Einsätze</h1><span class="mut">${esc(me.name)}</span><a class="btn" href="./">Zur Einsatz-App</a><a class="btn" href="#kalender">📅 Kalender</a>${adm?'<a class="btn" href="#" id="bVw">⚙ Verwaltung</a>':''}${window.THEME?THEME.btn():''}<button id="bHlp" title="Bedienungsanleitung zu diesem Bereich" aria-label="Anleitung">?</button>${userMenu()}</header>
    <div id="wrap" class="my"><main><section id="sMy"><h2>Meine Einsätze</h2><div class="mut">Wird geladen …</div></section></main></div>${adminFoot()}`;
    userMenuWire();footWire();
    if(adm)$('#bVw').onclick=e=>{e.preventDefault();location.hash='einsatzlog'};
    document.title='Swiftwater Rescue – '+T('Meine Einsätze');return loadMy()}
  a.innerHTML=`<header>${orgHd()}<h1>Swiftwater Rescue – Verwaltung</h1><a class="btn" href="./">Zur Einsatz-App</a>${me.my_runs!=='off'?'<a class="btn" href="#meine" title="Log und Replay deiner eigenen Einsätze, wie für Einsatzkräfte ohne Verwaltungsrechte">📋 Meine Einsätze</a>':''}<a class="btn" href="#kalender" title="Abwesenheiten, Einsatzzeiten, Einsätze und Planungen">📅 Kalender</a>${window.THEME?THEME.btn():''}<button id="bHlp" title="Bedienungsanleitung zu diesem Bereich" aria-label="Anleitung">?</button>${userMenu()}</header>
    <div id="wrap"><nav id="nav" aria-label="Bereiche der Verwaltung"><select id="navSel" aria-label="Bereich wählen">${nav().map(([g,its])=>`<optgroup label="${esc(g)}">${its.map(([k,,l])=>`<option value="${k}">${esc(l)}</option>`).join('')}</optgroup>`).join('')}</select>
    <div class="navl">${navItems().length>8?'<input type="search" id="navQ" placeholder="Bereich suchen …" aria-label="Bereich der Verwaltung suchen" autocomplete="off">':''}${nav().map(([g,its])=>its.length===1?`<div class="ngw one" data-g="${esc(g)}">${navLink(its[0],g)}</div>`
      :`<div class="ngw" data-g="${esc(g)}"><button type="button" class="ng" aria-expanded="false"><span class="ni" aria-hidden="true">${NAV_ICON[g]||'•'}</span><span class="nl">${esc(g)}</span><span class="nc">${its.length}</span><span class="chev" aria-hidden="true">›</span></button><div class="ngi">${its.map(it=>navLink(it)).join('')}</div></div>`).join('')}<div class="mut nq0" hidden>Kein Bereich gefunden.</div></div></nav>
    <main>${navItems().map(([k,id,l])=>`<section id="${id}" hidden><h2>${esc(l)}</h2><div class="mut">Wird geladen …</div></section>`).join('')}</main></div>${adminFoot()}`;
  userMenuWire();navWire();footWire();
  $('#navSel').onchange=e=>{location.hash=e.target.value};showNav()}
/* ---------- Navigation (Issue #32): Liste der Bereiche NAV in admin/bereiche.js (nach allen Bereichen geladen) */
// Recht je Bereich (Issue #63); sichtbar sind nur Bereiche, für die die Person das Recht hat (bei einer Liste: eines davon)
const NAV_PERM={sos:'cfg_func',totmann:'cfg_func',abgesucht:'cfg_func',fotos:'cfg_func',benutzer:'users',passwortregeln:'users',benutzerrollen:'uroles',einsatzgruppen:'groups',abwesenheiten:'avail',ausbildung:'skills',erreichbarkeit:'reach',einsatztypen:'cfg_inc',einrueckoptionen:'cfg_inc',status:'cfg_inc',spezialrollen:'cfg_inc',externe:'cfg_inc',symbole:'cfg_inc',konzepte:'concepts',checklisten:'checks',maengel:'checks',planungen:'ex_plan',funktionen:'cfg_func',sprache:'cfg_func',flussdistanz:'cfg_func',navigation:'cfg_func',direktanruf:'cfg_func',wasserzeit:'cfg_func',ai:'cfg_ai',karten:'cfg_map',koordinaten:'cfg_map',geoquellen:'cfg_map',helikopter:'cfg_map',pegel:'cfg_map',unwetter:'cfg_map',standorte:'cfg_map',fahrzeuge:'cfg_map',geodaten:'geo',einsatzlog:['stats','aar','aar_rel','aar_arch','archive'],aarcfg:'aar_cfg',personenstatistik:'stats',einsicht:'cfg_my',anonymisierung:'anon',rechtliches:'legal',datenschutzauszug:['dsar','dsar_org'],emailalarm:'cfg_conn',funk:'cfg_conn',partner:'cfg_conn',applog:'applog',versionen:'versions',stammdaten:'masterdata',dokumente:['docs','docs_ed'],'dokumente-eingang':['docs','docs_ed'],'dokumente-anzeige':'docs','dokumente-einstellungen':'docs'};
const nav=()=>NAV.map(([g,its])=>[g,its.filter(([k])=>[].concat(NAV_PERM[k]).some(p=>p==='docs_ed'?!!(me&&me.docs&&me.docs.edit):can(p)))]).filter(([,its])=>its.length);
// «Meine Einsätze» (Issue #61) ist getrennt von der Verwaltung (#meine, ohne Navigation): die Ansicht als Einsatzkraft, auch für Administratoren und Übungsleiter
// (API mit my=1, also nur eigene Einsätze, gemäss Einstellung my_runs). Einsatzkräfte ohne Verwaltungsrechte sehen nur sie.
let MY=false;const myMode=()=>(me.my_runs!=='off'||location.hash==='#meine')&&(!nav().length||location.hash==='#meine'); /* #meine auch bei my_runs off: offene Feedback-Anfragen (Issue #103) */const myQ=()=>MY?'&my=1':'';
const navItems=()=>nav().flatMap(([,its])=>its);
// Navigation (Issue #128): Kategorien mit Symbol einklappbar, die aktuelle wird beim Öffnen eines Bereichs aufgeklappt; offene pro Gerät gemerkt (sw_navopen).
// Kategorien mit nur einem Bereich als direkter Link. Die Suche filtert die Bereiche, Enter öffnet den ersten Treffer.
const NAV_ICON={'Personen':'👥','Einsatz':'🚨','Planungen':'🎯','Funktionen':'🧩','Karte & Daten':'🗺️','Auswertung':'📊','Rechtliches':'⚖️','Dokumente':'📚','Konnektivität':'🔌','System':'🛠️'};
const navLink=([k,,l],g)=>`<a href="#${k}" data-k="${k}">${g?`<span class="ni" aria-hidden="true">${NAV_ICON[g]||'•'}</span>`:''}${esc(l)}</a>`;
let navO=null;const navOGet=()=>{if(!navO){try{navO=new Set(JSON.parse(localStorage.getItem('sw_navopen')||'[]'))}catch(e){navO=new Set()}}return navO};
function navOpen(w,o,save=true){if(w.classList.contains('one'))return;w.classList.toggle('open',o);w.querySelector('.ng').setAttribute('aria-expanded',o);
  if(save){const s=navOGet();o?s.add(w.dataset.g):s.delete(w.dataset.g);try{localStorage.setItem('sw_navopen',JSON.stringify([...s]))}catch(e){}}}
function navWire(){const n=$('#nav'),s=navOGet();n.querySelectorAll('.ngw:not(.one)').forEach(w=>{navOpen(w,s.has(w.dataset.g),false);w.querySelector('.ng').onclick=()=>navOpen(w,!w.classList.contains('open'))});
  const q=$('#navQ');if(!q)return;
  q.oninput=()=>{const t=q.value.trim().toLowerCase();let any=0;n.querySelectorAll('.ngw').forEach(w=>{let hit=0;const gm=w.dataset.g.toLowerCase().includes(t);
    w.querySelectorAll('a').forEach(a=>{const h=!t||gm||a.textContent.toLowerCase().includes(t);a.hidden=!h;if(h)hit++});w.hidden=!!t&&!hit;w.classList.toggle('q',!!t&&!!hit);any+=hit});n.querySelector('.nq0').hidden=!t||any>0};
  q.onkeydown=e=>{if(e.key==='Enter'){const a=[...n.querySelectorAll('.navl a')].find(a=>!a.hidden&&!a.closest('.ngw').hidden);if(a){location.hash=a.dataset.k;q.value='';q.oninput();q.blur()}}else if(e.key==='Escape'){q.value='';q.oninput()}}}
// Konto-Menü in der Kopfzeile (Issue #128): Name, Passwort ändern, Abmelden, Impressum
const userMenu=()=>`<div class="um"><button id="bUm" aria-expanded="false" aria-haspopup="menu" aria-controls="umL" title="Konto">👤 <span>${esc(me.name)}</span> ▾</button><div id="umL" role="menu" hidden><div class="mut">${esc(me.username)}</div><button id="bPw" role="menuitem">Passwort ändern</button>${me.totp?'<button id="bTf" role="menuitem">Zwei-Faktor-Anmeldung</button>':''}<button id="bOut" role="menuitem">Abmelden</button><button id="bChg" role="menuitem">Was ist neu</button>${window.I18N?`<label class="mut umlang">🌐 ${I18N.select('umLang',me.lang||'')}</label>`:''}${window.THEME?`<label class="mut umlang">🌓 ${THEME.select('umThm')}</label>`:''}<a class="mut" href="hilfe.html" target="_blank" rel="noopener" role="menuitem">Bedienungsanleitung</a><a class="mut" href="legal.html" target="_blank" rel="noopener" role="menuitem">Impressum · Datenschutz</a>${me.version?`<div class="mut">Version ${esc(verTxt(me.version))}</div>`:''}</div></div>`;
// Organisation mit Logo in der Kopfzeile und Fusszeile mit Impressum, Lizenzen, Datenschutz, Version (Issue #123)
const orgHd=()=>orgMark(me.org_info,'orghd');
const adminFoot=()=>`<footer id="aFoot" class="legalf">${me.org_info&&me.org_info.name?`<span>© ${esc(me.org_info.name)}</span>`:''}<span>${legalLinks()}</span>${me.version?`<span>Swiftwater Rescue ${esc(verTxt(me.version))}</span>`:''}<a href="#" id="fChg">Was ist neu</a></footer>`;
function footWire(){const c=$('#fChg');if(c)c.onclick=e=>{e.preventDefault();changesDlg()}}
let umDoc=false;
// Zwei-Faktor-Anmeldung (Issue #284) aus dem Konto-Menü: Stand und Knöpfe wie im Profil der Einsatz-App
function totpMenu(){const d=dlg('Zwei-Faktor-Anmeldung',`<div class="mut">${esc(totpTxt(me.totp))}</div><div class="row">${totpBtns(me.totp)}</div>`,async()=>{},'Schliessen');$('[data-x]',d).hidden=true;
  d.querySelectorAll('[data-totp]').forEach(b=>b.addEventListener('click',()=>d.remove(),true));totpBind(d,me.totp,async()=>{try{me=(await api('me')).me}catch(e){}})}
// Anleitung zum geöffneten Bereich (Issue #37): Abschnitt = Schlüssel in NAV, siehe hilfe/verwaltung.md
function hlpWire(){const b=$('#bHlp');if(b)b.onclick=()=>{const k=location.hash.slice(1).split('?')[0];hilfe(k==='kalender'?'profil/kalender':MY||k==='meine'?'auswertung/meine':k==='planungen'?'planung/vorbereiten':'verwaltung'+(k?'/'+k:''))}}
function userMenuWire(){hlpWire();const ul=$('#umLang');if(ul){ul.onclick=e=>e.stopPropagation();ul.onchange=async()=>{try{await api('me/settings',{lang:ul.value});I18N.set(ul.value)}catch(x){fail(x)}}} // Sprache (Issue #66)
  const ut=$('#umThm');if(ut){ut.onclick=e=>e.stopPropagation();ut.onchange=()=>THEME.set(ut.value)} // Farbschema (Issue #321)
  const b=$('#bUm'),l=$('#umL'),set=o=>{l.hidden=!o;b.setAttribute('aria-expanded',o)};b.onclick=e=>{e.stopPropagation();set(l.hidden)};
  if(!umDoc){umDoc=true;document.addEventListener('click',e=>{const m=$('#umL');if(m&&!e.target.closest('.um')){m.hidden=true;$('#bUm').setAttribute('aria-expanded',false)}})}
  l.onkeydown=e=>{if(e.key==='Escape'){set(false);b.focus()}};
  $('#bPw').onclick=()=>{set(false);pwDialog(false)};const tf=$('#bTf');if(tf)tf.onclick=()=>{set(false);totpMenu()};$('#bChg').onclick=()=>{set(false);changesDlg()};$('#bOut').onclick=()=>{logout();start()}}
function showNav(){if(!$('#nav'))return;if(location.hash==='#gewaesserdaten')history.replaceState(null,'','#geoquellen'); // früherer Name des Bereichs
  if(location.hash==='#uebungen')history.replaceState(null,'','#planungen'); // früher «Übungen»
  const its=navItems(),it=its.find(x=>x[0]===location.hash.slice(1).split('?')[0])||its[0],[k,id,l,load]=it;
  its.forEach(([,i])=>{$('#'+i).hidden=i!==id});dirtyWire($('#'+id)); // Hinweis «Ungespeicherte Änderungen» (Issue #95)
  document.querySelectorAll('#nav a').forEach(a=>{if(a.dataset.k===k)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current')});
  const g=(nav().find(([,its])=>its.some(x=>x[0]===k))||[])[0];document.querySelectorAll('#nav .ngw').forEach(w=>{const c=w.dataset.g===g;w.classList.toggle('cur',c);navOpen(w,c||navOGet().has(w.dataset.g),false)}); // von Hand geöffnete bleiben offen
  $('#navSel').value=k;document.title='Swiftwater Rescue – '+T('Verwaltung')+' – '+T(l);gnLoad().then(load)}
// Farbpunkte der Einsatzgruppen beim Namen (Issue #105): nur aktive Gruppen mit «Farbe beim Namen» (Route groups/names), vor jedem Bereich frisch geladen
let GN={groups:[],members:{}};
const gnLoad=()=>api('groups/names').then(r=>{GN=r}).catch(()=>{});
function gdots(uid){const l=(GN.members[uid]||[]).map(id=>GN.groups.find(g=>g.id===id)).filter(Boolean);
  return l.length?`<span class="gdots" title="${esc(l.map(g=>g.name).join(', '))}" aria-label="Einsatzgruppen: ${esc(l.map(g=>g.name).join(', '))}">${l.map(g=>`<i class="gdot" style="background:${esc(g.color)}"></i>`).join('')}</span>`:''}
const nmG=(name,uid)=>esc(name)+gdots(uid);
/* ---------- Einheitliche Bausteine der Verwaltung (Issue #95) ----------
   Listen von Dingen sind Karten (ent), Vergleiche sind Tabellen. Neu anlegen über einen Hauptknopf «+ Neu …» in der Werkzeugleiste (newBar, öffnet immer einen Dialog).
   Knöpfe je Eintrag immer in dieser Reihenfolge: weitere Aktionen, «Bearbeiten», ↑/↓, «Entfernen»/«Löschen» (zurückhaltend, zuletzt, mit Rückfrage).
   Einstellungen eines Eintrags nur im Dialog, auf der Karte als Chip. Einstellungsformulare mit einem «Speichern» (sbar/dirtyWire). */
const newBar=(id,label,extra='')=>`<div class="lbar">${id?`<button class="pri" id="${id}">+ ${label}</button>`:''}${extra}</div>`;
const qIn=(id,ph)=>`<input type="search" id="${id}" placeholder="${ph}" aria-label="${ph}" autocomplete="off">`;
const grpH=(t,n)=>`<h3 class="lgh">${t} <span class="mut">(${n})</span></h3>`;
const chip=(t,c,ti)=>`<span class="pchip"${c?` style="border-color:${esc(c)};color:${esc(c)}"`:''}${ti?` title="${esc(ti)}"`:''}>${esc(t)}</span>`;
const abbrB=(a,c)=>`<span class="abb"${c?` style="background:${esc(c)}"`:''}>${esc(a||'')}</span>`; // Kürzel auf Farbe (Externe, Standorte, Fahrzeuge)
const empty=t=>`<div class="ent0">${t}</div>`;
// Zahlenfeld mit Einheit, Bereich und Standard wie bei «Helikopter» (.anums); geänderte Werte farbig (data-nd = Standard)
const numCard=(id,l,v,u,lo,hi,st=1,d=null,h='')=>`<div class="anum${d!=null&&+v!==+d?' chg':''}"><label for="${id}">${esc(l)}</label>${h?`<div class="h">${esc(h)}</div>`:''}<div class="ai"><input type="number" id="${id}" min="${lo}" max="${hi}" step="${st}" value="${esc(String(v??''))}" ${d!=null?`data-nd="${d}"`:''}><span>${esc(u)}</span></div><small>Bereich ${lo.toLocaleString(LOC)}–${hi.toLocaleString(LOC)}${d!=null?' · Standard '+(+d).toLocaleString(LOC):''}</small></div>`;
document.addEventListener('input',e=>{const t=e.target;if(t.dataset&&t.dataset.nd!=null){const c=t.closest('.anum');if(c)c.classList.toggle('chg',+t.value!==+t.dataset.nd)}});
// Eintrag als Karte: t/th Name (Text/HTML), ic Symbol/Kürzel (HTML), c Farbstreifen, off deaktiviert, ch Chips (HTML), d Beschreibung, rows Angaben (stRows), kv Kennzahlen [[Bezeichnung, Wert]],
// btns weitere Aktionen (HTML), ed [Schlüssel, ID] «Bearbeiten», mv [Schlüssel, ID, Index, Anzahl] ↑/↓, del [Schlüssel, ID, Text] zuletzt, q Suchtext, cls weitere Klassen
const ent=o=>`<div class="inc ent${o.off?' off':''}${o.cls?' '+o.cls:''}"${o.c?` style="--k:${esc(o.c)}"`:''}${o.q!=null?` data-q="${esc(String(o.q).toLowerCase())}"`:''}><div class="ih"><div class="eh">${o.ic?`<span class="ei">${o.ic}</span>`:''}<b>${o.th||esc(o.t)}</b>${o.off?'<span class="pchip">deaktiviert</span>':''}${o.ch||''}</div>${o.d?`<div class="mut ed">${esc(o.d)}</div>`:''}${o.dh?`<div class="mut ed">${o.dh}</div>`:''}${o.rows?stRows(o.rows):''}${o.sub||''}</div>${o.kv?`<div class="kv">${o.kv.map(([l,v])=>`<span><small>${l}</small>${v}</span>`).join('')}</div>`:''}<div class="ia">${o.btns||''}${o.ed?`<button data-${o.ed[0]}="${o.ed[1]}">Bearbeiten</button>`:''}${o.mv?`<span class="bg">${mvBtns(...o.mv)}</span>`:''}${o.del?`<button class="sec" data-${o.del[0]}="${o.del[1]}">${o.del[2]||'Entfernen'}</button>`:''}${o.pg?purgeB(...o.pg):''}</div></div>`;
// Endgültig löschen (Issue #211): nur mit dem Spezialrecht purge, auch was sonst nur deaktiviert wird; Rückfrage mit den Folgen vom Server (purge/info), danach Bereich neu laden
const purgeB=(what,id)=>can('purge')?`<button class="sec" data-purge="${what}:${id}" title="Mit allen Folgen löschen, nicht umkehrbar">Endgültig löschen</button>`:'';
async function purgeGo(what,id){let I;try{I=await api('purge/info',{what,id})}catch(e){return fail(e)}
  if(!await ask(`${I.label} «${I.name.replace(/\?/g,'')}» endgültig löschen?\n\n${[...I.why,'Das lässt sich nicht rückgängig machen.'].join('\n')}`,{danger:true}))return;
  try{await api('purge',{what,id});toast(`${I.label} «${I.name}» endgültig gelöscht.`,'ok');showNav()}catch(e){fail(e)}}
document.addEventListener('click',e=>{const b=e.target.closest&&e.target.closest('[data-purge]');if(!b)return;e.preventDefault();e.stopPropagation();const[w,i]=b.dataset.purge.split(':');purgeGo(w,+i)},true);
// Deaktivierte Einträge ohne Reihenfolge: am Ende, zugeklappt
const offGrp=(its,t='Deaktiviert')=>its.length?`<details class="lgd"><summary>${t} (${its.length})</summary>${its.join('')}</details>`:'';
// Einklappbare Gruppe, Zustand pro Gerät gemerkt (sw_afold)
let afold=null;const afGet=()=>{if(!afold){try{afold=JSON.parse(localStorage.getItem('sw_afold')||'{}')||{}}catch(e){afold={}}}return afold};
const fgrp=(key,title,n,body,open=true)=>{const s=afGet()[key];return`<details class="agrp" data-af="${esc(key)}"${(s==null?open:s)?' open':''}><summary>${title} <span class="mut">(${n})</span></summary>${body}</details>`};
document.addEventListener('toggle',e=>{const d=e.target;if(!d.dataset||!d.dataset.af)return;if(d._q){d._q=0;return} // von der Suche geöffnet: nicht merken
  afGet()[d.dataset.af]=d.open?1:0;try{localStorage.setItem('sw_afold',JSON.stringify(afold))}catch(x){}},true);
const secErr=(el,t,e)=>{el.innerHTML=`<h2>${esc(t)}</h2><div class="mut">Nicht verfügbar: ${esc(e.message)}</div><div class="row"><button class="pri" data-retry>Erneut versuchen</button></div>`;el.querySelector('[data-retry]').onclick=()=>showNav()};
// Suche in langen Listen: filtert [data-q] im Abschnitt, öffnet Gruppen mit Treffern; der Suchtext bleibt beim Neuzeichnen
const QV={};
function qWire(el,id){const q=el.querySelector('#'+id);if(!q)return;const cs=[...el.querySelectorAll('[data-q]')];const nq=document.createElement('div');nq.className='nq';nq.hidden=true;nq.textContent='Keine Treffer.';(q.closest('.lbar')||q).after(nq);
  q.oninput=()=>{const t=q.value.trim().toLowerCase();QV[id]=q.value;let n=0;cs.forEach(c=>{c.hidden=!!t&&!c.dataset.q.includes(t);if(!c.hidden)n++});
    el.querySelectorAll('details,.qg').forEach(d=>{const h=[...d.querySelectorAll('[data-q]')];if(!h.length)return;const v=h.some(c=>!c.hidden);d.hidden=!!t&&!v;if(t&&v&&d.tagName==='DETAILS'&&!d.open){d._q=1;d.open=true}});
    nq.hidden=!t||n>0};
  if(QV[id]){q.value=QV[id];q.oninput()}}
// Hinweis bei Schaltern, die sofort speichern
const instH='<span class="inst">wird sofort gespeichert</span>';
// Speicherleiste: ein «Speichern» je Abschnitt bzw. Unterkarte; bei ungespeicherten Änderungen klebt sie am unteren Rand
const sbar=(id,label='Speichern',extra='')=>`<div class="sbar"><button class="pri" id="${id}">${label}</button>${extra}<span class="sbn"></span></div>`;
const markDirty=b=>{if(!b||b.classList.contains('dirty'))return;b.classList.add('dirty');b.querySelector('.sbn').textContent='Ungespeicherte Änderungen'};
function dirtyWire(box){if(!box||box._dw)return;box._dw=1; // einmal je Abschnitt, der Abschnitt bleibt beim Neuzeichnen bestehen
  const f=e=>{const t=e.target;if(!t.matches||!t.matches('input,select,textarea')||t.type==='search'||t.closest('[data-inst],[data-nodirty],.dlg'))return;
    const c=t.closest('.scard');markDirty(c?c.querySelector('.sbar'):box.querySelector('.sbar:not(.scard .sbar)'))};
  box.addEventListener('input',f);box.addEventListener('change',f)}
const dirtyNow=()=>!!document.querySelector('main section:not([hidden]) .sbar.dirty');
let curHash=location.hash;
window.addEventListener('beforeunload',e=>{if(dirtyNow()){e.preventDefault();e.returnValue=''}});
window.addEventListener('hashchange',async()=>{if(dirtyNow()&&!await ask('Ungespeicherte Änderungen in diesem Bereich verwerfen?')){history.replaceState(null,'',curHash||'#');return}curHash=location.hash; // Issue #95
  if(me&&(myMode()!==MY||calMode()!==CALV))start();else showNav();window.scrollTo(0,0)}); // Wechsel zwischen Verwaltung und Meine Einsätze baut die Seite neu auf
