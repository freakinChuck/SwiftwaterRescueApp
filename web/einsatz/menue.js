// Einsatz-App: Seitenmenü (Issue #129). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Seitenmenü (Issue #129): Karten statt einer langen Liste aufklappbarer Abschnitte ---------- */
// Im Einsatz Register (Tabs): Einsatz, Leitung (can_manage), Übung (Übungsleitung), Log, Info. Alle Register werden gezeichnet, sichtbar ist nur menuTab,
// der Wechsel braucht also kein draw(). Beim Öffnen des Menüs (secReset) «Einsatz», für die Übungsleitung «Übung»; sonst gilt das gewählte bis zum Schliessen.
let menuTab='main';
const mcard=(t,b,cls)=>`<div class="mcard${cls?' '+cls:''}">${t?`<h4>${t}</h4>`:''}${b}</div>`;
const mkv=rows=>`<dl class="mkv">${rows.filter(Boolean).map(([k,v])=>`<dt>${k}</dt><dd>${v}</dd>`).join('')}</dl>`; // v ist bereits HTML
// Fusszeile im Menü (immer sichtbar): Mein Standort (Issue #76: LV95 und WGS84 Grad/Min/Sek, ausser coord_sys none); ohne Einsatz zusätzlich Person und Server
function footInfo(){const i=st&&st.incident,m=i&&st.me,joined=!!(m&&!m.left_at&&m.mode!=='declined'),rows=[];
  const mp=lastPos||(joined&&m.lat!=null?{lat:m.lat,lon:m.lon}:null)||herePos;
  if(csys()!=='none')rows.push(['Mein Standort',mp?`LV95 ${fmtC(mp.lat,mp.lon,'lv95')} · WGS84 ${fmtC(mp.lat,mp.lon,'wgs84dms')}${manual&&mp===lastPos?' (manuell gesetzt)':''}`:hereErr||'wird ermittelt …']);
  if(!i)rows.push(...infoRows());
  // Fusszeile mit Organisation und Impressum, Lizenzen, Datenschutz wie in der Verwaltung (Issue #123)
  return`<div class="foot">${rows.map(([k,v])=>`<div><b>${k}:</b> ${esc(v)}</div>`).join('')}<div class="legalf">${i&&!DEMO&&me.org_info&&me.org_info.name?esc(me.org_info.name)+' · ':''}${legalLinks()}</div></div>`}
const infoRows=()=>[!DEMO&&me.org_info&&me.org_info.name&&['Organisation',me.org_info.name],['Angemeldet',`${me.name} (${me.username}) · ${roleNames(me)}${me.exercise_mode?' · Übungsmodus an':''}`],['Server',location.host+location.pathname.replace(/[^/]*$/,'')],['Version',verTxt(me.version)]].filter(r=>r&&r[1]);
// Register «Info»: alle aktuellen Rechte im Einsatz (nur Anzeige, massgebend sind die Prüfungen auf dem Server)
function infoTab(){const i=st.incident,m=st.me,joined=!!(m&&!m.left_at&&m.mode!=='declined'),r=joined&&roles.find(x=>x.id==m.role_id),sh=joined&&shares(m.mode);
  const yes=[],no=[],add=(c,t)=>(c?yes:no).push(t);
  add(st.can_manage,'Einsatz verwalten und beenden');add(st.can_manage,'Spezialrollen setzen');add(st.can_manage,'Einsatzkräfte entfernen');add(st.can_manage,'Rettlinge entfernen');add(st.can_manage,'Markierungen und Bereiche setzen');add(st.can_manage,'Externe Einsatzkräfte erfassen');add(st.can_manage,'Öffentliche Ansicht steuern');
  add(st.can_flow,'Fliessgeschwindigkeit setzen');add(!!st.can_read_messages,'Nachrichten lesen');add(joined&&st.can_message,'Nachrichten senden');add(sh,'Standort teilen');
  add(canRes(),'Rettlinge erfassen, Standort und «gerettet» markieren');
  if(r&&r.is_post&&feat('area'))yes.push('Posten: Suchgebiet endet am eigenen Standort');
  return mcard('Meine Rechte im Einsatz',`<ul class="rights">${yes.map(t=>`<li class="y">${esc(t)}</li>`).join('')}${no.map(t=>`<li class="n">${esc(t)}</li>`).join('')}</ul>`)
    +mcard('Angaben',mkv([['Im Einsatz',esc(joined?modeOf(m.mode).name+(leadMode(m.mode)?' (Rechte der Einsatzleitung)':'')+(r?' · Spezialrolle '+r.name:''):'nicht angenommen')],st.can_manage&&['Einsatzleitung',esc(leadWhy(i,m,joined))],...infoRows().map(([k,v])=>[k,esc(v)])]))}
// Grund für die Rechte der Einsatzleitung (nur Anzeige, massgebend sind die Prüfungen auf dem Server)
function leadWhy(i,m,joined){const why=[],r=joined&&roles.find(x=>x.id==m.role_id);
  if(joined&&leadMode(m.mode))why.push('Einrückoption '+modeOf(m.mode).name);
  if(r&&r.is_lead)why.push('Spezialrolle '+r.name);
  if(can('inc_lead'))why.push('Benutzerrolle mit «Jeden Einsatz leiten»');
  if(i.created_by===me.id)why.push('hat den Einsatz gestartet');
  return why.join(', ')||'laut Server'}
function draw(){const pf=$('#prefs');if(pf&&!pf.hidden)prefsDraw(); // Seite «Einstellungen» hat eigene Prüfungen
  const s=$('#sheet');if(!s||creating)return;const f=document.activeElement;if(f&&f.matches&&f.matches('#sheet input,#sheet textarea,#sheet select'))return; // Eingabe nicht überschreiben
  // Kopfzeile des Menüs: Verwaltung für Administratoren und Übungsleiter (Issue #58), «Meine Einsätze» für alle (Issue #61, Ansicht als Einsatzkraft, auch für Administratoren; fehlt bei my_runs off)
  const ba=$('#bAdm');if(ba)ba.hidden=!(me&&(ADMIN_PERMS.some(can)||!!(me.docs&&me.docs.edit))); // Issue #63: wer ein Recht der Verwaltung hat
  const bm=$('#bMy');if(bm)bm.hidden=!(me&&me.my_runs&&me.my_runs!=='off');
  // Werkzeuge: auch ohne Einsatz verfügbar (im Einsatz zusätzlich über den Kartenknopf)
  const tools=!feat('rd')?'':mcard('Werkzeuge',`<div class="mut">Distanz zwischen zwei Punkten entlang des Gewässers mit Treibzeit (Fliessgeschwindigkeit) und Fahrzeiten bei ${esc(rdSpeeds().map(v=>fmtKmh(v)).join(', '))}.</div><div class="mbtns"><button id="bRdM">Flussdistanz messen</button></div>`);
  const bindTools=()=>{if($('#bRdM'))$('#bRdM').onclick=rdOpen};
  // Planungen (Issue #29, #164): vorbereitete Übungen, geplante Sekundäreinsätze und freie Ereignisse; die eingetragene Leitung startet sie hier
  const xpa=(st&&!st.incident&&st.ex_plans)||[],xps=xpa,XPK=['Übung','Sekundäreinsatz, ohne Alarm','Freies Ereignis'];
  const xsec=!xpa.length?'':mcard(`Planungen (${xpa.length})`,xpa.map(p=>`<div class="mli"><span>${esc(p.title)}<small class="mut"> · ${XPK[p.sec||0]}${p.at?' · '+esc(fmtDT(p.at)):''}</small></span><button class="pri" data-xs="${p.id}">Starten</button></div>`).join('')+'<div class="mut">Startet mit der vorbereiteten Meldung (Sekundäreinsätze ohne Alarm). Du leitest: du wirst nicht alarmiert und gibst die vorbereiteten Elemente frei. Teilnehmen kannst du zusätzlich.</div>');
  if((!st||!st.incident)&&secReset)secReset=false;
  const ssec=schedCard();
  // Kalender (Issue #181): ohne Einsatz über dem Übungsplan; Abwesenheiten, Einsatzzeiten, Einsätze, Planungen in admin.html#kalender, nicht im Demo
  const calH=DEMO?'':mcard('Kalender','<div class="mut">Abwesenheiten, regelmässige Einsatzzeiten, Einsätze, geplante Übungen und ablaufende Ausbildungen auf einen Blick.</div><div class="mbtns"><a class="btn" href="admin.html#kalender">📅 Kalender öffnen</a></div>');
  // eigene Abwesenheit (Issue #91): Hinweis mit Link ins Profil
  const absH=st&&st.my_abs?`<div class="absnote">${absChip(st.my_abs)}<button data-absp>Ändern</button><div class="mut">Du erhältst keine Aufgebote und keine Alarme.</div></div>`:'',bindAbs=()=>{s.querySelectorAll('[data-absp]').forEach(b=>b.onclick=()=>prefs(true));s.querySelectorAll('[data-skp]').forEach(b=>b.onclick=()=>{prefs(true);setTimeout(()=>{const c=$('#skCard');c&&c.scrollIntoView({block:'start'})},50)})};
  // offene Feedback-Anfragen zum After Action Review (Issue #103): Antwort unter «Meine Einsätze»
  const fbH=st&&st.fb_open&&!DEMO?`<div class="absnote fbnote">📝 <b>Feedback erbeten</b> <span class="mut">zu ${st.fb_open===1?'einem beendeten Einsatz':st.fb_open+' beendeten Einsätzen'}</span> <a class="btn" href="admin.html#meine">Antworten</a></div>`:'';
  // offene Checklisten (Issue #248): nach Einsatzende und fällige periodische Kontrollen, auszufüllen unter «Meine Einsätze»
  const chkH=st&&st.chk_open&&!DEMO?`<div class="absnote fbnote">✅ <b>Checklisten offen</b> <span class="mut">${st.chk_open===1?'eine Checkliste':st.chk_open+' Checklisten'} nach Einsätzen oder zur Kontrolle fällig</span> <a class="btn" href="admin.html#meine">Ausfüllen</a></div>`:'';
  if(st&&st.blocked){s.innerHTML=pushNag()+absH+mcard('Einsatz läuft','<div class="mut">Es läuft ein Einsatz, für den du nicht aufgeboten bist. Die Einsatzleitung kann allen den Beitritt erlauben oder dich nachbieten, wenn du einer dafür zugelassenen Einsatzgruppe angehörst.</div>')+tools+footInfo();bindTools();bindPush();bindAbs();return}
  if(!st||!st.incident){const ka=kindsNow().filter(k=>k.can),nk=ka.filter(k=>!k.sec),sk=ka.filter(k=>k.sec===1),fk=ka.filter(k=>k.sec===2),ng=kindsNow().filter(k=>k.no_grp);
    // Sekundäreinsätze (Issue #164): eigene Karte, starten ohne Alarm
    const secH=sk.length?mcard('Sekundäreinsätze',`<div class="mut">Starten ohne Alarm: Die Aufgebotenen sehen den Einsatz in der App und treten selbst bei. Alle Funktionen stehen zur Verfügung.</div><div class="mbtns">${sk.map(k=>`<button data-nk="${k.id}">${esc(k.name)} starten</button>`).join('')}</div>`):'';
    // Freie Ereignisse: Alarmstufe je Typ
    const freeH=fk.length?mcard('Freie Ereignisse',`<div class="mbtns">${fk.map(k=>`<button data-nk="${k.id}">${esc(k.name)} starten</button>`).join('')}</div>`):'';
    s.innerHTML=pushNag()+absH+fbH+chkH+skNote()+mcard('Kein aktiver Einsatz',(nk.length?`<div class="mbtns">${nk.map((k,i)=>`<button ${i?'':'class="pri"'} data-nk="${k.id}">${esc(k.name)} starten</button>`).join('')}</div>`:`<div class="mut">Du darfst ${sk.length||fk.length?'keine Primäreinsätze':'keine Einsätze'} starten${ng.length||sk.length||fk.length?'':' (Benutzerrolle)'}. Bei einem Alarm erscheint er hier.</div>`)+(ng.length?`<div class="mut">${esc(ng.map(k=>'«'+k.name+'»').join(', '))}: Du bist in keiner Einsatzgruppe, die dafür aufbietbar ist.</div>`:''))+docCard()+secH+freeH+xsec+calH+ssec+hydroCard()+tools+footInfo();
    s.querySelectorAll('[data-nk]').forEach(b=>b.onclick=()=>newView(+b.dataset.nk));bindTools();bindPush();bindAbs();bindHydro(s);bindSched(s);
    s.querySelectorAll('[data-xs]').forEach(b=>b.onclick=async()=>{const p=xps.find(x=>x.id===+b.dataset.xs);if(await ask(p.sec===1?`Sekundäreinsatz «${p.title}» jetzt starten? Niemand wird alarmiert.`:`«${p.title}» jetzt starten? ${p.invited?'Die aufgebotenen Personen werden':'Alle werden'} gemäss Alarmstufe alarmiert.`))api('ex/start',{id:p.id}).then(r=>setSel(r&&r.id)).catch(fail)});return}
  const i=st.incident,m=st.me,joined=m&&!m.left_at&&m.mode!=='declined',secs=st.now-i.alarm_at,xOpen=(st.ex_injects||[]).filter(j=>!j.released).length;
  const tabs=[['main','Einsatz'],st.can_manage&&['lead','Leitung'],(st.ex_lead||(st.ex_injects||[]).length)&&['ex','Übung'+(xOpen?` <span class="cnt n">${xOpen}</span>`:'')],st.log&&['log','Log'],['info','Info']].filter(Boolean);
  if(secReset){secReset=false;menuTab=st.ex_lead?'ex':'main'}
  if(!tabs.some(t=>t[0]===menuTab))menuTab='main';
  // Kopf: Einsatz mit den wichtigsten Angaben, immer sichtbar
  const head=pushNag()+`<div class="mhead"><div class="mt">${kindBadge(i)} <b>${esc(i.message)}</b></div>${mkv([[i.kind.sec===1?'Beginn':'Alarm',`${esc(fmtDT(i.alarm_at))} · vor ${Math.round(secs/60)} min`],i.kind.sec===2&&['Art','Freies Ereignis'],i.kind.sec===1?['Art','Sekundäreinsatz (ohne Alarm)']:['Alarmstufe',esc(st.level==='crit'&&i.kind.alarm!=='crit'?'Kritisch (Übungsmodus)':i.kind.alarm_name)],i.parent&&['Folgeeinsatz zu',esc(i.parent.kind_name+' vom '+fmtDT(i.parent.alarm_at)+(i.parent.message?': '+i.parent.message:''))],i.lat!=null&&csys()!=='none'&&['PLS',esc(fc(i.lat,i.lon))],i.flow_ms!=null&&['Fliessgeschw.',esc(fmtSpd(i.flow_ms))]])}${i.record||i.public||meteoChip()||hydroChip()?`<div class="mchips">${hydroChip()}${meteoChip()}${i.record===1?'<span class="mchip rec">● wird aufgezeichnet</span>':i.record===2?'<span class="mchip">❚❚ Aufzeichnung pausiert</span>':''}${i.public?`<span class="mchip pub">🌐 öffentlich sichtbar (${i.public_anon?'ohne Namen':'mit Namen'})</span>`:''}</div>`:''}</div>`;
  const P={};
  // Register «Einsatz»: AI-Assistent, Teilnahme bzw. Mein Einsatz, Fliessgeschwindigkeit, Werkzeuge
  let h='';
  // AI-Assistent (Issue #111): Lagezusammenfassung und freie Fragen für Teilnehmende, Einsatzleitung und Übungsleitung; Modus aus st.ai (Einsatztyp und eigene Spezialrolle); begleitend im Hintergrund vorbereitet
  const aiWho=joined||st.can_manage||st.ex_lead,aiSm=aiMi('sit',st),aiSit=aiSm!=='off'&&aiWho,aiCh=aiMi('chat',st)!=='off'&&aiWho;
  if(aiSit||aiCh){if(aiSit&&aiSm==='comp'&&aiSitR.id!==i.id){aiSitR={id:i.id,r:null};aiAuto({fn:'sit',id:i.id}).then(r=>{if(aiSitR.id===i.id&&r){aiSitR.r=r;const b=$('#bAiSit');if(b){b.classList.add('rdy');b.textContent='✨ Lagezusammenfassung bereit'}}})}
    h+=`<div class="mbtns">${aiSit?`<button class="aib${aiSitR.id===i.id&&aiSitR.r?' rdy':''}" id="bAiSit">✨ Lagezusammenfassung${aiSitR.id===i.id&&aiSitR.r?' bereit':''}</button>`:''}${aiCh?'<button class="aib" id="bAiQ" title="Eigene Frage an den AI-Assistenten zum laufenden Einsatz">✨ Frage stellen</button>':''}</div>`}
  // Übungsleitung: Teilnahme freiwillig, ohne Hinweis zum Aufgebot
  if(st.ex_lead)h+=mcard(i.kind.sec?'Leitung':'Übungsleitung',`<div class="mut"><b>Du leitest ${['diese Übung','diesen geplanten Sekundäreinsatz','dieses geplante freie Ereignis'][i.kind.sec||0]}${st.ex_title?' «'+esc(st.ex_title)+'»':''}.</b> Rechte der Einsatzleitung, du wirst nicht alarmiert. Die Elemente gibst du im Register «Übung» frei.${joined?' Du nimmst zusätzlich als Einsatzkraft teil.':' Du kannst zusätzlich als Einsatzkraft teilnehmen:'}</div>${joined?'':`<div class="mbtns">${modes.filter(x=>x.active).map(x=>`<button data-m="${esc(x.code)}">Zusätzlich teilnehmen<br><small>${esc(x.name)}${x.share_location?'':' (ohne Standort)'}</small></button>`).join('')}</div>`}`);
  else if(!joined)h+=mcard('Teilnahme',(st.absent?`<div class="absnote">${absChip(st.my_abs)}<div class="mut">Du bist abwesend gemeldet und wurdest nicht alarmiert, kannst aber trotzdem teilnehmen.</div></div>`:st.alarm===false?`<div class="mut">Du bist für diesen Einsatz nicht aufgeboten, ${i.kind.open_all?'kannst aber trotzdem teilnehmen.':'die Einsatzleitung hat aber allen den Beitritt erlaubt.'}</div>`:'')+`<div class="mbtns">${iModes().filter(x=>x.active).map(x=>`<button class="pri" data-m="${esc(x.code)}">Einsatz annehmen<br><small>${esc(x.name)}${x.share_location?'':' (ohne Standort)'}</small></button>`).join('')}</div>`);
  if(st.plan)h+=planCard(st.plan);
  if(joined){const sh=shares(m.mode);
    h+=mcard('Mein Einsatz',mkv([['Einrückoption',esc(modeOf(m.mode).name)+(leadMode(m.mode)?' <span class="mut">(Rechte der Einsatzleitung, keine Spezialrolle)</span>':'')],['Standort',esc(sh?locStatus||'Standort wird ermittelt …':'wird bei dieser Einrückoption nicht geteilt')]])
      +(leadMode(m.mode)?'':`<label class="mut">Meine Spezialrolle${roleSel('rs',m.role_id,'id="rs" aria-label="Meine Spezialrolle"')}</label>`)
      +`<div class="mbtns">${sh?`<button id="bMan">${manual?'GPS-Standort verwenden':'Standort manuell setzen (Test)'}</button>`:''}<button id="bLv">Einsatz verlassen</button></div>`)}
  h+=stCard(); // Statusmeldungen (Issue #306)
  h+=wtCard(); // Wasserzeit (Issue #241)
  h+=chkCard(); // Checklisten (Issue #248)
  if(st.can_flow)h+=mcard(feat('area')?'Fliessgeschwindigkeit &amp; Suchgebiet':'Fliessgeschwindigkeit',`${faSt()?'':`<div class="mrow"><label class="mut">${faRs().length?'Grundgeschwindigkeit':'Fliessgeschwindigkeit'} (${spdIn()})<input id="fl" type="number" step="0.1" min="0" value="${spdTo(i.flow_ms)}"></label><button id="bFl">${feat('area')?'Setzen &amp; berechnen':'Setzen'}</button></div>`}${flowAreaHtml(i)}${feat('hydro')?flowPredHtml(i):''}<div class="mut">${esc(areaInfo)} Zeit seit Alarm: ${Math.round(secs/60)} min.</div>`);
  // ältere Einzelmarkierungen des Rettlings (vor der Rettlingsverwaltung) nur noch anzeigen und entfernen
  if(joined&&(st.marks||[]).length)h+=mcard('Frühere Rettling-Markierungen',(st.marks||[]).map(x=>`<div class="mli"><span>${x.manual?'Einsatzleitung (manuell)':esc(x.name)} · ${fmtT(x.ts)}${esc(fcs(x.lat,x.lon))}</span>${(st.can_manage||x.user_id==me.id)?`<button data-mr="${x.id}">Entfernen</button>`:''}</div>`).join('')+'<div class="mut">Neue Markierungen über den Kartenknopf «Rettlinge».</div>');
  P.main=jointCard()+h+meteoCard()+docCard()+hydroCard()+startMore()+tools;
  // Register «Leitung» (nur can_manage): Aufgebot, PLS, Aufzeichnung, Helikopter, öffentliche Ansicht, Einsatzkräfte, Einsatz beenden
  // Aufzeichnung fürs Replay: record 0 aus/beendet, 1 läuft, 2 pausiert; nach «Beenden» jederzeit wieder aufnehmbar
  const REC={0:[i.recorded?'Beendet. Bisherige Aufzeichnung bleibt für das Replay erhalten.':'Aus',[['start',i.recorded?'Wieder aufnehmen':'Aufzeichnung starten']]],1:['● Läuft',[['pause','Pausieren'],['stop','Beenden']]],2:['❚❚ Pausiert',[['resume','Fortsetzen'],['stop','Beenden']]]}[i.record]||['?',[]];
  if(st.can_manage){const act=st.participants.filter(p=>p.mode!=='declined');
    P.lead=ccLeadCard()+mcard('Aufgebot',`<div class="mut">${esc(invTxt(i.aufgebot))}</div>${i.aufgebot?`<label class="row" style="align-items:center"><input type="checkbox" id="openJ" style="flex:0 0 auto" ${i.open_join?'checked':''}> <span>Beitritt für alle erlauben (auch nicht Aufgebotene sehen den Einsatz und können ihn annehmen, ohne Alarm)</span></label><div class="mbtns"><button id="bInv">Nachbieten</button></div>`:''}`)
      +mcard('PLS des Einsatzes',`<div class="mut">${i.lat!=null?`${esc(fc(i.lat,i.lon)||'gesetzt')} · Drift ab ${fmtDT(i.pls_at)}`:'Nicht gesetzt. Ohne PLS des Einsatzes braucht jeder Rettling einen eigenen PLS.'} Gilt für alle Rettlinge ohne eigenen PLS.</div><div class="mbtns"><button id="bPls">${i.lat!=null?'PLS verschieben':'PLS setzen'}</button>${i.lat!=null?'<button id="bPlsX">PLS entfernen</button>':''}</div>`)
      +(feat('area')&&stopCands().length?mcard('Flusssperren',`<label class="row" style="align-items:center"><input type="checkbox" id="stopOn" style="flex:0 0 auto" ${i.stop_on?'checked':''}> <span>Flusssperren fester Standorte im Suchgebiet berücksichtigen</span></label><div class="mut">${stopCands().map(f=>esc(f.name)+((i.stop_off||[]).includes(f.id)?' <i>(ausgenommen)</i>':'')).join(' · ')}</div><div class="mut">Das Suchgebiet endet dort wie bei einem Sicherungsposten. Einzelne Standorte nimmt man im Popup oder im Fenster «Markierungen» aus, z. B. wenn die Person ein Wehr passiert haben könnte.</div>`):'')
      +(feat('rec')?mcard('Aufzeichnung',`${mkv([['Stand',esc(REC[0])]])}<div class="mbtns">${REC[1].map(([a,l])=>`<button data-rec="${a}">${l}</button>`).join('')}</div><div class="mut">Gespeichert werden die Standortverläufe aller Teilnehmenden, solange die Aufzeichnung läuft (Replay in der Verwaltung).</div>`):'')
      +(st.air_inc!=null?mcard('Helikopter',`<label class="row" style="align-items:center"><input type="checkbox" id="airInc" style="flex:0 0 auto" ${st.air_inc?'checked':''}> <span>Helikopter auf der Karte (Luftlage aus ADS-B-Daten)</span></label><div class="mut">Gilt für alle in diesem Einsatz. Wer sie sieht, legt die Verwaltung fest.</div>`):'')
      +(feat('voice')?vxLeadCards():'')+docExtCard()
      +(feat('sitrep')?lbCard():'') // Lagebild als PDF (Issue #249, einsatz/lagebild.js)
      +(feat('pub')?mcard('Öffentliche Ansicht (ohne Login)',pubSec(i)):'')
      +mcard(`Einsatzkräfte (${act.filter(p=>!p.left_at).length})`,act.length?`<table class="crew">${act.map(p=>`<tr><td>${esc(p.name)}<small>${p.left_at?'verlassen':esc(modeOf(p.mode).name)}</small></td><td>${p.left_at?esc(roleName(p)||''):leadMode(p.mode)?'<span class="mut">Rechte der Einsatzleitung</span>':roleSel('',p.role_id,`data-rset="${p.user_id}" aria-label="Spezialrolle von ${esc(p.name)}"`)}</td>${!p.left_at&&p.user_id!=me.id?`<td><button data-kick="${p.user_id}" data-n="${esc(p.name)}" aria-label="${esc(p.name)} aus dem Einsatz entfernen" title="Aus dem Einsatz entfernen">✕</button></td>`:'<td></td>'}</tr>`).join('')}</table>`:'<div class="mut">Noch niemand hat den Einsatz angenommen.</div>')
      +mcard('Einsatz beenden','<div class="mut">Beendet den Einsatz für alle. Log und Replay bleiben in der Verwaltung.</div><div class="mbtns"><button class="pri" id="bEnd">Einsatz beenden</button></div>','dng')}
  if(tabs.some(t=>t[0]==='ex'))P.ex=exSec();
  if(st.log)P.log=`<div class="mbtns"><button id="bBig">Gross-Modus</button></div>`+(st.log.map(l=>`<div class="msg"><span class="mut">${fmtT(l.ts)}</span> <b>${esc(l.name||'System')}</b> ${esc(l.text)}${vplayBtn(l)}</div>`).join('')||'<div class="mut">Noch keine Einträge.</div>');
  P.info=infoTab();
  s.innerHTML=head+incSwitch()+`<div class="mtabs" role="tablist" aria-label="Bereiche des Menüs">${tabs.map(([k,l])=>`<button role="tab" data-mt="${k}" aria-selected="${k===menuTab}" aria-controls="mtp-${k}">${l}</button>`).join('')}</div>`
    +tabs.map(([k])=>`<div class="mtab" id="mtp-${k}" role="tabpanel" ${k===menuTab?'':'hidden'}>${P[k]||''}</div>`).join('')+footInfo();
  s.querySelectorAll('[data-mt]').forEach(b=>b.onclick=()=>{menuTab=b.dataset.mt;s.querySelectorAll('[data-mt]').forEach(x=>x.setAttribute('aria-selected',x===b));s.querySelectorAll('.mtab').forEach(p=>p.hidden=p.id!=='mtp-'+menuTab);s.scrollTop=0});
  bindPush();bindTools();bindMarks();bindHydro(s);bindMeteo(s);vxLeadBind();docExtBind();bindStartMore(s);bindJoint(s);stBind(s);wtBind(s);chkBind(s);if($('#bAiSit'))$('#bAiSit').onclick=()=>{const r=aiSitR.id===i.id?aiSitR.r:null;aiSitR.r=null;toggleSheet(false);aiPanel({title:'Lagezusammenfassung',req:{fn:'sit',id:i.id},pre:r,chat:aiCh})};if($('#bAiQ'))$('#bAiQ').onclick=()=>{toggleSheet(false);aiPanel({title:'Frage zum Einsatz',req:{fn:'sit',id:i.id},chatOnly:true})};if($('#bBig'))$('#bBig').onclick=()=>openBigLog('Einsatzlog – '+st.incident.message,()=>st&&st.log,true);
  s.querySelectorAll('[data-m]').forEach(b=>b.onclick=()=>join(b.dataset.m));
  s.querySelectorAll('[data-xr]').forEach(b=>b.onclick=async()=>{const j=st.ex_injects.find(x=>x.id===+b.dataset.xr);
    if(j.ago==null){exRelAt(j);return} // kein vorbereiteter Zeitpunkt: die Übungsleitung gibt ihn jetzt an
    if(await ask(`«${j.label}» freigeben?\n\n${exWhat(j)}${j.msg?'\nMeldung an alle: '+j.msg:''}`)){b.disabled=true;api('ex/release',{id:j.id}).then(poll).catch(e=>{b.disabled=false;fail(e)})}});
  s.querySelectorAll('[data-xz]').forEach(b=>b.onclick=()=>{const j=st.ex_injects.find(x=>x.id===+b.dataset.xz);exShow(j)});
  if(joined){if($('#rs'))$('#rs').onchange=e=>{e.target.blur();api('incident/role',{role_id:e.target.value||null}).then(poll).catch(fail)};$('#bLv').onclick=()=>{window.selfLeft=true;api('incident/leave',{}).then(()=>{stop();return poll()}).then(()=>{window.selfLeft=false}).catch(e=>{window.selfLeft=false;fail(e)})};
    if($('#bMan'))$('#bMan').onclick=()=>{if(manual){manual=false;selfDraw();draw();return}toggleSheet(false);locStatus='Tippe auf die Karte, um deinen Standort zu setzen.';map.once('click',e=>{manual=true;sendPos({lat:e.latlng.lat,lon:e.latlng.lng});selfDraw();draw()})};
  }
  if(st.can_flow){if($('#bFl'))$('#bFl').onclick=()=>api('incident/flow',{flow_ms:spdFrom($('#fl').value)}).then(poll).catch(fail);flowPredBind(s);flowAreaBind(s)}
  if(st.can_manage){lbBind();if($('#bInv'))$('#bInv').onclick=invAdd;if($('#openJ'))$('#openJ').onchange=async e=>{const c=e.target;c.blur();if(c.checked&&!await ask('Allen den Beitritt erlauben? Alle Personen sehen den Einsatz dann und können ihn annehmen (ohne Alarm).')){c.checked=false;return}api('incident/open',{on:c.checked?1:0}).then(poll).catch(x=>{fail(x);poll()})};
    $('#bEnd').onclick=async()=>await ask('Einsatz für alle beenden?')&&api('incident/end',{}).then(poll).catch(fail);
    $('#bPls').onclick=()=>plsPick('PLS des Einsatzes',i.lat!=null?i.pls_at:i.alarm_at,(lat,lon,at)=>api('incident/pls',{lat,lon,at}));
    if($('#bPlsX'))$('#bPlsX').onclick=async()=>await ask('PLS des Einsatzes entfernen? Rettlinge ohne eigenen PLS haben dann kein Suchgebiet mehr.')&&api('incident/pls',{clear:1}).then(poll).catch(fail);
    if($('#stopOn'))$('#stopOn').onchange=e=>{const c=e.target;c.blur();api('incident/stops',{on:c.checked?1:0}).then(poll).catch(x=>{fail(x);poll()})}; // Flusssperren (Issue #182)
    if($('#airInc'))$('#airInc').onchange=e=>{const c=e.target;c.blur();api('incident/air/set',{on:c.checked?1:0}).then(poll).catch(x=>{fail(x);poll()})}; // Helikopter je Einsatz (Issue #73)
    $('#sheet').querySelectorAll('[data-rec]').forEach(b=>b.onclick=()=>{b.disabled=true;api('incident/record',{action:b.dataset.rec}).then(poll).catch(e=>{b.disabled=false;fail(e)})});
    // Öffentliche Ansicht ein/aus, anonym (Namen ausblenden) und mit Einsatzprotokoll (Issue #54); Häkchen verlieren den Fokus, damit das Menü wieder neu gezeichnet wird
    ['pubOn','pubAnon','pubLog'].forEach(k=>{const c=$('#'+k);if(c)c.onchange=async()=>{c.blur();if(k==='pubOn'&&c.checked&&!await ask('Öffentliche Ansicht einschalten?\n\nWer den Link hat, sieht ohne Anmeldung die Karte mit den Standorten der Einsatzkräfte, Markierungen, Bereichen und Rettlingen'+($('#pubLog').checked?', dazu das Einsatzprotokoll mit den Nachrichten':' (keine Nachrichten, kein Einsatzlog)')+'.')){c.checked=false;return}
      api('incident/public',k==='pubOn'?{on:c.checked}:k==='pubAnon'?{anon:c.checked}:{log:c.checked}).then(poll).catch(e=>{fail(e);poll()})}});
    if($('#bPubCp'))$('#bPubCp').onclick=()=>{const t=$('#pubUrl');t.select();(navigator.clipboard?navigator.clipboard.writeText(t.value):Promise.reject()).then(()=>toast('Link kopiert.')).catch(()=>{try{document.execCommand('copy');toast('Link kopiert.')}catch(e){}})}}}
// Übungsleitung (Issue #29): vorbereitete Elemente der Übung, erst nach der Freigabe für alle sichtbar und fürs Suchgebiet relevant
const EXK={pls:'PLS des Einsatzes',res:'Neuer Rettling',seen:'Rettling gesichtet',ext:'Neue externe Einsatzkraft',extdel:'Externe Einsatzkraft entfernen'};
function exWhat(j){const ref=(j.kind==='seen'||j.kind==='extdel')&&st.ex_injects.find(x=>x.id===j.ref_id),t=j.ago==null?', Zeitpunkt gibst du bei der Freigabe an':j.ago?`, Drift ab ${j.ago} min vor der Freigabe`:'';
  if(j.kind==='ext')return `Erfasst die externe Einsatzkraft «${j.name}» an diesem Standort.`;if(j.kind==='extdel')return `Entfernt die externe Einsatzkraft «${ref?ref.name:'?'}».`;
  return j.kind==='pls'?'Setzt den PLS des Einsatzes'+t+'.':j.kind==='res'?`Erfasst den Rettling «${j.name}» mit eigenem PLS${t}.`
    :j.ref_id==null?`Meldet einen gesichteten Rettling und erfasst ihn als ${j.name?'«'+j.name+'»':'«Unbekannter Rettling»'} mit PLS hier${t}.`:`Meldet «${ref?exRN(ref):'?'}» gesichtet und setzt den PLS neu${t}.`}
const exRN=x=>x.name||'Unbekannter Rettling'; // Sichtung ohne Rettling (ref_id NULL) erfasst einen neuen (name) oder unbekannten
// Freigabe mit Zeitpunkt des PLS: leer = jetzt, Zahl = Minuten vorher, HH:MM = Uhrzeit (liegt sie in der Zukunft, gilt der Vortag)
function exAgo(v){v=v.trim();if(!v)return 0;if(/^\d+$/.test(v))return +v;const m=v.match(/^(\d{1,2})[:.](\d{2})$/);if(!m||+m[1]>23||+m[2]>59)return null;
  const t=new Date();t.setHours(+m[1],+m[2],0,0);if(t-Date.now()>60000)t.setDate(t.getDate()-1);return Math.max(0,Math.round((Date.now()-t)/60000))}
function exRelAt(j){const d=dlg(`«${j.label}» freigeben`,`<div class="mut">${esc(exWhat(j).replace(', Zeitpunkt gibst du bei der Freigabe an',''))}${j.msg?'<br>Meldung an alle: '+esc(j.msg):''}</div>
    <label class="mut">Zeitpunkt des PLS (Beginn der Drift): leer = jetzt, Minuten vorher (z. B. 15) oder Uhrzeit (z. B. 14:20)<input id="xA" inputmode="numeric" autocomplete="off" placeholder="jetzt"></label><div class="mut" id="xAi"></div>`,
    async d=>{const a=exAgo($('#xA',d).value);if(a==null||a>1440)throw new Error('Zeitpunkt nicht erkannt: leer, Minuten (0 bis 1440) oder Uhrzeit wie 14:20');await api('ex/release',{id:j.id,ago:a});poll()},'Freigeben');
  const i=$('#xA',d),show=()=>{const a=exAgo(i.value);$('#xAi',d).textContent=a==null||a>1440?'Nicht erkannt':'PLS um '+new Date(Date.now()-a*60000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'})+(a?` (vor ${a} min)`:' (jetzt)')};i.oninput=show;show()}
function exSec(){const js=st.ex_injects||[],open=js.filter(j=>!j.released).length;
  return `<div class="mut" style="margin:.5rem 0"><b>Elemente der Übung:</b> ${open} offen, ${js.length-open} freigegeben.</div>`+(js.map(j=>{const ref=(j.kind==='seen'||j.kind==='extdel')&&js.find(x=>x.id===j.ref_id),blocked=(j.kind==='seen'||j.kind==='extdel')&&j.ref_id!=null&&!(ref&&ref.released);
    return `<div class="mcard"><b>${esc(j.label)}</b> <span class="mut">${EXK[j.kind]}${j.kind==='res'||j.kind==='ext'?': '+esc(j.name):j.kind==='extdel'?': '+esc(ref?ref.name:'?'):ref?': '+esc(exRN(ref)):j.kind==='seen'?(j.name?': neu, '+esc(j.name):': unbekannt'):''}${esc(fcs(j.lat,j.lon,' · '))}</span>${j.msg?`<div>Meldung: ${esc(j.msg)}</div>`:''}
      <div class="row" style="align-items:center">${j.released?`<span class="mut">✓ freigegeben ${fmtT(j.released)}${j.released_name?' von '+esc(j.released_name):''}</span>`:`<button class="pri" data-xr="${j.id}" ${blocked?`disabled title="${j.kind==='extdel'?'Zuerst die externe Einsatzkraft freigeben':'Zuerst den Rettling freigeben'}"`:''}>Freigeben</button>`}<button data-xz="${j.id}">Zeigen</button></div>${!j.released&&j.auto!=null?`<div class="mut">⏱ automatisch um ${new Date((st.incident.alarm_at+60*j.auto)*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'})}${blocked?(j.kind==='extdel'?', sobald die externe Einsatzkraft freigegeben ist':', sobald der Rettling freigegeben ist'):''}</div>`:''}</div>`}).join('')
    ||'<div class="mut">Keine vorbereiteten Elemente.</div>')+'<div class="mut" style="margin-top:.6rem">Nicht freigegebene Elemente sieht nur die Übungsleitung. Die Meldung geht bei der Freigabe als Nachricht an alle. Elemente mit ⏱ gibt der Server zur angegebenen Zeit selbst frei, du kannst sie auch früher freigeben.</div>'}
// Standort eines Elements kurz auf der Karte zeigen (nur für die Übungsleitung, nicht freigegeben = gestrichelt)
let exMark=null;function exShow(j){stopFollow();toggleSheet(false);if(exMark)map.removeLayer(exMark);
  exMark=L.circleMarker([j.lat,j.lon],{radius:12,color:'#e05cb0',weight:3,dashArray:j.released?null:'4',fillOpacity:.15}).bindTooltip(esc(j.label),{permanent:true,direction:'right'}).addTo(map);map.panTo([j.lat,j.lon]);
  const m=exMark;setTimeout(()=>{if(exMark===m){map.removeLayer(m);exMark=null}},8000)}
// Öffentliche Ansicht (Public Mode, nur Einsatzleitung): Link public.html?k=<public_token> zum Zuschauen ohne Login
const pubUrl=t=>location.origin+location.pathname.replace(/[^/]*$/,'')+'public.html?k='+t;
function pubSec(i){const u=i.public&&i.public_token?pubUrl(i.public_token):'';
  return `<label style="display:flex;gap:.5rem;align-items:center;margin:.4rem 0"><input type="checkbox" id="pubOn" ${i.public?'checked':''}> Zuschauen ohne Anmeldung erlauben</label><label style="display:flex;gap:.5rem;align-items:center;margin:.4rem 0"><input type="checkbox" id="pubAnon" ${i.public_anon?'checked':''}> Anonym: Namen ausblenden (nur Spezialrolle bzw. Einrückoption)</label><label style="display:flex;gap:.5rem;align-items:center;margin:.4rem 0"><input type="checkbox" id="pubLog" ${i.public_log?'checked':''}> Einsatzprotokoll zeigen (live, mit Nachrichten; anonym wie die Ansicht)</label>
    ${u?`<div class="row"><input id="pubUrl" readonly value="${esc(u)}" aria-label="Link zur öffentlichen Ansicht" onfocus="this.select()"><button id="bPubCp">Link kopieren</button><a class="btn" href="${esc(u)}" target="_blank" rel="noopener">Öffnen</a></div>`:''}<div class="mut">Sichtbar sind Karte, Standorte, Markierungen, Bereiche und Rettlinge${i.public_log?', dazu das Einsatzprotokoll mit den Nachrichten':', keine Nachrichten und kein Einsatzlog'}. Ausschalten macht den Link ungültig.</div>`}
function sendPos(p){lastPos=p;lastSent=Date.now();api('incident/location',p).then(()=>{locStatus='Standort wird geteilt ('+new Date().toLocaleTimeString(LOC)+')'}).catch(e=>{locStatus='Standort senden fehlgeschlagen: '+e.message})}
async function join(mode){const o=st&&st.my_inc,i=st&&st.incident;if(mode!=='declined'&&o&&i&&o.id!==i.id&&!await ask(`Du nimmst an «${o.kind_name}: ${o.message}» teil. Diesen Einsatz annehmen und den anderen verlassen?`))return;try{await api('incident/join',{mode});if(mode!=='declined'){track();menuTab='main'}await poll();if(mode!=='declined')focusArea()}catch(e){fail(e)}} // danach zurück aufs Einsatzgebiet
// Abstand zur nächsten Gewässerachse im geladenen Gewässernetz (Meter), Infinity ohne Daten
function waterDist(p){const ky=111320,kx=ky*Math.cos(p.lat*Math.PI/180);let best=Infinity;
  [...nets.values()].flatMap(n=>n.ways||[]).forEach(w=>{const g=w.geometry;for(let j=1;j<g.length;j++){const ax=(g[j-1].lon-p.lon)*kx,ay=(g[j-1].lat-p.lat)*ky,dx=(g[j].lon-g[j-1].lon)*kx,dy=(g[j].lat-g[j-1].lat)*ky,L=dx*dx+dy*dy,t=L?Math.max(0,Math.min(1,-(ax*dx+ay*dy)/L)):0;best=Math.min(best,Math.hypot(ax+t*dx,ay+t*dy))}});return best}
// Abstand zur Gewässerachse für die Wasserzeit (Issue #241), nur mit geladenem Gewässernetz und für den eigenen Einsatz
const wdOf=p=>{if(st&&st.my_inc&&st.incident&&st.my_inc.id!==st.incident.id)return{};const d=waterDist(p);return isFinite(d)?{wd:Math.round(Math.min(d,9999))}:{}};
function sendPos(p){lastPos=p;lastSent=Date.now();api('incident/location',{lat:p.lat,lon:p.lon,water:st&&st.my_inc&&st.incident&&st.my_inc.id!==st.incident.id?0:waterDist(p)<WATER_M?1:0,...wdOf(p),manual:manual?1:0}).then(()=>{locStatus='Standort wird geteilt ('+new Date().toLocaleTimeString(LOC)+')'}).catch(e=>{locStatus='Standort senden fehlgeschlagen: '+e.message})}
function track(){if(watchId!=null||hb)return;
  if(!navigator.geolocation){locStatus='Dieses Gerät kann den Standort nicht bestimmen (Test: manuell setzen).';return}
  watchId=navigator.geolocation.watchPosition(p=>{if(manual)return;const q={lat:p.coords.latitude,lon:p.coords.longitude};Date.now()-lastSent>3000?sendPos(q):lastPos=q},
    e=>{locStatus='Standort nicht verfügbar: '+(e.code===1?'Zugriff verweigert. Standortfreigabe im Browser erlauben (HTTPS nötig).':e.message);if(e.code===1)stNoPos()},{enableHighAccuracy:true,maximumAge:5000,timeout:20000});
  hb=setInterval(()=>{if(lastPos&&Date.now()-lastSent>10000)sendPos(lastPos)},5000)}
function stop(){if(watchId!=null&&navigator.geolocation)navigator.geolocation.clearWatch(watchId);watchId=null;clearInterval(hb);hb=null}
function photo(e){const f=e.target.files[0];if(!f)return;const img=new Image();img.onload=()=>{const c=document.createElement('canvas');c.width=c.height=96;const x=c.getContext('2d'),s=Math.min(img.width,img.height);x.drawImage(img,(img.width-s)/2,(img.height-s)/2,s,s,0,0,96,96);const d=c.toDataURL('image/jpeg',.8);api('me/photo',{photo:d}).then(()=>{me.photo=d;prefsDraw()}).catch(fail)};img.src=URL.createObjectURL(f)}
// Einsatz oder Übung starten (getrennte Knöpfe, Issue #64): ex 0 = scharfer Einsatz, 1 = Übung
