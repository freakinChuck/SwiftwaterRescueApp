// Einsatz-App: Flussdistanz, Rettlinge und Fahrzeuge (Issue #177). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Flussdistanz: Distanz zwischen zwei Punkten entlang des Gewässers mit Zeitangaben ---------- */
// Eigenes Gewässernetz (Overpass, Rechteck um beide Punkte), unabhängig vom Suchgebiet und auch ohne Einsatz nutzbar. OSM-Wege zeigen in Fliessrichtung.
const RD_MAX_M=50000;      // maximale Luftlinie zwischen den Punkten (Grösse der Overpass-Abfrage)
// Vergleichsgeschwindigkeiten in km/h: in der Verwaltung einstellbar (Einstellung rd_speeds, kommt über «me»)
const rdSpeeds=()=>(me&&me.rd_speeds&&me.rd_speeds.length?me.rd_speeds:[10,20,30]);
let rd=null,rdNet=null;     // rd: laufende Messung {step a|b|load|done, a, b, res, err, layer}; rdNet: zuletzt geladenes Netz {bb, g}
const kmT=m=>m<1000?Math.round(m)+' m':(m/1000).toFixed(m<10000?2:1)+' km';
const durS=s=>{if(!isFinite(s))return'–';const m=Math.round(s/60);return m<1?'< 1 min':m<60?m+' min':Math.floor(m/60)+' h '+String(m%60).padStart(2,'0')+' min'};
function rdOpen(){if(!feat('rd'))return;if(panel)togglePanel(panel,false);toggleSheet(false);stopFollow();rdClose();
  rd={step:'a',layer:L.layerGroup().addTo(map)};map.doubleClickZoom.disable();map.on('click',rdClick);pickMode(true);rdRender()}
function rdClose(){if(!rd)return;map.off('click',rdClick);map.doubleClickZoom.enable();pickMode(false);map.removeLayer(rd.layer);rd=null;$('#rdBox').hidden=true}
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&rd&&!big)rdClose()});
const rdPin=(ll,t)=>L.marker(ll,{icon:L.divIcon({className:'',html:`<div class="rdpt">${t}</div>`,iconSize:[26,26],iconAnchor:[13,13]}),interactive:false,zIndexOffset:2000});
function rdClick(e){if(rd.step==='a'){rd.a=e.latlng;rdPin(rd.a,'A').addTo(rd.layer);rd.step='b';rdRender()}
  else if(rd.step==='b'){rd.b=e.latlng;rdPin(rd.b,'B').addTo(rd.layer);map.off('click',rdClick);map.doubleClickZoom.enable();pickMode(false);rdCalc()}}
async function rdCalc(){const cur=rd,air=cur.a.distanceTo(cur.b);cur.air=air;
  if(air>RD_MAX_M){cur.err=`Die Punkte liegen ${kmT(air)} auseinander (Luftlinie), möglich sind höchstens ${RD_MAX_M/1000} km.`;cur.step='done';return rdRender()}
  cur.step='load';rdRender();
  try{const g=await rdGraph(cur.a,cur.b);if(rd!==cur)return; // inzwischen geschlossen oder neu gestartet
    const A=rdSnap(g,cur.a),B=rdSnap(g,cur.b);
    if(!A||A.e>SNAP_M)throw new Error(`Kein Gewässer im Umkreis von ${SNAP_M} m um Punkt A.`);
    if(!B||B.e>SNAP_M)throw new Error(`Kein Gewässer im Umkreis von ${SNAP_M} m um Punkt B.`);
    // zuerst in Fliessrichtung (A → B oder B → A), sonst ohne Richtung (z. B. über einen Zusammenfluss)
    let r=rdPath(g,A,B,true),dir='B liegt flussabwärts von A';
    if(!r){r=rdPath(g,B,A,true);if(r){r.pts.reverse();dir='B liegt flussaufwärts von A'}}
    if(!r){r=rdPath(g,A,B,false);dir='Verbindung nicht in einer Fliessrichtung (z. B. über einen Zusammenfluss)'}
    if(!r)throw new Error('Zwischen A und B gibt es keine Verbindung über das Gewässernetz.');
    cur.res={...r,dir,down:dir.includes('abwärts')};
    [[cur.a,A.ll],[cur.b,B.ll]].forEach(([p,q])=>L.polyline([p,q],{color:'#fff',weight:1,dashArray:'3',interactive:false}).addTo(cur.layer));
    const line=L.polyline(r.pts,{color:'#2ee6d6',weight:5,opacity:.9,interactive:false}).addTo(cur.layer);map.fitBounds(line.getBounds().extend(cur.a).extend(cur.b),{padding:[60,60],maxZoom:16})}
  catch(e){if(rd!==cur)return;cur.err=e.message.startsWith('Kein')||e.message.startsWith('Zwischen')?e.message:'Gewässernetz nicht verfügbar: '+e.message}
  cur.step='done';rdRender();
  // Treibzeit je Abschnitt mit der Vorhersage (Issue #254), nur flussabwärts und mit eingetragenen Abschnitten
  if(cur.res&&cur.res.down&&feat('hydro'))api('hydro/along',{a:[cur.a.lat,cur.a.lng],b:[cur.b.lat,cur.b.lng]}).then(j=>{if(rd!==cur||!j.reaches||!j.reaches.length)return;cur.al=j.reaches;rdRender()}).catch(()=>{})}
// Zeile «Nach Abschnitten» und Legende je Art im Werkzeug Flussdistanz
function rdAlong(){const rs=rd&&rd.al;if(!rs)return['',''];const t0=rs.reduce((a,r)=>a+r.t0,0),t1=rs.reduce((a,r)=>a+r.t1,0),by={};
  rs.forEach(r=>{const k=r.kind in FLK?r.kind:'frei',b=by[k]||(by[k]={m:0,t0:0,t1:0});b.m+=r.len_m;b.t0+=r.t0;b.t1+=r.t1});
  const col=k=>k==='stau'?'#5fb8ff':FLK[k][1];
  return[`<tr><td><b>Nach Abschnitten</b> <span class="mut">(Vorhersage jetzt)</span></td><td><b>${t0===t1?durS(t0*60):durS(t0*60)+' – '+durS(t1*60)}</b></td></tr>`,
    `<div class="mut" style="font-size:.8rem;margin:.2rem 0">${Object.entries(by).map(([k,b])=>`<span style="color:${col(k)}">■</span> ${FLK[k][0]} ${fpKm(b.m)}: ${fpMin(b.t0,b.t1)}`).join(' · ')}</div>`]}
// Gewässernetz als Graph: Knoten-ID → {id, lat, lon, adj:[[Nachbar, Meter, 1 = in Fliessrichtung]]}; bereits geladenes Netz wiederverwenden, wenn es beide Punkte abdeckt
async function rdGraph(a,b){const m=Math.max(1500,a.distanceTo(b)*.3),la=m/111320,lo=m/(111320*Math.cos(a.lat*Math.PI/180));
  // Ausschnitt auf 0.01° (ca. 1 km) nach aussen runden, damit ähnliche Messungen dieselbe Abfrage stellen (Cache auf dem Server)
  const R=x=>Math.round(x*100)/100,bb=[Math.floor((Math.min(a.lat,b.lat)-la)*100)/100,Math.floor((Math.min(a.lng,b.lng)-lo)*100)/100,Math.ceil((Math.max(a.lat,b.lat)+la)*100)/100,Math.ceil((Math.max(a.lng,b.lng)+lo)*100)/100].map(R);
  if(rdNet&&rdNet.bb[0]<=bb[0]&&rdNet.bb[1]<=bb[1]&&rdNet.bb[2]>=bb[2]&&rdNet.bb[3]>=bb[3])return rdNet.g;
  const j=await overpassNet('overpass',{bbox:bb},'overpass/put');if(!j.elements)throw new Error('ungültige Antwort');
  const g=rdBuild(j);rdNet={bb,g};return g}
// Fliessgeschwindigkeit fürs Werkzeug: die des Einsatzes, sonst die zuletzt eingegebene (pro Gerät)
// Issue #182: feste Standorte mit Wirkung «Warnung» oder «begrenzt Suchgebiet», die der Weg passiert (Punkt ≤ 60 m vom Weg, Linie bzw. Rand eines Bereichs geschnitten)
function rdPass(r){if(r._pass)return r._pass;const fs=((st&&feat('place')&&st.places)||[]).filter(f=>placePropsOf(f).some(p=>p.effect!=='none')),P=r.pts.map(q=>({lat:q[0],lon:q[1]}));
  return r._pass=fs.filter(f=>{const sg=f.pts?stopCtx([f]).segs:null;for(let i=1;i<P.length;i++)if(segDist(P[i-1],P[i],f)<60||sg&&segHit(sg,P[i-1],P[i]))return true;return false})}
const rdFlow=()=>{const f=st&&st.incident&&st.incident.flow_ms;if(f)return f;try{return+localStorage.getItem('sw_rdflow')||''}catch(e){return''}};
function rdRender(){const box=$('#rdBox');if(!rd){box.hidden=true;return}box.hidden=false;const r=rd.res,x='<button id="rdX">Schliessen</button>',again='<button id="rdN">Neu messen</button>';
  box.innerHTML=rd.step==='a'?`<span><b>Flussdistanz:</b> Startpunkt A auf der Karte antippen</span>${x}`
    :rd.step==='b'?`<span><b>Flussdistanz:</b> Zielpunkt B auf der Karte antippen</span>${x}`
    :rd.step==='load'?`<span><b>Flussdistanz:</b> Gewässernetz wird geladen …</span>${x}`
    :rd.err?`<span><b>Flussdistanz:</b> ${esc(rd.err)}</span><div class="row">${again}${x}</div>`
    :`<div><b>Flussdistanz A → B: ${kmT(r.d)}</b> <span class="mut">(Luftlinie ${kmT(rd.air)})</span></div><div class="mut">${esc(r.dir)}${esc(fcs(rd.a.lat,rd.a.lng,' · A '))}${esc(fcs(rd.b.lat,rd.b.lng,' · B '))}</div>
      <table class="rdt"><tr><td><label>Fliessgeschwindigkeit <input id="rdV" type="number" step="0.1" min="0" value="${spdTo(rdFlow())}" aria-label="Fliessgeschwindigkeit in ${spdIn()}"> ${spdIn()}</label></td><td id="rdT0"></td></tr>${rdAlong()[0]}
      ${rdSpeeds().map(v=>`<tr><td>Fahrt mit ${esc(fmtKmh(v))}</td><td>${durS(r.d/(v/3.6))}</td></tr>`).join('')}</table>${rdAlong()[1]}
      ${rdPass(r).length?`<div class="mut" style="color:#ffb35c">⚠ Weg passiert: ${rdPass(r).map(f=>esc(f.name)+' ('+esc(placePropsOf(f).filter(p=>p.effect!=='none').map(p=>p.name).join(', '))+')').join(', ')}</div>`:''}
      ${r.down?'':`<div class="mut">${r.dir.includes('aufwärts')?'Treibzeit mit der Fliessgeschwindigkeit: von B nach A (flussabwärts).':'Keine durchgehende Fliessrichtung: Treibzeit nur als Richtwert.'}</div>`}<div class="row">${again}${x}</div>`;
  $('#rdX').onclick=rdClose;if($('#rdN'))$('#rdN').onclick=rdOpen;
  const v=$('#rdV');if(v){const upd=()=>{const f=spdFrom(v.value);$('#rdT0').textContent=f>0?durS(r.d/f)+` (${spdIn()==='km/h'?spdR(f,2)+' m/s':spdR(f*3.6,1)+' km/h'})`:'Fliessgeschwindigkeit eingeben'};
    v.oninput=()=>{upd();try{localStorage.setItem('sw_rdflow',String(spdFrom(v.value)||''))}catch(e){}};upd()}}
/* ---------- Rettlinge (Kartenknopf «Rettlinge») ---------- */
// mehrere Rettlinge mit Name und Beschreibung; alle im Einsatz markieren Standort (eigener oder auf der Karte gewählt) und «gerettet»
// Reihenfolge: vermisst (noch kein Standort) oben, dann Standort bekannt, gerettet zuletzt
/* ---------- Fahrzeuge mit BLE-Beacons (Issue #177) ---------- */
// st.veh vom Server (null = für diese Person nicht sichtbar bzw. Funktion aus). Erkennen kann nur die native App, die Web-App zeigt an und verlädt von Hand.
// Ketten (Verbund) als ein Marker (vehDraw in common.js); verladen/anhängen dürfen alle Teilnehmenden und die Einsatzleitung (can_link), ohne Einsatz die Verwaltung
let vehLayer=null,vehKey='';
const vehBtn=()=>!!(st&&st.veh&&(st.veh.list||[]).length); // Knopf «Fahrzeuge» ohne Einsatz
const vehL=()=>(st&&st.veh&&st.veh.list)||[],vehNow=()=>(st&&st.now)||Date.now()/1000,vehById=id=>vehL().find(v=>v.id===id);
const vehHang=c=>!!vehKind(st.veh,c).persons; // an einem Fahrzeug mit Personen «angehängt», sonst «verladen»
function vehCrew(v){return (v.crew||[]).map(u=>{const p=(st.participants||[]).find(x=>x.user_id===u);return p?p.name:null}).filter(Boolean)}
function vehInfo(v){const k=vehKind(st.veh,v),c=v.carrier_id!=null&&vehById(v.carrier_id);return [k.name,c?(vehHang(c)?'an «':'auf «')+c.name+'»':null,(v.inc?'gesehen ':'zuletzt gesehen ')+vehAgo(v.seen_at,vehNow()),vehBattTxt(v,vehNow())].filter(Boolean).join(' · ')}
// im Fahrzeug (Personen im Fahrzeug, Funktion vehp): Zeile für Liste und Personeninfo
function vehOf(p){const v=p&&p.veh_id!=null&&vehById(p.veh_id);return v?`<small>${vehKind(st.veh,v).sym} im Fahrzeug «${esc(v.name)}»</small>`:''}
// mögliche Träger für v (Art passt, nicht v selbst oder etwas, das v trägt), mit Belegung
function vehCarriers(v){const inV=c=>{let r=c,i=0;while(r&&r.carrier_id!=null&&i++<20){if(r.carrier_id===v.id)return true;r=vehById(r.carrier_id)}return false};
  return vehL().filter(c=>c.id!==v.id&&!inV(c)&&c.room&&c.room[v.kind_id]).map(c=>{const r=c.room[v.kind_id],t=c.room_all;return{c,r,full:(r.max!=null&&r.n>=r.max||t&&t.max!=null&&t.n>=t.max)&&v.carrier_id!==c.id}})}
function vehBtns(v){if(!st.veh.can_link)return'';const c=v.carrier_id!=null&&vehById(v.carrier_id);
  return (c?`<button data-vu="${v.id}">${vehHang(c)?'Abhängen':'Abladen'}</button>`:'')+(vehCarriers(v).length?`<button data-vl="${v.id}">${c?'Umladen …':'Verladen …'}</button>`:'')}
function vehPop(r,kids){const one=v=>{const cr=vehCrew(v);return `<div style="margin-top:.3rem"><b>${vehKind(st.veh,v).sym} ${esc(v.name)}</b><span class="t">${esc(vehInfo(v))}</span>${vehBad(v)?`<span class="t">${vehWarn(v)}</span>`:''}${v.descr?esc(v.descr)+'<br>':''}${cr.length?`<span class="t">An Bord: ${esc(cr.join(', '))}</span>`:''}${vehBtns(v)?`<div class="vbt">${vehBtns(v)}</div>`:''}</div>`};
  return `<div class="mmpop">${one(r)}${kids.map(one).join('')}<span class="t">${esc(fc(r.lat,r.lon)||'')}${r.acc!=null&&r.acc>50?' · Genauigkeit ca. '+Math.round(r.acc)+' m':''}</span>${navBtn(r.lat,r.lon,r.name,'Navigieren')}</div>`}
function drawVeh(){if(!vehLayer)return;const V=st&&st.veh,on=!!V&&vis('veh');
  const k=on?JSON.stringify([V.list.map(v=>[v.id,v.lat,v.lon,v.acc,v.carrier_id,v.seen_at,v.name,v.abbr,v.color,v.descr,(v.crew||[]).join(),v.batt,v.batt_mv,v.unready,v.unready_note,(v.defects||[]).join()]),V.can_link,feat('nav'),me&&me.coord_sys,Math.floor(vehNow()/60)]):'';
  if(k===vehKey)return;vehKey=k;vehDraw(vehLayer,on?V:null,vehNow(),vehPop)}
// Gruppe «Fahrzeuge» im Fenster «Einsatzkräfte»: Hinweise «Träger voll», Ketten mit eingerückten aufgenommenen Fahrzeugen
function vehFold(){const V=st&&st.veh;if(!V||!V.list.length)return'';const l=V.list,c=pplFold.has('veh');
  const row=(v,kid)=>{const cr=vehCrew(v);return `<div class="vehrow${kid?' kid':''}"><span class="s">${vehKind(V,v).sym}</span><div class="nm"><b>${esc(v.name)}</b><small>${esc(vehInfo(v))}</small>${vehBad(v)?`<small>${vehWarn(v)}</small>`:''}${cr.length?`<small>An Bord: ${esc(cr.join(', '))}</small>`:''}${!kid&&v.lat!=null&&fc(v.lat,v.lon)?`<small>${esc(fc(v.lat,v.lon))}</small>`:''}</div><div class="pa">${!kid&&v.lat!=null?`<button data-vc="${v.id}" title="Auf der Karte zentrieren" aria-label="${esc(v.name)} auf der Karte zentrieren">◎</button>${navBtn(v.lat,v.lon,v.name)}`:''}${vehBtns(v)}</div></div>`};
  const roots=l.filter(v=>v.carrier_id==null||!vehById(v.carrier_id)),hs=(V.hints||[]).map(h=>[vehById(h.id),vehById(h.carrier)]).filter(([a,b])=>a&&b);
  return `<button class="pfold" data-pf="veh" aria-expanded="${!c}"><span class="ar">${c?'▸':'▾'}</span>Fahrzeuge (${l.length})</button>`+(c?'':hs.map(([a,b])=>`<div class="vehhint">«${esc(a.name)}» fährt mit «${esc(b.name)}», dort ist aber kein Platz mehr. Bitte von Hand verladen.</div>`).join('')
    +roots.map(r=>row(r,false)+vehKids(l,r.id).map(x=>row(x,true)).join('')).join(''))}
function vehLink(id,carrier){return api(st&&st.incident?'incident/vehicle/link':'vehicle/link',{id,carrier}).then(()=>poll())}
function vehLoadDlg(id){const v=vehById(id);if(!v)return;const d=c=>v.lat!=null&&c.lat!=null?Math.round(L.latLng(v.lat,v.lon).distanceTo([c.lat,c.lon])):null,cs=vehCarriers(v).sort((a,b)=>(d(a.c)??1e9)-(d(b.c)??1e9));
  const km=m=>m==null?'':', '+(m<1000?m+' m':(m/1000).toFixed(1)+' km');
  dlg(`«${v.name}» verladen bzw. anhängen`,`<label class="mut">Auf bzw. an<select id="vlC">${cs.map(({c,r,full})=>`<option value="${c.id}" ${full?'disabled':''} ${c.id===v.carrier_id?'selected':''}>${esc(c.name)} (${esc(vehKind(st.veh,c).name)}${r.max!=null?`, ${r.n} von ${r.max} belegt`:''}${km(d(c))})${full?' – voll':''}</option>`).join('')}</select></label>`,
    async x=>{await vehLink(id,+x.querySelector('#vlC').value)},'Übernehmen')}
document.addEventListener('click',e=>{const b=e.target.closest('[data-vl],[data-vu],[data-vc]');if(!b)return;const d=b.dataset;
  if(d.vl)return vehLoadDlg(+d.vl);
  if(d.vu)return vehLink(+d.vu,null).catch(fail);
  const v=vehById(+d.vc);if(v&&v.lat!=null){stopFollow();if(!vis('veh'))setVis(['veh'],true);map.panTo([v.lat,v.lon]);if(narrow())togglePanel('people',false)}});
// Profil: Fahrzeuge ausserhalb von Einsätzen melden (freiwillig, me.beacon); nur wenn die Verwaltung es erlaubt (beacon_cfg.home)
function vehPrefs(){const c=me.beacon_cfg;if(!c||!c.home)return'';
  return `<div class="pcard"><h4>Fahrzeuge</h4><label class="row" style="align-items:center;margin:0"><input type="checkbox" id="vehB" ${me.beacon?'checked':''}><span>Fahrzeuge auch ausserhalb von Einsätzen melden</span></label><div class="mut">Die native App erkennt die Beacons in den Fahrzeugen und meldet den Standort des Fahrzeugs, auch ohne laufenden Einsatz, höchstens alle ${c.home_min} min und ohne deinen Namen. Das braucht wenig Akku (das Betriebssystem sucht die Beacons selbst). Im Einsatz meldet die App die Fahrzeuge immer, solange du den Standort teilst. Im Browser gibt es kein Erkennen.</div></div>`}
function vehBindPrefs(){const b=$('#vehB');if(b)b.onchange=e=>{const v=e.target.checked?1:0;e.target.blur();api('me/settings',{beacon:v}).then(()=>{me.beacon=v;prefsHtml=''}).catch(x=>{e.target.checked=!v;fail(x)})}}
let resLayer=null,resKey='';const resMore=new Set();
// zugeklappte Gruppen (Vermisst, Standort bekannt, Gerettet) im Fenster «Rettlinge», pro Gerät gemerkt (localStorage sw_resfold)
const resFold=(()=>{try{return new Set(JSON.parse(localStorage.getItem('sw_resfold')||'[]'))}catch(e){return new Set()}})();
function setResFold(k){resFold.has(k)?resFold.delete(k):resFold.add(k);try{localStorage.setItem('sw_resfold',JSON.stringify([...resFold]))}catch(e){}renderRes()}
const canRes=()=>!!(st&&st.incident&&(st.can_manage||(st.me&&!st.me.left_at&&st.me.mode!=='declined')));
const resSt=r=>r.rescued_at?'ok':r.lat!=null?'loc':'miss',RES_ST={miss:'Vermisst',loc:'Standort bekannt',ok:'Gerettet'};
// PLS eines Rettlings: eigener oder der des Einsatzes (Issue #24)
const resPls=r=>r.pls_lat!=null?'Eigener PLS'+fcs(r.pls_lat,r.pls_lon)+' · Drift ab '+fmtDT(r.pls_at):st.incident.lat!=null?'PLS des Einsatzes':'Kein PLS';
const resInfo=r=>(r.rescued_at?`Gerettet ${fmtT(r.rescued_at)} · ${r.rescued_name||''}`:r.lat!=null?`Standort ${ago(r.loc_at)} · ${r.loc_name||''}`:'Noch kein Standort')+fcs(r.lat,r.lon);
function drawRes(){if(!resLayer)return;const rs=(vis('res')&&st&&st.incident&&st.rescuees||[]).filter(r=>r.lat!=null),k=JSON.stringify(rs.map(r=>[r.id,r.name,r.descr,r.lat,r.lon,r.loc_at,r.rescued_at]))+canRes()+feat('nav');if(k===resKey)return;resKey=k;resLayer.clearLayers();
  rs.forEach(r=>{const ok=!!r.rescued_at;L.marker([r.lat,r.lon],{icon:L.divIcon({className:'',html:`<div class="rsk${ok?' ok':''}">${ok?'✓':'R'}</div>`,iconSize:[32,32],iconAnchor:[16,16]}),zIndexOffset:ok?950:1100})
    .bindTooltip(esc(r.name),{permanent:true,direction:'right',className:'poilbl',offset:[14,0]})
    .bindPopup(`<div class="mmpop"><b>${esc(r.name)}</b><span class="t">${RES_ST[resSt(r)]} · ${esc(resInfo(r))}</span>${r.descr?esc(r.descr):''}${navBtn(r.lat,r.lon,r.name,'Navigieren')}${canRes()?`<br><button data-rr="${r.id}" data-v="${ok?0:1}">${ok?'«Gerettet» zurücknehmen':'Gerettet'}</button>`:''}</div>`).addTo(resLayer)})}
function renderRes(){const o=$('#res');if(!o)return;const on=panel==='res'&&!!(st&&st.incident),rs=(st&&st.incident&&st.rescuees)||[];o.hidden=!on;$('#bRes').setAttribute('aria-expanded',on);
  const open=rs.filter(r=>!r.rescued_at).length,c=$('#resCnt');c.hidden=!open;c.textContent=open;updFold();
  if(!on)return;const can=canRes(),own=can&&st.me&&!st.me.left_at&&shares(st.me.mode);
  // Knöpfe (Issue #85): eine Zeile mit den Hauptaktionen, Seltenes unter «⋯» (aufgeklappt pro Rettling in resMore)
  const row=r=>{const s=resSt(r),more=can&&resMore.has(r.id);return `<div class="rs${s==='ok'?' done':''}"><div class="hd"><b>${esc(r.name)}</b><span class="st ${s}">${RES_ST[s]}</span></div>${r.descr?`<div class="ds">${esc(r.descr)}</div>`:''}<small>${esc(resInfo(r))}</small><small>${esc(resPls(r))}</small><div class="bt">`
    +(can&&s!=='ok'?`<button data-rf="${r.id}" title="${own?'Fundort = mein Standort oder auf der Karte wählen':'Fundort auf der Karte antippen'}">📍 Fundort</button><button class="pri" data-rr="${r.id}" data-v="1">Gerettet</button>`:'')+(can&&s==='ok'?`<button data-rr="${r.id}" data-v="0">Zurücknehmen</button>`:'')
    +(s==='miss'&&feat('area')&&resPart(r)?`<button data-rsa="${r.id}" title="Suchgebiet dieses Rettlings anzeigen">Suchgebiet</button>`:'')+(r.lat!=null?`<button data-rg="${r.id}" title="Auf der Karte zeigen">Zeigen</button>`:'')+(s==='ok'?'':r.lat!=null?navBtn(r.lat,r.lon,r.name,'Navigieren'):navBtn(r.pls_lat??st.incident.lat,r.pls_lon??st.incident.lon,'PLS «'+r.name+'»','Zum PLS'))
    +(can?`<button class="mo" data-rm="${r.id}" aria-expanded="${more}" aria-label="Weitere Aktionen für ${esc(r.name)}" title="Weitere Aktionen">⋯</button>`:'')+'</div>'
    +(more?`<div class="bt">${r.lat!=null&&s!=='ok'?`<button data-rc="${r.id}" title="Fundort entfernen, der Rettling gilt wieder als vermisst">Fundort zurücksetzen</button>`:''}<button data-rpls="${r.id}" title="Ort und Zeitpunkt, an dem der Rettling zuletzt gesehen wurde (PLS), auf der Karte setzen">PLS setzen</button><button data-re="${r.id}" title="Name, Beschreibung und PLS ändern">✎ Bearbeiten</button>${st.can_manage?`<button data-rd="${r.id}" title="Für alle entfernen">✕ Entfernen</button>`:''}</div>`:'')+'</div>'};
  $('#resList').innerHTML=['miss','loc','ok'].map(s=>{const l=rs.filter(r=>resSt(r)===s),c=resFold.has(s);return l.length?`<button class="pfold" data-rfo="${s}" aria-expanded="${!c}"><span class="ar">${c?'▸':'▾'}</span>${RES_ST[s]} (${l.length})</button>`+(c?'':l.map(row).join('')):''}).join('')
    ||`<div class="mut" style="padding:.6rem 0">Noch keine Rettlinge erfasst.</div>`;
  $('#resForm').hidden=!can}
// Erfassen/Bearbeiten: PLS des Einsatzes übernehmen oder eigener PLS (Ort über «PLS»/auf der Karte, Zeitpunkt hier änderbar)
function editRes(id){const r=((st&&st.rescuees)||[]).find(x=>x.id===id)||{name:'',descr:'',pls_lat:null},i=st.incident,own=r.pls_lat!=null;
  const plsH=own?`<label class="mut">Eigener PLS${esc(fcs(r.pls_lat,r.pls_lon,' · '))}, Drift ab<input id="rsT" type="datetime-local" value="${dtLocal(r.pls_at)}"></label><label class="row" style="align-items:center"><input type="checkbox" id="rsI" style="flex:0 0 auto"> <span>Stattdessen den PLS des Einsatzes übernehmen</span></label>`
    :`<div class="mut">PLS: ${i.lat!=null?'der des Einsatzes'+esc(fcs(i.lat,i.lon,' (',')'))+', Drift ab '+fmtDT(i.pls_at):'noch keiner (der Einsatz hat keinen PLS)'}</div><label class="row" style="align-items:center"><input type="checkbox" id="rsP" style="flex:0 0 auto" ${i.lat==null?'checked':''}> <span>${id?'Eigenen PLS auf der Karte setzen':'Danach eigenen PLS auf der Karte setzen'}</span></label>`;
  dlg(id?'Rettling bearbeiten':'Rettling erfassen',`<label class="mut">Name<input id="rsN" maxlength="80" placeholder="leer = Unbekannter Rettling" value="${esc(r.name)}"></label><label class="mut">Beschreibung (Merkmale, Kleidung, Alter …)<textarea id="rsD" rows="4" maxlength="1000">${esc(r.descr||'')}</textarea></label>${plsH}`,
    async d=>{const name=$('#rsN',d).value.trim(),descr=$('#rsD',d).value;const body={id:id||undefined,name,descr}; // ohne Namen vergibt der Server «Unbekannter Rettling» (Issue #86)
      if(own)body.pls=$('#rsI',d).checked?null:{lat:r.pls_lat,lon:r.pls_lon,at:dtTs($('#rsT',d).value)||r.pls_at};
      const pick=!own&&$('#rsP',d).checked,res=await api('incident/rescuee/save',body);togglePanel('res',true);await poll();
      if(pick)setTimeout(()=>resPlsPick(res.id,(resOf(res.id)||{}).name||name,descr),0)})}
// Fundort melden: mit geteiltem Standort Auswahl «Mein Standort» oder Karte, sonst direkt auf der Karte
function resFound(r){const pick=()=>pickPoint(`Tippe auf die Karte, um den Fundort von «${r.name}» zu setzen.`).then(q=>api('incident/rescuee/locate',{id:r.id,lat:q.lat,lon:q.lng})).then(()=>{togglePanel('res',true);poll()}).catch(fail);
  if(!(st.me&&!st.me.left_at&&shares(st.me.mode)))return pick();
  const d=dlg(`Fundort von «${r.name}»`,`<div class="mut">Wo wurde der Rettling gefunden?</div><button data-pk>Auf der Karte wählen</button>`,()=>api('incident/rescuee/locate',{id:r.id,own:1}).then(poll),'📍 Mein Standort');
  $('[data-pk]',d).onclick=()=>{d.remove();pick()}}
// Eigener PLS eines Rettlings: Punkt auf der Karte, danach Zeitpunkt (Standard: der des bisherigen PLS)
function resPlsPick(id,name,descr){const r=resOf(id),at=r&&r.pls_lat!=null?r.pls_at:st.incident.pls_at;
  plsPick(`PLS von «${name}»`,at,(lat,lon,t)=>api('incident/rescuee/save',{id,name,descr,pls:{lat,lon,at:t}}).then(()=>togglePanel('res',true)))}
// PLS wählen: Punkt antippen, dann Zeitpunkt bestätigen; save(lat, lon, at)
function plsPick(what,at,save){pickPoint(`Tippe auf die Karte, um den ${what} zu setzen.`).then(q=>
  dlg(what,`<div class="mut">${esc(fc(q.lat,q.lng)||'')}</div><label class="mut">Zeitpunkt (Beginn der Drift)<input id="plT" type="datetime-local" value="${dtLocal(at||st.now)}"></label><div class="mut">Ab diesem Zeitpunkt wird die Driftdistanz mit der Fliessgeschwindigkeit berechnet.</div>`,
    async d=>{const t=dtTs($('#plT',d).value);if(!t)throw new Error('Bitte einen Zeitpunkt eingeben.');await save(+q.lat.toFixed(7),+q.lng.toFixed(7),t);poll()})).catch(fail)}
const dtLocal=ts=>new Date(ts*1000-new Date().getTimezoneOffset()*60000).toISOString().slice(0,16),dtTs=v=>Math.floor(new Date(v).getTime()/1000)||0;
// iOS ignoriert user-scalable=no: Zoom der Seite per Zwei-Finger-Geste unterdrücken (Leaflet zoomt die Karte über touchstart/touchmove, nicht über gesture*)
['gesturestart','gesturechange'].forEach(t=>document.addEventListener(t,e=>e.preventDefault(),{passive:false}));
const resOf=id=>((st&&st.rescuees)||[]).find(x=>x.id===id);
document.addEventListener('click',async e=>{const g=e.target.closest('[data-rfo]');if(g)return setResFold(g.dataset.rfo);const b=e.target.closest('[data-rf],[data-rm],[data-rc],[data-rr],[data-rg],[data-re],[data-rd],[data-rpls],[data-rsa]');if(!b)return;const d=b.dataset,id=+(d.rf||d.rm||d.rc||d.rr||d.rg||d.re||d.rd||d.rpls||d.rsa),r=resOf(id);
  if(d.re!==undefined)return editRes(id);if(!r)return;
  if(d.rm){resMore.has(id)?resMore.delete(id):resMore.add(id);return renderRes()}
  if(d.rf)return resFound(r);
  if(d.rc){if(!await ask(`Fundort von «${r.name}» zurücksetzen? Der Rettling gilt dann wieder als vermisst.`))return;return api('incident/rescuee/locate',{id,clear:1}).then(poll).catch(fail)}
  if(d.rpls)return resPlsPick(id,r.name,r.descr||'');
  if(d.rsa){fitArea(resPart(r));if(narrow())togglePanel('res',false);return}
  if(d.rg){stopFollow();map.panTo([r.lat,r.lon]);if(narrow())togglePanel('res',false);return}
  if(d.rr){const v=+d.v;if(!await ask(v?`«${r.name}» als gerettet melden?`:`«Gerettet» bei «${r.name}» zurücknehmen?`))return;return api('incident/rescuee/rescued',{id,rescued:v}).then(()=>{map.closePopup();poll()}).catch(fail)}
  if(d.rd&&await ask(`Rettling «${r.name}» für alle entfernen?`))api('incident/rescuee/remove',{id}).then(poll).catch(fail)});
function bindMarks(){
  document.querySelectorAll('#sheet [data-kick]').forEach(x=>x.onclick=async()=>{const n=x.dataset.n;await ask(n+' aus dem Einsatz entfernen?')&&api('incident/kick',{user_id:+x.dataset.kick}).then(poll).catch(fail)});
  document.querySelectorAll('#sheet [data-mr]').forEach(x=>x.onclick=()=>api('incident/mark/remove',{id:+x.dataset.mr}).then(poll).catch(fail));
  // Einsatzleitung: Spezialrolle einer Einsatzkraft umstellen
  document.querySelectorAll('#sheet [data-rset]').forEach(x=>x.onchange=()=>{x.blur();api('incident/role/set',{user_id:+x.dataset.rset,role_id:+x.value||null}).then(poll).catch(e=>{fail(e);poll()})})}
