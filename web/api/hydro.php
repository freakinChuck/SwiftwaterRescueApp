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
// [Standard, Minimum, Maximum]: Umkreis um jeden PLS, Stationen je PLS; Warnung bei steigendem Pegel oder Abfluss (Issue #246): Anstieg des Abflusses in %, des Pegels in cm,
// Zeitfenster in Minuten, Umkreis für Stationen flussaufwärts und Schwallbetriebe in km (0 = keine Stationen flussaufwärts, Schwallbetriebe im Umkreis radius_km)
const HYDRO_NUM = ['radius_km' => [15, 1, 100], 'n' => [3, 1, 10], 'rise_pct' => [20, 5, 200], 'rise_cm' => [10, 2, 200], 'rise_min' => [30, 10, 120], 'up_km' => [30, 0, 100]];
const HYDRO_DEFAULT = ['radius_km' => 15, 'n' => 3, 'rise_pct' => 20, 'rise_cm' => 10, 'rise_min' => 30, 'up_km' => 30, 'lakes' => 0, 'rise' => 1, 'rise_danger' => 1, 'src' => ['api' => 1, 'web' => 1, 'bafu' => 1, 'fc' => 1]];
const HYDRO_BOOL = ['lakes', 'rise', 'rise_danger']; // Schalter der Einstellung hydro
const HYDRO_ID = '/^[A-Za-z0-9_-]{1,12}$/';
function hydroCfg() { $v = json_decode(setting('hydro', ''), true); $v = is_array($v) ? $v : []; $c = HYDRO_DEFAULT;
  foreach (HYDRO_NUM as $k => [$d, $lo, $hi]) if (is_numeric($v[$k] ?? null)) $c[$k] = (int)min(max((float)$v[$k], $lo), $hi);
  foreach (HYDRO_BOOL as $k) if (isset($v[$k])) $c[$k] = $v[$k] ? 1 : 0;
  foreach (HYDRO_SOURCES as $k => $x) if (isset($v['src'][$k])) $c['src'][$k] = $v['src'][$k] ? 1 : 0;
  return $c; }
function hydroIn($v) { if (!is_array($v)) fail('Ungültige Einstellung'); $o = []; $old = hydroCfg(); // fehlende Werte bleiben unverändert
  foreach (HYDRO_NUM as $k => [$d, $lo, $hi]) { if (!isset($v[$k])) { $o[$k] = $old[$k]; continue; } if (!is_numeric($v[$k]) || $v[$k] < $lo || $v[$k] > $hi) fail("Wert ausserhalb des Bereichs ({$lo}–{$hi})"); $o[$k] = (int)$v[$k]; }
  foreach (HYDRO_BOOL as $k) $o[$k] = isset($v[$k]) ? (empty($v[$k]) ? 0 : 1) : $old[$k]; $o['src'] = [];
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
  // bekannte Schwallbetriebe im Umkreis (Issue #246)
  if ($phase === 'start') foreach (hydroSurge($inc, $c) as $p) logev($id, null, 'hydro', 'Schwallbetrieb im Umkreis: «' . $p['name'] . '» (' . hydroNum($p['dist'] / 1000, 1) . ' km vom PLS). Pegel und Abfluss können plötzlich steigen.');
  return true; }
// erfasste Werte eines Einsatzes für incident/state und die Verwaltung
function hydroInc($id) { global $db; $s = $db->prepare("SELECT phase,ts,station,name,water,lat,lon,dist,flow,height,level,temp,danger,at FROM inc_hydro WHERE incident_id=? ORDER BY id"); $s->execute([(int)$id]);
  return array_map(fn($r) => floats(ints($r, ['ts', 'dist', 'at', 'danger']), ['lat', 'lon']) + ['v' => array_map(fn($x) => $x === null ? null : (float)$x, ['flow' => $r['flow'], 'height' => $r['height'], 'level' => $r['level'], 'temp' => $r['temp']]) + ['danger' => $r['danger']]], $s->fetchAll()); }
function hydroOn() { return (bool)array_filter(featuresAll(), fn($f) => $f['hydro']); } // ohne Einsatz: für einen der Einsatztypen an

/* ---------- Warnung bei steigendem Pegel oder Abfluss (Issue #246) ---------- */
// Im Nachlauf von incident/state höchstens alle HYDRO_W_S je Einsatz (Sperre incidents.hydro_wchk): die Stationen zu Beginn (inc_hydro) und bis HYDRO_UP_N Stationen
// flussaufwärts mit dem Wert zu Beginn und dem tiefsten Wert im Zeitfenster rise_min vergleichen. Warnung bei einem Anstieg ab rise_pct (Abfluss) bzw. rise_cm (Pegel, nur Stationen ohne Abfluss)
// oder einer höheren Gefahrenstufe des BAFU (rise_danger). Meldung: Log «hydro» ohne Person, Push an alle Teilnehmenden (Stufe hoch), Hinweis in alerts und im Kopf des Menüs.
// Bewusst ohne Empfehlung zur Fliessgeschwindigkeit. Zustand in incidents.hydro_w (JSON): s = Messreihe je Station [[Messzeit, Abfluss, Pegel, Stufe]], b = Wert zu Beginn,
// m = [Name, flussaufwärts], seen = zuletzt gemeldeter Wert je Station und Art, w = Warnungen für den Kopf des Menüs.
const HYDRO_W_S = 300;      // Prüfung höchstens alle 5 Minuten (die Werte werden ebenso lange zwischengespeichert)
const HYDRO_W_KEEP = 10800; // Messreihe und gemeldete Werte der letzten 3 Stunden
const HYDRO_W_SHOW = 3600;  // Warnung so lange im Kopf des Menüs und in alerts
const HYDRO_UP_N = 2;       // zusätzliche Stationen flussaufwärts
const HYDRO_W_MINQ = 0.5;   // Anstieg des Abflusses mindestens 0.5 m³/s (kleine Bäche schwanken stark in Prozent)
// Pegel einer Messung: über dem Nullpunkt, sonst in m ü. M. (beides in Metern, der Anstieg ist vergleichbar)
function hydroLv($v) { return isset($v['level']) ? (float)$v['level'] : (isset($v['height']) ? (float)$v['height'] : null); }
// Stationen flussaufwärts: Fliessgewässer gleichen Namens wie eine Station zu Beginn, im Umkreis up_km um einen PLS, mit kleinerem Abfluss (der Abfluss nimmt flussabwärts zu).
// Ohne Gewässernetz auf dem Server ist das eine Näherung; Seen und Stationen ohne Abfluss fallen weg.
function hydroUp($refs, $base, $c, $L) { if (!$c['up_km'] || !$refs) return []; $locs = hydroLocs(); $cand = [];
  foreach ($base as $sid => $b) { $w = mb_strtolower((string)($b['water'] ?? '')); $q = $L[$sid]['flow'] ?? $b['flow'] ?? null; if ($w === '' || $q === null) continue;
    foreach ($locs as $s) { if (isset($base[$s['id']]) || $s['type'] !== 'river' || mb_strtolower($s['water']) !== $w) continue; $sq = $L[$s['id']]['flow'] ?? null; if ($sq === null || $sq >= $q * 0.98) continue;
      $d = INF; foreach ($refs as [$la, $lo]) $d = min($d, hav($la, $lo, $s['lat'], $s['lon'])); if ($d > $c['up_km'] * 1000) continue;
      if (!isset($cand[$s['id']]) || $d < $cand[$s['id']]['dist']) $cand[$s['id']] = $s + ['dist' => (int)round($d)]; } }
  uasort($cand, fn($a, $b) => $a['dist'] <=> $b['dist']); return array_slice($cand, 0, HYDRO_UP_N, true); }
// bekannte Schwallbetriebe (Kraftwerke): feste Standorte mit einer Eigenschaft der Wirkung surge im Umkreis up_km (sonst radius_km) um einen PLS, nach Distanz
function hydroSurge($inc, $c = null) { $c ??= hydroCfg(); $eff = array_column(array_filter(placeProps(), fn($p) => $p['effect'] === 'surge'), 'id'); if (!$eff) return [];
  $refs = hydroRefs($inc); if (!$refs) return []; $km = ($c['up_km'] ?: $c['radius_km']) * 1000; $o = [];
  $pl = feature($inc, 'place') ? incPlaces($inc) : array_values(array_filter(placesOf(null), fn($r) => $r['active']));
  foreach ($pl as $f) { if (!array_intersect($eff, (array)$f['props']) || $f['lat'] === null) continue; $d = INF; foreach ($refs as [$la, $lo]) $d = min($d, hav($la, $lo, (float)$f['lat'], (float)$f['lon']));
    if ($d <= $km) $o[] = ['id' => (int)$f['id'], 'name' => $f['name'], 'dist' => (int)round($d), 'lat' => (float)$f['lat'], 'lon' => (float)$f['lon']]; }
  usort($o, fn($a, $b) => $a['dist'] <=> $b['dist']); return $o; }
// Anstieg seit dem tiefsten Wert im Zeitfenster, sonst seit Beginn: [Zeitpunkt, Wert, win|start] oder null; $ok prüft, ob der Anstieg von diesem Wert aus reicht
function hydroRise($wnd, $b, $cur, $i, $ok) { $best = null;
  foreach ($wnd as $x) if ($x[$i] !== null && (!$best || $x[$i] < $best[1])) $best = [$x[0], $x[$i], 'win'];
  if ($best && $ok($best[1])) return $best;
  if ($b[$i] !== null && $b[0] < $cur[0] && $ok($b[$i])) return [$b[0], $b[$i], 'start'];
  return null; }
function hydroSince($r, $cur) { return $r[2] === 'win' ? 'in ' . max(1, (int)round(($cur[0] - $r[0]) / 60)) . ' min' : 'seit Beginn (' . (new DateTime('@' . $r[0]))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('H:i') . ')'; }
function hydroWatch($id) { global $db, $now; $s = $db->prepare("SELECT * FROM incidents WHERE id=? AND ended_at IS NULL"); $s->execute([(int)$id]); $inc = $s->fetch(); $s->closeCursor();
  if (!$inc || !feature($inc, 'hydro')) return; $c = hydroCfg(); if (!$c['rise']) return;
  [$L] = hydroLatest(); if (!$L) return;
  $W = json_decode((string)($inc['hydro_w'] ?? ''), true) ?: []; foreach (['s', 'b', 'm', 'seen', 'w'] as $k) $W[$k] = (array)($W[$k] ?? []);
  // Stationen zu Beginn mit ihren Werten aus inc_hydro, dazu flussaufwärts
  $q = $db->prepare("SELECT station,name,water,flow,height,level,danger,at FROM inc_hydro WHERE incident_id=? AND phase='start' ORDER BY id"); $q->execute([(int)$id]); $base = [];
  foreach ($q->fetchAll() as $r) $base[(string)$r['station']] ??= $r;
  if (!$base) return;
  $sel = [];
  foreach ($base as $sid => $r) { $sel[$sid] = 0; $W['m'][$sid] = [hydroName(['water' => (string)$r['water'], 'name' => (string)$r['name']]), 0];
    if (!isset($W['b'][$sid])) $W['b'][$sid] = [(int)$r['at'], $r['flow'] === null ? null : (float)$r['flow'], hydroLv(array_filter(['level' => $r['level'], 'height' => $r['height']], fn($x) => $x !== null)), $r['danger'] === null ? null : (int)$r['danger']]; }
  foreach (hydroUp(hydroRefs($inc), $base, $c, $L) as $sid => $st) { $sel[(string)$sid] = 1; $W['m'][(string)$sid] = [hydroName($st), 1]; }
  foreach (array_keys($W['m']) as $sid) if (!isset($sel[$sid])) unset($W['m'][$sid]);
  $tc = $c['rise_cm'] / 100; $tp = $c['rise_pct'] / 100; $new = [];
  foreach ($sel as $sid => $isUp) { $v = $L[$sid] ?? null; if (!$v || empty($v['at'])) continue;
    $cur = [(int)$v['at'], isset($v['flow']) ? (float)$v['flow'] : null, hydroLv($v), isset($v['danger']) ? (int)$v['danger'] : null];
    $ser = array_values(array_filter((array)($W['s'][$sid] ?? []), fn($x) => $x[0] > $cur[0] - HYDRO_W_KEEP && $x[0] < $cur[0]));
    if (!isset($W['b'][$sid])) $W['b'][$sid] = $cur; // flussaufwärts: der Wert bei der ersten Prüfung gilt als Beginn
    $b = $W['b'][$sid]; $nm = $W['m'][$sid][0]; $wnd = array_values(array_filter($ser, fn($x) => $x[0] >= $cur[0] - $c['rise_min'] * 60));
    $ser[] = $cur; $W['s'][$sid] = $ser;
    // Abfluss in %, mindestens HYDRO_W_MINQ; erneut gemeldet erst, wenn er seit der letzten Meldung nochmals um die Schwelle steigt
    $fl = $cur[1];
    if ($fl !== null && ($r = hydroRise($wnd, $b, $cur, 1, fn($x) => $x > 0 && $fl - $x >= max($x * $tp, HYDRO_W_MINQ)))) { $sn = $W['seen']["$sid|q"] ?? null;
      if (!$sn || $fl >= $sn[1] * (1 + $tp)) { $W['seen']["$sid|q"] = [$now, $fl];
        $new[] = ['q', $sid, $isUp, 'Abfluss steigt', "$nm " . hydroNum($r[1], $r[1] < 10 ? 1 : 0) . ' → ' . hydroNum($fl, $fl < 10 ? 1 : 0) . ' m³/s ' . hydroSince($r, $cur) . ' (+' . round(($fl - $r[1]) / $r[1] * 100) . ' %)']; } }
    // Pegel in cm, nur an Stationen ohne Abfluss (sonst meldet der Abfluss denselben Anstieg)
    $lv = $cur[2];
    if ($fl === null && $lv !== null && ($r = hydroRise($wnd, $b, $cur, 2, fn($x) => $lv - $x >= $tc - 1e-9))) { $sn = $W['seen']["$sid|l"] ?? null;
      if (!$sn || $lv >= $sn[1] + $tc - 1e-9) { $W['seen']["$sid|l"] = [$now, $lv];
        $new[] = ['l', $sid, $isUp, 'Pegel steigt', "$nm +" . round(($lv - $r[1]) * 100) . ' cm ' . hydroSince($r, $cur)]; } }
    // höhere Gefahrenstufe als zu Beginn bzw. als zuletzt gemeldet
    if ($c['rise_danger'] && $cur[3] !== null) { $g0 = max((int)($b[3] ?? 1), (int)(($W['seen']["$sid|g"] ?? [0, 0])[1]));
      if ($cur[3] > $g0) { $W['seen']["$sid|g"] = [$now, $cur[3]]; $new[] = ['g', $sid, $isUp, 'Höhere Gefahrenstufe', "$nm Gefahrenstufe {$cur[3]}" . ($b[3] !== null ? " (zu Beginn {$b[3]})" : '')]; } } }
  foreach ($W['seen'] as $k => $x) if ($x[0] < $now - HYDRO_W_KEEP && !str_ends_with($k, '|g')) unset($W['seen'][$k]);
  foreach (array_keys($W['s']) as $sid) if (!isset($sel[$sid])) unset($W['s'][$sid]);
  $W['w'] = array_values(array_filter($W['w'], fn($x) => $x['at'] > $now - HYDRO_W_SHOW)); $W['at'] = $now;
  if ($new) { $sg = array_slice(hydroSurge($inc, $c), 0, 2); $sx = $sg ? ' Schwallbetrieb im Umkreis: ' . implode(', ', array_map(fn($p) => '«' . $p['name'] . '»', $sg)) . '.' : '';
    $lvl = noteLvl($inc, 'msg'); $lvl = $lvl === 'none' ? 'none' : ($lvl === 'crit' ? 'crit' : 'high');
    $q = $db->prepare("SELECT user_id FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL AND user_id>0"); $q->execute([(int)$id]); $to = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    if ($xp = exPlan($inc)) $to = array_values(array_unique(array_merge($to, exLeads($xp))));
    foreach ($new as [$k, $sid, $isUp, $t, $tx]) { $b = $tx . ($isUp ? ', flussaufwärts' : '') . '.' . $sx; $tag = 'p:' . (int)$id . ':' . substr(md5("$sid|$k|$now"), 0, 8);
      logev($id, null, 'hydro', "$t: $b Quelle BAFU." . ($to && $lvl !== 'none' ? ' Teilnehmende benachrichtigt.' : ''));
      $W['w'][] = ['st' => (string)$sid, 'k' => $k, 't' => $t, 'b' => $b, 'up' => $isUp, 'at' => $now, 'tag' => $tag, 'lvl' => $lvl === 'none' ? 'low' : $lvl];
      if ($lvl !== 'none' && $to) pushTo($to, ['t' => $t, 'b' => $b . ' Quelle: BAFU.', 'tag' => $tag] + pushLvl($lvl)); }
    alog('info', 'hydro', 'Warnung bei steigendem Pegel oder Abfluss', ['incident' => (int)$id, 'n' => count($new)]); }
  $db->prepare("UPDATE incidents SET hydro_w=? WHERE id=?")->execute([json_encode($W, JSON_UNESCAPED_UNICODE), (int)$id]); }
// im Polling: höchstens alle HYDRO_W_S je Einsatz im Nachlauf, erst wenn die Werte zu Beginn erfasst sind
function hydroWatchPoll($inc) { global $db, $now; if (!hydroCfg()['rise']) return; $id = (int)$inc['id'];
  $u = $db->prepare("UPDATE incidents SET hydro_wchk=? WHERE id=? AND hydro_s>0 AND (hydro_wchk IS NULL OR hydro_wchk<?)"); $u->execute([$now, $id, $now - HYDRO_W_S]);
  if ($u->rowCount()) after(fn() => hydroWatch($id)); }
// incident/state: aktuelle Warnungen (neueste zuerst, für den Kopf des Menüs und alerts), überwachte Stationen und Schwallbetriebe im Umkreis
function hydroWatchState($inc) { global $now; $W = json_decode((string)($inc['hydro_w'] ?? ''), true) ?: []; $on = hydroCfg()['rise'];
  $w = $on ? array_values(array_filter((array)($W['w'] ?? []), fn($x) => $x['at'] > $now - HYDRO_W_SHOW)) : [];
  return ['on' => $on, 'warn' => array_map(fn($x) => array_diff_key($x, ['tag' => 1, 'lvl' => 1]), array_reverse($w)), 'alerts' => array_map(fn($x) => ['t' => $x['t'], 'b' => $x['b'], 'tag' => $x['tag'], 'lvl' => $x['lvl']], $w),
    'st' => $on ? array_map(fn($k, $m) => ['id' => (string)$k, 'name' => $m[0], 'up' => (int)$m[1]], array_keys((array)($W['m'] ?? [])), array_values((array)($W['m'] ?? []))) : [],
    'at' => isset($W['at']) ? (int)$W['at'] : null, 'surge' => hydroSurge($inc)]; }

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
