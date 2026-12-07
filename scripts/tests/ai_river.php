<?php
/* Test der Lage am Gewässer für den AI-Assistenten bei der Übungsvorbereitung (Issue #111), ohne Datenbank und ohne Netz.
   php scripts/tests/ai_river.php
   Die Funktionen werden aus web/api/ai.php (und hav aus index.php) gelesen, nicht kopiert; waterNet liefert ein künstliches Gewässernetz. */
function pick($file, $want) { $t = token_get_all(file_get_contents($file)); $n = count($t); $code = '';
  for ($i = 0, $d = 0; $i < $n; $i++) { $x = $t[$i]; $s = is_array($x) ? $x[1] : $x;
    if ($d === 0 && is_array($x) && ($x[0] === T_FUNCTION || $x[0] === T_CONST)) { $j = $i + 1; while (is_array($t[$j]) && $t[$j][0] === T_WHITESPACE) $j++;
      $name = is_array($t[$j]) ? $t[$j][1] : ''; $buf = ''; $dd = 0;
      for ($k = $i; $k < $n; $k++) { $y = $t[$k]; $ys = is_array($y) ? $y[1] : $y; $buf .= $ys;
        if ((!is_array($y) && in_array($ys, ['{', '[', '('], true)) || (is_array($y) && in_array($y[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $dd++;
        elseif (!is_array($y) && in_array($ys, ['}', ']', ')'], true)) { $dd--; if ($dd === 0 && $x[0] === T_FUNCTION && $ys === '}') break; }
        elseif (!is_array($y) && $ys === ';' && $dd === 0 && $x[0] === T_CONST) break; }
      if (in_array($name, $want, true)) $code .= $buf . "\n"; $i = $k; continue; }
    if ((!is_array($x) && $s === '{') || (is_array($x) && in_array($x[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) $d++; elseif (!is_array($x) && $s === '}') $d--; }
  return $code; }
$api = __DIR__ . '/../../web/api';
eval(pick("$api/index.php", ['hav']) . pick("$api/ai.php", ['AI_RIV_SNAP', 'AI_RIV_RANK', 'aiRivGraph', 'aiRivNet', 'aiRivSnap', 'aiRivAt', 'aiRivSide', 'aiRivWalk', 'aiKm', 'aiRivRefs']));

$fail = 0; function ok($c, $m) { global $fail; echo ($c ? 'ok   ' : 'FEHLER ') . $m . "\n"; if (!$c) $fail++; }
// Künstliches Netz bei 47° N: «Aare» fliesst nach Osten (Weg 1 Knoten 1–5, Weg 2 Knoten 5–9, je Knoten 0.01° ≈ 759 m),
// «Bach» fliesst von Norden her und mündet am Knoten 5 (Ende von Weg 1, Anfang von Weg 2).
$LA = 47.0; $pt = fn($i) => ['lat' => $LA, 'lon' => 7.0 + 0.01 * ($i - 1)];
$NET = [
  ['type' => 'way', 'id' => 1, 'nodes' => [1, 2, 3, 4, 5], 'geometry' => array_map($pt, [1, 2, 3, 4, 5]), 'tags' => ['waterway' => 'river', 'name' => 'Aare']],
  ['type' => 'way', 'id' => 2, 'nodes' => [5, 6, 7, 8, 9], 'geometry' => array_map($pt, [5, 6, 7, 8, 9]), 'tags' => ['waterway' => 'river', 'name' => 'Aare']],
  ['type' => 'way', 'id' => 3, 'nodes' => [20, 21, 5], 'geometry' => [['lat' => 47.02, 'lon' => 7.04], ['lat' => 47.01, 'lon' => 7.04], $pt(5)], 'tags' => ['waterway' => 'stream', 'name' => 'Bach']],
];
$calls = 0; function waterNet($in) { global $NET, $calls; $calls++; return $NET; }
$step = hav($LA, 7.0, $LA, 7.01); $lonPerM = 0.01 / $step;

$G = aiRivGraph($NET); ok($G && count($G['w']) === 3, 'Netz mit drei Wegen');
// 1. Fangen: 20 m nördlich der Aare; Bach erst, wenn deutlich näher
$sn = aiRivSnap($G, $LA + 20 / 111320, 7.015); ok($sn && $sn[0] === 0 && abs($sn[2] - 20) < 1 && abs($sn[1] - 1.5 * $step) < 2, 'Punkt 20 m nördlich auf Weg 1 gefangen');
ok(aiRivSnap($G, $LA + 0.005, 7.015) === null, 'mehr als 300 m vom Gewässer: nicht gefangen');
$sn = aiRivSnap($G, 47.004, 7.0401); ok($sn && $sn[0] === 2, 'nahe am Bach, weit von der Aare: Bach');
// 2. flussabwärts über die Grenze der Wege
[$wi, $s, $dn] = aiRivWalk($G, 0, 0.0, 4000); [$p] = aiRivAt($G, $wi, $s);
ok($wi === 1 && abs($dn - 4000) < 0.1 && abs(($p[1] - 7.0) / $lonPerM - 4000) < 5, '4 km flussabwärts: auf Weg 2, 4000 m östlich');
// 3. flussaufwärts am Zusammenfluss: gleicher Name vor dem Bach
[$wi, $s, $dn] = aiRivWalk($G, 1, 500.0, -1500); ok($wi === 0 && abs($s - (4 * $step - 1000)) < 1, 'flussaufwärts am Zusammenfluss weiter auf der Aare, nicht im Bach');
// 4. vom Bach flussabwärts in die Aare (Weg 2)
[$wi, $s, $dn] = aiRivWalk($G, 2, 0.0, hav(47.02, 7.04, $LA, 7.04) + 300); ok($wi === 1 && abs($s - 300) < 1, 'vom Bach flussabwärts weiter auf der Aare');
// 5. Netz endet: stehen bleiben, gegangene Distanz kleiner
[$wi, $s, $dn] = aiRivWalk($G, 0, 0.0, 20000); ok($wi === 1 && abs($dn - 8 * $step) < 1, 'am Ende des Netzes stehen geblieben (' . round($dn) . ' m)');
[$wi, $s, $dn] = aiRivWalk($G, 0, 100.0, -500); ok($wi === 0 && $s == 0 && abs($dn - 100) < 0.1, 'flussaufwärts am Anfang stehen geblieben');
// 6. Seite: Fluss nach Osten, rechts in Fliessrichtung = Süden
$r = aiRivSide($G, 0, 1000.0, 25); $l = aiRivSide($G, 0, 1000.0, -25);
ok($r[0] < $LA && abs(($LA - $r[0]) * 111320 - 25) < 0.5, 'side_m +25 = 25 m rechts (südlich bei Fliessrichtung Ost)');
ok($l[0] > $LA && abs(($l[0] - $LA) * 111320 - 25) < 0.5, 'side_m −25 = 25 m links (nördlich)');
// 7. Lage der Bezugspunkte und Fliessdistanzen für den Prompt
$refs = ['E1' => ['ll' => [$LA - 30 / 111320, 7.002], 'label' => 'PLS'], 'P1' => ['ll' => [$LA + 5 / 111320, 7.002 + 2000 * $lonPerM], 'label' => 'Brücke'],
  'P2' => ['ll' => [$LA, 7.002 + 5000 * $lonPerM], 'label' => 'Wehr'], 'P3' => ['ll' => [47.5, 7.5], 'label' => 'weit weg'], 'P4' => ['ll' => [$LA + 0.004, 7.03], 'label' => 'Magazin']];
$RV = aiRivRefs($refs); ok($RV !== null, 'aiRivRefs liefert Ergebnis');
ok(($RV[0]['E1'] ?? '') === 'am Fluss «Aare», 30 m rechts der Flussmitte, fliesst nach O', 'E1: ' . ($RV[0]['E1'] ?? '–'));
ok(($RV[0]['P1'] ?? '') === 'am Fluss «Aare», auf der Flussmitte, fliesst nach O', 'P1: ' . ($RV[0]['P1'] ?? '–'));
ok(!isset($RV[0]['P3']), 'Bezugspunkt über 20 km entfernt: ohne Angabe');
ok(str_starts_with($RV[0]['P4'] ?? '', 'kein Gewässer'), 'P4: ' . ($RV[0]['P4'] ?? '–'));
ok($RV[1] === ['- ab [E1]: [P1] 2.0 km, [P2] 5.0 km'], 'Fliessdistanzen: ' . implode(' | ', $RV[1]));
ok(aiKm(740) === '740 m' && aiKm(1234) === '1.2 km', 'aiKm');
// 8. Zwischenspeicher je Request: ein zweiter Punkt im selben Umkreis lädt nicht neu
$c0 = $calls; aiRivNet($LA, 7.01, 1000); aiRivNet($LA, 7.012, 1500); ok($calls - $c0 <= 1, 'Gewässernetz im selben Umkreis nur einmal geladen');

echo $fail ? "\n$fail Fehler\n" : "\nalles ok\n"; exit($fail ? 1 : 0);
