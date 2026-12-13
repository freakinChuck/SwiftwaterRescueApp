// Einsatz-App: Geodaten-Ebene und Personeninfo (Issue #105, #182). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Geodaten-Ebene (Issue #182, Funktion «geo»): Objekte am Gewässer aus OpenStreetMap, zuschaltbar ----------
   Im Fenster «Ansicht» zuerst ausgeblendet (VIEW_OFF), darunter je Objektart ein Häkchen (ausgeblendete pro Gerät in sw_geokinds). Geladen ab Zoomstufe GEO_Z in Kacheln
   von GEO_T Grad (geo/tile, gleicher Zwischenspeicher wie die Verwaltung), höchstens 9 im Bild, je 30 min im Gerät behalten. Wirkt auf nichts (nur Orientierung).
   Popup: Angaben, Quelle, 🧭; Einsatzleitung «Als Markierung übernehmen», mit Recht geo «Als festen Standort übernehmen» (Vorgaben der Verwaltung). */
let geoLayer=null,geoKey='',geoBusy=false,geoErr='',geoSrc='';const geoTiles=new Map(),GEO_Z=13,GEO_T=0.1;
const geoKOff=(()=>{try{return new Set(JSON.parse(localStorage.getItem('sw_geokinds')||'[]'))}catch(e){return new Set()}})();
const geoKinds=()=>((st&&st.geo_kinds)||[]).filter(k=>k.live);
const geoOn=()=>!!(map&&st&&feat('geo')&&geoKinds().length&&vis('geo'));
const geoTileList=()=>{const b=map.getBounds(),t=[];for(let x=Math.floor(b.getWest()/GEO_T);x<=Math.floor(b.getEast()/GEO_T);x++)for(let y=Math.floor(b.getSouth()/GEO_T);y<=Math.floor(b.getNorth()/GEO_T);y++)t.push([x,y]);return t};
const geoItems=tl=>{const m=new Map(),ok=new Set(geoKinds().map(k=>k.k));tl.forEach(([x,y])=>((geoTiles.get(x+','+y)||{}).items||[]).forEach(it=>{if(ok.has(it.kind)&&!geoKOff.has(it.kind))m.set(it.ref,it)}));return[...m.values()]};
const geoFind=ref=>{for(const c of geoTiles.values()){const it=(c.items||[]).find(x=>x.ref===ref);if(it)return it}return null};
const geoKn=k=>(((st&&st.geo_kinds)||[]).find(x=>x.k===k)||{name:k});
async function geoSync(){if(!geoLayer)return;if(!geoOn()||map.getZoom()<GEO_Z){geoDraw([]);geoInfoUpd();return}
  const tl=geoTileList();if(tl.length>9){geoDraw([]);geoInfoUpd();return}
  geoDraw(tl);const miss=tl.filter(([x,y])=>{const c=geoTiles.get(x+','+y);return!c||Date.now()-c.t>(c.err?60e3:30*60e3)});if(!miss.length||geoBusy)return geoInfoUpd();
  geoBusy=true;geoInfoUpd();
  for(const [x,y] of miss){try{const r=await api('geo/tile',{x,y});geoTiles.set(x+','+y,{items:r.items,t:Date.now()});geoSrc=r.src;geoErr=''}catch(e){geoTiles.set(x+','+y,{items:[],t:Date.now(),err:1});geoErr=e.message}}
  geoBusy=false;if(geoOn()&&map.getZoom()>=GEO_Z)geoDraw(geoTileList());geoInfoUpd()}
const geoTags=it=>{const t=it.tags||{};return[t.operator&&'Betreiber: '+t.operator,t.ref&&'Nr. '+t.ref,t.height&&'Höhe: '+t.height+(/\d$/.test(t.height)?' m':''),t.access&&'Zugang: '+t.access,t.description].filter(Boolean).join(' · ')};
function geoDraw(tl){const its=tl.length?geoItems(tl):[],cm=!!(st&&st.incident&&st.can_manage&&feat('poi')),cg=can('geo'),k=its.map(i=>i.ref).join()+[...geoKOff]+cm+cg+feat('nav');if(k===geoKey)return;geoKey=k;geoLayer.clearLayers();
  its.forEach(it=>{const kn=geoKn(it.kind),nm=it.name||kn.name+(it.water?' '+it.water:''),pop=`<div class="mmpop"><b>${esc(nm)}</b><span class="t">${esc(kn.name)}${it.water?' · '+esc(it.water):''}${it.pts?' · '+(it.line?'Linie':'Fläche'):''}</span>${geoTags(it)?`<span class="t">${esc(geoTags(it))}</span>`:''}<span class="t" style="font-size:.75rem">Geodaten © OpenStreetMap-Mitwirkende, nicht geprüft</span>${navBtn(it.lat,it.lon,nm,'Navigieren')}${cm?`<button data-geop="${esc(it.ref)}">Als Markierung übernehmen</button>`:''}${cg?`<button data-geof="${esc(it.ref)}">Als festen Standort übernehmen</button>`:''}</div>`;
    if(it.pts)placeGeo(it,{color:'#5c677d',weight:2,dashArray:'3 5',fillOpacity:.08,opacity:.9}).bindPopup(pop).addTo(geoLayer);
    L.marker([it.lat,it.lon],{icon:L.divIcon({className:'',html:`<div class="geok">${esc(kn.abbr||'·')}</div>`,iconSize:[24,18],iconAnchor:[12,9]}),zIndexOffset:500}).bindTooltip(esc(nm)+' · '+esc(kn.name)).bindPopup(pop).addTo(geoLayer)})}
function geoInfoUpd(){const o=$('#geoInfo');if(!o)return;const z=map&&map.getZoom()<GEO_Z,many=!z&&map&&geoTileList().length>9;
  o.textContent=!vis('geo')?'Objekte am Gewässer aus OpenStreetMap (Wehre, Brücken, Einwasserungen …), nur zur Orientierung.':z||many?'Sichtbar ab näherem Zoom (Zoomstufe '+GEO_Z+').':geoBusy?'Wird geladen …':geoErr?'⚠ '+geoErr:geoItems(geoTileList()).length+' Objekte im Bild · © OpenStreetMap-Mitwirkende'}
// unter «Geodaten» im Fenster «Ansicht»: je Objektart ein Häkchen und der Stand
function viewGeoKinds(){const l=$('#viewBox [data-vk="geo"]'),old=$('#vgKinds');if(old)old.remove();if(!l)return;
  l.closest('label').insertAdjacentHTML('afterend',`<div id="vgKinds" style="margin-left:1.5rem">${vis('geo')?geoKinds().map(k=>`<label><input type="checkbox" data-vgk="${k.k}" ${geoKOff.has(k.k)?'':'checked'}> ${esc(k.icon||'')} ${esc(k.name)}</label>`).join(''):''}<div class="mut" id="geoInfo" style="font-size:.8rem"></div></div>`);geoInfoUpd()}
document.addEventListener('change',e=>{const c=e.target.closest('[data-vgk]');if(c){c.checked?geoKOff.delete(c.dataset.vgk):geoKOff.add(c.dataset.vgk);try{localStorage.setItem('sw_geokinds',JSON.stringify([...geoKOff]))}catch(x){}geoKey='';geoSync()}
  else if(e.target.closest('[data-vk="geo"]'))setTimeout(viewGeoKinds,0)});
document.addEventListener('click',e=>{const b=e.target.closest('[data-geop],[data-geof]');if(!b)return;const it=geoFind(b.dataset.geop||b.dataset.geof);if(!it)return;map.closePopup();const kn=geoKn(it.kind),nm=it.name||kn.name+(it.water?' '+it.water:'');
  if(b.dataset.geop)dlg('Als Markierung übernehmen',`<label class="mut">Bezeichnung<input id="gpN" maxlength="80" value="${esc(nm)}"></label><div class="mut">${it.pts?(it.line?'Als Linie':'Als Bereich'):'Als Markierung'} der Lage, für alle sichtbar.</div>`,
      async d=>{await api('incident/poi',{kind:it.pts?(it.line?'line':'area'):'point',name:$('#gpN',d).value,color:'#ff9f1c',pts:it.pts||[[it.lat,it.lon]]});toast('Übernommen','ok');poll()},'Übernehmen');
  else dlg('Als festen Standort übernehmen',`<label class="mut">Name<input id="gfN" maxlength="80" value="${esc(nm)}"></label><div class="mut">Kategorie, Eigenschaften, Kürzel und Farbe gemäss den Vorgaben der Verwaltung («Geodaten übernehmen»). Der Standort erscheint danach in jedem Einsatz; bearbeiten in der Verwaltung unter «Feste Standorte».</div>`,
      async d=>{await api('geo/import',{items:[{...it,name:$('#gfN',d).value}]});toast('Als festen Standort übernommen','ok');poll()},'Übernehmen')});
/* ---------- Personeninfo (Issue #105, Funktion «pinfo»): Infofenster beim Antippen einer Einsatzkraft ----------
   Nicht blockierend: hängt als eigener Marker über der Person und fährt bei jeder Aktualisierung mit, Karte und übrige Elemente bleiben bedienbar.
   Inhalt: Profilbild, Name, Spezialrolle, Einrückoption, alle Einsatzgruppen (st.groups, unabhängig von «Farbe beim Namen»), Standort; Folgen und 🧭.
   Schliesst über ✕, Escape, Antippen der leeren Karte, wenn die Person den Einsatz verlässt, ausgeblendet wird oder keinen Standort mehr hat. Ohne die Funktion fragt das Antippen wie bisher nach der Navigation. */
let pinfo=null,pinfoMk=null,pinfoKey=''; // pinfo: Schlüssel 'u<user_id>' bzw. 'x<id der Externen>'
const pinfoK=p=>p.jk||(p.ext?'x'+p.id:'u'+p.user_id);
const pByK=k=>k[0]==='j'?jPplAll().find(p=>p.jk===k):k[0]==='x'?extList().find(e=>pinfoK(e)===k):activePeople().find(p=>pinfoK(p)===k);
const pVis=p=>p.jk?!othHide().includes(p.ok):p.ext?vis('ext'):vis('app');
const pplOn=(m,items)=>m.on('click',()=>{if(document.body.classList.contains('picking'))return;const a=items[0];
  if(feat('pinfo'))pinfoOpen(items);else if(feat('nav'))navTo(a.lat,a.lon,items.map(x=>x.name).join(', '))});
const pinfoItems=()=>(pinfo||[]).map(pByK).filter(p=>p&&pVis(p)&&p.lat!=null);
function pinfoOpen(list){pinfo=list.map(pinfoK);pinfoKey='';pinfoDraw()}
// Knopf «Info» im Fenster «Einsatzkräfte»: Infofenster öffnen und die Person zentrieren (Zoom bleibt)
// Direktanruf (Issue #44): Nummer nur, wenn der Server sie liefert (Funktion «call», Einstellung phone: show = anzeigen, call = Knopf); nie bei einem selbst
const phCfg=p=>p.jk?p.pcfg:st&&st.phone_cfg; // Partner: Einstellung der Partnerorganisation
const phOf=p=>!p.ext&&p.phone&&phCfg(p)&&(p.jk||p.user_id!=me.id)?p.phone:'';
const telTxt=p=>phOf(p)&&phCfg(p).show?`<small>📞 ${esc(phOf(p))}</small>`:'';
const telBtn=p=>phOf(p)&&phCfg(p).call?`<a class="btn tel" href="tel:${esc(phOf(p).replace(/[^0-9+]/g,''))}" title="${esc(p.name)} anrufen">📞 Anrufen</a>`:'';
const pinfoBtn=p=>feat('pinfo')&&p.lat!=null&&pVis(p)&&!(!p.jk&&!p.ext&&p.user_id==me.id)?`<button data-pi="${pinfoK(p)}" title="Infofenster auf der Karte zeigen">ℹ Info</button>`:'';
function pinfoShow(k){const p=pByK(k);if(!p||p.lat==null)return;
  if(followId!=null||autoView)stopFollow();map.panTo([p.lat,p.lon]);pinfoOpen([p]);if(narrow())togglePanel('people',false)}
function pinfoClose(){if(!pinfo)return;pinfo=null;pinfoDraw()}
function pinfoHtml(it){const gs=(st&&st.groups)||[];
  const one=p=>{const r=!p.jk&&roles.find(x=>x.id==p.role_id),g=p.ext||p.jk?[]:(p.groups||[]).map(id=>gs.find(x=>x.id===id)).filter(Boolean),f=!p.ext&&followId===(p.jk||p.user_id);
    const sub=p.jk?[esc(p.role||'Ohne Spezialrolle'),p.ext?'Externe Einsatzkraft':esc(p.mode||''),esc(p.org_name)].filter(Boolean).join(' · ') // Partnerorganisation: Rolle und Option als Text
      :[r?`<span style="color:${esc(r.color)}">●</span> ${esc(r.name)}`:'Ohne Spezialrolle',p.ext?'Externe Einsatzkraft':esc(modeOf(p.mode).name)].join(' · ');
    return `<div class="pih">${imgOk(p.photo)?`<img src="${esc(p.photo)}" alt="">`:mk(p)}<div><b>${esc(p.name)}</b><small>${sub}</small></div></div>`+
      (g.length?`<div class="pig">${g.map(x=>`<span class="gchip"><i style="background:${esc(x.color)}"></i>${esc(x.name)}</span>`).join('')}</div>`:'')+
      (p.ext&&p.descr?`<div class="pid">${esc(p.descr)}</div>`:'')+(p.ext||p.jk?'':vehOf(p)+stLine(p)+wtLine(p))+(telTxt(p)?`<div class="pid">${telTxt(p)}</div>`:'')+
      `<small class="mut">${p.ext?'Fester Standort':p.loc_at?'Standort '+esc(ago(p.loc_at)):'Standort'}${esc(fcs(p.lat,p.lon))}</small>`+(p.jk?'':etaS([p]))+
      `<div class="pib">${p.ext?'':`<button data-pif="${esc(p.jk||p.user_id)}" aria-pressed="${f}" title="Karte folgt dieser Person">${f?'Folgt':'Folgen'}</button>`}${navBtn(p.lat,p.lon,p.name)}${telBtn(p)}${stBtn(p)}${wtBtn(p)}</div>`};
  return `<div class="pinfo" role="dialog" aria-label="Personeninfo"><button class="pix" data-pix="1" aria-label="Infofenster schliessen" title="Schliessen">✕</button>${it.map(one).join('<hr>')}</div>`}
function pinfoDraw(){const it=pinfo&&feat('pinfo')&&st&&st.incident?pinfoItems():[];
  if(!it.length){pinfo=null;pinfoKey='';if(pinfoMk){map.removeLayer(pinfoMk);pinfoMk=null}return}
  const ll=[it[0].lat,it[0].lon],k=JSON.stringify([it.map(p=>[pinfoK(p),p.name,p.role_id,p.role,p.mode,p.groups,p.lat,p.lon,p.loc_at,p.descr,(p.photo||'').length,p.phone,p.jk?'':etaTxt([p])]),followId,st.wtime&&(st.wtime.run||[]).map(r=>[r.id,r.user_id,r.lim_s,r.suit]),st.can_manage,feat('nav'),st.phone_cfg,st.groups,roles.map(r=>[r.id,r.name,r.color]),Math.floor(st.now/60)]);
  if(!pinfoMk)pinfoMk=L.marker(ll,{icon:L.divIcon({className:'pinfo-w',html:'',iconSize:[0,0],iconAnchor:[0,0]}),zIndexOffset:5000,keyboard:false}).on('click',()=>{}).addTo(map);else pinfoMk.setLatLng(ll); // eigener Klick-Listener: sonst reicht Leaflet Klicks im Fenster als Kartenklick weiter (schliesst es)
  if(k!==pinfoKey){pinfoKey=k;const el=pinfoMk.getElement();if(el)el.innerHTML=pinfoHtml(it)}}
document.addEventListener('click',e=>{if(e.target.closest('[data-pix]'))return pinfoClose();const f=e.target.closest('[data-pif]');if(f){toggleFollow(fid(f.dataset.pif));pinfoKey='';pinfoDraw()}});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&pinfo&&!document.querySelector('.dlg'))pinfoClose()});
document.addEventListener('click',e=>{const b=e.target.closest('[data-nav]');if(!b)return;const [la,lo]=b.dataset.nav.split(',').map(Number);map.closePopup();navGo(la,lo,b.dataset.nn)});
// Karte: nur neu zeichnen, wenn sich Inhalt, Sichtbarkeit oder Berechtigung ändern (ein offenes Popup bleibt offen)
function drawPois(){if(!poiLayer)return;poiHideLoad();const ps=(st&&st.incident&&st.pois)||[],fs=(st&&feat('place')&&st.places)||[],k=JSON.stringify(ps.map(p=>[p.id,p.name,p.color,p.sym]))+JSON.stringify(fs)+JSON.stringify([st&&st.place_props,st&&st.stops,st&&st.incident&&st.incident.stop_on,[...areaHot],feat('area')])+[...poiHide]+vis('pt')+vis('ar')+vis('ln')+vis('place')+JSON.stringify(fs.map(f=>pcOn(f.cat_id)))+pcLbl()+!!(st&&st.can_manage)+feat('nav');if(k===poiKey)return;poiKey=k;poiLayer.clearLayers();
  // Feste Standorte (Issue #96): eckige Marker in der Farbe mit Kürzel, über den Fahrzeugen (zIndexOffset 1600 > 1500, sonst verdeckt), ausblendbar je Eintrag ('f'+id in poiHide) und als Kategorie
  // feste Bereiche (pts): Fläche in der Farbe, gestrichelt (Unterschied zu den Bereichen der Einsatzleitung), Beschriftung in der Mitte, Navigation zur Mitte
  // feste Linien (line, Issue #134, z. B. Fahrrinnen): breiter gestrichelter Strich, Beschriftung und Navigation auf halber Länge
  // Namen ausgeschaltet (pcLbl): Name nur beim Darüberfahren und im Popup
  const lb=pcLbl();
  fs.filter(placeShown).forEach(f=>(f.pts?placeGeo(f,{color:f.color||PLACE_COL,weight:2,dashArray:f.line?'12 6':'6 4',fillOpacity:.12}).bindTooltip(esc(f.name),{permanent:lb,sticky:!lb,direction:'center',className:'poilbl'})
      :L.marker([f.lat,f.lon],{icon:L.divIcon({className:'',html:`<div class="plcw"><div class="plc${areaHot.has(f.id)?' hot':''}" style="background:${f.color||PLACE_COL}">${esc(f.abbr||'◆')}</div>${placeBadge(f)}</div>`,iconSize:[26,26],iconAnchor:[13,13]}),zIndexOffset:1600}).bindTooltip(esc(f.name),{permanent:lb,direction:'right',className:'poilbl',offset:[12,0]}))
    .bindPopup(()=>`<div class="mmpop"><b>${placeBadge(f,1)}${esc(f.name)}</b><span class="t">${esc(placeInfo(f))}</span>${propChips(f)?`<span class="t">${propChips(f)}</span>`:''}${etaP([f,...(f.pts||[])])}${f.src_ref?'<span class="t" style="font-size:.75rem">© OpenStreetMap-Mitwirkende</span>':''}${placeNavBtn(f,f.nav&&f.nav.length>1?'Navigieren ('+f.nav.length+' Ziele)':f.nav&&f.nav.length?'Navigieren'+(f.nav[0].note?' – '+f.nav[0].note:''):f.pts?'Navigieren (Mitte)':'Navigieren')}${stopBtn(f)}${placeDocBtn(f)}${placeCodeBtn(f)}</div>`).addTo(poiLayer));
  // Linien der Einsatzleitung (Issue #150): durchgezogen (feste Linien gestrichelt), Beschriftung und Navigation auf halber Länge
  ps.filter(p=>!poiHide.has(p.id)&&vis(poiVk(p))).forEach(p=>{const area=p.kind!=='point';
    const l=p.kind==='area'?L.polygon(p.pts,{color:p.color,weight:2,fillOpacity:.15}):p.kind==='line'?L.polyline(p.pts,{color:p.color,weight:4,opacity:.95}):L.marker(p.pts[0],{icon:p.sym?symIcon(p):L.divIcon({className:'',html:`<div class="poi" style="background:${p.color}">⚑</div>`,iconSize:[28,28],iconAnchor:[2,30]}),zIndexOffset:800}); // Markierung mit Einsatzsymbol (Issue #146), sonst die Fahne
    l.bindTooltip(esc(p.name),{permanent:true,direction:area?'center':'right',className:'poilbl',offset:area?[0,0]:p.sym?symTip(p):[14,-16]})
     .bindPopup(()=>`<div class="mmpop"><b>${esc(p.name)}</b>${p.sym&&p.sym_name!==p.name?`<span class="t">${esc(p.sym_name)}</span>`:''}<span class="t">${esc(poiInfo(p))}</span>${etaP(p.kind==='point'?p.pts:[poiPt(p),...p.pts])}${navBtn(poiPt(p).lat,poiPt(p).lng,p.name,area?'Navigieren (Mitte)':'Navigieren')}${st.can_manage?`<button data-pdel="${p.id}">Entfernen</button>`:''}</div>`).addTo(poiLayer)})}
function renderPois(){const o=$('#pois');if(!o)return;const inc=!!(st&&st.incident),on=panel==='pois'&&(inc||poiPlaces());o.hidden=!on;$('#bPoi').setAttribute('aria-expanded',on);if(!on)return;poiHideLoad();
  const ps=st.pois||[],grp=[['point','Markierungen'],['area','Bereiche'],['line','Linien']].map(([k,t])=>({k,t,items:ps.filter(p=>p.kind===k&&!p.cc_id)})),ccg=ccPoiGroups(ps); // Einsatzkonzepte (Issue #260): je geladenem Konzept eine eigene Untergruppe
  const row=p=>`<div class="pi"><input type="checkbox" data-pv="${p.id}" ${poiHide.has(p.id)?'':'checked'} aria-label="${esc(p.name)} auf der Karte anzeigen">${p.sym?`<span class="sws" title="${esc(p.sym_name)}">${symImg(p.sym,24)}</span>`:`<span class="sw" style="background:${p.color}"></span>`}<div class="nm">${esc(p.name)}<small>${p.cc_role?esc(ccPostTxt(p))+' · ':''}${p.sym&&p.sym_name!==p.name?esc(p.sym_name)+' · ':''}${esc(poiInfo(p))}</small>${etaS(p.kind==='point'?p.pts:[poiPt(p),...p.pts])}</div><div class="pa"><button data-pg="${p.id}" title="Auf der Karte zeigen">Zeigen</button>${navBtn(poiPt(p).lat,poiPt(p).lng,p.name)}${st.can_manage?`<button data-pdel="${p.id}" aria-label="${esc(p.name)} entfernen" title="Für alle entfernen">✕</button>`:''}</div></div>`;
  // Gruppen (Rückmeldung zu #150): PLS, Lage (Markierungen, Bereiche, Linien der Einsatzleitung), Feste Standorte; alle Gruppen und Untergruppen zusammenklappbar (poiFold)
  // Kopf: Häkchen (ein-/ausblenden, wo möglich) links, Knopf mit Titel klappt zu
  const hd=(k,t,n,chk,sub)=>{const c=poiFold.has(k);return `<div class="${sub?'psh':'pfh'}">${chk||''}<button class="${sub?'sfold':'pfold'}" data-pof="${k}" aria-expanded="${!c}"><span class="ar">${c?'▸':'▾'}</span>${t} (${n})</button></div>`};
  const grpBody=(k,html)=>poiFold.has(k)?'':`<div class="pgb">${html}</div>`;
  const chk=(attr,on,dis,lbl)=>`<input type="checkbox" ${attr} ${on?'checked':''} ${dis?'disabled':''} aria-label="${esc(lbl)}">`;
  // PLS (Point last seen) zuoberst, nicht ausblendbar
  const pl=inc?plsList():[],pls=!inc?'':hd('pls','Point last seen (PLS)',pl.length,'<span class="nochk"></span>')+grpBody('pls',(pl.map(p=>`<div class="pi"><span class="nochk"></span><span class="plsw${p.on?'':' off'}"></span><div class="nm">${esc(p.label)}<small>${esc(fcs(p.lat,p.lon,'',' · '))}Drift ab ${fmtDT(p.at)}${p.on?'':' · zählt nicht fürs Suchgebiet'}</small></div><div class="pa"><button data-pls="${p.lat},${p.lon}" title="Auf der Karte zeigen">Zeigen</button>${navBtn(p.lat,p.lon,p.label)}</div></div>`).join(''))||'<div class="mut">Kein PLS gesetzt</div>');
  // Lage: Markierungen der Einsatzleitung während des Einsatzes, je Art eine Untergruppe
  const lg=inc&&feat('poi')?hd('lage','Lage',ps.length,chk('data-pgrp="all"',ps.length&&ps.every(p=>!poiHide.has(p.id)),!ps.length,'Alle Markierungen der Lage anzeigen'))
    +grpBody('lage',ccg.map(g=>hd('lage:cc'+g.id,'Einsatzkonzept «'+esc(g.name)+'»',g.items.length,chk(`data-pgrp="cc${g.id}"`,g.items.every(p=>!poiHide.has(p.id)),0,'Alle Markierungen des Konzepts anzeigen'),1)+grpBody('lage:cc'+g.id,g.items.map(row).join(''))).join('')+grp.map(g=>hd('lage:'+g.k,g.t,g.items.length,chk(`data-pgrp="${g.k}"`,g.items.length&&g.items.every(p=>!poiHide.has(p.id)),!g.items.length,'Alle '+g.t+' anzeigen'),1)+grpBody('lage:'+g.k,g.items.map(row).join('')||'<div class="mut">Keine</div>')).join('')):'';
  // Feste Standorte (Issue #96), nur lesend; je Kategorie eine Untergruppe mit Häkchen (pro Person gespeichert, wie im Fenster «Ansicht»), darunter die Standorte mit eigenem Häkchen (pro Gerät und Einsatz)
  const fs=feat('place')?st.places||[]:[],cs=placeCatsUsed(),withCat=cs.some(c=>c.id);
  const frow=f=>`<div class="pi"><input type="checkbox" data-pfv="${f.id}" ${poiHide.has('f'+f.id)?'':'checked'} aria-label="${esc(f.name)} auf der Karte anzeigen"><span class="sw" style="background:${f.color||PLACE_COL}"></span><div class="nm">${placeBadge(f,1)}${esc(f.name)}<small>${esc(placeInfo(f))}</small>${propChips(f)?`<small>${propChips(f)}</small>`:''}${etaS([f,...(f.pts||[])])}</div><div class="pa"><button data-pf="${f.id}" title="Auf der Karte zeigen">Zeigen</button>${placeNavBtn(f)}${stopBtn(f,1)}</div></div>`;
  // Aufteilung nach Einsatzgebiet (areaIn, nur mit Suchgebiet): priorisierte Kategorien (place_cats.prio) immer zuoberst und ganz (im Einsatzgebiet zuerst),
  // danach «Im Einsatzgebiet» und «Ausserhalb des Einsatzgebiets» (zuerst zugeklappt, offen = fix:out+ in poiFold), darin je Kategorie
  const isIn=f=>!!areaIn&&areaIn.has(f.id),pr=new Set(((st&&st.place_cats)||[]).filter(c=>c.prio).map(c=>c.id)),cOf=f=>pr.has(f.cat_id)?f.cat_id:(f.cat_id&&cs.some(c=>c.id===f.cat_id)?f.cat_id:0);
  // in «Im/Ausserhalb des Einsatzgebiets» (sec) gilt das Häkchen einer Kategorie nur für deren Standorte in diesem Abschnitt (placeSecSet), sonst für die ganze Kategorie (pro Person)
  const secChk=(list,lbl)=>chk(`data-pfids="${list.map(f=>f.id).join(',')}"`,list.length&&list.every(placeOn),!list.length,lbl);
  const cats=(pre,list,sec)=>withCat?cs.filter(c=>list.some(f=>cOf(f)===c.id)).map(c=>{const it=list.filter(f=>cOf(f)===c.id);return hd(pre+c.id,(pr.has(c.id)?'★ ':'')+esc(c.name),it.length,sec?secChk(it,'Kategorie '+c.name+' in diesem Abschnitt anzeigen'):chk(`data-pfcat="${c.id}"`,pcOn(c.id),0,'Kategorie '+c.name+' anzeigen'),1)+grpBody(pre+c.id,it.map(frow).join(''))}).join(''):list.map(frow).join('');
  const ord=l=>l.filter(isIn).concat(l.filter(f=>!isIn(f))),top=ord(fs.filter(f=>pr.has(f.cat_id))),rest=fs.filter(f=>!pr.has(f.cat_id));
  const sub=(k,t,list,inv)=>{const c=inv?!poiFold.has(k+'+'):poiFold.has(k);return `<div class="psh">${secChk(list,t+': alle Standorte anzeigen')}<button class="sfold" data-pof="${inv?k+'+':k}" aria-expanded="${!c}"><span class="ar">${c?'▸':'▾'}</span>${t} (${list.length})</button></div>`+(c?'':`<div class="pgb">${list.length?cats(k+':',list,1):'<div class="mut">Keine</div>'}</div>`)};
  const body=!areaIn?cats('fix:',top.concat(rest)):cats('fix:',top)+sub('fix:in','Im Einsatzgebiet',rest.filter(isIn))+sub('fix:out','Ausserhalb des Einsatzgebiets',rest.filter(f=>!isIn(f)),1);
  const fl=!fs.length?'':hd('fix','Feste Standorte',fs.length,chk('data-pfgrp="1"',fs.every(f=>!poiHide.has('f'+f.id)),0,'Alle festen Standorte anzeigen'))+grpBody('fix',body);
  const KN={point:'Markierung',area:'Bereich',line:'Linie'},jl=inc?jParts().map(o=>{const k='j:'+o.k,ps=o.pois||[],pl=o.pls||[],pf=(o.places||[]).filter(f=>f.lat!=null);
    return hd(k,jName(o),o.down?'?':ps.length+pl.length+pf.length,'<span class="nochk"></span>')+grpBody(k,o.down?jDown:pl.map(p=>jRow('PLS'+(p.label?' «'+p.label+'»':''),fcs(p.lat,p.lon,'',''),[[p.lat,p.lon]],'Zeigen')).join('')
      +ps.map(p=>jRow(p.name||p.sym_name||KN[p.kind],(KN[p.kind]||'')+(p.sym_name&&p.sym_name!==p.name?' · '+p.sym_name:''),p.kind==='point'?p.pts.slice(0,1):p.pts,'Zeigen')).join('')
      +(pf.length?`<div class="pg">Feste Standorte (${pf.length})</div>`+pf.map(f=>jRow(f.name,[placeShape(f)||'Punkt',f.descr].filter(Boolean).join(' · '),f.pts&&f.pts.length>1?f.pts:[[f.lat,f.lon]],'Zeigen')).join(''):'')||'<div class="mut">Keine</div>')}).join(''):'';
  $('#poiList').innerHTML=pls+lg+jl+fl;
  const f=$('#poiForm'),ok=inc&&!!st.can_manage&&feat('poi');f.hidden=!ok;if(ok&&!$('#bPoiP')){f.innerHTML='<div class="row" style="margin:0"><button class="pri" id="bPoiP">+ Markierung</button><button class="pri" id="bPoiA">+ Bereich</button><button class="pri" id="bPoiL">+ Linie</button></div>';$('#bPoiP').onclick=()=>newPoi('point');$('#bPoiA').onclick=()=>newPoi('area');$('#bPoiL').onclick=()=>newPoi('line')}}
const PLACE_COL='#1d7fd1';
// zugeklappte Gruppen im Fenster «Markierungen» (pls, lage, fix, lage:<Art>, fix:<Kategorie>, fix:in, fix:in:<Kategorie>, fix:out:<Kategorie>; fix:out+ = «Ausserhalb» geöffnet), pro Gerät gemerkt (localStorage sw_poifold)
const poiFold=(()=>{try{return new Set(JSON.parse(localStorage.getItem('sw_poifold')||'[]'))}catch(e){return new Set()}})();
function setPoiFold(k){poiFold.has(k)?poiFold.delete(k):poiFold.add(k);try{localStorage.setItem('sw_poifold',JSON.stringify([...poiFold]))}catch(e){}renderPois()}
function poiPlaces(){return feat('place')&&!!(st&&(st.places||[]).length)} // Fenster «Markierungen» auch ohne Funktion «Markierungen & Bereiche» bzw. ohne Einsatz («Feste Standorte»), wenn es feste Standorte gibt
// Kategorien fester Standorte: Standard der Verwaltung (place_cats.def_on, ohne Kategorie = an), pro Person übersteuert in me.place_view (gespeichert über me/settings)
function pcOn(cid){const k=String(cid||0),v=me&&me.place_view;if(v&&Object.prototype.hasOwnProperty.call(v,k))return!!v[k];const c=((st&&st.place_cats)||[]).find(x=>x.id===cid);return c?!!c.def_on:true}
const pcLbl=()=>!(me&&me.place_view&&me.place_view.lbl===0); // Namen fester Standorte auf der Karte, pro Person (place_view.lbl, Standard an)
const placeShown=f=>vis('place')&&pcOn(f.cat_id)&&!poiHide.has('f'+f.id);
const placeOn=f=>pcOn(f.cat_id)&&!poiHide.has('f'+f.id); // eingeblendet nach Kategorie und Eintrag (ohne Kategorie «place» des Fensters «Ansicht»)
// Häkchen für einen Teil der Standorte (Abschnitte «Im/Ausserhalb des Einsatzgebiets» und deren Kategorien): wirkt nur über poiHide auf genau diese Standorte.
// Ist eine Kategorie aus, wird sie eingeschaltet und ihre übrigen Standorte werden einzeln ausgeblendet, damit sie nicht mit erscheinen.
function placeSecSet(ids,on){const fs=(st&&st.places)||[],set=new Set(ids),hide=[];
  if(on){const off=new Set(fs.filter(f=>set.has(f.id)&&!pcOn(f.cat_id)).map(f=>f.cat_id||0));
    fs.forEach(f=>{if(!set.has(f.id)&&off.has(f.cat_id||0))hide.push('f'+f.id)});
    if(hide.length)setPoiHidden(hide,true);setPoiHidden(ids.map(id=>'f'+id),false);if(off.size)setPlaceCat([...off],true);if(!vis('place'))setVis(['place'],true)}
  else setPoiHidden(ids.map(id=>'f'+id),true)}
// vorkommende Kategorien {id, name, n} nach Name, «Ohne Kategorie» (id 0) zuletzt
function placeCatsUsed(){const fs=(st&&feat('place')&&st.places)||[],cs=((st&&st.place_cats)||[]).map(c=>({id:c.id,name:c.name,n:fs.filter(f=>f.cat_id===c.id).length})).filter(c=>c.n),o=fs.filter(f=>!cs.some(c=>c.id===f.cat_id)).length;return o?cs.concat({id:0,name:'Ohne Kategorie',n:o}):cs}
let pcSave=null;
// ids null = «Standard der Verwaltung» (lässt die Namen-Wahl lbl stehen)
function setPlaceCat(ids,on){if(!me)return;const old=me.place_view;const v=ids===null?(old&&'lbl' in old?{lbl:old.lbl}:{}):Object.assign({},me.place_view||{});(ids||[]).forEach(id=>v[String(id)]=on?1:0);me.place_view=v;
  clearTimeout(pcSave);pcSave=setTimeout(()=>api('me/settings',{place_view:me.place_view}).then(()=>lsSet('sw_boot',Object.assign(lsGet('sw_boot')||{},{me}))).catch(e=>{me.place_view=old;fail(e);drawPois();renderPois();viewPlaceCats()}),400);
  drawPois();renderPois();viewPlaceCats()}
function showPlace(id){const f=(st.places||[]).find(x=>x.id===id);if(!f)return;stopFollow();if(poiHide.has('f'+id))setPoiHidden(['f'+id],false);if(!pcOn(f.cat_id))setPlaceCat([f.cat_id||0],true);if(!vis('place'))setVis(['place'],true);if(f.pts)map.fitBounds(L.latLngBounds(f.pts),FITPAD);else map.panTo([f.lat,f.lon]);if(narrow())togglePanel('pois',false)}
// Issue #182: Eigenschaften (st.place_props, effect none|warn|stop), Flusssperren (st.stops = wirksame), Navigationspunkte (f.nav, mehrere mit Kommentar)
const placePropsOf=f=>(f.props||[]).map(id=>((st&&st.place_props)||[]).find(p=>p.id===id)).filter(Boolean);
const placeEff=(f,e)=>placePropsOf(f).some(p=>p.effect===e);
const stopOn=f=>!!(st&&st.incident&&(st.stops||[]).some(s=>s.id===f.id));
const stopCands=()=>((st&&st.incident&&feat('place')&&st.places)||[]).filter(f=>placeEff(f,'stop'));
const propChips=f=>placePropsOf(f).map(p=>`<span class="pchip" style="border-color:${esc(p.color||'#6c757d')}">${esc(p.icon||'')} ${esc(p.name)}</span>`).join('');
// Zeichen am Marker: ⛔ wirksame Flusssperre, ⚠ Warnung bzw. nicht berücksichtigte Sperre; inl = vor dem Namen in Listen und Popups
// Zeichen am Marker: ⛔ Flusssperre, ⚠ Warnung, 🌊 Schwallbetrieb (Issue #246)
const placeBadge=(f,inl)=>{const b=stopOn(f)?'⛔':placeEff(f,'warn')||placeEff(f,'stop')?'⚠':placeEff(f,'surge')?'🌊':'';return!b?'':inl?b+' ':`<i class="plb" title="${stopOn(f)?'Flusssperre: begrenzt das Suchgebiet':b==='🌊'?'Schwallbetrieb: Pegel und Abfluss können plötzlich steigen':'Achtung'}">${b}</i>`};
// Einsatzleitung: Sperre dieses Standorts für den Einsatz aus- bzw. wieder einschalten (nur wenn die Sperren insgesamt gelten)
const stopBtn=(f,sm)=>st&&st.incident&&st.can_manage&&feat('area')&&st.incident.stop_on&&placeEff(f,'stop')?`<button data-pstop="${f.id}" data-off="${stopOn(f)?1:0}" title="${stopOn(f)?'Suchgebiet endet hier nicht mehr (nur in diesem Einsatz)':'Suchgebiet endet wieder hier'}">${sm?(stopOn(f)?'⛔ aus':'⛔ an'):stopOn(f)?'⛔ Sperre aufheben (Einsatz)':'⛔ Sperre wieder berücksichtigen'}</button>`:'';
document.addEventListener('click',e=>{const b=e.target.closest('[data-pstop]');if(!b)return;api('incident/stops',{id:+b.dataset.pstop,off:+b.dataset.off}).then(()=>{map.closePopup();poll()}).catch(fail)});
// 🧭 bei festen Standorten: ohne Navigationspunkt zum Standort, mit einem direkt dorthin, mit mehreren Auswahl (nach Luftlinie vom eigenen Standort)
const placeNavBtn=(f,label)=>{const n=f.nav||[];if(!feat('nav'))return'';if(!n.length)return navBtn(f.lat,f.lon,f.name,label);if(n.length===1)return navBtn(n[0].lat,n[0].lon,f.name+(n[0].note?' – '+n[0].note:''),label);
  return `<button class="nav" data-pnav="${f.id}" title="Navigationspunkt wählen"${label?'':` aria-label="Zu ${esc(f.name)} navigieren"`}>🧭${label?' '+esc(label):''}</button>`};
function placeNavPick(id){const f=(st.places||[]).find(x=>x.id===id);if(!f)return;map.closePopup();const me0=selfAt(),l=f.nav.map((n,i)=>({...n,i,d:me0?geoDist(me0,n):null,s:geoDist(f,n)}));if(me0)l.sort((a,b)=>a.d-b.d);
  const d=dlg('Navigieren: '+f.name,`<div class="mut">Navigationspunkt wählen${me0?' (nach Luftlinie vom eigenen Standort)':''}:</div>${l.map(n=>`<button data-pnv="${n.i}" style="display:block;width:100%;text-align:left;margin:.3rem 0">🧭 ${esc(n.note||'Navigationspunkt '+(n.i+1))}<small class="mut" style="display:block">${n.d!=null?kmT(n.d)+' von hier · ':''}${kmT(n.s)} vom Standort${esc(fcs(n.lat,n.lon,' · '))}</small></button>`).join('')}`,async()=>{},'Schliessen','Abbrechen');
  d.querySelector('[data-ok]').hidden=true;d.querySelectorAll('[data-pnv]').forEach(b=>b.onclick=()=>{const n=f.nav[+b.dataset.pnv];navGo(n.lat,n.lon,f.name+(n.note?' – '+n.note:''));d.remove()})}
document.addEventListener('click',e=>{const b=e.target.closest('[data-pnav]');if(b)placeNavPick(+b.dataset.pnav)});
// Codes am Standort (Issue #331): nur die Bezeichnungen (Recht codes oder codes_admin), der Code kommt erst beim Antippen und wird protokolliert
function placeCodeBtn(f){const cs=(st&&st.place_codes||[]).filter(c=>c.place_id===f.id);if(!cs.length)return'';
  return`<div class="pldocs"><div class="pldh">🔑 Codes (Abruf wird protokolliert)</div>${cs.map(c=>`<button class="pldoc" data-pcode="${c.id}"><span class="pldn"><b translate="no">${esc(c.label)}</b>${c.note?`<small translate="no">${esc(c.note)}</small>`:''}</span></button>`).join('')}</div>`}
document.addEventListener('click',e=>{const a=e.target.closest('[data-pcode]');if(!a)return;e.preventDefault();if(a.closest('.leaflet-popup'))map.closePopup();codeShow(+a.dataset.pcode,st&&st.incident&&st.incident.id)});
const placeInfo=f=>[f.descr,f.pts?placeShape(f)+fcs(f.lat,f.lon,', Mitte ',''):fcs(f.lat,f.lon,'','')].filter(Boolean).join(' · ');
function showPoi(id){const p=(st.pois||[]).find(x=>x.id===id);if(!p)return;stopFollow();if(poiHide.has(id))setPoiHidden([id],false);const vk=poiVk(p);if(!vis(vk))setVis([vk],true);
  if(p.kind!=='point')map.fitBounds(L.latLngBounds(p.pts),FITPAD);else map.panTo(p.pts[0]);if(narrow())togglePanel('pois',false)}
document.addEventListener('click',async e=>{const b=e.target.closest('[data-pdel]');if(!b)return;const p=((st&&st.pois)||[]).find(x=>x.id==b.dataset.pdel);
  if(!p||!await ask(`${({area:'Bereich',line:'Linie'})[p.kind]||'Markierung'} «${p.name}» für alle entfernen?`))return;api('incident/poi/remove',{id:p.id}).then(()=>{map.closePopup();poll()}).catch(fail)});
// Neu (nur Einsatzleitung): Bezeichnung und Farbe (bei Markierungen optional ein Symbol), danach Punkt antippen bzw. Eckpunkte/Punkte der Linie zeichnen
// Markierungen mit Einsatzsymbol (Issue #146): Auswahl aus me.symbols (in der Verwaltung eingeschaltete), gruppiert nach Set und Kategorie, mit Suche;
// «Ohne Symbol» (Fahne mit Farbe) nur, solange die Verwaltung es erlaubt (me.sym_free). Ohne eigene Bezeichnung gilt der Name des Symbols.
const symRecent=()=>{try{return JSON.parse(localStorage.getItem('sw_symrecent')||'[]')}catch(e){return[]}};
function symGrid(sel,q){const ss=me.symbols||[],qq=(q||'').trim().toLowerCase(),hit=s=>!qq||(s.name+' '+s.cat).toLowerCase().includes(qq),b=s=>`<button type="button" data-sym="${s.k}" aria-pressed="${sel===s.k}" title="${esc(s.name)}">${symImg(s.k)}${esc(s.name)}</button>`;
  const rc=qq?[]:symRecent().map(k=>ss.find(s=>s.k===k)).filter(Boolean),sets=[...new Set(ss.map(s=>s.set))],multi=sets.length>1;let h='';
  if(me.sym_free&&!qq)h+=`<button type="button" data-sym="" aria-pressed="${!sel}" title="Fahne in einer Farbe"><span class="ns">⚑</span>Ohne Symbol</button>`;
  if(rc.length)h+='<h5>Zuletzt verwendet</h5>'+rc.map(b).join('');
  sets.forEach(st=>{const l=ss.filter(s=>s.set===st&&hit(s));[...new Set(l.map(s=>s.cat))].forEach(c=>{h+=`<h5>${esc((multi?(me.sym_sets||{})[st]+' · ':'')+c)}</h5>`+l.filter(s=>s.cat===c).map(b).join('')})});
  return h||'<div class="mut">Kein Symbol gefunden</div>'}
function newPoi(kind){const area=kind==='area',line=kind==='line',syms=kind==='point'&&(me.symbols||[]).length;let sym=null;
  dlg(area?'Bereich markieren':line?'Linie zeichnen':'Markierung setzen',(syms?`<input id="symQ" placeholder="Symbol suchen …" aria-label="Symbol suchen"><div class="symgrid" id="symG" role="group" aria-label="Symbol">${symGrid(null)}</div>`:'')
    +`<label class="mut">Bezeichnung<input id="poiN" maxlength="80" placeholder="${area?'z. B. Suchsektor Nord':line?'z. B. Absperrung Uferweg':'z. B. Treffpunkt Boote'}"></label><label class="mut" id="poiCl">Farbe<select id="poiC">${POI_COLORS.map(([c,n])=>`<option value="${c}">${n}</option>`).join('')}</select></label><div class="mut">${area?'Danach die Eckpunkte des Bereichs auf der Karte antippen.':line?'Danach die Punkte der Linie der Reihe nach auf der Karte antippen.':(syms?'Ohne eigene Bezeichnung gilt der Name des Symbols. ':'')+'Danach den Punkt auf der Karte antippen.'}</div>`,
    async d=>{const name=$('#poiN',d).value.trim()||(sym?(me.symbols.find(s=>s.k===sym)||{}).name:''),color=$('#poiC',d).value;
      if(syms&&!sym&&!me.sym_free)throw new Error('Bitte ein Symbol wählen.');if(!name)throw new Error('Bitte eine Bezeichnung eingeben.');
      if(area||line)return startDraw(name,color,kind);
      if(sym)try{localStorage.setItem('sw_symrecent',JSON.stringify([sym,...symRecent().filter(k=>k!==sym)].slice(0,8)))}catch(e){}
      pickPoint(`Tippe auf die Karte, um «${name}» zu setzen.`).then(q=>api('incident/poi',{kind,name,color,sym,pts:[[q.lat,q.lng]]})).then(()=>{togglePanel('pois',true);poll()}).catch(fail)},'Weiter');
  if(!syms)return;const d=[...document.querySelectorAll('.dlg')].pop(),g=$('#symG',d),cl=$('#poiCl',d),sync=()=>{cl.hidden=!!sym;$('#poiN',d).placeholder=sym?(me.symbols.find(s=>s.k===sym)||{}).name:'z. B. Treffpunkt Boote'};
  sync();$('#symQ',d).focus();
  g.onclick=e=>{const b=e.target.closest('[data-sym]');if(!b)return;sym=b.dataset.sym||null;g.querySelectorAll('[data-sym]').forEach(x=>x.setAttribute('aria-pressed',(x.dataset.sym||null)===sym));sync()};
  $('#symQ',d).oninput=e=>{g.innerHTML=symGrid(sym,e.target.value)}}
function startDraw(name,color,kind='area'){const line=kind==='line',min=line?2:3;if(panel)togglePanel(panel,false);toggleSheet(false);stopFollow();const pts=[],tmp=L.layerGroup().addTo(map),bar=$('#drawBar');
  const add=e=>{pts.push(e.latlng);upd()},end=()=>{map.off('click',add);map.removeLayer(tmp);bar.hidden=true;map.doubleClickZoom.enable();pickMode(false)};
  const upd=()=>{tmp.clearLayers();
    if(pts.length>2&&!line)L.polygon(pts,{color,weight:2,dashArray:'5',fillOpacity:.15,interactive:false}).addTo(tmp);else if(pts.length)L.polyline(pts,{color,weight:2,dashArray:'5',interactive:false}).addTo(tmp);
    pts.forEach(p=>L.circleMarker(p,{radius:5,color:'#fff',weight:2,fillColor:color,fillOpacity:1,interactive:false}).addTo(tmp));
    bar.innerHTML=`<span>${line?'Linie':'Bereich'} «${esc(name)}»: ${line?'Punkte':'Eckpunkte'} antippen (${pts.length})</span><button id="dU" ${pts.length?'':'disabled'}>Rückgängig</button><button class="pri" id="dOk" ${pts.length>=min?'':'disabled'}>Fertig</button><button id="dX">Abbrechen</button>`;
    $('#dU').onclick=()=>{pts.pop();upd()};$('#dX').onclick=end;
    $('#dOk').onclick=()=>{const body={kind,name,color,pts:pts.map(p=>[p.lat,p.lng])};end();api('incident/poi',body).then(()=>{togglePanel('pois',true);poll()}).catch(fail)}};
  map.doubleClickZoom.disable();map.on('click',add);pickMode(true);bar.hidden=false;upd()}
