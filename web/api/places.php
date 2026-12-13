<?php
// Feste Standorte: Kategorien, Eigenschaften, Navigationspunkte (Issue #96, #134, #182)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in placeRoute() (vor dem switch aufgerufen).

const PLACE_EFFECTS = ['none' => 'Nur Anzeige', 'warn' => 'Warnung (Flussdistanz, im Suchgebiet hervorgehoben)', 'stop' => 'Begrenzt das Suchgebiet (wie ein Sicherungsposten)', 'surge' => 'Schwallbetrieb (Kraftwerk: Hinweis bei Pegel & Abfluss)']; // surge: Issue #246
const PLACE_NAV_MAX = 10;
// Vorbereitete Übung eines Einsatzes (Issue #29) und ob die angemeldete Person sie leitet (Übungsleitung: Rechte der Einsatzleitung, wird nicht alarmiert, kann zusätzlich teilnehmen)
// Feste Standorte (Issue #96): permanente bei scharfen Einsätzen und spontanen Übungen alle aktiven; bei vorbereiteten Übungen die gewählten (ex_plans.places, JSON, NULL = alle) plus die eigenen der Übung
// Bereich (Polygon) statt Punkt: pts = JSON [[lat, lon], …] mit 3–200 Eckpunkten, lat/lon = Mitte (für Navigation und Startansicht); NULL = Punkt
// Linie (Issue #134, z. B. Fahrrinne): line = 1, pts mit 2–200 Punkten in Zeichenreihenfolge, lat/lon = Punkt auf halber Länge
function placeRow($r) { $r = floats(ints($r, ['id', 'plan_id', 'active', 'sort', 'line']), ['lat', 'lon']); $r['cat_id'] = $r['cat_id'] === null ? null : (int)$r['cat_id']; $r['line'] = empty($r['line']) ? 0 : 1;
  $p = $r['pts'] === null ? null : json_decode($r['pts'], true); $r['pts'] = is_array($p) && count($p) >= ($r['line'] ? 2 : 3) ? array_map(fn($q) => [(float)$q[0], (float)$q[1]], $p) : null; if (!$r['pts']) $r['line'] = 0;
  // Issue #182: Eigenschaften (IDs), Quelle (src_ref, Stand des Abgleichs: src_state changed|gone, src_diff, src_new = neuer Stand der Quelle), src_chk = zuletzt geprüft
  $r['props'] = array_values(array_map('intval', array_filter((array)json_decode((string)($r['props'] ?? ''), true), 'is_numeric')));
  foreach (['src_data', 'src_new', 'src_diff'] as $k) if (array_key_exists($k, $r)) $r[$k] = $r[$k] === null ? null : json_decode($r[$k], true);
  foreach (['src_at', 'src_chk'] as $k) if (array_key_exists($k, $r) && $r[$k] !== null) $r[$k] = (int)$r[$k];
  return $r; }
// Navigationspunkte je Standort (Issue #182): [{lat, lon, note}] in der Reihenfolge der Verwaltung
function placeNav($ids) { global $db; $ids = array_values(array_unique(array_map('intval', $ids))); if (!$ids) return [];
  $r = []; foreach ($db->query("SELECT place_id,lat,lon,note FROM place_nav WHERE place_id IN (" . implode(',', $ids) . ") ORDER BY place_id, sort, id")->fetchAll() as $n) $r[(int)$n['place_id']][] = ['lat' => (float)$n['lat'], 'lon' => (float)$n['lon'], 'note' => (string)($n['note'] ?? '')];
  return $r; }
function placeNavIn($v) { if (!is_array($v)) fail('Ungültige Navigationspunkte'); if (count($v) > PLACE_NAV_MAX) fail('Höchstens ' . PLACE_NAV_MAX . ' Navigationspunkte je Standort');
  return array_map(function ($q) { if (!is_array($q) || !isset($q['lat'], $q['lon'])) fail('Ungültiger Navigationspunkt'); [$la, $lo] = llIn($q['lat'], $q['lon']); return [$la, $lo, mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($q['note'] ?? ''))), 0, 120)]; }, array_values($v)); }
function placeNavSet($id, $nav) { global $db; $db->prepare("DELETE FROM place_nav WHERE place_id=?")->execute([(int)$id]); $i = $db->prepare("INSERT INTO place_nav(place_id,lat,lon,note,sort) VALUES(?,?,?,?,?)");
  foreach ($nav as $n => [$la, $lo, $no]) $i->execute([(int)$id, $la, $lo, $no === '' ? null : $no, $n]); }
// Rechte für feste Standorte: permanente mit cfg_map (bzw. $geo: Übernahme aus Geodaten mit Recht geo), einer vorbereiteten Übung mit ex_plan, nur vor deren Start
function placeAllowed($pid, $geo = false) { global $db; if ($pid === null) { if (!$geo) need('cfg_map'); return; }
  plannerOnly(); $s = $db->prepare("SELECT incident_id FROM ex_plans WHERE id=? AND active=1"); $s->execute([$pid]); $p = $s->fetch() ?: fail('Übung nicht gefunden', 404); if ($p['incident_id'] !== null) fail('Die Übung wurde bereits gestartet'); }
// fester Standort anlegen ($old null) oder ändern, liefert die ID. Felder: name, descr, abbr, color, lat/lon bzw. pts (line), active, cat_id, props, nav;
// src = Objekt aus den Geodaten (nur beim Anlegen: Verknüpfung mit der Quelle, Stand für den Abgleich; Lage aus dem Objekt, falls nicht übergeben)
function placeSave($in, $old, $pid) { global $db, $now;
  $src = !$old && is_array($in['src'] ?? null) ? $in['src'] : null; $multi = null;
  if (!$old && is_array($in['srcs'] ?? null)) { // mehrere Objekte zu einem Standort zusammengefasst: Lage und Name aus dem Formular, Quelle = alle Objekte
    $multi = array_values($in['srcs']); if (count($multi) < 2 || count($multi) > GEO_MERGE_MAX) fail('Zusammenfassen: 2–' . GEO_MERGE_MAX . ' Objekte');
    foreach ($multi as $o) if (!is_array($o) || !preg_match('/^[NWRX]\d{1,15}$/', (string)($o['ref'] ?? '')) || !isset(GEO_KINDS[$o['kind'] ?? '']) || !is_numeric($o['lat'] ?? null) || !is_numeric($o['lon'] ?? null)) fail('Ungültiges Objekt der Geodaten');
    if (count(array_unique(array_column($multi, 'ref'))) !== count($multi)) fail('Ein Objekt ist doppelt ausgewählt'); $src = null; }
  if ($src) { if (!preg_match('/^[NWRX]\d{1,15}$/', (string)($src['ref'] ?? '')) || !isset(GEO_KINDS[$src['kind'] ?? ''])) fail('Ungültiges Objekt der Geodaten');
    if (!isset($in['lat']) && !isset($in['pts'])) { if (!empty($src['pts'])) { $in['pts'] = $src['pts']; $in['line'] = $src['line'] ?? 0; } else { $in['lat'] = $src['lat'] ?? null; $in['lon'] = $src['lon'] ?? null; } }
    if (trim((string)($in['name'] ?? '')) === '') $in['name'] = geoName($src); }
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $de = mb_substr(trim((string)($in['descr'] ?? '')), 0, 500); [$ab, $co] = extStyle($in);
  $ln = !empty($in['line']) ? 1 : 0; // Linie (Issue #134, z. B. Fahrrinne): pts mit 2–200 Punkten
  $pts = null; if (!empty($in['pts'])) { $pts = placePts($in['pts'], $ln); $ll = $ln ? lineMid($pts) : [round(array_sum(array_column($pts, 0)) / count($pts), 7), round(array_sum(array_column($pts, 1)) / count($pts), 7)]; } // Bereich: Mitte = Schwerpunkt der Eckpunkte, Linie: Punkt auf halber Länge
  elseif ($ln) fail('Eine Linie braucht 2–200 Punkte');
  elseif (!isset($in['lat'], $in['lon']) || $in['lat'] === '' || $in['lon'] === '') fail('Standort fehlt'); else $ll = llIn($in['lat'], $in['lon']);
  $pj = $pts ? json_encode($pts) : null; if ($pts) $ab = null; // Bereiche und Linien haben kein Kürzel (nur Marker zeigen es)
  $ac = $pid !== null || !array_key_exists('active', $in) || !empty($in['active']) ? 1 : 0;
  $cid = null; if (!empty($in['cat_id'])) { $s = $db->prepare("SELECT id FROM place_cats WHERE id=?"); $s->execute([(int)$in['cat_id']]); $cid = $s->fetchColumn() ? (int)$in['cat_id'] : fail('Kategorie nicht gefunden', 404); }
  $pr = array_key_exists('props', $in) ? json_encode(placePropsIn($in['props'])) : ($old ? $old['props'] : null); $nav = array_key_exists('nav', $in) ? placeNavIn($in['nav']) : null;
  if ($old) { $db->prepare("UPDATE places SET name=?,descr=?,abbr=?,color=?,lat=?,lon=?,active=?,cat_id=?,pts=?,line=?,sort=?,props=? WHERE id=?")->execute([$nm, $de, $ab, $co, $ll[0], $ll[1], $ac, $cid, $pj, $ln, ($old['cat_id'] === null ? null : (int)$old['cat_id']) === $cid ? $old['sort'] : null, $pr, (int)$old['id']]); $id = (int)$old['id']; } // andere Kategorie: dort ans Ende
  else { $db->prepare("INSERT INTO places(plan_id,name,descr,abbr,color,lat,lon,active,cat_id,pts,line,props,src_ref,src_kind,src_data,src_at,src_chk) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
      ->execute([$pid, $nm, $de, $ab, $co, $ll[0], $ll[1], $ac, $cid, $pj, $ln, $pr, $src ? $src['ref'] : ($multi ? implode(',', array_column($multi, 'ref')) : null), $src ? $src['kind'] : ($multi ? $multi[0]['kind'] : null),
        $src ? json_encode(geoSnapIn($src), JSON_UNESCAPED_UNICODE) : ($multi ? json_encode(['multi' => array_map('geoSnapIn', $multi)], JSON_UNESCAPED_UNICODE) : null), $src || $multi ? $now : null, $src || $multi ? $now : null]);
    $id = (int)$db->lastInsertId(); }
  if ($nav !== null) placeNavSet($id, $nav);
  return $id; }
// Eigenschaften fester Standorte (Issue #182), effect: PLACE_EFFECTS
function placeProps($all = false) { global $db; return array_map(fn($r) => ints($r, ['id', 'sort', 'active']), $db->query("SELECT id,name,icon,color,effect,sort,active FROM place_props" . ($all ? '' : ' WHERE active=1') . " ORDER BY " . SORT_ORDER)->fetchAll()); }
function placePropsIn($v) { $ok = array_column(placeProps(), 'id'); return array_values(array_intersect($ok, array_map('intval', array_filter((array)$v, 'is_numeric')))); }
function placePts($v, $line = false) { $n = $line ? 2 : 3; if (!is_array($v) || count($v) < $n || count($v) > 200) fail($line ? 'Eine Linie braucht 2–200 Punkte' : 'Ein Bereich braucht 3–200 Eckpunkte'); return array_map(fn($q) => is_array($q) && count($q) === 2 ? llIn($q[0], $q[1]) : fail('Ungültige Koordinaten'), array_values($v)); }
// Kategorien fester Standorte: def_on = Standard eingeblendet; prio = im Fenster «Markierungen» immer zuoberst, unabhängig vom Einsatzgebiet; pro Person übersteuert in users.place_view (JSON {Kategorie-ID: 0|1}, '0' = ohne Kategorie)
// Reihenfolge (sort, in der Verwaltung mit ↑/↓): Kategorien untereinander, Standorte innerhalb ihrer Kategorie; NULL (noch nie verschoben, neu) nach den sortierten, nach Name
// SORT_ORDER steht weiter oben (bei PLACE_EFFECTS), weil public/state die Flusssperren braucht
function placeCats() { global $db; return array_map(fn($r) => ints($r, ['id', 'def_on', 'prio']), $db->query("SELECT id,name,def_on,prio FROM place_cats ORDER BY " . SORT_ORDER)->fetchAll()); }
// zusätzlich lbl = Namen auf der Karte (0 = nur beim Darüberfahren/im Popup)
function placeView($v) { $o = []; foreach ((array)(is_string($v) ? json_decode($v, true) : $v) as $k => $x) if (preg_match('/^\d{1,9}$/', (string)$k)) $o[(string)(int)$k] = empty($x) ? 0 : 1; elseif ($k === 'lbl') $o['lbl'] = empty($x) ? 0 : 1; return $o; }
function placesOf($planId, $src = false) { global $db; $s = $db->prepare("SELECT id,plan_id,cat_id,name,descr,abbr,color,lat,lon,pts,line,active,sort,props,src_ref,src_kind" . ($src ? ',src_data,src_new,src_state,src_diff,src_at,src_chk' : '') . " FROM places WHERE plan_id" . ($planId === null ? ' IS NULL' : '=?') . " ORDER BY " . SORT_ORDER); $s->execute($planId === null ? [] : [(int)$planId]);
  $r = array_map('placeRow', $s->fetchAll()); $nv = placeNav(array_column($r, 'id')); foreach ($r as &$f) $f['nav'] = $nv[$f['id']] ?? []; unset($f); return $r; } // $src: Stand des Abgleichs mitliefern (Verwaltung)
function placeSel($p) { $v = $p['places'] ?? null; return $v === null ? null : array_values(array_map('intval', (array)json_decode($v, true))); }
// Werkzeug Flussdistanz: Vergleichsgeschwindigkeiten in km/h (Einstellung rd_speeds, kommagetrennt)
// Fenster «Markierungen»: feste Standorte gelten als «im Einsatzgebiet» bis zu dieser Distanz vom Suchgebiet (km, 0–200, Standard 10; 0 = nur im Suchgebiet)
function placeNearKm() { $v = setting('place_near_km', ''); return is_numeric($v) ? max(0.0, min(200.0, (float)$v)) : 10.0; }
// Ortsname zu Koordinaten: swisstopo-Ortschaftenverzeichnis, ausserhalb der Schweiz OpenStreetMap (Nominatim), sonst Koordinaten
function placeName($la, $lo) {
  $r = json_decode(http_get('https://api3.geo.admin.ch/rest/services/api/MapServer/identify?geometryType=esriGeometryPoint&sr=4326&tolerance=0&returnGeometry=false&lang=de&layers=all:ch.swisstopo-vd.ortschaftenverzeichnis_plz&geometry=' . sprintf('%.6F,%.6F', $lo, $la)) ?: '', true);
  $n = $r['results'][0]['attributes']['langtext'] ?? null;
  if (is_string($n) && $n !== '') return $n;
  $r = json_decode(http_get('https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=14&accept-language=de&' . sprintf('lat=%.6F&lon=%.6F', $la, $lo)) ?: '', true);
  foreach (['village', 'town', 'city', 'suburb', 'hamlet', 'municipality'] as $k) if (!empty($r['address'][$k])) return $r['address'][$k];
  return sprintf('%.4F, %.4F', $la, $lo);
}

// Routen: places, place/cats, place/cat/save, place/cat/move, place/move, place/cat/remove, place/save, place/remove, place/props, place/prop/save, place/prop/move, place/prop/remove
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function placeRoute($route) { global $ac, $co, $db, $ef, $f, $ic, $in, $nm, $old, $on, $pid, $r, $s, $u, $v;
 switch ($route) {
 default: return;
 case 'places': need('cfg_map', 'ex_plan', 'geo'); // permanente feste Standorte, auch deaktivierte (Issue #96; Übungsleiter: Auswahl je Übung), mit Stand des Abgleichs (Issue #182)
  out(placesOf(null, true));
 case 'place/cats': need('cfg_map', 'ex_plan'); out(placeCats()); // Kategorien fester Standorte
 case 'place/cat/save': need('cfg_map'); // anlegen oder ändern: id, name, def_on (Standard eingeblendet), prio (priorisiert, fehlt = unverändert bzw. 0)
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60); if ($nm === '') fail('Name fehlt'); $on = !array_key_exists('def_on', $in) || !empty($in['def_on']) ? 1 : 0;
  if (!empty($in['id'])) { $s = $db->prepare("SELECT id FROM place_cats WHERE id=?"); $s->execute([(int)$in['id']]); if (!$s->fetchColumn()) fail('Kategorie nicht gefunden', 404);
    $db->prepare("UPDATE place_cats SET name=?, def_on=? WHERE id=?")->execute([$nm, $on, (int)$in['id']]);
    if (array_key_exists('prio', $in)) $db->prepare("UPDATE place_cats SET prio=? WHERE id=?")->execute([empty($in['prio']) ? 0 : 1, (int)$in['id']]); }
  else $db->prepare("INSERT INTO place_cats(name,def_on,prio) VALUES(?,?,?)")->execute([$nm, $on, empty($in['prio']) ? 0 : 1]);
  out(['ok' => true]);
 case 'place/cat/move': need('cfg_map'); // Kategorie um eine Stelle nach oben (dir -1) oder unten (dir 1)
  sortMove('place_cats', "SELECT id FROM place_cats ORDER BY " . SORT_ORDER, [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'place/move': // Standort innerhalb seiner Kategorie (und seiner Übung bzw. der permanenten) verschieben, Rechte wie place/save
  $s = $db->prepare("SELECT * FROM places WHERE id=?"); $s->execute([(int)($in['id'] ?? 0)]); $f = $s->fetch() ?: fail('Standort nicht gefunden', 404);
  if ($f['plan_id'] === null) need('cfg_map'); else { plannerOnly(); $s = $db->prepare("SELECT incident_id FROM ex_plans WHERE id=?"); $s->execute([(int)$f['plan_id']]); if ($s->fetchColumn() !== null) fail('Die Übung wurde bereits gestartet'); }
  sortMove('places', "SELECT id FROM places WHERE plan_id" . ($f['plan_id'] === null ? ' IS NULL' : '=' . (int)$f['plan_id']) . " AND cat_id" . ($f['cat_id'] === null ? ' IS NULL' : '=' . (int)$f['cat_id']) . " ORDER BY " . SORT_ORDER, [], (int)$f['id'], (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'place/cat/remove': need('cfg_map'); // Standorte der Kategorie gelten danach als «ohne Kategorie»
  $db->prepare("UPDATE places SET cat_id=NULL WHERE cat_id=?")->execute([(int)($in['id'] ?? 0)]); $db->prepare("DELETE FROM place_cats WHERE id=?")->execute([(int)($in['id'] ?? 0)]); out(['ok' => true]);
 case 'place/save': case 'place/remove': // fester Standort anlegen, ändern oder entfernen: permanent mit cfg_map, einer vorbereiteten Übung (plan_id) mit ex_plan, nur vor deren Start
  // neu aus Geodaten (src, Issue #182): mit Recht geo statt cfg_map
  $old = null; if (!empty($in['id'])) { $s = $db->prepare("SELECT * FROM places WHERE id=?"); $s->execute([(int)$in['id']]); $old = $s->fetch() ?: fail('Standort nicht gefunden', 404); }
  $pid = $old ? ($old['plan_id'] === null ? null : (int)$old['plan_id']) : (empty($in['plan_id']) ? null : (int)$in['plan_id']);
  if (!$old && !empty($in['src'])) need('geo');
  placeAllowed($pid, !$old && !empty($in['src']));
  if ($route === 'place/remove') { if (!$old) fail('Standort nicht gefunden', 404); $db->prepare("DELETE FROM places WHERE id=?")->execute([(int)$old['id']]); $db->prepare("DELETE FROM place_nav WHERE place_id=?")->execute([(int)$old['id']]); codeDropPlace($old['id'], $old['name']); out(['ok' => true]); }
  out(['ok' => true, 'id' => placeSave($in, $old, $pid)]);
 case 'place/props': need('cfg_map', 'ex_plan', 'geo'); out(['props' => placeProps(true), 'effects' => PLACE_EFFECTS]); // Eigenschaften fester Standorte (Issue #182), auch deaktivierte
 case 'place/prop/save': need('cfg_map'); // anlegen oder ändern: id, name, icon (kurz, z. B. Emoji), color, effect (PLACE_EFFECTS), active
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60); if ($nm === '') fail('Name fehlt'); $ef = (string)($in['effect'] ?? 'none'); if (!isset(PLACE_EFFECTS[$ef])) fail('Ungültige Wirkung');
  $ic = mb_substr(trim((string)($in['icon'] ?? '')), 0, 4) ?: null; $co = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['color'] ?? '')) ? $in['color'] : '#6c757d'; $ac = !array_key_exists('active', $in) || !empty($in['active']) ? 1 : 0;
  if (!empty($in['id'])) { $s = $db->prepare("SELECT id FROM place_props WHERE id=?"); $s->execute([(int)$in['id']]); if (!$s->fetchColumn()) fail('Eigenschaft nicht gefunden', 404);
    $db->prepare("UPDATE place_props SET name=?, icon=?, color=?, effect=?, active=? WHERE id=?")->execute([$nm, $ic, $co, $ef, $ac, (int)$in['id']]); }
  else $db->prepare("INSERT INTO place_props(name,icon,color,effect,active) VALUES(?,?,?,?,?)")->execute([$nm, $ic, $co, $ef, $ac]);
  out(['ok' => true]);
 case 'place/prop/move': need('cfg_map'); sortMove('place_props', "SELECT id FROM place_props ORDER BY " . SORT_ORDER, [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'place/prop/remove': need('cfg_map'); // entfernt die Eigenschaft auch bei allen Standorten
  $pid = (int)($in['id'] ?? 0); $u = $db->prepare("UPDATE places SET props=? WHERE id=?");
  foreach ($db->query("SELECT id,props FROM places WHERE props IS NOT NULL")->fetchAll() as $r) { $v = array_map('intval', (array)json_decode($r['props'], true)); if (in_array($pid, $v, true)) $u->execute([json_encode(array_values(array_diff($v, [$pid]))), (int)$r['id']]); }
  $db->prepare("DELETE FROM place_props WHERE id=?")->execute([$pid]); out(['ok' => true]);
 }
 fail('Unbekannte Route', 404);
}
