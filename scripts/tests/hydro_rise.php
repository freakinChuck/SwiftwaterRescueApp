<?php
/* Test der Warnung bei steigendem Pegel oder Abfluss (Issue #246), mit SQLite im Speicher und erfundenen Messwerten.
   php scripts/tests/hydro_rise.php
   Die Funktionen werden aus web/api/hydro.php gelesen, nicht kopiert; Server-Funktionen ausserhalb (Log, Push, Einstellungen) sind unten nachgebildet. */
$src = file_get_contents(__DIR__ . '/../../web/api/hydro.php');
$want = ['HYDRO_NUM', 'HYDRO_DEFAULT', 'HYDRO_BOOL', 'HYDRO_SOURCES', 'HYDRO_W_S', 'HYDRO_W_KEEP', 'HYDRO_W_SHOW', 'HYDRO_UP_N', 'HYDRO_W_MINQ', 'hydroCfg', 'hydroIn', 'hydroName', 'hydroNum',
  'hydroRefs', 'hydroLv', 'hydroUp', 'hydroSurge', 'hydroRise', 'hydroSince', 'hydroWatch', 'hydroWatchState'];
// oberste Ebene zerlegen: «function name …{…}» und «const NAME = …;»
$t = token_get_all($src); $n = count($t); $code = '';
for ($i = 0, $d = 0; $i < $n; $i++) { $x = $t[$i]; $s = is_array($x) ? $x[1] : $x;
  if ($d === 0 && is_array($x) && ($x[0] === T_FUNCTION || $x[0] === T_CONST)) { $j = $i + 1; while (is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
    $name = is_array($t[$j]) ? $t[$j][1] : ''; $buf = ''; $dd = 0;
    for ($k = $i; $k < $n; $k++) { $y = $t[$k]; $ys = is_array($y) ? $y[1] : $y; $buf .= $ys;
      if ((!is_array($y) && in_array($ys, ['{', '[', '('], true)) || (is_array($y) && in_array($y[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $dd++;
      elseif (!is_array($y) && in_array($ys, ['}', ']', ')'], true)) { $dd--; if ($dd === 0 && $x[0] === T_FUNCTION && $ys === '}') break; }
      elseif (!is_array($y) && $ys === ';' && $dd === 0 && $x[0] === T_CONST) break; }
    if (in_array($name, $want, true)) $code .= $buf . "\n"; $i = $k; continue; }
  if ((!is_array($x) && $s === '{') || (is_array($x) && in_array($x[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $d++; elseif (!is_array($x) && $s === '}') $d--; }

// nachgebildete Server-Funktionen
$db = new PDO('sqlite::memory:'); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE incidents(id INTEGER PRIMARY KEY, lat REAL, lon REAL, ended_at INT NULL, kind_id INT, hydro_w TEXT NULL, hydro_s INT, hydro_wchk INT NULL)");
$db->exec("CREATE TABLE inc_hydro(id INTEGER PRIMARY KEY, incident_id INT, phase TEXT, station TEXT, name TEXT, water TEXT, flow REAL, height REAL, level REAL, danger INT, at INT)");
$db->exec("CREATE TABLE participants(incident_id INT, user_id INT, mode TEXT, left_at INT NULL)");
$now = 1764400000; $LOG = []; $PUSH = []; $CFG = ''; $LAT = []; $LOCS = []; $PROPS = []; $PLACES = [];
function setting($k, $d) { global $CFG; return $k === 'hydro' ? $CFG : $d; }
function feature($inc, $f) { return $f === 'hydro'; }
function hav($a, $b, $c, $d) { $p1 = deg2rad($a); $p2 = deg2rad($c); $x = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($d - $b) / 2) ** 2; return 6371000 * 2 * atan2(sqrt($x), sqrt(1 - $x)); }
function hydroLatest() { global $LAT; return [$LAT, []]; }
function hydroLocs() { global $LOCS; return $LOCS; }
function logev($id, $u, $k, $t) { global $LOG; $LOG[] = $t; }
function pushTo($to, $p) { global $PUSH; $PUSH[] = [$to, $p]; }
function pushLvl($l) { return ['stay' => $l === 'high' ? 1 : 0]; }
function alog(...$a) {}
function noteLvl($inc, $t) { return 'normal'; }
function exPlan($inc) { return null; }
function placeProps() { global $PROPS; return $PROPS; }
function placesOf($p) { global $PLACES; return $PLACES; }
function incPlaces($inc) { return placesOf(null); }
function fail($m) { throw new Exception($m); }
eval($code);

$fail = 0; function ok($c, $m) { global $fail; echo ($c ? 'ok   ' : 'FEHLER ') . $m . "\n"; if (!$c) $fail++; }
// Einsatz mit PLS bei Brugg, Teilnehmende 7 und 8, Station Aare Brugg zu Beginn 300 m³/s, Pegel 2.00 m, Stufe 1
$db->exec("INSERT INTO incidents(id,lat,lon,kind_id,hydro_s) VALUES(1,47.48,8.21,1,$now)");
$db->exec("INSERT INTO participants VALUES(1,7,'go',NULL),(1,8,'go',NULL),(1,9,'declined',NULL)");
$t0 = $now - 1800;
$db->exec("INSERT INTO inc_hydro(incident_id,phase,station,name,water,flow,level,danger,at) VALUES(1,'start','2016','Brugg','Aare',300,2.0,1,$t0)");
$LOCS = ['2016' => ['id' => '2016', 'name' => 'Brugg', 'water' => 'Aare', 'type' => 'river', 'lat' => 47.48, 'lon' => 8.20],
  '2029' => ['id' => '2029', 'name' => 'Brügg', 'water' => 'Aare', 'type' => 'river', 'lat' => 47.12, 'lon' => 7.28],          // flussaufwärts, aber zu weit (≈ 80 km)
  '2135' => ['id' => '2135', 'name' => 'Murgenthal', 'water' => 'Aare', 'type' => 'river', 'lat' => 47.27, 'lon' => 7.83],      // flussaufwärts ≈ 36 km
  '2063' => ['id' => '2063', 'name' => 'Aarau', 'water' => 'Aare', 'type' => 'river', 'lat' => 47.39, 'lon' => 8.04],           // flussaufwärts ≈ 16 km
  '2205' => ['id' => '2205', 'name' => 'Untersiggenthal', 'water' => 'Aare', 'type' => 'river', 'lat' => 47.50, 'lon' => 8.25], // flussabwärts (mehr Abfluss)
  '2018' => ['id' => '2018', 'name' => 'Mellingen', 'water' => 'Reuss', 'type' => 'river', 'lat' => 47.42, 'lon' => 8.27]];     // anderes Gewässer
$set = function ($at, $q, $lv, $g = 1, $up = 250) { global $LAT; $LAT = ['2016' => ['flow' => $q, 'level' => $lv, 'danger' => $g, 'at' => $at], '2063' => ['flow' => $up, 'level' => 1.5, 'at' => $at],
  '2135' => ['flow' => 240, 'level' => 1.2, 'at' => $at], '2029' => ['flow' => 200, 'at' => $at], '2205' => ['flow' => 500, 'at' => $at], '2018' => ['flow' => 100, 'at' => $at]]; };
$run = function ($dt) { global $now; $now += $dt; hydroWatch(1); };
$st = fn() => hydroWatchState($GLOBALS['db']->query("SELECT * FROM incidents WHERE id=1")->fetch());

// 1. ruhig: keine Meldung; überwacht werden Brugg und Aarau (flussaufwärts im Umkreis 30 km), nicht Untersiggenthal, Mellingen, Brügg
$set($now - 300, 305, 2.02); $run(0);
$s = $st(); ok(!$LOG && !$PUSH, 'kleiner Anstieg: keine Meldung');
ok(array_column($s['st'], 'up', 'id') == ['2016' => 0, '2063' => 1], 'Stationen: Brugg beim PLS, Aarau flussaufwärts (' . implode(', ', array_column($s['st'], 'name')) . ')');

// 2. Schwall: Abfluss +25 % in 10 min → Meldung an die zwei Teilnehmenden, Stufe hoch
$set($now + 300, 380, 2.08); $run(600);
ok(count($PUSH) === 1 && $PUSH[0][0] === [7, 8] && $PUSH[0][1]['t'] === 'Abfluss steigt' && $PUSH[0][1]['stay'] === 1, 'Abfluss +25 %: Push «Abfluss steigt» an 7 und 8, Stufe hoch');
ok(isset($LOG[0]) && str_contains($LOG[0], 'Aare, Brugg 305 → 380 m³/s in 10 min (+25 %)'), 'Log: ' . ($LOG[0] ?? '–'));
$s = $st(); ok(count($s['warn']) === 1 && $s['warn'][0]['k'] === 'q' && count($s['alerts']) === 1, 'Warnung im Kopf des Menüs und in alerts');

// 3. gleich hoch: keine neue Meldung; der Pegel (+10 cm seit Beginn) meldet sich nicht, weil die Station Abfluss misst
$PUSH = []; $LOG = []; $set($now + 300, 385, 2.10); $run(300); ok(!$PUSH, 'Abfluss bleibt hoch: keine weitere Meldung');

// 4. weiterer Anstieg um mehr als 20 % seit der Meldung → erneut
$set($now + 300, 470, 2.30); $run(300); ok(count($PUSH) === 1 && str_contains($PUSH[0][1]['b'], '→ 470'), 'weiterer Anstieg um > 20 %: erneute Meldung (' . ($PUSH[0][1]['b'] ?? '–') . ')');

// 5. höhere Gefahrenstufe
$PUSH = []; $set($now + 300, 480, 2.32, 3); $run(300); ok(count($PUSH) === 1 && $PUSH[0][1]['t'] === 'Höhere Gefahrenstufe' && str_contains($PUSH[0][1]['b'], 'Gefahrenstufe 3 (zu Beginn 1)'), 'Gefahrenstufe 3: Meldung');
$PUSH = []; $set($now + 300, 480, 2.32, 3); $run(300); ok(!$PUSH, 'gleiche Stufe: keine weitere Meldung');

// 6. nur Pegel steigt (Station ohne Abfluss): +12 cm in 24 min
$db->exec("INSERT INTO incidents(id,lat,lon,kind_id,hydro_s) VALUES(2,47.48,8.21,1,$now)"); $db->exec("INSERT INTO participants VALUES(2,7,'go',NULL)");
$db->exec("INSERT INTO inc_hydro(incident_id,phase,station,name,water,flow,level,danger,at) VALUES(2,'start','9999','Steg','Bach',NULL,0.50,NULL,$now)");
$LOCS['9999'] = ['id' => '9999', 'name' => 'Steg', 'water' => 'Bach', 'type' => 'river', 'lat' => 47.48, 'lon' => 8.21];
$PUSH = []; $LAT['9999'] = ['level' => 0.55, 'at' => $now + 60]; $now += 300; hydroWatch(2);
$LAT['9999'] = ['level' => 0.67, 'at' => $now + 1200]; $now += 1200; hydroWatch(2);
ok(count($PUSH) === 1 && $PUSH[0][1]['t'] === 'Pegel steigt' && str_contains($PUSH[0][1]['b'], 'Bach, Steg +12 cm in 24 min'), 'Pegel +12 cm: ' . ($PUSH[0][1]['b'] ?? '–'));

// 7. Schwallbetrieb im Umkreis erscheint im Zustand und in der Meldung
$PROPS = [['id' => 5, 'effect' => 'surge'], ['id' => 6, 'effect' => 'stop']];
$PLACES = [['id' => 11, 'name' => 'KW Wildegg-Brugg', 'props' => [5], 'lat' => 47.43, 'lon' => 8.15, 'active' => 1], ['id' => 12, 'name' => 'Wehr weit weg', 'props' => [5], 'lat' => 46.9, 'lon' => 7.4, 'active' => 1],
  ['id' => 13, 'name' => 'Sperre', 'props' => [6], 'lat' => 47.48, 'lon' => 8.21, 'active' => 1]];
$s = $st(); ok(array_column($s['surge'], 'name') === ['KW Wildegg-Brugg'], 'Schwallbetrieb im Umkreis: nur KW Wildegg-Brugg');
$PUSH = []; $LAT['9999'] = ['level' => 0.80, 'at' => $now + 300]; $now += 300; hydroWatch(2); ok(count($PUSH) === 1 && str_contains($PUSH[0][1]['b'], 'Schwallbetrieb im Umkreis: «KW Wildegg-Brugg»'), 'Meldung nennt den Schwallbetrieb');

// 8. ausgeschaltet: keine Prüfung, keine Warnungen im Zustand
$CFG = json_encode(['rise' => 0]); $PUSH = []; $LAT['9999'] = ['level' => 1.5, 'at' => $now + 300]; $now += 300; hydroWatch(2);
ok(!$PUSH && !$st()['warn'] && !$st()['on'], 'Einstellung aus: keine Meldung, keine Warnung');
// 9. Einstellung: fehlende Werte bleiben, Bereich wird geprüft
$CFG = ''; $c = hydroIn(['rise_pct' => 30, 'radius_km' => 15, 'n' => 3]); ok($c['rise_pct'] === 30 && $c['rise_cm'] === 10 && $c['rise'] === 1, 'hydroIn: fehlende Werte aus der bisherigen Einstellung');
try { hydroIn(['rise_pct' => 1]); ok(false, 'hydroIn: 1 % abgelehnt'); } catch (Exception $e) { ok(true, 'hydroIn: 1 % abgelehnt'); }

echo $fail ? "\n$fail Fehler\n" : "\nAlle Tests bestanden\n"; exit($fail ? 1 : 0);
