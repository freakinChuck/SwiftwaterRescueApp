// Verwaltung: After Action Review (Issue #55, #103). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- After Action Review (Issue #55) ---------- */
// Je beendetem Einsatz Angaben erfassen (Felder frei definierbar unter «After Action Review einrichten») und das Dokument im Browser erzeugen:
// Word (.docx, Office Open XML mit JSZip) oder PDF (jsPDF mit AutoTable). Beide nutzen dasselbe Modell (aarModel); die Bibliotheken laden erst beim Herunterladen.
let aarC=null; // Einstellungen (aar/cfg), geladen mit der Einsatzstatistik
const AAR_LIB={zip:'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js',pdf:'https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js',at:'https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js'};
const aarJs={};const loadJs=u=>aarJs[u]=aarJs[u]||new Promise((ok,no)=>{const s=document.createElement('script');s.src=u;s.onload=ok;s.onerror=()=>{delete aarJs[u];no(new Error('Bibliothek für das Dokument konnte nicht geladen werden (Verbindung?)'))};document.head.appendChild(s)});
const aarDt=t=>t?new Date(t*1000).toLocaleString(LOC,{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):'–';
const aarTm=t=>t?new Date(t*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'}):'–';
const aarMin=s=>s==null?'–':Math.round(s/60)+' min';
// Status in der Einsatzstatistik: rel = freigegeben, nr = nicht relevant, wip = in Arbeit (Angaben gespeichert), open = noch nichts
const aarSt=x=>x.aar_st===1?'rel':x.aar_st===2?'nr':x.aar_at?'wip':'open';
const aarChip=x=>x.aar_lock?'<span title="Der Einsatz ist anonymisiert">AAR nicht mehr möglich</span>':({rel:'<span class="rv">AAR freigegeben</span>',nr:'<span>AAR nicht relevant</span>',wip:`<span class="wip" title="Zuletzt bearbeitet ${aarDt(x.aar_at)}">AAR in Arbeit</span>`,open:'<span>noch kein AAR</span>'})[aarSt(x)];
// Knöpfe: Erfassen/Bearbeiten (nicht bei freigegebenen, die sind gesperrt), Ansehen (dort auch Freigabe), Word/PDF gemäss Einstellung dl (je Format und Zustand wip, rel, nr)
let myB={}; // Knöpfe in «Meine Einsätze» (my_btns); dort gilt das statt der Einstellung dl
const aarDlOk=(k,s)=>!!aarC.cfg.dl[k][s==='open'?'wip':s];
const aarDlBtns=(id,p,s,ok=aarDlOk)=>(ok('docx',s)?`<button data-${p}w="${id}" title="Als Word-Dokument herunterladen">Word</button>`:'')+(ok('pdf',s)?`<button data-${p}p="${id}" title="Als PDF herunterladen">PDF</button>`:'');
function aarBtns(x){if(x.aar_seal||x.aar_lock)return'';const s=aarSt(x);
  const b=`${s!=='rel'&&can('aar')?`<button data-ae="${x.id}" title="After Action Review ${s==='wip'?'bearbeiten':'erfassen'}">${s==='wip'?'Bearbeiten':'Erfassen'}</button>`:''}${s!=='nr'?`<button data-av="${x.id}" title="Ansehen${can('aar_rel')?(s==='rel'?', Freigabe zurücknehmen':', freigeben'):''}">Ansehen</button>`:''}${aarDlBtns(x.id,'a',s)}`;return b?`<span class="bg"><span class="bl">AAR</span>${b}</span>`:''}
// AAR-Arbeitsplatz (Issue #103): Vollbild, links das Formular mit allen Feldern der Einstellungen (leere werden nicht gespeichert),
// rechts Register mit Einsatzdaten (Log, Replay), Einsatzfeedback (anfordern, erinnern, Antworten) und Einsatzlog mit Suche.
// Speichern lässt den Arbeitsplatz offen; Log, Replay und Dialoge öffnen darüber (z-index unter #replay/#bigLog).
async function aarEdit(id,row){let x;try{x=await api('aar/get&id='+id);await aarImgs(x)}catch(e){return fail(e)}const i=x.inc,F=aarC.cfg.fields;let chg=false,dirty=false;
  const inp=f=>{const v=x.data[f.id]??'',a=`data-af="${f.id}" id="af${f.id}"`;
    switch(f.type){case'area':return`<textarea ${a} rows="3">${esc(v)}</textarea>`;
      case'date':return`<input type="date" ${a} value="${esc(v)}">`;case'time':return`<input type="time" ${a} value="${esc(v)}">`;
      case'number':return`<input type="number" step="any" ${a} value="${esc(v)}">`;
      case'select':return`<select ${a}><option value="">–</option>${f.opts.map(o=>`<option ${o===v?'selected':''}>${esc(o)}</option>`).join('')}${v&&!f.opts.includes(v)?`<option selected>${esc(v)}</option>`:''}</select>`;
      case'check':return`<select ${a}><option value="">–</option><option value="1" ${v==='1'?'selected':''}>Ja</option><option value="0" ${v==='0'?'selected':''}>Nein</option></select>`;
      default:return`<input ${a} value="${esc(v)}" maxlength="2000">`}};
  // kurze Angaben nebeneinander, Texte über die ganze Breite: Hinweis und Knopf für Bilder teilen sich die Zeile unter dem Feld
  const hint=f=>f.hint?`<small>${esc(f.hint)}</small>`:'';let form='',sh='';const flush=()=>{if(sh)form+=`<div class="aarsh">${sh}</div>`;sh=''};
  for(const f of F){if(f.type!=='head'&&f.type!=='img'&&f.type!=='area'){sh+=`<label class="mut" for="af${f.id}"><span class="aarlb">${esc(f.label)}</span>${inp(f)}${hint(f)}</label>`;continue}flush();
    form+=f.type==='head'?`<h3 class="aarq">${esc(f.label)}</h3>`:f.type==='img'?`<div class="mut">${esc(f.label)}<div class="aarimgs" data-aimg="${f.id}"></div>${hint(f)}</div>`:`<div class="aara"><label class="mut" for="af${f.id}"><span class="aarlb">${esc(f.label)}</span>${inp(f)}</label><div class="aarft mut">${hint(f)}<div class="aarimgs" data-aimg="${f.id}"></div></div></div>`}flush();
  const d=dlg('After Action Review – '+i.message,`<div class="mut">${esc(kindOf(i).name)} vom ${aarDt(i.alarm_at)}, Dauer ${aarMin(i.ended_at-i.alarm_at)}, ${x.people.length} Einsatzkräfte${x.updated?` · zuletzt bearbeitet ${aarDt(x.updated)} von ${esc(x.updated_by||'?')}`:''}</div>
    ${x.status===2?'<div class="mut"><b>Als nicht relevant markiert.</b> Speichern macht es wieder zu einem Review in Arbeit.</div>':''}
    ${form||'<div class="mut">Es sind noch keine Felder eingerichtet (Auswertung → After Action Review einrichten).</div>'}`,
    async()=>{},'Speichern','Schliessen');
  d.classList.add('aarws');d.firstElementChild.classList.add('aarf');aiAar(d,x,id,F);
  F.filter(f=>f.type==='img'||f.type==='area').forEach(f=>aarImgEdit(d,x,id,f.id,()=>chg=true,f.type==='area'?$(`textarea[data-af="${f.id}"]`,d):null));
  const collect=()=>{const data={};d.querySelectorAll('[data-af]').forEach(e=>data[e.dataset.af]=e.value);return data};
  d.addEventListener('input',e=>{if(e.target.dataset&&e.target.dataset.af!=null)dirty=true});
  // Speichern: bleibt offen; Schliessen fragt bei ungespeicherten Angaben nach
  const ok=$('[data-ok]',d);ok.onclick=async()=>{if(ok.disabled)return;ok.disabled=true;try{await api('aar/save',{id,data:collect()});dirty=false;chg=true;toast('After Action Review gespeichert.','ok')}catch(e){fail(e)}finally{ok.disabled=false}};
  $('[data-x]',d).onclick=async()=>{if(dirty&&!await ask('Ungespeicherte Angaben verwerfen?'))return;d.remove();if(chg)loadStats()};
  // Speichern und freigeben (Recht aar_rel), Nicht relevant (erfasste Angaben bleiben gespeichert)
  if(can('aar_rel'))aarBtn(d,'Speichern und freigeben','',async()=>{if(!await ask('Speichern und freigeben?\n\nDas Review ist danach abgeschlossen und gesperrt, und alle Teilnehmenden sehen es unter «Meine Einsätze» (Namen gemäss «Einsicht für Einsatzkräfte»). Offene Feedback-Anfragen enden. Zum Ändern muss die Freigabe zurückgenommen werden.'))return false;
    await api('aar/save',{id,data:collect()});await api('aar/status',{id,status:1});toast('After Action Review freigegeben.','ok');loadStats()});
  if(x.status!==2)aarBtn(d,'Nicht relevant','sec',async()=>{if(!await ask('Als nicht relevant markieren?\n\nEs zählt dann nicht mehr als offen. Die Angaben im Formular werden gespeichert, das Review lässt sich jederzeit wieder erfassen.'))return false;
    await api('aar/save',{id,data:collect()});await api('aar/status',{id,status:2});toast('Als nicht relevant markiert.','ok');loadStats()});
  // Aufbau: Karte = linke Spalte (Formular) + rechte Spalte (Register)
  const card=d.firstElementChild,left=document.createElement('div'),side=document.createElement('div');left.className='aarwl';side.className='aarwr';
  left.append(...card.childNodes);card.append(left,side);aarSide(side,x,id,row,()=>chg=true)}
// Rechte Spalte des Arbeitsplatzes; tab gemerkt pro Gerät (sw_aartab)
// Checklisten und Mängel (Issue #248, chkDoc): [Titel, Spalten, Zeilen, Breiten] für Ansicht, Word und PDF
function aarChkT(x){const C=x.chk||{runs:[],defects:[]};
  return [['Checklisten',['Checkliste','Fahrzeug bzw. Person','Stand','Erledigt'],(C.runs||[]).map(r=>[r.name,r.veh||r.who||'–',r.n+' von '+r.total+' Punkten',r.done_at?aarTm(r.done_at)+(r.done_by?' · '+r.done_by:''):'offen']),[1500,1300,1000,1200]],
    ['Mängel',['Fahrzeug','Punkt','Mangel','Gemeldet','Stand'],(C.defects||[]).map(d=>[d.veh||'–',(d.list?d.list+': ':'')+(d.item||'–'),d.note+(d.rel?' (einsatzrelevant)':''),aarTm(d.at)+(d.by?' · '+d.by:''),d.fixed_at?'behoben':'offen']),[900,1200,1700,1100,600]]]}
function aarSide(el,x,id,row,changed){const i=x.inc;let tab='inc',fb=null,q='';try{tab=localStorage.getItem('sw_aartab')||'inc'}catch(e){}
  const title=`${kindOf(i).name} – ${i.message}`,lg=can('stats');
  const kv=r=>`<table class="aarkv">${r.map(([k,v])=>`<tr><th>${esc(k)}</th><td>${v}</td></tr>`).join('')}</table>`;
  const incHtml=()=>{const res=x.rescuees.filter(r=>!r.removed);return`<div class="row">${lg?`<button data-wl>Einsatzlog (Gross)</button>`:''}${lg&&i.recorded?`<button data-wr>Replay</button>`:''}</div>
    ${kv([['Einsatztyp',kindBadge(i)],...(i.plan?[['Vorbereitete Übung',esc(i.plan)]]:[]),['Alarmmeldung',esc(i.message)],['Alarmeingang',aarDt(i.alarm_at)],['Einsatzende',aarDt(i.ended_at)],['Dauer',aarMin(i.ended_at-i.alarm_at)],
      ['Ausgelöst von',esc(i.creator||'–')],['Erste Annahme nach',aarMin(i.first_accept==null?null:i.first_accept-i.alarm_at)],['Suchgebiet erreicht nach',aarMin(i.first_area==null?null:i.first_area-i.alarm_at)],
      ...(i.flow_ms!=null?[['Fliessgeschwindigkeit',fmtSpd(i.flow_ms)]]:[]),...(i.lat!=null?[['PLS des Einsatzes',fmtC(i.lat,i.lon,'lv95')]]:[])])}
    <h4>Einsatzkräfte (${x.people.length})</h4>${x.people.length?`<div class="tw"><table><thead><tr><th>Name</th><th>Einrückoption</th><th>Spezialrolle</th><th>Eingerückt</th><th>Ausgetreten</th></tr></thead><tbody>${x.people.map(p=>`<tr><td>${esc(p.name)}</td><td>${esc(p.mode||'–')}</td><td>${esc(p.role||'–')}</td><td>${aarTm(p.joined)}</td><td>${p.left_at?aarTm(p.left_at):'–'}</td></tr>`).join('')}</tbody></table></div>`:'<div class="mut">Keine</div>'}
    ${res.length?`<h4>Rettlinge (${res.length})</h4><ul class="aarul">${res.map(r=>`<li><b>${esc(r.name||'Unbekannter Rettling')}</b>${r.descr?' – '+esc(r.descr):''} <span class="mut">${r.rescued_at?'gerettet '+aarTm(r.rescued_at):r.lat!=null?'Fundort bekannt '+aarTm(r.loc_at):'vermisst'}</span></li>`).join('')}</ul>`:''}
    ${x.externals.length?`<h4>Externe Einsatzkräfte (${x.externals.length})</h4><ul class="aarul">${x.externals.map(e=>`<li><b>${esc(e.name)}</b>${e.role?' – '+esc(e.role):''} <span class="mut">${aarTm(e.created)} – ${e.removed?aarTm(e.removed):'Ende'}</span></li>`).join('')}</ul>`:''}
    ${(x.st||[]).length?`<h4>Statusverlauf (${x.st.length})</h4><div class="tw"><table><thead><tr><th>Zeit</th><th>Name</th><th>Status</th><th>Ziel</th></tr></thead><tbody>${x.st.map(w=>`<tr>${aarStRow(w).map(v=>`<td>${esc(v)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`:''}
    ${(x.wt||[]).length?`<h4>Wasserzeiten (${x.wt.length})</h4><div class="tw"><table><thead><tr><th>Name</th><th>Im Wasser</th><th>Dauer</th><th>Kälteschutz, Temperatur</th><th>Richtwert</th></tr></thead><tbody>${x.wt.map(w=>`<tr>${aarWtRow(w).map(v=>`<td>${esc(v)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`:''}
    ${aarChkT(x).map(([t,head,rows])=>rows.length?`<h4>${esc(t)} (${rows.length})</h4><div class="tw"><table><thead><tr>${head.map(h=>`<th>${esc(h)}</th>`).join('')}</tr></thead><tbody>${rows.map(r=>`<tr>${r.map(v=>`<td>${esc(v)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`:'').join('')}`};
  const FQ=()=>(fb?fb.fields:[]).filter(f=>f.type!=='head');
  const fbHtml=()=>{if(!fb)return'<div class="mut">Wird geladen …</div>';const r=fb.req,a=fb.answers;
    if(!fb.on&&!r&&!a.length)return'<div class="mut">Das Einsatzfeedback ist ausgeschaltet (Auswertung → After Action Review einrichten).</div>';
    const st=r?`<div class="fbst">${r.open?`<b>Offen bis ${aarDt(r.until_at)}</b>`:`<b>${r.closed_at?'Abgeschlossen am '+aarDt(r.closed_at):'Frist abgelaufen am '+aarDt(r.until_at)}</b>`}<div class="mut">Angefordert am ${aarDt(r.created)}${r.by?' von '+esc(r.by):' (automatisch beim Einsatzende)'}${r.reminded?` · erinnert am ${aarDt(r.reminded)}`:''}</div>
      <div>${r.answered} von ${r.asked} haben geantwortet${r.pending.length?`<span class="mut"> · ausstehend: ${r.pending.map(esc).join(', ')}</span>`:''}</div>${r.note?`<div class="mut">Mitteilung: ${esc(r.note)}</div>`:''}</div>`:'<div class="mut">Noch nicht angefordert.</div>';
    const form=fb.on?`<div class="fbrq"><label class="mut">Frist (Tage)<input type="number" id="fbRd" min="1" max="90" value="${fb.days}"></label><label class="mut">Mitteilung an die Einsatzkräfte (optional)<input id="fbRn" maxlength="500" value="${esc(r&&r.note||'')}"></label>
      <div class="row"><button class="pri" id="fbRq">${r?(r.open?'Erinnern':'Erneut anfordern'):'Feedback anfordern'}</button>${r&&r.open?'<button id="fbRc">Abschliessen</button>':''}</div>
      <div class="mut">${r?'Benachrichtigt alle Gefragten ohne Antwort erneut und setzt die Frist neu.':`Fragt ${fb.people} ${fb.people===1?'Einsatzkraft':'Einsatzkräfte'} mit Konto (alle, die teilgenommen haben).`}</div></div>`:'';
    const ans=a.length?a.map(v=>`<div class="fba"><b>${esc(v.name)}</b> <span class="mut">${aarDt(v.at)}</span>${kv(FQ().map(f=>[f.label,aarV(f,v.data[f.id])]).filter(r=>r[1]).map(([k,t])=>[k,esc(t).replace(/\n/g,'<br>')]))}</div>`).join(''):'<div class="mut">Noch keine Antworten.</div>';
    const per=FQ().filter(f=>f.type==='select'||f.type==='check').map(f=>{const n={};a.forEach(v=>{const t=aarV(f,v.data[f.id]);if(t)n[t]=(n[t]||0)+1});const e=Object.entries(n);return e.length?[f.label,e.map(([k,c])=>`${esc(k)}: ${c}`).join(' · ')]:null}).filter(Boolean);
    return st+form+(per.length?`<h4>Übersicht</h4>`+kv(per):'')+`<h4>Antworten (${a.length})</h4>${fb.anon?'<div class="mut">Ohne Namen (Einstellung).</div>':''}${ans}`};
  const logHtml=()=>{const L=x.log.filter(l=>!q||(l.text+' '+(l.name||'')).toLowerCase().includes(q));
    return`<input id="awQ" placeholder="Im Einsatzlog suchen" value="${esc(q)}"><div class="mut">${L.length} von ${x.log.length} Einträgen</div><div class="aarlog">${L.map(l=>`<div><span class="mut">${aarTm(l.ts)}</span> <b>${esc(l.name||'System')}</b> ${esc(l.text)}</div>`).join('')||'<div class="mut">Keine Einträge</div>'}</div>`};
  const draw=()=>{const n=fb?fb.answers.length:(x.fb||[]).length;
    el.innerHTML=`<div class="mtabs aartabs">${[['inc','Einsatz'],['fb',`Feedback (${n})`],['log',`Log (${x.log.length})`]].map(([k,l])=>`<button data-wt="${k}" class="${k===tab?'on':''}">${l}</button>`).join('')}</div><div class="aarwb">${tab==='inc'?incHtml():tab==='fb'?fbHtml():logHtml()}</div>`;
    el.querySelectorAll('[data-wt]').forEach(b=>b.onclick=()=>{tab=b.dataset.wt;try{localStorage.setItem('sw_aartab',tab)}catch(e){}draw();if(tab==='fb'&&!fb)load()});
    const wl=$('[data-wl]',el);if(wl)wl.onclick=()=>openLog(id,'Log – '+title,row?!!row.log_anon||!!row.view_anon:!!i.log_anon,false,row);
    const wr=$('[data-wr]',el);if(wr)wr.onclick=()=>openReplay(id);
    const qi=$('#awQ',el);if(qi)qi.oninput=()=>{q=qi.value.trim().toLowerCase();const p=qi.selectionStart;draw();const n=$('#awQ',el);n.focus();n.setSelectionRange(p,p)};
    const rq=$('#fbRq',el);if(rq)rq.onclick=async()=>{if(rq.disabled)return;rq.disabled=true;try{const r=await api('aar/fb/request',{id,days:+$('#fbRd',el).value,note:$('#fbRn',el).value});fb=r;changed();toast(r.sent?`${r.sent} ${r.sent===1?'Person':'Personen'} benachrichtigt.`:'Alle haben bereits geantwortet; Frist neu gesetzt.','ok');draw()}catch(e){fail(e);rq.disabled=false}};
    const rc=$('#fbRc',el);if(rc)rc.onclick=async()=>{if(!await ask('Feedback abschliessen?\n\nEs sind danach keine weiteren Antworten möglich. Erneut anfordern öffnet es wieder.'))return;try{fb=await api('aar/fb/close',{id});draw()}catch(e){fail(e)}}};
  const load=()=>api('aar/fb&id='+id).then(r=>{fb=r;if(el.isConnected)draw()}).catch(e=>{fb={on:0,req:null,answers:[],fields:[],people:0};draw();fail(e)});
  draw();load()}
// AI-Assistent (Issue #111) bei der Übungsvorbereitung: Hinweise und vorgeschlagene Elemente, die sich per Auswahl direkt erstellen lassen.
// Der Server rechnet die Standorte aus Bezugspunkt und Versatz (aiPlanEls); Verweise auf andere Vorschläge (N…) ersetzt das Erstellen durch die neuen IDs, der Reihe nach.
// Fenster breit: Anforderungen zuoberst, rechts eine Vorschaukarte mit den bestehenden Elementen und festen Standorten (exMap) und den angehakten Vorschlägen (gestrichelt).
function aiPlan(p,fp){const can=!p.ended_at;let cur=null,d=null,m=null,lay=null;
  const dist=e=>{const m=Math.round(Math.hypot(e.east_m,e.north_m));if(m<10)return'bei';const c=['N','NO','O','SO','S','SW','W','NW'][Math.round(((Math.atan2(e.east_m,e.north_m)*180/Math.PI+360)%360)/45)%8];
    return`ca. ${m>=1000?(m/1000).toLocaleString(LOC,{maximumFractionDigits:1})+' km':m+' m'} ${c} von`};
  const ok=e=>!!e.ll&&!e.done;
  // Lage am Gewässer (aiPlanEls): riv = Fliessdistanz ab dem Bezugspunkt (negativ = flussaufwärts), side = Abstand von der Flussmitte (positiv = rechts in Fliessrichtung)
  const km=m=>m>=1000?(m/1000).toLocaleString(LOC,{maximumFractionDigits:1})+' km':Math.round(m/10)*10+' m';
  const sd=e=>Math.abs(e.side||0)>=5?`, ${Math.abs(e.side)} m ${e.side>0?'rechts':'links'} der Flussmitte`:'';
  const riv=e=>e.riv!=null?`${Math.abs(e.riv)<10?'bei':`ca. ${km(Math.abs(e.riv))} ${e.riv>0?'flussabwärts':'flussaufwärts'} von`} «${esc(e.at)}»${e.water?` (${esc(e.water)})`:''}${sd(e)}${e.short?' <span class="aierr">Gewässernetz endet vorher</span>':''}`
    :`${dist(e)} «${esc(e.at)}»${e.snap?` · aufs Gewässer${e.water?` «${esc(e.water)}»`:''} gesetzt${sd(e)}`:''}${e.nonet?` <span class="aierr">${e.nonet==='far'?'Bezugspunkt nicht am Gewässer':'Gewässernetz nicht erreichbar'}, Lage nur nach Himmelsrichtung</span>`:''}`;
  const info=e=>[e.kind==='extdel'?`bei «${esc(e.at)}»`:e.ll?riv(e):'<span class="aierr">ohne Bezugspunkt, nicht übernehmbar</span>',
    e.kind==='seen'?(e.of==='new'?`neuer Rettling «${esc(e.name)}»`:e.of==='unk'?'unbekannter Rettling':`Rettling «${esc(e.of_label)}»`):'',
    e.kind==='ext'&&e.role?esc(e.role):'',e.auto!=null?`automatisch ${e.auto} min nach dem Start`:'Freigabe von Hand',e.ago?`PLS ${e.ago} min vor der Freigabe`:''].filter(Boolean).join(' · ');
  const show=r=>{cur=r;const E=r.els||[];return`${r.text?`<div class="aitx">${aiFmt(r.text)}</div>`:''}${E.length?`<b>Vorgeschlagene Elemente</b><div class="aiels">${E.map((e,i)=>`<label class="aiel"><input type="checkbox" data-aie="${i}" ${ok(e)&&!e.off?'checked':''} ${ok(e)&&can?'':'disabled'}>
      <span><b><span class="gdot" style="background:${EXC[e.kind]}"></span>${esc(EXK[e.kind])}: ${esc(e.label)}</b>${e.done?' <span style="color:var(--ok)">✓ erstellt</span>':''}<small class="mut">${info(e)}</small>${e.msg?`<small>Meldung: ${esc(e.msg)}</small>`:''}</span></label>`).join('')}</div>
      <div class="mut aih">${can?'Standorte sind Näherungen aus Bezugspunkt und Abstand: nach dem Erstellen auf der Karte prüfen und im Element verschieben.':'Die Übung ist beendet, es lassen sich keine Elemente mehr erstellen.'}</div>`:''}`};
  const apply=async r=>{const A=r.els||[];if(!A.length)return aiCopy(r.text);const E=A.filter(e=>ok(e)&&!e.off);if(!E.length)throw new Error('Kein Element ausgewählt');
    const id={};A.forEach(e=>{if(e.done)id[e.key]=e.done});const rf=v=>/^E\d+$/.test(v||'')?+v.slice(1):id[v];let n=0;
    try{for(const e of E){const b={plan_id:p.id,kind:e.kind,label:e.label,msg:e.msg,auto:e.auto,ago:e.ago};
        if(e.kind==='extdel'){b.ref_id=rf(e.of);if(!b.ref_id)throw new Error('die externe Einsatzkraft dazu ist nicht erstellt')}else{b.lat=e.ll[0];b.lon=e.ll[1]}
        if(e.name!=null)b.name=e.name;if(e.descr!=null)b.descr=e.descr;if(e.kind==='ext'){b.role_id=e.role_id;b.abbr=e.abbr}
        if(e.kind==='seen'){b.ref_id=e.of==='new'||e.of==='unk'?e.of:rf(e.of);if(!b.ref_id)throw new Error('der gesichtete Rettling ist nicht erstellt')}
        try{const x=await api('ex/inject/save',b);e.done=x.id;id[e.key]=x.id;n++}catch(err){throw new Error(`«${e.label}»: ${err.message}`)}}}
    catch(err){if(n){loadEx();A.forEach((e,j)=>{const c=$(`[data-aie="${j}"]`,d);if(c&&e.done){c.checked=false;c.disabled=true}})}
      throw new Error(`${n?`${n} ${n===1?'Element':'Elemente'} erstellt, dann `:''}nicht erstellt: ${err.message}`)}
    draw(false);exMapOpen.add(p.id);loadEx();toast(`${n} ${n===1?'Element':'Elemente'} erstellt. Bitte die Standorte auf der Karte prüfen.`,'ok')};
  const base=p.injects.filter(j=>j.lat!=null).map(j=>[j.lat,j.lon]).concat(...exPlaces(p,fp||[]).map(f=>f.pts||[[f.lat,f.lon]]));
  const side=box=>{box.innerHTML='<div class="aimap"></div><div class="mut aim">Bestehende Elemente und Standorte der Übung; Vorschläge mit ✨ und gestricheltem Rand, nur die angehakten.</div>';
    m=exMap(p,$('.aimap',box),fp||[]);lay=L.layerGroup().addTo(m);if(window.ResizeObserver)new ResizeObserver(()=>m.invalidateSize()).observe(box)};
  const draw=fit=>{if(!m)return;lay.clearLayers();const A=cur&&cur.els||[],E=A.filter(e=>e.ll&&(e.done||!e.off));
    const at=v=>{const j=/^E\d+$/.test(v||'')&&p.injects.find(x=>x.id===+v.slice(1));if(j)return[j.lat,j.lon];const e=E.find(x=>x.key===v);return e?e.ll:null};
    E.filter(e=>e.kind==='seen').forEach(e=>{const r=at(e.of);if(r)L.polyline([r,e.ll],{color:EXC.seen,weight:2,dashArray:'6 6'}).addTo(lay)});
    E.forEach(e=>L.circleMarker(e.ll,{radius:e.kind==='extdel'?12:9,color:EXC[e.kind],weight:3,dashArray:e.done?null:'4 3',fillColor:EXC[e.kind],fillOpacity:e.kind==='extdel'?0:.35})
      .bindTooltip('✨ '+(e.kind==='extdel'?'entfernt: ':'')+esc(e.label)+(e.done?' (erstellt)':''),{permanent:true,direction:e.kind==='extdel'?'bottom':'top',offset:[0,e.kind==='extdel'?12:-8]}).addTo(lay));
    const all=base.concat(E.map(e=>e.ll));if(fit&&all.length)m.fitBounds(L.latLngBounds(all),{padding:[40,40],maxZoom:16})};
  d=aiPanel({title:'Vorschläge – '+p.title,req:{fn:'plan',id:p.id},show,apply:can?apply:null,applyText:'Ausgewählte Elemente erstellen',chat:aiOn('chat',aiPk(p)),
    qLabel:'Anforderungen an die Übung (optional)',qRows:5,qPh:'z. B. zwei Rettlinge, einer erst nach 30 min gesichtet; Posten der Feuerwehr an der Brücke, der nach 45 min abzieht; Schwerpunkt Kommunikation',
    side,after:r=>{if(!r)cur=null;draw(true)}});
  d.addEventListener('change',e=>{const i=e.target.dataset&&e.target.dataset.aie;if(i!=null&&cur&&cur.els[i]){cur.els[i].off=!e.target.checked;draw(false)}})}
// AI-Assistent (Issue #111) im AAR-Formular: ✨ je Textfeld (überarbeitet vorhandenen Text) und «Entwurf für leere Felder»;
// begleitend wird der Entwurf für die leeren Felder beim Öffnen vorbereitet. Übernehmen füllt nur das Formular, gespeichert wird wie immer.
function aiAar(d,x,id,F){const m=aiMi('aar',x),ch=aiMi('chat',x)!=='off';if(m==='off')return;const T=F.filter(f=>f.type==='text'||f.type==='area'),L=k=>(F.find(f=>f.id===k)||{}).label||k;if(!T.length)return;
  const el=k=>$(`[data-af="${k}"]`,d),show=r=>Object.entries(r.fields||{}).map(([k,v])=>`<div class="aif"><b>${esc(L(k))}</b><div class="aitx">${aiFmt(v)}</div></div>`).join('')||'<div class="mut">Kein Vorschlag.</div>';
  const put=(r,over)=>{let n=0,skip=0;for(const[k,v]of Object.entries(r.fields||{})){const e=el(k);if(!e)continue;if(!over&&e.value.trim()){skip++;continue}e.value=v;e.dispatchEvent(new Event('input',{bubbles:true}));n++}
    toast(n?`${n} ${n===1?'Feld':'Felder'} übernommen${skip?`, ${skip} bereits ausgefüllte nicht überschrieben`:''}. Bitte prüfen und speichern.`:'Nichts übernommen: die Felder sind inzwischen ausgefüllt.',n?'ok':'info')};
  const bar=document.createElement('div');bar.className='aibar';bar.innerHTML='<button class="aib" data-aia>✨ Entwurf für leere Felder</button><span class="mut" style="font-size:.82rem">Der AI-Assistent schlägt Texte aus Einsatzdaten und Einsatzlog vor. Übernommenes wird erst mit «Speichern» gespeichert.</span>';
  const card=d.firstElementChild;card.insertBefore(bar,card.children[2]||null);let pre=null;const ba=$('[data-aia]',bar);
  ba.onclick=()=>aiPanel({title:'Entwurf für leere Felder',req:{fn:'aar',id},pre,show,apply:r=>{put(r,false);return false},applyText:'In leere Felder übernehmen',chat:ch});
  for(const f of T){const e=el(f.id);if(!e)continue;const b=document.createElement('button');b.type='button';b.className='aib ico';b.textContent='✨';b.title='Vorschlag des AI-Assistenten für «'+f.label+'»'+(f.type==='area'?' (vorhandener Text wird überarbeitet)':'');
    b.onclick=ev=>{ev.preventDefault();aiPanel({title:f.label,req:{fn:'aar',id,field:f.id},show,apply:r=>{put(r,true);return false},chat:ch})};
    const lb=e.closest('label');(lb&&$('.aarlb',lb)||e.parentNode).append(b)}
  if(m==='comp')aiAuto({fn:'aar',id}).then(r=>{if(r&&ba.isConnected&&Object.keys(r.fields||{}).length){pre=r;ba.classList.add('rdy');ba.textContent=`✨ Entwurf für ${Object.keys(r.fields).length} leere Felder bereit`}})}
// Bilder (Feldart img): werden sofort gespeichert (nicht erst mit «Speichern»), Inhalt einzeln über aar/img geladen und hier zwischengespeichert
const aarIC={};
const aarImgs=(x,my)=>Promise.all((x.imgs||[]).map(async m=>{m.src=await(aarIC[m.id]=aarIC[m.id]||api('aar/img&id='+m.id+(my?'&my=1':'')).then(r=>r.src).catch(e=>{delete aarIC[m.id];throw e}))}));
// Fotos des Einsatzes (Issue #305), einmal je Einsatz geladen; ohne Recht bzw. Funktion leer
const aarPhC={};const aarPh=id=>aarPhC[id]=aarPhC[id]||api('photos/list&id='+id).then(r=>r.list||[]).catch(()=>[]);
// Foto verkleinern: höchstens 1600 px, JPEG (weisser Hintergrund für transparente PNG)
const aarPhoto=file=>new Promise((ok,no)=>{const u=URL.createObjectURL(file),im=new Image();
  im.onload=()=>{const w0=im.naturalWidth||1600,h0=im.naturalHeight||1200,k=Math.min(1,1600/Math.max(w0,h0)),c=document.createElement('canvas');c.width=Math.max(1,Math.round(w0*k));c.height=Math.max(1,Math.round(h0*k));
    const g=c.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,c.width,c.height);g.drawImage(im,0,0,c.width,c.height);URL.revokeObjectURL(u);let q=.85,s=c.toDataURL('image/jpeg',q);while(s.length>3900000&&q>.4)s=c.toDataURL('image/jpeg',q-=.15);ok(s)};
  im.onerror=()=>{URL.revokeObjectURL(u);no(new Error('Das Bild konnte nicht gelesen werden'))};im.src=u});
// Marke [Bild <id>] an der Cursorstelle auf eine eigene Zeile setzen (ohne Cursor bisher: ans Ende); die Marke zeigt im Dokument das Bild an dieser Stelle
function aarIns(ta,s){const v=ta.value,a=ta.dataset.t?ta.selectionEnd:v.length,pre=v.slice(0,a),post=v.slice(a),t=(pre&&!pre.endsWith('\n')?'\n':'')+s+(post&&!post.startsWith('\n')?'\n':'');
  ta.value=pre+t+post;ta.dataset.t='1';ta.setSelectionRange(pre.length+t.length,pre.length+t.length)}
// ta = Textfeld (Feldart area): Bilder stehen dort im Text; ohne ta Feldart img
function aarImgEdit(d,x,id,fid,changed,ta){const el=$(`[data-aimg="${fid}"]`,d);
  if(ta){ta.addEventListener('focus',()=>ta.dataset.t='1',{once:true});
    ta.addEventListener('paste',e=>{const fs=[...(e.clipboardData?.files||[])].filter(f=>f.type.startsWith('image/'));if(fs.length){e.preventDefault();add(fs)}})}
  const add=async fs=>{const b=$('[data-aia]',el);b.disabled=true;
    try{for(const [n,f] of fs.entries()){b.textContent=`Lädt hoch … ${n+1}/${fs.length}`;const cap=f.cap||'',src=await aarPhoto(f.blob?await f.blob():f),r=await api('aar/img/add',{id,field:fid,src,caption:cap});aarIC[r.id]=Promise.resolve(src);x.imgs.push({id:r.id,field:fid,caption:cap,w:r.w,h:r.h,src});if(ta)aarIns(ta,`[Bild ${r.id}]`);changed()}}
    catch(e){fail(e)}draw()};
  const draw=()=>{const L=x.imgs.filter(m=>m.field===fid);el.classList.toggle('on',L.length>0);
    el.innerHTML=L.map(m=>`<div class="aarit"><img src="${m.src}" alt=""><div class="aarim">${ta?`<small>[Bild ${m.id}]</small>`:''}<input data-aic="${m.id}" value="${esc(m.caption||'')}" placeholder="Beschriftung (optional)" maxlength="300"></div>${ta?`<button class="sec" data-ain="${m.id}" title="Marke an der Cursorstelle einfügen">Einfügen</button>`:''}<button class="sec" data-aix="${m.id}">Entfernen</button></div>`).join('')
      +`<div class="row"><button class="${ta?'sec':''}" data-aia ${ta?'title="Bild an der Cursorstelle einfügen (auch aus der Zwischenablage)"':''}>${ta?'+ Bild einfügen':'+ Bilder hinzufügen'}</button><input type="file" accept="image/*" multiple hidden><button class="sec" data-aip hidden title="Fotos, die Einsatzkräfte im Einsatz aufgenommen haben">+ Aus den Fotos des Einsatzes</button></div>${ta?(L.length?'<small>Im Dokument steht das Bild dort, wo im Text seine Marke steht (verschieben durch Ausschneiden und Einfügen). Ohne Marke kommt es ans Ende des Textes. Bilder werden sofort gespeichert.</small>':''):'<small>Bilder werden sofort gespeichert und auf höchstens 1600 Pixel verkleinert.</small>'}`;
    el.querySelectorAll('[data-ain]').forEach(b=>b.onclick=()=>aarIns(ta,`[Bild ${b.dataset.ain}]`));
    el.querySelectorAll('[data-aic]').forEach(c=>c.onchange=()=>{const m=x.imgs.find(m=>m.id==c.dataset.aic);api('aar/img/save',{img:m.id,caption:c.value}).then(()=>{m.caption=c.value;changed()}).catch(fail)});
    el.querySelectorAll('[data-aix]').forEach(b=>b.onclick=async()=>{if(!await ask('Bild entfernen?'))return;api('aar/img/remove',{img:+b.dataset.aix}).then(()=>{x.imgs=x.imgs.filter(m=>m.id!=b.dataset.aix);d.querySelectorAll('textarea[data-af]').forEach(t=>t.value=t.value.split(`[Bild ${b.dataset.aix}]`).join(''));changed();draw()}).catch(fail)});
    const fi=$('input[type=file]',el);$('[data-aia]',el).onclick=()=>fi.click();
    fi.onchange=()=>{const fs=[...fi.files];if(fs.length)add(fs)};
    // Fotos aus dem Einsatz (Issue #305): Auswahl, übernommen als Kopie (Beschriftung aus Zeit, Bemerkung und Blickrichtung)
    const pb=$('[data-aip]',el);aarPh(id).then(l=>{if(!l.length||!pb.isConnected)return;pb.hidden=false;pb.onclick=async()=>{const sel=await phPick(l,'','Fotos aus dem Einsatz','Übernehmen');
      if(sel&&sel.length)add(sel.map(p=>({blob:()=>phBlob(p.id,0),cap:[fmtDT(p.at),p.note||'',p.dir!=null?'Blickrichtung '+phDirTxt(p.dir):''].filter(Boolean).join(' · ').slice(0,300)})))}})};
  draw()}
// zusätzlicher Knopf in der Knopfzeile eines Dialogs; fn liefert false = Dialog bleibt offen
function aarBtn(d,t,cls,fn){const row=d.querySelector('[data-ok]').parentNode,b=document.createElement('button');b.textContent=t;if(cls)b.className=cls;
  b.onclick=async()=>{if(b.disabled)return;b.disabled=true;try{if(await fn()!==false)d.remove()}catch(e){fail(e)}finally{b.disabled=false}};row.appendChild(b);return b}
const aarLogOn=my=>(!my||!!myB.log)&&!!aarC.cfg.auto.log; // Einsatzlog im Dokument: wie in der Einrichtung, nie eine Auswahl beim Erzeugen
// Ansicht im Browser (geht immer, auch wenn Word und PDF ausgeschaltet sind); my = Meine Einsätze (nur freigegebene, Namen gemäss my_runs)
async function aarShow(id,my){const o={log:aarLogOn(my),anon:false};let x;const get=()=>api('aar/get&id='+id+(my?'&my=1':'')+(o.anon?'&anon=1':''));
  try{x=await get();await aarImgs(x,my)}catch(e){return fail(e)}const logo=await aarLogo(),anonOk=!x.forced&&!x.my_anon;
  const d=dlg(aarC.cfg.title+' – '+x.inc.message,`${anonOk?'<div class="row aaro"><label class="chk"><input type="checkbox" id="avA"> Namen anonymisieren</label></div>':''}
    <div class="aardoc" id="avD"></div>`,async()=>{},'Schliessen');
  d.firstElementChild.classList.add('aarv');d.querySelector('[data-x]').remove();
  const draw=()=>$('#avD',d).innerHTML=aarHtml(aarModel(x,o),logo);draw();
  if(anonOk)$('#avA',d).onchange=async e=>{o.anon=e.target.checked;try{x=await get();await aarImgs(x,my);draw()}catch(er){fail(er)}};
  for(const [k,l] of [['docx','Word'],['pdf','PDF']])if(my?myB[k]:aarDlOk(k,x.status===1?'rel':x.status===2?'nr':'wip'))aarBtn(d,l,'',async()=>{await aarMake(x,k,o);return false});
  if(!my&&can('aar_rel')&&x.status===1)aarBtn(d,'Freigabe zurücknehmen','sec',async()=>{if(!await ask('Freigabe zurücknehmen?\n\nDas Review ist wieder in Arbeit, bearbeitbar und für die Teilnehmenden nicht mehr sichtbar.'))return false;
    await api('aar/status',{id,status:0});toast('Freigabe zurückgenommen.','ok');loadStats()});
  if(!my&&can('aar_rel')&&x.status!==1)aarBtn(d,'Freigeben','',async()=>{if(!await ask('Freigeben?\n\nDas Review ist danach abgeschlossen und gesperrt, und alle Teilnehmenden sehen es unter «Meine Einsätze».'))return false;
    await api('aar/status',{id,status:1});toast('After Action Review freigegeben.','ok');loadStats()})}
// Dokumentmodell als HTML (Ansicht)
function aarHtml(B,logo){const tb=(h,rows)=>`<div class="tw"><table>${h?`<thead><tr>${h.map(c=>`<th>${esc(c)}</th>`).join('')}</tr></thead>`:''}<tbody>${rows.map(r=>`<tr>${r.map((c,n)=>`<td${!h&&!n?' class="mut"':''} style="white-space:pre-wrap">${esc(c)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
  return(logo?`<img src="${logo.src}" alt="" class="aarlogo" style="float:right;margin-left:.5rem">`:'')+B.map(b=>({title:()=>`<h2>${esc(b.x)}</h2>`,sub:()=>`<div class="mut" style="white-space:pre-line">${esc(b.x)}</div>`,status:()=>`<div style="font-weight:600;margin-top:.3rem;color:${{rel:'var(--ok)',wip:'var(--warn,#e0a030)',nr:'var(--mut)'}[b.k]}">${esc(b.x)}</div>`,h:()=>`<h3 class="aarq" style="clear:both">${esc(b.x)}</h3>`,
    q:()=>`<div style="margin-top:.4rem"><b>${esc(b.x)}</b></div>`,img:()=>`<figure><img src="${b.src}" alt="${esc(b.cap)}">${b.cap?`<figcaption>${esc(b.cap)}</figcaption>`:''}</figure>`,p:()=>`<div style="white-space:pre-wrap">${esc(b.x)}</div>`,kv:()=>tb(null,b.rows),table:()=>tb(b.head,b.rows),note:()=>`<div class="mut" style="margin-top:.6rem"><small>${esc(b.x)}</small></div>`})[b.t]?.()||'').join('')}
// my = Meine Einsätze: ohne Rückfrage, Namen gemäss my_runs; die Verwaltung wählt nur, ob die Namen anonym sein sollen
function aarDl(id,fmt,msg,my){
  const run=async anon=>{const r=await api('aar/get&id='+id+(my?'&my=1':'')+(anon?'&anon=1':''));await aarImgs(r,my);await aarMake(r,fmt,{log:aarLogOn(my)})};
  if(my)return run(false).catch(fail);
  dlg((fmt==='docx'?'Word':'PDF')+' herunterladen',`<div class="mut">${esc(msg||'')}</div>
    <label class="chk"><input type="checkbox" id="adA"> Namen anonymisieren</label>
    <div class="mut">Anonymisiert stehen statt Namen Bezeichnungen wie «Einsatzkraft 1» oder «Rettling 1», ohne Beschreibungen der Rettlinge. Die im Review erfassten Angaben bleiben, wie sie geschrieben wurden. Endgültig anonymisierte Einsätze sind immer anonym.</div>`,
    d=>run($('#adA',d).checked),'Herunterladen')}
// Wert fürs Dokument
const aarV=(f,v)=>v==null||v===''?'':f.type==='date'?String(v).split('-').reverse().join('.'):f.type==='check'?(v==='1'?'Ja':'Nein'):String(v);
const AAR_MARK=/\[Bild (\d+)\]/g; // Marke im Text (Feldart area): dort steht im Dokument das Bild; ohne passendes Bild bleibt es gewöhnlicher Text
const aarImB=m=>{const png=m.src.startsWith('data:image/png');return{t:'img',src:m.src,w:m.w,h:m.h,fmt:png?'PNG':'JPEG',ext:png?'png':'jpeg',cap:m.caption||''}};
const AAR_STC={rel:'2E7D32',wip:'B45F06',nr:'595959'}; // Farbe der Statuszeile in Word und PDF
const aarStText=x=>'Status: '+(x.status===1?`Freigegeben${x.rel_at?' am '+aarDt(x.rel_at):''}${x.rel_by?' von '+x.rel_by:''}`:x.status===2?'Nicht relevant':x.updated?'In Arbeit':'Noch nichts erfasst');
// Dokumentmodell: title, sub, status (k = rel, wip, nr), h (Abschnitt), q (Frage), p (Text), kv (Tabelle Bezeichnung/Wert), table (head, rows, w = Breiten in 1/50 %), note
function aarModel(x,o){const C=aarC.cfg,A=C.auto,i=x.inc,B=[],act=r=>!r.removed;
  B.push({t:'title',x:C.title},{t:'sub',x:[C.org,kindOf(i).name+' vom '+aarDt(i.alarm_at)+' – '+i.message].filter(Boolean).join('\n')},{t:'status',k:x.status===1?'rel':x.status===2?'nr':'wip',x:aarStText(x)});
  if(A.inc){const res=x.rescuees.filter(act);
    B.push({t:'h',x:'Einsatzdaten'},{t:'kv',rows:[['Einsatztyp',kindOf(i).name],...(i.plan?[['Vorbereitete Übung',i.plan]]:[]),['Alarmmeldung',i.message],
      ['Alarmeingang',aarDt(i.alarm_at)],['Einsatzende',aarDt(i.ended_at)],['Dauer',aarMin(i.ended_at-i.alarm_at)],['Ausgelöst von',i.creator||'–'],['Einsatzkräfte mit App',String(x.people.length)],
      ['Erste Annahme nach',aarMin(i.first_accept==null?null:i.first_accept-i.alarm_at)],['Suchgebiet erreicht nach',aarMin(i.first_area==null?null:i.first_area-i.alarm_at)],
      ...(i.flow_ms!=null?[['Fliessgeschwindigkeit',fmtSpd(i.flow_ms,'both')]]:[]),...(i.lat!=null?[['PLS des Einsatzes',fmtC(i.lat,i.lon,'lv95')+' (LV95)']]:[]),
      ...(res.length?[['Rettlinge',`${res.length}, davon ${res.filter(r=>r.rescued_at).length} gerettet`]]:[])]})}
  let kv=[];const flush=()=>{if(kv.length)B.push({t:'kv',rows:kv});kv=[]};
  if(C.fields.length&&C.fields[0].type!=='head')B.push({t:'h',x:'Review'});
  // Bilder im Text an ihrer Marke; ohne Marke irgendwo im Review ans Ende ihres Feldes
  const IMG=new Map((x.imgs||[]).filter(m=>m.src&&m.w&&m.h).map(m=>[m.id,m])),placed=new Set();
  for(const f of C.fields)if(f.type==='area')for(const k of String(x.data[f.id]??'').matchAll(AAR_MARK))if(IMG.has(+k[1]))placed.add(+k[1]);
  const free=fid=>[...IMG.values()].filter(m=>m.field===fid&&!placed.has(m.id));
  const rich=(v,fid)=>{const n0=B.length;let at=0;const para=s=>{s=s.replace(/^\n+|\n+$/g,'');if(s.trim())B.push({t:'p',x:s})};
    for(const k of v.matchAll(AAR_MARK)){const m=IMG.get(+k[1]);if(!m)continue;para(v.slice(at,k.index));B.push(aarImB(m));at=k.index+k[0].length}
    para(v.slice(at));free(fid).forEach(m=>B.push(aarImB(m)));if(B.length===n0)B.push({t:'p',x:'–'})};
  for(const f of C.fields){const v=aarV(f,x.data[f.id]);
    if(f.type==='head'){flush();B.push({t:'h',x:f.label})}
    else if(f.type==='img'){flush();B.push({t:'q',x:f.label});rich('',f.id)}
    else if(f.type==='area'){flush();B.push({t:'q',x:f.label});rich(v,f.id)}else kv.push([f.label,v||'–'])}
  flush();
  if(A.people&&x.people.length)B.push({t:'h',x:`Einsatzkräfte (${x.people.length})`},{t:'table',head:['Name','Einrückoption','Spezialrolle','Eingerückt','Ausgetreten'],w:[1500,1000,1100,700,700],
    rows:x.people.map(p=>[p.name,p.mode||'–',p.role||'–',aarTm(p.joined),p.left_at?aarTm(p.left_at):'–'])});
  const res=x.rescuees.filter(act);
  if(A.res&&res.length)B.push({t:'h',x:`Rettlinge (${res.length})`},{t:'table',head:['Name','Beschreibung','Status'],w:[1300,2200,1500],
    rows:res.map(r=>[r.name||'Unbekannter Rettling',r.descr||'–',r.rescued_at?'gerettet '+aarTm(r.rescued_at):r.lat!=null?'Fundort bekannt '+aarTm(r.loc_at):'vermisst'])});
  if(A.ext&&x.externals.length)B.push({t:'h',x:`Externe Einsatzkräfte (${x.externals.length})`},{t:'table',head:['Name','Spezialrolle','Beschreibung','Im Einsatz'],w:[1300,1100,1600,1000],
    rows:x.externals.map(e=>[e.name,e.role||'–',e.descr||'–',aarTm(e.created)+' – '+(e.removed?aarTm(e.removed):'Ende')])});
  // Wasserzeiten (Issue #241): je Aufenthalt im Wasser mit Kälteschutz, Temperatur und Richtwert
  if(A.st&&(x.st||[]).length)B.push({t:'h',x:`Statusverlauf (${x.st.length})`},{t:'table',head:['Zeit','Name','Status','Ziel'],w:[900,1500,1600,1600],rows:x.st.map(aarStRow)}); // Issue #306
  if(A.wt&&(x.wt||[]).length)B.push({t:'h',x:`Wasserzeiten (${x.wt.length})`},{t:'table',head:['Name','Im Wasser','Dauer','Kälteschutz, Temperatur','Richtwert'],w:[1300,1100,600,1300,1000],rows:x.wt.map(aarWtRow)});
  // Checklisten und Mängel (Issue #248)
  if(A.chk)aarChkT(x).forEach(([t,head,rows,w])=>{if(rows.length)B.push({t:'h',x:`${t} (${rows.length})`},{t:'table',head,w,rows})});
  // Einsatzfeedback (Issue #103): je Rückmeldung die beantworteten Fragen der Einrichtung
  const FQ=((C.fb||{}).fields||[]).filter(f=>f.type!=='head'),FA=(x.fb||[]).filter(a=>FQ.some(f=>aarV(f,a.data[f.id])));
  if(A.fb&&FA.length){B.push({t:'h',x:`Feedback der Einsatzkräfte (${FA.length})`});
    FA.forEach(a=>B.push({t:'q',x:`${a.name} (${aarDt(a.at)})`},{t:'kv',rows:FQ.map(f=>[f.label,aarV(f,a.data[f.id])]).filter(r=>r[1])}))}
  if(o.log&&x.log.length)B.push({t:'h',x:'Einsatzlog'},{t:'table',head:['Zeit','Person','Eintrag'],w:[600,1000,3400],rows:x.log.map(l=>[aarTm(l.ts),l.name||'System',l.text])});
  B.push({t:'note',x:o.arch?`Vollständige Fassung, gesichert am ${aarDt(o.arch)} vor dem Anonymisieren${x.anon?' · Teile waren zu diesem Zeitpunkt bereits anonymisiert':''}`:`Erstellt am ${aarDt(Date.now()/1000)} von ${me.name}${x.anon?' · Namen anonymisiert':''}`});return B}
const aarLogo=()=>new Promise(ok=>{const s=aarC.logo;if(!s)return ok(null);const im=new Image(),png=s.startsWith('data:image/png');
  im.onload=()=>ok({src:s,w:im.naturalWidth,h:im.naturalHeight,fmt:png?'PNG':'JPEG',ext:png?'png':'jpeg'});im.onerror=()=>ok(null);im.src=s});
const aarName=(x,fmt,pre='AAR')=>{const D=new Date(x.inc.alarm_at*1000),p=n=>String(n).padStart(2,'0');return`${pre}_${D.getFullYear()}-${p(D.getMonth()+1)}-${p(D.getDate())}_${(x.inc.message||'').replace(/[^\p{L}\p{N}]+/gu,'_').replace(/^_+|_+$/g,'').slice(0,40)||'Einsatz'}.${fmt}`};
const aarSave=(blob,name)=>{saveBlob(blob,name);toast(name+(NATIVE?' erstellt.':' heruntergeladen.'),'ok')};
async function aarMake(x,fmt,o){const B=aarModel(x,o),logo=await aarLogo();
  const blob=fmt==='docx'?await aarDocx(B,logo,aarC.cfg.title):await aarPdf(B,logo,aarC.cfg.title);
  aarSave(blob,aarName(x,fmt))}
/* Vor dem Anonymisieren gesichertes Review (Recht aar_arch): Der Server hält den Inhalt fest, dieser Browser erzeugt daraus einmalig das PDF und lädt es in Stücken hoch. Danach unveränderlich. */
const AAR_CHUNK=1200000; // durch 3 teilbar: jedes Stück ist für sich gültiges Base64
const aarHex=async buf=>[...new Uint8Array(await crypto.subtle.digest('SHA-256',buf))].map(b=>b.toString(16).padStart(2,'0')).join('');
const aarB64=u=>{let s='';for(let i=0;i<u.length;i+=32766)s+=String.fromCharCode.apply(null,u.subarray(i,i+32766));return btoa(s)};
// Immer vollständig: alle Abschnitte und das Einsatzlog, auch wenn sie in der Einrichtung ausgeschaltet sind; sonst mit der Einrichtung vom Zeitpunkt der Sicherung
async function aarArchBuild(id){const r=await api('aar/arch/snap&id='+id),x=r.doc;
  for(const m of x.imgs||[])m.src=(await api(`aar/arch/img&id=${id}&img=${m.id}`)).src;
  const keep=aarC;let B,lg;aarC={cfg:{...x.cfg,auto:{...x.cfg.auto,inc:1,people:1,res:1,ext:1,log:1}},logo:x.logo};try{B=aarModel(x,{log:true,arch:r.created});lg=aarLogo()}finally{aarC=keep}
  const buf=await(await aarPdf(B,await lg,x.cfg.title)).arrayBuffer(),u=new Uint8Array(buf),parts=Math.max(1,Math.ceil(u.length/AAR_CHUNK));
  for(let n=0;n<parts;n++)await api('aar/arch/put',{id,n,data:aarB64(u.subarray(n*AAR_CHUNK,(n+1)*AAR_CHUNK))});
  await api('aar/arch/done',{id,parts,sha:await aarHex(buf),name:aarName(x,'pdf')})}
// Noch fehlende PDFs erzeugen; schlägt es fehl, bleibt der festgehaltene Inhalt und es läuft beim nächsten Öffnen erneut
let aarArchRun=null;
function aarArchSync(){if(!can('aar_arch'))return Promise.resolve();return aarArchRun=aarArchRun||(async()=>{try{const{ids}=await api('aar/arch/pending');
    for(const id of ids)try{await aarArchBuild(id)}catch(e){console.warn('AAR sichern',id,e)}
    }catch(e){console.warn(e)}finally{aarArchRun=null}})()}
async function aarArchGet(id){try{await aarArchSync();const f=await api(`aar/arch/part&id=${id}&n=0`);if(f.pending)throw new Error('Das PDF konnte noch nicht erzeugt werden. Bitte später nochmals versuchen.');
    const P=[f];for(let n=1;n<f.parts;n++)P.push(await api(`aar/arch/part&id=${id}&n=${n}`));
    const blob=new Blob(P.map(p=>Uint8Array.from(atob(p.data),c=>c.charCodeAt(0))),{type:'application/pdf'});
    if(await aarHex(await blob.arrayBuffer())!==f.sha)throw new Error('Das PDF ist beschädigt (Prüfsumme stimmt nicht).');
    aarSave(blob,f.name)}catch(e){fail(e)}}
// Word: minimales Office-Open-XML-Paket (Dokument, Formatvorlagen, Fusszeile mit Seitenzahl, Logo)
async function aarDocx(B,logo,title){await loadJs(AAR_LIB.zip);
  const X=s=>String(s??'').replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g,'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const run=(t,rp='')=>`<w:r>${rp?`<w:rPr>${rp}</w:rPr>`:''}${String(t??'').split('\n').map((l,n)=>`${n?'<w:br/>':''}<w:t xml:space="preserve">${X(l)}</w:t>`).join('')}</w:r>`;
  const par=(st,t,rp,pp='')=>`<w:p><w:pPr>${st?`<w:pStyle w:val="${st}"/>`:''}${pp}</w:pPr>${run(t,rp)}</w:p>`;
  const TW=9638,cell=(t,w,b,fill)=>`<w:tc><w:tcPr><w:tcW w:w="${Math.round(w*TW/5000)}" w:type="dxa"/>${fill?`<w:shd w:val="clear" w:color="auto" w:fill="${fill}"/>`:''}</w:tcPr><w:p><w:pPr><w:spacing w:before="0" w:after="0"/></w:pPr>${run(t,(b?'<w:b/>':'')+'<w:sz w:val="18"/><w:szCs w:val="18"/>')}</w:p></w:tc>`;
  const tbl=(head,rows,ws)=>`<w:tbl><w:tblPr><w:tblStyle w:val="Tabelle"/><w:tblW w:w="${TW}" w:type="dxa"/><w:tblLayout w:type="fixed"/></w:tblPr><w:tblGrid>${ws.map(w=>`<w:gridCol w:w="${Math.round(w*TW/5000)}"/>`).join('')}</w:tblGrid>`
    +(head?`<w:tr><w:trPr><w:tblHeader/></w:trPr>${head.map((h,n)=>cell(h,ws[n],1,'D9E2F3')).join('')}</w:tr>`:'')
    +rows.map(r=>`<w:tr><w:trPr><w:cantSplit/></w:trPr>${r.map((c,n)=>cell(c,ws[n],!head&&!n,!head&&!n?'F2F2F2':'')).join('')}</w:tr>`).join('')+`</w:tbl><w:p><w:pPr><w:spacing w:after="0"/></w:pPr></w:p>`;
  // Bild als eigener Absatz (Masse in mm, 1 mm = 36000 EMU)
  const pic=(rid,name,id,w,h,jc)=>{const cx=Math.round(w*36000),cy=Math.round(h*36000);
    return`<w:p><w:pPr><w:jc w:val="${jc}"/><w:spacing w:after="${jc==='right'?0:60}"/>${jc==='center'?'<w:keepNext/>':''}</w:pPr><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="${cx}" cy="${cy}"/><wp:docPr id="${id}" name="${name}"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="${id}" name="${name}"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="${rid}"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="${cx}" cy="${cy}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>`};
  let img='';
  if(logo){const h=Math.min(22,logo.h*50/logo.w),w=h*logo.w/logo.h;img=pic('rIdL','logo.'+logo.ext,1,w,h,'right')}
  // Bilder der Felder: höchstens 160 × 120 mm, kleine nicht vergrössert (96 dpi)
  const IM=B.filter(b=>b.t==='img');IM.forEach((b,n)=>{b.rid='rIdI'+(n+1);b.file=`img${n+1}.${b.ext}`;b.mw=Math.min(160,120*b.w/b.h,b.w*.2646);b.mh=b.mw*b.h/b.w});
  const body=img+B.map(b=>b.t==='title'?par('Title',b.x):b.t==='sub'?par('Subtitle',b.x):b.t==='status'?par('',b.x,`<w:b/><w:color w:val="${AAR_STC[b.k]}"/>`):b.t==='h'?par('Heading1',b.x):b.t==='q'?par('Heading2',b.x):b.t==='p'?par('',b.x)
    :b.t==='img'?pic(b.rid,b.file,100+IM.indexOf(b),b.mw,b.mh,'center')+(b.cap?par('',b.cap,'<w:i/><w:color w:val="595959"/><w:sz w:val="18"/>','<w:jc w:val="center"/>'):'')
    :b.t==='note'?par('',b.x,'<w:i/><w:color w:val="7F7F7F"/><w:sz w:val="16"/>','<w:spacing w:before="240"/>'):b.t==='kv'?tbl(null,b.rows,[1600,3400]):tbl(b.head,b.rows,b.w)).join('');
  const W='xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"',R='xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"',H='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
  const bd=['top','left','bottom','right','insideH','insideV'].map(k=>`<w:${k} w:val="single" w:sz="4" w:space="0" w:color="BFBFBF"/>`).join('');
  const z=new JSZip();
  z.file('[Content_Types].xml',`${H}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Default Extension="jpeg" ContentType="image/jpeg"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>`);
  z.file('_rels/.rels',`${H}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>`);
  z.file('word/_rels/document.xml.rels',`${H}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdS" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rIdF" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>${logo?`<Relationship Id="rIdL" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/logo.${logo.ext}"/>`:''}${IM.map(b=>`<Relationship Id="${b.rid}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/${b.file}"/>`).join('')}</Relationships>`);
  z.file('word/styles.xml',`${H}<w:styles ${W}><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/><w:sz w:val="21"/><w:szCs w:val="21"/><w:lang w:val="de-CH"/></w:rPr></w:rPrDefault><w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>
<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>
<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:spacing w:after="60"/></w:pPr><w:rPr><w:b/><w:color w:val="1F4E79"/><w:sz w:val="44"/><w:szCs w:val="44"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Subtitle"><w:name w:val="Subtitle"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:rPr><w:color w:val="595959"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="320" w:after="120"/><w:pBdr><w:bottom w:val="single" w:sz="6" w:space="2" w:color="1F4E79"/></w:pBdr><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:color w:val="1F4E79"/><w:sz w:val="28"/><w:szCs w:val="28"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/><w:pPr><w:keepNext/><w:spacing w:before="200" w:after="40"/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:sz w:val="22"/><w:szCs w:val="22"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="Footer"><w:name w:val="footer"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:after="0"/></w:pPr><w:rPr><w:color w:val="7F7F7F"/><w:sz w:val="16"/><w:szCs w:val="16"/></w:rPr></w:style>
<w:style w:type="table" w:styleId="Tabelle"><w:name w:val="Tabelle AAR"/><w:tblPr><w:tblBorders>${bd}</w:tblBorders><w:tblCellMar><w:top w:w="40" w:type="dxa"/><w:left w:w="80" w:type="dxa"/><w:bottom w:w="40" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr></w:style></w:styles>`);
  z.file('word/footer1.xml',`${H}<w:ftr ${W} ${R}><w:p><w:pPr><w:pStyle w:val="Footer"/><w:jc w:val="center"/></w:pPr>${run(title+' · Seite ')}<w:fldSimple w:instr=" PAGE "><w:r><w:t>1</w:t></w:r></w:fldSimple>${run(' von ')}<w:fldSimple w:instr=" NUMPAGES "><w:r><w:t>1</w:t></w:r></w:fldSimple></w:p></w:ftr>`);
  z.file('word/document.xml',`${H}<w:document ${W} ${R} xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:body>${body}<w:sectPr><w:footerReference w:type="default" r:id="rIdF"/><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134" w:header="567" w:footer="567" w:gutter="0"/></w:sectPr></w:body></w:document>`);
  if(logo)z.file('word/media/logo.'+logo.ext,logo.src.split(',')[1],{base64:true});
  for(const b of IM)z.file('word/media/'+b.file,b.src.split(',')[1],{base64:true});
  return z.generateAsync({type:'blob',mimeType:'application/vnd.openxmlformats-officedocument.wordprocessingml.document'})}
// PDF: A4, Helvetica (Zeichen ausserhalb von Windows-1252 werden zu «?»), Tabellen mit AutoTable, Fusszeile mit Seitenzahl
async function aarPdf(B,logo,title){await loadJs(AAR_LIB.pdf);await loadJs(AAR_LIB.at);
  const doc=new window.jspdf.jsPDF({unit:'mm',format:'a4'}),M=18,W=210-2*M,PH=297,T=s=>String(s??'').replace(/[^\n\x20-\x7e\xa0-\xff–—‘’‚“”„•…€]/g,'?');
  let y=M,tw=W,lb=0;
  if(logo){const h=Math.min(22,logo.h*50/logo.w),w=h*logo.w/logo.h;doc.addImage(logo.src,logo.fmt,210-M-w,M,w,h);tw=W-w-6;lb=M+h+2}
  const brk=h=>{if(y+h>PH-M-6){doc.addPage();y=M;tw=W}};
  const txt=(s,size,style,col,lh,gap)=>{doc.setFont('helvetica',style);doc.setFontSize(size);doc.setTextColor(...col);for(const l of doc.splitTextToSize(T(s),tw)){brk(lh);doc.text(l,M,y+lh*.75);y+=lh}y+=gap};
  for(const b of B){
    if(b.t==='title')txt(b.x,20,'bold',[31,78,121],8.5,1);
    else if(b.t==='sub'){txt(b.x,11,'normal',[89,89,89],5,2);y=Math.max(y,lb);tw=W}
    else if(b.t==='status')txt(b.x,10.5,'bold',AAR_STC[b.k].match(/../g).map(c=>parseInt(c,16)),5,2);
    else if(b.t==='h'){y+=3;brk(16);txt(b.x,13,'bold',[31,78,121],6,0);doc.setDrawColor(31,78,121);doc.setLineWidth(.3);doc.line(M,y,M+W,y);y+=3}
    else if(b.t==='q'){y+=1;brk(14);txt(b.x,10.5,'bold',[0,0,0],5,.5)}
    else if(b.t==='p')txt(b.x,10.5,'normal',[0,0,0],4.8,2);
    else if(b.t==='img'){const w=Math.min(W,110*b.w/b.h,b.w*.2646),h=w*b.h/b.w;brk(h+(b.cap?6:2));doc.addImage(b.src,b.fmt,M+(W-w)/2,y,w,h);y+=h+1.5;
      if(b.cap){doc.setFont('helvetica','italic');doc.setFontSize(8.5);doc.setTextColor(90,90,90);for(const l of doc.splitTextToSize(T(b.cap),W)){brk(4);doc.text(l,105,y+3,{align:'center'});y+=4}}y+=2.5}
    else if(b.t==='note'){y+=4;txt(b.x,8.5,'italic',[110,110,110],4,0)}
    else{const kv=b.t==='kv';doc.autoTable({startY:y,margin:{left:M,right:M,top:M,bottom:M+6},theme:'grid',head:kv?undefined:[b.head.map(T)],body:b.rows.map(r=>r.map(T)),
      styles:{font:'helvetica',fontSize:9,cellPadding:1.5,lineColor:[191,191,191],lineWidth:.2,textColor:[0,0,0],overflow:'linebreak',valign:'top'},
      headStyles:{fillColor:[217,226,243],textColor:[0,0,0],fontStyle:'bold'},
      columnStyles:kv?{0:{cellWidth:W*.32,fontStyle:'bold',fillColor:[242,242,242]}}:Object.fromEntries(b.w.map((w,n)=>[n,{cellWidth:W*w/5000}]))});
      y=doc.lastAutoTable.finalY+4;tw=W}}
  const n=doc.getNumberOfPages();
  for(let k=1;k<=n;k++){doc.setPage(k);doc.setFont('helvetica','normal');doc.setFontSize(8);doc.setTextColor(127,127,127);doc.text(T(`${title} · Seite ${k} von ${n}`),105,PH-10,{align:'center'})}
  return doc.output('blob')}
/* After Action Review einrichten: Dokument (Titel, Organisation, Logo), mitgelieferte Abschnitte, Felder (Reihenfolge, Art, Hinweis, Auswahlwerte) */
const aarImg=file=>new Promise((ok,no)=>{const u=URL.createObjectURL(file),im=new Image();
  im.onload=()=>{const w0=im.naturalWidth||800,h0=im.naturalHeight||800,k=Math.min(1,800/Math.max(w0,h0)),c=document.createElement('canvas');c.width=Math.max(1,Math.round(w0*k));c.height=Math.max(1,Math.round(h0*k));
    c.getContext('2d').drawImage(im,0,0,c.width,c.height);URL.revokeObjectURL(u);let s=c.toDataURL('image/png');if(s.length>1900000){const j=document.createElement('canvas');j.width=c.width;j.height=c.height;const g=j.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,j.width,j.height);g.drawImage(c,0,0);s=j.toDataURL('image/jpeg',.9)}ok(s)};
  im.onerror=()=>{URL.revokeObjectURL(u);no(new Error('Das Bild konnte nicht gelesen werden'))};im.src=u});
async function loadAarCfg(){const el=$('#sAarC');try{aarC=await api('aar/cfg')}catch(e){return secErr(el,'After Action Review einrichten',e)}
  const C=aarC.cfg,T=aarC.types,L=C.fields.length,FB=C.fb;
  // Feld bzw. Frage als Karte (Issue #95)
  const fCard=(f,n,len,tp,k)=>ent({t:f.label,th:f.type==='head'?esc(f.label):'',cls:f.type==='head'?'aarh':'',ch:chip(tp[f.type]||f.type)+(f.type==='select'?chip(f.opts.length+' Werte'):''),d:f.hint,ed:[k+'e',n],mv:[k+'m',n,n,len],del:[k+'x',n]});
  el.innerHTML=`<h2>After Action Review einrichten</h2><div class="mut">Gilt für alle Reviews. Das Dokument beginnt mit den Einsatzdaten, dann folgen die Felder in dieser Reihenfolge und danach die Listen.</div>
    <div class="scard"><h3>Dokument</h3><div class="jtwo"><label class="mut">Titel<input id="acT" value="${esc(C.title)}" maxlength="120"></label><label class="mut">Organisation (unter dem Titel)<input id="acO" value="${esc(C.org)}" maxlength="120"></label></div>
    ${sbar('acS')}</div>
    <h3>Logo</h3><div class="mut">Das Logo der Organisation steht auch in der App: Anmeldung, Menü der Einsatz-App, Kopfzeile der Verwaltung, öffentliche Ansicht, Impressum und Kontenliste der App (Issue #123).</div><div class="row aarrow" style="align-items:center">${aarC.logo?`<img src="${aarC.logo}" alt="Logo" class="aarlogo">`:'<span class="mut">Kein Logo</span>'}<button id="acL">${aarC.logo?'Anderes Bild wählen':'Bild wählen'}</button>${aarC.logo?'<button class="sec" id="acLx">Entfernen</button>':''}<input type="file" id="acLf" accept="image/png,image/jpeg,image/webp,image/svg+xml" hidden></div>
    <div class="mut">Optional, erscheint oben rechts im Dokument. PNG, JPEG, WebP oder SVG; es wird auf höchstens 800 Pixel verkleinert.</div>
    <div data-inst><h3>Mitgelieferte Abschnitte ${instH}</h3>${Object.entries(aarC.auto).map(([k,l])=>`<label class="chk"><input type="checkbox" data-aa="${k}" ${C.auto[k]?'checked':''}> ${esc(l)}</label>`).join('')}
    <div class="mut">Gilt für die Ansicht, Word und PDF; beim Herunterladen wird nicht mehr danach gefragt. Die Listen erscheinen nur, wenn es im Einsatz solche gibt.</div>
    <h3>Herunterladen ${instH}</h3><div class="tw"><table><thead><tr><th>Dokument</th>${Object.values(aarC.dlst).map(l=>`<th>${esc(l)}</th>`).join('')}</tr></thead><tbody>${Object.entries(aarC.dls).map(([k,l])=>`<tr><td>${esc(l)}</td>${Object.entries(aarC.dlst).map(([s,sl])=>`<td><input type="checkbox" data-adl="${k}" data-ads="${s}" aria-label="${esc(l)}: ${esc(sl)}" ${C.dl[k][s]?'checked':''}></td>`).join('')}</tr>`).join('')}</tbody></table></div>
    <div class="mut">Legt fest, in welchem Zustand des Reviews welches Dokument heruntergeladen werden kann. «In Arbeit» umfasst auch Einsätze ohne erfasstes Review. Das gilt für die Verwaltung; was Einsatzkräfte unter «Meine Einsätze» sehen, steht unter «Einsicht für Einsatzkräfte». Das Ansehen im Browser ist davon unabhängig.</div></div>
    <h3>Felder (${L})</h3>${newBar('acA','Neues Feld')}
    ${L?C.fields.map((f,n)=>fCard(f,n,L,T,'f')).join(''):empty('Noch keine Felder. Beispiel: «Was ist gut gelaufen?» als Text mehrzeilig.')}
    <div class="mut">Entfernte Felder verschwinden aus Formular und Dokument; bereits erfasste Angaben bleiben gespeichert. Kurze Angaben (Text einzeilig, Datum, Uhrzeit, Zahl, Auswahl, Ja/Nein) stehen im Dokument in einer Tabelle, mehrzeilige als Frage mit Antwort.</div>
    <h3 id="acFb">Einsatzfeedback</h3><div class="mut">Fragen an die Einsatzkräfte nach dem Einsatz (Issue #103). Wer Reviews erstellt, fordert das Feedback im AAR-Arbeitsplatz an (Knopf «Erfassen»/«Bearbeiten» in der Einsatzstatistik). Gefragt sind alle, die teilgenommen haben; sie erhalten eine Benachrichtigung und antworten unter «Meine Einsätze» bzw. über den Hinweis in der Einsatz-App. Die Antworten stehen im Arbeitsplatz und, wenn oben «Feedback der Einsatzkräfte» angehakt ist, im Dokument. Nach der Freigabe des Reviews sind keine Antworten mehr möglich.</div>
    <div class="scard"><label class="chk"><input type="checkbox" id="fbOn" ${FB.on?'checked':''}> Einsatzfeedback anfordern können</label>
    <label class="chk"><input type="checkbox" id="fbAn" ${FB.anon?'checked':''}> Antworten ohne Namen zeigen («Rückmeldung 1», «Rückmeldung 2» …), auch im Dokument</label>
    <div class="jtwo"><label class="mut">Frist zum Antworten (Tage, 1–90)<input type="number" id="fbD" min="1" max="90" value="${FB.days}"></label><span></span></div>
    <label class="mut fbin">Einleitung (steht über den Fragen)<textarea id="fbI" rows="2" maxlength="1000">${esc(FB.intro)}</textarea></label>
    <div class="mut">Beim Einsatzende automatisch anfordern bei:</div><div class="row">${(me.kinds||[]).map(k=>`<label class="chk"><input type="checkbox" data-fbk="${k.id}" ${FB.kinds.includes(k.id)?'checked':''}> ${kindBadge({kind_name:k.name,kind_color:k.color})}</label>`).join('')||'<span class="mut">Keine Einsatztypen</span>'}</div>
    ${sbar('fbS')}</div>
    <h4>Fragen (${FB.fields.length})</h4>${newBar('fbA','Neue Frage')}
    ${FB.fields.length?FB.fields.map((f,n)=>fCard(f,n,FB.fields.length,aarC.fbtypes,'q')).join(''):empty('Noch keine Fragen. Beispiel: «Was würdest du beim nächsten Mal anders machen?»')}
    <div class="mut">Entfernte Fragen verschwinden aus Formular, Arbeitsplatz und Dokument; bereits abgegebene Antworten bleiben gespeichert.</div>`;
  const cur=()=>({title:C.title,org:C.org,auto:{...C.auto},dl:JSON.parse(JSON.stringify(C.dl)),fields:C.fields.map(f=>({...f}))});
  const save=c=>api('aar/cfg/save',c).then(()=>{toast('Gespeichert.','ok');loadAarCfg()});
  // Einsatzfeedback (Issue #103): Werte der Eingaben, Fragen aus der Einstellung
  const fbCur=()=>({on:$('#fbOn').checked?1:0,anon:$('#fbAn').checked?1:0,days:+$('#fbD').value,intro:$('#fbI').value,kinds:[...el.querySelectorAll('[data-fbk]:checked')].map(c=>+c.dataset.fbk),fields:FB.fields.map(f=>({...f}))});
  const fbSave=x=>save({...cur(),fb:x});
  $('#fbS').onclick=()=>fbSave(fbCur()).catch(fail);
  const qmv=(n,k)=>{const x=fbCur();[x.fields[n],x.fields[n+k]]=[x.fields[n+k],x.fields[n]];fbSave(x).catch(fail)};
  el.querySelectorAll('[data-qm]').forEach(b=>b.onclick=()=>qmv(+b.dataset.qm,+b.dataset.d));
  el.querySelectorAll('[data-qe]').forEach(b=>b.onclick=()=>{const n=+b.dataset.qe;aarField(FB.fields[n],f=>{const x=fbCur();x.fields[n]=f;return fbSave(x)},aarC.fbtypes)});
  el.querySelectorAll('[data-qx]').forEach(b=>b.onclick=async()=>{const n=+b.dataset.qx;if(await ask(`Frage «${FB.fields[n].label}» entfernen?\n\nBereits abgegebene Antworten bleiben gespeichert, erscheinen aber nicht mehr.`)){const x=fbCur();x.fields.splice(n,1);fbSave(x).catch(fail)}});
  $('#fbA').onclick=()=>aarField(null,f=>{const x=fbCur();x.fields.push(f);return fbSave(x)},aarC.fbtypes);
  $('#acS').onclick=()=>save({...cur(),title:$('#acT').value,org:$('#acO').value}).catch(fail);
  el.querySelectorAll('[data-aa]').forEach(c=>c.onchange=()=>{const x=cur();x.auto[c.dataset.aa]=c.checked?1:0;save(x).catch(fail)});
  el.querySelectorAll('[data-adl]').forEach(c=>c.onchange=()=>{const x=cur();x.dl[c.dataset.adl][c.dataset.ads]=c.checked?1:0;save(x).catch(fail)});
  const mv=(n,k)=>{const x=cur();[x.fields[n],x.fields[n+k]]=[x.fields[n+k],x.fields[n]];save(x).catch(fail)};
  el.querySelectorAll('[data-fm]').forEach(b=>b.onclick=()=>mv(+b.dataset.fm,+b.dataset.d));
  el.querySelectorAll('[data-fe]').forEach(b=>b.onclick=()=>{const n=+b.dataset.fe;aarField(C.fields[n],f=>{const x=cur();x.fields[n]=f;return save(x)})});
  el.querySelectorAll('[data-fx]').forEach(b=>b.onclick=async()=>{const n=+b.dataset.fx,f=C.fields[n];
    if(await ask(`Feld «${f.label}» entfernen?\n\nEs verschwindet aus Formular und Dokument. Bereits erfasste Angaben bleiben gespeichert, erscheinen aber nicht mehr.`)){const x=cur();x.fields.splice(n,1);save(x).catch(fail)}});
  $('#acA').onclick=()=>aarField(null,f=>{const x=cur();x.fields.push(f);return save(x)});
  $('#acL').onclick=()=>$('#acLf').click();
  $('#acLf').onchange=async e=>{const f=e.target.files[0];if(!f)return;try{await api('aar/logo',{logo:await aarImg(f)});toast('Logo gespeichert.','ok');loadAarCfg()}catch(x){fail(x)}};
  if($('#acLx'))$('#acLx').onclick=async()=>{if(await ask('Logo entfernen?'))api('aar/logo',{logo:null}).then(loadAarCfg).catch(fail)}}
function aarField(f,done,T=aarC.types){const neu=!f;f=f||{type:'area',label:'',hint:''};
  const d=dlg(neu?'Neues Feld':'Feld bearbeiten',`<label class="mut">Bezeichnung<input id="afL" value="${esc(f.label)}" maxlength="150"></label>
    <label class="mut">Art<select id="afT">${Object.entries(T).map(([k,l])=>`<option value="${k}" ${k===f.type?'selected':''}>${esc(l)}</option>`).join('')}</select></label>
    <div class="mut" id="afN"></div>
    <label class="mut" id="afHw">Hinweis (im Formular unter dem Feld, nicht im Dokument)<input id="afH" value="${esc(f.hint||'')}" maxlength="300"></label>
    <label class="mut" id="afOw">Auswahlwerte (einer pro Zeile, höchstens 30)<textarea id="afO" rows="5">${esc((f.opts||[]).join('\n'))}</textarea></label>`,
    async d=>{const t=$('#afT',d).value;await done({id:f.id,type:t,label:$('#afL',d).value,hint:t==='head'?'':$('#afH',d).value,...(t==='select'?{opts:$('#afO',d).value.split('\n')}:{})})},neu?'Hinzufügen':'Speichern');
  const sync=()=>{const t=$('#afT',d).value;$('#afOw',d).hidden=t!=='select';$('#afHw',d).hidden=t==='head';
    $('#afN',d).textContent=t==='head'?'Gliedert Formular und Dokument (Abschnittstitel), hat keinen Wert.':t==='img'?'Beliebig viele Bilder mit Beschriftung (höchstens 50 je Review); im Dokument unter der Bezeichnung.':t==='area'?'Im Dokument als Frage mit der Antwort darunter. Im Formular lassen sich Bilder an beliebiger Stelle im Text einfügen.':'Im Dokument in einer Tabelle mit den übrigen kurzen Angaben.'};
  $('#afT',d).onchange=sync;sync()}
// Einsatzprotokoll im Gross-Modus mit Knopf «Anonym» (Issue #54, anonymisierte Fassung vom Server); endgültig anonymisierte ohne Knopf
async function openLog(id,title,done,forced,x){let l;try{l=await api('incident/log&id='+id+myQ())}catch(e){return fail(e)}
  openBigLog(title+(done||forced?' (anonymisiert)':''),()=>l,false,done||forced?null:async on=>{l=await api('incident/log&id='+id+myQ()+(on?'&anon=1':''))});aiLogBtn(id,title,x)}
// AI-Assistent (Issue #111): Zusammenfassung des Logs; begleitend schon beim Öffnen vorbereitet (Knopf leuchtet), Namen wie die Ansicht (Server)
function aiLogBtn(id,title,x){const m=aiMi('log',x),h=$('#bigHead');if(m==='off'||!h)return;let pre=null;
  const b=document.createElement('button');b.className='aib';b.textContent='✨ Zusammenfassung';b.title='Zusammenfassung des Einsatzlogs durch den AI-Assistenten';h.insertBefore(b,$('#bigS'));
  b.onclick=()=>aiPanel({title:'Zusammenfassung – '+title,req:{fn:'log',id},my:MY,pre,chat:aiMi('chat',x)!=='off'});
  if(m==='comp')aiAuto({fn:'log',id},MY).then(r=>{if(r&&b.isConnected){pre=r;b.classList.add('rdy');b.textContent='✨ Zusammenfassung bereit'}})}
