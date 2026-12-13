// Einsatz-App: Parallele Einsätze und Partnerorganisationen (Issue #60, #167). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Parallele Einsätze (Issue #167) ---------- */
// Der Server liefert incidents (alle laufenden, die man sehen darf), others (Lage der übrigen für die Karte) und my_inc (eigene Teilnahme).
// INC_SEL (common.js) wählt den angezeigten Einsatz (sw_incsel, ?inc= beim Öffnen über eine Meldung). Man nimmt höchstens an einem teil.
try{INC_SEL=+(new URLSearchParams(location.search).get('inc')||localStorage.getItem('sw_incsel')||0)||0}catch(e){}
let incPrev=null;
function setSel(id){INC_SEL=id||0;try{localStorage.setItem('sw_incsel',String(INC_SEL))}catch(e){}secReset=true;menuTab='main';return poll()}
// Alarme und Ende der übrigen Einsätze melden (der angezeigte wie bisher im Polling); true = neu alarmiert, Anzeige gewechselt
function incWatch(nx){const IL=nx.incidents;if(!IL)return false;const cur=nx.incident?nx.incident.id:0;let sw=false;
  if(cur&&INC_SEL!==cur){INC_SEL=cur;try{localStorage.setItem('sw_incsel',String(cur))}catch(e){}}
  IL.forEach(x=>{if(x.id!==cur&&x.alarm&&!x.joined&&notify(x.kind_name.toUpperCase(),x.message,'i:'+x.id,x.level)&&!nx.my_inc&&!(nx.me&&!nx.me.left_at)){INC_SEL=x.id;sw=true}});
  if(incPrev)incPrev.forEach(x=>{if(IL.some(y=>y.id===x.id)||x.id===cur||(!nx.incident&&st&&st.incident&&st.incident.id===x.id))return;
    incNotesClose(x.id);if(x.alarm||x.mine)notify(x.kind_name.toUpperCase()+' BEENDET',x.kind_name+' beendet.','e:'+x.id,x.end_level||'normal')});
  incPrev=IL;if(sw){try{localStorage.setItem('sw_incsel',String(INC_SEL))}catch(e){}secReset=true}return sw}
// Menü: Auswahl, sobald mehr als ein Einsatz läuft
/* ---------- Gemeinsamer Einsatz mit Partnerorganisationen (Issue #60): je Organisation ein eigener, verknüpfter Einsatz ---------- */
// gemeinsamer Nachrichtenkanal: Stand jMsgs/jLast je gemeinsamem Einsatz (jId), inkrementell über den Parameter jm
let jMsgs=[],jLast=0,jId=null;
function jointMerge(nx){const j=nx.joint;if(!j){jMsgs=[];jLast=0;jId=null;return}if(j.id!==jId){jId=j.id;jMsgs=[];jLast=0}
  (j.msgs||[]).forEach(m=>{if(m.id>jLast){jLast=m.id;jMsgs.push(m)}});if(jMsgs.length>300)jMsgs=jMsgs.slice(-300)}
const jmQ=()=>jId!=null?'&jm='+jLast:'';
function jointCard(){const j=st&&st.joint;if(!j)return'';const ps=j.partners||[];
  const row=p=>`<div class="mli"><span><b>${esc(p.name)}</b><small class="mut"> · ${p.host?'hat ausgelöst':'verknüpft'}${p.kind_name?' · '+esc(p.kind_name):''}${p.down?' · <b>nicht erreichbar</b>':p.ended?' · beendet':''}</small></span></div>`;
  const vc=VX.conf&&VX.conf.ch==='j';
  return mcard('Gemeinsamer Einsatz',`<div class="mut">${j.host?'Deine Organisation hat diesen Einsatz ausgelöst.':'Ausgelöst von einer Partnerorganisation.'} Jede Organisation führt ihren eigenen Einsatz mit eigenen Einstellungen; ihre Lage steht auf der Karte (Fenster «Ansicht», «Weitere Einsätze»).</div>${ps.map(row).join('')}
    ${j.conf?`<div class="mbtns"><button id="bJConf">${vc?'Gemeinsame Konferenz verlassen':'Der gemeinsamen Konferenz beitreten'}</button></div>`:''}
    ${j.msg?`<h5>Gemeinsamer Kanal</h5><div class="jmsgs">${jMsgs.slice(-30).map(m=>`<div class="msg"><span class="mut">${fmtT(m.at)}</span> <b>${esc(m.name)}</b> <small class="mut">${esc(m.org_name||'')}</small> ${esc(m.text)}</div>`).join('')||'<div class="mut">Noch keine Nachrichten. Gemeinsame Nachrichten gehen ohne Benachrichtigung an alle beteiligten Organisationen und stehen in deren Einsatzlog.</div>'}</div>
      ${j.can_msg&&!j.ended?'<div class="row"><input id="jmT" maxlength="2000" placeholder="Nachricht an alle Organisationen" autocomplete="off"><button id="bJm">Senden</button></div>':''}`:'<div class="mut">Einen gemeinsamen Kanal gibt es nur, wenn alle Organisationen die Funktion «Nachrichten» eingeschaltet haben.</div>'}`)}
function bindJoint(s){const t=$('#jmT',s),b=$('#bJm',s);if(b){const go=()=>{const v=t.value.trim();if(!v)return;b.disabled=true;api('incident/jmsg',{text:v}).then(()=>{t.value='';t.blur();return poll()}).catch(fail).finally(()=>b.disabled=false)};b.onclick=go;t.onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();go()}}}
  const c=$('#bJConf',s);if(c)c.onclick=()=>{if(VX.conf&&VX.conf.ch==='j')vxConfLeave();else vxConfJoin('j')}}
function incSwitch(){const IL=(st&&st.incidents)||[];if(IL.length<2)return'';const cur=st.incident&&st.incident.id;
  return mcard(`Laufende Einsätze (${IL.length})`,IL.map(x=>`<div class="mli${x.id===cur?' cur':''}"><span>${kindBadge(x)} ${esc(x.message||'–')}<small class="mut"> · ${esc(fmtDT(x.alarm_at))}${x.mine?' · du nimmst teil':x.ex_lead?' · Übungsleitung':x.alarm&&!x.joined?' · <b>alarmiert</b>':''}</small></span>${x.id===cur?'<span class="mut" style="white-space:nowrap">angezeigt</span>':`<button data-isw="${x.id}">Anzeigen</button>`}</div>`).join(''))}
// Menü im Einsatz: weiteren Einsatz bzw. eine Planung starten (läuft parallel)
const XPKS=['Übung','Sekundäreinsatz, ohne Alarm','Freies Ereignis'];
function startMore(){if(!st||!st.incident||DEMO)return'';const ka=kindsNow().filter(k=>k.can),xp=st.start_plans||[];if(!ka.length&&!xp.length)return'';
  return mcard('Weiteren Einsatz starten',`<div class="mut">Läuft parallel zu den übrigen Einsätzen. Teilnehmen kann man nur an einem Einsatz gleichzeitig.</div>${ka.length?`<div class="mbtns">${ka.map(k=>`<button data-nk="${k.id}">${esc(k.name)} starten</button>`).join('')}</div>`:''}${xp.map(p=>`<div class="mli"><span>${esc(p.title)}<small class="mut"> · ${XPKS[p.sec||0]}${p.at?' · '+esc(fmtDT(p.at)):''}</small></span><button data-xs="${p.id}">Starten</button></div>`).join('')}`)}
function bindStartMore(s){s.querySelectorAll('#mtp-main [data-nk]').forEach(b=>b.onclick=()=>newView(+b.dataset.nk));
  s.querySelectorAll('#mtp-main [data-xs]').forEach(b=>b.onclick=async()=>{const p=(st.start_plans||[]).find(x=>x.id===+b.dataset.xs);if(p&&await ask(p.sec===1?`Sekundäreinsatz «${p.title}» jetzt starten? Niemand wird alarmiert.`:`«${p.title}» jetzt starten? ${p.invited?'Die aufgebotenen Personen werden':'Alle werden'} gemäss Alarmstufe alarmiert.`))api('ex/start',{id:p.id}).then(r=>setSel(r&&r.id)).catch(fail)})}
document.addEventListener('click',e=>{const b=e.target.closest('[data-isw]');if(!b)return;if(map)map.closePopup();setSel(+b.dataset.isw)});
// Karte: Lage der übrigen Einsätze, je Einsatz ein-/ausblendbar (Fenster «Ansicht», ausgeblendete in sw_othhide)
let othKey='';
const othHide=()=>{try{return JSON.parse(localStorage.getItem('sw_othhide')||'[]')}catch(e){return[]}};
const othK=o=>o.k||o.id; // Partner eines gemeinsamen Einsatzes: Schlüssel o<Org>-<Einsatz>
const othInfo=(o,IL)=>o.joint?{kind_name:o.kind_name,kind_color:o.kind_color,message:o.message,org:o.org_name}:IL.find(y=>y.id===o.id)||{};
function othSet(id,on){const h=othHide().filter(x=>x!==id);if(!on)h.push(id);try{localStorage.setItem('sw_othhide',JSON.stringify(h))}catch(e){}othKey='';drawOthers()}
function othView(){const O=(st&&st.incident&&st.others)||[],IL=st&&st.incidents||[],h=othHide();if(!O.length)return'';
  return'<h4>Weitere Einsätze</h4>'+O.map(o=>{const x=othInfo(o,IL),k=othK(o);return`<label><input type="checkbox" data-vo="${esc(k)}" ${h.includes(k)?'':'checked'}> ${x.org?`<b>${esc(x.org)}</b> `:''}${kindBadge(x)} ${esc(x.message||'')}${o.down?' <small class="mut">(nicht erreichbar)</small>':''}</label>`}).join('')}
function drawOthers(){if(!map)return;const O=(st&&st.incident&&st.others)||[],h=othHide(),k=JSON.stringify([O,h,st&&st.incidents]);if(k===othKey)return;othKey=k;
  if(layers.oth){map.removeLayer(layers.oth);layers.oth=null}if(!O.length)return;const IL=st.incidents||[],ms=[];
  const ini=n=>String(n||'?').split(/\s+/).map(w=>w[0]).join('').slice(0,3).toUpperCase();
  O.forEach(o=>{if(h.includes(othK(o))||o.down)return;const x=othInfo(o,IL),c=x.kind_color||'#888',nm=(x.org?x.org+' · ':'')+(x.kind_name||'Einsatz')+(x.message?': '+x.message:'');
    const pop=t=>`<b>${esc(t)}</b><div class="mut">${esc(nm)}</div>${o.joint?'<div class="mut">Partnerorganisation (eigener verknüpfter Einsatz)</div>':`<div class="mbtns"><button data-isw="${o.id}">Diesen Einsatz anzeigen</button></div>`}`;
    const mk=(ll,html,t,sz)=>ms.push(L.marker(ll,{icon:L.divIcon({className:'',html,iconSize:sz||[22,22],iconAnchor:[(sz||[22])[0]/2,(sz||[22,22])[1]/2]}),opacity:1}).bindTooltip(esc(t+' · '+nm)).bindPopup(pop(t)));
    const chip=(t,sq)=>`<div class="othp${sq?' sq':''}" style="border-color:${esc(c)}">${esc(t)}</div>`;
    (o.pls||[]).forEach(p=>mk([p.lat,p.lon],`<div class="pls oth" style="background:${esc(c)}"></div>`,'PLS'));
    (o.pois||[]).forEach(p=>{if(p.kind==='area')ms.push(L.polygon(p.pts,{color:c,weight:2,dashArray:'4 4',fillOpacity:.06}).bindTooltip(esc(p.name+' · '+nm)).bindPopup(pop(p.name)));
      else if(p.kind==='line')ms.push(L.polyline(p.pts,{color:c,weight:3,dashArray:'4 6',opacity:.7}).bindTooltip(esc(p.name+' · '+nm)).bindPopup(pop(p.name)));
      else if(p.pts[0])mk(p.pts[0],chip('⚑'),p.name||p.sym_name||'Markierung')});
    (o.res||[]).forEach(r=>mk([r.lat,r.lon],chip(r.rescued?'✓':'R'),'Rettling '+r.name));
    // Partner (Issue #60): Antippen wie bei den eigenen Einsatzkräften (Infofenster bzw. Navigation)
    const pk=(ll,html,t,k)=>{if(!o.joint)return mk(ll,html,t);ms.push(L.marker(ll,{icon:L.divIcon({className:'',html,iconSize:[22,22],iconAnchor:[11,11]})}).bindTooltip(esc(t+' · '+nm)).on('click',()=>{if(document.body.classList.contains('picking'))return;const p=pByK(k);
      if(p&&feat('pinfo'))pinfoOpen([p]);else if(feat('nav'))navTo(ll[0],ll[1],t)}))};
    (o.ext||[]).forEach(r=>pk([r.lat,r.lon],chip(r.abbr||ini(r.name),1),r.name+' (extern)','jx'+o.k+':'+r.id));
    (o.ppl||[]).forEach(p=>pk([p.lat,p.lon],chip(ini(p.name)),p.name+(p.role?' ('+p.role+')':''),'j'+o.k+':'+p.id));
    ((o.veh&&o.veh.list)||[]).forEach(v=>{if(v.lat!=null&&v.carrier_id==null)mk([v.lat,v.lon],chip(v.abbr||ini(v.name),1),v.name+' (Fahrzeug)')});
    (o.places||[]).forEach(p=>{const t=p.name+' (fester Standort)';if(p.pts&&p.pts.length>1)ms.push((p.line?L.polyline(p.pts,{color:p.color||c,weight:3,dashArray:'12 6',opacity:.7}):L.polygon(p.pts,{color:p.color||c,weight:2,dashArray:'12 6',fillOpacity:.05})).bindTooltip(esc(t+' · '+nm)).bindPopup(pop(t)));
      else if(p.lat!=null)mk([p.lat,p.lon],chip(p.abbr||ini(p.name),1),t)})}); // feste Standorte der Partnerorganisationen (Issue #60), nach den Fahrzeugen: bei gleicher Höhe liegt der spätere Marker oben
  layers.oth=L.layerGroup(ms).addTo(map)}
