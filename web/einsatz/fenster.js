// Einsatz-App: Seitenfenster Einsatzkräfte und Nachrichten, Externe, Markierungen (Issue #39). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Seitenfenster «Einsatzkräfte» (Zentrieren, Folgen; Zoom bleibt) und «Nachrichten» ---------- */
let followId=null,panel=null,msgSeen=0,msgFormKey=''; // panel: 'people' | 'res' | 'msgs' | 'pois' | 'hyd' | null
const activePeople=()=>st&&st.incident?st.participants.filter(p=>!p.left_at&&p.mode!=='declined'):[];
const narrow=()=>matchMedia('(max-width:759px)').matches; // Seitenfenster deckt dort die Karte ab
const ago=ts=>{const s=st.now-ts;return s<90?'gerade eben':s<5400?'vor '+Math.round(s/60)+' min':'vor '+Math.round(s/3600)+' h'};
function togglePanel(name,on){panel=(on===undefined?panel!==name:on)?name:(panel===name?null:panel);if(panel)toggleSheet(false);renderPeople();renderMsgs();renderPois();renderRes();renderHyd();renderDocs();renderPhotos();renderVx();renderCc();ccBan()}
// gruppiert nach Spezialrolle in der Reihenfolge der Verwaltung, Personen ohne Rolle zuletzt; innerhalb alphabetisch
const byRole=list=>[...roles.map(r=>({r,items:list.filter(p=>p.role_id==r.id)})),{r:null,items:list.filter(p=>!roles.some(r=>r.id==p.role_id))}]
  .filter(g=>g.items.length).map(g=>({r:g.r,items:g.items.sort((a,b)=>a.name.localeCompare(b.name,'de'))}));
// Partnerorganisationen eines gemeinsamen Einsatzes (Issue #60): in den Fenstern «Einsatzkräfte», «Markierungen» und «Rettlinge» je Organisation, nur lesend (Daten aus st.others mit joint)
const jParts=()=>((st&&st.incident&&st.others)||[]).filter(o=>o.joint);
const jName=o=>esc(o.org_name)+' · Partnerorganisation'+(o.host?' (auslösend)':'');
const jRow=(nm,sub,pts,t)=>`<div class="pp"><div class="nm">${esc(nm)}<small>${esc(sub)}</small></div>${pts&&pts.length?`<div class="pa"><button data-jz="${esc(JSON.stringify(pts))}" title="Auf der Karte zeigen">${t||'Zentrieren'}</button>${navBtn(pts[0][0],pts[0][1],nm)}</div>`:''}</div>`;
const jDown='<div class="mut" style="padding:.4rem 0">Die Partnerorganisation ist gerade nicht erreichbar.</div>';
document.addEventListener('click',e=>{const b=e.target.closest('[data-jz]');if(!b||!map)return;const p=JSON.parse(b.dataset.jz);stopFollow();if(p.length>1)map.fitBounds(p,{padding:[30,30]});else map.panTo(p[0]);if(narrow()&&panel)togglePanel(panel,false)});
// Einsatzkräfte und Externe der Partner als Personen mit Schlüssel jk (Folgen, Info, Navigation, Direktanruf wie bei den eigenen)
const jPplOf=o=>o.down?[]:[...(o.team||[]).map(p=>({...p,jk:'j'+o.k+':'+p.id,ok:o.k,org_name:o.org_name,pcfg:o.phone_cfg||null})),...(o.ext||[]).map(e=>({...e,ext:1,jk:'jx'+o.k+':'+e.id,ok:o.k,org_name:o.org_name}))];
const jPplAll=()=>jParts().flatMap(jPplOf);
const fid=v=>/^j/.test(v)?v:+v; // Folgen: eigene über user_id, Partner über jk
const pAny=id=>typeof id==='string'?jPplAll().find(p=>p.jk===id):activePeople().find(x=>x.user_id===id);
const jpRow=p=>{const has=p.lat!=null,f=followId===p.jk;
  return `<div class="pp">${mk(p)}<div class="nm">${esc(p.name)}<small>${esc([p.ext?'Extern':p.mode,p.ext?'':has?(p.loc_at?'Standort '+ago(p.loc_at):'Standort'):'kein Standort'].filter(Boolean).join(' · '))}</small>${telTxt(p)}${has&&fc(p.lat,p.lon)?`<small>${esc(fc(p.lat,p.lon))}</small>`:''}</div>${has||telBtn(p)?`<div class="pa">${has?`<button data-jz="${esc(JSON.stringify([[p.lat,p.lon]]))}" title="Auf der Karte zentrieren">Zentrieren</button>${p.ext?'':`<button data-f="${esc(p.jk)}" aria-pressed="${f}" title="Karte folgt dieser Person">${f?'Folgt':'Folgen'}</button>`}${pinfoBtn(p)}${navBtn(p.lat,p.lon,p.name)}`:''}${telBtn(p)}</div>`:''}</div>`};
function jPeople(){return jParts().map(o=>{const k='j:'+o.k,c=pplFold.has(k),ps=jPplOf(o),t=ps.filter(p=>!p.ext),x=ps.filter(p=>p.ext),rs=[...new Set(t.map(p=>p.role||''))].sort((a,b)=>!a-!b||a.localeCompare(b));
  const body=o.down?jDown:rs.map(r=>{const it=t.filter(p=>(p.role||'')===r);return`<div class="pg">${r?esc(r):'Ohne Spezialrolle'} (${it.length})</div>`+it.map(jpRow).join('')}).join('')
    +(x.length?`<div class="pg">Externe Einsatzkräfte (${x.length})</div>`+x.map(jpRow).join(''):'')||'<div class="mut" style="padding:.4rem 0">Noch niemand im Einsatz.</div>';
  return`<button class="pfold" data-pf="${esc(k)}" aria-expanded="${!c}"><span class="ar">${c?'▸':'▾'}</span>${jName(o)} (${o.down?'?':t.length+x.length})</button>`+(c?'':body)}).join('')}
function renderPeople(){const o=$('#people');if(!o)return;const inc=!!(st&&st.incident),on=panel==='people'&&(inc||vehBtn());o.hidden=!on;$('#bPeople').setAttribute('aria-expanded',on);
  const ap=activePeople(),n=ap.filter(p=>modeOf(p.mode).counts).length,c=$('#peopleCnt');c.hidden=!n;c.textContent=n; // Zähler am Knopf: alle im Einsatz mit zählender Einrückoption (Verwaltung, z. B. ohne Koordinator KP Rück)
  if(!on)return;
  if(!inc){$('#peopleList').innerHTML=vehFold();$('#peopleForm').hidden=true;return} // ohne Einsatz nur die Fahrzeuge
  const row=p=>{const has=p.lat!=null,f=followId===p.user_id;
    return `<div class="pp">${mk(p)}<div class="nm">${esc(p.name)}${p.user_id==me.id?' (du)':''}<small>${esc(modeOf(p.mode).name)} · ${has?'Standort '+ago(p.loc_at):'kein Standort'}</small>${stLine(p)}${vehOf(p)}${wtLine(p)}${telTxt(p)}${has&&fc(p.lat,p.lon)?`<small>${esc(fc(p.lat,p.lon))}</small>`:''}${has?etaS([p]):''}</div>${has||telBtn(p)||wtBtn(p)||stBtn(p)?`<div class="pa">${has?`<button data-c="${p.user_id}" title="Auf der Karte zentrieren">Zentrieren</button><button data-f="${p.user_id}" aria-pressed="${f}" title="Karte folgt dieser Person">${f?'Folgt':'Folgen'}</button>${pinfoBtn(p)}${navBtn(p.lat,p.lon,p.name)}`:''}${telBtn(p)}${stBtn(p)}${wtBtn(p)}</div>`:''}</div>`};
  // externe Einsatzkräfte: fester Standort, kein Folgen; bearbeiten und entfernen nur die Einsatzleitung
  const xrow=e=>`<div class="pp">${mk(e)}<div class="nm">${esc(e.name)}<small>Extern${e.descr?' · '+esc(e.descr):''}</small>${fc(e.lat,e.lon)?`<small>${esc(fc(e.lat,e.lon))}</small>`:''}${etaS([e])}</div><div class="pa"><button data-xc="${e.id}" title="Auf der Karte zentrieren">Zentrieren</button>${pinfoBtn(e)}${navBtn(e.lat,e.lon,e.name)}${st.can_manage?`<button data-xe="${e.id}" aria-label="${esc(e.name)} bearbeiten" title="Name, Beschreibung, Spezialrolle, Kürzel, Farbe und Standort ändern">✎</button><button data-xd="${e.id}" aria-label="${esc(e.name)} entfernen" title="Für alle entfernen">✕</button>`:''}</div></div>`;
  // zwei Gruppen (mit App / extern), je zusammenklappbar, darin nach Spezialrolle
  const stG=list=>byStatus(list).map(g=>`<div class="pg">${g.d?`<span style="color:${hexCol(g.d.color)||'#888'}">●</span> ${esc(g.d.name)}`:'Ohne Status'} (${g.items.length})</div>`+g.items.map(row).join('')).join(''); // Statusmeldungen (Issue #306)
  const roleGrp=list=>byRole(list).map(g=>`<div class="pg">${g.r?`<span style="color:${esc(g.r.color)}">●</span> ${esc(g.r.name)}`:'Ohne Spezialrolle'} (${g.items.length})</div>`+g.items.map(p=>p.ext?xrow(p):row(p)).join('')).join('');
  const xl=extList(),fold=(k,t,list,empty)=>{const c=pplFold.has(k);return `<button class="pfold" data-pf="${k}" aria-expanded="${!c}"><span class="ar">${c?'▸':'▾'}</span>${t} (${list.length})</button>`+(c?'':(k==='int'&&stGrp()?stG(list):roleGrp(list))||`<div class="mut" style="padding:.4rem 0">${empty}</div>`)};
  $('#peopleList').innerHTML=(stOn()?`<div class="stsum"><span>${esc(stSum())}</span><button data-stgrp title="Liste nach Status oder nach Spezialrolle gruppieren">${stGrp()?'Nach Rolle':'Nach Status'}</button></div>`:'')+fold('int','Einsatzkräfte mit App',ap,'Noch niemand im Einsatz.')+(feat('ext')&&(xl.length||st.can_manage)?fold('ext','Externe Einsatzkräfte',xl,'Keine erfasst.'):'')+jPeople()+vehFold();
  $('#peopleForm').hidden=!(st.can_manage&&feat('ext'))}
// zugeklappte Gruppen im Fenster «Einsatzkräfte», pro Gerät gemerkt (localStorage sw_pplfold)
const pplFold=(()=>{try{return new Set(JSON.parse(localStorage.getItem('sw_pplfold')||'[]'))}catch(e){return new Set()}})();
function setPplFold(k){pplFold.has(k)?pplFold.delete(k):pplFold.add(k);try{localStorage.setItem('sw_pplfold',JSON.stringify([...pplFold]))}catch(e){}renderPeople()}
function centerOn(id){const p=activePeople().find(x=>x.user_id===id);if(!p||p.lat==null)return;stopFollow();map.panTo([p.lat,p.lon]);if(narrow())togglePanel('people',false)}
/* ---------- Externe Einsatzkräfte (Issue #39): ohne App-Konto, fester Standort, erfasst von der Einsatzleitung ---------- */
// Spezialrolle wie bei Personen; Rollen mit «Posten» begrenzen das Suchgebiet.
// Erfassen: «+» öffnet die Vorlagen (Verwaltung: ext_templates, von Hand im Einsatz erfasste: ext_inc_templates, nur für can_manage),
// ein Klick auf eine Vorlage, danach den Standort auf der Karte antippen. Von Hand erfasste (manual) stehen danach für den Rest des Einsatzes als Vorlage bereit.
const extList=()=>st&&st.incident?(st.externals||[]).map(e=>({...e,ext:1})):[];
const extOf=id=>extList().find(x=>x.id===id);
const extGo=()=>{togglePanel('people',true);return poll()};
const extPlace=body=>setTimeout(()=>pickPoint(`Tippe auf die Karte, um «${body.name}» zu setzen.`).then(q=>api('incident/external/save',{...body,lat:+q.lat.toFixed(7),lon:+q.lng.toFixed(7)})).then(extGo).catch(fail),0);
function addExt(){const a=(st&&st.ext_templates)||[],b=(st&&st.ext_inc_templates)||[];if(!a.length&&!b.length)return editExt(0);
  const rn=t=>{const r=roles.find(r=>r.id==t.role_id);return r?esc(r.name):'Ohne Spezialrolle'};
  const it=(t,k)=>`<div class="xt">${mk({...t,ext:1})}<button data-t="${k}">${esc(t.name)}<small>${rn(t)}${t.lat!=null?' · mit Standort'+fcs(t.lat,t.lon,' '):''}</small></button>${t.lat!=null?`<button data-t="${k}" data-m title="Standort stattdessen auf der Karte wählen">Karte</button>`:''}</div>`;
  const d=dlg('Externe Einsatzkraft erfassen',`<div class="mut">Vorlage antippen, danach den Standort auf der Karte wählen. Vorlagen mit Standort werden direkt dort gesetzt.</div><div class="xtl">`
    +(a.length?`<div class="pg">Vorlagen</div>`+a.map((t,i)=>it(t,'a'+i)).join(''):'')+(b.length?`<div class="pg">In diesem Einsatz erfasst</div>`+b.map((t,i)=>it(t,'b'+i)).join(''):'')+'</div>',
    async()=>{setTimeout(()=>editExt(0),0)},'Neu ohne Vorlage');
  $('.xtl',d).onclick=async e=>{const k=e.target.closest('[data-t]');if(!k)return;const t=(k.dataset.t[0]==='a'?a:b)[+k.dataset.t.slice(1)];d.remove();
    const body={name:t.name,descr:t.descr||'',role_id:t.role_id||null,abbr:t.abbr||'',color:t.color||''};
    if(t.lat!=null&&k.dataset.m===undefined)return api('incident/external/save',{...body,lat:t.lat,lon:t.lon}).then(extGo).catch(fail);extPlace(body)}}
function editExt(id){const e=extOf(id)||{name:'',descr:'',role_id:null};
  const d=dlg(id?'Externe Einsatzkraft bearbeiten':'Externe Einsatzkraft erfassen',`<label class="mut">Name<input id="xN" maxlength="80" placeholder="z. B. Feuerwehr, Posten Brücke" value="${esc(e.name)}"></label><label class="mut">Beschreibung (Organisation, Funkkanal, Telefon …)<textarea id="xD" rows="3" maxlength="500">${esc(e.descr||'')}</textarea></label><label class="mut">Spezialrolle${roleSel('',e.role_id,'id="xR"')}</label><div class="mut">Mit einer Posten-Rolle endet das Suchgebiet an diesem Standort.</div>${extStyleFields(e)}`
    +`<label class="row" style="align-items:center"><input type="checkbox" id="xP" style="flex:0 0 auto" ${id?'':'checked disabled'}> <span>${id?'Standort neu auf der Karte setzen':'Standort auf der Karte setzen'}</span></label><div class="mut" id="xI">${id?esc(fcs(e.lat,e.lon,'Standort ')):'Danach den Standort auf der Karte antippen.'}</div>`,
    async d=>{const name=$('#xN',d).value.trim(),descr=$('#xD',d).value.trim(),role_id=+$('#xR',d).value||null,pick=$('#xP',d).checked;if(!name)throw new Error('Bitte einen Namen eingeben.');
      const body={id:id||undefined,name,descr,role_id,...extStyleVal(d)};
      if(id){await api('incident/external/save',body);await extGo();if(pick)extPlace(body);return}
      extPlace({...body,manual:1})},id?'Speichern':'Weiter');extStyleBind(d)}
document.addEventListener('click',async e=>{const b=e.target.closest('[data-xc],[data-xe],[data-xd]');if(!b)return;const d=b.dataset,id=+(d.xc||d.xe||d.xd),x=extOf(id);
  if(d.xe!==undefined)return id?editExt(id):addExt();if(!x)return;
  if(d.xc){stopFollow();map.panTo([x.lat,x.lon]);if(narrow())togglePanel('people',false);return}
  if(d.xd&&await ask(`Externe Einsatzkraft «${x.name}» für alle entfernen?`))api('incident/external/remove',{id}).then(poll).catch(fail)});
function toggleFollow(id){if(followId===id)return stopFollow();followId=id;endAuto();followNow();if(narrow())togglePanel('people',false);else renderPeople()}
const msgIds=m=>{try{return(JSON.parse(m.recipients)||[]).map(Number)}catch(e){return[]}};
const msgForMe=m=>!m.recipients||msgIds(m).includes(me.id); // Benachrichtigung nur für markierte Empfänger
const msgTo=m=>!m.recipients?'alle':msgIds(m).map(id=>id===me.id?'dich':((st.participants||[]).find(p=>p.user_id===id)||{name:'?'}).name).join(', ');
// Nachrichten: Verlauf (älteste oben) und Senden, sofern die Rolle es darf (st.can_message, vom Server); Zähler für Ungelesenes am Knopf
function renderMsgs(){const o=$('#msgs');if(!o)return;const on=panel==='msgs'&&!!(st&&st.incident),ms=msgData;o.hidden=!on;$('#bMsg').setAttribute('aria-expanded',on);
  const key='sw_msgseen_'+(st&&st.incident?st.incident.id:0);
  if(!msgSeen)try{msgSeen=+localStorage.getItem(key)||0}catch(e){}
  if(on&&ms.length&&ms[ms.length-1].id>msgSeen){msgSeen=ms[ms.length-1].id;try{localStorage.setItem(key,msgSeen)}catch(e){}}
  const unread=ms.filter(m=>m.id>msgSeen&&m.from_user!=me.id).length,c=$('#msgCnt');c.hidden=!unread;c.textContent=unread;updFold();
  if(!on)return;
  const L=$('#msgList'),atEnd=L.scrollHeight-L.scrollTop-L.clientHeight<30,joined=!!(st.me&&!st.me.left_at&&st.me.mode!=='declined')||!!st.ex_lead; // Übungsleitung sendet ohne Teilnahme
  const marked=new Set((st.msg_marks||[]).map(x=>x.id));
  L.innerHTML=ms.map(m=>`<div class="mg${m.recipients&&msgForMe(m)?' tome':''}"><b>${m.from_user==me.id?'Du':esc(m.from_name)}</b> ${esc(m.text)}<span class="t">${fmtT(m.created)} · an ${esc(msgTo(m))}</span>`
    +(m.lat!=null?`<button class="lk" data-goto="${m.lat},${m.lon}" title="Standort beim Senden auf der Karte zeigen">📍 Standort${esc(fcs(m.lat,m.lon,' '))}</button>`:'')
    +(marked.has(m.id)?`<button class="lk" data-goto="${m.mark_lat},${m.mark_lon}" title="Kartenmarkierung zeigen">✉ Markierung${esc(fcs(m.mark_lat,m.mark_lon,' '))}</button>${navBtn(m.mark_lat,m.mark_lon,'Markierung von '+m.from_name)}${canUnmark(m)?`<button class="lk" data-mm="${m.id}">Markierung entfernen</button>`:''}`:'')+'</div>').join('')
    ||`<div class="mut" style="padding:.6rem 0">${st.can_read_messages?'Noch keine Nachrichten.':'Nachrichten sehen nur Personen, die den Einsatz angenommen haben.'}</div>`;
  if(atEnd)L.scrollTop=L.scrollHeight;
  // Formular nur neu aufbauen, wenn sich Berechtigung oder Empfänger ändern; neue Empfänger erst nach der Eingabe,
  // eine geänderte Berechtigung sofort (Senden ginge ohnehin nicht mehr)
  const others=activePeople().filter(p=>p.user_id!=me.id),perm=joined+'|'+st.can_message,fk=perm+'|'+others.map(p=>p.user_id+':'+p.role_id).join(),f=$('#msgForm');
  if(fk===msgFormKey||(msgFormKey.startsWith(perm+'|')&&f.contains(document.activeElement)))return;
  const keepTxt=$('#mt')?$('#mt').value:'',keepTo=$('#mto')?[...$('#mto').selectedOptions].map(x=>x.value):[],keepMark=!!($('#mmark')&&$('#mmark').checked);msgFormKey=fk;
  if(!joined||!st.can_message){f.innerHTML=`<div class="mut">${joined?'Deine Rolle darf keine Nachrichten senden.':'Zum Senden zuerst den Einsatz annehmen.'}</div>`;return}
  f.innerHTML=`<select id="mto" multiple size="4" aria-label="Empfänger (keine Auswahl = alle)">${byRole(others).map(g=>`<optgroup label="${esc(g.r?g.r.name:'Ohne Spezialrolle')}">${g.items.map(p=>`<option value="${p.user_id}" ${keepTo.includes(String(p.user_id))?'selected':''}>${esc(p.name)}</option>`).join('')}</optgroup>`).join('')}</select>
    <div class="mut">Benachrichtigt werden die ausgewählten Personen (keine Auswahl = alle). Lesen können alle im Einsatz.</div>
    <label class="row" style="align-items:center;margin:0"><input type="checkbox" id="mmark" ${keepMark?'checked':''}><span>Als Markierung auf der Karte (am eigenen Standort, sonst Punkt wählen)</span></label>
    <div class="row"><input id="mt" placeholder="Nachricht" aria-label="Nachricht" style="flex:3"><button class="pri" id="bSend">Senden</button></div>`;
  $('#mt').value=keepTxt;
  // Markierung: am eigenen Standort (falls geteilt und bekannt), sonst Punkt auf der Karte antippen
  const send=async()=>{const t=$('#mt').value.trim();if(!t)return;const body={text:t,to:[...$('#mto').selectedOptions].map(x=>+x.value)},picked=$('#mmark').checked;
    if(picked){const p=shares(st.me.mode)?(lastPos||(st.me.lat!=null?{lat:st.me.lat,lon:st.me.lon}:null)):null;
      const q=p?{lat:p.lat,lng:p.lon}:await pickPoint('Tippe auf die Karte, um die Markierung zur Nachricht zu setzen.');Object.assign(body,{mark:1,mark_lat:q.lat,mark_lon:q.lng})}
    api('incident/message',body).then(()=>{if($('#mt'))$('#mt').value='';if($('#mmark'))$('#mmark').checked=false;if($('#mto'))[...$('#mto').options].forEach(x=>x.selected=false);if(picked&&panel!=='msgs')togglePanel('msgs',true);poll()}).catch(fail)};
  $('#bSend').onclick=send;$('#mt').onkeydown=e=>{if(e.key==='Enter')send()}}
// bei jeder Aktualisierung: Karte auf die gefolgte Person schieben; verlässt sie den Einsatz, endet das Folgen
function followNow(){if(followId==null)return updateFollowChip();const p=pAny(followId);if(!p)return stopFollow();
  if(p.lat!=null)map.panTo([p.lat,p.lon]);updateFollowChip()}
function stopFollow(){followId=null;endAuto();updateFollowChip();renderPeople()}
function updateFollowChip(){const c=$('#followChip');if(!c)return;const p=followId!=null&&pAny(followId),a=autoView&&!!(st&&st.incident);c.hidden=!p&&!a;
  if(p)c.firstChild.textContent='Folgt: '+p.name+(p.org_name?' ('+p.org_name+')':'')+(p.lat==null?' (kein Standort)':'');else if(a)c.firstChild.textContent='Auto-Übersicht';$('#bUnfollow').setAttribute('aria-label',a&&!p?'Auto-Übersicht beenden':'Folgen beenden')}
/* ---------- Markierungen und Bereiche der Einsatzleitung (Kartenknopf «Markierungen») ---------- */
// für alle sichtbar; ein-/ausblenden pro Gerät und Einsatz (localStorage sw_poihide_<id>, gespeichert werden nur die ausgeblendeten, Neues ist also immer sichtbar)
const POI_COLORS=[['#ff9f1c','Orange'],['#ff4d2e','Rot'],['#ffd23f','Gelb'],['#35c27a','Grün'],['#1d7fd1','Blau'],['#c78cff','Violett']];
let poiLayer=null,poiKey='',poiHide=new Set(),poiHideInc=null;
function poiHideLoad(){const id=st&&st.incident?st.incident.id:0;if(poiHideInc===id)return;poiHideInc=id;try{poiHide=new Set(JSON.parse(localStorage.getItem('sw_poihide_'+id)||'[]'))}catch(e){poiHide=new Set()}}
function setPoiHidden(ids,hide){poiHideLoad();ids.forEach(id=>hide?poiHide.add(id):poiHide.delete(id));try{localStorage.setItem('sw_poihide_'+poiHideInc,JSON.stringify([...poiHide]))}catch(e){}drawPois();renderPois()}
const haOf=pts=>{const k=111320*Math.cos(pts[0][0]*Math.PI/180);let a=0;pts.forEach((p,j)=>{const q=pts[(j+1)%pts.length];a+=p[1]*k*q[0]*111320-q[1]*k*p[0]*111320});return Math.abs(a)/2/1e4};
const poiPt=p=>p.kind==='area'?L.latLngBounds(p.pts).getCenter():p.kind==='line'?lineMidLL(p.pts):{lat:p.pts[0][0],lng:p.pts[0][1]}; // Bereich: Mitte, Linie: halbe Länge
const poiInfo=p=>{const a=p.kind==='area',c=poiPt(p);
  return (a?'Bereich, ca. '+haOf(p.pts).toFixed(1)+' ha'+fcs(c.lat,c.lng,' · Mitte '):p.kind==='line'?'Linie, ca. '+kmTxt(lineKm(p.pts))+' km'+fcs(c.lat,c.lng,' · Mitte '):'Markierung'+fcs(c.lat,c.lng))+' · '+(p.by_name||'')+' · '+fmtT(p.created)};
// Navigation (Issue #79, Funktion «nav»): Ziel an eine Navigations-App übergeben. Ohne label nur das Symbol (für enge Listen).
const navBtn=(lat,lon,name,label)=>feat('nav')&&lat!=null&&lon!=null?`<button class="nav" data-nav="${(+lat).toFixed(6)},${(+lon).toFixed(6)}" data-nn="${esc(name)}" title="Mit einer Navigations-App hinfahren"${label?'':` aria-label="Zu ${esc(name)} navigieren"`}>🧭${label?' '+esc(label):''}</button>`:'';
// Apps: in der Verwaltung ein-/ausschaltbar mit Standard (me.nav_apps, me.nav_default), pro Person in den Einstellungen (me.nav_app)
const ANDROID=/Android/i.test(navigator.userAgent),NAV_APPS={google:'Google Maps',apple:'Apple Karten',waze:'Waze',geo:'Andere App (Auswahl)'};
const navOk=k=>(me&&me.nav_apps||['google']).includes(k)&&!(k==='apple'&&ANDROID)&&!(k==='geo'&&!ANDROID); // Apple Karten nicht unter Android, geo: nur dort
const navApp=()=>[me&&me.nav_app,me&&me.nav_default,...(me&&me.nav_apps||[])].find(k=>k&&navOk(k))||'google';
const navUrl=(k,ll,q)=>({apple:`https://maps.apple.com/?daddr=${ll}&q=${q}`,waze:`https://waze.com/ul?ll=${ll}&navigate=yes`,geo:`geo:${ll}?q=${ll}(${q})`}[k]||`https://www.google.com/maps/dir/?api=1&destination=${ll}`);
// Knopf 🧭: Ziel ohne Auswahl direkt an die App übergeben (muss im Klick laufen, sonst blockiert der Browser)
function navGo(lat,lon,name){stNav(lat,lon,name); // Ziel für die Statusmeldungen (Issue #306)
  const ll=(+lat).toFixed(6)+','+(+lon).toFixed(6),u=navUrl(navApp(),ll,encodeURIComponent(name||'Ziel'));
  if(u.startsWith('geo:')){location.href=u;return}
  const a=document.createElement('a');a.href=u;a.target='_blank';a.rel='noopener';document.body.appendChild(a);a.click();a.remove()}
// Marker ohne Popup (Einsatzkräfte, PLS, alte Rettlings-Markierungen): Antippen fragt kurz nach, damit ein versehentlicher Tipp nicht die App öffnet
const navOn=(m,lat,lon,name)=>m.on('click',()=>{if(feat('nav')&&!document.body.classList.contains('picking'))navTo(lat,lon,name)});
function navTo(lat,lon,name){lat=(+lat).toFixed(6);lon=(+lon).toFixed(6);
  dlg('Navigieren',`<div><b>${esc(name)}</b><div class="mut">${esc(fc(lat,lon)||'')}${fc(lat,lon)?' · ':''}WGS84 ${lat},${lon}</div></div>`,()=>navGo(lat,lon,name),'🧭 Mit '+NAV_APPS[navApp()]+' navigieren','Abbrechen')}
