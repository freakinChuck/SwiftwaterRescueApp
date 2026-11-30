<?php
/* ---------- Abgesuchte Strecken im Suchgebiet (Issue #243) ----------
 Eingebunden von index.php nach der Totmann-Funktion. Funktion «swept» in FEATURES (je Einsatztyp), wirkt nur zusammen mit «area» (Suchgebiet).
 Der Server kennt das Gewässernetz nicht; er sammelt nur die Grundlagen, die Abschnitte und ihre Abdeckung rechnet das Gerät (sweptCalc in common.js, nativ swept.dart).
 Tabelle swept, eine Zeile je (Einsatz, Art, Schlüssel):
 - kind 'p': Standortmeldungen (incident/location) in grober Auflösung, Raster SW_GRID Dezimalstellen (ca. 11 m), auch ohne laufende Aufzeichnung.
   at = letzte Meldung in der Zelle, uid = von wem zuletzt. Von Hand gesetzte Standorte und ungenaue Meldungen (acc > SW_ACC) zählen nicht. Fahrten zählen (Entscheid zu #243).
 - kind 's': Markierung der Einsatzleitung je Abschnitt (k = «OSM-Weg-ID:Nummer», Abschnitt SEG_M = 50 m ab Wegbeginn), v 1 = abgesucht, 0 = nicht abgesucht
   (zurückgesetzt: Standortmeldungen vor at zählen für diesen Abschnitt nicht mehr). at = Zeitpunkt, uid = wer.
 Einstellung swept (Verwaltung → Funktionen → «Abgesuchte Strecken», Recht cfg_func): m = Sichtweite über das Ufergebiet hinaus, h = Zeit bis zum Verblassen. */

foreach ([
  "CREATE TABLE IF NOT EXISTS swept(id $ai, incident_id INT, kind VARCHAR(1), k VARCHAR(64), lat DOUBLE NULL, lon DOUBLE NULL, at BIGINT, uid INT NULL, v INT DEFAULT 1)",
] as $s) $db->exec($s);
try { $db->exec("CREATE UNIQUE INDEX swept_k ON swept(incident_id,kind,k)"); } catch (Throwable $e) {}
try { $db->exec("CREATE INDEX swept_at ON swept(incident_id,at)"); } catch (Throwable $e) {}

const SW_DEFAULT = ['m' => 30, 'h' => 2];
const SW_NUM = ['m' => [0, 200, 'Sichtweite über das Ufergebiet hinaus (m)'], 'h' => [1, 48, 'Abgesuchte Abschnitte verblassen über (h)']];
const SW_GRID = 4; // Dezimalstellen des Rasters der Standortmeldungen (ca. 11 m Nord-Süd, 7.5 m Ost-West)
const SW_ACC = 50; // ungenauere Standortmeldungen (Meter) zählen nicht
const SW_MAX_KEYS = 5000; // Abschnitte je Markierung

function swIn($v) { $d = SW_DEFAULT; if (!is_array($v)) $v = []; $r = [];
  foreach (SW_NUM as $k => [$lo, $hi]) $r[$k] = isset($v[$k]) && is_numeric($v[$k]) ? (int)max($lo, min($hi, round((float)$v[$k]))) : $d[$k]; return $r; }
function swCfg() { static $c = null; return $c ?? ($c = swIn(json_decode((string)setting('swept', ''), true))); }
function swOn($inc) { return feature($inc, 'swept') && feature($inc, 'area'); }
function swUpsert($incId, $kind, $k, $lat, $lon, $at, $u, $v) { global $db, $my;
  $db->prepare($my ? "INSERT INTO swept(incident_id,kind,k,lat,lon,at,uid,v) VALUES(?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE at=VALUES(at), uid=VALUES(uid), v=VALUES(v)"
                   : "INSERT INTO swept(incident_id,kind,k,lat,lon,at,uid,v) VALUES(?,?,?,?,?,?,?,?) ON CONFLICT(incident_id,kind,k) DO UPDATE SET at=excluded.at, uid=excluded.uid, v=excluded.v")
    ->execute([(int)$incId, $kind, $k, $lat, $lon, (int)$at, $u, (int)$v]); }

// Standortmeldung (incident/location): Zelle des Rasters als besucht nachführen
function swLoc($inc, $la, $lo, $in) { global $uid, $now;
  if (!swOn($inc) || !empty($in['manual']) || (isset($in['acc']) && is_numeric($in['acc']) && (float)$in['acc'] > SW_ACC)) return;
  if (abs($la) > 90 || abs($lo) > 180 || ($la == 0 && $lo == 0)) return;
  $a = round($la, SW_GRID); $b = round($lo, SW_GRID);
  swUpsert($inc['id'], 'p', sprintf('%.' . SW_GRID . 'f,%.' . SW_GRID . 'f', $a, $b), $a, $b, $now, $uid, 1); }

// incident/state: v = Stand (ändert sich mit jeder neuen Zeile bzw. Meldung), damit die Geräte incident/swept nur bei Bedarf abfragen
function swState($inc) { global $db; $c = swCfg();
  $s = $db->prepare("SELECT COUNT(*) n, MAX(at) m FROM swept WHERE incident_id=?"); $s->execute([(int)$inc['id']]); $r = $s->fetch(); $s->closeCursor();
  return ['v' => (int)$r['n'] . ':' . (int)$r['m'], 'm' => $c['m'], 'h' => $c['h']]; }

// Einsatz anonymisieren bzw. Aufzeichnung löschen (anon.php, index.php): Personenbezug entfernen bzw. Standortraster löschen
function swAnon($incId, $pts = false) { global $db;
  $db->prepare("UPDATE swept SET uid=NULL WHERE incident_id=?")->execute([(int)$incId]);
  if ($pts) $db->prepare("DELETE FROM swept WHERE incident_id=? AND kind='p'")->execute([(int)$incId]); }

function swRoute($route) { global $db, $in, $uid, $now;
  if (strncmp($route, 'swept/', 6) !== 0 && strncmp($route, 'incident/swept', 14) !== 0) return;
  switch ($route) {
  case 'swept/cfg': need('cfg_func'); out(['cfg' => swCfg(), 'def' => SW_DEFAULT, 'num' => SW_NUM]);
  case 'swept/cfg/save': need('cfg_func'); setSetting('swept', json_encode(swIn($in['cfg'] ?? null))); alog('info', 'cfg', 'Einstellungen «Abgesuchte Strecken» gespeichert'); out(['ok' => true]);
  }
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!swOn($inc)) fail('Die Funktion «Abgesuchte Strecken» ist für diesen Einsatztyp ausgeschaltet', 403);
  if (!isActivePart((int)$inc['id']) && !canManage($inc)) fail('Nicht im Einsatz', 403);
  switch ($route) {
  case 'incident/swept': // since = nur Zeilen ab diesem Zeitpunkt (die Geräte führen nach)
    $since = max(0, (int)($in['since'] ?? 0));
    $s = $db->prepare("SELECT kind,k,lat,lon,at,uid,v FROM swept WHERE incident_id=? AND at>=? ORDER BY at"); $s->execute([(int)$inc['id'], $since]);
    $pts = []; $segs = [];
    foreach ($s->fetchAll() as $r) {
      $u = $r['uid'] === null ? null : (int)$r['uid'];
      if ($r['kind'] === 'p') $pts[] = [(float)$r['lat'], (float)$r['lon'], (int)$r['at'], $u];
      else $segs[] = [$r['k'], (int)$r['at'], (int)$r['v'], $u]; }
    out(['pts' => $pts, 'segs' => $segs, 'now' => $now]);
  case 'incident/swept/mark': // Einsatzleitung: keys = Abschnitte, v 1 = abgesucht, 0 = nicht abgesucht; len = Länge in m (nur für das Log)
    if (!canManage($inc)) fail('Nur die Einsatzleitung kann Abschnitte markieren', 403);
    $keys = array_values(array_unique(array_filter((array)($in['keys'] ?? []), fn($k) => is_string($k) && preg_match('/^-?\d{1,19}:\d{1,6}$/', $k))));
    if (!$keys) fail('Keine Abschnitte gewählt'); if (count($keys) > SW_MAX_KEYS) fail('Zu viele Abschnitte auf einmal');
    $v = empty($in['v']) ? 0 : 1; $len = max(0, min(1e6, (float)($in['len'] ?? 0)));
    $db->beginTransaction();
    try { foreach ($keys as $k) swUpsert($inc['id'], 's', $k, null, null, $now, $uid, $v); $db->commit(); } catch (Throwable $e) { $db->rollBack(); throw $e; }
    $l = $len >= 1000 ? number_format($len / 1000, 1, '.', '') . ' km' : (round($len / 10) * 10) . ' m';
    logev($inc['id'], $uid, 'swept', ($v ? 'markiert ' : 'setzt ') . ($len > 0 ? "$l " : '') . 'im Suchgebiet ' . ($v ? 'als abgesucht' : 'auf «nicht abgesucht» zurück'));
    out(['ok' => true]);
  }
  fail('Unbekannte Route', 404); }
