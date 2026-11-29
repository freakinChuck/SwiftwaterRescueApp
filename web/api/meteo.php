<?php
// Unwetterwarnungen von MeteoSchweiz (Issue #247), Funktion «meteo» je Einsatztyp
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in meteoRoute() (vor dem switch aufgerufen).

// Quelle: MeteoAlarm (EUMETNET) gibt die amtlichen Warnungen von MeteoSchweiz unverändert als CAP weiter (Absender meteoalarm.cap@meteoswiss.ch), als JSON
// mit Warngebieten (Polygone), Gefahrenstufe und Texten auf Deutsch, Französisch, Italienisch und Englisch. MeteoSchweiz selbst bietet die Warnungen (noch)
// nicht als offene Daten an. Immer über den Server mit Datei-Cache in api/data/meteo/warn.json, Abruf höchstens alle METEO_TTL.
// Karte: alle aktuellen Warnungen der eingeschalteten Gefahrentypen (Route meteo), auch ohne Einsatz (Einstellung home).
// Einsatz: Warnungen, deren Gebiet den PLS, einen Rettling-PLS oder eine Einsatzkraft berührt (meteoRel), in incident/state als meteo;
// neue oder höhere Warnungen ins Log (ohne Person), als Push und als Warnung in alerts (meteoCheck).
const METEO_URL = 'https://feeds.meteoalarm.org/api/v1/warnings/feeds-switzerland';
const METEO_SOURCES = [
  'ma' => ['name' => 'MeteoAlarm (EUMETNET) mit den Warnungen von MeteoSchweiz', 'site' => 'https://meteoalarm.org', 'terms' => 'https://meteoalarm.org/en/live/page/redistribution-of-data',
           'lic' => 'CC BY 4.0 (MeteoAlarm, mit Bedingungen für die Weitergabe), Quellenangabe «MeteoSchweiz»; Warnungen nur zeitnah und unverändert weitergeben (Art. 5 Meteorologieverordnung)',
           'note' => 'Dokumentierter, öffentlicher Feed ohne Schlüssel. MeteoSchweiz liefert die Warnungen selbst an MeteoAlarm. Gefahrenstufen 1–5 gemäss MeteoSchweiz (Stufe 4 und 5 sind bei MeteoAlarm beide «rot», Stufe 5 erkennbar am Schweregrad «extrem»). Kein Anspruch auf Verfügbarkeit; massgebend bleiben die Warnungen auf meteoschweiz.admin.ch und in der App MeteoSwiss.'],
];
const METEO_TTL = 600;       // Warnungen zwischenspeichern (Vorgabe Issue #247: höchstens alle 10 min abrufen)
const METEO_ALERT_S = 900;   // Meldungen so lange in incident/state (für Geräte ohne Push), entdoppelt über den Schlüssel
const METEO_CHK_S = 60;      // Prüfung auf neue Warnungen je Einsatz höchstens so oft
const METEO_SIMPL = 0.0015;  // Vereinfachung der Warngebiete (Grad, rund 150 m), die Karte braucht nicht jeden Punkt der Grenze
// Gefahrentypen (awareness_type von MeteoAlarm): Schlüssel => [Nummer, Bezeichnung, Standard]; nur die eingeschalteten erscheinen (Feedback zu #247: je Gefahrentyp schaltbar)
const METEO_TYPES = ['thunder' => [3, 'Gewitter', 1], 'rain' => [10, 'Regen', 1], 'flood' => [12, 'Hochwasser', 1], 'rainflood' => [13, 'Regen und Hochwasser', 1], 'wind' => [1, 'Wind', 1],
                     'snow' => [2, 'Schnee und Glätte', 0], 'fog' => [4, 'Nebel', 0], 'heat' => [5, 'Hitze', 0], 'cold' => [6, 'Kälte', 0], 'fire' => [8, 'Waldbrand', 0], 'aval' => [9, 'Lawinen', 0]];
const METEO_LVL = [2 => 'mässige Gefahr', 3 => 'erhebliche Gefahr', 4 => 'grosse Gefahr', 5 => 'sehr grosse Gefahr'];
const METEO_NUM = ['near_km' => [0, 0, 30]]; // [Standard, Minimum, Maximum]: Warngebiete in diesem Abstand um PLS und Einsatzkräfte zählen auch (Einzugsgebiet grob)
const METEO_DEFAULT = ['min' => 2, 'home' => 1, 'note' => 1, 'near_km' => 0, 'src' => ['ma' => 1]];
function meteoCfg() { $v = json_decode(setting('meteo', ''), true); $v = is_array($v) ? $v : []; $c = METEO_DEFAULT; $c['types'] = array_map(fn($t) => $t[2], METEO_TYPES);
  if (is_numeric($v['min'] ?? null)) $c['min'] = (int)min(max((int)$v['min'], 2), 5);
  foreach (['home', 'note'] as $k) if (isset($v[$k])) $c[$k] = $v[$k] ? 1 : 0;
  foreach (METEO_NUM as $k => [$d, $lo, $hi]) if (is_numeric($v[$k] ?? null)) $c[$k] = (int)min(max((float)$v[$k], $lo), $hi);
  foreach (METEO_TYPES as $k => $_) if (isset($v['types'][$k])) $c['types'][$k] = $v['types'][$k] ? 1 : 0;
  foreach (METEO_SOURCES as $k => $_) if (isset($v['src'][$k])) $c['src'][$k] = $v['src'][$k] ? 1 : 0;
  return $c; }
function meteoIn($v) { if (!is_array($v)) fail('Ungültige Einstellung'); $c = meteoCfg(); $o = [];
  if (!is_numeric($v['min'] ?? null) || $v['min'] < 2 || $v['min'] > 5) fail('Mindeststufe ausserhalb des Bereichs (2–5)'); $o['min'] = (int)$v['min'];
  foreach (METEO_NUM as $k => [$d, $lo, $hi]) { if (!is_numeric($v[$k] ?? null) || $v[$k] < $lo || $v[$k] > $hi) fail("Wert ausserhalb des Bereichs ($lo–$hi)"); $o[$k] = (int)$v[$k]; }
  foreach (['home', 'note'] as $k) $o[$k] = empty($v[$k]) ? 0 : 1;
  $o['types'] = []; foreach (METEO_TYPES as $k => $_) $o['types'][$k] = isset($v['types'][$k]) ? (empty($v['types'][$k]) ? 0 : 1) : $c['types'][$k];
  $o['src'] = []; foreach (METEO_SOURCES as $k => $_) $o['src'][$k] = isset($v['src'][$k]) ? (empty($v['src'][$k]) ? 0 : 1) : $c['src'][$k];
  return $o; }
// eingeschaltete Gefahrentypen [[Schlüssel, Bezeichnung]] fürs Fenster «Ansicht» (je Typ ein- und ausblendbar, Feedback zu PR #299)
function meteoTypesOn() { $c = meteoCfg(); $o = []; foreach (METEO_TYPES as $k => $t) if (!empty($c['types'][$k])) $o[] = [$k, $t[1]]; return $o; }
function meteoOn() { return (bool)array_filter(featuresAll(), fn($f) => $f['meteo'] ?? 0); } // ohne Einsatz: für einen der Einsatztypen an
function meteoFile() { $dir = __DIR__ . '/data/meteo'; if (!is_dir($dir)) @mkdir($dir, 0775, true); return $dir; }
// Stand der Quelle in api/data/meteo/status.json (wie hydroStat)
function meteoStat($k = null, $v = null) { $f = meteoFile() . '/status.json'; $d = json_decode((string)@file_get_contents($f), true) ?: [];
  if ($k === null) return $d; $v['at'] = time(); $v['ok_at'] = $v['ok'] ? time() : ($d[$k]['ok_at'] ?? null); $d[$k] = $v;
  @file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX); return $d; }
// Datei-Cache mit Sperre (wie hydroFile): ['at', 'data' => ['warn' => […], 'areas' => {…}], 'fail_at']; bei Fehlschlag die bisherigen Daten und eine Minute Pause
function meteoData($fresh = false) { $f = meteoFile() . '/warn.json'; if ($fresh) @unlink($f);
  $rd = function () use ($f) { clearstatcache(true, $f); $d = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null; return is_array($d) ? $d : null; };
  $ok = fn($d) => $d && (time() - (int)($d['at'] ?? 0) < METEO_TTL || time() - (int)($d['fail_at'] ?? 0) < 60);
  $d = $rd(); if ($ok($d)) return $d;
  $lk = @fopen("$f.lock", 'c'); if ($lk) flock($lk, LOCK_EX);
  $d = $rd();
  if (!$ok($d)) { $n = array_filter(meteoCfg()['src']) ? meteoSrc('ma') : null;
    $d = $n !== null ? ['at' => time(), 'data' => $n] : ($d ?: ['at' => 0, 'data' => null]) + ['fail_at' => time()];
    if ($n === null) $d['fail_at'] = time();
    if (file_put_contents("$f.tmp", json_encode($d, JSON_UNESCAPED_UNICODE)) !== false) rename("$f.tmp", $f); }
  if ($lk) flock($lk, LOCK_UN);
  return $d; }
function meteoSrc($k) { $t = microtime(true); $err = null;
  try { $r = meteoFetch(); } catch (Throwable $e) { $r = null; $err = $e->getMessage(); }
  if ($r === null && !$err) $err = 'keine gültige Antwort';
  if ($r === null) alog('warn', 'meteo', 'Quelle ohne Antwort: ' . METEO_SOURCES[$k]['name'], ['err' => mb_substr((string)$err, 0, 200)]); // Applikationslog (Issue #139)
  meteoStat($k, ['ok' => $r !== null ? 1 : 0, 'ms' => (int)((microtime(true) - $t) * 1000), 'err' => $err, 'warn' => $r !== null ? count($r['warn']) : 0]);
  return $r; }
// Feed lesen: je Warnung id, type (Schlüssel aus METEO_TYPES), lvl 1–5, from/to (Gültigkeit), sent, area (Bezeichnung des Warngebiets), ak (Schlüssel des Gebiets),
// t {Sprache: {ev, hd, ds, in}} (Texte unverändert von MeteoSchweiz); Gebiete getrennt in areas {ak: [[[lat, lon], …], …]} mit vereinfachten Polygonen und Umriss bb
function meteoFetch() {
  $j = json_decode((string)http_get(METEO_URL), true); if (!is_array($j['warnings'] ?? null)) return null;
  $tk = []; foreach (METEO_TYPES as $k => $t) $tk[$t[0]] = $k; $warn = []; $areas = []; $now = time();
  foreach ($j['warnings'] as $w) { $a = $w['alert'] ?? null; if (!is_array($a) || ($a['status'] ?? '') !== 'Actual' || ($a['msgType'] ?? '') === 'Cancel' || !is_array($a['info'] ?? null) || !$a['info']) continue;
    $i0 = $a['info'][0]; $p = []; foreach ((array)($i0['parameter'] ?? []) as $x) $p[$x['valueName'] ?? ''] = (string)($x['value'] ?? '');
    $ty = $tk[(int)($p['awareness_type'] ?? 0)] ?? null; $lv = (int)($p['awareness_level'] ?? 0); if (!$ty || $lv < 2) continue; // Stufe 1 = keine oder geringe Gefahr
    if ($lv >= 4 && ($i0['severity'] ?? '') === 'Extreme') $lv = 5; $lv = min($lv, 5);
    $to = strtotime((string)($i0['expires'] ?? '')) ?: null; if ($to !== null && $to <= $now) continue;
    $from = strtotime((string)($i0['onset'] ?? $i0['effective'] ?? '')) ?: null; $t = [];
    foreach ($a['info'] as $i) { $lg = substr((string)($i['language'] ?? ''), 0, 2); if (!in_array($lg, ['de', 'fr', 'it', 'en'], true)) continue;
      $t[$lg] = ['ev' => mb_substr((string)($i['event'] ?? ''), 0, 80), 'hd' => mb_substr((string)($i['headline'] ?? ''), 0, 200), 'ds' => mb_substr((string)($i['description'] ?? ''), 0, 2000), 'in' => mb_substr((string)($i['instruction'] ?? ''), 0, 1000)]; }
    if (!$t) continue; $nm = []; $ak = [];
    foreach ((array)($i0['area'] ?? []) as $ar) { $nm[] = (string)($ar['areaDesc'] ?? ''); $pl = [];
      foreach ((array)($ar['polygon'] ?? []) as $ps) { $pts = []; foreach (preg_split('/\s+/', trim((string)$ps)) as $c) { $q = explode(',', $c); if (count($q) === 2 && is_numeric($q[0]) && is_numeric($q[1])) $pts[] = [(float)$q[0], (float)$q[1]]; }
        if (count($pts) >= 3) $pl[] = meteoSimpl($pts); }
      if (!$pl) continue; $k = substr(md5(json_encode($pl)), 0, 10); $ak[] = $k;
      if (!isset($areas[$k])) { $la = []; $lo = []; foreach ($pl as $r) foreach ($r as [$x, $y]) { $la[] = $x; $lo[] = $y; } $areas[$k] = ['name' => mb_substr((string)($ar['areaDesc'] ?? ''), 0, 120), 'poly' => $pl, 'bb' => [min($la), min($lo), max($la), max($lo)]]; } }
    if (!$ak) continue;
    $warn[] = ['id' => mb_substr((string)($a['identifier'] ?? ''), 0, 120), 'type' => $ty, 'lvl' => $lv, 'from' => $from, 'to' => $to, 'sent' => strtotime((string)($a['sent'] ?? '')) ?: null,
               'area' => mb_substr(implode(', ', array_filter($nm)), 0, 200), 'ak' => $ak, 't' => $t]; }
  usort($warn, fn($x, $y) => [$y['lvl'], $x['from'] ?? 0] <=> [$x['lvl'], $y['from'] ?? 0]);
  return ['warn' => $warn, 'areas' => $areas]; }
// Douglas-Peucker in Grad (genügt für die Anzeige), Ring bleibt geschlossen
function meteoSimpl($p) { if (count($p) < 8) return array_map(fn($x) => [round($x[0], 4), round($x[1], 4)], $p);
  $keep = array_fill(0, count($p), false); $keep[0] = $keep[count($p) - 1] = true; $st = [[0, count($p) - 1]];
  while ($st) { [$a, $b] = array_pop($st); $dx = $p[$b][1] - $p[$a][1]; $dy = $p[$b][0] - $p[$a][0]; $l = sqrt($dx * $dx + $dy * $dy); $mx = 0; $mi = -1;
    for ($i = $a + 1; $i < $b; $i++) { $d = $l > 0 ? abs($dy * ($p[$i][1] - $p[$a][1]) - $dx * ($p[$i][0] - $p[$a][0])) / $l : hypot($p[$i][0] - $p[$a][0], $p[$i][1] - $p[$a][1]); if ($d > $mx) { $mx = $d; $mi = $i; } }
    if ($mi >= 0 && $mx > METEO_SIMPL) { $keep[$mi] = true; $st[] = [$a, $mi]; $st[] = [$mi, $b]; } }
  $o = []; foreach ($p as $i => $x) if ($keep[$i]) $o[] = [round($x[0], 4), round($x[1], 4)];
  return count($o) >= 4 ? $o : array_map(fn($x) => [round($x[0], 4), round($x[1], 4)], $p); }
// aktuelle Warnungen der eingeschalteten Gefahrentypen ab der Mindeststufe (abgelaufene fallen weg, auch zwischen zwei Abrufen)
function meteoList() { $d = meteoData(); $c = meteoCfg(); $now = time();
  $w = array_values(array_filter((array)($d['data']['warn'] ?? []), fn($x) => !empty($c['types'][$x['type']]) && $x['lvl'] >= $c['min'] && ($x['to'] === null || $x['to'] > $now)));
  return [$w, (array)($d['data']['areas'] ?? []), $d]; }
// Punkt in Polygon (Strahlverfahren), Ringe als [[lat, lon], …]
function meteoIn1($la, $lo, $ring) { $in = false; $n = count($ring);
  for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) { [$yi, $xi] = $ring[$i]; [$yj, $xj] = $ring[$j]; if ((($yi > $la) !== ($yj > $la)) && ($lo < ($xj - $xi) * ($la - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) $in = !$in; }
  return $in; }
// Abstand eines Punkts zum Gebiet in Metern (0 = innen), grob über die Eckpunkte; nur bis $max genau
function meteoDist($la, $lo, $ar, $max) { $bb = $ar['bb']; $dg = $max / 111000;
  if ($la < $bb[0] - $dg || $la > $bb[2] + $dg || $lo < $bb[1] - $dg * 1.5 || $lo > $bb[3] + $dg * 1.5) return INF;
  foreach ($ar['poly'] as $r) if (meteoIn1($la, $lo, $r)) return 0; if ($max <= 0) return INF; $m = INF;
  foreach ($ar['poly'] as $r) foreach ($r as [$y, $x]) $m = min($m, hav($la, $lo, $y, $x)); return $m; }
// Bezugspunkte des Einsatzes: PLS (hydroRefs: Einsatz und Rettlinge) und die Standorte der Einsatzkräfte (höchstens 2 h alt)
function meteoRefs($inc) { global $db; $o = []; foreach (hydroRefs($inc) as $p) $o[] = [$p[0], $p[1], 'pls'];
  $s = $db->prepare("SELECT lat,lon FROM participants WHERE incident_id=? AND left_at IS NULL AND mode<>'declined' AND lat IS NOT NULL AND loc_at>?"); $s->execute([(int)$inc['id'], time() - 7200]);
  foreach ($s->fetchAll() as $r) $o[] = [(float)$r['lat'], (float)$r['lon'], 'team'];
  return $o; }
// Warnungen, die den Einsatz betreffen: Warnung ohne Polygone + at (pls|team: wer im Gebiet ist)
function meteoRel($inc) { [$W, $A] = meteoList(); if (!$W) return []; $refs = meteoRefs($inc); if (!$refs) return []; $km = meteoCfg()['near_km'] * 1000; $o = [];
  foreach ($W as $w) { $at = [];
    foreach ($w['ak'] as $k) if (isset($A[$k])) foreach ($refs as [$la, $lo, $who]) if (!in_array($who, $at, true) && meteoDist($la, $lo, $A[$k], $km) <= $km) $at[] = $who;
    if ($at) { unset($w['ak']); $o[] = $w + ['at' => $at]; } }
  return $o; }
// Zeile fürs Log und den Push (Deutsch wie das ganze Log): «Gewitter, Stufe 3 (erhebliche Gefahr), gültig 29.11. 14:00 bis 29.11. 18:00, Gebiet Luzern»
function meteoText($w) { $t = $w['t']['de'] ?? reset($w['t']);
  return ($t['ev'] !== '' ? $t['ev'] : METEO_TYPES[$w['type']][1]) . ', Stufe ' . $w['lvl'] . ' (' . (METEO_LVL[$w['lvl']] ?? '') . ')'
    . ($w['from'] && $w['from'] > time() ? ', ab ' . hm($w['from']) : '') . ($w['to'] ? ', bis ' . hm($w['to']) : '') . ($w['area'] !== '' ? ', Gebiet ' . $w['area'] : ''); }
// neue oder höhere Warnungen seit der letzten Prüfung: Log ohne Person, Push an die Teilnehmenden, Meldung in alerts (meteo_seen.al).
// Schlüssel je Gefahrentyp und Gebiet (MeteoSchweiz ersetzt Warnungen bei Änderungen durch neue mit anderer Kennung): gemeldet wird nur, was neu ist oder steigt.
function meteoCheck($id) { global $db, $now; $s = $db->prepare("SELECT * FROM incidents WHERE id=? AND ended_at IS NULL"); $s->execute([(int)$id]); $inc = $s->fetch(); $s->closeCursor();
  if (!$inc || !feature($inc, 'meteo')) return; $c = meteoCfg(); $rel = meteoRel($inc); $seen = json_decode((string)($inc['meteo_seen'] ?? ''), true) ?: [];
  $W = (array)($seen['w'] ?? []); $al = array_values(array_filter((array)($seen['al'] ?? []), fn($a) => $now - (int)$a['at'] <= METEO_ALERT_S)); $new = [];
  foreach ($W as $k => $x) if ($x[1] !== null && $x[1] <= $now) unset($W[$k]); // abgelaufen: eine spätere Warnung im selben Gebiet ist wieder neu
  foreach ($rel as $w) { $k = $w['type'] . '|' . $w['area']; $old = $W[$k] ?? null; $W[$k] = [max($w['lvl'], (int)($old[0] ?? 0)), $w['to']]; if ($old && $old[0] >= $w['lvl']) continue; $new[] = [$w, $old ? (int)$old[0] : 0]; }
  if (!$new && $W == ($seen['w'] ?? []) && count($al) === count((array)($seen['al'] ?? []))) return;
  $to = []; if ($new && $c['note']) { $q = $db->prepare("SELECT user_id FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL AND user_id>0"); $q->execute([(int)$id]); $to = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); }
  $lvl = noteLvl($inc, 'msg');
  foreach ($new as [$w, $o]) { $tx = meteoText($w); $tt = $o ? 'Unwetterwarnung erhöht' : 'Unwetterwarnung';
    logev($id, null, 'meteo', ($o ? "Unwetterwarnung MeteoSchweiz erhöht (vorher Stufe $o): " : 'Unwetterwarnung MeteoSchweiz: ') . $tx . (in_array('pls', $w['at'], true) ? '' : ' (Gebiet mit Einsatzkräften)') . '.');
    if (!$c['note']) continue; $tag = 'u:' . (int)$id . ':' . substr(md5($w['type'] . '|' . $w['area'] . '|' . $w['lvl']), 0, 8);
    $al[] = ['tag' => $tag, 't' => $tt, 'b' => $tx, 'lvl' => $lvl === 'none' ? 'low' : $lvl, 'at' => $now];
    if ($lvl !== 'none' && $to) pushTo($to, ['t' => $tt, 'b' => $tx . '. Quelle: MeteoSchweiz.', 'tag' => $tag] + pushLvl($lvl)); }
  if ($new) alog('info', 'meteo', 'Unwetterwarnung im Einsatz gemeldet', ['incident' => (int)$id, 'n' => count($new)]);
  $db->prepare("UPDATE incidents SET meteo_seen=? WHERE id=?")->execute([json_encode(['w' => $W, 'al' => $al], JSON_UNESCAPED_UNICODE), (int)$id]); }
// im Polling: höchstens alle METEO_CHK_S je Einsatz im Nachlauf (Sperre über das UPDATE)
function meteoPoll($inc) { global $db, $now; $id = (int)$inc['id'];
  $u = $db->prepare("UPDATE incidents SET meteo_chk=? WHERE id=? AND (meteo_chk IS NULL OR meteo_chk<?)"); $u->execute([$now, $id, $now - METEO_CHK_S]);
  if ($u->rowCount()) after(fn() => meteoCheck($id)); }
// Meldungen der letzten METEO_ALERT_S für alerts in incident/state
function meteoAlerts($inc) { global $now; $s = json_decode((string)($inc['meteo_seen'] ?? ''), true) ?: [];
  return array_values(array_map(fn($a) => array_diff_key($a, ['at' => 1]), array_filter((array)($s['al'] ?? []), fn($a) => $now - (int)$a['at'] <= METEO_ALERT_S))); }
// incident/state: betroffene Warnungen mit Stand
function meteoState($inc) { $rel = meteoRel($inc); $d = meteoData(); return ['warn' => $rel, 'at' => (int)($d['at'] ?? 0) ?: null, 'err' => $d['data'] === null ? 'Warnungen nicht abrufbar' : null]; }

// Routen: meteo, meteo/status, meteo/test
function meteoRoute($route) { global $in;
 switch ($route) {
 default: return;
 case 'meteo': // Karte: alle aktuellen Warnungen mit Gebieten; im Einsatz mit der Funktion, ohne Einsatz, solange sie für einen Einsatztyp an und «ohne Einsatz» eingeschaltet ist
  $inc = activeIncident(); $c = meteoCfg(); $fi = $inc && feature($inc, 'meteo');
  if (!$fi && !($c['home'] && meteoOn())) fail('Unwetterwarnungen sind ausgeschaltet', 403);
  [$W, $A, $d] = meteoList(); $used = []; foreach ($W as $w) foreach ($w['ak'] as $k) if (isset($A[$k])) $used[$k] = $A[$k];
  out(['warn' => $W, 'areas' => (object)$used, 'at' => (int)($d['at'] ?? 0) ?: null, 'types' => array_map(fn($t) => $t[1], METEO_TYPES), 'lvl' => METEO_LVL,
       'err' => !array_filter($c['src']) ? 'Keine Datenquelle eingeschaltet (Verwaltung → Unwetterwarnungen)' : ($d['data'] === null ? 'Warnungen nicht abrufbar' : null)]);
 case 'meteo/status': need('cfg_map'); // Verwaltung: Stand, «Jetzt abrufen» mit fresh=1
  $t = microtime(true); $d = meteoData(!empty($in['fresh'])); $ms = (int)((microtime(true) - $t) * 1000); [$W] = meteoList();
  out(['all' => count((array)($d['data']['warn'] ?? [])), 'shown' => count($W), 'at' => (int)($d['at'] ?? 0) ?: null, 'fail_at' => (int)($d['fail_at'] ?? 0) ?: null, 'ms' => $ms, 'status' => (object)meteoStat()]);
 case 'meteo/test': need('cfg_map'); // Verwaltung: Quelle direkt abfragen (ohne Zwischenspeicher)
  $k = (string)($in['src'] ?? ''); if (!isset(METEO_SOURCES[$k])) fail('Unbekannte Datenquelle');
  $t = microtime(true); $r = meteoSrc($k); $ms = (int)((microtime(true) - $t) * 1000);
  if ($r === null) out(['ok' => false, 'ms' => $ms, 'err' => meteoStat()[$k]['err'] ?? null]);
  $ex = $r['warn'][0] ?? null; out(['ok' => true, 'ms' => $ms, 'warn' => count($r['warn']), 'areas' => count($r['areas']), 'example' => $ex ? meteoText($ex) : null]);
 }
 fail('Unbekannte Route', 404);
}
