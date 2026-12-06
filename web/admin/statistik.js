// Verwaltung: Einsatzstatistik, Einsatzlog, Statistik pro Person (Issue #87). Klassisches Skript, eingebunden in der Reihenfolge von admin.html (gemeinsame globale Namen).
/* ---------- Einsatzstatistik und Einsatzlog (getrennt nach Einsatztyp) ---------- */
// Filter nach Einsatztyp: f = all oder ID; artList = aktive Typen und solche, die in den Zeilen vorkommen (auch gelöschte); gemerkte Werte von früher (real, ex) gelten als alle
const artList=(rows,used)=>{const m=new Map(),u=new Set(rows.map(x=>x.kind_id));((me&&me.kinds)||[]).forEach(k=>m.set(k.id,{id:k.id,name:k.name,color:k.color}));rows.forEach(x=>{if(x.kind_id&&!m.has(x.kind_id))m.set(x.kind_id,{id:x.kind_id,name:x.kind_name,color:x.kind_color})});return[...m.values()].filter(k=>!used||u.has(k.id))};
const artFix=f=>f==='real'||f==='ex'?'all':String(f);
const artOpts=(rows,f)=>{const l=artList(rows),s=artFix(f);return`<option value="all">Alle</option>${l.map(k=>`<option value="${k.id}" ${String(k.id)===s?'selected':''}>${esc(k.name)}</option>`).join('')}${s!=='all'&&!l.some(k=>String(k.id)===s)?`<option value="${esc(s)}" selected>(gelöscht)</option>`:''}`};
const kindCss=x=>`style="--k:${esc(kindOf(x).color)}"`;
const kindCounts=(rows,used)=>artList(used,true).map(k=>`<span><small>${esc(k.name)}</small>${rows.filter(r=>r.kind_id===k.id).length}</span>`).join('');
let statsData=null,statsF=(()=>{try{return localStorage.getItem('sw_statsf')||'all'}catch(e){return'all'}})(); // Filter pro Gerät gemerkt
const isArt=(x,f)=>artFix(f)==='all'||String(x.kind_id)===artFix(f);
async function loadStats(){const el=$('#stats');try{[statsData,aarC]=await Promise.all([api('stats'),can('aar')||can('aar_rel')?api('aar/cfg'):null])}catch(e){el.innerHTML='<h2>Einsatzstatistik</h2><div class="mut">Statistik nicht verfügbar: '+esc(e.message)+'</div>';return}renderStats();aarArchSync()}
// Statistik für «Alle Einsätze auswerten» (stats); After Action Review (Issue #55, Recht aar) direkt bei den beendeten Einsätzen. Mit nur aar fehlen Log und Replay.
function renderStats(){const el=$('#stats'),all=statsData.incidents,rows=all.filter(x=>isArt(x,statsF)),min=x=>x==null?'–':Math.round(x/60)+' min',st=can('stats'),aar=(can('aar')||can('aar_rel'))&&!!aarC;
  const ended=all.filter(x=>x.ended_at),nSt=k=>ended.filter(x=>!x.aar_lock&&aarSt(x)===k).length,nLock=ended.filter(x=>x.aar_lock).length;
  const av=a=>{a=a.filter(x=>x!=null);return a.length?Math.round(a.reduce((s,x)=>s+x,0)/a.length*10)/10:null};
  // Kennzahlen je Einsatztyp, damit z. B. Übungen die Werte der Einsätze nicht verfälschen
  const sum=k=>{const r=all.filter(x=>x.kind_id===k.id),e=r.filter(x=>x.ended_at);return`<div style="--k:${esc(k.color)}"><h3>${esc(k.name)}</h3><div class="kv"><span><small>Anzahl</small>${r.length} (beendet ${e.length})</span><span><small>Ø Dauer</small>${min(av(e.map(x=>x.ended_at-x.alarm_at)))}</span><span><small>Ø Teilnehmende</small>${av(r.map(x=>x.accepted))??'–'}</span><span><small>Ø bis 1. Annahme</small>${min(av(r.map(x=>x.first_accept==null?null:x.first_accept-x.alarm_at)))}</span><span><small>Ø bis Suchgebiet</small>${min(av(r.map(x=>x.first_area==null?null:x.first_area-x.alarm_at)))}</span></div></div>`};
  const dt=t=>new Date(t*1000).toLocaleString(LOC,{day:'numeric',month:'numeric',year:'numeric',hour:'2-digit',minute:'2-digit'});
  // eine Karte pro Einsatz: Kopf (Art, Zeit, Meldung, Status), Kennzahlen, Knöpfe; bricht um statt seitlich zu scrollen
  const card=x=>{const fl=stRows([['Aufzeichnung',x.record===1?'<span class="on">● läuft</span>':x.record===2?'<span>❚❚ pausiert</span>':x.recorded?'<span>● aufgezeichnet</span>':''],['Anonymisierung',anonChips(x)],['AAR',aar&&x.ended_at?aarChip(x):''],['Archiv',x.arch_snap?`<span>gesichert vor dem Anonymisieren</span>`:'']]);
    return`<div class="inc stc" ${kindCss(x)}><div class="ih">${kindBadge(x)} <span class="mut">${dt(x.alarm_at)}</span><b>${esc(x.message)}</b>${fl}</div>
      <div class="kv"><span><small>Dauer</small>${x.ended_at?min(x.ended_at-x.alarm_at):'läuft'}</span><span><small>Angenommen</small>${x.accepted}${x.declined?` <small>${x.declined} abgelehnt</small>`:''}</span><span><small>1. Annahme</small>${min(x.first_accept==null?null:x.first_accept-x.alarm_at)}</span><span><small>1. im Gebiet</small>${min(x.first_area==null?null:x.first_area-x.alarm_at)}</span></div>
      <div class="ia">${st?`<span class="bg"><button data-l="${x.id}">Log</button>${x.recorded?`<button data-rp="${x.id}">Replay</button>`:''}</span>`:''}${aar&&x.ended_at?aarBtns(x):''}${x.aar_arch?`<span class="bg"><span class="bl">AAR</span><button data-aarc="${x.id}" title="Als PDF herunterladen">PDF</button></span>`:''}${can('archive')&&x.ended_at?`<span class="bg"><button data-arc="${x.id}" title="Einsatz vollständig als ZIP archivieren${x.arch_snap?' (auch aus der Sicherung vor dem Anonymisieren)':''}">Archiv</button></span>`:''}${can('anon')&&(x.ended_at||x.recorded)?`<span class="bg stad">${x.ended_at?`<button class="sec" data-an="${x.id}" title="Personendaten in Stufen anonymisieren (Verwaltung → Anonymisierung)">Anonymisieren</button>`:''}${can('anon')&&x.recorded?`<button class="sec" data-rpd="${x.id}" title="Aufzeichnung dieses Einsatzes löschen">Aufzeichnung löschen</button>`:''}</span>`:''}${x.ended_at&&can('stats')&&can('purge')?`<span class="bg stad">${purgeB('incident',x.id)}</span>`:''}</div></div>`};
  el.innerHTML=`<h2>Einsatzstatistik und Einsatzlog</h2><div class="row" style="align-items:center"><label class="mut" style="flex:0 0 auto">Anzeigen <select id="stF">${artOpts(all,statsF)}</select></label>${can('stats')&&aiOn('stats','adm')?'<button class="aib" id="stAi" title="Die Statistik vom AI-Assistenten in Worte fassen">✨ In Worten</button>':''}${aiOn('chat','adm')?'<button class="aib" id="stAq" title="Eigene Frage an den AI-Assistenten, ohne Einsatzdaten">✨ Frage stellen</button>':''}</div>
    ${aar?`<div class="mut">After Action Review (AAR): je beendetem Einsatz die Erkenntnisse erfassen, freigeben (danach für die Teilnehmenden unter «Meine Einsätze» sichtbar) oder als nicht relevant markieren. Von ${ended.length} beendeten: ${nSt('rel')} freigegeben, ${nSt('wip')} in Arbeit, ${nSt('nr')} nicht relevant, ${nSt('open')} offen${nLock?`, ${nLock} wegen Anonymisierung nicht mehr möglich`:''}.${can('aar_cfg')?' Felder, Titel und Logo: <a href="#aarcfg">After Action Review einrichten</a>.':''}</div>`:''}
    <div class="ssum">${artList(rows,true).map(sum).join('')}</div>
    ${rows.map(card).join('')||'<div class="mut">Keine Einsätze</div>'}`;
  $('#stAi')&&($('#stAi').onclick=()=>aiPanel({title:'Einsatzstatistik in Worten',req:{fn:'stats'},chat:aiOn('chat','adm')}));
  $('#stAq')&&($('#stAq').onclick=()=>aiPanel({title:'Frage an den AI-Assistenten',req:null,chatOnly:true}));
  $('#stF').onchange=e=>{statsF=e.target.value;try{localStorage.setItem('sw_statsf',statsF)}catch(_){}renderStats()};
  const X=id=>all.find(x=>x.id==id);
  el.querySelectorAll('[data-l]').forEach(b=>b.onclick=()=>{const x=X(b.dataset.l);openLog(x.id,`Log (${kindOf(x).name}) – `+x.message,!!x.log_anon||!!x.view_anon,false,x)});
  el.querySelectorAll('[data-an]').forEach(b=>b.onclick=()=>anonDlg(X(b.dataset.an)));
  el.querySelectorAll('[data-ae]').forEach(b=>b.onclick=()=>aarEdit(+b.dataset.ae,X(b.dataset.ae)));
  el.querySelectorAll('[data-av]').forEach(b=>b.onclick=()=>aarShow(+b.dataset.av));
  el.querySelectorAll('[data-aw]').forEach(b=>b.onclick=()=>aarDl(+b.dataset.aw,'docx',X(b.dataset.aw).message));
  el.querySelectorAll('[data-ap]').forEach(b=>b.onclick=()=>aarDl(+b.dataset.ap,'pdf',X(b.dataset.ap).message));
  el.querySelectorAll('[data-aarc]').forEach(b=>b.onclick=()=>aarArchGet(+b.dataset.aarc));
  el.querySelectorAll('[data-arc]').forEach(b=>b.onclick=()=>archDlg(X(b.dataset.arc))); // Einsatzarchiv (Issue #250)
  el.querySelectorAll('[data-rp]').forEach(b=>b.onclick=()=>openReplay(+b.dataset.rp));
  el.querySelectorAll('[data-rpd]').forEach(b=>b.onclick=async()=>{const x=X(b.dataset.rpd);
    if(await ask(`Aufzeichnung von «${x.message}» löschen?\n\nDie Standortverläufe werden endgültig gelöscht, das Replay ist danach nicht mehr möglich. Einsatzlog, Nachrichten, Markierungen, Bereiche und Rettlinge bleiben erhalten.${x.ended_at?'':'\n\nDer Einsatz läuft noch: die Aufzeichnung wird damit beendet.'}`))
      api('incident/replay/delete',{id:x.id}).then(loadStats).catch(fail)})}
/* ---------- Statistik pro Person (Issue #87): wer wie viele Einsätze, Zeiten, Kilometer; je Einsatz, über alle oder je Zeitraum ---------- */
// Daten: stats/people (eine Zeile je Teilnahme) und stats (Einsätze für die Auswahl); ausgewertet wird hier, Filter pro Gerät gemerkt (sw_psf)
const PS_METRIC={n:'Anzahl Einsätze',dur:'Einsatzzeit',km:'Fahrtkilometer',track:'Weg (Aufzeichnung)',wt:'Wasserzeit'};
let psData=null,psF=(()=>{try{return Object.assign({art:'all',per:'all',from:'',to:'',inc:'',m:'n'},JSON.parse(localStorage.getItem('sw_psf')||'{}'))}catch(e){return{art:'all',per:'all',from:'',to:'',inc:'',m:'n'}}})();
async function loadPS(){const el=$('#sPS');try{const[p,s]=await Promise.all([api('stats/people'),api('stats')]);psData={rows:p.rows,inc:s.incidents}}
  catch(e){el.innerHTML='<h2>Statistik pro Person</h2><div class="mut">Statistik nicht verfügbar: '+esc(e.message)+'</div>';return}renderPS()}
const psHrs=s=>s==null?'–':s<3600?Math.round(s/60)+' min':(Math.round(s/360)/10).toLocaleString(LOC)+' h';
const psKm=k=>k==null?'–':(Math.round(k*10)/10).toLocaleString(LOC)+' km';
// Zeitraum: alle, ein Kalenderjahr oder frei (von/bis, Datum inklusive)
function psRange(f=psF){if(/^\d{4}$/.test(f.per))return[new Date(+f.per,0,1)/1000,new Date(+f.per+1,0,1)/1000];
  if(f.per==='custom'){const a=f.from?new Date(f.from+'T00:00')/1000:-Infinity,b=f.to?new Date(f.to+'T00:00')/1000+86400:Infinity;return[a,b]}return[-Infinity,Infinity]}
function renderPS(){const el=$('#sPS'),f=psF,[a,b]=psRange(),save=()=>{try{localStorage.setItem('sw_psf',JSON.stringify(psF))}catch(_){}};
  const years=[...new Set(psData.inc.map(x=>new Date(x.alarm_at*1000).getFullYear()))].sort((x,y)=>y-x);
  const incs=psData.inc.filter(x=>isArt(x,f.art)&&x.alarm_at>=a&&x.alarm_at<b);
  if(f.inc&&!incs.some(x=>x.id==f.inc))f.inc='';
  const sel=f.inc?incs.filter(x=>x.id==f.inc):incs,ids=new Set(sel.map(x=>x.id));
  const rows=psData.rows.filter(r=>ids.has(r.incident_id)),acc=rows.filter(r=>!r.declined);
  // pro Person zusammenfassen (auch endgültig anonymisierte Einsätze, der Server ordnet sie den Personen zu)
  const P=new Map();rows.forEach(r=>{let p=P.get(r.user_id);if(!p)P.set(r.user_id,p={id:r.user_id,name:r.name,username:r.username,active:r.active,n:0,kn:{},dec:0,dur:0,react:[],area:0,trips:0,km:0,track:0,wt:0,wtn:0,arr:[],site:0,modes:{}});
    if(r.declined){p.dec++;return}p.n++;p.kn[r.kind_id]=(p.kn[r.kind_id]||0)+1;p.dur+=r.dur;if(r.react!=null)p.react.push(r.react);if(r.area!=null)p.area++;p.trips+=r.trips;p.km+=r.km;p.track+=r.track_km||0;p.wt+=r.wt||0;p.wtn+=r.wt_n||0;if(r.arr!=null)p.arr.push(r.arr);p.site+=r.site||0;if(r.mode_name)p.modes[r.mode_name]=(p.modes[r.mode_name]||0)+1});
  psKinds=artList(sel,true);const ppl=[...P.values()],val=p=>f.m==='n'?p.n:f.m==='dur'?p.dur:f.m==='wt'?p.wt:f.m==='km'?p.km:p.track,fmt=v=>f.m==='n'?String(v):f.m==='dur'||f.m==='wt'?psHrs(v):psKm(v);
  ppl.sort((x,y)=>val(y)-val(x)||y.n-x.n||x.name.localeCompare(y.name,'de'));
  const avg=l=>l.length?l.reduce((s,x)=>s+x,0)/l.length:null,sumF=k=>acc.reduce((s,r)=>s+(r[k]||0),0);
  const dt=t=>new Date(t*1000).toLocaleString(LOC,{day:'numeric',month:'numeric',year:'numeric',hour:'2-digit',minute:'2-digit'});
  el.innerHTML=`<h2>Statistik pro Person</h2>
    <div class="row psf"><label class="mut">Art<select id="psArt">${artOpts(psData.inc,f.art)}</select></label>
      <label class="mut">Zeitraum<select id="psPer"><option value="all">Gesamte Zeit</option>${years.map(y=>`<option value="${y}" ${String(y)===f.per?'selected':''}>${y}</option>`).join('')}<option value="custom" ${f.per==='custom'?'selected':''}>Von – bis …</option></select></label>
      ${f.per==='custom'?`<label class="mut">Von<input type="date" id="psFrom" value="${esc(f.from)}"></label><label class="mut">Bis<input type="date" id="psTo" value="${esc(f.to)}"></label>`:''}
      <label class="mut psinc">Einsatz<select id="psInc"><option value="">Alle im Zeitraum (${incs.length})</option>${incs.map(x=>`<option value="${x.id}" ${x.id==f.inc?'selected':''}>${esc(kindOf(x).name)} ${dt(x.alarm_at)} – ${esc(x.message.slice(0,60))}</option>`).join('')}</select></label></div>
    <div class="ssum"><div style="--k:var(--ex)"><h3>Übersicht</h3><div class="kv">${kindCounts(sel,sel)}<span><small>Teilnahmen</small>${acc.length}${rows.length>acc.length?` <small>${rows.length-acc.length} abgelehnt</small>`:''}</span><span><small>Personen</small>${ppl.filter(p=>p.n).length}</span>
      <span><small>Einsatzzeit gesamt</small>${psHrs(sumF('dur'))}</span><span><small>Ø Reaktionszeit</small>${psHrs(avg(acc.map(r=>r.react).filter(x=>x!=null)))}</span><span><small>Fahrten</small>${sumF('trips')} · ${psKm(sumF('km'))}</span><span><small>Weg (Aufzeichnung)</small>${psKm(sumF('track_km'))}</span>${sumF('wt')?`<span><small>Wasserzeit</small>${psHrs(sumF('wt'))} <small>${sumF('wt_n')}×</small></span>`:''}${acc.some(r=>r.arr!=null)?`<span><small>Ø Eintreffzeit</small>${psHrs(avg(acc.map(r=>r.arr).filter(x=>x!=null)))}</span>`:''}${sumF('site')?`<span><small>Zeit vor Ort</small>${psHrs(sumF('site'))}</span>`:''}</div>
</div></div>
    ${f.inc?'':psMonths(sel)}
    <div class="row" style="align-items:center;margin-top:.8rem"><h3 style="margin:0;flex:1 1 auto">Pro Person</h3><label class="mut" style="flex:0 0 auto">Sortieren nach<select id="psM">${Object.entries(PS_METRIC).map(([k,v])=>`<option value="${k}" ${k===f.m?'selected':''}>${v}</option>`).join('')}</select></label><button class="sec" id="psCsv" style="flex:0 0 auto">CSV</button></div>
    ${psBars(ppl.filter(p=>val(p)>0).slice(0,15),val,fmt)}
    ${ppl.map(p=>`<div class="inc usr ${p.active?'':'off'}"><div class="ih"><b>${nmG(p.name,p.id)}</b><span class="mut">${esc(p.username)}${p.active?'':' · deaktiviert'}</span>${Object.keys(p.modes).length?`<div class="fl">${Object.entries(p.modes).sort((x,y)=>y[1]-x[1]).map(([k,v])=>`<span>${esc(k)} ${v}×</span>`).join('')}</div>`:''}</div>
      <div class="kv">${psKinds.filter(k=>p.kn[k.id]).map(k=>`<span><small>${esc(k.name)}</small>${p.kn[k.id]}</span>`).join('')}<span><small>Einsatzzeit</small>${psHrs(p.dur)}</span><span><small>Ø Reaktion</small>${psHrs(avg(p.react))}</span>
      <span><small>Abgelehnt</small>${p.dec}</span><span><small>Suchgebiet erreicht</small>${p.area}</span><span><small>Fahrten</small>${p.trips?p.trips+' · '+psKm(p.km):'–'}</span><span><small>Weg</small>${p.track?psKm(p.track):'–'}</span><span><small>Wasserzeit</small>${p.wt?psHrs(p.wt)+' <small>'+p.wtn+'×</small>':'–'}</span>${p.arr.length||p.site?`<span><small>Ø Eintreffzeit</small>${psHrs(avg(p.arr))}</span><span><small>Zeit vor Ort</small>${p.site?psHrs(p.site):'–'}</span>`:''}</div></div>`).join('')||'<div class="mut">Keine Teilnahmen im gewählten Bereich.</div>'}
    <div class="mut" style="font-size:.8rem;margin-top:.6rem">Einsatzzeit: ab Annahme bis Verlassen bzw. Einsatzende (bei Wiedereinstieg je Abschnitt). Reaktionszeit: Alarm bis erste Annahme. Fahrtkilometer: erkannte Fahrten mit Fahrzeug gemäss Einsatzlog (Luftlinie). Weg: Summe der aufgezeichneten Standorte, nur bei Einsätzen mit Aufzeichnung. Wasserzeit: Summe der Zeiten im Wasser (Wasserzeit-Überwachung) mit Anzahl. Eintreffzeit: Annahme bis zum ersten Status «Vor Ort», Zeit vor Ort: Summe der Zeiten mit einem Status vor Ort (Statusmeldungen).</div>`;
  const set=(k,v)=>{psF[k]=v;save();renderPS()};
  $('#psArt').onchange=e=>set('art',e.target.value);$('#psPer').onchange=e=>set('per',e.target.value);$('#psInc').onchange=e=>set('inc',e.target.value);$('#psM').onchange=e=>set('m',e.target.value);
  if($('#psFrom')){$('#psFrom').onchange=e=>set('from',e.target.value);$('#psTo').onchange=e=>set('to',e.target.value)}
  $('#psCsv').onclick=()=>{const q=v=>'"'+String(v??'').replace(/"/g,'""')+'"',h=['Name','Benutzername',...psKinds.map(k=>k.name),'Abgelehnt','Einsatzzeit (min)','Ø Reaktionszeit (min)','Suchgebiet erreicht','Fahrten','Fahrtkilometer','Weg Aufzeichnung (km)','Wasserzeit (min)','Wasserzeit (Anzahl)','Ø Eintreffzeit (min)','Zeit vor Ort (min)'];
    const csv=[h,...ppl.map(p=>[p.name,p.username,...psKinds.map(k=>p.kn[k.id]||0),p.dec,Math.round(p.dur/60),p.react.length?Math.round(avg(p.react)/60):'',p.area,p.trips,p.km.toFixed(1),p.track.toFixed(1),Math.round(p.wt/60),p.wtn,p.arr.length?Math.round(avg(p.arr)/60):'',Math.round(p.site/60)])].map(r=>r.map(q).join(';')).join('\r\n');
    saveBlob(new Blob(['﻿'+csv],{type:'text/csv'}),'statistik-pro-person.csv')};
  psTips(el)}
let psKinds=[]; // Einsatztypen im gewählten Bereich, für Karten, CSV und Diagramme
const psLeg=()=>psKinds.length?`<div class="pslg">${psKinds.map(k=>`<span><i style="background:${esc(k.color)}"></i>${esc(k.name)}</span>`).join('')}</div>`:'';
// Säulen je Monat (je Einsatztyp gestapelt, 2 px Abstand, gerundete Enden), Hinweis beim Darüberfahren
function psMonths(sel){if(!sel.length)return'';const k=t=>{const d=new Date(t*1000);return d.getFullYear()*12+d.getMonth()},ks=sel.map(x=>k(x.alarm_at));
  let lo=Math.min(...ks),hi=Math.max(...ks);if(hi-lo>35)lo=hi-35;const n=hi-lo+1,M=[];for(let i=0;i<n;i++)M.push({k:lo+i,c:{},t:0});
  sel.forEach(x=>{const i=k(x.alarm_at)-lo;if(i>=0){M[i].c[x.kind_id]=(M[i].c[x.kind_id]||0)+1;M[i].t++}});
  const W=psW(),H=140,pl=26,pb=22,pt=8,mx=Math.max(1,...M.map(m=>m.t)),bw=(W-pl)/n,y=v=>(H-pb-pt)*v/mx,mn=m=>new Date(Math.floor(m.k/12),m.k%12,1).toLocaleDateString(LOC,{month:'short',year:'2-digit'});
  const step=Math.ceil(n/Math.max(1,Math.floor(W/62))),ticks=[...new Set([0,Math.ceil(mx/2),mx])];
  const bar=(m,i)=>{const w=Math.max(2,Math.min(44,bw*.64)),x=pl+i*bw+(bw-w)/2,base=H-pb,tip=`${mn(m)}: ${psKinds.filter(q=>m.c[q.id]).map(q=>`${m.c[q.id]} ${q.name}`).join(', ')||'keine'}`,sg=psKinds.filter(q=>m.c[q.id]);
    const seg=(h,y0,c,top)=>h<=0?'':top?`<path d="M${x},${y0} v${-(h-Math.min(4,h))} q0,${-Math.min(4,h)} ${Math.min(4,w/2)},${-Math.min(4,h)} h${w-2*Math.min(4,w/2)} q${Math.min(4,w/2)},0 ${Math.min(4,w/2)},${Math.min(4,h)} v${h-Math.min(4,h)} z" fill="${c}"/>`:`<rect x="${x}" y="${y0-h}" width="${w}" height="${h}" fill="${c}"/>`;
    let y0=base;const bars=sg.map((q,j)=>{const g=j?2:0,h=Math.max(0,y(m.c[q.id])-g);y0-=g;const r=seg(h,y0,esc(q.color),j===sg.length-1);y0-=h;return r}).join('');return`<g class="pstip" data-tip="${esc(tip)}"><rect x="${pl+i*bw}" y="${pt}" width="${bw}" height="${H-pb-pt}" fill="transparent"/>${bars}</g>${i%step===0?`<text x="${x+w/2}" y="${H-6}" text-anchor="middle">${mn(m)}</text>`:''}`};
  return`<h3>Einsätze pro Monat</h3>${psLeg()}
    <svg class="psch" viewBox="0 0 ${W} ${H}" role="img" aria-label="Einsätze pro Monat">${ticks.map(t=>`<line x1="${pl}" x2="${W}" y1="${H-pb-y(t)}" y2="${H-pb-y(t)}"/><text x="${pl-5}" y="${H-pb-y(t)+4}" text-anchor="end">${t}</text>`).join('')}${M.map(bar).join('')}</svg>`}
// Diagrammbreite = verfügbare Breite, damit die Schrift am Handy nicht mitschrumpft
const psW=()=>Math.max(280,Math.min(960,(($('#sPS')||$('#myStat'))?.clientWidth||640)-40));
// waagrechte Balken je Person (bei Anzahl je Einsatztyp gestapelt), höchstens 15
function psBars(ppl,val,fmt){if(!ppl.length)return'';const W=psW(),lh=24,lw=Math.min(150,Math.round(W*.32)),H=ppl.length*lh+4,mx=Math.max(...ppl.map(val)),cnt=psF.m==='n',sx=v=>(W-lw-70)*v/mx;
  const end=(x,y,w,h,c)=>w<=0?'':`<path d="M${x},${y} h${w-Math.min(4,w)} q${Math.min(4,w)},0 ${Math.min(4,w)},${Math.min(4,h/2)} v${h-2*Math.min(4,h/2)} q0,${Math.min(4,h/2)} ${-Math.min(4,w)},${Math.min(4,h/2)} h${-(w-Math.min(4,w))} z" fill="${c}"/>`;
  return`${cnt?psLeg():''}<svg class="psch" viewBox="0 0 ${W} ${H}" role="img" aria-label="${esc(PS_METRIC[psF.m])} pro Person">${ppl.map((p,i)=>{const y=i*lh+4,h=lh-8,v=val(p),tip=`${p.name}: ${cnt?psKinds.filter(k=>p.kn[k.id]).map(k=>`${p.kn[k.id]} ${k.name}`).join(', '):fmt(v)}`;
    const mc=Math.max(6,Math.floor(lw/7.5)),nm=p.name.length>mc?p.name.slice(0,mc-1)+'…':p.name,sg=cnt?psKinds.filter(k=>p.kn[k.id]):[];let x0=lw;
    return`<g class="pstip" data-tip="${esc(tip)}"><rect x="0" y="${y-3}" width="${W}" height="${lh}" fill="transparent"/><text x="${lw-8}" y="${y+h/2+4}" text-anchor="end" class="nm">${esc(nm)}</text>
      ${cnt?sg.map((k,j)=>{const g=j?2:0,w=Math.max(0,sx(p.kn[k.id])-g),last=j===sg.length-1;x0+=g;const r=last?end(x0,y,w,h,esc(k.color)):`<rect x="${x0}" y="${y}" width="${w}" height="${h}" fill="${esc(k.color)}"/>`;x0+=w;return r}).join(''):end(lw,y,sx(v),h,'var(--ex)')}<text x="${lw+sx(v)+6}" y="${y+h/2+4}">${esc(fmt(v))}</text></g>`}).join('')}</svg>`}
function psTips(el){let t=$('#psTip');if(!t){t=document.createElement('div');t.id='psTip';document.body.appendChild(t)}
  el.querySelectorAll('.pstip').forEach(g=>{g.onmousemove=e=>{t.textContent=g.dataset.tip;t.style.display='block';t.style.left=Math.min(e.clientX+12,innerWidth-t.offsetWidth-8)+'px';t.style.top=(e.clientY+14)+'px'};
    g.onmouseleave=()=>t.style.display='none';g.onclick=g.onmousemove})}
