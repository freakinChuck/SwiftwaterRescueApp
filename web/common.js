/* Gemeinsamer Code für Einsatz-App (index.html) und Verwaltung (admin.html) */
const API='api/index.php';
const $=(s,r=document)=>r.querySelector(s), esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
// Werte für style- und src-Attribute (Issue #267): nur geprüfte Farben (#rgb, #rrggbb) und Bilder als Base64-Data-URL
const hexCol=c=>/^#[0-9a-f]{3}([0-9a-f]{3})?$/i.test(c||'')?c:'', imgOk=v=>/^data:image\/(png|jpeg|webp|gif);base64,[A-Za-z0-9+\/]+={0,2}$/.test(v||'');
if(!window.LOC)window.LOC='de-CH';if(!window.T)window.T=s=>String(s??''); // Mehrsprachigkeit (Issue #66): i18n.js setzt LOC (Datumsformat) und T (Übersetzen ausserhalb des DOM)
var DEMO=window.DEMO||null; // Demo-Modus (Issue #74): gesetzt von demo.js (nur index.html lädt es, nur mit ?demo), sonst null
let token=localStorage.getItem('sw_token'),onUnauth=()=>{}; // onUnauth setzt die jeweilige Seite
// Native App (Issue #108): Die Flutter-Hülle zeigt die Web-App in einer WebView und hängt «SwiftwaterRescueApp/<Version>» an den User-Agent an.
// Dann kein Web-Push und kein «App installieren» (Benachrichtigungen kommen über die App); swNative ruft einen Handler der App auf, falls vorhanden.
const NATIVE=/SwiftwaterRescueApp\//.test(navigator.userAgent);
const swNative=(h,...a)=>{try{const w=window.flutter_inappwebview;if(w&&w.callHandler)w.callHandler(h,...a)}catch(e){}};
// Datei herunterladen; in der WebView der App (kein Download von blob:) übernimmt die App die Datei (Handler swSave: Name, Typ, Base64)
function saveBlob(blob,name){const w=window.flutter_inappwebview;if(w&&w.callHandler){const r=new FileReader();r.onload=()=>swNative('swSave',name,blob.type||'application/octet-stream',String(r.result).split(',')[1]||'');r.readAsDataURL(blob);return}
  const l=document.createElement('a');l.href=URL.createObjectURL(blob);l.download=name;document.body.appendChild(l);l.click();setTimeout(()=>{URL.revokeObjectURL(l.href);l.remove()},3000)}
// Parallele Einsätze (Issue #167): INC_SEL = in der Einsatz-App angezeigter Einsatz, geht als X-Inc mit (0 = der Server wählt; Verwaltung, öffentliche Ansicht)
let INC_SEL=0;
// Antwort ohne JSON (z. B. IIS ersetzt den Inhalt einer 401 durch eine eigene Fehlerseite, Hosting-Fehlerseiten): Meldung nach dem Status statt immer «Serverfehler»
function httpErr(s,r){return s===401?(r==='login'?'Benutzername oder Passwort falsch':'Nicht angemeldet'):s===403?'Keine Berechtigung':s===404?'Nicht gefunden':s===429?'Zu viele Anfragen, bitte später nochmals versuchen':s>=400&&s<500?'Anfrage abgelehnt (HTTP '+s+')':'Serverfehler'}
async function api(r,body){const o={headers:{'X-Token':token||'','X-Lang':window.LANG||'de'}};if(INC_SEL)o.headers['X-Inc']=String(INC_SEL);if(body){o.method='POST';o.body=JSON.stringify(body)}
  const res=await fetch(`${API}?r=${r}`,o);verNew(res.headers.get('X-Build'));const j=await res.json().catch(()=>({error:httpErr(res.status,r)}));
  if(res.status===401&&r!=='login'){token=null;localStorage.removeItem('sw_token');onUnauth();swNative('swUnauth')}if(j.error){const e=new Error(j.error);e.data=j;throw e}
  if(r==='me'&&j.me&&window.I18N&&!DEMO)I18N.me(j.me,l=>api('me/settings',{lang:l}).catch(()=>{})); // Sprache des Kontos übernehmen bzw. die bei der Anmeldung gewählte speichern (Issue #66)
  return j}
// Applikationslog (Issue #139): Skriptfehler an den Server melden (nur angemeldet, höchstens 5 je Seitenaufruf, gleiche Meldung einmal; der Server begrenzt zusätzlich).
// Nicht gemeldet: Fehler fremder Skripte ohne Angaben («Script error.»), Verbindungsabbrüche (offline) und abgelehnte API-Antworten (stehen schon im Log bzw. sind Eingabefehler).
const CERR={n:0,seen:new Set()};
function clientErr(msg,x={}){try{msg=String(msg==null?'':msg).slice(0,500);if(!token||!msg||CERR.n>=5||CERR.seen.has(msg)||/^Script error\.?$/i.test(msg))return;CERR.seen.add(msg);CERR.n++;
  fetch(`${API}?r=applog/client`,{method:'POST',keepalive:true,headers:{'X-Token':token},body:JSON.stringify({msg,page:location.pathname.split('/').pop()||'index.html',...x})}).catch(()=>{})}catch(e){}}
const cErrSkip=r=>!r||r.data||(r instanceof TypeError&&/fetch|network|load failed/i.test(r.message||''))||r.name==='AbortError';
window.addEventListener('error',e=>{if(!e.message||cErrSkip(e.error))return;clientErr(e.message,{src:String(e.filename||'').split('/').pop().split('?')[0],line:e.lineno,col:e.colno,stack:e.error&&e.error.stack?String(e.error.stack).slice(0,1500):undefined})});
window.addEventListener('unhandledrejection',e=>{const r=e.reason;if(cErrSkip(r))return;clientErr('Unbehandelt: '+(r&&r.message||r),{stack:r&&r.stack?String(r.stack).slice(0,1500):undefined})});
// Kurze Hinweise statt alert(): ohne Klick, verschwinden von selbst (Dauer nach Textlänge), Antippen schliesst sofort.
// kind: 'ok' (grün, Standard), 'info' (blau), 'err' (rot, länger sichtbar). Rückfragen über ask() (Issue #104), nie confirm()/prompt().
function toast(t,kind='ok'){t=String(t==null?'':t);if(!t.trim())return; // leer: z. B. abgebrochene Rückfrage in einem Dialog (checks.js)
  let c=document.getElementById('tsts');
  if(!c){c=document.createElement('div');c.id='tsts';document.body.appendChild(c)}
  const d=document.createElement('div');d.className='tst '+kind;d.setAttribute('role',kind==='err'?'alert':'status');d.textContent=t;
  const rm=()=>{d.classList.add('out');setTimeout(()=>d.remove(),250)};d.onclick=rm;c.appendChild(d);
  while(c.children.length>4)c.firstChild.remove();setTimeout(rm,Math.min(12000,(kind==='err'?5000:2500)+t.length*45))}
const fail=e=>toast(e instanceof TypeError?'Keine Verbindung zum Server. Bitte später nochmals versuchen.':e.message,'err'); // TypeError: fetch ohne Netz (Issue #67)
/* ---------- Karte (Einsatz-App und Replay der Verwaltung) ---------- */
// Kartenanbieter (Issue #106): Katalog MAP_SOURCES im Server, eingestellt in der Verwaltung (global und je Einsatztyp); die Geräte erhalten die Liste über me, incident/state,
// public/state und incident/replay (maps, map_def) und setzen sie mit mapsSet. MAP_PROVIDERS unten ist nur der Rückfall, bis die Liste da ist (älterer Server, erster Start offline).
let DEFAULT_BASE='swisstopo_sat'; // Standard-Hintergrund; der Benutzer kann über das Ebenen-Symbol (oben rechts) umschalten, die Wahl wird gemerkt.
// Fenster «Ansicht» (Issue #34, öffentliche Ansicht #48): Kategorien auf der Karte [Schlüssel, Bezeichnung, Funktion (feat)]. Neue Kartenelemente hier aufnehmen.
const VIEW=[['app','Einsatzkräfte mit App'],['cone','Richtungskegel (eigener Standort)'],['ext','Externe Einsatzkräfte','ext'],['res','Rettlinge','res'],['pls','PLS'],['place','Feste Standorte','place'],['area','Suchgebiet','area'],['sw','Abgesuchte Strecken','swept'],['pt','Markierungen','poi'],['ar','Bereiche','poi'],['ln','Linien','poi'],['ph','Fotos','photos'],['mm','Nachrichten-Markierungen','msg'],['air','Helikopter'],['hydro','Messstationen (Pegel & Abfluss)','hydro'],['flow','Fliessgeschwindigkeit je Abschnitt','hydro'],['meteo','Unwetterwarnungen (MeteoSchweiz)','meteo'],['geo','Geodaten (OpenStreetMap)','geo'],['veh','Fahrzeuge','veh']];
const VIEW_OFF=['geo']; // Issue #182: auf jedem Gerät zuerst ausgeblendet (die Ebene schaltet man bewusst zu) // Helikopter: keine Funktion, sondern Hauptschalter und Schalter je Einsatz (st.air / ps.air)
const VIEW_ICON='<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 3l9 5-9 5-9-5z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M3 13l9 5 9-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>';
// Inhalt des Fensters: Grundkarte (Radio vbase) und, wenn cats (Liste aus VIEW), Häkchen je Kategorie (data-vk) mit «Alle einblenden/ausblenden» (data-va)
// Grundkarten nach Art gruppiert (Luftbilder, Karten), Überschriften nur, wenn es beide gibt
const MAP_KIND_G={sat:'Luftbilder',topo:'Karten',street:'Karten',vec:'Karten'};
function baseRadios(base){const g={};Object.entries(MAP_PROVIDERS).forEach(([k,P])=>(g[MAP_KIND_G[P.kind]||'Karten']=g[MAP_KIND_G[P.kind]||'Karten']||[]).push([k,P]));const two=Object.keys(g).length>1;
  return Object.entries(g).map(([t,l])=>(two?`<div class="vbg">${t}</div>`:'')+l.map(([k,P])=>`<label><input type="radio" name="vbase" value="${k}" ${k===base?'checked':''}> ${esc(P.label)}</label>`).join('')).join('')}
function viewHtml(base,cats,vis){return'<div class="vh"><b>Ansicht</b>'+(window.THEME&&document.getElementById('bMenu')?THEME.gbtn('vglv'):'')+(window.THEME?THEME.btn('vthm'):'')+'<button id="bViewX" aria-label="Ansicht schliessen">✕</button></div><h4>Grundkarte</h4>'
  +baseRadios(base)
  +(cats?'<h4>Auf der Karte</h4><div class="row"><button data-va="1">Alle einblenden</button><button data-va="0">Alle ausblenden</button></div>'+cats.map(([k,t])=>`<label><input type="checkbox" data-vk="${k}" ${vis(k)?'checked':''}> ${t}</label>`).join(''):'')}
const MAP_PROVIDERS={
  swisstopo_sat:{k:'swisstopo_sat',label:'Luftbild (swisstopo)',kind:'sat',url:'https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.swissimage/default/current/3857/{z}/{x}/{y}.jpeg',attr:'&copy; swisstopo',max:19,nat:18},
  swisstopo:{k:'swisstopo',label:'Landeskarte (swisstopo)',kind:'topo',url:'https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-farbe/default/current/3857/{z}/{x}/{y}.jpeg',attr:'&copy; swisstopo',max:19,nat:18},
  osm:{k:'osm',label:'OpenStreetMap',kind:'street',url:'https://tile.openstreetmap.org/{z}/{x}/{y}.png',attr:'&copy; OpenStreetMap-Mitwirkende',max:19,nat:19}
};
// Liste vom Server übernehmen; true = geändert (die Karten bauen dann ihre Grundkarten neu, mapBases)
let mapsKey='';
function mapsSet(list,def){if(!Array.isArray(list)||!list.length)return false;const key=JSON.stringify([list,def]);if(key===mapsKey)return false;mapsKey=key;
  Object.keys(MAP_PROVIDERS).forEach(k=>delete MAP_PROVIDERS[k]);list.forEach(P=>MAP_PROVIDERS[P.k]=P);DEFAULT_BASE=MAP_PROVIDERS[def]?def:list[0].k;return true}
// Leaflet-Ebene eines Anbieters: Kacheln (nur innerhalb von bounds), eigene Vektorkarte (PMTiles) über protomaps-leaflet
function mapLayer(P){
  if(P.vec)return vecLayer(P);const o={attribution:P.attr,maxZoom:P.max||19,maxNativeZoom:Math.min(P.nat||P.max||19,P.max||19)};
  if(P.sub)o.subdomains=P.sub;if(P.bounds)o.bounds=P.bounds;return L.tileLayer(P.url,o)}
function mapBases(){const r={};Object.entries(MAP_PROVIDERS).forEach(([k,P])=>r[k]=mapLayer(P));return r}
// gemerkte Wahl (sw_base bzw. ein anderer Schlüssel), sonst der Standard
function baseSaved(key){let sv=null;try{sv=localStorage.getItem(key||'sw_base')}catch(e){}return MAP_PROVIDERS[sv]?sv:DEFAULT_BASE}
// Eigene OSM-Karte: Bibliothek erst beim ersten Gebrauch laden (cdn.jsdelivr.net, im Service Worker zwischengespeichert); Gewässer kräftiger als im Stil «light»
const PM_JS='https://cdn.jsdelivr.net/npm/protomaps-leaflet@5.1.0/dist/protomaps-leaflet.js';let pmLoad=null;
function pmLib(){return pmLoad=pmLoad||new Promise((ok,no)=>{const s=document.createElement('script');s.src=PM_JS;s.onload=()=>window.protomapsL?ok(window.protomapsL):no(new Error('Kartenbibliothek fehlt'));s.onerror=()=>{pmLoad=null;no(new Error('Die Kartenbibliothek konnte nicht geladen werden (Verbindung?)'))};document.head.appendChild(s)})}
const PM_WATER='#1f6fd1',pmW=(z,a,b)=>z<a?0:Math.min(b,(z-a+1)*b/6);
function vecLayer(P){const g=L.layerGroup();
  pmLib().then(pm=>{const ly=pm.leafletLayer({url:new URL(P.url,location.href).href,attribution:P.attr,flavor:'light',lang:'de',maxZoom:P.max||19,maxDataZoom:P.nat||15,...(P.bounds?{bounds:P.bounds}:{})});
    try{const R=ly.paintRules,i=R.findIndex(r=>r.dataLayer==='water'); // direkt nach der Wasserfläche, also unter Strassen und Brücken
      R.forEach(r=>{if(r.dataLayer==='water'&&r.symbolizer instanceof pm.PolygonSymbolizer)r.symbolizer=new pm.PolygonSymbolizer({fill:'#7fb8ea'})});
      R.splice(i+1,0,{dataLayer:'water',symbolizer:new pm.LineSymbolizer({color:PM_WATER,width:(z,f)=>{const k=f&&f.props&&f.props.kind;return k==='stream'||k==='ditch'?pmW(z,12,3):pmW(z,8,7)}}),filter:(z,f)=>f.geomType===2&&['river','canal','stream'].includes(f.props.kind)})}catch(e){}
    g.addLayer(ly)}).catch(fail);
  return g}
// Kleine Karten der Verwaltung (Auswahl- und Vorschaukarten, Änderungswunsch #96): alle Anbieter aus MAP_PROVIDERS, umschaltbar über eine Auswahl oben rechts, gemerkt in sw_base wie die übrigen Karten
function addBases(m){let cur=baseSaved();const ls=mapBases();ls[cur].addTo(m);
  const C=L.Control.extend({options:{position:'topright'},onAdd(){const d=L.DomUtil.create('div','leaflet-bar basesel');d.innerHTML=`<select aria-label="Grundkarte">${Object.entries(MAP_PROVIDERS).map(([k,P])=>`<option value="${k}" ${k===cur?'selected':''}>${esc(P.label)}</option>`).join('')}</select>`;
    L.DomEvent.disableClickPropagation(d);L.DomEvent.disableScrollPropagation(d);d.firstChild.onchange=e=>{const k=e.target.value;if(!ls[k]||k===cur)return;m.removeLayer(ls[cur]);cur=k;ls[k].addTo(m);try{localStorage.setItem('sw_base',k)}catch(_){}};return d}});
  new C().addTo(m);return m}
/* ---------- Fahrzeuge mit BLE-Beacons (Issue #177): Anzeige in Einsatz-App, öffentlicher Ansicht und Replay ---------- */
// V = veh aus incident/state bzw. public/state ({kinds, list, hints, stale_min, can_link}); eine Kette (Verbund: Anhänger am Zugfahrzeug, Boot auf dem Anhänger)
// erscheint als ein Marker beim obersten Fahrzeug, die aufgenommenen Fahrzeuge als Zeichen daran
const vehKind=(V,v)=>((V&&V.kinds)||[]).find(k=>k.id===v.kind_id)||{name:'Fahrzeug',sym:'🚐',persons:1,carries:{}};
function vehRootOf(list,v){let r=v,i=0;while(r&&r.carrier_id!=null&&i++<20){const c=list.find(x=>x.id===r.carrier_id);if(!c)break;r=c}return r}
function vehKids(list,id){const o=[],add=i=>list.filter(x=>x.carrier_id===i).forEach(x=>{if(!o.includes(x)){o.push(x);add(x.id)}});add(id);return o}
const vehStale=(V,v,now)=>v.seen_at==null||((now||Date.now()/1000)-v.seen_at)>((V&&V.stale_min)||30)*60;
// Batteriestand des Beacons (Issue #224, Frame «Device Info» von DX-Smart): «Batterie 80 %», schwach ab VEH_BATT_LOW, älter als 1 Tag mit Zeitpunkt; '' = unbekannt
const VEH_BATT_LOW=20;
function vehBattTxt(v,now){if(!v||v.batt==null)return'';const n=now||Date.now()/1000;return `${v.batt<=VEH_BATT_LOW?'⚠ Batterie schwach':'Batterie'} ${v.batt} %${v.batt_mv?' ('+(v.batt_mv/1000).toFixed(2)+' V)':''}${v.batt_at&&n-v.batt_at>86400?' ('+vehAgo(v.batt_at,n)+')':''}`}
function vehAgo(ts,now){if(ts==null)return'noch nie gesehen';const s=Math.max(0,Math.round((now||Date.now()/1000)-ts));return s<60?'gerade eben':s<3600?`vor ${Math.round(s/60)} min`:s<86400?`vor ${Math.floor(s/3600)} h ${Math.round(s%3600/60)} min`:'am '+fmtDT(ts)}
// je Fahrzeug der Kette ein eigenes Feld (Farbe, Symbol, Kürzel), eine Zeile je Kette
// Issue #248: nicht einsatzbereit bzw. einsatzrelevante offene Mängel (nur im Einsatz, vehState); Text für Infofenster und Liste
const vehBad=v=>!!(v.unready||(v.defects||[]).length);
function vehWarn(v){return (v.unready?`<span class="vehdef">⛔ Nicht einsatzbereit${v.unready_note?': <span translate="no">'+esc(v.unready_note)+'</span>':''}</span>`:'')+(v.defects||[]).map(d=>`<span class="vehdef">⚠ <span translate="no">${esc(d)}</span></span>`).join('')}
function vehIconHtml(V,root,kids,stale){const seg=v=>`<span class="sg" style="--c:${esc(v.color||'#335c67')}" title="${esc(v.name)}"><span class="s">${vehKind(V,v).sym}</span>${v.abbr?`<span class="a">${esc(v.abbr)}</span>`:''}${vehBad(v)?'<span class="w">⚠</span>':''}</span>`;
  return `<div class="vehk${stale?' old':''}" style="--c:${esc(root.color||'#335c67')}">${[root,...kids].map(seg).join('')}</div>`}
// Ketten, die getrennt am selben Ort stehen (höchstens VEH_NEAR_M), teilen sich einen Marker: je Kette eine Zeile untereinander,
// sonst verdeckte die eine die andere (z. B. abgeladenes Boot neben dem Anhänger)
const VEH_NEAR_M=25;
function vehGroups(l){const rs=l.filter(v=>v.carrier_id==null||!l.some(x=>x.id===v.carrier_id)).filter(v=>v.lat!=null),gs=[];
  rs.forEach(r=>{const g=gs.find(g=>L.latLng(g[0].lat,g[0].lon).distanceTo([r.lat,r.lon])<=VEH_NEAR_M);g?g.push(r):gs.push([r])});return gs}
// ein Marker je Gruppe über dem Standort (Spitze unten), damit Personen und Standorte am selben Ort ihn nicht verdecken; pop(root, kids) liefert den Inhalt des Popups je Kette (ohne: nur Tooltip)
function vehDraw(layer,V,now,pop,scale){layer.clearLayers();if(!V)return;const l=V.list||[];
  vehGroups(l).forEach(g=>{const cs=g.map(r=>({r,kids:vehKids(l,r.id)})),r=g[0];
    const html=`<div class="vehg${g.length>1?' multi':''}">${cs.map(c=>vehIconHtml(V,c.r,c.kids,vehStale(V,c.r,now))).join('')}</div>`;
    const m=L.marker([r.lat,r.lon],{icon:L.divIcon({className:'vehw',html,iconSize:[0,0]}),zIndexOffset:1500})
      .bindTooltip(cs.map(c=>esc([c.r,...c.kids].map(x=>x.name).join(' + '))).join('<br>')+(g.length>1?'<br><i>getrennt am selben Ort</i>':''),{direction:'top',offset:[0,-12-26*g.length]});
    if(pop)m.bindPopup(()=>cs.map(c=>pop(c.r,c.kids)).join('<hr style="margin:.5rem 0;border:0;border-top:1px solid #ddd">'));m.addTo(layer)})}
/* ---------- Helikopter / Luftlage (Issue #73): Anzeige in Einsatz-App, öffentlicher Ansicht und Replay ---------- */
// Daten vom Server (incident/air, public/air, air in incident/replay): hex, cs, reg, type, desc, cat (A7 = Helikopter), lat, lon, alt (ft), gnd, gs (kt), trk, vr (ft/min), at, rescue, pls_m, trail [[ts, lat, lon, alt]]
const AIR_STALE_S=20,AIR_GAP_S=60; // ältere Positionen blass; im Replay längere Lücken nicht interpolieren
const airCol=a=>a.rescue?'#e30613':a.cat==='A7'?'#ffd23f':'#7fc8ff';
const airName=a=>a.rescue?a.rescue+(a.cs?' '+a.cs:''):a.cs||a.reg||String(a.hex||'').toUpperCase();
const airAltS=a=>a.gnd?'am Boden':a.alt==null?'Höhe ?':Math.round(a.alt*.3048)+' m';
const airAltL=a=>a.gnd?'am Boden':a.alt==null?'unbekannt':`ca. ${Math.round(a.alt*.3048)} m ü. M. (${a.alt} ft, barometrisch)`;
const AIR_SVG={h:c=>`<circle cx="16" cy="12" r="10.5" fill="none" stroke="#fff" stroke-width="1.3" stroke-dasharray="3 2.5" opacity=".9"/><ellipse cx="16" cy="12.5" rx="4.2" ry="6.2" fill="${c}" stroke="#0f2430" stroke-width="1.4"/><path d="M15 18h2v9h-2z" fill="${c}" stroke="#0f2430" stroke-width="1"/><path d="M12 26.5h8v2h-8z" fill="${c}" stroke="#0f2430" stroke-width=".9"/>`,
  p:c=>`<path d="M16 3l2 9 10 5v2l-10-3-.5 9 3.5 3v1l-5-1.5-5 1.5v-1l3.5-3-.5-9-10 3v-2l10-5z" fill="${c}" stroke="#0f2430" stroke-width="1.2" stroke-linejoin="round"/>`};
// Marker: Symbol nach Kurs gedreht (rot = Rettungshelikopter, gelb = Helikopter, blau = übrige), Beschriftung mit Name und Höhe; rot = Drehung auf dem Bildschirm (Kurs minus Kartendrehung)
function airIconHtml(a,age,rot){const h=a.cat==='A7'||!!a.rescue;
  return`<div class="airk${age>AIR_STALE_S?' old':''}${a.rescue?' resc':''}"><div class="airr" style="transform:rotate(${Math.round(rot||0)}deg)"><svg viewBox="0 0 32 32" width="32" height="32" aria-hidden="true">${AIR_SVG[h?'h':'p'](airCol(a))}</svg></div><span>${esc(airName(a))} · ${esc(airAltS(a))}</span></div>`}
function airPop(a,now,fc){const age=Math.max(0,Math.round(now-a.at)),vr=a.vr?(a.vr>0?'steigt ':'sinkt ')+(Math.abs(a.vr)*.00508).toFixed(1)+' m/s':null;
  const rows=[['Rufzeichen',a.cs],['Kennzeichen',a.reg],['Typ',a.desc||a.type],['Transponder',String(a.hex||'').toUpperCase()],['Höhe',airAltL(a)],['Geschwindigkeit',a.gs!=null?fmtKmh(Math.round(a.gs*1.852)):null],['Kurs',a.trk!=null?a.trk+'°':null],['Vertikal',vr],
    ['Nächster fester Standort',a.near?`${a.near.n} (${(a.near.m/1000).toFixed(1)} km)`:null],['Distanz zum PLS',a.pls_m!=null?(a.pls_m/1000).toFixed(1)+' km Luftlinie':null],['Standort',fc?fc(a.lat,a.lon):null],['Letzte Position',fmtT(a.at)+` (vor ${age} s)`]];
  return`<div class="airpop"><b>${esc(airName(a))}</b><span class="t">${a.rescue?'Rettungshelikopter':a.cat==='A7'?'Helikopter':'Luftfahrzeug'} · ADS-B</span><table>${rows.filter(r=>r[1]).map(r=>`<tr><td>${r[0]}</td><td>${esc(r[1])}</td></tr>`).join('')}</table></div>`}
// Marker je Transponder-Adresse nachführen statt neu zeichnen (ein offenes Popup bleibt offen und wird aktualisiert); fehlende entfernen
function airSync(map,layer,list,now,fc){const m=layer._air||(layer._air=new Map()),seen=new Set(),b=map.getBearing?map.getBearing():0;
  list.forEach(a=>{seen.add(a.hex);const ll=[a.lat,a.lon],html=airIconHtml(a,now-a.at,(a.trk||0)-b),ic=()=>L.divIcon({className:'',html,iconSize:[32,32],iconAnchor:[16,16]});let x=m.get(a.hex);
    if(!x){x={mk:L.marker(ll,{icon:ic(),zIndexOffset:1500,keyboard:false}).bindPopup(''),tr:L.polyline([],{weight:2,opacity:.75,dashArray:'4 4',interactive:false})};x.tr.addTo(layer);x.mk.addTo(layer);m.set(a.hex,x)}
    else{x.mk.setLatLng(ll);if(x.html!==html)x.mk.setIcon(ic())}
    x.html=html;x.a=a;x.tr.setLatLngs([...(a.trail||[]).map(p=>[p[1],p[2]]),ll]).setStyle({color:airCol(a)});x.mk.setPopupContent(airPop(a,now,fc))});
  m.forEach((x,k)=>{if(!seen.has(k)){layer.removeLayer(x.mk);layer.removeLayer(x.tr);m.delete(k)}})}
// Karte gedreht (leaflet-rotate): Symbole nachdrehen, damit der Kurs stimmt
function airRot(map,layer){const b=map.getBearing?map.getBearing():0;(layer._air||new Map()).forEach(x=>{const e=x.mk.getElement&&x.mk.getElement(),s=e&&e.querySelector('.airr');if(s)s.style.transform=`rotate(${Math.round((x.a.trk||0)-b)}deg)`})}
// Quellenangabe der Datenquelle unten auf der Karte (ODbL u. a.)
function airAttr(map,d){const ac=map.attributionControl;if(!ac)return;const t=d&&d.src&&(d.air||[]).length?`Luftlage: <a href="${esc(d.src.site)}" target="_blank" rel="noopener">${esc(d.src.name)}</a>`:'';if(map._airAt===t)return;if(map._airAt)ac.removeAttribution(map._airAt);if(t)ac.addAttribution(t);map._airAt=t}
const fmtT=ts=>new Date(ts*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit',second:'2-digit'});
/* ---------- Suchgebiet entlang des Flusslaufs (Einsatz-App und öffentliche Ansicht) ---------- */
const BANK_M=30;   // Breite des Ufergebiets pro Seite in Metern
const SNAP_M=300;  // maximale Distanz PLS zum Gewässer
// Radius des Gewässernetzes für eine Driftdistanz D, auf 1 km aufgerundet, damit alle Geräte dieselbe Abfrage stellen (Server-Cache)
// W (Issue #258): weiter laden, damit die ETA auch Positionen flussabwärts ausserhalb des Suchgebiets erreicht (netWant, in 5-km-Schritten)
const netRadius=(D,W)=>Math.ceil(Math.min(Math.max(5000,D*1.3,W||0),30000)/1000)*1000;
// Radius, den die Positionen far ([{lat, lon, max}], max = höchstens so weit vom PLS, Standard 30 km) für die ETA brauchen; 1 km Reserve, 5-km-Schritte,
// damit alle Geräte dieselbe Abfrage stellen und nicht jede kleine Verschiebung neu lädt
const netWant=(s,far)=>{let w=0;for(const q of far||[]){if(q.lat==null||q.lon==null)continue;const d=geoDist(s,q);if(d<=Math.min(q.max||30000,30000))w=Math.max(w,d)}return w?Math.min(Math.ceil((w+1000)/5000)*5000,30000):0};
const geoDist=(a,b)=>L.latLng(a.lat,a.lon).distanceTo([b.lat,b.lon]);
// feste Standorte mit pts (Issue #96, #134): line 1 = Linie (z. B. Fahrrinne, 2–200 Punkte, breiter Strich), sonst Bereich (Fläche); o = Stil der Fläche
const placeGeo=(f,o)=>f.line?L.polyline(f.pts,{...o,weight:Math.max(4,(o.weight||0)+2),opacity:.95,fill:false}):L.polygon(f.pts,o);
const lineKm=pts=>pts.reduce((s,p,i)=>i?s+L.latLng(pts[i-1]).distanceTo(p):0,0)/1000;
// Markierungen der Einsatzleitung (pois): Kategorie im Fenster «Ansicht» je Art (Linien: Issue #150)
const poiVk=p=>p.kind==='area'?'ar':p.kind==='line'?'ln':'pt';
// Punkt auf halber Länge einer Linie (wie lineMid im Server)
function lineMidLL(pts){const d=[0];for(let i=1;i<pts.length;i++)d.push(d[i-1]+L.latLng(pts[i-1]).distanceTo(pts[i]));const h=d[d.length-1]/2;
  for(let i=1;i<pts.length;i++)if(d[i]>=h){const f=d[i]>d[i-1]?(h-d[i-1])/(d[i]-d[i-1]):0;return L.latLng(pts[i-1][0]+(pts[i][0]-pts[i-1][0])*f,pts[i-1][1]+(pts[i][1]-pts[i-1][1])*f)}return L.latLng(pts[0])}
const kmTxt=km=>km.toFixed(km<10?2:1);
const placeShape=f=>!f.pts?'':f.line?'Linie, ca. '+lineKm(f.pts).toFixed(lineKm(f.pts)<10?2:1)+' km':'Bereich';
// Overpass-Antwort → Wege und Verknüpfungen über gemeinsame Knoten
function riverNet(j){if(!j||!j.elements)throw new Error('ungültige Antwort');
  const ways=j.elements.filter(e=>e.geometry&&e.nodes),byNode=new Map();
  ways.forEach(w=>w.nodes.forEach((n,k)=>{(byNode.get(n)||byNode.set(n,[]).get(n)).push({w,k})}));return{ways,byNode}}
// Gewässernetz als Graph (Werkzeug Flussdistanz, Einsatzkonzepte «entlang Gewässer»): Knoten-ID → {id, lat, lon, adj:[[Nachbar, Meter, 1 = in Fliessrichtung]]}
function rdBuild(j){const g=new Map(),node=(id,p)=>g.get(id)||g.set(id,{id,lat:p.lat,lon:p.lon,adj:[]}).get(id);
  j.elements.filter(w=>w.geometry&&w.nodes).forEach(w=>{for(let k=1;k<w.nodes.length;k++){const u=node(w.nodes[k-1],w.geometry[k-1]),v=node(w.nodes[k],w.geometry[k]),d=L.latLng(u.lat,u.lon).distanceTo([v.lat,v.lon]);u.adj.push([v.id,d,1]);v.adj.push([u.id,d,0])}});return g}
// nächster Punkt auf einem Gewässerabschnitt u → v (in Fliessrichtung); du/dv = Meter bis zu den Enden, e = Abstand zum gewählten Punkt
function rdSnap(g,p){let best=null;const ky=111320,kx=ky*Math.cos(p.lat*Math.PI/180);
  g.forEach(u=>u.adj.forEach(([vid,d,f])=>{if(!f)return;const v=g.get(vid),ax=(u.lon-p.lng)*kx,ay=(u.lat-p.lat)*ky,dx=(v.lon-u.lon)*kx,dy=(v.lat-u.lat)*ky,l2=dx*dx+dy*dy,t=l2?Math.max(0,Math.min(1,-(ax*dx+ay*dy)/l2)):0,e=Math.hypot(ax+t*dx,ay+t*dy);
    if(!best||e<best.e)best={e,u:u.id,v:vid,du:d*t,dv:d*(1-t),ll:[u.lat+(v.lat-u.lat)*t,u.lon+(v.lon-u.lon)*t]}}));return best}
// kürzeste Wege (Dijkstra mit Binärheap); dir = nur in Fliessrichtung
function rdDijkstra(g,src,dir){const D=new Map(),P=new Map(),h=[];
  const push=(c,id)=>{h.push([c,id]);let i=h.length-1;while(i){const q=(i-1)>>1;if(h[q][0]<=h[i][0])break;[h[q],h[i]]=[h[i],h[q]];i=q}};
  const pop=()=>{const t=h[0],x=h.pop();if(h.length){h[0]=x;let i=0;for(;;){const l=2*i+1,r=l+1;let m=i;if(l<h.length&&h[l][0]<h[m][0])m=l;if(r<h.length&&h[r][0]<h[m][0])m=r;if(m===i)break;[h[m],h[i]]=[h[i],h[m]];i=m}}return t};
  src.forEach(([id,c])=>{if(!D.has(id)||c<D.get(id)){D.set(id,c);P.set(id,null);push(c,id)}});
  while(h.length){const[c,id]=pop();if(c>D.get(id))continue;g.get(id).adj.forEach(([n,d,f])=>{if(dir&&!f)return;const nc=c+d;if(!D.has(n)||nc<D.get(n)){D.set(n,nc);P.set(n,id);push(nc,n)}})}
  return{D,P}}
// Weg vom Lotpunkt A zum Lotpunkt B: {d: Meter, pts: [[lat,lon],…]} oder null
function rdPath(g,A,B,dir){let best=null;
  if(A.u===B.u&&A.v===B.v&&(!dir||B.du>=A.du))best={d:Math.abs(B.du-A.du),nodes:[]}; // gleicher Abschnitt
  const{D,P}=rdDijkstra(g,dir?[[A.v,A.dv]]:[[A.u,A.du],[A.v,A.dv]],dir);
  (dir?[[B.u,B.du]]:[[B.u,B.du],[B.v,B.dv]]).forEach(([end,add])=>{if(!D.has(end))return;const d=D.get(end)+add;
    if(!best||d<best.d){const nodes=[];for(let n=end;n!=null;n=P.get(n))nodes.unshift(n);best={d,nodes}}});
  return best&&{d:best.d,pts:[A.ll,...best.nodes.map(n=>[g.get(n).lat,g.get(n).lon]),B.ll]}}
// Gewässernetz über den Server (r = overpass bzw. public/net). Erreicht der Server Overpass nicht (502 mit query), fragt das Gerät
// Overpass selbst mit der Abfrage und den Servern (Reihenfolge aus der Verwaltung) des Servers (andere IP-Adresse, Issue #28) und
// liefert das Ergebnis über put für den Cache aller ab. Mit put (Einsatz-App, angemeldet) meldet es jeden Versuch für die Statistik (overpass/stat, Issue #45).
async function overpassNet(r,body,put){try{return await api(r,body)}catch(e){const q=e.data&&e.data.query;if(!q)throw e;
  const tries=[],stat=()=>{if(put&&tries.length)api('overpass/stat',{results:tries}).catch(()=>{})};
  for(const url of e.data.servers||[]){const ac=new AbortController(),to=setTimeout(()=>ac.abort(),30000),t=Date.now(),bad=err=>tries.push({url,ok:0,ms:Date.now()-t,err});try{
    const res=await fetch(url,{method:'POST',body:new URLSearchParams({data:q}),signal:ac.signal});if(!res.ok){bad('HTTP '+res.status);continue}
    const j=await res.json();if(!j.elements){bad('Ungültige Antwort');continue}
    tries.push({url,ok:1,ms:Date.now()-t});stat();
    if(put)api(put,{...body,elements:j.elements.map(({type,id,nodes,geometry,tags})=>({type,id,nodes,geometry,tags:{waterway:tags&&tags.waterway,name:tags&&tags.name}}))}).catch(()=>{});
    return j}catch(x){bad(x.name==='AbortError'?'Zeitüberschreitung':x instanceof SyntaxError?'Ungültige Antwort':'Keine Antwort')}finally{clearTimeout(to)}}
  stat();
  throw e}}
// Weg ab Punkt k flussabwärts über rem Meter, an Verzweigungen alle Äste. Liefert Linien ab dem Startpunkt, null = von hier aus schon verfolgt.
// Verzweigungen: am Ende des Weges alle anschliessenden Wege, unterwegs Wege, die an einem Knoten beginnen (Issue #40: Seitenarm, Kanal;
// in OSM beginnt der Arm oft mitten im Weg des Hauptflusses). Jede Linie endet am ersten Posten (ctx.posts, ctx.cut = Text, wo es endet)
// bzw. an der ersten Flusssperre (Issue #182: feste Standorte mit Wirkung «begrenzt Suchgebiet»; Punkte wie Posten, Linien und Ränder von Bereichen über ctx.segs, wo der Fluss sie schneidet).
// ctx.done verhindert, dass derselbe Einstieg (Weg, Knoten) mehrfach verfolgt wird, wenn Arme wieder zusammenfliessen.
// Geschwindigkeit je Abschnitt (flow_area.reaches, Server flowAreaPub): rel = Geschwindigkeit im Abschnitt ÷ Grundgeschwindigkeit. Die Strecken zählen dann
// in «Grundmetern» (Länge ÷ rel), so endet das Suchgebiet nach derselben Zeit. Zuordnung einer Strecke des Gewässernetzes zum nächsten Abschnitt (≤ REL_M), am Netz zwischengespeichert.
const REL_M=120;
function relCtx(net,fa,flow){const rs=((fa&&fa.reaches)||[]).filter(r=>r.v!=null&&r.v>0&&r.pts&&r.pts.length>1);if(!rs.length||!flow)return null;
  const key=JSON.stringify(rs.map(r=>[r.id,r.v]))+'|'+flow,c=net._rel;if(c&&c.key===key)return c;
  const segs=[];rs.forEach(r=>{const rel=r.v/flow;for(let i=1;i<r.pts.length;i++){const a={lat:r.pts[i-1][0],lon:r.pts[i-1][1]},b={lat:r.pts[i][0],lon:r.pts[i][1]},m=.002;
    segs.push({a,b,rel,s:Math.min(a.lat,b.lat)-m,n:Math.max(a.lat,b.lat)+m,w:Math.min(a.lon,b.lon)-m*1.5,e:Math.max(a.lon,b.lon)+m*1.5})}});
  return net._rel={key,segs,m:new Map()}}
function relOf(ctx,w,j){const c=ctx.rel;if(!c)return 1;const k=w.id+':'+j;let v=c.m.get(k);if(v!==undefined)return v;
  const a=w.geometry[j],b=w.geometry[j+1],p={lat:(a.lat+b.lat)/2,lon:(a.lon+b.lon)/2};let bd=REL_M;v=1;
  for(const q of c.segs){if(p.lat<q.s||p.lat>q.n||p.lon<q.w||p.lon>q.e)continue;const d=segDist(q.a,q.b,p);if(d<bd){bd=d;v=q.rel}}
  c.m.set(k,v);return v}
function riverFollow(net,w,k,rem,seen,ctx){const key=w.id+':'+k;if((ctx.done.get(key)??-1)>=rem)return null;ctx.done.set(key,rem);
  const pts=[w.geometry[k]],out=[],last=w.geometry.length-1;seen=new Set(seen).add(w.id);
  // abgesuchte Strecken (Issue #243): verfolgte Strecke des Weges in Metern ab Wegbeginn (ctx.cov)
  const C=ctx.cov?wayCum(w):null,cv=(j,f)=>{if(C)covAdd(ctx.cov,w,C[k],C[j]+(C[j+1]-C[j])*f)};
  const post=p=>{const po=ctx.posts.find(q=>geoDist(p,q)<(q.r||120));if(po)ctx.cut=po.cut||'am Posten '+po.name;return!!po};
  const sub=(e,r)=>{const s=riverFollow(net,e.w,e.k,r,seen,ctx);return s?s.map(b=>pts.concat(b.slice(1))):[]};
  if(post(pts[0]))return[pts];
  for(let j=k;j<last;j++){
    for(const e of net.byNode.get(w.nodes[j])||[])if(e.k===0&&e.w!==w&&!seen.has(e.w.id))out.push(...sub(e,rem));
    const a=w.geometry[j],b=w.geometry[j+1],d=geoDist(a,b)/relOf(ctx,w,j),x1=segHit(ctx.segs,a,b),x2=postHit(ctx.posts,a,b),x=x1&&x2?(x1.t<x2.t?x1:x2):x1||x2;
    if(x&&d*x.t<rem){pts.push({lat:a.lat+(b.lat-a.lat)*x.t,lon:a.lon+(b.lon-a.lon)*x.t});ctx.cut=x.cut;cv(j,x.t);return[pts,...out]}
    if(d>=rem){const f=rem/d;pts.push({lat:a.lat+(b.lat-a.lat)*f,lon:a.lon+(b.lon-a.lon)*f});cv(j,f);return[pts,...out]}
    pts.push(b);rem-=d;if(post(b)){cv(j,1);return[pts,...out]}}
  cv(last-1,1);const nx=(net.byNode.get(w.nodes[last])||[]).filter(e=>!seen.has(e.w.id)&&e.k<e.w.geometry.length-1).flatMap(e=>sub(e,rem));
  return nx.length?[...nx,...out]:[pts,...out]}
// Flusssperren (Issue #182) aus stops ({name, why, lat, lon, pts, line}): Punkte als Posten, Linien und Ränder von Bereichen als Strecken
function stopCtx(stops){const posts=[],segs=[];(stops||[]).forEach(s=>{const cut=s.name?'an «'+s.name+'»'+(s.why?' ('+s.why+')':''):'an einer Flusssperre';
  if(!s.pts){posts.push({lat:s.lat,lon:s.lon,cut});return}const p=s.pts.map(q=>({lat:q[0],lon:q[1]}));if(!s.line)p.push(p[0]);
  for(let i=1;i<p.length;i++)segs.push({a:p[i-1],b:p[i],cut,s:Math.min(p[i-1].lat,p[i].lat),n:Math.max(p[i-1].lat,p[i].lat),w:Math.min(p[i-1].lon,p[i].lon),e:Math.max(p[i-1].lon,p[i].lon)})});return{posts,segs}}
// erste Strecke aus segs, die a → b schneidet: {t: Anteil auf a → b, cut}
function segHit(segs,a,b){if(!segs||!segs.length)return null;let best=null;const s=Math.min(a.lat,b.lat),n=Math.max(a.lat,b.lat),w=Math.min(a.lon,b.lon),e=Math.max(a.lon,b.lon);
  segs.forEach(q=>{if(q.n<s||q.s>n||q.e<w||q.w>e)return;const dx=b.lon-a.lon,dy=b.lat-a.lat,ex=q.b.lon-q.a.lon,ey=q.b.lat-q.a.lat,den=dx*ey-dy*ex;if(!den)return;
    const t=((q.a.lon-a.lon)*ey-(q.a.lat-a.lat)*ex)/den,u=((q.a.lon-a.lon)*dy-(q.a.lat-a.lat)*dx)/den;if(t>1e-9&&t<=1&&u>=0&&u<=1&&(!best||t<best.t))best={t,cut:q.cut}});return best}
// erster Posten bzw. Punkt-Sperre (< 120 m) zwischen zwei Punkten des Flusslaufs (Issue #182: die Punkte liegen in OSM teils Hunderte Meter auseinander)
function postHit(posts,a,b){let best=null;const ky=111320;(posts||[]).forEach(q=>{const kx=ky*Math.cos(q.lat*Math.PI/180),ax=(a.lon-q.lon)*kx,ay=(a.lat-q.lat)*ky,dx=(b.lon-a.lon)*kx,dy=(b.lat-a.lat)*ky,l=dx*dx+dy*dy;if(!l)return;
  const t=-(ax*dx+ay*dy)/l;if(t<=0||t>1)return;if(Math.hypot(ax+t*dx,ay+t*dy)<(q.r||120)&&(!best||t<best.t))best={t,cut:q.cut||'am Posten '+q.name}});return best}
// Posten und Punkt-Sperren auf den nächsten Wasserlauf setzen (r = 3 m): sonst beendet ein Punkt nahe einer Verzweigung beide Arme,
// er gilt aber nur für den Arm, an dem er steht. Weiter als 120 m von jedem Wasserlauf bleibt er, wie er ist.
function snapPost(net,q){const ky=111320,kx=ky*Math.cos(q.lat*Math.PI/180);let bd=120,bp=null;
  net.ways.forEach(w=>{const g=w.geometry;for(let j=1;j<g.length;j++){const a=g[j-1],b=g[j],ax=(a.lon-q.lon)*kx,ay=(a.lat-q.lat)*ky,dx=(b.lon-a.lon)*kx,dy=(b.lat-a.lat)*ky,l=dx*dx+dy*dy,
    t=l?Math.max(0,Math.min(1,-(ax*dx+ay*dy)/l)):0,d=Math.hypot(ax+t*dx,ay+t*dy);if(d<bd){bd=d;bp={lat:a.lat+(b.lat-a.lat)*t,lon:a.lon+(b.lon-a.lon)*t}}}});
  return bp?Object.assign({},q,bp,{r:3}):q}
// Abstand von p zur Strecke a → b in Metern (eben gerechnet)
const segDist=(a,b,p)=>{const ky=111320,kx=ky*Math.cos(p.lat*Math.PI/180),ax=(a.lon-p.lon)*kx,ay=(a.lat-p.lat)*ky,dx=(b.lon-a.lon)*kx,dy=(b.lat-a.lat)*ky,l=dx*dx+dy*dy,t=l?Math.max(0,Math.min(1,-(ax*dx+ay*dy)/l)):0;return Math.hypot(ax+t*dx,ay+t*dy)};
function corridor(pts,w){const C=L.CRS.EPSG3857,k=w/Math.cos(pts[0].lat*Math.PI/180),P=pts.map(p=>C.project(L.latLng(p.lat,p.lon))),A=[],B=[];
  P.forEach((p,j)=>{const a=P[Math.max(0,j-1)],b=P[Math.min(P.length-1,j+1)];let dx=b.x-a.x,dy=b.y-a.y;const n=Math.hypot(dx,dy)||1;dx/=n;dy/=n;
    A.push(C.unproject(L.point(p.x-dy*k,p.y+dx*k)));B.push(C.unproject(L.point(p.x+dy*k,p.y-dx*k)))});return A.concat(B.reverse())}
// Suchgebiet ab PLS (i) über die Driftdistanz D, endet am ersten Posten (posts: [{lat,lon,name}]) bzw. an der ersten Flusssperre (stops); null = kein Gewässer nahe der PLS
function riverArea(net,i,D,posts,stops,rel,cov){let best=null,bd=1e12;net.ways.forEach(w=>w.geometry.forEach((g,k)=>{const d=geoDist(g,i);if(d<bd){bd=d;best={w,k}}}));
  if(!best||bd>SNAP_M)return null;const r={lines:[],polys:[],cutBy:null,maxLen:0};
  const sc=stopCtx(stops),ctx={posts:posts.concat(sc.posts).map(q=>snapPost(net,q)),segs:sc.segs,done:new Map(),cut:null,rel,cov};
  (riverFollow(net,best.w,best.k,D,new Set(),ctx)||[]).forEach(pts=>{
    if(pts.length<2)return;let len=0;for(let j=1;j<pts.length;j++)len+=geoDist(pts[j-1],pts[j]);r.maxLen=Math.max(r.maxLen,len);
    r.lines.push(pts);r.polys.push(corridor(pts,BANK_M))});
  r.cutBy=ctx.cut;return r}
// ETA (Issue #258): Distanz entlang des Gewässers vom PLS (i) bis zur Stelle, an der der Flusslauf flussabwärts an pt vorbeiführt (höchstens ETA_M
// daneben), mit denselben Regeln wie das Suchgebiet (alle Arme, endet an Posten und Flusssperren); null = nicht flussabwärts erreichbar bzw. ausserhalb
// des geladenen Gewässernetzes. Zwischengespeichert am Netz (pk = Schlüssel der Posten und Sperren), damit die Listen bei jedem Zeichnen nicht neu suchen.
const ETA_M=150,ETA_MAX=60000;
function segProj(a,b,p){const ky=111320,kx=ky*Math.cos(p.lat*Math.PI/180),ax=(a.lon-p.lon)*kx,ay=(a.lat-p.lat)*ky,dx=(b.lon-a.lon)*kx,dy=(b.lat-a.lat)*ky,l=dx*dx+dy*dy,t=l?Math.max(0,Math.min(1,-(ax*dx+ay*dy)/l)):0;return{t,d:Math.hypot(ax+t*dx,ay+t*dy)}}
function riverReach(net,i,pt,posts,stops,pk,rel){const c=net._eta||(net._eta={ctx:new Map(),d:new Map()}),ck=srcKey(i)+'|'+pk;let x=c.ctx.get(ck);
  if(x===undefined){let best=null,bd=1e12;net.ways.forEach(w=>w.geometry.forEach((g,k)=>{const d=geoDist(g,i);if(d<bd){bd=d;best={w,k}}}));
    const sc=stopCtx(stops);x=!best||bd>SNAP_M?null:{best,posts:posts.concat(sc.posts).map(q=>snapPost(net,q)),segs:sc.segs};c.ctx.set(ck,x)}
  if(!x)return null;const dk=ck+'|'+pt.lat.toFixed(5)+','+pt.lon.toFixed(5);if(c.d.has(dk))return c.d.get(dk);
  const o={d:null};reachWalk(net,x.best.w,x.best.k,0,new Set(),{posts:x.posts,segs:x.segs,done:new Map(),rel},pt,o);c.d.set(dk,o.d);return o.d}
// wie riverFollow, aber mit zurückgelegter Distanz acc statt Restdistanz; o.d = kürzeste Distanz bis pt
function reachWalk(net,w,k,acc,seen,ctx,pt,o){if(o.d!=null&&acc>=o.d)return;const key=w.id+':'+k;if((ctx.done.get(key)??Infinity)<=acc)return;ctx.done.set(key,acc);
  seen=new Set(seen).add(w.id);const last=w.geometry.length-1,hit=v=>{if(o.d==null||v<o.d)o.d=v},post=p=>ctx.posts.some(q=>geoDist(p,q)<(q.r||120));
  if(post(w.geometry[k])){if(geoDist(w.geometry[k],pt)<ETA_M)hit(acc);return}
  // c = nächste Stelle im Band ETA_M: erst wenn der Abstand wieder zunimmt (bzw. am Ende des Weges), gilt sie als Treffer
  let c=null;const done=()=>{if(c)hit(c.v)};
  for(let j=k;j<last;j++){
    for(const e of net.byNode.get(w.nodes[j])||[])if(e.k===0&&e.w!==w&&!seen.has(e.w.id))reachWalk(net,e.w,e.k,acc,seen,ctx,pt,o);
    const a=w.geometry[j],b=w.geometry[j+1],d=geoDist(a,b)/relOf(ctx,w,j),x1=segHit(ctx.segs,a,b),x2=postHit(ctx.posts,a,b),x=x1&&x2?(x1.t<x2.t?x1:x2):x1||x2,pr=segProj(a,b,pt);
    if(pr.d<ETA_M&&(!x||pr.t*d<=x.t*d+50)){if(c&&pr.d>=c.m)return done();c={v:acc+pr.t*d,m:pr.d}}else if(c)return done(); // eine Stelle direkt am Posten bzw. an der Sperre zählt noch (z. B. der Posten selbst)
    if(x)return done();acc+=d;if(acc>ETA_MAX||!c&&o.d!=null&&acc>=o.d)return done();if(post(b)){if(geoDist(b,pt)<ETA_M&&(!c||geoDist(b,pt)<c.m))c={v:acc,m:0};return done()}}
  done();if(o.d!=null&&acc>=o.d)return;
  for(const e of net.byNode.get(w.nodes[last])||[])if(!seen.has(e.w.id)&&e.k<e.w.geometry.length-1)reachWalk(net,e.w,e.k,acc,seen,ctx,pt,o)}
// Suchgebiet aus mehreren PLS (Issue #24): srcs = sources des Servers ([{lat,lon,at,own,names}], vermisste Rettlinge bzw. PLS des Einsatzes),
// nets = Map je PLS (srcKey) mit dem Gewässernetz, get(s,R) liefert die Overpass-Antwort für einen PLS, redraw nach dem Laden.
// Ergebnis: polys/lines (entlang Gewässer), circles (Rückfall {lat,lon,r}), info (Text), parts (je PLS: key, names, lat/lon, polys, circles), rs = Rettlinge (für den Hinweis ohne PLS),
// eta(lat, lon) (Issue #258): wann das Suchgebiet entlang des Gewässers eine Stelle flussabwärts erreicht, {at, d = Meter bis dorthin}, {inside: 1} = schon erreicht, null = nicht (oder unbekannt)
const srcKey=s=>s.lat.toFixed(6)+','+s.lon.toFixed(6);
// Schlüssel eines Teilgebiets: PLS mit Zeitpunkt, wie die Zusammenfassung in plsSources()
const partKey=(lat,lon,at)=>lat.toFixed(6)+','+lon.toFixed(6)+'@'+at;
const fmtDT=ts=>new Date(ts*1000).toLocaleString(LOC,{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'});
// fa = flow_area des Servers: pct = Zuschlag auf die Driftdistanz in %, reaches = Geschwindigkeit je Abschnitt (flow = Grundgeschwindigkeit)
function searchArea(srcs,nets,flow,now,posts,get,redraw,rs,stops,far,fa){const pc=fa&&fa.pct?Math.max(-90,+fa.pct):0,fz=1+pc/100,mx=Math.max(1,...((fa&&fa.reaches)||[]).filter(x=>x.v>0).map(x=>flow?x.v/flow:1));const r={polys:[],lines:[],circles:[],info:[],parts:[],eta:()=>null,cov:new Map()},reach=[];
  if(!srcs.length){const miss=(rs||[]).filter(x=>!x.rescued_at&&x.lat==null);
    r.info.push(!(rs||[]).length?'Suchgebiet: Kein PLS gesetzt.':miss.length?'Suchgebiet: Kein PLS für '+miss.map(x=>'«'+x.name+'»').join(', ')+'. PLS des Einsatzes oder der Rettlinge setzen.':'Suchgebiet: Alle Rettlinge gefunden.');return r}
  if(!flow){r.info.push('Suchgebiet: Fliessgeschwindigkeit fehlt.');return r}
  srcs.forEach(s=>{const D=flow*fz*(now-s.at),k=srcKey(s),who=s.names&&s.names.length?' «'+s.names.join('», «')+'»':'',lbl=srcs.length>1||who?`Suchgebiet ab PLS${who} (${fmtDT(s.at)}): `:'Suchgebiet: ';
    if(D<=0){r.info.push(lbl+'Der Zeitpunkt des PLS liegt in der Zukunft.');return}
    const p={key:partKey(s.lat,s.lon,s.at),names:s.names||[],lat:s.lat,lon:s.lon,polys:[],circles:[]};r.parts.push(p);
    let n=nets.get(k);const W=netWant(s,far);
    if(!n||(!n.loading&&((!n.fail&&(n.R<D*mx*1.1||n.R<W)&&n.R<30000)||(n.fail&&Date.now()>n.retryAt)))){const R=netRadius(D*mx,W),old=n;n={...(old||{}),loading:true};nets.set(k,n);
      get(s,R).then(j=>({R,...riverNet(j)})).catch(e=>({R,fail:true,err:e.message,retryAt:Date.now()+20000})).then(v=>{if(nets.get(k)===n){nets.set(k,v);redraw()}})}
    const circle=why=>{const c={lat:s.lat,lon:s.lon,r:D};r.circles.push(c);p.circles.push(c);r.info.push(lbl+why+' Darstellung als Kreis, Radius '+Math.round(D)+' m.')};
    if(n.fail)return circle('Gewässernetz nicht verfügbar ('+n.err+'), neuer Versuch folgt.');
    if(!n.ways)return circle('Gewässernetz wird geladen.');
    const rel=relCtx(n,fa,flow),a=riverArea(n,s,D,posts,stops,rel,r.cov);if(!a)return circle('Kein Gewässer nahe der PLS.');reach.push({s,D,n,rel});
    r.polys.push(...a.polys);r.lines.push(...a.lines);p.polys.push(...a.polys);
    r.info.push(lbl+`${(a.maxLen/1000).toFixed(1)} km Flusslauf ab PLS (Driftdistanz ${Math.round(D)} m${pc?', Zuschlag '+(pc>0?'+':'')+pc+' %':''}${rel?', mit Geschwindigkeit je Abschnitt':''}), Ufergebiet ${BANK_M} m je Seite`+(a.cutBy?`, endet ${a.cutBy}.`:'.'))});
  // Kurzfassung bei mehreren PLS (Hinweis unten in der Karte, Details per Klick)
  if(srcs.length>1){const riv=r.parts.filter(p=>p.polys.length).length,circ=r.parts.length-riv,none=srcs.length-r.parts.length;
    r.short=`Suchgebiet aus ${srcs.length} PLS: ${riv} entlang Gewässer`+(circ?`, ${circ} als Kreis`:'')+(none?`, ${none} ohne Gebiet`:'')}
  if(reach.length){const pk=JSON.stringify([posts.map(q=>[q.lat,q.lon]),(stops||[]).map(q=>[q.lat,q.lon,q.pts]),fz]);
    r.eta=(lat,lon)=>{let best=null;for(const q of reach){const d=riverReach(q.n,q.s,{lat,lon},posts,stops,pk+(q.rel?q.rel.key:''),q.rel);if(d==null)continue;if(d<=q.D)return{inside:1};const at=q.s.at+d/(flow*fz);if(!best||at<best.at)best={at,d:d-q.D}}return best}}
  return r}
/* ---------- Abgesuchte Strecken im Suchgebiet (Issue #243) ---------- */
// Das Suchgebiet wird entlang der OSM-Wege in Abschnitte von SEG_M geteilt; Schlüssel «Weg-ID:Nummer» (Nummer ab Wegbeginn), damit er stabil bleibt,
// wenn sich das Suchgebiet ausdehnt. searchArea liefert in cov je Weg die verfolgten Strecken (Meter ab Wegbeginn, riverFollow); nativ inc/swept.dart.
const SEG_M=50;
// Meter ab Wegbeginn je Punkt des Weges (am Weg zwischengespeichert)
const wayCum=w=>w._cum||(w._cum=w.geometry.reduce((c,p,j)=>(c.push(j?c[j-1]+geoDist(w.geometry[j-1],p):0),c),[]));
function covAdd(cov,w,a,b){if(!(b>a))return;let e=cov.get(w.id);if(!e)cov.set(w.id,e={w,r:[]});e.r.push([a,b])}
// Punkte des Weges zwischen s0 und s1 Metern ab Wegbeginn
function wayCut(w,C,s0,s1){const g=w.geometry,at=s=>{let j=0;while(j<C.length-2&&C[j+1]<s)j++;const f=C[j+1]>C[j]?Math.min(1,Math.max(0,(s-C[j])/(C[j+1]-C[j]))):0;return{lat:g[j].lat+(g[j+1].lat-g[j].lat)*f,lon:g[j].lon+(g[j+1].lon-g[j].lon)*f}};
  const r=[at(s0)];for(let j=0;j<C.length;j++)if(C[j]>s0&&C[j]<s1)r.push(g[j]);r.push(at(s1));return r}
// Abschnitte aus cov: [{k, w (Weg-ID), i, pts [{lat,lon}], len, next (Schlüssel der Nachbarn: nächster Abschnitt des Weges und Abschnitte anderer Wege am selben Knoten)}]
function sweptSegs(cov){const out=new Map(),at=new Map();
  cov.forEach(e=>{const w=e.w,C=wayCum(w);if(C.length<2)return;
    const rs=e.r.slice().sort((a,b)=>a[0]-b[0]),m=[];rs.forEach(x=>{const l=m[m.length-1];if(l&&x[0]<=l[1]+1)l[1]=Math.max(l[1],x[1]);else m.push(x.slice())});
    m.forEach(([a,b])=>{for(let i=Math.floor(a/SEG_M);i*SEG_M<b;i++){const s0=Math.max(a,i*SEG_M),s1=Math.min(b,(i+1)*SEG_M),k=w.id+':'+i;if(s1-s0<1)continue;
      const o=out.get(k);if(o&&o.len>=s1-s0)continue;out.set(k,{k,w:w.id,i,pts:wayCut(w,C,s0,s1),len:s1-s0,next:[]})}})});
  // Knoten → Abschnitt je Weg (am Rand zweier Abschnitte der vorhandene), für die Verbindung an Verzweigungen und Zusammenflüssen
  cov.forEach(e=>{const w=e.w,C=wayCum(w);w.nodes.forEach((n,j)=>{const i=Math.floor(C[j]/SEG_M),k=[w.id+':'+i,w.id+':'+(i-1)].find(x=>out.has(x)&&(x.endsWith(':'+i)||C[j]-i*SEG_M<1));
    if(k)(at.get(n)||at.set(n,[]).get(n)).push(k)})});
  out.forEach(s=>{const n=s.w+':'+(s.i+1);if(out.has(n))s.next.push(n)});
  at.forEach(ks=>{for(let j=1;j<ks.length;j++)if(ks[j]!==ks[0]&&!out.get(ks[0]).next.includes(ks[j]))out.get(ks[0]).next.push(ks[j])});return[...out.values()]}
// Abdeckung: d = {pts: Map «lat,lon» → [lat, lon, at, uid], segs: Map Schlüssel → [at, v, uid]} (incident/swept), m = Sichtweite über das Ufergebiet hinaus.
// Ein Abschnitt gilt als abgesucht mit der letzten Standortmeldung höchstens BANK_M + m von der Gewässerachse; «abgesucht» der Einsatzleitung zählt mit
// seinem Zeitpunkt, «nicht abgesucht» setzt zurück (Meldungen davor zählen nicht mehr). Ergebnis je Abschnitt s.at, s.uid, s.man (1 = von Hand), s.rst (zurückgesetzt um).
function sweptCalc(segs,d,m){const R=BANK_M+(m||0),G=500,cell=new Map();
  (d&&d.pts||new Map()).forEach(p=>{const c=Math.floor(p[0]*G)+':'+Math.floor(p[1]*G);(cell.get(c)||cell.set(c,[]).get(c)).push(p)});
  segs.forEach(s=>{const mk=d&&d.segs&&d.segs.get(s.k),rst=mk&&!mk[1]?mk[0]:0;let at=0,uid=null,man=0;
    const la=s.pts.map(p=>p.lat),lo=s.pts.map(p=>p.lon),dy=R/111320,dx=R/(111320*Math.cos(la[0]*Math.PI/180));
    for(let y=Math.floor((Math.min(...la)-dy)*G);y<=Math.floor((Math.max(...la)+dy)*G);y++)for(let x=Math.floor((Math.min(...lo)-dx)*G);x<=Math.floor((Math.max(...lo)+dx)*G);x++)
      (cell.get(y+':'+x)||[]).forEach(p=>{if(p[2]<=at||p[2]<rst)return;const q={lat:p[0],lon:p[1]};for(let j=1;j<s.pts.length;j++)if(segDist(s.pts[j-1],s.pts[j],q)<=R){at=p[2];uid=p[3];return}});
    if(mk&&mk[1]&&mk[0]>=at){at=mk[0];uid=mk[2];man=1}s.at=at||null;s.uid=uid;s.man=man;s.rst=rst||null});return segs}
// zusammenhängende Strecken mit demselben Zustand (abgesucht ja/nein) über die Nachbarn; Ergebnis Map Schlüssel → Gruppe {keys, len, on, mid}
function sweptRuns(segs){const by=new Map(segs.map(s=>[s.k,s])),par=new Map(segs.map(s=>[s.k,s.k])),f=k=>{while(par.get(k)!==k){par.set(k,par.get(par.get(k)));k=par.get(k)}return k};
  segs.forEach(s=>s.next.forEach(n=>{const t=by.get(n);if(t&&!!t.at===!!s.at)par.set(f(s.k),f(n))}));const g=new Map(),r=new Map();
  segs.forEach(s=>{const k=f(s.k);let x=g.get(k);if(!x)g.set(k,x={keys:[],segs:[],len:0,on:!!s.at});x.keys.push(s.k);x.segs.push(s);x.len+=s.len;r.set(s.k,x)});
  g.forEach(x=>{const s=x.segs[Math.floor(x.segs.length/2)];x.mid=s.pts[Math.floor(s.pts.length/2)]});return r}
// Kurzfassung für den Hinweis zum Suchgebiet: Anteil abgesucht (nach Länge) und grösste Lücke
function sweptSum(segs){let tot=0,on=0;segs.forEach(s=>{tot+=s.len;if(s.at)on+=s.len});if(!tot)return null;let gap=null;
  new Set(sweptRuns(segs).values()).forEach(x=>{if(!x.on&&(!gap||x.len>gap.len))gap=x});return{pct:Math.round(on/tot*100),on,tot,gap}}
/* ---------- Fotos mit Standort (Issue #305) ---------- */
// Bild über photo/get mit Token (t = Vorschaubild, q = Zusatz wie &my=1); im Demo-Modus als Data-URL aus demo.js
async function phBlob(id,t,q=''){if(typeof DEMO!=='undefined'&&DEMO){const r=await api(`photo/get&id=${id}${t?'&t=1':''}`);return(await fetch(r.src)).blob()}
  const r=await fetch(`${API}?r=photo/get&id=${id}${t?'&t=1':''}${q}`,{headers:{'X-Token':token||''}});if(!r.ok){const j=await r.json().catch(()=>({}));throw new Error(j.error||'HTTP '+r.status)}return r.blob()}
const phDataUrl=b=>new Promise((ok,no)=>{const r=new FileReader();r.onload=()=>ok(String(r.result));r.onerror=()=>no(new Error('Das Foto konnte nicht gelesen werden'));r.readAsDataURL(b)});
// Blickrichtung in Grad mit Himmelsrichtung (Norden 0)
const phDirTxt=d=>(Math.round(d)%360)+'° '+['N','NO','O','SO','S','SW','W','NW'][Math.round(d/45)%8];
// Auswahl mit Vorschaubildern (Lagebild, After Action Review): list = Fotos wie photos/list; liefert die gewählten bzw. null (abgebrochen)
function phPick(list,q,title,ok){return new Promise(res=>{const urls=[],free=()=>urls.forEach(u=>URL.revokeObjectURL(u));
  const d=dlg(title,`<div class="mut">Diese Fotos übernehmen (neueste zuerst):</div><div class="phpick">${list.map(p=>`<label><input type="checkbox" value="${+p.id}" checked><img data-ppk="${+p.id}" alt=""><small>${esc(fmtDT(p.at))}${p.note?` · <span translate="no">${esc(p.note)}</span>`:''}</small></label>`).join('')}</div>
    <div class="row"><button type="button" data-ppa="1">Alle</button><button type="button" data-ppa="0">Keine</button></div>`,async x=>{free();res(list.filter(p=>x.querySelector(`input[value="${+p.id}"]`).checked))},ok,'Abbrechen',()=>{free();res(null)});
  d.querySelectorAll('[data-ppa]').forEach(b=>b.onclick=()=>d.querySelectorAll('.phpick input').forEach(i=>i.checked=b.dataset.ppa==='1'));
  d.querySelectorAll('img[data-ppk]').forEach(im=>phBlob(+im.dataset.ppk,1,q).then(b=>{const u=URL.createObjectURL(b);urls.push(u);im.src=u}).catch(()=>{im.alt='⚠'}))})}
/* ---------- Geschwindigkeiten (Issue #259) ---------- */
// Einheit der Anzeige: Standard in der Verwaltung (settings speed_unit, me.speed_default), pro Person übersteuerbar (users.speed_unit); Schlüssel wie SPEEDS im Server.
// Gespeichert wird immer in m/s (flow_ms), Vergleichsgeschwindigkeiten und Helikopter in km/h; umgerechnet wird nur für die Anzeige und die Eingabe.
const SPEED_UNITS={ms:'m/s',kmh:'km/h',both:'m/s und km/h'};
// geltende Einheit: eigene Wahl, sonst Standard der Organisation (öffentliche Ansicht: window.SPEED_DEF aus public/state)
function spdU(){try{if(typeof me!=='undefined'&&me&&(me.speed_unit||me.speed_default))return me.speed_unit||me.speed_default}catch(e){}return window.SPEED_DEF||'ms'}
const spdR=(v,d)=>String(Math.round(v*10**d)/10**d);
// Geschwindigkeit in m/s → Text in der Einheit (beides: «1.8 m/s (6.5 km/h)»)
function fmtSpd(ms,u){if(ms==null||ms===''||isNaN(+ms))return'';u=u||spdU();const a=spdR(+ms,2)+' m/s',b=spdR(ms*3.6,1)+' km/h';return u==='kmh'?b:u==='both'?a+' ('+b+')':a}
// Spanne in m/s → Text in der Einheit («0.9–1.4 m/s», «3.2–5 km/h»); d = Nachkommastellen in m/s
function fmtSpdR(lo,hi,u,d){u=u||spdU();d=d??1;const a=spdR(+lo,d)+'–'+spdR(+hi,d)+' m/s',b=spdR(lo*3.6,1)+'–'+spdR(hi*3.6,1)+' km/h';return u==='kmh'?b:u==='both'?a+' ('+b+')':a}
// Geschwindigkeit in km/h (Vergleichsgeschwindigkeiten, Helikopter) → Text in der Einheit
function fmtKmh(k,u){if(k==null||isNaN(+k))return'';u=u||spdU();const a=spdR(k/3.6,1)+' m/s',b=spdR(+k,1)+' km/h';return u==='kmh'?b:u==='both'?a+' ('+b+')':a}
// Eingabe der Fliessgeschwindigkeit: in km/h nur bei der Einheit km/h, sonst in m/s; spdFrom rechnet die Eingabe in m/s um
const spdIn=u=>(u||spdU())==='kmh'?'km/h':'m/s',spdTo=(ms,u)=>ms==null||ms===''?'':spdIn(u)==='km/h'?spdR(ms*3.6,1):String(ms),spdFrom=(v,u)=>{v=+String(v).replace(',','.');return spdIn(u)==='km/h'?Math.round(v/3.6*100)/100:v};
/* ---------- Koordinaten ---------- */
// Standard in der Verwaltung (settings coord_sys), pro Person übersteuerbar (users.coord_sys); Schlüssel wie auf dem Server (COORDS)
const COORD_SYS={lv95:'LV95 (CH1903+, E / N)',lv03:'LV03 (CH1903, Y / X)',wgs84:'WGS84 Dezimalgrad',wgs84dms:'WGS84 Grad, Minuten, Sekunden'};
// WGS84 → LV95 mit den Näherungsformeln von swisstopo (Genauigkeit ca. 1 m, nur in der Schweiz sinnvoll)
function toLV95(lat,lon){const p=(lat*3600-169028.66)/1e4,l=(lon*3600-26782.5)/1e4;
  return[2600072.37+211455.93*l-10938.51*l*p-.36*l*p*p-44.54*l*l*l,1200147.07+308807.95*p+3745.25*l*l+76.63*p*p-194.56*l*l*p+119.79*p*p*p]}
const thou=n=>String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g,"'");
const dms=(v,pos,neg)=>{const a=Math.abs(v),d=Math.floor(a),m=Math.floor((a-d)*60),s=((a-d)*60-m)*60;return `${d}°${String(m).padStart(2,'0')}'${s.toFixed(1).padStart(4,'0')}"${v<0?neg:pos}`};
function fmtC(lat,lon,sys){if(lat==null||lon==null||sys==='none')return''; // none: persönlich ausgeblendet
  if(sys==='wgs84')return `${(+lat).toFixed(5)}, ${(+lon).toFixed(5)}`;
  if(sys==='wgs84dms')return `${dms(lat,'N','S')} ${dms(lon,'E','W')}`;
  const[e,n]=toLV95(lat,lon);return sys==='lv03'?`${thou(e-2e6)} / ${thou(n-1e6)}`:`${thou(e)} / ${thou(n)}`}
// Eingabe von Koordinaten (Vorlagen der externen Einsatzkräfte): WGS84 dezimal «47.38, 8.05», LV95 «2'660'000 / 1'250'000» oder LV03 «660000 250000»;
// LV95/LV03 → WGS84 mit den Näherungsformeln von swisstopo (ca. 1 m). Ergebnis {lat, lon} oder null
function parseC(s){const n=String(s||'').replace(/['’]/g,'').trim().split(/\s*[,;/]\s*|\s+/).filter(Boolean).map(Number);if(n.length!==2||n.some(x=>!isFinite(x)))return null;
  let[a,b]=n;if(Math.abs(a)<=90&&Math.abs(b)<=180)return{lat:a,lon:b};
  if(a<b)[a,b]=[b,a];if(a<1e6){a+=2e6;b+=1e6} // LV03 → LV95; Ost liegt in der Schweiz immer über Nord
  if(a<2.4e6||a>2.9e6||b<1.05e6||b>1.35e6)return null;
  const y=(a-2.6e6)/1e6,x=(b-1.2e6)/1e6;
  return{lat:(16.9023892+3.238272*x-.270978*y*y-.002528*x*x-.0447*y*y*x-.014*x*x*x)*100/36,lon:(2.6779094+4.728982*y+.791484*y*x+.1306*y*x*x-.0436*y*y*y)*100/36}}
// Rechte der angemeldeten Person aus ihren Benutzerrollen (Issue #63, me.perms vom Server); nur zum Ausblenden, der Server prüft selbst
const can=p=>!!(typeof me!=='undefined'&&me&&me.perms&&me.perms.includes(p));
// Einsatztyp einer Zeile (Issue #90): Name und Farbe vom Server; ältere gesicherte Reviews kennen nur is_exercise
const kindOf=x=>x.kind_name?{name:x.kind_name,color:x.kind_color}:{name:x.is_exercise?'Übung':'Einsatz',color:x.is_exercise?'#1d7fd1':'#ff4d2e'};
const kindFg=c=>{const m=/^#(..)(..)(..)$/.exec(c||'');if(!m)return'#fff';const[r,g,b]=m.slice(1).map(x=>parseInt(x,16));return r*.299+g*.587+b*.114>165?'#08161e':'#fff'};
const kindBadge=x=>{const k=kindOf(x);return`<span class="badge" style="background:${esc(k.color)};color:${kindFg(k.color)}">${esc(k.name)}</span>`};
const ADMIN_PERMS=['users','uroles','groups','avail','skills','cfg_inc','ex_plan','cfg_func','cfg_ai','cfg_map','stats','cfg_my','aar','aar_rel','aar_cfg','aar_arch','archive','legal','dsar','dsar_org','anon','cfg_conn','applog','versions','docs','concepts','checks','reach','masterdata']; // Rechte mit einem Bereich in der Verwaltung
const roleNames=m=>(m&&m.uroles||[]).map(r=>r.name).join(', ')||'keine Benutzerrolle';
// Abmelden: Server meldet die Sitzung ab (Gerätesitzung der App bzw. Browser-Token, Route logout), danach die App benachrichtigen (beendet das Konto, Issue #108)
function logout(){const t=token;if(t)fetch(`${API}?r=logout`,{method:'POST',headers:{'X-Token':t},body:'{}',keepalive:true}).catch(()=>{});
  token=null;localStorage.removeItem('sw_token');['sw_last','sw_boot'].forEach(k=>localStorage.removeItem(k));swNative('swLogout')} // letzter Stand gehört der abgemeldeten Person
/* ---------- Versionen (Issue #175) ---------- */
// Stand dieser Seite = ?v= von common.js (deploy.ps1 setzt je Deployment eine zufällige Kennung ein, Issue #275, im Repo 0 = unbekannt). Der Server liefert seinen Stand im Header X-Build (api());
// weicht er ab, ist inzwischen eine neuere Fassung ausgeliefert: Hinweis «Neue Version verfügbar» mit «Neu laden», einmal je Seitenaufruf («Später» blendet ihn aus).
const BUILD=(()=>{try{const m=/[?&]v=([0-9a-z]+)/.exec(document.currentScript.src);return m&&m[1]!=='0'?m[1]:''}catch(e){return''}})();
let verNewShown=false;
function verNew(b){if(verNewShown||!BUILD||!b||b===BUILD||!document.body)return;verNewShown=true;const d=document.createElement('div');d.id='verNew';d.setAttribute('role','status');
  d.innerHTML='<span>Neue Version verfügbar.</span><button class="pri" data-r>Neu laden</button><button data-x>Später</button>';
  d.querySelector('[data-r]').onclick=()=>location.reload();d.querySelector('[data-x]').onclick=()=>d.remove();document.body.appendChild(d)}
// Anzeige der Version (verPub im Server): Produktiv bzw. ohne Anmeldung nur die Nummer, sonst mit Abstand, Commit und System, z. B. «0.1.0+12.abc1234 · Test»
const verTxt=v=>v&&v.version?v.full+(v.env&&v.env!=='prod'?' · '+(v.env_name||v.env)+(v.pr?' PR '+v.pr:''):''):'';
const verParse=s=>String(s||'').split(/[^0-9.]/)[0].split('.').map(Number);
function verCmp(a,b){const x=verParse(a),y=verParse(b);for(let i=0;i<3;i++){const d=(x[i]||0)-(y[i]||0);if(d)return d}return 0}
// «Was ist neu» (Route changes, Datei changes.json): since = nur Versionen danach; quiet = ohne Fehlermeldung und ohne Dialog, wenn nichts Neues
const changesHtml=vs=>vs.length?vs.map(v=>`<h3 class="chv">Version ${esc(v.version)}${v.date?` <small class="mut">${esc(v.date.split('-').reverse().join('.'))}</small>`:''}</h3><ul class="chl">${v.items.map(t=>`<li>${esc(t)}</li>`).join('')}</ul>`).join(''):'<div class="mut">Keine Angaben.</div>';
async function changesDlg(since,quiet){let r;try{r=await api('changes')}catch(e){if(!quiet)fail(e);return}
  const vs=r.versions.filter(v=>!since||verCmp(v.version,since)>0);if(quiet&&!vs.length)return;
  const d=dlg('Was ist neu',`<div class="chw">${changesHtml(vs)}</div>`,()=>{},'OK');d.querySelector('[data-x]').remove()}
// Nach einem Update einmal «Was ist neu» mit den Versionen seit der zuletzt gesehenen (pro Gerät, sw_seenver); beim allerersten Öffnen nur merken
function whatsNew(v){if(!v||!v.version||v.version==='0.0.0')return;let seen='';try{seen=localStorage.getItem('sw_seenver')||'';localStorage.setItem('sw_seenver',v.version)}catch(e){return}
  if(seen&&verCmp(v.version,seen)>0)changesDlg(seen,true)}
/* ---------- Organisation (Issue #123) ---------- */
// Logo (= Logo des After Action Review) und Name der Organisation, o = me.org_info bzw. Route org ({name, logo}; logo = Stand, ändert die Adresse)
const orgLogo=o=>o&&o.logo?`${API}?r=org/logo&v=${encodeURIComponent(o.logo)}`:'';
function orgMark(o,cls,fb){const n=(o&&o.name)||fb||'',u=orgLogo(o);if(!n&&!u)return'';
  return`<span class="org${cls?' '+cls:''}">${u?`<img src="${u}" alt="${n?'':'Logo der Organisation'}" onerror="this.remove()">`:''}${n?`<span class="orgn">${esc(n)}</span>`:''}</span>`}
// Links auf Impressum, Lizenzen und Datenschutz (Fusszeilen der Verwaltung und des Menüs der Einsatz-App)
const legalLinks=()=>[['impressum','Impressum'],['lizenzen','Lizenzen'],['datenschutz','Datenschutz']].map(([h,l])=>`<a href="legal.html#${h}" target="_blank" rel="noopener">${l}</a>`).join(' · ');
/* ---------- Anmeldung ---------- */
function loginView(el,title,done){el.innerHTML=`<div class="card"><div id="lgOrg"></div><h1>${esc(title)}</h1><input id="u" placeholder="Benutzername" autocomplete="username"><input id="p" type="password" placeholder="Passwort" autocomplete="current-password"><input id="o" class="hid" inputmode="numeric" autocomplete="one-time-code" maxlength="20" placeholder="Code aus der Authenticator-App" aria-label="Code aus der Authenticator-App"><button class="pri" id="go">Anmelden</button>${window.I18N?`<div class="lglang"><label class="mut lglang">🌐 ${I18N.select('lgLang',I18N.chosen())}</label>${window.THEME?THEME.btn():''}</div>`:''}<a class="mut lglk" href="index.html?demo">🎓 Demo ausprobieren (ohne Anmeldung)</a><a class="mut lglk" href="hilfe.html" target="_blank" rel="noopener">📖 Bedienungsanleitung</a><a class="mut lglk" href="legal.html">Impressum · Lizenzen · Datenschutz</a><div class="mut lglk" id="lgVer"></div></div>`;
  // Organisation mit Logo (Issue #123) und Version (Issue #175) ohne Anmeldung; ältere Server ohne Route org: nur die Version
  fetch(`${API}?r=org`).then(r=>r.ok?r.json():fetch(`${API}?r=version`).then(r=>r.json()).then(v=>({version:v}))).then(o=>{const e=$('#lgVer'),g=$('#lgOrg'),v=o.version;
    if(e&&v&&v.version)e.textContent='Version '+verTxt(v);if(o.lang&&window.I18N)I18N.orgDef(o.lang);if(g&&!DEMO)g.innerHTML=orgMark(o,'orgbig')}).catch(()=>{});
  // Zwei-Faktor-Anmeldung (Issue #284): antwortet der Server mit otp, erscheint das Feld für den Code (oder einen Wiederherstellungscode)
  const oc=$('#o'),go=async()=>{const q={username:$('#u').value,password:$('#p').value};if(!oc.classList.contains('hid'))q.otp=oc.value.trim();
    try{token=(await api('login',q)).token;localStorage.setItem('sw_token',token);done()}catch(e){if(e.data&&e.data.otp){const n=oc.classList.contains('hid');oc.classList.remove('hid');oc.value='';oc.focus();if(n){toast(e.message,'info');return}}fail(e)}};
  $('#go').onclick=go;$('#p').onkeydown=oc.onkeydown=e=>{if(e.key==='Enter')go()};const lg=$('#lgLang');if(lg)lg.onchange=()=>I18N.set(lg.value)}
/* ---------- Dialoge ---------- */
// Einfacher modaler Dialog; save(d) wirft bei Fehlern, dann bleibt der Dialog offen
// Kürzel und Farbe externer Einsatzkräfte und ihrer Vorlagen (Issue #39): Felder im Dialog, Wert lesen; Farbe ohne Häkchen = keine
const extStyleFields=x=>`<div class="row" style="align-items:flex-end"><label class="mut" style="flex:1">Kürzel (max. 4 Zeichen, auf dem Marker)<input id="xK" maxlength="4" placeholder="z. B. FW" value="${esc(x.abbr||'')}"></label><label class="mut" style="flex:0 0 auto"><span><input type="checkbox" id="xFc" ${x.color?'checked':''}> Farbe</span><input type="color" id="xF" value="${esc(x.color||'#e53935')}" style="width:4rem"></label></div><div class="mut">Die Farbe füllt den Marker, der Rand zeigt die Spezialrolle.</div>`;
function extStyleVal(d){return{abbr:$('#xK',d).value.trim(),color:$('#xFc',d).checked?$('#xF',d).value:''}}
function extStyleBind(d){$('#xF',d).addEventListener('input',()=>{$('#xFc',d).checked=true});return d}
// Einsatzsymbole (Issue #146): Bild img/sym/<Schlüssel>.svg; Marker mit Anker in der Mitte bzw. unten (sym_foot, z. B. Einsatzleitung auf dem Stab).
// Gemeinsam für Einsatz-App, öffentliche Ansicht und Replay; Name und Anker liefert der Server je Markierung (sym_name, sym_foot).
const SYM_PX=34;
const symImg=(k,px=SYM_PX)=>`<img class="symi" src="img/sym/${encodeURIComponent(k)}.svg" alt="" width="${px}" height="${px}" draggable="false">`;
const symIcon=(p,px=SYM_PX)=>L.divIcon({className:'symk',html:symImg(p.sym,px),iconSize:[px,px],iconAnchor:[px/2,p.sym_foot?px:px/2]});
const symTip=(p,px=SYM_PX)=>[px/2,p.sym_foot?-px/2:0]; // Beschriftung rechts neben dem Symbol
function dlg(title,body,save,okText='Speichern',xText='Abbrechen',onX){const d=document.createElement('div');d.className='dlg';d.setAttribute('role','dialog');d.setAttribute('aria-modal','true');d.setAttribute('aria-label',title);
  d.innerHTML=`<div class="card"><h2 style="margin:0">${esc(title)}</h2>${body}<div class="row"><button class="pri" data-ok>${esc(okText)}</button><button data-x>${esc(xText)}</button></div></div>`;
  document.body.appendChild(d);const f=d.querySelector('input,select');f&&f.focus();
  d.querySelector('[data-x]').onclick=()=>{d.remove();onX&&onX()};
  // während des Speicherns gesperrt: ein zweiter Klick schickte sonst dieselbe Anfrage nochmals (z. B. Anonymisieren doppelt)
  const ok=d.querySelector('[data-ok]');ok.onclick=async()=>{if(ok.disabled)return;ok.disabled=true;try{await save(d);d.remove()}catch(e){fail(e)}finally{ok.disabled=false}};return d}
// Knopf für Aufrufe, die länger dauern können (wie «Kennlinie berechnen»): gesperrt samt weiteren Knöpfen (also), zählt die Sekunden; ein zweiter Klick startet nichts doppelt
async function btnWait(b,txt,fn,also=[]){if(!b||b.disabled)return;const t0=Date.now(),lb=b.textContent,all=[b,...also].filter(Boolean),tick=()=>{b.textContent=`${txt} … ${Math.round((Date.now()-t0)/1000)} s`};
  all.forEach(x=>x.disabled=true);tick();const iv=setInterval(tick,1000);try{return await fn()}finally{clearInterval(iv);b.textContent=lb;all.forEach(x=>x.disabled=false)}}
// Rückfrage statt confirm() (Issue #104): if(!await ask('Frage?\n\nErklärung'))return; liefert true/false.
// Bis zur Leerzeile bzw. zum ersten «?» = Frage (fett), Rest = Erklärung. Knopf = Verb am Ende der Frage («… entfernen?» → «Entfernen»), sonst «OK»;
// rot bei Entfernen, Löschen, Beenden usw. o: {ok: Knopftext, x: Abbrechen-Text, danger: true|false}. Escape, Klick daneben = Abbrechen.
const ASK_RED=/^(entfernen|löschen|beenden|deaktivieren|zurücksetzen|leeren|verwerfen|anonymisieren|abmelden|zurücknehmen|aufheben)$/i;
function ask(text,o={}){return new Promise(res=>{text=String(text==null?'':text);const k=/\n\n|\?\s+(?=\S)/.exec(text),q=k?text.slice(0,k.index+(k[0][0]==='?'?1:0)):text,more=k?text.slice(k.index+k[0].length):'';
  const v=(/([A-Za-zÄÖÜäöüß]+en)\?$/.exec((q.match(/^[^?]*\?/)||[''])[0])||[])[1],ok=o.ok||(v?v[0].toUpperCase()+v.slice(1):'OK'),red=o.danger!=null?o.danger:ASK_RED.test(v||'');
  const prev=document.activeElement,d=document.createElement('div');d.className='dlg ask';d.setAttribute('role','alertdialog');d.setAttribute('aria-modal','true');
  const id='ask'+Date.now();d.setAttribute('aria-labelledby',id+'q');if(more)d.setAttribute('aria-describedby',id+'m');
  d.innerHTML=`<div class="card"><p class="askq" id="${id}q">${esc(q)}</p>${more?`<p class="mut askm" id="${id}m">${esc(more)}</p>`:''}<div class="row"><button class="${red?'pri':'okb'}" data-ok>${esc(ok)}</button><button data-x>${esc(o.x||'Abbrechen')}</button></div></div>`;
  const bs=[...d.querySelectorAll('button')],end=r=>{document.removeEventListener('keydown',key,true);d.remove();
    if(prev&&prev.tagName==='BUTTON'&&prev.isConnected)try{prev.focus({preventScroll:true})}catch(e){} res(r)};
  // Escape vor allen anderen Tastenkürzeln (schliesst sonst Fenster, Replay …); Tab bleibt im Dialog
  const key=e=>{if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();end(false)}
    else if(e.key==='Tab'){e.preventDefault();bs[(bs.indexOf(document.activeElement)+1)%bs.length].focus()}
    else if(e.key===' '&&!bs.includes(document.activeElement))e.preventDefault()};
  document.addEventListener('keydown',key,true);bs[0].onclick=()=>end(true);bs[1].onclick=()=>end(false);
  d.onclick=e=>{if(e.target===d)end(false)};document.body.appendChild(d);bs[red?1:0].focus()})}
// Text zum Kopieren zeigen, wenn die Zwischenablage nicht geht (statt prompt())
function showCopy(title,text){const d=dlg(title,`<input readonly value="${esc(text)}" aria-label="${esc(title)}">`,async()=>{const f=$('input',d);f.select();
  try{await navigator.clipboard.writeText(text)}catch(e){if(!document.execCommand('copy'))throw new Error('Kopieren nicht möglich. Bitte den Text markieren und von Hand kopieren.')}toast('Kopiert.','ok')},'Kopieren','Schliessen');
  const f=$('input',d);f.focus();f.select()}
/* ---------- Codes an festen Standorten (Issue #331): Abruf beim Server (protokolliert), Anzeige höchstens 60 Sekunden ---------- */
// id = Code, inc = laufender Einsatz (nur fürs Protokoll); «Kopieren» kopiert und schliesst
async function codeShow(id,inc){let r;try{r=await api('place/code/show',{id,inc:inc||0})}catch(e){fail(e);return}
  const d=dlg('🔑 '+r.label,`<div class="codev" translate="no">${esc(r.code)}</div>${r.note?`<div class="mut" translate="no">${esc(r.note)}</div>`:''}<div class="mut" style="font-size:.8rem;margin-top:.4rem">Dein Abruf wurde mit Name und Zeit protokolliert. Das Fenster schliesst sich nach 60 Sekunden.</div>`,
    async()=>{try{await navigator.clipboard.writeText(r.code)}catch(e){throw new Error('Kopieren nicht möglich. Bitte den Code von Hand abschreiben.')}toast('Kopiert.','ok')},'Kopieren','Schliessen');
  setTimeout(()=>{if(d.isConnected)d.remove()},60000)}
/* ---------- Abwesenheiten (Issue #91): abwesend bzw. Einsatzfähigkeit ausgesetzt = nicht aufgeboten, kein Alarm; laufende Einsätze bleiben sichtbar ---------- */
const ABS_KIND={abs:'Abwesend',sus:'Einsatzfähigkeit ausgesetzt'};
const absDT=ts=>new Date(ts*1000).toLocaleString(LOC,{weekday:'short',day:'2-digit',month:'2-digit',year:'2-digit',hour:'2-digit',minute:'2-digit'});
// a = laufende Abwesenheit {kind, until, note} (me.absent, users[].absent, my_abs)
// kind rule = regelmässige Einsatzzeiten (Issue #180): why on = ausserhalb der Einsatzzeiten, off = regelmässig ausgesetzt; until = wieder einsatzfähig ab
const absWord=a=>a.kind==='rule'?(a.why==='on'?'ausserhalb Einsatzzeit':'regelmässig ausgesetzt'):a.kind==='sus'?'ausgesetzt':'abwesend';
const absUntil=a=>a.until!=null||a.until_at!=null?'bis '+absDT(a.until??a.until_at):a.kind==='rule'?'':'bis auf Weiteres';
const absChip=a=>a?`<span class="abschip" title="${esc(a.kind==='rule'?'Regelmässige Einsatzzeiten: '+absWord(a):ABS_KIND[a.kind]||ABS_KIND.abs)} ${esc(absUntil(a))}${a.note?' – '+esc(a.note):''}">⏸ ${esc(absWord(a))} ${esc(absUntil(a))}</span>`:'';
const absLocal=ts=>new Date(ts*1000-new Date().getTimezoneOffset()*60000).toISOString().slice(0,16),absTs=v=>v?Math.floor(new Date(v).getTime()/1000)||0:0;
// Liste der Einträge (Route absences) mit Entfernen; who = Namen zeigen
function absRows(rs,who){return rs.length?rs.map(a=>`<div class="absrow"><span><b>${esc(ABS_KIND[a.kind]||ABS_KIND.abs)}</b>${who?' · '+esc(a.name)+(typeof gdots==='function'?gdots(a.user_id):''):''}<br><small class="mut">${a.now?'seit':'ab'} ${esc(absDT(a.from_at))}, ${esc(absUntil(a))}${a.note?' · '+esc(a.note):''}${who&&a.created_by!==a.user_id&&a.by_name?' · erfasst von '+esc(a.by_name):''}</small></span><span class="row" style="margin:0;flex:0 0 auto"><button data-abe="${a.id}">Ändern</button><button data-abx="${a.id}" aria-label="Eintrag entfernen">${a.now?'Beenden':'Entfernen'}</button></span></div>`).join(''):'<div class="mut">Keine Einträge.</div>'}
// Dialog erfassen/ändern: a = bestehender Eintrag oder null; people = Auswahl der Person (Verwaltung) oder null (eigene); done nach dem Speichern
function absDialog(a,people,done){const now=Date.now()/1000,mo=new Date();mo.setDate(mo.getDate()+1);mo.setHours(6,0,0,0);
  const d=dlg(a?'Eintrag ändern':'Abwesenheit erfassen',`${people&&!a?`<label class="mut">Person<select id="abU">${people.map(u=>`<option value="${u.id}">${esc(u.name)}</option>`).join('')}</select></label>`:''}
    <label class="mut">Art<select id="abK">${Object.entries(ABS_KIND).map(([k,v])=>`<option value="${k}" ${(a?a.kind:'abs')===k?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    <div class="mut">Beides wirkt gleich: nicht aufgeboten und kein Alarm. Laufende Einsätze bleiben sichtbar, freiwillig beitreten ist möglich.</div>
    <label class="mut">Von<input id="abF" type="datetime-local" value="${absLocal(a?a.from_at:now)}"></label>
    <label class="mut">Bis (leer = bis auf Weiteres)<input id="abT" type="datetime-local" value="${a&&a.until_at?absLocal(a.until_at):''}"></label>
    <div class="row"><button data-abq="m">Bis morgen 06:00</button><button data-abq="w">1 Woche</button><button data-abq="x">Bis auf Weiteres</button></div>
    <label class="mut">Bemerkung (optional)<input id="abN" maxlength="200" value="${esc(a&&a.note||'')}" placeholder="z. B. Ferien, Krankheit"></label>`,async d=>{
    const f=absTs($('#abF',d).value),t=absTs($('#abT',d).value);
    await api('absence/save',{id:a?a.id:undefined,user_id:people&&!a?+$('#abU',d).value:undefined,from:f,until:t||null,kind:$('#abK',d).value,note:$('#abN',d).value});toast('Gespeichert.','ok');done&&done()});
  d.querySelectorAll('[data-abq]').forEach(b=>b.onclick=()=>{const q=b.dataset.abq,fr=absTs($('#abF',d).value)||now;
    $('#abT',d).value=q==='x'?'':absLocal(q==='m'?Math.max(mo.getTime()/1000,fr+3600):fr+7*86400)});return d}
// Klicks einer Liste aus absRows: rs = Einträge, people/done wie absDialog
function absBind(el,rs,done){el.querySelectorAll('[data-abe]').forEach(b=>b.onclick=()=>absDialog(rs.find(a=>a.id===+b.dataset.abe),null,done));
  el.querySelectorAll('[data-abx]').forEach(b=>b.onclick=async()=>{const a=rs.find(x=>x.id===+b.dataset.abx);if(!await ask(a.now?'Eintrag jetzt beenden?':'Eintrag entfernen?'))return;try{await api('absence/remove',{id:a.id});toast(a.now?'Beendet.':'Entfernt.','ok');done&&done()}catch(e){fail(e)}})}
/* ---------- Regelmässige Einsatzzeiten (Issue #180): je Wochentag und Uhrzeit; on = Einsatzzeit (ausserhalb aller nicht einsatzfähig), off = regelmässig ausgesetzt ---------- */
// days = Bitmaske (1 = Montag … 64 = Sonntag), t_from/t_to = Minuten ab Mitternacht (Zeit Zürich), t_to <= t_from = über Mitternacht, gleich = ganzer Tag
const RULE_MODE={on:'Einsatzzeit',off:'Regelmässig ausgesetzt'},WD=['Mo','Di','Mi','Do','Fr','Sa','So'];
const ruleHm=m=>String(Math.floor(m/60)).padStart(2,'0')+':'+String(m%60).padStart(2,'0'),ruleMin=v=>{const[h,m]=String(v||'').split(':').map(Number);return h*60+(m||0)};
function ruleDays(d){if(d===127)return'täglich';if(d===31)return'Mo–Fr';if(d===96)return'Sa, So';return WD.filter((x,i)=>d>>i&1).join(', ')}
const ruleTime=r=>r.t_from===r.t_to?'ganzer Tag':ruleHm(r.t_from)+'–'+ruleHm(r.t_to)+(r.t_to<r.t_from?' (über Mitternacht)':'');
const ruleTxt=r=>ruleDays(r.days)+', '+ruleTime(r);
// Liste der Regeln (Route avail/rules); who = Namen zeigen
function ruleRows(rs,who){return rs.length?rs.map(r=>`<div class="absrow"><span><b>${esc(RULE_MODE[r.mode])}</b>${who?' · '+esc(r.name)+(typeof gdots==='function'?gdots(r.user_id):''):''}<br><small class="mut">${esc(ruleTxt(r))}${r.note?' · '+esc(r.note):''}</small></span><span class="row" style="margin:0;flex:0 0 auto"><button data-rle="${r.id}">Ändern</button><button data-rlx="${r.id}" aria-label="Regel entfernen">Entfernen</button></span></div>`).join(''):'<div class="mut">Keine regelmässigen Einsatzzeiten.</div>'}
const RULE_HINT='Einsatzzeit: Hast du solche Regeln, wirst du nur in diesen Zeiten alarmiert. Regelmässig ausgesetzt: in diesen Zeiten kein Alarm (z. B. Arbeit). Wirkt wie eine Abwesenheit; laufende Einsätze bleiben sichtbar.';
// Dialog erfassen/ändern: r = bestehende Regel oder null; people/done wie absDialog
function ruleDialog(r,people,done){const dy=r?r.days:31;
  const d=dlg(r?'Regel ändern':'Regelmässige Einsatzzeit erfassen',`${people&&!r?`<label class="mut">Person<select id="rlU">${people.map(u=>`<option value="${u.id}">${esc(u.name)}</option>`).join('')}</select></label>`:''}
    <label class="mut">Art<select id="rlM">${Object.entries(RULE_MODE).map(([k,v])=>`<option value="${k}" ${(r?r.mode:'off')===k?'selected':''}>${esc(v)}</option>`).join('')}</select></label>
    <div class="mut">${esc(RULE_HINT)}</div>
    <div class="mut">Wochentage</div><div class="wdrow">${WD.map((w,i)=>`<button type="button" class="wdb" data-wd="${i}" aria-pressed="${!!(dy>>i&1)}">${w}</button>`).join('')}</div>
    <div class="row"><button type="button" data-wq="31">Mo–Fr</button><button type="button" data-wq="96">Sa, So</button><button type="button" data-wq="127">Täglich</button></div>
    <div class="row"><label class="mut">Von<input id="rlF" type="time" value="${ruleHm(r?r.t_from:7*60)}"></label><label class="mut">Bis<input id="rlT" type="time" value="${ruleHm(r?r.t_to:17*60)}"></label></div>
    <div class="mut">«Bis» vor «Von» = über Mitternacht (zählt zum gewählten Tag), gleiche Zeit = ganzer Tag.</div>
    <label class="mut">Bemerkung (optional)<input id="rlN" maxlength="200" value="${esc(r&&r.note||'')}" placeholder="z. B. Arbeit, Pikett"></label>`,async d=>{
    const days=[...d.querySelectorAll('[data-wd]')].reduce((s,b)=>s|(b.getAttribute('aria-pressed')==='true'?1<<+b.dataset.wd:0),0);
    await api('avail/rule/save',{id:r?r.id:undefined,user_id:people&&!r?+$('#rlU',d).value:undefined,mode:$('#rlM',d).value,days,from:ruleMin($('#rlF',d).value),to:ruleMin($('#rlT',d).value),note:$('#rlN',d).value});toast('Gespeichert.','ok');done&&done()});
  d.querySelectorAll('[data-wd]').forEach(b=>b.onclick=()=>b.setAttribute('aria-pressed',b.getAttribute('aria-pressed')!=='true'));
  d.querySelectorAll('[data-wq]').forEach(b=>b.onclick=()=>d.querySelectorAll('[data-wd]').forEach(x=>x.setAttribute('aria-pressed',!!(+b.dataset.wq>>+x.dataset.wd&1))));return d}
function ruleBind(el,rs,done){el.querySelectorAll('[data-rle]').forEach(b=>b.onclick=()=>ruleDialog(rs.find(r=>r.id===+b.dataset.rle),null,done));
  el.querySelectorAll('[data-rlx]').forEach(b=>b.onclick=async()=>{if(!await ask('Regel entfernen?'))return;try{await api('avail/rule/remove',{id:+b.dataset.rlx});toast('Entfernt.','ok');done&&done()}catch(e){fail(e)}})}
// Passwortregeln (Issue #268) als Hinweis, aus me.pw_rules {min, user, common, classes, words}; ohne Angabe die Vorgaben
function pwRulesHtml(r){r=r||{min:10,user:1,common:1,classes:0,words:0};const t=[`Mindestens ${r.min} Zeichen`];
  r.classes&&t.push(`mindestens ${r.classes} der Zeichenarten Kleinbuchstaben, Grossbuchstaben, Ziffern und Sonderzeichen`);r.user&&t.push('nicht der Benutzername');r.common&&t.push('kein häufiges Passwort');r.words&&t.push('keine von der Organisation verbotenen Begriffe');
  return`<ul class="mut pwr">${t.map(x=>`<li>${x}</li>`).join('')}</ul>`}
// Eigenes Passwort ändern; forced = nach Zurücksetzen durch die Verwaltung (nur Abmelden als Alternative)
function pwDialog(forced,done){
  // forced 'weak' (Issue #268): Passwort erfüllt die Regeln nicht, bei der Anmeldung erkannt
  dlg('Passwort ändern',`${forced==='weak'?'<div class="mut">Dein Passwort erfüllt die Mindestanforderungen nicht mehr. Bitte vergib jetzt ein neues Passwort.</div>':forced?'<div class="mut">Dein Passwort wurde neu gesetzt. Bitte vergib jetzt ein eigenes Passwort.</div>':''}
    <label class="mut">${forced&&forced!=='weak'?'Erhaltenes Startpasswort':'Aktuelles Passwort'}<input id="pwO" type="password" autocomplete="current-password"></label>
    <label class="mut">Neues Passwort<input id="pwN" type="password" autocomplete="new-password"></label>
    <label class="mut">Neues Passwort wiederholen<input id="pwR" type="password" autocomplete="new-password"></label>
    ${pwRulesHtml(typeof me!=="undefined"&&me&&me.pw_rules)}
    <label class="chk"><input id="pwX" type="checkbox" checked> Andere Geräte und Apps abmelden</label>`,
    async d=>{const n=$('#pwN',d).value;if(n!==$('#pwR',d).value)throw new Error('Die neuen Passwörter stimmen nicht überein.');
      // Issue #270: Standard meldet alle anderen Browser und Apps ab; Web-Push meldet sich danach über pushSync neu an
      const r=await api('me/password',{old:$('#pwO',d).value,new:n,keep:$('#pwX',d).checked?0:1});
      toast(r&&r.others?T('Passwort geändert, {0} andere Anmeldungen beendet.',r.others):'Passwort geändert.');
      typeof window.pushSync==='function'&&window.pushSync();done&&done()},
    'Speichern',forced?'Abmelden':'Abbrechen',forced?()=>{logout();done&&done()}:null)}
/* ---------- Zwei-Faktor-Anmeldung (Issue #284): Einrichten, Ausschalten, neue Wiederherstellungscodes; gemeinsam für Profil (Einsatz-App) und Konto-Menü der Verwaltung ---------- */
// t = me.totp {on, at, rec (übrige Wiederherstellungscodes), allowed}; done() nach jeder Änderung (Profil neu zeichnen, me neu laden)
let qrLib=null;const QR_JS='https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js';
const qrLoad=()=>qrLib||(qrLib=new Promise((ok,no)=>{if(window.QRCode)return ok();const s=document.createElement('script');s.src=QR_JS;s.onload=()=>ok();s.onerror=()=>{qrLib=null;no(new Error('QR-Code konnte nicht geladen werden'))};document.head.appendChild(s)}));
const totpTxt=t=>!t?'':t.on?`Eingeschaltet${t.at?' seit '+new Date(t.at*1000).toLocaleDateString(LOC):''}, ${T('{0} Wiederherstellungscodes übrig',t.rec)}`:t.allowed?'Ausgeschaltet':'Ausgeschaltet (Einrichten von der Verwaltung nicht freigegeben)';
// Knöpfe passend zum Zustand; data-totp="setup|rec|off"
const totpBtns=t=>!t?'':t.on?'<button data-totp="rec">Neue Wiederherstellungscodes</button><button data-totp="off">2FA ausschalten</button>':t.allowed?'<button data-totp="setup">2FA einrichten</button>':'';
function totpBind(el,t,done){el.querySelectorAll('[data-totp]').forEach(b=>b.onclick=()=>({setup:totpSetup,rec:totpRec,off:totpOff})[b.dataset.totp](t,done))}
function totpCodes(codes,done){const txt=codes.join('\n');
  const d=dlg('Wiederherstellungscodes',`<div class="mut">Mit einem dieser Codes meldest du dich an, wenn du keinen Zugriff auf die Authenticator-App hast. Jeder Code gilt einmal. Bewahre sie sicher auf (z. B. ausgedruckt oder im Passwort-Manager). Sie werden nur jetzt angezeigt.</div>
    <pre class="totpc notranslate" translate="no">${esc(txt)}</pre><div class="row"><button data-tfcp>Kopieren</button></div>`,async()=>{done&&done()},'Fertig','Schliessen',done);
  $('[data-tfcp]',d).onclick=async()=>{try{await navigator.clipboard.writeText(txt);toast('Kopiert.','ok')}catch(e){showCopy('Wiederherstellungscodes',codes.join(' '))}}}
function totpSetup(t,done){
  dlg('Zwei-Faktor-Anmeldung einrichten',`<div class="mut">Nach dem Einrichten braucht die Anmeldung neben dem Passwort einen Code aus einer Authenticator-App (z. B. Google Authenticator, Microsoft Authenticator, 2FAS, Aegis, 1Password).</div>
    <label class="mut">Passwort zur Bestätigung<input id="tfP" type="password" autocomplete="current-password"></label>`,
    async d=>{const r=await api('me/totp/setup',{password:$('#tfP',d).value});totpScan(r,done)},'Weiter')}
function totpScan(r,done){
  const d=dlg('Zwei-Faktor-Anmeldung einrichten',`<div class="mut">1. Den QR-Code mit der Authenticator-App scannen, am Handy «In App öffnen» antippen oder den Schlüssel von Hand eingeben.</div>
    <div class="totpq" id="tfQ"></div><div class="row"><a class="btn" href="${esc(r.uri)}">In App öffnen</a><button data-tfk>Schlüssel kopieren</button></div>
    <div class="mut">Schlüssel: <b class="notranslate totpk" translate="no">${esc(r.secret)}</b></div>
    <label class="mut">2. Den angezeigten 6-stelligen Code eingeben<input id="tfC" inputmode="numeric" autocomplete="one-time-code" maxlength="8"></label>`,
    async d=>{const x=await api('me/totp/enable',{code:$('#tfC',d).value.trim()});toast('Zwei-Faktor-Anmeldung eingeschaltet.','ok');totpCodes(x.codes,done)},'Einschalten');
  $('[data-tfk]',d).onclick=()=>showCopy('Schlüssel',r.secret.replace(/\s/g,''));$('#tfC',d).focus();
  $('#tfC',d).onkeydown=e=>{if(e.key==='Enter')$('[data-ok]',d).click()};
  qrLoad().then(()=>{const q=$('#tfQ',d);q&&new QRCode(q,{text:r.uri,width:180,height:180,correctLevel:QRCode.CorrectLevel.M})}).catch(e=>{const q=$('#tfQ',d);if(q)q.textContent=e.message})}
const totpAuth=`<label class="mut">Passwort<input id="tfP" type="password" autocomplete="current-password"></label>
  <label class="mut">Code aus der Authenticator-App oder Wiederherstellungscode<input id="tfC" autocomplete="one-time-code" maxlength="20"></label>`;
function totpRec(t,done){dlg('Neue Wiederherstellungscodes',`<div class="mut">Die bisherigen Wiederherstellungscodes werden ungültig.</div>${totpAuth}`,
  async d=>{const r=await api('me/totp/recovery',{password:$('#tfP',d).value,code:$('#tfC',d).value.trim()});totpCodes(r.codes,done)},'Erzeugen')}
function totpOff(t,done){dlg('Zwei-Faktor-Anmeldung ausschalten',`<div class="mut">Danach genügt für die Anmeldung wieder das Passwort.</div>${totpAuth}`,
  async d=>{await api('me/totp/disable',{password:$('#tfP',d).value,code:$('#tfC',d).value.trim()});toast('Zwei-Faktor-Anmeldung ausgeschaltet.','ok');done&&done()},'Ausschalten')}
/* ---------- Ausbildungskontrolle (Issue #117): Fähigkeiten mit Datum der letzten Ausbildung, Ablauf und Vorwarnung; gemeinsam für Profil (Einsatz-App) und Verwaltung ---------- */
const SK_ST={ok:['gültig','ok'],warn:['läuft bald ab','warn'],exp:['abgelaufen','exp'],miss:['fehlt (Pflicht)','warn'],none:['nicht erfasst','none']};
const skD=ts=>ts?new Date(ts*1000).toLocaleDateString(LOC,{day:'2-digit',month:'2-digit',year:'numeric'}):'';
const skDay=ts=>new Date(ts*1000-new Date().getTimezoneOffset()*60000).toISOString().slice(0,10),skTs=v=>v?Math.floor(new Date(v+'T12:00').getTime()/1000)||0:0; // Datum = Mittag Ortszeit
// Gültigkeit in Worten (exp none|months|year, n)
function skValid(k){if(k.exp==='months')return k.n%12?`${k.n} Monate`:(k.n===12?'1 Jahr':`${k.n/12} Jahre`);if(k.exp==='year')return!k.n?'bis Ende des Kalenderjahres':k.n===1?'bis Ende des Folgejahres':`bis Ende des ${k.n}. Folgejahres`;return'unbegrenzt'} // n: 0 = laufendes Jahr, 1 = Folgejahr …
// Pflicht für wen (req_grp null = alle, für die sie gilt); gn = Name einer Gruppe aus der ID
function skReqTxt(k,gn){return!k.req||k.req_grp==null?'':' für '+(k.req_grp.length?k.req_grp.map(gn).join(', '):'niemand')}
const skChip=x=>`<span class="skchip sk-${SK_ST[x.state][1]}">${SK_ST[x.state][0]}${x.exp?(x.state==='exp'?' seit ':' bis ')+skD(x.exp):''}</span>`;
// Zusammenfassung aus me.skills {exp, warn, miss}; leer = alles in Ordnung
function skSum(s){if(!s)return'';const t=[];s.exp&&t.push(s.exp+' abgelaufen');s.warn&&t.push(s.warn+' läuft bald ab');s.miss&&t.push(s.miss+(s.miss>1?' Pflicht-Ausbildungen fehlen':' Pflicht-Ausbildung fehlt'));return t.join(', ')}
// Liste der Fähigkeiten einer Person (Route me/skills): adm = Recht skills, uid = Person, my = eigene Benutzer-ID (eigene, selbst erfasste Einträge entfernbar)
function skRows(items,adm,my,uid){if(!items.length)return'<div class="mut">Für dich ist keine Ausbildung hinterlegt.</div>';
  return items.map(x=>{const k=x.skill,ed=adm||(uid===my&&k.self);
    return`<div class="skrow"><div class="skh"><b>${esc(k.name)}</b>${k.cat?` <span class="mut">${esc(k.cat)}</span>`:''}${(x.req??k.req)?' <span class="mut" title="Pflicht">★</span>':''} ${skChip(x)}</div>
      <div class="mut skm">${x.done?'Zuletzt '+skD(x.done)+(x.note?' – '+esc(x.note):''):'Noch keine Ausbildung erfasst'} · Gültigkeit ${esc(skValid(k))}${k.descr?'<br>'+esc(k.descr):''}</div>
      <div class="row skb">${ed?`<button data-ska="${k.id}">+ Ausbildung erfassen</button>`:(!x.done||x.state!=='ok'?'<span class="mut">Erfasst die Verwaltung.</span>':'')}
      ${x.hist.length?`<details><summary>Verlauf (${x.hist.length})</summary>${x.hist.map(e=>`<div class="skh2">${skD(e.done_at)}${e.note?' – '+esc(e.note):''} <span class="mut">${e.created_by!==uid&&e.by_name?'erfasst von '+esc(e.by_name):''}</span>${adm||(e.created_by===my&&uid===my&&k.self)?` <button data-skx="${e.id}" title="Eintrag entfernen" aria-label="Eintrag entfernen">✕</button>`:''}</div>`).join('')}</details>`:''}</div></div>`}).join('')}
function skEntryDlg(k,uid,uname,done){dlg(k.name+(uname?' – '+uname:''),`<label class="mut">Datum der Ausbildung bzw. Auffrischung<input id="skD" type="date" value="${skDay(Date.now()/1000)}" max="${skDay(Date.now()/1000)}"></label>
    <label class="mut">Bemerkung (optional)<input id="skN" maxlength="300" placeholder="z. B. Kurs, Ort, Ausbildner"></label><div class="mut">Gültigkeit: ${esc(skValid(k))}${k.exp!=='none'?`, Vorwarnung ${k.warn} Tage vorher`:''}</div>`,
    async d=>{const t=skTs($('#skD',d).value);if(!t)throw new Error('Datum fehlt');await api('skill/entry/save',{user_id:uid,skill_id:k.id,done:t,note:$('#skN',d).value});toast('Ausbildung erfasst.','ok');done()})}
function skBind(el,items,uid,uname,done){el.querySelectorAll('[data-ska]').forEach(b=>b.onclick=()=>skEntryDlg(items.find(x=>x.skill.id===+b.dataset.ska).skill,uid,uname,done));
  el.querySelectorAll('[data-skx]').forEach(b=>b.onclick=async()=>{if(await ask('Diesen Eintrag entfernen?'))api('skill/entry/remove',{id:+b.dataset.skx}).then(()=>{toast('Eintrag entfernt.','ok');done()}).catch(fail)})}
/* ---------- Einsatzlog im Gross-Modus ---------- */
let big=null;
const KIND_GROUPS={all:['Alle Einträge',null],join:['Beitritt / Austritt',['accept','decline','leave','kick']],role:['Rollen',['role']],move:['Fahrten / Suchgebiet',['move','area']],resc:['Rettlinge',['rescuee','resmark','rescued','mark','markdel']],msg:['Nachrichten',['message']],voice:['Funk',['voice','conf','voiceguest','voicech']],poi:['Markierungen / Bereiche',['poi','poidel']],inc:['Einsatz / Fliessgeschwindigkeit / Aufzeichnung / Öffentlich',['start','end','flow','rec','pub','anon','air']]};
const KIND_COL={start:'#ff4d2e',end:'#ff4d2e',accept:'#35c27a',decline:'#8fb0bd',leave:'#8fb0bd',role:'#e6a100',flow:'#1d7fd1',message:'#cfd8dc',move:'#c78cff',area:'#ffd23f',kick:'#ff4d2e',mark:'#2ee6d6',markdel:'#8fb0bd',poi:'#ff9f1c',poidel:'#8fb0bd',rescuee:'#ff6b6b',resmark:'#ff9f1c',rescued:'#35c27a',rec:'#e05cb0',pub:'#7dd3fc',ext:'#a3e635',anon:'#8fb0bd',air:'#ffd23f',voice:'#9b8cff',conf:'#9b8cff',voiceguest:'#9b8cff',voicech:'#9b8cff'};
/* ---------- Durchsagen im Log abspielen (Funk, Issue #113) ---------- */
// Log-Einträge der Art voice tragen voice (ID) und audio (1 = Aufnahme vorhanden); ▶ über data-vplay, ein Audio-Element für alle Logs (Menü, Gross-Modus, Verwaltung)
let VPLAY_Q='',vplayA=null,vplayId=0; // VPLAY_Q: '&my=1' in «Meine Einsätze»
async function voiceBlob(id,q=''){const r=await fetch(`${API}?r=voice/get&id=${id}${q}`,{headers:{'X-Token':token||''}});if(!r.ok){const j=await r.json().catch(()=>({}));throw new Error(j.error||'HTTP '+r.status)}return r.blob()}
const vplayBtn=x=>x&&x.kind==='voice'&&x.voice&&x.audio?`<button class="lk vpl" data-vplay="${x.voice}" title="Durchsage abspielen" aria-label="Durchsage abspielen">▶</button>`:'';
async function vplay(id,b){if(vplayA&&vplayId===id&&!vplayA.paused){vplayA.pause();return}
  try{if(b)b.textContent='…';const u=URL.createObjectURL(await voiceBlob(id,VPLAY_Q));vplayA=vplayA||new Audio();vplayA.pause();vplayA.src=u;vplayId=id;
    vplayA.onended=vplayA.onpause=()=>{document.querySelectorAll(`[data-vplay="${id}"]`).forEach(x=>x.textContent='▶')};await vplayA.play();document.querySelectorAll(`[data-vplay="${id}"]`).forEach(x=>x.textContent='❚❚')}
  catch(e){if(b)b.textContent='▶';toast(e.message,'err')}}
// Bedienungsanleitung (Issue #37): hilfe('kapitel/anker') öffnet hilfe.html an der Stelle, Knöpfe mit data-hlp
function hilfe(k){window.open('hilfe.html'+(k?'#'+k:''),'_blank','noopener')}
document.addEventListener('click',e=>{const h=e.target.closest('[data-hlp]');if(h){e.preventDefault();e.stopPropagation();hilfe(h.dataset.hlp)}});
document.addEventListener('click',e=>{const b=e.target.closest('[data-vplay]');if(b){e.preventDefault();vplay(+b.dataset.vplay,b)}});
// anon (Issue #54, Verwaltung): async on => Fassung laden (anonymisiert oder nicht), dann Knopf «Anonym» in der Kopfzeile
function openBigLog(title,get,live,anon){big={title,get,live,anon,anonOn:false,desc:true,filter:'all',cache:[]};let o=$('#bigLog');if(o)o.remove();
  o=document.createElement('div');o.id='bigLog';o.setAttribute('role','dialog');o.setAttribute('aria-label','Einsatzlog');
  o.innerHTML=`<div id="bigHead"><h2 id="bigT"></h2><select id="bigF" aria-label="Filter">${Object.entries(KIND_GROUPS).map(([k,v])=>`<option value="${k}">${v[0]}</option>`).join('')}</select>${anon?'<button id="bigA" aria-pressed="false" title="Namen von Einsatzkräften, Rettlingen und Externen durch Bezeichnungen ersetzen">Anonym</button>':''}<button id="bigS"></button><button id="bigFs">Vollbild</button><button id="bigX" class="pri">Schliessen</button></div><div id="bigList"></div>`;
  document.body.appendChild(o);
  $('#bigF').onchange=e=>{big.filter=e.target.value;renderBigLog()};
  if(anon)$('#bigA').onclick=async()=>{const b=$('#bigA'),on=!big.anonOn;b.disabled=true;try{await anon(on);big.anonOn=on;b.setAttribute('aria-pressed',on);b.textContent=(on?'✓ ':'')+'Anonym'}catch(e){fail(e)}b.disabled=false;renderBigLog()};$('#bigS').onclick=()=>{big.desc=!big.desc;renderBigLog()};
  $('#bigFs').onclick=()=>{document.fullscreenElement?document.exitFullscreen():o.requestFullscreen&&o.requestFullscreen().catch(()=>{})};$('#bigX').onclick=closeBigLog;
  renderBigLog()}
function closeBigLog(){if(document.fullscreenElement)document.exitFullscreen().catch(()=>{});const o=$('#bigLog');if(o)o.remove();big=null}
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&big)closeBigLog()});
function renderBigLog(){const o=$('#bigLog');if(!big||!o)return;const got=big.get();if(got)big.cache=got;
  const g=KIND_GROUPS[big.filter][1],all=big.cache,l=all.filter(x=>!g||g.includes(x.kind)).sort((a,b)=>(big.desc?-1:1)*(a.ts-b.ts||a.id-b.id)); // Log und Nachrichten gemischt, daher nach Zeit
  $('#bigT').textContent=`${big.title} · ${l.length} von ${all.length} Einträgen${big.live&&!got?' · Einsatz beendet':''}`;
  $('#bigS').textContent=big.desc?'Neueste zuerst':'Älteste zuerst';
  $('#bigList').innerHTML=l.map(x=>`<div class="lg" style="border-left-color:${KIND_COL[x.kind]||'#888'}"><span class="t">${big.live?fmtT(x.ts):new Date(x.ts*1000).toLocaleString(LOC)}</span><b>${esc(x.name||'System')}</b><span>${esc(x.text)}${vplayBtn(x)}</span></div>`).join('')||'<div class="mut">Keine Einträge</div>'}
/* ---------- AI-Assistent (Issue #111): Fenster mit Vorschlag, Übernehmen / Verwerfen / Neu, zusätzlichem Wunsch und freien Fragen ---------- */
// Modus der Person je Funktion und Bereich (Einsatztyp-ID oder 'adm'; me.ai vom Server: aiMe, schon begrenzt auf das Erlaubte und die eigene Wahl): off, cmd (auf Abruf), comp (begleitend)
const aiM=(fn,ctx)=>(typeof me!=='undefined'&&me&&me.ai&&me.ai[fn]&&me.ai[fn].modes[String(ctx)])||'off';
const aiOn=(fn,ctx)=>aiM(fn,ctx)!=='off';
// je Einsatz: x.ai vom Server (mit der Spezialrolle der Person im Einsatz), sonst nach Einsatztyp
const aiMi=(fn,x)=>x&&x.ai?(x.ai[fn]||'off'):aiM(fn,x&&x.kind_id);
// Antworttext: Zeilenumbrüche bleiben, **fett** und Zwischentitel (#) werden hervorgehoben, sonst nur Text (kein HTML vom Anbieter)
const aiFmt=t=>esc(t||'').replace(/^#{1,6}\s*(.+)$/gm,'<b>$1</b>').replace(/\*\*([^*\n]+)\*\*/g,'<b>$1</b>');
const aiMeta=r=>`${r.cached?'Gespeicherter Vorschlag vom ':'Erstellt '}${new Date(r.ts*1000).toLocaleString(LOC,{dateStyle:'short',timeStyle:'short'})}${r.tokens?` · ${r.tokens.toLocaleString(LOC)} Tokens`:''}${r.anon?' · Namen ersetzt durch Bezeichnungen':''}`;
const aiCopy=async t=>{try{await navigator.clipboard.writeText(t||'');toast('In die Zwischenablage kopiert.')}catch(e){throw new Error('Kopieren nicht möglich, bitte den Text markieren')}};
// o: title, req (fn, id, field, all …), my (Meine Einsätze), pre (bereits geladener Vorschlag), show(r) → HTML, apply(r) (ohne: Kopieren), applyText
// chat: freie Fragen zu den Daten von req (about = req.fn); chatOnly: nur freie Fragen, ohne Auftrag (req null = ohne Daten)
// qLabel/qPh/qRows: Wunschfeld (steht zuoberst); side(el, d): breites Fenster mit Spalte rechts (z. B. Karte), einmal aufgerufen; after(res): nach jedem Anzeigen
// breite Bildschirme: Vorschlag links, freie Fragen rechts (ohne side); schmale: alles untereinander (common.css .aiwide)
function aiPanel(o){let res=o.pre||null,busy=false;const hist=[],only=!!o.chatOnly,chat=only||!!o.chat,sc=chat&&!only&&!o.side;
  const ch=chat?`<div class="aichat"><div class="aith" data-aith></div><label class="mut">${only?'Deine Frage':'Eigene Frage dazu (freie Eingabe)'}<textarea data-aic rows="${sc?3:2}" maxlength="2000" placeholder="z. B. Wo gab es Verzögerungen?"></textarea></label><div class="row"><button data-aisend>Fragen</button>${only?'':'<span class="mut" style="font-size:.8rem">Fragen und Antworten werden nicht gespeichert.</span>'}</div></div>`:'';
  const d=dlg('✨ '+o.title,`<div class="aiw${o.side||sc?' aiwide':''}"><div class="aimain">${only?'':`<label class="mut aiql">${esc(o.qLabel||'Zusätzlicher Wunsch (optional)')}<textarea data-aiq rows="${o.qRows||3}" maxlength="2000" placeholder="${esc(o.qPh||'z. B. kürzer, mehr zur Alarmierung')}"></textarea><span class="aim">Ctrl+Enter oder «↻ Neu» erstellt einen neuen Vorschlag mit diesem Wunsch.</span></label>`}
    <div class="mut aih">${only?'Antworten':'Vorschlag'} des AI-Assistenten: bitte prüfen, bevor du ${only?'sie verwendest':'ihn übernimmst'}. Es gehen nur die Daten dieser Ansicht an den Anbieter${o.req?'':' (hier keine Einsatzdaten)'}.</div>
    ${only?'':`<div class="aio" data-aio></div><div class="mut aim" data-aim></div>`}
    ${sc?'':ch}</div>${o.side?'<div class="aiside" data-aiside></div>':sc?`<div class="aiside aisc">${ch}</div>`:''}</div>`,
    async()=>{if(only){const l=hist.filter(h=>h.a).pop();if(!l)throw new Error('Es gibt noch keine Antwort');return aiCopy(l.a)}
      if(!res)throw new Error('Es gibt noch keinen Vorschlag');if(o.apply)return o.apply(res);return aiCopy(res.text)},
    only?'Letzte Antwort kopieren':o.apply?(o.applyText||'Übernehmen'):'Kopieren',only?'Schliessen':'Verwerfen');
  d.firstElementChild.classList.add('aip');if(o.side||sc)d.firstElementChild.classList.add(o.side?'wide':'wide2');
  const out=$('[data-aio]',d),meta=$('[data-aim]',d),q=$('[data-aiq]',d),ok=$('[data-ok]',d),th=$('[data-aith]',d),cq=$('[data-aic]',d),cs=$('[data-aisend]',d);
  const show=()=>{if(only)return;out.innerHTML=res?(o.show?o.show(res):`<div class="aitx">${aiFmt(res.text)}</div>`):'';meta.textContent=res?aiMeta(res):'';ok.disabled=!res;if(o.after)o.after(res)};
  const run=async fresh=>{if(busy||only)return;busy=true;nb.disabled=true;ok.disabled=true;out.innerHTML='<div class="mut aild">✨ Der AI-Assistent schreibt …</div>';meta.textContent='';if(o.after)o.after(null);
    try{res=await api('ai/ask'+(o.my?'&my=1':''),Object.assign({},o.req,fresh?{fresh:1}:{},q.value.trim()?{q:q.value.trim()}:{}))}
    catch(e){out.innerHTML=`<div class="aierr">${esc(e.message)}</div>`;res=res&&!fresh?res:null}
    busy=false;nb.disabled=false;if(res)show();else{ok.disabled=true;if(o.after)o.after(null)}};
  // freie Fragen: Verlauf nur im Fenster, geht bei jeder Frage mit (der Server nimmt die letzten 10)
  const drawTh=()=>{th.innerHTML=hist.map((h,i)=>`<div class="aiq">${esc(h.q)}</div>${h.a!=null?`<div class="aitx">${aiFmt(h.a)}</div><div class="row aia"><button class="sec" data-aicp="${i}">Kopieren</button><span class="mut aim">${esc(h.m||'')}</span></div>`:h.e?`<div class="aierr">${esc(h.e)}</div>`:'<div class="mut aild">✨ Der AI-Assistent schreibt …</div>'}`).join('');
    th.querySelectorAll('[data-aicp]').forEach(b=>b.onclick=()=>aiCopy(hist[+b.dataset.aicp].a).catch(fail));th.scrollTop=th.scrollHeight};
  const ask=async()=>{const t=cq.value.trim();if(!t||cs.disabled)return;cs.disabled=true;const h={q:t};hist.push(h);cq.value='';drawTh();
    const prev=hist.filter(x=>x!==h&&x.a!=null).map(x=>({q:x.q,a:x.a}));
    try{const r=await api('ai/ask'+(o.my?'&my=1':''),Object.assign(o.req?{about:o.req.fn,id:o.req.id}:{},{fn:'chat',q:t,msgs:prev}));h.a=r.text;h.m=aiMeta(r)}catch(e){h.e=e.message}
    cs.disabled=false;drawTh();cq.focus()};
  if(chat){cs.onclick=ask;cq.onkeydown=e=>{if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();ask()}}}
  const nb=document.createElement('button');
  if(!only){nb.textContent='↻ Neu';nb.title='Neuen Vorschlag erstellen (mit dem zusätzlichen Wunsch)';nb.onclick=()=>run(true);ok.parentNode.appendChild(nb);
    q.onkeydown=e=>{if(e.key==='Enter'&&(e.ctrlKey||e.metaKey)){e.preventDefault();run(true)}};if(o.side)o.side($('[data-aiside]',d),d);if(res)show();else run(false)}
  else{ok.disabled=false;cq.focus()}
  return d}
// begleitender Modus: Vorschlag im Hintergrund holen (auto=1, der Server nimmt gespeicherte Vorschläge, solange sie gelten); Fehler still
const aiAuto=(req,my)=>api('ai/ask'+(my?'&my=1':''),Object.assign({auto:1},req)).catch(()=>null);

/* ---------- Kennlinie der Fliessgeschwindigkeit (Issue #254, Verwaltung und Einsatz-App) ---------- */
const flN=(v,d=2)=>v==null?'–':(+v).toLocaleString(LOC,{maximumFractionDigits:d}),flMon=s=>{const d=new Date(s);return isNaN(d)?esc(s||''):d.toLocaleDateString(LOC,{month:'short',year:'numeric'})};
// Querprofil mit Wasserspiegeln (Tabelle kl: [Q, Pegel, Fläche, v̄]); mode 'dg' = Wasserspiegel bei den Grenzwerten der Gefahrenstufen (wl: Abfluss ab Stufe 2–5)
const FL_DG=[['#c9a800','mässige Gefahr'],['#e07b00','erhebliche Gefahr'],['#d0021b','grosse Gefahr'],['#7a0010','sehr grosse Gefahr']];
function flProfSvg(c,qNow,mode,wl){const p=(c.prof||[])[0];if(!p||!p.pts||p.pts.length<3)return'';const kl=c.kl||[],W=520,H=210,L0=40,R0=10,T0=10,B0=26,P=p.pts;
  // benetzte Fläche bei Wasserspiegel z (am Rand senkrechte Wände) und Spiegel zu einem Abfluss: in der Tabelle interpoliert, ausserhalb über die Kennlinie geschätzt
  const area=z=>{let s=0;for(let i=1;i<P.length;i++){const d1=Math.max(0,z-P[i-1][1]),d2=Math.max(0,z-P[i][1]);s+=(d1+d2)/2*(P[i][0]-P[i-1][0])}return s};
  const zFor=A=>{let lo=Math.min(...P.map(x=>x[1])),hi=lo+60;for(let i=0;i<50;i++){const m=(lo+hi)/2;if(area(m)<A)lo=m;else hi=m}return(lo+hi)/2};
  const vf=q=>c.a*Math.pow(q,c.m),kA=r=>r&&r[2]!=null&&r[0]>0?r[2]/(r[0]/vf(r[0])):1;
  const wlAt=q=>{if(!kl.length||q==null)return null;const f=kl[0],l=kl[kl.length-1];
    if(c.a!=null&&(q<f[0]||q>l[0]))return zFor(q/vf(q)*kA(q<f[0]?f:l));
    let a=f,b=l;for(let i=1;i<kl.length;i++)if(kl[i][0]>=q){a=kl[i-1];b=kl[i];break}return b[0]===a[0]?a[1]:a[1]+(q-a[0])/(b[0]-a[0])*(b[1]-a[1])};
  // Gefahrenstufen als Bänder: die Fläche bis zum Grenzwert von Stufe k+1 trägt die Farbe von Stufe k (unter Stufe 2 blau = Stufe 1), dazu je eine Linie in der Farbe der Stufe
  const lv=[];if(mode==='dg'){let pc='#1d7fd1';(wl||[]).forEach((q,i)=>{if(q!=null&&q>0){lv.push([q,wlAt(q),pc+'d0','Stufe '+(i+2),0,FL_DG[i][0]]);pc=FL_DG[i][0]}})}
  else if(kl.length){lv.push([kl[kl.length-1][0],kl[kl.length-1][1],'#ff4d2e55','hoch']);lv.push([kl[0][0],kl[0][1],'#35c27a66','tief'])}
  if(qNow&&kl.length)lv.push([qNow,wlAt(qNow),mode==='dg'?'#1d7fd100':'#1d7fd188','jetzt',1]);lv.forEach(x=>{if(x[1]==null)x[1]=-1e9});lv.sort((x,y)=>y[1]-x[1]);
  const zs=P.map(x=>x[1]),zmin=Math.min(...zs),zmax=Math.max(...zs),ztop=Math.max(...lv.map(x=>Math.min(x[1],zmax)),zmin+2)+3,pts=P.filter(x=>x[1]<=ztop+1),xs=pts.map(x=>x[0]),x0=Math.min(...xs),x1=Math.max(...xs);
  const z0=Math.floor(zmin)-1,z1=Math.ceil(ztop),X=x=>L0+(x-x0)/(x1-x0||1)*(W-L0-R0),Y=z=>T0+(z1-z)/(z1-z0)*(H-T0-B0),stp=z1-z0>12?4:2,cp='flcp'+(mode==='dg'?'d':''),o=[`<svg viewBox="0 0 ${W} ${H}" width="100%" style="font:11px system-ui;display:block"><defs><clipPath id="${cp}"><rect x="${L0}" y="0" width="${W-L0}" height="${H-B0}"/></clipPath></defs>`];
  for(let z=Math.ceil(z0/stp)*stp;z<=z1;z+=stp)o.push(`<line x1="${L0}" x2="${W-R0}" y1="${Y(z).toFixed(1)}" y2="${Y(z).toFixed(1)}" stroke="#2c4f60"/><text x="${L0-4}" y="${(Y(z)+3).toFixed(1)}" fill="#8fb0bd" text-anchor="end">${z}</text>`);
  // benetzte Teile je Wasserspiegel: nur wo die Sohle tiefer liegt, mit Schnittpunkten (Inseln und Dämme bleiben trocken)
  const wet=z=>{const r=[];let cur=null;for(let i=0;i<pts.length;i++){const[x,y]=pts[i],pr=pts[i-1],cr=pr&&((pr[1]<z)!==(y<z))?[pr[0]+(z-pr[1])/(y-pr[1])*(x-pr[0]),z]:null;
      if(y<z){if(!cur){cur=[];r.push(cur);if(cr)cur.push(cr)}cur.push([x,y])}else if(cur){if(cr)cur.push(cr);cur=null}}return r},tx=[];
  let ly=-99;lv.forEach(([q,wl,col,lab,now,lc])=>{if(wl<-1e8)return;const ws=wet(Math.min(wl,z1+2)),over=wl>zmax,yw=Math.max(Y(wl),T0+2);if(!ws.length)return;const ty=Math.max(yw-3,ly+13,T0+9);ly=ty;
    ws.forEach(w=>{const xa=X(w[0][0]).toFixed(1),xb=X(w[w.length-1][0]).toFixed(1);o.push(`<polygon clip-path="url(#${cp})" points="${xa},${yw.toFixed(1)} ${w.map(x=>X(x[0]).toFixed(1)+','+Y(x[1]).toFixed(1)).join(' ')} ${xb},${yw.toFixed(1)}" fill="${col}"/>`);
      if(lc)o.push(`<line clip-path="url(#${cp})" x1="${xa}" x2="${xb}" y1="${yw.toFixed(1)}" y2="${yw.toFixed(1)}" stroke="${lc}" stroke-width="2"/>`);
      if(now&&mode==='dg')o.push(`<line x1="${xa}" x2="${xb}" y1="${yw.toFixed(1)}" y2="${yw.toFixed(1)}" stroke="#5fb8ff" stroke-width="2" stroke-dasharray="6 3"/>`)});
    tx.push(`<text x="${W-R0-2}" y="${ty.toFixed(1)}" fill="#eaf3f6" stroke="#0f2430" stroke-width="3" paint-order="stroke" text-anchor="end">${lab}: ${flN(q,0)} m³/s, Spiegel ${over?'über '+flN(zmax,0):flN(wl,2)} m</text>`)});
  o.push(`<path clip-path="url(#${cp})" d="${pts.map((x,i)=>(i?'L':'M')+X(x[0]).toFixed(1)+','+Y(x[1]).toFixed(1)).join(' ')}" fill="none" stroke="#eaf3f6" stroke-width="1.5"/>`,...tx);
  o.push(`<text x="${L0}" y="${H-7}" fill="#8fb0bd">Querprofil GEWISS ${p.g} (BAFU-Flussvermessung, ${flMon(p.at)}), Höhe m ü. M., Breite ${flN(x1-x0,0)} m</text></svg>`);
  const sw=(col,t,d)=>`<div class="fllg"><i style="background:${col}"></i><span><b>${t}</b> – ${d}</span></div>`,base='<div class="mut">Die weisse Linie ist die Flusssohle. Alles unterhalb eines Wasserspiegels ist bei diesem Abfluss unter Wasser (benetzte Fläche); die Flächen liegen übereinander. Je mehr Abfluss durch dieselbe Fläche muss, desto schneller fliesst das Wasser: mittlere Geschwindigkeit = Abfluss ÷ benetzte Fläche.</div>';
  const dq=(wl||[]).map((q,i)=>[q,i]).filter(x=>x[0]!=null&&x[0]>0);
  if(mode==='dg')o.push(`<div class="fllgs">${dq.length?sw('#1d7fd1','Stufe 1',`keine oder geringe Gefahr, unter ${flN(dq[0][0],0)} m³/s.`):''}${dq.map(([q,i],j)=>sw(FL_DG[i][0],'Stufe '+(i+2),dq[j+1]?`${FL_DG[i][1]}, ${flN(q,0)} bis ${flN(dq[j+1][0],0)} m³/s.`:`${FL_DG[i][1]}, ab ${flN(q,0)} m³/s.`)).join('')}${qNow?`<div class="fllg"><i style="background:none;border-top:2px dashed #5fb8ff;height:0;margin-top:.5rem"></i><span><b>Jetzt</b> – aktueller Abfluss und Wasserspiegel.</span></div>`:''}<div class="mut">Die Farben zeigen, welche Gefahrenstufe gilt, solange der Wasserspiegel in diesem Band liegt; die Linien sind die Grenzwerte des BAFU für diese Station. Den Wasserspiegel dazu rechnet die App aus der Kennlinie; über dem höchsten Wert der Tabelle ist er geschätzt.</div>${base}</div>`);
  else o.push(`<div class="fllgs">${sw('#ff4d2e','Hoch','Hochwasser des letzten Jahres: höchster Abfluss in den Stundenwerten (nur in 0.1 % der Stunden höher).')}${qNow?sw('#1d7fd1','Jetzt','aktueller Abfluss und Wasserspiegel.'):''}${sw('#35c27a','Tief','Niedrigwasser des letzten Jahres: nur in 5 % der Stunden war der Abfluss tiefer.')}${base}</div>`);return o.join('')}
// Querprofil mit Umschalter «Tief/Hoch» ↔ «Gefahrenstufen» (nur mit Grenzwerten des BAFU), Wahl pro Gerät in sw_flprof
function flProfBox(c,s){const dg=(s.wl||[]).some(x=>x!=null&&x>0);if(!dg)return`<div class="flsvg">${flProfSvg(c,s.q)}</div>`;let m='hl';try{m=localStorage.getItem('sw_flprof')||'hl'}catch(e){}
  return`<div class="flpm" data-flpm="${m}"><div class="seg"><button type="button" data-flpb="hl">Tief / Hoch</button><button type="button" data-flpb="dg">Gefahrenstufen</button></div><div class="flsvg" data-flpv="hl">${flProfSvg(c,s.q)}</div><div class="flsvg" data-flpv="dg">${flProfSvg(c,s.q,'dg',s.wl)}</div></div>`}
document.addEventListener('click',e=>{const b=e.target.closest('[data-flpb]');if(!b)return;const m=b.dataset.flpb;b.closest('[data-flpm]').dataset.flpm=m;try{localStorage.setItem('sw_flprof',m)}catch(x){}});
// Kennlinie v̄(Q): Stichprobe (blass), Tabelle (weiss), aktuell (gelb)
function flKlSvg(c,qNow){if(c.a==null)return'';const fit=c.fit||[],kl=c.kl||[],qm=Math.max(...fit.map(x=>x[0]),...kl.map(x=>x[0]),qNow||0,10)*1.08,vf=q=>c.a*Math.pow(q,c.m),vm=Math.max(vf(qm),...fit.map(x=>x[1]),...kl.map(x=>x[3]))*1.12;
  const W=520,H=210,L0=40,R0=10,T0=10,B0=26,X=q=>L0+q/qm*(W-L0-R0),Y=v=>T0+(vm-v)/vm*(H-T0-B0),vs=[.1,.2,.25,.5,1].find(s=>vm/s<=6)||1,qs=[10,20,50,100,200,500,1000,2000].find(s=>qm/s<=5)||5000,o=[`<svg viewBox="0 0 ${W} ${H}" width="100%" style="font:11px system-ui;display:block">`];
  for(let v=vs;v<vm;v+=vs)o.push(`<line x1="${L0}" x2="${W-R0}" y1="${Y(v).toFixed(1)}" y2="${Y(v).toFixed(1)}" stroke="#2c4f60"/><text x="${L0-4}" y="${(Y(v)+3).toFixed(1)}" fill="#8fb0bd" text-anchor="end">${flN(v,2)}</text>`);
  for(let q=0;q<qm*.93;q+=qs)o.push(`<text x="${X(q).toFixed(1)}" y="${H-8}" fill="#8fb0bd" text-anchor="middle">${q}</text>`);
  fit.forEach(x=>o.push(`<circle cx="${X(x[0]).toFixed(1)}" cy="${Y(x[1]).toFixed(1)}" r="2" fill="#8fb0bd" opacity=".45"/>`));
  const n=60,q0=Math.max(qm/200,c.q_lo?c.q_lo*.5:0);o.push(`<path d="${Array.from({length:n+1},(_,i)=>{const q=q0+(qm-q0)*i/n;return(i?'L':'M')+X(q).toFixed(1)+','+Y(vf(q)).toFixed(1)}).join(' ')}" fill="none" stroke="#5fb8ff" stroke-width="2"/>`);
  kl.forEach(x=>o.push(`<circle cx="${X(x[0]).toFixed(1)}" cy="${Y(x[3]).toFixed(1)}" r="3.5" fill="#eaf3f6"/>`));
  if(qNow){const v=vf(qNow);o.push(`<circle cx="${X(qNow).toFixed(1)}" cy="${Y(v).toFixed(1)}" r="5" fill="#ffd23f"/><text x="${(X(qNow)+(X(qNow)>W-170?-8:8)).toFixed(1)}" y="${(Y(v)+16).toFixed(1)}" fill="#ffd23f" text-anchor="${X(qNow)>W-170?'end':'start'}">jetzt ${flN(qNow,0)} m³/s → ${flN(v,2)} m/s</text>`)}
  o.push(`<text x="${L0+4}" y="${T0+10}" fill="#8fb0bd">v̄ [m/s]</text><text x="${W-R0}" y="${H-8}" fill="#8fb0bd" text-anchor="end">Q [m³/s]</text></svg>`);
  const sw=(st,t,d)=>`<div class="fllg"><i style="${st}"></i><span><b>${t}</b> – ${d}</span></div>`;
  o.push(`<div class="fllgs">${fit.length?sw('background:#8fb0bd;border-radius:50%;transform:scale(.5)','Stundenwerte','mittlere Geschwindigkeit je Stunde des letzten Jahres (Abfluss ÷ benetzte Fläche, Auswahl).'):''}${sw('background:#5fb8ff;height:.2rem;margin-top:.5rem','Kennlinie',`v̄ = ${flN(c.a,3)} · Q<sup>${flN(c.m,2)}</sup>, damit rechnet die App.`)}${kl.length?sw('background:#eaf3f6;border-radius:50%;transform:scale(.7)','Tabellenwerte','die Zeilen der Tabelle.'):''}${qNow?sw('background:#ffd23f;border-radius:50%','Jetzt','aktueller Abfluss und Geschwindigkeit nach der Kennlinie.'):''}</div>`);return o.join('')}
// Kennlinie einer Station ansehen (Verwaltung und Einsatz-App): s = Antwort von hydro/curve bzw. hydro/curve/view, Driftfaktoren f_lo/f_hi, Zusatzmarge der Hauptströmung mg (%) auf der oberen Grenze
function flCurveHtml(s,fLo,fHi,mg){const c=s.curve||{},f=v=>`${flN(fLo*v/.85,1)}–${flN(fHi*v/.85*(1+(mg||0)/100),1)}`;
  return `<div class="mut">${c.src==='prof'?'Oben der Querschnitt des Flussbetts beim Pegel der Station mit dem Wasserspiegel bei tiefem, aktuellem und hohem Abfluss bzw. bei den Grenzwerten der Gefahrenstufen. Unten die daraus berechnete mittlere Geschwindigkeit: jeder Punkt ist ein Stundenwert des letzten Jahres (Abfluss ÷ benetzte Fläche), die Linie die Kennlinie v̄ = a · Q<sup>m</sup>, mit der die App rechnet.':c.src==='manual'?'Von Hand festgelegt: v̄ = a · Q<sup>m</sup>.':esc(c.msg||'')}</div>
    <div class="flgrid"><div>${c.src==='prof'?`${flProfBox(c,s)}`:''}</div>
    <div><div class="flsvg">${flKlSvg(c,s.q)}</div>${(c.kl||[]).length?`<table class="fltt"><tr><th>Abfluss</th><th>Q m³/s</th><th>Pegel m ü. M.</th><th>Fläche m²</th><th>v̄ m/s</th><th>Drift m/s</th></tr>${c.kl.map((r,i)=>`<tr><td class="flp">${(c.kl.length===6?['tief (5 %)','25 %','mittel (50 %)','75 %','95 %','hoch (99.9 %)']:c.kl.length===3?['tief (5 %)','mittel (50 %)','hoch (95 %)']:[])[i]||''}</td><td>${flN(r[0],0)}</td><td>${r[1]!=null?flN(r[1],2):'–'}</td><td>${r[2]!=null?flN(r[2],0):'–'}</td><td>${flN(r[3],2)}</td><td>${f(r[3])}</td></tr>`).join('')}</table><div class="mut">Prozent = Anteil der Stunden im letzten Jahr mit tieferem Abfluss. Drift = Spanne der Treibgeschwindigkeit an der Oberfläche.</div>`:''}</div></div>`}
// Dialog nur zum Ansehen (Einsatz-App, Popup und Liste der Messstationen)
async function flCurveOpen(id){let s;try{s=await api('hydro/curve/view',{id})}catch(e){return fail(e)}
  const d=dlg(`Kennlinie ${s.water?s.water+' – ':''}${s.name} (${s.station})`,flCurveHtml(s,s.f_lo,s.f_hi,s.mg),async()=>{},'Schliessen');d.querySelector('.card').classList.add('flk');d.querySelector('[data-x]').hidden=true}
