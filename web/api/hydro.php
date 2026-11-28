<?php
// Pegel & Abfluss, Messstationen des BAFU (Issue #125)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in hydroRoute() (vor dem switch aufgerufen).

// Messstationen und aktuelle Werte der Hydrologie des BAFU direkt von hydrodaten.admin.ch (offene Daten, Quellenangabe «BAFU»), immer über den Server mit Datei-Cache
// in api/data/hydro/bafu.json: Stationen und Messwerte aller Stationen in einem Abruf alle HYDRO_TTL (hydroBafu, hydroLocs, hydroLatest). Funktion «hydro» je Einsatztyp.
// Einsatz: zu Beginn (sobald ein PLS bekannt ist, Auslöser im Polling) und am Ende die Werte der nächsten Stationen um die PLS ins Log und in inc_hydro (hydroLog).
// Persönliche Stationen: users.hydro (JSON-Liste der Stations-IDs), im Menü der Einsatz-App und auf der Karte. Steht vor legal.
const HYDRO_API = 'https://api.existenz.ch/apiv1/hydro/'; // Schnittstelle (Quelle «api»)
const HYDRO_Q = 'app=swiftwater.rescue&version=0.1';
const HYDRO_WEB = 'https://www.hydrodaten.admin.ch/web-hydro-maps/'; // GeoJSON der Karte auf hydrodaten.admin.ch (Quelle «web»)
// Quellen in der Reihenfolge des Vorrangs, Angaben für Verwaltung und legal.html
const HYDRO_SOURCES = [
  'api' => ['name' => 'api.existenz.ch (Schnittstelle)', 'site' => 'https://api.existenz.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»',
            'note' => 'Gratis, ohne Schlüssel, privat betrieben (Existenz.ch), stellt die Daten des BAFU als Schnittstelle bereit: Abfluss, Pegel, Wassertemperatur, ohne Gefahrenstufe. Kein Anspruch auf Verfügbarkeit. Hat Vorrang.'],
  'web' => ['name' => 'hydrodaten.admin.ch (Webseite des BAFU)', 'site' => 'https://www.hydrodaten.admin.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»',
            'note' => 'Daten der Karte auf der Webseite des BAFU (keine dokumentierte Schnittstelle, der Aufbau kann sich ohne Ankündigung ändern), mit Gefahrenstufe und Einordnung. Ergänzt die Schnittstelle und springt ein, wenn sie nicht antwortet.'],
  // Quellen für die Fliessgeschwindigkeit (Issue #254, flow.php), nicht Teil des Abrufs der Messwerte
  'bafu' => ['name' => 'BAFU-Datenplattform (data.bafu.admin.ch)', 'site' => 'https://data.bafu.admin.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»', 'flow' => 1,
            'note' => 'Dokumentierte Schnittstelle des BAFU: Stundenwerte für die Kennlinien, Querprofile, Längenprofile und Bauwerke der Flussvermessung. Höchstens 500 Abfragen in 5 Minuten; die Kennlinien werden nachts neu berechnet.'],
  'fc' => ['name' => 'BAFU-Hochwasservorhersage (hydrodaten.admin.ch)', 'site' => 'https://www.hydrodaten.admin.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»', 'flow' => 1,
            'note' => 'Abflussvorhersage für rund 50 Stationen an grösseren Flüssen, bis 5 Tage, mit Spannweite (Median, Min./Max.). Ausgegeben mehrmals täglich, ohne Gewähr.'],
];
const HYDRO_OLD = 86400; // ältere Messwerte gelten als nicht aktuell
const HYDRO_TTL = 300; // Messwerte zwischenspeichern (BAFU misst alle 10 Minuten)
const HYDRO_MAX = 20;  // persönliche Messstationen je Person
const HYDRO_NUM = ['radius_km' => [15, 1, 100], 'n' => [3, 1, 10]]; // [Standard, Minimum, Maximum]: Umkreis um jeden PLS, Stationen je PLS
const HYDRO_DEFAULT = ['radius_km' => 15, 'n' => 3, 'lakes' => 0, 'src' => ['api' => 1, 'web' => 1, 'bafu' => 1, 'fc' => 1]];
const HYDRO_ID = '/^[A-Za-z0-9_-]{1,12}$/';
function hydroCfg() { $v = json_decode(setting('hydro', ''), true); $v = is_array($v) ? $v : []; $c = HYDRO_DEFAULT;
  foreach (HYDRO_NUM as $k => [$d, $lo, $hi]) if (is_numeric($v[$k] ?? null)) $c[$k] = (int)min(max((float)$v[$k], $lo), $hi);
  if (isset($v['lakes'])) $c['lakes'] = $v['lakes'] ? 1 : 0;
  foreach (HYDRO_SOURCES as $k => $x) if (isset($v['src'][$k])) $c['src'][$k] = $v['src'][$k] ? 1 : 0;
  return $c; }
function hydroIn($v) { if (!is_array($v)) fail('Ungültige Einstellung'); $o = [];
  foreach (HYDRO_NUM as $k => [$d, $lo, $hi]) { if (!is_numeric($v[$k] ?? null) || $v[$k] < $lo || $v[$k] > $hi) fail("Wert ausserhalb des Bereichs ($lo–$hi)"); $o[$k] = (int)$v[$k]; }
  $o['lakes'] = empty($v['lakes']) ? 0 : 1; $o['src'] = [];
  foreach (HYDRO_SOURCES as $k => $x) $o['src'][$k] = isset($v['src'][$k]) ? (empty($v['src'][$k]) ? 0 : 1) : hydroCfg()['src'][$k];
  return $o; }
// Datei-Cache mit Sperre: gültig ttl Sekunden, sonst neu holen (fetch liefert Daten oder null); bei Fehlschlag die bisherigen Daten und eine Minute Pause
function hydroFile($name, $ttl, $fetch) { $dir = __DIR__ . '/data/hydro'; if (!is_dir($dir)) @mkdir($dir, 0775, true); $f = "$dir/$name.json";
  $rd = function () use ($f) { clearstatcache(true, $f); $d = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null; return is_array($d) ? $d : null; };
  $fresh = fn($d) => $d && (time() - (int)($d['at'] ?? 0) < $ttl || time() - (int)($d['fail_at'] ?? 0) < 60);
  $d = $rd(); if ($fresh($d)) return $d;
  $lk = @fopen("$f.lock", 'c'); if ($lk) flock($lk, LOCK_EX);
  $d = $rd();
  if (!$fresh($d)) { $t = microtime(true); $n = $fetch();
    $d = $n !== null ? ['at' => time(), 'data' => $n, 'ms' => (int)((microtime(true) - $t) * 1000)] : ($d ?: ['at' => 0, 'data' => null]) + ['fail_at' => time()];
    if ($n === null) $d['fail_at'] = time();
    if (file_put_contents("$f.tmp", json_encode($d, JSON_UNESCAPED_UNICODE)) !== false) rename("$f.tmp", $f); }
  if ($lk) flock($lk, LOCK_UN);
  return $d; }
// Quellen (Feedback zu #125), je in der Verwaltung schaltbar: «api» = Schnittstelle api.existenz.ch (Vorrang), «web» = Daten der Karte auf hydrodaten.admin.ch.
// Ein Abruf alle HYDRO_TTL: zuerst die API; die Webseite ergänzt, was der API fehlt (Gefahrenstufe, Einordnung, Stationen), und springt ganz ein, wenn die API nicht antwortet.
// Werte der API gehen immer vor. Bei Fehlschlag aller Quellen gelten die bisherigen Daten. Stand je Quelle in api/data/hydro/status.json (hydroStat).
function hydroBafu() { return hydroFile('bafu', HYDRO_TTL, function () { $on = hydroCfg()['src']; $locs = []; $vals = []; $ok = false;
    foreach (array_keys(HYDRO_SOURCES) as $k) { if (empty($on[$k]) || !empty(HYDRO_SOURCES[$k]['flow'])) continue; $r = hydroSrc($k); if (!$r) continue; $ok = true;
      foreach ($r['locs'] as $i => $s) $locs[$i] ??= $s;
      foreach ($r['vals'] as $i => $v) $vals[$i] = ($vals[$i] ?? []) + $v; } // vorhandene Werte (aus der API) bleiben
    return $ok && $locs ? ['locs' => $locs, 'vals' => $vals] : null; }); }
// eine Quelle abfragen und den Stand festhalten: ['locs' => …, 'vals' => …] oder null
function hydroSrc($k) { $t = microtime(true); $err = null;
  try { $r = ['api' => 'hydroApi', 'web' => 'hydroWeb', 'bafu' => 'flowSrcBafu', 'fc' => 'flowSrcFc'][$k](); } catch (Throwable $e) { $r = null; $err = $e->getMessage(); }
  if (!$r && !$err) $err = 'keine gültige Antwort';
  if (!$r) alog('warn', 'hydro', 'Quelle ohne Antwort: ' . (HYDRO_SOURCES[$k]['name'] ?? $k), ['err' => mb_substr((string)$err, 0, 200)]); // Applikationslog (Issue #139)
  hydroStat($k, ['ok' => $r ? 1 : 0, 'ms' => (int)((microtime(true) - $t) * 1000), 'err' => $err, 'stations' => $r ? count($r['locs']) : 0, 'values' => $r ? count($r['vals']) : 0]);
  return $r; }
function hydroStat($k = null, $v = null) { $f = __DIR__ . '/data/hydro/status.json'; $d = json_decode((string)@file_get_contents($f), true) ?: [];
  if ($k === null) return $d; $v['at'] = time(); $v['ok_at'] = $v['ok'] ? time() : ($d[$k]['ok_at'] ?? null); $d[$k] = $v;
  @file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX); return $d; }
// API: Stationsliste 7 Tage zwischengespeichert, Messwerte aller Stationen in einer Abfrage
function hydroApi() {
  $d = hydroFile('api_locs', 7 * 86400, function () {
    $j = json_decode((string)http_get(HYDRO_API . 'locations?' . HYDRO_Q), true); if (!is_array($j['payload'] ?? null)) return null; $o = [];
    foreach ($j['payload'] as $k => $e) { $x = $e['details'] ?? null; if (!is_array($x) || !is_numeric($x['lat'] ?? null) || !is_numeric($x['lon'] ?? null)) continue;
      $id = (string)($x['id'] ?? $k); if (!preg_match(HYDRO_ID, $id)) continue;
      $o[$id] = ['id' => $id, 'name' => mb_substr((string)($x['name'] ?? $id), 0, 80), 'water' => mb_substr((string)($x['water-body-name'] ?? ''), 0, 80), 'type' => ($x['water-body-type'] ?? '') === 'lake' ? 'lake' : 'river', 'lat' => (float)$x['lat'], 'lon' => (float)$x['lon']]; }
    return $o ?: null; });
  $locs = is_array($d['data'] ?? null) ? $d['data'] : []; if (!$locs) return null;
  $j = json_decode((string)http_get(HYDRO_API . 'latest?' . HYDRO_Q), true); if (!is_array($j['payload'] ?? null)) return null; $o = []; $old = time() - HYDRO_OLD;
  foreach ($j['payload'] as $r) { $l = (string)($r['loc'] ?? ''); $p = (string)($r['par'] ?? ''); if ($l === '' || !is_numeric($r['val'] ?? null) || !is_numeric($r['timestamp'] ?? null) || $r['timestamp'] < $old) continue;
    $k = ['flow' => 'flow', 'flow_ls' => 'flow', 'height' => 'height', 'height_abs' => 'level', 'temperature' => 'temp'][$p] ?? null; if (!$k) continue;
    $v = (float)$r['val']; if ($p === 'flow_ls') { if (isset($o[$l]['flow'])) continue; $v /= 1000; }
    $o[$l][$k] = round($v, 4); $o[$l]['at'] = max((int)($o[$l]['at'] ?? 0), (int)$r['timestamp']); }
  return ['locs' => $locs, 'vals' => $o]; }
// Webseite: GeoJSON der Karte auf hydrodaten.admin.ch (LV95), Abfluss/Pegel mit Schwellen der Gefahrenstufen und Einordnung, dazu die Wassertemperatur
function hydroWeb() { $locs = []; $vals = [];
    $num = fn($x) => is_string($x) && preg_match('/^\s*(-?\d+(?:\.\d+)?)/', $x, $m) ? (float)$m[1] : (is_numeric($x) ? (float)$x : null);
    $ts = fn($x) => is_string($x) && ($t = strtotime($x)) ? $t : null; $old = time() - HYDRO_OLD;
    foreach (['pq', 'temperature'] as $n) { $j = json_decode((string)http_get(HYDRO_WEB . "hydro_sensor_$n.geojson"), true); if (!is_array($j['features'] ?? null)) return null;
      $leg = $j['meta']['de']['legend'] ?? [];
      foreach ($j['features'] as $f) { $p = $f['properties'] ?? []; $id = (string)($p['key'] ?? ''); $c = $f['geometry']['coordinates'] ?? null;
        if (!preg_match(HYDRO_ID, $id) || !is_array($c) || !is_numeric($c[0] ?? null) || !is_numeric($c[1] ?? null)) continue;
        if (!isset($locs[$id])) { [$la, $lo] = lv95ll((float)$c[0], (float)$c[1]); $w = trim((string)($p['hydro_body_name'] ?? '')); $lb = trim((string)($p['label'] ?? $p['name'] ?? $id));
          $nm = $w !== '' && str_starts_with($lb, "$w - ") ? substr($lb, strlen($w) + 3) : $lb;
          $locs[$id] = ['id' => $id, 'name' => mb_substr($nm, 0, 80), 'water' => mb_substr($w, 0, 80), 'type' => ($p['kind'] ?? '') === 'lake' || str_starts_with((string)($p['icon'] ?? ''), 'lake') ? 'lake' : 'river', 'lat' => round($la, 6), 'lon' => round($lo, 6)]; }
        if (!empty($p['failure_text'])) continue; $v = &$vals[$id]; $v = (array)$v;
        $put = function ($k, $x, $t) use (&$v, $old) { if ($x === null || !$t || $t < $old) return; $v[$k] = round($x, 4); $v['at'] = max((int)($v['at'] ?? 0), $t); };
        if ($n === 'temperature') { $put('temp', $num($p['last_value'] ?? null), $ts($p['last_measured_at'] ?? null)); unset($v); continue; }
        $q = $num($p['sensor_discharge_last_value'] ?? null); $qu = (string)($p['sensor_discharge_last_value'] ?? '');
        if ($q !== null && str_ends_with($qu, 'l/s')) $q /= 1000; $put('flow', $q, $ts($p['sensor_discharge_measured_at'] ?? null));
        $h = $num($p['sensor_waterlevel_last_value'] ?? null); $hu = (string)($p['sensor_waterlevel_last_value'] ?? '');
        $put(str_contains($hu, 'ü.M') ? 'height' : 'level', $h, $ts($p['sensor_waterlevel_measured_at'] ?? null));
        // Gefahrenstufe 1–5 aus den Schwellen wl_1 … wl_4 (gleiche Grösse wie der Hauptwert), Einordnung des BAFU (sehr tief … sehr hoch)
        $mv = ($p['metric'] ?? '') === 'masl' ? ($v['height'] ?? null) : ($v['flow'] ?? null);
        if ($mv !== null) { $g = 1; $ok = false; $wl = []; foreach ([1, 2, 3, 4] as $i) { $w = $num($p["wl_$i"] ?? null); if ($w === null) continue; $ok = true; if (str_ends_with((string)$p["wl_$i"], 'l/s')) $w /= 1000; if ($mv >= $w) $g = $i + 1; $wl[$i - 1] = round($w, 3); } if ($ok) $v['danger'] = $g; if ($ok && ($p['metric'] ?? '') !== 'masl') $v['wl'] = array_replace([null, null, null, null], $wl); }
        if (isset($v['at']) && preg_match('/level_(\d)$/', (string)($p['icon'] ?? ''), $m) && isset($leg["level_$m[1]"])) $v['cls'] = mb_substr((string)$leg["level_$m[1]"], 0, 30);
        if (!$v) unset($vals[$id]); unset($v); } }
    return $locs ? ['locs' => $locs, 'vals' => $vals] : null; }
// Messstationen: {id: {id, name, water, type (river|lake), lat, lon}}
function hydroLocs() { $d = hydroBafu(); return is_array($d['data']['locs'] ?? null) ? $d['data']['locs'] : []; }
// aktuelle Werte je Station: flow (m³/s), height (Pegel m ü. M.), level (Pegel in m über dem Nullpunkt), temp (°C), danger (Gefahrenstufe 1–5), cls (Einordnung), at (Messzeit)
function hydroLatest() { $d = hydroBafu(); return [is_array($d['data']['vals'] ?? null) ? $d['data']['vals'] : [], $d]; }
function hydroRow($s, $L) { $v = $L[$s['id']] ?? []; return $s + ['flow' => $v['flow'] ?? null, 'height' => $v['height'] ?? null, 'level' => $v['level'] ?? null, 'temp' => $v['temp'] ?? null, 'danger' => $v['danger'] ?? null, 'cls' => $v['cls'] ?? null, 'at' => $v['at'] ?? null]; }
function hydroName($r) { return ($r['water'] !== '' ? $r['water'] . ', ' : '') . $r['name']; }
function hydroNum($x, $d) { return number_format($x, $d, '.', '’'); }
function hydroText($r) { $p = [];
  if ($r['flow'] !== null) $p[] = 'Abfluss ' . hydroNum($r['flow'], $r['flow'] < 1 ? 3 : ($r['flow'] < 10 ? 2 : 1)) . ' m³/s';
  if ($r['height'] !== null) $p[] = 'Pegel ' . hydroNum($r['height'], 2) . ' m ü. M.';
  if ($r['level'] !== null) $p[] = 'Pegel ' . hydroNum($r['level'], 2) . ' m';
  if ($r['temp'] !== null) $p[] = 'Wassertemperatur ' . hydroNum($r['temp'], 1) . ' °C';
  if (($r['danger'] ?? null) !== null) $p[] = 'Gefahrenstufe ' . $r['danger'];
  if (!empty($r['cls'])) $p[] = (($r['type'] ?? '') === 'lake' ? 'Wasserstand ' : 'Abfluss ') . mb_strtolower($r['cls']);
  return $p ? implode(', ', $p) . ($r['at'] ? ', Messung ' . hm($r['at']) : '') : 'keine aktuellen Messwerte'; }
// Bezugspunkte des Einsatzes: PLS des Einsatzes und aller Rettlinge (auch gefundene: auch dort war das Wasser relevant)
function hydroRefs($inc) { $o = []; if ($inc['lat'] !== null) $o[] = [(float)$inc['lat'], (float)$inc['lon']];
  if (feature($inc, 'res')) foreach (incRescuees((int)$inc['id']) as $r) if ($r['pls_lat'] !== null) $o[] = [(float)$r['pls_lat'], (float)$r['pls_lon']];
  return $o; }
// je Bezugspunkt die n nächsten Stationen mit Messwerten im Umkreis (Seen nur mit lakes): {id: Station + dist}
function hydroNear($refs, $c, $L) { $sel = []; $locs = hydroLocs();
  foreach ($refs as [$la, $lo]) { $cand = [];
    foreach ($locs as $s) { if (($s['type'] === 'lake' && !$c['lakes']) || empty($L[$s['id']])) continue; $d = hav($la, $lo, $s['lat'], $s['lon']); if ($d <= $c['radius_km'] * 1000) $cand[] = $s + ['dist' => (int)round($d)]; }
    usort($cand, fn($a, $b) => $a['dist'] <=> $b['dist']);
    foreach (array_slice($cand, 0, $c['n']) as $s) if (!isset($sel[$s['id']]) || $s['dist'] < $sel[$s['id']]['dist']) $sel[$s['id']] = $s; }
  uasort($sel, fn($a, $b) => $a['dist'] <=> $b['dist']); return $sel; }
// Werte ins Log und in inc_hydro (phase start|end); false = BAFU nicht erreichbar (zu Beginn erneut versuchen)
function hydroLog($id, $phase) { global $db, $now;
  $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)$id]); $inc = $s->fetch(); $s->closeCursor(); if (!$inc || !feature($inc, 'hydro')) return true;
  $c = hydroCfg(); $refs = hydroRefs($inc); $W = $phase === 'start' ? 'zu Beginn' : 'am Einsatzende';
  [$L] = hydroLatest(); $locs = hydroLocs();
  if (!$L || !$locs) { if ($phase === 'end') logev($id, null, 'hydro', "Pegel und Abfluss $W: Messwerte des BAFU nicht abrufbar"); return false; }
  $sel = hydroNear($refs, $c, $L);
  if ($phase === 'end') { // dieselben Stationen wie zu Beginn, dazu die nächsten um die PLS am Ende
    $q = $db->prepare("SELECT DISTINCT station FROM inc_hydro WHERE incident_id=? AND phase='start'"); $q->execute([(int)$id]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $sid) if (!isset($sel[$sid]) && isset($locs[$sid])) { $d = null; foreach ($refs as [$la, $lo]) { $x = hav($la, $lo, $locs[$sid]['lat'], $locs[$sid]['lon']); $d = $d === null ? $x : min($d, $x); } $sel[$sid] = $locs[$sid] + ['dist' => $d === null ? null : (int)round($d)]; } }
  if (!$sel) { if ($refs) logev($id, null, 'hydro', "Pegel und Abfluss $W: keine Messstation des BAFU im Umkreis von {$c['radius_km']} km um den PLS"); return true; }
  $ins = $db->prepare("INSERT INTO inc_hydro(incident_id,phase,ts,station,name,water,lat,lon,dist,flow,height,level,temp,danger,at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
  foreach ($sel as $st) { $r = hydroRow($st, $L);
    $ins->execute([(int)$id, $phase, $now, $r['id'], $r['name'], $r['water'], $r['lat'], $r['lon'], $r['dist'], $r['flow'], $r['height'], $r['level'], $r['temp'], $r['danger'], $r['at']]);
    logev($id, null, 'hydro', "Pegel und Abfluss $W – " . ($r['water'] !== '' ? $r['water'] . ', ' : '') . $r['name'] . ($r['dist'] !== null ? ' (' . hydroNum($r['dist'] / 1000, 1) . ' km vom PLS)' : '') . ': ' . hydroText($r)); }
  return true; }
// erfasste Werte eines Einsatzes für incident/state und die Verwaltung
function hydroInc($id) { global $db; $s = $db->prepare("SELECT phase,ts,station,name,water,lat,lon,dist,flow,height,level,temp,danger,at FROM inc_hydro WHERE incident_id=? ORDER BY id"); $s->execute([(int)$id]);
  return array_map(fn($r) => floats(ints($r, ['ts', 'dist', 'at', 'danger']), ['lat', 'lon']) + ['v' => array_map(fn($x) => $x === null ? null : (float)$x, ['flow' => $r['flow'], 'height' => $r['height'], 'level' => $r['level'], 'temp' => $r['temp']]) + ['danger' => $r['danger']]], $s->fetchAll()); }
function hydroOn() { return (bool)array_filter(featuresAll(), fn($f) => $f['hydro']); } // ohne Einsatz: für einen der Einsatztypen an

// Routen: hydro, hydro/status, hydro/test
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function hydroRoute($route) { global $L, $ex, $i, $ids, $in, $inc, $k, $locs, $ms, $o, $r, $raw, $s, $t;
 switch ($route) {
 default: return;
 case 'hydro': // Messstationen mit aktuellen Werten: ids = Liste der Stations-IDs, ohne ids alle (Auswahl im Profil); alle Angemeldeten, solange die Funktion für einen Einsatztyp an ist
  $inc = activeIncident(); if (!hydroOn() && !($inc && feature($inc, 'hydro'))) fail('Pegel & Abfluss ist ausgeschaltet', 403);
  $locs = hydroLocs(); [$L, $raw] = hydroLatest(); $ids = isset($in['ids']) ? array_slice(array_map('strval', (array)$in['ids']), 0, 60) : array_keys($locs); $o = [];
  foreach ($ids as $i) if (isset($locs[$i])) $o[] = hydroRow($locs[$i], $L);
  out(['stations' => $o, 'at' => (int)($raw['at'] ?? 0) ?: null, 'err' => !array_filter(hydroCfg()['src']) ? 'Keine Datenquelle eingeschaltet (Verwaltung → Pegel & Abfluss)' : (!$locs ? 'Messstationen des BAFU nicht abrufbar' : (!$L ? 'Messwerte des BAFU nicht abrufbar' : null))]);
 case 'hydro/status': need('cfg_map'); // Verwaltung: Stand der Zwischenspeicher, «Jetzt abrufen» mit fresh=1 (verwirft die zwischengespeicherten Messwerte)
  if (!empty($in['fresh'])) @unlink(__DIR__ . '/data/hydro/bafu.json');
  $t = microtime(true); $locs = hydroLocs(); [$L, $raw] = hydroLatest(); $ms = (int)((microtime(true) - $t) * 1000);
  out(['stations' => count($locs), 'rivers' => count(array_filter($locs, fn($s) => $s['type'] === 'river')), 'values' => count($L), 'at' => (int)($raw['at'] ?? 0) ?: null, 'fail_at' => (int)($raw['fail_at'] ?? 0) ?: null, 'ms' => $ms, 'status' => (object)hydroStat()]);
 case 'hydro/test': need('cfg_map'); // Verwaltung: eine Quelle direkt abfragen (ohne Zwischenspeicher der Messwerte), mit Beispiel Aare Brugg (2016)
  $k = (string)($in['src'] ?? ''); if (!isset(HYDRO_SOURCES[$k])) fail('Unbekannte Datenquelle');
  $t = microtime(true); $r = hydroSrc($k); $ms = (int)((microtime(true) - $t) * 1000);
  if (!$r) out(['ok' => false, 'ms' => $ms, 'err' => hydroStat()[$k]['err'] ?? null]);
  $ex = isset($r['locs']['2016']) ? hydroRow($r['locs']['2016'], $r['vals']) : null;
  out(['ok' => true, 'ms' => $ms, 'stations' => count($r['locs']), 'values' => count($r['vals']), 'example' => $ex ? hydroName($ex) . ': ' . hydroText($ex) : null]);
 /* ---------- Gewässernetz aus PostGIS (Issue #131) ---------- */
 }
 fail('Unbekannte Route', 404);
}
