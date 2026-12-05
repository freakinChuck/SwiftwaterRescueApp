<?php
/* ---------- Erreichbarkeit der Geräte und Probealarm (Issue #308) ----------
 Eingebunden von index.php nach den Fotos. Probleme mit der Alarmierung sollen vor dem Ernstfall auffallen.
 Gerätezustand (nur die nativen Apps, Entscheid AG: Browser werden nicht verfolgt): Die App meldet beim Start und bei der Rückkehr (höchstens alle REACH_REP_S, sofort bei
   Änderungen) über reach/report mit ihrer Gerätesitzung ($sid, dkey 's:<Sitzung>'): notif (Benachrichtigungen erlaubt), crit (iOS kritische Hinweise bzw. Android «Nicht stören»
   umgehen), loc (Standort 0 keine, 1 bei Nutzung, 2 immer), bat (Android von der Akku-Optimierung ausgenommen), svc (Android «Immer im Hintergrund abfragen»), push_at (letzter
   empfangener Push). Meldungen ohne Gerätesitzung (Browser) werden ignoriert. Push gilt nur, was der Server selbst hat: push_native der Sitzung.
 Stiller Test (nur native Apps): alle REACH_CFG.days Tage ein Daten-Push ohne Anzeige an jede App, die schon berichtet hat (ältere Apps würden eine leere Meldung zeigen);
   die App quittiert mit reach/report ack = ping. Ohne Quittung nach REACH_ACK_S: Android rot, iOS gelb (iOS drosselt stille Pushes und stellt sie nicht immer zu).
   Partnerorganisationen (Issue #60): einmal am Tag (REACH_FED_S, Einstellung fed) ein signierter Aufruf fed/hello an jeden aktiven Partner mit Schlüssel (reachFed);
   Ergebnis in fed_partners.chk (JSON at, ok, ms, err, code, mapped, ver). Ampel: rot ohne Verbindung (401 = Schlüssel oder Uhrzeit), gelb wenn der Partner keinen
   Einsatztyp von uns zugeordnet hat (mapped 0: unser Aufgebot käme dort nicht an), sonst grün.
 Probealarm (optional, REACH_CFG.drill): sichtbarer Testalarm (wie #218, users.test_alarm mit drill = 1) an alle aktiven Personen bzw. die gewählten Einsatzgruppen,
   ohne Abwesende, zur gewählten Zeit (REACH_TZ): weeks 1|2|4 = an einem Wochentag jede, jede zweite oder jede vierte Woche, weeks 0 = monatlich am nth (1–4, -1 = letzten)
   Wochentag des Monats. Ausgelassen, wenn ein scharfer Einsatz läuft oder
   die Fälligkeit mehr als REACH_LATE_S zurückliegt (dann hat niemand die API benutzt; nie mitten in der Nacht nachholen).
 Ohne Cron: Fälligkeit beim ersten angemeldeten API-Aufruf (reachDue), gesendet im Nachlauf; Sperrzeilen reach_ping_next, reach_drill_next und reach_fed_next in settings (reachLock).
 Tabelle reach_dev: dkey, kind android|ios, session_id, name, ver, st (JSON), seen, push_at, ping_at, ack_at.
 Routen: reach/report (Apps), me/reach (eigene Apps, «Meine Einsätze»), reach (Verwaltung, Recht reach), reach/ping, reach/drill und reach/fed (sofort, Recht reach).
 Einstellung reach (settings/save, Recht reach, reachIn). */

foreach ([
  "CREATE TABLE IF NOT EXISTS reach_dev(id $ai, user_id INT, dkey $tx, kind $tx, session_id INT NULL, name $tx NULL, ver $tx NULL, st TEXT NULL, seen BIGINT, push_at BIGINT NULL, ping_at BIGINT NULL, ack_at BIGINT NULL, created BIGINT)",
] as $s) $db->exec($s);
try { $db->exec("CREATE INDEX reach_dev_user ON reach_dev(user_id)"); } catch (Throwable $e) {}
try { $db->exec("ALTER TABLE fed_partners ADD COLUMN chk TEXT NULL"); } catch (Throwable $e) {} // letzter stiller Test des Partners

const REACH_TZ = 'Europe/Zurich';
const REACH_ACK_S = 24 * 3600; // ohne Quittung so lange nach dem stillen Test: nicht erreichbar
const REACH_LATE_S = 2 * 3600; // Probealarm höchstens so lange nach der Fälligkeit nachholen
const REACH_REP_S = 1800; // Geräte berichten höchstens so oft, ausser der Zustand hat sich geändert
const REACH_FED_S = 86400; // stiller Test der Partnerorganisationen
const REACH_LVL = ['ok' => 0, 'warn' => 1, 'bad' => 2];
const REACH_DEFAULT = ['ping' => 1, 'days' => 7, 'fed' => 1, 'drill' => ['on' => 0, 'wd' => 6, 'hm' => '10:00', 'weeks' => 4, 'nth' => 1, 'lvl' => 'normal', 'grp' => []]];
const REACH_WEEKS = [1, 2, 4, 0]; // 0 = monatlich
const REACH_NTH = [1, 2, 3, 4, -1]; // im Monat: erster … vierter, -1 = letzter

function reachIn($v) { $d = REACH_DEFAULT; $v = is_array($v) ? $v : []; $x = is_array($v['drill'] ?? null) ? $v['drill'] : [];
  $n = fn($a, $k, $lo, $hi, $df) => isset($a[$k]) && is_numeric($a[$k]) ? (int)max($lo, min($hi, (int)$a[$k])) : $df;
  return ['ping' => isset($v['ping']) ? (empty($v['ping']) ? 0 : 1) : $d['ping'], 'fed' => isset($v['fed']) ? (empty($v['fed']) ? 0 : 1) : $d['fed'], 'days' => $n($v, 'days', 1, 30, $d['days']),
    'drill' => ['on' => empty($x['on']) ? 0 : 1, 'wd' => $n($x, 'wd', 1, 7, $d['drill']['wd']), 'hm' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($x['hm'] ?? '')) ? $x['hm'] : $d['drill']['hm'],
      'weeks' => isset($x['weeks']) && in_array((int)$x['weeks'], REACH_WEEKS, true) ? (int)$x['weeks'] : $d['drill']['weeks'], 'nth' => isset($x['nth']) && in_array((int)$x['nth'], REACH_NTH, true) ? (int)$x['nth'] : $d['drill']['nth'], 'lvl' => in_array($x['lvl'] ?? '', TEST_ALARM_LVL, true) ? $x['lvl'] : $d['drill']['lvl'],
      'grp' => array_values(array_unique(array_filter(array_map('intval', is_array($x['grp'] ?? null) ? $x['grp'] : []), fn($g) => $g > 0)))]]; }
function reachCfg() { static $c = null; return $c ?? ($c = reachIn(json_decode((string)setting('reach', ''), true))); }
// Einstellung speichern (settings/save): Probealarm neu planen, wenn er sich geändert hat
function reachSave($v) { global $now; $old = reachCfg(); $c = reachIn(is_array($v) ? array_replace_recursive($old, $v) : null);
  if (isset($v['drill']['grp']) && is_array($v['drill']['grp'])) $c['drill']['grp'] = reachIn(['drill' => ['grp' => $v['drill']['grp']]])['drill']['grp']; // Liste ersetzen, nicht mischen
  setSetting('reach', json_encode($c));
  if ($c['drill'] != $old['drill']) setSetting('reach_drill_next', $c['drill']['on'] ? (string)reachDrillNext($c['drill'], $now) : '0');
  if ($c['ping'] && !$old['ping']) setSetting('reach_ping_next', (string)($now + 3600)); }
// Termin im Monat: nth-ter (-1 = letzter) Wochentag wd um hm, Ortszeit
function reachNth($y, $m, $dr) { $tz = new DateTimeZone(REACH_TZ); [$h, $mi] = array_map('intval', explode(':', $dr['hm']));
  $d = new DateTime(sprintf('%04d-%02d-01 12:00', $y, $m), $tz);
  if ($dr['nth'] > 0) { $d->modify('+' . (($dr['wd'] - (int)$d->format('N') + 7) % 7 + 7 * ($dr['nth'] - 1)) . ' day'); }
  else { $d->modify('last day of this month'); $d->modify('-' . (((int)$d->format('N') - $dr['wd'] + 7) % 7) . ' day'); }
  $d->setTime($h, $mi); return $d->getTimestamp(); }
// nächster Probealarm nach $from: wöchentlich am Wochentag wd (1 = Montag) um hm bzw. monatlich (weeks 0), Ortszeit
function reachDrillNext($dr, $from) { $tz = new DateTimeZone(REACH_TZ); [$h, $mi] = array_map('intval', explode(':', $dr['hm']));
  $d = (new DateTime('@' . $from))->setTimezone($tz);
  if (!$dr['weeks']) { [$y, $m] = [(int)$d->format('Y'), (int)$d->format('n')];
    for ($i = 0; $i < 3; $i++) { $t = reachNth($y, $m, $dr); if ($t > $from) return $t; if (++$m > 12) { $m = 1; $y++; } }
    return $t; }
  $d->setTime($h, $mi);
  $diff = ($dr['wd'] - (int)$d->format('N') + 7) % 7; if ($diff) $d->modify("+$diff day");
  if ($d->getTimestamp() <= $from) $d->modify('+7 day');
  return $d->getTimestamp(); }
// nach einem Probealarm: dieselbe Ortszeit weeks Wochen später (auch über die Umstellung der Sommerzeit)
function reachDrillAfter($dr, $due) { global $now; if (!$dr['weeks']) return reachDrillNext($dr, max($due, $now)); // monatlich
  $d = (new DateTime('@' . $due))->setTimezone(new DateTimeZone(REACH_TZ));
  do $d->modify('+' . $dr['weeks'] . ' week'); while ($d->getTimestamp() <= $now);
  return $d->getTimestamp(); }
// Sperrzeile: nur die Anfrage, die den Wert von $old auf $new setzt, führt aus
function reachLock($k, $old, $new) { global $db; $s = $db->prepare("UPDATE settings SET v=? WHERE k=? AND v=?"); $s->execute([(string)$new, $k, (string)$old]); return $s->rowCount() > 0; }

// Fällig? Wird bei jedem angemeldeten Aufruf geprüft (zwei Einstellungen lesen); gesendet wird im Nachlauf
function reachDue() { global $now; $c = reachCfg();
  if ($c['ping'] && fcmOk()) { $nx = (string)setting('reach_ping_next', '');
    if ($nx === '') setSetting('reach_ping_next', (string)($now + 3600)); // erste Prüfung eine Stunde nach der Einführung
    elseif ((int)$nx <= $now && reachLock('reach_ping_next', $nx, $now + $c['days'] * 86400)) after(function () { reachPing(); pushFlush(); }); }
  if ($c['fed'] && reachFedAny()) { $nx = (string)setting('reach_fed_next', '');
    if ($nx === '') setSetting('reach_fed_next', (string)($now + 600));
    elseif ((int)$nx <= $now && reachLock('reach_fed_next', $nx, $now + REACH_FED_S)) after(function () { reachFed(); }); }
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

// Partnerorganisationen (Issue #60): aktive mit Schlüssel
function reachFedAny() { global $db; static $r = null; try { return $r ??= (bool)$db->query("SELECT 1 FROM fed_partners WHERE active=1 AND secret<>'' LIMIT 1")->fetchColumn(); } catch (Throwable $e) { return false; } }
// stiller Test aller Partner (fed/hello, parallel); Rückgabe Anzahl erreichbar/geprüft
function reachFed() { global $db; $ps = array_filter(fedPartners(), fn($p) => $p['secret'] !== ''); if (!$ps) return [0, 0];
  $calls = []; foreach ($ps as $p) $calls[$p['id']] = [$p, 'fed/hello', []]; $t0 = microtime(true); $rs = fedMulti($calls); $ms = (int)round((microtime(true) - $t0) * 1000); $n = 0;
  foreach ($rs as $id => $r) { $d = $r['data'] ?? []; if ($r['ok']) $n++;
    $db->prepare("UPDATE fed_partners SET chk=? WHERE id=?")->execute([json_encode(['at' => time(), 'ok' => $r['ok'] ? 1 : 0, 'ms' => $ms, 'code' => $r['code'], 'err' => $r['ok'] ? null : mb_substr((string)$r['err'], 0, 200),
      'mapped' => $r['ok'] ? (int)($d['mapped'] ?? 0) : null, 'ver' => $r['ok'] ? mb_substr((string)($d['version'] ?? ''), 0, 40) : null], JSON_UNESCAPED_UNICODE), (int)$id]); }
  setSetting('reach_fed_last', (string)time());
  alog($n < count($rs) ? 'warn' : 'info', 'reach', 'Stiller Test der Partnerorganisationen', ['ok' => $n, 'partners' => count($rs)]);
  return [$n, count($rs)]; }
// Ampel je Partner aus dem letzten Test
function reachFedList() { global $db; $r = [];
  foreach ($db->query("SELECT id,name,url,secret,chk,last_ok FROM fed_partners WHERE active=1 ORDER BY name")->fetchAll() as $p) { $c = json_decode((string)$p['chk'], true); $w = [];
    if ($p['secret'] === '') $w[] = ['bad', 'Kein Schlüssel eingetragen'];
    elseif (!is_array($c)) $w[] = ['info', 'Noch nicht geprüft'];
    elseif (empty($c['ok'])) $w[] = ['bad', (int)($c['code'] ?? 0) === 401 ? 'Schlüssel abgelehnt oder Uhrzeit weicht ab' : 'Keine Verbindung'];
    elseif (!(int)($c['mapped'] ?? 0)) $w[] = ['warn', 'Beim Partner ist kein Einsatztyp von uns zugeordnet'];
    $l = 'ok'; foreach ($w as [$x]) if (isset(REACH_LVL[$x]) && REACH_LVL[$x] > REACH_LVL[$l]) $l = $x;
    $r[] = ['id' => (int)$p['id'], 'name' => $p['name'], 'url' => $p['url'], 'lvl' => is_array($c) || $p['secret'] === '' ? $l : 'warn', 'why' => $w, 'at' => is_array($c) ? (int)($c['at'] ?? 0) : null,
      'ms' => is_array($c) ? ($c['ms'] ?? null) : null, 'ver' => is_array($c) ? ($c['ver'] ?? null) : null, 'err' => is_array($c) ? ($c['err'] ?? null) : null, 'last_ok' => $p['last_ok'] === null ? null : (int)$p['last_ok']]; }
  return $r; }
// Geräte laden (alle aktiven Personen oder eine), verschwundene Sitzungen aufräumen
function reachDevs($only = null) { global $db, $now;
  $db->exec("DELETE FROM reach_dev WHERE session_id IS NOT NULL AND session_id NOT IN (SELECT id FROM sessions)");
  $s = $db->prepare("SELECT d.*, se.app_ver, se.device, (SELECT COUNT(*) FROM push_native n WHERE n.session_id=d.session_id) np
    FROM reach_dev d JOIN users u ON u.id=d.user_id JOIN sessions se ON se.id=d.session_id WHERE u.active=1" . ($only ? ' AND d.user_id=?' : '') . " ORDER BY d.seen DESC");
  $s->execute($only ? [(int)$only] : []); $r = [];
  foreach ($s->fetchAll() as $d) { $e = reachEval($d);
    $r[] = ['id' => (int)$d['id'], 'user_id' => (int)$d['user_id'], 'kind' => $d['kind'], 'name' => (string)($d['device'] ?: $d['name']), 'ver' => $d['app_ver'] ?: null,
      'session_id' => $d['session_id'] === null ? null : (int)$d['session_id'], 'dkey' => $d['dkey'], 'seen' => (int)$d['seen'], 'push_at' => $d['push_at'] === null ? null : (int)$d['push_at'],
      'ping_at' => $d['ping_at'] === null ? null : (int)$d['ping_at'], 'ack_at' => $d['ack_at'] === null ? null : (int)$d['ack_at'], 'lvl' => $e[0], 'why' => $e[1]]; }
  return $r; }
// Ampel eines Geräts: [ok|warn|bad, [[Stufe, Text], …]]
function reachEval($d) { global $now; $st = json_decode((string)$d['st'], true); $st = is_array($st) ? $st : []; $k = $d['kind']; $w = [];
  if (!(int)$d['np']) $w[] = !empty($st['svc']) ? ['warn', 'Kein Push, nur Abfrage im Hintergrund'] : ['bad', 'Nicht für Push angemeldet'];
  if (array_key_exists('notif', $st) && !$st['notif']) $w[] = ['bad', 'Benachrichtigungen nicht erlaubt'];
  $pa = (int)($d['ping_at'] ?? 0); $aa = (int)($d['ack_at'] ?? 0);
  if ($pa && $aa < $pa) $w[] = $now - $pa > REACH_ACK_S ? ($k === 'ios' ? ['warn', 'Stillen Test nicht quittiert (iOS stellt ihn nicht immer zu)'] : ['bad', 'Letzten stillen Test nicht erhalten']) : ['info', 'Stiller Test läuft'];
  if (array_key_exists('crit', $st) && $st['crit'] === 0) $w[] = ['warn', $k === 'ios' ? 'Kritische Hinweise nicht erlaubt' : '«Nicht stören» wird nicht umgangen'];
  if ($k === 'android' && array_key_exists('bat', $st) && $st['bat'] === 0) $w[] = ['warn', 'Akku-Optimierung nicht ausgenommen'];
  if (array_key_exists('loc', $st) && $st['loc'] === 0) $w[] = ['warn', 'Standort nicht erlaubt'];
  $am = appMin(); if ($am && !empty($d['app_ver']) && verCmp($d['app_ver'], $am) < 0) $w[] = ['warn', 'App veraltet'];
  $l = 'ok'; foreach ($w as [$x]) if (isset(REACH_LVL[$x]) && REACH_LVL[$x] > REACH_LVL[$l]) $l = $x;
  return [$l, $w]; }
// Ampel einer Person: die beste App zählt (eine erreichbare genügt); ohne App rot
function reachPerson($devs) { if (!$devs) return 'bad'; $b = 'bad'; foreach ($devs as $d) if (REACH_LVL[$d['lvl']] < REACH_LVL[$b]) $b = $d['lvl']; return $b; }
function reachPlan() { $c = reachCfg(); $dl = json_decode((string)setting('reach_drill_last', ''), true);
  return ['ping_next' => $c['ping'] && fcmOk() ? (int)setting('reach_ping_next', 0) ?: null : null, 'ping_last' => (int)setting('reach_ping_last', 0) ?: null,
    'drill_next' => $c['drill']['on'] ? (int)setting('reach_drill_next', 0) ?: null : null, 'fed_last' => (int)setting('reach_fed_last', 0) ?: null, 'fed_next' => $c['fed'] && reachFedAny() ? (int)setting('reach_fed_next', 0) ?: null : null, 'drill_last' => is_array($dl) ? ints($dl, ['at', 'n']) : null]; }

function reachRoute($route) { global $db, $in, $uid, $now, $sid;
 switch ($route) {
 default: return;
 case 'reach/report': // Zustand dieser App (nur mit Gerätesitzung; Browser werden nicht verfolgt); ack = Zeitpunkt des stillen Tests (quittiert ihn)
  if (!$sid) out(['ok' => 1, 'skip' => 1]);
  $st = []; $si = is_array($in['st'] ?? null) ? $in['st'] : [];
  foreach (['notif', 'crit', 'bat', 'svc'] as $k) if (array_key_exists($k, $si) && $si[$k] !== null) $st[$k] = empty($si[$k]) ? 0 : 1;
  if (isset($si['loc']) && is_numeric($si['loc'])) $st['loc'] = max(0, min(2, (int)$si['loc']));
  $pat = isset($in['push_at']) && is_numeric($in['push_at']) ? min($now, (int)$in['push_at']) : null;
  $s = $db->prepare("SELECT platform FROM sessions WHERE id=?"); $s->execute([$sid]); $pf = (string)$s->fetchColumn(); $s->closeCursor();
  $dk = 's:' . $sid; $kind = in_array($pf, ['android', 'ios'], true) ? $pf : (in_array($in['kind'] ?? '', ['android', 'ios'], true) ? $in['kind'] : 'android');
  $s = $db->prepare("SELECT id,ping_at,push_at FROM reach_dev WHERE user_id=? AND dkey=?"); $s->execute([$uid, $dk]); $old = $s->fetch(); $s->closeCursor();
  $j = json_encode((object)$st); $only = !isset($in['st']); // nur Quittung aus dem Hintergrund: Zustand und «zuletzt geöffnet» bleiben
  if ($old) { $ack = isset($in['ack']) && (int)$in['ack'] > 0 && (int)$in['ack'] === (int)$old['ping_at'];
    $pm = max((int)$old['push_at'], (int)$pat) ?: null;
    if ($only) $db->prepare("UPDATE reach_dev SET push_at=?" . ($ack ? ', ack_at=?' : '') . " WHERE id=?")->execute(array_merge([$pm], $ack ? [$now] : [], [(int)$old['id']]));
    else $db->prepare("UPDATE reach_dev SET kind=?, session_id=?, st=?, seen=?, push_at=?" . ($ack ? ', ack_at=?' : '') . " WHERE id=?")
      ->execute(array_merge([$kind, $sid, $j, $now, $pm], $ack ? [$now] : [], [(int)$old['id']]));
    if ($ack) alog('info', 'reach', 'Stiller Test quittiert', ['kind' => $kind]); }
  else $db->prepare("INSERT INTO reach_dev(user_id,dkey,kind,session_id,st,seen,push_at,created) VALUES(?,?,?,?,?,?,?,?)")->execute([$uid, $dk, $kind, $sid, $j, $now, $pat, $now]);
  out(['ok' => 1]);
 case 'me/reach': // eigene Apps mit Ampel (Meine Einsätze); cur = diese App
  $ds = reachDevs($uid);
  foreach ($ds as &$d) { $d['cur'] = $sid && $d['session_id'] === $sid ? 1 : 0; unset($d['dkey'], $d['session_id'], $d['user_id']); } unset($d);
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
  out(['cfg' => reachCfg(), 'plan' => reachPlan(), 'people' => $ppl, 'partners' => reachFedList(), 'groups' => $gs, 'fcm' => fcmOk() ? 1 : 0, 'push' => pushOk() ? 1 : 0, 'levels' => array_map(fn($k) => [$k, ALARM_LEVELS[$k][0]], TEST_ALARM_LVL)]);
 case 'reach/ping': // stillen Test sofort senden
  need('reach'); if (!fcmOk()) fail('Push für die App ist auf diesem Server nicht eingerichtet');
  $n = reachPing(); setSetting('reach_ping_next', (string)($now + reachCfg()['days'] * 86400)); out(['ok' => 1, 'n' => $n]);
 case 'reach/fed': // Partnerorganisationen sofort prüfen
  need('reach'); [$n, $t] = reachFed(); setSetting('reach_fed_next', (string)($now + REACH_FED_S)); out(['ok' => 1, 'n' => $n, 'of' => $t]);
 case 'reach/drill': // Probealarm sofort auslösen (mit der eingestellten Stufe und den Gruppen)
  need('reach'); $n = reachDrill(); out(['ok' => 1, 'n' => $n]);
 }
 fail('Unbekannte Route', 404);
}
