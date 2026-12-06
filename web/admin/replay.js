// Verwaltung: Replay (Issue #53). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Replay eines aufgezeichneten Einsatzes ---------- */
// Zeitachse aus den gespeicherten Daten: Standortverläufe (track), Rettlinge (rtrack, created/removed/rescued_at), Positionen & Bereiche (created/removed), Nachrichten-Markierungen (created/unmarked), Log
let rp=null;
const TRAILS=[[-1,'Spur: ganzer Verlauf'],[3600,'Spur: letzte 60 min'],[1800,'Spur: letzte 30 min'],[900,'Spur: letzte 15 min'],[600,'Spur: letzte 10 min'],[300,'Spur: letzte 5 min'],[120,'Spur: letzte 2 min'],[0,'Keine Spur']];
const trailWin=()=>{let v=null;try{v=localStorage.getItem('sw_rptrail')}catch(e){}return TRAILS.some(x=>String(x[0])===v)?+v:-1}; // pro Gerät gemerkt
// Grösse der Positionen (Marker und Beschriftungen) in Prozent, Regler im Fenster «Ansicht», pro Gerät gemerkt in sw_rpsize
const RP_SZ=[50,250],rpSzSaved=()=>{let v=100;try{v=+localStorage.getItem('sw_rpsize')||100}catch(e){}return Math.min(RP_SZ[1],Math.max(RP_SZ[0],v))},rz=r=>r*(rp?rp.sz:rpSzSaved())/100;
const GAP_S=120; // längere Lücken zwischen zwei Standortmeldungen nicht interpolieren, Person gilt dann als «letzter Standort»
const durT=s=>{s=Math.max(0,Math.round(s));const h=Math.floor(s/3600),m=Math.floor(s%3600/60),x=s%60;return(h?h+':'+String(m).padStart(2,'0'):m)+':'+String(x).padStart(2,'0')};
const lastIdx=(a,t)=>{let lo=0,hi=a.length-1,r=-1;while(lo<=hi){const m=(lo+hi)>>1;if(a[m][1]<=t){r=m;lo=m+1}else hi=m-1}return r}; // letzter Eintrag mit ts ≤ t
// o.anon: anonymisierte Fassung (Issue #54), o.t: Zeitpunkt beim Umschalten beibehalten
async function openReplay(id,o={}){let d;try{d=await api('incident/replay&id='+id+myQ()+(o.anon?'&anon=1':''))}catch(e){return fail(e)}
  closeReplay();const i=d.incident,ov=document.createElement('div');ov.id='replay';ov.setAttribute('role','dialog');ov.setAttribute('aria-label','Replay');
  ov.innerHTML=`<div id="rpHead"><h2>${kindBadge(i)} Replay – ${esc(i.message)}</h2><button id="rpPlay" class="pri">▶ Abspielen</button><select id="rpSpd" aria-label="Geschwindigkeit">${[1,5,10,30,60,120].map(v=>`<option value="${v}" ${v===30?'selected':''}>${v}× schneller</option>`).join('')}</select><select id="rpTrail" aria-label="Spurlänge">${TRAILS.map(([v,l])=>`<option value="${v}" ${v===trailWin()?'selected':''}>${l}</option>`).join('')}</select><button id="rpAuto" aria-pressed="false" title="Karte zeigt laufend alle sichtbaren aktiven Positionen und folgt ihnen">Auto-Übersicht</button><button id="rpAnon" aria-pressed="${!!d.anon}" ${i.rp_anon?'disabled title="Das Replay wurde endgültig anonymisiert"':d.view_anon?'disabled title="Die Anzeige dieses Einsatzes ist anonymisiert (Verwaltung → Anonymisierung)"':d.forced?'disabled title="Für Einsatzkräfte nur anonymisiert freigegeben (du selbst mit Namen)"':'title="Namen von Einsatzkräften, Rettlingen und Externen durch Bezeichnungen ersetzen, auch im Log"'}>${d.anon?'✓ ':''}${i.rp_anon||d.forced?'Anonymisiert':'Anonym'}</button><button id="rpX">Schliessen</button></div>
    <div id="rpBody"><div id="rpMap"></div><div id="rpFollow" hidden><span></span><button id="rpUnf" aria-label="Folgen beenden" title="Folgen beenden">✕</button></div><aside id="rpSide"><div id="rpInfo"></div><h3 id="rpPH"></h3><div id="rpPeople"></div><h3>Einsatzlog bis zu diesem Zeitpunkt</h3><div id="rpLog"></div></aside></div>
    <div id="rpFoot"><span id="rpTime"></span><div id="rpTl"><input type="range" id="rpRange" aria-label="Zeitpunkt im Einsatz"><div id="rpSeg" title="Aufgezeichnete Zeiträume (Lücken: pausiert oder beendet)"></div></div><span id="rpEnd" class="mut"></span></div>`;
  document.body.appendChild(ov);ov.style.setProperty('--rpsz',rpSzSaved()/100);
  // Zeitraum: Alarmeingang bis Einsatzende (läuft der Einsatz noch: bis jetzt)
  const tr=d.track,t0=tr.length?Math.min(i.alarm_at,tr[0][1]):i.alarm_at,t1=Math.max(i.ended_at||d.now,tr.length?tr[tr.length-1][1]:0,t0+1); // track ist nach Zeit sortiert
  // PLS des Einsatzes und eigene PLS der Rettlinge (Issue #24, Standort mit Stand Einsatzende), je mit Zeitraum [von, bis], in dem sie sichtbar sind:
  // Rettling vom Erfassen bis zum Entfernen; PLS des Einsatzes ab dem ersten Log-Eintrag «setzt» (ohne solchen von Anfang an, z. B. beim Start gesetzt), «entfernt» blendet ihn bis zum nächsten Setzen aus
  const plsLog=d.log.filter(x=>x.kind==='pls'),plsOn=t=>{const x=plsLog.filter(x=>x.ts<=t).pop();return x?!/^entfernt/.test(x.text):!plsLog.length||!/^setzt/.test(plsLog[0].text)};
  const pls=[...(i.lat!=null?[[i.lat,i.lon,'PLS',plsOn]]:[]),...d.rescuees.filter(r=>r.pls_lat!=null).map(r=>[r.pls_lat,r.pls_lon,'PLS '+r.name,t=>r.created<=t&&(r.removed==null||t<r.removed)])];
  const map=L.map('rpMap',{zoomControl:true}).setView(pls.length?[pls[0][0],pls[0][1]]:[46.8,8.2],pls.length?14:8),bases={};
  // Grundkarte über das Fenster «Ansicht» (Issue #53) statt des Leaflet-Ebenenmenüs, gemerkt in sw_base wie in der Einsatz-App; Anbieter des Einsatztyps (Issue #106), closeReplay stellt die eigenen wieder her
  mapsSet(d.maps,d.map_def);Object.assign(bases,mapBases());const baseKey=baseSaved();bases[baseKey].addTo(map);
  pls.forEach(p=>p.mk=L.circleMarker([p[0],p[1]],{radius:rz(9),color:'#fff',weight:2,fillColor:'#ff4d2e',fillOpacity:1}).bindTooltip(esc(p[2]),{permanent:true,direction:'right',className:'rplbl'}));
  // Personen: Verlauf je Person, Farbe der Spezialrolle (Stand Einsatzende)
  // Aufgezeichnete Zeiträume [start, stop]; ausserhalb (Pause/aus) keine Standorte, Spuren und Interpolation enden dort
  const per=d.periods.map(p=>[p.start,p.stop??t1]),perIdx=ts=>per.length?per.findIndex(p=>p[0]<=ts&&ts<=p[1]):0;
  const people=d.participants.map(p=>{const pts=d.track.filter(q=>q[0]===p.user_id);return{...p,name:p.me?p.name+' (ich)':p.name,col:p.color||'#cfd8dc',pts,per:pts.map(q=>perIdx(q[1]))}}); // me: eigene Person (Meine Einsätze, Issue #61)
  const trailL=L.layerGroup().addTo(map),dynL=L.layerGroup().addTo(map),poiL=L.layerGroup().addTo(map);
  people.forEach(p=>{p.line=L.polyline([],{color:p.col,weight:3,opacity:.75}).addTo(trailL);
    p.mk=L.circleMarker([0,0],{radius:rz(8),color:'#0f2430',weight:2,fillColor:p.col,fillOpacity:1}).bindTooltip(esc(p.name),{permanent:true,direction:'right',offset:[rz(8),0],className:'rplbl'})});
  // Helikopter (Issue #73): aufgezeichnete Positionen je Luftfahrzeug, zwischen zwei Meldungen interpoliert (Lücken > AIR_GAP_S nicht), Spur wie bei den Personen
  const air=(d.air||[]).map(a=>({...a,mk:L.marker([0,0],{icon:L.divIcon({className:'',html:'',iconSize:[32,32],iconAnchor:[16,16]}),zIndexOffset:1500,keyboard:false}).bindTooltip('',{direction:'top',offset:[0,-16]}),line:L.polyline([],{color:airCol(a),weight:2,opacity:.75,dashArray:'4 4',interactive:false}).addTo(trailL),hk:''}));
  const rtr={};d.rtrack.forEach(q=>(rtr[q[0]]=rtr[q[0]]||[]).push(q));
  // Fahrzeuge (Issue #177): Sichtungen je Fahrzeug, Verbund aus veh_links; eigene Ebene, neu gezeichnet nur bei Änderungen
  const veh=d.veh&&d.veh.pts.length?{...d.veh,byV:d.veh.pts.reduce((o,q)=>((o[q[0]]=o[q[0]]||[]).push(q),o),{}),name:Object.fromEntries(d.veh.list.map(v=>[v.id,v.name])),L:L.layerGroup().addTo(map),key:''}:null;
  const all=[...pls.map(p=>[p[0],p[1]]),...d.track.map(q=>[q[2],q[3]]),...d.rtrack.filter(q=>q[2]!=null).map(q=>[q[2],q[3]]),...d.pois.flatMap(p=>p.pts),...(d.externals||[]).map(e=>[e.lat,e.lon])];
  if(all.length>1)map.fitBounds(L.latLngBounds(all),{padding:[40,40],maxZoom:17,animate:false}); // ohne Animation: ein verspätetes zoomstart beendete sonst die Auto-Übersicht
  rp={d,map,t:t0,t0,t1,play:false,timer:null,last:0,poiKey:null,logN:-1,people,air,veh,rtr,dynL,poiL,trailL,pls,perIdx,follow:null,pKey:null,bases,baseKey,auto:true,autoBusy:Date.now(),sz:rpSzSaved()};
  // Fenster «Ansicht»: nur Kategorien, die in diesem Einsatz vorkommen (das Suchgebiet zeichnet das Replay nie)
  const has={app:d.track.length,ext:(d.externals||[]).length,res:d.rtrack.length||d.rescuees.some(r=>r.lat!=null),pls:pls.length,pt:d.pois.some(p=>p.kind==='point'||!p.kind),ar:d.pois.some(p=>p.kind==='area'),ln:d.pois.some(p=>p.kind==='line'),mm:d.marks.some(m=>m.mark||m.unmarked!=null),air:air.length,veh:veh?1:0};
  rp.cats=VIEW.map(v=>v[0]).filter(k=>has[k]);
  // Fenster «Ansicht» und Auto-Übersicht (Issue #53)
  const mc=$('#rpMap');mc.insertAdjacentHTML('beforeend','<button id="rpView" aria-expanded="false" aria-controls="viewBox" aria-label="Ansicht: Grundkarte und Kartenelemente" title="Ansicht: Grundkarte und Kartenelemente ein- und ausblenden">'+VIEW_ICON+'</button><div id="viewBox" hidden></div>');
  const vb=$('#viewBox'),bv=$('#rpView');[vb,bv].forEach(x=>{L.DomEvent.disableClickPropagation(x);L.DomEvent.disableScrollPropagation(x)});
  bv.onclick=()=>rpViewBox();vb.onclick=e=>{const a=e.target.closest('[data-va]');if(a)rpSetVis(rpCats().map(v=>v[0]),a.dataset.va==='1');if(e.target.closest('#bViewX'))rpViewBox(false)};
  vb.oninput=e=>{if(e.target.id==='rpSz')rpSetSize(+e.target.value)};
  vb.onchange=e=>{const t=e.target;if(t.name==='vbase')rpSetBase(t.value);else if(t.dataset.vk)rpSetVis([t.dataset.vk],t.checked)};
  map.on('zoomstart',()=>{if(rp&&rp.auto&&Date.now()-rp.autoBusy>1500)rpSetAuto(false)}); // Zoomen von Hand beendet die Auto-Übersicht
  $('#rpAuto').onclick=()=>rpSetAuto(!rp.auto);
  $('#rpAnon').onclick=()=>openReplay(id,{anon:!d.anon,t:rp.t}); // neu laden, Zeitpunkt bleibt
  // Personenliste wie in der Einsatz-App: «Zentrieren» und «Folgen» (Karte folgt der Person beim Abspielen); Verschieben von Hand oder ✕ beendet das Folgen
  map.on('dragstart',()=>{if(rp&&(rp.follow!=null||rp.auto))rpFollow(null)});$('#rpUnf').onclick=()=>rpFollow(null); // von Hand verschieben beendet Folgen und Auto-Übersicht
  $('#rpPeople').onclick=e=>{const b=e.target.closest('button');if(!b)return;const p=rp.people.find(x=>x.user_id===+(b.dataset.c||b.dataset.f));if(!p)return;
    if(b.dataset.c){rpFollow(null);if(p.ll)map.panTo(p.ll)}else rpFollow(rp.follow===p.user_id?null:p.user_id)};
  const R=$('#rpRange');R.min=t0;R.max=t1;R.step=1;R.value=t0;R.oninput=()=>seek(+R.value);
  $('#rpSeg').innerHTML=per.map(([a,b])=>`<span style="left:${(a-t0)/(t1-t0)*100}%;width:${Math.max(.3,(b-a)/(t1-t0)*100)}%"></span>`).join('');
  $('#rpEnd').textContent=durT(t1-i.alarm_at)+(i.ended_at?'':' (läuft)');
  $('#rpPlay').onclick=()=>playReplay(!rp.play);$('#rpX').onclick=closeReplay;
  $('#rpTrail').onchange=e=>{try{localStorage.setItem('sw_rptrail',e.target.value)}catch(_){}drawReplay()};
  $('#rpLog').onclick=e=>{const b=e.target.closest('[data-ts]');if(b)seek(+b.dataset.ts)};
  if(!d.track.length)$('#rpInfo').insertAdjacentHTML('afterend','<div class="mut">Keine Standortmeldungen aufgezeichnet.</div>');
  if(o.t!=null)rp.t=Math.max(t0,Math.min(t1,o.t));
  drawReplay()}
function closeReplay(){if(!rp)return;clearInterval(rp.timer);rp.map.remove();rp=null;mapsSet(me.maps,me.map_def);const o=$('#replay');if(o)o.remove()}
function playReplay(on){if(!rp)return;if(on&&rp.t>=rp.t1)rp.t=rp.t0;rp.play=on;$('#rpPlay').textContent=on?'❚❚ Pause':'▶ Abspielen';clearInterval(rp.timer);
  if(on){rp.last=performance.now();rp.timer=setInterval(()=>{const n=performance.now(),dt=(n-rp.last)/1000;rp.last=n;rp.t=Math.min(rp.t1,rp.t+dt*+$('#rpSpd').value);if(rp.t>=rp.t1)playReplay(false);drawReplay()},200)}}
function rpFollow(id){rp.follow=id;rp.pKey=null;rp.auto=false;drawReplay()}
/* ---------- Replay: Ansicht und Auto-Übersicht (Issue #53) ---------- */
// Kategorien wie in der Einsatz-App (VIEW), ohne Suchgebiet (wird im Replay nicht gezeichnet); ausgeblendete pro Gerät in sw_rpview (getrennt von App und öffentlicher Ansicht)
const rpHide=(()=>{try{return new Set(JSON.parse(localStorage.getItem('sw_rpview')||'[]'))}catch(e){return new Set()}})();
const rpVis=k=>!rpHide.has(k),rpCats=()=>VIEW.filter(([k])=>rp.cats.includes(k));
function rpSetVis(keys,on){keys.forEach(k=>on?rpHide.delete(k):rpHide.add(k));try{localStorage.setItem('sw_rpview',JSON.stringify([...rpHide]))}catch(e){}
  if(!rp)return;rp.poiKey=null;drawReplay();$('#viewBox').querySelectorAll('[data-vk]').forEach(c=>c.checked=rpVis(c.dataset.vk))}
function rpSetBase(k){if(!MAP_PROVIDERS[k]||k===rp.baseKey)return;rp.map.removeLayer(rp.bases[rp.baseKey]);rp.baseKey=k;rp.bases[k].addTo(rp.map);try{localStorage.setItem('sw_base',k)}catch(e){}}
function rpViewBox(on){const b=$('#viewBox');if(!b||!rp)return;on=on===undefined?b.hidden:on;b.hidden=!on;$('#rpView').setAttribute('aria-expanded',on);if(on)b.innerHTML=viewHtml(rp.baseKey,rpCats().length?rpCats():null,rpVis)+`<h4>Grösse der Positionen</h4><label id="rpSzL"><input type="range" id="rpSz" min="${RP_SZ[0]}" max="${RP_SZ[1]}" step="10" value="${rp.sz}" aria-label="Grösse der Positionen in Prozent"><span>${rp.sz} %</span></label>`}
// Grösse der Positionen: Radien der Marker und Abstand der Beschriftung neu setzen, Schrift über --rpsz, übrige Marker beim nächsten Zeichnen
function rpSetSize(v){rp.sz=v;try{localStorage.setItem('sw_rpsize',v)}catch(e){}$('#replay').style.setProperty('--rpsz',v/100);const l=$('#rpSzL span');if(l)l.textContent=v+' %';
  rp.pls.forEach(p=>p.mk.setRadius(rz(9)));rp.people.forEach(p=>{p.mk.setRadius(rz(8));const t=p.mk.getTooltip();t.options.offset=[rz(8),0];t.update()});rp.poiKey=null;drawReplay()}
document.addEventListener('click',e=>{const b=$('#replay #viewBox');if(b&&!b.hidden&&!e.target.closest('#viewBox,#rpView'))rpViewBox(false)});
// Auto-Übersicht: bei jedem Zeichnen alle sichtbaren aktiven Positionen (Einsatzkräfte mit Standort, Externe, nicht gerettete Rettlinge, PLS) im Bild halten.
// Neu ausgerichtet nur, wenn eine Position das Bild verlässt oder deutlich näher gezoomt werden kann (sonst springt die Karte beim Abspielen); beim Öffnen immer an
function rpSetAuto(on){rp.auto=on;if(on)rp.follow=null;rp.pKey=null;drawReplay()}
function rpAutoFit(pts){if(!rp.auto||!pts.length)return;const m=rp.map,b=L.latLngBounds(pts),view=m.getBounds().pad(-.08),z=Math.min(m.getBoundsZoom(b,false,L.point(80,80)),16);
  if(pts.length>1?view.contains(b)&&z<m.getZoom()+1:view.contains(b))return;rp.autoBusy=Date.now();
  if(pts.length>1)m.fitBounds(b,{padding:[40,40],maxZoom:16,animate:false});else m.setView(pts[0],Math.max(m.getZoom(),15),{animate:false})}
function seek(t){if(!rp)return;rp.t=Math.max(rp.t0,Math.min(rp.t1,t));drawReplay()}
// Escape schliesst, Leertaste spielt ab/pausiert (nicht auf Knöpfen/Reglern, die werten sie selbst aus)
document.addEventListener('keydown',e=>{if(!rp)return;if(e.key==='Escape'){const b=$('#replay #viewBox');if(b&&!b.hidden){rpViewBox(false);return $('#rpView').focus()}return closeReplay()}
  if(e.key===' '&&!e.target.closest('input,textarea,select,button')){e.preventDefault();playReplay(!rp.play)}});
function drawReplay(){const{d,t}=rp,i=d.incident,on=(a,b)=>a!=null&&a<=t&&(b==null||t<b);
  rp.tNow=t;$('#rpRange').value=Math.floor(t);$('#rpTime').textContent=new Date(t*1000).toLocaleString(LOC)+' · T+'+durT(t-i.alarm_at);
  // Personen: Position zum Zeitpunkt t (zwischen zwei Meldungen interpoliert), Spur bis t
  const info=[];
  const pi=rp.perIdx(t),rec=pi>=0; // zum Zeitpunkt t aufgezeichnet?
  // Spur bis Punkt k, je aufgezeichnetem Zeitraum ein eigenes Teilstück (keine Linie über Pausen)
  // Spurlänge: -1 = ganze Spur, 0 = keine, sonst nur Meldungen der letzten n Sekunden vor t
  const win=+$('#rpTrail').value,from=win<0?-Infinity:t-win;
  const trail=(p,k,ll)=>{const s=[];if(!win)return s;let j0=0;while(j0<=k&&p.pts[j0][1]<from)j0++;
    for(let j=j0;j<=k;j++){if(j===j0||p.per[j]!==p.per[j-1])s.push([]);s[s.length-1].push([p.pts[j][2],p.pts[j][3]])}if(ll&&s.length)s[s.length-1].push(ll);return s};
  rp.people.forEach(p=>{const k=lastIdx(p.pts,t),here=rec&&k>=0&&p.per[k]===pi&&(p.left_at==null||t<p.left_at);p.ll=null;
    const sv=rpVis('app'); // Kategorie «Einsatzkräfte mit App» (Ansicht): Liste und Folgen bleiben, nur Marker und Spur fehlen
    if(!here){rp.dynL.removeLayer(p.mk);p.line.setLatLngs(sv?trail(p,k):[]);if(on(p.joined,p.left_at))info.push([p,rec?'kein Standort':'nicht aufgezeichnet']);return}
    const a=p.pts[k],b=p.pts[k+1];let ll=[a[2],a[3]],age=t-a[1];
    if(b&&p.per[k+1]===pi&&b[1]-a[1]<=GAP_S){const f=(t-a[1])/(b[1]-a[1]);ll=[a[2]+(b[2]-a[2])*f,a[3]+(b[3]-a[3])*f];age=0}
    p.ll=ll;p.veh=a[4]&&rp.veh?rp.veh.name[a[4]]:null;p.mk.setLatLng(ll).setStyle({fillOpacity:age>GAP_S?.45:1});if(sv)rp.dynL.addLayer(p.mk);else rp.dynL.removeLayer(p.mk);
    p.line.setLatLngs(sv?trail(p,k,ll):[]);info.push([p,(age>GAP_S?'letzte Meldung vor '+durT(age):'Standort aktuell')+(p.veh?' · im Fahrzeug «'+p.veh+'»':'')])});
  // Helikopter zum Zeitpunkt t (Issue #73): sichtbar bis AIR_GAP_S nach der letzten Position
  const airNow=[];rp.air.forEach(a=>{const k=lastIdx(a.pts,t),p=k>=0?a.pts[k]:null,q=a.pts[k+1];let ll=null;
    if(p&&t-p[1]<=AIR_GAP_S){ll=[p[2],p[3]];if(q&&q[1]-p[1]<=AIR_GAP_S){const f=(t-p[1])/(q[1]-p[1]);ll=[p[2]+(q[2]-p[2])*f,p[3]+(q[3]-p[3])*f]}}
    if(!ll||!rpVis('air')){rp.dynL.removeLayer(a.mk);a.line.setLatLngs([]);return}
    const x={...a,lat:ll[0],lon:ll[1],alt:p[4],gnd:p[4]===0,trk:p[5],at:p[1]},h=airIconHtml(x,0,x.trk||0);
    if(h!==a.hk){a.hk=h;a.mk.setIcon(L.divIcon({className:'',html:h,iconSize:[32,32],iconAnchor:[16,16]}))}
    a.mk.setLatLng(ll).setTooltipContent(esc(airName(x))+(x.desc||x.type?' · '+esc(x.desc||x.type):''));rp.dynL.addLayer(a.mk);
    let j0=0;while(j0<=k&&a.pts[j0][1]<from)j0++;a.line.setLatLngs(win&&j0<=k?[...a.pts.slice(j0,k+1).map(z=>[z[2],z[3]]),ll]:[]);airNow.push(x)});
  // Fahrzeuge zum Zeitpunkt t: letzte Sichtung (zwischen zwei Sichtungen interpoliert), verladene beim obersten Fahrzeug der Kette
  if(rp.veh){const V=rp.veh,l=V.list.map(v=>{const pt=V.byV[v.id]||[],k=lastIdx(pt,t),p=k>=0?pt[k]:null,q=pt[k+1];let ll=p?[p[2],p[3]]:null;
      if(p&&q&&q[1]-p[1]<=GAP_S){const f=(t-p[1])/(q[1]-p[1]);ll=[p[2]+(q[2]-p[2])*f,p[3]+(q[3]-p[3])*f]}const ln=V.links.find(x=>x[0]===v.id&&x[2]<=t&&(x[3]==null||t<x[3]));
      return{...v,lat:ll?ll[0]:null,lon:ll?ll[1]:null,seen_at:p?p[1]:null,carrier_id:ln?ln[1]:null}});
    l.forEach(v=>{const r=vehRootOf(l,v);if(r!==v&&r.lat!=null){v.lat=r.lat;v.lon=r.lon}});
    const vk=rpVis('veh')?JSON.stringify(l.map(v=>[v.id,v.lat==null?null:v.lat.toFixed(5),v.lon==null?null:v.lon.toFixed(5),v.carrier_id])):'';
    if(vk!==V.key){V.key=vk;vehDraw(V.L,vk?{...V,list:l,stale_min:1e9}:null,t,null)}}
  // Positionen & Bereiche, Rettlinge und Nachrichten-Markierungen: nur neu zeichnen, wenn sich der sichtbare Bestand ändert
  const pois=d.pois.filter(p=>on(p.created,p.removed)),marks=d.marks.filter(m=>m.created<=t&&(m.mark||(m.unmarked!=null&&t<m.unmarked)));
  const res=d.rescuees.filter(r=>on(r.created,r.removed)).map(r=>{const tr=rp.rtr[r.id]||[],k=lastIdx(tr,t),pos=k>=0?(tr[k][2]==null?null:[tr[k][2],tr[k][3]]):!tr.length&&on(r.loc_at)?[r.lat,r.lon]:null;return{...r,pos,ok:on(r.rescued_at)}});
  // externe Einsatzkräfte (Issue #39): Standort und Spezialrolle mit Stand Einsatzende, sichtbar vom Erfassen bis zum Entfernen
  const ext=(d.externals||[]).filter(e=>on(e.created,e.removed));
  const pls=rp.pls.filter(p=>p[3](t));
  const key=JSON.stringify([pois.map(p=>p.id),marks.map(m=>m.id),res.map(r=>[r.id,r.pos,r.ok]),ext.map(e=>e.id),pls.map(p=>p[2])]);
  if(key!==rp.poiKey){rp.poiKey=key;rp.poiL.clearLayers();pls.filter(()=>rpVis('pls')).forEach(p=>rp.poiL.addLayer(p.mk));
    pois.filter(p=>rpVis(poiVk(p))).forEach(p=>{const l=p.kind==='area'?L.polygon(p.pts,{color:p.color,weight:2,fillOpacity:.15}):p.kind==='line'?L.polyline(p.pts,{color:p.color,weight:4,opacity:.95}):p.sym?L.marker(p.pts[0],{icon:symIcon(p,rz(30))}):L.circleMarker(p.pts[0],{radius:rz(7),color:'#fff',weight:2,fillColor:p.color,fillOpacity:1});l.bindTooltip(esc(p.name),{permanent:true,direction:p.kind!=='point'?'center':'right',className:'rplbl',offset:p.sym?symTip(p,rz(30)):[0,0]}).addTo(rp.poiL)});
    marks.filter(()=>rpVis('mm')).forEach(m=>L.circleMarker([m.mark_lat,m.mark_lon],{radius:rz(6),color:'#0f2430',weight:2,fillColor:'#2ee6d6',fillOpacity:1}).bindTooltip(esc((m.name||'')+': '+m.text.slice(0,60))).addTo(rp.poiL));
    ext.filter(()=>rpVis('ext')).forEach(e=>{const rc=(roles.find(r=>r.id===e.role_id)||{}).color;return L.circleMarker([e.lat,e.lon],{radius:rz(8),color:e.color&&rc?rc:'#fff',weight:e.color&&rc?3:2,dashArray:'3',fillColor:e.color||rc||'#cfd8dc',fillOpacity:1}).bindTooltip(esc(e.name)+' (extern)',{permanent:true,direction:'right',offset:[rz(8),0],className:'rplbl'}).addTo(rp.poiL)});
    res.filter(r=>r.pos&&rpVis('res')).forEach(r=>L.circleMarker(r.pos,{radius:rz(9),color:'#fff',weight:2,fillColor:r.ok?'#35c27a':'#ff9f1c',fillOpacity:1}).bindTooltip((r.ok?'✓ ':'R ')+esc(r.name),{permanent:true,direction:'right',offset:[rz(8),0],className:'rplbl'}).addTo(rp.poiL))}
  // Notruf (Issue #240): roter Ring um die auslösende Person, solange der Notruf läuft
  const sosNow=(d.sos||[]).map((x,i)=>({i,p:rp.people.find(p=>p.user_id===x[0]),ack:x[3]!=null&&x[3]<=t,on:x[1]<=t&&(x[2]==null||t<x[2])}));rp.sosMk=rp.sosMk||[];
  sosNow.forEach(s=>{let m=rp.sosMk[s.i];if(s.on&&s.p&&s.p.ll){if(!m)m=rp.sosMk[s.i]=L.circleMarker(s.p.ll,{radius:rz(16),color:'#e5383b',weight:4,fill:false,interactive:false});m.setLatLng(s.p.ll).setRadius(rz(16));rp.dynL.addLayer(m)}else if(m)rp.dynL.removeLayer(m)});
  const sosTxt=sosNow.filter(s=>s.on).map(s=>esc(s.p?s.p.name:'Einsatzkraft')+(s.ack?' (quittiert)':''));
  const fl=d.flow.filter(f=>f.ts<=t).pop();
  $('#rpInfo').innerHTML=`<h3 style="margin-top:0">Lage</h3>${sosTxt.length?`<div style="color:#e5383b"><b>SOS: ${sosTxt.join(', ')}</b></div>`:''}${rec?'':'<div><b>Aufzeichnung zu diesem Zeitpunkt pausiert oder aus</b> – keine Standorte der Einsatzkräfte</div>'}<div class="mut">${fl?esc(fl.text.replace(/^setzt die /,'')):'Fliessgeschwindigkeit nicht gesetzt'}</div>
    ${ext.length?`<div class="mut">Externe Einsatzkräfte: ${ext.map(e=>esc(e.name)).join(', ')}</div>`:''}${airNow.length?`<div class="mut">Helikopter: ${airNow.map(x=>esc(airName(x))+' ('+esc(airAltS(x))+')').join(', ')}</div>`:''}<div class="mut">Rettlinge: ${res.length?res.map(r=>esc(r.name)+' – '+(r.ok?'gerettet':r.pos?'Standort bekannt':'vermisst')).join(', '):'keine erfasst'}</div>
`;
  rpPeople(info);
  rpAutoFit([...(rpVis('app')?rp.people.filter(p=>p.ll).map(p=>p.ll):[]),...(rpVis('ext')?ext.map(e=>[e.lat,e.lon]):[]),...(rpVis('res')?res.filter(r=>r.pos&&!r.ok).map(r=>r.pos):[]),...(rpVis('pls')?pls.map(p=>[p[0],p[1]]):[])]);
  $('#rpAuto').setAttribute('aria-pressed',rp.auto);$('#rpAuto').textContent=(rp.auto?'✓ ':'')+'Auto-Übersicht';
  // Log: nur Einträge bis t, neueste zuerst; Klick springt zum Zeitpunkt
  const lg=d.log.filter(x=>x.ts<=t);if(lg.length!==rp.logN){rp.logN=lg.length;
    $('#rpLog').innerHTML=lg.reverse().map(x=>`<button class="rpl" data-ts="${x.ts}" style="border-left-color:${KIND_COL[x.kind]||'#888'}"><span class="t">${fmtT(x.ts)}</span><b>${esc(x.name||'System')}</b> ${esc(x.text)}${x.kind==='voice'&&x.voice&&x.audio?`<span class="vpl lk" role="button" tabindex="0" data-vplay="${x.voice}" title="Durchsage abspielen">▶</span>`:''}</button>`).join('')||'<div class="mut">Noch keine Einträge</div>'}}
// Einsatzkräfte im Replay: nach Spezialrolle gruppiert (Reihenfolge wie in der Verwaltung, ohne Rolle zuletzt), mit «Zentrieren» und «Folgen».
// Die Liste wird nur neu aufgebaut, wenn sich Personen, Standort ja/nein oder das Folgen ändern; Status und Koordinaten werden direkt ersetzt (sonst gehen Klicks beim Abspielen verloren).
function rpPeople(info){const cs=me&&(me.coord_sys||me.coord_default)||'lv95',f=rp.follow!=null&&rp.people.find(p=>p.user_id===rp.follow);
  const grp=[...roles.map(r=>({n:r.name,c:r.color,items:info.filter(([p])=>p.role_id==r.id)})),{n:'Ohne Spezialrolle',items:info.filter(([p])=>!roles.some(r=>r.id==p.role_id))}].filter(g=>g.items.length);
  const key=JSON.stringify([grp.map(g=>g.items.map(([p])=>[p.user_id,!!p.ll])),rp.follow]);
  if(key!==rp.pKey){rp.pKey=key;$('#rpPH').textContent=`Einsatzkräfte (${info.length})`;
    $('#rpPeople').innerHTML=grp.map(g=>`<div class="rpg">${g.c?`<span style="color:${esc(g.c)}">●</span> `:''}${esc(g.n)} (${g.items.length})</div>`+g.items.map(([p])=>{const fo=rp.follow===p.user_id;
      return `<div class="rpp"><i style="background:${esc(p.col)}"></i><span class="nm"><b>${esc(p.name)}</b>${rp.d.anon?'':gdots(p.user_id)}${p.mode_name?' <span class="mut">· '+esc(p.mode_name)+'</span>':''}<small data-st="${p.user_id}"></small></span>${p.ll?`<button data-c="${p.user_id}" title="Auf der Karte zentrieren">Zentrieren</button>`:''}${p.ll||fo?`<button data-f="${p.user_id}" aria-pressed="${fo}" title="Karte folgt dieser Person">${fo?'Folgt':'Folgen'}</button>`:''}</div>`}).join('')).join('')||'<div class="mut">Noch niemand im Einsatz</div>'}
  info.forEach(([p,s])=>{const e=$(`#rpPeople [data-st="${p.user_id}"]`),c=p.ll&&fmtC(p.ll[0],p.ll[1],cs),x=rpStAt(p.user_id,rp.tNow);if(e)e.textContent=(x?x+' · ':'')+s+(c?' · '+c:'')});
  // Folgen: Karte bei jedem Bild auf die Person schieben (Zoom bleibt); ohne Standort (Pause, ausgetreten) bleibt die Karte stehen
  const fc=$('#rpFollow');fc.hidden=!f&&!rp.auto;fc.firstChild.textContent=f?'Folgt: '+f.name+(f.ll?'':' (kein Standort)'):'Auto-Übersicht';$('#rpUnf').title=f?'Folgen beenden':'Auto-Übersicht beenden';$('#rpUnf').setAttribute('aria-label',$('#rpUnf').title);if(f&&f.ll)rp.map.panTo(f.ll,{animate:false})}
// Status einer Person zum Zeitpunkt t (Issue #306): letzter Wechsel bis t aus d.status (h = {user_id: [[Zeit, code], …]}, list = Statusliste)
function rpStAt(u,t){const S=rp.d&&rp.d.status;if(!S)return'';const h=(S.h||{})[u]||[];let c=null;for(const[a,x]of h){if(a>t)break;c=x}const r=c&&S.list.find(l=>l.code===c);return r?r.name:''}
