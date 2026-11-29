/* Totmann-Funktion (Issue #242), Einsatz-App. Erkennung ganz im Server (api/dman.php), hier nur Anzeige und Antwort.
   - Eigene Rückfrage (st.dman.list mit mine): Vollbild #dmAsk «Alles in Ordnung?» mit Countdown bis zur Meldung an die Einsatzleitung (due) und Knopf «OK»,
     Ton alle 5 s, Systemmeldung bei verdeckter Seite. «OK» = incident/dman/ok. Die Meldung d:<id> aus alerts zeigt polling.js deshalb nicht als Hinweis.
   - Einsatzleitung: Leiste #dmBar je offener Meldung («Rückfrage läuft», «Keine Antwort», «Kein Kontakt») mit Zeigen, 🧭 und «Kontakt hergestellt»
     (incident/dman/end), orangefarbener Ring am letzten Standort (layers.dm). Meldungen an die Einsatzleitung kommen als alerts (d:<id>:e, d:<id>:l). */
const DM={ask:null,loop:null,key:'',cd:null};
const dmSt=()=>(st&&st.incident&&st.dman)||null;
const dmList=()=>(dmSt()&&dmSt().list)||[];
const dmNowS=()=>Date.now()/1000+(typeof wtSkew==='number'?wtSkew:0);
const dmAgo=t=>{const m=Math.max(0,Math.floor((dmNowS()-t)/60));return m<1?'gerade eben':'vor '+m+' min'};
function dmEls(){const a=$('#app');if(!a||!$('#map'))return false;if($('#dmBar'))return true;a.insertAdjacentHTML('beforeend','<div id="dmBar" hidden></div>');$('#dmBar').onclick=dmClick;return true}
function dmOk(){api('incident/dman/ok',{}).then(()=>{dmAskClose();toast('Danke, alles in Ordnung.','ok');poll()}).catch(e=>toast('Antwort fehlgeschlagen: '+e.message+' – bitte über Funk melden!','err'))}
function dmEnd(id){api('incident/dman/end',{id}).then(()=>{toast('Totmann-Meldung beendet','ok');poll()}).catch(fail)}
function dmTone(){try{[0,250].forEach(t=>setTimeout(()=>tone(990,180),t));navigator.vibrate&&navigator.vibrate([400,200,400])}catch(e){}}
// Vollbild für die eigene Rückfrage
function dmAskOpen(r){if(DM.ask===r.id)return;dmAskClose();DM.ask=r.id;const d=document.createElement('div');d.id='dmAsk';d.setAttribute('role','alertdialog');d.setAttribute('aria-labelledby','dmAskT');
  d.innerHTML=`<div class="sosbox"><div class="dmh" id="dmAskT">Alles in Ordnung?</div><div>Du hast dich seit einigen Minuten nicht mehr bewegt (Totmann).</div><div class="dmc" id="dmAskC"></div>
    <div class="sosbt"><button class="btn pri" id="dmAskOk">OK – alles in Ordnung</button></div></div>`;
  $('#app').appendChild(d);$('#dmAskOk').onclick=dmOk;$('#dmAskOk').focus();dmAskTick(r);DM.cd=setInterval(()=>dmAskTick(r),1000);
  dmTone();DM.loop=setInterval(dmTone,5000);sysNote('Alles in Ordnung?','Du hast dich seit einigen Minuten nicht mehr bewegt. Bitte «OK» antippen, sonst wird die Einsatzleitung alarmiert.','d:'+r.id,true,false)}
function dmAskTick(r){const c=$('#dmAskC');if(!c)return;const x=dmList().find(y=>y.id===r.id)||r,s=Math.max(0,Math.round(x.due-dmNowS()));
  c.textContent=x.esc?'Die Einsatzleitung ist alarmiert. Bitte «OK» antippen oder über Funk melden.':s>0?'Ohne Antwort wird in '+s+' s die Einsatzleitung alarmiert.':'Die Einsatzleitung wird jetzt alarmiert.'}
function dmAskClose(){clearInterval(DM.loop);clearInterval(DM.cd);DM.loop=DM.cd=null;if(DM.ask!=null)ackAdd('d:'+DM.ask);DM.ask=null;const d=$('#dmAsk');d&&d.remove()}
function dmShow(r){if(!map||r.lat==null)return;if(narrow()&&typeof toggleSheet==='function')toggleSheet(false);if(typeof stopFollow==='function')stopFollow();map.setView([r.lat,r.lon],Math.max(map.getZoom(),16))}
function dmClick(e){const b=e.target.closest('[data-dmshow],[data-dmnav],[data-dmend]');if(!b)return;const id=+(b.dataset.dmshow||b.dataset.dmnav||b.dataset.dmend),r=dmList().find(x=>x.id===id);if(!r)return;
  if(b.dataset.dmshow)return dmShow(r);
  if(b.dataset.dmnav)return navGo(r.lat,r.lon,'Totmann '+(r.name||''));
  (async()=>{if(await ask('Kontakt mit '+(r.name||'der Einsatzkraft')+' hergestellt?\n\nDie Meldung wird beendet; die Überwachung läuft weiter.',{ok:'Beenden'}))dmEnd(id)})()}
// Dauer des Stillstands: Rückfrage nach still_min, seither weiter still
const dmStill=r=>'keine Bewegung seit '+((dmSt().still_min||5)+Math.max(0,Math.floor((dmNowS()-r.at)/60)))+' min';
const dmTxt=r=>r.kind==='lost'?'Kein Kontakt':r.esc?'Keine Antwort':'Rückfrage läuft';
// nach jedem paint(): eigene Rückfrage, Leiste der Einsatzleitung, Marker
function dmPaint(){if(!dmEls())return;const l=dmList(),mine=l.find(r=>r.mine),bar=$('#dmBar');
  if(mine)dmAskOpen(mine);else if(DM.ask!=null)dmAskClose();
  const o=l.filter(r=>!r.mine),key=JSON.stringify(o.map(r=>[r.id,r.kind,r.esc,r.lat!=null,r.kind==='lost'?dmAgo(r.loc_at||r.at):dmStill(r)]));
  if(DM.key!==key){DM.key=key;bar.hidden=!o.length;document.body.classList.toggle('dmb',!!o.length);
    bar.innerHTML=o.map(r=>`<div class="dmi${r.esc?' esc':''}${r.kind==='lost'?' lost':''}"><b>${esc(dmTxt(r))}</b> – <span translate="no">${esc(r.name||'Einsatzkraft')}</span> – ${esc(r.kind==='lost'?'letzte Meldung '+dmAgo(r.loc_at||r.at):dmStill(r))}
      <span class="sosbt">${r.lat!=null?`<button class="btn" data-dmshow="${r.id}">Zeigen</button>`:''}${r.lat!=null&&feat('nav')?`<button class="btn" data-dmnav="${r.id}" title="Navigieren">🧭</button>`:''}<button class="btn sec" data-dmend="${r.id}">Kontakt hergestellt</button></span></div>`).join('')}
  dmDraw(o)}
function dmDraw(l){if(!map)return;if(layers.dm){map.removeLayer(layers.dm);layers.dm=null}
  const ms=l.filter(r=>r.lat!=null).map(r=>L.marker([r.lat,r.lon],{icon:L.divIcon({className:'',html:`<div class="dmmk${r.esc?' esc':''}${r.kind==='lost'?' lost':''}"><span>!</span></div>`,iconSize:[50,50],iconAnchor:[25,25]}),zIndexOffset:1900,interactive:false})
    .bindTooltip(esc(dmTxt(r)+' – '+(r.name||'Einsatzkraft')),{permanent:true,direction:'bottom',offset:[0,20],className:'dmtip'}));
  if(ms.length)layers.dm=L.layerGroup(ms).addTo(map)}
