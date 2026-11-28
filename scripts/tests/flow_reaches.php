<?php
/* Test der Erkennung von Bauwerken und der vorgeschlagenen Abschnitte (Issue #281), ohne Datenbank.
   php scripts/tests/flow_reaches.php          feste Fälle
   php scripts/tests/flow_reaches.php --live   zusätzlich Emme, Aare, Reuss, Limmat von der BAFU-Datenplattform (Zusammenfassung)
   Die Funktionen werden aus web/api/flow.php gelesen, nicht kopiert. */
$src = file_get_contents(__DIR__ . '/../../web/api/flow.php');
$want = ['flowObjOf', 'flowReaches', 'flowSlope', 'flowSlopeAB', 'flowKm', 'flowNum', 'FLOW_KINDS', 'FLOW_OBJ_M', 'FLOW_STAU', 'FLOW_STAU_D', 'flowStauLen', 'FLOW_TOS_M', 'FLOW_SCHW_GAP', 'FLOW_SCHW_PAD', 'FLOW_MIN_M', 'BAFU_GQ'];
// oberste Ebene zerlegen: «function name …{…}» und «const NAME = …;» (mehrere je Zeile möglich)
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
function flowStations() { return []; }
eval($code);

$fail = 0; function ok($c, $m) { global $fail; echo ($c ? 'ok   ' : 'FEHLER ') . $m . "\n"; if (!$c) $fail++; }
$P = fn($g, $r, $h = null, $d = '2023-05-01') => ['gewissAddress' => $g, 'pointRole' => $r, 'height' => $h, 'surveyDate' => $d];

// 1. Art nur aus den Oberkanten, Unterkante allein nie Wehr
$o = flowObjOf([$P(1000, 'UK_Schwelle_Wehr_Blockrampe', 400), $P(1010, 'OK_Schwelle_erste_Abflusssektion', 401.5), $P(1010, 'OK_Schwelle_zweite_Abflusssektion', 405), $P(1020, 'Kolk', 399)]);
ok(count($o) === 1 && $o[0][1] === 'Schwelle' && $o[0][2] == 1.5, 'Schwelle mit UK_Schwelle_Wehr_Blockrampe bleibt Schwelle, Höhe aus der tiefsten Oberkante');
$o = flowObjOf([$P(5000, 'UK_Schwelle_Wehr_Blockrampe', 300)]); ok(count($o) === 1 && $o[0][1] === 'Schwelle', 'nur Unterkante = Schwelle, nicht Wehr');
$o = flowObjOf([$P(8741, 'OK_Wehr', 325.28), $P(8741, 'UK_Schwelle_Wehr_Blockrampe', 311.42), $P(8760, 'Fischpass', 320)]);
ok(count($o) === 1 && $o[0][1] === 'Wehr' && $o[0][2] == 13.86, 'OK_Wehr = Wehr mit Höhe 13.86 m');
$o = flowObjOf([$P(2000, 'OK_Blockrampe', 10), $P(2030, 'UK_Schw_We_Blo', 9), $P(3000, 'OK_Schwelle_1.', 20), $P(3000, 'Pfeiler', 30), $P(4000, 'OK_Bruecke_obere_Seite', 50)]);
ok(count($o) === 2 && $o[0][1] === 'Schwelle' && $o[1][1] === 'Blockrampe' && $o[1][2] == 1.0, 'Blockrampe und Schwelle, Brücken und Pfeiler zählen nicht, absteigend nach g');
$o = flowObjOf([$P(100, 'OK_Schwelle_erste_Abflusssektion', 10, '2013-09-01'), $P(100, 'OK_Schwelle_erste_Abflusssektion', 12, '2021-08-01'), $P(100, 'UK_Schwelle_Wehr_Blockrampe', 9)]);
ok($o[0][2] == 3.0, 'neuste Vermessung gilt');

// 2. Abschnitte: Längenprofil mit Gefälle 1 ‰, Breite 30 m, von km 20 bis km 0
$lp = []; for ($g = 0; $g <= 20000; $g += 200) $lp[] = [$g, 30.0, 400 + $g * 0.001];
$obj = []; for ($g = 18000; $g >= 12000; $g -= 500) $obj[] = [$g, 'Schwelle', 1.0]; // Schwellenstrecke km 18–12
$obj[] = [8000, 'Wehr', 5.0, 413.5]; // Wehr km 8, Krone 413.5: Sohle erreicht 413.5 − 2.5 = 411 bei km 11
$r = flowReaches(20000, 0, $lp, $obj, []); $k = array_map(fn($x) => $x['kind'], $r);
foreach ($r as $x) echo "     {$x['kind']}\t{$x['name']}\n";
ok($k[0] === 'frei' && $k[1] === 'schwellen' && $r[1]['a'] === 18150 && $r[1]['b'] === 11850, 'Schwellen ergeben eine Schwellenstrecke (km 18.15–11.85), keinen Stau');
ok(end($k) === 'frei', 'Rest nach Gefälle (1 ‰ = frei)');
$st = array_values(array_filter($r, fn($x) => $x['kind'] === 'stau'));
ok(count($st) === 1 && $st[0]['a'] === 11000 && $st[0]['b'] === 8000, 'Stau nur über die Staulänge oberhalb des Wehrs (km 11–8)');
ok(str_contains($st[0]['name'] ?? '', 'Stau oberhalb Wehr km 8.0'), 'Name nennt das Wehr');
$sw = array_values(array_filter($r, fn($x) => $x['kind'] === 'schwellen' && $x['a'] >= 18000));
ok($sw && str_contains($sw[0]['name'], '13 Schwellen'), 'Schwellenstrecke zählt ihre Bauwerke');
ok($r[0]['a'] === 20000 && end($r)['b'] === 0, 'lückenlos von oben bis unten');
$gap = true; for ($i = 1; $i < count($r); $i++) if ($r[$i]['a'] !== $r[$i - 1]['b']) $gap = false; ok($gap, 'keine Lücken zwischen den Abschnitten');
$tos = array_values(array_filter($r, fn($x) => $x['a'] === 8000)); ok($tos && $tos[0]['kind'] === 'schwellen', 'unterhalb des Wehrs Schwellenstrecke (Tosbecken)');
// Station hat Vorrang
$r = flowReaches(20000, 0, $lp, $obj, ['2001' => 9000]); $s = array_values(array_filter($r, fn($x) => $x['st'] === '2001'));
ok(count($s) === 1 && $s[0]['a'] === 9450 && $s[0]['b'] === 8550 && $s[0]['kind'] === 'stau', 'Station im Stau: eigener Abschnitt ±450 m, Art Stau');
// Stauraum wie oberhalb Zufikon: Sohle 5 km flach (Stau), danach 1 ‰; Krone 4.5 m über der flachen Sohle
$lz = []; for ($g = 0; $g <= 20000; $g += 200) $lz[] = [$g, 60.0, $g <= 5000 ? 375.0 + ($g % 400 ? 0.4 : -0.4) : 375 + ($g - 5000) * 0.001];
ok(flowStauLen($lz, 0, 10.0, 379.5) === 7000, 'Stau bis die Sohle Krone − 2.5 m erreicht (7 km), nicht Höhe ÷ flaches Gefälle (15 km)');
ok(flowStauLen([], 0, 4.0, 380.0) === 1000 && flowStauLen([], 0, null, null) === 1000, 'ohne Längenprofil 1 km');
$r = flowReaches(20000, 0, $lz, [[0, 'Wehr', 10.0, 379.5]], []); ok($r[count($r) - 2]['kind'] === 'frei' && $r[count($r) - 2]['b'] === 7000, 'oberhalb des Staus nach Gefälle frei');
// flach ohne Bauwerke = Stau nach Gefälle, steil = Schwellen
$lf = []; for ($g = 0; $g <= 5000; $g += 200) $lf[] = [$g, 30.0, 400 + $g * 0.0003];
ok(flowReaches(5000, 0, $lf, [], [])[0]['kind'] === 'stau', 'flach (0.3 ‰) ohne Bauwerke = Stau');
$ls = []; for ($g = 0; $g <= 5000; $g += 200) $ls[] = [$g, 30.0, 400 + $g * 0.003];
ok(flowReaches(5000, 0, $ls, [], [])[0]['kind'] === 'frei', 'steil (3 ‰) ohne Bauwerke = frei, nicht Schwellen');

if (in_array('--live', $argv, true)) {
  $q = function ($s) { $c = curl_init(BAFU_GQ); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 90, CURLOPT_POST => 1, CURLOPT_POSTFIELDS => json_encode(['query' => $s]), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']); return json_decode(curl_exec($c), true); };
  foreach (['Emme' => 'CH0004680000', 'Aare' => 'CH0000370000', 'Reuss' => 'CH0000380000', 'Limmat' => 'CH0002940000'] as $nm => $gwl) {
    $so = $q('{water{river_profile{special_objects(where:{gwlNo:{_eq:"' . $gwl . '"}},limit:10000){gewissAddress pointRole height surveyDate}}}}')['data']['water']['river_profile']['special_objects'] ?? [];
    $l = $q('{water{river_profile{longitudinal_profiles(where:{gwlNo:{_eq:"' . $gwl . '"}},limit:10000){gewissAddress bedWidth meanBedLevel surveyDate}}}}')['data']['water']['river_profile']['longitudinal_profiles'] ?? [];
    $lp = []; foreach ($l as $p) { $g = (int)$p['gewissAddress']; if (!is_numeric($p['meanBedLevel'] ?? null)) continue; if (isset($lp[$g]) && $lp[$g][3] >= (string)$p['surveyDate']) continue; $lp[$g] = [$g, is_numeric($p['bedWidth'] ?? null) ? (float)$p['bedWidth'] : null, (float)$p['meanBedLevel'], (string)$p['surveyDate']]; }
    ksort($lp); $lp = array_values(array_map(fn($x) => array_slice($x, 0, 3), $lp));
    $obj = flowObjOf($so); $c = array_count_values(array_map(fn($x) => $x[1], $obj));
    $gs = array_map(fn($x) => $x[0], $lp); if (!$gs) { echo "$nm: kein Längenprofil\n"; continue; }
    $r = flowReaches(max($gs), min($gs), $lp, $obj, []); $kc = []; foreach ($r as $x) $kc[$x['kind']] = ($kc[$x['kind']] ?? 0) + ($x['a'] - $x['b']) / 1000;
    if (in_array("-v", $argv, true)) foreach ($r as $x) echo "     {$x["kind"]}\t{$x["name"]}\t{$x["slope"]} ‰\t{$x["width"]} m\n";
    echo "$nm: Bauwerke " . json_encode($c) . ', Abschnitte ' . count($r) . ', km je Art ' . json_encode(array_map(fn($v) => round($v, 1), $kc)) . "\n"; }
}
echo $fail ? "\n$fail Fehler\n" : "\nalle ok\n"; exit($fail ? 1 : 0);
