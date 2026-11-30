<?php
/* Test der abgesuchten Strecken (Issue #243), mit SQLite im Speicher.
   php scripts/tests/swept.php
   Die Funktionen werden aus web/api/swept.php gelesen, nicht kopiert; Server-Funktionen ausserhalb (Log, Einstellungen, Rechte) sind unten nachgebildet. */
$src = file_get_contents(__DIR__ . '/../../web/api/swept.php');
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
$db->exec("CREATE TABLE swept(id INTEGER PRIMARY KEY AUTOINCREMENT, incident_id INT, kind VARCHAR(1), k VARCHAR(64), lat DOUBLE NULL, lon DOUBLE NULL, at BIGINT, uid INT NULL, v INT DEFAULT 1)");
$db->exec("CREATE UNIQUE INDEX swept_k ON swept(incident_id,kind,k)");
$my = false; $now = 1764400000; $uid = 7; $LOG = []; $CFG = ''; $FEAT = ['swept' => 1, 'area' => 1]; $in = []; $LEAD = [1]; $PART = [1, 7, 8];
class Out extends Exception { public $d; function __construct($d) { $this->d = $d; parent::__construct('out'); } }
function setting($k, $d) { global $CFG; return $k === 'swept' ? $CFG : $d; }
function setSetting($k, $v) { global $CFG; $CFG = $v; }
function feature($inc, $f) { global $FEAT; return !empty($FEAT[$f]); }
function logev($id, $u, $k, $t) { global $LOG; $LOG[] = [$k, $u, $t]; }
function alog(...$a) {}
function need(...$a) {}
function activeIncident() { return ['id' => 1]; }
function canManage($inc) { global $uid, $LEAD; return in_array($uid, $LEAD, true); }
function isActivePart($id) { global $uid, $PART; return in_array($uid, $PART, true); }
function out($d) { throw new Out($d); }
function fail($m, $c = 400) { throw new Exception($m); }
eval($code);

$fail = 0; function ok($c, $m) { global $fail; echo ($c ? 'ok   ' : 'FEHLER ') . $m . "
"; if (!$c) $fail++; }
$inc = ['id' => 1];
$call = function ($r, $body = []) { global $in; $in = $body; try { swRoute($r); } catch (Out $o) { return $o->d; } catch (Exception $e) { return ['error' => $e->getMessage()]; } return null; };
$n = fn() => (int)$db->query("SELECT COUNT(*) FROM swept")->fetchColumn();

// 1. Standortmeldungen: Raster mit 4 Dezimalstellen, gleiche Zelle wird nachgeführt; von Hand, ungenau oder Funktion aus zählen nicht
swLoc($inc, 47.123441, 8.234561, []); $now += 10; swLoc($inc, 47.123449, 8.234559, []);
$r = $db->query("SELECT * FROM swept")->fetchAll(); ok(count($r) === 1 && $r[0]['k'] === '47.1234,8.2346' && (int)$r[0]['at'] === $now && (int)$r[0]['uid'] === 7, 'eine Zeile je Rasterzelle, Zeitpunkt nachgeführt');
swLoc($inc, 47.2, 8.3, ['manual' => 1]); swLoc($inc, 47.3, 8.3, ['acc' => 80]); ok($n() === 1, 'von Hand gesetzt und ungenau (80 m) zählen nicht');
swLoc($inc, 47.3, 8.3, ['acc' => 12]); ok($n() === 2, 'genaue Meldung zählt');
$FEAT['area'] = 0; swLoc($inc, 47.4, 8.3, []); ok($n() === 2 && !swOn($inc), 'ohne Suchgebiet: nichts gespeichert'); $FEAT['area'] = 1;
$FEAT['swept'] = 0; ok(($call('incident/swept')['error'] ?? '') !== '', 'Funktion aus: Route abgelehnt'); $FEAT['swept'] = 1;

// 2. Stand und Abruf
$s = swState($inc); ok($s['v'] === '2:' . $now && $s['m'] === 30 && $s['h'] === 2, 'incident/state: Stand und Vorgaben');
$j = $call('incident/swept', ['since' => 0]); ok(count($j['pts']) === 2 && $j['pts'][0][2] <= $j['pts'][1][2] && is_float($j['pts'][0][0]) && $j['segs'] === [], 'incident/swept: alle Punkte als Zahlen');
$j = $call('incident/swept', ['since' => $now + 1]); ok($j['pts'] === [], 'since: nur neuere');

// 3. Markieren nur durch die Einsatzleitung, Schlüssel geprüft
ok(isset($call('incident/swept/mark', ['keys' => ['123:4'], 'v' => 1])['error']), 'Einsatzkraft darf nicht markieren');
$uid = 1; $now += 60;
ok(isset($call('incident/swept/mark', ['keys' => ['x:1', '1;DROP'], 'v' => 1])['error']), 'ungültige Schlüssel abgelehnt');
$j = $call('incident/swept/mark', ['keys' => ['123:4', '123:5', '123:5', '-9:0', 'bad'], 'v' => 1, 'len' => 1234]);
ok(($j['ok'] ?? 0) && (int)$db->query("SELECT COUNT(*) FROM swept WHERE kind='s'")->fetchColumn() === 3, 'gültige Abschnitte gespeichert (ohne Doppelte)');
ok(end($LOG)[2] === 'markiert 1.2 km im Suchgebiet als abgesucht', 'Log mit Länge');
$now += 5; $call('incident/swept/mark', ['keys' => ['123:4'], 'v' => 0, 'len' => 50]);
$j = $call('incident/swept', ['since' => 0]); $sg = array_column($j['segs'], null, 0);
ok($sg['123:4'][2] === 0 && $sg['123:4'][1] === $now && $sg['123:5'][2] === 1 && $sg['123:4'][3] === 1, 'Zurücksetzen überschreibt mit Zeitpunkt und Person');
ok(end($LOG)[2] === 'setzt 50 m im Suchgebiet auf «nicht abgesucht» zurück', 'Log beim Zurücksetzen');
ok(isset($call('incident/swept/mark', ['keys' => array_map(fn($i) => "1:$i", range(0, SW_MAX_KEYS)), 'v' => 1])['error']), 'zu viele Abschnitte abgelehnt');

// 4. Einstellungen
$call('swept/cfg/save', ['cfg' => ['m' => 500, 'h' => 0]]); ok(json_decode($CFG, true) === ['m' => 200, 'h' => 1], 'Einstellungen auf den Bereich begrenzt'); // swCfg() hält den Stand je Anfrage

// 5. Anonymisieren: ohne Person; mit Aufzeichnung löschen auch das Raster
swAnon(1); ok((int)$db->query("SELECT COUNT(*) FROM swept WHERE uid IS NOT NULL")->fetchColumn() === 0 && $n() === 5, 'anonymisiert: ohne Person, Daten bleiben');
swAnon(1, true); ok((int)$db->query("SELECT COUNT(*) FROM swept WHERE kind='p'")->fetchColumn() === 0 && $n() === 3, 'Aufzeichnung gelöscht: Raster weg, Markierungen bleiben');

echo $fail ? "$fail Fehler
" : "Alles in Ordnung
"; exit($fail ? 1 : 0);
