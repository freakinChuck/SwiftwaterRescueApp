// Verwaltung: Geodaten übernehmen (Issue #182). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Geodaten übernehmen (Issue #182, Karte & Daten, Recht geo) ---------- */
// Objekte am Gewässer aus OpenStreetMap (Quellen wie das Gewässernetz: PostGIS, PostGIS-API, Overpass) im Kartenausschnitt suchen und als feste Standorte übernehmen,
// einzeln (Dialog wie «Standort anlegen», vorausgefüllt) oder mehrere mit den Vorgaben je Objektart (Einstellung geo). #geodaten?plan=<id> übernimmt in eine vorbereitete Übung.
// Abgefragt wird in Kacheln (geo/tile, Grösse tile in Grad), gleiche Kacheln wie die Geodaten-Ebene der Einsatz-App (gemeinsamer Zwischenspeicher).
let geoD=null;const geoIt=new Map();let geoSel=new Set(),geoBB=null;
const geoKN=k=>((geoD&&geoD.kinds.find(x=>x.k===k))||{name:k}).name;
// Beschreibung aus den Merkmalen (Betreiber, Höhe, Nummer, Gewässer …), nur als Vorschlag
// konvexe Hülle (Andrew), Punkte [lat, lon]; Ergebnis ohne doppelte Punkte
function hull(ps){const p=[...new Map(ps.map(q=>[q[0].toFixed(7)+','+q[1].toFixed(7),[+q[0].toFixed(7),+q[1].toFixed(7)]])).values()].sort((a,b)=>a[1]-b[1]||a[0]-b[0]);if(p.length<3)return p;
  const x=(o,a,b)=>(a[1]-o[1])*(b[0]-o[0])-(a[0]-o[0])*(b[1]-o[1]),lo=[],up=[];
  for(const q of p){while(lo.length>1&&x(lo[lo.length-2],lo[lo.length-1],q)<=0)lo.pop();lo.push(q)}
  for(const q of p.slice().reverse()){while(up.length>1&&x(up[up.length-2],up[up.length-1],q)<=0)up.pop();up.push(q)}
  const h=lo.slice(0,-1).concat(up.slice(0,-1));return h.length>200?h.filter((_,i)=>i%Math.ceil(h.length/200)===0):h}
function geoDescr(it){const t=it.tags||{},a=[];if(it.water)a.push('Gewässer: '+it.water);if(t.operator)a.push('Betreiber: '+t.operator);if(t.ref)a.push('Nummer: '+t.ref);if(t.height)a.push('Höhe: '+t.height+(/\d$/.test(t.height)?' m':''));
  if(t.width)a.push('Breite: '+t.width+(/\d$/.test(t.width)?' m':''));if(t.access)a.push('Zugang: '+t.access);if(t.description)a.push(t.description);if(t.note)a.push(t.note);return a.join(' · ').slice(0,500)}
const geoNm=it=>it.name||(geoKN(it.kind)+(it.water?' '+it.water:''));
async function loadGeo(){const el=$('#sGeo'),pq=new URLSearchParams(location.hash.split('?')[1]||''),planId=+pq.get('plan')||null;let fs=[],plan=null;
  try{geoD=await api('geo/cfg');plCats=geoD.cats;plProps=geoD.props;
    if(planId){const ps=await api('ex/plans');plan=ps.find(p=>p.id===planId);if(!plan)throw new Error('Übung nicht gefunden');if(plan.incident_id!=null)throw new Error('Die Übung wurde bereits gestartet; Standorte lassen sich nicht mehr ergänzen.');fs=plan.own_places}
    else fs=geoD.can_map?await api('places'):[]}
  catch(e){return secErr(el,'Geodaten übernehmen',e)}
  const c=geoD.cfg,K=geoD.kinds,dt=t=>t?esc(new Date(t*1000).toLocaleString(LOC)):'–';let kf;try{kf=new Set(JSON.parse(localStorage.getItem('sw_geof')||'null')||K.map(k=>k.k))}catch(e){kf=new Set(K.map(k=>k.k))}
  const have=ref=>geoD.linked.filter(l=>srcRefs(l.src_ref).includes(ref)&&(planId?l.plan_id===planId:l.plan_id==null));
  el.innerHTML=`<h2>Geodaten übernehmen</h2><div class="mut">Objekte am Gewässer aus OpenStreetMap (Wehre, Kraftwerke, Brücken über Gewässer, Slipanlagen, Rettungspunkte …) im Kartenausschnitt suchen und als feste Standorte übernehmen. Übernommene Standorte bleiben mit der Quelle verknüpft: Ein Abgleich prüft sie täglich, Abweichungen erscheinen unter «Feste Standorte» und werden nie automatisch übernommen. Quellen in der Reihenfolge unter «Geodaten-Quellen»: ${geoD.sources.length?esc(geoD.sources.map(x=>x.name).join(', ')):'<b>keine eingerichtet</b> (Verwaltung → Geodaten-Quellen)'}. Daten © OpenStreetMap-Mitwirkende (ODbL).</div>
    ${plan?`<div class="inc" style="display:block;padding:.6rem .8rem;margin:.6rem 0">Übernahme in die vorbereitete Übung <b>${esc(plan.title)}</b> (eigene Standorte der Übung). <a href="#planungen">Zurück zu den Planungen</a>${geoD.can_map?' · <a href="#geodaten">Permanente Standorte</a>':''}</div>`:geoD.can_map?'':'<div class="mut">⚠ Ohne das Recht «Karte & Daten einstellen» sind die bestehenden Standorte hier nicht sichtbar.</div>'}
    <details><summary><b>Vorgaben je Objektart</b> <span class="mut">(Kategorie, Eigenschaften, Kürzel und Farbe beim Übernehmen; Angebot in der Geodaten-Ebene der Einsatz-App)</span></summary>
      <div class="geokc">${K.map(k=>`<div class="gkc" data-gk="${k.k}"><div class="gkh"><b>${esc(k.icon)} ${esc(k.name)}</b><label class="chk" title="In der Geodaten-Ebene der Einsatz-App anbieten"><input type="checkbox" data-gl ${c[k.k].live?'checked':''}> in der Einsatz-App</label></div>
        <div class="gkf"><label class="mut">Kategorie<select data-gc>${'<option value="">Ohne Kategorie</option>'+plCats.map(x=>`<option value="${x.id}" ${x.id===c[k.k].cat_id?'selected':''}>${esc(x.name)}</option>`).join('')}</select></label>
          <label class="mut">Kürzel<input data-ga maxlength="4" value="${esc(c[k.k].abbr)}"></label><label class="mut">Farbe<input type="color" data-gf value="${esc(c[k.k].color)}"></label></div>
        <label class="mut gksh">Übernehmen als<select data-gsh><option value="src" ${c[k.k].shape!=='point'?'selected':''}>wie in OpenStreetMap (Punkt, Linie oder Fläche)</option><option value="point" ${c[k.k].shape==='point'?'selected':''}>Punkt (Mitte des Objekts)</option></select></label>
        <div class="mut">Eigenschaften</div><div class="gkp">${plProps.map(p=>`<label class="pchip" style="border-color:${esc(p.color||'#6c757d')}"><input type="checkbox" data-gp="${p.id}" ${c[k.k].props.includes(p.id)?'checked':''}> ${esc(p.icon||'')} ${esc(p.name)}</label>`).join('')||'<span class="mut">keine</span>'}</div></div>`).join('')}</div>
      <div class="mut">«In der Einsatz-App»: welche Arten die zuschaltbare Geodaten-Ebene zeigt (Funktion «Geodaten-Ebene» je Einsatztyp unter «Funktionen»). Die Ebene ist auf jedem Gerät zuerst ausgeblendet.</div>
      <div class="row"><button id="gCs" class="pri">Vorgaben speichern</button></div></details>
    <h3>Suchen</h3><div class="geokf" id="gK">${K.map(k=>`<label class="chk"><input type="checkbox" data-gkf="${k.k}" ${kf.has(k.k)?'checked':''}> ${esc(k.icon)} ${esc(k.name)}</label>`).join('')}</div>
    <div id="gMap" class="pickmap geomap"></div>
    <div class="row"><button id="gS" class="pri">In diesem Ausschnitt suchen</button><span class="mut" id="gSt">Karte auf das Gebiet ausrichten (höchstens ca. 40 × 30 km) und suchen.</span></div>
    <div id="gL"></div>
    ${plan?'':`<h3>Abgleich mit der Quelle</h3><div class="mut">${geoD.linked.length===1?'1 übernommener Standort':geoD.linked.length+' übernommene Standorte'}${geoD.linked.filter(l=>l.src_state).length?`, davon <b>${geoD.linked.filter(l=>l.src_state).length} mit Abweichung</b> (unter «Feste Standorte» bearbeiten)`:''}. Der automatische Abgleich prüft jeden Standort einmal täglich (zuletzt ${dt(geoD.check_at)}).</div>
      <div class="row"><button id="gC" ${geoD.linked.length?'':'disabled'}>Jetzt abgleichen</button>${geoD.can_map?'<a class="btn" href="#standorte">Zu den festen Standorten</a>':''}</div><div class="mut" id="gCr"></div>`}`;
  // Vorgaben speichern
  $('#gCs').onclick=()=>{const o={};el.querySelectorAll('[data-gk]').forEach(r=>{o[r.dataset.gk]={cat_id:+$('[data-gc]',r).value||null,props:[...r.querySelectorAll('[data-gp]:checked')].map(i=>+i.dataset.gp),abbr:$('[data-ga]',r).value.trim(),color:$('[data-gf]',r).value,live:$('[data-gl]',r).checked?1:0,shape:$('[data-gsh]',r).value}});
    api('geo/cfg/save',{cfg:o}).then(()=>{toast('Vorgaben gespeichert','ok');loadGeo()}).catch(fail)};
  // Karte: bestehende Standorte grau, Treffer als Kürzel in der Farbe der Objektart (übernommene blass)
  const m=L.map($('#gMap'));addBases(m);const bg=L.layerGroup().addTo(m),hl=L.layerGroup().addTo(m);
  fs.filter(f=>f.lat!=null).forEach(f=>(f.pts?placeGeo(f,{color:'#8a9aa5',weight:2,fillOpacity:.15}):L.circleMarker([f.lat,f.lon],{radius:6,color:'#fff',weight:2,fillColor:'#8a9aa5',fillOpacity:.9})).bindTooltip(esc(f.name)).addTo(bg));
  let v=null;try{v=JSON.parse(localStorage.getItem('sw_geoview')||'null')}catch(e){}
  if(v)m.setView([v.lat,v.lon],v.z);else if(fs.some(f=>f.lat!=null))m.fitBounds(L.latLngBounds(fs.filter(f=>f.lat!=null).map(f=>[f.lat,f.lon])),{padding:[30,30],maxZoom:14});else m.setView([46.8,8.2],8);
  m.on('moveend',()=>{const ce=m.getCenter();try{localStorage.setItem('sw_geoview',JSON.stringify({lat:ce.lat,lon:ce.lng,z:m.getZoom()}))}catch(e){}});setTimeout(()=>m.invalidateSize(),0);
  const shown=()=>[...geoIt.values()].filter(it=>kf.has(it.kind)&&(!geoBB||geoBB.contains([it.lat,it.lon])||(it.pts||[]).some(q=>geoBB.contains(q)))).sort((a,b)=>a.kind.localeCompare(b.kind)||geoNm(a).localeCompare(geoNm(b),'de'));
  const asPt=it=>!it.pts||c[it.kind].shape==='point'; // Vorgabe «Übernehmen als»: Punkt = Mitte bzw. Punkt auf halber Länge (lat/lon des Objekts)
  const one=it=>placeDlg({name:geoNm(it),descr:geoDescr(it),cat_id:c[it.kind].cat_id,props:c[it.kind].props,abbr:asPt(it)?c[it.kind].abbr:'',color:c[it.kind].color,lat:it.lat,lon:it.lon,pts:asPt(it)?null:it.pts,line:asPt(it)?0:it.line,src:it,src_ref:it.ref},planId,fs,()=>{toast('Übernommen','ok');loadGeo()});
  // Zusammenfassen (z. B. Wehr, Kraftwerk und Rechen einer Anlage): ein Standort mit allen Objekten als Quelle; Vorgaben der ersten Art, Eigenschaften aller Arten;
  // Lage: Fläche um alle Objekte (konvexe Hülle), bei «Punkt» in den Vorgaben der ersten Art oder zu wenig Fläche die Mitte; im Dialog änderbar
  const merge=its=>{const k0=its[0].kind,c0=c[k0],all=its.flatMap(it=>it.pts||[[it.lat,it.lon]]),h=hull(all),pt=c0.shape==='point'||h.length<3,
      mid=[all.reduce((a,q)=>a+q[0],0)/all.length,all.reduce((a,q)=>a+q[1],0)/all.length],nm=(its.find(it=>it.name)||its[0]);
    placeDlg({name:geoNm(nm),descr:its.map(it=>geoKN(it.kind)+(it.name?' «'+it.name+'»':'')).join(', ').slice(0,500),cat_id:c0.cat_id,props:[...new Set(its.flatMap(it=>c[it.kind].props))],abbr:pt?c0.abbr:'',color:c0.color,
      lat:pt?mid[0]:null,lon:pt?mid[1]:null,pts:pt?null:h,line:0,srcs:its},planId,fs,()=>{toast('Zusammengefasst übernommen','ok');geoSel.clear();loadGeo()})};
  // schon übernommen: den festen Standort direkt bearbeiten (nur wenn er in der Liste fs steht, also mit dem Recht dazu bzw. in der eigenen Übung)
  const edF=ref=>{const h=have(ref)[0];return h&&fs.find(f=>f.id===h.id)},edit=ref=>{const f=edF(ref);if(f)placeDlg(f,planId,fs,()=>{toast('Gespeichert','ok');loadGeo()})};
  const draw=()=>{hl.clearLayers();const L0=shown().slice(0,800);
    L0.forEach(it=>{const h=have(it.ref).length,col=c[it.kind].color,ab=c[it.kind].abbr||geoD.kinds.find(k=>k.k===it.kind).abbr;
      if(it.pts)placeGeo(it,{color:col,weight:2,fillOpacity:.15,dashArray:'5 5',opacity:h?.45:1}).addTo(hl);
      L.marker([it.lat,it.lon],{icon:L.divIcon({className:'',html:`<div class="geok${h?' have':''}${geoSel.has(it.ref)?' sel':''}" style="background:${esc(col)}">${esc(ab)}</div>`,iconSize:[26,20],iconAnchor:[13,10]})})
        .bindTooltip(esc(geoNm(it))+' · '+esc(geoKN(it.kind))+(h?' (übernommen)':'')).on('click',()=>{if(h)return edF(it.ref)?edit(it.ref):toast('Schon übernommen als «'+have(it.ref)[0].name+'»','info');geoSel.has(it.ref)?geoSel.delete(it.ref):geoSel.add(it.ref);draw()}).addTo(hl)});
    const sel=[...geoSel].filter(r=>geoIt.has(r)&&!have(r).length);
    $('#gL').innerHTML=!geoIt.size?'':L0.length?`<div class="row"><button id="gAll">Alle nicht übernommenen wählen</button><button id="gNone" ${sel.length?'':'disabled'}>Auswahl aufheben</button><button id="gMrg" ${sel.length>1&&sel.length<=20?'':'disabled'} title="Ausgewählte Objekte (2–20) als einen festen Standort übernehmen, z. B. Wehr, Kraftwerk und Rechen einer Anlage">${sel.length>1?sel.length+' ausgewählte ':''}zusammenfassen …</button><button id="gImp" class="pri" ${sel.length?'':'disabled'}>${sel.length} ausgewählte mit den Vorgaben übernehmen</button></div>
      <div class="tw"><table><thead><tr><th></th><th>Objekt</th><th>Art</th><th>Stand</th><th></th></tr></thead><tbody>${L0.map(it=>{const h=have(it.ref);return`<tr${h.length?' class="mut"':''}><td><input type="checkbox" data-gs="${esc(it.ref)}" ${geoSel.has(it.ref)&&!h.length?'checked':''} ${h.length?'disabled':''} aria-label="Auswählen"></td>
        <td>${esc(geoNm(it))}${it.name?'':' <span class="mut">(ohne Namen)</span>'}<div class="mut">${esc(geoDescr(it))}${geoDescr(it)?' · ':''}<a href="${osmUrl(it.ref)}" target="_blank" rel="noopener">${esc(it.ref)}</a></div></td><td>${esc(geoKN(it.kind))}${it.pts?`<div class="mut">${it.line?'Linie':'Fläche'}</div>`:''}</td>
        <td>${h.length?'übernommen als «'+esc(h[0].name)+'»'+(h[0].active?'':' (deaktiviert)'):'–'}</td><td class="act"><button data-gz="${esc(it.ref)}">Zeigen</button>${h.length?(edF(it.ref)?`<button data-ge="${esc(it.ref)}">Bearbeiten …</button>`:''):`<button data-go="${esc(it.ref)}">Übernehmen …</button>`}</td></tr>`}).join('')}</tbody></table></div>${shown().length>800?'<div class="mut">Nur die ersten 800 Treffer. Bitte den Ausschnitt verkleinern oder Arten abwählen.</div>':''}`:'<div class="mut">Keine Treffer der gewählten Arten in diesem Ausschnitt.</div>';
    if(!L0.length)return;
    $('#gAll').onclick=()=>{L0.forEach(it=>{if(!have(it.ref).length)geoSel.add(it.ref)});draw()};$('#gNone').onclick=()=>{geoSel.clear();draw()};
    el.querySelectorAll('[data-gs]').forEach(i=>i.onchange=()=>{i.checked?geoSel.add(i.dataset.gs):geoSel.delete(i.dataset.gs);draw()});
    el.querySelectorAll('[data-gz]').forEach(b=>b.onclick=()=>{const it=geoIt.get(b.dataset.gz);if(it.pts)m.fitBounds(L.latLngBounds(it.pts),{padding:[40,40],maxZoom:17});else m.setView([it.lat,it.lon],Math.max(m.getZoom(),16));$('#gMap').scrollIntoView({block:'nearest'})});
    el.querySelectorAll('[data-go]').forEach(b=>b.onclick=()=>one(geoIt.get(b.dataset.go)));
    el.querySelectorAll('[data-ge]').forEach(b=>b.onclick=()=>edit(b.dataset.ge));
    $('#gMrg').onclick=()=>merge(sel.map(r=>geoIt.get(r)));
    $('#gImp').onclick=async e=>{const its=sel.map(r=>geoIt.get(r));if(!await ask(`${its.length} Objekte als feste Standorte${plan?' der Übung «'+plan.title+'»':''} übernehmen? Kategorie, Eigenschaften, Kürzel und Farbe gemäss den Vorgaben je Objektart, Name und Beschreibung als Vorschlag. Alles lässt sich danach bearbeiten.`))return;
      e.target.disabled=true;try{await api('geo/import',{plan_id:planId,items:its.map(it=>({...it,name:geoNm(it),descr:geoDescr(it),cat_id:c[it.kind].cat_id,props:c[it.kind].props,abbr:asPt(it)?c[it.kind].abbr:'',color:c[it.kind].color,shape:c[it.kind].shape,src:it}))});toast(its.length+' Standorte übernommen','ok');geoSel.clear();loadGeo()}catch(x){fail(x);e.target.disabled=false}}};
  el.querySelectorAll('[data-gkf]').forEach(i=>i.onchange=()=>{i.checked?kf.add(i.dataset.gkf):kf.delete(i.dataset.gkf);try{localStorage.setItem('sw_geof',JSON.stringify([...kf]))}catch(e){}draw()});
  // Suche: alle Kacheln im Ausschnitt, je zwei gleichzeitig; schon geladene stammen aus diesem Seitenaufruf
  $('#gS').onclick=async e=>{const b=m.getBounds(),T=geoD.tile,x0=Math.floor(b.getWest()/T),x1=Math.floor(b.getEast()/T),y0=Math.floor(b.getSouth()/T),y1=Math.floor(b.getNorth()/T),ts=[];
    for(let x=x0;x<=x1;x++)for(let y=y0;y<=y1;y++)ts.push([x,y]);if(ts.length>16)return toast('Ausschnitt zu gross: bitte näher heranzoomen (höchstens ca. 40 × 30 km).','info');
    const st=$('#gSt'),btn=e.target;btn.disabled=true;let done=0,bad=[],src=new Set(),old=0;geoBB=b;
    const run=async()=>{while(ts.length){const [x,y]=ts.shift();try{const r=await api('geo/tile',{x,y,pick:1});r.items.forEach(it=>geoIt.set(it.ref,it));src.add(r.src);if(r.stale)old++}catch(x2){bad.push(x2.message)}done++;st.textContent=`Kachel ${done} wird geladen …`}};
    st.textContent='Wird geladen …';await Promise.all([run(),run()]);btn.disabled=false;
    st.textContent=`${shown().length} Treffer der gewählten Arten`+(src.size?' · Quelle: '+[...src].map(k=>(geoD.sources.find(x=>x.k===k)||{name:k}).name).join(', '):'')+(old?` · ${old} Kachel${old>1?'n':''} mit älteren Daten (Quelle nicht erreichbar)`:'')+(bad.length?' · ⚠ '+bad.length+' nicht geladen: '+bad[0]:'');draw()};
  // Abgleich von Hand: in Schritten, bis alle geprüft sind
  if($('#gC'))$('#gC').onclick=async e=>{const b=e.target,o=$('#gCr');b.disabled=true;let since=0,sum={checked:0,changed:0,gone:0,failed:0};
    try{for(let i=0;i<200;i++){const r=await api('geo/check',since?{since}:{});since=r.since;['checked','changed','gone','failed'].forEach(k=>sum[k]+=r[k]);o.textContent=`${sum.checked} geprüft, noch ${r.left} …`;if(!r.left||!r.checked&&!r.failed)break}
      o.innerHTML=`✓ ${sum.checked} geprüft: ${sum.changed} geändert, ${sum.gone} nicht mehr in der Quelle${sum.failed?`, ${sum.failed} nicht prüfbar (Quelle nicht erreichbar)`:''}.${sum.changed||sum.gone?' Bearbeiten unter <a href="#standorte">Feste Standorte</a>.':''}`}
    catch(x){o.textContent='✗ '+x.message}b.disabled=false};
  draw()}
