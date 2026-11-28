<?php
// Gewässernetz: Overpass, PostGIS, PostGIS-API, Zwischenspeicher (Issue #28, #45, #75, #131)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in waterRoute() (vor dem switch aufgerufen).

// Reihenfolge der Abfrage: Einstellung overpass_urls (JSON-Liste, in der Verwaltung unter «Geodaten-Quellen»), leer = OVERPASS
function overpassUrls() { $v = json_decode(setting('overpass_urls', ''), true); return is_array($v) && $v ? $v : OVERPASS; }
// Issue #75: ausgeschaltete Server (Einstellung overpass_off, JSON-Liste) und Zugriff ganz aus (overpass_on = 0); abgefragt werden nur die übrigen
function overpassOff() { $v = json_decode(setting('overpass_off', ''), true); return array_values(array_intersect(overpassUrls(), is_array($v) ? $v : [])); }
function overpassActive() { return setting('overpass_on', '1') === '1' ? array_values(array_diff(overpassUrls(), overpassOff())) : []; }
const OVERPASS_KEEP_S = 7 * 86400; // abgelaufene Einträge so lange als Rückfall behalten, falls Overpass nicht erreichbar ist
// Hauptquelle fürs Gewässernetz (Suchgebiet, Flussdistanz), vor Overpass: eine eigene PostgreSQL-Datenbank mit PostGIS, gefüllt aus dem OSM-Auszug der Schweiz
// (Geofabrik, scripts/postgis/). Tabelle mit den Spalten id (OSM-Weg), waterway, name, geom (LineString, SRID 4326). Antwortet sie nicht, gilt der bisherige Ablauf
// (Cache, Overpass, Rückfall im Gerät). Einstellung postgis (JSON), Passwort getrennt in postgis_pass (nie an Geräte, leer = behalten). Statistik als «postgis» in overpass_stats.
const PG_DEFAULT = ['on' => 0, 'host' => '', 'port' => 5432, 'db' => '', 'user' => '', 'table' => 'sw_waterways', 'ftable' => 'sw_features', 'ssl' => 'prefer']; // ftable: Objekte am Gewässer (Issue #182)
const PG_SSL = ['prefer' => 'Verschlüsselt, wenn der Server es anbietet', 'require' => 'Nur verschlüsselt', 'disable' => 'Unverschlüsselt (nur im eigenen Netz)'];
const PG_STAT = 'postgis'; // Schlüssel in overpass_stats
function pgCfg() { $v = json_decode(setting('postgis', ''), true); $v = is_array($v) ? $v : []; $c = PG_DEFAULT;
  foreach (['host', 'db', 'user', 'table', 'ftable'] as $k) if (is_string($v[$k] ?? null) && $v[$k] !== '') $c[$k] = $v[$k];
  if (is_numeric($v['port'] ?? null)) $c['port'] = (int)$v['port']; if (isset(PG_SSL[$v['ssl'] ?? ''])) $c['ssl'] = $v['ssl']; $c['on'] = empty($v['on']) ? 0 : 1;
  return $c; }
function pgIn($v) { if (!is_array($v)) fail('Ungültige Einstellung'); $s = fn($k) => trim((string)($v[$k] ?? ''));
  $o = ['on' => empty($v['on']) ? 0 : 1, 'host' => $s('host'), 'port' => (int)($v['port'] ?? 5432), 'db' => $s('db'), 'user' => $s('user'), 'table' => $s('table') ?: PG_DEFAULT['table'], 'ftable' => $s('ftable') ?: PG_DEFAULT['ftable'], 'ssl' => (string)($v['ssl'] ?? 'prefer')];
  if ($o['host'] !== '' && !preg_match('/^[A-Za-z0-9.:\[\]-]{1,200}$/', $o['host'])) fail('Ungültiger Host');
  if ($o['port'] < 1 || $o['port'] > 65535) fail('Ungültiger Port');
  foreach (['db' => 'Datenbank', 'user' => 'Benutzer'] as $k => $n) if ($o[$k] !== '' && !preg_match('/^[A-Za-z0-9_.@-]{1,63}$/', $o[$k])) fail("Ungültiger Name: $n");
  foreach (['table', 'ftable'] as $k) if (!preg_match('/^[a-z_][a-z0-9_]{0,62}(\.[a-z_][a-z0-9_]{0,62})?$/', $o[$k])) fail('Ungültige Tabelle (Kleinbuchstaben, Ziffern, «_», optional mit Schema: schema.tabelle)');
  if (!isset(PG_SSL[$o['ssl']])) fail('Ungültige Verschlüsselung');
  if ($o['on'] && ($o['host'] === '' || $o['db'] === '' || $o['user'] === '')) fail('Zum Einschalten braucht es Host, Datenbank und Benutzer');
  return $o; }
function pgReady() { $c = pgCfg(); return $c['on'] && $c['host'] !== '' && $c['db'] !== '' && $c['user'] !== '' && extension_loaded('pdo_pgsql'); }
function pgConnect($c, $pass) { if (!extension_loaded('pdo_pgsql')) throw new RuntimeException('PHP-Erweiterung pdo_pgsql fehlt auf dem Server');
  $h = trim($c['host'], '[]'); $p = new PDO("pgsql:host=$h;port={$c['port']};dbname={$c['db']};sslmode={$c['ssl']};connect_timeout=5", $c['user'], $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5]);
  $p->exec("SET statement_timeout = 15000"); return $p; }
function pgTable($c, $k = 'table') { return implode('.', array_map(fn($x) => '"' . $x . '"', explode('.', $c[$k]))); }
// Wege wie bei Overpass (type, id, nodes, geometry, tags waterway/name). Die Knoten-IDs gelten nur innerhalb der Antwort: gleiche Koordinaten = gleicher Knoten,
// so verbinden sich die Wege an Zusammenflüssen und Gabelungen wie mit den OSM-Knoten (die Tabelle braucht keine Knotenliste). Teile von MultiLineStrings erhalten negative IDs.
function pgWays($p, $c, $area) { $t = pgTable($c);
  if ($area[0] === 'around') { [, $r, $la, $lo] = $area; $deg = $r / 111320 / max(.05, cos(deg2rad($la)));
    $s = $p->prepare("SELECT id, waterway, name, ST_AsGeoJSON(geom, 7) g FROM $t WHERE waterway IN ('river','stream','canal') AND geom && ST_Expand(ST_SetSRID(ST_MakePoint(?, ?), 4326), ?) AND ST_DWithin(geom::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?) LIMIT 50001");
    $s->execute([$lo, $la, $deg, $lo, $la, $r]); }
  else { [, $so, $w, $n, $e] = $area;
    $s = $p->prepare("SELECT id, waterway, name, ST_AsGeoJSON(geom, 7) g FROM $t WHERE waterway IN ('river','stream','canal') AND geom && ST_MakeEnvelope(?, ?, ?, ?, 4326) AND ST_Intersects(geom, ST_MakeEnvelope(?, ?, ?, ?, 4326)) LIMIT 50001");
    $s->execute([$w, $so, $e, $n, $w, $so, $e, $n]); }
  $rows = $s->fetchAll(); if (count($rows) > 50000) throw new RuntimeException('Zu viele Gewässer im Ausschnitt');
  return pgRows(array_map(fn($r) => ['id' => $r['id'], 'waterway' => $r['waterway'], 'name' => $r['name'], 'g' => json_decode((string)$r['g'], true)], $rows)); }
// Zeilen (id, waterway, name, g = GeoJSON-Geometrie) in Wege wie bei Overpass; gemeinsam für PostGIS und die PostGIS-API. Ohne ganzzahlige id negative IDs.
function pgRows($rows) { $nid = []; $out = []; $neg = 0;
  foreach ($rows as $r) { $g = is_array($r['g'] ?? null) ? $r['g'] : []; $ty = $g['type'] ?? ''; $wid = is_numeric($r['id'] ?? null) && (int)$r['id'] > 0 ? (int)$r['id'] : null;
    if (!preg_match('/^(river|stream|canal)$/', (string)($r['waterway'] ?? ''))) continue;
    foreach ($ty === 'LineString' ? [$g['coordinates'] ?? null] : ($ty === 'MultiLineString' ? (array)($g['coordinates'] ?? []) : []) as $i => $cs) { if (!is_array($cs) || count($cs) < 2) continue; $nodes = []; $geo = [];
      foreach ($cs as $pt) { if (!is_array($pt) || !is_numeric($pt[0] ?? null) || !is_numeric($pt[1] ?? null)) continue 2;
        $k = sprintf('%.7F,%.7F', $pt[1], $pt[0]); $nodes[] = $nid[$k] ??= count($nid) + 1; $geo[] = ['lat' => (float)$pt[1], 'lon' => (float)$pt[0]]; }
      $out[] = ['type' => 'way', 'id' => $i || $wid === null ? --$neg : $wid, 'nodes' => $nodes, 'geometry' => $geo, 'tags' => ['waterway' => (string)$r['waterway']] + (is_string($r['name'] ?? null) && $r['name'] !== '' ? ['name' => mb_substr($r['name'], 0, 200)] : [])]; } }
  return $out; }
// Antwort als JSON wie Overpass oder null (Fehler zählt in der Statistik)
function pgFetch($area) { $t = microtime(true);
  try { $c = pgCfg(); $j = json_encode(['elements' => pgWays(pgConnect($c, (string)setting('postgis_pass', '')), $c, $area)], JSON_UNESCAPED_UNICODE); opStat(PG_STAT, 'server', true, (microtime(true) - $t) * 1000); return $j; }
  catch (Throwable $e) { opStat(PG_STAT, 'server', false, (microtime(true) - $t) * 1000, pgErr($e)); return null; } }
function pgErr($e) { $m = preg_replace('/\s+/', ' ', $e->getMessage()); $m = preg_replace('/^SQLSTATE\[[^\]]*\]\s*(\[\d+\]\s*)?/', '', $m); return mb_substr($m, 0, 150) ?: 'Fehler'; }
// REST/GeoJSON-Dienst vor einer PostGIS-Datenbank (z. B. als Docker-Container auf einem Raspberry Pi), für Hostings ohne pdo_pgsql wie cyon.
// Abfrage: POST {url}/api/v1/layers/{layer}/query mit bbox (bei around zusätzlich dwithin in Metern), Filter waterway in river/stream/canal, Eigenschaften waterway und name,
// Seiten über offset bis numberMatched (der Layer begrenzt je Antwort auf maxFeatures). Der Layer braucht die Eigenschaften waterway und name, als id den OSM-Weg.
// Einstellung pgapi (JSON), API-Key getrennt in pgapi_key (Header X-API-Key, nie an Geräte, leer = behalten; ohne Key nur bei öffentlichen Layern). Statistik als «pgapi».
const PGA_DEFAULT = ['on' => 0, 'url' => '', 'layer' => 'sw_waterways', 'flayer' => 'sw_features']; // flayer: Objekte am Gewässer (Issue #182)
const PGA_STAT = 'pgapi'; // Schlüssel in overpass_stats
function pgaCfg() { $v = json_decode(setting('pgapi', ''), true); $v = is_array($v) ? $v : []; $c = PGA_DEFAULT;
  foreach (['url', 'layer', 'flayer'] as $k) if (is_string($v[$k] ?? null) && $v[$k] !== '') $c[$k] = $v[$k];
  $c['on'] = empty($v['on']) ? 0 : 1; return $c; }
function pgaIn($v) { if (!is_array($v)) fail('Ungültige Einstellung');
  $o = ['on' => empty($v['on']) ? 0 : 1, 'url' => rtrim(trim((string)($v['url'] ?? '')), '/'), 'layer' => trim((string)($v['layer'] ?? '')) ?: PGA_DEFAULT['layer'], 'flayer' => trim((string)($v['flayer'] ?? '')) ?: PGA_DEFAULT['flayer']];
  if ($o['url'] !== '' && (!preg_match('~^https?://[^/?#@\s]{1,200}(/[^?#\s]{0,200})?$~i', $o['url']))) fail('Ungültige Adresse (http:// oder https://, ohne Parameter)');
  foreach (['layer', 'flayer'] as $k) if (!preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $o[$k])) fail('Ungültiger Layer (Buchstaben, Ziffern, «_», «-», «.»)');
  if ($o['on'] && $o['url'] === '') fail('Zum Einschalten braucht es die Adresse');
  return $o; }
function pgaReady() { $c = pgaCfg(); return $c['on'] && $c['url'] !== '' && function_exists('curl_init'); }
// Eine Anfrage an die API, Antwort als Array; Fehler mit Titel/Detail der Problem-Antwort (RFC 7807) bzw. HTTP-Code
function pgaReq($c, $key, $path, $body = null) { if (!function_exists('curl_init')) throw new RuntimeException('PHP-Erweiterung curl fehlt auf dem Server');
  $h = ['Accept: application/json, application/geo+json']; if ($key !== '') $h[] = 'X-API-Key: ' . $key; if ($body !== null) $h[] = 'Content-Type: application/json';
  [$ne, $no] = netCheck($c['url'] . $path); if ($ne) throw new RuntimeException($ne);
  $ch = curl_init($c['url'] . $path); curl_setopt_array($ch, CURL_CA + $no + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $h, CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']
    + ($body !== null ? [CURLOPT_POST => 1, CURLOPT_POSTFIELDS => json_encode($body)] : []));
  $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  if ($r === false) throw new RuntimeException(curl_errno($ch) === CURLE_OPERATION_TIMEDOUT ? 'Zeitüberschreitung' : (curl_error($ch) ?: 'Keine Antwort'));
  $j = json_decode((string)$r, true);
  if ($code !== 200) { $m = is_array($j) ? trim(($j['title'] ?? '') . (isset($j['detail']) ? ': ' . $j['detail'] : '')) : '';
    throw new RuntimeException("HTTP $code" . ($code === 401 ? ' (API-Key fehlt oder ist ungültig)' : ($code === 403 ? ' (keine Berechtigung für den Layer)' : ($code === 404 ? ' (Layer oder Adresse nicht gefunden)' : ''))) . ($m !== '' ? " – $m" : '')); }
  if (!is_array($j)) throw new RuntimeException('Ungültige Antwort (kein JSON)');
  return $j; }
function pgaWays($c, $key, $area) {
  $q = ['filters' => [['column' => 'waterway', 'op' => 'in', 'value' => 'river,stream,canal']], 'properties' => ['waterway', 'name'], 'srid' => 4326, 'precision' => 7, 'limit' => 50000];
  if ($area[0] === 'around') { [, $r, $la, $lo] = $area; $dy = $r / 111320; $dx = $dy / max(.05, cos(deg2rad($la)));
    $q['bbox'] = [$lo - $dx, $la - $dy, $lo + $dx, $la + $dy]; $q['spatial'] = ['geometry' => ['type' => 'Point', 'coordinates' => [$lo, $la]], 'srid' => 4326, 'relation' => 'dwithin', 'distance' => $r, 'geography' => true]; }
  else { [, $so, $w, $n, $e] = $area; $q['bbox'] = [$w, $so, $e, $n]; }
  $path = '/api/v1/layers/' . rawurlencode($c['layer']) . '/query'; $rows = []; $off = 0; $all = null;
  for ($pg = 0; $pg < 50; $pg++) { $j = pgaReq($c, $key, $path, $q + ['offset' => $off, 'count' => $all === null]);
    if (!is_array($j['features'] ?? null)) throw new RuntimeException('Ungültige Antwort (keine FeatureCollection)');
    if ($all === null) { $all = (int)($j['numberMatched'] ?? count($j['features'])); if ($all > 50000) throw new RuntimeException('Zu viele Gewässer im Ausschnitt'); }
    foreach ($j['features'] as $f) $rows[] = ['id' => $f['id'] ?? null, 'waterway' => $f['properties']['waterway'] ?? null, 'name' => $f['properties']['name'] ?? null, 'g' => $f['geometry'] ?? null];
    $off += count($j['features']); if (!$j['features'] || $off >= $all) break; }
  if ($off < $all) throw new RuntimeException("Unvollständige Antwort ($off von $all Gewässern)");
  return pgRows($rows); }
function pgaFetch($area) { $t = microtime(true);
  try { $j = json_encode(['elements' => pgaWays(pgaCfg(), (string)setting('pgapi_key', ''), $area)], JSON_UNESCAPED_UNICODE); opStat(PGA_STAT, 'server', true, (microtime(true) - $t) * 1000); return $j; }
  catch (Throwable $e) { opStat(PGA_STAT, 'server', false, (microtime(true) - $t) * 1000, mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 150) ?: 'Fehler'); return null; } }
// Reihenfolge der Quellen fürs Gewässernetz: Einstellung water_order (JSON-Liste der Schlüssel aus WATER_SRC), fehlende in der Standardreihenfolge angehängt.
// Abgefragt werden nur eingerichtete (waterReady); der Rückfall im Gerät (Overpass direkt) kommt immer erst, wenn keine Quelle des Servers geantwortet hat.
const WATER_SRC = ['postgis' => 'PostGIS-Datenbank (direkt)', 'pgapi' => 'PostGIS-API', 'overpass' => 'Overpass-Server'];
function waterOrder() { $v = json_decode(setting('water_order', ''), true); $v = is_array($v) ? array_values(array_unique(array_filter($v, fn($k) => is_string($k) && isset(WATER_SRC[$k])))) : [];
  return array_merge($v, array_values(array_diff(array_keys(WATER_SRC), $v))); }
function waterReady() { return ['postgis' => pgReady(), 'pgapi' => pgaReady(), 'overpass' => (bool)overpassActive()]; }
// Gewässernetz über den Server mit Datei-Cache, damit gleiche Abfragen (z. B. Suchgebiet aller Geräte eines Einsatzes) nur einmal
// zu Overpass gehen. Haltedauer: Einstellung overpass_ttl in Minuten (Standard 120, 0 = kein Cache).
// Quellen in der eingestellten Reihenfolge (waterOrder): PostGIS direkt (Issue #131), PostGIS-API, Overpass-Server; nur eingerichtete, PostGIS und API nur mit area
// (Ausschnitt aus overpassArea). Header X-Source postgis|pgapi|overpass.
function overpassServe($q, $area = null) { global $now;
  $ttl = max(0, (int)setting('overpass_ttl', '120')) * 60;
  $dir = __DIR__ . '/data/overpass'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $file = "$dir/" . sha1($q) . '.json';
  $hit = function () use ($ttl, $file) { clearstatcache(true, $file); if (!$ttl || !is_file($file) || time() - filemtime($file) >= $ttl) return false; header('X-Cache: HIT'); readfile($file); exit; };
  $hit();
  $rd = waterReady(); if ($area === null) $rd['postgis'] = $rd['pgapi'] = false; $op = $rd['overpass'];
  $srcs = array_values(array_filter(waterOrder(), fn($k) => $rd[$k]));
  if (!$srcs) { // Zugriff auf Overpass in der Verwaltung ausgeschaltet (Issue #75) und weder PostGIS noch API: nur noch Daten aus dem Cache, auch abgelaufene, ohne Rückfall im Gerät
    clearstatcache(true, $file); if (is_file($file)) { header('X-Cache: STALE'); readfile($file); exit; }
    fail('Overpass ist in der Verwaltung ausgeschaltet', 503);
  }
  // Sperre je Abfrage: gleichzeitige Anfragen warten auf die erste und lesen danach den Cache, statt selbst zu Overpass zu gehen
  $lk = @fopen("$file.lock", 'c'); if ($lk) flock($lk, LOCK_EX);
  $hit();
  foreach (array_merge(glob("$dir/*.json") ?: [], glob("$dir/*.lock") ?: [], glob("$dir/*.want") ?: []) as $x) if ($now - filemtime($x) > max($ttl, OVERPASS_KEEP_S)) @unlink($x); // aufräumen, auch als Rückfall zu alt
  set_time_limit(90);
  $r = null; foreach ($srcs as $src) { $r = $src === 'postgis' ? pgFetch($area) : ($src === 'pgapi' ? pgaFetch($area) : overpassFetch($q)); if ($r !== null) break; }
  if ($r !== null) { if ($ttl && file_put_contents("$file.tmp", $r) !== false) rename("$file.tmp", $file); header('X-Cache: MISS'); header("X-Source: $src"); echo $r; }
  elseif (is_file($file)) { header('X-Cache: STALE'); readfile($file); } // nicht erreichbar: abgelaufene Daten sind besser als keine
  elseif ($op) { @file_put_contents("$file.want", json_encode(['uid' => (int)($GLOBALS['uid'] ?? 0), 'at' => time()])); // Issue #272: nur danach nimmt overpass/put ein Ergebnis an
    out(['error' => 'Overpass antwortet nicht', 'query' => $q, 'servers' => overpassActive()], 502); } // mit Abfrage und Servern: das Gerät fragt Overpass dann selbst (overpassNet in common.js)
  else fail('PostGIS bzw. die PostGIS-API antwortet nicht, und Overpass ist in der Verwaltung ausgeschaltet', 503);
  exit;
}
// Gewässernetz für Berechnungen des Servers (Issue #281: weitere Flussläufe im Vorschlag): Liste der Wege oder null; derselbe Cache wie overpass, ohne Rückfall im Gerät
function waterNet($in) { $area = overpassArea($in); $q = overpassQuery($in); $ttl = max(0, (int)setting('overpass_ttl', '120')) * 60;
  $dir = __DIR__ . '/data/overpass'; if (!is_dir($dir)) @mkdir($dir, 0775, true); $file = "$dir/" . sha1($q) . '.json';
  $rd = waterReady(); $srcs = array_values(array_filter(waterOrder(), fn($k) => $rd[$k])); $get = fn() => json_decode((string)@file_get_contents($file), true)['elements'] ?? null;
  clearstatcache(true, $file); if (is_file($file) && (!$srcs || ($ttl && time() - filemtime($file) < $ttl))) return $get();
  $r = null; foreach ($srcs as $src) { $r = $src === 'postgis' ? pgFetch($area) : ($src === 'pgapi' ? pgaFetch($area) : overpassFetch($q)); if ($r !== null) break; }
  if ($r !== null) { if ($ttl && file_put_contents("$file.tmp", $r) !== false) rename("$file.tmp", $file); return json_decode($r, true)['elements'] ?? null; }
  return is_file($file) ? $get() : null; }
// Rückfall (Issue #28): Vom Hosting aus lehnt Overpass oft ab, vom Gerät aus nicht. Das Gerät liefert sein Ergebnis hier für den Cache
// aller ab. Der Schlüssel kommt aus denselben Parametern wie bei overpass; gespeichert werden nur geprüfte Wege mit den nötigen Feldern.
// Issue #272: Angenommen wird nur, wenn der Server dieser Person für genau diese Abfrage vor höchstens OVERPASS_PUT_S mit 502 geantwortet hat (Datei .want),
// und jeder Weg muss mit mindestens einem Punkt im abgefragten Ausschnitt liegen (plus OVERPASS_PUT_M Rand). Sonst liesse sich der Cache für alle mit erfundenen Gewässern füllen.
const OVERPASS_PUT_S = 600; const OVERPASS_PUT_M = 5000;
function overpassPut($q, $els, $area = null) { global $uid;
  $ttl = max(0, (int)setting('overpass_ttl', '120')) * 60;
  if (!overpassActive()) out(['ok' => true]); // Overpass ausgeschaltet: nichts annehmen
  if (!is_array($els) || count($els) > 50000) fail('Ungültiges Gewässernetz');
  $wf = __DIR__ . '/data/overpass/' . sha1($q) . '.json.want'; $want = is_file($wf) ? json_decode((string)@file_get_contents($wf), true) : null;
  if (!is_array($want) || (int)($want['uid'] ?? 0) !== (int)$uid || time() - (int)($want['at'] ?? 0) > OVERPASS_PUT_S) { alog('warn', 'api', 'Gewässernetz vom Gerät abgelehnt (keine offene Abfrage)'); fail('Für diese Abfrage wird kein Gewässernetz erwartet', 409); }
  // Ausschnitt als [s, w, n, e] mit Rand
  $bb = null; if ($area) { $dl = OVERPASS_PUT_M / 111320;
    if ($area[0] === 'around') { $r = $area[1] / 111320; $dlo = ($r + $dl) / max(0.01, cos(deg2rad($area[2]))); $bb = [$area[2] - $r - $dl, $area[3] - $dlo, $area[2] + $r + $dl, $area[3] + $dlo]; }
    else { $dlo = $dl / max(0.01, cos(deg2rad(($area[1] + $area[3]) / 2))); $bb = [$area[1] - $dl, $area[2] - $dlo, $area[3] + $dl, $area[4] + $dlo]; } }
  $num = fn($x, $m) => (is_int($x) || is_float($x)) && abs($x) <= $m;
  $w = [];
  foreach ($els as $e) {
    $n = $e['nodes'] ?? null; $g = $e['geometry'] ?? null; $t = $e['tags'] ?? [];
    if (($e['type'] ?? '') !== 'way' || !is_int($e['id'] ?? null) || !is_array($n) || !is_array($g) || count($n) < 2 || count($n) !== count($g) || count($n) > 100000) fail('Ungültiges Gewässernetz');
    if (!is_array($t) || !preg_match('/^(river|stream|canal)$/', (string)($t['waterway'] ?? ''))) fail('Ungültiges Gewässernetz');
    $p = [];
    foreach ($n as $k => $id) {
      if (!is_int($id) || !$num($g[$k]['lat'] ?? null, 90) || !$num($g[$k]['lon'] ?? null, 180)) fail('Ungültiges Gewässernetz');
      $p[] = ['lat' => (float)$g[$k]['lat'], 'lon' => (float)$g[$k]['lon']];
    }
    if ($bb && !array_filter($p, fn($x) => $x['lat'] >= $bb[0] && $x['lat'] <= $bb[2] && $x['lon'] >= $bb[1] && $x['lon'] <= $bb[3])) fail('Ungültiges Gewässernetz (ausserhalb des Ausschnitts)');
    $w[] = ['type' => 'way', 'id' => $e['id'], 'nodes' => array_values($n), 'geometry' => $p, 'tags' => ['waterway' => $t['waterway']] + (is_string($t['name'] ?? null) ? ['name' => mb_substr($t['name'], 0, 200)] : [])];
  }
  $dir = __DIR__ . '/data/overpass'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $file = "$dir/" . sha1($q) . '.json'; clearstatcache(true, $file);
  if (!$ttl || (is_file($file) && time() - filemtime($file) < $ttl)) out(['ok' => true]); // kein Cache bzw. schon aktuell: nichts überschreiben
  $tmp = "$file." . bin2hex(random_bytes(4)) . '.tmp';
  if (file_put_contents($tmp, json_encode(['elements' => $w])) !== false) { rename($tmp, $file); @unlink($wf); }
  out(['ok' => true]);
}
// Ausschnitt aus den Parametern, geprüft und auf 5 Nachkommastellen gerundet wie in der Overpass-Abfrage: ['around', m, lat, lon] oder ['bbox', s, w, n, e]
function overpassArea($in) { $f = fn($x) => (float)sprintf('%.5F', (float)$x);
  if (isset($in['around'])) {
    [$r, $la, $lo] = array_map('floatval', array_values((array)$in['around']) + [0, 0, 0]);
    if ($r < 100 || $r > 30000 || abs($la) > 90 || abs($lo) > 180) fail('Ungültiger Umkreis');
    return ['around', (int)round($r), $f($la), $f($lo)];
  }
  if (isset($in['bbox'])) {
    [$s, $w, $n, $e] = array_map('floatval', array_values((array)$in['bbox']) + [0, 0, 0, 0]);
    if ($s >= $n || $w >= $e || $n - $s > 1 || $e - $w > 1.5 || abs($s) > 90 || abs($n) > 90 || abs($w) > 180 || abs($e) > 180) fail('Ungültiger Ausschnitt');
    return ['bbox', $f($s), $f($w), $f($n), $f($e)];
  }
  fail('Ausschnitt fehlt'); }
function overpassQuery($in) { // Abfrage aus Parametern bauen (keine freien Abfragen über den Server)
  $a = overpassArea($in); $f = fn($x) => sprintf('%.5F', $x);
  $sel = $a[0] === 'around' ? 'around:' . $a[1] . ',' . $f($a[2]) . ',' . $f($a[3]) : implode(',', array_map($f, array_slice($a, 1)));
  return '[out:json][timeout:25];way(' . $sel . ')["waterway"~"^(river|stream|canal)$"];out geom;';
}
function overpassFetch($q) { // erste Antwort mit elements, sonst null; jeder Versuch zählt in der Statistik (opStat)
  foreach (overpassActive() as $url) {
    $t = microtime(true); $err = '';
    [$ne, $no] = netCheck($url); $code = 0; $r = false;
    if ($ne) $err = $ne;
    elseif (function_exists('curl_init')) {
      $c = curl_init($url); curl_setopt_array($c, CURL_CA + $no + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 15, CURLOPT_POST => 1, CURLOPT_POSTFIELDS => http_build_query(['data' => $q]), CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']);
      $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
      if ($r === false) $err = curl_errno($c) === CURLE_OPERATION_TIMEDOUT ? 'Zeitüberschreitung' : curl_error($c);
    } else {
      $r = @file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'timeout' => 15, 'ignore_errors' => true, 'header' => "Content-Type: application/x-www-form-urlencoded\r\nUser-Agent: SwiftwaterRescue/0.1\r\n", 'content' => http_build_query(['data' => $q])]]));
      $code = preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0] ?? '', $m) ? (int)$m[1] : 0;
      if ($r === false) $err = 'Keine Antwort';
    }
    $good = $code === 200 && is_string($r) && isset(json_decode($r, true)['elements']);
    opStat($url, 'server', $good, (microtime(true) - $t) * 1000, $good ? null : ($err ?: ($code !== 200 ? "HTTP $code" : 'Ungültige Antwort')));
    if ($good) return $r;
  }
  return null;
}
// Verwendungsstatistik je Overpass-Server und Quelle (Issue #45, Tabelle overpass_stats); darf die Abfrage nie stören
function opStat($url, $src, $ok, $ms, $err = null) { global $db;
  if (!$ok) alog('warn', 'overpass', ($url === PG_STAT ? 'PostGIS' : ($url === PGA_STAT ? 'PostGIS-API' : 'Overpass')) . ($src === 'device' ? ' (vom Gerät gemeldet)' : '') . ' ohne Antwort', ['url' => $url, 'err' => $err === null ? null : mb_substr($err, 0, 200), 'ms' => (int)$ms]); // Applikationslog (Issue #139)
  try {
    $now = time(); $err = $err === null ? null : mb_substr($err, 0, 150);
    $u = $db->prepare($ok ? "UPDATE overpass_stats SET uses=uses+1, ok=ok+1, ok_ms=ok_ms+?, last_ok=? WHERE url=? AND src=?" : "UPDATE overpass_stats SET uses=uses+1, fails=fails+1, last_fail=?, last_err=? WHERE url=? AND src=?");
    $p = $ok ? [(int)$ms, $now, $url, $src] : [$now, $err, $url, $src];
    $u->execute($p); if ($u->rowCount()) return;
    if (setting('overpass_stats_since', '') === '') setSetting('overpass_stats_since', (string)$now);
    try { $db->prepare("INSERT INTO overpass_stats(url,src,uses,ok,fails,ok_ms,last_ok,last_fail,last_err) VALUES(?,?,1,?,?,?,?,?,?)")->execute([$url, $src, $ok ? 1 : 0, $ok ? 0 : 1, $ok ? (int)$ms : 0, $ok ? $now : null, $ok ? null : $now, $err]); }
    catch (Throwable $e) { $u->execute($p); } // gleichzeitig angelegt: dann zählen
  } catch (Throwable $e) {}
}

// Routen: overpass, overpass/stat, overpass/stats, overpass/stats/reset, overpass/put, postgis/test, pgapi/test
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function waterRoute($route) { global $c, $db, $e, $h, $in, $key, $la, $lo, $m, $miss, $p, $props, $pw, $r, $s, $t, $t2, $tb, $w, $x;
 switch ($route) {
 default: return;
 case 'overpass': // Gewässernetz für Suchgebiet und Flussdistanz (alle angemeldeten Personen): around [m, lat, lon] oder bbox [s, w, n, e]; Antwort wie Overpass
  overpassServe(overpassQuery($in), overpassArea($in));
 case 'overpass/stat': // Ergebnisse der direkten Abfragen des Geräts (Rückfall bei 502) für die Statistik: results [{url, ok, ms, err}], nur hinterlegte Server
  foreach (array_slice((array)($in['results'] ?? []), 0, 8) as $x) {
    if (!is_array($x) || !in_array($x['url'] ?? null, overpassActive(), true)) continue;
    opStat($x['url'], 'device', !empty($x['ok']), min(max(0, (float)($x['ms'] ?? 0)), 120000), empty($x['ok']) ? (mb_substr(trim((string)($x['err'] ?? '')), 0, 150) ?: 'Fehler') : null);
  }
  out(['ok' => true]);
 case 'overpass/stats': need('cfg_map'); // Statistik für die Verwaltung (Geodaten-Quellen)
  out(['since' => (int)setting('overpass_stats_since', '0') ?: null, 'rows' => array_map(fn($r) => ints($r, ['uses', 'ok', 'fails', 'ok_ms', 'last_ok', 'last_fail']), $db->query("SELECT * FROM overpass_stats ORDER BY url, src")->fetchAll())]);
 case 'overpass/stats/reset': need('cfg_map');
  $db->exec("DELETE FROM overpass_stats"); setSetting('overpass_stats_since', (string)time()); out(['ok' => true]);
 case 'overpass/put': // Ergebnis einer direkten Abfrage des Geräts (Rückfall bei 502), gleiche Parameter wie overpass plus elements
  overpassPut(overpassQuery($in), $in['elements'] ?? null, overpassArea($in));

 case 'postgis/test': need('cfg_map'); // Verbindung, Tabelle und eine Beispielabfrage (Umkreis 5 km um lat/lon, Standard Bern); cfg = noch nicht gespeicherte Einstellung, Passwort leer = gespeichertes
  $c = isset($in['cfg']) ? pgIn(['on' => 0] + (array)$in['cfg']) : pgCfg(); $pw = is_string($in['cfg']['pass'] ?? null) && $in['cfg']['pass'] !== '' ? $in['cfg']['pass'] : (string)setting('postgis_pass', '');
  if ($c['host'] === '' || $c['db'] === '' || $c['user'] === '') out(['ok' => false, 'err' => 'Host, Datenbank und Benutzer angeben']);
  $t = microtime(true); $r = ['ok' => false, 'ext' => extension_loaded('pdo_pgsql') ? 1 : 0];
  try { $p = pgConnect($c, $pw); $r['connect_ms'] = (int)((microtime(true) - $t) * 1000);
    $r['postgis'] = (string)$p->query("SELECT PostGIS_Lib_Version()")->fetchColumn();
    $tb = explode('.', $c['table']); $s = $p->prepare("SELECT to_regclass(?)"); $s->execute([pgTable($c)]); if (!$s->fetchColumn()) throw new RuntimeException('Tabelle ' . $c['table'] . ' nicht gefunden');
    $s = $p->prepare("SELECT Find_SRID(?, ?, 'geom')"); $s->execute([count($tb) > 1 ? $tb[0] : 'public', end($tb)]); $r['srid'] = (int)$s->fetchColumn();
    if ($r['srid'] !== 4326) throw new RuntimeException('Spalte geom hat SRID ' . $r['srid'] . ', nötig ist 4326 (WGS84)');
    $s = $p->prepare("SELECT reltuples::bigint FROM pg_class WHERE oid = to_regclass(?)"); $s->execute([pgTable($c)]); $r['rows'] = (int)$s->fetchColumn(); // Schätzung der Statistik, ohne die ganze Tabelle zu zählen
    $la = is_numeric($in['lat'] ?? null) ? (float)$in['lat'] : 46.948; $lo = is_numeric($in['lon'] ?? null) ? (float)$in['lon'] : 7.4474;
    $t2 = microtime(true); $w = pgWays($p, $c, ['around', 5000, $la, $lo]); $r['query_ms'] = (int)((microtime(true) - $t2) * 1000);
    $r['ways'] = count($w); $r['names'] = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => $x['tags']['name'] ?? null, $w)))), 0, 8); $r['ok'] = true; }
  catch (Throwable $e) { $r['err'] = pgErr($e); }
  $r['ms'] = (int)((microtime(true) - $t) * 1000); out($r);
 /* E-Mail-Alarm (Issue #65): Einstellung, Test der Verbindung, Prüfen einer Beispiel-E-Mail, Abruf von Hand, Schlüssel für Cron-Job und Webhook */
 case 'pgapi/test': need('cfg_map'); // PostGIS-API: Erreichbarkeit (/health), Layer (SRID, Geometrie, Eigenschaften) und Beispielabfrage 5 km um lat/lon (Standard Bern); cfg = ungespeichert, Key leer = gespeicherter
  $c = isset($in['cfg']) ? pgaIn(['on' => 0] + (array)$in['cfg']) : pgaCfg(); $key = is_string($in['cfg']['key'] ?? null) && trim($in['cfg']['key']) !== '' ? trim($in['cfg']['key']) : (string)setting('pgapi_key', '');
  if ($c['url'] === '') out(['ok' => false, 'err' => 'Adresse angeben']);
  $t = microtime(true); $r = ['ok' => false];
  try { $h = pgaReq($c, '', '/health'); $r['health_ms'] = (int)((microtime(true) - $t) * 1000); $r['version'] = mb_substr((string)($h['version'] ?? ''), 0, 40);
    $m = pgaReq($c, $key, '/api/v1/layers/' . rawurlencode($c['layer']));
    $r['srid'] = (int)($m['srid'] ?? 0); $r['geom'] = mb_substr((string)($m['geometryType'] ?? ''), 0, 40); $r['max'] = (int)($m['maxFeatures'] ?? 0);
    $props = array_map(fn($p) => (string)($p['name'] ?? ''), (array)($m['properties'] ?? []));
    $miss = array_values(array_diff(['waterway', 'name'], $props)); if ($miss) throw new RuntimeException('Layer ohne Eigenschaft ' . implode(', ', $miss));
    if (empty($m['idColumn'])) $r['warn'] = 'Layer ohne idColumn: die Wege erhalten eigene IDs';
    $la = is_numeric($in['lat'] ?? null) ? (float)$in['lat'] : 46.948; $lo = is_numeric($in['lon'] ?? null) ? (float)$in['lon'] : 7.4474;
    $t2 = microtime(true); $w = pgaWays($c, $key, ['around', 5000, $la, $lo]); $r['query_ms'] = (int)((microtime(true) - $t2) * 1000);
    $r['ways'] = count($w); $r['names'] = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => $x['tags']['name'] ?? null, $w)))), 0, 8); $r['ok'] = true; }
  catch (Throwable $e) { $r['err'] = mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200); }
  $r['ms'] = (int)((microtime(true) - $t) * 1000); out($r);
 /* ---------- AI-Assistent (Issue #111) ---------- */
 }
 fail('Unbekannte Route', 404);
}
