/* ---------- Erreichbarkeit der Geräte und Probealarm (Issue #308), Verwaltung → Personen → «Erreichbarkeit», Recht reach ----------
   Ampel je Person (das beste Gerät zählt) und Gerät (Push, Berechtigungen, stiller Test, zuletzt geöffnet), Filter nach Einsatzgruppe und Zustand.
   Einstellung reach: stiller Test der Apps (alle N Tage), «länger nicht geöffnet» nach N Tagen, Probealarm (Wochentag, Uhrzeit, Rhythmus, Stufe, Gruppen). */
const RCH_L={ok:'erreichbar',warn:'eingeschränkt',bad:'nicht erreichbar'},RCH_K={web:'Browser',android:'Android',ios:'iOS'},RCH_WD=['Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag','Sonntag'];
const rchDot=l=>`<i class="ramp ${esc(l)}" title="${esc(RCH_L[l]||l)}" aria-label="${esc(RCH_L[l]||l)}"></i>`;
const rchDt=t=>t?new Date(t*1000).toLocaleString(LOC,{weekday:'short',day:'numeric',month:'numeric',year:'numeric',hour:'2-digit',minute:'2-digit'}):'–';
// Gerät als Zeile: Ampel, Name, Art, Version, zuletzt geöffnet, Gründe
const rchDev=d=>`<div class="rdev">${rchDot(d.lvl)}<span translate="no">${esc(d.name||RCH_K[d.kind]||d.kind)}</span><span class="mut">${esc(RCH_K[d.kind]||d.kind)}${d.ver?' '+esc(d.ver.split('+')[0]):''} · zuletzt ${esc(rchDt(d.seen))}${d.ack_at?' · Test quittiert '+esc(rchDt(d.ack_at)):''}</span>${d.why.length?`<ul>${d.why.map(([l,t])=>`<li class="${esc(l)}">${esc(t)}</li>`).join('')}</ul>`:''}</div>`;
let rchF={g:'',s:''};
async function loadReach(){const el=$('#sRe');let D;try{D=await api('reach')}catch(e){return secErr(el,'Erreichbarkeit',e)}
  const c=D.cfg,dr=c.drill,P=D.plan,n={ok:0,warn:0,bad:0};D.people.forEach(p=>n[p.lvl]++);
  const gopt=D.groups.map(g=>`<option value="${g.id}">${esc(g.name)}</option>`).join('');
  el.innerHTML=`<h2>Erreichbarkeit</h2><div class="mut">Zeigt vor dem Ernstfall, wer einen Alarm erhalten würde. Die Apps und Browser melden beim Öffnen ihren Zustand (Push, Benachrichtigungen, kritische Hinweise, Akku-Optimierung, Standort). Die Apps erhalten zusätzlich regelmässig einen stillen Test, den sie ohne Anzeige quittieren. Eine Person ist erreichbar, sobald eines ihrer Geräte es ist. Browser erhalten keinen stillen Test (sie müssen jeden Push anzeigen); dort zählen das Push-Abo und wann die App zuletzt geöffnet wurde.</div>
    <div class="kv rsum"><span><small>Erreichbar</small>${rchDot('ok')} ${n.ok}</span><span><small>Eingeschränkt</small>${rchDot('warn')} ${n.warn}</span><span><small>Nicht erreichbar</small>${rchDot('bad')} ${n.bad}</span></div>
    <div class="lbar">${qIn('reQ','Person suchen')}<select id="reG" aria-label="Einsatzgruppe"><option value="">Alle Einsatzgruppen</option>${gopt}</select><select id="reS" aria-label="Zustand"><option value="">Alle Zustände</option><option value="bad">Nicht erreichbar</option><option value="warn">Eingeschränkt</option><option value="nok">Mit Problemen</option></select></div>
    <div id="reL"></div>
    <div class="scard"><h3>Stiller Test der Apps</h3><div>${D.fcm?'':'<div class="mut"><b>Push für die App ist auf diesem Server nicht eingerichtet</b> (config.php, «fcm»): ohne Push gibt es keinen stillen Test.</div>'}
      <label class="row" style="align-items:center"><input type="checkbox" id="rePi" ${c.ping?'checked':''}> <span>Regelmässig einen stillen Test an alle Apps senden</span></label>
      <div class="anums">${numCard('reD','Alle',c.days,'Tage',1,30,1,7,'Ohne Quittung nach 24 Stunden gilt eine Android-App als nicht erreichbar; iOS stellt stille Tests nicht immer zu, dort nur eingeschränkt.')}${numCard('reI','«Länger nicht geöffnet» nach',c.idle,'Tagen',1,90,1,14)}</div>
      <div class="mut">Zuletzt: ${esc(rchDt(P.ping_last))} · nächster: ${esc(rchDt(P.ping_next))}</div>
      <div class="row"><button id="reP" ${D.fcm?'':'disabled'}>Stillen Test jetzt senden</button></div></div>
    <h3>Probealarm</h3><div><div class="mut">Ein sichtbarer Testalarm an alle (bzw. die gewählten Einsatzgruppen), regelmässig zur selben Zeit. Kein Einsatz: die Personen quittieren ihn einfach. Abwesende erhalten ihn nicht; läuft gerade ein Einsatz, fällt er aus. Ohne Zugriff auf den Server in den zwei Stunden nach der Fälligkeit wird er nicht nachgeholt.</div>
      <label class="row" style="align-items:center"><input type="checkbox" id="reDo" ${dr.on?'checked':''}> <span>Probealarm einrichten</span></label>
      <div class="row"><label>Wochentag <select id="reWd">${RCH_WD.map((t,i)=>`<option value="${i+1}" ${dr.wd===i+1?'selected':''}>${t}</option>`).join('')}</select></label>
        <label>Uhrzeit <input type="time" id="reHm" value="${esc(dr.hm)}"></label>
        <label>Rhythmus <select id="reWk">${[[1,'jede Woche'],[2,'jede zweite Woche'],[4,'jede vierte Woche']].map(([v,t])=>`<option value="${v}" ${dr.weeks===v?'selected':''}>${t}</option>`).join('')}</select></label>
        <label>Alarmstufe <select id="reLv">${D.levels.map(([k,t])=>`<option value="${k}" ${dr.lvl===k?'selected':''}>${esc(t)}</option>`).join('')}</select></label></div>
      ${D.groups.length?`<div class="mut">Einsatzgruppen (keine gewählt = alle aktiven Personen):</div><div class="row">${D.groups.map(g=>`<label class="row" style="align-items:center;margin:0"><input type="checkbox" data-reg="${g.id}" ${dr.grp.includes(g.id)?'checked':''}> <span><i class="gdot" style="background:${esc(hexCol(g.color)||'#888')}"></i>${esc(g.name)}</span></label>`).join('')}</div>`:''}
      <div class="mut">Nächster: ${esc(rchDt(P.drill_next))}${P.drill_last?` · zuletzt ${esc(rchDt(P.drill_last.at))} an ${P.drill_last.n} Personen`:''}</div>
      <div class="row"><button id="reDn">Probealarm jetzt auslösen</button></div></div>
    ${sbar('reSv')}</div>`;dirtyWire(el);
  if(D.groups.every(g=>g.id!=rchF.g))rchF.g='';$('#reG').value=rchF.g;$('#reS').value=rchF.s;
  const list=()=>{const L=D.people.filter(p=>(!rchF.g||p.groups.includes(+rchF.g))&&(!rchF.s||(rchF.s==='nok'?p.lvl!=='ok':p.lvl===rchF.s)));
    $('#reL').innerHTML=L.map(p=>ent({th:rchDot(p.lvl)+' '+nmG(p.name,p.id),c:p.lvl==='ok'?'var(--ok)':p.lvl==='warn'?'#e8b545':'var(--alarm)',q:p.name,
      ch:(p.absent?chip('abwesend'):'')+chip(RCH_L[p.lvl]),sub:p.devices.length?p.devices.map(rchDev).join(''):'<div class="mut">Noch kein Gerät gemeldet: Die Person hat die App bzw. Einsatz-App seit der Einführung nicht geöffnet.</div>'})).join('')||empty('Keine Personen für diesen Filter.');
    qWire(el,'reQ')};
  list();$('#reG').onchange=e=>{rchF.g=e.target.value;list()};$('#reS').onchange=e=>{rchF.s=e.target.value;list()};
  $('#reP').onclick=async()=>{try{const r=await api('reach/ping');toast(`Stiller Test an ${r.n} Apps gesendet.`,'ok');loadReach()}catch(e){fail(e)}};
  $('#reDn').onclick=async()=>{if(!await ask('Probealarm jetzt auslösen?\n\nAlle Personen der gewählten Einsatzgruppen (ohne Abwesende) erhalten sofort einen Testalarm mit der eingestellten Stufe. Zuerst speichern, wenn du Stufe oder Gruppen geändert hast.'))return;
    try{const r=await api('reach/drill');toast(`Probealarm an ${r.n} Personen ausgelöst.`,'ok');loadReach()}catch(e){fail(e)}};
  $('#reSv').onclick=()=>api('settings/save',{reach:{ping:$('#rePi').checked?1:0,days:+$('#reD').value,idle:+$('#reI').value,
    drill:{on:$('#reDo').checked?1:0,wd:+$('#reWd').value,hm:$('#reHm').value,weeks:+$('#reWk').value,lvl:$('#reLv').value,grp:[...el.querySelectorAll('[data-reg]:checked')].map(x=>+x.dataset.reg)}}})
    .then(()=>{toast('Gespeichert.','ok');loadReach()}).catch(fail)}
