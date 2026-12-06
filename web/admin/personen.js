// Verwaltung: Benutzer, Benutzerrollen, Einsatzgruppen, Abwesenheiten, Kalender, Ausbildung. Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Benutzer ---------- */
// Wasserzeit (Feedback zu #241): persönliche Vorgabe des Kälteschutzes, auch durch die Verwaltung
function wtSel(u){const W=me&&me.wt;if(!W||!(W.suits||[]).length)return'';const d=(W.suits.find(x=>x.k===W.def)||{}).name||W.def;
  return `<label class="mut">Kälteschutz für die Wasserzeit<select id="eW"><option value="">Vorgabe der Organisation (${esc(d)})</option>${W.suits.map(x=>`<option value="${x.k}" ${x.k===u.wt_suit?'selected':''}>${esc(x.name)}</option>`).join('')}</select></label>`}
// Startpasswort ohne verwechselbare Zeichen (0/O, 1/l/I)
function genPw(){const c='abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789',r=crypto.getRandomValues(new Uint32Array(10));return[...r].map(x=>c[x%c.length]).join('')}
async function loadUsers(){const el=$('#sU');let gs;try{[users,uroles,gs]=await Promise.all([api('users'),api('uroles'),api('groups').catch(()=>[])])}catch(e){return secErr(el,'Benutzer',e)}
  // eine Karte pro Person wie in der Einsatzstatistik: Kopf (Name, Benutzername, Rollen), Kennzahlen, Knöpfe
  const dt=t=>t?new Date(t*1000).toLocaleString(LOC,{day:'numeric',month:'numeric',year:'numeric',hour:'2-digit',minute:'2-digit'}):'vor der Erfassung';
  const ugs=u=>(u.groups||[]).map(id=>gs.find(g=>g.id===id)).filter(Boolean);
  // Profilbild (nur Data-URLs von Bildern, sonst Platzhalter)
  const uav=u=>imgOk(u.photo)?`<img class="uav" src="${esc(u.photo)}" alt="" loading="lazy">`:'<span class="uav" aria-hidden="true">👤</span>';
  const card=u=>{const self=u.id===me.id;
    return`<div class="inc usr${u.active?'':' off'}"><div class="ih uih">${uav(u)}<div class="uim"><b>${nmG(u.name,u.id)}${self?' <span class="mut">(du)</span>':''}</b><span class="mut">${esc(u.username)}</span>${absChip(u.absent)}
      <div class="fl">${u.uroles.length?u.uroles.map(id=>`<span${UR(id).sys==='admin'?' class="adm"':''}>${esc(UR(id).name)}</span>`).join(''):'<span>keine Benutzerrolle</span>'}</div>${gs.length?`<div class="ugr">${ugs(u).map(grpChip).join('')||'<span class="mut">in keiner Einsatzgruppe</span>'}</div>`:''}</div></div>
      <div class="kv"><span><small>Status</small>${u.active?'aktiv':'deaktiviert'}</span><span><small>Letzte Anmeldung</small>${u.last_login==null?'noch nie':dt(u.last_login)}</span><span><small>Passwort</small>${u.must_change?'Wechsel ausstehend':'gesetzt'}</span><span><small>2FA</small>${u.totp?'ein':'aus'}</span></div>
      <div class="ia">${can('avail')&&u.active?`<button data-ab="${u.id}">Abwesenheit</button>`:''}${!u.editable?'<span class="mut" title="Hat Rechte, die du selbst nicht hast">nur mit mehr Rechten bearbeitbar</span>':`<button data-e="${u.id}">Bearbeiten</button>${self?'':`<button data-p="${u.id}">Passwort zurücksetzen</button>${u.totp?`<button data-tf="${u.id}">2FA ausschalten</button>`:''}${u.deletable?`<button class="sec" data-x="${u.id}" title="Hat sich noch nie angemeldet und kommt in keinen Einsatzdaten vor">Löschen</button>`:(u.active?`<button class="sec" data-d="${u.id}">Deaktivieren</button>`:`<button data-a="${u.id}">Reaktivieren</button>`)+purgeB('user',u.id)}`}`}</div></div>`};
  const ua=users.filter(u=>u.active),ud=users.filter(u=>!u.active),key=u=>[u.name,u.username,...u.uroles.map(id=>UR(id).name),...ugs(u).map(g=>g.name)].join(' ').toLowerCase();
  el.innerHTML=`<h2>Benutzer</h2><div class="lbar"><button class="pri" id="uA">+ Neuer Benutzer</button>${users.length>5?'<input type="search" id="uQ" placeholder="Suchen: Name, Benutzername, Rolle, Gruppe" aria-label="Benutzer suchen">':''}</div>
    <h3 class="lgh">Aktiv <span class="mut">(${ua.length})</span></h3><div class="lgl">${ua.map(card).join('')||'<div class="mut">Niemand.</div>'}</div>
    ${ud.length?`<details class="lgd"><summary>Deaktiviert <span class="mut">(${ud.length})</span></summary><div class="lgl">${ud.map(card).join('')}</div></details>`:''}<div class="mut" id="uQn" hidden>Keine Treffer.</div>
    <div class="mut">Wer sich noch nie angemeldet hat, kann gelöscht werden; alle anderen werden deaktiviert: Sie können sich nicht mehr anmelden, ihre Einsatzdaten bleiben erhalten.${can('purge')?' Mit dem Recht «Endgültig löschen» lassen sich auch diese löschen; sie erscheinen in bisherigen Einsätzen als «Gelöschte Person».':''}</div>`;
  // Startpasswort nach dem Speichern nicht in einer Meldung anzeigen (Issue #59): es steht vorher im Feld und kann dort kopiert werden
  $('#uA').onclick=()=>{const d=dlg('Neuer Benutzer',`<div class="jtwo"><label class="mut">Name<input id="uf" autocomplete="off"></label><label class="mut">Benutzername<input id="un" autocomplete="off" autocapitalize="off" spellcheck="false"></label></div>
      <label class="mut">Telefonnummer (optional, für den Direktanruf im Einsatz)<input id="uT" type="tel" autocomplete="off" maxlength="30"></label>
      ${pwField('up','Startpasswort')}
      <div class="mut">Die Person muss es bei der ersten Anmeldung ändern. Gib es vor dem Anlegen weiter, danach wird es nicht mehr angezeigt.</div>
      ${roleChecks(null)}<div class="mut">Die Person erhält alle Rechte aller gewählten Rollen. Rollen mit Rechten, die du selbst nicht hast, kannst du nicht vergeben.</div>`,
      async d=>{const nm=$('#uf',d).value.trim()||$('#un',d).value.trim();await api('user/save',{username:$('#un',d).value,name:$('#uf',d).value,password:$('#up',d).value,phone:$('#uT',d).value,uroles:roleVal(d)});toast(`Benutzer «${nm}» angelegt.`,'ok');loadUsers()},'Benutzer anlegen');
    d.firstElementChild.classList.add('mid');roleWire(d);pwWire(d)};
  const U=id=>users.find(x=>x.id==id);
  el.querySelectorAll('[data-ab]').forEach(b=>b.onclick=()=>absDialog(null,[U(b.dataset.ab)],loadUsers));
  // Suche blendet Karten aus; Treffer unter «Deaktiviert» klappen die Gruppe auf
  const uq=$('#uQ');if(uq){const cs=[...el.querySelectorAll('.inc.usr')],ks=[...ua,...ud].map(key);uq.oninput=()=>{const q=uq.value.trim().toLowerCase();let n=0;
    cs.forEach((c,i)=>{c.hidden=!!q&&!ks[i].includes(q);if(!c.hidden)n++});const d=el.querySelector('.lgd');if(d&&q&&d.querySelector('.inc.usr:not([hidden])'))d.open=true;$('#uQn').hidden=n>0}}
  el.querySelectorAll('[data-e]').forEach(b=>b.onclick=()=>{const u=U(b.dataset.e),self=u.id===me.id;
    const d=dlg('Benutzer bearbeiten',`<label class="mut">Name<input id="eN" value="${esc(u.name)}"></label><label class="mut">Telefonnummer (für den Direktanruf im Einsatz, leer = keine)<input id="eT" type="tel" autocomplete="off" maxlength="30" value="${esc(u.phone||'')}"></label>${wtSel(u)}${roleChecks(u)}<div class="mut">Die Person erhält alle Rechte aller gewählten Rollen. Rollen mit Rechten, die du selbst nicht hast, kannst du weder vergeben noch entziehen${self?'; die eigene Rolle Systemadministrator bleibt':''}. Die Rechte je Rolle stehen unter «Benutzerrollen».</div>`,
      async d=>{await api('user/save',{id:u.id,name:$('#eN',d).value,phone:$('#eT',d).value,...($('#eW',d)?{wt_suit:$('#eW',d).value}:{}),uroles:roleVal(d)});toast('Gespeichert.');if(self)me=(await api('me')).me;loadUsers()});d.firstElementChild.classList.add('mid');roleWire(d)});
  el.querySelectorAll('[data-p]').forEach(b=>b.onclick=()=>{const u=U(b.dataset.p);
    const d=dlg('Passwort zurücksetzen – '+u.name,`<div class="mut">${esc(u.name)} wird abgemeldet und muss bei der nächsten Anmeldung ein eigenes Passwort setzen.</div>${pwField('eP','Neues Startpasswort')}<div class="mut">Gib es vor dem Zurücksetzen weiter, es wird danach nicht mehr angezeigt.</div>`,
      async d=>{await api('user/password',{id:u.id,password:$('#eP',d).value});toast(`Passwort von ${u.name} zurückgesetzt.`,'ok');loadUsers()},'Zurücksetzen');pwWire(d)});
  // Zwei-Faktor-Anmeldung einer Person ausschalten (Issue #284), z. B. Telefon verloren und keine Wiederherstellungscodes
  el.querySelectorAll('[data-tf]').forEach(b=>b.onclick=async()=>{const u=U(b.dataset.tf);
    if(await ask(`Zwei-Faktor-Anmeldung von ${u.name} ausschalten?

Die Person meldet sich danach nur mit dem Passwort an und kann die Zwei-Faktor-Anmeldung im Profil neu einrichten. Prüfe vorher, dass die Anfrage wirklich von ihr kommt.`,{ok:'Ausschalten',danger:true}))
      api('user/totp/reset',{id:u.id}).then(()=>{toast(`Zwei-Faktor-Anmeldung von ${u.name} ausgeschaltet.`,'ok');loadUsers()}).catch(fail)});
  el.querySelectorAll('[data-x]').forEach(b=>b.onclick=()=>{const u=U(b.dataset.x);
    dlg('Benutzer löschen',`<div>«${esc(u.name)}» (${esc(u.username)}) hat sich noch nie angemeldet und wird endgültig gelöscht.</div>`,async()=>{await api('user/delete',{id:u.id});toast(`Benutzer «${u.name}» gelöscht.`,'ok');loadUsers()},'Löschen')});
  el.querySelectorAll('[data-d]').forEach(b=>b.onclick=async()=>{const u=U(b.dataset.d);
    if(await ask(u.name+' deaktivieren?\n\nDie Person wird abgemeldet, aus einem laufenden Einsatz ausgetragen und kann sich nicht mehr anmelden. Einsatzdaten bleiben erhalten.'))api('user/active',{id:u.id,active:0}).then(loadUsers).catch(fail)});
  el.querySelectorAll('[data-a]').forEach(b=>b.onclick=()=>api('user/active',{id:+b.dataset.a,active:1}).then(loadUsers).catch(fail))}
// Personenauswahl (Übungsleitung, Aufgebotene, Mitglieder von Einsatzgruppen): Suchfeld mit Trefferliste statt Häkchen pro Person, damit es auch mit vielen Benutzern übersichtlich bleibt
// us = Benutzerliste, x = Präfix der Element-IDs (#<x>s Auswahl, #<x>q Suchfeld, #<x>r Treffer), sel = Auswahl, skip = zusätzlich nicht wählbar; liefert die aktuelle Auswahl
function pickPpl(us,d,x,sel,skip,empty){const un=id=>(us.find(u=>u.id===id)||{}).name||'?',k=x.toLowerCase(),act=us.filter(u=>u.active),q=$('#'+x+'q',d);sel=sel.filter(id=>act.some(u=>u.id===id));

    const draw=()=>{$('#'+x+'s',d).innerHTML=sel.map(id=>`<span class="lchip">${nmG(un(id),id)}<button data-${k}x="${id}" aria-label="${esc(un(id))} entfernen" title="Entfernen">✕</button></span>`).join('')||`<span class="mut">${empty}</span>`;
      // Leere Suche zeigt alle wählbaren Personen (scrollbare Liste), Eingabe filtert (Issue #90)
      const s=q.value.trim().toLowerCase(),m=act.filter(u=>!sel.includes(u.id)&&!skip().includes(u.id)&&(!s||(u.name+' '+u.username).toLowerCase().includes(s))).sort((a,b)=>a.name.localeCompare(b.name,'de'));
      $('#'+x+'r',d).innerHTML=m.map(u=>`<button data-${k}a="${u.id}">${nmG(u.name,u.id)} <span class="mut">${esc(u.username)}</span></button>`).join('')+(!m.length?`<div class="mut">${s?'Keine passende Person':'Alle Personen ausgewählt'}</div>`:'')};
    q.oninput=draw;q.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();const b=$(`#${x}r [data-${k}a]`,d);b&&b.click()}}; // Enter übernimmt den ersten Treffer
    d.addEventListener('click',e=>{const a=e.target.closest(`[data-${k}a]`),r=e.target.closest(`[data-${k}x]`);
      if(a){sel.push(+a.dataset[k+'a']);const t=q.value;q.value='';draw();if(t)q.focus()}else if(r){sel=sel.filter(i=>i!==+r.dataset[k+'x']);draw()}});draw();return{get:()=>sel,draw}}
/* ---------- Benutzerrollen (Issue #63) ---------- */
// Rollen mit frei wählbaren Rechten (PERMS im Server); Administrator hat immer alle. Nur eigene Rechte lassen sich vergeben
let urGs=[];async function loadURoles(){const el=$('#sUR');try{[uroles,urGs]=await Promise.all([api('uroles'),api('groups').catch(()=>[])])}catch(e){return secErr(el,'Benutzerrollen',e)}
  const P=uroles.perms,pn=k=>(P.find(p=>p.k===k)||{}).name||k,edit=can('uroles');
  el.innerHTML=`<h2>Benutzerrollen</h2><div class="mut">Eine Person kann mehrere Benutzerrollen haben und erhält alle Rechte all ihrer Rollen. Zugewiesen werden sie unter «Benutzer». Die Rechte im Einsatz selbst (Nachrichten, Rettlinge, Markierungen …) regeln weiterhin Einsatzleitung, Spezialrollen und Einrückoptionen.</div>
    ${edit?newBar('urA','Neue Benutzerrolle'):''}
    ${uroles.roles.map(r=>{const adm=r.sys==='admin'; // Karten wie bei Benutzern und Einsatzstatistik
      return`<div class="inc url${adm?' adm':''}"><div class="ih"><b>${esc(r.name)}</b>${adm?'<span class="mut">feste Rolle</span>':''}
      <div class="fl">${adm?'<span class="adm">Alle Rechte, auch künftige</span>':r.perms.length?r.perms.map(k=>`<span>${esc(pn(k))}</span>`).join(''):'<span>keine Rechte</span>'}</div></div>
      <div class="kv"><span><small>Personen</small>${r.users}</span><span><small>Rechte</small>${adm?'alle':r.perms.length+' von '+P.length}</span><span><small>Neue Benutzer</small>${r.def?'vorausgewählt':'–'}</span>${urGs.length&&!adm?`<span class="kvw"><small>Darf aufbieten</small>${r.grp_ids==null?'alle Einsatzgruppen':r.grp_ids.map(id=>urGs.find(g=>g.id===id)).filter(Boolean).map(grpChip).join(' ')||'keine Einsatzgruppe'}</span>`:''}</div>
      <div class="ia">${adm?'<span class="mut">weder änderbar noch entfernbar</span>':!edit?'':urOk(r)?`<button data-ue="${r.id}">Bearbeiten</button><button class="sec" data-ux="${r.id}">Entfernen</button>`:'<span class="mut" title="Hat Rechte, die du selbst nicht hast">nur mit mehr Rechten bearbeitbar</span>'}</div></div>`}).join('')}
    <h3>Rechte</h3><div class="tw"><table><tbody>${P.map(p=>`<tr><td><small class="mut">${esc(p.group)}</small><br><b>${esc(p.name)}</b></td><td class="mut">${esc(p.hint)}</td></tr>`).join('')}</tbody></table></div>`;
  const form=r=>{const gs=[...new Set(P.map(p=>p.group))];
    return`<label class="mut">Name<input id="qN" value="${esc(r?r.name:'')}"></label><label class="chk"><input type="checkbox" id="qD" ${r&&r.def?'checked':''}> Bei neuen Benutzern vorausgewählt</label>
      ${gs.map(g=>`<div class="mut" style="margin-top:.4rem"><b>${esc(g)}</b></div><div class="pg">${P.filter(p=>p.group===g).map(p=>`<label class="chk" title="${esc(p.hint)}"><input type="checkbox" data-pk="${p.k}" ${r&&r.perms.includes(p.k)?'checked':''} ${can(p.k)?'':'disabled'}> ${esc(p.name)}</label>`).join('')}</div>`).join('')}
      <div class="mut">Du kannst nur Rechte vergeben und entziehen, die du selbst hast.</div>
      ${urGs.length?`<div class="mut" style="margin-top:.4rem"><b>Einsatzgruppen aufbieten</b> (beim Starten und Nachbieten mit den Rechten «… starten» dieser Rolle)</div>
      <div class="row"><label class="chk"><input type="radio" name="qGm" value="all" ${!r||r.grp_ids==null?'checked':''}> Alle, auch «Alle aufbietbaren Personen»</label><label class="chk"><input type="radio" name="qGm" value="sel" ${r&&r.grp_ids!=null?'checked':''}> Nur diese Einsatzgruppen</label></div>
      <div class="pg" id="qGs">${urGs.filter(g=>g.active||(r&&r.grp_ids||[]).includes(g.id)).map(g=>`<label class="chk"><input type="checkbox" data-qg="${g.id}" ${r&&(r.grp_ids||[]).includes(g.id)?'checked':''}> ${grpChip(g)}</label>`).join('')}</div>
      <div class="mut">Hat eine Person mehrere Rollen, darf sie alle Gruppen dieser Rollen aufbieten. Ändern kann das nur, wer selbst alle Gruppen aufbieten darf.</div>`:''}`};
  const val=(d,r)=>{const v={id:r?r.id:0,name:$('#qN',d).value,def:$('#qD',d).checked?1:0,perms:[...d.querySelectorAll('[data-pk]')].filter(c=>c.checked).map(c=>c.dataset.pk)},m=$('[name=qGm]:checked',d);
    if(m)v.grp_ids=m.value==='all'?null:[...d.querySelectorAll('[data-qg]')].filter(c=>c.checked).map(c=>+c.dataset.qg);return v};
  if($('#urA'))$('#urA').onclick=()=>dlg('Neue Benutzerrolle',form(null),async d=>{await api('urole/save',val(d,null));toast('Benutzerrolle angelegt.');loadURoles()},'Anlegen').firstElementChild.classList.add('mid');
  el.querySelectorAll('[data-ue]').forEach(b=>b.onclick=()=>{const r=UR(+b.dataset.ue);dlg('Benutzerrolle bearbeiten',form(r),async d=>{await api('urole/save',val(d,r));toast('Gespeichert.');me=(await api('me')).me;loadURoles()}).firstElementChild.classList.add('mid')});
  el.querySelectorAll('[data-ux]').forEach(b=>b.onclick=async()=>{const r=UR(+b.dataset.ux);
    if(await ask(`Benutzerrolle «${r.name}» entfernen?${r.users?`\n\n${r.users} ${r.users===1?'Person verliert':'Personen verlieren'} die Rechte dieser Rolle (sofern keine andere Rolle sie gibt).`:''}`))api('urole/remove',{id:r.id}).then(async()=>{me=(await api('me')).me;loadURoles()}).catch(fail)})}
/* ---------- Einsatzgruppen (Issue #90) ---------- */
// Gruppen mit Mitgliedern; beim Start eines Einsatzes werden Gruppen aufgeboten. Aufbietbar und vorausgewählt stehen je Einsatztyp
// Neue Gruppe: zufällige Farbe aus einer gut unterscheidbaren Liste, die noch keine Gruppe hat (sonst irgendeine zufällige)
const GRP_COLS=['#2563eb','#dc2626','#16a34a','#d97706','#7c3aed','#db2777','#0891b2','#65a30d','#ea580c','#4f46e5','#0d9488','#be123c','#a16207','#9333ea','#0284c7','#15803d'];
const freeColor=used=>{const u=used.map(c=>(c||'').toLowerCase()),f=GRP_COLS.filter(c=>!u.includes(c));if(f.length)return f[Math.floor(Math.random()*f.length)];
  let c;do c='#'+Math.floor(Math.random()*0xffffff).toString(16).padStart(6,'0');while(u.includes(c));return c};
const grpChip=g=>`<span class="gchip"><i style="background:${esc(g.color)}"></i>${esc(g.name)}</span>`;
const moveIds=(list,id,dir)=>{const ids=list.map(x=>x.id),i=ids.indexOf(id),j=i+dir;if(i<0||j<0||j>=ids.length)return null;[ids[i],ids[j]]=[ids[j],ids[i]];return ids};
async function loadGroups(){const el=$('#sG');let gs,us;try{[gs,us]=await Promise.all([api('groups'),api('users')])}catch(e){return secErr(el,'Einsatzgruppen',e)}
  const un=id=>(us.find(u=>u.id===id)||{}).name||'?',act=gs.filter(g=>g.active);
  // Abwesenheiten (Issue #91): abwesende Mitglieder werden nicht aufgeboten
  const ua=id=>{const u=us.find(u=>u.id===id);return u&&u.active?u.absent:null},nAbs=g=>g.members.filter(ua).length,
    srt=ids=>ids.slice().sort((a,b)=>un(a).localeCompare(un(b),'de')),uAct=id=>(us.find(u=>u.id===id)||{}).active;
  const gcard=g=>{const ai=act.indexOf(g),on=srt(g.members.filter(uAct)),off=srt(g.members.filter(id=>!uAct(id))),n=on.length;
    return`<div class="inc grp${g.active?'':' off'}"><div class="gh">${grpChip(g)}<span class="mut">${n} ${n===1?'Person':'Personen'}${nAbs(g)?`, davon ${nAbs(g)} abwesend`:''}${g.show_name?'':' · ohne Farbe beim Namen'}</span>
      <div class="ia"><button data-ge="${g.id}">Bearbeiten</button>${g.active?`<span class="bg"><button data-gu="${g.id}" ${ai<1?'disabled':''} aria-label="Nach oben" title="Nach oben">↑</button><button data-gd="${g.id}" ${ai<0||ai>=act.length-1?'disabled':''} aria-label="Nach unten" title="Nach unten">↓</button></span>`:''}<button class="sec" data-gx="${g.id}">Löschen</button></div></div>
      <div class="gm">${n?on.map(id=>`<span class="lchip ro">${nmG(un(id),id)}${ua(id)?absChip(ua(id)):''}</span>`).join(''):'<span class="mut">noch niemand</span>'}</div>${off.length?`<div class="mut gmo">Deaktivierte Konten (werden nicht alarmiert): ${off.map(id=>esc(un(id))).join(', ')}</div>`:''}</div>`};
  el.innerHTML=`<h2>Einsatzgruppen</h2><div class="mut">Beim Start wählt man die aufzubietenden Gruppen; nur ihre Mitglieder werden alarmiert. Ohne aktive Gruppe werden wie bisher alle alarmiert. Welche Gruppen jemand aufbieten darf, steht bei den <a href="#benutzerrollen">Benutzerrollen</a>. Welche Gruppen je Einsatztyp aufbietbar und vorausgewählt sind und ob Nicht-Aufgebotene den Einsatz sehen, steht bei den <a href="#einsatztypen">Einsatztypen</a>.</div>
    <div class="lbar"><button class="pri" id="gA">+ Neue Einsatzgruppe</button></div>
    ${gs.length?`<h3 class="lgh">Aktiv <span class="mut">(${act.length})</span></h3>${act.map(gcard).join('')||'<div class="mut">Keine aktive Einsatzgruppe: Bei jedem Einsatz werden alle aktiven Personen alarmiert.</div>'}
      ${gs.length>act.length?`<details class="lgd"><summary>Deaktiviert <span class="mut">(${gs.length-act.length})</span></summary>${gs.filter(g=>!g.active).map(gcard).join('')}</details>`:''}`:'<div class="mut">Noch keine Einsatzgruppen. Ohne Gruppen werden bei jedem Einsatz alle aktiven Personen alarmiert.</div>'}`;
  const edit=g=>{let M;const d=dlg(g.id?'Einsatzgruppe bearbeiten':'Neue Einsatzgruppe',`<div class="jtwo" style="grid-template-columns:minmax(0,1fr) 4.5rem"><label class="mut">Name<input id="gN" maxlength="80" value="${esc(g.name||'')}" placeholder="z. B. Pikett Aare"></label><label class="mut">Farbe<input id="gC" type="color" style="box-sizing:border-box;height:2.75rem;padding:.2rem" value="${esc(g.color||freeColor(gs.map(x=>x.color)))}"></label></div>
      ${g.id?`<label class="chk"><input type="checkbox" id="gAc" ${g.active?'checked':''}> Aktiv (beim Start wählbar)</label>`:''}
      <label class="chk"><input type="checkbox" id="gSn" ${g.show_name!==0?'checked':''}> Farbe beim Namen anzeigen</label><div class="mut">Ein Farbpunkt neben dem Namen der Mitglieder überall in der Verwaltung. Das Infofenster in der Einsatz-App zeigt immer alle Einsatzgruppen einer Person.</div>
      <div class="mut">Mitglieder</div><div id="gMs" class="lsel"></div><input id="gMq" type="search" autocomplete="off" placeholder="Liste filtern: Name oder Benutzername" aria-label="Mitglied hinzufügen"><div id="gMr" class="lres"></div>`,
    async d=>{await api('group/save',{id:g.id||0,name:$('#gN',d).value,color:$('#gC',d).value,active:$('#gAc',d)?($('#gAc',d).checked?1:0):1,show_name:$('#gSn',d).checked?1:0,members:M.get()});toast('Gespeichert.');gnLoad().then(loadGroups)});
    d.firstElementChild.classList.add('mid');M=pickPpl(us.map(u=>u.absent?{...u,name:u.name+' (abwesend)'}:u),d,'gM',[...(g.members||[])],()=>[],'Noch niemand');
    };
  $('#gA').onclick=()=>edit({});
  el.querySelectorAll('[data-ge]').forEach(b=>b.onclick=()=>edit(gs.find(g=>g.id==b.dataset.ge)));
  el.querySelectorAll('[data-gu],[data-gd]').forEach(b=>b.onclick=()=>{const ids=moveIds(act,+(b.dataset.gu||b.dataset.gd),b.dataset.gu?-1:1);if(ids)api('group/order',{ids}).then(loadGroups).catch(fail)});
  // Löschen ist immer möglich: Einsätze behalten den Namen, Einsatztypen, Übungen und Benutzerrollen verlieren die Gruppe
  el.querySelectorAll('[data-gx]').forEach(b=>b.onclick=async()=>{const g=gs.find(x=>x.id==b.dataset.gx);
    if(await ask(`Einsatzgruppe «${g.name}» endgültig löschen?\n\nDie Mitgliedschaften gehen verloren. Einsatztypen, vorbereitete Übungen und Benutzerrollen verlieren die Gruppe; bisherige Einsätze behalten den Namen im Aufgebot. Nur zeitweise ausblenden: «Bearbeiten» → «Aktiv» ausschalten.`))api('group/delete',{id:g.id}).then(()=>{toast('Einsatzgruppe gelöscht.');loadGroups()}).catch(fail)})}
/* ---------- Abwesenheiten (Issue #91) ---------- */
// alle laufenden und künftigen Abwesenheiten bzw. ausgesetzten Einsatzfähigkeiten; erfassen für jede aktive Person
async function loadAbs(){const el=$('#sAb');let rs,us,rl;try{[rs,us,rl]=await Promise.all([api('absences&all=1'),api('users'),api('avail/rules&all=1')])}catch(e){return secErr(el,'Abwesenheiten',e)}
  const rn=Object.entries(rl.now||{}).filter(([,w])=>w).map(([u,w])=>{const r=rl.rules.find(x=>x.user_id===+u);return r?`${nmG(r.name,r.user_id)} <span class="abschip">${esc(w==='on'?'ausserhalb Einsatzzeit':'regelmässig ausgesetzt')}</span>`:''}).filter(Boolean); // Stand jetzt nach den Regeln (Issue #180)
  const now=rs.filter(a=>a.now),fut=rs.filter(a=>!a.now);
  el.innerHTML=`<h2>Abwesenheiten</h2><div class="mut">Abwesende Personen und Personen mit ausgesetzter Einsatzfähigkeit werden nicht aufgeboten und nicht alarmiert. Laufende Einsätze sehen sie trotzdem und können freiwillig beitreten. Jede Person kann ihre eigenen Einträge im Profil der Einsatz-App setzen; in den <a href="#einsatzgruppen">Einsatzgruppen</a> sind Abwesende gekennzeichnet.</div>
    ${newBar('abA','Abwesenheit erfassen')}
    <h3>Laufend (${now.length})</h3><div id="abNow">${absRows(now,true)}</div><h3>Geplant (${fut.length})</h3><div id="abFut">${absRows(fut,true)}</div>
    <h3>Regelmässige Einsatzzeiten (${rl.rules.length})</h3><div class="mut">${esc(RULE_HINT)} Jede Person kann ihre eigenen im Profil der Einsatz-App setzen. Alle Termine zusammen zeigt der <a href="#kalender">Kalender</a>.</div>
    ${rn.length?`<div class="mut">Jetzt nach den Regeln nicht einsatzfähig: ${rn.join(', ')}</div>`:''}<div class="row"><button id="rlA">+ Regel erfassen</button></div><div id="abRl">${ruleRows(rl.rules,true)}</div>`;
  $('#abA').onclick=()=>absDialog(null,us.filter(u=>u.active),loadAbs);absBind(el,rs,loadAbs);
  $('#rlA').onclick=()=>ruleDialog(null,us.filter(u=>u.active),loadAbs);ruleBind(el,rl.rules,loadAbs)}
/* ---------- Kalender (Issue #181): alle terminlichen Angaben (Abwesenheiten, regelmässige Einsatzzeiten, Einsätze, Planungen, Ausbildung) ---------- */
// Eigene Ansicht #kalender für alle Angemeldeten (wie «Meine Einsätze» ohne Navigation); mit Recht avail «Alle Personen». Zustand je Gerät in sw_calf.
const CAL_CATS=[['abs','Abwesenheiten','#d9822b'],['on','Einsatzzeiten','#35c27a'],['off','Regelmässig ausgesetzt','#b0663a'],['inc','Einsätze','#ff4d2e'],['plan','Planungen','#1d7fd1'],['skill','Ausbildung','#a78bfa'],['chk','Fahrzeugkontrollen','#14b8a6']];
const calMode=()=>location.hash.split('?')[0]==='#kalender';
let CALV=false,CAL={m:null,sel:null,data:null};
function calF(){let f={};try{f=JSON.parse(localStorage.getItem('sw_calf')||'{}')||{}}catch(e){}return{hide:Array.isArray(f.hide)?f.hide:[],view:f.view==='l'?'l':'m',all:f.all?1:0}}
function calFSet(f){try{localStorage.setItem('sw_calf',JSON.stringify(f))}catch(e){}}
const calDay=d=>new Date(d.getFullYear(),d.getMonth(),d.getDate()),calAdd=(d,n)=>new Date(d.getFullYear(),d.getMonth(),d.getDate()+n),calTs=d=>Math.floor(d.getTime()/1000);
const calHm=ts=>new Date(ts*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'});
function calView(a){CALV=true;MY=false;const adm=nav().length>0;
  a.innerHTML=`<header>${orgHd()}<h1>Swiftwater Rescue – Kalender</h1><span class="mut">${esc(me.name)}</span><a class="btn" href="./">Zur Einsatz-App</a>${me.my_runs!=='off'?'<a class="btn" href="#meine">📋 Meine Einsätze</a>':''}${adm?'<a class="btn" href="#" id="bVw">⚙ Verwaltung</a>':''}${window.THEME?THEME.btn():''}<button id="bHlp" title="Bedienungsanleitung zu diesem Bereich" aria-label="Anleitung">?</button>${userMenu()}</header>
    <div id="wrap" class="my"><main><section id="sCal"><h2>Kalender</h2><div class="mut">Wird geladen …</div></section></main></div>${adminFoot()}`;
  userMenuWire();footWire();if(adm)$('#bVw').onclick=e=>{e.preventDefault();location.hash=navItems()[0][0]};
  document.title='Swiftwater Rescue – '+T('Kalender');const t=new Date();CAL.m=new Date(t.getFullYear(),t.getMonth(),1);CAL.sel=calDay(t);calLoad()}
// Raster: Montag vor dem Monatsersten bis Sonntag nach dem Monatsende
function calRange(){const m=CAL.m,s=calAdd(m,-((m.getDay()+6)%7)),e0=new Date(m.getFullYear(),m.getMonth()+1,0),e=calAdd(e0,7-((e0.getDay()+6)%7));return[s,e]}
async function calLoad(){const el=$('#sCal');if(!el)return;const f=calF(),all=f.all&&can('avail')?1:0,[s,e]=calRange();
  try{CAL.data=await api(`calendar&from=${calTs(s)}&to=${calTs(e)}${all?'&all=1':''}`)}catch(x){return secErr(el,'Kalender',x)}
  calDraw()}
// Einträge des Zeitraums: {c Kategorie, col Farbe, f/t Unix-Zeit, tt Titel, sub, href, dash}
function calItems(){const D=CAL.data,[s,e]=calRange(),te=calTs(e),now=Date.now()/1000,all=!!D.all,out=[];
  D.abs.forEach(a=>out.push({c:'abs',col:'#d9822b',f:a.from_at,t:a.until_at??te,tt:(ABS_KIND[a.kind]||ABS_KIND.abs)+(all?' · '+a.name:''),sub:(a.until_at==null?'bis auf Weiteres':'')+(a.note?(a.until_at==null?' · ':'')+a.note:''),href:can('avail')?'#abwesenheiten':'./#einstellungen'}));
  // Regeln je Tag ausgerollt (Zeit des Geräts; Schweiz = Zürich); über Mitternacht bis zum Folgetag
  for(let d=calAdd(s,-1);d<e;d=calAdd(d,1)){const wd=(d.getDay()+6)%7;D.rules.forEach(r=>{if(!(r.days>>wd&1))return;
    const f=new Date(d.getFullYear(),d.getMonth(),d.getDate(),Math.floor(r.t_from/60),r.t_from%60),t=r.t_to>r.t_from?new Date(d.getFullYear(),d.getMonth(),d.getDate(),Math.floor(r.t_to/60),r.t_to%60):new Date(d.getFullYear(),d.getMonth(),d.getDate()+1,Math.floor(r.t_to/60),r.t_to%60);
    out.push({c:r.mode,col:r.mode==='on'?'#35c27a':'#b0663a',f:calTs(f),t:calTs(t),tt:RULE_MODE[r.mode]+(all?' · '+r.name:''),sub:ruleTxt(r)+(r.note?' · '+r.note:''),href:can('avail')?'#abwesenheiten':'./#einstellungen',rule:1})})}
  D.incs.forEach(i=>out.push({c:'inc',col:i.kind_color||'#ff4d2e',f:i.alarm_at,t:i.ended_at??Math.max(now,i.alarm_at+60),open:i.ended_at==null?1:0,tt:(i.kind_name||'Einsatz')+(i.message?': '+i.message:''),sub:(i.ended_at==null?'läuft':'')+(i.mine?(i.ended_at==null?' · ':'')+'mit dir':''),
    href:i.ended_at==null?'./':can('stats')?'#einsatzlog':i.mine&&me.my_runs!=='off'?'#meine':null}));
  D.plans.forEach(p=>{const su=p.su,st=su&&su.mine==='yes'?'angemeldet':su&&su.mine==='no'?'abgemeldet':su&&su.open&&su.may?'Anmeldung offen':'';
    out.push({c:'plan',col:p.kind&&p.kind.color||'#1d7fd1',f:p.at,t:p.end??p.at+7200,tt:(p.kind?p.kind.name+': ':'')+p.title,sub:[p.loc,p.running?'läuft':'',st,su&&su.mine&&su.note?su.note:'',su&&su.open&&su.may&&su.until?'Anmeldeschluss '+fmtDT(su.until):'',p.sched?'':'nicht im Übungsplan'].filter(Boolean).join(' · '),
      // Öffnen nur für Übungsleiter (Planungen der Verwaltung); Anmelden direkt hier (ex/signup wie im Übungsplan der Einsatz-App)
      href:planner()?'#planungen':null,su:su&&su.open&&su.may?{id:p.id,mine:su.mine}:null,dash:1})});
  D.skills.forEach(k=>out.push({c:'skill',col:'#a78bfa',f:k.exp,t:k.exp,tt:'Ausbildung «'+k.name+'» läuft ab',sub:k.state==='exp'?'abgelaufen':'',href:'./#einstellungen'}));
  (D.checks||[]).forEach(k=>out.push({c:'chk',col:'#14b8a6',f:k.at,t:k.at,tt:'Kontrolle «'+k.name+'» · '+k.veh,sub:k.over?'überfällig':'',href:'#meine'})); // periodische Checklisten (Issue #248)
  const h=calF().hide;return out.filter(x=>!h.includes(x.c)).sort((a,b)=>a.f-b.f||a.c.localeCompare(b.c))}
const planner=()=>can('ex_plan');
// Einträge eines Tages mit Zeitangabe für diesen Tag
function calOn(items,d){const a=calTs(d),b=calTs(calAdd(d,1));return items.filter(x=>x.f<b&&(x.t>a||(x.t===x.f&&x.f>=a))).map(x=>({...x,tl:x.t===x.f?calHm(x.f):x.open?(x.f>=a?'ab '+calHm(x.f):'ganztags'):x.f<=a&&x.t>=b?'ganztags':(x.f<a?'bis '+calHm(x.t):x.t>b?'ab '+calHm(x.f):calHm(x.f)+'–'+calHm(x.t))}))}
const calEv=x=>`<span class="cev" style="border-color:${esc(x.col)};--c:${esc(x.col)}${x.dash?';border-left-style:dashed':''}" title="${esc(x.tl+' · '+x.tt+(x.sub?' · '+x.sub:''))}">${x.tl!=='ganztags'?esc(x.tl.replace(/–.*/,''))+' ':''}${esc(x.tt)}</span>`;
const calLi=x=>`<div class="cli" style="border-color:${esc(x.col)}${x.dash?';border-left-style:dashed':''}"><span class="t">${esc(x.tl)}</span><span style="flex:1"><b>${esc(x.tt)}</b>${x.sub?`<br><small class="mut">${esc(x.sub)}</small>`:''}</span>${x.su?`<span class="row" style="margin:0;flex:0 0 auto">${x.su.mine!=='yes'?`<button class="pri" data-csu="${x.su.id}" data-v="yes">Ich nehme teil</button>`:''}${x.su.mine!=='no'?`<button data-csu="${x.su.id}" data-v="no">Ich nehme nicht teil</button>`:''}${x.su.mine?`<button data-csu="${x.su.id}" data-v="">Zurückziehen</button>`:''}</span>`:''}${x.href?`<a class="btn" href="${esc(x.href)}">Öffnen</a>`:''}</div>`;
const calDN=d=>d.toLocaleDateString(LOC,{weekday:'long',day:'numeric',month:'long',year:'numeric'});
function calDraw(){const el=$('#sCal');if(!el||!CAL.data)return;const f=calF(),[s,e]=calRange(),items=calItems(),td=calDay(new Date()),mon=CAL.m.getMonth();
  const days=[];for(let d=s;d<e;d=calAdd(d,1))days.push(d);
  const inMon=days.filter(d=>d.getMonth()===mon);if(!CAL.sel||CAL.sel.getMonth()!==mon)CAL.sel=td.getMonth()===mon&&td.getFullYear()===CAL.m.getFullYear()?td:CAL.m;
  const grid=`<div class="calg">${WD.map(w=>`<div class="wh">${w}</div>`).join('')}${days.map(d=>{const its=calOn(items,d),k=+d;
    return `<div data-cd="${k}" class="${d.getMonth()!==mon?'o ':''}${k===+td?'td ':''}${k===+CAL.sel?'sel':''}" tabindex="0" aria-label="${esc(calDN(d))}: ${its.length} Einträge"><span class="dn">${d.getDate()}</span>${its.slice(0,4).map(calEv).join('')}${its.length>4?`<span class="cev more">+${its.length-4} weitere</span>`:''}</div>`}).join('')}</div>`;
  const dayL=d=>{const its=calOn(items,d);return `<h3>${esc(calDN(d))}</h3>${its.length?its.map(calLi).join(''):'<div class="mut">Keine Einträge.</div>'}`};
  const list=inMon.filter(d=>calOn(items,d).length).map(d=>`<div class="calday">${dayL(d)}</div>`).join('')||'<div class="mut">In diesem Monat gibt es keine Einträge.</div>';
  el.innerHTML=`<h2>Kalender</h2><div class="mut">Alle Termine an einem Ort: Abwesenheiten und regelmässige Einsatzzeiten${f.all&&can('avail')?' aller Personen':''}, ${can('stats')?'alle Einsätze':'deine Einsätze'}, geplante Übungen und Einsätze sowie ablaufende Ausbildungen. Erfassen und ändern im Profil der Einsatz-App${can('avail')?' bzw. unter <a href="#abwesenheiten">Abwesenheiten</a>':''}.</div>
    <div class="calbar"><button id="calP" aria-label="Vorheriger Monat">‹</button><h3>${esc(CAL.m.toLocaleDateString(LOC,{month:'long',year:'numeric'}))}</h3><button id="calN" aria-label="Nächster Monat">›</button><button id="calT">Heute</button><span class="sp"></span>
      <button id="calVm" aria-pressed="${f.view==='m'}">Monat</button><button id="calVl" aria-pressed="${f.view==='l'}">Liste</button>${can('avail')?`<select id="calA" aria-label="Personen"><option value="0">Nur ich</option><option value="1" ${f.all?'selected':''}>Alle Personen</option></select>`:''}</div>
    <div class="calf">${CAL_CATS.map(([k,l,c])=>`<label><input type="checkbox" data-cc="${k}" ${f.hide.includes(k)?'':'checked'}><i style="background:${c}"></i>${esc(l)}</label>`).join('')}</div>
    ${f.view==='m'?grid+`<div class="calday" id="calSel">${dayL(CAL.sel)}</div>`:list}`;
  const mv=n=>{CAL.m=new Date(CAL.m.getFullYear(),CAL.m.getMonth()+n,1);CAL.sel=null;calLoad()};
  $('#calP').onclick=()=>mv(-1);$('#calN').onclick=()=>mv(1);$('#calT').onclick=()=>{const t=new Date();CAL.m=new Date(t.getFullYear(),t.getMonth(),1);CAL.sel=calDay(t);calLoad()};
  $('#calVm').onclick=()=>{calFSet({...calF(),view:'m'});calDraw()};$('#calVl').onclick=()=>{calFSet({...calF(),view:'l'});calDraw()};
  if($('#calA'))$('#calA').onchange=e=>{calFSet({...calF(),all:+e.target.value});calLoad()};
  el.querySelectorAll('[data-cc]').forEach(c=>c.onchange=()=>{const g=calF(),k=c.dataset.cc;calFSet({...g,hide:c.checked?g.hide.filter(x=>x!==k):[...g.hide,k]});calDraw()});
  // Anmeldung zu geplanten Übungen (Issue #169) direkt im Kalender, mit optionaler Bemerkung wie in der Einsatz-App
  el.querySelectorAll('[data-csu]').forEach(b=>b.onclick=()=>{const v=b.dataset.v,go=note=>api('ex/signup',{id:+b.dataset.csu,status:v,note}).then(()=>{toast(v==='yes'?'Angemeldet':v==='no'?'Abgemeldet':'Antwort zurückgezogen','ok');return calLoad()}).catch(fail);
    if(!v)return go('');dlg(v==='yes'?'Ich nehme teil':'Ich nehme nicht teil','<label class="mut">Bemerkung (optional)<input id="suN" maxlength="200" placeholder="z. B. komme etwas später"></label>',d=>go($('#suN',d).value))});
  el.querySelectorAll('[data-cd]').forEach(c=>{const go=()=>{CAL.sel=new Date(+c.dataset.cd);if(CAL.sel.getMonth()!==mon){CAL.m=new Date(CAL.sel.getFullYear(),CAL.sel.getMonth(),1);calLoad()}else calDraw();setTimeout(()=>{const x=$('#calSel');x&&x.scrollIntoView({block:'nearest'})},30)};
    c.onclick=go;c.onkeydown=ev=>{if(ev.key==='Enter'||ev.key===' '){ev.preventDefault();go()}}})}
/* ---------- Ausbildungskontrolle (Issue #117) ---------- */
// Übersicht Personen × Fähigkeiten (Klick auf eine Zeile bzw. Zelle: Ausbildungen der Person), darunter der Katalog der Fähigkeiten; Filter gemerkt in sw_skf
async function loadSkills(){const el=$('#sSk');let c,m;try{[c,m]=await Promise.all([api('skills/cfg'),api('skills/matrix')])}catch(e){return secErr(el,'Ausbildung',e)}
  let f={q:'',bad:0,g:0};try{f={...f,...JSON.parse(localStorage.getItem('sw_skf')||'{}')}}catch(e){}
  const all=c.skills,gn=id=>(c.groups.find(g=>g.id===id)||{}).name||'?',cell=(u,k)=>(m.cells[u]||{})[k],mgs=m.groups||[];if(f.g&&!mgs.some(g=>g.id===f.g))f.g=0;
  // Filter Einsatzgruppe: nur ihre Mitglieder und die Fähigkeiten, die für mindestens eines gelten
  const gus=m.users.filter(u=>!f.g||(u.groups||[]).includes(f.g)),ks=f.g?m.skills.filter(k=>gus.some(u=>cell(u.id,k.id))):m.skills;
  const cnt={exp:0,warn:0,miss:0};gus.forEach(u=>ks.forEach(k=>{const x=cell(u.id,k.id);if(x&&cnt[x.state]!=null)cnt[x.state]++}));
  const bad=u=>ks.some(k=>{const x=cell(u.id,k.id);return x&&(x.state==='exp'||x.state==='warn'||x.state==='miss')});
  const short=ts=>new Date(ts*1000).toLocaleDateString(LOC,{day:'2-digit',month:'2-digit',year:'2-digit'});
  const matrix=()=>{const q=f.q.trim().toLowerCase(),us=gus.filter(u=>(!q||u.name.toLowerCase().includes(q))&&(!f.bad||bad(u)));
    if(f.g&&!gus.length)return'<div class="mut">Diese Einsatzgruppe hat keine aktiven Mitglieder.</div>';if(!ks.length)return`<div class="mut">${f.g?'Für diese Einsatzgruppe gilt keine Fähigkeit.':'Noch keine Fähigkeit eingerichtet.'}</div>`;if(!us.length)return'<div class="mut">Keine Person gefunden.</div>';
    return`<div class="tw"><table class="skmx"><thead><tr><th>Person</th>${ks.map(k=>`<th title="${esc(k.name+' – Gültigkeit '+skValid(k)+(k.req?' – Pflicht'+skReqTxt(k,gn):''))}">${esc(k.name)}${k.req?' ★':''}</th>`).join('')}</tr></thead><tbody>${us.map(u=>`<tr><th><a href="#" data-sku="${u.id}">${nmG(u.name,u.id)}</a></th>${ks.map(k=>{const x=cell(u.id,k.id);
      return x?`<td class="skc sk-${SK_ST[x.state][1]}" data-sku="${u.id}" title="${esc(k.name+(x.req?' (Pflicht)':'')+': '+SK_ST[x.state][0]+(x.exp?(x.state==='exp'?' seit ':' bis ')+skD(x.exp):''))}">${x.done?short(x.done):'–'}</td>`:'<td class="mut" title="Gilt nicht für diese Person">·</td>'}).join('')}</tr>`).join('')}</tbody></table></div>`};
  const kcard=(k,i,n)=>`<div class="inc grp${k.active?'':' off'}" style="--k:var(--line)"><div class="gh"><b>${esc(k.name)}</b>${k.cat?`<span class="mut">${esc(k.cat)}</span>`:''}${k.active?'':'<span class="mut">deaktiviert</span>'}
      <span class="ia"><button data-ske="${k.id}">Bearbeiten</button>${k.active?'<span class="bg">'+mvBtns('skm',k.id,i,n)+'</span>':''}<button class="sec" data-skr="${k.id}" title="Ohne Einträge löschen, sonst deaktivieren">Entfernen</button>${purgeB('skill',k.id)}</span></div>
      <div class="fl"><span>Gültigkeit ${esc(skValid(k))}</span>${k.exp!=='none'?`<span>Vorwarnung ${k.warn} Tage</span>`:''}${k.req?`<span class="on">Pflicht${esc(skReqTxt(k,gn))}</span>`:''}<span>${k.self?'Person erfasst selbst':'nur Verwaltung erfasst'}</span><span>${k.grp===null?'alle Personen':k.grp.length?'Gruppen: '+esc(k.grp.map(gn).join(', ')):'keine Gruppe'}</span></div>${k.descr?`<div class="mut" style="margin-top:.3rem">${esc(k.descr)}</div>`:''}</div>`;
  const act=all.filter(k=>k.active);
  el.innerHTML=`<h2>Ausbildung</h2><div class="mut">Ausbildungskontrolle: welche Fähigkeiten die Einsatzkräfte haben und bis wann sie gültig sind. Jede Person sieht ihre Ausbildungen im Profil der Einsatz-App und wird dort sowie im Menü gewarnt, wenn eine abläuft oder eine Pflicht-Ausbildung fehlt. Fähigkeiten, die die Person selbst erfassen darf, trägt sie dort selbst ein.</div>
    <h3>Übersicht</h3><div class="fl" style="margin-bottom:.4rem"><span class="skchip sk-exp">${cnt.exp} abgelaufen</span> <span class="skchip sk-warn">${cnt.warn} bald ablaufend</span> <span class="skchip sk-warn">${cnt.miss} Pflicht fehlt</span></div>
    <div class="row"><input id="skQ" type="search" placeholder="Person suchen" value="${esc(f.q)}" style="flex:1 1 12rem">${mgs.length?`<select id="skG" style="flex:0 1 14rem" aria-label="Einsatzgruppe"><option value="0">Alle Einsatzgruppen</option>${mgs.map(g=>`<option value="${g.id}" ${f.g===g.id?'selected':''}>${esc(g.name)}</option>`).join('')}</select>`:''}<label class="chk" style="flex:0 0 auto"><input type="checkbox" id="skB" ${f.bad?'checked':''}> nur mit Handlungsbedarf</label><button id="skCsv" style="flex:0 0 auto">CSV</button></div>
    <div id="skM">${matrix()}</div>
    <h3>Fähigkeiten</h3><div class="lbar"><button class="pri" id="skA">+ Neue Fähigkeit</button></div>
    ${all.length?act.map((k,i)=>kcard(k,i,act.length)).join('')+all.filter(k=>!k.active).map(k=>kcard(k,0,0)).join(''):'<div class="mut">Noch keine Fähigkeit. Beispiele: Rettungsschwimmer (24 Monate), Erste Hilfe (bis Ende des Folgejahres), Bootsführer (unbegrenzt).</div>'}`;
  const save=()=>{try{localStorage.setItem('sw_skf',JSON.stringify(f))}catch(e){}},bindM=()=>$('#skM').querySelectorAll('[data-sku]').forEach(b=>b.onclick=ev=>{ev.preventDefault();person(+b.dataset.sku)});
  $('#skQ').oninput=e=>{f.q=e.target.value;save();$('#skM').innerHTML=matrix();bindM()};$('#skB').onchange=e=>{f.bad=e.target.checked?1:0;save();$('#skM').innerHTML=matrix();bindM()};bindM();
  if($('#skG'))$('#skG').onchange=e=>{f.g=+e.target.value;save();loadSkills()}; // Gruppe ändert Spalten und Zähler
  $('#skCsv').onclick=()=>{const rows=[['Person',...ks.map(k=>k.name)]];gus.forEach(u=>rows.push([u.name,...ks.map(k=>{const x=cell(u.id,k.id);return x?SK_ST[x.state][0]+(x.done?' '+skD(x.done):'')+(x.exp?' (bis '+skD(x.exp)+')':''):''})]));
    saveBlob(new Blob(['﻿'+rows.map(r=>r.map(v=>'"'+String(v).replace(/"/g,'""')+'"').join(';')).join('\r\n')],{type:'text/csv;charset=utf-8'}),'ausbildung.csv')};
  // Ausbildungen einer Person: Liste wie im Profil, mit Erfassen und Entfernen; Änderungen laden Liste und Übersicht neu
  const person=async uid=>{const u=m.users.find(x=>x.id===uid);let d=dlg('Ausbildung – '+u.name,'<div id="skP" class="mut">Wird geladen …</div>',async()=>{},'Schliessen');d.querySelector('[data-x]').hidden=true;d.firstElementChild.classList.add('mid');
    const draw=async()=>{const p=$('#skP',d);try{const r=await api('me/skills&user='+uid);p.className='';p.innerHTML=skRows(r.items,true,me.id,uid);skBind(p,r.items,uid,u.name,()=>{draw();loadSkills()})}catch(e){p.textContent='Nicht verfügbar: '+e.message}};draw()};
  const edit=k=>{const g=c.groups.filter(x=>x.active||(k.grp||[]).includes(x.id));const d=dlg(k.id?'Fähigkeit bearbeiten':'Neue Fähigkeit',`<div class="jtwo"><label class="mut">Name<input id="kN" maxlength="120" value="${esc(k.name||'')}" placeholder="z. B. Rettungsschwimmer"></label><label class="mut">Kategorie (optional)<input id="kC" maxlength="80" value="${esc(k.cat||'')}" placeholder="z. B. Wasser"></label></div>
      <label class="mut">Beschreibung (optional)<textarea id="kD" maxlength="1000" rows="2">${esc(k.descr||'')}</textarea></label>
      <div class="jtwo"><label class="mut">Gültigkeit<select id="kE">${Object.entries(c.exp).map(([v,l])=>`<option value="${v}" ${(k.exp||'months')===v?'selected':''}>${esc(l)}</option>`).join('')}</select></label><label class="mut" id="kNl"><span id="kNt"></span><input id="kNn" type="number" min="1" max="240" value="${k.n??24}"></label></div>
      <label class="mut" id="kWl">Vorwarnung (Tage vor dem Ablauf)<input id="kW" type="number" min="0" max="730" value="${k.warn??30}"></label>
      <label class="chk"><input type="checkbox" id="kS" ${k.self!==0?'checked':''}> Person darf ihre Ausbildung selbst erfassen</label>
      <div class="mut">Gilt für</div><label class="chk"><input type="checkbox" id="kGa" ${k.grp==null?'checked':''}> alle Personen</label><div id="kGs" class="fl">${g.map(x=>`<label class="chk"><input type="checkbox" data-kg="${x.id}" ${(k.grp||[]).includes(x.id)?'checked':''}> ${esc(x.name)}</label>`).join('')||'<span class="mut">Keine Einsatzgruppen vorhanden.</span>'}</div>
      <label class="chk"><input type="checkbox" id="kR" ${k.req?'checked':''}> Pflicht: fehlt sie, wird die Person gewarnt</label>
      <div id="kRw" style="margin-left:1.4rem"><label class="chk"><input type="checkbox" id="kRa" ${k.req_grp==null?'checked':''}> für alle, für die sie gilt</label><div id="kRs" class="fl">${g.map(x=>`<label class="chk" data-krl="${x.id}"><input type="checkbox" data-krg="${x.id}" ${(k.req_grp||[]).includes(x.id)?'checked':''}> ${esc(x.name)}</label>`).join('')}</div></div>
      ${k.id?`<label class="chk"><input type="checkbox" id="kAc" ${k.active?'checked':''}> Aktiv</label>`:''}`,
    async d=>{await api('skill/save',{id:k.id||0,name:$('#kN',d).value,cat:$('#kC',d).value,descr:$('#kD',d).value,exp:$('#kE',d).value,n:+$('#kNn',d).value,warn:+$('#kW',d).value,self:$('#kS',d).checked?1:0,req:$('#kR',d).checked?1:0,req_grp:$('#kRa',d).checked?null:[...d.querySelectorAll('[data-krg]:checked')].filter(i=>!i.parentNode.hidden).map(i=>+i.dataset.krg),
      grp:$('#kGa',d).checked?null:[...d.querySelectorAll('[data-kg]:checked')].map(i=>+i.dataset.kg),active:$('#kAc',d)?($('#kAc',d).checked?1:0):1});toast('Gespeichert.','ok');loadSkills()});
    d.firstElementChild.classList.add("mid");const upd=()=>{const e=$('#kE',d).value,n=$('#kNn',d);$('#kNl',d).hidden=e==='none';$('#kWl',d).hidden=e==='none';$('#kNt',d).textContent=e==='year'?'Folgejahre (0 = Ende laufendes Jahr, 1 = Ende Folgejahr)':'Monate';n.min=e==='year'?0:1;n.max=e==='year'?20:240;$('#kGs',d).hidden=$('#kGa',d).checked;
      // Pflicht-Gruppen: nur Gruppen, für die die Fähigkeit gilt
      const ga=$('#kGa',d).checked,on=new Set([...d.querySelectorAll('[data-kg]:checked')].map(i=>+i.dataset.kg));d.querySelectorAll('[data-krl]').forEach(l=>l.hidden=!ga&&!on.has(+l.dataset.krl));
      $('#kRw',d).hidden=!$('#kR',d).checked||!g.length;$('#kRs',d).hidden=$('#kRa',d).checked};
    $('#kE',d).onchange=()=>{const e=$('#kE',d).value,n=$('#kNn',d);if(e==='year'&&+n.value>20)n.value=0;if(e==='months'&&+n.value<1)n.value=24;upd()};['#kGa','#kR','#kRa'].forEach(s=>$(s,d).onchange=upd);d.querySelectorAll('[data-kg]').forEach(i=>i.onchange=upd);upd()};
  $('#skA').onclick=()=>edit({});
  el.querySelectorAll('[data-ske]').forEach(b=>b.onclick=()=>edit(all.find(k=>k.id===+b.dataset.ske)));
  el.querySelectorAll('[data-skm]').forEach(b=>b.onclick=()=>api('skill/move',{id:+b.dataset.skm,dir:+b.dataset.d}).then(loadSkills).catch(fail));
  el.querySelectorAll('[data-skr]').forEach(b=>b.onclick=async()=>{const k=all.find(x=>x.id===+b.dataset.skr);if(await ask(`Fähigkeit «${k.name}» entfernen?\n\nOhne erfasste Ausbildungen wird sie gelöscht, sonst nur deaktiviert (die Einträge bleiben erhalten).`))api('skill/remove',{id:k.id}).then(r=>{toast(r.kept?'Deaktiviert, die Einträge bleiben.':'Gelöscht.','ok');loadSkills()}).catch(fail)})}
