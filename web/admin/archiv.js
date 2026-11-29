// Verwaltung: Einsatzarchiv-Export (Issue #250). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
// Je beendetem Einsatz in der Einsatzstatistik (Recht archive): ein ZIP mit allen Daten (einsatz.json, je Tabelle CSV), Einsatzlog als PDF und CSV, Nachrichten,
// After Action Review (gesichertes PDF bzw. aktuelles mit dem Recht aar), Standortverläufe (GeoJSON und GPX je Person, Rettling, Fahrzeug, Luftfahrzeug), Durchsagen
// mit Transkript und LIESMICH.txt mit Stand, Version und Prüfsummen (SHA-256). Quelle: aktueller Stand oder die Sicherung vor dem Anonymisieren (archive/start → src).
// Der Server liefert die Daten (archive/start, archive/table, archive/file); hier entstehen PDF (aarPdf) und ZIP (JSZip) mit den Helfern des Datenschutzauszugs (dsCsv, dsT …).
async function archFile(q){const r=await fetch(`${API}?r=archive/file&${q}`,{headers:{'X-Token':token||''}});if(!r.ok){const j=await r.json().catch(()=>({}));throw new Error(j.error||'HTTP '+r.status)}return r.blob()}
// Dialog: Quelle (aktuell oder gesichert), anonym, Sprachaufnahmen
async function archDlg(x){let I;try{I=await api('archive/info&id='+x.id)}catch(e){return fail(e)}
  const snap=I.snap,forced=!!I.forced;
  const d=dlg('Einsatzarchiv exportieren',`<div class="mut">${esc(x.message||'')}</div>
    <div class="mut">Ein ZIP mit allen Daten des Einsatzes (JSON und CSV), dem Einsatzlog als PDF und CSV, den Nachrichten, dem After Action Review, den Standortverläufen (GeoJSON und GPX), den Durchsagen mit Transkript und einer Datei LIESMICH.txt mit Stand, Version der App und Prüfsummen. Der Export steht im Applikationslog.</div>
    ${snap?`<label class="chk"><input type="radio" name="arS" value="snap" checked> <span>Sicherung vor dem Anonymisieren vom ${esc(dsT(snap.created))}<br><small class="mut">vollständig, mit allen Namen${snap.voice?`, ${snap.voice} Sprachaufnahmen`:''}</small></span></label>
      <label class="chk"><input type="radio" name="arS" value="live"> <span>Aktueller Stand${forced?'<br><small class="mut">anonymisiert</small>':''}</span></label>`:`<div class="mut">${I.auto?'Eine Sicherung vor dem Anonymisieren entsteht automatisch vor der ersten endgültigen Stufe der Anonymisierung.':'Für diesen Einsatztyp ist die automatische Sicherung vor dem Anonymisieren ausgeschaltet (Verwaltung → Anonymisierung).'}</div>`}
    <label class="chk"><input type="checkbox" id="arA"> Anonym</label>
    <div class="mut" id="arAH"></div>
    ${snap||I.voice?`<label class="chk"><input type="checkbox" id="arV" checked> Sprachaufnahmen</label>`:''}
    <div class="mut" id="arP" aria-live="polite"></div>`,async d=>{const src=(d.querySelector('[name=arS]:checked')||{}).value||'live';await archExport(x,src,$('#arA',d).checked,!!($('#arV',d)||{}).checked,t=>{$('#arP',d).textContent=t})},'Exportieren');
  // aktueller Stand nach einer Stufe der Anonymisierung: immer anonym; anonym = ohne Sprachaufnahmen und ohne gesichertes Review
  const upd=()=>{const src=(d.querySelector('[name=arS]:checked')||{}).value||'live',lock=src==='live'&&forced,a=$('#arA',d),v=$('#arV',d);
    if(lock)a.checked=true;a.disabled=lock;
    $('#arAH',d).textContent=lock?'Der Einsatz ist anonymisiert: Der aktuelle Stand lässt sich nur anonym exportieren.':'Anonym stehen statt Namen Bezeichnungen wie «Einsatzkraft 1» oder «Rettling 1», ohne Beschreibungen der Rettlinge, Antworten des Feedbacks, Sprachaufnahmen und gesichertes After Action Review.';
    if(v){const n=src==='snap'?snap.voice:I.voice;v.disabled=a.checked||!n;v.parentElement.style.display=n?'':'none'}};
  d.querySelectorAll('[name=arS],#arA').forEach(e=>e.onchange=upd);upd()}
const arIso=t=>t?new Date(t*1000).toISOString():'';
// Export: Daten seitenweise laden, Dateien zusammenstellen, Prüfsummen berechnen, ZIP speichern
async function archExport(x,src,anon,voice,say){
  say('Übersicht wird geladen …');const s=await api('archive/start',{id:x.id,src,anon:anon?1:0}),m=s.meta,T={};anon=!!s.anon;
  for(const [n,t] of s.tables.entries()){T[t.t]=[];if(!t.n)continue;let o=0;
    while(o!=null){say(`Tabelle ${n+1} von ${s.tables.length}: ${t.label} (${T[t.t].length} von ${t.n}) …`);const r=await api('archive/table',{id:x.id,src,anon:anon?1:0,t:t.t,o});T[t.t].push(...r.rows);o=r.next}}
  const inc=T.incidents[0]||{},R=s.refs||{},P={};(R.people||[]).forEach(p=>P[p.id]=p);
  const ix=(l,id)=>(l||[]).find(y=>y.id===id);
  // Person aus einer Spalte: anonym steht die Bezeichnung schon im Feld, sonst die ID des Kontos
  const who=u=>u==null?'':typeof u==='string'?u:P[u]?P[u].name:'Person '+u;
  const files=[],add=(name,data)=>files.push([name,data]),D=dsD(),base=`Einsatzarchiv_${D}_${dsFn(inc.message||x.message)}`;
  const kind=R.kind||kindOf(x),miss=[];
  // Lesbare Fassung: Einsatz, Kräfte, Rettlinge, Externe, Log, Nachrichten
  say('PDF wird erstellt …');
  const B=dsHead(m,'Einsatzarchiv',inc.message||x.message||'');
  B.push({t:'kv',rows:[['Einsatztyp',kind.name||'–'],['Alarm',dsT(inc.alarm_at)],['Ende',dsT(inc.ended_at)],['Ort (PLS)',dsC(inc.lat,inc.lon)],
    ['Quelle',s.src==='snap'?`Sicherung vor dem Anonymisieren vom ${dsT(s.snap_at)} (Stand der Software ${s.snap_version||'–'})`:'Aktueller Stand'],
    ['Namen',anon?'anonymisiert (Bezeichnungen statt Namen)':'mit Namen'],['Anonymisierung beim Export',anonChips(inc).replace(/<[^>]+>/g,' ').replace(/\s+/g,' ').trim()||'keine']]});
  const mode=v=>((R.modes||[]).find(y=>y.code===v||String(y.id)===String(v))||{}).name||'',role=id=>(ix(R.roles,id)||{}).name||'';
  const sec=(h,head,w,rows)=>{if(rows.length)B.push({t:'h',x:`${h} (${rows.length})`},{t:'table',head,w,rows})};
  sec('Teilnahmen',['Person','Einrückoption','Spezialrolle','Ausgetreten'],[1800,1200,1200,800],T.participants.map(p=>[p.label||who(p.user_id),p.mode==='declined'?'abgelehnt':mode(p.mode)||p.mode||'–',role(p.role_id)||'–',p.left_at?dsT(p.left_at):'–']));
  sec('Rettlinge',['Bezeichnung','Beschreibung','Gerettet'],[1500,2500,1000],T.rescuees.map(r=>[r.name+(r.removed?' (entfernt)':''),r.descr||'–',r.rescued_at?dsT(r.rescued_at):'–']));
  sec('Externe Einsatzkräfte',['Bezeichnung','Beschreibung','Erfasst'],[1500,2500,1000],T.externals.map(r=>[r.name+(r.removed?' (entfernt)':''),r.descr||'–',dsT(r.created)]));
  sec('Einsatzlog',['Zeit','Eintrag'],[900,4100],T.incident_log.map(l=>[dsT(l.ts),[l.actor||who(l.user_id),l.text].filter(Boolean).join(' ')]));
  sec('Nachrichten',['Zeit','Von','An','Text'],[800,900,900,2400],T.messages.map(n=>[dsT(n.created),n.from_label||who(n.from_user),n.to_label||(n.recipients==null?'alle':typeof n.recipients==='string'&&!n.recipients.startsWith('[')?n.recipients:(JSON.parse(n.recipients||'[]')||[]).map(who).join(', ')),n.text||'']));
  B.push({t:'note',x:`Alle Daten in maschinenlesbarer Form: einsatz.json und tabellen/ (CSV). Erstellt am ${dsT(m.at)} von ${m.by}.`});
  add('log.pdf',await aarPdf(B,await dsImg(m.logo),'Einsatzarchiv '+(inc.message||'')));
  const q=v=>'"'+String(v??'').replace(/"/g,'""')+'"',csv=rows=>'﻿'+rows.map(r=>r.map(q).join(';')).join('\r\n');
  add('log.csv',csv([['Zeit','Zeit (ISO)','Art','Person','Eintrag'],...T.incident_log.map(l=>[dsT(l.ts),arIso(l.ts),l.kind,l.actor||who(l.user_id),l.text])]));
  if(T.messages.length)add('nachrichten.csv',csv([['Zeit','Zeit (ISO)','Von','An','Text'],...T.messages.map(n=>[dsT(n.created),arIso(n.created),n.from_label||who(n.from_user),n.to_label||n.recipients||'alle',n.text])]));
  // After Action Review: gesichertes PDF (nicht anonym), sonst das aktuelle mit den Rechten des Reviews; die Angaben stehen immer in einsatz.json
  if(s.arch_pdf){say('After Action Review wird geladen …');try{add('aar_gesichert.pdf',await archFile(`id=${x.id}&src=${s.src}&kind=arch`))}catch(e){miss.push('aar_gesichert.pdf')}}
  else if(s.aar.status!=null&&!s.aar.sealed&&aarC&&(can('aar')||can('aar_rel'))){say('After Action Review wird erstellt …');
    try{const r=await api('aar/get&id='+x.id+(anon?'&anon=1':''));await aarImgs(r);add('aar.pdf',await aarPdf(aarModel(r,{log:aarLogOn()}),await aarLogo(),aarC.cfg.title))}catch(e){miss.push('aar.pdf')}}
  // Standortverläufe: je Person bzw. Rettling (track), Fahrzeug (vehicle_seen), Luftfahrzeug (air_track); GeoJSON gesamt und GPX je Spur
  const G=new Map(),grp=(k,name,art,p)=>{let g=G.get(k);if(!g)G.set(k,g={name,art,pts:[]});g.pts.push(p)};
  T.track.forEach(p=>p.rescuee_id?grp('r'+p.rescuee_id,(ix(T.rescuees,p.rescuee_id)||{}).name||'Rettling '+p.rescuee_id,'Rettling',p):grp('u'+p.user_id,who(p.user_id)||'Person','Person',p));
  T.vehicle_seen.forEach(p=>grp('v'+p.vehicle_id,(ix(R.vehicles,p.vehicle_id)||{}).name||'Fahrzeug '+p.vehicle_id,'Fahrzeug',p));
  T.air_track.forEach(p=>grp('a'+p.hex,[p.cs,p.reg].filter(Boolean).join(' ')||p.hex,'Luftfahrzeug',p));
  if(G.size){const X=v=>String(v??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])),seen={};
    const L=[...G.values()].map(g=>{g.pts.sort((a,b)=>a.ts-b.ts);return g});
    add('spuren/spuren.geojson',JSON.stringify({type:'FeatureCollection',features:L.map(g=>({type:'Feature',properties:{name:g.name,art:g.art,von:arIso(g.pts[0].ts),bis:arIso(g.pts[g.pts.length-1].ts),punkte:g.pts.length,zeiten:g.pts.map(p=>arIso(p.ts))},
      geometry:g.pts.length>1?{type:'LineString',coordinates:g.pts.map(p=>[p.lon,p.lat])}:{type:'Point',coordinates:[g.pts[0].lon,g.pts[0].lat]}}))}));
    L.forEach(g=>{let f=dsFn(g.art+'_'+g.name);f=seen[f]?f+'_'+(++seen[f]):(seen[f]=1,f);
      add(`spuren/${f}.gpx`,`<?xml version="1.0" encoding="UTF-8"?>\n<gpx version="1.1" creator="Swiftwater Rescue" xmlns="http://www.topografix.com/GPX/1/1">\n<metadata><name>${X(g.name)}</name><desc>${X(g.art+' · '+(inc.message||''))}</desc></metadata>\n<trk><name>${X(g.name)}</name><type>${X(g.art)}</type><trkseg>\n${g.pts.map(p=>`<trkpt lat="${+p.lat}" lon="${+p.lon}">${p.alt!=null?`<ele>${Math.round(p.alt*0.3048)}</ele>`:''}<time>${arIso(p.ts)}</time></trkpt>`).join('\n')}\n</trkseg></trk>\n</gpx>\n`)})}
  // Durchsagen: Aufnahmen (nicht anonym) und Liste mit Transkript
  const ch=id=>(ix(R.channels,id)||{}).name||(id?'Kanal '+id:''),vf={};
  if(voice&&!anon)for(const [n,v] of s.voice.entries()){say(`Durchsagen ${n+1} von ${s.voice.length} …`);const t=new Date(v.rec_at*1000),p2=n=>String(n).padStart(2,'0'),f=`durchsagen/${t.getFullYear()}-${p2(t.getMonth()+1)}-${p2(t.getDate())}_${p2(t.getHours())}-${p2(t.getMinutes())}-${p2(t.getSeconds())}_${v.id}.${dsExt(v.mime)}`;
    try{add(f,await archFile(`id=${x.id}&src=${s.src}&kind=voice&f=${v.id}`));vf[v.id]=f}catch(e){miss.push(f)}}
  if(T.voice.length)add('durchsagen/durchsagen.csv',csv([['Zeit','Zeit (ISO)','Kanal','Von','Dauer (s)','Transkript','Aufnahme'],...T.voice.map(v=>[dsT(v.rec_at),arIso(v.rec_at),ch(v.channel_id),v.from_label||who(v.user_id),Math.round((v.dur_ms||0)/100)/10,v.transcript||'',vf[v.id]||(v.audio_del?'gelöscht':anon?'nicht im anonymen Archiv':voice?'–':'nicht exportiert')])]));
  // alle Daten
  add('einsatz.json',JSON.stringify({archiv:{quelle:s.src,gesichert_am:s.snap_at,anonym:anon?1:0,erstellt_am:m.at,erstellt_von:m.by,organisation:m.org,version:m.version,version_sicherung:s.snap_version},verweise:anon?null:R,tabellen:T},null,1));
  s.tables.forEach(t=>{if(T[t.t].length)add(`tabellen/${t.t}.csv`,dsCsv(T[t.t]))});
  // Prüfsummen und LIESMICH.txt
  say('Prüfsummen werden berechnet …');const enc=new TextEncoder(),sums=[];
  for(const [f,v] of files)sums.push(`${await aarHex(typeof v==='string'?enc.encode(v):await v.arrayBuffer())}  ${f}`);
  add('LIESMICH.txt',[`Einsatzarchiv: ${inc.message||x.message||''}`,`Einsatztyp ${kind.name||'–'}, Alarm ${dsT(inc.alarm_at)}, Ende ${dsT(inc.ended_at)}`,`Organisation ${m.org||'–'}`,
    `Erstellt am ${dsT(m.at)} von ${m.by}, Stand der Software ${m.version}`,s.src==='snap'?`Quelle: Sicherung vor dem Anonymisieren vom ${dsT(s.snap_at)} (Stand der Software ${s.snap_version||'–'})`:'Quelle: aktueller Stand',
    anon?'Anonym: Bezeichnungen wie «Einsatzkraft 1» statt Namen, ohne Beschreibungen der Rettlinge, Antworten des Feedbacks und Sprachaufnahmen.':'Mit Namen, Standorten und Inhalten: vertraulich behandeln.','',
    'Inhalt','log.pdf  lesbare Fassung (Einsatz, Teilnahmen, Rettlinge, Externe, Einsatzlog, Nachrichten)','log.csv, nachrichten.csv  Einsatzlog und Nachrichten (Semikolon, UTF-8)',
    'einsatz.json  alle Daten je Tabelle; Zeiten als Unix-Zeit in Sekunden, Koordinaten WGS84; verweise = Namen zu den IDs (Personen, Einrückoptionen, Spezialrollen, Kanäle, Fahrzeuge)','tabellen/  je Tabelle eine CSV-Datei',
    'aar.pdf bzw. aar_gesichert.pdf  After Action Review (falls vorhanden)','spuren/  Standortverläufe als GeoJSON (alle) und GPX (je Person, Rettling, Fahrzeug, Luftfahrzeug)','durchsagen/  Sprachaufnahmen und Liste mit Transkript',
    'Zugangstoken sind entfernt («(entfernt)»).',...(miss.length?['',`Nicht geladen: ${miss.join(', ')}`]:[]),'','Prüfsummen (SHA-256, prüfen z. B. mit «sha256sum -c» im Ordner)',...sums,''].join('\r\n'));
  say('ZIP wird erstellt …');await loadJs(AAR_LIB.zip);const z=new JSZip();for(const [f,v] of files)z.file(f,v);
  aarSave(await z.generateAsync({type:'blob',compression:'DEFLATE'}),base+'.zip');if(miss.length)toast(miss.length+' Datei(en) fehlen im Archiv.','info')}
