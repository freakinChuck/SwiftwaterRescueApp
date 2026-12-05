// Einsatz-App: Lagebild als PDF für die Übergabe an Partner (Issue #249). Klassisches Skript, eingebunden in index.html und lagebild.html (native App über openWeb).
// Fester Stand des Einsatzes: Kopf (Einsatz, Typ, Alarm, Stand, Organisation mit Logo), Karte mit Grundkarte (Kacheln des Kartenanbieters auf einem Canvas,
// ohne CORS bzw. offline als Skizze ohne Grundkarte), Legende, PLS in LV95 und WGS84, Fliessgeschwindigkeit und Driftdistanz, Suchgebiet, Rettlinge mit Status,
// Kräfte je Spezialrolle, Aufträge des Einsatzplans, Markierungen, die letzten 20 Log-Einträge. Erzeugt im Browser mit jsPDF wie das AAR, danach Log-Eintrag über incident/sitrep.
// Nur Funktionen und Konstanten, damit beide Seiten die Datei laden können; die Daten kommen als Objekt aus lbData (keine globalen Namen der Einsatz-App).
const LB_LIB={pdf:'https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js',at:'https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js'};
const lbJs={};
const lbLoad=u=>lbJs[u]=lbJs[u]||new Promise((ok,no)=>{const s=document.createElement('script');s.src=u;s.onload=ok;s.onerror=()=>{delete lbJs[u];no(new Error('Bibliothek für das PDF konnte nicht geladen werden (Verbindung?)'))};document.head.appendChild(s)});
const lbDt=t=>t?new Date(t*1000).toLocaleString(LOC,{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'}):'–';
const lbTm=t=>new Date(t*1000).toLocaleTimeString(LOC,{hour:'2-digit',minute:'2-digit'});
const lbDur=s=>{const m=Math.max(0,Math.round(s/60));return m<60?m+' min':Math.floor(m/60)+' h '+String(m%60).padStart(2,'0')+' min'};
const lbKm=m=>m<1000?Math.round(m)+' m':(m/1000).toFixed(m<10000?2:1)+' km';
// Daten für das Lagebild: s = Stand wie incident/state, R = Spezialrollen, M = Einrückoptionen, A = Suchgebiet {polys, lines, circles, info}, P = Kartenanbieter (MAP_PROVIDERS),
// view = Kartenausschnitt [[s, w], [n, e]] oder null (= ganzes Einsatzgebiet), ways = Gewässernetz (Linien {lat, lon}) für die Skizze, by = erstellt von, org = me.org_info
function lbData(s,R,M,A,P,view,ways,by,org){const i=s.incident,F=s.features||{},on=k=>F[k]!==0;
  const pls=[];if(i.lat!=null)pls.push({lat:i.lat,lon:i.lon,at:i.pls_at,label:'PLS des Einsatzes'});
  const res=on('res')?(s.rescuees||[]).filter(r=>!r.removed):[];
  res.filter(r=>r.pls_lat!=null).forEach(r=>pls.push({lat:r.pls_lat,lon:r.pls_lon,at:r.pls_at,label:'PLS «'+r.name+'»',res:r}));
  if(P&&P.vec)P=Object.values(MAP_PROVIDERS).find(x=>!x.vec)||null; // eigene Vektorkarte: keine Kacheln als Bild, erste Rasterkarte
  return{i,now:s.now||Math.floor(Date.now()/1000),all:s.participants||[],ppl:(s.participants||[]).filter(p=>!p.left_at&&p.mode!=='declined'),ext:on('ext')?(s.externals||[]).map(e=>({...e,ext:1})):[],
    res,pois:on('poi')?s.pois||[]:[],plan:s.plan||null,log:s.log||null,R:R||[],M:M||[],A:on('area')&&A?A:{polys:[],lines:[],circles:[],info:[]},area:on('area'),pls,P,view,ways:ways||[],by,org:org||null,fa:s.flow_area||null,kind:kindOf(i)}}
// Namen: anonym = Spezialrolle bzw. Einrückoption (mehrere gleiche nummeriert), Rettlinge «Rettling 1» …
function lbNames(D,anon){const lab=p=>{const r=D.R.find(x=>x.id==p.role_id);return r?r.name:p.ext?T('Externe Einsatzkraft'):T((D.M.find(x=>x.code===p.mode)||{}).name||'Einsatzkraft')};
  const key=p=>p.ext?'x'+p.id:'u'+p.user_id,m=new Map(),list=[...D.all.filter(p=>p.mode!=='declined'),...D.ext],n={},c={};
  list.forEach(p=>{const l=lab(p);n[l]=(n[l]||0)+1});list.forEach(p=>{const l=lab(p);c[l]=(c[l]||0)+1;m.set(key(p),n[l]>1?l+' '+c[l]:l)});
  const rn=new Map(D.res.map((r,k)=>[r.id,T(`Rettling ${k+1}`)]));
  const nm=p=>anon?m.get(key(p))||lab(p):p.name;
  const res=r=>anon?rn.get(r.id)||T('Rettling'):r.name;
  // Log und Texte: Namen der Personen und Rettlinge ersetzen (längere zuerst)
  const sub=[...D.all.map(p=>[p.name,m.get('u'+p.user_id)||T('Einsatzkraft')]),...D.ext.map(e=>[e.name,m.get('x'+e.id)]),...D.res.map(r=>[r.name,rn.get(r.id)])].filter(x=>x[0]&&x[1]).sort((a,b)=>b[0].length-a[0].length);
  const txt=t=>{t=String(t??'');if(!anon)return t;for(const[a,b]of sub)t=t.split(a).join(b);return t};
  const logNm=l=>!anon?l.name||T('System'):l.uid?m.get('u'+l.uid)||T('Einsatzkraft'):l.name?txt(l.name):T('System');
  return{nm,res,txt,logNm}}
/* ---------- Karte als Bild ---------- */
const LB_W=1600,LB_H=1100;
const lbX=(lon,z)=>(lon+180)/360*256*2**z,lbY=(lat,z)=>{const s=Math.sin(lat*Math.PI/180);return(.5-Math.log((1+s)/(1-s))/(4*Math.PI))*256*2**z};
// alle Punkte einer Geometrie ([lat, lon], {lat, lon|lng}, verschachtelt)
function lbPts(x,out=[]){if(!x)return out;if(Array.isArray(x)){if(x.length===2&&typeof x[0]==='number'&&typeof x[1]==='number')out.push([x[0],x[1]]);else x.forEach(y=>lbPts(y,out))}
  else if(typeof x.lat==='number')out.push([x.lat,x.lon??x.lng]);return out}
const lbRings=x=>{if(!Array.isArray(x)||!x.length)return[];const p=x[0];return Array.isArray(p)&&typeof p[0]==='number'||p&&typeof p.lat==='number'?[lbPts(x)]:x.flatMap(lbRings)};
// Ausschnitt [s, w, n, e]: gewählte Ansicht, sonst alle Elemente des Lagebilds mit Rand
function lbBox(D){if(D.view){const[[s,w],[n,e]]=D.view;return[s,w,n,e]}
  const P=[...D.pls.map(p=>[p.lat,p.lon]),...lbPts(D.A.polys),...lbPts(D.A.lines),...D.ppl.filter(p=>p.lat!=null).map(p=>[p.lat,p.lon]),...D.ext.filter(p=>p.lat!=null).map(p=>[p.lat,p.lon]),
    ...D.res.filter(r=>r.lat!=null).map(r=>[r.lat,r.lon]),...lbPts(D.pois.map(p=>p.pts))];
  D.A.circles.forEach(c=>{const dl=c.r/111320,dn=dl/Math.cos(c.lat*Math.PI/180);P.push([c.lat-dl,c.lon-dn],[c.lat+dl,c.lon+dn])});
  if(!P.length)return null;let s=Math.min(...P.map(p=>p[0])),n=Math.max(...P.map(p=>p[0])),w=Math.min(...P.map(p=>p[1])),e=Math.max(...P.map(p=>p[1]));
  const k=Math.cos((s+n)/2*Math.PI/180),mn=.0045;if(n-s<mn){const c=(n+s)/2;s=c-mn/2;n=c+mn/2}if((e-w)*k<mn){const c=(e+w)/2;w=c-mn/k/2;e=c+mn/k/2} // mindestens ca. 500 m
  const ps=(n-s)*.08,pw=(e-w)*.08;return[s-ps,w-pw,n+ps,e+pw]}
const lbImg=(src,cors)=>new Promise(ok=>{const im=new Image();if(cors)im.crossOrigin='anonymous';const to=setTimeout(()=>{im.src='';ok(null)},12000);im.onload=()=>{clearTimeout(to);ok(im)};im.onerror=()=>{clearTimeout(to);ok(null)};im.src=src});
const lbCol=(c,d)=>hexCol(c)||d;
// Zeichnen auf dem Canvas: Text mit weissem Rand, Personen, Rettlinge, PLS, Markierungen (gemeinsam für Karte und Legende)
function lbLabel(g,t,x,y,al='left',sz=22){g.font=`600 ${sz}px Helvetica,Arial,sans-serif`;g.textAlign=al;g.textBaseline='middle';g.lineJoin='round';g.lineWidth=5;g.strokeStyle='rgba(255,255,255,.92)';g.strokeText(t,x,y);g.fillStyle='#111';g.fillText(t,x,y)}
function lbPerson(g,x,y,col,ext,fill,ini){g.beginPath();g.arc(x,y,17,0,2*Math.PI);g.fillStyle=ext?fill||col:'#fff';g.fill();g.lineWidth=5;g.strokeStyle=col;g.stroke();
  if(ini){g.font='bold 15px Helvetica,Arial,sans-serif';g.textAlign='center';g.textBaseline='middle';g.fillStyle=ext?'#fff':'#111';g.fillText(ini,x,y+1)}}
function lbRes(g,x,y,ok){g.fillStyle=ok?'#2e9d4f':'#d62828';g.strokeStyle='#fff';g.lineWidth=3;g.beginPath();g.rect(x-16,y-16,32,32);g.fill();g.stroke();g.font='bold 20px Helvetica,Arial,sans-serif';g.textAlign='center';g.textBaseline='middle';g.fillStyle='#fff';g.fillText(ok?'✓':'R',x,y+1)}
function lbPls(g,x,y,on){g.beginPath();g.arc(x,y,13,0,2*Math.PI);g.fillStyle='#fff';g.fill();g.lineWidth=5;g.strokeStyle=on?'#ff4d2e':'#999';g.stroke();g.beginPath();g.arc(x,y,4,0,2*Math.PI);g.fillStyle=on?'#ff4d2e':'#999';g.fill()}
function lbFlag(g,x,y,col){g.fillStyle=col;g.strokeStyle='#fff';g.lineWidth=3;g.beginPath();g.moveTo(x,y);g.lineTo(x,y-34);g.lineTo(x+24,y-26);g.lineTo(x,y-18);g.closePath();g.fill();g.stroke();g.beginPath();g.moveTo(x,y);g.lineTo(x,y-34);g.strokeStyle='#333';g.lineWidth=3;g.stroke()}
const lbIni=p=>p.ext&&p.abbr?String(p.abbr).slice(0,3):(p.name||'?').split(' ').map(s=>s[0]).join('').slice(0,2).toUpperCase();
// Karte: Grundkarte aus Kacheln (bruchzahliger Zoom, Kacheln des nächsten ganzen), darüber Suchgebiet, Bereiche, Linien, Markierungen, PLS, Einsatzkräfte, Externe, Rettlinge
async function lbMap(D,N,anon){const box=lbBox(D);if(!box)return null;const[s,w,n,e]=box,W=LB_W,H=LB_H,P=D.P;
  const nat=P?Math.min(P.nat||P.max||18,P.max||19):18;let zf=Math.log2(Math.min(W*.96/(lbX(e,0)-lbX(w,0)),H*.96/(lbY(s,0)-lbY(n,0))));zf=Math.max(1,Math.min(zf,D.view?nat+1:Math.min(nat,17.5)));
  const cx=(lbX(w,zf)+lbX(e,zf))/2,cy=(lbY(n,zf)+lbY(s,zf))/2,px=(lat,lon)=>[lbX(lon,zf)-cx+W/2,lbY(lat,zf)-cy+H/2];
  const c=document.createElement('canvas');c.width=W;c.height=H;let g=c.getContext('2d');g.fillStyle='#eef2f4';g.fillRect(0,0,W,H);let base=false;
  if(P&&P.url){const zt=Math.max(0,Math.min(nat,Math.round(zf))),k=2**(zf-zt),ox=(cx-W/2)/k,oy=(cy-H/2)/k,nT=2**zt,sub=P.sub?(Array.isArray(P.sub)?P.sub:String(P.sub).split('')):[''],jobs=[];
    for(let tx=Math.floor(ox/256);tx<=Math.floor((ox+W/k)/256);tx++)for(let ty=Math.floor(oy/256);ty<=Math.floor((oy+H/k)/256);ty++){if(ty<0||ty>=nT)continue;const x=((tx%nT)+nT)%nT;
      const u=P.url.replace('{s}',sub[(x+ty)%sub.length]||'').replace('{z}',zt).replace('{x}',x).replace('{y}',ty).replace('{r}','');
      jobs.push(lbImg(u,true).then(im=>im&&{im,dx:(tx*256-ox)*k,dy:(ty*256-oy)*k}))}
    const T0=(await Promise.all(jobs)).filter(Boolean),sz=256*k;T0.forEach(t=>g.drawImage(t.im,Math.floor(t.dx),Math.floor(t.dy),Math.ceil(sz)+1,Math.ceil(sz)+1));base=T0.length>0;
    if(base)try{g.getImageData(0,0,1,1)}catch(x){base=false;g=null} // Canvas «verunreinigt» (Anbieter ohne CORS): neu ohne Grundkarte
    if(!g){g=c.getContext('2d');g.clearRect(0,0,W,H);g.fillStyle='#eef2f4';g.fillRect(0,0,W,H)}}
  const path=pts=>{g.beginPath();pts.forEach((q,j)=>{const[x,y]=px(q[0],q[1]);j?g.lineTo(x,y):g.moveTo(x,y)})};
  if(!base)D.ways.forEach(l=>{path(lbPts(l));g.strokeStyle='#6fa8dc';g.lineWidth=4;g.stroke()}); // Skizze: Gewässernetz, soweit geladen
  // Suchgebiet
  const mpp=156543.03392*Math.cos((s+n)/2*Math.PI/180)/2**zf;
  D.A.circles.forEach(q=>{const[x,y]=px(q.lat,q.lon);g.beginPath();g.arc(x,y,q.r/mpp,0,2*Math.PI);g.fillStyle='rgba(255,77,46,.12)';g.fill();g.setLineDash([12,8]);g.strokeStyle='#ff4d2e';g.lineWidth=3;g.stroke();g.setLineDash([])});
  D.A.polys.forEach(pg=>{g.beginPath();lbRings(pg).forEach(r=>r.forEach((q,j)=>{const[x,y]=px(q[0],q[1]);j?g.lineTo(x,y):g.moveTo(x,y)}));g.closePath();g.fillStyle='rgba(255,77,46,.28)';g.fill('evenodd');g.strokeStyle='#ff4d2e';g.lineWidth=1.5;g.stroke()});
  D.A.lines.forEach(l=>{path(lbPts(l));g.strokeStyle='#ff4d2e';g.lineWidth=4;g.stroke()});
  // Bereiche und Linien der Einsatzleitung, danach Markierungen
  const lbls=[];D.pois.filter(p=>p.kind!=='point').forEach(p=>{const col=lbCol(p.color,'#1d7fd1'),pts=lbPts(p.pts);path(pts);
    if(p.kind==='area'){g.closePath();g.globalAlpha=.18;g.fillStyle=col;g.fill();g.globalAlpha=1;g.strokeStyle=col;g.lineWidth=3;g.stroke();const m=pts.reduce((a,q)=>[a[0]+q[0]/pts.length,a[1]+q[1]/pts.length],[0,0]);lbls.push([p.name,...px(m[0],m[1]),'center'])}
    else{g.strokeStyle=col;g.lineWidth=6;g.stroke();const m=pts[Math.floor(pts.length/2)];if(m)lbls.push([p.name,...px(m[0],m[1]),'center'])}});
  for(const p of D.pois.filter(p=>p.kind==='point')){const q=lbPts(p.pts)[0];if(!q)continue;const[x,y]=px(q[0],q[1]),im=p.sym?await lbImg('img/sym/'+encodeURIComponent(p.sym)+'.svg'):null;
    if(im){const h=40,wd=h*(im.naturalWidth||1)/(im.naturalHeight||1);g.drawImage(im,x-wd/2,p.sym_foot?y-h:y-h/2,wd,h);lbls.push([p.name,x+wd/2+6,p.sym_foot?y-h/2:y])}else{lbFlag(g,x,y,lbCol(p.color,'#1d7fd1'));lbls.push([p.name,x+28,y-24])}}
  D.pls.forEach(p=>{const[x,y]=px(p.lat,p.lon);lbPls(g,x,y,p.res?!p.res.rescued_at&&p.res.lat==null:true)});
  [...D.ppl.filter(p=>p.lat!=null),...D.ext.filter(p=>p.lat!=null)].forEach(p=>{const[x,y]=px(p.lat,p.lon),r=D.R.find(q=>q.id==p.role_id),fc=p.ext&&hexCol(p.color),col=(r&&hexCol(r.color))||fc||'#5f8796';
    lbPerson(g,x,y,col,p.ext,fc,anon?'':lbIni(p));if(anon||p.ext)lbls.push([N.nm(p),x+22,y])});
  D.res.filter(r=>r.lat!=null).forEach(r=>{const[x,y]=px(r.lat,r.lon);lbRes(g,x,y,!!r.rescued_at);lbls.push([N.res(r),x+22,y])});
  lbls.forEach(([t,x,y,al])=>t&&lbLabel(g,String(t).slice(0,40),x,y,al||'left'));
  // Massstab unten links, Norden oben rechts, Quelle unten rechts
  const want=mpp*220,p10=10**Math.floor(Math.log10(want)),m=[1,2,5,10].map(f=>f*p10).filter(v=>v<=want).pop()||p10,len=m/mpp;
  g.fillStyle='rgba(255,255,255,.85)';g.fillRect(16,H-62,len+40,46);g.fillStyle='#111';g.fillRect(36,H-30,len,6);g.font='600 20px Helvetica,Arial,sans-serif';g.textAlign='left';g.textBaseline='alphabetic';g.fillText(lbKm(m),36,H-38);
  g.fillStyle='rgba(255,255,255,.85)';g.beginPath();g.arc(W-44,44,28,0,2*Math.PI);g.fill();g.fillStyle='#111';g.beginPath();g.moveTo(W-44,22);g.lineTo(W-54,50);g.lineTo(W-44,44);g.lineTo(W-34,50);g.closePath();g.fill();g.font='bold 16px Helvetica,Arial,sans-serif';g.textAlign='center';g.fillText('N',W-44,66);
  const attr=base&&P?String(P.attr||'').replace(/<[^>]*>/g,'').replace(/&copy;/g,'©').replace(/&amp;/g,'&'):'';if(attr){g.font='16px Helvetica,Arial,sans-serif';const tw=g.measureText(attr).width;g.fillStyle='rgba(255,255,255,.8)';g.fillRect(W-tw-20,H-26,tw+20,26);g.fillStyle='#333';g.textAlign='right';g.fillText(attr,W-10,H-8)}
  return{src:c.toDataURL('image/jpeg',.88),base,label:P?P.label:''}}
// Legende: nur Arten, die im Lagebild vorkommen
function lbLegend(D){const it=[];const add=(t,f)=>it.push([t,f]);
  if(D.A.polys.length||D.A.lines.length||D.A.circles.length)add(T('Suchgebiet'),(g,x,y)=>{g.fillStyle='rgba(255,77,46,.35)';g.fillRect(x-18,y-12,36,24);g.strokeStyle='#ff4d2e';g.lineWidth=3;g.strokeRect(x-18,y-12,36,24)});
  if(D.pls.length)add(T('PLS (Ort und Zeit zuletzt gesehen)'),(g,x,y)=>lbPls(g,x,y,true));
  if(D.ppl.some(p=>p.lat!=null))add(T('Einsatzkraft (Farbe = Spezialrolle)'),(g,x,y)=>lbPerson(g,x,y,'#5f8796',false,'',''));
  if(D.ext.some(p=>p.lat!=null))add(T('Externe Einsatzkraft'),(g,x,y)=>lbPerson(g,x,y,'#5f8796',true,'#5f8796',''));
  if(D.res.some(r=>r.lat!=null&&!r.rescued_at))add(T('Rettling, Standort bekannt'),(g,x,y)=>lbRes(g,x,y,false));
  if(D.res.some(r=>r.rescued_at&&r.lat!=null))add(T('Rettling gerettet'),(g,x,y)=>lbRes(g,x,y,true));
  if(D.pois.some(p=>p.kind==='point'))add(T('Markierung'),(g,x,y)=>lbFlag(g,x-6,y+16,'#1d7fd1'));
  if(D.pois.some(p=>p.kind==='area'))add(T('Bereich'),(g,x,y)=>{g.globalAlpha=.25;g.fillStyle='#1d7fd1';g.fillRect(x-18,y-12,36,24);g.globalAlpha=1;g.strokeStyle='#1d7fd1';g.lineWidth=3;g.strokeRect(x-18,y-12,36,24)});
  if(D.pois.some(p=>p.kind==='line'))add(T('Linie'),(g,x,y)=>{g.strokeStyle='#1d7fd1';g.lineWidth=6;g.beginPath();g.moveTo(x-18,y);g.lineTo(x+18,y);g.stroke()});
  if(!it.length)return null;const per=3,rows=Math.ceil(it.length/per),c=document.createElement('canvas');c.width=LB_W;c.height=rows*56+8;const g=c.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,c.width,c.height);
  it.forEach(([t,f],k)=>{const x=40+(k%per)*(LB_W/per),y=32+Math.floor(k/per)*56;f(g,x,y);g.font='22px Helvetica,Arial,sans-serif';g.fillStyle='#111';g.textAlign='left';g.textBaseline='middle';g.fillText(t,x+34,y)});
  return{src:c.toDataURL('image/png'),w:c.width,h:c.height}}
// Logo der Organisation (Route org/logo) als PNG für jsPDF
async function lbLogo(o){const u=orgLogo(o);if(!u)return null;try{const b=await(await fetch(u)).blob(),url=URL.createObjectURL(b),im=await lbImg(url);URL.revokeObjectURL(url);if(!im)return null;
  const k=Math.min(1,600/Math.max(im.naturalWidth,im.naturalHeight)),c=document.createElement('canvas');c.width=Math.max(1,Math.round(im.naturalWidth*k));c.height=Math.max(1,Math.round(im.naturalHeight*k));
  c.getContext('2d').drawImage(im,0,0,c.width,c.height);return{src:c.toDataURL('image/png'),w:c.width,h:c.height}}catch(e){return null}}
const lbName=D=>{const d=new Date(D.now*1000),p=n=>String(n).padStart(2,'0');return`Lagebild_${d.getFullYear()}-${p(d.getMonth()+1)}-${p(d.getDate())}_${p(d.getHours())}${p(d.getMinutes())}_${(D.i.message||'').replace(/[^\p{L}\p{N}]+/gu,'_').replace(/^_+|_+$/g,'').slice(0,40)||'Einsatz'}.pdf`};
const lbPub=i=>i.public&&i.public_token?location.origin+location.pathname.replace(/[^/]*$/,'')+'public.html?k='+i.public_token:'';
/* ---------- PDF ---------- */
// A4 hoch, Helvetica (Zeichen ausserhalb von Windows-1252 werden zu «?»), Tabellen mit AutoTable, Fusszeile mit Stand und Seitenzahl
async function lbPdf(D,o){await lbLoad(LB_LIB.pdf);await lbLoad(LB_LIB.at);const anon=!!o.anon,N=lbNames(D,anon),i=D.i;
  const map=await lbMap(D,N,anon),leg=lbLegend(D);
  const doc=new window.jspdf.jsPDF({unit:'mm',format:'a4'}),M=14,W=210-2*M,PH=297,X=s=>String(s??'').replace(/[^\n\x20-\x7e\xa0-\xff–—‘’‚“”„•…€]/g,'?');
  let y=M,tw=W;
  if(o.logo){const h=Math.min(18,o.logo.h*45/o.logo.w),w=h*o.logo.w/o.logo.h;doc.addImage(o.logo.src,'PNG',210-M-w,M,w,h);tw=W-w-6}
  const brk=h=>{if(y+h>PH-M-6){doc.addPage();y=M;tw=W}};
  const txt=(s,size,style,col,lh,gap)=>{doc.setFont('helvetica',style);doc.setFontSize(size);doc.setTextColor(...col);for(const l of doc.splitTextToSize(X(s),tw)){brk(lh);doc.text(l,M,y+lh*.75);y+=lh}y+=gap};
  const head=s=>{y+=3;brk(16);txt(s,12.5,'bold',[31,78,121],6,0);doc.setDrawColor(31,78,121);doc.setLineWidth(.3);doc.line(M,y,M+W,y);y+=3};
  const table=(hd,rows,ws,kv)=>{doc.autoTable({startY:y,margin:{left:M,right:M,top:M,bottom:M+6},theme:'grid',head:hd?[hd.map(X)]:undefined,body:rows.map(r=>r.map(X)),
    styles:{font:'helvetica',fontSize:8.5,cellPadding:1.3,lineColor:[191,191,191],lineWidth:.2,textColor:[0,0,0],overflow:'linebreak',valign:'top'},headStyles:{fillColor:[217,226,243],textColor:[0,0,0],fontStyle:'bold'},
    columnStyles:kv?{0:{cellWidth:W*.3,fontStyle:'bold',fillColor:[242,242,242]}}:Object.fromEntries(ws.map((w,n)=>[n,{cellWidth:W*w}]))});y=doc.lastAutoTable.finalY+3;tw=W};
  txt(T('Lagebild'),20,'bold',[31,78,121],8.5,1);txt(`${D.kind.name}: ${i.message||''}`,11,'normal',[89,89,89],5,2);y=Math.max(y,o.logo?M+20:y);tw=W;
  // Kopf
  const fz=1+(D.fa&&D.fa.pct?Math.max(-90,+D.fa.pct):0)/100,cz=(lat,lon)=>`LV95 ${fmtC(lat,lon,'lv95')} · WGS84 ${fmtC(lat,lon,'wgs84')} (${fmtC(lat,lon,'wgs84dms')})`;
  const kv=[[T('Einsatz'),`${i.message||''} (#${i.id})`],[T('Einsatztyp'),D.kind.name],[T('Alarm'),lbDt(i.alarm_at)],[T('Stand des Lagebilds'),`${lbDt(D.now)} (${T(`${lbDur(D.now-i.alarm_at)} nach Alarm`)})`]];
  if(D.org&&D.org.name)kv.push([T('Organisation'),D.org.name]);if(!anon&&D.by)kv.push([T('Erstellt von'),D.by]);
  D.pls.forEach(p=>kv.push([p.res?T(`PLS «${N.res(p.res)}»`):T('PLS des Einsatzes'),`${cz(p.lat,p.lon)}\n${T(`Zuletzt gesehen ${lbDt(p.at)}`)}`]));
  if(!D.pls.length)kv.push([T('PLS'),T('Nicht gesetzt')]);
  kv.push([T('Fliessgeschwindigkeit'),i.flow_ms?fmtSpd(i.flow_ms)+(fz!==1?T(` (Zuschlag ${Math.round((fz-1)*100)} % auf die Driftdistanz)`):''):T('Nicht gesetzt')]);
  if(i.flow_ms)D.pls.filter(p=>!p.res||!p.res.rescued_at).forEach(p=>kv.push([D.pls.length<2?T('Driftdistanz'):p.res?T(`Driftdistanz «${N.res(p.res)}»`):T('Driftdistanz PLS des Einsatzes'),T(`${lbKm(Math.max(0,i.flow_ms*fz*(D.now-p.at)))} in ${lbDur(D.now-p.at)} seit dem PLS`)]));
  const pub=lbPub(i);if(pub)kv.push([T('Live-Ansicht'),pub+'\n'+(i.public_anon?T('Öffentliche Ansicht, aktuell statt fester Stand, anonym'):T('Öffentliche Ansicht, aktuell statt fester Stand'))]);
  table(null,kv.map(r=>[r[0],r[1]]),null,true);
  // Karte und Legende
  if(map){head(T('Karte'));const h=W*LB_H/LB_W;brk(h+12);doc.addImage(map.src,'JPEG',M,y,W,h);doc.setDrawColor(150,150,150);doc.setLineWidth(.2);doc.rect(M,y,W,h);y+=h+1.5;
    txt([D.view?T('Ausschnitt: Ansicht der Karte beim Erstellen'):T('Ausschnitt: ganzes Einsatzgebiet'),map.base?T(`Grundkarte ${map.label}`):T('Skizze ohne Grundkarte (Kacheln nicht verfügbar)'),T('Norden oben')].join(' · '),8,'italic',[90,90,90],3.8,1.5);
    if(leg){const lh=W*leg.h/leg.w;brk(lh+2);doc.addImage(leg.src,'PNG',M,y,W,lh);y+=lh+2}}
  // Suchgebiet
  if(D.area&&D.A.info&&D.A.info.length){head(T('Suchgebiet'));D.A.info.forEach(l=>txt(N.txt(T(l)),9.5,'normal',[0,0,0],4.4,1))}
  // Rettlinge
  if(D.res.length){const RS={miss:'Vermisst',loc:'Standort bekannt',ok:'Gerettet'},st=r=>r.rescued_at?'ok':r.lat!=null?'loc':'miss';head(T(`Rettlinge (${D.res.length})`));
    table([T('Rettling'),T('Status'),T('Standort / Zeit'),T('PLS')],D.res.map(r=>[N.res(r)+(!anon&&r.descr?'\n'+r.descr:''),T(RS[st(r)])+(r.rescued_at?' '+lbTm(r.rescued_at):''),r.lat!=null?`${fmtC(r.lat,r.lon,'lv95')}\n${fmtC(r.lat,r.lon,'wgs84')}${r.loc_at?'\n'+lbTm(r.loc_at):''}`:'–',r.pls_lat!=null?T(`Eigener PLS, ${lbDt(r.pls_at)}`):i.lat!=null?T('PLS des Einsatzes'):T('Kein PLS')]),[.32,.18,.28,.22])}
  // Kräfte je Spezialrolle
  const L=[...D.ppl,...D.ext];head(D.ext.length?T(`Einsatzkräfte (${L.length}, davon ${D.ext.length} extern)`):T(`Einsatzkräfte (${L.length})`));
  if(L.length){const G=[...D.R.map(r=>({n:r.name,l:L.filter(p=>p.role_id==r.id)})),{n:T('Ohne Spezialrolle'),l:L.filter(p=>!D.R.some(r=>r.id==p.role_id))}].filter(x=>x.l.length);
    table(anon?[T('Spezialrolle'),T('Anzahl')]:[T('Spezialrolle'),T('Anzahl'),T('Namen')],G.map(x=>{const ex=x.l.filter(p=>p.ext).length,a=x.l.length+(ex?' '+T(`(${ex} extern)`):'');return anon?[x.n,a]:[x.n,a,x.l.map(p=>p.name+(p.ext?' ('+T('extern')+')':'')).join(', ')]}),anon?[.6,.4]:[.25,.15,.6])}
  else txt(T('Noch niemand im Einsatz.'),9.5,'normal',[0,0,0],4.4,1);
  // Aufträge (Einsatzplan)
  const pd=D.plan&&D.plan.doc||{};if(pd.goal||(pd.tasks||[]).length){head(T('Aufträge'));if(pd.goal)txt(N.txt(pd.goal),9.5,'normal',[0,0,0],4.4,1.5);
    if((pd.tasks||[]).length)table([T('Wer'),T('Auftrag')],pd.tasks.map(t=>[N.txt(t.who),N.txt(t.task)]),[.3,.7])}
  // Markierungen, Bereiche, Linien
  if(D.pois.length){const K={point:'Markierung',area:'Bereich',line:'Linie'};head(T(`Markierungen, Bereiche und Linien (${D.pois.length})`));
    table([T('Bezeichnung'),T('Art'),T('Lage')],D.pois.slice(0,40).map(p=>{const q=lbPts(p.pts),m=q.reduce((a,b)=>[a[0]+b[0]/q.length,a[1]+b[1]/q.length],[0,0]);return[N.txt(p.name),T(K[p.kind]||p.kind)+(p.sym_name?' · '+T(p.sym_name):''),q.length?`${p.kind==='point'?'':T('Mitte')+' '}${fmtC(m[0],m[1],'lv95')}`:'–']}),[.45,.25,.3])}
  // Log: die letzten 20, älteste zuerst
  if(D.log&&D.log.length){const l=D.log.slice(0,20).reverse();head(T(`Einsatzlog (letzte ${l.length} Einträge)`));table([T('Zeit'),T('Person'),T('Eintrag')],l.map(x=>[lbTm(x.ts),N.logNm(x),N.txt(T(x.text))]),[.1,.25,.65])}
  // Fotos (Issue #305): ausgewählte Fotos, je mit Zeit, Person (nicht anonym), Standort, Blickrichtung und Bemerkung
  if(o.photos&&o.photos.length){head(T(`Fotos (${o.photos.length})`));o.photos.forEach(f=>{const p=f.p,r=Math.min(W/p.w,120/p.h),w=p.w*r,h=p.h*r;brk(h+12);doc.addImage(f.src,'JPEG',M+(W-w)/2,y,w,h);y+=h+1.5;
    txt([lbTm(p.at),anon?'':p.name||'',p.lat!=null?fmtC(p.lat,p.lon,'lv95'):T('ohne Standort'),p.dir!=null?T('Blickrichtung')+' '+phDirTxt(p.dir):''].filter(Boolean).join(' · ')+(p.note?'\n'+N.txt(p.note):''),8.5,'normal',[60,60,60],4,3)})}
  y+=3;txt(T(`Fester Stand vom ${lbDt(D.now)}, erstellt mit Swiftwater Rescue.`)+(anon?' '+T('Namen anonymisiert.'):''),8,'italic',[110,110,110],3.8,0);
  const n=doc.getNumberOfPages(),ft=X(T(`Lagebild ${i.message||''} · Stand ${lbDt(D.now)}`));
  for(let k=1;k<=n;k++){doc.setPage(k);doc.setFont('helvetica','normal');doc.setFontSize(8);doc.setTextColor(127,127,127);doc.text(X(`${ft} · ${T(`Seite ${k} von ${n}`)}`),105,PH-8,{align:'center'})}
  return doc.output('blob')}
/* ---------- Einsatz-App (index.html): Karte im Register «Leitung» (can_manage, Funktion sitrep) ---------- */
// Wahl «anonym» und «nur aktuelle Ansicht» gelten bis zum Neuladen (das Menü wird bei jedem Polling neu gezeichnet)
let lbAnonOn=false,lbViewOn=false,lbBusy=false,lbPhOn=false;
function lbCard(){return mcard('Lagebild (PDF)',`<div class="mut">Fester Stand für die Übergabe an Polizei, Feuerwehr oder Einsatzzentrale: Karte mit Legende, PLS in LV95 und WGS84, Fliessgeschwindigkeit und Driftdistanz, Rettlinge, Einsatzkräfte je Spezialrolle, Aufträge und die letzten 20 Log-Einträge.</div>
  <label class="row" style="align-items:center"><input type="checkbox" id="lbAnon" style="flex:0 0 auto" ${lbAnonOn?'checked':''}> <span>Namen anonym (nur Spezialrolle bzw. Einrückoption)</span></label>
  <label class="row" style="align-items:center"><input type="checkbox" id="lbView" style="flex:0 0 auto" ${lbViewOn?'checked':''}> <span>Karte: nur die aktuelle Ansicht (sonst das ganze Einsatzgebiet)</span></label>
  ${typeof phList==='function'&&phList().length?`<label class="row" style="align-items:center"><input type="checkbox" id="lbPh" style="flex:0 0 auto" ${lbPhOn?'checked':''}> <span>Fotos anhängen (Auswahl beim Erstellen)</span></label>`:''}
  <div class="mbtns"><button id="bLb" ${lbBusy?'disabled':''}>${lbBusy?'Wird erstellt …':'Lagebild (PDF)'}</button></div>${feat('pub')?'<div class="mut">Live statt fester Stand: Link der öffentlichen Ansicht (eigene Karte im Register). Ist sie eingeschaltet, steht der Link auch im PDF.</div>':''}`)}
function lbBind(){const a=$('#lbAnon'),v=$('#lbView'),b=$('#bLb'),ph=$('#lbPh');if(ph)ph.onchange=()=>{lbPhOn=ph.checked;ph.blur()};if(a)a.onchange=()=>{lbAnonOn=a.checked;a.blur()};if(v)v.onchange=()=>{lbViewOn=v.checked;v.blur()};if(b)b.onclick=lbGo}
async function lbGo(){if(lbBusy||!st||!st.incident)return;let ph=[];
  if(lbPhOn&&typeof phList==='function'&&phList().length){const sel=await phPick(phList(),'','Fotos für das Lagebild','Übernehmen');if(!sel)return;ph=sel} // Fotos (Issue #305)
  lbBusy=true;draw();
  try{const b=lbViewOn&&map?map.getBounds():null,cg=window.ccAreaGeo||{};
    const A={polys:areaShape?areaShape.polys:[],circles:areaShape?areaShape.circles:[],lines:areaShape?cg.lines||[]:[],info:areaLines||[]};
    const D=lbData(st,roles,modes,A,MAP_PROVIDERS[baseKey],b&&[[b.getSouth(),b.getWest()],[b.getNorth(),b.getEast()]],[...nets.values()].flatMap(n=>n.ways||[]).map(w=>w.geometry),me.name,DEMO?null:me.org_info);
    const photos=[];for(const p of ph)photos.push({p,src:await phDataUrl(await phBlob(p.id,0))});
    await lbMake(D,{anon:lbAnonOn,photos})}catch(e){fail(e)}finally{lbBusy=false;draw()}}
// Erstellen, speichern (bzw. in der App teilen) und im Einsatzlog festhalten
async function lbMake(D,o){const logo=await lbLogo(D.org),blob=await lbPdf(D,{...o,logo}),name=lbName(D);saveBlob(blob,name);
  api('incident/sitrep',{anon:o.anon?1:0}).catch(()=>{});toast(name+(NATIVE||window.flutter_inappwebview?' erstellt.':' heruntergeladen.'),'ok')}
