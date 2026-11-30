// Einsatz-App: abgesuchte Strecken im Suchgebiet (Issue #243). Klassisches Skript nach karte.js (gemeinsame globale Namen).
// Abschnitte und Abdeckung rechnet common.js (sweptSegs, sweptCalc, sweptRuns, sweptSum); der Server liefert nur Standortraster und Markierungen (incident/swept).
// Ebene «Abgesuchte Strecken» (Kategorie sw in VIEW): grün = abgesucht (verblasst über st.swept.h Stunden), grau = nie bzw. zurückgesetzt.
// Die Einsatzleitung markiert im Popup einen Abschnitt oder die ganze zusammenhängende Strecke als abgesucht bzw. nicht abgesucht.
let swData={inc:null,v:null,max:0,pts:new Map(),segs:new Map()},swBusy=false,swLayer=null,swSegs=[],swRuns=new Map();const swPoly=new Map();
const swOn=()=>feat('swept')&&feat('area')&&!!(st&&st.incident&&st.swept);
// Daten nachführen, wenn sich der Stand (st.swept.v) ändert; since = jüngster bekannter Zeitpunkt
function swSync(){const c=st&&st.incident&&st.swept;if(!c||!swOn())return;const id=st.incident.id;if(swData.inc!==id)swData={inc:id,v:null,max:0,pts:new Map(),segs:new Map()};
  if(c.v===swData.v||swBusy)return;swBusy=true;const v=c.v;
  api('incident/swept',{since:swData.max}).then(j=>{if(swData.inc!==id)return;
    (j.pts||[]).forEach(p=>{swData.pts.set(p[0]+','+p[1],p);swData.max=Math.max(swData.max,p[2])});
    (j.segs||[]).forEach(x=>{swData.segs.set(x[0],[x[1],x[2],x[3]]);swData.max=Math.max(swData.max,x[1])});swData.v=v;drawMap()}).catch(()=>{}).finally(()=>{swBusy=false})}
const swWho=u=>{if(u==null)return'';const p=(st.participants||[]).find(x=>x.user_id===u);return p?p.name:'Einsatzkraft'};
const swTm=t=>st.now-t>72e3?fmtDT(t):new Date(t*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'});
const swKm=m=>m>=1000?kmTxt(m/1000)+' km':Math.round(m/10)*10+' m';
// Farbe nach Alter: frisch kräftig grün, verblasst bis h Stunden; nie bzw. zurückgesetzt grau gestrichelt
function swStyle(s,now,h){if(!s.at)return{color:'#8a8f98',weight:1,dashArray:'4 4',fillColor:'#8a8f98',fillOpacity:.3,opacity:.8};
  const f=Math.min(1,Math.max(0,(now-s.at)/h));return{color:'#16a34a',weight:1,dashArray:null,fillColor:'#22c55e',fillOpacity:Math.round((.6-.42*f)*100)/100,opacity:Math.round((.9-.6*f)*100)/100}}
// aus drawArea (a = Ergebnis von searchArea) bzw. mit null (kein Einsatz, Suchgebiet aus): Abschnitte rechnen, Ebene nachführen, Zeile für den Hinweis
function swDraw(a){if(!swLayer){map.createPane('swPane').style.zIndex=405;swLayer=L.layerGroup()}
  const on=!!a&&swOn()&&a.lines.length>0;swSegs=on?sweptCalc(sweptSegs(a.cov),swData.inc===st.incident.id?swData:null,st.swept.m):[];swRuns=sweptRuns(swSegs);
  const h=on?Math.max(1,st.swept.h)*3600:1,now=st&&st.now||Date.now()/1000,seen=new Set();
  swSegs.forEach(s=>{seen.add(s.k);const y=swStyle(s,now,h),sk=JSON.stringify(y),ln=Math.round(s.len);let p=swPoly.get(s.k);
    if(!p){p=L.polygon(corridor(s.pts,BANK_M),{pane:'swPane',...y}).bindPopup(()=>swPop(s.k));p._sk=sk;p._ln=ln;swPoly.set(s.k,p);swLayer.addLayer(p);return}
    if(p._sk!==sk){p.setStyle(y);p._sk=sk}if(p._ln!==ln){p.setLatLngs(corridor(s.pts,BANK_M));p._ln=ln}});
  swPoly.forEach((p,k)=>{if(!seen.has(k)){swLayer.removeLayer(p);swPoly.delete(k)}});
  if(on&&vis('sw')){if(!map.hasLayer(swLayer))swLayer.addTo(map)}else if(map.hasLayer(swLayer))map.removeLayer(swLayer);
  const sum=on&&sweptSum(swSegs);if(sum)a.info.push(`Abgesucht: ${sum.pct} % von ${kmTxt(sum.tot/1000)} km`+(sum.gap?`, grösste Lücke ${swKm(sum.gap.len)} bei ${fc(sum.gap.mid.lat,sum.gap.mid.lon)}`:'')+'.')}
// Popup eines Abschnitts (Stand beim Öffnen)
function swPop(k){const s=swSegs.find(x=>x.k===k);if(!s)return'Abschnitt nicht mehr im Suchgebiet.';const g=swRuns.get(k),w=swWho(s.uid);
  const t=s.at?`Abgesucht ${swTm(s.at)} (vor ${durS(st.now-s.at)})${w?' · <span translate="no">'+esc(w)+'</span>':''}${s.man?' · von der Einsatzleitung markiert':''}`
    :`Nicht abgesucht${s.rst?` (zurückgesetzt ${swTm(s.rst)})`:''}`;
  const b=(v,r,l)=>`<button data-swk="${esc(k)}" data-swv="${v}" data-swr="${r}">${l}</button>`;
  return`<div class="mmpop"><b>Abschnitt im Suchgebiet</b><span class="t">${t}</span><span class="t">${swKm(s.len)}${g&&g.keys.length>1?` · zusammenhängend ${g.on?'abgesucht':'nicht abgesucht'}: ${swKm(g.len)}`:''}</span>`
    +(st.can_manage?(s.at?b(0,0,'Nicht abgesucht'):b(1,0,'Abgesucht'))+(s.man||!s.at?'':b(1,0,'Jetzt abgesucht'))+(g&&g.keys.length>1?(g.on?b(0,1,'Ganze Strecke: nicht abgesucht'):b(1,1,'Ganze Strecke: abgesucht')):''):'')+'</div>'}
document.addEventListener('click',async e=>{const b=e.target.closest('[data-swv]');if(!b)return;const k=b.dataset.swk,v=+b.dataset.swv,run=b.dataset.swr==='1',s=swSegs.find(x=>x.k===k);if(!s)return;
  const g=run?swRuns.get(k):{keys:[k],len:s.len};if(!g)return;map.closePopup();
  if(run&&g.len>=500&&!await ask(`${swKm(g.len)} ${v?'als abgesucht markieren':'auf «nicht abgesucht» zurücksetzen'}?\n\n${v?'Die Strecke gilt ab jetzt als abgesucht.':'Frühere Standortmeldungen zählen für diese Strecke nicht mehr; neue Meldungen markieren sie wieder.'}`))return;
  api('incident/swept/mark',{keys:g.keys,v,len:Math.round(g.len)}).then(()=>{toast(v?'Als abgesucht markiert':'Zurückgesetzt','ok');return poll()}).catch(fail)});
