// Einsatz-App: Polling. Klassisches Skript, eingebunden in der Reihenfolge von index.html (gemeinsame globale Namen).
/* ---------- Polling ---------- */
// Alarmstufe kommt vom Server (level, je Person: Einsatztyp, Übungsmodus); Nachrichten und Einsatzende auch bei «Keine» als stiller Hinweis
let timer;async function poll(){try{const nx=await api(`incident/state&since=${lastMsg}&vs=${VX.vs}${vxQ()}${jmQ()}&oth=1`);jointMerge(nx);
    if(nx.test_alarm){const t=nx.test_alarm;if(TA&&TA.id===t.id){TA=null;taUi()}notify(t.t,t.b,t.tag,t.lvl)} // Testalarm (Issue #218)
    if(nx.now)wtSkew=nx.now-Date.now()/1000;(nx.alerts||[]).filter(a=>!/^d:\d+$/.test(a.tag)).forEach(a=>notify(a.t,a.b,a.tag,a.lvl)); // Warnungen der Wasserzeit (Issue #241); eigene Totmann-Rückfrage d:<id> zeigt dmPaint (Issue #242)
    if(incWatch(nx))return poll(); // neu alarmiert zu einem anderen Einsatz ohne eigene Teilnahme: diesen anzeigen
    if(nx.incident){const i=nx.incident,lv=nx.level||'crit',cr=nx.msg_level||(lv==='none'?'low':lv),kr=cr==='none'?'low':cr;if(lastIncId!==i.id){lastIncId=i.id;lastMsg=0;msgInit=false;msgData=[];if(nx.alarm!==false&&notify(kindOf(i).name.toUpperCase(),i.message,'i:'+i.id,lv))toggleSheet(true)}
      // alle sehen alle Nachrichten, benachrichtigt werden nur die markierten Empfänger (bzw. alle bei «an alle»)
      (nx.messages||[]).forEach(m=>{lastMsg=Math.max(lastMsg,m.id);msgData.push(m);if(m.from_user!=me.id&&nx.me&&!nx.me.left_at&&nx.me.mode!=='declined'&&msgForMe(m))notify('Nachricht von '+m.from_name,m.text,'m:'+m.id,cr)});msgInit=true;
      if(st&&st.me&&!st.me.left_at&&st.me.mode!=='declined'&&nx.me&&nx.me.left_at&&!window.selfLeft&&notify('AUS EINSATZ ENTFERNT','Die Einsatzleitung hat dich aus dem Einsatz entfernt.','k:'+i.id+':'+nx.me.left_at,kr))toggleSheet(true);
      // Standort teilen nach der eigenen Teilnahme, auch wenn ein anderer Einsatz angezeigt wird (my_inc; ältere Server und Demo: nach me)
      const mi=nx.my_inc!==undefined?nx.my_inc:(nx.me&&!nx.me.left_at&&nx.me.mode!=='declined'?nx.me:null);
      st=nx;vxPoll(nx);sosPoll(nx);if(mi&&shares(mi.mode))track();else stop()}
    else{if(st&&st.incident){const k=kindOf(st.incident).name,lv=st.level||'crit';incNotesClose(st.incident.id);if((st.alarm!==false||st.me)&&notify(k.toUpperCase()+' BEENDET',k+' beendet.','e:'+st.incident.id,st.end_level||(lv==='none'?'low':lv)))toggleSheet(true)}st=nx;lastIncId=null;vxPoll(nx);sosPoll(nx);stop()}
    saveLast();setOffline(false);if(bootOff){bootOff=false;return render()} // offline gestartet: jetzt alles frisch laden
    paint()}catch(e){if(e instanceof TypeError)setOffline(true);console.error('Poll',e)}} // TypeError = keine Verbindung (fetch)
function paint(){if(st&&st.incident)creating=false;alJoinSync();flowNote();baseSync();updateChip();drawMap();airPoll();hyPoll();meteoPoll();swSync();phPaint();followNow();autoFit();updateFollowChip();wtSelfSync();renderPeople();renderMsgs();renderPois();renderRes();renderHyd();renderDocs();renderPhotos();renderVx();renderBigLog();sosPaint();dmPaint();ccPaint();if(!document.activeElement.matches('input,textarea,select'))draw()}
