/* ---------- Erreichbarkeit der Apps, Partnerorganisationen und Probealarm (Issue #308), Verwaltung → Personen → «Erreichbarkeit», Recht reach ----------
   Ampel je Person (die beste App zählt) und App (Push, Berechtigungen, stiller Test), Filter nach Einsatzgruppe und Zustand. Browser werden nicht verfolgt.
   Ampel je Partnerorganisation (stiller Test fed/hello einmal am Tag).
   Einstellung reach: stiller Test der Apps (alle N Tage), Test der Partner (ein/aus),
   Probealarm (Wochentag, Uhrzeit, Rhythmus wöchentlich oder monatlich am n-ten Wochentag, Stufe, Gruppen). */
const RCH_L={ok:'erreichbar',warn:'eingeschränkt',bad:'nicht erreichbar'},RCH_K={android:'Android',ios:'iOS'},RCH_WD=['Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag','Sonntag'];
const RCH_RH=[[1,'jede Woche'],[2,'jede zweite Woche'],[4,'jede vierte Woche'],[0,'jeden Monat']],RCH_NTH=[[1,'am ersten'],[2,'am zweiten'],[3,'am dritten'],[4,'am vierten'],[-1,'am letzten']];
const rchDot=l=>`<i class="ramp ${esc(l)}" title="${esc(RCH_L[l]||l)}" aria-label="${esc(RCH_L[l]||l)}"></i>`;
const rchDt=t=>t?new Date(t*1000).toLocaleString(LOC,{weekday:'short',day:'numeric',month:'numeric',year:'numeric',hour:'2-digit',minute:'2-digit'}):'–';
const rchWhy=w=>w.length?`<ul>${w.map(([l,t])=>`<li class="${esc(l)}">${esc(t)}</li>`).join('')}</ul>`:'';
// App als Zeile: Ampel, Gerät, Plattform, Version, zuletzt geöffnet, Gründe
const rchDev=d=>`<div class="rdev">${rchDot(d.lvl)}<span translate="no">${esc(d.name||RCH_K[d.kind]||d.kind)}</span><span class="mut">${esc(RCH_K[d.kind]||d.kind)}${d.ver?' '+esc(d.ver.split('+')[0]):''} · zuletzt geöffnet ${esc(rchDt(d.seen))}${d.ack_at?' · Test quittiert '+esc(rchDt(d.ack_at)):''}</span>${rchWhy(d.why)}</div>`;
// Partnerorganisation als Zeile
const rchFed=p=>`<div class="rdev">${rchDot(p.lvl)}<b translate="no">${esc(p.name)}</b><span class="mut">${p.at?'geprüft '+esc(rchDt(p.at))+(p.ver?' · Version '+esc(p.ver):''):''}${p.last_ok?' · zuletzt erreicht '+esc(rchDt(p.last_ok)):''}</span>${rchWhy(p.why)}${p.err?`<div class="mut" translate="no">${esc(p.err)}</div>`:''}</div>`;
let rchF={g:'',s:''};
async function loadReach(){const el=$('#sRe');let D;try{D=await api('reach')}catch(e){return secErr(el,'Erreichbarkeit',e)}
  const c=D.cfg,dr=c.drill,P=D.plan,n={ok:0,warn:0,bad:0};D.people.forEach(p=>n[p.lvl]++);
  const gopt=D.groups.map(g=>`<option value="${g.id}">${esc(g.name)}</option>`).join('');
  el.innerHTML=`<h2>Erreichbarkeit</h2><div class="mut">Zeigt vor dem Ernstfall, wer über die App einen Alarm erhalten würde. Die Apps melden beim Öffnen ihren Zustand (Push, Benachrichtigungen, kritische Hinweise, Akku-Optimierung, Standort). Zusätzlich erhalten sie regelmässig einen stillen Test: Er prüft nur die technische Erreichbarkeit, die App quittiert ihn im Hintergrund, ohne dass sie geöffnet wird und ohne Anzeige. Eine Person ist erreichbar, sobald eine ihrer Apps es ist. Browser werden nicht geprüft.</div>
    <div class="kv rsum"><span><small>Erreichbar</small>${rchDot('ok')} ${n.ok}</span><span><small>Eingeschränkt</small>${rchDot('warn')} ${n.warn}</span><span><small>Nicht erreichbar</small>${rchDot('bad')} ${n.bad}</span></div>
    <div class="lbar">${qIn('reQ','Person suchen')}<select id="reG" aria-label="Einsatzgruppe"><option value="">Alle Einsatzgruppen</option>${gopt}</select><select id="reS" aria-label="Zustand"><option value="">Alle Zustände</option><option value="bad">Nicht erreichbar</option><option value="warn">Eingeschränkt</option><option value="nok">Mit Problemen</option></select></div>
    <div id="reL"></div>
    ${D.partners.length?`<h3>Partnerorganisationen</h3><div class="mut">Einmal am Tag prüft der Server still die Verbindung zu jeder aktiven Partnerorganisation (signierte Anfrage wie beim Aufbieten). Gelb: Der Partner erreicht uns, hat aber keinen unserer Einsatztypen zugeordnet, ein Aufgebot käme dort nicht an. Zuletzt: ${esc(rchDt(P.fed_last))} · nächster: ${esc(rchDt(P.fed_next))}</div>
      <div class="inc ent"><div class="ih">${D.partners.map(rchFed).join('')}</div><div class="ia"><button id="reF">Partner jetzt prüfen</button></div></div>`:''}
    <div class="scard"><h3>Stiller Test</h3><div>${D.fcm?'':'<div class="mut"><b>Push für die App ist auf diesem Server nicht eingerichtet</b> (config.php, «fcm»): ohne Push gibt es keinen stillen Test der Apps.</div>'}
      <label class="row" style="align-items:center"><input type="checkbox" id="rePi" ${c.ping?'checked':''}> <span>Regelmässig einen stillen Test an alle Apps senden</span></label>
      <div class="anums">${numCard('reD','Alle',c.days,'Tage',1,30,1,7,'Ohne Quittung nach 24 Stunden gilt eine Android-App als nicht erreichbar; iOS stellt stille Tests nicht immer zu, dort nur eingeschränkt.')}</div>
      <div class="mut">Zuletzt: ${esc(rchDt(P.ping_last))} · nächster: ${esc(rchDt(P.ping_next))}</div>
      <div class="row"><button id="reP" ${D.fcm?'':'disabled'}>Stillen Test jetzt senden</button></div>
      <label class="row" style="align-items:center"><input type="checkbox" id="reFe" ${c.fed?'checked':''}> <span>Partnerorganisationen täglich still prüfen</span></label></div>
    <h3>Probealarm</h3><div><div class="mut">Ein sichtbarer Testalarm an alle (bzw. die gewählten Einsatzgruppen), regelmässig zur selben Zeit: wöchentlich oder monatlich, z. B. am ersten Samstag im Monat. Kein Einsatz: die Personen quittieren ihn einfach. Abwesende erhalten ihn nicht; läuft gerade ein Einsatz, fällt er aus. Ohne Zugriff auf den Server in den zwei Stunden nach der Fälligkeit wird er nicht nachgeholt.</div>
      <label class="row" style="align-items:center"><input type="checkbox" id="reDo" ${dr.on?'checked':''}> <span>Probealarm einrichten</span></label>
      <div class="row"><label>Rhythmus <select id="reWk">${RCH_RH.map(([v,t])=>`<option value="${v}" ${dr.weeks===v?'selected':''}>${t}</option>`).join('')}</select></label>
        <label id="reNthL">Im Monat <select id="reNth">${RCH_NTH.map(([v,t])=>`<option value="${v}" ${dr.nth===v?'selected':''}>${t}</option>`).join('')}</select></label>
        <label>Wochentag <select id="reWd">${RCH_WD.map((t,i)=>`<option value="${i+1}" ${dr.wd===i+1?'selected':''}>${t}</option>`).join('')}</select></label>
        <label>Uhrzeit <input type="time" id="reHm" value="${esc(dr.hm)}"></label>
        <label>Alarmstufe <select id="reLv">${D.levels.map(([k,t])=>`<option value="${k}" ${dr.lvl===k?'selected':''}>${esc(t)}</option>`).join('')}</select></label></div>
      ${D.groups.length?`<div class="mut">Einsatzgruppen (keine gewählt = alle aktiven Personen):</div><div class="row">${D.groups.map(g=>`<label class="row" style="align-items:center;margin:0"><input type="checkbox" data-reg="${g.id}" ${dr.grp.includes(g.id)?'checked':''}> <span><i class="gdot" style="background:${esc(hexCol(g.color)||'#888')}"></i>${esc(g.name)}</span></label>`).join('')}</div>`:''}
      <div class="mut">Nächster: ${esc(rchDt(P.drill_next))}${P.drill_last?` · zuletzt ${esc(rchDt(P.drill_last.at))} an ${P.drill_last.n} Personen`:''}</div>
      <div class="row"><button id="reDn">Probealarm jetzt auslösen</button></div></div>
    ${sbar('reSv')}</div>`;dirtyWire(el);
  const nthUi=()=>{$('#reNthL').hidden=$('#reWk').value!=='0'};nthUi();$('#reWk').addEventListener('change',nthUi);
  if(D.groups.every(g=>g.id!=rchF.g))rchF.g='';$('#reG').value=rchF.g;$('#reS').value=rchF.s;
  const list=()=>{const L=D.people.filter(p=>(!rchF.g||p.groups.includes(+rchF.g))&&(!rchF.s||(rchF.s==='nok'?p.lvl!=='ok':p.lvl===rchF.s)));
    $('#reL').innerHTML=L.map(p=>ent({th:rchDot(p.lvl)+' '+nmG(p.name,p.id),c:p.lvl==='ok'?'var(--ok)':p.lvl==='warn'?'#e8b545':'var(--alarm)',q:p.name,
      ch:(p.absent?chip('abwesend'):'')+chip(RCH_L[p.lvl]),sub:p.devices.length?p.devices.map(rchDev).join(''):'<div class="mut">Keine App gemeldet: Die Person hat die App seit der Einführung nicht geöffnet oder nutzt nur den Browser.</div>'})).join('')||empty('Keine Personen für diesen Filter.');
    qWire(el,'reQ')};
  list();$('#reG').onchange=e=>{rchF.g=e.target.value;list()};$('#reS').onchange=e=>{rchF.s=e.target.value;list()};
  $('#reP').onclick=async()=>{try{const r=await api('reach/ping');toast(`Stiller Test an ${r.n} Apps gesendet.`,'ok');loadReach()}catch(e){fail(e)}};
  if($('#reF'))$('#reF').onclick=async()=>{const b=$('#reF');b.disabled=true;try{const r=await api('reach/fed');toast(`${r.n} von ${r.of} Partnerorganisationen erreicht.`,r.n<r.of?'err':'ok');loadReach()}catch(e){b.disabled=false;fail(e)}};
  $('#reDn').onclick=async()=>{if(!await ask('Probealarm jetzt auslösen?\n\nAlle Personen der gewählten Einsatzgruppen (ohne Abwesende) erhalten sofort einen Testalarm mit der eingestellten Stufe. Zuerst speichern, wenn du Stufe oder Gruppen geändert hast.'))return;
    try{const r=await api('reach/drill');toast(`Probealarm an ${r.n} Personen ausgelöst.`,'ok');loadReach()}catch(e){fail(e)}};
  $('#reSv').onclick=()=>api('settings/save',{reach:{ping:$('#rePi').checked?1:0,fed:$('#reFe').checked?1:0,days:+$('#reD').value,
    drill:{on:$('#reDo').checked?1:0,wd:+$('#reWd').value,hm:$('#reHm').value,weeks:+$('#reWk').value,nth:+$('#reNth').value,lvl:$('#reLv').value,grp:[...el.querySelectorAll('[data-reg]:checked')].map(x=>+x.dataset.reg)}}})
    .then(()=>{toast('Gespeichert.','ok');loadReach()}).catch(fail)}
