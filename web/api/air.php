<?php
// Helikopter aus ADS-B-Daten (Issue #73, #107, #130)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in airRoute() (vor dem switch aufgerufen).

// Positionen aus offenen ADS-B-Daten, immer über den Server (die Dienste erlauben keine Abfrage aus dem Browser, kein CORS), mit Datei-Cache je Einsatz
// in api/data/air/ (airServe). Alle Quellen sind gratis und ohne Schlüssel, aber nur für nicht-kommerzielle Nutzung gedacht (Vermerk in der Verwaltung).
// Steht vor public/state (public/air). Einstellung air = JSON, fehlende Werte aus AIR_DEFAULT (airCfg).
const AIR_SOURCES = [
  'adsbfi' => ['name' => 'adsb.fi (Open Data)', 'site' => 'https://adsb.fi', 'url' => 'https://opendata.adsb.fi/api/v3/lat/%s/lon/%s/dist/%d',
               'note' => 'Gratis, ohne Schlüssel, höchstens 1 Abfrage pro Sekunde. Nur für nicht-kommerzielle Nutzung.'],
  'adsblol' => ['name' => 'adsb.lol', 'site' => 'https://adsb.lol', 'url' => 'https://api.adsb.lol/v2/point/%s/%s/%d',
               'note' => 'Gratis, ohne Schlüssel. Daten unter der Open Database License (ODbL), Quellenangabe auf der Karte. Für nicht-kommerzielle Nutzung gedacht, Limits kann der Betreiber jederzeit ändern.'],
  'opensky' => ['name' => 'OpenSky Network', 'site' => 'https://opensky-network.org', 'url' => 'https://opensky-network.org/api/states/all?extended=1&lamin=%s&lomin=%s&lamax=%s&lomax=%s',
               'note' => 'Gratis nur für nicht-kommerzielle Nutzung (Forschung, gemeinnützige Zwecke). Ohne Konto nur rund 400 Abfragen pro Tag, das reicht für einen Einsatz nicht lange. Deshalb standardmässig aus, als letzter Rückfall gedacht.'],
];
const AIR_FILTERS = ['rescue' => 'Nur Rettungshelikopter (Liste unten)', 'heli' => 'Alle Helikopter, Rettungshelikopter hervorgehoben', 'all' => 'Alle Luftfahrzeuge (auch Flugzeuge, z. B. Suchflüge)'];
const AIR_APP = ['all' => 'Alle angemeldeten Personen', 'part' => 'Teilnehmende und Einsatzleitung', 'lead' => 'Nur Einsatzleitung', 'off' => 'Niemand'];
// Zahlen: [Standard, Minimum, Maximum]
const AIR_NUM = ['radius_km' => [15, 1, 500], 'max_alt_ft' => [10000, 500, 60000], 'max_age_s' => [60, 10, 600], 'trail_min' => [5, 0, 60], 'cache_s' => [5, 2, 120], 'home_km' => [0, 0, 500]]; // home_km: ohne Einsatz um die festen Standorte (Issue #130), 0 = aus
const AIR_DEFAULT = ['on' => 1, 'src' => ['adsbfi', 'adsblol'], 'order' => ['adsbfi', 'adsblol', 'opensky'], 'filter' => 'heli', 'app' => 'all', 'public' => 0, 'replay' => 1, 'rescue' => [['k' => 'RGA', 'n' => 'Rega'], ['k' => 'AAA', 'n' => 'Alpine Air Ambulance']]];
const AIR_MAX_M = 463000; // grösster Abfrageradius der Dienste (250 Seemeilen); ein grösserer Umkreis wird nur bis dahin abgefragt
const AIR_BACKOFF_S = 20; // nach einem Fehlschlag aller Quellen so lange nicht erneut abfragen
const AIR_REPLAY_S = 5;   // Aufzeichnung fürs Replay: höchstens ein Punkt je Luftfahrzeug in diesem Abstand
function airCfg() { $v = json_decode(setting('air', ''), true); $v = is_array($v) ? $v : []; $c = AIR_DEFAULT; $ks = array_keys(AIR_SOURCES);
  $c['order'] = array_values(array_unique(array_merge(array_values(array_intersect(array_filter((array)($v['order'] ?? []), 'is_string'), $ks)), AIR_DEFAULT['order'], $ks)));
  $c['src'] = array_values(array_intersect($c['order'], is_array($v['src'] ?? null) ? $v['src'] : AIR_DEFAULT['src'])); // eingeschaltete in der Reihenfolge
  foreach (['filter' => AIR_FILTERS, 'app' => AIR_APP] as $k => $o) if (is_string($v[$k] ?? null) && isset($o[$v[$k]])) $c[$k] = $v[$k];
  foreach (AIR_NUM as $k => [$d, $lo, $hi]) $c[$k] = is_numeric($v[$k] ?? null) ? (int)min(max((float)$v[$k], $lo), $hi) : $d;
  foreach (['on', 'public', 'replay'] as $k) if (isset($v[$k])) $c[$k] = $v[$k] ? 1 : 0;
  if (is_array($v['rescue'] ?? null)) $c['rescue'] = airRescueIn($v['rescue'], false);
  return $c; }
// Liste der Rettungshelikopter: k = Anfang des Rufzeichens oder Kennzeichens (z. B. RGA, HB-Z) bzw. Transponder-Adresse (6 Hex-Zeichen), n = Bezeichnung
function airRescueIn($a, $strict) { $o = [];
  foreach (array_slice((array)$a, 0, 60) as $x) {
    $k = strtoupper(trim((string)($x['k'] ?? ''))); $n = mb_substr(trim((string)($x['n'] ?? '')), 0, 40);
    if (!preg_match('/^[A-Z0-9-]{2,8}$/', $k) || $n === '') { if ($strict) fail('Ungültiger Eintrag in der Liste der Rettungshelikopter: «' . mb_substr($k ?: $n, 0, 20) . '» (Kennung 2–8 Zeichen A–Z, 0–9, «-», Bezeichnung nötig)'); continue; }
    $o[] = ['k' => $k, 'n' => $n]; }
  return $o; }
// Einstellung aus der Verwaltung prüfen (streng, Fehler statt stillem Korrigieren)
function airIn($v) { if (!is_array($v)) fail('Ungültige Einstellungen für Helikopter'); $ks = array_keys(AIR_SOURCES);
  $order = array_values(array_filter((array)($v['order'] ?? []), 'is_string')); $src = array_values(array_filter((array)($v['src'] ?? []), 'is_string'));
  if (array_diff($order, $ks) || array_diff($src, $ks)) fail('Unbekannte Datenquelle');
  if (!isset(AIR_FILTERS[$v['filter'] ?? '']) || !isset(AIR_APP[$v['app'] ?? ''])) fail('Ungültige Auswahl');
  $o = ['order' => array_values(array_unique(array_merge($order, $ks))), 'src' => array_values(array_unique($src)), 'filter' => $v['filter'], 'app' => $v['app'], 'public' => empty($v['public']) ? 0 : 1, 'replay' => empty($v['replay']) ? 0 : 1];
  $o['on'] = empty($v['on']) ? 0 : 1;
  foreach (AIR_NUM as $k => [$d, $lo, $hi]) { if (!is_numeric($v[$k] ?? null) || $v[$k] < $lo || $v[$k] > $hi) fail("Wert ausserhalb des Bereichs ($lo–$hi): $k"); $o[$k] = (int)$v[$k]; }
  $o['rescue'] = airRescueIn($v['rescue'] ?? [], true);
  return $o; }
// Rettungshelikopter? Bezeichnung aus der Liste oder null
function airRescue($a, $c) { $cs = strtoupper($a['cs'] ?? ''); $rg = strtoupper((string)($a['reg'] ?? ''));
  foreach ($c['rescue'] as $x) if (($cs !== '' && str_starts_with($cs, $x['k'])) || ($rg !== '' && str_starts_with($rg, $x['k'])) || strtolower($x['k']) === $a['hex']) return $x['n'];
  return null; }
// passt zum Filter der Verwaltung (Kategorie A7 = Rotorcraft nach ADS-B)
function airKind($a, $c) { return $c['filter'] === 'all' || airRescue($a, $c) !== null || ($c['filter'] === 'heli' && $a['cat'] === 'A7'); }
// Antworten der Quellen auf ein gemeinsames Format: hex, cs (Rufzeichen), reg, type, desc, cat, lat, lon, alt (ft, barometrisch), gnd, gs (kt), trk (Grad), vr (ft/min), at (Zeit der Position)
function airNorm($src, $j) { $out = []; $str = fn($x, $n = 40) => is_string($x) && trim($x) !== '' ? mb_substr(trim($x), 0, $n) : null; $num = fn($x) => is_int($x) || is_float($x);
  if ($src === 'opensky') { if (!array_key_exists('states', $j)) return null; $t0 = (int)($j['time'] ?? time());
    foreach ((array)$j['states'] as $s) { if (!is_array($s) || !$num($s[5] ?? null) || !$num($s[6] ?? null) || !is_string($s[0] ?? null)) continue;
      $out[] = ['hex' => strtolower($s[0]), 'cs' => $str($s[1] ?? null, 12), 'reg' => null, 'type' => null, 'desc' => null, 'cat' => ($s[17] ?? null) === 8 ? 'A7' : null, 'lat' => (float)$s[6], 'lon' => (float)$s[5],
                'alt' => $num($s[7] ?? null) ? (int)round($s[7] / 0.3048) : null, 'gnd' => !empty($s[8]), 'gs' => $num($s[9] ?? null) ? round($s[9] * 1.943844, 1) : null, 'trk' => $num($s[10] ?? null) ? (int)round($s[10]) : null,
                'vr' => $num($s[11] ?? null) ? (int)round($s[11] * 196.85) : null, 'at' => $num($s[3] ?? null) ? (int)$s[3] : $t0]; }
    return $out; }
  $ac = $j['ac'] ?? $j['aircraft'] ?? null; if (!is_array($ac)) return null;
  $now = $num($j['now'] ?? null) ? (float)$j['now'] : time(); if ($now > 1e11) $now /= 1000; // adsb.lol und v3: Millisekunden
  foreach ($ac as $a) { if (!is_array($a) || !$num($a['lat'] ?? null) || !$num($a['lon'] ?? null) || !is_string($a['hex'] ?? null)) continue;
    $alt = $a['alt_baro'] ?? null; $gnd = $alt === 'ground';
    $out[] = ['hex' => strtolower(ltrim($a['hex'], '~')), 'cs' => $str($a['flight'] ?? null, 12), 'reg' => $str($a['r'] ?? null, 12), 'type' => $str($a['t'] ?? null, 8), 'desc' => $str($a['desc'] ?? null), 'cat' => $str($a['category'] ?? null, 4),
              'lat' => (float)$a['lat'], 'lon' => (float)$a['lon'], 'alt' => $gnd ? 0 : ($num($alt) ? (int)$alt : ($num($a['alt_geom'] ?? null) ? (int)$a['alt_geom'] : null)), 'gnd' => $gnd,
              'gs' => $num($a['gs'] ?? null) ? round($a['gs'], 1) : null, 'trk' => $num($a['track'] ?? null) ? (int)round($a['track']) : ($num($a['true_heading'] ?? null) ? (int)round($a['true_heading']) : null),
              'vr' => $num($a['baro_rate'] ?? null) ? (int)$a['baro_rate'] : ($num($a['geom_rate'] ?? null) ? (int)$a['geom_rate'] : null), 'at' => (int)round($now - ($num($a['seen_pos'] ?? null) ? $a['seen_pos'] : ($num($a['seen'] ?? null) ? $a['seen'] : 0)))]; }
  return $out; }
function airGet($url) {
  if (!function_exists('curl_init')) { $r = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true, 'header' => "User-Agent: SwiftwaterRescue/0.1\r\n"]]));
    return [preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0] ?? '', $m) ? (int)$m[1] : 0, $r === false ? null : $r, $r === false ? 'Keine Antwort' : '']; }
  $c = curl_init($url); curl_setopt_array($c, CURL_CA + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']);
  $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); $err = $r === false ? (curl_errno($c) === CURLE_OPERATION_TIMEDOUT ? 'Zeitüberschreitung' : curl_error($c)) : ''; 
  return [$code, $r === false ? null : $r, $err]; }
// Abruf je Quelle für die Anzeige in der Verwaltung (api/data/air/status.json); darf die Abfrage nie stören
function airStat($k, $ok, $ms, $err, $n) { if (!$ok) alog('warn', 'air', 'Quelle ohne Antwort: ' . (AIR_SOURCES[$k]['name'] ?? $k), ['err' => $err === null ? null : mb_substr((string)$err, 0, 200), 'ms' => (int)$ms]); try { $f = __DIR__ . '/data/air/status.json'; if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true); $s = json_decode((string)@file_get_contents($f), true) ?: []; $x = $s[$k] ?? ['uses' => 0, 'fails' => 0];
  $x['uses']++; if ($ok) { $x['last_ok'] = time(); $x['ms'] = (int)$ms; $x['n'] = $n; } else { $x['fails']++; $x['last_fail'] = time(); $x['err'] = mb_substr((string)$err, 0, 150); }
  $s[$k] = $x; @file_put_contents("$f.tmp", json_encode($s)); @rename("$f.tmp", $f); } catch (Throwable $e) {} }
// erste Quelle mit gültiger Antwort für den Kreis (la, lo, rm Meter): [Quelle, Liste, abgedeckter Radius] oder null
function airFetch($srcs, $la, $lo, $rm) { $f = fn($x) => sprintf('%.4F', $x);
  $nm = (int)min(AIR_MAX_M / 1852, max(5, ceil($rm / 1852 / 5) * 5)); // Radius in Seemeilen, auf 5 aufgerundet (höchstens 250, Grenze der Dienste)
  foreach ($srcs as $k) { $S = AIR_SOURCES[$k];
    if ($k === 'opensky') { $d = $nm * 1852; $dla = $d / 111320; $dlo = $d / (111320 * max(.1, cos(deg2rad($la)))); $url = sprintf($S['url'], $f($la - $dla), $f($lo - $dlo), $f($la + $dla), $f($lo + $dlo)); }
    else $url = sprintf($S['url'], $f($la), $f($lo), $nm);
    $t = microtime(true); [$code, $body, $err] = airGet($url);
    $j = $code === 200 && $body !== null ? json_decode($body, true) : null; $list = is_array($j) ? airNorm($k, $j) : null;
    airStat($k, $list !== null, (microtime(true) - $t) * 1000, $err ?: ($code && $code !== 200 ? "HTTP $code" : ($code ? 'Ungültige Antwort' : 'Keine Antwort')), $list === null ? null : count($list));
    if ($list !== null) return [$k, $list, $nm * 1852]; }
  return null; }
// Relevanzzone: Kreise [lat, lon, Radius m, Art] um alle aktiven Positionen des Einsatzes. Um den PLS zusätzlich die Driftdistanz
// (Fliessgeschwindigkeit × Zeit seit dem PLS, höchstens 30 km wie das Gewässernetz), damit das ganze Suchgebiet abgedeckt ist.
function airZone($inc) { global $db, $now; $c = airCfg(); $R = $c['radius_km'] * 1000; $id = (int)$inc['id']; $z = []; $flow = $inc['flow_ms'] === null ? 0.0 : (float)$inc['flow_ms'] * max(0.5, 1 + flowAreaCfg($inc)['pct'] / 100); // mit dem Zuschlag des Suchgebiets
  $q = function ($sql) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); return $s->fetchAll(); };
  foreach (plsSources($inc, incRes($inc)) as $s) $z[] = [$s['lat'], $s['lon'], $R + min(30000, max(0, $flow * ($now - $s['at']))), 'pls'];
  foreach ($q("SELECT lat,lon FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL AND lat IS NOT NULL") as $p) $z[] = [(float)$p['lat'], (float)$p['lon'], $R, 'pos'];
  if (feature($inc, 'ext')) foreach (incExternals($id) as $e) $z[] = [$e['lat'], $e['lon'], $R, 'pos'];
  if (feature($inc, 'res')) foreach (incRescuees($id) as $r) if ($r['lat'] !== null && $r['rescued_at'] === null) $z[] = [$r['lat'], $r['lon'], $R, 'pos'];
  if (feature($inc, 'poi')) foreach ($q("SELECT pts FROM pois WHERE incident_id=? AND removed IS NULL") as $p) foreach (json_decode($p['pts'], true) ?: [] as $pt) if (is_array($pt) && count($pt) >= 2) $z[] = [(float)$pt[0], (float)$pt[1], $R, 'pos'];
  return $z; }
// Abfragekreise (Issue #107): Die Dienste liefern höchstens AIR_MAX_M um einen Punkt. Nahe Kreise der Zone werden zu einem zusammengefasst
// (umschliessender Kreis nicht grösser als beide zusammen), weit auseinanderliegende Gebiete einzeln abgefragt, höchstens AIR_MAX_Q Abfragen.
const AIR_MAX_Q = 6;
function airGroups($z) { $g = [];
  $join = function ($a, $b) { $d = hav($a[0], $a[1], $b[0], $b[1]); if ($d + $b[2] <= $a[2]) return $a; if ($d + $a[2] <= $b[2]) return $b;
    $t = (($d + $a[2] + $b[2]) / 2 - $a[2]) / $d; $la = $a[0] + ($b[0] - $a[0]) * $t; $lo = $a[1] + ($b[1] - $a[1]) * $t; // Mitte auf der Verbindungslinie
    return [$la, $lo, max(hav($la, $lo, $a[0], $a[1]) + $a[2], hav($la, $lo, $b[0], $b[1]) + $b[2])]; };
  foreach ($z as [$la, $lo, $r]) { foreach ($g as $x) if (hav($x[0], $x[1], $la, $lo) + $r <= $x[2]) continue 2; $g[] = [$la, $lo, $r]; } // gleiche bzw. enthaltene weglassen
  while (count($g) > 1) { $bi = $bj = $bm = null; $fi = $fj = $fm = null; $n = count($g);
    for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) { $m = $join($g[$i], $g[$j]);
      if ($fm === null || $m[2] < $fm[2]) [$fi, $fj, $fm] = [$i, $j, $m]; // kleinster gemeinsamer Kreis, falls es zu viele Abfragen wären
      if ($m[2] <= min(AIR_MAX_M, $g[$i][2] + $g[$j][2]) && ($bm === null || $m[2] < $bm[2])) [$bi, $bj, $bm] = [$i, $j, $m]; }
    if ($bm === null) { if ($n <= AIR_MAX_Q) break; [$bi, $bj, $bm] = [$fi, $fj, $fm]; }
    $g[$bi] = $bm; array_splice($g, $bj, 1); }
  return $g; }
function airInZone($a, $z) { foreach ($z as [$la, $lo, $r]) if (hav($la, $lo, $a['lat'], $a['lon']) <= $r) return true; return false; }
// sichtbar: Filter, Höhe, Alter und Relevanzzone
function airShow($a, $c, $z) { global $now; return airKind($a, $c) && ($a['gnd'] || $a['alt'] === null || $a['alt'] <= $c['max_alt_ft']) && $now - $a['at'] <= $c['max_age_s'] && airInZone($a, $z); }
// Lage für einen laufenden Einsatz: aus dem Cache (Datei je Einsatz, gültig cache_s und solange er die Zone abdeckt), sonst neu bei der ersten erreichbaren Quelle.
// Holt gerade ein anderer Request (Sperre belegt), gibt es ohne Warten den bisherigen Stand. Der Cache hält auch die Spuren (trail_min) und zeichnet fürs Replay auf.
function airServe($inc) { return airServeZ(airZone($inc), 'inc' . (int)$inc['id'], $inc, 'Noch kein Bezugspunkt: Helikopter erscheinen, sobald ein PLS oder Standorte bekannt sind.'); }
// Ohne Einsatz (Issue #130): Umkreis home_km um die aktiven permanenten festen Standorte (Bereiche: Schwerpunkt und Eckpunkte), 0 = aus; Cache api/data/air/home.json, keine Aufzeichnung
function airHomeZone() { $c = airCfg(); if (!$c['on'] || !$c['home_km']) return []; $R = $c['home_km'] * 1000; $z = [];
  foreach (placesOf(null) as $p) { if (!$p['active']) continue; foreach (array_merge([[$p['lat'], $p['lon']]], $p['pts'] ?: []) as $pt) $z[] = [(float)$pt[0], (float)$pt[1], $R, 'place', $p['name']]; }
  return $z; }
// Helikopter ohne Einsatz für alle Angemeldeten, solange die Einsatz-App sie überhaupt zeigt (app nicht off), eine Quelle an ist und es feste Standorte gibt
function airHomeOn() { $c = airCfg(); return $c['on'] && $c['home_km'] > 0 && $c['app'] !== 'off' && $c['src'] && airHomeZone(); }
// Lage für eine Zone: key = Name der Cache-Datei, inc = laufender Einsatz (Aufzeichnung fürs Replay) oder null; Distanz zum nächsten PLS (pls_m) bzw. festen Standort (near)
function airServeZ($z, $key, $inc, $info) { global $now, $db; $c = airCfg(); $id = $inc ? (int)$inc['id'] : 0;
  $base = ['air' => [], 'radius_km' => $inc ? $c['radius_km'] : $c['home_km'], 'now' => $now];
  if (!$c['src']) return $base + ['err' => 'Keine Datenquelle eingeschaltet (Verwaltung → Helikopter)'];
  if (!$z) return $base + ['info' => $info];
  $qs = airGroups($z);
  $dir = __DIR__ . '/data/air'; if (!is_dir($dir)) @mkdir($dir, 0775, true); $file = "$dir/$key.json";
  $read = function () use ($file) { clearstatcache(true, $file); $d = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null; return is_array($d) ? $d : null; };
  // gültig, solange jeder Abfragekreis in einem abgefragten liegt (cov); grösser als die Grenze der Dienste: deckt der Cache das Abfragbare ab, gilt er
  $ok = fn($d) => $d && isset($d['at'], $d['cov']) && $now - (int)$d['at'] < $c['cache_s'] && !array_filter($qs, function ($q) use ($d) { foreach ($d['cov'] as $v) if (hav($v[0], $v[1], $q[0], $q[1]) + min($q[2], AIR_MAX_M * .9) <= $v[2]) return false; return true; });
  $wait = fn($d) => $d && !empty($d['fail_at']) && $now - (int)$d['fail_at'] < AIR_BACKOFF_S;
  $d = $read();
  if (!$ok($d) && !$wait($d) && ($lk = @fopen("$file.lock", 'c')) && flock($lk, LOCK_EX | LOCK_NB)) {
    $d = $read();
    if (!$ok($d) && !$wait($d)) { set_time_limit(60);
      // je Abfragekreis etwas grösser, damit kleine Verschiebungen der Zone den Cache nicht ungültig machen; Abstand ≥ 1 s (Limit von adsb.fi)
      $all = []; $cov = []; $k = null; $miss = 0; $t0 = 0;
      foreach ($qs as [$la, $lo, $rm]) { if ($t0 && ($w = 1.05 - (microtime(true) - $t0)) > 0) usleep((int)($w * 1e6)); $t0 = microtime(true);
        $r = airFetch($c['src'], $la, $lo, $rm * 1.1); if (!$r) { $miss++; continue; }
        $k = $k ?? $r[0]; $cov[] = [$la, $lo, $r[2]]; foreach ($r[1] as $a) if (!isset($all[$a['hex']]) || $a['at'] > $all[$a['hex']]['at']) $all[$a['hex']] = $a; }
      if ($k !== null) { $list = array_values($all); $hist = $d['hist'] ?? []; $keep = max(120, $c['trail_min'] * 60); $ac = [];
        $rec = $inc && (int)$inc['record'] === 1 && $c['replay'] && feature($inc, 'rec');
        $ins = $rec ? $db->prepare("INSERT INTO air_track(incident_id,hex,ts,lat,lon,alt,trk,cs,reg,type,cat) VALUES(?,?,?,?,?,?,?,?,?,?,?)") : null;
        foreach ($list as $a) { if (!airKind($a, $c) || !preg_match('/^[0-9a-f]{6}$/', $a['hex'])) continue; $ac[$a['hex']] = $a;
          $h = $hist[$a['hex']] ?? []; $last = $h ? end($h) : null;
          if (!$last || $a['at'] > $last[0]) { $h[] = [$a['at'], round($a['lat'], 6), round($a['lon'], 6), $a['alt']]; $hist[$a['hex']] = $h;
            if ($ins && airShow($a, $c, $z) && (!$last || $a['at'] - ($d['rec'][$a['hex']] ?? 0) >= AIR_REPLAY_S)) { $ins->execute([$id, $a['hex'], $a['at'], $a['lat'], $a['lon'], $a['gnd'] ? 0 : $a['alt'], $a['trk'], $a['cs'], $a['reg'], $a['type'], $a['cat']]); $d['rec'][$a['hex']] = $a['at']; } } }
        foreach ($hist as $hx => $h) { $h = array_values(array_filter($h, fn($p) => $now - $p[0] <= $keep)); if ($h) $hist[$hx] = $h; else unset($hist[$hx], $d['rec'][$hx]); }
        $d = ['at' => $now, 'cov' => $cov, 'src' => $k, 'ac' => array_values($ac), 'hist' => $hist, 'rec' => $d['rec'] ?? []];
        if ($miss) { $d['fail_at'] = $now; $d['part'] = 1; } // nicht alle Gebiete erhalten: Pause wie bei einem Fehlschlag, Daten der übrigen bleiben
      } else { $d = $d ?: ['ac' => [], 'hist' => []]; $d['fail_at'] = $now; unset($d['part']); } // alle Quellen fehlgeschlagen: bisherige Daten behalten, Pause AIR_BACKOFF_S
      if (file_put_contents("$file.tmp", json_encode($d)) !== false) rename("$file.tmp", $file); }
    flock($lk, LOCK_UN); }
  if (!$d) return $base + ['info' => 'Luftlage wird geladen …'];
  $pls = array_values(array_filter($z, fn($x) => $x[3] === 'pls')); $pl = array_values(array_filter($z, fn($x) => $x[3] === 'place')); $out = [];
  foreach ($d['ac'] ?? [] as $a) { if (!airShow($a, $c, $z)) continue;
    $dist = null; foreach ($pls as [$pa, $po]) { $x = hav($pa, $po, $a['lat'], $a['lon']); $dist = $dist === null ? $x : min($dist, $x); }
    $near = null; foreach ($pl as $p) { $x = hav($p[0], $p[1], $a['lat'], $a['lon']); if (!$near || $x < $near['m']) $near = ['n' => $p[4], 'm' => (int)round($x)]; }
    $tr = $c['trail_min'] ? array_values(array_filter($d['hist'][$a['hex']] ?? [], fn($p) => $now - $p[0] <= $c['trail_min'] * 60)) : [];
    $out[] = $a + ['rescue' => airRescue($a, $c), 'pls_m' => $dist === null ? null : (int)round($dist), 'near' => $near, 'trail' => $tr]; }
  usort($out, fn($x, $y) => [$x['rescue'] === null, $x['pls_m'] ?? $x['near']['m'] ?? PHP_INT_MAX] <=> [$y['rescue'] === null, $y['pls_m'] ?? $y['near']['m'] ?? PHP_INT_MAX]); // Rettungshelikopter zuerst, dann nach Distanz
  $S = AIR_SOURCES[$d['src'] ?? ''] ?? null;
  return ['air' => $out, 'at' => isset($d['at']) ? (int)$d['at'] : null, 'src' => $S ? ['name' => $S['name'], 'site' => $S['site']] : null, 'err' => !empty($d['fail_at']) && $now - (int)$d['fail_at'] < 60 ? (empty($d['part']) ? 'Keine Datenquelle erreichbar, neuer Versuch folgt' : 'Nicht für alle Einsatzgebiete erreichbar, neuer Versuch folgt') : null, 'radius_km' => $base['radius_km'], 'now' => $now]; }
// Helikopter für diesen Einsatz an? Hauptschalter (on) und Schalter je Einsatz (incidents.air, beim Start gesetzt; NULL = Vorauswahl des Einsatztyps)
function airDef($kid) { $c = airCfg(); return $c['on'] ? (int)(kinds()[(int)$kid]['air'] ?? 0) : 0; }
function airInc($inc) { $c = airCfg(); if (!$c['on']) return false; $v = $inc['air'] ?? null; return $v === null || $v === '' ? (bool)airDef($inc['kind_id'] ?? 0) : (bool)(int)$v; }
// Wer sieht die Helikopter in der Einsatz-App (Einstellung app)
function airAllowed($inc) { $a = airCfg()['app']; if (!airInc($inc) || $a === 'off') return false; if ($a === 'all') return true;
  if (canManage($inc)) return true; return $a === 'part' && isActivePart((int)$inc['id']); }
// Replay: aufgezeichnete Luftfahrzeuge je Transponder-Adresse, Punkte [0, ts, lat, lon, alt, trk] (Zeit an Stelle 1 wie bei track)
function airReplay($id) { global $db; $c = airCfg(); if (!$c['replay']) return [];
  $s = $db->prepare("SELECT hex,ts,lat,lon,alt,trk,cs,reg,type,cat FROM air_track WHERE incident_id=? ORDER BY hex,ts,id"); $s->execute([$id]); $o = [];
  foreach ($s->fetchAll() as $r) { $h = $r['hex'];
    if (!isset($o[$h])) { $a = ['hex' => $h, 'cs' => $r['cs'], 'reg' => $r['reg'], 'type' => $r['type'], 'cat' => $r['cat']]; $o[$h] = $a + ['rescue' => airRescue($a, $c), 'pts' => []]; }
    foreach (['cs', 'reg', 'type'] as $k) if ($r[$k] !== null) $o[$h][$k] = $r[$k];
    $o[$h]['pts'][] = [0, (int)$r['ts'], (float)$r['lat'], (float)$r['lon'], $r['alt'] === null ? null : (int)$r['alt'], $r['trk'] === null ? null : (int)$r['trk']]; }
  return array_values($o); }

// Routen: incident/air, air/home, air/test, incident/air/set
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function airRoute($route) { global $a, $c, $db, $h, $in, $inc, $k, $ms, $now, $on, $r, $t, $uid;
 switch ($route) {
 default: return;
 case 'incident/air': // Helikopter in der Relevanzzone des laufenden Einsatzes (Issue #73), Abruf alle paar Sekunden durch die Einsatz-App
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz', 404);
  if (!airAllowed($inc)) fail('Helikopter sind für dich nicht freigegeben', 403);
  out(airServe($inc));
 case 'air/home': // Helikopter ohne Einsatz (Issue #130): im Umkreis home_km um die aktiven permanenten festen Standorte, alle Angemeldeten
  if (!airHomeOn()) fail('Helikopter ohne Einsatz sind ausgeschaltet', 403);
  out(airServeZ(airHomeZone(), 'home', null, 'Keine aktiven festen Standorte'));
 /* ---------- Pegel und Abfluss (Issue #125) ---------- */
 case 'air/test': need('cfg_map'); // Verwaltung: eine Quelle direkt abfragen (ohne Cache), Umkreis 120 NM um die Mitte der Schweiz
  $k = (string)($in['src'] ?? ''); if (!isset(AIR_SOURCES[$k])) fail('Unbekannte Datenquelle');
  $c = airCfg(); $t = microtime(true); $r = airFetch([$k], 46.8, 8.2, 120 * 1852); $ms = (int)((microtime(true) - $t) * 1000);
  if (!$r) out(['ok' => false, 'ms' => $ms, 'status' => json_decode((string)@file_get_contents(__DIR__ . '/data/air/status.json'), true)[$k] ?? null]);
  $h = array_values(array_filter($r[1], fn($a) => $a['cat'] === 'A7' || airRescue($a, $c) !== null));
  out(['ok' => true, 'ms' => $ms, 'total' => count($r[1]), 'heli' => array_map(fn($a) => ['cs' => $a['cs'], 'hex' => $a['hex'], 'reg' => $a['reg'], 'type' => $a['type'], 'alt' => $a['gnd'] ? 0 : $a['alt'], 'rescue' => airRescue($a, $c), 'age' => $now - $a['at']], $h)]);

 case 'incident/air/set': // Helikopter für diesen Einsatz ein- oder ausschalten (Einsatzleitung), nur bei eingeschaltetem Hauptschalter
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann die Helikopter ein- und ausschalten', 403);
  if (!airCfg()['on']) fail('Helikopterdaten sind in der Verwaltung ausgeschaltet', 403);
  $on = empty($in['on']) ? 0 : 1; if (airInc($inc) === (bool)$on) out(['ok' => true]);
  $db->prepare("UPDATE incidents SET air=? WHERE id=?")->execute([$on, $inc['id']]);
  logev($inc['id'], $uid, 'air', $on ? 'schaltet die Helikopter ein' : 'schaltet die Helikopter aus');
  out(['ok' => true]);

 }
 fail('Unbekannte Route', 404);
}
