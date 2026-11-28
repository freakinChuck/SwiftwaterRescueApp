// Verwaltung: E-Mail-Alarm und Partnerorganisationen (Issue #65, #60). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- E-Mail-Alarm (Issue #65, Konnektivität): Postfach, Regeln je Einsatztyp, Cron-Job und Webhook, Prüfen, Verlauf ---------- */
// Schlüsselwörter und Absender je Zeile; Absender als Adresse (alarm@beispiel.ch) oder Domain (beispiel.ch, gilt auch für Subdomains). Passwort nie angezeigt, leer = behalten.
let mailD=null;
/* ---------- Partnerorganisationen (Issue #60): Vereinbarungen mit eigenständigen Installationen anderer Organisationen, signiert mit einem gemeinsamen Schlüssel ---------- */
let fedD=null;
async function loadFed(){const el=$('#sFed');try{fedD=await api('fed/cfg')}catch(e){return secErr(el,'Partnerorganisationen',e)}
  const D=fedD,kn=id=>(D.kinds.find(k=>k.id===id)||{}).name,gn=id=>(D.groups.find(g=>g.id===id)||{}).name;
  const dt=t=>t?new Date(t*1000).toLocaleString(LOC,{dateStyle:'short',timeStyle:'short'}):'';
  const card=p=>{const i=p.info||{},km=Object.entries(p.kinds||{}),e=p.last_err;
    return ent({t:p.name,off:!p.active,ch:p.last_ok&&(!e||e.at<p.last_ok)?chip('verbunden','var(--ok)'):e?chip('Fehler','var(--alarm)'):chip('noch nicht getestet'),
      rows:[['Adresse',`<span>${esc(p.url)}</span>`],['Installation dort',i.name?`<span>${esc(i.name)}${i.version?' · Version '+esc(i.version):''}${i.at?' · Stand '+esc(dt(i.at)):''}</span>`:''],
        ['Schlüssel',`<span>${p.key_set?'eingetragen (Kennung '+esc(p.kid)+')':'fehlt'}</span>`],
        ['Darf aufbieten',`<span>${p.grp==null?'alle aktiven Einsatzgruppen':p.grp.length?esc(p.grp.map(gn).filter(Boolean).join(', ')):'keine Einsatzgruppe'}</span>`],
        ['Einsatztypen',`<span>${km.length?km.map(([a,b])=>esc(((i.kinds||[]).find(k=>String(k.id)===a)||{}).name||'Typ '+a)+' → '+esc(kn(b)||'?')).join(', '):'keine Zuordnung: der Partner kann hier nichts auslösen'}</span>`],
        ['Gegenseite',i.at?`<span>${i.mapped?'ordnet '+i.mapped+(i.mapped===1?' Einsatztyp':' Einsatztypen')+' von hier zu':'hat noch keinen Einsatztyp von hier zugeordnet'}${(i.groups||[]).length?' · lässt '+(i.groups.length)+(i.groups.length===1?' Einsatzgruppe':' Einsatzgruppen')+' aufbieten':''}</span>`:''],
        ['Letzter Fehler',e&&(!p.last_ok||e.at>p.last_ok)?`<span>${esc(dt(e.at))}: ${esc(e.msg)}</span>`:'']],
      btns:`<button data-ft="${p.id}">Verbindung testen</button>`,ed:['fe',p.id],del:['fr',p.id],q:[p.name,p.url,i.name].join(' ')})};
  const a=D.partners.filter(p=>p.active);
  el.innerHTML=`<h2>Partnerorganisationen</h2><div class="mut">Vereinbarungen mit anderen Organisationen, die diese App auf ihrer <b>eigenen Installation</b> betreiben. Jede Seite trägt die andere mit Adresse und demselben Schlüssel ein und entscheidet selbst, was die andere darf: welche eigenen Einsatzgruppen sie aufbieten darf und welcher eigene Einsatztyp für ihre Einsatztypen gilt. Bietet eine Organisation Gruppen der anderen auf, entsteht dort ein eigener, verknüpfter Einsatz mit den Einstellungen und Benutzern der dortigen Installation. Gemeinsam sind die Lage auf der Karte, die Rettlinge, ein gemeinsamer Nachrichtenkanal und eine gemeinsame Live-Konferenz; beendet die auslösende Organisation den Einsatz, enden die verknüpften mit. Die Server sprechen direkt miteinander (signiert, ohne Benutzerkonten der anderen Seite).</div>
    <div class="scard"><h3>Diese Installation</h3><div class="mut">Diese Adresse und den Namen der Partnerorganisation mitteilen. Name = Organisation unter «Impressum & Datenschutz».</div>${stRows([['Adresse',`<span>${esc(D.self)}</span>`],['Name',`<span>${esc(D.name||'(noch nicht eingetragen)')}</span>`]])}<div class="row"><button id="fCp">Adresse kopieren</button></div></div>
    ${newBar('fA','Neue Partnerorganisation',D.partners.length>5?qIn('fQ','Partner suchen'):'')}
    ${a.length?a.map(card).join(''):empty('Noch keine Partnerorganisation. Beispiel: «Seerettungsdienst Luzern» mit Adresse https://app.srd-luzern.ch/ und einem neu erzeugten Schlüssel.')}${offGrp(D.partners.filter(p=>!p.active).map(card))}`;
  qWire(el,'fQ');$('#fCp').onclick=()=>showCopy('Adresse dieser Installation',D.self);
  $('#fA').onclick=()=>fedDlg({});
  el.querySelectorAll('[data-fe]').forEach(b=>b.onclick=()=>fedDlg(D.partners.find(p=>p.id==b.dataset.fe)));
  el.querySelectorAll('[data-ft]').forEach(b=>b.onclick=async()=>{b.disabled=true;try{const r=await api('fed/partner/test',{id:+b.dataset.ft});toast(`Verbunden mit «${r.info.name||'?'}»${r.info.version?' (Version '+r.info.version+')':''}.`,'ok')}catch(e){fail(e)}loadFed()});
  el.querySelectorAll('[data-fr]').forEach(b=>b.onclick=async()=>{const p=D.partners.find(x=>x.id==b.dataset.fr);
    if(!await ask(`Partnerorganisation «${p.name}» entfernen?\n\nDer Schlüssel wird gelöscht, gemeinsame Einsätze sind danach nicht mehr möglich. Bisherige Einsätze bleiben unverändert. Nur deaktivieren geht über «Bearbeiten».`))return;
    try{await api('fed/partner/remove',{id:p.id});toast('Partnerorganisation entfernt.','ok');loadFed()}catch(e){fail(e)}})}
function fedDlg(p){const D=fedD,ks=(p.info&&p.info.kinds)||[],km=p.kinds||{};
  const d=dlg(p.id?'Partnerorganisation bearbeiten':'Neue Partnerorganisation',`<div class="jgrid"><div class="jcol">
    <label class="mut">Name<input id="fN" maxlength="80" value="${esc(p.name||'')}" placeholder="z. B. Seerettungsdienst Luzern"></label>
    <label class="mut">Adresse der Installation (wie im Browser, mit https://)<input id="fU" maxlength="300" inputmode="url" autocomplete="off" value="${esc(p.url||'')}" placeholder="https://app.example.ch/"></label>
    <div class="mut">Schlüssel (gilt für beide Richtungen, beide Seiten tragen denselben ein)</div>
    <div class="jcol">${p.id?`<label class="chk"><input type="radio" name="fK" value="keep" checked> Unverändert${p.key_set?' (Kennung '+esc(p.kid)+')':''}</label>`:''}
      <label class="chk"><input type="radio" name="fK" value="new" ${p.id?'':'checked'}> Neu erzeugen (wird einmal angezeigt, dann der Partnerorganisation sicher übermitteln)</label>
      <label class="chk"><input type="radio" name="fK" value="in"> Von der Partnerorganisation erhalten</label>
      <input id="fS" autocomplete="off" spellcheck="false" placeholder="swf1_…" hidden aria-label="Erhaltener Schlüssel"></div>
    ${p.id?`<label class="chk"><input type="checkbox" id="fAc" ${p.active?'checked':''}> Aktiv (deaktiviert: keine neuen gemeinsamen Einsätze in beide Richtungen)</label>`:''}</div>
    <div class="jcol"><div class="mut">Diese Einsatzgruppen darf die Partnerorganisation aufbieten</div>
    <div class="row"><label class="chk"><input type="radio" name="fG" value="all" ${p.grp==null?'checked':''}> Alle aktiven (auch künftige)</label><label class="chk"><input type="radio" name="fG" value="sel" ${p.grp==null?'':'checked'}> Nur gewählte</label></div>
    <div id="fGb" class="pg">${D.groups.map(g=>`<label class="chk"><input type="checkbox" data-fg="${g.id}" ${(p.grp||[]).includes(g.id)?'checked':''}> <span class="gdot" style="background:${esc(g.color)}"></span>${esc(g.name)}</label>`).join('')||'<span class="mut">Keine aktiven Einsatzgruppen.</span>'}</div>
    <div class="mut">Einsatztypen: Löst die Partnerorganisation einen Einsatz ihres Typs aus, gilt hier dieser Typ (mit seinen Funktionen, Alarmstufe und Fristen). Ohne Zuordnung kann sie diesen Typ hier nicht auslösen.</div>
    ${ks.length?ks.map(k=>`<label class="mut">${esc(k.name)}${k.plans?' <small>(mit vorbereiteten Übungen)</small>':''}<select data-fk="${k.id}"><option value="">– hier nicht zugelassen –</option>${D.kinds.map(o=>`<option value="${o.id}" ${km[k.id]===o.id?'selected':''}>${esc(o.name)}</option>`).join('')}</select></label>`).join(''):`<div class="mut">${p.id?'Die Einsatztypen der Partnerorganisation sind noch nicht bekannt: Speichern und «Verbindung testen», sobald sie diese Installation mit demselben Schlüssel eingetragen hat.':'Nach dem Speichern und einer erfolgreichen «Verbindung testen» erscheinen hier die Einsatztypen der Partnerorganisation.'}</div>`}</div></div>`,
    async d=>{const k=$('[name=fK]:checked',d).value,b={id:p.id,name:$('#fN',d).value,url:$('#fU',d).value,grp:$('[name=fG]:checked',d).value==='sel'?[...d.querySelectorAll('[data-fg]:checked')].map(c=>+c.dataset.fg):null};
      if($('#fAc',d))b.active=$('#fAc',d).checked?1:0;
      if(ks.length){b.kinds={};d.querySelectorAll('[data-fk]').forEach(s=>{if(s.value)b.kinds[s.dataset.fk]=+s.value})}
      if(k==='new')b.key='new';else if(k==='in'){b.secret=$('#fS',d).value.trim();if(!b.secret)throw new Error('Bitte den erhaltenen Schlüssel eingeben')}
      const r=await api('fed/partner/save',b);loadFed();
      if(r.secret)setTimeout(()=>showCopy('Schlüssel für «'+b.name.trim()+'» (wird nur jetzt angezeigt)',r.secret),50);else toast('Gespeichert.','ok')});
  d.firstElementChild.classList.add('wide');
  const sy=()=>{$('#fS',d).hidden=$('[name=fK]:checked',d).value!=='in';$('#fGb',d).hidden=$('[name=fG]:checked',d).value!=='sel'};
  d.querySelectorAll('[name=fK],[name=fG]').forEach(r=>r.onchange=sy);sy();return d}
async function loadMail(){const el=$('#sMail');try{mailD=await api('mail/cfg')}catch(e){return secErr(el,'E-Mail-Alarm',e)}
  const s=mailD,c=s.cfg,dt=t=>t?esc(new Date(t*1000).toLocaleString(LOC)):'–',lines=a=>esc((a||[]).join('\n'));
  const base=location.origin+location.pathname.replace(/[^/]*$/,'')+'api/index.php',cron=`${base}?r=mail/poll&key=${s.key}`,hook=`${base}?r=mail/hook&key=${s.key}`;
  const st=s.st?`Letzter Abruf ${dt(s.st.at)}${s.st.manual?' (von Hand)':''}: ${s.st.ok?`✓ ${s.st.n===1?'1 neue E-Mail':s.st.n+' neue E-Mails'} in ${s.st.ms} ms`:'✗ '+esc(s.st.err||'Fehler')}`:'Noch nie abgerufen';
  const kcard=k=>{const r=c.kinds[k.id]||{on:0,words:[],from:[],groups:null},gs=s.groups.filter(g=>!k.grp_off.includes(g.id));
    return`<div class="inc" style="display:block;padding:.6rem .8rem" data-mk="${k.id}"><label class="chk" style="margin:0 0 .3rem"><input type="checkbox" data-mo ${r.on?'checked':''}> <i class="gdot" style="background:${esc(k.color)}"></i> <b>${esc(k.name)}</b> per E-Mail starten</label>
      <div class="pgf" style="max-width:none"><label class="mut">Schlüsselwörter (eines je Zeile, leer = jede E-Mail dieser Absender)<textarea data-mw rows="3" placeholder="z. B. Wasserrettung&#10;Person im Wasser">${lines(r.words)}</textarea></label>
      <label class="mut">Erlaubte Absender (Adresse oder Domain, eine je Zeile)<textarea data-mf rows="3" placeholder="z. B. alarm@kapo.example.ch&#10;leitstelle.example.ch">${lines(r.from)}</textarea></label></div>
      ${s.groups.length?`<div class="mut">Aufbieten: ${gs.length?gs.map(g=>`<label class="chk" style="margin:.1rem .6rem .1rem 0"><input type="checkbox" data-mg="${g.id}" ${r.groups&&r.groups.includes(g.id)?'checked':''}> <i class="gdot" style="background:${esc(g.color)}"></i> ${esc(g.name)}</label>`).join(''):'keine aufbietbare Einsatzgruppe'} <span>Keine gewählt = alle bei «${esc(k.name)}» aufbietbaren Gruppen.</span></div>`:'<div class="mut">Aufgeboten werden alle Personen (es gibt keine aktive Einsatzgruppe).</div>'}</div>`};
  el.innerHTML=`<h2>E-Mail-Alarm</h2><div class="mut">Eine eingehende E-Mail startet einen Einsatz: wenn sie ein Schlüsselwort eines Einsatztyps enthält und von einem für diesen Typ erlaubten Absender kommt. Es gilt der erste passende Typ in der Reihenfolge der Einsatztypen. Ein Typ ohne Schlüsselwort gilt für jede E-Mail seiner Absender, aber erst, wenn kein Typ mit passendem Schlüsselwort zutrifft. Gestartet wird ohne Person (im Log «System») mit der Alarmstufe, Aufzeichnung und den Helikoptern gemäss Einsatztyp; Meldung = Betreff (und Text), Alarmeingang = Datum der E-Mail. Koordinaten im Text (LV95, LV03, WGS84 dezimal, auch in Kartenlinks) werden zum PLS. Läuft schon ein Einsatz, steht die E-Mail nur in dessen Log. Den Einsatz leitet, wer ihn annimmt und die Rechte der Einsatzleitung hat (z. B. «Jeden Einsatz leiten»).</div>
    ${s.ssl?'':'<div class="mut">⚠ Auf diesem Webserver fehlt die PHP-Erweiterung <b>openssl</b>: verschlüsselte Postfächer gehen nicht.</div>'}
    <h3>Regeln je Einsatztyp</h3>${s.kinds.map(kcard).join('')}
    <h3>Erkennung</h3><div class="pgf"><label class="mut">Schlüsselwörter suchen<select id="mWh">${Object.entries(s.where).map(([k,v])=>`<option value="${k}" ${k===c.where?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
      <label class="mut">Höchstes Alter der E-Mail in Minuten (1–1440)<input id="mAge" type="number" min="1" max="1440" value="${c.age}"></label></div>
    <label class="chk"><input type="checkbox" id="mBody" ${c.body?'checked':''}> Text der E-Mail in die Meldung übernehmen (sonst nur der Betreff)</label>
    <label class="chk"><input type="checkbox" id="mPls" ${c.pls?'checked':''}> Koordinaten aus der E-Mail als PLS übernehmen</label>
    <label class="chk"><input type="checkbox" id="mAuth" ${c.auth?'checked':''}> <span>Nur bestätigte Absender (der eigene Mailserver meldet SPF, DKIM oder DMARC «pass» im Kopf <code>Authentication-Results</code>)</span></label>
    <div class="mut">Der Absender einer E-Mail lässt sich fälschen. Wo der Mailserver das Ergebnis der Prüfung einträgt (z. B. cyon), schützt das Häkchen davor; zuerst mit einer echten Alarm-E-Mail testen, sonst kommt kein Alarm an. Ein eigenes Postfach nur für Alarme verwenden.</div>
    <h3>Postfach (IMAP)</h3><div class="mut">Der Server holt neue E-Mails aus diesem Postfach und markiert sie als gelesen. E-Mails, die schon vor dem Einrichten im Postfach lagen, lösen nie aus. Abgerufen wird bei Anfragen offener Apps höchstens im eingestellten Abstand; damit ein Alarm auch ankommt, wenn niemand die App offen hat, braucht es den Cron-Job unten.</div>
    <label class="chk"><input type="checkbox" id="mOn" ${c.on?'checked':''}> Postfach abrufen${c.on?(s.ready?' <b>✓ aktiv</b>':' <span class="mut">(nicht aktiv: Postfach unvollständig oder kein Einsatztyp eingeschaltet)</span>'):''}</label>
    <div class="pgf"><label class="mut">Host<input id="mH" value="${esc(c.host)}" placeholder="z. B. mail.cyon.ch" autocomplete="off" inputmode="url"></label>
      <label class="mut">Verschlüsselung<select id="mSec">${Object.entries(s.sec).map(([k,v])=>`<option value="${k}" ${k===c.sec?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
      <label class="mut">Port<input id="mP" type="number" min="1" max="65535" value="${c.port}"></label>
      <label class="mut">Benutzername<input id="mU" value="${esc(c.user)}" autocomplete="off"></label>
      <label class="mut">Passwort<input id="mPw" type="password" autocomplete="new-password" placeholder="${s.pass_set?'gespeichert, leer lassen zum Behalten':'kein Passwort gespeichert'}"></label>
      <label class="mut">Ordner<input id="mF" value="${esc(c.folder)}" placeholder="INBOX"></label>
      <label class="mut">Abstand der Abrufe in Sekunden (30–3600)<input id="mEv" type="number" min="30" max="3600" value="${c.every}"></label></div>
    ${sbar('mSv','Speichern',`<button id="mTs">Verbindung testen</button><button id="mPo" ${s.ready?'':'disabled'}>Jetzt abrufen</button>${s.pass_set?'<button id="mPx">Passwort entfernen</button>':''}`)}
    <div class="mut" id="mR"></div><div class="mut" id="mSt">${st}</div>
    <h3>Cron-Job und Webhook</h3><div class="mut">Cron-Job (z. B. bei cyon unter «Cron-Jobs», jede Minute): ruft das Postfach ab, auch wenn keine App offen ist.</div>
    <div class="row" style="align-items:center"><input id="mCu" readonly value="${esc(cron)}" style="flex:1 1 12rem;min-width:0;font-family:monospace;font-size:.85rem"><button data-cp="mCu">Kopieren</button></div>
    <div class="mut" style="overflow-wrap:anywhere">Beispiel: <code>curl -s "${esc(cron)}" &gt;/dev/null</code></div>
    <div class="mut">Webhook statt Postfach: die rohe E-Mail (RFC 822, z. B. eine Weiterleitung des Mailservers an ein Skript oder ein E-Mail-Dienst) per POST an diese Adresse. Die Regeln gelten gleich; das Postfach kann dann ausgeschaltet bleiben.</div>
    <div class="row" style="align-items:center"><input id="mHu" readonly value="${esc(hook)}" style="flex:1 1 12rem;min-width:0;font-family:monospace;font-size:.85rem"><button data-cp="mHu">Kopieren</button></div>
    <div class="row"><button id="mKey">Neuer Schlüssel</button></div><div class="mut">Wer den Schlüssel kennt, kann über den Webhook E-Mails einliefern (es gelten trotzdem die Regeln). Ein neuer Schlüssel macht beide Adressen ungültig.</div>
    <div data-nodirty><h3>Regeln prüfen</h3><div class="mut">Prüft eine Beispiel-E-Mail mit den Angaben oben (auch ungespeichert), ohne einen Einsatz zu starten.</div>
    <div class="pgf" style="max-width:none"><label class="mut">Absender<input id="mxF" placeholder="alarm@kapo.example.ch"></label><label class="mut">Betreff<input id="mxS" placeholder="Wasserrettung Aare Olten"></label></div>
    <label class="mut" style="display:grid;gap:.25rem">Text<textarea id="mxT" rows="3" placeholder="z. B. Koordinaten 2'635'000 / 1'244'500"></textarea></label>
    <div class="row"><button id="mxGo">Prüfen</button></div><div class="mut" id="mxR"></div></div>
    <h3>Verlauf</h3><div class="mut">Die zuletzt eingegangenen E-Mails mit Absender, Betreff und Ergebnis (höchstens 30).</div>
    ${s.hist.length?`<div class="tw"><table><thead><tr><th>Zeit</th><th>Weg</th><th>Absender</th><th>Betreff</th><th>Ergebnis</th></tr></thead><tbody>${s.hist.map(h=>{const k=s.kinds.find(x=>x.id===h.kind);
      return`<tr><td>${dt(h.at)}</td><td>${h.src==='hook'?'Webhook':'Postfach'}</td><td>${esc(h.from||'–')}</td><td>${esc(h.subj||'–')}</td><td>${h.res==='start'?'<b>':''}${esc(s.res[h.res]||h.res)}${h.res==='start'?'</b>':''}${k?' · '+esc(k.name):''}${h.word?' («'+esc(h.word)+'»)':''}${h.inc?` · Nr. ${h.inc}`:''}</td></tr>`}).join('')}</tbody></table></div><div class="row"><button id="mHx">Verlauf leeren</button></div>`:'<div class="mut">Noch keine E-Mails.</div>'}`;
  const words=t=>t.value.split('\n').map(x=>x.trim()).filter(Boolean);
  const val=()=>({on:$('#mOn').checked?1:0,host:$('#mH').value.trim(),port:+$('#mP').value,sec:$('#mSec').value,user:$('#mU').value.trim(),folder:$('#mF').value.trim(),every:+$('#mEv').value,
    age:+$('#mAge').value,where:$('#mWh').value,body:$('#mBody').checked?1:0,pls:$('#mPls').checked?1:0,auth:$('#mAuth').checked?1:0,
    kinds:Object.fromEntries([...el.querySelectorAll('[data-mk]')].map(d=>{const g=[...d.querySelectorAll('[data-mg]:checked')].map(x=>+x.dataset.mg);
      return[d.dataset.mk,{on:d.querySelector('[data-mo]').checked?1:0,words:words(d.querySelector('[data-mw]')),from:words(d.querySelector('[data-mf]')),groups:g.length?g:null}]}))});
  $('#mSec').onchange=e=>{const p=$('#mP');if(['993','143',''].includes(p.value))p.value=e.target.value==='ssl'?993:143};
  $('#mSv').onclick=e=>{const b=e.target;b.disabled=true;api('mail/cfg/save',{cfg:val(),pass:$('#mPw').value}).then(()=>{toast('Gespeichert','ok');loadMail()}).catch(x=>{b.disabled=false;fail(x)})};
  $('#mTs').onclick=async e=>{const b=e.target,o=$('#mR');b.disabled=true;o.textContent='Wird getestet …';
    try{const r=await api('mail/test',{cfg:val(),pass:$('#mPw').value});o.innerHTML=r.ok?`✓ Angemeldet in ${r.ms} ms, Ordner «${esc(r.folder)}» mit ${r.exists} E-Mails. Noch nicht gespeichert, falls geändert.`:'✗ '+esc(r.err||'Fehler')}catch(x){o.textContent='✗ '+x.message}b.disabled=false};
  $('#mPo').onclick=async e=>{const b=e.target;b.disabled=true;$('#mR').textContent='Wird abgerufen …';
    try{const r=await api('mail/poll',{});$('#mR').innerHTML=r.ok?(r.init?'✓ Stand des Postfachs gemerkt; ab jetzt eingehende E-Mails werden verarbeitet.':`✓ ${r.n===1?'1 neue E-Mail':r.n+' neue E-Mails'}${r.res.length?': '+esc(r.res.map(x=>s.res[x]||x).join(', ')):''}`):'✗ '+esc(r.err||'Fehler');if(r.n)loadMail()}catch(x){$('#mR').textContent='✗ '+x.message}b.disabled=false};
  if($('#mPx'))$('#mPx').onclick=async()=>{if(await ask('Gespeichertes Passwort des Postfachs entfernen?'))api('mail/cfg/save',{cfg:val(),pass_clear:1}).then(loadMail).catch(fail)};
  el.querySelectorAll('[data-cp]').forEach(b=>b.onclick=()=>{const i=$('#'+b.dataset.cp);i.select();(navigator.clipboard?navigator.clipboard.writeText(i.value):Promise.reject()).then(()=>toast('Kopiert','ok')).catch(()=>{document.execCommand('copy');toast('Kopiert','ok')})});
  $('#mKey').onclick=async()=>{if(await ask('Neuen Schlüssel erzeugen? Cron-Job und Webhook müssen danach die neue Adresse verwenden.'))api('mail/key/new',{}).then(()=>{toast('Neuer Schlüssel erzeugt','ok');loadMail()}).catch(fail)};
  $('#mxGo').onclick=async()=>{const o=$('#mxR');try{const r=await api('mail/check',{cfg:val(),from:$('#mxF').value,subject:$('#mxS').value,text:$('#mxT').value});
    o.innerHTML=r.kind?`✓ Würde «${esc(r.kind.name)}» starten (${r.word?`Schlüsselwort «${esc(r.word)}»`:'ohne Schlüsselwort'})${r.pls?', PLS '+esc(fmtC(r.pls[0],r.pls[1],'lv95')):', ohne PLS'}.${r.auth?' Dazu muss der Mailserver den Absender bestätigen.':''}<br>Meldung: ${esc(r.message)}`:'✗ '+esc(r.text)}catch(x){o.textContent='✗ '+x.message}};
  if($('#mHx'))$('#mHx').onclick=async()=>{if(await ask('Verlauf der E-Mails leeren?'))api('mail/hist/clear',{}).then(loadMail).catch(fail)}}
