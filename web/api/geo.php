<?php
// Geodaten: Objekte am Gewässer, Kacheln, Abgleich (Issue #182)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in geoRoute() (vor dem switch aufgerufen).

// Wehre, Kraftwerke, Brücken, Slipanlagen … aus OpenStreetMap für die Vorbereitungsansicht der Verwaltung («Geodaten übernehmen», Recht geo) und die zuschaltbare
// Geodaten-Ebene der Einsatz-App (Funktion geo). Quellen wie beim Gewässernetz (waterOrder): PostGIS (Tabelle ftable, scripts/postgis/waterways.lua), PostGIS-API (Layer flayer), Overpass.
// Abgefragt wird in Kacheln von GEO_TILE Grad (gleiche Kacheln für alle Geräte, Datei-Cache api/data/geo/ GEO_TTL lang, bei Ausfall bis GEO_KEEP alt).
// Übernommene feste Standorte merken sich die Quelle (places.src_ref = N/W/R + OSM-ID, src_data = Stand bei der Übernahme bzw. zuletzt behalten); geoCheck vergleicht täglich.
// GEO_KINDS: Schlüssel => [Bezeichnung, Kürzel auf der Karte, Symbol in Listen]; gleiche Schlüssel wie kind in sw_features
const GEO_KINDS = ['dam' => ['Staumauer / Damm', 'SM', '🧱'], 'weir' => ['Wehr / Schwelle', 'WE', '〰'], 'plant' => ['Wasserkraftwerk', 'KW', '⚡'], 'lock' => ['Schleuse', 'SL', '🚪'],
  'bridge' => ['Brücke über ein Gewässer', 'BR', '🌉'], 'slip' => ['Slipanlage / Einwasserung', 'EW', '🛶'], 'egress' => ['Ausstieg', 'AS', '🪜'], 'fall' => ['Wasserfall / Stromschnelle', 'WF', '🌊'],
  'rack' => ['Rechen / Treibgutfang', 'RE', '🧲'], 'rescue' => ['Rettungspunkt', 'RP', '🆘'], 'ring' => ['Rettungsring', 'RR', '🛟'], 'pier' => ['Steg / Anlegestelle', 'ST', '⚓']];
const GEO_AREA = ['plant' => 1, 'dam' => 1, 'pier' => 1, 'slip' => 1]; // als geschlossener Weg eine Fläche (wie area_kinds im Lua-Skript)
const GEO_KEEP_TAGS = ['name', 'bridge:name', 'ref', 'operator', 'description', 'note', 'access', 'website', 'wikidata', 'start_date', 'waterway', 'power', 'plant:source', 'generator:source',
  'plant:output:electricity', 'generator:output:electricity', 'leisure', 'man_made', 'emergency', 'highway', 'railway', 'bridge', 'bridge:structure', 'layer', 'canoe', 'whitewater', 'lock',
  'height', 'width', 'length', 'material', 'maxweight', 'maxheight', 'motorboat', 'boat', 'surface', 'fee', 'opening_hours', 'phone'];
const GEO_TILE = 0.1; // Kachelgrösse in Grad (ca. 11 × 8 km)
const GEO_TTL = 86400; const GEO_KEEP = 14 * 86400; const GEO_MAX = 5000; // Objekte je Kachel
const GEO_MOVE_M = 25; // Lageänderung ab so vielen Metern gilt als geändert
function geoHas($v, ...$ws) { foreach (explode(';', (string)$v) as $p) if (in_array(trim($p), $ws, true)) return true; return false; }
// Objektart aus den OSM-Merkmalen, wie classify in scripts/postgis/waterways.lua
function geoClassify($t, $isWay) { $ww = $t['waterway'] ?? null;
  if ($ww === 'dam') return 'dam'; if ($ww === 'weir' || $ww === 'drop') return 'weir';
  if ($ww === 'lock_gate' || ($t['lock'] ?? null) === 'yes') return 'lock';
  if ($ww === 'waterfall' || $ww === 'rapids' || geoHas($t['whitewater'] ?? '', 'rapid')) return 'fall';
  if ($ww === 'debris_screen' || ($t['man_made'] ?? null) === 'debris_screen') return 'rack';
  if ((($t['power'] ?? null) === 'plant' && ($t['plant:source'] ?? null) === 'hydro') || (($t['power'] ?? null) === 'generator' && ($t['generator:source'] ?? null) === 'hydro')) return 'plant';
  if (($t['leisure'] ?? null) === 'slipway' || geoHas($t['canoe'] ?? '', 'put_in') || geoHas($t['whitewater'] ?? '', 'put_in')) return 'slip';
  if (geoHas($t['canoe'] ?? '', 'egress') || geoHas($t['whitewater'] ?? '', 'egress')) return 'egress';
  if (($t['highway'] ?? null) === 'emergency_access_point' || ($t['emergency'] ?? null) === 'access_point') return 'rescue';
  if (($t['emergency'] ?? null) === 'life_ring') return 'ring';
  if (($t['man_made'] ?? null) === 'pier' || ($t['leisure'] ?? null) === 'marina') return 'pier';
  if ($isWay && isset($t['bridge']) && $t['bridge'] !== 'no' && (isset($t['highway']) || isset($t['railway']))) return 'bridge';
  return null; }
function geoTags($t) { $r = []; foreach (GEO_KEEP_TAGS as $k) if (isset($t[$k]) && is_scalar($t[$k]) && $t[$k] !== '') $r[$k] = mb_substr((string)$t[$k], 0, 200); return $r; }
// höchstens $n Punkte (gleichmässig ausgedünnt, Anfang und Ende bleiben)
function geoThin($pts, $n = 200) { $c = count($pts); if ($c <= $n) return $pts; $o = []; for ($i = 0; $i < $n; $i++) $o[] = $pts[(int)round($i * ($c - 1) / ($n - 1))]; return $o; }
// einheitliches Objekt: ref, kind, name, water, tags, lat/lon (Punkt, Mitte des Bereichs bzw. halbe Länge der Linie), pts (null = Punkt), line (0|1)
function geoItem($ref, $kind, $name, $water, $tags, $g) { if (!isset(GEO_KINDS[$kind]) || !is_array($g)) return null; $ty = $g['type'] ?? ''; $cs = $g['coordinates'] ?? null;
  $ll = fn($q) => is_array($q) && is_numeric($q[0] ?? null) && is_numeric($q[1] ?? null) ? [round((float)$q[1], 7), round((float)$q[0], 7)] : null;
  $ring = function ($r) use ($ll) { $p = array_values(array_filter(array_map($ll, (array)$r))); if (count($p) > 1 && $p[0] === $p[count($p) - 1]) array_pop($p); return $p; };
  $pts = null; $line = 0;
  if ($ty === 'Point') { $c = $ll($cs); if (!$c) return null; [$la, $lo] = $c; }
  elseif ($ty === 'LineString' || $ty === 'MultiLineString') { $p = array_values(array_filter(array_map($ll, $ty === 'LineString' ? (array)$cs : (array)($cs[0] ?? [])))); if (count($p) < 2) return null; $pts = geoThin($p); $line = 1; [$la, $lo] = lineMid($pts); }
  elseif ($ty === 'Polygon' || $ty === 'MultiPolygon') { $rs = $ty === 'Polygon' ? [$cs[0] ?? []] : array_map(fn($x) => $x[0] ?? [], (array)$cs); $best = [];
    foreach ($rs as $r) { $p = $ring($r); if (count($p) > count($best)) $best = $p; }
    if (count($best) < 3) return null; $pts = geoThin($best); $la = round(array_sum(array_column($pts, 0)) / count($pts), 7); $lo = round(array_sum(array_column($pts, 1)) / count($pts), 7); }
  else return null;
  $tags = geoTags(is_array($tags) ? $tags : []); $nm = trim((string)($name ?? '')) ?: ($tags['name'] ?? $tags['bridge:name'] ?? '');
  return ['ref' => $ref, 'kind' => $kind, 'name' => mb_substr($nm, 0, 120), 'water' => $water === null || $water === '' ? null : mb_substr((string)$water, 0, 120), 'tags' => (object)$tags, 'lat' => $la, 'lon' => $lo, 'pts' => $pts, 'line' => $line]; }
function geoBox($x, $y) { $t = GEO_TILE; return [round($y * $t, 5), round($x * $t, 5), round(($y + 1) * $t, 5), round(($x + 1) * $t, 5)]; } // [s, w, n, e]
function geoTileOf($la, $lo) { return [(int)floor($lo / GEO_TILE), (int)floor($la / GEO_TILE)]; }
function geoPg($bb) { [$s, $w, $n, $e] = $bb; $c = pgCfg(); $p = pgConnect($c, (string)setting('postgis_pass', '')); $t = pgTable($c, 'ftable');
  $q = $p->prepare("SELECT osm_type, osm_id, kind, name, water, tags::text tg, ST_AsGeoJSON(geom, 7) g FROM $t WHERE geom && ST_MakeEnvelope(?, ?, ?, ?, 4326) LIMIT " . (GEO_MAX + 1)); $q->execute([$w, $s, $e, $n]);
  $rows = $q->fetchAll(); if (count($rows) > GEO_MAX) throw new RuntimeException('Zu viele Objekte im Ausschnitt');
  return array_values(array_filter(array_map(fn($r) => geoItem(strtoupper(substr((string)$r['osm_type'], 0, 1)) . (int)$r['osm_id'], $r['kind'], $r['name'], $r['water'], json_decode((string)$r['tg'], true), json_decode((string)$r['g'], true)), $rows))); }
function geoPga($bb) { [$s, $w, $n, $e] = $bb; $c = pgaCfg(); $key = (string)setting('pgapi_key', '');
  $q = ['properties' => ['osm_type', 'osm_id', 'kind', 'name', 'water', 'tags'], 'srid' => 4326, 'precision' => 7, 'limit' => GEO_MAX, 'bbox' => [$w, $s, $e, $n]];
  $path = '/api/v1/layers/' . rawurlencode($c['flayer']) . '/query'; $out = []; $off = 0; $all = null;
  for ($pg = 0; $pg < 20; $pg++) { $j = pgaReq($c, $key, $path, $q + ['offset' => $off, 'count' => $all === null]);
    if (!is_array($j['features'] ?? null)) throw new RuntimeException('Ungültige Antwort (keine FeatureCollection)');
    if ($all === null) { $all = (int)($j['numberMatched'] ?? count($j['features'])); if ($all > GEO_MAX) throw new RuntimeException('Zu viele Objekte im Ausschnitt'); }
    foreach ($j['features'] as $f) { $pr = (array)($f['properties'] ?? []); $tg = $pr['tags'] ?? null; if (is_string($tg)) $tg = json_decode($tg, true);
      $ref = isset($pr['osm_type'], $pr['osm_id']) ? strtoupper(substr((string)$pr['osm_type'], 0, 1)) . (int)$pr['osm_id'] : 'X' . ($f['id'] ?? ($off + count($out)));
      if ($it = geoItem($ref, (string)($pr['kind'] ?? ''), $pr['name'] ?? null, $pr['water'] ?? null, $tg, $f['geometry'] ?? null)) $out[] = $it; }
    $off += count($j['features']); if (!$j['features'] || $off >= $all) break; }
  return $out; }
function geoQuery($bb) { $b = implode(',', array_map(fn($x) => sprintf('%.5F', $x), $bb));
  $nw = ['["waterway"~"^(dam|weir|drop|lock_gate|waterfall|rapids|debris_screen)$"]', '["lock"="yes"]', '["power"="plant"]["plant:source"="hydro"]', '["power"="generator"]["generator:source"="hydro"]',
    '["leisure"~"^(slipway|marina)$"]', '["canoe"]', '["whitewater"]', '["man_made"~"^(pier|debris_screen)$"]', '["highway"="emergency_access_point"]', '["emergency"~"^(access_point|life_ring)$"]'];
  $q = '[out:json][timeout:25];('; foreach ($nw as $f) $q .= "node$f($b);way$f($b);"; $q .= "way[\"bridge\"][\"bridge\"!=\"no\"][\"highway\"]($b);way[\"bridge\"][\"bridge\"!=\"no\"][\"railway\"]($b);";
  $q .= "way[\"waterway\"~\"^(river|stream|canal)$\"]($b););out geom;";
  $q .= "(relation[\"type\"=\"multipolygon\"][\"power\"=\"plant\"][\"plant:source\"=\"hydro\"]($b);relation[\"type\"=\"multipolygon\"][\"leisure\"=\"marina\"]($b););out center;";
  return $q; }
// Overpass-Antwort aufbereiten wie update.sh: Brücken nur über Gewässer, water = nächstes benanntes Gewässer (≤ ca. 100 m), über ein Raster von Abschnitten
function geoOverpass($bb) { $r = overpassFetch(geoQuery($bb)); if ($r === null) throw new RuntimeException('Overpass antwortet nicht');
  $els = json_decode($r, true)['elements'] ?? []; $segs = []; $grid = []; $G = 0.002; $cell = fn($la, $lo) => (int)floor($la / $G) . ':' . (int)floor($lo / $G);
  foreach ($els as $e) { $t = $e['tags'] ?? []; if (($e['type'] ?? '') !== 'way' || !preg_match('/^(river|stream|canal)$/', (string)($t['waterway'] ?? ''))) continue; $g = $e['geometry'] ?? [];
    for ($i = 1; $i < count($g); $i++) { $a = $g[$i - 1]; $b = $g[$i]; if (!isset($a['lat'], $b['lat'])) continue; $k = count($segs); $segs[] = [$a['lat'], $a['lon'], $b['lat'], $b['lon'], $t['name'] ?? null];
      for ($la = min($a['lat'], $b['lat']); $la <= max($a['lat'], $b['lat']) + $G; $la += $G) for ($lo = min($a['lon'], $b['lon']); $lo <= max($a['lon'], $b['lon']) + $G; $lo += $G) $grid[$cell($la, $lo)][$k] = 1; } }
  $near = function ($la, $lo, $max) use (&$segs, &$grid, $cell, $G) { $best = null; $bd = $max; $kx = cos(deg2rad($la)) * 111320;
    for ($i = -1; $i <= 1; $i++) for ($j = -1; $j <= 1; $j++) foreach (array_keys($grid[$cell($la + $i * $G, $lo + $j * $G)] ?? []) as $k) { [$a1, $o1, $a2, $o2, $nm] = $segs[$k];
      $ax = ($o1 - $lo) * $kx; $ay = ($a1 - $la) * 111320; $bx = ($o2 - $lo) * $kx; $by = ($a2 - $la) * 111320; $dx = $bx - $ax; $dy = $by - $ay; $l = $dx * $dx + $dy * $dy;
      $f = $l > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $l)) : 0; $d = hypot($ax + $f * $dx, $ay + $f * $dy); if ($d < $bd && ($nm !== null || $best === null)) { $bd = $d; $best = [$nm, $d]; } }
    return $best; };
  $cross = function ($pts) use (&$segs, &$grid, $cell) { for ($i = 1; $i < count($pts); $i++) { [$a1, $o1] = $pts[$i - 1]; [$a2, $o2] = $pts[$i];
      $ks = []; foreach ([[$a1, $o1], [$a2, $o2], [($a1 + $a2) / 2, ($o1 + $o2) / 2]] as [$la, $lo]) $ks += $grid[$cell($la, $lo)] ?? [];
      foreach (array_keys($ks) as $k) if (geoSegX([$a1, $o1], [$a2, $o2], [$segs[$k][0], $segs[$k][1]], [$segs[$k][2], $segs[$k][3]])) return true; } return false; };
  $out = [];
  foreach ($els as $e) { $t = $e['tags'] ?? []; $ty = $e['type'] ?? ''; if (!is_array($t)) continue; $kind = geoClassify($t, $ty === 'way'); if ($kind === null) continue;
    if ($ty === 'node') $g = ['type' => 'Point', 'coordinates' => [$e['lon'] ?? null, $e['lat'] ?? null]];
    elseif ($ty === 'relation') { if (!isset($e['center'])) continue; $g = ['type' => 'Point', 'coordinates' => [$e['center']['lon'], $e['center']['lat']]]; }
    else { $cs = array_map(fn($q) => [$q['lon'] ?? null, $q['lat'] ?? null], (array)($e['geometry'] ?? [])); $closed = count($cs) > 3 && $cs[0] === $cs[count($cs) - 1];
      $g = $closed && isset(GEO_AREA[$kind]) && ($t['area'] ?? '') !== 'no' ? ['type' => 'Polygon', 'coordinates' => [$cs]] : ['type' => 'LineString', 'coordinates' => $cs]; }
    $it = geoItem(strtoupper($ty[0]) . (int)($e['id'] ?? 0), $kind, null, null, $t, $g); if (!$it) continue;
    if ($kind === 'bridge' && !$cross($it['pts'] ?? [])) continue;
    $nb = $near($it['lat'], $it['lon'], 100); if ($nb && $nb[0] !== null) $it['water'] = mb_substr($nb[0], 0, 120);
    $out[] = $it; if (count($out) > GEO_MAX) throw new RuntimeException('Zu viele Objekte im Ausschnitt'); }
  return $out; }
// schneiden sich die Strecken p1–p2 und q1–q2? (Koordinaten [lat, lon], eben gerechnet, genügt für kurze Abschnitte)
function geoSegX($p1, $p2, $q1, $q2) { $o = fn($a, $b, $c) => ($b[1] - $a[1]) * ($c[0] - $a[0]) - ($b[0] - $a[0]) * ($c[1] - $a[1]);
  $d1 = $o($q1, $q2, $p1); $d2 = $o($q1, $q2, $p2); $d3 = $o($p1, $p2, $q1); $d4 = $o($p1, $p2, $q2);
  return (($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0)) && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0)); }
function geoReady() { return waterReady(); }
// Objekte einer Kachel: Cache, sonst Quellen in der Reihenfolge waterOrder; Ausfall: alte Daten bis GEO_KEEP, sonst Fehler. Liefert ['items', 'src', 'at', 'stale']
function geoTile($x, $y) { global $now; $dir = __DIR__ . '/data/geo'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $file = "$dir/t{$x}_{$y}.json"; $read = function ($ok) use ($file) { clearstatcache(true, $file); if (!is_file($file)) return null; $j = json_decode((string)@file_get_contents($file), true); return is_array($j) && $ok(time() - filemtime($file)) ? $j : null; };
  if ($j = $read(fn($a) => $a < GEO_TTL)) return $j + ['stale' => 0];
  $lk = @fopen("$file.lock", 'c'); if ($lk) flock($lk, LOCK_EX);
  if ($j = $read(fn($a) => $a < GEO_TTL)) return $j + ['stale' => 0];
  if (mt_rand(1, 50) === 1) foreach (glob("$dir/t*") ?: [] as $f) if ($now - filemtime($f) > GEO_KEEP) @unlink($f);
  $rd = geoReady(); $err = []; set_time_limit(120); $bb = geoBox($x, $y);
  foreach (array_filter(waterOrder(), fn($k) => $rd[$k]) as $src) { $t = microtime(true);
    try { $items = $src === 'postgis' ? geoPg($bb) : ($src === 'pgapi' ? geoPga($bb) : geoOverpass($bb));
      if ($src !== 'overpass') opStat($src === 'postgis' ? PG_STAT : PGA_STAT, 'server', true, (microtime(true) - $t) * 1000);
      $j = ['items' => $items, 'src' => $src, 'at' => time()]; if (file_put_contents("$file.tmp", json_encode($j, JSON_UNESCAPED_UNICODE)) !== false) rename("$file.tmp", $file); return $j + ['stale' => 0]; }
    catch (Throwable $e) { $m = $src === 'postgis' ? pgErr($e) : mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 150); $err[] = WATER_SRC[$src] . ': ' . $m;
      if ($src !== 'overpass') opStat($src === 'postgis' ? PG_STAT : PGA_STAT, 'server', false, (microtime(true) - $t) * 1000, $m); } }
  if ($j = $read(fn($a) => $a < GEO_KEEP)) return $j + ['stale' => 1];
  alog('warn', 'geo', 'Geodaten nicht erreichbar', ['tile' => "$x,$y", 'err' => $err ? implode(' | ', $err) : 'keine Quelle eingerichtet']);
  throw new RuntimeException($err ? implode('; ', $err) : 'Keine Quelle für Geodaten eingerichtet (Verwaltung → Geodaten-Quellen)'); }
// Einstellung geo (JSON): je Objektart cat_id (Kategorie beim Übernehmen), props (Eigenschaften), color, abbr, live (in der Geodaten-Ebene der Einsatz-App angeboten, Standard an)
const GEO_SHAPES = ['src', 'point'];
const GEO_MERGE_MAX = 20; // höchstens so viele Objekte zu einem Standort zusammengefasst
function geoCfg() { $v = json_decode(setting('geo', ''), true); $v = is_array($v) ? $v : []; $r = [];
  foreach (GEO_KINDS as $k => [$n, $ab]) { $c = is_array($v[$k] ?? null) ? $v[$k] : [];
    $r[$k] = ['cat_id' => isset($c['cat_id']) && is_numeric($c['cat_id']) ? (int)$c['cat_id'] : null, 'props' => array_values(array_map('intval', array_filter((array)($c['props'] ?? []), 'is_numeric'))),
      'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($c['color'] ?? '')) ? $c['color'] : '#5c677d', 'abbr' => mb_substr(trim((string)($c['abbr'] ?? $ab)), 0, 4), 'live' => !array_key_exists('live', $c) || !empty($c['live']) ? 1 : 0,
      'shape' => in_array($c['shape'] ?? '', GEO_SHAPES, true) ? $c['shape'] : 'src']; } // shape: src = wie in der Quelle (Punkt, Linie, Fläche), point = immer als Punkt

  return $r; }
function geoKindsPub() { $c = geoCfg(); $r = []; foreach (GEO_KINDS as $k => [$n, $ab, $ic]) $r[] = ['k' => $k, 'name' => $n, 'abbr' => $ab, 'icon' => $ic, 'live' => $c[$k]['live']]; return $r; }
function geoLiveOn($inc = null) { return $inc ? feature($inc, 'geo') : (bool)array_filter(featuresAll(), fn($f) => $f['geo']); }
// Stand eines Objekts für den Abgleich: Name, Merkmale, Lage
function geoSnap($it) { return ['kind' => $it['kind'], 'name' => (string)$it['name'], 'water' => $it['water'] ?? null, 'tags' => (array)$it['tags'], 'lat' => (float)$it['lat'], 'lon' => (float)$it['lon'], 'pts' => $it['pts'] ?? null, 'line' => (int)($it['line'] ?? 0)]; }
function geoSnapIn($o) { return geoSnap(['tags' => (array)($o['tags'] ?? [])] + $o + ['name' => '', 'water' => null, 'pts' => null, 'line' => 0]); } // Stand aus einem Objekt der App (geprüft in placeSave)
function geoDiff($a, $b) { $d = [];
  if (($a['name'] ?? '') !== ($b['name'] ?? '')) $d['name'] = [$a['name'] ?? '', $b['name'] ?? ''];
  $ta = (array)($a['tags'] ?? []); $tb = (array)($b['tags'] ?? []); $tk = []; foreach (array_unique(array_merge(array_keys($ta), array_keys($tb))) as $k) if ($k !== 'name' && ($ta[$k] ?? null) !== ($tb[$k] ?? null)) $tk[] = $k; if ($tk) $d['tags'] = $tk;
  $m = hav($a['lat'], $a['lon'], $b['lat'], $b['lon']); $pa = $a['pts'] ?? null; $pb = $b['pts'] ?? null;
  if (($pa === null) !== ($pb === null) || (int)($a['line'] ?? 0) !== (int)($b['line'] ?? 0)) $d['shape'] = 1;
  elseif ($pa && (count($pa) !== count($pb) || max(array_map(fn($p, $q) => hav($p[0], $p[1], $q[0], $q[1]), $pa, $pb)) > GEO_MOVE_M)) $d['shape'] = 1;
  if ($m > GEO_MOVE_M) $d['moved'] = (int)round($m);
  return $d; }
// Abgleich übernommener Standorte mit der Quelle: höchstens $max Standorte, die am längsten nicht geprüft wurden (bzw. $ids); Kachel nicht erreichbar = unverändert lassen
function geoCheck($max = 20, $ids = null, $force = false) { global $db; $t = time();
  $w = $ids !== null ? ' AND id IN (' . (implode(',', array_map('intval', $ids)) ?: '0') . ')' : ($force ? '' : ' AND (src_chk IS NULL OR src_chk<' . ($t - GEO_TTL) . ')');
  $rows = $db->query("SELECT id,src_ref,src_data,src_state FROM places WHERE src_ref IS NOT NULL$w ORDER BY src_chk IS NOT NULL, src_chk LIMIT " . (int)$max)->fetchAll();
  $tiles = []; $res = ['checked' => 0, 'changed' => 0, 'gone' => 0, 'failed' => 0];
  // ein Objekt in den Kacheln um seinen letzten Stand suchen: [gefunden oder null, alle Kacheln erreichbar]
  $find = function ($sd, $ref) use (&$tiles) { $cand = [geoTileOf($sd['lat'], $sd['lon'])]; foreach ([$sd['pts'][0] ?? null, $sd['pts'] ? end($sd['pts']) : null] as $q) if ($q) $cand[] = geoTileOf($q[0], $q[1]);
    $ok = true; foreach (array_unique(array_map(fn($c) => $c[0] . ',' . $c[1], $cand)) as $tk) { if (!isset($tiles[$tk])) { [$x, $y] = array_map('intval', explode(',', $tk)); try { $tiles[$tk] = array_column(geoTile($x, $y)['items'], null, 'ref'); } catch (Throwable $e) { $tiles[$tk] = false; } }
      if ($tiles[$tk] === false) { $ok = false; continue; } if (isset($tiles[$tk][$ref])) return [$tiles[$tk][$ref], true]; }
    return [null, $ok]; };
  foreach ($rows as $r) { $sd = json_decode((string)$r['src_data'], true); if (!is_array($sd)) { $db->prepare("UPDATE places SET src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); continue; }
    if (isset($sd['multi'])) { // zusammengefasster Standort: jedes Objekt einzeln, Abweichung je Objekt in parts; «nicht mehr vorhanden» erst, wenn alle fehlen
      $refs = explode(',', (string)$r['src_ref']); $nw = []; $parts = []; $fail = false; $gone = 0;
      foreach ($sd['multi'] as $i => $one) { $ref = $refs[$i] ?? ''; [$f, $ok] = $find($one, $ref);
        if (!$f && !$ok) { $fail = true; break; } if (!$f) { $gone++; $nw[] = null; $parts[] = ['ref' => $ref, 'gone' => 1]; continue; }
        $n1 = geoSnap($f); $nw[] = $n1; $d = geoDiff($one, $n1); if ($d) $parts[] = ['ref' => $ref] + $d; }
      if ($fail) { $res['failed']++; continue; }
      if ($gone === count($sd['multi'])) { $db->prepare("UPDATE places SET src_state='gone', src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); $res['gone']++; }
      elseif ($parts) { $db->prepare("UPDATE places SET src_state='changed', src_new=?, src_diff=?, src_chk=? WHERE id=?")->execute([json_encode(['multi' => $nw], JSON_UNESCAPED_UNICODE), json_encode(['parts' => $parts], JSON_UNESCAPED_UNICODE), $t, (int)$r['id']]); $res['changed']++; }
      else $db->prepare("UPDATE places SET src_state=NULL, src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]);
      $res['checked']++; continue; }
    [$found, $ok] = $find($sd, $r['src_ref']);
    if (!$found && !$ok) { $res['failed']++; continue; }
    if (!$found) { $db->prepare("UPDATE places SET src_state='gone', src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); $res['gone']++; }
    else { $nw = geoSnap($found); $d = geoDiff($sd, $nw);
      if ($d) { $db->prepare("UPDATE places SET src_state='changed', src_new=?, src_diff=?, src_chk=? WHERE id=?")->execute([json_encode($nw, JSON_UNESCAPED_UNICODE), json_encode($d, JSON_UNESCAPED_UNICODE), $t, (int)$r['id']]); $res['changed']++; }
      else $db->prepare("UPDATE places SET src_state=NULL, src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); }
    $res['checked']++; }
  if ($res['checked'] || $res['failed']) alog($res['failed'] ? 'warn' : 'info', 'geo', 'Abgleich fester Standorte mit der Quelle', $res);
  return $res; }
// täglich im Nachlauf, höchstens alle 10 min ein Lauf mit 20 Standorten (keine Wartezeit für die Person, die gerade fragt); Sperre über das UPDATE von geo_chk_at
function geoAuto() { global $db; $t = time(); $last = setting('geo_chk_at', ''); if ($last !== '' && (int)$last > $t - 600) return;
  if (!$db->query("SELECT COUNT(*) FROM places WHERE src_ref IS NOT NULL AND (src_chk IS NULL OR src_chk<" . ($t - GEO_TTL) . ")")->fetchColumn()) return;
  if ($last === '') { setSetting('geo_chk_at', '0'); $last = '0'; }
  $u = $db->prepare("UPDATE settings SET v=? WHERE k='geo_chk_at' AND v=?"); $u->execute([(string)$t, $last]); if (!$u->rowCount()) return;
  after(fn() => geoCheck(20)); }
// Vorschlag für den Namen eines Objekts: OSM-Name, sonst Art und Gewässer (z. B. «Wehr / Schwelle Aare»)
function geoName($it) { $n = trim((string)($it['name'] ?? '')); if ($n !== '') return $n; $k = GEO_KINDS[$it['kind'] ?? ''][0] ?? 'Objekt'; return trim($k . (!empty($it['water']) ? ' ' . $it['water'] : '')); }

// Routen: geo/cfg, geo/cfg/save, geo/tile, geo/import, geo/check, geo/resolve
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function geoRoute($route) { global $_, $a, $ab, $c, $cats, $co, $db, $e, $f, $gc, $i, $ids, $in, $inc, $it, $items, $its, $k, $kr, $ks, $ln, $n1, $nm, $now, $nw, $o, $pick, $pid, $pl, $pts, $r, $rd, $refs, $s, $since, $src, $t, $x, $y;
 switch ($route) {
 default: return;
 case 'geo/cfg': need('geo'); // Vorbereitungsansicht «Geodaten übernehmen» (Issue #182): Objektarten, Einstellung, Kategorien, Eigenschaften, Quellen, übernommene Standorte
  $rd = geoReady(); $pl = []; foreach ($db->query("SELECT p.id,p.plan_id,p.name,p.src_ref,p.src_state,p.active,e.title FROM places p LEFT JOIN ex_plans e ON e.id=p.plan_id WHERE p.src_ref IS NOT NULL ORDER BY p.id")->fetchAll() as $r) $pl[] = ints($r, ['id', 'plan_id', 'active']);
  out(['kinds' => geoKindsPub(), 'cfg' => geoCfg(), 'cats' => placeCats(), 'props' => placeProps(), 'tile' => GEO_TILE, 'sources' => array_values(array_map(fn($k) => ['k' => $k, 'name' => WATER_SRC[$k]], array_filter(waterOrder(), fn($k) => $rd[$k]))),
    'linked' => $pl, 'check_at' => (int)setting('geo_chk_at', '0'), 'can_map' => can('cfg_map') ? 1 : 0]);
 case 'geo/cfg/save': need('geo'); // je Objektart: cat_id, props, color, abbr, live, shape (src|point)
  if (!is_array($in['cfg'] ?? null)) fail('Ungültige Einstellung'); $cats = array_column(placeCats(), 'id'); $o = [];
  foreach (GEO_KINDS as $k => $_) { $c = is_array($in['cfg'][$k] ?? null) ? $in['cfg'][$k] : []; [$ab, $co] = extStyle(['abbr' => $c['abbr'] ?? '', 'color' => $c['color'] ?? '']);
    $o[$k] = ['cat_id' => !empty($c['cat_id']) && in_array((int)$c['cat_id'], $cats, true) ? (int)$c['cat_id'] : null, 'props' => placePropsIn($c['props'] ?? []), 'color' => $co ?? '#5c677d', 'abbr' => (string)($ab ?? ''), 'live' => empty($c['live']) ? 0 : 1, 'shape' => in_array($c['shape'] ?? '', GEO_SHAPES, true) ? $c['shape'] : 'src']; }
  setSetting('geo', json_encode($o, JSON_UNESCAPED_UNICODE)); out(['ok' => true]);
 case 'geo/tile': // Objekte einer Kachel (x, y = Index zu GEO_TILE Grad); pick = Vorbereitungsansicht (Recht geo, alle Arten), sonst Geodaten-Ebene (Funktion geo, nur angebotene Arten)
  $x = (int)($in['x'] ?? $_GET['x'] ?? 0); $y = (int)($in['y'] ?? $_GET['y'] ?? 0); if (abs($x * GEO_TILE) > 180 || abs($y * GEO_TILE) > 90) fail('Ungültige Kachel');
  $pick = !empty($in['pick']) || !empty($_GET['pick']);
  if ($pick) need('geo'); else { $inc = activeIncident(); if ($inc && incAllowed($inc) ? !feature($inc, 'geo') : !geoLiveOn()) fail('Die Geodaten-Ebene ist ausgeschaltet', 403); }
  try { $t = geoTile($x, $y); } catch (Throwable $e) { fail('Geodaten nicht verfügbar: ' . $e->getMessage(), 503); }
  $items = $t['items']; if (!$pick) { $c = geoCfg(); $items = array_values(array_filter($items, fn($i) => $c[$i['kind']]['live'] ?? 0)); }
  out(['x' => $x, 'y' => $y, 'items' => $items, 'src' => $t['src'], 'at' => (int)$t['at'], 'stale' => (int)$t['stale']]);
 case 'geo/import': need('geo'); // Objekte als feste Standorte übernehmen (items: Objekt aus geo/tile plus Angaben name, descr, cat_id, props, color, abbr, nav), plan_id = in eine vorbereitete Übung
  $pid = empty($in['plan_id']) ? null : (int)$in['plan_id']; placeAllowed($pid, true); $its = (array)($in['items'] ?? []); if (!$its || count($its) > 500) fail('Keine bzw. zu viele Objekte (höchstens 500)');
  $gc = geoCfg(); $db->beginTransaction(); $ids = [];
  foreach ($its as $it) { if (!is_array($it)) fail('Ungültiges Objekt'); $c = $gc[(string)($it['kind'] ?? '')] ?? null; // fehlende Angaben aus den Vorgaben je Objektart (z. B. Übernahme aus der Einsatz-App)
    $src = is_array($it['src'] ?? null) ? $it['src'] : ['name' => (string)($it['tags']['name'] ?? $it['tags']['bridge:name'] ?? '')] + $it; unset($it['src']); // Stand der Quelle mit dem Namen aus OpenStreetMap, nicht dem eingegebenen
    if ($c && ($it['shape'] ?? $c['shape']) === 'point' && !empty($it['pts'])) { unset($it['pts']); $it['line'] = 0; } // Vorgabe «als Punkt»: Mitte bzw. Punkt auf halber Länge (lat/lon des Objekts)
    if ($c) $it += ['cat_id' => $c['cat_id'], 'props' => $c['props'], 'color' => $c['color'], 'abbr' => empty($it['pts']) ? $c['abbr'] : ''];
    if (empty($it['pts'])) { $it['lat'] = $it['lat'] ?? null; $it['lon'] = $it['lon'] ?? null; }
    $ids[] = placeSave($it + ['src' => $src], null, $pid); }
  $db->commit();
  alog('info', 'geo', 'Geodaten als feste Standorte übernommen', ['n' => count($ids), 'plan' => $pid, 'kinds' => array_count_values(array_map(fn($i) => (string)($i['kind'] ?? ''), $its))]);
  out(['ok' => true, 'ids' => $ids]);
 case 'geo/check': need('geo'); // Abgleich mit der Quelle jetzt (ids = bestimmte Standorte, sonst alle der Reihe nach): liefert Anzahl geprüfte/geänderte/fehlende und left = noch nicht geprüfte dieses Laufs
  set_time_limit(300); $since = (int)($in['since'] ?? 0) ?: $now; $ids = isset($in['ids']) ? array_map('intval', (array)$in['ids']) : null;
  if ($ids === null) { $s = $db->prepare("SELECT id FROM places WHERE src_ref IS NOT NULL AND (src_chk IS NULL OR src_chk<?) ORDER BY src_chk IS NOT NULL, src_chk LIMIT 15"); $s->execute([$since]); $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); }
  $r = geoCheck(15, $ids ?: [0]); $s = $db->prepare("SELECT COUNT(*) FROM places WHERE src_ref IS NOT NULL AND (src_chk IS NULL OR src_chk<?)"); $s->execute([$since]);
  out($r + ['since' => $since, 'left' => isset($in['ids']) ? 0 : (int)$s->fetchColumn()]);
 case 'geo/resolve': need('geo'); // Abweichung zur Quelle: take = Lage (und mit name auch den Namen) aus der Quelle übernehmen, keep = behalten (neuer Stand gilt als gesehen), unlink = Verknüpfung lösen
  $s = $db->prepare("SELECT * FROM places WHERE id=? AND src_ref IS NOT NULL"); $s->execute([(int)($in['id'] ?? 0)]); $f = $s->fetch() ?: fail('Standort nicht gefunden', 404);
  $a = (string)($in['action'] ?? ''); $nw = json_decode((string)$f['src_new'], true);
  if ($a === 'unlink') $db->prepare("UPDATE places SET src_ref=NULL, src_kind=NULL, src_data=NULL, src_new=NULL, src_state=NULL, src_diff=NULL, src_chk=NULL WHERE id=?")->execute([(int)$f['id']]);
  elseif ($a === 'keep' && is_array($nw) && isset($nw['multi'])) { $o = json_decode((string)$f['src_data'], true)['multi'] ?? []; $refs = explode(',', (string)$f['src_ref']); $kr = []; $ks = []; // zusammengefasst: verschwundene Objekte lösen, übrige mit neuem Stand
    foreach ($nw['multi'] as $i => $n1) if ($n1 !== null) { $kr[] = $refs[$i]; $ks[] = $n1; }
    if (count($ks) > 1) $db->prepare("UPDATE places SET src_ref=?, src_data=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([implode(',', $kr), json_encode(['multi' => $ks], JSON_UNESCAPED_UNICODE), (int)$f['id']]);
    else $db->prepare("UPDATE places SET src_ref=?, src_kind=?, src_data=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([$kr[0], $ks[0]['kind'], json_encode($ks[0], JSON_UNESCAPED_UNICODE), (int)$f['id']]); }
  elseif ($a === 'keep') { if ($f['src_state'] === 'gone') $db->prepare("UPDATE places SET src_ref=NULL, src_kind=NULL, src_data=NULL, src_new=NULL, src_state=NULL, src_diff=NULL, src_chk=NULL WHERE id=?")->execute([(int)$f['id']]); // nicht mehr in der Quelle: behalten = Verknüpfung lösen
    else { if (!is_array($nw)) fail('Keine Abweichung'); $db->prepare("UPDATE places SET src_data=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([json_encode($nw, JSON_UNESCAPED_UNICODE), (int)$f['id']]); } }
  elseif ($a === 'take') { if (!is_array($nw)) fail('Keine Abweichung'); if (isset($nw['multi'])) fail('Zusammengefasster Standort: Lage bitte von Hand anpassen und «Behalten» wählen');
    $pts = $f['pts'] === null ? null : ($nw['pts'] ?? null); // als Punkt übernommene bleiben Punkt $ln = $pts ? (int)($nw['line'] ?? 0) : 0; $nm = !empty($in['name']) && trim((string)$nw['name']) !== '' ? mb_substr(trim((string)$nw['name']), 0, 80) : $f['name'];
    $db->prepare("UPDATE places SET name=?, lat=?, lon=?, pts=?, line=?, abbr=?, src_data=?, src_kind=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([$nm, (float)$nw['lat'], (float)$nw['lon'], $pts ? json_encode($pts) : null, $ln, $pts ? null : $f['abbr'], json_encode($nw, JSON_UNESCAPED_UNICODE), $nw['kind'] ?? $f['src_kind'], (int)$f['id']]); }
  else fail('Ungültige Aktion');
  alog('info', 'geo', 'Abweichung zur Quelle bearbeitet', ['id' => (int)$f['id'], 'action' => $a]); out(['ok' => true]);
 }
 fail('Unbekannte Route', 404);
}
