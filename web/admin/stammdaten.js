// Verwaltung: Stammdaten exportieren und importieren (Issue #329). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Stammdaten (Issue #329) ---------- */
// Export: Kategorien und Einstellungen wählen, der Server liefert die Datei als JSON (masterdata/export), der Browser speichert sie.
// Import: Datei im Browser lesen, Kategorien, Einstellungen und Modus wählen; «Vorschau» rechnet den Import durch und rollt ihn zurück (dry), «Importieren» übernimmt ihn.
let mdD=null,mdF=null,mdFn='';
const mdNum=(o,c)=>Object.values(((o||{}).cats||{})[c]||{}).reduce((a,r)=>a+(Array.isArray(r)?r.length:0),0);
const mdChk=(attr,k,label,info,on,dis)=>`<label class="chk"><input type="checkbox" ${attr}="${esc(k)}"${on?' checked':''}${dis?' disabled':''}> <span>${esc(label)}${info?` <span class="mut">${info}</span>`:''}</span></label>`;
const mdSel=(el,attr)=>[...el.querySelectorAll(`input[${attr}]:checked`)].map(i=>i.getAttribute(attr));
const mdAll=(el,on)=>el.querySelectorAll('input[type=checkbox]:not(:disabled)').forEach(i=>i.checked=on);
async function loadMd(){const el=$('#sMd');try{mdD=await api('masterdata/info')}catch(e){return secErr(el,'Stammdaten',e)}renderMd()}
function renderMd(){const el=$('#sMd'),D=mdD,set=D.settings.filter(s=>s.set);
  el.innerHTML=`<h2>Stammdaten exportieren & importieren</h2><div class="mut">Einsatztypen, Gruppen, Rollen, feste Standorte, Fahrzeuge, Einsatzkonzepte, Checklisten und Einstellungen als Datei sichern und in ein anderes System übernehmen, z. B. vom Testsystem ins Produktivsystem oder zu einer Partnerorganisation. Personen, Einsätze, Dokumente, Passwörter und Schlüssel gehen nie mit.</div>
    <div class="scard md" data-nodirty><h3>Exportieren</h3>
      <div class="row aarrow"><button class="sec" id="mdXa">Alle</button><button class="sec" id="mdXn">Keine</button></div>
      <div id="mdXc" class="mdl">${D.cats.map(c=>mdChk('data-mdx',c.k,c.label,`(${c.n})${c.hint?' · '+esc(c.hint):''}`,c.n>0,!c.n)).join('')}</div>
      <details><summary>Einstellungen (${set.length})</summary><div id="mdXs" class="mdl">${set.map(s=>mdChk('data-mdxs',s.k,s.label,'',1)).join('')||'<div class="mut">Keine eigenen Einstellungen gespeichert.</div>'}</div></details>
      <div class="row"><button class="pri" id="mdX">Datei herunterladen</button></div></div>
    <div class="scard md" data-nodirty><h3>Importieren</h3><div class="mut">Einträge werden über ihre Bezeichnung zugeordnet (Gross-/Kleinschreibung egal): gleiche Bezeichnung = derselbe Eintrag. Verweise, z. B. die aufbietbaren Einsatzgruppen eines Einsatztyps, zeigen danach auf die Einträge gleicher Bezeichnung in diesem System; fehlt ein solcher, fällt der Verweis weg. Gelöscht wird nichts.</div>
      <div class="row aarrow"><button id="mdFb">Datei wählen …</button><input type="file" id="mdFi" accept=".json,application/json" hidden><span class="mut" id="mdFnm">${esc(mdFn)}</span></div>
      <div id="mdI"></div></div>`;
  const xc=$('#mdXc'),xs=$('#mdXs');
  $('#mdXa').onclick=()=>{mdAll(xc,true);mdAll(xs,true)};$('#mdXn').onclick=()=>{mdAll(xc,false);mdAll(xs,false)};
  $('#mdX').onclick=mdExport;
  $('#mdFb').onclick=()=>$('#mdFi').click();
  $('#mdFi').onchange=async e=>{const f=e.target.files[0];e.target.value='';if(!f)return;
    try{const j=JSON.parse(await f.text());if(!j||j.format!=='swiftwater-stammdaten')throw new Error('Das ist keine Datei mit Stammdaten');mdF=j;mdFn=f.name;$('#mdFnm').textContent=f.name;renderMdImp()}
    catch(x){mdF=null;toast(x instanceof SyntaxError?'Die Datei ist kein gültiges JSON':x.message,'err')}};
  if(mdF)renderMdImp()}
async function mdExport(){const b=$('#mdX'),cats=mdSel($('#mdXc'),'data-mdx'),settings=mdSel($('#mdXs'),'data-mdxs');
  if(!cats.length&&!settings.length)return toast('Bitte mindestens eine Kategorie oder Einstellung wählen','err');
  b.disabled=true;try{const o=await api('masterdata/export',{cats,settings}),d=new Date(o.at*1000),p=n=>String(n).padStart(2,'0');
    saveBlob(new Blob([JSON.stringify(o,null,1)],{type:'application/json'}),`stammdaten-${d.getFullYear()}-${p(d.getMonth()+1)}-${p(d.getDate())}.json`);toast('Datei erstellt','ok')}
  catch(e){fail(e)}b.disabled=false}
// Auswahl für den Import: nur Kategorien und Einstellungen, die in der Datei stecken; ohne Recht bzw. Benutzerrollen ohne Administrator gesperrt
function renderMdImp(){const el=$('#mdI'),F=mdF,D=mdD;if(!el||!F)return;
  const cats=D.cats.filter(c=>F.cats&&F.cats[c.k]),sets=D.settings.filter(s=>F.settings&&typeof F.settings[s.k]==='string');
  const why=c=>!c.can?'· dafür fehlt dir das Recht':c.admin&&!D.admin?'· nur für Administratoren':'';
  el.innerHTML=`<div class="mut">Datei vom ${esc(new Date(F.at*1000).toLocaleString(LOC))}${F.org?`, <span translate="no">${esc(F.org)}</span>`:''}${F.app?`, Version <span translate="no">${esc(F.app)}</span>`:''}</div>
    ${cats.length?`<div class="row aarrow"><button class="sec" id="mdIa">Alle</button><button class="sec" id="mdIn">Keine</button></div>`:''}
    <div id="mdIc" class="mdl">${cats.map(c=>{const dis=!c.can||(c.admin&&!D.admin);return mdChk('data-mdi',c.k,c.label,`(${mdNum(F,c.k)}) ${why(c)}`,!dis,dis)}).join('')||'<div class="mut">Keine Kategorien in der Datei.</div>'}</div>
    ${sets.length?`<details><summary>Einstellungen (${sets.length})</summary><div id="mdIs" class="mdl">${sets.map(s=>mdChk('data-mdis',s.k,s.label,s.can?'':'· dafür fehlt dir das Recht',0,!s.can)).join('')}</div></details>`:''}
    <div class="mdl"><label class="chk"><input type="radio" name="mdM" value="upd" checked> <span>Vorhandene aktualisieren und neue hinzufügen</span></label>
      <label class="chk"><input type="radio" name="mdM" value="add"> <span>Nur neue hinzufügen, vorhandene unverändert lassen</span></label></div>
    <div class="row aarrow"><button id="mdP">Vorschau</button><button class="pri" id="mdGo">Importieren</button></div><div id="mdR" aria-live="polite"></div>`;
  const ic=$('#mdIc');if($('#mdIa')){$('#mdIa').onclick=()=>{mdAll(ic,true);if($('#mdIs'))mdAll($('#mdIs'),true)};$('#mdIn').onclick=()=>{mdAll(ic,false);if($('#mdIs'))mdAll($('#mdIs'),false)}}
  $('#mdP').onclick=()=>mdImport(1);$('#mdGo').onclick=()=>mdImport(0)}
async function mdImport(dry){const cats=mdSel($('#mdIc'),'data-mdi'),settings=$('#mdIs')?mdSel($('#mdIs'),'data-mdis'):[],mode=(document.querySelector('input[name=mdM]:checked')||{}).value||'upd';
  if(!cats.length&&!settings.length)return toast('Bitte mindestens eine Kategorie oder Einstellung wählen','err');
  if(!dry&&!await ask('Stammdaten jetzt importieren?\n\n'+(mode==='upd'?'Vorhandene Einträge gleicher Bezeichnung werden mit den Angaben aus der Datei überschrieben, fehlende angelegt.':'Fehlende Einträge werden angelegt, vorhandene bleiben unverändert.')+' Das lässt sich nicht automatisch rückgängig machen; am besten vorher die betroffenen Stammdaten dieses Systems exportieren.'))return;
  const bs=[$('#mdP'),$('#mdGo')];bs.forEach(b=>b.disabled=true);
  try{const r=await api('masterdata/import',{data:mdF,cats,settings,mode,dry});mdRes(r);if(!dry)toast('Stammdaten importiert','ok')}catch(e){fail(e)}
  bs.forEach(b=>{if(b)b.disabled=false})}
function mdRes(r){const el=$('#mdR');if(!el)return;const lb=k=>k==='settings'?'Einstellungen':((mdD.cats.find(c=>c.k===k)||{}).label||k);
  el.innerHTML=`<h3>${r.dry?'Vorschau (noch nichts übernommen)':'Importiert'}</h3><div class="tw"><table><thead><tr><th>Kategorie</th><th>Neu</th><th>Aktualisiert</th><th>Unverändert</th></tr></thead>
    <tbody>${Object.entries(r.res).map(([k,x])=>`<tr><td>${esc(lb(k))}</td><td>${x.new}</td><td>${x.upd}</td><td>${x.skip}</td></tr>`).join('')}</tbody></table></div>
    ${r.drop?`<div class="mut">${r.drop} Verweise ohne Gegenstück in diesem System fallen weg (z. B. Personen, Dokumente oder Einsatzgruppen, die es hier nicht gibt).</div>`:''}
    ${r.warn.map(w=>`<div class="mut">⚠️ ${esc(w)}</div>`).join('')}`}
