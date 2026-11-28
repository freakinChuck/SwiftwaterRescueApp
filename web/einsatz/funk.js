// Einsatz-App: Funk & Konferenz (Issue #113). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Funk & Konferenz (Issue #113): Kartenknopf «Funk», Seitenfenster, Sprechtaste auf der Karte, Live-Konferenz ---------- */
// st.voice vom Server: ch (meine Kanäle mit speak), items (Durchsagen inkrementell nach upd, vs), conf (Konferenz verfügbar), conf_list (wer verbunden ist, muted), tr, max_s, listen, keep;
// Einsatzleitung zusätzlich all_ch, inc_ch, guests, guest_speak, guest_links. Aufnahme, Wiedergabe und Konferenz in voice.js (VX).
// Durchsagen und Konferenz getrennt: vxCh = Kanal der Durchsagen (Fenster und Sprechtaste der Karte, sw_vxspk), vxCc = Kanal der Konferenz (sw_vxcc). So kann man in der
// Konferenz «A» sein und Durchsagen in «B» senden. Register vxTab (null = Konferenz, sofern eingerichtet, sonst Durchsagen).
let vxTab=null,vxCh=null,vxCc=null,vxKey='';
const vxOn=()=>!!(st&&st.incident&&st.voice&&feat('voice')&&st.voice.ch.length&&(st.voice.ann!==0||st.voice.conf));
const vxAnn=()=>!!(st&&st.voice&&st.voice.ann!==0); // Durchsagen eingeschaltet (aus = nur Live-Konferenz)
const vxChs=()=>vxOn()?st.voice.ch:[];
const vxSpeakChs=()=>vxAnn()?vxChs().filter(c=>c.speak):[]; // Kanäle der Durchsage-Sprechtaste
const vxPttMap=()=>{const v=vxLs('sw_vxptt');return v===null?1:+v}; // Sprechtaste auf der Karte (pro Gerät)
const vxChName=id=>(vxChs().find(c=>c.id===id)||(st&&st.voice&&st.voice.all_ch||[]).find(c=>c.id===id)||{name:'Kanal'}).name;
function vxFix(){const h=vxChs(),s=vxSpeakChs();if(!h.some(c=>c.id===vxCh)){const l=+vxLs('sw_vxspk');vxCh=(h.find(c=>c.id===l)||s[0]||h[0]||{}).id??null}
  if(!h.some(c=>c.id===vxCc)){const l=+vxLs('sw_vxcc');vxCc=VX.conf?VX.conf.ch:(h.find(c=>c.id===l)||h[0]||{}).id??null}}
const vxSpk=()=>{const s=vxSpeakChs();return(s.find(c=>c.id===vxCh)||s[0]||{}).id??null}; // Kanal der Sprechtaste (Durchsage)
const vxConfName=i=>((st&&st.voice&&st.voice.conf_list||[]).find(x=>x.ident===i)||{}).name||'Jemand';
function vxIo(){return{me:me.id,upload:b=>api('incident/voice',{...b,inc:st.incident.id}),audio:id=>voiceBlob(id),join:ch=>ch==='j'?api('incident/voice/jjoin',{}):api('incident/voice/join',{ch}),
  conf:ch=>ch==='j'?Promise.resolve():api('incident/voice/conf',{ch}).catch(()=>{}),change:()=>{renderVx();vxFab()},poll:()=>poll()}}
// nach jedem Abruf: neue Durchsagen übernehmen, nachsenden, Hinweis ohne Mithören; Konferenz verlassen, wenn sie nicht mehr erlaubt ist; Stummschaltung übernehmen
function vxPoll(nx){if(!nx.incident||!nx.voice){if(VX.conf)vxConfLeave();if(VX.rec)vxRecStop(true);return}
  vxInit(vxIo(),nx.incident.id,nx.voice.listen);VX.io=vxIo();VX.ann=nx.voice.ann!==0;VX.max=nx.voice.max_s||60;
  const fresh=vxMerge(nx.voice.items,nx.now),lv=nx.msg_level||'normal';
  if(!VX.listen||document.hidden)fresh.slice(-3).forEach(it=>notify('Durchsage «'+vxChName(it.ch)+'»',it.name+' ('+vxDur(it.dur)+')','v:'+it.id,lv==='none'?'low':lv));
  if(VX.conf&&(VX.conf.ch==='j'?!(nx.joint&&nx.joint.conf&&!nx.joint.ended):!nx.voice.conf||!nx.voice.ch.some(c=>c.id===VX.conf.ch)))vxConfLeave(); // gemeinsame Konferenz (Issue #60): Kanal 'j'
  vxConfSync(nx.voice.conf_list);if(vxQueued())vxFlush();vxFix()}
const vxQ=()=>VX.conf&&VX.conf.ch!=='j'?'&vc='+VX.conf.ch:VX.conf?'&vc=0':(VX.wasConf?'&vc=0':''); // Anwesenheit in der Konferenz bei jedem Abruf melden
const vxFast=()=>vxOn()&&(panel==='vx'||VX.listen||!!VX.conf); // schneller abfragen, solange man zuhört
// Sprechtaste links unten über dem Hinweis zum Suchgebiet (der Hinweis bleibt, wo er ist; die Taste rückt über ihn)
function vxFabPos(){const f=$('#vxFab'),an=$('#areaNote');if(!f||f.hidden)return;const r=an&&!an.hidden?an.getBoundingClientRect():null;
  f.style.bottom=r&&r.height?Math.min(innerHeight-r.top+8,innerHeight*.55)+'px':''}
// Wiedergabe-, Aufnahme- bzw. Sprecherleiste oben und die Sprechtasten auf der Karte (Durchsage; in der Konferenz zusätzlich «Live»)
function vxFab(){const f=$('#vxFab'),bar=$('#vxBar');if(!f)return;vxFix();const sp=vxSpeakChs(),cf=VX.conf,live=!!(cf&&cf.state==='on'&&cf.speak);
  const conf=vxOn()&&!!st.voice.conf&&vxCc!=null; // Konferenz eingerichtet: Knopf zum Beitreten bzw. Verlassen
  const show=vxOn()&&(sp.length||live||conf||cf)&&vxPttMap()&&panel!=='vx'&&!($('#sheetWrap').classList.contains('open')&&narrow());
  f.hidden=!show;vxRecUi();
  if(show){const r=VX.rec,k=vxSpk(),cs=$('#vxChS');$('#vxPttB').hidden=cs.hidden=!sp.length;
    if(cs.dataset.k!==sp.map(c=>c.id).join()){cs.dataset.k=sp.map(c=>c.id).join();cs.innerHTML=sp.map(c=>`<option value="${c.id}">${esc(c.name)}</option>`).join('')}cs.value=k;cs.disabled=!!r;
    $('#vxPttB').title=`Durchsage «${vxChName(k)}»: ${vxTap()?'antippen zum Starten und Stoppen':'gedrückt halten zum Sprechen'}`;
    const cb=$('#vxCfB'),cch=cf?cf.ch:vxCc;cb.hidden=!(conf||cf);cb.classList.toggle('out',!!cf);cb.disabled=!!(cf&&cf.state==='connecting');
    cb.innerHTML=cf?(cf.state==='connecting'?'⏳ Verbinde …':'✕ Verlassen')+(cf.speak?'':`<small>${esc(vxChName(cch))}</small>`):`🎧 Beitreten<small>${esc(vxChName(cch))}</small>`;
    cb.title=cf?`Konferenz «${vxChName(cch)}» verlassen`:`Der Konferenz «${vxChName(cch)}» beitreten`;cb.setAttribute('aria-label',cb.title);
    $('#vxFc').hidden=!live;if(live){$('#vxFcL').textContent=vxChName(cf.ch);$('#vxFcB').title=`Live in der Konferenz «${vxChName(cf.ch)}» sprechen`;$('#vxFcB').classList.toggle('open',!!cf.mic&&!r);const mb=$('#vxMicB');mb.classList.toggle('on',!!cf.open);mb.setAttribute('aria-pressed',cf.open?'true':'false');mb.disabled=!!r;
      mb.textContent=cf.open?'🎙 Mikro offen':'🔇 Mikro zu';mb.title=cf.open?'Mikrofon ist offen: antippen zum Stummschalten':'Mikrofon öffnen, ohne die Taste zu halten (bis du es wieder schliesst)'}
    vxFabPos()}
  const it=VX.playing&&VX.items.get(VX.playing),r=VX.rec,tk=cf&&!r&&!it?vxTalkers():[];
  bar.hidden=!(it||r||tk.length)||!vxOn()||panel==='vx'&&(narrow()||!r&&!it);bar.classList.toggle('rec',!!r);
  if(r)bar.innerHTML=`<span style="font-size:1.3rem;color:var(--alarm)">●</span><div class="who"><b>${r.drop?'Aufnahme wird verworfen':'Du sprichst'} · ${cf&&cf.ch===r.ch?'live in der Konferenz':'Durchsage'} «${esc(vxChName(r.ch))}»</b><span>${vxRecS()} s · Loslassen = senden, zur Seite wischen = verwerfen</span></div>`;
  else if(it)bar.innerHTML=`<span style="font-size:1.3rem">🔊</span><div class="who"><b><span class="vxdot" style="background:${esc(it.color||'#4b6f80')}"></span>${esc(it.name)}</b><span>Durchsage «${esc(vxChName(it.ch))}» · ${vxDur(it.dur)}${VX.queue.length?' · noch '+VX.queue.length:''}</span></div>${vxWave(it,12)}<button data-vxs aria-label="Wiedergabe beenden">⏹</button>`;
  else if(tk.length)bar.innerHTML=`<span class="vxlive">LIVE</span><div class="who"><b>🔊 ${esc(tk.map(vxConfName).join(', '))}</b><span>${tk.length>1?'sprechen':'spricht'} · Konferenz «${esc(vxChName(cf.ch))}»</span></div>`;
  const s=$('[data-vxs]',bar);if(s)s.onclick=vxStop}
// Aufnahmezustand an den bestehenden Sprechtasten nachführen, ohne sie neu aufzubauen (nur die gedrückte Taste leuchtet)
function vxRecUi(){const r=VX.rec,t=r&&VX.recBtn!=='vxPttC'&&VX.recBtn!=='vxFcB'?(r.drop?'Loslassen = verwerfen':`Aufnahme ${vxRecS()} s / ${VX.max} s`):(vxTap()?'Antippen zum Sprechen':'Gedrückt halten zum Sprechen');
  ['vxPttP','vxPttB','vxPttC','vxFcB'].forEach(q=>{const b=$('#'+q);if(b){const on=!!r&&VX.recBtn===q;b.classList.toggle('rec',on);b.classList.toggle('drop',!!(on&&r.drop))}});
  if($('#vxPttT'))$('#vxPttT').textContent=t;if($('#vxPend'))$('#vxPend').textContent=VX.pend?' · wird gesendet …':'';
  if($('#vxPttCT'))$('#vxPttCT').textContent=r&&VX.recBtn==='vxPttC'?(r.drop?'Loslassen = verwerfen':`Du sprichst live · ${vxRecS()} s`):(vxTap()?'Antippen = live sprechen':'Gedrückt halten = live sprechen')}
function vxItem(it){const mine=it.uid===me.id,nw=!VX.heard.has(it.id)&&!mine,late=it.rec_at<it.at-30;
  return`<div class="vxit${nw?' new':''}"><div class="h"><span class="vxdot" style="background:${esc(it.color||(it.guest?'#9b8cff':'#4b6f80'))}"></span><b>${mine?'Du':esc(it.name)}</b><span class="mut">${fmtT(it.at)}</span></div>
    <div class="p">${it.audio?`<button data-vxp="${it.id}" class="${nw?'pri':''}" aria-label="${VX.playing===it.id?'Anhalten':'Abspielen'}">${VX.playing===it.id?'❚❚':'▶'}</button>`:'<button disabled title="Aufnahme gelöscht">–</button>'}${vxWave(it)}<span class="mut">${vxDur(it.dur)}</span></div>
    ${it.tr?`<div class="tr">«${esc(it.tr)}» <small>✨ Transkript</small></div>`:it.trs===1?'<div class="tr mut">Transkript folgt …</div>':''}${late?`<div><small>Aufgenommen ${fmtT(it.rec_at)} ohne Verbindung, gesendet ${fmtT(it.at)}</small></div>`:''}</div>`}
function renderVx(){const o=$('#vx');if(!o)return;const on=panel==='vx'&&vxOn();o.hidden=!on;$('#bVx').setAttribute('aria-expanded',on);
  const n=vxOn()?vxUnheard(null):0,c=$('#vxCnt');c.hidden=!n;c.textContent=n;updFold();vxFab();if(!on)return;
  const body=$('#vxBody'),ae=document.activeElement;if(ae&&ae.tagName==='SELECT'&&body.contains(ae))return vxRecUi(); // Auswahl offen: nicht neu aufbauen
  vxFix();const v=st.voice,cs=vxChs(),cf=VX.conf,tab=v.conf?(vxAnn()?vxTab||'conf':'conf'):'ann',L=$('#vxList'),atEnd=!L||L.scrollHeight-L.scrollTop-L.clientHeight<30;
  const seg=v.conf&&vxAnn()?`<div class="vxseg" role="tablist"><button role="tab" data-vxt="conf" aria-selected="${tab==='conf'}">${cf&&cf.state==='on'?'<span class="vxlive">LIVE</span>':''}Live-Konferenz</button><button role="tab" data-vxt="ann" aria-selected="${tab==='ann'}">Durchsagen${n?`<span class="n">${n}</span>`:''}</button></div>`:'';
  let sub,mid,foot='';
  if(tab==='ann'){const ch=cs.find(x=>x.id===vxCh),its=vxList(vxCh),q=vxQueued();
    sub=`<div class="vxsub"><label>Kanal der Durchsagen<select id="vxChP">${cs.map(x=>{const u=vxUnheard(x.id);return`<option value="${x.id}" ${x.id===vxCh?'selected':''}>${esc(x.name)}${u?` (${u} neu)`:''}${x.speak?'':' – nur hören'}</option>`}).join('')}</select></label><label class="vxsw" title="Neue Durchsagen sofort abspielen, solange die App offen ist"><input type="checkbox" id="vxLis" ${VX.listen?'checked':''}> Mithören</label></div>`;
    mid=`<div id="vxList" style="overflow:auto;padding:.1rem .7rem .4rem;flex:1;min-height:0">${its.map(vxItem).join('')||'<div class="mut" style="padding:.6rem 0">Noch keine Durchsagen in diesem Kanal.</div>'}${q?`<div class="mut" style="padding:.4rem 0">⏳ ${q===1?'Eine Durchsage wartet':q+' Durchsagen warten'} auf die Verbindung.</div>`:''}</div>`;
    foot=`<div class="vxfoot">${ch&&ch.speak?`<button class="vxptt" id="vxPttP" aria-label="Sprechtaste Durchsage">🎙</button><div><b id="vxPttT"></b><div class="mut">Durchsage «${esc(ch.name)}» · höchstens ${VX.max} s<span id="vxPend"></span>${cf&&cf.ch===vxCh?' · geht auch live in die Konferenz':''}</div></div>`
      :`<div class="mut">${ch?'In diesem Kanal darfst du nur zuhören.':'Kein Kanal.'}</div>`}</div>`}
  else{const cc=cs.find(x=>x.id===vxCc),inC=!!(cf&&cf.ch===vxCc),list=(v.conf_list||[]).filter(x=>x.ch===vxCc),ids=new Set(list.map(x=>x.ident)),lead=!!v.all_ch,tk=list.filter(x=>vxSpeaking(x.ident));
    sub=`<div class="vxsub"><label>Kanal der Konferenz<select id="vxCcS">${cs.map(x=>{const k=(v.conf_list||[]).filter(y=>y.ch===x.id).length;return`<option value="${x.id}" ${x.id===vxCc?'selected':''}>${esc(x.name)}${cf&&cf.ch===x.id?' ● verbunden':k?` (${k})`:''}</option>`}).join('')}</select></label></div>`;
    const stt=inC?(cf.state==='connecting'?'Verbinde …':cf.state==='reconnecting'?'Verbindung unterbrochen, verbinde neu …':tk.length?`<b class="vxok">🔊 ${esc(tk.map(x=>x.ident===cf.me?'Du':x.name).join(', '))}</b> ${tk.length>1?'sprechen':'spricht'}`
        :cf.muted?'<b class="vxmu">🔇 Von der Einsatzleitung stumm geschaltet</b>':cf.speak?(cf.mic?'Dein Mikrofon ist offen':'Du hörst zu · zum Sprechen die Live-Taste halten oder das Mikrofon öffnen'):'Verbunden · in diesem Kanal nur zuhören')
      :`${list.length} verbunden${cf?` · du bist in «${esc(vxChName(cf.ch))}»`:''}`;
    const who=x=>{const p=x.user_id&&(st.participants||[]).find(q=>q.user_id===x.user_id),r=p&&roles.find(z=>z.id==p.role_id),me0=x.user_id===me.id,sk=vxSpeaking(x.ident);
      return`<div class="vxpp${sk?' spk':''}"><span class="av${sk?' sp':''}" style="border-color:${esc(r?r.color:(x.guest_id?'#9b8cff':'#4b6f80'))}">${esc(initials(x.name))}</span><div class="nm">${esc(x.name)}${me0?' (ich)':''}<small>${esc(r?r.name:(x.guest_id?'Extern':'Ohne Spezialrolle'))} · <span class="${sk?'vxok':x.muted?'vxmu':''}">${inC?vxConfState(x):x.muted?'stumm geschaltet':'verbunden'}</span></small></div>
        ${sk?'<span class="vxspk" title="spricht">🔊</span>':''}${lead&&!me0?`<button class="vxmb${x.muted?' on':''}" data-vxm="${esc(x.ident)}" data-on="${x.muted?0:1}" title="${x.muted?'Stummschaltung aufheben':'In der Konferenz stumm schalten (bis du es aufhebst)'}">${x.muted?'Aufheben':'🔇 Stumm'}</button>`:''}</div>`};
    mid=`<div class="vxst">${inC&&cf.state==='on'?'<span class="vxlive">LIVE</span>':''}<span>${stt}</span></div>
      <div id="vxList" style="overflow:auto;padding:0 .7rem;flex:1;min-height:0">${list.map(who).join('')||'<div class="mut" style="padding:.6rem 0">Noch niemand verbunden.</div>'}
      ${activePeople().filter(p=>!ids.has('u'+p.user_id)).map(p=>`<div class="vxpp" style="opacity:.55"><span class="av">${esc(initials(p.name))}</span><div class="nm">${esc(p.name)}<small>nicht in der Konferenz${vxAnn()?' · erhält Durchsagen':''}</small></div></div>`).join('')}</div>`;
    foot=`<div class="vxfoot" style="gap:.5rem;flex-wrap:wrap">${inC?`${cf.speak?`<button class="vxptt live" id="vxPttC" aria-label="Live sprechen" title="${vxAnn()?'Geht live in die Konferenz und als Durchsage an alle, die nicht verbunden sind':'Geht nur live in die Konferenz (Durchsagen sind ausgeschaltet)'}">🎙</button><div style="flex:1;min-width:0"><b id="vxPttCT"></b><label class="vxsw" style="display:flex;margin-top:.2rem"><input type="checkbox" id="vxOpen" ${cf.open?'checked':''}> Mikrofon offen</label></div>`:''}<button id="vxLeave" style="margin-left:auto">Verlassen</button>`
      :`<button class="pri" id="vxJoin" style="flex:1" ${cf&&cf.state==='connecting'?'disabled':''}>${cf&&cf.state==='connecting'?'Verbinde …':(cf?'Zu «':'«')+esc(cc?cc.name:'')+(cf?'» wechseln':'» beitreten')}</button>`}</div>`}
  const key=seg+sub+mid+foot;if(key===vxKey)return vxRecUi();vxKey=key;body.innerHTML=key;vxRecUi();
  const nl=$('#vxList');if(nl&&tab==='ann'&&atEnd)nl.scrollTop=nl.scrollHeight;
  body.querySelectorAll('[data-vxt]').forEach(b=>b.onclick=()=>{vxTab=b.dataset.vxt;vxKey='';renderVx()});
  if($('#vxChP'))$('#vxChP').onchange=e=>{e.target.blur();vxCh=+e.target.value;vxLs('sw_vxspk',vxCh);vxMarkHeard(vxCh);vxKey='';renderVx()};
  if($('#vxCcS'))$('#vxCcS').onchange=e=>{e.target.blur();vxCc=+e.target.value;vxLs('sw_vxcc',vxCc);vxKey='';renderVx()};
  if($('#vxLis'))$('#vxLis').onchange=e=>vxSetListen(e.target.checked);
  body.querySelectorAll('[data-vxp]').forEach(b=>b.onclick=()=>{const id=+b.dataset.vxp;if(VX.playing===id)vxStop();else vxPlay(id)});
  body.querySelectorAll('[data-vxm]').forEach(b=>b.onclick=()=>{b.disabled=true;api('incident/voice/mute',{ch:vxCc,ident:b.dataset.vxm,on:+b.dataset.on}).then(poll).catch(e=>{b.disabled=false;fail(e)})});
  vxPttBind($('#vxPttP'),()=>vxCh);vxPttBind($('#vxPttC'),()=>VX.conf&&VX.conf.speak?VX.conf.ch:null);
  if($('#vxJoin'))$('#vxJoin').onclick=()=>{VX.wasConf=true;vxLs('sw_vxcc',vxCc);vxConfJoin(vxCc)};if($('#vxLeave'))$('#vxLeave').onclick=()=>vxConfLeave();if($('#vxOpen'))$('#vxOpen').onchange=e=>vxConfOpen(e.target.checked);
  if(tab==='ann'&&vxCh!=null&&!document.hidden){const u=vxList(vxCh).filter(x=>!VX.heard.has(x.id)&&!x.audio);u.forEach(x=>VX.heard.add(x.id))}} // ohne Aufnahme (nur Transkript) gilt Ansehen als gehört
const initials=n=>String(n||'?').split(/\s+/).filter(Boolean).slice(0,2).map(w=>w[0]).join('').toUpperCase()||'?';
// Register «Leitung»: Kanäle des Einsatzes und Links für Externe (funk.html?k=)
const vxGuestUrl=t=>new URL('funk.html?k='+t,location.href).href;
function vxLeadCards(){const v=st.voice;if(!v||!v.all_ch)return'';const on=v.all_ch.filter(c=>c.on);
  return mcard('🎙 Funk &amp; Konferenz',mkv([['Kanäle',esc(on.map(c=>c.name).join(', ')||'–')+(v.inc_ch?' <span class="mut">(angepasst)</span>':'')],['Konferenz',v.conf?((v.conf_list||[]).length+' verbunden'):'nicht eingerichtet'],['Aufbewahrung',esc({both:'Aufnahme und Transkript',tr:'nur Transkript',audio:'nur Aufnahme',none:'nichts nach dem Einsatzende'}[v.keep]||v.keep)]])
    +`<div class="mbtns"><button id="bVxCh">Kanäle anpassen</button></div>`)
   +(v.guests?mcard('Funk für Externe (Link)',`<div class="mut">Externe ohne App (z. B. Polizei, Feuerwehr) hören über einen Link im Browser mit, ohne Anmeldung${v.guest_speak?' (wahlweise auch sprechen)':''}. Ein Link gilt für einen Kanal, bis zum Einsatzende oder bis du ihn entfernst. Keine Karte, keine Standorte.</div>
    ${(v.guest_links||[]).map(g=>`<div class="mrow" style="align-items:center;border-top:1px solid var(--line);padding-top:.35rem"><div style="flex:1;min-width:0"><b>${esc(g.label)}</b><div class="mut">Kanal «${esc(vxChName(g.ch))}» · ${g.speak?'hören und sprechen':'nur hören'} · ${g.opened_at?'geöffnet '+fmtT(g.opened_at):'noch nicht geöffnet'}</div></div><button data-vgl="${g.id}" title="Link kopieren oder teilen">Link</button><button data-vgx="${g.id}" aria-label="Link entfernen">✕</button></div>`).join('')}
    <div class="mbtns"><button class="pri" id="bVxG">+ Link für Externe</button></div>`):'')}
function vxLeadBind(){const v=st.voice;if(!v)return;
  if($('#bVxCh'))$('#bVxCh').onclick=()=>{const d=dlg('Funkkanäle dieses Einsatzes',`<div class="mut">Welche Kanäle es in diesem Einsatz gibt. Wer sie hört und darin spricht, legt die Verwaltung fest.</div>${v.all_ch.map(c=>`<label class="row" style="align-items:center;margin:.2rem 0"><input type="checkbox" value="${c.id}" ${c.on?'checked':''}> <span>${esc(c.name)}</span></label>`).join('')}
      ${v.inc_ch?'<div class="row"><button id="vcR">Auf die Vorgabe des Einsatztyps zurücksetzen</button></div>':''}`,
      async d=>{await api('incident/voice/channels',{ids:[...d.querySelectorAll('input:checked')].map(x=>+x.value)});poll()});
    if($('#vcR',d))$('#vcR',d).onclick=()=>api('incident/voice/channels',{ids:null}).then(()=>{d.remove();poll()}).catch(fail)};
  if($('#bVxG'))$('#bVxG').onclick=()=>dlg('Link für Externe',`<label class="mut">Bezeichnung (Organisation)<input id="vgL" maxlength="80" placeholder="z. B. Kapo Bern – Einsatzzentrale"></label>
      <label class="mut">Kanal<select id="vgC">${v.all_ch.filter(c=>c.on).map(c=>`<option value="${c.id}">${esc(c.name)}</option>`).join('')}</select></label>
      ${v.guest_speak?'<label class="row" style="align-items:center"><input type="checkbox" id="vgS"> <span>darf auch sprechen</span></label>':'<div class="mut">Externe hören nur zu (Einstellung des Einsatztyps).</div>'}`,
    async d=>{const lb=$('#vgL',d).value,r=await api('incident/voice/guest/save',{label:lb,ch:+$('#vgC',d).value,speak:$('#vgS',d)&&$('#vgS',d).checked?1:0});vxShare(r.token,lb);poll()},'Erstellen');
  document.querySelectorAll('[data-vgl]').forEach(b=>b.onclick=()=>{const g=v.guest_links.find(x=>x.id==b.dataset.vgl);if(g)vxShare(g.token,g.label)});
  document.querySelectorAll('[data-vgx]').forEach(b=>b.onclick=async()=>{const g=v.guest_links.find(x=>x.id==b.dataset.vgx);if(g&&await ask(`Link für «${g.label}» entfernen? Er funktioniert danach nicht mehr.`))api('incident/voice/guest/remove',{id:g.id}).then(poll).catch(fail)})}
async function vxShare(t,label){const u=vxGuestUrl(t);if(navigator.share&&matchMedia('(pointer:coarse)').matches){try{await navigator.share({title:'Funk für Externe',text:'Funk «'+label+'»',url:u});return}catch(e){if(e&&e.name==='AbortError')return}}
  try{await navigator.clipboard.writeText(u);toast('Link kopiert: '+u,'ok')}catch(e){showCopy('Link für Externe',u)}}
