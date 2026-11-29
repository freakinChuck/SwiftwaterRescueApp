<?php
/* Test der Totmann-Funktion (Issue #242), mit SQLite im Speicher.
   php scripts/tests/dman.php
   Die Funktionen werden aus web/api/dman.php gelesen, nicht kopiert; Server-Funktionen ausserhalb (Log, Push, Notruf, Wasserzeit) sind unten nachgebildet. */
$src = file_get_contents(__DIR__ . '/../../web/api/dman.php');
// oberste Ebene zerlegen: «function name …{…}» und «const NAME = …;» (alle)
$t = token_get_all($src); $n = count($t); $code = '';
for ($i = 0, $d = 0; $i < $n; $i++) { $x = $t[$i]; $s = is_array($x) ? $x[1] : $x;
  if ($d === 0 && is_array($x) && ($x[0] === T_FUNCTION || $x[0] === T_CONST)) { $buf = ''; $dd = 0;
    for ($k = $i; $k < $n; $k++) { $y = $t[$k]; $ys = is_array($y) ? $y[1] : $y; $buf .= $ys;
      if ((!is_array($y) && in_array($ys, ['{', '[', '('], true)) || (is_array($y) && in_array($y[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $dd++;
      elseif (!is_array($y) && in_array($ys, ['}', ']', ')'], true)) { $dd--; if ($dd === 0 && $x[0] === T_FUNCTION && $ys === '}') break; }
      elseif (!is_array($y) && $ys === ';' && $dd === 0 && $x[0] === T_CONST) break; }
    $code .= $buf . "\n"; $i = $k; continue; }
  if ((!is_array($x) && $s === '{') || (is_array($x) && in_array($x[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $d++; elseif (!is_array($x) && $s === '}') $d--; }

// nachgebildete Server-Funktionen
$db = new PDO('sqlite::memory:'); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE incidents(id INTEGER PRIMARY KEY, dm_chk INT NULL)");
$db->exec("CREATE TABLE participants(id INTEGER PRIMARY KEY, incident_id INT, user_id INT, mode TEXT, role_id INT NULL, left_at INT NULL, lat REAL NULL, lon REAL NULL, loc_at INT NULL,
  dm_lat REAL NULL, dm_lon REAL NULL, dm_at INT NULL, dm_on INT NULL)");
$db->exec("CREATE TABLE dman(id INTEGER PRIMARY KEY AUTOINCREMENT, incident_id INT, user_id INT, kind TEXT, at INT, lat REAL NULL, lon REAL NULL, loc_at INT NULL, esc_at INT NULL, sos_id INT NULL, ended_at INT NULL, ended_by INT NULL, end_why TEXT NULL)");
$db->exec("CREATE TABLE sos(id INTEGER PRIMARY KEY AUTOINCREMENT, incident_id INT, user_id INT, at INT, lat REAL NULL, lon REAL NULL, loc_at INT NULL, ack_by INT NULL, ack_at INT NULL, ended_at INT NULL, ended_by INT NULL)");
$now = 1764400000; $uid = 1; $LOG = []; $PUSH = []; $CFG = ''; $WATER = []; $FEAT = ['dman' => 1, 'sos' => 1, 'wtime' => 1];
const ALARM_LEVELS = ['crit' => ['Kritisch'], 'high' => ['Hoch'], 'normal' => ['Normal'], 'low' => ['Niedrig'], 'none' => ['Keine']];
const SEC_CATS = [];
function setting($k, $d) { global $CFG; return $k === 'dman' ? $CFG : $d; }
function feature($inc, $f) { global $FEAT; return !empty($FEAT[$f]); }
function hav($a, $b, $c, $d) { $p1 = deg2rad($a); $p2 = deg2rad($c); $x = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($d - $b) / 2) ** 2; return 6371000 * 2 * atan2(sqrt($x), sqrt(1 - $x)); }
function logev($id, $u, $k, $t) { global $LOG; $LOG[] = [$k, $u, $t]; }
function pushTo($to, $p) { global $PUSH; $PUSH[] = [array_values($to), $p]; }
function pushLvl($l) { return ['lvl' => $l]; }
function alog(...$a) {}
function modeShares($m) { return $m !== 'noloc'; }
function wtRunning($pid) { global $WATER; return in_array((int)$pid, $WATER, true) ? ['id' => 1] : null; }
function sosUname($u) { return [1 => 'Leitung', 7 => 'Anna', 8 => 'Beat', 9 => 'Cla'][(int)$u] ?? null; }
function sosLeadIds($inc) { return [1]; }
function sosActive($id) { global $db; return $db->query("SELECT * FROM sos WHERE incident_id=" . (int)$id . " AND ended_at IS NULL")->fetchAll(); }
function sosRow($id) { global $db; return $db->query("SELECT * FROM sos WHERE id=" . (int)$id)->fetch(); }
function sosRecipients($inc, $r) { return [1, 8]; }
function sosPush($inc, $r) { global $PUSH; $PUSH[] = [[1, 8], ['t' => 'SOS', 'tag' => 'x:' . $r['id']]]; }
function canManage($inc) { global $uid; return $uid === 1; }
function part($id, $u = null) { global $db, $uid; return $db->query("SELECT * FROM participants WHERE incident_id=" . (int)$id . " AND user_id=" . (int)($u ?? $uid))->fetch(); }
function ints($r, $ks) { foreach ($ks as $k) if (isset($r[$k])) $r[$k] = (int)$r[$k]; return $r; }
function fail($m) { throw new Exception($m); }
eval($code);

$fail = 0; function ok($c, $m) { global $fail; echo ($c ? 'ok   ' : 'FEHLER ') . $m . "\n"; if (!$c) $fail++; }
$inc = ['id' => 1];
// Rolle 3 = Swimmer (überwacht), Rolle 4 = Sicherungsposten (nicht); 7 = Swimmer, 8 = Sicherungsposten, 9 = Einrückoption ohne Rolle, im Wasser
$CFG = json_encode(['roles' => [3], 'still_min' => 5, 'reply_s' => 60, 'sos_s' => 60, 'lost_min' => 5]);
$db->exec("INSERT INTO incidents(id) VALUES(1)");
$db->exec("INSERT INTO participants(id,incident_id,user_id,mode,role_id) VALUES(1,1,1,'go',NULL),(2,1,7,'go',3),(3,1,8,'go',4),(4,1,9,'go',NULL)");
$P = fn($u) => part(1, $u);
$loc = function ($u, $la, $lo, $in = []) { global $db, $now, $inc; $p = part(1, $u);
  $db->prepare("UPDATE participants SET lat=?,lon=?,loc_at=? WHERE id=?")->execute([$la, $lo, $now, (int)$p['id']]); dmLoc($inc, $p, $la, $lo, $in); };
$tick = function ($s, $mv = []) use ($loc) { global $now, $inc; // alle 15 s melden 7 und 8 ihren Standort (ohne Bewegung), dann prüfen
  for ($k = 0; $k < $s; $k += 15) { $now += 15; foreach ([7 => 47.48, 8 => 47.49] as $u => $la) $loc($u, $la + ($mv[$u] ?? 0) * $k / 1e5, 8.21, []); dmCheck($inc); } };
$open = fn($u) => dmOpen(1, $u)[0] ?? null;

// 1. erste Meldung setzt den Anker; 4 min still: noch nichts; 9 ohne Rolle und nicht im Wasser: nicht überwacht
$tick(240); ok(!$open(7) && !$open(8) && !$PUSH, '4 min still: keine Rückfrage');
ok(dmWhy($inc, $P(7)) === 'Spezialrolle' && dmWhy($inc, $P(8)) === null && dmWhy($inc, $P(9)) === null, 'überwacht: nur der Swimmer');
// 2. nach 5 min: Rückfrage an 7, nicht an den Sicherungsposten 8
$tick(75); $r = $open(7); ok($r && $r['kind'] === 'still' && !$open(8), 'nach 5 min: Rückfrage an den Swimmer, nicht an den Posten');
ok(count($PUSH) === 1 && $PUSH[0][0] === [7] && $PUSH[0][1]['t'] === 'Alles in Ordnung?' && $PUSH[0][1]['lvl'] === 'high' && $PUSH[0][1]['tag'] === 'd:' . $r['id'], 'Push «Alles in Ordnung?» an die Person, Stufe hoch');
$uid = 7; [$s, $al] = dmState($inc); ok(count($s['list']) === 1 && $s['list'][0]['mine'] === 1 && $s['watch'] === 1 && $al[0]['tag'] === 'd:' . $r['id'], 'incident/state: eigene Rückfrage und Meldung d:<id>');
$uid = 8; [$s] = dmState($inc); ok(!$s['list'] && $s['watch'] === 0, 'andere Einsatzkraft sieht nichts');
// 3. ohne Antwort nach 60 s: Einsatzleitung
$PUSH = []; $tick(60); $r = $open(7); ok($r && $r['esc_at'] !== null, 'nach 60 s ohne Antwort: an die Einsatzleitung gemeldet');
ok(count($PUSH) === 1 && $PUSH[0][0] === [1] && $PUSH[0][1]['tag'] === 'd:' . $r['id'] . ':e', 'Push an die Einsatzleitung (d:<id>:e)');
$uid = 1; [$s, $al] = dmState($inc); ok(count($s['list']) === 1 && $s['list'][0]['esc'] === 1 && $s['list'][0]['lat'] !== null && $al[0]['tag'] === 'd:' . $r['id'] . ':e', 'Einsatzleitung sieht die Meldung mit Standort');
// 4. weitere 60 s: automatischer Notruf, Totmann-Meldung endet
$PUSH = []; $tick(60); $sos = sosActive(1); ok(count($sos) === 1 && (int)$sos[0]['user_id'] === 7 && !$open(7), 'nach weiteren 60 s: Notruf für die Person, Totmann-Meldung beendet');
ok((int)$db->query("SELECT sos_id FROM dman WHERE user_id=7")->fetchColumn() === (int)$sos[0]['id'] && in_array('x:' . $sos[0]['id'], array_column(array_column($PUSH, 1), 'tag'), true), 'sos_id gesetzt, Notruf-Push');
$tick(400); ok(!$open(7), 'solange der Notruf läuft: keine weitere Rückfrage');
// 5. Bewegung beendet eine Rückfrage, OK auch; danach beginnt der Stillstand neu
$db->exec("UPDATE sos SET ended_at=$now"); $now += 400; $db->exec("UPDATE participants SET dm_at=$now WHERE user_id=7"); $tick(315); ok($open(7) !== null, 'neue Rückfrage nach erneutem Stillstand');
$loc(7, 47.4810, 8.21); ok(!$open(7) && end($LOG)[2] === 'bewegt sich wieder (Totmann)', 'Bewegung über 20 m beendet die Rückfrage');
$tick(315); ok($open(7) !== null, 'wieder still: Rückfrage');
$uid = 7; $in = []; foreach (dmOpen(1, 7) as $x) dmEnd($inc, $x, 7, 'ok'); ok(!$open(7) && end($LOG)[2] === 'meldet sich: alles in Ordnung (Totmann)', 'OK beendet die Rückfrage');
$tick(240); ok(!$open(7), 'nach OK beginnt der Stillstand neu (4 min: nichts)');
// 6. Bewegungssensor: mv=1 setzt den Anker zurück
$now += 60; $loc(7, 47.4810, 8.21, ['mv' => 1]); $tick(240); ok(!$open(7), 'Bewegungssensor (mv) zählt als Bewegung');
// 7. ungenaue Position: Sprung innerhalb der Genauigkeit zählt nicht als Bewegung
$p = $P(7); $at = $p['dm_at']; $now += 15; $loc(7, (float)$p['dm_lat'] + 0.0003, 8.21, ['acc' => 60]); ok((int)$P(7)['dm_at'] === (int)$at, 'Sprung von 33 m bei 60 m Genauigkeit: keine Bewegung');
// 8. kein Kontakt: 9 geht ins Wasser (Wasserzeit läuft), meldet sich einmal und dann nicht mehr
foreach (dmOpen(1) as $x) dmEnd($inc, $x, 1, 'lead'); $PUSH = []; $WATER = [4]; $loc(9, 47.47, 8.21); dmCheck($inc);
ok(dmWhy($inc, $P(9)) === 'im Wasser', 'laufende Wasserzeit: überwacht');
for ($k = 0; $k < 22; $k++) { $now += 15; dmCheck($inc); }
$r = $open(9); ok($r && $r['kind'] === 'lost', 'ohne Meldung seit 5 min: «Kein Kontakt»');
$pl = array_values(array_filter($PUSH, fn($x) => ($x[1]['tag'] ?? '') === 'd:' . $r['id'] . ':l'));
ok(count($pl) === 1 && $pl[0][0] === [1] && $pl[0][1]['lvl'] === 'normal', 'mildere Meldung an die Einsatzleitung, keine Rückfrage an die Person');
$now += 120; dmCheck($inc); ok(!(int)$db->query("SELECT COUNT(*) FROM sos WHERE user_id=9")->fetchColumn(), 'kein Kontakt: kein Notruf');
$PUSH = []; $loc(9, 47.47, 8.21); ok(!$open(9) && $PUSH && $PUSH[0][1]['t'] === 'Totmann beendet', 'neue Meldung beendet «Kein Kontakt», Einsatzleitung wird informiert');
// 9. Wasserzeit endet: nicht mehr überwacht, offene Meldung endet still
$tick(315); $WATER = []; $now += 15; dmCheck($inc); ok(dmWhy($inc, $P(9)) === null && !$open(9), 'nach der Wasserzeit nicht mehr überwacht');
// 10. Einrückoption ohne Standort: nie überwacht, auch mit gewählter Rolle
$db->exec("UPDATE participants SET mode='noloc' WHERE user_id=7"); ok(dmWhy($inc, $P(7)) === null, 'Einrückoption ohne Standort: nicht überwacht');
// 11. Einstellung
$c = dmIn(['roles' => ['3', 'x', 5], 'modes' => ['go', 7], 'still_min' => 999, 'reply_s' => 1, 'lost_lvl' => 'egal']);
ok($c['roles'] === [3, 5] && $c['modes'] === ['go'] && $c['still_min'] === 60 && $c['reply_s'] === 15 && $c['lost_lvl'] === 'normal' && $c['water'] === 1, 'dmIn: Werte begrenzt und geprüft');

echo $fail ? "\n$fail Fehler\n" : "\nAlle Tests bestanden\n"; exit($fail ? 1 : 0);
