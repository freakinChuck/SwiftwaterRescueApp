// Einsatz-App: Fotos mit Standort (Issue #305, nativ inc/photos.dart). Klassisches Skript nach abgesucht.js (gemeinsame globale Namen).
// Aufnehmen über <input type=file capture> (Handy: Kamera, sonst Dateiwahl). Das Gerät verkleinert auf st.photos.px (JPEG st.photos.q %) und macht ein
// Vorschaubild (320 px); mitgesendet werden Standort (frisch abgefragt, sonst der letzte bekannte), Genauigkeit und Blickrichtung (Kompass des Richtungskegels
// #317, sonst Bewegungsrichtung des GPS), beides abwählbar. Ohne Verbindung wartet das Foto im Cache «sw-phq» und geht beim nächsten Polling nach (wie Durchsagen).
// Karte: Ebene «Fotos» (Kategorie ph in VIEW) mit Vorschaubild und Blickkegel; Fenster «Fotos» mit Galerie; Grossansicht mit Blättern, Speichern, Bemerkung, Löschen.
// Bilder kommen einzeln über photo/get mit Token (phBlob in common.js) und bleiben als Object-URL im Speicher, bis der Einsatz wechselt.
let phLayer=null,phKey='',phPanKey='',phQn=0,phFlushing=false,phInc=null,phPos=null,phFull=null;const phUrl=new Map(),phDone=new Map();
const PHQ='sw-phq';
const phOn=()=>feat('photos')&&!!(st&&st.incident&&st.photos);
const phList=()=>phOn()?st.photos.list||[]:[];
const phWho=p=>p.uid===(me&&me.id)?'Du':p.name||'Einsatzkraft';
const phTm=t=>st&&st.now-t>72e3?fmtDT(t):new Date(t*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'});
const phMb=b=>(b/1048576).toFixed(b<10485760?1:0);
const phCan=p=>!!p&&(p.uid===me.id||!!st.can_manage);
// Vorschaubild (t = 1) bzw. Foto als Object-URL, je einmal geladen
function phSrc(id,t){const k=id+(t?'t':'');if(!phUrl.has(k))phUrl.set(k,phBlob(id,t).then(b=>{const u=URL.createObjectURL(b);phDone.set(k,u);return u}).catch(e=>{phUrl.delete(k);throw e}));return phUrl.get(k)}
const phImg=id=>`<img data-pht="${+id}" alt=""${phDone.has(id+'t')?` src="${phDone.get(id+'t')}"`:''}>`;
function phFill(root){if(root)root.querySelectorAll('img[data-pht]:not([src])').forEach(im=>phSrc(+im.dataset.pht,1).then(u=>{if(!im.getAttribute('src'))im.src=u}).catch(()=>{im.alt='⚠'}))}
// Einsatz gewechselt bzw. beendet: zwischengespeicherte Bilder freigeben
function phReset(){phDone.forEach(u=>URL.revokeObjectURL(u));phDone.clear();phUrl.clear();phKey=phPanKey='';if(phLayer)phLayer.clearLayers();phViewClose()}
// Blickkegel 40 m, ±25°
function phWedge(p){const R=40,c=Math.cos(p.lat*Math.PI/180),r=[[p.lat,p.lon]];for(let a=-25;a<=25;a+=5){const b=(p.dir+a)*Math.PI/180;r.push([p.lat+R*Math.cos(b)/111320,p.lon+R*Math.sin(b)/(111320*c)])}return r}
// aus drawMap: Ebene nachführen
function phDraw(){if(!map)return;const id=st&&st.incident?st.incident.id:null;if(id!==phInc){phInc=id;phReset()}
  if(!phLayer){phLayer=L.layerGroup();map.on('popupopen',e=>phFill(e.popup.getElement()))}
  const L0=phList().filter(p=>p.lat!=null),k=JSON.stringify(L0.map(p=>[p.id,p.lat,p.lon,p.dir]));
  if(k!==phKey){phKey=k;phLayer.clearLayers();
    L0.forEach(p=>{if(p.dir!=null)phLayer.addLayer(L.polygon(phWedge(p),{color:'#f59e0b',weight:1,fillColor:'#f59e0b',fillOpacity:.28,interactive:false}));
      phLayer.addLayer(L.marker([p.lat,p.lon],{icon:L.divIcon({className:'',html:`<div class="phmk">${phImg(p.id)}</div>`,iconSize:[38,38],iconAnchor:[19,19]}),zIndexOffset:400,keyboard:false}).bindPopup(()=>phPop(p.id),{minWidth:200,maxWidth:260}))})}
  if(L0.length&&vis('ph')){if(!map.hasLayer(phLayer))phLayer.addTo(map);phFill(map.getContainer())}else if(map.hasLayer(phLayer))map.removeLayer(phLayer)}
function phPop(id){const p=phList().find(x=>x.id===id);if(!p)return'Foto nicht mehr vorhanden.';
  return`<div class="mmpop phpop"><button class="phbig" data-phv="${p.id}" aria-label="Foto gross anzeigen">${phImg(p.id)}</button><b translate="no">${esc(phWho(p))}</b><span class="t">${phTm(p.at)}${p.dir!=null?' · Blickrichtung '+phDirTxt(p.dir):''}</span>${p.note?`<span class="t" translate="no">${esc(p.note)}</span>`:''}<div class="vbt"><button data-phv="${p.id}">Gross anzeigen</button>${navBtn(p.lat,p.lon,'Foto')}</div></div>`}
/* ---------- Fenster «Fotos» ---------- */
function phSeen(){try{return JSON.parse(localStorage.getItem('sw_phseen')||'{}')}catch(e){return{}}}
function phCntSync(){const c=$('#phCnt');if(!c)return;const s=phSeen()[phInc]||0,n=panel==='photos'?0:phList().filter(p=>p.id>s&&p.uid!==me.id).length;c.hidden=!n;c.textContent=n}
function phMarkSeen(){if(!phInc)return;const m=Math.max(0,...phList().map(p=>p.id)),s=phSeen();if((s[phInc]||0)>=m)return;s[phInc]=m;try{localStorage.setItem('sw_phseen',JSON.stringify(s))}catch(e){}}
function renderPhotos(){const o=$('#phw');if(!o)return;const on=panel==='photos'&&phOn();o.hidden=!on;$('#bPh').setAttribute('aria-expanded',on);if(on)phMarkSeen();phCntSync();if(!on){phPanKey='';return}
  const L0=phList(),c=st.photos,k=JSON.stringify([phInc,L0.map(p=>[p.id,p.note,p.name]),phQn,c.used,c.mb]);if(k===phPanKey)return;phPanKey=k;
  $('#phList').innerHTML=(phQn?`<div class="phq">⏳ ${phQn===1?'Ein Foto wartet auf die Verbindung und wird nachgesendet.':phQn+' Fotos warten auf die Verbindung und werden nachgesendet.'}</div>`:'')
    +(L0.length?`<div class="phgrid">${L0.map(p=>`<button class="phit" data-phv="${p.id}" title="Foto gross anzeigen">${phImg(p.id)}<span><b translate="no">${esc(phWho(p))}</b> ${phTm(p.at)}${p.lat==null?' · ohne Standort':''}</span></button>`).join('')}</div>`
      :'<div class="mut" style="padding:.5rem 0">Noch keine Fotos. Halte Beobachtungen vor Ort fest: Kleidungsstück am Ufer, Treibgut, Gefahrenstelle, Zugang.</div>')
    +`<div class="mut" style="margin-top:.5rem">${L0.length===1?'1 Foto':L0.length+' Fotos'} · ${'Speicher '+phMb(c.used)+' von '+c.mb+' MB'}</div>`;
  phFill($('#phList'))}
/* ---------- Aufnehmen und senden ---------- */
const phHeading=()=>typeof coneHd!=='undefined'&&coneCmp&&coneHd!=null?coneHd:typeof coneGps!=='undefined'&&coneGps&&Date.now()-coneGps.t<1e4?coneGps.h:null;
function phStart(){if(!phOn())return;if(typeof coneListen==='function'&&!coneOn)coneListen();phPos=null;
  if(navigator.geolocation)navigator.geolocation.getCurrentPosition(p=>{phPos={lat:p.coords.latitude,lon:p.coords.longitude,acc:p.coords.accuracy}},()=>{},{enableHighAccuracy:true,maximumAge:15000,timeout:30000});
  const i=$('#phIn');i.value='';i.click()}
const phLoad=f=>new Promise((ok,no)=>{const u=URL.createObjectURL(f),im=new Image();im.onload=()=>{URL.revokeObjectURL(u);ok(im)};im.onerror=()=>{URL.revokeObjectURL(u);no(new Error('kein unterstütztes Bildformat'))};im.src=u});
// verkleinern (der Browser dreht nach EXIF, beim Umrechnen fallen die EXIF-Angaben weg); weisser Hintergrund für transparente Bilder
async function phMake(f,px,q){const im=await phLoad(f),w0=im.naturalWidth,h0=im.naturalHeight;if(!w0||!h0)throw new Error('leeres Bild');
  const enc=(m,qq)=>{const s=Math.min(1,m/Math.max(w0,h0)),c=document.createElement('canvas');c.width=Math.max(1,Math.round(w0*s));c.height=Math.max(1,Math.round(h0*s));
    const g=c.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,c.width,c.height);g.drawImage(im,0,0,c.width,c.height);return c.toDataURL('image/jpeg',qq)};
  const full=enc(px,q),th=enc(320,.7);return{data:full.split(',')[1],thumb:th.split(',')[1],prev:th}}
async function phPicked(e){const f=e.target.files&&e.target.files[0];e.target.value='';if(!f||!phOn())return;const hd=phHeading(),at=Math.floor(Date.now()/1000),inc=st.incident.id;let img;
  try{img=await phMake(f,st.photos.px||1600,(st.photos.q||75)/100)}catch(x){return toast('Das Bild lässt sich nicht lesen: '+(x.message||x),'err')}
  const sa=typeof selfAt==='function'?selfAt():null,pos0=phPos||(sa&&{lat:sa.lat,lon:sa.lon,acc:sa===selfPos&&selfPos?selfPos.acc:null});
  const locTxt=p=>p?`Standort mitsenden (${esc(fmtC(p.lat,p.lon))}${p.acc?', ±'+Math.round(p.acc)+' m':''})`:'Kein Standort verfügbar';
  const d=dlg('Foto senden',`<img class="phprev" src="${img.prev}" alt="Vorschau">
    <label class="mut">Bemerkung (optional)<input id="phNote" maxlength="500" placeholder="z. B. Jacke am Ufer, Zugang über Treppe"></label>
    <label class="row" style="align-items:center"><input type="checkbox" id="phLoc" style="flex:0 0 auto" ${pos0?'checked':'disabled'}> <span id="phLocT">${locTxt(pos0)}</span></label>
    ${hd!=null?`<label class="row" style="align-items:center"><input type="checkbox" id="phDir" style="flex:0 0 auto" checked> <span>Blickrichtung mitsenden (${phDirTxt(hd)})</span></label>`:''}`,async x=>{
      const p=phPos||pos0,loc=p&&$('#phLoc',x).checked,dr=$('#phDir',x);
      await phSend({data:img.data,thumb:img.thumb,at,inc,note:$('#phNote',x).value.trim(),...(loc?{lat:p.lat,lon:p.lon,acc:p.acc!=null?Math.round(p.acc):null}:{}),...(hd!=null&&dr&&dr.checked?{dir:Math.round(hd)%360}:{})})},'Senden','Verwerfen');
  // Standort kommt oft erst nach dem Öffnen: Anzeige nachführen
  if(!phPos){const iv=setInterval(()=>{if(!d.isConnected)return clearInterval(iv);if(phPos){clearInterval(iv);const c=$('#phLoc',d);if(c.disabled){c.disabled=false;c.checked=true}$('#phLocT',d).innerHTML=locTxt(phPos)}},500)}}
async function phSend(b){try{await api('incident/photo',b);toast('Foto gesendet.','ok');poll()}
  catch(e){if(!(e instanceof TypeError))throw e;if(!await phQAdd(b))throw new Error('Keine Verbindung, und das Foto lässt sich auf diesem Gerät nicht zwischenspeichern.');toast('Keine Verbindung: das Foto wird gesendet, sobald die Verbindung zurück ist.','info')}}
// Warteschlange (Cache API, auch für grössere Bilder; localStorage wäre nach wenigen Fotos voll)
async function phQAdd(b){try{const c=await caches.open(PHQ);await c.put(new Request('phq/'+Date.now()+'-'+Math.random().toString(36).slice(2)),new Response(JSON.stringify(b)));await phQCount();return true}catch(e){return false}}
async function phQCount(){let n=0;try{if(window.caches)n=(await(await caches.open(PHQ)).keys()).length}catch(e){}if(n!==phQn){phQn=n;renderPhotos()}}
async function phFlush(){if(phFlushing||!window.caches||!st||!st.incident)return;phFlushing=true;let ok=0;
  try{const c=await caches.open(PHQ),ks=await c.keys();
    for(const k of ks){const r=await c.match(k);let b=null;try{b=r&&await r.json()}catch(e){}if(!b){await c.delete(k);continue}
      try{await api('incident/photo',b);await c.delete(k);ok++}catch(e){if(e instanceof TypeError)break;await c.delete(k);toast('Foto nicht nachgesendet: '+e.message,'err')}}}
  catch(e){}finally{phFlushing=false}await phQCount();if(ok){toast(ok===1?'Ein Foto nachgesendet.':ok+' Fotos nachgesendet.','ok');poll()}}
// aus paint (nach jedem Polling mit Verbindung)
function phPaint(){if(st&&st.incident&&!document.body.classList.contains('off'))phFlush();else phQCount()}
/* ---------- Grossansicht ---------- */
function phViewClose(){const v=$('#phv');if(v)v.remove();if(phFull){URL.revokeObjectURL(phFull);phFull=null}}
function phView(id){const L0=phList(),p=L0.find(x=>x.id===id);if(!p)return phViewClose();let v=$('#phv');
  if(!v){v=document.createElement('div');v.id='phv';v.className='dlg';v.setAttribute('role','dialog');v.setAttribute('aria-modal','true');v.setAttribute('aria-label','Foto');v.tabIndex=-1;document.body.appendChild(v);
    v.onkeydown=e=>{if(e.key==='Escape')phViewClose();else if(e.key==='ArrowLeft'||e.key==='ArrowRight'){const b=v.querySelector(`.phnav.${e.key==='ArrowLeft'?'l':'r'}`);if(b)b.click()}}}
  const i=L0.indexOf(p);v.dataset.id=p.id;
  v.innerHTML=`<div class="card phvc"><div class="phvbar"><b translate="no">${esc(phWho(p))}</b><span class="mut">${phTm(p.at)} · ${i+1} von ${L0.length}</span><button data-phx aria-label="Schliessen">✕</button></div>
    <div class="phvimg">${phImg(p.id).replace('<img','<img data-phf')}${i>0?`<button class="phnav l" data-phg="${L0[i-1].id}" aria-label="Neueres Foto">‹</button>`:''}${i<L0.length-1?`<button class="phnav r" data-phg="${L0[i+1].id}" aria-label="Älteres Foto">›</button>`:''}</div>
    ${p.note?`<div translate="no">${esc(p.note)}</div>`:''}<div class="mut">${p.lat!=null?esc(fmtC(p.lat,p.lon))+(p.acc?' · ±'+Math.round(p.acc)+' m':''):'Ohne Standort'}${p.dir!=null?' · Blickrichtung '+phDirTxt(p.dir):''}</div>
    <div class="row" style="flex-wrap:wrap">${p.lat!=null?`<button data-phm="${p.id}">Auf der Karte</button>${navBtn(p.lat,p.lon,'Foto','Navigieren')}`:''}<button data-phd="${p.id}">Speichern</button>${phCan(p)?`<button data-phe="${p.id}">Bemerkung</button><button data-phr="${p.id}">Löschen</button>`:''}</div></div>`;
  phFill(v);v.focus();if(phFull){URL.revokeObjectURL(phFull);phFull=null}
  phBlob(p.id,0).then(b=>{const u=URL.createObjectURL(b),im=v.isConnected&&+v.dataset.id===p.id?v.querySelector('img[data-phf]'):null;if(!im)return URL.revokeObjectURL(u);phFull=u;im.src=u}).catch(e=>toast(e.message,'err'))}
document.addEventListener('click',async e=>{const t=e.target;
  const sh=t.closest('[data-phv]');if(sh){if(sh.closest('.leaflet-popup'))map.closePopup();if(narrow()&&panel==='photos')togglePanel('photos',false);return phView(+sh.dataset.phv)}
  const v=t.closest('#phv');if(!v)return;if(t===v||t.closest('[data-phx]'))return phViewClose();
  const g=t.closest('[data-phg]');if(g)return phView(+g.dataset.phg);
  const p=phList().find(x=>x.id===+v.dataset.id);if(!p)return phViewClose();
  if(t.closest('[data-phm]')){phViewClose();stopFollow();map.setView([p.lat,p.lon],Math.max(map.getZoom(),17));if(!vis('ph'))setVis(['ph'],true);return}
  if(t.closest('[data-phd]')){try{saveBlob(await phBlob(p.id,0),`foto-${phInc}-${p.id}.jpg`)}catch(x){fail(x)}return}
  if(t.closest('[data-phe]')){dlg('Bemerkung zum Foto',`<label class="mut">Bemerkung<input id="phEn" maxlength="500" value="${esc(p.note||'')}"></label>`,async x=>{await api('incident/photo/save',{id:p.id,note:$('#phEn',x).value.trim()});await poll();phView(p.id)});return}
  if(t.closest('[data-phr]')){if(!await ask('Foto löschen?\n\nDas Foto wird für alle gelöscht.'))return;api('incident/photo/remove',{id:p.id}).then(()=>{phViewClose();toast('Foto gelöscht.','ok');poll()}).catch(fail)}});
