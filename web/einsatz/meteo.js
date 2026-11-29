// Einsatz-App: Unwetterwarnungen von MeteoSchweiz (Issue #247). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
// Karte: alle aktuellen Warnungen der eingeschalteten Gefahrentypen über die Route meteo (Server mit Cache, Quelle MeteoAlarm), höchstens alle 10 min und nur,
// wenn die Kategorie meteo eingeblendet ist; ohne Einsatz nur mit st.meteo_home (Verwaltung → Unwetterwarnungen «Auch ohne Einsatz»).
// Im Einsatz: die betroffenen Warnungen aus st.meteo (incident/state) als Chip im Kopf des Menüs und als Karte «Unwetterwarnungen»; Meldungen kommen als alerts.
// Texte bleiben unverändert von MeteoSchweiz (Sprache der Oberfläche, sonst Deutsch); Gebiete nicht anklickbar, damit Klicks auf die Karte frei bleiben, Details über ⚠.
let mtData=null,mtAt=0,mtBusy=false,mtLayer=null,mtKey='',mtMode='';
// je Gefahrentyp ausblendbar, pro Gerät (sw_mttypes); gilt nur für die Kartenebene, Chip und Karte im Menü zeigen weiterhin alle betroffenen Warnungen
const mtTOff=(()=>{try{return new Set(JSON.parse(localStorage.getItem('sw_mttypes')||'[]'))}catch(e){return new Set()}})();
const MT_COL={2:'#e6b800',3:'#f08a00',4:'#d0021b',5:'#7a0010'};
const mtOn=()=>!!st&&(st.incident?feat('meteo'):!!st.meteo_home);
const mtT=w=>(w.t&&(w.t[LANG]||w.t.de||Object.values(w.t)[0]))||{};
const mtName=w=>mtT(w).ev||((mtData&&mtData.types)||{})[w.type]||w.type;
const mtFut=w=>w.from&&w.from*1000>Date.now();
const mtWhen=w=>[mtFut(w)&&'ab '+fmtDT(w.from),w.to&&'bis '+fmtDT(w.to)].filter(Boolean).join(' ');
const mtChipTxt=w=>`⚠ ${mtName(w)} Stufe ${w.lvl}${w.to?' bis '+(w.to-Date.now()/1000<86400?fmtT(w.to):fmtDT(w.to)):''}`;
function meteoPoll(){const md=st&&st.incident?'inc':'home';if(md!==mtMode){mtMode=md;mtAt=0}
  if(!mtOn()||!vis('meteo')){mtAt=0;if(mtData){mtData=null;drawMeteo()}return} // beim Wiedereinblenden sofort neu laden
  if(mtBusy||Date.now()-mtAt<6e5)return;mtBusy=true;mtAt=Date.now();
  api('meteo').then(d=>{mtData=d}).catch(e=>{mtData={warn:[],areas:{},err:e instanceof TypeError?'Keine Verbindung zum Server':e.message}}).finally(()=>{mtBusy=false;drawMeteo();const b=$('#viewBox');if(b&&!b.hidden)viewMeteoTypes()})}
// Gebiete eingefärbt nach der höchsten Stufe, künftige gestrichelt; ⚠ in der Mitte des Gebiets mit den Warnungen
function drawMeteo(){if(!mtLayer)return;const on=mtOn()&&vis('meteo')&&mtData&&mtData.warn,k=on?mtData.at+'|'+[...mtTOff].join()+'|'+mtData.warn.map(w=>w.id).join():'';if(k===mtKey)return;mtKey=k;mtLayer.clearLayers();if(!on)return;
  const by={};mtData.warn.filter(w=>!mtTOff.has(w.type)).forEach(w=>(w.ak||[]).forEach(a=>(by[a]=by[a]||[]).push(w)));const top=ws=>Math.max(...ws.map(w=>w.lvl));
  Object.entries(by).sort((a,b)=>top(a[1])-top(b[1])).forEach(([a,ws])=>{const ar=mtData.areas[a];if(!ar)return;const lv=Math.min(top(ws),5),now=ws.some(w=>!mtFut(w));
    L.polygon(ar.poly,{color:MT_COL[lv],weight:1.5,opacity:.9,fillOpacity:now?.16:.06,dashArray:now?null:'6 5',interactive:false}).addTo(mtLayer);
    L.marker([(ar.bb[0]+ar.bb[2])/2,(ar.bb[1]+ar.bb[3])/2],{icon:L.divIcon({className:'',html:`<div class="mtk g${lv}" aria-hidden="true">⚠</div>`,iconSize:[22,22],iconAnchor:[11,11]}),zIndexOffset:300})
      .bindTooltip(esc(ar.name)+' · '+esc(ws.map(w=>mtName(w)+' '+w.lvl).join(', '))).bindPopup(()=>`<div class="mmpop mtpop"><b>${esc(ar.name)}</b>${ws.slice().sort((x,y)=>y.lvl-x.lvl).map(mtRow).join('')}${mtSrc()}</div>`,{maxWidth:320}).addTo(mtLayer)})}
// eine Warnung: Stufe, Ereignis, Gültigkeit, aufklappbar Beschreibung und Empfehlung (unverändert von MeteoSchweiz)
function mtRow(w){const t=mtT(w);return`<div class="mtli"><span class="mtl g${Math.min(w.lvl,5)}">${w.lvl}</span><div><b translate="no">${esc(mtName(w))}</b><div class="mut">${esc(mtWhen(w))}${w.area?' · <span translate="no">'+esc(w.area)+'</span>':''}</div>`
  +(t.ds||t.in?`<details><summary>Details</summary><div class="mtds" translate="no">${esc(t.ds||'').replace(/\n/g,'<br>')}${t.in&&!(t.ds||'').includes(t.in)?'<br>'+esc(t.in):''}</div></details>`:'')+`</div></div>`}
const mtSrc=()=>`<div class="mut" style="font-size:.75rem">Quelle: MeteoSchweiz (über MeteoAlarm). Massgebend sind die Warnungen von MeteoSchweiz.</div>`;
// Chip im Kopf des Menüs: höchste Warnung, die den Einsatz betrifft (+ weitere)
function meteoChip(){const m=st&&st.incident&&feat('meteo')&&st.meteo,w=m&&m.warn||[];if(!w.length)return'';
  return`<span class="mchip mtc g${Math.min(w[0].lvl,5)}" title="${esc(mtT(w[0]).hd||'')}">${esc(mtChipTxt(w[0]))}${w.length>1?` +${w.length-1}`:''}</span>`}
// Karte im Menü (Register «Einsatz»): betroffene Warnungen mit Details, Häkchen für die Kartenebene
function meteoCard(){const m=st&&st.incident&&feat('meteo')&&st.meteo;if(!m)return'';const w=m.warn||[];
  return mcard('Unwetterwarnungen',(w.length?w.map(mtRow).join(''):`<div class="mut">${m.err?'⚠ '+esc(m.err):'Keine Warnung für PLS und Einsatzkräfte.'}</div>`)
    +`<label class="mut" style="display:flex;gap:.4rem;align-items:center;margin-top:.3rem"><input type="checkbox" id="mtShow" ${vis('meteo')?'checked':''}> Alle Warnungen auf der Karte zeigen</label>`+mtSrc()+(m.at?`<div class="mut" style="font-size:.75rem">Stand ${fmtT(m.at)}</div>`:''))}
function bindMeteo(el){const c=el.querySelector('#mtShow');if(c)c.onchange=()=>{setVis(['meteo'],c.checked);meteoPoll();drawMeteo()}}
// Fenster «Ansicht»: unter «Unwetterwarnungen» je eingeschalteten Gefahrentyp ein Häkchen mit der Anzahl aktueller Warnungen, auch ohne Warnung schaltbar
function viewMeteoTypes(){const l=$('#viewBox [data-vk="meteo"]'),old=$('#vmTypes');if(old)old.remove();if(!l)return;const ts=(st&&st.meteo_types)||[];if(!ts.length)return;
  const n=k=>mtData&&mtData.warn&&vis('meteo')?` (${mtData.warn.filter(w=>w.type===k).length})`:'';
  l.closest('label').insertAdjacentHTML('afterend',`<div id="vmTypes" style="margin-left:1.5rem">${ts.map(([k,t])=>`<label><input type="checkbox" data-vmt="${esc(k)}" ${mtTOff.has(k)?'':'checked'}> ${esc(t)}${n(k)}</label>`).join('')}</div>`)}
document.addEventListener('change',e=>{const c=e.target.closest('[data-vmt]');if(!c)return;c.checked?mtTOff.delete(c.dataset.vmt):mtTOff.add(c.dataset.vmt);try{localStorage.setItem('sw_mttypes',JSON.stringify([...mtTOff]))}catch(x){}
  if(c.checked&&!vis('meteo'))setVis(['meteo'],true);else drawMeteo()});
