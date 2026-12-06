// Einsatz-App: Kartenknöpfe, Funktionen, Ansicht und Suchgebiet (Issue #34, #35, #42). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Kartenknöpfe einklappen (Issue #42) ---------- */
// vor allem am Handy, wo die Knöpfe viel Karte verdecken; pro Gerät gemerkt (localStorage sw_btnfold). Eingeklappt zeigt der Knopf die Summe der roten Zähler (Rettlinge, ungelesene Nachrichten)
let btnFold=(()=>{try{return localStorage.getItem('sw_btnfold')==='1'}catch(e){return false}})();
function setBtnFold(v){btnFold=v;try{localStorage.setItem('sw_btnfold',v?'1':'0')}catch(e){}if(v)camMenu(false);updFold()}
function updFold(){const b=$('#bFold');if(!b)return;$('#fitList').hidden=btnFold;b.setAttribute('aria-expanded',!btnFold);$('.ar',b).textContent=btnFold?'«':'»';
  const t=btnFold?'Kartenknöpfe einblenden':'Kartenknöpfe ausblenden';b.title=t;b.setAttribute('aria-label',t);
  const n=btnFold?['#resCnt','#msgCnt','#vxCnt'].reduce((s,id)=>{const c=$(id);return s+(c&&!c.hidden&&!c.closest('button').hidden?+c.textContent||0:0)},0):0,c=$('#foldCnt');c.hidden=!n;c.textContent=n}
/* ---------- Funktionen (Issue #35) ---------- */
// im Einsatz features aus incident/state; ohne Einsatz an, wenn für einen Einsatztyp eingeschaltet (features {real, ex} aus incident/state, vor dem ersten Polling me.features). Unbekannte Schlüssel = an
const feat=k=>{const f=st&&st.incident&&st.features;if(f)return f[k]!==0;const m=(st&&!st.incident&&st.features)||(me&&me.features),l=m?Object.values(m):[];return !l.length||l.some(x=>x[k]!==0)}; // ohne Einsatz: an, wenn für einen Einsatztyp an
const PANEL_FEAT={res:'res',msgs:'msg',pois:'poi',hyd:'hydro',vx:'voice',docs:'docs',photos:'photos'};
/* ---------- Ansicht (Issue #34): Grundkarte und Kartenelemente ein- und ausblenden ---------- */
// pro Gerät gemerkt: sw_base (Grundkarte), sw_view (ausgeblendete Kategorien), Nachrichten-Markierungen wie bisher in sw_msgmarks.
// Kategorien ausgeschalteter Funktionen fehlen; das Ausblenden einzelner Markierungen und Bereiche gilt zusätzlich. Nur die Karte, die Listen bleiben.
let baseLayers={},baseKey=null;
// VIEW (Kategorien) und viewHtml stehen in common.js, die öffentliche Ansicht nutzt sie ebenfalls (Issue #48)
// VIEW_OFF (common.js): Kategorien, die auf jedem Gerät zuerst ausgeblendet sind (einmalig, gemerkt in sw_viewdef), z. B. die Geodaten-Ebene (Issue #182)
const viewHide=(()=>{let h;try{h=new Set(JSON.parse(localStorage.getItem('sw_view')||'[]'))}catch(e){h=new Set()}
  try{const d=new Set(JSON.parse(localStorage.getItem('sw_viewdef')||'[]'));let ch=0;VIEW_OFF.forEach(k=>{if(!d.has(k)){h.add(k);d.add(k);ch=1}});if(ch){localStorage.setItem('sw_viewdef',JSON.stringify([...d]));localStorage.setItem('sw_view',JSON.stringify([...h]))}}catch(e){VIEW_OFF.forEach(k=>h.add(k))}return h})();
const vis=k=>k==='mm'?mmVisible():!viewHide.has(k);
const viewCats=()=>VIEW.filter(v=>v[0]==='cone'?coneAvail():v[0]==='air'?!!(st&&st.air):v[0]==='veh'?!!(st&&st.veh):v[0]==='geo'?feat('geo')&&geoKinds().length:v[0]==='meteo'?mtOn():v[0]==='sw'?swOn():(!v[2]||feat(v[2]))); // Fahrzeuge nur, wenn der Server sie liefert (Sichtbarkeit) // Helikopter nur, wenn für diese Person freigegeben
// ohne Einsatz: feste Standorte, Helikopter um die festen Standorte (Issue #130) und persönliche Messstationen (Issue #125), soweit vorhanden
const homeCats=()=>{const c=VIEW.filter(([k])=>k==='cone'?coneAvail()&&!!selfAt():k==='place'?feat('place')&&(st.places||[]).length:k==='air'?!!st.air_home:k==='meteo'?!!st.meteo_home:k==='hydro'?feat('hydro')&&hyMine().length:k==='flow'?feat('hydro')&&!!st.flow_map:k==='geo'?feat('geo')&&geoKinds().length:k==='veh'?!!(st.veh&&st.veh.list.some(v=>v.lat!=null)):false);return c.length?c:null};
function setVis(keys,on){keys.forEach(k=>{if(k==='mm')setMmVisible(on,true);else on?viewHide.delete(k):viewHide.add(k)});try{localStorage.setItem('sw_view',JSON.stringify([...viewHide]))}catch(e){}
  drawMap();autoFit();airPoll();meteoPoll();geoSync();const hs=$('#hydShow');if(hs)hs.checked=vis('hydro');const b=$('#viewBox');if(b)b.querySelectorAll('[data-vk]').forEach(c=>c.checked=vis(c.dataset.vk));const i=$('#airInfo');if(i)i.innerHTML=airInfo()}
// im Einsatz gilt die Wahl bis zum Einsatzende (sw_base_<Einsatz>), ohne Einsatz sw_base
function setBase(k){if(!MAP_PROVIDERS[k]||k===baseKey)return;map.removeLayer(baseLayers[baseKey]);baseKey=k;baseLayers[k].addTo(map);try{localStorage.setItem(baseInc?'sw_base_'+baseInc:'sw_base',k)}catch(e){}}
// Kartenanbieter (Issue #106): Liste aus incident/state (maps, map_def = Standard des Einsatztyps bzw. ohne Einsatz der globale). Beim ersten Mal in einem Einsatz
// die eigene Wahl für diesen Einsatz, sonst die Standardkarte des Typs; ohne Einsatz sw_base. Nicht mehr erlaubte Karten fallen auf den Standard zurück.
let baseInc=null;
function baseSync(){if(!map)return;const inc=st&&st.incident?st.incident.id:0,ch=st&&st.maps?mapsSet(st.maps,st.map_def):false;
  if(!ch&&inc===baseInc&&baseKey&&MAP_PROVIDERS[baseKey])return;let k;
  if(inc===baseInc&&MAP_PROVIDERS[baseKey])k=baseKey;else k=baseSaved(inc?'sw_base_'+inc:'sw_base'); // im Einsatz ohne eigene Wahl: DEFAULT_BASE = Standard des Einsatztyps
  if(st&&baseInc!==inc)try{Object.keys(localStorage).forEach(x=>{if(/^sw_base_\d+$/.test(x)&&x!=='sw_base_'+inc&&!((st.incidents||[]).some(y=>'sw_base_'+y.id===x)))localStorage.removeItem(x)})}catch(e){} // Wahl beendeter Einsätze verwerfen
  baseInc=inc;if(ch||!baseLayers[k]){if(baseKey&&baseLayers[baseKey])map.removeLayer(baseLayers[baseKey]);baseLayers=mapBases();baseKey=null}
  if(k!==baseKey){if(baseKey&&baseLayers[baseKey])map.removeLayer(baseLayers[baseKey]);baseKey=k;baseLayers[k].addTo(map)}
  const b=$('#viewBox');if(ch&&b&&!b.hidden)viewBox(true)}
function viewBox(on){const b=$('#viewBox');if(!b)return;on=on===undefined?b.hidden:on;b.hidden=!on;$('#bView').setAttribute('aria-expanded',on);if(!on)return;
  b.innerHTML=viewHtml(baseKey,st&&st.incident?viewCats():st?homeCats():null,vis)+(airOn()?`<div class="mut" id="airInfo" style="margin-top:.5rem;font-size:.8rem">${airInfo()}</div>`:'');viewPlaceCats();viewGeoKinds();viewMeteoTypes();viewFlowAll();viewFold();b.insertAdjacentHTML('beforeend',othView())}
// Gruppen im Fenster «Ansicht» zusammenklappbar (Feedback zu PR #299): Unterlisten standardmässig zu, geöffnete pro Gerät in sw_viewopen.
// Die Unterlisten werden teils neu aufgebaut (z. B. nach dem Laden der Warnungen), darum steuert eine Klasse vo-<Kategorie> am Fenster die Anzeige (common.css).
const VIEW_FOLD={place:'vpCats',geo:'vgKinds',meteo:'vmTypes',flow:'vfAll'};
const viewOpen=(()=>{try{return new Set(JSON.parse(localStorage.getItem('sw_viewopen')||'[]'))}catch(e){return new Set()}})();
function viewFold(){const b=$('#viewBox');if(!b)return;Object.entries(VIEW_FOLD).forEach(([k,id])=>{const l=b.querySelector(`[data-vk="${k}"]`),o=viewOpen.has(k);b.classList.toggle('vo-'+k,o);
  if(!l||!$('#'+id))return;l.closest('label').insertAdjacentHTML('beforeend',`<button class="vfold" data-vfold="${k}" aria-expanded="${o}" aria-controls="${id}" aria-label="${o?'Zuklappen':'Aufklappen'}">${o?'▾':'▸'}</button>`)})}
document.addEventListener('click',e=>{const f=e.target.closest('[data-vfold]');if(!f)return;e.preventDefault();const k=f.dataset.vfold,o=!viewOpen.has(k);o?viewOpen.add(k):viewOpen.delete(k);
  try{localStorage.setItem('sw_viewopen',JSON.stringify([...viewOpen]))}catch(x){}$('#viewBox').classList.toggle('vo-'+k,o);f.setAttribute('aria-expanded',o);f.setAttribute('aria-label',o?'Zuklappen':'Aufklappen');f.textContent=o?'▾':'▸'});
// Kategorien fester Standorte im Fenster «Ansicht» unter «Feste Standorte» (nur wenn es welche mit Kategorie gibt)
// unter «Feste Standorte»: Kategorien (nur wenn es welche gibt) und «Namen auf der Karte» (pcLbl)
function viewPlaceCats(){const l=$('#viewBox [data-vk="place"]'),old=$('#vpCats');if(old)old.remove();if(!l)return;const cs=placeCatsUsed();if(!cs.length)return;
  const own=me&&me.place_view&&Object.keys(me.place_view).some(k=>k!=='lbl');
  l.closest('label').insertAdjacentHTML('afterend',`<div id="vpCats" style="margin-left:1.5rem">${cs.some(c=>c.id)?cs.map(c=>`<label><input type="checkbox" data-vpc="${c.id}" ${pcOn(c.id)?'checked':''}> ${esc(c.name)} (${c.n})</label>`).join(''):''}<label class="mut"><input type="checkbox" data-vpl="1" ${pcLbl()?'checked':''}> Namen auf der Karte</label>${own?'<button data-vpr="1" style="font-size:.75rem;padding:.2rem .5rem;margin:.2rem 0">Standard der Verwaltung</button>':''}</div>`)}
document.addEventListener('click',e=>{const b=$('#viewBox');if(b&&!b.hidden&&!e.target.closest('#viewBox,#bView'))viewBox(false)});
document.addEventListener('keydown',e=>{const b=$('#viewBox');if(e.key==='Escape'&&b&&!b.hidden){viewBox(false);$('#bView').focus()}});
const pickMode=on=>{document.body.classList.toggle('picking',on);if(on)map.closePopup()};
function pickPoint(text){return new Promise(res=>{if(panel)togglePanel(panel,false);toggleSheet(false);window.markPick=text;pickMode(true);drawMap();map.once('click',e=>{window.markPick=null;pickMode(false);drawMap();res(e.latlng)})})}
// Hinweis unten: Punktwahl, sonst Suchgebiet; bei mehreren PLS Kurzfassung, Klick zeigt alle Zeilen (areaOpen)
function drawNote(){const n=$('#areaNote');if(!n)return;const pick=window.markPick,more=!pick&&!!areaShort;n.classList.toggle('more',more);
  if(more){n.setAttribute('role','button');n.setAttribute('aria-expanded',areaOpen);n.tabIndex=0}else{n.removeAttribute('role');n.removeAttribute('aria-expanded');n.removeAttribute('tabindex')}
  n.innerHTML=pick?esc(pick):!more?esc(areaInfo):areaOpen?areaLines.map(l=>`<div class="ln">${esc(l)}</div>`).join('')+'<div class="tg">▴ weniger</div>':`${esc(areaShort)} <span class="tg">▸ Details</span>`;
  n.hidden=!(areaInfo||pick)}
function drawMap(){const n=$('#areaNote');selfSync();pinfoDraw();drawMsgMarks();drawPois();geoSync();drawRes();drawAir();drawHydro();drawMeteo();drawFlow();drawVeh();drawOthers();phDraw();if(!st||!st.incident){areaIn=null;swDraw(null);if(n)n.hidden=true;return}const i=st.incident;['pls','area','pp','rm'].forEach(k=>layers[k]&&map.removeLayer(layers[k]));
  layers.pls=L.layerGroup(plsList().map(p=>navOn(L.marker([p.lat,p.lon],{icon:L.divIcon({className:'',html:`<div class="pls${p.on?'':' off'}"></div>`,iconSize:[22,22],iconAnchor:[11,11]})}).bindTooltip(esc(p.label+' · '+fmtDT(p.at))),p.lat,p.lon,p.label)));if(vis('pls'))layers.pls.addTo(map);
  try{layers.area=drawArea(i);if(layers.area&&vis('area'))layers.area.addTo(map)}catch(e){console.error('Suchgebiet',e);areaEta=null;areaInfo='Fehler Suchgebiet: '+e.message;areaLines=[areaInfo];areaShort=''}drawNote();checkArea();
  // Einsatzelemente gruppieren, wenn sie im Bild < 40 px auseinanderliegen
  const act=[...(vis('app')?st.participants.filter(p=>p.lat!=null&&!p.left_at&&p.mode!=='declined'&&p.user_id!=me.id):[]), /* man selbst = blauer Punkt (selfDraw) */...(vis('ext')?extList():[])],groups=[];
  act.forEach(p=>{const pt=map.latLngToLayerPoint([p.lat,p.lon]);const g=groups.find(g=>g.pt.distanceTo(pt)<40);g?g.items.push(p):groups.push({pt,items:[p]})});
  layers.pp=L.layerGroup(groups.map(g=>{const a=g.items[0];const ll=[a.lat,a.lon];
    if(g.items.length===1)return pplOn(L.marker(ll,{icon:L.divIcon({className:'',html:mk(a)+wtMk([a])+stMk([a]),iconSize:[38,38],iconAnchor:[19,19]})}).bindTooltip(esc(a.name)+(roleName(a)?' – '+esc(roleName(a)):'')+(a.ext?' · extern':'')),[a]);
    // Gruppe: am selben Ort (≤ 30 m) Personeninfo bzw. direkt navigieren, sonst hineinzoomen, damit man die einzelne Person antippen kann
    const m=L.marker(ll,{icon:L.divIcon({className:'',html:`<div class="mk cl">${g.items.length}</div>`+wtMk(g.items)+stMk(g.items),iconSize:[38,38],iconAnchor:[19,19]})}).bindTooltip(g.items.map(x=>esc(x.name)).join(', '));
    return g.items.every(x=>geoDist(x,a)<=30)?pplOn(m,g.items):m.on('click',()=>{stopFollow();map.fitBounds(L.latLngBounds(g.items.map(x=>[x.lat,x.lon])),{padding:[60,60],maxZoom:19})})})).addTo(map);
  layers.rm=L.layerGroup((vis('res')&&st.marks||[]).map(x=>navOn(L.marker([x.lat,x.lon],{icon:L.divIcon({className:'',html:'<div class="rm">R</div>',iconSize:[34,34],iconAnchor:[17,17]}),zIndexOffset:1000}).bindTooltip('Rettling – '+(x.manual?'manuell (Einsatzleitung)':esc(x.name))+' · '+fmtT(x.ts)),x.lat,x.lon,'Rettling'))).addTo(map);
  if(areaFocus)areaFocusNow();if(fitted!==i.id)startView(i)}
// Startansicht beim Öffnen des Einsatzes: Übersicht über alle aktiven Positionen (Einsatzkräfte mit Standort inkl. Externe, nicht gerettete Rettlinge mit Standort, PLS fürs Suchgebiet).
// Nur einmal pro Einsatz; gibt es noch keine Position, wird es beim nächsten Polling erneut versucht.
function startView(i){if(autoView){fitted=i.id;return} // die Auto-Übersicht übernimmt
  const pts=[...st.participants.filter(p=>p.lat!=null&&!p.left_at&&p.mode!=='declined'),...extList(),...(st.rescuees||[]).filter(r=>r.lat!=null&&!r.rescued_at),...plsList().filter(p=>p.on)].map(p=>[p.lat,p.lon]);
  if(!pts.length){const p=plsList()[0];if(!p)return;pts.push([p.lat,p.lon])} // sonst irgendein PLS
  fitted=i.id;if(pts.length===1)map.setView(pts[0],15);else map.fitBounds(L.latLngBounds(pts),FITPAD)}
// Alle PLS (Issue #24): der des Einsatzes und die eigenen der Rettlinge; on = zählt fürs Suchgebiet (sources)
function plsList(){const i=st.incident,src=st.sources||[],l=[];
  if(i.lat!=null)l.push({lat:i.lat,lon:i.lon,at:i.pls_at,label:'PLS des Einsatzes',on:src.some(s=>!s.own)});
  (st.rescuees||[]).filter(r=>r.pls_lat!=null).forEach(r=>l.push({lat:r.pls_lat,lon:r.pls_lon,at:r.pls_at,label:'PLS «'+r.name+'»',on:resSt(r)==='miss'}));return l}
/* ---------- Suchgebiet entlang des Flusslaufs ---------- */
let areaInfo='',areaShort='',areaLines=[],areaOpen=false,areaParts=[],netsInc=null,areaHot=new Set(),areaIn=null,areaEta=null;const nets=new Map();
// Gewässernetz je PLS über den Server (Cache, siehe Route overpass); Radius auf 1 km aufgerundet, damit alle Geräte eines Einsatzes dieselbe Abfrage stellen
// Berechnung (riverNet, riverArea, netRadius, searchArea) in common.js, gemeinsam mit der öffentlichen Ansicht
const dist=(a,b)=>map.distance([a.lat,a.lon],[b.lat,b.lon]);
// Suchgebiet = Gebiete aller vermissten Rettlinge (sources vom Server), ohne Rettlinge um den PLS des Einsatzes
function drawArea(i){if(netsInc!==i.id){nets.clear();netsInc=i.id}
  if(!feat('area')){areaInfo=areaShort='';areaLines=[];areaParts=[];areaShape=null;areaIn=null;window.ccAreaGeo=null;areaEta=null;swDraw(null);return null} // Funktion «Suchgebiet» aus (Issue #75): kein Gewässernetz, kein Gebiet
  const posts=[...st.participants.filter(p=>p.lat!=null&&!p.left_at),...extList()].filter(p=>(roles.find(r=>r.id==p.role_id)||{}).is_post);
  // ETA (Issue #258): Gewässernetz bis zu Markierungen, Bereichen, Linien und Externen (höchstens 30 km vom PLS) und festen Standorten bis place_near_km laden
  const far=[...(st.pois||[]).flatMap(p=>p.pts.map(q=>({lat:q[0],lon:q[1]}))),...extList()];
  if(feat('place'))(st.places||[]).forEach(f=>[[f.lat,f.lon],...(f.pts||[])].forEach(q=>far.push({lat:q[0],lon:q[1],max:(st.place_near_km??10)*1000})));
  const a=searchArea(st.sources||[],nets,i.flow_ms,st.now,posts,(s,R)=>overpassNet('overpass',{around:[R,s.lat,s.lon]},'overpass/put'),()=>{drawMap();draw()},st.rescuees,st.stops||[],far,st.flow_area);
  // Issue #182: feste Standorte mit Wirkung «Warnung» (und nicht berücksichtigte Sperren) im Suchgebiet hervorheben und nennen
  const hot=feat('place')?(st.places||[]).filter(f=>placeEff(f,'warn')||placeEff(f,'stop')&&!stopOn(f)).filter(f=>a.lines.some(l=>l.some((p,j)=>j&&segDist(l[j-1],p,f)<BANK_M+60))):[];
  areaHot=new Set(hot.map(f=>f.id));window.ccAreaGeo={lines:a.lines,circles:a.circles}; // Anschlusskonzepte (Issue #260, cc.js)
  // feste Standorte im Einsatzgebiet (Fenster «Markierungen»): ein Punkt (Standort, Eckpunkte, Navigationspunkte) höchstens place_near_km (Verwaltung, Standard 10 km)
  // vom Suchgebiet entlang des Gewässers bzw. vom Kreis, oder das Gewässer führt durch den Bereich; null = kein Suchgebiet, keine Aufteilung
  areaIn=a.lines.length||a.circles.length?new Set((feat('place')?st.places||[]:[]).filter(f=>placeInArea(f,a)).map(f=>f.id)):null;if(hot.length)a.info.push('⚠ Im Suchgebiet: '+hot.map(f=>f.name+' ('+placePropsOf(f).filter(p=>p.effect!=='none').map(p=>p.name).join(', ')+')').join(', ')+'.');
  swDraw(a); // abgesuchte Strecken (Issue #243, abgesucht.js), ergänzt a.info
  areaEta=a.eta;areaInfo=a.info.join(' ');areaLines=a.info;areaShort=a.short||'';areaParts=a.parts.filter(p=>p.polys.length||p.circles.length);areaShape=a.polys.length||a.circles.length?{polys:a.polys,circles:a.circles}:null;if(!areaShape)return null;const g=L.layerGroup();
  a.circles.forEach(c=>g.addLayer(L.circle([c.lat,c.lon],{radius:c.r,color:'#ff4d2e',weight:2,fillOpacity:.12,dashArray:'6',interactive:false})));
  a.polys.forEach(cp=>g.addLayer(L.polygon(cp,{color:'#ff4d2e',weight:1,fillOpacity:.28,interactive:false})));
  a.lines.forEach(pts=>g.addLayer(L.polyline(pts.map(p=>[p.lat,p.lon]),{color:'#ff4d2e',weight:3,interactive:false})));
  return g}
const roleName=p=>(roles.find(r=>r.id==p.role_id)||{}).name;
// ETA (Issue #258): wann das Suchgebiet eine Stelle flussabwärts erreicht (Uhrzeit und relativ); pts = Punkte [[lat, lon] | {lat, lon|lng}] einer Position
// (Bereiche und Linien: Mitte und Eckpunkte, es zählt der früheste). Leer, wenn die Stelle schon im Suchgebiet liegt oder nicht flussabwärts davon.
function etaOf(pts){if(!areaEta||!st||!st.incident)return null;let best=null;
  for(const q of pts){const la=Array.isArray(q)?q[0]:q.lat,lo=Array.isArray(q)?q[1]:q.lon??q.lng;if(la==null||lo==null)continue;const e=areaEta(+la,+lo);if(!e)continue;if(e.inside)return null;if(!best||e.at<best.at)best=e}return best}
const etaAt=t=>t-st.now>72e3?fmtDT(t):new Date(t*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'});
const etaTxt=pts=>{const e=etaOf(pts);return e?`Suchgebiet hier ca. ${etaAt(e.at)} (in ${durS(e.at-st.now)})`:''};
const etaP=pts=>{const t=etaTxt(pts);return t?`<span class="t eta"><span aria-hidden="true">⏱</span> ${esc(t)}</span>`:''}; // im Popup auf der Karte (zum Zeitpunkt des Öffnens)
const etaS=pts=>{const t=etaTxt(pts);return t?`<small class="eta"><span aria-hidden="true">⏱</span> ${esc(t)}</small>`:''};
