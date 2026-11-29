// Einsatz-App: Aufgebot und Vorschlag Suchgebiet (Issue #90). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Aufgebot (Issue #90): Einsatzgruppen, bei Übungen auch Einzelpersonen, oder alle Personen ---------- */
// o = start/options, allowed = erlaubte Gruppen (null = alle, dann auch «Alle Personen»); liefert get() für incident/start bzw. incident/invite/add
function invPick(el,o,K,allowed,sel){const gs=o.groups.filter(g=>!(K.grp_off||[]).includes(g.id)&&(allowed==null||allowed.includes(g.id)));let ps=[];
  const xo=allowed==null?(o.ext||[]).filter(x=>(x.kinds||{})[K.id]):[]; // Partnerorganisationen gemäss Vereinbarung (Issue #60, je Einsatztyp), nur wer alle Gruppen aufbieten darf; sie erhalten einen eigenen, verknüpften Einsatz
  if(!o.groups.length&&!xo.length){el.innerHTML='';return null} // ohne Einsatzgruppen werden wie bisher alle alarmiert
  const kp=(o.kind_people||{})[K.id],na=(o.kind_absent||{})[K.id]||0,pp=K.persons?o.people.filter(u=>kp==null||kp.includes(u.id)):[],pn=id=>(pp.find(u=>u.id===id)||{}).name||'?';
  const on=(me&&me.org_info&&me.org_info.name)||'',sec='border-left:3px solid var(--line);padding:.1rem 0 .2rem .6rem;margin:.4rem 0'; // eigene Organisation und Partner getrennt (Issue #60)
  el.innerHTML=`<h4 style="margin:.3rem 0">Aufgebot</h4>${xo.length?`<div style="${sec}"><h5 style="margin:.2rem 0">Eigene Organisation${on?' «'+esc(on)+'»':''}</h5>`:''}${allowed==null?`<label class="row" style="align-items:center"><input type="checkbox" id="iAll" style="flex:0 0 auto"> <span>${o.groups.length?'Alle aufbietbaren Personen alarmieren':'Alle Personen dieser Organisation alarmieren'}</span></label>`+(na?`<div class="mut">${na} ${na===1?'Person ist':'Personen sind'} abwesend und ${na===1?'wird':'werden'} nicht alarmiert.</div>`:''):''}
    ${o.groups.length?'':`<div class="mut">${xo.length?'Ohne Auswahl werden alle Personen dieser Organisation alarmiert, ausser es ist eine Partnerorganisation gewählt: dann nur diese.':'Ohne Auswahl werden alle Personen dieser Organisation alarmiert.'}</div>`}<div id="iGs">${gs.map(g=>`<label class="row" style="align-items:center"><input type="checkbox" data-ig="${g.id}" style="flex:0 0 auto" ${(sel||[]).includes(g.id)?'checked':''}> <span><span class="gdot" style="background:${esc(g.color)}"></span>${esc(g.name)} <small class="mut">${g.n} ${g.n===1?'Person':'Personen'}${g.na?`, davon ${g.na} abwesend`:''}</small></span></label>`).join('')||(o.groups.length?`<div class="mut">Du darfst bei «${esc(K.name)}» keine Einsatzgruppe aufbieten.</div>`:'')}
    ${pp.length?`<label class="mut">Einzelpersonen<input id="iPq" type="search" placeholder="Liste filtern: Name" autocomplete="off"></label><div id="iPr" class="isr"></div><div id="iPs" class="isel"></div>`:''}</div>${xo.length?'</div>':''}
    ${xo.length?`<div style="${sec}"><h5 style="margin:.2rem 0">Partnerorganisationen</h5><div class="mut">Jede gewählte Partnerorganisation erhält einen eigenen, verknüpften Einsatz und alarmiert nur die gewählten Gruppen.</div>${xo.map(x=>`<h5 style="margin:.4rem 0 .1rem">${esc(x.name)} <small class="mut">Einsatztyp dort: ${esc(x.kinds[K.id])}</small></h5>${x.groups.map(g=>`<label class="row" style="align-items:center"><input type="checkbox" data-ixo="${x.org}" data-ixg="${g.id}" style="flex:0 0 auto"> <span><span class="gdot" style="background:${esc(g.color)}"></span>${esc(g.name)} <small class="mut">${g.n} ${g.n===1?'Person':'Personen'}${g.na?`, davon ${g.na} abwesend`:''}</small></span></label>`).join('')}`).join('')}</div>`:''}<div class="mut" id="iOwn" hidden>Aus der eigenen Organisation wird niemand alarmiert, nur die gewählten Partnerorganisationen.</div>`;
  const drawP=()=>{if(!$('#iPq',el))return;const q=$('#iPq',el).value.trim().toLowerCase(),m=pp.filter(u=>!ps.includes(u.id)&&(!q||u.name.toLowerCase().includes(q))); // leere Suche = alle (scrollbare Liste)
    $('#iPr',el).innerHTML=m.map(u=>`<button data-ipa="${u.id}">+ ${esc(u.name)}${u.absent?' <small>(abwesend)</small>':''}</button>`).join('')||`<div class="mut">${q?'Keine passende Person':'Alle ausgewählt'}</div>`;
    $('#iPs',el).innerHTML=ps.map(id=>`<span class="lchip">${esc(pn(id))}<button data-ipx="${id}" aria-label="${esc(pn(id))} entfernen">✕</button></span>`).join('')};
  if($('#iPq',el)){$('#iPq',el).oninput=drawP;$('#iPq',el).onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();const b=$('[data-ipa]',el);b&&b.click()}}}
  el.onclick=e=>{const a=e.target.closest('[data-ipa]'),x=e.target.closest('[data-ipx]');if(a){ps.push(+a.dataset.ipa);drawP()}else if(x){ps=ps.filter(i=>i!==+x.dataset.ipx);drawP()}};
  drawP();const all=$('#iAll',el);if(all)all.onchange=()=>{$('#iGs',el).style.opacity=all.checked?.4:1;$('#iGs',el).querySelectorAll('input').forEach(c=>c.disabled=all.checked)};
  const ext=()=>{const r={};el.querySelectorAll('[data-ixg]:checked').forEach(c=>(r[c.dataset.ixo]=r[c.dataset.ixo]||[]).push(+c.dataset.ixg));return Object.keys(r).length?{ext:r}:{}};
  function get(){return all&&all.checked?{all:1,...ext()}:{groups:[...el.querySelectorAll('[data-ig]')].filter(c=>c.checked).map(c=>+c.dataset.ig),persons:ps,...ext()}}
  function own(){const n=$('#iOwn',el),g=get();if(n)n.hidden=!(g.ext&&!g.all&&!g.groups.length&&!g.persons.length)} // Hinweis: nur Partner aufgeboten
  el.addEventListener('change',own);el.addEventListener('click',()=>setTimeout(own));
  return{get,
    set:ids=>el.querySelectorAll('[data-ig]').forEach(c=>c.checked=ids.includes(+c.dataset.ig))}}
const invTxt=a=>(!a?'Alle Personen':[...(a.all?['Alle Personen']:a.groups),a.persons?a.persons+(a.persons===1?' Einzelperson':' Einzelpersonen'):'',...(a.ext||[]).map(x=>x.groups.join(', ')+' ('+x.name+')')].filter(Boolean).join(', ')+(a.all&&!(a.ext||[]).length?'':` (${a.n} ${a.n===1?'Person':'Personen'})`))+(a&&a.absent?`, davon ${a.absent} abwesend (nicht alarmiert)`:'');
// Nachbieten (Einsatzleitung): weitere Gruppen, wenn der Typ es erlaubt Einzelpersonen, oder alle; alarmiert nur die neu Aufgebotenen
async function invAdd(){let o;try{o=await api('start/options')}catch(e){fail(e);return}
  const K=st.incident.kind,d=dlg('Nachbieten','<div class="mut">Alarmiert nur die neu aufgebotenen Personen. Bereits Aufgebotene erhalten keinen weiteren Alarm.</div><div id="iNb"></div>',async d=>{const v=P.get();
    if(!v.all&&!v.groups.length&&!v.persons.length&&!v.ext)throw new Error('Bitte mindestens eine Einsatzgruppe wählen');await api('incident/invite/add',v);toast('Nachgeboten.','ok');poll()},'Nachbieten'),
    P=invPick($('#iNb',d),o,K,o.add[K.id],[]);if(!P){d.remove();toast('Es gibt keine Einsatzgruppen.','info')}}
const kindsNow=()=>(st&&st.kinds)||(me&&me.kinds)||[];
// Übungsplan (Issue #169): vorbereitete Übungen mit Datum aus st.ex_sched (ohne Einsatz), Anmeldung mit «Ich nehme teil» / «Ich nehme nicht teil», Bemerkung optional
const schedWhen=x=>x.at?new Date(x.at*1000).toLocaleString(LOC,{weekday:'short',day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'})+(x.end?' bis '+(new Date(x.end*1000).toDateString()===new Date(x.at*1000).toDateString()?new Date(x.end*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'}):fmtDT(x.end)):''):'Datum noch offen';
function schedCard(){const xs=(st&&!st.incident&&st.ex_sched)||[];if(!xs.length)return'';
  return mcard(`Übungsplan (${xs.length})`,xs.map(x=>{const u=x.su,m=u&&u.mine;
    return `<div class="sched">${x.kind?kindBadge({kind_name:x.kind.name,kind_color:x.kind.color})+' ':''}<b>${esc(x.title)}</b>${x.running?' <span class="mchip rec">läuft</span>':''}
      ${mkv([['Wann',esc(schedWhen(x))],x.loc&&['Ort',esc(x.loc)],x.leads.length&&['Leitung',esc(x.leads.join(', '))],u&&['Anmeldungen',`${u.yes} nehmen teil${u.no?', '+u.no+' nicht':''}`]])}${x.info?`<div class="mut">${esc(x.info).replace(/\n/g,'<br>')}</div>`:''}
      ${u&&u.list?`<details data-sd="${x.id}" ${schedOpen.has(x.id)?'open':''}><summary class="mut">Wer hat geantwortet?</summary>${u.list.map(r=>`<div class="mut">${r.status==='yes'?'✓':'✗'} ${esc(r.name)}${r.note?' – '+esc(r.note):''}</div>`).join('')||'<div class="mut">Noch niemand</div>'}</details>`:''}
      ${!u?'':!u.may?`<div class="mut">Anmelden können nur Mitglieder von ${esc((u.groups||[]).join(', ')||'bestimmten Einsatzgruppen')}.</div>`:`${m?`<div class="mut">Deine Antwort: <b>${m.status==='yes'?'Ich nehme teil':'Ich nehme nicht teil'}</b>${m.note?' – '+esc(m.note):''}</div>`:''}${u.open?`<div class="mbtns"><button ${m&&m.status==='yes'?'':'class="pri"'} data-su="${x.id}" data-v="yes">Ich nehme teil</button><button data-su="${x.id}" data-v="no">Ich nehme nicht teil</button>${m?`<button data-su="${x.id}" data-v="">Zurückziehen</button>`:''}</div>${u.until?`<div class="mut">Anmeldeschluss ${esc(fmtDT(u.until))}</div>`:''}`:'<div class="mut">Die Anmeldung ist geschlossen.</div>'}`}</div>`}).join(''))}
const schedOpen=new Set(); // aufgeklappte Listen bleiben beim Neuzeichnen offen
function bindSched(s){s.querySelectorAll('[data-sd]').forEach(d=>d.ontoggle=()=>schedOpen[d.open?'add':'delete'](+d.dataset.sd));s.querySelectorAll('[data-su]').forEach(b=>b.onclick=()=>{const v=b.dataset.v,go=note=>api('ex/signup',{id:+b.dataset.su,status:v,note}).then(()=>{toast(v==='yes'?'Angemeldet':v==='no'?'Abgemeldet':'Antwort zurückgezogen','ok');return poll()}).catch(fail);
  if(!v)return go('');dlg(v==='yes'?'Ich nehme teil':'Ich nehme nicht teil','<label class="mut">Bemerkung (optional)<input id="suN" maxlength="200" placeholder="z. B. komme etwas später"></label>',d=>go($('#suN',d).value))})}
function newView(kid){const K=kindsNow().find(k=>k.id===kid);if(!K)return;creating=true;$('#sheet').innerHTML=`<h3>${esc(K.name)} starten</h3><div class="mut">${K.sec===1?'Sekundäreinsatz ohne Alarm: Die Aufgebotenen werden nicht alarmiert, sehen den Einsatz aber in der App und treten selbst bei.':`Alarmstufe ${esc(K.alarm_name)}${K.mode_up&&K.alarm!=='crit'?' (kritisch bei Personen mit Übungsmodus)':''}.`}</div><div id="nPar"></div><label class="row" style="align-items:center"><input type="checkbox" id="nrec" style="flex:0 0 auto"> <span>Aufzeichnen (Replay in der Verwaltung)</span></label><div class="mut">Speichert die Standortverläufe aller Teilnehmenden für die spätere Auswertung.</div><label class="row" style="align-items:center"><input type="checkbox" id="nair" style="flex:0 0 auto"> <span>Helikopter auf der Karte (Luftlage aus ADS-B-Daten)</span></label><div id="nInv"></div><div class="row"><textarea id="nm" placeholder="Meldung" rows="2"></textarea></div><div class="row"><input id="nlat" placeholder="Breite (PLS, optional)"><input id="nlon" placeholder="Länge (PLS, optional)"></div><div class="row"><label class="mut">${K.sec===1?'Beginn':'Alarmeingang'} (Standard: jetzt)<input id="nat" type="datetime-local" value="${new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,16)}"></label></div><div class="mut">PLS (optional): auf die Karte tippen oder Koordinaten eingeben. Ohne PLS entsteht das Suchgebiet erst mit dem PLS eines Rettlings.</div><div class="row"><button class="pri" id="nGo">${K.alarm==='none'?'Starten':'Alarm auslösen'}</button><button id="nX">Abbrechen</button></div>`;
  // Vorauswahl des Einsatztyps aus der Verwaltung; ausgeschaltete Aufzeichnung (Funktionen, Issue #35): Häkchen samt Hinweis ausblenden, der Server zeichnet dann nicht auf
  $('#nrec').checked=!!K.rec;
  const recRow=$('#nrec').closest('label');recRow.style.display=recRow.nextElementSibling.style.display=K.features.rec!==0?'':'none';
  // Helikopter (Issue #73): Vorauswahl des Einsatztyps, null = Hauptschalter aus, dann kein Häkchen
  if(K.air!=null)$('#nair').checked=!!K.air;else $('#nair').closest('label').style.display='none';
  // Aufgebot (Issue #90): der Einsatztyp wählt seine Gruppen vor
  let INV=null;api('start/options').then(o=>{if(!$('#nInv'))return;const F=o.kinds.find(k=>k.id===kid)||K;INV=invPick($('#nInv'),o,F,o.start[kid],F.grp_def);if(K.sec)parPick($('#nPar'),o.parents||[],K.ref??1)
}).catch(()=>{});
  let pin;map.once('click',function f(e){$('#nlat').value=e.latlng.lat.toFixed(6);$('#nlon').value=e.latlng.lng.toFixed(6);pin&&map.removeLayer(pin);pin=L.marker(e.latlng).addTo(map);map.once('click',f)});
  $('#nX').onclick=()=>{creating=false;map.off('click');pin&&map.removeLayer(pin);draw()};
  // kann dauern (Partnerorganisationen, auf IIS auch die Pushes): Knopf gesperrt und zählt die Sekunden, Abbrechen ebenfalls gesperrt
  $('#nGo').onclick=e=>btnWait(e.currentTarget,K.alarm==='none'?'Wird gestartet':'Alarm wird ausgelöst',()=>api('incident/start',{kind_id:kid,...parGet(),record:$('#nrec').checked?1:0,...(K.air!=null?{air:$('#nair').checked?1:0}:{}),message:$('#nm').value,...($('#nlat').value.trim()||$('#nlon').value.trim()?{lat:+$('#nlat').value,lon:+$('#nlon').value}:{}),alarm_at:Math.floor(new Date($('#nat').value).getTime()/1000)||undefined,...(INV?(v=>v.all?{invite_all:1,...(v.ext?{ext:v.ext}:{})}:v)(INV.get()):{})}).then(r=>{creating=false;map.off('click');pin&&map.removeLayer(pin);return setSel(r&&r.id)}),[$('#nX')]).catch(fail)}
// Sekundäreinsatz als Folgeeinsatz (Issue #164): Auswahl eines beendeten Einsatzes der letzten 30 Tage, Übernahme von PLS, Fliessgeschwindigkeit und vermissten Rettlingen
// Einsatzplan eines geplanten Sekundäreinsatzes (Feedback zu #164), für alle Teilnehmenden
function planCard(p){const d=p.doc||{};return mcard('Einsatzplan'+(p.title?' «'+esc(p.title)+'»':''),mkv([d.at&&['Geplanter Beginn',esc(fmtDT(d.at))],d.meet&&['Treffpunkt',esc(d.meet)]].filter(Boolean))
  +(d.goal?`<h5>Auftrag und Ziel</h5><div class="pre">${esc(d.goal)}</div>`:'')+(d.tasks&&d.tasks.length?`<h5>Aufträge</h5><table class="crew">${d.tasks.map(t=>`<tr><td><b>${esc(t.who)}</b></td><td class="pre" style="text-align:left">${esc(t.task)}</td></tr>`).join('')}</table>`:'')
  +(d.info?`<h5>Weitere Angaben</h5><div class="pre">${esc(d.info)}</div>`:'')+(!d.at&&!d.meet&&!d.goal&&!(d.tasks||[]).length&&!d.info?'<div class="mut">Kein Einsatzplan erfasst.</div>':''))}
// ref des Typs: 0 kein Bezug, 1 optional, 2 Pflicht
function parPick(el,ps,ref=1){if(!el||!ref)return;if(!ps.length){if(ref===2)el.innerHTML='<div class="mut">Dieser Einsatztyp verlangt einen Bezug, es gibt aber keinen früheren Einsatz der letzten 30 Tage.</div>';return}el.innerHTML=`<div class="row"><label class="mut" style="flex:1">Folgeeinsatz zu${ref===2?'':' (optional)'}<select id="nParS">${ref===2?'':'<option value="">– kein Bezug –</option>'}${ps.map(p=>`<option value="${p.id}">${esc(p.kind_name+' vom '+fmtDT(p.alarm_at)+': '+p.message)}</option>`).join('')}</select></label></div><div id="nParT"></div>`;
  const t=()=>{const p=ps.find(x=>x.id===+$('#nParS').value);$('#nParT').innerHTML=p?[p.pls&&['pls','PLS übernehmen (mit dem ursprünglichen Zeitpunkt, falls unten keiner eingegeben ist)'],p.flow&&['flow','Fliessgeschwindigkeit übernehmen'],p.missing&&['res',`${p.missing===1?'Den vermissten Rettling':'Die '+p.missing+' vermissten Rettlinge'} übernehmen`]].filter(Boolean).map(([k,l])=>`<label class="row" style="align-items:center"><input type="checkbox" data-ptk="${k}" checked style="flex:0 0 auto"> <span>${esc(l)}</span></label>`).join('')||'<div class="mut">Nichts zu übernehmen (kein PLS, keine vermissten Rettlinge).</div>':''};
  $('#nParS').onchange=t;t()}
function parGet(){const v=$('#nParS')&&+$('#nParS').value;if(!v)return{};const o={parent_id:v};document.querySelectorAll('[data-ptk]').forEach(c=>{if(c.checked)o['take_'+c.dataset.ptk]=1});return o}
/* ---------- Suchgebiet erreicht, Vorschlag ---------- */
function inPoly(p,poly){let c=false;for(let i=0,j=poly.length-1;i<poly.length;j=i++){const a=poly[i],b=poly[j];if((a.lat>p.lat)!==(b.lat>p.lat)&&p.lng<(b.lng-a.lng)*(p.lat-a.lat)/(b.lat-a.lat)+a.lng)c=!c}return c}
function checkArea(){if(!st||!st.incident||!areaShape||!areaShape.polys||areaLogged[st.incident.id])return;const m=st.me;if(!m||m.left_at||m.mode==='declined')return;
  const pos=lastPos?{lat:lastPos.lat,lng:lastPos.lon}:(m.lat!=null?{lat:m.lat,lng:m.lon}:null);if(!pos)return;
  if(areaShape.polys.some(pl=>inPoly(pos,pl))){const id=st.incident.id;areaLogged[id]=true;api('incident/event',{kind:'area'}).catch(()=>{areaLogged[id]=false})}}
function areaBounds(sh=areaShape){if(!sh)return null;
  const b=L.latLngBounds([]);sh.circles.forEach(c=>b.extend(L.latLng(c.lat,c.lon).toBounds(c.r*2)));sh.polys.flat().forEach(p=>b.extend([p.lat,p.lng]));return b.isValid()?b:null}
function placeInArea(f,a){const D=BANK_M+(st.place_near_km??10)*1000,ps=[{lat:f.lat,lon:f.lon}].concat((f.pts||[]).map(q=>({lat:q[0],lon:q[1]})),(f.nav||[]).map(q=>({lat:q.lat,lon:q.lon}))).filter(q=>q.lat!=null);
  if(ps.some(q=>a.circles.some(c=>dist(q,c)<=c.r+D-BANK_M)||a.lines.some(l=>l.some((p,j)=>j&&segDist(l[j-1],p,q)<=D))))return true;
  if(!f.pts||f.line)return false;const pl=f.pts.map(q=>({lat:q[0],lng:q[1]}));return a.lines.some(l=>l.some(p=>inPoly({lat:p.lat,lng:p.lon},pl)))}
function inArea(pt){if(!areaShape)return false;return areaShape.circles.some(c=>map.distance([pt.lat,pt.lng],[c.lat,c.lon])<=c.r)||areaShape.polys.some(pl=>inPoly(pt,pl))}
const FITPAD={paddingTopLeft:[50,90],paddingBottomRight:[80,50],maxZoom:17};
// Kartenknopf «Kamerafokus»: Auswahl Suchgebiet / Suchgebiete je PLS (bei mehreren) / Einsatzkräfte; schliesst bei Auswahl, Klick daneben oder Escape
const partName=p=>p.names.length?p.names.join(', '):'PLS des Einsatzes';
function camMenu(on){const m=$('#camMenu'),b=$('#bCam');if(!m)return;on=on===undefined?m.hidden:on;
  if(on)m.innerHTML=(feat('area')?'<button data-cam="" role="menuitem" title="Ganzes Suchgebiet anzeigen">Suchgebiet</button>':'')+(areaParts.length>1?areaParts.map(p=>`<button data-cam="${esc(p.key)}" role="menuitem" title="Suchgebiet ab diesem PLS anzeigen">Suchgebiet «${esc(partName(p))}»</button>`).join(''):'')+'<button data-cam="f" role="menuitem" title="Alle Einsatzkräfte mit Standort anzeigen">Einsatzkräfte</button>'
    +`<button data-cam="auto" role="menuitemcheckbox" aria-checked="${autoView}" title="Karte zeigt laufend alle sichtbaren aktiven Positionen und folgt ihnen">${autoView?'✓ ':''}Auto-Übersicht</button>`;
  m.hidden=!on;b.setAttribute('aria-expanded',on);if(on)m.querySelector('button').focus()}
document.addEventListener('click',e=>{if(!e.target.closest('#camWrap'))camMenu(false)});
document.addEventListener('keydown',e=>{const m=$('#camMenu');if(e.key==='Escape'&&m&&!m.hidden){camMenu(false);$('#bCam').focus()}});
// Auto-Übersicht (Issue #51): Die Karte zeigt bei jeder Aktualisierung alle aktiven Positionen wie die Startansicht (Einsatzkräfte mit Standort inkl. Externe,
// nicht gerettete Rettlinge mit Standort, PLS fürs Suchgebiet), nur eingeblendete Kategorien (vis), und folgt ihnen. Neu ausgerichtet wird nur, wenn sich Positionen ändern.
// Endet wie «Folgen» (stopFollow): ✕ in der Anzeige, Verschieben oder Zoomen von Hand, andere Kamerafokus-Auswahl, Folgen einer Person. Pro Gerät gemerkt (sw_autoview).
let autoView=(()=>{try{return localStorage.getItem('sw_autoview')==='1'}catch(e){return false}})(),autoKey='',autoBusy=0;
function setAuto(on){autoView=on;autoKey='';try{localStorage.setItem('sw_autoview',on?'1':'0')}catch(e){}if(on&&followId!=null){followId=null;renderPeople()}autoFit();updateFollowChip()}
function endAuto(){if(autoView)setAuto(false)}
function overviewPts(){if(!st||!st.incident)return[];return[...(vis('app')?st.participants.filter(p=>p.lat!=null&&!p.left_at&&p.mode!=='declined'):[]),...(vis('ext')?extList():[]),
  ...(vis('res')?(st.rescuees||[]).filter(r=>r.lat!=null&&!r.rescued_at):[]),...(vis('pls')?plsList().filter(p=>p.on):[]),...(vis('veh')?vehL().filter(v=>v.inc&&v.lat!=null&&v.carrier_id==null):[])].map(p=>[p.lat,p.lon])}
function autoFit(){if(!autoView||!map)return;const pts=overviewPts(),k=JSON.stringify(pts.map(p=>p.map(x=>x.toFixed(5))));if(!pts.length||k===autoKey)return;autoKey=k;
  autoBusy=Date.now();if(pts.length===1)map.setView(pts[0],15);else map.fitBounds(L.latLngBounds(pts),FITPAD)}
// Einsatzgebiet zeigen (Feedback zu #108): nach dem Öffnen einer Benachrichtigung zum laufenden Einsatz und nach dem Annehmen.
// Suchgebiet mit den PLS, ohne Einsatzkräfte. Solange das Suchgebiet noch berechnet wird (Gewässernetz lädt), die PLS; wartet höchstens AREA_WAIT_MS.
// Ersetzt die Startansicht (startView) und endet beim Verschieben der Karte von Hand.
const AREA_WAIT_MS=30000;let areaFocus=0,areaKey='',areaBusy=0;
function focusArea(){areaFocus=Date.now();if(narrow())toggleSheet(false);areaFocusNow()}
function areaFocusNow(){if(!areaFocus||!map||!st||!st.incident)return;const z=map.getSize();if(!z.x||!z.y)return; // Karte noch ohne Grösse: beim nächsten Polling (wie _camOk nativ)
  if(Date.now()-areaFocus>AREA_WAIT_MS){areaFocus=0;return}
  const b=areaBounds(),pls=plsList(),on=pls.filter(p=>p.on),pts=(on.length?on:pls).map(p=>[p.lat,p.lon]);if(!b&&!pts.length)return; // noch kein PLS: beim nächsten Polling
  const k=areaFocus+'|'+JSON.stringify(pts.map(p=>p.map(x=>x.toFixed(5))));if(!b&&k===areaKey)return; // wartet auf das Suchgebiet: dieselben PLS nicht bei jedem Polling/Zoom erneut zeigen (Issue #225)
  areaKey=k;areaBusy=Date.now();fitted=st.incident.id;followId=null;endAuto();updateFollowChip();
  if(b){pts.forEach(p=>b.extend(p));areaFocus=0;return map.fitBounds(b,FITPAD)}
  if(!feat('area'))areaFocus=0; // ohne Suchgebiet bleiben nur die PLS
  if(pts.length===1)map.setView(pts[0],15);else map.fitBounds(L.latLngBounds(pts),FITPAD)}
// key = Teilgebiet (partKey), sonst ganzes Suchgebiet
function fitArea(key){toggleSheet(false);const p=key?areaParts.find(x=>x.key===key):null;if(key&&!p)return toast('Das Suchgebiet dieses Rettlings ist noch nicht berechnet. '+(areaInfo||'Zuerst die Fliessgeschwindigkeit setzen.'),'info');
  const b=areaBounds(p||areaShape);if(!b)return toast('Das Suchgebiet ist noch nicht berechnet. '+(areaInfo||'Zuerst die Fliessgeschwindigkeit setzen.'),'info');
  stopFollow();(p?[p]:st.sources||[]).forEach(s=>b.extend([s.lat,s.lon]));map.fitBounds(b,FITPAD)}
// Teilgebiet eines vermissten Rettlings: eigener PLS oder der des Einsatzes
function resPart(r){const i=st.incident;if(r.pls_lat!=null)return partKey(r.pls_lat,r.pls_lon,r.pls_at);return i.lat!=null?partKey(i.lat,i.lon,i.pls_at):null}
// Alle Einsatzkräfte mit bekanntem Standort, egal ob im Suchgebiet
function fitForces(){toggleSheet(false);const pts=[...st.participants.filter(p=>p.lat!=null&&!p.left_at&&p.mode!=='declined'),...extList()];
  if(!pts.length)return toast('Keine Einsatzkräfte mit bekanntem Standort.','info');
  stopFollow();map.fitBounds(L.latLngBounds(pts.map(p=>[p.lat,p.lon])),FITPAD)}
