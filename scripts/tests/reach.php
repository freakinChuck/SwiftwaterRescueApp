<?php
/* Test der Erreichbarkeit und des Probealarms (Issue #308): Einstellung, Planung (auch über die Umstellung der Sommerzeit) und Ampel.
   php scripts/tests/reach.php
   Die Funktionen werden aus web/api/reach.php gelesen, nicht kopiert; Server-Funktionen ausserhalb sind unten nachgebildet. */
$src = file_get_contents(__DIR__ . '/../../web/api/reach.php');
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

$now = 0; $CFG = ''; $APPMIN = '';
const TEST_ALARM_LVL = ['crit', 'high', 'normal', 'low'];
function setting($k, $d) { global $CFG; return $k === 'reach' ? $CFG : $d; }
function appMin() { global $APPMIN; return $APPMIN; }
function verCmp($a, $b) { return version_compare($a, $b); }
eval($code);

$fail = 0; $ok = function ($c, $m) use (&$fail) { if (!$c) { $fail++; echo "FEHLER: $m\n"; } };
$zh = new DateTimeZone(REACH_TZ); $ts = fn($s) => (new DateTime($s, $zh))->getTimestamp(); $fmt = fn($t) => (new DateTime('@' . $t))->setTimezone($zh)->format('Y-m-d H:i D');

// Einstellung: Standard, Grenzen, ungültige Werte
$c = reachIn(null); $ok($c == REACH_DEFAULT, 'Standard');
$c = reachIn(['days' => 99, 'drill' => ['on' => 1, 'wd' => 9, 'hm' => '25:00', 'weeks' => 3, 'nth' => 5, 'lvl' => 'none', 'grp' => ['2', 0, -1, 2, 'x']]]);
$ok($c['drill']['nth'] === 1 && reachIn(['drill' => ['weeks' => 0, 'nth' => -1]])['drill']['weeks'] === 0 && reachIn(['drill' => ['nth' => -1]])['drill']['nth'] === -1, 'monatlich und letzter');
$ok($c['days'] === 30, 'Grenzen Tage'); $ok($c['drill']['wd'] === 7 && $c['drill']['hm'] === '10:00' && $c['drill']['weeks'] === 4 && $c['drill']['lvl'] === 'normal', 'ungültiger Probealarm');
$ok($c['drill']['grp'] === [2], 'Gruppen');

// Planung: nächster Termin
$dr = ['wd' => 2, 'hm' => '19:30', 'weeks' => 2];
$ok($fmt(reachDrillNext($dr, $ts('2026-12-07 08:00'))) === '2026-12-08 19:30 Tue', 'nächster Dienstag');
$ok($fmt(reachDrillNext($dr, $ts('2026-12-08 19:30'))) === '2026-12-15 19:30 Tue', 'genau fällig: eine Woche später');
$ok($fmt(reachDrillNext($dr, $ts('2026-12-08 12:00'))) === '2026-12-08 19:30 Tue', 'gleicher Tag, später');
// nach einem Probealarm: weeks Wochen später, gleiche Ortszeit über die Sommerzeit (29.03.2027)
$now = $ts('2027-03-23 19:31'); $ok($fmt(reachDrillAfter($dr, $ts('2027-03-23 19:30'))) === '2027-04-06 19:30 Tue', 'über die Sommerzeit');
// lange niemand da: nächster Termin in der Zukunft
$now = $ts('2027-05-01 10:00'); $ok(reachDrillAfter($dr, $ts('2027-03-23 19:30')) > $now, 'verpasste Termine überspringen');

// monatlich: erster Samstag, letzter Freitag
$m1 = ['wd' => 6, 'hm' => '10:00', 'weeks' => 0, 'nth' => 1]; $ml = ['wd' => 5, 'hm' => '18:00', 'weeks' => 0, 'nth' => -1];
$ok($fmt(reachDrillNext($m1, $ts('2026-12-01 08:00'))) === '2026-12-05 10:00 Sat', 'erster Samstag im Dezember');
$ok($fmt(reachDrillNext($m1, $ts('2026-12-05 10:00'))) === '2027-01-02 10:00 Sat', 'danach erster Samstag im Januar');
$ok($fmt(reachDrillNext($ml, $ts('2027-02-01 08:00'))) === '2027-02-26 18:00 Fri', 'letzter Freitag im Februar');
$ok($fmt(reachDrillNext(['wd' => 1, 'hm' => '19:00', 'weeks' => 0, 'nth' => 4], $ts('2027-03-01 08:00'))) === '2027-03-22 19:00 Mon', 'vierter Montag');
$now = $ts('2027-01-02 10:01'); $ok($fmt(reachDrillAfter($m1, $ts('2027-01-02 10:00'))) === '2027-02-06 10:00 Sat', 'nach dem Probealarm: nächster Monat');
$now = $ts('2027-03-30 12:00'); $ok($fmt(reachDrillAfter($ml, $ts('2027-02-26 18:00'))) === '2027-04-30 18:00 Fri', 'verpasster Monat übersprungen');

// Ampel
$now = 1800000000; $dev = fn($o) => $o + ['kind' => 'android', 'st' => '{}', 'np' => 1, 'seen' => $now - 60, 'ping_at' => null, 'ack_at' => null, 'app_ver' => null];
$ok(reachEval($dev([]))[0] === 'ok', 'Android in Ordnung');
$ok(reachEval($dev(['np' => 0]))[0] === 'bad', 'ohne Push rot');
$ok(reachEval($dev(['np' => 0, 'st' => '{"svc":1}']))[0] === 'warn', 'ohne Push mit Dienst gelb');
$ok(reachEval($dev(['ping_at' => $now - 3600]))[0] === 'ok', 'Test läuft');
$ok(reachEval($dev(['ping_at' => $now - 2 * 86400]))[0] === 'bad', 'Test nicht quittiert (Android)');
$ok(reachEval($dev(['kind' => 'ios', 'ping_at' => $now - 2 * 86400]))[0] === 'warn', 'Test nicht quittiert (iOS)');
$ok(reachEval($dev(['ping_at' => $now - 2 * 86400, 'ack_at' => $now - 86400]))[0] === 'ok', 'Test quittiert');
$ok(reachEval($dev(['seen' => $now - 90 * 86400]))[0] === 'ok', 'lange nicht geöffnet zählt nicht');
$ok(reachEval($dev(['st' => '{"bat":0,"crit":0}']))[0] === 'warn', 'Akku und «Nicht stören»');
$ok(reachEval($dev(['st' => '{"notif":0}']))[0] === 'bad', 'Benachrichtigungen aus');
$APPMIN = '1.2.0'; $ok(reachEval($dev(['app_ver' => '1.1.0+5']))[0] === 'warn', 'App veraltet'); $APPMIN = '';
$ok(reachPerson([]) === 'bad' && reachPerson([['lvl' => 'bad'], ['lvl' => 'ok']]) === 'ok' && reachPerson([['lvl' => 'bad'], ['lvl' => 'warn']]) === 'warn', 'Person: bestes Gerät');

echo $fail ? "$fail Fehler\n" : "Alle Tests bestanden\n"; exit($fail ? 1 : 0);
