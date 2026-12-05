<?php
/* ---------- Erreichbarkeit der Geräte und Probealarm (Issue #308) ----------
 Eingebunden von index.php nach den Fotos. Probleme mit der Alarmierung sollen vor dem Ernstfall auffallen.
 Gerätezustand: Die Geräte melden beim Start und bei der Rückkehr in die App (höchstens alle REACH_REP_S, sofort bei Änderungen) über reach/report:
   native App (Gerätesitzung $sid, dkey 's:<Sitzung>'): notif (Benachrichtigungen erlaubt), crit (iOS kritische Hinweise bzw. Android «Nicht stören» umgehen),
   loc (Standort 0 keine, 1 bei Nutzung, 2 immer), bat (Android von der Akku-Optimierung ausgenommen), svc (Android «Immer im Hintergrund abfragen»), push_at (letzter empfangener Push);
   Web-App (dkey 'w:<Zufall>' aus localStorage sw_devkey): notif, loc, inst (installiert), ios, ep (Endpunkt des Push-Abos, daraus sub_id), name (Browser · System).
 Push gilt nur, was der Server selbst hat: native push_native der Sitzung, Web push_subs.sub_id der Person (abgelaufene Abos löscht pushFlush).
 Stiller Test (nur native Apps): alle REACH_CFG.days Tage ein Daten-Push ohne Anzeige an jede App, die schon berichtet hat (ältere Apps würden eine leere Meldung zeigen);
   die App quittiert mit reach/report ack = ping. Ohne Quittung nach REACH_ACK_S: Android rot, iOS gelb (iOS drosselt stille Pushes und stellt sie nicht immer zu).
   Web-Push hat keinen stillen Test: Browser müssen jeden Push anzeigen (Safari kündigt das Abo sonst), dort zählen Abo und «zuletzt geöffnet».
 Probealarm (optional, REACH_CFG.drill): sichtbarer Testalarm (wie #218, users.test_alarm mit drill = 1) an alle aktiven Personen bzw. die gewählten Einsatzgruppen,
   ohne Abwesende, an einem Wochentag zur gewählten Zeit (REACH_TZ), jede, jede zweite oder jede vierte Woche. Ausgelassen, wenn ein scharfer Einsatz läuft oder
   die Fälligkeit mehr als REACH_LATE_S zurückliegt (dann hat niemand die API benutzt; nie mitten in der Nacht nachholen).
 Ohne Cron: Fälligkeit beim ersten angemeldeten API-Aufruf (reachDue), gesendet im Nachlauf; Sperrzeilen reach_ping_next und reach_drill_next in settings (reachLock).
 Tabelle reach_dev: dkey, kind web|android|ios, session_id (native), sub_id (Web), name, ver, st (JSON), seen, push_at, ping_at, ack_at.
 Routen: reach/report (jede Person), me/reach (eigene Geräte, «Meine Einsätze»), reach (Verwaltung, Recht reach), reach/ping und reach/drill (sofort, Recht reach).
 Einstellung reach (settings/save, Recht reach, reachIn). */

foreach ([
  "CREATE TABLE IF NOT EXISTS reach_dev(id $ai, user_id INT, dkey $tx, kind $tx, session_id INT NULL, sub_id INT NULL, name $tx NULL, ver $tx NULL, st TEXT NULL, seen BIGINT, push_at BIGINT NULL, ping_at BIGINT NULL, ack_at BIGINT NULL, created BIGINT)",
] as $s) $db->exec($s);
try { $db->exec("CREATE INDEX reach_dev_user ON reach_dev(user_id)"); } catch (Throwable $e) {}

const REACH_TZ = 'Europe/Zurich';
const REACH_ACK_S = 24 * 3600; // ohne Quittung so lange nach dem stillen Test: nicht erreichbar
const REACH_LATE_S = 2 * 3600; // Probealarm höchstens so lange nach der Fälligkeit nachholen
const REACH_REP_S = 1800; // Geräte berichten höchstens so oft, ausser der Zustand hat sich geändert
const REACH_WEB_KEEP = 180 * 86400; // Browser, die sich so lange nicht gemeldet haben, fallen weg
const REACH_LVL = ['ok' => 0, 'warn' => 1, 'bad' => 2];
const REACH_DEFAULT = ['ping' => 1, 'days' => 7, 'idle' => 14, 'drill' => ['on' => 0, 'wd' => 6, 'hm' => '10:00', 'weeks' => 4, 'lvl' => 'normal', 'grp' => []]];
const REACH_WEEKS = [1, 2, 4];

function reachIn($v) { $d = REACH_DEFAULT; $v = is_array($v) ? $v : []; $x = is_array($v['drill'] ?? null) ? $v['drill'] : [];
  $n = fn($a, $k, $lo, $hi, $df) => isset($a[$k]) && is_numeric($a[$k]) ? (int)max($lo, min($hi, (int)$a[$k])) : $df;
  return ['ping' => isset($v['ping']) ? (empty($v['ping']) ? 0 : 1) : $d['ping'], 'days' => $n($v, 'days', 1, 30, $d['days']), 'idle' => $n($v, 'idle', 1, 90, $d['idle']),
    'drill' => ['on' => empty($x['on']) ? 0 : 1, 'wd' => $n($x, 'wd', 1, 7, $d['drill']['wd']), 'hm' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($x['hm'] ?? '')) ? $x['hm'] : $d['drill']['hm'],
      'weeks' => in_array((int)($x['weeks'] ?? 0), REACH_WEEKS, true) ? (int)$x['weeks'] : $d['drill']['weeks'], 'lvl' => in_array($x['lvl'] ?? '', TEST_ALARM_LVL, true) ? $x['lvl'] : $d['drill']['lvl'],
      'grp' => array_values(array_unique(array_filter(array_map('intval', is_array($x['grp'] ?? null) ? $x['grp'] : []), fn($g) => $g > 0)))]]; }
function reachCfg() { static $c = null; return $c ?? ($c = reachIn(json_decode((string)setting('reach', ''), true))); }
// Einstellung speichern (settings/save): Probealarm neu planen, wenn er sich geändert hat
function reachSave($v) { global $now; $old = reachCfg(); $c = reachIn(is_array($v) ? array_replace_recursive($old, $v) : null);
  if (isset($v['drill']['grp']) && is_array($v['drill']['grp'])) $c['drill']['grp'] = reachIn(['drill' => ['grp' => $v['drill']['grp']]])['drill']['grp']; // Liste ersetzen, nicht mischen
  setSetting('reach', json_encode($c));
  if ($c['drill'] != $old['drill']) setSetting('reach_drill_next', $c['drill']['on'] ? (string)reachDrillNext($c['drill'], $now) : '0');
  if ($c['ping'] && !$old['ping']) setSetting('reach_ping_next', (string)($now + 3600)); }
// nächster Probealarm ab $from: Wochentag wd (1 = Montag) um hm, Ortszeit
function reachDrillNext($dr, $from) { $tz = new DateTimeZone(REACH_TZ); [$h, $mi] = array_map('intval', explode(':', $dr['hm']));
  $d = (new DateTime('@' . $from))->setTimezone($tz); $d->setTime($h, $mi);
  $diff = ($dr['wd'] - (int)$d->format('N') + 7) % 7; if ($diff) $d->modify("+$diff day");
  if ($d->getTimestamp() <= $from) $d->modify('+7 day');
  return $d->getTimestamp(); }
// nach einem Probealarm: dieselbe Ortszeit weeks Wochen später (auch über die Umstellung der Sommerzeit)
function reachDrillAfter($dr, $due) { global $now; $d = (new DateTime('@' . $due))->setTimezone(new DateTimeZone(REACH_TZ));
  do $d->modify('+' . $dr['weeks'] . ' week'); while ($d->getTimestamp() <= $now);
  return $d->getTimestamp(); }
// Sperrzeile: nur die Anfrage, die den Wert von $old auf $new setzt, führt aus
function reachLock($k, $old, $new) { global $db; $s = $db->prepare("UPDATE settings SET v=? WHERE k=? AND v=?"); $s->execute([(string)$new, $k, (string)$old]); return $s->rowCount() > 0; }

// Fällig? Wird bei jedem angemeldeten Aufruf geprüft (zwei Einstellungen lesen); gesendet wird im Nachlauf
function reachDue() { global $now; $c = reachCfg();
  if ($c['ping'] && fcmOk()) { $nx = (string)setting('reach_ping_next', '');
    if ($nx === '') setSetting('reach_ping_next', (string)($now + 3600)); // erste Prüfung eine Stunde nach der Einführung
    elseif ((int)$nx <= $now && reachLock('reach_ping_next', $nx, $now + $c['days'] * 86400)) after(function () { reachPing(); pushFlush(); }); }
  if ($c['drill']['on']) { $nx = (string)setting('reach_drill_next', '');
    if ($nx === '' || $nx === '0') setSetting('reach_drill_next', (string)reachDrillNext($c['drill'], $now));
    elseif ((int)$nx <= $now && reachLock('reach_drill_next', $nx, reachDrillAfter($c['drill'], (int)$nx))) {
      if ($now - (int)$nx > REACH_LATE_S) alog('info', 'reach', 'Probealarm ausgelassen: Fälligkeit zu lange her', ['due' => (int)$nx]);
      elseif (array_filter(runningIncidents(), fn($i) => !(int)$i['is_exercise'])) alog('info', 'reach', 'Probealarm ausgelassen: Einsatz läuft');
      else after(function () { reachDrill(); pushFlush(); }); } } }

// stiller Test an alle nativen Apps mit Push, die schon berichtet haben; Rückgabe Anzahl Geräte
function reachPing() { global $db, $now; if (!fcmOk()) return 0;
  $rows = $db->query("SELECT d.id,d.user_id,d.session_id FROM reach_dev d JOIN users u ON u.id=d.user_id JOIN sessions se ON se.id=d.session_id
    WHERE u.active=1 AND d.kind IN ('android','ios') AND EXISTS(SELECT 1 FROM push_native n WHERE n.session_id=d.session_id)")->fetchAll();
  $by = []; foreach ($rows as $r) $by[(int)$r['user_id']][] = (int)$r['session_id'];
  foreach ($by as $u => $sids) pushTo([$u], ['ping' => $now, 'sids' => $sids]);
  if ($rows) $db->prepare("UPDATE reach_dev SET ping_at=? WHERE id IN (" . qm($rows) . ")")->execute(array_merge([$now], array_map(fn($r) => (int)$r['id'], $rows)));
  setSetting('reach_ping_last', (string)$now);
  alog('info', 'reach', 'Stiller Test der Erreichbarkeit gesendet', ['devices' => count($rows), 'users' => count($by)]);
  return count($rows); }
// Empfänger des Probealarms: aktive Personen (bzw. Mitglieder der gewählten aktiven Gruppen) ohne Abwesende
function reachDrillIds($dr) { global $db;
  if ($dr['grp']) { $s = $db->prepare("SELECT DISTINCT m.user_id FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id JOIN users u ON u.id=m.user_id WHERE g.active=1 AND u.active=1 AND m.group_id IN (" . qm($dr['grp']) . ")"); $s->execute($dr['grp']); $ids = $s->fetchAll(PDO::FETCH_COLUMN); }
  else $ids = $db->query("SELECT id FROM users WHERE active=1")->fetchAll(PDO::FETCH_COLUMN);
  return array_values(array_diff(array_map('intval', $ids), absentIds())); }
function reachDrill() { global $db, $now; $dr = reachCfg()['drill']; $ids = reachDrillIds($dr); if (!$ids) return 0;
  $t = ['id' => random_int(1, 2000000000), 'lvl' => $dr['lvl'], 'at' => $now, 'drill' => 1];
  $db->prepare("UPDATE users SET test_alarm=? WHERE id IN (" . qm($ids) . ")")->execute(array_merge([json_encode($t)], $ids)); // auch Geräte ohne Push zeigen ihn über das Polling (testAlarmDue)
  pushTo($ids, testAlarmMsg($t) + pushLvl($t['lvl']));
  setSetting('reach_drill_last', json_encode(['at' => $now, 'n' => count($ids), 'lvl' => $t['lvl']]));
  alog('info', 'reach', 'Probealarm ausgelöst', ['users' => count($ids), 'lvl' => $t['lvl']]);
  return count($ids); }

// Geräte laden (alle aktiven Personen oder eine), verschwundene Sitzungen und alte Browser aufräumen
function reachDevs($only = null) { global $db, $now;
  $db->exec("DELETE FROM reach_dev WHERE session_id IS NOT NULL AND session_id NOT IN (SELECT id FROM sessions)");
  $db->prepare("DELETE FROM reach_dev WHERE session_id IS NULL AND seen<?")->execute([$now - REACH_WEB_KEEP]);
  $s = $db->prepare("SELECT d.*, se.app_ver, se.device, (SELECT COUNT(*) FROM push_native n WHERE n.session_id=d.session_id) np, (SELECT COUNT(*) FROM push_subs p WHERE p.id=d.sub_id AND p.user_id=d.user_id) ns
    FROM reach_dev d JOIN users u ON u.id=d.user_id LEFT JOIN sessions se ON se.id=d.session_id WHERE u.active=1" . ($only ? ' AND d.user_id=?' : '') . " ORDER BY d.seen DESC");
  $s->execute($only ? [(int)$only] : []); $r = [];
  foreach ($s->fetchAll() as $d) { $e = reachEval($d);
    $r[] = ['id' => (int)$d['id'], 'user_id' => (int)$d['user_id'], 'kind' => $d['kind'], 'name' => $d['kind'] === 'web' ? (string)$d['name'] : (string)($d['device'] ?: $d['name']), 'ver' => $d['kind'] === 'web' ? null : ($d['app_ver'] ?: null),
      'session_id' => $d['session_id'] === null ? null : (int)$d['session_id'], 'dkey' => $d['dkey'], 'seen' => (int)$d['seen'], 'push_at' => $d['push_at'] === null ? null : (int)$d['push_at'],
      'ping_at' => $d['ping_at'] === null ? null : (int)$d['ping_at'], 'ack_at' => $d['ack_at'] === null ? null : (int)$d['ack_at'], 'lvl' => $e[0], 'why' => $e[1]]; }
  return $r; }
// Ampel eines Geräts: [ok|warn|bad, [[Stufe, Text], …]]
function reachEval($d) { global $now; $st = json_decode((string)$d['st'], true); $st = is_array($st) ? $st : []; $k = $d['kind']; $nat = $k !== 'web'; $c = reachCfg(); $w = [];
  $push = $nat ? (int)$d['np'] > 0 : (int)$d['ns'] > 0;
  if (!$push) $w[] = $nat && !empty($st['svc']) ? ['warn', 'Kein Push, nur Abfrage im Hintergrund'] : ['bad', $nat ? 'Nicht für Push angemeldet' : (!empty($st['ios']) && empty($st['inst']) ? 'Kein Push: am iPhone nur als installierte App' : 'Push in diesem Browser aus')];
  if (array_key_exists('notif', $st) && !$st['notif']) $w[] = ['bad', 'Benachrichtigungen nicht erlaubt'];
  $pa = (int)($d['ping_at'] ?? 0); $aa = (int)($d['ack_at'] ?? 0);
  if ($pa && $aa < $pa) $w[] = $now - $pa > REACH_ACK_S ? ($k === 'ios' ? ['warn', 'Stillen Test nicht quittiert (iOS stellt ihn nicht immer zu)'] : ['bad', 'Letzten stillen Test nicht erhalten']) : ['info', 'Stiller Test läuft'];
  if ($now - (int)$d['seen'] > $c['idle'] * 86400) $w[] = ['warn', 'Länger nicht geöffnet'];
  if ($nat && array_key_exists('crit', $st) && $st['crit'] === 0) $w[] = ['warn', $k === 'ios' ? 'Kritische Hinweise nicht erlaubt' : '«Nicht stören» wird nicht umgangen'];
  if ($k === 'android' && array_key_exists('bat', $st) && $st['bat'] === 0) $w[] = ['warn', 'Akku-Optimierung nicht ausgenommen'];
  if (array_key_exists('loc', $st) && $st['loc'] === 0) $w[] = ['warn', 'Standort nicht erlaubt'];
  $am = appMin(); if ($nat && $am && !empty($d['app_ver']) && verCmp($d['app_ver'], $am) < 0) $w[] = ['warn', 'App veraltet'];
  $l = 'ok'; foreach ($w as [$x]) if (isset(REACH_LVL[$x]) && REACH_LVL[$x] > REACH_LVL[$l]) $l = $x;
  return [$l, $w]; }
// Ampel einer Person: das beste Gerät zählt (ein erreichbares genügt); ohne Gerät rot
function reachPerson($devs) { if (!$devs) return 'bad'; $b = 'bad'; foreach ($devs as $d) if (REACH_LVL[$d['lvl']] < REACH_LVL[$b]) $b = $d['lvl']; return $b; }
function reachPlan() { $c = reachCfg(); $dl = json_decode((string)setting('reach_drill_last', ''), true);
  return ['ping_next' => $c['ping'] && fcmOk() ? (int)setting('reach_ping_next', 0) ?: null : null, 'ping_last' => (int)setting('reach_ping_last', 0) ?: null,
    'drill_next' => $c['drill']['on'] ? (int)setting('reach_drill_next', 0) ?: null : null, 'drill_last' => is_array($dl) ? ints($dl, ['at', 'n']) : null]; }

function reachRoute($route) { global $db, $in, $uid, $now, $sid;
 switch ($route) {
 default: return;
 case 'reach/report': // Zustand dieses Geräts; ack = Zeitpunkt des stillen Tests (quittiert ihn)
  $st = []; $si = is_array($in['st'] ?? null) ? $in['st'] : [];
  foreach (['notif', 'crit', 'bat', 'svc', 'inst', 'ios'] as $k) if (array_key_exists($k, $si) && $si[$k] !== null) $st[$k] = empty($si[$k]) ? 0 : 1;
  if (isset($si['loc']) && is_numeric($si['loc'])) $st['loc'] = max(0, min(2, (int)$si['loc']));
  $pat = isset($in['push_at']) && is_numeric($in['push_at']) ? min($now, (int)$in['push_at']) : null;
  if ($sid) { $s = $db->prepare("SELECT platform FROM sessions WHERE id=?"); $s->execute([$sid]); $pf = (string)$s->fetchColumn(); $s->closeCursor();
    $dk = 's:' . $sid; $kind = in_array($pf, ['android', 'ios'], true) ? $pf : (in_array($in['kind'] ?? '', ['android', 'ios'], true) ? $in['kind'] : 'android'); $sub = null; $nm = null; }
  else { $dk = (string)($in['dkey'] ?? ''); if (!preg_match('/^w:[0-9a-f]{16,40}$/', $dk)) fail('Ungültiges Gerät');
    $kind = 'web'; $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60) ?: null; $sub = null;
    if (($ep = (string)($in['ep'] ?? '')) !== '') { $s = $db->prepare("SELECT id FROM push_subs WHERE endpoint=? AND user_id=?"); $s->execute([$ep, $uid]); $sub = ($x = $s->fetchColumn()) ? (int)$x : null; $s->closeCursor(); }
    $db->prepare("DELETE FROM reach_dev WHERE dkey=? AND user_id<>?")->execute([$dk, $uid]); } // Browser gehört der zuletzt angemeldeten Person
  $s = $db->prepare("SELECT id,ping_at,push_at FROM reach_dev WHERE user_id=? AND dkey=?"); $s->execute([$uid, $dk]); $old = $s->fetch(); $s->closeCursor();
  $j = json_encode((object)$st);
  if ($old) { $ack = isset($in['ack']) && (int)$in['ack'] > 0 && (int)$in['ack'] === (int)$old['ping_at'];
    $db->prepare("UPDATE reach_dev SET kind=?, session_id=?, sub_id=?, name=?, st=?, seen=?, push_at=?" . ($ack ? ', ack_at=?' : '') . " WHERE id=?")
      ->execute(array_merge([$kind, $sid ?: null, $sub, $nm, $j, $now, max((int)$old['push_at'], (int)$pat) ?: null], $ack ? [$now] : [], [(int)$old['id']]));
    if ($ack) alog('info', 'reach', 'Stiller Test quittiert', ['kind' => $kind]); }
  else $db->prepare("INSERT INTO reach_dev(user_id,dkey,kind,session_id,sub_id,name,st,seen,push_at,created) VALUES(?,?,?,?,?,?,?,?,?,?)")->execute([$uid, $dk, $kind, $sid ?: null, $sub, $nm, $j, $now, $pat, $now]);
  out(['ok' => 1]);
 case 'me/reach': // eigene Geräte mit Ampel (Meine Einsätze); dkey = dieses Gerät (Web)
  $dk = (string)($_GET['dkey'] ?? $in['dkey'] ?? ''); $ds = reachDevs($uid);
  foreach ($ds as &$d) { $d['cur'] = ($sid && $d['session_id'] === $sid) || (!$sid && $dk !== '' && $d['dkey'] === $dk) ? 1 : 0; unset($d['dkey'], $d['session_id'], $d['user_id']); } unset($d);
  $p = reachPlan(); $dr = reachCfg()['drill'];
  out(['devices' => $ds, 'lvl' => reachPerson($ds), 'drill_next' => $p['drill_next'] && (!$dr['grp'] || array_intersect($dr['grp'], userGrps($uid))) ? $p['drill_next'] : null]);
 case 'reach': // Verwaltung → Personen → «Erreichbarkeit»: Personen mit Geräten und Ampel, Gruppen zum Filtern, Einstellung und Planung
  need('reach');
  $ds = reachDevs(); $by = []; foreach ($ds as $d) { $u = $d['user_id']; unset($d['dkey'], $d['session_id']); $by[$u][] = $d; }
  $gm = []; foreach ($db->query("SELECT m.user_id,m.group_id FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id WHERE g.active=1")->fetchAll() as $x) $gm[(int)$x['user_id']][] = (int)$x['group_id'];
  $ab = absentIds(); $ppl = [];
  foreach ($db->query("SELECT id,name FROM users WHERE active=1 ORDER BY name")->fetchAll() as $u) { $id = (int)$u['id']; $dv = $by[$id] ?? [];
    $ppl[] = ['id' => $id, 'name' => $u['name'], 'lvl' => reachPerson($dv), 'devices' => $dv, 'groups' => $gm[$id] ?? [], 'absent' => in_array($id, $ab, true) ? 1 : 0]; }
  $gs = array_map(fn($g) => ints($g, ['id']), $db->query("SELECT id,name,color FROM inc_groups WHERE active=1 ORDER BY pos,name")->fetchAll());
  out(['cfg' => reachCfg(), 'plan' => reachPlan(), 'people' => $ppl, 'groups' => $gs, 'fcm' => fcmOk() ? 1 : 0, 'push' => pushOk() ? 1 : 0, 'levels' => array_map(fn($k) => [$k, ALARM_LEVELS[$k][0]], TEST_ALARM_LVL)]);
 case 'reach/ping': // stillen Test sofort senden
  need('reach'); if (!fcmOk()) fail('Push für die App ist auf diesem Server nicht eingerichtet');
  $n = reachPing(); setSetting('reach_ping_next', (string)($now + reachCfg()['days'] * 86400)); out(['ok' => 1, 'n' => $n]);
 case 'reach/drill': // Probealarm sofort auslösen (mit der eingestellten Stufe und den Gruppen)
  need('reach'); $n = reachDrill(); out(['ok' => 1, 'n' => $n]);
 }
 fail('Unbekannte Route', 404);
}
