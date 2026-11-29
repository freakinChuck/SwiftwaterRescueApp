// Einsatz-App: Helikopter, Pegel & Abfluss, Fliessgeschwindigkeit (Issue #73, #125, #254). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Helikopter (Issue #73) ---------- */
// Daten über incident/air (Server mit Cache und Relevanzzone), höchstens alle 3.5 s und nur, wenn die Kategorie eingeblendet ist; Anzeige mit airSync (common.js).
// st.air: für diese Person freigegeben (Verwaltung → Helikopter); nicht in Kamerafokus und Auto-Übersicht (sie bewegen sich zu schnell)
let airLayer=null,airData=null,airBusy=false,airLast=0;
// Ohne Einsatz (Issue #130): st.air_home = Umkreis um die festen Standorte eingestellt (Verwaltung → Helikopter), Daten über air/home
const airOn=()=>!!(st&&(st.incident?st.air:st.air_home)); // st.air: Hauptschalter, Schalter des Einsatzes und Sichtbarkeit für diese Person (Server)
let airMode='';
function airPoll(){const md=st&&st.incident?'inc':'home';if(md!==airMode){airMode=md;airData=null;airLast=0;drawAir()} // Einsatz beginnt oder endet: alte Lage verwerfen
  if(!airOn()||!vis('air')){if(airData){airData=null;drawAir()}return}if(airBusy||Date.now()-airLast<3500)return;airBusy=true;airLast=Date.now();
  api(md==='inc'?'incident/air':'air/home').then(d=>{if(airMode===md)airData=d}).catch(e=>{if(airMode===md)airData={air:[],err:e instanceof TypeError?'Keine Verbindung zum Server':e.message}}).finally(()=>{airBusy=false;drawAir()})}
function drawAir(){if(!airLayer)return;const on=airOn()&&vis('air')&&airData;airSync(map,airLayer,on?airData.air||[]:[],on?airData.now:0,fc);airAttr(map,on?airData:null);const i=$('#airInfo');if(i)i.innerHTML=airInfo()}
function airInfo(){if(!vis('air'))return'Helikopter ausgeblendet.';const d=airData;if(!d)return'Luftlage wird geladen …';if(d.err)return'⚠ '+esc(d.err);if(d.info)return esc(d.info);
  const n=(d.air||[]).length;return`Helikopter: ${n?n+' im Umkreis':'keine im Umkreis'} von ${d.radius_km} km um ${st&&st.incident?'Einsatz und Suchgebiet':'die festen Standorte'}${d.src?' · Quelle '+esc(d.src.name):''}${d.at?' · Stand '+fmtT(d.at):''}. Tief fliegende Helikopter können fehlen.`}
/* ---------- Pegel & Abfluss (Issue #125) ---------- */
// Messstationen des BAFU: die des Einsatzes (st.hydro, zu Beginn und am Ende erfasst) und die persönlichen (me.hydro, im Profil gewählt).
// Aktuelle Werte über hydro (Server mit Cache), höchstens alle 5 Minuten und sofort, wenn sich die Stationen ändern. Karte: Kategorie hydro in VIEW.
let hyFlowOk=false,hyData={},hyAt=0,hyErr=null,hyKey='',hyBusy=false,hyLayer=null,hyLayerKey='',hyAll=null;
const hyMine=()=>(me&&me.hydro)||[],hyInc=()=>(st&&st.incident&&st.hydro)||[];
const hyIds=()=>[...new Set([...hyInc().map(r=>r.station),...hyMine()])];
const hyName=s=>(s.water?s.water+', ':'')+s.name;
const hyN=(x,d)=>x.toLocaleString(LOC,{minimumFractionDigits:d,maximumFractionDigits:d});
const hyVals=v=>[v.flow!=null&&hyN(v.flow,v.flow<1?3:v.flow<10?2:1)+' m³/s',v.height!=null&&hyN(v.height,2)+' m ü. M.',v.level!=null&&hyN(v.level,2)+' m',v.temp!=null&&hyN(v.temp,1)+' °C',v.danger!=null&&'Gefahrenstufe '+v.danger,v.cls&&v.cls].filter(Boolean).join(' · ')||'keine Messwerte';
const hyStation=i=>hyData[i]||hyInc().find(r=>r.station===i)||(hyAll||[]).find(s=>s.id===i);
const hyDist=i=>{const r=hyInc().find(x=>x.station===i&&x.dist!=null);return r?' · '+hyN(r.dist/1000,1)+' km vom PLS':''}; // Distanz zum nächsten PLS (bei der Erfassung)
function hyPoll(force){if(!feat('hydro'))return;const ids=hyIds(),k=ids.join();if(!ids.length){if(hyKey){hyKey='';hyData={};drawHydro()}return}
  if(hyBusy||(!force&&k===hyKey&&Date.now()-hyAt<3e5))return;hyBusy=true;
  api('hydro',{ids}).then(d=>{hyData={};d.stations.forEach(s=>hyData[s.id]=s);hyErr=d.err;return api('hydro/flow',{ids}).then(f=>{hyFlow=f.flow||{};hyFlowOk=true}).catch(()=>{})}).catch(e=>{hyErr=e instanceof TypeError?'Keine Verbindung zum Server':e.message})
    .finally(()=>{hyBusy=false;hyKey=k;hyAt=Date.now();drawHydro();renderHyd();if(!document.activeElement.matches('input,textarea,select'))draw()})}
// erfasste Werte des Einsatzes zu einer Station: «Beginn …», «Ende …»
const hyPh=i=>hyInc().filter(r=>r.station===i).map(r=>`<div class="hyph">${r.phase==='start'?'Beginn':'Ende'} (${fmtT(r.ts)}): ${esc(hyVals(r.v))}</div>`).join('');
const hyNow=i=>{const c=hyData[i];return c?esc(hyVals(c))+(c.at?' · Messung '+fmtT(c.at):''):hyErr?esc(hyErr):'Messwerte werden geladen …'};
function hyPop(i){const s=hyStation(i);return`<div class="mmpop hypop"><b>${esc(hyName(s))}</b><span class="t"><a href="https://www.hydrodaten.admin.ch/de/seen-und-fluesse/stationen-und-daten/${encodeURIComponent(i)}" target="_blank" rel="noopener">Messstation BAFU ${esc(i)}</a>${hyDist(i)}</span>Aktuell: ${hyNow(i)}${hyFq(i,1)}${hyFpPop(i)}${hyPh(i)}<div class="hyb">${hyKlBtn(i)}${navBtn(s.lat,s.lon,hyName(s),'Navigieren')}</div></div>`}
// Popup der Bezugsstation des Einsatzes: Diagramm und «Als Fliessgeschwindigkeit übernehmen»
function hyFpPop(i){const p=st&&st.incident&&st.flow_pred,f=hyFlow[i];if(!f&&!(p&&p.station===i))return'';const ip=p&&p.station===i;
  return(ip?`<div class="fsv">${fpSvg(p,st.incident.flow_ms)}</div><div style="color:#666;font-size:.75rem">${p.fc_at?'BAFU-Vorhersage '+fmtDT(p.fc_at)+' · ':''}Schätzung für treibende Personen</div>`:'')
    +(st&&st.incident&&st.can_flow&&f?`<div style="margin-top:.3rem"><button class="btn" data-fltake="${((f.d0+f.d1)/2).toFixed(1)}" data-src="${esc('Messstation '+hyName(hyStation(i)||{name:i}))}">Als Fliessgeschwindigkeit übernehmen</button></div>`:'')}
function drawHydro(){if(!hyLayer)return;const ids=feat('hydro')&&vis('hydro')?hyIds():[],mine=new Set(hyMine());
  const k=ids.map(i=>i+':'+(hyData[i]?hyData[i].at+'/'+hyData[i].danger:'')).join()+'|'+hyInc().length+feat('nav');if(k===hyLayerKey)return;hyLayerKey=k;hyLayer.clearLayers();
  ids.forEach(i=>{const s=hyStation(i);if(!s)return;L.marker([s.lat,s.lon],{icon:L.divIcon({className:'',html:`<div class="hyk${mine.has(i)?'':' inc'}${hyData[i]&&hyData[i].danger>1?' g'+Math.min(hyData[i].danger,5):''}" aria-hidden="true">💧</div>`,iconSize:[26,26],iconAnchor:[13,13]}),zIndexOffset:400})
    .bindTooltip(esc(hyName(s))+(hyData[i]&&hyData[i].flow!=null?' · '+hyN(hyData[i].flow,hyData[i].flow<10?2:1)+' m³/s':'')).bindPopup(()=>hyPop(i)).addTo(hyLayer)})}
// Karte im Menü: im Einsatz die Stationen beim PLS (Beginn/Ende/aktuell), dazu die persönlichen; ohne Einsatz nur die persönlichen
// Liste der Stationen, gemeinsam für die Karte im Menü und das Seitenfenster «Messstationen» (Issue #147)
function hyList(){const inc=st&&st.incident,ir=hyInc(),is=[...new Set(ir.map(r=>r.station))],mine=hyMine().filter(i=>!is.includes(i));
  const row=i=>{const s=hyStation(i);if(!s)return`<div class="hyli"><div><b>Station ${esc(i)}</b><div class="mut">${hyNow(i)}</div></div></div>`;return`<div class="hyli"><div><b>${esc(hyName(s))}</b>${hyDist(i)?` <span class="mut">${hyDist(i).slice(3)}</span>`:''}<div class="mut">${hyNow(i)}</div>${hyFq(i)||hyFlUp(i)}${hyPh(i)}</div><div class="hyb"><button data-hyz="${esc(i)}">Zeigen</button>${hyKlBtn(i)}${navBtn(s.lat,s.lon,hyName(s))}</div></div>`};
  const hasPls=inc&&(inc.lat!=null||(st.rescuees||[]).some(r=>r.pls_lat!=null));
  return (inc?hyRiseH()+`<h5>Beim PLS</h5>${is.length?is.map(row).join(''):`<div class="mut">${hasPls?'Noch keine Werte erfasst (keine Messstation im Umkreis oder BAFU nicht erreichbar, siehe Log).':'Werden erfasst, sobald ein PLS bekannt ist. Am Einsatzende folgen die Werte derselben Stationen.'}</div>`}<h5>Meine Messstationen</h5>`:'')
    +(mine.length?mine.map(row).join(''):`<div class="mut">${hyMine().length?'Stehen schon oben.':'Keine gewählt. Im Profil kannst du Messstationen wählen, die du hier und auf der Karte siehst.'}</div>`)}
// Warnung bei steigendem Pegel oder Abfluss (Issue #246): st.hydro_rise aus incident/state mit den Warnungen der letzten Stunde (neueste zuerst), den überwachten
// Stationen (up = flussaufwärts) und den Schwallbetrieben im Umkreis (feste Standorte mit der Wirkung «Schwallbetrieb»). Meldungen kommen als alerts, Push sendet der Server.
const hyRise=()=>st&&st.incident&&feat('hydro')&&st.hydro_rise||null;
function hydroChip(){const r=hyRise(),w=r&&r.warn||[];if(!w.length)return'';return`<span class="mchip hyc" title="${esc(w[0].b)}">🌊 ${esc(w[0].t)}${w.length>1?` +${w.length-1}`:''}</span>`}
function hyRiseH(){const r=hyRise();if(!r)return'';const w=r.warn||[],sg=r.surge||[],ws=r.st||[];
  return(w.length?`<div class="hywarn">${w.map(x=>`<div><b>🌊 ${esc(x.t)}</b> <span class="mut">${fmtT(x.at)}</span><div translate="no">${esc(x.b)}</div></div>`).join('')}</div>`:'')
    +(sg.length?`<div class="mut">🌊 Schwallbetrieb im Umkreis: ${sg.map(p=>`<span translate="no">${esc(p.name)}</span> (${hyN(p.dist/1000,1)} km)`).join(', ')}. Pegel und Abfluss können plötzlich steigen.</div>`:'')
    +(r.on&&ws.length?`<div class="mut" style="font-size:.75rem">Überwacht auf steigenden Pegel und Abfluss: ${ws.map(x=>`<span translate="no">${esc(x.name)}</span>${x.up?' (flussaufwärts)':''}`).join(', ')}</div>`:'')}
function hydroCard(){if(!feat('hydro'))return'';return mcard('Pegel &amp; Abfluss',hyList()
    +`<div class="mbtns"><button data-hyp>Messstationen wählen</button></div><div class="mut" style="font-size:.75rem">Quelle: BAFU (über api.existenz.ch bzw. hydrodaten.admin.ch). Werte ungeprüft. Gefahrenstufen 1–5 gemäss BAFU.</div>`)}
// Zeigen: Kategorie einblenden, Karte auf die Station; am Handy schliesst das Menü bzw. das Seitenfenster
function hyShow(i){const s=hyStation(i);if(!s)return;stopFollow();if(!vis('hydro'))setVis(['hydro'],true);if(innerWidth<760){toggleSheet(false);if(panel==='hyd')togglePanel('hyd',false)}map.setView([s.lat,s.lon],Math.max(map.getZoom(),13))}
// Seitenfenster mit Delegation (wird bei jeder Aktualisierung neu gefüllt), Menükarte direkt
function bindHydro(el,deleg){if(deleg){el.onclick=e=>{const b=e.target.closest('[data-hyz],[data-hyp]');if(!b)return;b.dataset.hyz?hyShow(b.dataset.hyz):(togglePanel('hyd',false),prefs(true))};return}
  el.querySelectorAll('[data-hyz]').forEach(b=>b.onclick=()=>hyShow(b.dataset.hyz));el.querySelectorAll('[data-hyp]').forEach(b=>b.onclick=()=>prefs(true))}
// Kartenknopf «Messstationen» (Issue #147): im Einsatz bei eingeschalteter Funktion, ohne Einsatz, sobald man eigene Messstationen hat
// Station ohne Geschwindigkeit: Hinweis (nur wenn die Werte geladen sind)
// Kennlinie mit Querprofil ansehen (flCurveOpen in common.js), nur wenn der Server eine hat; im Demo nicht
const hyKlBtn=i=>hyFlow[i]&&!DEMO?`<button data-hyk="${esc(i)}">Kennlinie</button>`:'';
document.addEventListener('click',e=>{const b=e.target.closest('[data-hyk]');if(b)flCurveOpen(b.dataset.hyk)});
const hyFlUp=i=>{return hyFlowOk&&!hyFlow[i]?'<div class="mut" style="font-size:.85rem">kein Querprofil, keine Geschwindigkeit</div>':''};
const hyBtn=()=>feat('hydro')&&!!(st&&st.incident||hyMine().length);
/* ---------- Fliessgeschwindigkeit an den Stationen (Issue #254) ---------- */
// st.flow_pred (flowIncPred im Server): Bezugsstation beim PLS mit Kennlinie v̄ = a·Q^m, Abfluss stündlich −12 h … +96 h (ser [[t, q, lo, hi]]),
// Driftspanne = Faktor f_lo … f_hi × Geschwindigkeit an der Oberfläche (v̄ ÷ surf), obere Grenze plus Zusatzmarge der Hauptströmung (mg %), Abschnitte bis Ende Suchgebiet (reaches), relevante Abweichung (warn), letzte Meldung (note).
// Nur Anzeige: «Übernehmen» setzt die Fliessgeschwindigkeit über incident/flow (mit src fürs Log), sonst ändert die App nichts.
const FLK={stau:['Stau','#1d7fd1','pool'],schwellen:['Schwellen','#ff8a3d','thr'],eng:['Engstelle','#c34fff','gorge'],frei:['frei','#35c27a','free']};
// Spannen und Werte in der Einheit der Person (spdU, Issue #259); Diagramm in km/h nur bei «km/h», sonst m/s
const f1=v=>hyN(v,1),fpR=d=>fmtSpdR(d[0],d[1]),fpK=()=>spdU()==='kmh'?3.6:1,fpU=()=>spdU()==='kmh'?'km/h':'m/s';
const fpV=(p,q)=>p.a*Math.pow(Math.max(q,0),p.m)/p.surf;
function fpDrift(p,q,lo,hi){return[p.f_lo*fpV(p,lo??q),p.f_hi*fpV(p,hi??q)*(1+(p.mg||0)/100),(p.f_lo+p.f_hi)/2*fpV(p,q)]}
function fpAt(p,h){const t=p.at+h*3600;let b=null;for(const x of p.ser)if(x[0]<=t+1800)b=x;return b&&[b[1],b[2]??b[1],b[3]??b[1]]}
const fpD=(p,h)=>{const x=fpAt(p,h);return x&&fpDrift(p,...x)};
const fpName=p=>(p.water?p.water+' – ':'')+p.name;
// Diagramm Driftspanne: gemessen weiss, Vorhersage blau mit Spanne, eingestellte Geschwindigkeit gelb gestrichelt
function fpSvg(p,set){const K=fpK(),X=h=>66+h*8/3,pts=p.ser.map(x=>{const h=(x[0]-p.at)/3600,d=fpDrift(p,x[1],x[2],x[3]).map(v=>v*K);return[h,d]}).filter(x=>x[0]>=-12&&x[0]<=96);if(pts.length<2)return'';if(set)set*=K;
  let lo=Math.min(...pts.map(x=>x[1][0])),hi=Math.max(...pts.map(x=>x[1][1]));if(set){lo=Math.min(lo,set);hi=Math.max(hi,set)}const pad=(hi-lo)*.08||.1;lo-=pad;hi+=pad;
  const Y=v=>128-(v-lo)/(hi-lo)*118,st=[.1,.2,.25,.4,.5,1,2,5].find(s=>(hi-lo)/s<=4)||5,g=[];for(let v=Math.ceil(lo/st)*st;v<=hi;v+=st)g.push(v);
  const c='#8fb0bd',fut=pts.filter(x=>x[0]>=0),past=pts.filter(x=>x[0]<=0),pl=a=>a.map((x,j)=>(j?'L':'M')+X(x[0]).toFixed(1)+','+Y(x[1][2]).toFixed(1)).join(' ');
  return`<svg viewBox="0 0 330 150" width="100%" xmlns="http://www.w3.org/2000/svg" style="font:10px system-ui;display:block" role="img" aria-label="Driftspanne in ${fpU()}, 12 Stunden zurück bis 4 Tage voraus">`
    +g.map(v=>`<line x1="34" x2="322" y1="${Y(v).toFixed(1)}" y2="${Y(v).toFixed(1)}" stroke="#2c4f60"/><text x="30" y="${(Y(v)+3).toFixed(1)}" fill="${c}" text-anchor="end">${f1(v)}</text>`).join('')
    +[[-12,'−12 h'],[0,'jetzt'],[24,'+1 T'],[48,'+2 T'],[72,'+3 T'],[96,'+4 T']].map(([h,t])=>`<text x="${X(h)}" y="144" fill="${c}" text-anchor="middle">${t}</text>`).join('')
    +`<line x1="66" x2="66" y1="10" y2="128" stroke="${c}" stroke-dasharray="2 2"/>`
    +(fut.length>1?`<polygon points="${fut.map(x=>X(x[0]).toFixed(1)+','+Y(x[1][1]).toFixed(1)).concat(fut.slice().reverse().map(x=>X(x[0]).toFixed(1)+','+Y(x[1][0]).toFixed(1))).join(' ')}" fill="#1d7fd1" opacity=".22"/>`:'')
    +(past.length>1?`<path d="${pl(past)}" fill="none" stroke="#eaf3f6" stroke-width="2"/>`:'')+(fut.length>1?`<path d="${pl(fut)}" fill="none" stroke="#5fb8ff" stroke-width="2"/>`:'')
    +(set?`<line x1="34" x2="322" y1="${Y(set).toFixed(1)}" y2="${Y(set).toFixed(1)}" stroke="#ffd23f" stroke-dasharray="5 3"/><text x="320" y="${(Y(set)-3).toFixed(1)}" fill="#ffd23f" text-anchor="end">eingestellt ${f1(set)} ${fpU()}</text>`:'')
    +`<text x="36" y="18" fill="${c}">${fpU()}</text></svg>`}
const fpRel=p=>p.rel==='luft'?hyN(p.dist/1000,1)+' km vom PLS (Luftlinie)':hyN(p.dist/1000,1)+' km '+p.rel+' des PLS';
const fpKm=m=>hyN(m/1000,1)+' km',fpMin=(a,b)=>a===b?a+' min':a+'–'+b+' min';
function fpReach(r){const k=FLK[r.kind]||FLK.frei;return`<div class="fsec"><div>${esc(r.name)}<span class="k ${k[2]}">${k[0]}</span><div class="mut">${fpKm(r.len_m)} · Treibzeit ${fpMin(r.t0,r.t1)}${r.va!=null?' · Suchgebiet '+fmtSpd(r.va):''}</div></div><b>${fpR([r.v0,r.v1])}</b></div>`}
// Inhalt der Karte «Fliessgeschwindigkeit» unter dem Eingabefeld
function flowPredHtml(i){const p=st.flow_pred;if(!p)return'';const set=i.flow_ms,d0=fpD(p,0)||fpDrift(p,p.q),w=p.warn,nm=fpName(p);
  const tab=[[3,'in 3 h'],[12,'in 12 h'],[24,'in 1 Tag'],[48,'in 2 Tagen']].map(([h,l])=>{const d=fpD(p,h);if(!d)return'';const up=set&&Math.abs(d[2]-set)>=set*.2;return`<div${up?' class="up"':''}>${l}<b>${fpR(d)}</b></div>`}).join('');
  return(w?`<div class="fpv w">⚠ <b>In ${w.h} h deutlich ${w.up?'schneller':'langsamer'}:</b> ${fpR([w.d0,w.d1])} statt eingestellt ${fmtSpd(set)} (Abfluss ${esc(p.name)} ${w.q>w.q0?'steigt':'sinkt'}${w.fc?' gemäss BAFU-Vorhersage':''} von ${w.q0} auf ${w.q} m³/s).</div>`:'')
    +`<div class="fpv"><div class="rw"><div><span class="mut">Vorschlag jetzt</span><div class="big">${fpR(d0)}</div><span class="mut">Abfluss ${Math.round(p.q)} m³/s</span></div><button class="pri" id="bFlTake" data-v="${f1(d0[2]).replace(',','.')}">Übernehmen ${fmtSpd(+f1(d0[2]).replace(',','.'))}</button></div>`
    +fpSvg(p,set)+`<div class="ftab">${tab}</div>`
    +`<div class="mut" style="font-size:.75rem">${esc(nm)} (${esc(p.station)}), ${fpRel(p)} · ${p.fc_at?'BAFU-Vorhersage (Median, Spanne Min.–Max.) · Stand '+fmtDT(p.fc_at):'Abfluss bleibt wie jetzt (keine BAFU-Vorhersage)'}${p.mg?` · obere Grenze mit +${p.mg} % für die Hauptströmung`:''}${p.src==='strickler'?' · ohne Querprofil, Schätzung ±30–50 %':''}</div></div>`
    +(p.reaches&&p.reaches.length?`<details ${flSecOpen?'open ':''}class="fpv fsecs" id="flSecs"><summary><b>Abschnitte bis Ende Suchgebiet</b> <span class="mut">(Schätzung)</span></summary>${p.reaches.map(fpReach).join('')}</details>`:'')}
let flSecOpen=(()=>{try{return localStorage.getItem('sw_flsec')!=='0'}catch(e){return true}})();
function flowPredBind(s){const b=s.querySelector('#bFlTake'),p=st&&st.flow_pred;if(b&&p)b.onclick=()=>api('incident/flow',{flow_ms:+b.dataset.v,src:'Vorschlag '+fpName(p)}).then(()=>{toast('Fliessgeschwindigkeit übernommen','ok');return poll()}).catch(fail);
  const d=s.querySelector('#flSecs');if(d)d.ontoggle=()=>{flSecOpen=d.open;try{localStorage.setItem('sw_flsec',d.open?'1':'0')}catch(e){}}}
// Geschwindigkeit je Abschnitt und Zuschlag fürs Suchgebiet (st.flow_area, flowAreaPub im Server). a.src (Feedback zu PR #257): st = aus den Messstationen
// (Grundgeschwindigkeit an der Bezugsstation, je Abschnitt mit seiner Station und seinem Faktor, keine Eingabe nötig), pt = daraus, an einer Punktmessung
// im selben Verhältnis angeglichen (a.k), man = von Hand bzw. ohne Station mit Kennlinie. Von Hand bzw. ohne Station ist die eingegebene Fliessgeschwindigkeit die
// Grundgeschwindigkeit (Faktor 1, gilt überall ausserhalb der Abschnitte, ohne Abschnitte also überall); je Abschnitt Grundgeschwindigkeit × Faktor
// (abschaltbar, Vorgabe in der Verwaltung), von Hand übersteuerbar. «An einem Punkt gemessen»: der Server rechnet die Grundgeschwindigkeit aus dem
// Faktor des Abschnitts an diesem Punkt zurück. Zuschlag (pct) verlängert die Driftdistanz des Suchgebiets.
const faRs=()=>(st&&st.flow_area&&st.flow_area.reaches)||[];
const faPost=(o,ok)=>api('incident/flow/area',o).then(()=>{if(ok)toast(ok,'ok');return poll()});
let faOpen=(()=>{try{return localStorage.getItem('sw_faopen')==='1'}catch(e){return false}})();
const faSt=()=>{const a=st&&st.flow_area;return!!(a&&(a.src==='st'||(a.src==='pt'&&a.k)))};
function flowAreaHtml(i){const a=st.flow_area;if(!a)return'';const rs=faRs(),pc=a.pct||0,pt=a.pt,ar=feat('area'),sv=faSt();let h='';
  if(sv)h+=`<div class="mrow"><div><div class="mut">Grundgeschwindigkeit</div><b>${esc(fmtSpd(i.flow_ms))}</b></div><button id="bFlMan">Von Hand setzen …</button></div>`
    +`<div class="mut" style="font-size:.8rem">Aus der Messstation ${esc(a.st.name)} (${hyN(a.st.q,1)} m³/s)${a.src==='pt'?', angeglichen an die Messung (× '+hyN(a.k,2)+')':''}${rs.length?'; die Abschnitte mit ihrer Station und ihrem Faktor, im Verhältnis zueinander':''}. Sie folgt dem Abfluss.</div>`;
  else h+=`<div class="mut" style="font-size:.8rem">${rs.length?'Gilt ausserhalb der Abschnitte; in den Abschnitten '+(a.auto?'mit ihrem Faktor':'ohne Faktor')+', sofern nicht von Hand gesetzt.':'Es sind keine Abschnitte eingerichtet: die Geschwindigkeit gilt für den ganzen Flusslauf.'}</div>`;
  if(pt)h+=`<div class="mut" style="font-size:.8rem">Gemessen ${fmtT(pt.at)}: ${esc(fmtSpd(pt.v))}${pt.rname?' im Abschnitt «'+esc(pt.rname)+'»'+(pt.k?'':' (Faktor '+hyN(pt.fac,2)+')'):''}${pt.k?' (Messstationen '+esc(fmtSpd(pt.vst))+')':''}${esc(fcs(pt.lat,pt.lon))}</div>`;
  h+=`<div class="mbtns"><button id="bFaPt">An einem Punkt gemessen …</button>${a.st&&a.src!=='st'?'<button id="bFaSt">Aus den Messstationen übernehmen</button>':''}${ar?`<button id="bFaPct">Zuschlag Suchgebiet: ${pc?(pc>0?'+':'')+pc+' %':'keiner'}${a.pct_own?'':' (Vorgabe)'}</button>`:''}</div>`;
  if(rs.length){const n=rs.filter(r=>r.o).length;
    h+=`<details class="fpv fsecs" id="faSecs"${faOpen?' open':''}><summary><b>Geschwindigkeit je Abschnitt</b> <span class="mut">(${rs.length}${n?', '+n+' von Hand':''})</span></summary>`
      +`<label class="ck"><input type="checkbox" id="faAuto"${a.auto?' checked':''}> Faktoren der Abschnitte anwenden${a.auto_own?'':' <span class="mut">(Vorgabe)</span>'}</label>`
      +rs.map(r=>{const k=FLK[r.kind]||FLK.frei;return`<div class="fsec fa"><div>${esc(r.name)}<span class="k ${k[2]}">${k[0]}</span><div class="mut">${r.o?'von Hand':(sv?'Messstation, ':'')+(a.auto?'Faktor '+hyN(r.fac,2):(sv?'ohne Faktor':'Grundgeschwindigkeit (Faktor '+hyN(r.fac,2)+' nicht angewendet)'))}</div></div><b>${r.v!=null?esc(fmtSpd(r.v)):'–'}</b><span class="bt"><button data-fao="${r.id}" aria-label="Geschwindigkeit im Abschnitt setzen">✎</button>${r.o?`<button data-far="${r.id}" aria-label="Zurücknehmen">↺</button>`:''}</span></div>`}).join('')
      +(n?'<div class="mbtns"><button id="bFaClr">Alle von Hand gesetzten zurücknehmen</button></div>':'')+'</details>'}
  return h}
function flowAreaBind(s){const a=st&&st.flow_area;if(!a)return;const q=x=>s.querySelector(x);
  const d=q('#faSecs');if(d)d.ontoggle=()=>{faOpen=d.open;try{localStorage.setItem('sw_faopen',d.open?'1':'0')}catch(e){}};
  const sb=q('#bFaSt');if(sb)sb.onclick=()=>faPost({st:1},'Aus den Messstationen übernommen').catch(fail);
  const mb=q('#bFlMan');if(mb)mb.onclick=()=>dlg('Grundgeschwindigkeit von Hand',`<div class="mut">Ersetzt den Wert aus den Messstationen, bis du ihn wieder aus den Messstationen übernimmst. Für eine Messung im Wasser besser «An einem Punkt gemessen …».</div><label>Fliessgeschwindigkeit (${spdIn()})<input id="faH" type="number" step="0.1" min="0" value="${spdTo(st.incident.flow_ms)}"></label>`,
    async dd=>{const v=spdFrom(dd.querySelector('#faH').value);if(!(v>0))throw new Error('Fliessgeschwindigkeit eingeben');await api('incident/flow',{flow_ms:v});await poll()},'Setzen');
  const au=q('#faAuto');if(au)au.onchange=()=>faPost({auto:au.checked?1:0}).catch(fail);
  const c=q('#bFaClr');if(c)c.onclick=async()=>{if(!await ask('Alle von Hand gesetzten Geschwindigkeiten zurücknehmen?\n\nDie Abschnitte gelten danach wieder mit Grundgeschwindigkeit und Faktor.'))return;faPost({ovr_clear:1},'Zurückgenommen').catch(fail)};
  s.querySelectorAll('[data-far]').forEach(b=>b.onclick=()=>faPost({ovr:{[b.dataset.far]:null}}).catch(fail));
  s.querySelectorAll('[data-fao]').forEach(b=>b.onclick=()=>{const r=faRs().find(x=>String(x.id)===b.dataset.fao);if(!r)return;
    dlg('Geschwindigkeit im Abschnitt',`<div class="mut">«${esc(r.name)}» – gilt statt Grundgeschwindigkeit × Faktor, bis sie zurückgenommen wird. Leer = zurücknehmen.</div><label>Fliessgeschwindigkeit (${spdIn()})<input id="faV" type="number" step="0.1" min="0" value="${r.o?spdTo(r.v):''}"></label>`,
      async dd=>{const v=dd.querySelector('#faV').value.trim();await faPost({ovr:{[r.id]:v===''?null:spdFrom(v)}},'Gespeichert')})});
  const pc=q('#bFaPct');if(pc)pc.onclick=()=>dlg('Zuschlag Suchgebiet',`<div class="mut">Verlängert die Driftdistanz des Suchgebiets, z. B. +20 % als Sicherheitsreserve. Leer = Vorgabe der Verwaltung (${a.pct_def>0?'+':''}${a.pct_def} %).</div><label>Zuschlag in %<input id="faP" type="number" step="5" min="-50" max="200" value="${a.pct_own?a.pct:''}"></label>`,
    async dd=>{const v=dd.querySelector('#faP').value.trim();await faPost({pct:v===''?'':+v},'Gespeichert')});
  const pt=q('#bFaPt');if(pt)pt.onclick=async()=>{const ll=await pickPoint('Punkt der Messung antippen');if(!ll)return;
    dlg('Gemessene Fliessgeschwindigkeit',`<div class="mut">An diesem Punkt gemessen (z. B. mit einem Treibkörper). ${faSt()?'Alle Geschwindigkeiten aus den Messstationen werden im selben Verhältnis angeglichen.':faRs().length?'Die App rechnet daraus mit dem Faktor des Abschnitts die Grundgeschwindigkeit für die übrigen Bereiche zurück.':'Sie gilt für den ganzen Flusslauf.'}</div><label>Fliessgeschwindigkeit (${spdIn()})<input id="faM" type="number" step="0.1" min="0"></label>`,
      async dd=>{const v=spdFrom(dd.querySelector('#faM').value);if(!(v>0))throw new Error('Fliessgeschwindigkeit eingeben');await faPost({pt:{lat:ll.lat,lon:ll.lng,v}},faSt()?'Angeglichen':'Grundgeschwindigkeit gesetzt')},'Übernehmen')}}
// Meldung in der offenen App (gleicher Schlüssel wie der Push h:<Meldung>), nur an die Empfänger des Servers, nicht älter als 1 h
function flowNote(){const n=st&&st.incident&&st.flow_pred&&st.flow_pred.note;if(!n||!n.me||Date.now()/1000-n.at>3600)return;
  if(notify(n.title||'Fliessgeschwindigkeit',n.text+' Antippen zum Ansehen.','h:'+n.id,n.lvl||'normal')){const t=$('#toasts').lastElementChild;if(t)t.onclick=()=>{t.remove();menuTab='main';toggleSheet(true);draw();setTimeout(()=>{const f=$('#fl');if(f)f.closest('.mcard').scrollIntoView({block:'start'})},50)}}}
// Kartenebene «Fliessgeschwindigkeit je Abschnitt» (Kategorie flow in VIEW): Abschnitte bis Ende Suchgebiet in der Farbe der Art;
// mit «Ganzer Flusslauf» (flAll, sw_flall) zusätzlich alle Abschnitte der Verwaltung (hydro/reaches/map, neu geladen, wenn sich flow_map.v ändert), auch ohne Einsatz
let flLayer=null,flKey='',flAll=(()=>{try{return localStorage.getItem('sw_flall')==='1'}catch(e){return false}})(),flMap={v:null,list:[]},flMapBusy=false;
const flAllOn=()=>flAll&&feat('hydro')&&vis('flow')&&!!(st&&st.flow_map);
function flMapSync(){const m=st&&st.flow_map;if(!flAllOn()||!m||m.v===flMap.v||flMapBusy)return;flMapBusy=true;
  api('hydro/reaches/map').then(j=>{flMap={v:m.v,list:j.reaches||[]};flKey='';drawFlow()}).catch(()=>{}).finally(()=>{flMapBusy=false})}
function flAllSet(on){flAll=on;try{localStorage.setItem('sw_flall',on?'1':'0')}catch(e){}if(on&&!vis('flow'))setVis(['flow'],true);flKey='';flMapSync();drawFlow()}
function drawFlow(){if(!flLayer)return;flMapSync();const p=st&&st.incident&&st.flow_pred,rs=p&&feat('hydro')&&vis('flow')?p.reaches||[]:[],all=flAllOn()?flMap.list:[],
  k=rs.map(r=>r.id+':'+r.v0+'/'+r.v1).join()+'|'+(all.length?flMap.v:'');if(k===flKey)return;flKey=k;flLayer.clearLayers();
  all.forEach(r=>{const c=FLK[r.kind]||FLK.frei;L.polyline(r.pts,{color:c[1],weight:5,opacity:.8}).addTo(flLayer)
    .bindTooltip(`${r.arm&&!r.name.includes(r.arm)?esc(r.arm)+': ':''}${esc(r.name)} · ${c[0]} · Faktor ${hyN(r.fac,2)}${r.len_m?' · '+fpKm(r.len_m):''}`,{sticky:true})});
  rs.forEach(r=>{const c=FLK[r.kind]||FLK.frei;if(!r.pts||r.pts.length<2)return;L.polyline(r.pts.map(x=>[x[0],x[1]]),{color:c[1],weight:7,opacity:.95,interactive:false}).addTo(flLayer)
    .bindTooltip(`${c[0]} ${fpR([r.v0,r.v1])}`,{permanent:true,direction:'right',className:'mktt'})})}
// im Fenster «Ansicht» unter «Fliessgeschwindigkeit je Abschnitt»: «Ganzer Flusslauf» mit Legende der Farben
function viewFlowAll(){const l=$('#viewBox [data-vk="flow"]'),old=$('#vfAll');if(old)old.remove();if(!l||!(st&&st.flow_map))return;
  l.closest('label').insertAdjacentHTML('afterend',`<div id="vfAll" style="margin-left:1.5rem"><label><input type="checkbox" data-vfa="1" ${flAll?'checked':''}> Ganzer Flusslauf (alle ${st.flow_map.n} Abschnitte)</label><div class="mut" style="font-size:.8rem">${Object.values(FLK).map(c=>`<span style="color:${c[1]}">■</span> ${c[0]}`).join(' · ')}</div></div>`)}
// Popup und Fenster «Messstationen»: Geschwindigkeit an der Station (hydro/flow, mit den Messwerten nachgeladen)
let hyFlow={};
const hyFq=(i,pop)=>{const f=hyFlow[i];if(!f)return'';const h=f.h12,up=h&&(h[1]+h[0])/2>(f.d0+f.d1)/2*1.1;
  return pop?`<div class="fq">Fliessgeschwindigkeit: <b>${fpR([f.d0,f.d1])}</b><br><span style="color:#666">Mittel ${fmtSpd(f.v)} (${f.src==='prof'?'Querprofil'+(f.at?' '+esc(f.at):''):f.src==='manual'?'von Hand':'ohne Querprofil'})${h?' · in 12 h '+fpR(h)+(up?' ↑':''):''}</span></div>`
    :`<div style="font-size:.85rem;margin-top:.15rem">🌊 <b>${fpR([f.d0,f.d1])}</b>${h?` <span class="mut">· in 12 h <span${up?' style="color:#ffd23f"':''}>${fpR(h)}${up?' ↑':''}</span></span>`:''}</div>`};
document.addEventListener('click',e=>{const b=e.target.closest('[data-fltake]');if(!b)return;map.closePopup();api('incident/flow',{flow_ms:+b.dataset.fltake,src:b.dataset.src}).then(()=>{toast('Fliessgeschwindigkeit übernommen','ok');return poll()}).catch(fail)});
let hydHtml='';
function renderHyd(){const o=$('#hyd');if(!o)return;const on=panel==='hyd'&&hyBtn();o.hidden=!on;$('#bHyd').setAttribute('aria-expanded',on);if(!on)return;
  $('#hydShow').checked=vis('hydro');const h=hyList();if(h!==hydHtml){hydHtml=h;$('#hydList').innerHTML=h}}
// Profil: persönliche Messstationen (höchstens 20), Suche in allen Stationen des BAFU (einmal geladen, hyAll)
function hyPrefs(){if(!feat('hydro'))return'';const m=hyMine();
  return`<div class="pcard"><h4>Pegel &amp; Abfluss</h4><div class="mut">Messstationen des BAFU, die du im Menü und auf der Karte siehst (Kategorie «Messstationen» im Fenster «Ansicht»).</div>${m.map((i,k)=>{const s=hyStation(i);return`<div class="hyli"><div><b>${esc(s?hyName(s):'Station '+i)}</b><div class="mut">${hyNow(i)}</div></div><div class="hyb"><button data-hyu="${k}" ${k?'':'disabled'} aria-label="Nach oben">↑</button><button data-hyx="${esc(i)}" aria-label="Entfernen">✕</button></div></div>`}).join('')||'<div class="mut">Noch keine gewählt.</div>'}
    ${m.length<20?'<label class="mut">Messstation hinzufügen<input id="hyQ" placeholder="Ort, Gewässer oder Nummer" autocomplete="off"></label><div id="hyRes"></div>':''}</div>`}
function hySave(l){const old=hyMine();me.hydro=l;prefsHtml='';prefsDraw();api('me/settings',{hydro:l}).then(()=>hyPoll(true)).catch(x=>{me.hydro=old;prefsHtml='';prefsDraw();fail(x)})}
function hyBindPrefs(p){p.querySelectorAll('[data-hyx]').forEach(b=>b.onclick=()=>hySave(hyMine().filter(i=>i!==b.dataset.hyx)));
  p.querySelectorAll('[data-hyu]').forEach(b=>b.onclick=()=>{const l=[...hyMine()],k=+b.dataset.hyu;[l[k-1],l[k]]=[l[k],l[k-1]];hySave(l)});
  const q=$('#hyQ'),res=$('#hyRes');if(!q)return;
  const show=()=>{const t=q.value.trim().toLowerCase();if(!t){res.innerHTML='';return}if(!hyAll){res.innerHTML='<div class="mut">Stationen werden geladen …</div>';return}
    const m=new Set(hyMine()),l=hyAll.filter(s=>!m.has(s.id)&&(s.name+' '+s.water+' '+s.id).toLowerCase().includes(t)).slice(0,8);
    res.innerHTML=l.length?l.map(s=>`<button data-hya="${esc(s.id)}">+ ${esc(hyName(s))} <span class="mut">(${s.type==='lake'?'See':'Fluss'}${s.flow!=null?', '+hyN(s.flow,s.flow<10?2:1)+' m³/s':''})</span></button>`).join(''):'<div class="mut">Keine passende Station.</div>';
    res.querySelectorAll('[data-hya]').forEach(b=>b.onclick=()=>{q.value='';q.blur();hySave([...hyMine(),b.dataset.hya])})};
  q.oninput=show;q.onfocus=()=>{if(!hyAll)api('hydro',{}).then(d=>{hyAll=d.stations;show()}).catch(e=>{res.innerHTML='<div class="mut">'+esc(e.message)+'</div>'})}}
let msgLayer=null,msgLayerKey='';
const mmVisible=()=>{try{return localStorage.getItem('sw_msgmarks')!=='0'}catch(e){return true}};
function setMmVisible(v,apply){try{localStorage.setItem('sw_msgmarks',v?'1':'0')}catch(e){}const c=$('#mmShow');if(c)c.checked=v;const c2=$('#viewBox [data-vk="mm"]');if(c2)c2.checked=v;if(apply&&msgLayer)v?msgLayer.addTo(map):map.removeLayer(msgLayer)}
const canUnmark=x=>x.from_user==me.id||!!(st&&st.can_manage); // sendende Person oder Einsatzleitung (Server prüft)
// Kartenmarkierungen der Nachrichten: nur neu zeichnen, wenn sich die Menge ändert (ein offenes Popup bleibt offen)
function drawMsgMarks(){if(!msgLayer)return;const mm=(st&&st.incident&&st.msg_marks)||[],k=mm.map(x=>x.id).join()+'|'+!!(st&&st.can_manage)+feat('nav');if(k===msgLayerKey)return;msgLayerKey=k;msgLayer.clearLayers();
  mm.forEach(x=>L.marker([x.lat,x.lon],{icon:L.divIcon({className:'',html:'<div class="mmk">✉</div>',iconSize:[30,30],iconAnchor:[2,32]}),zIndexOffset:900})
    .bindTooltip(esc(x.from_name)+': '+esc(x.text.length>40?x.text.slice(0,40)+'…':x.text))
    .bindPopup(`<div class="mmpop"><b>${esc(x.from_name)}</b><span class="t">Nachricht · ${fmtT(x.created)}</span>${esc(x.text)}${navBtn(x.lat,x.lon,'Markierung von '+x.from_name,'Navigieren')}${canUnmark(x)?`<br><button data-mm="${x.id}">Markierung entfernen</button>`:''}</div>`).addTo(msgLayer))}
document.addEventListener('click',async e=>{const b=e.target.closest('[data-mm]');if(!b)return;if(!await ask('Kartenmarkierung dieser Nachricht entfernen? Die Nachricht selbst bleibt erhalten.'))return;
  api('incident/message/unmark',{id:+b.dataset.mm}).then(()=>{map.closePopup();poll()}).catch(fail)});
// Punkt auf der Karte wählen (z. B. Markierung ohne eigenen Standort); Hinweis unten über #areaNote
// Punktwahl (pickPoint, Bereich zeichnen, Flussdistanz): Marker, Bereiche usw. lassen Klicks zur Karte durch, damit überall gewählt werden kann
