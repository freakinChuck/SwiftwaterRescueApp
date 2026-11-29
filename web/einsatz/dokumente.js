// Einsatz-App: Dokumente (Issue #229). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Dokumente (Issue #229): Kartenknopf, Fenster, Menü, Freigabe für Externe, Profil; Anzeige in docs.js ---------- */
let docPan=null,docL=null,docKey='',docBusy=false;
const docBtn=()=>!!(me&&me.docs&&me.docs.on)&&(!(st&&st.incident)||feat('docs'));
const docKid=()=>st&&st.incident&&st.incident.kind?st.incident.kind.id||0:0;
function docCntSync(){const c=$('#docCnt');if(!c)return;const n=me&&me.docs?(me.docs.ack||[]).length:0;c.hidden=!n;c.textContent=n;c.title=n+' Lesebestätigung'+(n>1?'en':'')+' offen'}
async function docReload(){try{const r=await api('me');if(r.me){me.docs=r.me.docs;me.docs_cfg=r.me.docs_cfg}}catch(e){}docL=null;docKey='';docCntSync();updateChip();renderDocs();prefsHtml='';prefsDraw();if(!document.activeElement.matches('input,textarea,select'))draw()}
function renderDocs(){const o=$('#docs');if(!o)return;const on=panel==='docs'&&docBtn();o.hidden=!on;$('#bDoc').setAttribute('aria-expanded',on);if(!on)return;
  const el=$('#docList'),k=docKid()+'|'+JSON.stringify((st&&st.docs&&st.docs.list||[]).map(d=>[d.id,d.updated,d.places]));
  if(docL&&k===docKey&&docPan)return;if(docBusy)return;
  if(!docL){docBusy=true;if(!el.firstChild)el.innerHTML='<div class="mut">Wird geladen …</div>';
    api('docs&kid='+docKid()).then(r=>{docL=r;lsSet('sw_docs',r)}).catch(e=>{const c=lsGet('sw_docs');if(e instanceof TypeError&&c)docL=c;else{el.innerHTML='<div class="mut">'+esc(e.message||'Dokumente nicht verfügbar')+'</div>';docKey=k}}).finally(()=>{docBusy=false;if(docL){docKey='';renderDocs()}});return}
  docKey=k;docPan=dkPanel(el,docL,{kid:docKid(),inc:st&&st.docs,places:st&&st.places,onChange:docReload})}
// Menükarte «Unterlagen»: offene Lesebestätigungen und Unterlagen des Einsatztyps (höchstens menu_n)
function docCard(){if(!docBtn())return'';const n=(me.docs_cfg&&me.docs_cfg.menu_n)||5,ack=me.docs.ack||[],kd=(st&&st.incident&&st.docs&&st.docs.list||[]).filter(d=>d.kind_hit&&!ack.some(a=>a.id===d.id)).slice(0,n);
  if(!ack.length&&!kd.length)return'';
  const row=(d,t)=>`<button class="dkr" data-dkid="${d.id}"><span class="dki">${t}</span><span class="dkn"><b>${esc(d.title)}</b>${d.st?` <span class="dkchip ${d.st}">${d.st==='over'?'überfällig':'bestätigen'}${d.due?' bis '+dkDate(d.due):''}</span>`:''}</span></button>`;
  return mcard('📚 Unterlagen',(ack.length?`<h5 style="margin:.2rem 0">Lesen und bestätigen</h5>${ack.slice(0,n).map(d=>row(d,'✍️')).join('')}${ack.length>n?`<div class="mut">… und ${ack.length-n} weitere</div>`:''}`:'')
    +(kd.length?`<h5 style="margin:.4rem 0 .2rem">Zu diesem Einsatz</h5>${kd.map(d=>row(d,dkIco(d))).join('')}`:'')+`<div class="mbtns"><button data-dkall>Alle Dokumente</button></div>`)}
// Dokumente im Popup eines festen Standorts (Konzept #229, Bild 3): Art, Titel, offline, Stand
function placeDocBtn(f){if(!docBtn()||!st||!st.docs)return'';const ds=(st.docs.list||[]).filter(d=>(d.places||[]).includes(f.id));if(!ds.length)return'';
  return`<div class="pldocs"><div class="pldh">📚 Dokumente zu diesem Standort</div>${ds.map(d=>`<button class="pldoc" data-dkid="${d.id}">${dkBadge(d)}<span class="pldn"><b>${esc(d.title)}</b><small>${[d.offline===2||d.offline===1&&d.fav?'⬇ offline':dkArt(d),d.updated?'Stand '+dkDate(d.updated):''].filter(x=>x).join(' · ')}${d.mine&&d.mine.st!=='ok'?` · <span class="dkchip ${d.mine.st}">${d.mine.st==='over'?'überfällig':'bestätigen'}</span>`:''}</small></span></button>`).join('')}</div>`}
document.addEventListener('click',e=>{const a=e.target.closest('[data-dkid],[data-dkall]');if(!a||a.closest('#docs'))return;
  if(a.dataset.dkall!=null){toggleSheet(false);togglePanel('docs',true);return}
  if(a.closest('.leaflet-popup'))map.closePopup();
  if(a.closest('.dlg'))return;e.preventDefault();dkOpen(+a.dataset.dkid,{onChange:docReload})});
// Leitung: Dokumente für Externe (Funk-Gastseite bzw. eigener Link dok.html?k=)
const docExtUrl=t=>new URL('dok.html?k='+t,location.href).href;
async function docShare(t,title){const u=docExtUrl(t);if(navigator.share&&matchMedia('(pointer:coarse)').matches){try{await navigator.share({title:'Dokument',text:title,url:u});return}catch(e){if(e&&e.name==='AbortError')return}}
  try{await navigator.clipboard.writeText(u);toast('Link kopiert: '+u,'ok')}catch(e){showCopy('Link zum Dokument',u)}}
function docExtCard(){const d=st&&st.docs;if(!d||!d.ext||!d.ext_cfg||!feat('docs'))return'';const c=d.ext_cfg;
  return mcard('📚 Dokumente für Externe',`<div class="mut">Gib einzelne Unterlagen an Externe ohne App weiter: ${[c.guest&&'auf der Funk-Gastseite',c.link&&'über einen eigenen Link'].filter(Boolean).join(' oder ')}. Die Freigabe gilt für die Fassung von jetzt, bis zum Einsatzende oder bis du sie zurücknimmst.</div>
    ${d.ext.map(x=>`<div class="mrow" style="align-items:center;border-top:1px solid var(--line);padding-top:.35rem"><div style="flex:1;min-width:0"><b>${esc(x.title)}</b><div class="mut">${x.token?'eigener Link':x.guest_id?'Funk-Link «'+esc(x.guest_label||'?')+'»':'alle Funk-Links'} · ${x.hits} Abruf${x.hits===1?'':'e'}</div></div>${x.token?`<button data-dxs="${x.id}" title="Link teilen">Teilen</button>`:''}<button data-dxx="${x.id}" title="Freigabe zurücknehmen" aria-label="Freigabe zurücknehmen">✕</button></div>`).join('')}
    <div class="mbtns"><button class="pri" id="bDxA">+ Dokument freigeben</button></div>`)}
function docExtBind(){const d=st&&st.docs;if(!d||!d.ext)return;const c=d.ext_cfg||{};
  document.querySelectorAll('[data-dxs]').forEach(b=>b.onclick=()=>{const x=d.ext.find(y=>y.id==b.dataset.dxs);if(x)docShare(x.token,x.title)});
  document.querySelectorAll('[data-dxx]').forEach(b=>b.onclick=async()=>{const x=d.ext.find(y=>y.id==b.dataset.dxx);if(x&&await ask(`Freigabe von «${x.title}» zurücknehmen? Externe sehen das Dokument danach nicht mehr.`))api('incident/doc/ext/remove',{id:x.id}).then(poll).catch(fail)});
  const a=$('#bDxA');if(!a)return;a.onclick=async()=>{let L;try{L=docL||await api('docs&kid='+docKid())}catch(e){return fail(e)}
    const ds=L.docs.filter(x=>x.active&&(x.kind!=='file'||x.file)),gl=(st.voice&&st.voice.guest_links)||[];if(!ds.length)return toast('Keine Dokumente zum Freigeben.','info');
    const x=dlg('Dokument für Externe freigeben',`<label class="mut">Dokument<select id="dxD">${ds.map(y=>`<option value="${y.id}">${esc(y.title)}</option>`).join('')}</select></label>
      ${c.guest?`<label class="row" style="align-items:center"><input type="radio" name="dxW" value="g" checked> <span>Auf der Funk-Gastseite</span></label><label class="mut" id="dxGl">Für<select id="dxG"><option value="">Alle Funk-Links</option>${gl.map(g=>`<option value="${g.id}">${esc(g.label)}</option>`).join('')}</select></label>`:''}
      ${c.link?`<label class="row" style="align-items:center"><input type="radio" name="dxW" value="l" ${c.guest?'':'checked'}> <span>Eigener Link (ohne Anmeldung, zum Teilen)</span></label>`:''}
      <div class="mut">Nur Ordner, die die Verwaltung für Externe freigegeben hat.</div>`,async x=>{const w=(x.querySelector('[name=dxW]:checked')||{}).value,r=await api('incident/doc/ext/save',{doc_id:+$('#dxD',x).value,guest_id:w==='g'&&$('#dxG',x).value?+$('#dxG',x).value:null,link:w==='l'?1:0});
        if(r.token)docShare(r.token,$('#dxD',x).selectedOptions[0].textContent);else toast('Auf der Funk-Gastseite freigegeben.','ok');poll()},'Freigeben');
    const sy=()=>{const g=$('#dxGl',x),w=(x.querySelector('[name=dxW]:checked')||{}).value;if(g)g.hidden=w!=='g'};x.querySelectorAll('[name=dxW]').forEach(r=>r.onchange=sy);sy()}}
// Profil: offline gespeicherte Dokumente und eigene Vorschläge
function docPrefs(){if(!me.docs||!me.docs.on)return'';const o=me.docs.off||[],b=o.reduce((s,x)=>s+(x.bytes||0),0);
  return `<div class="pcard"><h4>Dokumente</h4>${mkv([['Offline',o.length?o.length+' Einträge ('+dkSize(b)+')':'keine'],['Bestätigen',(me.docs.ack||[]).length?(me.docs.ack.length+' offen'):'nichts offen']])}<div class="mut">Offline gespeichert werden Einträge, die die Redaktion dafür markiert hat, sowie deine Favoriten, wenn der Eintrag es erlaubt.</div>
    <div class="pbtns"><button id="dkPo">Alle Dokumente</button><button id="dkPs">Jetzt offline speichern</button><button id="dkPm">Meine Vorschläge</button></div></div>`}
function docPrefsBind(){if(!$('#dkPo'))return;$('#dkPo').onclick=()=>{prefs(false);togglePanel('docs',true)};
  $('#dkPs').onclick=async e=>{const b=e.target;b.disabled=true;try{await dkOffSync(me.docs.off,me.docs_cfg);toast('Offline-Stand nachgeführt.','ok')}finally{b.disabled=false}};
  $('#dkPm').onclick=async()=>{let r;try{r=await api('doc/sugs&mine=1')}catch(e){return fail(e)}const ST={open:'offen',taken:'übernommen',done:'erledigt',rejected:'abgelehnt'};
    const x=dlg('Meine Vorschläge',(r.list||[]).map(s=>`<div class="mrow" style="align-items:center;border-top:1px solid var(--line);padding:.35rem 0"><div style="flex:1;min-width:0"><b>${esc(s.doc_title||s.title||'Neuer Eintrag')}</b><div class="mut">${esc(s.folder)} · ${fmtDT(s.at)} · ${ST[s.state]||s.state}${s.reason?' – '+esc(s.reason):''}</div></div>${s.state==='open'?`<button data-dsr="${s.id}">Zurückziehen</button>`:''}</div>`).join('')||'<div class="mut">Noch keine Vorschläge. Vorschlagen kannst du im Fenster «Dokumente» bei einem Eintrag oder Ordner.</div>',async()=>{},'Schliessen');x.querySelector('[data-x]').remove();
    x.onclick=async ev=>{const b=ev.target.closest('[data-dsr]');if(b&&await ask('Vorschlag zurückziehen?'))api('doc/sug/remove',{id:+b.dataset.dsr}).then(()=>{x.remove();toast('Zurückgezogen.','ok')}).catch(fail)}}}
