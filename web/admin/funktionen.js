// Verwaltung: Koordinaten, Funktionen, Flussdistanz, Navigation, Direktanruf, Wasserzeit, Notruf, Passwortregeln, Sprache, Einsatzsymbole, AI-Assistent. Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Koordinatensystem (Standard für alle, pro Person in der Einsatz-App unter «Konto» übersteuerbar) ---------- */
async function loadCoords(){const el=$('#sC');let s;try{s=await api('settings')}catch(e){return secErr(el,'Koordinaten',e)}
  el.innerHTML=`<h2>Koordinaten &amp; Einheiten</h2><div data-inst><label class="mut">Standard-Koordinatensystem ${instH} für die Anzeige<select id="cS">${Object.entries(COORD_SYS).map(([k,v])=>`<option value="${k}" ${k===s.coord_sys?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    <div class="mut">Gilt für alle, die in der Einsatz-App unter «Konto» nichts anderes gewählt haben. Beispiel Brugg AG: ${esc(fmtC(47.4815,8.208,s.coord_sys))}</div></div>
    <div data-inst style="margin-top:1rem"><label class="mut">Standard-Einheit der Geschwindigkeiten ${instH}<select id="cSp">${Object.entries(SPEED_UNITS).map(([k,v])=>`<option value="${k}" ${k===(s.speed_unit||'ms')?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    <div class="mut">Fliessgeschwindigkeit, Flussdistanz und Helikopter. Gilt für alle, die im Profil nichts anderes gewählt haben, und für die öffentliche Ansicht. Beispiel: ${esc(fmtSpd(1.8,s.speed_unit||'ms'))}</div></div>`;
  $('#cSp').onchange=e=>{const v=e.target.value;e.target.disabled=true;api('settings/save',{speed_unit:v}).then(()=>{toast('Gespeichert.','ok');if(me)me.speed_default=v;loadCoords()}).catch(x=>{fail(x);loadCoords()})};
  $('#cS').onchange=e=>{const v=e.target.value;e.target.disabled=true;api('settings/save',{coord_sys:v}).then(()=>{toast('Gespeichert.','ok');loadCoords()}).catch(x=>{fail(x);loadCoords()})}}
/* ---------- Funktionen (Issue #35): je Einsatztyp ein- oder ausschalten ---------- */
// Liste und Bezeichnungen kommen vom Server (FEATURES in api/index.php); gespeichert werden die ausgeschalteten je Einsatztyp
async function loadFeat(){const el=$('#sFn');let s;try{s=await api('settings')}catch(e){return secErr(el,'Funktionen',e)}
  const fs=s.features||[],ks=s.kinds||[];
  el.innerHTML=`<h2>Funktionen</h2><div class="mut">Ausgeschaltete Funktionen erscheinen in der Einsatz-App nicht (Kartenknopf, Fenster, Kartenebene, Menü), und der Server lehnt sie ab. Die Einstellung gilt sofort, auch im laufenden Einsatz. Bereits erfasste Daten bleiben erhalten (Einsatzlog, Replay). Beim Ausschalten endet eine laufende Aufzeichnung, und der Link der öffentlichen Ansicht wird ungültig. Ohne Suchgebiet zeigt die Karte nur die PLS, und für das Suchgebiet werden kein Gewässernetz mehr geladen.</div>
    <div class="mut">${instH}</div><div class="tw" data-inst><table><thead><tr><th>Funktion</th>${ks.map(k=>`<th>${esc(k.name)}</th>`).join('')}</tr></thead><tbody>${fs.map(f=>`<tr><td>${esc(f.name)}</td>${ks.map(k=>`<td><input type="checkbox" data-fk="${esc(f.k)}" data-ft="${k.id}" ${(s.feat_on[k.id]||{})[f.k]!==0?'checked':''} aria-label="${esc(f.name)}: ${esc(k.name)}"></td>`).join('')}</tr>`).join('')}</tbody></table></div>
    <div class="mut">Die Flussdistanz gibt es auch ohne laufenden Einsatz (☰ → Werkzeuge). Dort ist sie verfügbar, solange sie für einen Einsatztyp eingeschaltet ist. Für alle aus, verschwindet sie ganz.</div>`;
  el.onchange=e=>{const c=e.target;if(!c.dataset.fk)return;const all=[...el.querySelectorAll('[data-fk]')],off={};ks.forEach(k=>off[k.id]=[]);
    all.forEach(x=>{if(!x.checked)off[x.dataset.ft].push(x.dataset.fk)});all.forEach(x=>x.disabled=true);
    api('settings/save',{features:off}).then(()=>toast('Gespeichert.','ok')).catch(e=>{c.checked=!c.checked;fail(e)}).finally(()=>all.forEach(x=>x.disabled=false))}}
/* ---------- Werkzeug Flussdistanz: angezeigte Vergleichsgeschwindigkeiten ---------- */
async function loadRd(){const el=$('#sF');let s;try{s=await api('settings')}catch(e){return secErr(el,'Flussdistanz',e)}
  el.innerHTML=`<h2>Flussdistanz</h2><div class="mut">Das Werkzeug «Flussdistanz» in der Einsatz-App zeigt neben der Treibzeit mit der Fliessgeschwindigkeit die Dauer für diese Geschwindigkeiten (z. B. Boot, Fahrzeug).</div>
    <label class="mut">Geschwindigkeiten in km/h, durch Komma getrennt (1 bis 6 Werte, je 1–200, Standard 10, 20, 30)<input id="rdS" value="${esc(s.rd_speeds.join(', '))}" inputmode="decimal"></label>${sbar('rdSv')}`;dirtyWire(el);
  $('#rdSv').onclick=()=>{const v=$('#rdS').value.replace(/km\/h/gi,' ').split(/[,;\s]+/).filter(Boolean); // «km/h» darf mitgeschrieben werden
    api('settings/save',{rd_speeds:v}).then(()=>{toast('Gespeichert. Die Einsatz-App übernimmt die Werte beim nächsten Laden.');loadRd()}).catch(fail)}}
/* ---------- Navigation (Issue #79): verfügbare Apps und Standard ---------- */
async function loadNav(){const el=$('#sNv');let s;try{s=await api('settings')}catch(e){return secErr(el,'Navigation',e)}
  const as=s.nav_apps||[];
  el.innerHTML=`<h2>Navigation</h2><div class="mut">Der Knopf 🧭 in der Einsatz-App übergibt das Ziel direkt an die Navigations-App, ohne Auswahl. Jede Person kann unter «Konto» eine der eingeschalteten Apps wählen, sonst gilt der Standard. Ob die Funktion überhaupt angeboten wird, steht unter «Funktionen».</div>
    ${as.map(a=>`<label class="row" style="align-items:center"><input type="checkbox" data-na="${esc(a.k)}" ${a.on?'checked':''}> <span>${esc(a.name)}</span></label>`).join('')}
    <label class="mut">Standard<select id="nvD">${as.filter(a=>a.on).map(a=>`<option value="${esc(a.k)}" ${a.k===s.nav_default?'selected':''}>${esc(a.name)}</option>`).join('')}</select></label>
    <div class="mut">Apple Karten gibt es unter Android nicht, «Andere App» nur unter Android. Ist die gewählte App auf einem Gerät nicht verfügbar, nimmt die App den Standard, sonst Google Maps.</div>${sbar('nvSv')}`;dirtyWire(el);
  // Standard nur aus den eingeschalteten
  el.querySelectorAll('[data-na]').forEach(c=>c.onchange=()=>{const d=$('#nvD'),v=d.value,on=as.filter(a=>el.querySelector(`[data-na="${a.k}"]`).checked);
    d.innerHTML=on.map(a=>`<option value="${esc(a.k)}" ${a.k===v?'selected':''}>${esc(a.name)}</option>`).join('')});
  $('#nvSv').onclick=()=>{const off=[...el.querySelectorAll('[data-na]')].filter(x=>!x.checked).map(x=>x.dataset.na);if(off.length>=as.length)return toast('Mindestens eine App muss eingeschaltet bleiben.','err');
    api('settings/save',{nav_off:off,nav_default:$('#nvD').value}).then(()=>{toast('Gespeichert.','ok');loadNav()}).catch(fail)}}
/* ---------- Direktanruf (Issue #44): Telefonnummer der Einsatzkräfte anzeigen und anrufen ---------- */
async function loadTel(){const el=$('#sTel');let s;try{s=await api('settings')}catch(e){return secErr(el,'Direktanruf',e)}
  const c=s.phone||{},w=s.phone_who||{},ck=(k,t)=>`<label class="row" style="align-items:center"><input type="checkbox" data-tk="${k}" ${c[k]?'checked':''}> <span>${t}</span></label>`;
  el.innerHTML=`<h2>Direktanruf</h2><div class="mut">Im laufenden Einsatz stehen bei den Einsatzkräften (Fenster «Einsatzkräfte» und Personeninfo) ihre Telefonnummern; «Anrufen» öffnet die Telefon-App des Geräts. Ob die Funktion je Einsatztyp angeboten wird, steht unter «Funktionen» («Direktanruf»). Sind beide Häkchen aus, ist der Direktanruf ganz aus.</div>
    ${ck('show','Telefonnummer anzeigen')}${ck('call','Knopf «Anrufen»')}
    <label class="mut">Sichtbar für<select id="tlW">${Object.entries(w).map(([k,v])=>`<option value="${esc(k)}" ${k===c.who?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    ${ck('self','Jede Person pflegt die eigene Nummer im Profil (sonst nur über «Benutzer»)')}
    <div class="mut">Die Nummer erscheint nur bei Personen, die den Einsatz angenommen haben und noch dabei sind, und nur für Personen, die selbst teilnehmen (bzw. die Einsatzleitung). Nicht in der öffentlichen Ansicht und nicht im Replay. Die Nummern erfasst man unter Personen → «Benutzer».</div>${sbar('tlSv')}`;dirtyWire(el);
  $('#tlSv').onclick=()=>{const p={who:$('#tlW').value};el.querySelectorAll('[data-tk]').forEach(c=>p[c.dataset.tk]=c.checked?1:0);
    api('settings/save',{phone:p}).then(()=>{toast('Gespeichert.','ok');loadTel()}).catch(fail)}}
// Zeile der Wasserzeiten im After Action Review (aar/get liefert wt, Issue #241)
const aarWtRow=w=>{const d=Math.round(((w.end_at||w.start_at)-w.start_at)/60);return[w.name,aarTm(w.start_at)+' – '+(w.end_at?aarTm(w.end_at):'Ende')+(w.auto?' (automatisch erkannt)':''),d+' min',w.suit+', '+(w.temp!=null?w.temp.toLocaleString(LOC)+' °C':'Temperatur unbekannt'),Math.round(w.lim_s/60)+' min'+(w.warned===2?' (überschritten)':w.warned===1?' (Vorwarnung)':'')]};
/* ---------- Wasserzeit (Issue #241): Richtwerte je Kälteschutz und Wassertemperatur, Warnungen, automatische Erkennung (Einstellung wtime, Recht cfg_func) ---------- */
async function loadWt(D){const el=$('#sWt');let r;try{r=D&&D.cfg&&D.suits?D:await api('wtime/cfg')}catch(e){return secErr(el,'Wasserzeit',e)}
  const c=r.cfg,su=r.suits,b=c.bands,lbl=i=>i===0?`unter ${b[0]} °C`:i===b.length?`ab ${b[b.length-1]} °C`:`${b[i-1]}–${b[i]} °C`,num=k=>numCard('wt_'+k,r.num[k][2],c[k],'',r.num[k][0],r.num[k][1],1,r.def[k]);
  const head=`<tr><th>Kälteschutz</th>${[...Array(b.length+1)].map((_,i)=>`<th>${lbl(i)}</th>`).join('')}<th>Angeboten</th></tr>`;
  const row=k=>`<tr><td><b>${esc(su[k][0])}</b><small class="mut" style="display:block">${esc(su[k][1])}</small></td>${c.min[k].map((m,i)=>`<td><input type="number" min="1" max="600" step="1" data-wm="${k}:${i}" value="${m}" aria-label="${esc(su[k][0])}, ${esc(lbl(i))}, Minuten" style="width:5em"></td>`).join('')}<td><input type="checkbox" data-wo="${k}" ${c.off.includes(k)?'':'checked'} aria-label="${esc(su[k][0])} anbieten"></td></tr>`;
  el.innerHTML=`<h2>Wasserzeit</h2><div class="mut">Überwachung der Zeit im Wasser für Swimmer und Bootsbesatzungen im Wasser, ähnlich der Atemschutzüberwachung (Unterkühlung). Im Einsatz startet man sie im Menü («Ich gehe ins Wasser») oder die Einsatzleitung für andere; optional erkennt die App sie selbst. Die Temperatur kommt von der nächsten BAFU-Station mit Wassertemperatur, die Einsatzleitung kann sie von Hand setzen; ohne Temperatur gilt die kälteste Stufe. Ob die Funktion je Einsatztyp angeboten wird, steht unter «Funktionen» («Wasserzeit»).</div>
    <div class="scard"><h3>Richtwerte in Minuten</h3><div class="mut">Höchstzeit im Wasser je Kälteschutz und Wassertemperatur. Die Vorgaben sind ein Vorschlag für aktive Arbeit in der Strömung; bitte mit den Ausbildungsunterlagen der Organisation abgleichen. Anstrengung, Wind, Erschöpfung und wiederholte Einsätze verkürzen die Zeit.</div>
      <label class="mut">Grenzen der Temperaturstufen (°C, aufsteigend, mit Komma oder Leerzeichen getrennt, höchstens 8)<input id="wtB" value="${esc(b.join(', '))}"></label>
      <div style="overflow-x:auto"><table class="crew">${head}${Object.keys(su).map(row).join('')}</table></div>
      <label class="mut">Vorgabe beim Start<select id="wtD">${Object.keys(su).map(k=>`<option value="${k}" ${k===c.def?'selected':''}>${esc(su[k][0])}</option>`).join('')}</select></label>
      <div class="mut">Gewählt wird je Person, die App merkt sich den zuletzt gewählten Kälteschutz. Geänderte Grenzen der Stufen übernimmt die Tabelle nach dem Speichern.</div>${sbar('wtS1','Speichern','<button id="wtDef">Vorgaben einsetzen</button>')}</div>
    <div class="scard"><h3>Warnungen</h3><div class="anums">${num('warn')}</div>
      <label class="mut">Stufe der Meldung bei Vorwarnung und beim Erreichen des Richtwerts<select id="wtL">${Object.entries(r.lvls).map(([k,v])=>`<option value="${k}" ${k===c.lvl?'selected':''}>${esc(v[0])}</option>`).join('')}</select></label>
      <div class="mut">Die Meldung geht an die Person im Wasser und an die Einsatzleitung (Push und in der App) und steht im Einsatzlog.</div>${sbar('wtS2')}</div>
    <div class="scard"><h3>Automatisch erkennen</h3><label class="row" style="align-items:center"><input type="checkbox" id="wtA" style="flex:0 0 auto" ${c.auto?'checked':''}> <span>Wasserzeit automatisch starten und beenden, wenn das Gerät im Wasser ist</span></label>
      <div class="anums">${num('auto_m')}${num('auto_s')}${num('stop_s')}${num('radius_km')}</div>
      <div class="mut">Das Gerät vergleicht seinen Standort mit dem geladenen Gewässernetz (Funktion «Suchgebiet»). Nicht gezählt werden Personen in einem Fahrzeug (Beacon, z. B. Boot) und Fahrten. Automatisch gestartete Wasserzeiten enden, wenn das Gerät wieder an Land ist; von Hand gestartete beendet man von Hand. Die Person erhält beim automatischen Start einen Hinweis.</div>${sbar('wtS3')}</div>`;dirtyWire(el);
  const gather=()=>{const n={...c,min:JSON.parse(JSON.stringify(c.min))};n.bands=$('#wtB').value.split(/[;,\s]+/).filter(Boolean).map(Number).filter(x=>!isNaN(x));
    el.querySelectorAll('[data-wm]').forEach(i=>{const[k,j]=i.dataset.wm.split(':');n.min[k][+j]=+i.value});n.off=[...el.querySelectorAll('[data-wo]')].filter(i=>!i.checked).map(i=>i.dataset.wo);
    n.def=$('#wtD').value;n.lvl=$('#wtL').value;n.auto=$('#wtA').checked?1:0;Object.keys(r.num).forEach(k=>n[k]=+$('#wt_'+k).value);return n};
  const save=()=>api('wtime/cfg/save',{cfg:gather()}).then(()=>{toast('Gespeichert.','ok');loadWt()}).catch(fail);['wtS1','wtS2','wtS3'].forEach(k=>$('#'+k).onclick=save);
  $('#wtDef').onclick=async()=>{if(!await ask('Vorgaben einsetzen?\n\nRichtwerte, Stufen und die übrigen Werte werden auf die Vorschläge der App zurückgesetzt (erst nach «Speichern» gültig).',{ok:'Einsetzen'}))return;loadWt({...r,cfg:{...r.def,min:r.def.min}}).then(()=>markDirty($("#wtS1").closest(".sbar")))}}
/* ---------- Totmann (Issue #242): wer überwacht wird, Stillstand, Rückfrage, Eskalation, kein Kontakt (Einstellung dman, Recht cfg_func) ---------- */
async function loadDm(D){const el=$('#sDm');let r;try{r=D&&D.cfg&&D.roles?D:await api('dman/cfg')}catch(e){return secErr(el,'Totmann',e)}
  const c=r.cfg,num=k=>numCard('dm_'+k,r.num[k][2],c[k],'',r.num[k][0],r.num[k][1],1,r.def[k]),cat=s=>(r.cats[s]||r.cats[0]||['',''])[1];
  const grp=(l,f)=>{const g={};l.forEach(x=>(g[x.sec]=g[x.sec]||[]).push(x));const ks=Object.keys(g);return ks.map(s=>`${ks.length>1?`<div class="mut" style="margin-top:.4rem">${esc(cat(s))}</div>`:''}<div class="row" style="flex-wrap:wrap;gap:.3rem 1rem">${g[s].map(f).join('')}</div>`).join('')};
  const chk=(a,v,on,t,h)=>`<label class="row" style="align-items:center;gap:.35rem"><input type="checkbox" ${a}="${esc(String(v))}" ${on?'checked':''}> <span translate="no">${esc(t)}</span>${h?`<small class="mut">${esc(h)}</small>`:''}</label>`;
  el.innerHTML=`<h2>Totmann</h2><div class="mut">Fällt eine Einsatzkraft aus (Sturz, Bewusstlosigkeit) und kann keinen Notruf auslösen, soll das trotzdem auffallen. Bewegt sich eine überwachte Person mit geteiltem Standort eine Zeit lang nicht mehr, fragt die App zuerst bei ihr nach («Alles in Ordnung?»). Ohne Antwort alarmiert sie die Einsatzleitung mit dem letzten Standort und löst danach einen Notruf aus. Bleiben die Standortmeldungen ganz aus (Funkloch, Akku), erhält die Einsatzleitung eine mildere Meldung «Kein Kontakt». Ob die Funktion je Einsatztyp angeboten wird, steht unter «Funktionen» («Totmann»).</div>
    <div class="scard"><h3>Wer wird überwacht?</h3><div class="mut">Nur gewählte Spezialrollen und Einrückoptionen, damit Posten, die bewusst stillstehen (z. B. Sicherungsposten), keinen Fehlalarm auslösen. Ist nichts gewählt, wird niemand überwacht.</div>
      <label class="row" style="align-items:center"><input type="checkbox" id="dmW" style="flex:0 0 auto" ${c.water?'checked':''}> <span>Alle, deren Wasserzeit läuft (Funktion «Wasserzeit»)</span></label>
      <h4>Spezialrollen</h4>${r.roles.length?grp(r.roles,x=>chk('data-dmr',x.id,c.roles.includes(x.id),x.name,x.post?'(Posten)':'')):'<div class="mut">Keine Spezialrollen erfasst.</div>'}
      <h4>Einrückoptionen</h4>${r.modes.length?grp(r.modes,x=>chk('data-dmm',x.code,c.modes.includes(x.code),x.name,x.share?'':'(ohne Standort, nicht überwacht)')):'<div class="mut">Keine Einrückoptionen erfasst.</div>'}${sbar('dmS1')}</div>
    <div class="scard"><h3>Stillstand und Rückfrage</h3><div class="anums">${num('still_min')}${num('still_m')}${num('reply_s')}${num('sos_s')}</div>
      <label class="row" style="align-items:center"><input type="checkbox" id="dmM" style="flex:0 0 auto" ${c.motion?'checked':''}> <span>Bewegungssensor der App (Android und iPhone) als zusätzlichen Hinweis nutzen: Bewegt sich das Gerät, gilt die Person nicht als still</span></label>
      <div class="mut">Die Rückfrage erscheint bei der Person als Vollbild mit Ton (Stufe «Hoch»). Ohne Antwort geht die Meldung an die Einsatzleitung (Push und Leiste in der Karte, Marker hervorgehoben), danach folgt ein Notruf mit den Empfängern aus «Notruf (SOS)», sofern die Funktion «Notruf» eingeschaltet ist. Alles steht im Einsatzlog.</div>${sbar('dmS2')}</div>
    <div class="scard"><h3>Kein Kontakt</h3><label class="row" style="align-items:center"><input type="checkbox" id="dmL" style="flex:0 0 auto" ${c.lost?'checked':''}> <span>Einsatzleitung melden, wenn von einer überwachten Person keine Standortmeldungen mehr eintreffen</span></label>
      <div class="anums">${num('lost_min')}</div>
      <label class="mut">Stufe der Meldung «Kein Kontakt»<select id="dmLv">${Object.entries(r.lvls).map(([k,v])=>`<option value="${k}" ${k===c.lost_lvl?'selected':''}>${esc(v[0])}</option>`).join('')}</select></label>
      <div class="mut">Ohne Meldungen lässt sich ein Funkloch nicht von einem Ausfall unterscheiden; deshalb gibt es hier keine Rückfrage und keinen Notruf. Die Meldung endet, sobald wieder ein Standort eintrifft.</div>${sbar('dmS3')}</div>`;dirtyWire(el);
  const gather=()=>{const n={...c};n.water=$('#dmW').checked?1:0;n.motion=$('#dmM').checked?1:0;n.lost=$('#dmL').checked?1:0;n.lost_lvl=$('#dmLv').value;
    n.roles=[...el.querySelectorAll('[data-dmr]')].filter(i=>i.checked).map(i=>+i.dataset.dmr);n.modes=[...el.querySelectorAll('[data-dmm]')].filter(i=>i.checked).map(i=>i.dataset.dmm);
    Object.keys(r.num).forEach(k=>n[k]=+$('#dm_'+k).value);return n};
  const save=()=>api('dman/cfg/save',{cfg:gather()}).then(()=>{toast('Gespeichert.','ok');loadDm()}).catch(fail);['dmS1','dmS2','dmS3'].forEach(k=>$('#'+k).onclick=save)}
/* ---------- Abgesuchte Strecken (Issue #243): Sichtweite und Verblassen (Einstellung swept, Recht cfg_func) ---------- */
async function loadSw(){const el=$('#sSw');let r;try{r=await api('swept/cfg')}catch(e){return secErr(el,'Abgesuchte Strecken',e)}
  const c=r.cfg,num=k=>numCard('sw_'+k,r.num[k][2],c[k],'',r.num[k][0],r.num[k][1],1,r.def[k]);
  el.innerHTML=`<h2>Abgesuchte Strecken</h2><div class="mut">Die Einsatz-App teilt das Suchgebiet entlang des Gewässers in Abschnitte von 50 m und zeigt auf der Karte, welche schon abgesucht wurden (grün, verblassend) und welche nicht (grau). Als abgesucht gilt ein Abschnitt, sobald eine Einsatzkraft mit geteiltem Standort ihn erreicht hat: im Ufergebiet (30 m je Seite) oder höchstens die Sichtweite daneben, zu Fuss, im Boot oder im Fahrzeug. Die Einsatzleitung kann Abschnitte auch von Hand als abgesucht oder nicht abgesucht markieren. Ob die Funktion je Einsatztyp angeboten wird, steht unter «Funktionen» («Abgesuchte Strecken im Suchgebiet»); sie braucht das Suchgebiet.</div>
    <div class="scard"><div class="anums">${num('m')}${num('h')}</div><div class="mut">Ein Abschnitt verblasst nach der Suche bis zur eingestellten Zeit; danach bleibt er blass grün, damit man sieht, wo länger niemand mehr war.</div>${sbar('swS')}</div>`;dirtyWire(el);
  $('#swS').onclick=()=>api('swept/cfg/save',{cfg:{m:+$('#sw_m').value,h:+$('#sw_h').value}}).then(()=>{toast('Gespeichert.','ok');loadSw()}).catch(fail)}
/* ---------- Fotos mit Standort (Issue #305): Speicher je Einsatz, Grösse und Qualität (Einstellung photos, Recht cfg_func) ---------- */
async function loadPh(){const el=$('#sPh');let r;try{r=await api('photos/cfg')}catch(e){return secErr(el,'Fotos',e)}
  const c=r.cfg,num=k=>numCard('ph_'+k,r.num[k][2],c[k],'',r.num[k][0],r.num[k][1],1,r.def[k]);
  el.innerHTML=`<h2>Fotos</h2><div class="mut">Einsatzkräfte halten Beobachtungen vor Ort als Foto fest (Knopf «Foto» in der Einsatz-App). Mitgesendet werden Standort, Genauigkeit und, falls das Gerät einen Kompass hat, die Blickrichtung. Die Fotos erscheinen auf der Karte und im Fenster «Fotos»; sehen können sie alle Teilnehmenden und die Einsatzleitung, nie die öffentliche Ansicht. Ob die Funktion je Einsatztyp angeboten wird, steht unter «Funktionen» («Fotos mit Standort»). Gelöscht werden die Fotos mit dem Einsatz bzw. mit der Stufe «Fotos löschen» der Anonymisierung.</div>
    <div class="scard"><div class="anums">${num('mb')}${num('px')}${num('q')}</div><div class="mut">Das Gerät verkleinert jedes Foto vor dem Senden auf die längste Seite und die Qualität oben (1600 Pixel und 75 % ergeben etwa 0.3 bis 0.6 MB). Ist der Speicher eines Einsatzes voll, nimmt der Server keine weiteren Fotos an, bis die Einsatzleitung welche löscht. Der Webspace des Servers muss für alle Einsätze reichen.</div>${sbar('phS')}</div>`;dirtyWire(el);
  $('#phS').onclick=()=>api('photos/cfg/save',{cfg:{mb:+$('#ph_mb').value,px:+$('#ph_px').value,q:+$('#ph_q').value}}).then(()=>{toast('Gespeichert.','ok');loadPh()}).catch(fail)}
/* ---------- Notruf (SOS, Issue #240): Empfänger, Umkreis, Auslösen (Einstellung sos, Recht cfg_func) ---------- */
async function loadSos(){const el=$('#sSos');let s;try{s=await api('settings')}catch(e){return secErr(el,'Notruf (SOS)',e)}
  const c=s.sos||{},to=s.sos_to||{};
  el.innerHTML=`<h2>Notruf (SOS)</h2><div class="mut">Einsatzkräfte lösen im Einsatz über den Kartenknopf «SOS» einen Notruf aus (lange drücken, danach ein Countdown zum Abbrechen). Die Empfänger erhalten immer einen kritischen Alarm, unabhängig von der Alarmstufe des Einsatztyps, mit Name, Standort und Navigation. Ob die Funktion je Einsatztyp angeboten wird, steht unter «Funktionen» («Notruf»).</div>
    <div class="scard"><label class="mut">Wer wird alarmiert?<select id="soTo">${Object.entries(to).map(([k,v])=>`<option value="${esc(k)}" ${k===c.to?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    <div class="anums">${numCard('soR','Umkreis',c.radius_km,'km',0.1,50,0.1,2,'Gilt bei «im Umkreis»; ohne Standort des Notrufs werden alle Teilnehmenden alarmiert')}${numCard('soH','Knopf gedrückt halten',c.hold,'s',1,5,1,2)}${numCard('soC','Countdown zum Abbrechen',c.countdown,'s',0,10,1,5,'0 = sofort senden')}</div>
    <label class="row" style="align-items:center"><input type="checkbox" id="soF" ${c.conf?'checked':''}> <span>Im Funk mit einem Ton ankündigen (Live-Konferenz und Mithören, auch über Links für Externe)</span></label>
    <div class="mut">Die Einsatzleitung wird immer alarmiert, die auslösende Person nie. Den Notruf beenden die auslösende Person und die Einsatzleitung; Auslösen, Quittieren und Beenden stehen im Einsatzlog und im Replay.</div>${sbar('soSv')}</div>`;dirtyWire(el);
  $('#soSv').onclick=()=>api('settings/save',{sos:{to:$('#soTo').value,radius_km:+$('#soR').value,hold:+$('#soH').value,countdown:+$('#soC').value,conf:$('#soF').checked?1:0}}).then(()=>{toast('Gespeichert.','ok');loadSos()}).catch(fail)}
/* ---------- Passwortregeln (Issue #268): Einstellung pw_rules, Recht users ---------- */
async function loadPw(){const el=$('#sPw');let r;try{r=await api('pw/cfg')}catch(e){return secErr(el,'Passwortregeln',e)}
  const c=r.pw,d=r.def,n=r.num,ck=(k,t,h)=>`<label class="row" style="align-items:center"><input type="checkbox" data-pwk="${k}" ${c[k]?'checked':''}> <span>${t}${h?` <span class="mut">${h}</span>`:''}</span></label>`;
  el.innerHTML=`<h2>Passwortregeln</h2><div class="mut">Gelten beim Ändern des eigenen Passworts, beim Zurücksetzen und für neue Benutzer. Ein neues Passwort muss sich immer vom bisherigen unterscheiden.</div>
    <div class="scard"><div class="anums">${numCard('pwMin','Mindestlänge',c.min,'Zeichen',n.min[0],n.min[1],1,d.min,'Empfohlen sind mindestens 10 Zeichen')}${numCard('pwCl','Zeichenarten',c.classes,'von 4',n.classes[0],n.classes[1],1,d.classes,'Kleinbuchstaben, Grossbuchstaben, Ziffern, Sonderzeichen; 0 = keine Vorgabe')}</div>
    ${ck('user','Nicht der Benutzername')}${ck('common','Keine häufigen Passwörter','(z. B. 1234567890, passwort123, nur ein Zeichen)')}
    <label class="mut">Eigene verbotene Begriffe (je Zeile einer, mindestens 3 Zeichen; das Passwort darf sie nicht enthalten, z. B. Name der Organisation)<textarea id="pwW" rows="4" maxlength="12000" translate="no">${esc(c.words.join('\n'))}</textarea></label>
    ${ck('login','Bei der Anmeldung prüfen','(erfüllt ein bestehendes Passwort die Regeln nicht, muss die Person zuerst ein neues setzen)')}
    <div class="mut">Strengere Regeln gelten für bestehende Passwörter erst bei der nächsten Anmeldung. Wer wegen der Regeln ein neues Passwort setzen muss und dessen Passwort die gelockerten Regeln wieder erfüllt, kann nach der nächsten Anmeldung normal weiterarbeiten.</div>${sbar('pwSv')}</div>
    <div class="scard"><h3>Zwei-Faktor-Anmeldung</h3><div class="mut">Personen können im Profil eine Authenticator-App (TOTP) einrichten; die Anmeldung braucht dann zusätzlich einen 6-stelligen Code. Zurzeit ${T('{0} aktive Personen mit Zwei-Faktor-Anmeldung',r.totp_n||0)}. Hat jemand das Telefon und die Wiederherstellungscodes verloren, schaltest du sie unter «Benutzer» aus.</div>
    <label class="row" style="align-items:center"><input type="checkbox" id="tfOn" ${r.totp&&r.totp.on?'checked':''}> <span>Personen dürfen die Zwei-Faktor-Anmeldung einrichten <span class="mut">(ausgeschaltet bleibt eine bestehende Zwei-Faktor-Anmeldung gültig)</span></span></label>${sbar('tfSv')}</div>`;dirtyWire(el);
  $('#pwSv').onclick=()=>{const p={min:+$('#pwMin').value,classes:+$('#pwCl').value,words:$('#pwW').value.split('\n')};el.querySelectorAll('[data-pwk]').forEach(x=>p[x.dataset.pwk]=x.checked?1:0);
    api('settings/save',{pw_rules:p}).then(()=>{toast('Gespeichert.','ok');loadPw()}).catch(fail)}
  $('#tfSv').onclick=()=>api('settings/save',{totp:{on:$('#tfOn').checked?1:0}}).then(()=>{toast('Gespeichert.','ok');loadPw()}).catch(fail)}
/* ---------- Sprache (Issue #66): Vorgabe der Organisation (Einstellung lang, Recht cfg_func) ---------- */
// Gilt für Personen ohne eigene Wahl, deren Gerät keine der Sprachen nutzt, und für Push an Personen, die die App noch nie geöffnet haben
async function loadLng(){const el=$('#sLng');let s;try{s=await api('settings')}catch(e){return secErr(el,'Sprache',e)}
  const ls=s.langs||{de:'Deutsch',en:'English',fr:'Français',it:'Italiano'};
  el.innerHTML=`<h2>Sprache</h2><div class="mut">Die App gibt es auf Deutsch, Englisch, Französisch und Italienisch. Jede Person wählt die Sprache im Profil bzw. im Konto-Menü; ohne eigene Wahl gilt die Sprache des Geräts, sonst diese Vorgabe. Push-Meldungen kommen in der Sprache, die die Person zuletzt verwendet hat.</div>
    <div class="scard"><label class="mut">Vorgabe der Organisation<select id="lgDef" translate="no">${Object.entries(ls).map(([k,v])=>`<option value="${k}" ${k===s.lang?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    <div class="mut">Eingaben der Organisation (Einsatztypen, Rollen, Einrückoptionen, Meldungen, Dokumente usw.) und das Einsatzlog bleiben in der Sprache, in der sie erfasst wurden; übersetzt werden die Texte der App.</div>${sbar('lgSv')}</div>`;dirtyWire(el);
  $('#lgSv').onclick=()=>api('settings/save',{lang:$('#lgDef').value}).then(()=>{toast('Gespeichert.','ok');loadLng()}).catch(fail)}
/* ---------- Einsatzsymbole (Issue #146): Sets und einzelne Symbole für Markierungen ein-/ausschalten, Markierungen ohne Symbol erlauben ---------- */
// Einstellung sym (settings/save, Recht cfg_inc): sets, off, free; gilt sofort für neue Markierungen, bestehende behalten ihr Symbol
async function loadSym(){const el=$('#sSy');let s;try{s=await api('settings')}catch(e){return secErr(el,'Einsatzsymbole',e)}
  const c=s.sym,all=s.sym_all||[],sets=Object.entries(s.sym_sets||{});
  el.innerHTML=`<h2>Einsatzsymbole</h2><div class="mut">Symbole, die die Einsatzleitung beim Setzen einer Markierung wählen kann. Ausgeschaltete stehen nicht mehr zur Wahl; bestehende Markierungen behalten ihr Symbol, auch in Replay und öffentlicher Ansicht.</div>
    <label class="row" style="align-items:center"><input type="checkbox" id="syFree" ${c.free?'checked':''}> <span>Markierungen ohne Symbol erlauben (Fahne ⚑ in einer Farbe)</span></label>
    ${sets.map(([k,v])=>{const l=all.filter(x=>x.set===k),on=c.sets.includes(k);return `<div class="card sycat" style="max-width:none;margin:.8rem 0;padding:.7rem .9rem">
      <label class="row" style="align-items:center;margin:0"><input type="checkbox" data-sys="${esc(k)}" ${on?'checked':''}> <b>${esc(v.name)}</b> <span class="mut">${l.filter(x=>!c.off.includes(x.k)).length} von ${l.length} eingeschaltet</span></label>
      <div class="mut">${esc(v.note)}</div>
      ${[...new Set(l.map(x=>x.cat))].map(ct=>`<h4 style="margin:.6rem 0 .3rem">${esc(ct)}</h4><div class="sylist">${l.filter(x=>x.cat===ct).map(x=>`<label class="syi${on?'':' off'}"><input type="checkbox" data-sy="${esc(x.k)}" ${c.off.includes(x.k)?'':'checked'} ${on?'':'disabled'}>${symImg(x.k,30)}<span>${esc(x.name)}</span></label>`).join('')}</div>`).join('')}</div>`}).join('')}
    <div class="mut">Quelle der taktischen Symbole: «Behelf Einsatzführung Feuerwehr, Sanität und Polizei», Kanton Schwyz (S. 6–7). Linien (Rettungsachse, Zonen) sind keine Markierungen und fehlen hier.</div>${sbar('sySv')}`;dirtyWire(el);
  // Set aus = seine Symbole gesperrt (wie gespeichert)
  el.querySelectorAll('[data-sys]').forEach(c=>c.onchange=()=>c.closest('.sycat').querySelectorAll('[data-sy]').forEach(x=>{x.disabled=!c.checked;x.closest('.syi').classList.toggle('off',!c.checked)}));
  $('#sySv').onclick=()=>{const v={free:$('#syFree').checked?1:0,sets:[...el.querySelectorAll('[data-sys]')].filter(x=>x.checked).map(x=>x.dataset.sys),off:[...el.querySelectorAll('[data-sy]')].filter(x=>!x.checked).map(x=>x.dataset.sy)};
    api('settings/save',{sym:v}).then(()=>{toast('Gespeichert.','ok');loadSym()}).catch(fail)}}
/* ---------- AI-Assistent (Issue #111): Anbieter, Schlüssel, Grenzen, Freigabe und Datenschutz je Einsatztyp (Benutzerrollen und Spezialrollen × Funktion), Test, Verbrauch ---------- */
// Einstellung ai (JSON, aiIn im Server), Schlüssel getrennt (ai_key, wird nie ausgeliefert); gespeichert erst mit «Speichern»
let aiS=null,aiC=null;
// Einsatztyp einer vorbereiteten Übung wie planKind im Server: der eingetragene, sonst der erste mit vorbereiteten Übungen
const aiPk=p=>p.kind_id&&(me.kinds||[]).some(k=>k.id===p.kind_id&&k.plans)?p.kind_id:((me.kinds||[]).find(k=>k.plans)||{}).id;
const AI_PRESET={openai:['OpenAI','openai','https://api.openai.com/v1','gpt-4.1-mini'],anthropic:['Anthropic (Claude)','anthropic','','claude-haiku-4-5'],
  mistral:['Mistral (EU)','openai','https://api.mistral.ai/v1','mistral-small-latest'],local:['Eigener Server (z. B. Ollama, LM Studio)','openai','http://localhost:11434/v1','llama3.1']};
const AI_NUM={timeout:['Wartezeit je Anfrage','s',5,300,'So lange wartet der Server auf den Anbieter. Eigene Server ohne Grafikkarte brauchen oft länger.'],max_tokens:['Länge der Antwort','Tokens',100,8000,'Höchstens so viele Tokens je Antwort (ca. 0.75 Wörter je Token).'],day_limit:['Anfragen pro Tag, alle zusammen','Anfragen',0,100000,'In 24 Stunden über alle Personen. 0 = unbegrenzt.'],user_limit:['Anfragen pro Person und Tag','Anfragen',0,10000,'In 24 Stunden je Person. 0 = unbegrenzt.']};
async function loadAi(){const el=$('#sAi');try{aiS=await api('ai/cfg')}catch(e){return secErr(el,'AI-Assistent',e)}
  aiC=JSON.parse(JSON.stringify(aiS.cfg));['matrix','anon','round_loc'].forEach(k=>{if(!aiC[k]||Array.isArray(aiC[k]))aiC[k]={}});drawAi()}
// Freigabe und Datenschutz je Bereich (Einsatztyp oder Verwaltung, Auswahl oben, gemerkt in aiCx): Zeilen = Funktionen, Spalten = Benutzerrollen und im Einsatz die Spezialrollen
let aiCx=null;
function drawAi(){const el=$('#sAi'),s=aiS,c=aiC,U=s.usage,dt=t=>new Date(t*1000).toLocaleString(LOC,{dateStyle:'short',timeStyle:'short'}),n=x=>(x||0).toLocaleString(LOC);
  const CX=[...s.kinds.map(k=>({id:String(k.id),name:k.name,color:k.color})),{id:'adm',name:'Verwaltung (ohne Einsatz)'}];
  if(!CX.some(x=>x.id===aiCx))aiCx=CX[0].id;const X=aiCx,isK=X!=='adm',kx=s.kinds.find(k=>String(k.id)===X);
  const F=Object.entries(s.fn).filter(([f])=>(s.ctx[f]||[]).includes(X)),mv=(r,f,k)=>((c.matrix[r]||{})[f]||{})[k]||'off';
  const cols=[...s.uroles.map(r=>({k:'u'+r.id,name:r.name,t:'u'})),...(isK?s.roles.map(r=>({k:'r'+r.id,name:r.name,t:'r'})):[])];
  const sel=(col,f,x)=>col.t==='r'&&x.scope!=='inc'&&x.scope!=='any'?'<span class="mut">–</span>':`<select data-mx="${col.k}|${f}" aria-label="${esc(x.name+', '+col.name)}">${Object.entries(s.modes).filter(([m])=>m!=='comp'||x.comp).map(([m,l])=>`<option value="${m}" ${mv(col.k,f,X)===m?'selected':''}>${esc(l)}</option>`).join('')}</select>`;
  // je Funktion eine Karte, die Rollen als umbrechendes Raster (kein Querscrollen, auch nicht bei vielen Rollen)
  const grp=(t,lb,f,x)=>{const C=cols.filter(c=>c.t===t);if(!C.length)return'';if(t==='r'&&x.scope!=='inc'&&x.scope!=='any')return`<div class="aimg"><h4>${lb}</h4><div class="mut">Nur im Einsatz, gilt hier nicht.</div></div>`;
    return`<div class="aimg"><h4>${lb}</h4><div class="aimr">${C.map(col=>`<label class="aimc"><span title="${esc(col.name)}">${esc(col.name)}</span>${sel(col,f,x)}</label>`).join('')}</div></div>`};
  const mx=F.length?`<div class="aimx">${F.map(([f,x])=>`<div class="aimf"><div><b>${esc(x.name)}</b><div class="mut" style="font-size:.8rem">${esc(x.descr)}</div></div>
    ${grp('u','Benutzerrollen',f,x)}${isK?grp('r','Spezialrollen im Einsatz (nur mit Teilnahme)',f,x):''}</div>`).join('')}</div>`:'<div class="mut">Für diesen Bereich gibt es keine Funktionen.</div>';
  el.innerHTML=`<h2>AI-Assistent</h2>
    <div class="mut">Ein Sprachmodell erstellt auf Wunsch Texte: Entwürfe fürs After Action Review, Zusammenfassungen des Einsatzlogs, Vorschläge für Übungen, die Statistik in Worten und eine Lagezusammenfassung im Einsatz; dazu freie Fragen zu den Daten der jeweiligen Ansicht. Die App übernimmt nie etwas selbst: Vorschläge erscheinen in einem Fenster und gelten erst mit «Übernehmen». Ohne Anbieter und Freigabe gibt es den AI-Assistenten nicht.</div>
    <div class="inc" style="padding:.6rem .8rem"><label class="chk"><input type="checkbox" id="aiOn" ${c.on?'checked':''}> <b>AI-Assistent einschalten</b></label>
      <div class="mut">${s.ready?'✓ Eingerichtet und eingeschaltet.':c.on?'Eingeschaltet, aber noch nicht gespeichert.':'Ausgeschaltet: niemand sieht den AI-Assistenten, es geht nichts an einen Anbieter.'}${s.curl?'':' ⚠ Auf dem Server fehlt curl, Anfragen sind nicht möglich.'}</div></div>
    <h3>Anbieter</h3>
    <div class="aifld"><b>Vorlage</b><div class="row" style="margin:0">${Object.entries(AI_PRESET).map(([k,v])=>`<button data-aip="${k}" class="sec">${esc(v[0])}</button>`).join('')}</div>
      <div class="h">Füllt Schnittstelle, Basis-URL und ein Beispielmodell aus. Das Modell bitte gemäss Angebot des Anbieters bzw. eigenem Server prüfen.</div></div>
    <div class="aiflds">
      <div class="aifld"><label for="aiPv">Schnittstelle</label><select id="aiPv">${Object.entries(s.prov).map(([k,l])=>`<option value="${k}" ${k===c.provider?'selected':''}>${esc(l)}</option>`).join('')}</select>
        <div class="h">«OpenAI-kompatibel» passt für OpenAI, Mistral und selbst gehostete Server (Ollama, LM Studio).</div></div>
      <div class="aifld"><label for="aiMd">Modell</label><input id="aiMd" value="${esc(c.model)}" maxlength="120" placeholder="z. B. llama3.1">
        <div class="h">Bezeichnung des Modells beim Anbieter bzw. auf dem eigenen Server.</div></div>
      <div class="aifld"><label for="aiU">Basis-URL</label><input id="aiU" value="${esc(c.base_url)}" placeholder="${c.provider==='anthropic'?'leer = https://api.anthropic.com':'https://…/v1'}" inputmode="url">
        <div class="h">${c.provider==='anthropic'?'Leer lassen für api.anthropic.com. ':'Selbst gehostet mit <code>/v1</code>, z. B. <code>http://server:11434/v1</code>. '}Mit https; http nur für eigene Server im eigenen Netz (unverschlüsselt). Der Server der App muss die Adresse erreichen.</div></div>
      <div class="aifld"><label for="aiK">API-Schlüssel</label><input id="aiK" type="password" autocomplete="off" placeholder="${s.has_key?'•••••••• (hinterlegt)':'sk-…'}">
        ${s.has_key?'<label class="chk"><input type="checkbox" id="aiKc"> Hinterlegten Schlüssel löschen</label>':''}
        <div class="h">${s.has_key?'<b>Hinterlegt.</b> Leer lassen zum Behalten. ':c.provider==='anthropic'?'Für Anthropic nötig. ':'Optional, eigene Server brauchen meist keinen. '}Wird nur auf dem Server gespeichert und nie an Geräte ausgeliefert.</div></div>
    </div>
    <h3>Grenzen</h3>
    <div class="anums">${Object.entries(AI_NUM).map(([k,[l,u,a,b,h]])=>`<div class="anum"><label for="ain_${k}">${esc(l)}</label><div class="h">${esc(h)}</div>
      <div class="ai"><input type="number" id="ain_${k}" data-ain="${k}" min="${a}" max="${b}" step="1" value="${esc(String(c[k]))}" inputmode="numeric"><span>${esc(u)}</span></div>
      <small>Bereich ${a.toLocaleString(LOC)}–${b.toLocaleString(LOC)}</small></div>`).join('')}</div>
    <h3>Freigabe und Datenschutz je Einsatztyp</h3>
    <div class="mut">Eine Person erhält den höchsten Modus ihrer Benutzerrollen und, im Einsatz, ihrer Spezialrolle (nur mit Teilnahme). «Auf Abruf» = Knopf ✨, «Begleitend» = der Vorschlag wird beim Öffnen schon vorbereitet (Knopf leuchtet). «Freie Fragen» erlaubt eigene Eingaben im Fenster des AI-Assistenten. Jede Person kann in ihrem Profil weniger wählen.</div>
    <div class="aisel">${CX.map(x=>`<button data-aicx="${x.id}" aria-pressed="${x.id===X}">${x.color?`<span class="gdot" style="background:${esc(x.color)}"></span>`:''}${esc(x.name)}</button>`).join('')}</div>
    ${isK?`<div class="aimf"><div><b>${kx&&kx.color?`<span class="gdot" style="background:${esc(kx.color)}"></span>`:''}Datenschutz bei «${esc(kx?kx.name:'')}»</b><div class="mut" style="font-size:.8rem">Gilt für alle Funktionen des AI-Assistenten bei diesem Einsatztyp.</div></div>
      <div class="aidp"><label class="chk"><input type="checkbox" id="aiAn" ${(c.anon||{})[X]!==0?'checked':''}> Namen vor dem Senden durch Bezeichnungen ersetzen (Einsatzkraft N, Rettling N …), auch in freien Fragen; die Antwort zeigt wieder die Namen</label>
      <label class="chk"><input type="checkbox" id="aiRl" ${(c.round_loc||{})[X]!==0?'checked':''}> Koordinaten auf ca. 100 m runden</label></div></div>`
      :'<div class="mut" style="font-size:.85rem">Verwaltung: Die Statistik geht ohne Namen an den Anbieter, freie Fragen ohne Einsatzdaten.</div>'}
    ${mx}
    ${isK&&s.kinds.length>1?'<div class="row"><button class="sec" id="aiAll">Für alle Einsatztypen übernehmen</button></div>':''}
    <div class="mut" style="font-size:.8rem">Beschreibungen von Rettlingen gehen nie mit. Freitexte (Nachrichten, AAR-Angaben, eigene Fragen) können Namen enthalten, die die Ersetzung nicht erkennt. Bitte nur Anbieter mit passendem Vertrag (Auftragsbearbeitung, keine Verwendung fürs Training) oder eigene Server einsetzen.</div>
    ${sbar('aiSv','Speichern',`<button id="aiT" ${s.ready||c.on?'':'disabled'}>Verbindung testen</button>`)}<div class="mut" id="aiTr"></div>
    <h3>Verbrauch</h3>
    <div class="ssum"><div><div class="kv"><span><small>Anfragen 24 h</small>${n(U.day.n)}</span><span><small>Tokens 24 h</small>${n(U.day.t)}</span><span><small>Anfragen 30 Tage</small>${n(U.month.n)}</span><span><small>Tokens 30 Tage</small>${n(U.month.t)}</span><span><small>Fehler 30 Tage</small>${n(U.month.e)}</span></div>
      ${U.fn.length?`<div class="fl" style="margin-top:.3rem">${U.fn.map(r=>`<span>${esc(s.fn[r.fn]?s.fn[r.fn].name:r.fn==='test'?'Test':r.fn)} ${n(r.n)}× · ${n(r.t)} Tokens</span>`).join('')}</div>`:''}</div></div>
    ${U.last.length?`<div class="mut" style="font-size:.82rem">Letzte Anfragen:<br>${U.last.map(r=>`${dt(r.ts)} · ${esc(r.name||'?')} · ${esc(s.fn[r.fn]?s.fn[r.fn].name:r.fn==='test'?'Test':r.fn)}${r.incident_id?' · Einsatz '+r.incident_id:''} · ${r.ok?n(r.tokens)+' Tokens':'⚠ '+esc(r.err||'Fehler')}`).join('<br>')}</div>`:'<div class="mut">Noch keine Anfragen.</div>'}`;
  const pull=()=>{c.on=$('#aiOn').checked?1:0;c.provider=$('#aiPv').value;c.base_url=$('#aiU').value.trim();c.model=$('#aiMd').value.trim();
    if($('#aiAn')){(c.anon=c.anon||{})[X]=$('#aiAn').checked?1:0;(c.round_loc=c.round_loc||{})[X]=$('#aiRl').checked?1:0}
    el.querySelectorAll('[data-ain]').forEach(x=>c[x.dataset.ain]=x.value)};
  el.querySelectorAll('[data-aip]').forEach(b=>b.onclick=()=>{pull();const[,pv,u,m]=AI_PRESET[b.dataset.aip];c.provider=pv;c.base_url=u;c.model=m;drawAi();toast('Vorlage eingesetzt, bitte Modell prüfen und speichern.','info')});
  el.querySelectorAll('[data-aicx]').forEach(b=>b.onclick=()=>{pull();aiCx=b.dataset.aicx;drawAi()});
  $('#aiPv').onchange=()=>{pull();drawAi()};
  el.querySelectorAll('[data-mx]').forEach(x=>x.onchange=()=>{const[r,f]=x.dataset.mx.split('|');((c.matrix[r]=c.matrix[r]||{})[f]=c.matrix[r][f]||{})[X]=x.value});
  // Freigabe und Datenschutz dieses Typs auf alle anderen Einsatztypen übertragen (nur Funktionen, die es dort gibt)
  $('#aiAll')&&($('#aiAll').onclick=async()=>{pull();if(!await ask('Freigabe und Datenschutz von «'+(kx?kx.name:'')+'» für alle Einsatztypen übernehmen? Gespeichert wird erst mit «Speichern».'))return;
    for(const k of s.kinds){const id=String(k.id);if(id===X)continue;c.anon[id]=c.anon[X];c.round_loc[id]=c.round_loc[X];
      for(const r of Object.keys(c.matrix))for(const f of Object.keys(c.matrix[r]))if((s.ctx[f]||[]).includes(id)&&c.matrix[r][f][X]!=null)c.matrix[r][f][id]=c.matrix[r][f][X]}
    drawAi();toast('Übernommen, bitte speichern.','info')});
  $('#aiSv').onclick=async()=>{pull();const p=Object.assign({},c),k=$('#aiK').value.trim();if(k)p.key=k;if($('#aiKc')&&$('#aiKc').checked){if(!await ask('API-Schlüssel löschen?'+(c.provider==='anthropic'?' Der AI-Assistent steht danach niemandem mehr zur Verfügung.':'')))return;p.key_clear=1;if(c.provider==='anthropic')p.on=0}
    $('#aiSv').disabled=true;try{const r=await api('ai/cfg/save',p);toast(r.ready?'Gespeichert. Der AI-Assistent ist eingerichtet.':'Gespeichert.');me=(await api('me')).me;loadAi()}catch(e){fail(e);$('#aiSv').disabled=false}};
  $('#aiT').onclick=async()=>{const b=$('#aiT'),o=$('#aiTr');b.disabled=true;o.textContent='Teste die gespeicherte Einstellung …';
    try{const r=await api('ai/test',{});o.innerHTML=`✓ Antwort in ${n(r.ms)} ms von <b>${esc(r.model)}</b>: «${esc(r.text)}»${r.tokens?` · ${n(r.tokens)} Tokens`:''}`}catch(e){o.innerHTML=`<span class="aierr">⚠ ${esc(e.message)}</span>`}b.disabled=false}}
