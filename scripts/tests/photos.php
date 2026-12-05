<?php
/* Test der Fotos mit Standort (Issue #305), mit SQLite im Speicher und einem Ordner im Temp-Verzeichnis.
   php scripts/tests/photos.php
   Die Funktionen werden aus web/api/photos.php gelesen, nicht kopiert; Server-Funktionen ausserhalb (Log, Einstellungen, Rechte) sind unten nachgebildet. */
$src = file_get_contents(__DIR__ . '/../../web/api/photos.php');
$tmp = sys_get_temp_dir() . '/swr_phtest_' . getmypid(); @mkdir($tmp, 0777, true);
$src = str_replace("__DIR__ . '/data/photos/'", var_export($tmp . '/', true), $src);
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
$db->exec("CREATE TABLE photos(id INTEGER PRIMARY KEY AUTOINCREMENT, incident_id INT, uid INT NULL, at BIGINT, created BIGINT, lat DOUBLE NULL, lon DOUBLE NULL, acc DOUBLE NULL, dir DOUBLE NULL, note TEXT NULL, w INT, h INT, bytes INT DEFAULT 0, file TEXT NULL)");
$db->exec("CREATE TABLE users(id INTEGER PRIMARY KEY, name TEXT)"); $db->exec("INSERT INTO users(id,name) VALUES(1,'Leitung'),(7,'Anna'),(8,'Beat')");
$now = 1764400000; $uid = 7; $LOG = []; $CFG = json_encode(['mb' => 10]); /* phCfg merkt sich die Einstellung */ $FEAT = ['photos' => 1]; $in = []; $LEAD = [1]; $PART = [1, 7, 8]; $ENDED = false; $AFTER = []; $CANAAR = false;
class Out extends Exception { public $d; function __construct($d) { $this->d = $d; parent::__construct('out'); } }
function setting($k, $d) { global $CFG; return $k === 'photos' ? $CFG : $d; }
function setSetting($k, $v) { global $CFG; $CFG = $v; }
function feature($inc, $f) { global $FEAT; return !empty($FEAT[$f]); }
function logev($id, $u, $k, $t) { global $LOG; $LOG[] = [$k, $u, $t]; }
function alog(...$a) {}
function need(...$a) {}
function after($f) { global $AFTER; $AFTER[] = $f; }
function can($p) { global $CANAAR; return $p === 'aar' && $CANAAR; }
function activeIncident() { global $ENDED; return $ENDED ? null : ['id' => 1, 'ended_at' => null]; }
function incById($id) { global $ENDED; return ['id' => (int)$id, 'ended_at' => $ENDED ? 1 : null, 'view_anon' => 0]; }
function incAllowed($inc) { return true; }
function incView($id) { global $uid; if ($uid === 99) return 2; if ($uid === 98) fail('Kein Zugriff', 403); return 0; }
function myBtns() { return ['log' => 1]; }
function anonAny($i) { return false; }
function ints($r, $ks) { foreach ($ks as $k) if (isset($r[$k])) $r[$k] = (int)$r[$k]; return $r; }
function canManage($inc) { global $uid, $LEAD; return in_array($uid, $LEAD, true); }
function isActivePart($id) { global $uid, $PART; return in_array($uid, $PART, true); }
function out($d) { throw new Out($d); }
function fail($m, $c = 400) { throw new Exception($m, $c); }
eval($code);

$fail = 0; function ok($c, $m) { global $fail; echo ($c ? 'ok   ' : 'FEHLER ') . $m . "\n"; if (!$c) $fail++; }
$call = function ($r, $body = []) { global $in; $in = $body; try { phRoute($r); } catch (Out $o) { return $o->d; } catch (Exception $e) { return ['error' => $e->getMessage()]; } return null; };
// kleinstes JPEG (1 × 1 Pixel, progressiv): genügt getimagesize
$jpg = base64_encode(base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
$png = base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==') . str_repeat("\0", 80));
$cnt = fn() => (int)$db->query("SELECT COUNT(*) FROM photos")->fetchColumn();

// hochladen: Standort, Richtung, Bemerkung, Log
$r = $call('incident/photo', ['data' => $jpg, 'thumb' => $jpg, 'lat' => 47.1, 'lon' => 8.2, 'acc' => 7.6, 'dir' => 370, 'note' => "  Jacke \n am  Ufer ", 'at' => $now - 300]);
ok(($r['ok'] ?? 0) && $cnt() === 1, 'Foto gespeichert');
$p = $db->query("SELECT * FROM photos")->fetch();
ok(is_file("$tmp/1/1.jpg") && is_file("$tmp/1/1_t.jpg"), 'Datei und Vorschaubild abgelegt');
ok(abs($p['dir'] - 10) < 1e-9 && $p['note'] === 'Jacke am Ufer' && (int)$p['at'] === $now - 300, 'Richtung modulo 360, Bemerkung bereinigt, Aufnahmezeit übernommen');
ok(end($LOG)[0] === 'photo' && str_contains(end($LOG)[2], 'Jacke am Ufer') && str_contains(end($LOG)[2], 'aufgenommen'), 'Log-Eintrag mit Bemerkung und Aufnahmezeit');
// ohne Standort, ungültige Werte, Zeit zu alt
$r = $call('incident/photo', ['data' => $jpg, 'lat' => 0, 'lon' => 0, 'dir' => 'x', 'at' => $now - 90000]);
$p = $db->query("SELECT * FROM photos WHERE id=2")->fetch();
ok($p['lat'] === null && $p['dir'] === null && (int)$p['at'] === $now, '0/0 = ohne Standort, ungültige Richtung, alte Zeit = jetzt');
ok(is_file("$tmp/1/2_t.jpg") && filesize("$tmp/1/2_t.jpg") === filesize("$tmp/1/2.jpg") || function_exists('imagecreatefromstring'), 'ohne Vorschaubild (und ohne GD): Foto als Vorschau');
// Prüfungen
ok(isset($call('incident/photo', ['data' => 'xyz'])['error']), 'leeres Foto abgelehnt');
ok(isset($call('incident/photo', ['data' => $png])['error']) || function_exists('imagecreatefromstring'), 'PNG ohne GD abgelehnt');
ok(isset($call('incident/photo', ['data' => $jpg, 'thumb' => $png])['error']), 'Vorschaubild muss JPEG sein');
ok(str_contains($call('incident/photo', ['data' => $jpg, 'inc' => 5])['error'] ?? '', 'beendet'), 'anderer Einsatz (nachgesendet) abgelehnt');
$uid = 50; ok(isset($call('incident/photo', ['data' => $jpg])['error']), 'ohne Teilnahme abgelehnt'); $uid = 7;
$FEAT['photos'] = 0; ok(str_contains($call('incident/photo', ['data' => $jpg])['error'] ?? '', 'ausgeschaltet'), 'Funktion aus'); $FEAT['photos'] = 1;
// Speichergrenze
$db->exec("UPDATE photos SET bytes=10485700 WHERE id=1"); $r = $call('incident/photo', ['data' => $jpg]);
ok(str_contains($r['error'] ?? '', 'voll'), 'Speicher je Einsatz voll'); $db->exec("UPDATE photos SET bytes=200 WHERE id=1");
ok(phCfg()['px'] === 1600, 'Einstellung mit Vorgaben');
// Zustand
$st = phState(['id' => 1]); ok(count($st['list']) === 2 && $st['list'][0]['name'] === 'Anna' && is_float($st['list'][1]['lat']) && $st['list'][0]['id'] === 2, 'Liste neueste zuerst, mit Namen und Zahlen');
// Bemerkung ändern und löschen: nur eigene bzw. Einsatzleitung
$uid = 8; ok(isset($call('incident/photo/save', ['id' => 1, 'note' => 'x'])['error']), 'fremdes Foto nicht änderbar');
ok(isset($call('incident/photo/remove', ['id' => 1])['error']), 'fremdes Foto nicht löschbar');
$uid = 7; ok(($call('incident/photo/save', ['id' => 1, 'note' => ' neu '])['ok'] ?? 0) && $db->query("SELECT note FROM photos WHERE id=1")->fetchColumn() === 'neu', 'eigene Bemerkung geändert');
$uid = 1; ok(($call('incident/photo/remove', ['id' => 2])['ok'] ?? 0) && $cnt() === 1 && !is_file("$tmp/1/2.jpg"), 'Einsatzleitung löscht, Dateien weg');
ok(str_contains(end($LOG)[2], 'von Anna'), 'Log nennt die Person');
// Abruf nach dem Einsatz: anonymisierte Ansicht gesperrt, Recht aar erlaubt
$ENDED = true; $uid = 99; ok(str_contains($call('photos/list', ['id' => 1])['error'] ?? '', 'anonymisierten'), 'anonymisierte Ansicht: keine Fotos');
$uid = 98; ok(isset($call('photos/list', ['id' => 1])['error']), 'ohne Zugriff auf den Einsatz: keine Fotos');
$CANAAR = true; ok(count($call('photos/list', ['id' => 1])['list'] ?? []) === 1, 'Recht aar: Liste für das After Action Review'); $CANAAR = false;
$uid = 7; ok(count($call('photos/list', ['id' => 1])['list'] ?? []) === 1, 'Einsatzlog: Liste');
// Anonymisierung
phAnon(1, 'uid'); phAnon(1, 'note'); $p = $db->query("SELECT * FROM photos")->fetch(); ok($p['uid'] === null && $p['note'] === null, 'Person und Bemerkung entfernt');
ok(phTodo(1), 'Stufe «Fotos löschen» hat etwas zu tun'); phAnon(1, 'del'); foreach ($AFTER as $f) $f();
ok($cnt() === 0 && !is_dir("$tmp/1") && !phTodo(1), 'Fotos gelöscht, Ordner weg');
@rmdir($tmp);
echo $fail ? "\n$fail Fehler\n" : "\nAlle Tests bestanden\n"; exit($fail ? 1 : 0);
