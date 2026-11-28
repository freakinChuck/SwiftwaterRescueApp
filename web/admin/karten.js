// Verwaltung: Kartenanbieter, Helikopter, Geodaten-Quellen (Issue #106, #73, #131). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Kartenanbieter (Issue #106): Katalog MAP_SOURCES (Ein/Aus, Reihenfolge, Standard, Test im Browser) und je Einsatztyp (ausgeschaltete, Standardkarte) ---------- */
// Einstellung maps {order, on, def} und je Einsatztyp map_off/map_def (settings/save mit maps und map_kinds), gespeichert erst mit «Speichern»
let mpS=null,mpC=null,mpK={};
const MP_KIND={sat:'Luftbild',topo:'Karte',street:'Strassenkarte',vec:'Vektorkarte'};
const mpSrc=k=>mpS.map_sources.find(x=>x.k===k);
async function loadMaps(){const el=$('#sMp');try{mpS=await api('settings')}catch(e){return secErr(el,'Kartenanbieter',e)}
  mpC=JSON.parse(JSON.stringify(mpS.maps));mpK={};(mpS.kinds||[]).forEach(k=>mpK[k.id]={off:[...(k.map_off||[])],def:k.map_def||null});drawMaps()}
// Beispielkachel: Mitte der Abdeckung, sonst Bern; Zoom 13 (Sentinel-2 höchstens dessen Zoom)
function mpTile(S){const b=S.bounds,la=b?(b[0][0]+b[1][0])/2:46.948,lo=b?(b[0][1]+b[1][1])/2:7.447,z=Math.min(13,S.nat||13),n=2**z,r=la*Math.PI/180;
  const x=Math.floor((lo+180)/360*n),y=Math.floor((1-Math.log(Math.tan(r)+1/Math.cos(r))/Math.PI)/2*n);
  return S.url.replace('{s}',(S.sub||'a')[0]).replace('{z}',z).replace('{x}',x).replace('{y}',y)}
const mpMB=b=>b<1048576?Math.ceil(b/1024)+' KB':(b/1048576).toLocaleString(LOC,{maximumFractionDigits:0})+' MB';
function mpOwnInfo(){const o=mpS.map_own;if(!o)return'<div class="mut">⚠ Datei <code>tiles/osm.pmtiles</code> fehlt im Webroot. Erzeugen und hochladen mit den Skripten in <code>scripts/tiles/</code>; bis dahin ist diese Karte nicht wählbar.</div>';
  const b=o.bounds;return`<div class="mut">Datei vorhanden: ${mpMB(o.size)}, Stand ${new Date(o.mtime*1000).toLocaleDateString(LOC)}, Zoom ${o.minz}–${o.maxz}, Ausschnitt ${b[0]}–${b[2]}° N, ${b[1]}–${b[3]}° O${o.type!==1?' · <b>⚠ keine Vektorkacheln (MVT), nicht wählbar</b>':''}</div>`}
function drawMaps(){const el=$('#sMp'),c=mpC,ks=mpS.kinds||[];
  const row=(k,i)=>{const S=mpSrc(k);if(!S)return'';const on=c.on.includes(k);
    return`<div class="inc mpr${on?'':' off'}" style="display:block;padding:.5rem .7rem"><label class="chk" style="margin:0"><input type="checkbox" data-mo="${k}" ${on?'checked':''}> <b>${esc(S.label)}</b> <span class="chip">${MP_KIND[S.kind]||S.kind}</span> <span class="mut">${esc(S.area)}</span></label>
      <div class="mpb"><label class="chk" style="margin:0"><input type="radio" name="mpdef" value="${k}" ${c.def===k?'checked':''} ${on?'':'disabled'}> Standard</label>
      <button data-mu="${i}" ${i?'':'disabled'} aria-label="Nach oben">↑</button><button data-md="${i}" ${i<c.order.length-1?'':'disabled'} aria-label="Nach unten">↓</button><button data-mt="${k}">Testen</button></div>
      <div class="mut">${`Lizenz: ${esc(S.lic)}${S.terms?` · <a href="${esc(S.terms)}" target="_blank" rel="noopener">Nutzungsbedingungen</a>`:''}${S.site?` · <a href="${esc(S.site)}" target="_blank" rel="noopener">${esc(S.site.replace(/^https:\/\//,''))}</a>`:''}`}</div>
      <div class="mut">⚠ ${esc(S.note)}</div>${S.vec?mpOwnInfo():''}<div class="mut mpt" id="mt_${k}"></div></div>`};
  const kon=ks.length?`<h3>Je Einsatztyp</h3><div class="mut">Im Einsatz gelten die hier eingeschalteten Karten seines Typs, sofort, auch im laufenden Einsatz. Beim Öffnen eines Einsatzes zeigt die Karte die Standardkarte des Typs; danach kann jede Person umschalten, die Wahl gilt bis zum Einsatzende. Ohne Einsatz gilt die Liste oben.</div>
    <div class="tblw"><table class="mpk"><thead><tr><th>Kartenanbieter</th>${ks.map(k=>`<th>${kindBadge({kind_name:k.name,kind_color:k.color})}</th>`).join('')}</tr></thead><tbody>
    ${c.order.filter(k=>c.on.includes(k)).map(k=>`<tr><td>${esc(mpSrc(k).label)}</td>${ks.map(t=>`<td><input type="checkbox" data-mkt="${t.id}" data-mkk="${k}" aria-label="${esc(mpSrc(k).label)} bei ${esc(t.name)}" ${mpK[t.id].off.includes(k)?'':'checked'}></td>`).join('')}</tr>`).join('')}
    <tr><td><b>Standardkarte</b></td>${ks.map(t=>{const av=c.order.filter(k=>c.on.includes(k)&&!mpK[t.id].off.includes(k));return`<td><select data-mkd="${t.id}" aria-label="Standardkarte bei ${esc(t.name)}"><option value="">wie oben (${esc((mpSrc(c.def)||{}).label||'')})</option>${av.map(k=>`<option value="${k}" ${mpK[t.id].def===k?'selected':''}>${esc(mpSrc(k).label)}</option>`).join('')}</select></td>`}).join('')}</tr></tbody></table></div>`:'';
  el.innerHTML=`<h2>Kartenanbieter</h2><div class="mut">Grundkarten der Einsatz-App, der öffentlichen Ansicht, des Replays und der Karten hier in der Verwaltung. Die Geräte laden die Kacheln direkt beim Anbieter; er sieht dabei die IP-Adresse und den Kartenausschnitt (steht in der Datenschutzerklärung). Alle Anbieter sind gratis und ohne Schlüssel; die Bedingungen der Betreiber gelten, einige erlauben nur nicht-kommerzielle Nutzung.</div>
    <h3>Anbieter</h3><div class="mut">Eingeschaltete stehen im Fenster «Ansicht» zur Wahl, in dieser Reihenfolge (nach Luftbildern und Karten gruppiert). Der Standard gilt ohne Einsatz und für Einsatztypen ohne eigene Standardkarte. «Testen» lädt im Browser eine Beispielkachel.</div>
    ${c.order.map(row).join('')}${kon}
    ${sbar('mpSv','Speichern','<button id="mpDf">Standard wiederherstellen</button><button id="mpRl">Verwerfen</button>')}`;dirtyWire(el);
  el.onchange=e=>{const t=e.target;if(t.dataset.mo){const k=t.dataset.mo;c.on=c.order.filter(x=>x===k?t.checked:c.on.includes(x));if(!c.on.includes(c.def))c.def=c.on[0]||'';drawMaps()}
    else if(t.name==='mpdef')c.def=t.value;
    else if(t.dataset.mkt){const o=mpK[t.dataset.mkt];o.off=t.checked?o.off.filter(x=>x!==t.dataset.mkk):[...o.off,t.dataset.mkk];if(o.def&&o.off.includes(o.def))o.def=null;drawMaps()}
    else if(t.dataset.mkd)mpK[t.dataset.mkd].def=t.value||null};
  el.onclick=async e=>{const b=e.target.closest('button');if(!b)return;const mv=(i,d)=>{const o=c.order;[o[i],o[i+d]]=[o[i+d],o[i]];c.on=o.filter(k=>c.on.includes(k));drawMaps()};
    if(b.dataset.mu)mv(+b.dataset.mu,-1);else if(b.dataset.md)mv(+b.dataset.md,1);
    else if(b.dataset.mt)mpTest(b.dataset.mt,b);
    else if(b.id==='mpRl')loadMaps();
    else if(b.id==='mpDf'){if(await ask('Standard wiederherstellen (noch nicht gespeichert)? Die Einstellungen je Einsatztyp bleiben.')){c.order=mpS.map_sources.map(x=>x.k);c.on=mpS.map_sources.filter(x=>x.def).map(x=>x.k);c.def=mpS.map_default;drawMaps()}}
    else if(b.id==='mpSv'){if(!c.on.length)return toast('Mindestens ein Kartenanbieter muss eingeschaltet bleiben.','err');
      const mk={};ks.forEach(t=>{const o=mpK[t.id];mk[t.id]={off:o.off.filter(k=>c.on.includes(k)),def:o.def&&c.on.includes(o.def)?o.def:null}});
      const bad=ks.find(t=>!c.on.some(k=>!mk[t.id].off.includes(k)));if(bad)return toast(`Für «${bad.name}» muss mindestens ein Kartenanbieter eingeschaltet bleiben.`,'err');
      b.disabled=true;api('settings/save',{maps:c,map_kinds:mk}).then(async()=>{toast('Gespeichert. Gilt sofort, die Geräte übernehmen es mit der nächsten Aktualisierung.');try{me=(await api('me')).me;mapsSet(me.maps,me.map_def)}catch(_){}loadMaps()}).catch(x=>{fail(x);b.disabled=false})}}}
// Test im Browser, weil auch die Geräte die Kacheln direkt laden: Beispielkachel als Bild bzw. Kopf der PMTiles-Datei (Range-Abfrage)
async function mpTest(k,b){const S=mpSrc(k),o=$('#mt_'+k),t0=performance.now();b.disabled=true;o.textContent='Wird geladen …';
  try{if(S.vec){const r=await fetch(new URL(S.url,location.href).href,{headers:{Range:'bytes=0-126'},cache:'no-store'});const ms=Math.round(performance.now()-t0);
      if(!r.ok)throw new Error('Datei nicht gefunden (HTTP '+r.status+')');const a=new Uint8Array(await r.arrayBuffer());
      if(String.fromCharCode(...a.slice(0,7))!=='PMTiles')throw new Error('Keine PMTiles-Datei');
      o.innerHTML=`✓ Antwort in ${ms} ms, Version ${a[7]}, Zoom ${a[100]}–${a[101]}${r.status===206?', Teilabfragen (Range) funktionieren':' · <b>⚠ der Server liefert keine Teilabfragen (HTTP '+r.status+'), die Karte lädt dann die ganze Datei</b>'}.`}
    else{const u=mpTile(S);await new Promise((ok,no)=>{const i=new Image();i.onload=()=>ok(i);i.onerror=()=>no(new Error('Keine Kachel erhalten (gesperrt, nicht erreichbar oder ausserhalb der Abdeckung)'));i.src=u;
        i.alt='Beispielkachel';i.className='mpimg';i.addEventListener('load',()=>{o.innerHTML=`✓ Kachel in ${Math.round(performance.now()-t0)} ms geladen: `;o.appendChild(i)},{once:true})});}}
  catch(x){o.textContent='✗ '+x.message}b.disabled=false}
/* ---------- Helikopter (Issue #73): Datenquellen (Reihenfolge, Ein/Aus, Test), Filter, Sichtbarkeit je Ansicht, Relevanzzone, Rettungshelikopter ---------- */
// Alles in der Einstellung air (JSON), gespeichert erst mit «Speichern»; der Server prüft die Werte (airIn)
let airS=null,airC=null;
// Zahlenwerte: [Titel, Einheit, Erklärung], gruppiert; Bereich und Standard kommen vom Server (air_num)
const airNumL={radius_km:['Umkreis','km','um PLS (plus Driftdistanz), Einsatzkräfte, Rettlinge, Externe, Markierungen und Bereiche; abgefragt werden höchstens ca. 460 km um die Mitte (Grenze der Dienste)'],max_alt_ft:['Höchste Flughöhe','ft','höher fliegende gelten als Durchflug (barometrische Höhe)'],
  max_age_s:['Höchstes Alter einer Position','s','ältere Positionen werden nicht mehr gezeigt'],trail_min:['Spur','min','zurückgelegter Weg hinter dem Symbol, 0 = keine Spur'],cache_s:['Abfrage höchstens alle','s','eine Abfrage für alle Geräte zusammen'],
  home_km:['Umkreis ohne Einsatz','km','um die aktiven permanenten festen Standorte (Karte & Daten → Feste Standorte), auch ohne laufenden Einsatz für alle Angemeldeten (ausser «Wer sieht die Helikopter» steht auf «Niemand»); 0 = ohne Einsatz keine Helikopter']};
const AIR_GRP=[['Relevanzzone',['radius_km','max_alt_ft']],['Anzeige',['max_age_s','trail_min']],['Abfrage',['cache_s']],['Ohne Einsatz',['home_km']]];
const airNumX=(k,v)=>k==='max_alt_ft'&&v!==''&&!isNaN(v)?'≈ '+Math.round(v*.3048).toLocaleString(LOC)+' m':''; // Flughöhe zusätzlich in Metern
function airNumCard(k){const[l,u,h]=airNumL[k],[d,lo,hi]=airS.air_num[k],v=airC[k],x=airNumX(k,v);
  return`<div class="anum${+v!==d?' chg':''}" data-anc="${k}"><label for="an_${k}">${esc(l)}</label><div class="h">${esc(h)}</div>
    <div class="ai"><input type="number" id="an_${k}" data-an="${k}" min="${lo}" max="${hi}" step="1" value="${esc(String(v))}" inputmode="numeric"><span>${esc(u)}</span><span data-anx="${k}">${x}</span></div>
    <small>Bereich ${lo.toLocaleString(LOC)}–${hi.toLocaleString(LOC)} · Standard ${d.toLocaleString(LOC)}${+v!==d?' · <b>geändert</b>':''}</small></div>`}
let airK={}; // Vorauswahl je Einsatztyp, gespeichert mit dem Rest
async function loadAir(){const el=$('#sH');try{airS=await api('settings')}catch(e){return secErr(el,'Helikopter',e)}
  airC=JSON.parse(JSON.stringify(airS.air));airK={};(airS.kinds||[]).forEach(k=>airK[k.id]=k.air);drawAir()}
function drawAir(){const el=$('#sH'),s=airS,c=airC,st=s.air_status||{},dt=t=>t?new Date(t*1000).toLocaleString(LOC):'–';
  const srcRow=(k,i)=>{const S=s.air_sources[k],x=st[k],on=c.src.includes(k);
    return`<div class="inc" style="display:block;padding:.5rem .7rem"><div class="row" style="align-items:center;margin:0"><label class="chk" style="flex:1"><input type="checkbox" data-as="${k}" ${on?'checked':''}> <b>${esc(S.name)}</b> <a href="${esc(S.site)}" target="_blank" rel="noopener" class="mut">${esc(S.site.replace(/^https:\/\//,''))}</a></label>
      <button data-au="${i}" ${i?'':'disabled'} aria-label="Nach oben">↑</button><button data-ad="${i}" ${i<c.order.length-1?'':'disabled'} aria-label="Nach unten">↓</button><button data-at="${k}">Testen</button></div>
      <div class="mut">⚠ ${esc(S.note)}</div>
      <div class="mut">${x?`Abfragen ${x.uses}, fehlgeschlagen ${x.fails} · letzter Erfolg ${dt(x.last_ok)}${x.ms!=null?` (${x.ms} ms, ${x.n} Luftfahrzeuge)`:''}${x.last_fail?` · letzter Fehler ${dt(x.last_fail)}: ${esc(x.err||'')}`:''}`:'Noch nicht abgefragt'}</div><div class="mut" id="at_${k}"></div></div>`};
  const sel=(id,o,v)=>`<select id="${id}">${Object.entries(o).map(([k,l])=>`<option value="${k}" ${k===v?'selected':''}>${esc(l)}</option>`).join('')}</select>`;
  el.innerHTML=`<h2>Helikopter</h2><div class="mut">Zeigt Helikopter (z. B. der Rega) live auf der Karte des Einsatzes, aus offenen ADS-B-Daten (Transpondersignale, gesammelt von Freiwilligen). Der Server fragt die Daten ab und teilt sie mit allen Geräten. Nur was in der Relevanzzone des Einsatzes fliegt, erscheint.</div>
    <div class="mut"><b>Grenzen:</b> Tief fliegende Helikopter in Tälern und über dem Fluss sind für die Empfänger am Boden oft nicht sichtbar und können zeitweise fehlen. Manche Betreiber (z. B. Militär) senden keine oder gesperrte Daten. Die Anzeige ersetzt keine Absprache über Funk.</div>
    <h3>Ein- und ausschalten</h3><label class="chk"><input type="checkbox" id="aOn" ${c.on?'checked':''}> <b>Helikopterdaten verwenden</b></label>
    <div class="mut">Ausgeschaltet fragt der Server keine Daten ab, und kein Einsatz zeigt Helikopter. Bereits Aufgezeichnetes bleibt im Replay.</div>
    <div ${c.on?'':'style="opacity:.5"'}><div class="mut" style="margin-top:.5rem"><b>Vorauswahl beim Start</b>: Die Einsatzleitung kann sie beim Start und im Einsatz unter «Einsatz verwalten» ändern.</div>
    ${(s.kinds||[]).map(k=>`<label class="chk"><input type="checkbox" data-ak="${k.id}" ${airK[k.id]?'checked':''} ${c.on?'':'disabled'}> ${esc(k.name)}</label>`).join('')}</div>
    <h3>Datenquellen</h3><div class="mut">Der Server fragt die eingeschalteten in dieser Reihenfolge ab, bis eine antwortet. Alle sind gratis und ohne Schlüssel, aber <b>nur für nicht-kommerzielle Nutzung</b> gedacht; die Bedingungen der Betreiber gelten.</div>
    ${c.order.map(srcRow).join('')}
    <h3>Anzeige</h3><label class="mut afld">Welche Luftfahrzeuge${sel('aF',s.air_filters,c.filter)}</label>
    <label class="mut afld">Einsatz-App: Wer sieht die Helikopter${sel('aA',s.air_app,c.app)}</label>
    <label class="chk"><input type="checkbox" id="aP" ${c.public?'checked':''}> In der öffentlichen Ansicht zeigen</label>
    <label class="chk"><input type="checkbox" id="aR" ${c.replay?'checked':''}> Aufzeichnen und im Replay zeigen (nur während der Einsatz aufgezeichnet wird)</label>
    <h3>Relevanzzone und Abfrage</h3><div class="mut">Relevant ist ein Luftfahrzeug, das sich im Umkreis um eine aktive Position des Einsatzes befindet. Um den PLS zählt zusätzlich die Driftdistanz (Fliessgeschwindigkeit × Zeit seit dem PLS, höchstens 30 km), damit das ganze Suchgebiet abgedeckt ist. 15 km entsprechen bei einem Rettungshelikopter etwa 4 Minuten Anflug.</div>
    ${AIR_GRP.map(([g,ks])=>`<div class="mut" style="margin-top:.5rem"><b>${g}</b></div><div class="anums">${ks.map(airNumCard).join('')}</div>`).join('')}
    <h3>Rettungshelikopter</h3><div class="mut">Diese werden hervorgehoben (rot) und mit ihrer Bezeichnung angeschrieben. Kennung: Anfang des Rufzeichens (Rega: RGA), Anfang des Kennzeichens (z. B. HB-Z) oder Transponder-Adresse (6 Zeichen, z. B. 4b330c).</div>
    <div id="aL">${c.rescue.map((x,i)=>`<div class="row" style="align-items:center"><input data-rk="${i}" value="${esc(x.k)}" aria-label="Kennung" style="max-width:8rem" maxlength="8"><input data-rn="${i}" value="${esc(x.n)}" aria-label="Bezeichnung" maxlength="40"><button data-rx="${i}" aria-label="Entfernen">✕</button></div>`).join('')||'<div class="mut">Keine Einträge</div>'}</div>
    <div class="row"><button id="aAdd">+ Eintrag</button></div>
    ${sbar('aSv','Speichern','<button id="aDf">Standard wiederherstellen</button><button id="aRl">Verwerfen</button>')}`;dirtyWire(el);
  el.oninput=e=>{const t=e.target;if(t.dataset.an){const k=t.dataset.an,d=s.air_num[k][0],card=t.closest('.anum');c[k]=t.value;card.classList.toggle('chg',+t.value!==d);
    card.querySelector('[data-anx]').textContent=airNumX(k,t.value);const sm=card.querySelector('small');sm.innerHTML=sm.innerHTML.split(' · <b>')[0]+(+t.value!==d?' · <b>geändert</b>':'')}else if(t.dataset.rk)c.rescue[+t.dataset.rk].k=t.value;else if(t.dataset.rn)c.rescue[+t.dataset.rn].n=t.value};
  el.onchange=e=>{const t=e.target;if(t.dataset.as){c.src=c.order.filter(k=>k===t.dataset.as?t.checked:c.src.includes(k))}else if(t.id==='aF')c.filter=t.value;else if(t.id==='aA')c.app=t.value;else if(t.id==='aP')c.public=t.checked?1:0;else if(t.id==='aOn'){c.on=t.checked?1:0;drawAir()}else if(t.dataset.ak)airK[t.dataset.ak]=t.checked?1:0;else if(t.id==='aR')c.replay=t.checked?1:0};
  el.onclick=async e=>{const b=e.target.closest('button');if(!b)return;const mv=(i,d)=>{const o=c.order;[o[i],o[i+d]]=[o[i+d],o[i]];c.src=o.filter(k=>c.src.includes(k));drawAir()};
    if(b.dataset.au)mv(+b.dataset.au,-1);else if(b.dataset.ad)mv(+b.dataset.ad,1);
    else if(b.dataset.rx){c.rescue.splice(+b.dataset.rx,1);drawAir()}else if(b.id==='aAdd'){c.rescue.push({k:'',n:''});drawAir();const l=$('#aL').querySelectorAll('[data-rk]');l[l.length-1].focus()}
    else if(b.dataset.at){const o=$('#at_'+b.dataset.at);b.disabled=true;o.textContent='Wird abgefragt …';
      try{const r=await api('air/test',{src:b.dataset.at});o.innerHTML=r.ok?`✓ Antwort in ${r.ms} ms: ${r.total} Luftfahrzeuge im Umkreis von 220 km um die Mitte der Schweiz, davon ${r.heli.length} Helikopter${r.heli.length?': '+r.heli.map(h=>esc((h.rescue?h.rescue+' ':'')+(h.cs||h.reg||h.hex))+(h.alt!=null?` (${h.alt?h.alt+' ft':'am Boden'})`:'')).join(', '):''}.`:`✗ Keine gültige Antwort nach ${r.ms} ms${r.status&&r.status.err?': '+esc(r.status.err):''}.`}catch(x){o.textContent='✗ '+x.message}b.disabled=false}
    else if(b.id==='aRl')loadAir();
    else if(b.id==='aDf'){if(await ask('Standardeinstellungen für Helikopter wiederherstellen (noch nicht gespeichert)?')){airC=JSON.parse(JSON.stringify(s.air_default));drawAir()}}
    else if(b.id==='aSv'){if(!c.src.length&&!await ask('Keine Datenquelle eingeschaltet: Es werden keine Helikopter angezeigt. Trotzdem speichern?'))return;
      c.rescue=c.rescue.filter(x=>x.k.trim()||x.n.trim());b.disabled=true;
      api('settings/save',{air:{...c,rescue:c.rescue},air_kinds:airK}).then(()=>{toast('Gespeichert. Gilt ab der nächsten Abfrage.');loadAir()}).catch(x=>{fail(x);b.disabled=false})}}}
/* ---------- Geodaten-Quellen: Reihenfolge, PostGIS, PostGIS-API, Overpass-Server, Haltedauer ---------- */
let opUrls=[],opDef=[],opOff=[];
async function loadOp(){const el=$('#sO');let s,os;try{[s,os]=await Promise.all([api('settings'),api('overpass/stats')])}catch(e){return secErr(el,'Geodaten-Quellen',e)}
  opUrls=[...s.overpass_urls];opDef=s.overpass_default;opOff=[...(s.overpass_off||[])];
  wOrd=[...(s.water_order||[])];
  el.innerHTML=`<h2>Geodaten-Quellen</h2><div class="mut">Die Geodaten aus OpenStreetMap, das Gewässernetz für Suchgebiet und Flussdistanz und die Objekte am Gewässer («Geodaten übernehmen», Geodaten-Ebene), holt der Server und speichert es zwischen. Er fragt die eingerichteten Quellen in der Reihenfolge unten ab, bis eine antwortet: die eigene PostGIS-Datenbank direkt, die PostGIS-API oder die Overpass-Server. Gleiche Abfragen, z. B. das Suchgebiet auf allen Geräten eines Einsatzes, gehen so nur einmal hinaus. Antwortet keine Quelle, verwendet der Server ältere Daten (bis 7 Tage).</div>
    ${s.water_order?`<div class="scard" data-inst><h3>Reihenfolge der Quellen ${instH}</h3><div id="wOrd"></div></div>`:''}
    ${pgHtml(s)}${pgaHtml(s)}
    <div class="scard"><h3>Overpass</h3>
    <label class="chk"><input type="checkbox" id="opOn" ${s.overpass_on?'checked':''}> Zugriff auf Overpass</label>
    <div class="mut">Ausgeschaltet fragen weder der Server noch die Geräte Overpass ab. Suchgebiet und Flussdistanz erhalten dann nur noch Daten aus dem Zwischenspeicher (auch ältere); ohne solche erscheint das Suchgebiet als Kreis um den PLS, und die Flussdistanz ist nicht verfügbar.</div>
    <div class="anums">${numCard('opT','Haltedauer im Zwischenspeicher',s.overpass_ttl,'min',0,10080,1,120,'0 = nicht zwischenspeichern')}</div>
    <h4>Server</h4><div class="mut">Der Server fragt die eingeschalteten in dieser Reihenfolge ab (je 15 s), bis einer antwortet. Antwortet keiner, fragt das Gerät dieselben Server direkt (je 30 s). Ausgeschaltete Server bleiben in der Liste, werden aber nicht abgefragt.</div>
    <div id="opList"></div>
    <div class="row"><input id="opN" placeholder="https://…/api/interpreter" aria-label="Adresse eines Overpass-Servers" inputmode="url"><button id="opA">Hinzufügen</button></div>
    ${sbar('opUs','Speichern','<button id="opUd">Standard-Server wiederherstellen</button>')}</div>
    <div class="scard"><h3>Verwendung und Verfügbarkeit</h3>${opStats(os,s.overpass_urls)}</div>`;dirtyWire(el);
  if(s.postgis)pgBind();
  if(s.pgapi)pgaBind();
  if(s.water_order)drawWOrd(s);
  $('#opSr').onclick=async()=>{if(await ask('Statistik der Overpass-Server zurücksetzen?'))api('overpass/stats/reset',{}).then(loadOp).catch(fail)};
  $('#opA').onclick=()=>{const u=$('#opN').value.trim();if(!/^https:\/\/[^/?#@]+\//i.test(u))return toast('Bitte eine vollständige https-Adresse angeben, z. B. https://overpass-api.de/api/interpreter','err');
    if(!opUrls.includes(u))opUrls.push(u);$('#opN').value='';drawOpList();markDirty($('#opUs').closest('.sbar'))};
  $('#opN').onkeydown=e=>{if(e.key==='Enter')$('#opA').click()};
  $('#opUs').onclick=async()=>{if(!opUrls.length)return toast('Mindestens ein Server ist nötig. «Standard wiederherstellen» setzt die vorgegebene Liste.','err');
    if(opUrls.every(u=>opOff.includes(u))&&!await ask('Alle Server sind ausgeschaltet. Overpass wird dann nicht mehr abgefragt. Trotzdem speichern?'))return;
    api('settings/save',{overpass_on:$('#opOn').checked?1:0,overpass_ttl:$('#opT').value,overpass_urls:opUrls,overpass_off:opOff.filter(u=>opUrls.includes(u))}).then(()=>{toast('Gespeichert. Gilt ab der nächsten Abfrage.','ok');loadOp()}).catch(fail)};
  $('#opUd').onclick=async()=>{if(await ask('Vorgegebene Liste wiederherstellen?\n\n'+opDef.join('\n')))api('settings/save',{overpass_urls:[],overpass_off:[]}).then(()=>{toast('Gespeichert.');loadOp()}).catch(fail)};
  drawOpList()}
// Reihenfolge der Quellen fürs Gewässernetz (water_order): ↑/↓, sofort gespeichert; nicht eingerichtete überspringt der Server
let wOrd=[];
function drawWOrd(s){const el=$('#wOrd'),rd=s.water_ready||{},n=wOrd.length,act=wOrd.filter(k=>rd[k]);
  el.innerHTML=`<div class="mut">Der Server fragt die Quellen in dieser Reihenfolge ab und nimmt die erste Antwort. Nicht eingerichtete oder ausgeschaltete Quellen überspringt er. Antwortet keine, fragt das Gerät die Overpass-Server direkt (sofern Overpass eingeschaltet ist).</div>
    <div class="tw"><table><tbody>${wOrd.map((k,i)=>`<tr><td style="width:2rem">${i+1}.</td><td${rd[k]?'':' style="opacity:.55"'}>${esc(s.water_src[k]||k)} ${rd[k]?'<b>✓ aktiv</b>':'<span class="mut">(nicht eingerichtet oder ausgeschaltet)</span>'}</td><td class="act"><button data-wo="${i}" data-d="-1" ${i?'':'disabled'} aria-label="Nach oben" title="Früher abfragen">↑</button><button data-wo="${i}" data-d="1" ${i<n-1?'':'disabled'} aria-label="Nach unten" title="Später abfragen">↓</button></td></tr>`).join('')}</tbody></table></div>
    ${act.length?'':'<div class="mut">⚠ Keine Quelle aktiv: Suchgebiet und Flussdistanz erhalten nur noch Daten aus dem Zwischenspeicher.</div>'}`;
  el.querySelectorAll('[data-wo]').forEach(b=>b.onclick=()=>{const i=+b.dataset.wo,j=i+ +b.dataset.d,o=[...wOrd];[o[i],o[j]]=[o[j],o[i]];
    el.querySelectorAll('button').forEach(x=>x.disabled=true);api('settings/save',{water_order:o}).then(()=>{wOrd=o;toast('Reihenfolge gespeichert. Gilt ab der nächsten Abfrage.','ok');drawWOrd(s)}).catch(x=>{fail(x);drawWOrd(s)})})}
// PostGIS-API (github.com/ELSSwift/PostGISApi): Adresse, Layer, API-Key (nie angezeigt, leer = behalten), Test mit Beispielabfrage um Bern
function pgaHtml(s){const p=s.pgapi;if(!p)return'';
  return`<div class="scard"><h3>PostGIS-API</h3><div class="mut">REST-Dienst <a href="https://github.com/ELSSwift/PostGISApi" target="_blank" rel="noopener">PostGISApi</a> vor einer PostGIS-Datenbank, z. B. als Docker-Container auf einem eigenen Server. Für Hostings ohne PostgreSQL-Treiber. Der Layer muss die Eigenschaften <code>waterway</code> und <code>name</code> freigeben (Tabelle wie bei PostGIS) und als ID den OSM-Weg haben. Der API-Key braucht die Rolle <code>read</code>; bei einem öffentlichen Layer geht es ohne.</div>
    ${p.curl?'':'<div class="mut">⚠ Auf diesem Webserver fehlt die PHP-Erweiterung <b>curl</b>. Ohne sie bleibt die PostGIS-API unbenutzt.</div>'}
    <label class="chk"><input type="checkbox" id="paOn" ${p.on?'checked':''}> PostGIS-API verwenden${p.on?(p.ready?' <b>✓ aktiv</b>':' <span class="mut">(nicht aktiv)</span>'):''}</label>
    <div class="pgf"><label class="mut">Adresse<input id="paU" value="${esc(p.url)}" placeholder="z. B. https://gis.example.ch" autocomplete="off" inputmode="url"></label><label class="mut">Layer<input id="paL" value="${esc(p.layer)}" placeholder="${esc(s.pgapi_default.layer)}" autocomplete="off"></label><label class="mut">Layer Objekte am Gewässer<input id="paFL" value="${esc(p.flayer||'')}" placeholder="${esc(s.pgapi_default.flayer||'sw_features')}" autocomplete="off" title="Für «Geodaten übernehmen» und die Geodaten-Ebene (Issue #182)"></label>
    <label class="mut">API-Key (Header X-API-Key)<input id="paK" type="password" autocomplete="new-password" placeholder="${p.key_set?'gespeichert, leer lassen zum Behalten':'kein Key gespeichert'}"></label></div>
    ${sbar('paSv','Speichern','<button id="paTs">Verbindung testen</button>'+(p.key_set?'<button id="paKx">API-Key entfernen</button>':''))}<div class="mut" id="paR"></div></div>`}
function pgaBind(){const v=()=>({on:$('#paOn').checked?1:0,url:$('#paU').value.trim(),layer:$('#paL').value.trim(),flayer:$('#paFL').value.trim(),key:$('#paK').value});
  $('#paSv').onclick=()=>api('settings/save',{pgapi:v()}).then(()=>{toast('Gespeichert. Gilt ab der nächsten Abfrage.','ok');loadOp()}).catch(fail);
  $('#paTs').onclick=async e=>{const b=e.target,o=$('#paR');b.disabled=true;o.textContent='Wird getestet …';
    try{const r=await api('pgapi/test',{cfg:v()});o.innerHTML=r.ok?`✓ Erreichbar in ${r.health_ms} ms${r.version?' (Version '+esc(r.version)+')':''}, Layer ${esc(r.geom)} mit SRID ${r.srid}${r.max?', höchstens '+r.max.toLocaleString(LOC)+' je Antwort':''}. Beispiel 5 km um Bern: ${r.ways} Wege in ${r.query_ms} ms${r.names.length?' ('+esc(r.names.join(', '))+')':''}.${r.warn?' ⚠ '+esc(r.warn)+'.':''} Noch nicht gespeichert, falls geändert.`:'✗ '+esc(r.err||'Fehler')}
    catch(x){o.textContent='✗ '+x.message}b.disabled=false};
  if($('#paKx'))$('#paKx').onclick=async()=>{if(await ask('Gespeicherten API-Key der PostGIS-API entfernen?'))api('settings/save',{pgapi:{...v(),key:'',key_clear:1}}).then(loadOp).catch(fail)}}
// PostGIS als Hauptquelle (Issue #131): Verbindung (Passwort nie angezeigt, leer = behalten), Test mit Beispielabfrage um Bern
function pgHtml(s){const p=s.postgis;if(!p)return'';
  return`<div class="scard"><h3>PostGIS-Datenbank (direkt)</h3><div class="mut">Eigene PostgreSQL-Datenbank mit PostGIS und dem Gewässernetz aus OpenStreetMap (Auszug der Schweiz von Geofabrik; Einrichtung und wöchentliche Aktualisierung mit den Skripten in <code>scripts/postgis/</code>). Der Webserver verbindet sich direkt mit ihr. Wann sie gefragt wird, bestimmt die Reihenfolge oben.</div>
    ${p.ext?'':'<div class="mut">⚠ Auf diesem Webserver fehlt die PHP-Erweiterung <b>pdo_pgsql</b>. Ohne sie bleibt PostGIS unbenutzt, es gilt Overpass.</div>'}
    <label class="chk"><input type="checkbox" id="pgOn" ${p.on?'checked':''}> PostGIS-Datenbank verwenden${p.on?(p.ready?' <b>✓ aktiv</b>':' <span class="mut">(nicht aktiv)</span>'):''}</label>
    <div class="pgf"><label class="mut">Host<input id="pgH" value="${esc(p.host)}" placeholder="z. B. db.example.ch" autocomplete="off" inputmode="url"></label><label class="mut">Port<input id="pgP" type="number" min="1" max="65535" value="${p.port}"></label>
    <label class="mut">Datenbank<input id="pgD" value="${esc(p.db)}" autocomplete="off"></label><label class="mut">Benutzer (nur Leserechte)<input id="pgU" value="${esc(p.user)}" autocomplete="off"></label>
    <label class="mut">Passwort<input id="pgW" type="password" autocomplete="new-password" placeholder="${p.pass_set?'gespeichert, leer lassen zum Behalten':'kein Passwort gespeichert'}"></label><label class="mut">Tabelle<input id="pgT" value="${esc(p.table)}" placeholder="${esc(s.postgis_default.table)}"></label><label class="mut">Tabelle Objekte am Gewässer<input id="pgFT" value="${esc(p.ftable||'')}" placeholder="${esc(s.postgis_default.ftable||'sw_features')}" title="Für «Geodaten übernehmen» und die Geodaten-Ebene (Issue #182)"></label>
    <label class="mut">Verschlüsselung<select id="pgS">${Object.entries(s.postgis_ssl).map(([k,l])=>`<option value="${k}" ${k===p.ssl?'selected':''}>${esc(l)}</option>`).join('')}</select></label></div>
    ${sbar('pgSv','Speichern','<button id="pgTs">Verbindung testen</button>'+(p.pass_set?'<button id="pgWx">Passwort entfernen</button>':''))}<div class="mut" id="pgR"></div></div>`}
function pgBind(){const v=()=>({on:$('#pgOn').checked?1:0,host:$('#pgH').value.trim(),port:+$('#pgP').value||5432,db:$('#pgD').value.trim(),user:$('#pgU').value.trim(),table:$('#pgT').value.trim(),ftable:$('#pgFT').value.trim(),ssl:$('#pgS').value,pass:$('#pgW').value});
  $('#pgSv').onclick=()=>api('settings/save',{postgis:v()}).then(()=>{toast('Gespeichert. Gilt ab der nächsten Abfrage.','ok');loadOp()}).catch(fail);
  $('#pgTs').onclick=async e=>{const b=e.target,o=$('#pgR');b.disabled=true;o.textContent='Wird getestet …';
    try{const r=await api('postgis/test',{cfg:v()});o.innerHTML=r.ok?`✓ Verbunden in ${r.connect_ms} ms (PostGIS ${esc(r.postgis)}), Tabelle mit rund ${r.rows.toLocaleString(LOC)} Gewässern. Beispiel 5 km um Bern: ${r.ways} Wege in ${r.query_ms} ms${r.names.length?' ('+esc(r.names.join(', '))+')':''}. Noch nicht gespeichert, falls geändert.`:'✗ '+esc(r.err||'Fehler')}
    catch(x){o.textContent='✗ '+x.message}b.disabled=false};
  if($('#pgWx'))$('#pgWx').onclick=async()=>{if(await ask('Gespeichertes Passwort für PostGIS entfernen?'))api('settings/save',{postgis:{...v(),pass:'',pass_clear:1}}).then(loadOp).catch(fail)}}
// Statistik je Server (Issue #45): Versuche vom Server (Hosting) und direkt vom Gerät (Rückfall), Abfragen aus dem Zwischenspeicher zählen nicht; PostGIS (Issue #131) als eigene Zeile «postgis»
function opStats(os,urls){const SRC={server:'Server',device:'Gerät'},dt=t=>t?esc(new Date(t*1000).toLocaleString(LOC)):'–',SP={postgis:'<b>PostGIS</b> (eigene Datenbank)',pgapi:'<b>PostGIS-API</b>'},
    us=[...Object.keys(SP).filter(k=>os.rows.some(r=>r.url===k)),...urls,...[...new Set(os.rows.map(r=>r.url))].filter(u=>!SP[u]&&!urls.includes(u))];
  const rows=us.flatMap(u=>{const rs=os.rows.filter(r=>r.url===u);return(rs.length?rs:[{url:u,src:'',uses:0,ok:0,fails:0}]).map((r,k)=>`<tr>${k?'':`<td rowspan="${rs.length||1}" style="overflow-wrap:anywhere">${SP[u]||esc(u)+(urls.includes(u)?'':' <span class="mut">(nicht mehr hinterlegt)</span>')}</td>`}
    <td>${SRC[r.src]||'–'}</td><td>${r.uses}</td><td>${r.ok}</td><td>${r.fails}</td><td>${r.uses?Math.round(r.ok/r.uses*100)+' %':'–'}</td><td>${r.ok?(r.ok_ms/r.ok/1000).toFixed(1)+' s':'–'}</td>
    <td>${dt(r.last_ok)}</td><td>${dt(r.last_fail)}${r.last_err?`<br><span class="mut">${esc(r.last_err)}</span>`:''}</td></tr>`)}).join('');
  return `<div class="mut">Jeder Versuch zählt: «Server» = Abfrage vom Hosting, «Gerät» = direkte Abfrage eines Geräts, wenn der Server keine Antwort erhielt. Der nächste Server wird nur gefragt, wenn der vorherige nicht antwortet. Abfragen aus dem Zwischenspeicher zählen nicht.${os.since?' Erfasst seit '+dt(os.since)+'.':''}</div>
    <div class="tw"><table><thead><tr><th>Server</th><th>Quelle</th><th>Versuche</th><th>Erfolgreich</th><th>Fehlgeschlagen</th><th>Quote</th><th>Ø Antwortzeit</th><th>Zuletzt erfolgreich</th><th>Zuletzt fehlgeschlagen</th></tr></thead><tbody>${rows}</tbody></table></div>
    <div class="row"><button id="opSr">Statistik zurücksetzen</button></div>`}
function drawOpList(){const n=opUrls.length,el=$('#opList');
  el.innerHTML=`<div class="tw"><table><tbody>${opUrls.map((u,k)=>`<tr><td style="width:2rem">${k+1}.</td><td style="width:2rem"><input type="checkbox" data-opk="${k}" ${opOff.includes(u)?'':'checked'} aria-label="Server abfragen" title="Eingeschaltet: wird abgefragt"></td><td style="overflow-wrap:anywhere${opOff.includes(u)?';opacity:.55':''}">${esc(u)}${opOff.includes(u)?' <span class="mut">(ausgeschaltet)</span>':''}</td><td class="act"><button data-op="up" data-k="${k}" ${k?'':'disabled'} aria-label="Nach oben" title="Früher abfragen">↑</button><button data-op="dn" data-k="${k}" ${k<n-1?'':'disabled'} aria-label="Nach unten" title="Später abfragen">↓</button><button data-op="rm" data-k="${k}" ${n>1?'':'disabled'} aria-label="Entfernen" title="Entfernen">✕</button></td></tr>`).join('')}</tbody></table></div>${JSON.stringify(opUrls)!==JSON.stringify(opDef)||opOff.length?'':'<div class="mut">Vorgegebene Liste.</div>'}<div class="mut">Änderungen gelten erst nach «Server speichern».</div>`;
  el.querySelectorAll('[data-opk]').forEach(c=>c.onchange=()=>{const u=opUrls[+c.dataset.opk];opOff=opOff.filter(x=>x!==u);if(!c.checked)opOff.push(u);drawOpList()});
  el.querySelectorAll('[data-op]').forEach(b=>b.onclick=()=>{const k=+b.dataset.k,o=b.dataset.op;
    if(o==='rm')opUrls.splice(k,1);else{const j=o==='up'?k-1:k+1;[opUrls[k],opUrls[j]]=[opUrls[j],opUrls[k]]}drawOpList();markDirty($('#opUs').closest('.sbar'))})}
