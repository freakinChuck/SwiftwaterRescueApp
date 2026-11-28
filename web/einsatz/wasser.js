// Einsatz-App: Wasserzeit (Issue #241). Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Wasserzeit (Issue #241): Überwachung der Zeit im Wasser, ähnlich der Atemschutzüberwachung ---------- */
// st.wtime (Server wtState): run = laufende Wasserzeiten aller Personen, sum/n = beendete je Person, Temperatur des Einsatzes, Richtwerte lim je Kälteschutz.
// Start/Stopp im Menü (Karte «Wasserzeit»), die Einsatzleitung auch für andere (Fenster «Einsatzkräfte», Personeninfo); automatisch über wd in sendPos.
// Warnungen kommen als alerts aus incident/state (notify, entdoppelt über den Schlüssel w:<id>:<Stufe>), Push sendet der Server. Zeiten laufen sekundengenau (wtTick).
let wtSkew=0,wtPsOpen=false; // Serverzeit minus Gerätezeit; Liste «Kälteschutz der Einsatzkräfte» offen
const wtOn=()=>!!(st&&st.incident&&feat('wtime')&&st.wtime);
const wtNow=()=>Date.now()/1000+wtSkew;
const wtOf=uid=>wtOn()?(st.wtime.run||[]).find(r=>r.user_id==uid)||null:null;
const wtSt=r=>{const p=(wtNow()-r.start_at)/Math.max(1,r.lim_s)*100;return p>=100?2:p>=st.wtime.warn?1:0};
const wtClock=s=>{s=Math.max(0,Math.floor(s));const h=Math.floor(s/3600),m=Math.floor(s%3600/60),x=String(s%60).padStart(2,'0');return h?`${h}:${String(m).padStart(2,'0')}:${x}`:`${m}:${x}`};
const wtTxt=r=>`${wtClock(wtNow()-r.start_at)} / ${Math.round(r.lim_s/60)} min`;
function wtChip(r){return `<span class="wtc s${wtSt(r)}" data-wt="${r.id}" title="Im Wasser seit ${fmtT(r.start_at)}, Richtwert ${Math.round(r.lim_s/60)} min (${esc(r.suit_name)})">🌊 <span data-wtt>${wtTxt(r)}</span></span>`}
// Zeile bei der Person (Fenster «Einsatzkräfte», Personeninfo) und Knopf der Einsatzleitung
function wtLine(p){if(!wtOn()||p.ext||p.jk)return'';const r=wtOf(p.user_id),s=(st.wtime.sum||{})[p.user_id];
  return r?`<small>${wtChip(r)} <span class="mut">${esc(r.suit_name)}${r.auto?' · automatisch':''}</span></small>`:s?`<small class="mut">🌊 Wasserzeit bisher ${Math.round(s/60)} min</small>`:''}
function wtBtn(p){if(!wtOn()||p.ext||p.jk||!st.can_manage||p.user_id==me.id||p.left_at||p.mode==='declined')return'';
  return wtOf(p.user_id)?`<button data-wtx="${p.user_id}" title="Wasserzeit von ${esc(p.name)} beenden">An Land</button>`:`<button data-wts="${p.user_id}" title="Wasserzeit für ${esc(p.name)} starten">🌊 Ins Wasser</button>`}
// Chip unter dem Marker der Person (Minuten); Gruppe: die am längsten im Wasser
function wtMk(items){const rs=items.map(p=>!p.ext&&!p.jk&&wtOf(p.user_id)).filter(Boolean);if(!rs.length)return'';const r=rs.reduce((a,b)=>wtSt(b)>wtSt(a)||wtSt(b)===wtSt(a)&&b.start_at<a.start_at?b:a);
  return `<span class="wtm s${wtSt(r)}" data-wt="${r.id}" data-wtm>🌊${Math.floor((wtNow()-r.start_at)/60)}′${rs.length>1?' ('+rs.length+')':''}</span>`}
// Karte im Register «Einsatz»: Temperatur, Richtwerte, eigener Start/Stopp mit Kälteschutz, wer im Wasser ist; Einsatzleitung setzt die Temperatur
function wtCard(){if(!wtOn())return'';const W=st.wtime,m=st.me,joined=!!(m&&!m.left_at&&m.mode!=='declined');if(!joined&&!st.can_manage)return'';
  const mine=joined?wtOf(me.id):null,run=W.run||[],L=W.lim||{};
  const tt=W.temp!=null?`${W.temp.toLocaleString(LOC)} °C · ${W.temp_src==='manual'?'von Hand gesetzt':'BAFU '+esc(W.temp_txt)}`:'unbekannt, es gilt der Richtwert der kältesten Stufe';
  let h=mkv([['Wassertemperatur',tt],['Richtwerte',W.suits.map(x=>`${esc(x.name)} ${Math.round((L[x.k]||0)/60)} min`).join(' · ')]]);
  if(joined)h+=`<label class="mut">Mein Kälteschutz<select id="wtSu">${W.suits.map(x=>`<option value="${x.k}" ${x.k===(mine?mine.suit:W.suit)?'selected':''}>${esc(x.name)}</option>`).join('')}</select></label>`
    +(mine?`<div class="mrow">${wtChip(mine)} <span class="mut">seit ${fmtT(mine.start_at)}${mine.auto?' (automatisch erkannt)':''}</span></div><div class="mbtns"><button class="pri" id="wtStop">Zurück an Land</button></div>`:`<div class="mbtns"><button class="pri" id="wtGo">🌊 Ich gehe ins Wasser</button></div>`);
  if(run.length)h+=`<h5>Im Wasser (${run.length})</h5>`+run.map(r=>`<div class="mli"><span><b>${esc(r.name)}</b> ${wtChip(r)}<small class="mut"> · ${esc(r.suit_name)}</small></span>${st.can_manage&&r.user_id!=me.id?`<button data-wtx="${r.user_id}">An Land</button>`:''}</div>`).join('');
  const ps=W.ps||{},act=st.can_manage?(st.participants||[]).filter(p=>p.user_id>0&&p.user_id!=me.id&&!p.left_at&&p.mode!=='declined'&&ps[p.user_id]):[];
  if(act.length)h+=`<details class="wtps" ${wtPsOpen?'open':''}><summary>Kälteschutz der Einsatzkräfte (${act.length})</summary>${act.map(p=>`<label class="mli"><span>${esc(p.name)}</span><select data-wtsu="${p.user_id}" aria-label="Kälteschutz von ${esc(p.name)}">${W.suits.map(x=>`<option value="${x.k}" ${x.k===ps[p.user_id]?'selected':''}>${esc(x.name)}</option>`).join('')}</select></label>`).join('')}</details>`;
  if(W.can_temp)h+=`<div class="mrow"><label class="mut">Wassertemperatur von Hand (°C)<input id="wtT" type="number" step="0.1" min="-2" max="35" value="${W.temp_src==='manual'?W.temp:''}" placeholder="${W.temp_src==='bafu'?W.temp:''}"></label><button id="wtTs">Setzen</button>${W.temp_src==='manual'?'<button id="wtTx">BAFU verwenden</button>':''}</div>`;
  return mcard('Wasserzeit',h+`<div class="mut">${W.auto?'Die App erkennt den Aufenthalt im Wasser auch selbst (mit geladenem Gewässernetz, nicht in einem Fahrzeug). ':''}Warnung bei ${W.warn} % und beim Erreichen des Richtwerts an dich und die Einsatzleitung.</div>`)}
function wtBind(s){const go=(r,b)=>api(r,b).then(poll).catch(fail),su=$('#wtSu');
  if($('#wtGo'))$('#wtGo').onclick=()=>go('incident/wtime/start',{suit:su.value});
  if($('#wtStop'))$('#wtStop').onclick=()=>go('incident/wtime/stop',{});
  if(su)su.onchange=()=>{su.blur();go('incident/wtime/suit',{suit:su.value})}; // auch ausserhalb des Wassers (Feedback zu #241); läuft sie schon, gilt der neue Richtwert
  const pd=s.querySelector('details.wtps');if(pd)pd.ontoggle=()=>{wtPsOpen=pd.open};
  s.querySelectorAll('[data-wtsu]').forEach(x=>x.onchange=()=>{x.blur();go('incident/wtime/suit',{user_id:+x.dataset.wtsu,suit:x.value})}); // Einsatzleitung für andere
  if($('#wtTs'))$('#wtTs').onclick=()=>{const v=$('#wtT').value.trim();if(v==='')return toast('Temperatur eingeben (−2 bis 35 °C).','info');go('incident/wtime/temp',{temp:+v})};
  if($('#wtTx'))$('#wtTx').onclick=()=>go('incident/wtime/temp',{temp:null})}
// Einsatzleitung: für andere starten (mit Kälteschutz) bzw. beenden; Knöpfe im Fenster «Einsatzkräfte», in der Personeninfo und in der Menükarte
document.addEventListener('click',async e=>{const b=e.target.closest('[data-wts],[data-wtx]');if(!b||!wtOn())return;const u=+(b.dataset.wts||b.dataset.wtx),p=(st.participants||[]).find(x=>x.user_id===u),n=p?p.name:'';
  if(b.dataset.wtx){if(await ask(`Wasserzeit von ${n} beenden?`))api('incident/wtime/stop',{user_id:u}).then(poll).catch(fail);return}
  const W=st.wtime;dlg(`Wasserzeit für ${n}`,`<label class="mut">Kälteschutz<select id="wtS2">${W.suits.map(x=>`<option value="${x.k}" ${x.k===(W.ps||{})[u]?'selected':''}>${esc(x.name)} (${Math.round((W.lim[x.k]||0)/60)} min)</option>`).join('')}</select></label><div class="mut">Startet jetzt. Die Person und die Einsatzleitung erhalten die Warnungen.</div>`,d=>api('incident/wtime/start',{user_id:u,suit:$('#wtS2',d).value}).then(poll),'Starten')});
// eigene laufende Wasserzeit als Chip auf der Karte (mit «An Land»)
function wtSelfSync(){const c=$('#wtSelf');if(!c)return;const r=wtOn()&&st.me&&!st.me.left_at?wtOf(me.id):null;c.hidden=!r;const fc=$('#followChip');document.body.classList.toggle('fc',!!fc&&!fc.hidden);if(!r){c.dataset.id='';return}
  if(c.dataset.id!==String(r.id)){c.dataset.id=r.id;c.innerHTML=`${wtChip(r)}<button data-wtme aria-label="Zurück an Land">An Land</button>`;c.querySelector('[data-wtme]').onclick=()=>api('incident/wtime/stop',{}).then(poll).catch(fail)}}
function wtTick(){if(!wtOn())return;document.querySelectorAll('[data-wt]').forEach(el=>{const r=(st.wtime.run||[]).find(x=>x.id==el.dataset.wt);if(!r)return;const c='s'+wtSt(r);
  if(!el.classList.contains(c)){el.classList.remove('s0','s1','s2');el.classList.add(c)}if(el.hasAttribute('data-wtm'))return;const t=el.querySelector('[data-wtt]');if(t)t.textContent=wtTxt(r)})}
setInterval(wtTick,1000);
