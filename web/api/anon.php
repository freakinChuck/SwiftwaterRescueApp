<?php
// Anonymisierung in Stufen (Issue #54, #87)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in anonRoute() (vor dem switch aufgerufen).

// Stufen in dieser Reihenfolge: [Bezeichnung, Beschreibung, endgültig]. Einstellung anon_cfg je Stufe: on = angeboten (aus: weder von Hand noch automatisch),
// real/ex = automatisch so viele Tage nach dem Einsatzende (null = nie). Spalten: view_anon, rp_anon, log_anon, txt_anon, part_anon; «Aufzeichnung löschen» setzt recorded 0.
// Ohne gespeicherte Einstellung gelten die Fristen aus ANON_DEFAULT (Tage nach dem Einsatzende, [scharf, Übung]).
const ANON_STEPS = [
  'view' => ['Anzeige anonymisieren', 'Log, Replay und After Action Review zeigen für alle nur noch Bezeichnungen wie «Einsatzkraft 3», «Rettling 1» (in «Meine Einsätze» die Person selbst mit Namen). Die Daten bleiben unverändert, die Stufe lässt sich aufheben.', 0],
  'voice' => ['Sprachaufnahmen löschen', 'Die Aufnahmen der Durchsagen (Funk) werden gelöscht. Im Einsatzprotokoll bleiben Zeitpunkt, Kanal, Dauer und ein allfälliges Transkript (Transkripte behandeln die Stufen «Einsatzprotokoll pseudonymisieren» und «Personenangaben und Freitexte entfernen» wie Nachrichten).', 1],
  'replay' => ['Replay pseudonymisieren', 'Die Standortverläufe verlieren die Verbindung zu den Benutzerkonten, das Replay zeigt nur noch Bezeichnungen (mit Einrückoption und Spezialrolle). Nur bei aufgezeichneten Einsätzen.', 1],
  'log' => ['Einsatzprotokoll pseudonymisieren', 'Log-Einträge und Nachrichten verlieren die Verbindung zu den Benutzerkonten, Namen im Text werden ersetzt, Beschreibungen der Rettlinge entfallen. Vornamen allein oder Spitznamen erkennt die Ersetzung nicht.', 1],
  'texts' => ['Personenangaben und Freitexte entfernen', 'Namen und Beschreibungen von Rettlingen und externen Einsatzkräften werden auch in den Einsatzdaten ersetzt, Bezeichnungen von Markierungen und Bereichen anonymisiert und Nachrichtentexte gelöscht. Pseudonymisiert vorher das Einsatzprotokoll.', 1],
  'parts' => ['Teilnahmen vom Konto lösen', 'Die Teilnahmen verlieren die Verbindung zu den Benutzerkonten: Der Einsatz fehlt danach in der Statistik pro Person und in «Meine Einsätze» der Teilnehmenden, Log, Replay und After Action Review zeigen nur noch Bezeichnungen. Pseudonymisiert vorher Replay und Einsatzprotokoll. Der Inhalt des After Action Reviews bleibt unverändert.', 1],
  'photos' => ['Fotos löschen', 'Die Fotos aus dem Einsatz (Funktion «Fotos») werden mit Standort und Bemerkung gelöscht. Fotos können Personen zeigen, auch Rettlinge.', 1], // Issue #305
  'track' => ['Aufzeichnung löschen', 'Standortverläufe, aufgezeichnete Zeiträume und Helikopterspuren werden gelöscht, ein Replay gibt es danach nicht mehr.', 1],
];
const ANON_DEFAULT = ['view' => [90, 30], 'voice' => [90, 30], 'replay' => [180, 90], 'log' => [365, 180], 'texts' => [730, 365], 'parts' => [730, 365], 'photos' => [365, 180], 'track' => [365, 180]]; // steht vor den öffentlichen Routen (legal, Issue #102)
// Für Einsatzkräfte gibt es nur «anonymisiert»: Jede Stufe ausser track macht Log und Replay in «Meine Einsätze» anonym, auch bei my_runs full
function anonAny($i) { return $i['rp_anon'] !== null || (int)$i['log_anon'] || (int)$i['view_anon'] || (int)$i['txt_anon'] || (int)$i['part_anon']; }
// Bezeichnungen je Einsatz: Teilnehmende «Einsatzkraft N» (Reihenfolge der Teilnahme), übrige beteiligte Konten (Ersteller, Verwaltung) «Person N»,
// Rettlinge «Rettling N», externe Einsatzkräfte «Externe Einsatzkraft N» (je in der Reihenfolge der Erfassung, auch entfernte).
// Frühere Namen aus Umbenennungen im Log gelten mit. map: Text → Ersatz; ersetzt werden ganze Namen (nicht innerhalb von Wörtern), längste zuerst.
function anonCtx($id, $self = null) { global $db;
  $T = function ($t) use ($db, $id) { $s = $db->prepare("SELECT * FROM $t WHERE " . ($t === 'incidents' ? 'id' : 'incident_id') . "=? ORDER BY id"); $s->execute([(int)$id]); $r = $s->fetchAll(); $s->closeCursor(); return $r; };
  return anonCtxOf($T, $db->query("SELECT id,name FROM users")->fetchAll(PDO::FETCH_KEY_PAIR), $self); }
// T(Tabelle) = Zeilen des Einsatzes nach id, nm = Namen der Konten; auch für die Sicherung des Einsatzarchivs (Issue #250, archCtx)
function anonCtxOf($T, $nm, $self = null) {
  $col = fn($t, $k) => array_values(array_filter(array_column($T($t), $k), fn($x) => $x !== null));
  $u = []; $n = 0; $o = 0;
  foreach (array_column($T('participants'), 'user_id') as $x) $u[(int)$x] = 'Einsatzkraft ' . ++$n;
  foreach (array_merge($col('incidents', 'created_by'), $col('incident_log', 'user_id'), $col('messages', 'from_user')) as $x)
    if (!isset($u[(int)$x])) $u[(int)$x] = 'Person ' . ++$o;
  $map = [];
  // self (Issue #61): die eigene Person behält ihren Namen («anonymisiert ausser sich selbst»), die übrigen behalten ihre Nummern
  if ($self !== null && isset($u[$self], $nm[$self])) $u[$self] = $nm[$self];
  foreach ($u as $k => $l) if ($k !== $self && isset($nm[$k]) && mb_strlen(trim($nm[$k])) >= 2) $map[(string)$nm[$k]] = $l;
  // gleicher Name = gleiche Bezeichnung (das Log kennt nur Namen, z. B. entfernt und neu erfasst)
  $lab = function ($t, $pre) use ($T) { $r = []; $byName = []; foreach ($T($t) as $x) { $nx = (string)$x['name']; $byName[$nx] = $byName[$nx] ?? $pre . (count($byName) + 1); $r[(int)$x['id']] = [$byName[$nx], $nx]; } return $r; };
  $res = $lab('rescuees', 'Rettling ');
  $ext = $lab('externals', 'Externe Einsatzkraft ');
  $rn = []; foreach ($res as [$l, $x]) $rn[$x] = $rn[$x] ?? $l;
  $en = []; foreach ($ext as [$l, $x]) $en[$x] = $en[$x] ?? $l;
  // Umbenennungen rückwärts: der alte Name erhält die Bezeichnung des neuen
  foreach (array_reverse(array_filter($T('incident_log'), fn($r) => in_array($r['kind'], ['rescuee', 'ext'], true))) as $r) {
    if ($r['kind'] === 'rescuee' && preg_match('/^ändert den Rettling «([^»]*)» zu «([^»]*)»/u', $r['text'], $m) && isset($rn[$m[2]])) $rn[$m[1]] = $rn[$m[1]] ?? $rn[$m[2]];
    if ($r['kind'] === 'ext' && preg_match('/^ändert die externe Einsatzkraft «([^»]*)» zu «([^»]*)»/u', $r['text'], $m) && isset($en[$m[2]])) $en[$m[1]] = $en[$m[1]] ?? $en[$m[2]];
  }
  foreach ($rn as $x => $l) { $map["«{$x}»"] = "«{$l}»"; if (mb_strlen($x) >= 3 && !isset($map[(string)$x])) $map[(string)$x] = $l; } // Rettlinge auch ohne «» (z. B. in Nachrichten)
  foreach ($en as $x => $l) $map["«{$x}»"] = $map["«{$x}»"] ?? "«{$l}»";
  $keys = array_map('strval', array_keys($map)); usort($keys, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
  $re = $keys ? '/(?<![\p{L}\p{N}])(?:' . implode('|', array_map(fn($k) => preg_quote($k, '/'), $keys)) . ')(?![\p{L}\p{N}])/u' : null;
  return ['u' => $u, 'r' => array_map(fn($x) => $x[0], $res), 'e' => array_map(fn($x) => $x[0], $ext), 'map' => $map, 're' => $re];
}
// Text anonymisieren: Namen ersetzen; bei Rettlingen fällt die Beschreibung weg («…»: Beschreibung)
function anonText($t, $c, $kind = '') {
  if ($t === null || $t === '') return $t;
  if ($kind === 'rescuee') $t = preg_replace('/^((?:erfasst|ändert|meldet einen).*?»): .*$/su', '$1', $t);
  if (!$c['re']) return $t;
  $r = preg_replace_callback($c['re'], fn($m) => $c['map'][$m[0]] ?? $m[0], $t);
  return $r ?? '(Text nicht anonymisierbar)';
}
function anonCfg() { $c = json_decode(setting('anon_cfg', ''), true); $c = is_array($c) ? $c : []; $r = [];
  $d = fn($v) => $v === null || $v === '' || !is_numeric($v) ? null : max(0, min(36500, (int)$v));
  foreach (ANON_STEPS as $k => $_) { $x = is_array($c[$k] ?? null) ? $c[$k] : null; $days = []; // fehlt die Stufe: Vorgabe des Typs, days je Einsatztyp (auch gelöschte, ihre Einsätze laufen weiter nach ihrer Frist)
    foreach (kinds() as $id => $kd) $days[$id] = $d($x !== null ? ($x['days'][$id] ?? null) : anonDef($k, $kd));
    $r[$k] = ['on' => (int)($x['on'] ?? 1) ? 1 : 0, 'days' => $days]; }
  return $r; }
// Vorgabe aus ANON_DEFAULT: nur die beiden angelegten Typen, neue übernehmen die Fristen beim Anlegen
function anonDef($step, $kd) { $i = $kd['perm'] === 'inc_start' ? 0 : ($kd['perm'] === 'ex_start' ? 1 : null); return $i === null ? null : (ANON_DEFAULT[$step][$i] ?? null); }
// würde die Stufe an diesem Einsatz etwas ändern?
function anonTodo($inc, $k) { switch ($k) {
  case 'view': return !(int)$inc['view_anon'];
  case 'voice': global $db; $s = $db->prepare("SELECT 1 FROM voice WHERE incident_id=? AND file IS NOT NULL"); $s->execute([(int)$inc['id']]); $v = $s->fetchColumn(); $s->closeCursor(); return $v !== false; // Sprachaufnahmen (Issue #113)
  case 'replay': return (int)$inc['recorded'] && $inc['rp_anon'] === null;
  case 'log': return !(int)$inc['log_anon'];
  case 'texts': return !(int)$inc['txt_anon'];
  case 'parts': return !(int)$inc['part_anon'];
  case 'photos': return phTodo($inc['id']); // Fotos (Issue #305)
  case 'track': return (bool)(int)$inc['recorded']; } return false; }
// eine Stufe an einem beendeten Einsatz ausführen, in einer Transaktion; false = nichts zu tun (schon erledigt, nicht beendet, keine Aufzeichnung)
// how: Zusatz im Log, z. B. «(Verwaltung)» oder «(automatisch …)». Die Einträge stehen ohne Person (wie Issue #54).
function anonDo($id, $k, $how) { global $db;
  $db->beginTransaction();
  try {
    $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)$id]); $inc = $s->fetch(); $s->closeCursor();
    if (!$inc || $inc['ended_at'] === null || !anonTodo($inc, $k)) { $db->rollBack(); return false; }
    if ($k !== 'view') archSnap($inc); // Einsatzarchiv (Issue #250): vor der ersten endgültigen Stufe und vor jedem Schreiben vollständig sichern, schlägt es fehl, keine Anonymisierung
    if ($k !== 'track' && $k !== 'voice' && $k !== 'photos') aarArchive($inc); // vor dem ersten Eingriff, in derselben Transaktion: ohne Sicherung keine Anonymisierung («Aufzeichnung löschen» betrifft das Review nicht)
    if ($k === 'texts' && !(int)$inc['log_anon'] && anonStep($inc, 'log', $how)) $inc['log_anon'] = 1; // Freitexte setzen das pseudonymisierte Protokoll voraus (danach fehlten die Namen für die Ersetzung)
    if ($k === 'parts') { // Replay und Protokoll brauchen die Konten für ihre Bezeichnungen, also zuerst
      if ((int)$inc['recorded'] && $inc['rp_anon'] === null && anonStep($inc, 'replay', $how)) $inc['rp_anon'] = '[]';
      if (!(int)$inc['log_anon'] && anonStep($inc, 'log', $how)) $inc['log_anon'] = 1; }
    $ok = anonStep($inc, $k, $how);
    $db->commit(); return $ok;
  } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; } }
// zuerst schreibend sperren (UPDATE mit Bedingung): bei zwei gleichzeitigen Anfragen läuft nur eine durch
function anonStep($inc, $k, $how) { global $db; $id = (int)$inc['id'];
  $claim = function ($sql) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); return $s->rowCount() > 0; };
  switch ($k) {
  case 'view':
    if (!$claim("UPDATE incidents SET view_anon=1 WHERE id=? AND view_anon=0")) return false;
    logev($id, null, 'anon', "Anzeige anonymisiert $how"); return true;
  case 'voice': // Sprachaufnahmen löschen (Issue #113); Transkripte bleiben, sie folgen den Stufen log und texts
    $s = $db->prepare("SELECT * FROM voice WHERE incident_id=? AND file IS NOT NULL"); $s->execute([$id]); $vs = $s->fetchAll(); if (!$vs) return false;
    foreach ($vs as $v) voiceDelAudio($v);
    $db->prepare("UPDATE incidents SET voice_anon=1 WHERE id=?")->execute([$id]);
    logev($id, null, 'anon', "Sprachaufnahmen gelöscht $how"); return true;
  case 'photos': // Fotos löschen (Issue #305): Zeilen und Dateien (die Dateien nach der Transaktion)
    if (!phTodo($id)) return false; phAnon($id, 'del');
    $db->prepare("UPDATE incidents SET photo_anon=1 WHERE id=?")->execute([$id]);
    logev($id, null, 'anon', "Fotos gelöscht $how"); return true;
  case 'replay':
    if (!$claim("UPDATE incidents SET rp_anon='[]' WHERE id=? AND rp_anon IS NULL AND recorded=1")) return false;
    $c = anonCtx($id); $people = [];
    $up = $db->prepare("UPDATE track SET user_id=? WHERE incident_id=? AND user_id=?"); $us = $db->prepare("UPDATE sos SET user_id=? WHERE incident_id=? AND user_id=?"); // Notruf (Issue #240) wie die Spuren
    $ud = $db->prepare("UPDATE dman SET user_id=? WHERE incident_id=? AND user_id=?"); // Totmann (Issue #242) ebenso
    foreach (replayParts($id) as $p) { $pid = -(count($people) + 1); $up->execute([$pid, $id, $p['user_id']]); $us->execute([$pid, $id, $p['user_id']]); $ud->execute([$pid, $id, $p['user_id']]);
      $people[] = ['user_id' => $pid, 'name' => $c['u'][$p['user_id']] ?? 'Einsatzkraft'] + array_intersect_key($p, array_flip(['mode', 'role_id', 'left_at', 'role', 'color', 'mode_name', 'joined'])); }
    $db->prepare("DELETE FROM track WHERE incident_id=? AND user_id>0")->execute([$id]); // Verläufe ohne Teilnahme (z. B. abgelehnt)
    $db->prepare("UPDATE sos SET lat=NULL, lon=NULL, ack_by=NULL, ended_by=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE dman SET lat=NULL, lon=NULL, ended_by=NULL WHERE incident_id=?")->execute([$id]);
    swAnon($id); // abgesuchte Strecken (Issue #243): ohne Person
    $db->prepare("UPDATE participants SET lat=NULL, lon=NULL, loc_at=NULL, log_lat=NULL, log_lon=NULL, log_at=NULL, fast_at=NULL, dm_lat=NULL, dm_lon=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE incidents SET rp_anon=? WHERE id=?")->execute([json_encode($people), $id]);
    logev($id, null, 'anon', "Replay anonymisiert $how"); return true;
  case 'log':
    if (!$claim("UPDATE incidents SET log_anon=1 WHERE id=? AND log_anon=0")) return false;
    $c = anonCtx($id); $who = fn($u) => $c['u'][(int)$u] ?? 'Person';
    $s = $db->prepare("SELECT id,user_id,kind,text,actor FROM incident_log WHERE incident_id=?"); $s->execute([$id]);
    $up = $db->prepare("UPDATE incident_log SET text=?, actor=?, user_id=NULL WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['text'], $c, $r['kind']), $r['user_id'] !== null ? $who($r['user_id']) : $r['actor'], $r['id']]);
    $s = $db->prepare("SELECT id,from_user,from_label,recipients,to_label,text FROM messages WHERE incident_id=?"); $s->execute([$id]);
    $up = $db->prepare("UPDATE messages SET text=?, from_label=?, to_label=?, from_user=NULL, recipients=NULL WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['text'], $c), $r['from_user'] !== null ? $who($r['from_user']) : $r['from_label'],
      $r['to_label'] ?? ($r['recipients'] === null ? 'alle' : implode(', ', array_map($who, json_decode($r['recipients'], true) ?: []))), $r['id']]);
    $s = $db->prepare("SELECT id,user_id,from_label,transcript FROM voice WHERE incident_id=?"); $s->execute([$id]); // Durchsagen (Issue #113) wie Nachrichten
    $up = $db->prepare("UPDATE voice SET transcript=?, from_label=?, user_id=NULL WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['transcript'], $c), $r['user_id'] !== null ? $who($r['user_id']) : $r['from_label'], $r['id']]);
    $db->prepare("UPDATE incidents SET message=? WHERE id=?")->execute([anonText($inc['message'], $c), $id]);
    phAnon($id, 'uid'); // Fotos (Issue #305): ohne Person wie Nachrichten
    logev($id, null, 'anon', "Einsatzprotokoll anonymisiert $how"); return true;
  case 'texts':
    if (!$claim("UPDATE incidents SET txt_anon=1 WHERE id=? AND txt_anon=0")) return false;
    $c = anonCtx($id); // vor dem Umbenennen: Bezeichnungen aus den bisherigen Namen
    $up = $db->prepare("UPDATE rescuees SET name=?, descr=NULL WHERE id=?"); foreach ($c['r'] as $rid => $l) $up->execute([$l, $rid]);
    $up = $db->prepare("UPDATE externals SET name=?, descr=NULL WHERE id=?"); foreach ($c['e'] as $eid => $l) $up->execute([$l, $eid]);
    $s = $db->prepare("SELECT id,name FROM pois WHERE incident_id=?"); $s->execute([$id]); $up = $db->prepare("UPDATE pois SET name=? WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['name'], $c), $r['id']]);
    $db->prepare("UPDATE messages SET text='(Text entfernt)' WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE voice SET transcript='(Text entfernt)' WHERE incident_id=? AND transcript IS NOT NULL")->execute([$id]); phAnon($id, 'note'); // Fotos (Issue #305): Bemerkungen // Transkripte der Durchsagen (Issue #113)
    $db->prepare("DELETE FROM fb_ans WHERE incident_id=?")->execute([$id]); $db->prepare("UPDATE fb_req SET note=NULL, closed_at=COALESCE(closed_at,?) WHERE incident_id=?")->execute([time(), $id]); // Einsatzfeedback (Issue #103): Freitexte; ein freigegebenes Review hat es vorher gesichert
    $s = $db->prepare("SELECT id,note FROM chk_defects WHERE incident_id=?"); $s->execute([$id]); $up = $db->prepare("UPDATE chk_defects SET note=? WHERE id=?"); // Mängel (Issue #248): Namen in der Bemerkung
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['note'], $c), $r['id']]);
    logev($id, null, 'anon', "Personenangaben und Freitexte entfernt $how"); return true;
  case 'parts': // negative ID in derselben Reihenfolge wie die Standortverläufe des Replays (Teilnahmen ohne Abgelehnte nach id, danach die Abgelehnten), Bezeichnung in label
    if (!$claim("UPDATE incidents SET part_anon=1 WHERE id=? AND part_anon=0")) return false;
    $c = anonCtx($id); $s = $db->prepare("SELECT id,user_id FROM participants WHERE incident_id=? ORDER BY CASE WHEN mode='declined' THEN 1 ELSE 0 END, id"); $s->execute([$id]);
    $up = $db->prepare("UPDATE participants SET user_id=?, label=?, lat=NULL, lon=NULL, loc_at=NULL, log_lat=NULL, log_lon=NULL, log_at=NULL, fast_at=NULL WHERE id=?"); $n = 0;
    $us = $db->prepare("UPDATE sos SET user_id=? WHERE incident_id=? AND user_id=?"); // Notruf (Issue #240): dieselbe negative ID
    $uc = $db->prepare("UPDATE check_runs SET user_id=? WHERE incident_id=? AND user_id=?"); // eigene Checklisten (Issue #248): ebenso
    $ud = $db->prepare("UPDATE dman SET user_id=? WHERE incident_id=? AND user_id=?"); // Totmann (Issue #242): ebenso
    foreach ($s->fetchAll() as $r) { $u = (int)$r['user_id']; $up->execute([-(++$n), $u < 0 ? null : ($c['u'][$u] ?? 'Einsatzkraft'), $r['id']]); if ($u > 0) { $us->execute([-$n, $id, $u]); $uc->execute([-$n, $id, $u]); $ud->execute([-$n, $id, $u]); } }
    $db->prepare("UPDATE sos SET lat=NULL, lon=NULL, ack_by=NULL, ended_by=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE dman SET lat=NULL, lon=NULL, ended_by=NULL WHERE incident_id=?")->execute([$id]);
    swAnon($id); // abgesuchte Strecken (Issue #243): ohne Person
    phAnon($id, 'uid'); // Fotos (Issue #305): ebenso
    $db->prepare("UPDATE participants SET dm_lat=NULL, dm_lon=NULL WHERE incident_id=?")->execute([$id]);
    // übrige Verweise auf Konten in den Einsatzdaten (ausgelöst von, erfasst/markiert/gerettet von); das After Action Review bleibt unverändert
    $db->prepare("UPDATE incidents SET created_by=NULL WHERE id=?")->execute([$id]);
    $db->prepare("UPDATE rescuees SET created_by=NULL, loc_by=NULL, rescued_by=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE fb_ans SET user_id=NULL WHERE incident_id=?")->execute([$id]); $db->prepare("UPDATE fb_req SET users=NULL, created_by=NULL WHERE incident_id=?")->execute([$id]); // Einsatzfeedback (Issue #103)
    foreach (['externals', 'pois'] as $t) $db->prepare("UPDATE $t SET created_by=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE veh_links SET by_user=NULL WHERE incident_id=?")->execute([$id]); // Fahrzeuge (Issue #177): wer verladen hat
    $db->prepare("UPDATE check_runs SET created_by=NULL, done_by=NULL WHERE incident_id=?")->execute([$id]); $db->prepare("UPDATE chk_defects SET created_by=NULL, fixed_by=NULL WHERE incident_id=?")->execute([$id]); // Checklisten und Mängel (Issue #248)
    logev($id, null, 'anon', "Teilnahmen vom Konto gelöst $how"); return true;
  case 'track':
    if (!$claim("UPDATE incidents SET record=0, recorded=0, rp_anon=NULL WHERE id=? AND recorded=1")) return false;
    foreach (['track', 'rec_periods', 'air_track', 'vehicle_seen'] as $t) $db->prepare("DELETE FROM $t WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE sos SET lat=NULL, lon=NULL WHERE incident_id=?")->execute([$id]); // Notruf (Issue #240): Standort gehört zur Aufzeichnung
    $db->prepare("UPDATE dman SET lat=NULL, lon=NULL WHERE incident_id=?")->execute([$id]); // Totmann (Issue #242): ebenso
    swAnon($id, true); // abgesuchte Strecken (Issue #243): Raster der Standorte gehört ebenso dazu
    logev($id, null, 'anon', "Aufzeichnung gelöscht $how"); return true; }
  return false; }
// automatisch fällige Stufen (kein Cron: höchstens alle 10 Minuten bei einer Anfrage, je Lauf höchstens 20 Schritte, der Rest beim nächsten Mal)
function anonAuto() { global $db, $now;
  if ((int)setting('anon_auto_at', 0) > $now - 600) return; setSetting('anon_auto_at', (string)$now);
  $n = 0;
  foreach (anonCfg() as $k => $c) { if (!$c['on']) continue;
    foreach ($c['days'] as $kid => $dd) { if ($dd === null) continue;
      $s = $db->prepare("SELECT * FROM incidents WHERE ended_at IS NOT NULL AND ended_at<=? AND kind_id=? ORDER BY ended_at"); $s->execute([$now - $dd * 86400, $kid]);
      foreach ($s->fetchAll() as $inc) { if (!anonTodo($inc, $k)) continue;
        if (anonDo((int)$inc['id'], $k, '(automatisch, ' . ($dd ? $dd . ($dd === 1 ? ' Tag' : ' Tage') . ' nach dem Einsatzende' : 'beim Einsatzende') . ')')) { $n++; alog('info', 'anon', 'Automatisch anonymisiert: ' . ANON_STEPS[$k][0], ['incident' => (int)$inc['id'], 'step' => $k, 'days' => $dd]); }
        if ($n >= 20) { setSetting('anon_auto_at', (string)($now - 540)); return; } } } } }

// Routen: incident/anon/replay, incident/anon/log, anon/cfg, anon/cfg/save, anon/apply, anon/undo
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function anonRoute($route) { global $_, $any, $c, $cfg, $days, $db, $def, $done, $id, $ids, $in, $inc, $k, $kd, $kl, $n, $oc, $r, $rows, $steps, $up, $v, $x;
 switch ($route) {
 default: return;
 case 'incident/anon/replay': need('anon'); // einzelne Stufen wie bisher (Issue #54); allgemein: anon/apply
  $inc = incById($in['id'] ?? 0);
  if ($inc['ended_at'] === null) fail('Nur beendete Einsätze lassen sich anonymisieren');
  if (!(int)$inc['recorded']) fail('Für diesen Einsatz gibt es keine Aufzeichnung');
  if (!anonDo((int)$inc['id'], 'replay', '(Verwaltung)')) fail('Das Replay ist bereits anonymisiert');
  out(['ok' => true]);
 case 'incident/anon/log': need('anon');
  $inc = incById($in['id'] ?? 0);
  if ($inc['ended_at'] === null) fail('Nur beendete Einsätze lassen sich anonymisieren');
  if (!anonDo((int)$inc['id'], 'log', '(Verwaltung)')) fail('Das Einsatzprotokoll ist bereits anonymisiert');
  out(['ok' => true]);
 /* ---------- Anonymisierung einstellen und anwenden (Issue #87) ---------- */
 case 'anon/cfg': need('anon'); // Stufen, Einstellung und alle beendeten Einsätze mit ihrem Stand (für die Massenanonymisierung)
  $rows = array_map(fn($r) => kindAdd(ints($r, ['id', 'alarm_at', 'ended_at', 'recorded', 'rp_anon', 'log_anon', 'view_anon', 'txt_anon', 'part_anon', 'accepted', 'rec_del', 'voice_anon', 'voice_todo', 'photo_anon', 'photo_todo'])), $db->query(
    "SELECT i.id,i.message,i.alarm_at,i.ended_at,i.kind_id,i.recorded,CASE WHEN i.rp_anon IS NULL THEN 0 ELSE 1 END rp_anon,i.log_anon,i.view_anon,i.txt_anon,i.part_anon,COALESCE(i.voice_anon,0) voice_anon,
      (SELECT COUNT(*) FROM voice v WHERE v.incident_id=i.id AND v.file IS NOT NULL) voice_todo, COALESCE(i.photo_anon,0) photo_anon,
      (SELECT COUNT(*) FROM photos f WHERE f.incident_id=i.id AND f.file IS NOT NULL) photo_todo,
      (SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode<>'declined') accepted,
      (SELECT COUNT(*) FROM incident_log l WHERE l.incident_id=i.id AND (l.kind='anon' AND l.text LIKE 'Aufzeichnung gelöscht%' OR l.kind='rec' AND l.text LIKE 'löscht die Aufzeichnung%')) rec_del FROM incidents i WHERE i.ended_at IS NOT NULL ORDER BY i.alarm_at DESC, i.id DESC")->fetchAll()); // rec_del: Aufzeichnung gelöscht, sonst nicht von «nie aufgezeichnet» zu unterscheiden; aus dem Log, gilt also auch für bereits gelöschte
  $kl = array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color']], array_filter(kinds(), fn($k) => !$k['deleted'])));
  out(['kinds' => $kl, 'steps' => array_map(function ($k, $v) { $def = []; foreach (kinds() as $id => $kd) if (!$kd['deleted'] && ($x = anonDef($k, $kd)) !== null) $def[$id] = $x; return ['key' => $k, 'name' => $v[0], 'descr' => $v[1], 'final' => $v[2], 'def' => (object)$def]; }, array_keys(ANON_STEPS), ANON_STEPS), 'cfg' => anonCfg(), 'arch' => (object)array_map(fn($kd) => archOn($kd['id']) ? 1 : 0, array_filter(kinds(), fn($k) => !$k['deleted'])), 'arch_perm' => can('archive') ? 1 : 0, 'incidents' => $rows]); // arch: Einsatzarchiv vor dem Anonymisieren je Einsatztyp (Issue #250)
 case 'anon/cfg/save': need('anon'); // cfg: {Stufe: {on, days: {Einsatztyp: Tage}}}, Tage leer = nie; gelöschte Typen behalten ihre Frist
  $c = is_array($in['cfg'] ?? null) ? $in['cfg'] : fail('Ungültige Einstellung'); $r = []; $oc = anonCfg();
  foreach (ANON_STEPS as $k => $_) { $x = is_array($c[$k] ?? null) ? $c[$k] : []; $days = [];
    foreach (kinds() as $id => $kd) { if (!array_key_exists($id, (array)($x['days'] ?? []))) { $days[$id] = $oc[$k]['days'][$id] ?? null; continue; }
      $v = $x['days'][$id]; if ($v !== null && $v !== '' && (!is_numeric($v) || (int)$v < 0 || (int)$v > 36500)) fail('Tage: 0 bis 36500 oder leer (nie)'); $days[$id] = $v === null || $v === '' ? null : (int)$v; }
    $r[$k] = ['on' => empty($x['on']) ? 0 : 1, 'days' => $days]; }
  setSetting('anon_cfg', json_encode($r)); setSetting('anon_auto_at', '0');
  if (is_array($in['arch'] ?? null)) { $x = json_decode((string)setting('arch_auto', ''), true); $x = is_array($x) ? $x : []; // Einsatzarchiv (Issue #250): {Einsatztyp: 0|1}, fehlt = ein
    foreach ($in['arch'] as $k => $v) if (isset(kinds()[(int)$k])) $x[(string)(int)$k] = (int)$v ? 1 : 0; setSetting('arch_auto', json_encode($x)); }
  out(['cfg' => anonCfg()]);
 case 'anon/apply': need('anon'); // ids = Einsätze (beendete, höchstens 1000), steps = Stufen; je Einsatz in der Reihenfolge der Stufen, schon Erledigtes wird übersprungen
  $ids = array_values(array_unique(array_map('intval', is_array($in['ids'] ?? null) ? $in['ids'] : [])));
  $steps = array_values(array_intersect(array_keys(ANON_STEPS), is_array($in['steps'] ?? null) ? $in['steps'] : []));
  if (!$ids) fail('Keine Einsätze gewählt'); if (count($ids) > 1000) fail('Höchstens 1000 Einsätze auf einmal');
  if (!$steps) fail('Bitte mindestens eine Stufe wählen');
  $cfg = anonCfg(); foreach ($steps as $k) if (!$cfg[$k]['on']) fail('Die Stufe «' . ANON_STEPS[$k][0] . '» ist ausgeschaltet');
  @set_time_limit(300); $done = array_fill_keys($steps, 0); $n = 0;
  foreach ($ids as $id) { $any = false; foreach ($steps as $k) if (anonDo($id, $k, '(Verwaltung)')) { $done[$k]++; $any = true; } if ($any) $n++; }
  out(['done' => $done, 'incidents' => $n]);
 case 'anon/undo': need('anon'); // nur die umkehrbare Stufe «Anzeige anonymisieren» aufheben
  $ids = array_values(array_unique(array_map('intval', is_array($in['ids'] ?? null) ? $in['ids'] : []))); if (!$ids) fail('Keine Einsätze gewählt');
  $up = $db->prepare("UPDATE incidents SET view_anon=0 WHERE id=? AND view_anon=1"); $n = 0;
  foreach ($ids as $id) { $up->execute([$id]); if ($up->rowCount()) { logev($id, null, 'anon', 'Anonymisierte Anzeige aufgehoben (Verwaltung)'); $n++; } }
  out(['incidents' => $n]);

 }
 fail('Unbekannte Route', 404);
}
