<?php
// Fahrzeuge mit BLE-Beacons (Issue #177, #224)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in vehRoute() (vor dem switch aufgerufen).

// Ein Beacon (iBeacon: UUID, Major, Minor) sendet nur seine Kennung; den Standort liefert das Handy, das es sieht (nur die native App scannt).
// Einstellung beacon (JSON, beaconCfg/beaconIn): uuid = Standard-UUID der Organisation (beim ersten Bedarf erzeugt), uuids = höchstens 5 weitere für Beacons mit fester UUID
// (iOS überwacht je App höchstens 20 Regionen, verteilt auf alle Konten); home = Erkennen ausserhalb von Einsätzen erlaubt (je Person freiwillig, users.beacon),
// home_min = Abstand der Meldungen ausserhalb, inc_s = im Einsatz je Fahrzeug, stale_min = danach blass; app = Sichtbarkeit im Einsatz (wie Helikopter),
// home_vis = ausserhalb (all, perm = nur mit Recht veh_home, off); public = öffentliche Ansicht; assign/assign_rssi = Personen im Fahrzeug, link/link_rssi = Verbund automatisch.
const BEACON_DEFAULT = ['uuid' => '', 'uuids' => [], 'home' => 0, 'home_min' => 15, 'inc_s' => 30, 'stale_min' => 30, 'app' => 'all', 'home_vis' => 'perm', 'public' => 0, 'assign' => 1, 'assign_rssi' => -70, 'link' => 1, 'link_rssi' => -75];
const BEACON_NUM = ['home_min' => [1, 240, 'Abstand der Meldungen ausserhalb von Einsätzen (min)'], 'inc_s' => [5, 600, 'Abstand der Meldungen im Einsatz je Fahrzeug (s)'], 'stale_min' => [1, 1440, 'Blass nach (min ohne Sichtung)'],
  'assign_rssi' => [-100, -30, 'Signalschwelle «im Fahrzeug» (dBm)'], 'link_rssi' => [-100, -30, 'Signalschwelle Verbund (dBm)']];
const VEH_APP = ['all' => 'Alle', 'part' => 'Teilnehmende und Einsatzleitung', 'lead' => 'Nur die Einsatzleitung', 'off' => 'Niemand'];
const VEH_HOME = ['all' => 'Alle Angemeldeten', 'perm' => 'Nur mit dem Recht «Fahrzeuge ausserhalb von Einsätzen sehen»', 'off' => 'Niemand (der letzte Standort bleibt für den nächsten Einsatz)'];
// Symbole der Fahrzeugarten (Schlüssel => Zeichen); Anhänger haben kein eigenes Emoji
const VEH_ICONS = ['car' => '🚐', 'pick' => '🛻', 'truck' => '🚚', 'jeep' => '🚙', 'amb' => '🚑', 'fire' => '🚒', 'pol' => '🚓', 'trailer' => '⛓', 'boat' => '⛵', 'mboat' => '🚤', 'raft' => '🛶', 'quad' => '🏍', 'tractor' => '🚜'];
const VEH_SPLIT_M = 100; // eigene Sichtungen weiter auseinander = nicht mehr verbunden
const VEH_ASSIGN_S = 120; // «im Fahrzeug» endet, wenn das Beacon so lange nicht mehr stark gesehen wird
const VEH_LINK_N = 3; // so viele gemeinsame Sichtungen während der Fahrt bis zum automatischen Verbund
const VEH_OWN_S = 120; // eigene Sichtung so lange «frisch» für die Trennung über die Distanz
// Fahrzeugarten (veh_kinds): persons = nimmt Personen auf, carries = welche Arten es aufnimmt bzw. zieht, je mit Höchstzahl ({Art-ID: Anzahl|null}, null = unbegrenzt),
// carry_max = insgesamt höchstens so viele aufgenommene Fahrzeuge (NULL = nur je Art begrenzt, z. B. eine Anhängerkupplung für zwei Anhängerarten),
// water = Wasserfahrzeug. Fahrzeuge (vehicles): cap übersteuert carries der Art (NULL = wie die Art), dann gilt cap_max statt carry_max; lat/lon/seen_at = Standort (bei einem Verbund der ganzen Kette),
// own_* = letzte eigene Sichtung (für die Trennung über die Distanz), carrier_id = worauf bzw. woran es hängt (Verlauf in veh_links).
// Ein aufgenommenes Fahrzeug nimmt selbst keine Personen auf.
function beaconUuid($s) { $s = strtoupper(trim((string)$s)); if (preg_match('/^[0-9A-F]{32}$/', $s)) $s = substr($s, 0, 8) . '-' . substr($s, 8, 4) . '-' . substr($s, 12, 4) . '-' . substr($s, 16, 4) . '-' . substr($s, 20);
  return preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/', $s) ? $s : null; }
function beaconNorm($v) { $c = BEACON_DEFAULT; $v = is_array($v) ? $v : [];
  foreach (['home', 'public', 'assign', 'link'] as $k) if (array_key_exists($k, $v)) $c[$k] = empty($v[$k]) ? 0 : 1;
  foreach (BEACON_NUM as $k => [$a, $b]) if (isset($v[$k]) && is_numeric($v[$k])) $c[$k] = max($a, min($b, (int)round((float)$v[$k])));
  if (isset($v['app'], VEH_APP[$v['app']])) $c['app'] = $v['app'];
  if (isset($v['home_vis'], VEH_HOME[$v['home_vis']])) $c['home_vis'] = $v['home_vis'];
  $c['uuid'] = beaconUuid($v['uuid'] ?? '') ?? '';
  $c['uuids'] = array_slice(array_values(array_unique(array_filter(array_map('beaconUuid', is_array($v['uuids'] ?? null) ? $v['uuids'] : []), fn($u) => $u !== null && $u !== $c['uuid']))), 0, 5);
  return $c; }
function beaconCfg() { if (isset($GLOBALS['BCFG'])) return $GLOBALS['BCFG']; $c = beaconNorm(json_decode((string)setting('beacon', ''), true));
  if ($c['uuid'] === '') { $h = bin2hex(random_bytes(16)); $h[12] = '4'; $c['uuid'] = beaconUuid($h); setSetting('beacon', json_encode($c)); } // Version 4 (zufällig)
  return $GLOBALS['BCFG'] = $c; }
function beaconIn($v) { if (!is_array($v)) fail('Ungültige Einstellung');
  if (beaconUuid($v['uuid'] ?? '') === null) fail('Die UUID hat nicht die Form XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX');
  $u = is_array($v['uuids'] ?? null) ? $v['uuids'] : []; foreach ($u as $x) if (beaconUuid($x) === null) fail('Ungültige weitere UUID: ' . mb_substr((string)$x, 0, 40));
  if (count($u) > 5) fail('Höchstens 5 weitere UUIDs');
  unset($GLOBALS['BCFG']); return beaconNorm($v); }
function vehCarries($v) { $v = is_string($v) ? json_decode($v, true) : $v; $o = [];
  foreach (is_array($v) ? $v : [] as $k => $n) if (preg_match('/^\d{1,9}$/', (string)$k)) $o[(string)(int)$k] = $n === null || $n === '' ? null : max(1, min(99, (int)$n));
  return $o; }
function vehMaxIn($n) { return $n === null || $n === '' ? null : max(1, min(99, (int)$n)); } // Gesamtzahl: leer = nur je Art begrenzt
function vehKinds($all = true) { global $db; $r = [];
  foreach ($db->query("SELECT * FROM veh_kinds ORDER BY " . SORT_ORDER)->fetchAll() as $k) { if (!$all && !(int)$k['active']) continue;
    $k = ints($k, ['id', 'persons', 'water', 'active', 'sort', 'carry_max']); $k['carries'] = (object)vehCarries($k['carries']); $k['sym'] = VEH_ICONS[$k['icon'] ?? ''] ?? '🚐'; $r[] = $k; }
  return $r; }
function vehRow($v) { $v = floats(ints($v, ['id', 'kind_id', 'major', 'minor', 'active', 'sort', 'seen_at', 'seen_inc', 'seen_rssi', 'seen_uid', 'own_at', 'carrier_id', 'carrier_at', 'carrier_manual', 'lone_n', 'trip_at', 'fast_at', 'cap_max', 'batt', 'batt_at', 'batt_mv']), ['lat', 'lon', 'acc', 'own_lat', 'own_lon', 'trip_lat', 'trip_lon']);
  $v['cap'] = $v['cap'] === null ? null : vehCarries($v['cap']); return $v; }
// $del: auch gelöschte (nur fürs Replay, sie bleiben dort mit Name und Art)
function vehAll($del = false) { global $db; return array_map('vehRow', $db->query("SELECT * FROM vehicles" . ($del ? '' : ' WHERE COALESCE(deleted,0)=0') . " ORDER BY " . SORT_ORDER)->fetchAll()); }
// Fahrzeuge, die in Einsätzen vorkommen (Sichtungen oder Verbund im Einsatz, als Fahrzeug oder Träger): Löschen markiert sie nur als gelöscht
function vehUsed() { global $db; return array_map('intval', $db->query("SELECT vehicle_id FROM vehicle_seen UNION SELECT vehicle_id FROM veh_links WHERE incident_id IS NOT NULL UNION SELECT carrier_id FROM veh_links WHERE incident_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN)); }
// Batteriestand der Beacons (Issue #224, Frame «Device Info» von DX-Smart oder Eddystone-TLM): [{id, pct, mac?, mv?}]; mv = Spannung aus TLM (sonst NULL); lernt die MAC, solange beim Fahrzeug keine eingetragen ist
function vehBatt($list) { global $db, $now; if (!is_array($list) || !$list) return 0; $by = vehById(); $n = 0;
  foreach (array_slice($list, 0, 50) as $b) { $id = (int)($b['id'] ?? 0); $p = $b['pct'] ?? null; if (!isset($by[$id]) || !is_numeric($p) || $p < 0 || $p > 100) continue;
    $m = macIn($b['mac'] ?? ''); $learn = $m !== null && empty($by[$id]['mac']);
    $mv = isset($b['mv']) && is_numeric($b['mv']) && $b['mv'] >= 1000 && $b['mv'] <= 4000 ? (int)$b['mv'] : null;
    $db->prepare("UPDATE vehicles SET batt=?, batt_at=?, batt_mv=?" . ($learn ? ', mac=?' : '') . " WHERE id=?")->execute($learn ? [(int)$p, $now, $mv, $m, $id] : [(int)$p, $now, $mv, $id]); $n++; }
  return $n; }
function vehById($del = false) { $o = []; foreach (vehAll($del) as $v) $o[$v['id']] = $v; return $o; }
function vehCap($v, $kb) { return $v['cap'] ?? (array)($kb[$v['kind_id']]['carries'] ?? []); } // Höchstzahlen {Art-ID: Anzahl|null}
function vehCapMax($v, $kb) { return $v['cap'] !== null ? ($v['cap_max'] ?? null) : ($kb[$v['kind_id']]['carry_max'] ?? null); } // insgesamt höchstens (null = nur je Art)
// Platz auf dem Träger für ein Fahrzeug der Art $kid: -1 = nimmt diese Art nicht auf, PHP_INT_MAX = unbegrenzt, sonst freie Plätze ($except zählt nicht mit);
// die Gesamtzahl (vehCapMax) begrenzt zusätzlich über alle Arten
function vehRoom($car, $kid, $by, $kb, $except = 0) { $cap = vehCap($car, $kb); if (!array_key_exists((string)$kid, $cap)) return -1; $m = $cap[(string)$kid];
  $on = array_filter($by, fn($x) => $x['active'] && $x['carrier_id'] === $car['id'] && $x['id'] !== $except);
  $r = $m === null ? PHP_INT_MAX : $m - count(array_filter($on, fn($x) => $x['kind_id'] === (int)$kid));
  $t = vehCapMax($car, $kb); return $t === null ? $r : min($r, $t - count($on)); }
function vehUp($id, $by) { $o = []; for ($i = 0; $i < 20 && isset($by[$id]) && $by[$id]['carrier_id'] !== null; $i++) { $id = $by[$id]['carrier_id']; if (in_array($id, $o, true)) break; $o[] = $id; } return $o; } // Träger, Träger des Trägers …
function vehRoot($id, $by) { $u = vehUp($id, $by); return $u ? end($u) : $id; }
function vehTree($id, $by) { $o = [$id]; for ($i = 0; $i < count($o) && $i < 50; $i++) foreach ($by as $x) if ($x['carrier_id'] === $o[$i] && !in_array($x['id'], $o, true)) $o[] = $x['id']; return $o; } // Fahrzeug und alles, was es (mittelbar) trägt
function vehPersons($v, $kb) { return !empty($kb[$v['kind_id']]['persons']) && $v['carrier_id'] === null; } // kann jetzt Personen aufnehmen
function vehVerb($car, $kb) { return !empty($kb[$car['kind_id']]['persons']) ? 'hang' : 'load'; } // an ein Fahrzeug mit Personen angehängt, sonst verladen
function vehLinkText($v, $car, $on, $kb, $auto, $where = '') { $h = vehVerb($car, $kb) === 'hang'; $a = '«' . $v['name'] . '»'; $b = '«' . $car['name'] . '»';
  if ($auto) return $on ? ($h ? "$a an $b angehängt (automatisch)" : "$a auf $b verladen (automatisch)") : ($h ? "$a von $b abgehängt" : "$a von $b abgeladen") . ($where !== '' ? " bei $where" : '') . ' (automatisch)';
  return $on ? ($h ? "hängt $a an $b an" : "verlädt $a auf $b") : ($h ? "hängt $a von $b ab" : "lädt $a von $b ab") . ($where !== '' ? " bei $where" : ''); }
// Verbund setzen bzw. lösen ($cid null). $strict: Fehler melden (fail), sonst false zurückgeben (Automatik). $inc: Log im Einsatz.
function vehLinkSet($vid, $cid, $manual, $by_user, $inc, $strict = true) { global $db, $now;
  $by = vehById(); $kb = array_column(vehKinds(), null, 'id'); $err = function ($m, $c = 400) use ($strict) { if ($strict) fail($m, $c); return false; };
  $v = $by[$vid] ?? null; if (!$v || !$v['active']) return $err('Fahrzeug nicht gefunden', 404);
  $car = $cid === null ? null : ($by[$cid] ?? null);
  if ($cid !== null) { if (!$car || !$car['active']) return $err('Träger nicht gefunden', 404);
    if ($cid === $vid || in_array($vid, vehUp($cid, $by), true)) return $err('«' . $car['name'] . '» wird selbst von «' . $v['name'] . '» getragen');
    if ($v['carrier_id'] !== $cid) { $room = vehRoom($car, $v['kind_id'], $by, $kb, $vid);
      if ($room < 0) return $err('«' . $car['name'] . '» kann «' . ($kb[$v['kind_id']]['name'] ?? 'diese Art') . '» nicht aufnehmen');
      if ($room < 1) return $err('«' . $car['name'] . '» ist voll'); } }
  if ($v['carrier_id'] === $cid) { if ($manual && $cid !== null && !$v['carrier_manual']) $db->prepare("UPDATE vehicles SET carrier_manual=1 WHERE id=?")->execute([$vid]); return true; }
  $iid = $inc ? (int)$inc['id'] : null; $old = $v['carrier_id'] !== null ? ($by[$v['carrier_id']] ?? null) : null;
  $db->prepare("UPDATE veh_links SET to_at=? WHERE vehicle_id=? AND to_at IS NULL")->execute([$now, $vid]);
  if ($cid !== null) $db->prepare("INSERT INTO veh_links(vehicle_id,carrier_id,incident_id,from_at,manual,by_user) VALUES(?,?,?,?,?,?)")->execute([$vid, $cid, $iid, $now, $manual ? 1 : 0, $by_user]);
  $db->prepare("UPDATE vehicles SET carrier_id=?, carrier_at=?, carrier_manual=?, lone_n=0 WHERE id=?")->execute([$cid, $cid === null ? null : $now, $cid !== null && $manual ? 1 : 0, $vid]);
  if ($car && $car['lat'] !== null && ($v['seen_at'] === null || (int)$car['seen_at'] >= (int)$v['seen_at'])) { // Kette steht beim Träger
    $u = $db->prepare("UPDATE vehicles SET lat=?, lon=?, acc=?, seen_at=? WHERE id=?"); $by[$vid]['carrier_id'] = $cid; foreach (vehTree($vid, $by) as $x) $u->execute([$car['lat'], $car['lon'], $car['acc'], $car['seen_at'], $x]); }
  if ($car && $iid) $db->prepare("UPDATE participants SET veh_id=NULL, veh_cand=NULL WHERE incident_id=? AND veh_id=?")->execute([$iid, $vid]); // aufgenommen: niemand mehr an Bord
  if ($iid && ($car || $old)) { $where = !$car && $v['lat'] !== null ? placeName((float)$v['lat'], (float)$v['lon']) : '';
    if ($old) logev($iid, $manual ? $by_user : null, 'veh', vehLinkText($v, $old, false, $kb, !$manual, $where));
    if ($car) logev($iid, $manual ? $by_user : null, 'veh', vehLinkText($v, $car, true, $kb, !$manual)); }
  return true; }
// Sichtung eines Fahrzeugs: Standort der ganzen Kette nachführen, eigene Sichtung merken, Verbund über die Distanz prüfen, im Einsatz Log und Aufzeichnung.
// $by wird nachgeführt (Referenz). $rssi null = Standort von Hand bzw. Fahrzeug folgt der Person an Bord.
function vehMove($vid, $la, $lo, $acc, $rssi, $inc, &$by, $uid_ = null, $at = null) { global $db, $now; $t = $at ?? $now; $v = $by[$vid] ?? null; if (!$v) return;
  $c = beaconCfg(); $iid = $inc ? (int)$inc['id'] : null;
  if ($c['link']) { // getrennt, wenn eigene frische Sichtungen weiter als VEH_SPLIT_M auseinanderliegen (Träger bzw. aufgenommene Fahrzeuge)
    $pairs = []; if ($v['carrier_id'] !== null && isset($by[$v['carrier_id']])) $pairs[] = [$vid, $v['carrier_id'], $by[$v['carrier_id']]];
    foreach ($by as $x) if ($x['carrier_id'] === $vid) $pairs[] = [$x['id'], $vid, $x];
    foreach ($pairs as [$a, $b, $o]) if ($o['own_at'] !== null && $t - $o['own_at'] <= VEH_OWN_S && $o['own_lat'] !== null && hav($o['own_lat'], $o['own_lon'], $la, $lo) > VEH_SPLIT_M) {
      if (vehLinkSet($a, null, false, null, $inc, false)) $by = vehById(); } }
  $v = $by[$vid]; $tree = vehTree(vehRoot($vid, $by), $by);
  $u = $db->prepare("UPDATE vehicles SET lat=?, lon=?, acc=?, seen_at=?" . ($iid ? ", seen_inc=$iid" : '') . " WHERE id=?");
  foreach ($tree as $x) { $u->execute([$la, $lo, $acc, $t, $x]); $by[$x]['lat'] = $la; $by[$x]['lon'] = $lo; $by[$x]['acc'] = $acc; $by[$x]['seen_at'] = $t; if ($iid) $by[$x]['seen_inc'] = $iid; }
  if ($rssi !== null) { $db->prepare("UPDATE vehicles SET own_lat=?, own_lon=?, own_at=?, seen_rssi=?, seen_uid=? WHERE id=?")->execute([$la, $lo, $t, $rssi, $uid_, $vid]);
    $by[$vid] = array_merge($by[$vid], ['own_lat' => $la, 'own_lon' => $lo, 'own_at' => $t, 'seen_rssi' => $rssi, 'seen_uid' => $uid_]); }
  if (!$iid) return;
  if ($v['seen_inc'] !== $iid) logev($iid, null, 'veh', '«' . $v['name'] . '» gesehen bei ' . placeName($la, $lo));
  if ((int)$inc['record'] === 1) { $s = $db->prepare("INSERT INTO vehicle_seen(vehicle_id,incident_id,ts,lat,lon,acc,rssi) VALUES(?,?,?,?,?,?,?)"); foreach ($tree as $x) $s->execute([$x, $iid, $t, $la, $lo, $acc, $x === $vid ? $rssi : null]); }
  vehTrip($by[vehRoot($vid, $by)], $v, $la, $lo, $iid, $by); }
// Fahrten der Kette (beim obersten Fahrzeug), wie bei Personen: schnell = ≥ VEHICLE_MS zwischen zwei Sichtungen, Ende nach STOP_S, mindestens TRIP_MIN_M
function vehTrip($r, $prev, $la, $lo, $iid, $by) { global $db, $now; if ($prev['lat'] === null || $prev['seen_at'] === null) return;
  $dt = $now - (int)$prev['seen_at']; $fast = $dt >= 4 && hav($prev['lat'], $prev['lon'], $la, $lo) / $dt >= VEHICLE_MS;
  $set = fn($a, $b, $c, $f) => $db->prepare("UPDATE vehicles SET trip_lat=?, trip_lon=?, trip_at=?, fast_at=? WHERE id=?")->execute([$a, $b, $c, $f, $r['id']]);
  if ($r['fast_at'] === null) { if ($fast) $set($prev['lat'], $prev['lon'], (int)$prev['seen_at'], $now); return; }
  $end = !$fast && $now - $r['fast_at'] >= STOP_S; $long = $fast && $now - (int)$r['trip_at'] >= TRIP_LOG_S;
  if (!$end && !$long) { if ($fast) $db->prepare("UPDATE vehicles SET fast_at=? WHERE id=?")->execute([$now, $r['id']]); return; }
  $d = hav($r['trip_lat'], $r['trip_lon'], $la, $lo);
  if ($d >= TRIP_MIN_M) { $t = max(1, ($end ? $r['fast_at'] : $now) - (int)$r['trip_at']); $a = placeName($r['trip_lat'], $r['trip_lon']); $b = placeName($la, $lo);
    $with = array_map(fn($x) => '«' . $by[$x]['name'] . '»', array_slice(vehTree($r['id'], $by), 1));
    logev($iid, null, 'veh', '«' . $r['name'] . '»' . ($with ? ' mit ' . implode(', ', $with) : '') . ($a === $b ? " fährt innerhalb von $a" : " fährt von $a " . ($end ? 'nach' : 'Richtung') . " $b")
      . ' (ca. ' . number_format($d / 1000, 1, '.', '') . ' km Luftlinie, Ø ' . round($d / $t * 3.6) . ' km/h' . ($end ? '' : ', unterwegs') . ')'); }
  $end ? $set(null, null, null, null) : $set($la, $lo, $now, $now); }
// Standortmeldung im Einsatz mit den Beacons des letzten Scans ($list null = Meldung ohne Scan): Standorte, Personen im Fahrzeug, Verbund. Liefert skip {Fahrzeug-ID: Sekunden}.
function vehReport($inc, $p, $la, $lo, $acc, $list, $fast, $water) { global $db, $now, $uid;
  $c = beaconCfg(); $F = features($inc['kind_id']); if (!$F['veh']) return [];
  $by = array_filter(vehById(), fn($v) => $v['active']); $kb = array_column(vehKinds(), null, 'id'); $iid = (int)$inc['id']; $skip = [];
  $seen = []; foreach ((array)$list as $b) { $id = (int)($b['id'] ?? 0); $r = (int)round((float)($b['rssi'] ?? -100)); if (isset($by[$id]) && $r < 0 && $r > -127) $seen[$id] = max($seen[$id] ?? -127, $r); }
  // Personen im Fahrzeug: in zwei Scans hintereinander das stärkste passende Beacon über assign_rssi
  $cur = $p['veh_id'] === null ? null : (int)$p['veh_id']; $vehp = $F['vehp'] && $c['assign'];
  $setP = fn($v, $at, $cand) => $db->prepare("UPDATE participants SET veh_id=?, veh_at=?, veh_cand=? WHERE incident_id=? AND user_id=?")->execute([$v, $at, $cand, $iid, $uid]);
  if (!$vehp) { if ($cur !== null || $p['veh_cand'] !== null) $setP(null, null, null); $cur = null; }
  else {
    if ($cur !== null && (!isset($by[$cur]) || !vehPersons($by[$cur], $kb))) { $setP(null, null, null); $cur = null; }
    if ($list !== null) { $best = null; foreach ($seen as $id => $r) if ($r >= $c['assign_rssi'] && vehPersons($by[$id], $kb) && ($best === null || $r > $seen[$best])) $best = $id;
      if ($best !== null && $best === $cur) $setP($cur, $now, null);
      elseif ($best !== null && (int)$p['veh_cand'] === $best) { $setP($best, $now, null); $cur = $best; }
      elseif ($best !== null) $setP($cur, $p['veh_at'], $best);
      elseif ($cur !== null && $now - (int)$p['veh_at'] > VEH_ASSIGN_S) { $setP(null, null, null); $cur = null; } }
    elseif ($cur !== null && $now - (int)$p['veh_at'] > VEH_ASSIGN_S) { $setP(null, null, null); $cur = null; } }
  // Standorte: je Fahrzeug höchstens alle inc_s, ausser das Signal ist stärker als das der letzten Meldung
  foreach ($seen as $id => $r) { $v = $by[$id];
    if ($id !== $cur && $v['seen_at'] !== null && $v['seen_inc'] === $iid && $now - $v['seen_at'] < $c['inc_s'] && $v['seen_uid'] !== $uid && $r < (int)$v['seen_rssi']) { $skip[$id] = $c['inc_s'] - ($now - $v['seen_at']); continue; }
    vehMove($id, $la, $lo, $acc, $r, $inc, $by, $uid); }
  if ($cur !== null && !isset($seen[$cur]) && isset($by[$cur])) vehMove($cur, $la, $lo, $acc, null, $inc, $by); // das Fahrzeug folgt der Person an Bord
  if ($c['link'] && $list !== null) vehAutoLink($seen, $by, $kb, $fast, $water, $inc, $c);
  return $skip; }
// Verbund automatisch: verbinden nur während der Fahrt (was gemeinsam fährt), trennen bei Wasser, allein gesehenem aufgenommenem Fahrzeug (zweimal) oder Distanz (vehMove)
function vehAutoLink($seen, &$by, $kb, $fast, $water, $inc, $c) { global $db, $now;
  $strong = array_filter($seen, fn($r) => $r >= $c['link_rssi']); $chg = false;
  foreach ($strong as $a => $ra) { $v = $by[$a] ?? null; if (!$v || $v['carrier_id'] === null) continue;
    if ($water && !$fast && !empty($kb[$v['kind_id']]['water']) && $ra >= $c['assign_rssi']) { $chg = vehLinkSet($a, null, false, null, $inc, false) || $chg; continue; } // Boot auf dem Wasser
    if ($v['carrier_manual']) continue;
    if (isset($seen[$v['carrier_id']])) { if ($v['lone_n']) $db->prepare("UPDATE vehicles SET lone_n=0 WHERE id=?")->execute([$a]); continue; }
    if ($v['lone_n'] + 1 >= 2) $chg = vehLinkSet($a, null, false, null, $inc, false) || $chg; else $db->prepare("UPDATE vehicles SET lone_n=? WHERE id=?")->execute([$v['lone_n'] + 1, $a]); }
  if ($chg) $by = array_filter(vehById(), fn($v) => $v['active']);
  if (!$fast) return;
  foreach ($strong as $a => $ra) { $v = $by[$a] ?? null; if (!$v || $v['carrier_manual']) continue;
    $best = null; $bs = -999; $full = null;
    foreach ($strong as $b => $rb) { if ($b === $a || !isset($by[$b]) || in_array($a, vehUp($b, $by), true)) continue; $room = vehRoom($by[$b], $v['kind_id'], $by, $kb, $a); if ($room < 0) continue;
      if ($room < 1) { $full = $full ?? $b; continue; } if (min($ra, $rb) > $bs) { $bs = min($ra, $rb); $best = $b; } }
    $b = $best ?? $full; if ($b === null || $v['carrier_id'] === $b) continue;
    $s = $db->prepare("SELECT n,at FROM veh_cand WHERE a=? AND b=?"); $s->execute([$a, $b]); $r = $s->fetch(); $s->closeCursor();
    $n = $r && $now - (int)$r['at'] <= 600 ? (int)$r['n'] + 1 : 1;
    if ($r) $db->prepare("UPDATE veh_cand SET n=?, at=?, full=? WHERE a=? AND b=?")->execute([$n, $now, $best === null ? 1 : 0, $a, $b]);
    else $db->prepare("INSERT INTO veh_cand(a,b,n,at,full) VALUES(?,?,?,?,?)")->execute([$a, $b, $n, $now, $best === null ? 1 : 0]);
    if ($best !== null && $n >= VEH_LINK_N && vehLinkSet($a, $best, false, null, $inc, false)) { $db->prepare("DELETE FROM veh_cand WHERE a=?")->execute([$a]); $by = array_filter(vehById(), fn($v) => $v['active']); } } }
// Wer sieht Fahrzeuge: im Einsatz gemäss app (wie Helikopter), ohne Einsatz gemäss home_vis; immer nur, wenn die Funktion an ist (ohne Einsatz: für einen Einsatztyp)
function vehVisible($inc) { $c = beaconCfg();
  if ($inc) { if (!feature($inc, 'veh') || $c['app'] === 'off') return false; if ($c['app'] === 'all' || canManage($inc)) return true; return $c['app'] === 'part' && isActivePart((int)$inc['id']); }
  if (!array_filter(featuresAll(), fn($f) => $f['veh'])) return false; return $c['home_vis'] === 'all' || ($c['home_vis'] === 'perm' && can('veh_home')); }
function vehKindPub($k) { return ['id' => $k['id'], 'name' => $k['name'], 'sym' => $k['sym'], 'persons' => $k['persons'], 'water' => $k['water'], 'carries' => $k['carries'], 'carry_max' => $k['carry_max']]; }
// Fahrzeuge für incident/state ($inc null = ohne Einsatz) und public/state ($pub: ohne Personen an Bord und Hinweise)
function vehState($inc, $pub = false) { global $db, $now; $c = beaconCfg();
  $kinds = vehKinds(); $kb = array_column($kinds, null, 'id'); $all = array_filter(vehById(), fn($v) => $v['active']);
  $crew = []; if ($inc && !$pub && feature($inc, 'vehp')) { $s = $db->prepare("SELECT user_id,veh_id FROM participants WHERE incident_id=? AND veh_id IS NOT NULL AND left_at IS NULL AND mode<>'declined'"); $s->execute([(int)$inc['id']]);
    foreach ($s->fetchAll() as $r) $crew[(int)$r['veh_id']][] = (int)$r['user_id']; }
  $list = []; $fl = $pub || !function_exists('chkVehFlags') ? [] : chkVehFlags(); // nicht einsatzbereit, einsatzrelevante Mängel (Issue #248)
  foreach ($all as $v) { $room = []; foreach (vehCap($v, $kb) as $k => $m) $room[$k] = ['n' => count(array_filter($all, fn($x) => $x['carrier_id'] === $v['id'] && $x['kind_id'] === (int)$k)), 'max' => $m];
    $list[] = ['id' => $v['id'], 'kind_id' => $v['kind_id'], 'name' => $v['name'], 'descr' => $pub ? null : $v['descr'], 'abbr' => $v['abbr'], 'color' => $v['color'], 'lat' => $v['lat'], 'lon' => $v['lon'], 'acc' => $v['acc'], 'seen_at' => $v['seen_at'],
      'inc' => $inc && $v['seen_inc'] === (int)$inc['id'] ? 1 : 0, 'batt' => $pub ? null : $v['batt'], 'batt_at' => $pub ? null : $v['batt_at'], 'batt_mv' => $pub ? null : $v['batt_mv'], 'carrier_id' => $v['carrier_id'], 'carrier_manual' => $v['carrier_manual'], 'room' => (object)$room,
      'room_all' => ['n' => count(array_filter($all, fn($x) => $x['carrier_id'] === $v['id'])), 'max' => vehCapMax($v, $kb)]] + ($pub ? [] : ['crew' => $crew[$v['id']] ?? [], 'unready' => isset($fl[$v['id']]['unready']) ? 1 : 0, 'unready_note' => $fl[$v['id']]['unready'] ?? null, 'defects' => $fl[$v['id']]['def'] ?? []]); }
  $hints = []; if ($inc && !$pub) { $s = $db->prepare("SELECT a,b FROM veh_cand WHERE full=1 AND n>=? AND at>=?"); $s->execute([VEH_LINK_N, $now - 600]);
    foreach ($s->fetchAll() as $r) if (isset($all[(int)$r['a']], $all[(int)$r['b']]) && $all[(int)$r['a']]['carrier_id'] !== (int)$r['b']) $hints[] = ['id' => (int)$r['a'], 'carrier' => (int)$r['b']]; }
  return ['kinds' => array_values(array_map('vehKindPub', array_filter($kinds, fn($k) => $k['active'] || array_filter($all, fn($v) => $v['kind_id'] === $k['id'])))), 'list' => $list, 'hints' => $hints, 'stale_min' => $c['stale_min'],
    'can_link' => $pub ? 0 : ($inc ? (isActivePart((int)$inc['id']) || canManage($inc) ? 1 : 0) : (can('cfg_map') ? 1 : 0))]; }
// Für die native App (me.beacon): wonach sie sucht. null = nichts zu tun (Funktion überall aus oder keine aktiven Fahrzeuge)
function beaconMe() { if (!array_filter(featuresAll(), fn($f) => $f['veh'])) return null; $c = beaconCfg(); $kb = array_column(vehKinds(), null, 'id');
  $l = array_values(array_filter(vehAll(), fn($v) => $v['active'])); if (!$l) return null;
  $l = array_map(fn($v) => ['id' => $v['id'], 'name' => $v['name'], 'uuid' => $v['uuid'] ?: $c['uuid'], 'major' => $v['major'], 'minor' => $v['minor'], 'mac' => $v['mac'] ?? null, 'water' => (int)!empty($kb[$v['kind_id']]['water'])], $l);
  return ['uuids' => array_values(array_unique(array_column($l, 'uuid'))), 'list' => $l, 'inc_s' => $c['inc_s'], 'home' => $c['home'], 'home_min' => $c['home_min'], 'assign' => $c['assign'], 'link' => $c['link'], 'assign_rssi' => $c['assign_rssi'], 'link_rssi' => $c['link_rssi']]; }
// Replay: Fahrzeuge mit Sichtungen dieses Einsatzes (Punkte [id, ts, lat, lon] wie track), Verbund als [Fahrzeug, Träger, von, bis]
function vehReplay($id) { global $db; $s = $db->prepare("SELECT vehicle_id,ts,lat,lon FROM vehicle_seen WHERE incident_id=? ORDER BY ts,id"); $s->execute([$id]);
  $pts = array_map(fn($r) => [(int)$r['vehicle_id'], (int)$r['ts'], (float)$r['lat'], (float)$r['lon']], $s->fetchAll());
  $s = $db->prepare("SELECT vehicle_id,carrier_id,from_at,to_at FROM veh_links WHERE incident_id=? OR (from_at<=(SELECT COALESCE(ended_at, 9999999999) FROM incidents WHERE id=?) AND (to_at IS NULL OR to_at>=(SELECT alarm_at FROM incidents WHERE id=?))) ORDER BY from_at,id"); $s->execute([$id, $id, $id]);
  $links = array_map(fn($r) => [(int)$r['vehicle_id'], (int)$r['carrier_id'], (int)$r['from_at'], $r['to_at'] === null ? null : (int)$r['to_at']], $s->fetchAll());
  $ids = array_unique(array_merge(array_column($pts, 0), array_column($links, 0), array_column($links, 1))); if (!$ids) return null;
  $by = vehById(true); $kinds = array_column(vehKinds(), null, 'id'); $vs = [];
  foreach ($ids as $v) if (isset($by[$v])) $vs[] = ['id' => $v, 'kind_id' => $by[$v]['kind_id'], 'name' => $by[$v]['name'], 'abbr' => $by[$v]['abbr'], 'color' => $by[$v]['color']];
  return ['kinds' => array_values(array_map('vehKindPub', array_filter($kinds, fn($k) => in_array($k['id'], array_column($vs, 'kind_id'), true)))), 'list' => $vs, 'pts' => $pts, 'links' => $links]; }

// Routen: beacon/report, incident/vehicle/link, veh/kinds, veh/kind/save, veh/kind/move, veh/kind/remove, vehicles, vehicle/save, vehicle/move, vehicle/remove, vehicle/link, vehicle/pos
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function vehRoute($route) { global $ab, $at, $b, $by, $ca, $cap, $co, $db, $f, $ic, $id, $ids, $in, $inc, $k, $kb, $kid, $la, $lo, $ma, $mac, $me, $mi, $n, $nm, $now, $old, $row, $s, $u, $uid, $used, $v, $x;
 switch ($route) {
 default: return;
 case 'beacon/report': // Sichtungen ausserhalb von Einsätzen (native App, reduziert): nur mit home und eigener Zustimmung bzw. von Hand («Fahrzeuge jetzt scannen», manual); gespeichert ohne Person, nur der letzte Stand
  if (!beaconCfg()['home'] || (!(int)($me['beacon'] ?? 0) && empty($in['manual']))) fail('Fahrzeuge ausserhalb von Einsätzen melden ist ausgeschaltet', 403);
  if (!array_filter(featuresAll(), fn($f) => $f['veh'])) fail('Die Funktion «' . FEATURES['veh'] . '» ist ausgeschaltet', 403);
  $by = array_filter(vehById(), fn($v) => $v['active']); $n = 0;
  foreach (array_slice(is_array($in['seen'] ?? null) ? $in['seen'] : [], 0, 50) as $b) { $id = (int)($b['id'] ?? 0); $at = (int)($b['at'] ?? $now); $la = (float)($b['lat'] ?? 0); $lo = (float)($b['lon'] ?? 0);
    if (!isset($by[$id]) || $at > $now + 60 || $at < $now - 3600 || abs($la) > 90 || abs($lo) > 180 || ($la == 0 && $lo == 0)) continue;
    if ($by[$id]['seen_at'] !== null && $by[$id]['seen_at'] >= $at) continue; // es gibt schon eine neuere Sichtung
    vehMove($id, $la, $lo, isset($b['acc']) ? min(10000, max(0, (float)$b['acc'])) : null, isset($b['rssi']) ? (int)$b['rssi'] : null, null, $by, null, min($at, $now)); $n++; }
  vehBatt($in['batt'] ?? null); // Batteriestand (Issue #224)
  out(['ok' => true, 'n' => $n]);
 case 'incident/vehicle/link': // verladen/anhängen bzw. abladen/abhängen von Hand (alle Teilnehmenden und die Einsatzleitung); carrier null = lösen
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!isActivePart((int)$inc['id']) && !canManage($inc)) fail('Nur Personen, die am Einsatz teilnehmen', 403);
  vehLinkSet((int)($in['id'] ?? 0), isset($in['carrier']) && $in['carrier'] !== null ? (int)$in['carrier'] : null, true, $uid, $inc);
  out(['ok' => true]);
 case 'veh/kinds': need('cfg_map'); out(['kinds' => vehKinds(), 'icons' => VEH_ICONS]);
 case 'veh/kind/save': need('cfg_map'); // Fahrzeugart: name, icon, persons, water, carries {Art-ID: Anzahl|null}, carry_max (insgesamt, leer = nur je Art), active
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60); if ($nm === '') fail('Name fehlt');
  $ic = isset(VEH_ICONS[$in['icon'] ?? '']) ? $in['icon'] : 'car'; $ids = array_column(vehKinds(), 'id');
  $ca = array_filter(vehCarries($in['carries'] ?? []), fn($k) => in_array((int)$k, $ids, true), ARRAY_FILTER_USE_KEY);
  $row = [$nm, $ic, empty($in['persons']) ? 0 : 1, empty($in['water']) ? 0 : 1, json_encode((object)$ca), array_key_exists('active', $in) && empty($in['active']) ? 0 : 1, $ca ? vehMaxIn($in['carry_max'] ?? null) : null];
  if (!empty($in['id'])) { if (!in_array((int)$in['id'], $ids, true)) fail('Fahrzeugart nicht gefunden', 404);
    $db->prepare("UPDATE veh_kinds SET name=?, icon=?, persons=?, water=?, carries=?, active=?, carry_max=? WHERE id=?")->execute([...$row, (int)$in['id']]); }
  else $db->prepare("INSERT INTO veh_kinds(name,icon,persons,water,carries,active,carry_max) VALUES(?,?,?,?,?,?,?)")->execute($row);
  out(['ok' => true]);
 case 'veh/kind/move': need('cfg_map'); sortMove('veh_kinds', "SELECT id FROM veh_kinds ORDER BY " . SORT_ORDER, [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'veh/kind/remove': need('cfg_map'); // nur ohne Fahrzeuge dieser Art; aus den carries der übrigen entfernt
  $kid = (int)($in['id'] ?? 0); $s = $db->prepare("SELECT COUNT(*) FROM vehicles WHERE kind_id=? AND COALESCE(deleted,0)=0"); $s->execute([$kid]);
  if ($s->fetchColumn()) fail('Es gibt Fahrzeuge dieser Art. Deaktiviere die Art stattdessen oder ordne die Fahrzeuge zuerst einer anderen Art zu.');
  $db->prepare("DELETE FROM veh_kinds WHERE id=?")->execute([$kid]);
  foreach (vehKinds() as $k) { $ca = (array)$k['carries']; if (array_key_exists((string)$kid, $ca)) { unset($ca[(string)$kid]); $db->prepare("UPDATE veh_kinds SET carries=? WHERE id=?")->execute([json_encode((object)$ca), $k['id']]); } }
  out(['ok' => true]);
 case 'vehicles': need('cfg_map'); // Verwaltung: alle Fahrzeuge (auch deaktivierte), Arten, Einstellung
  $used = vehUsed();
  out(['vehicles' => array_map(fn($v) => array_diff_key($v, array_flip(['seen_uid', 'own_lat', 'own_lon', 'lone_n', 'trip_lat', 'trip_lon', 'trip_at', 'fast_at'])) + ['used' => in_array($v['id'], $used, true) ? 1 : 0], vehAll()),
    'kinds' => vehKinds(), 'icons' => VEH_ICONS, 'cfg' => beaconCfg(), 'num' => BEACON_NUM, 'app' => VEH_APP, 'home_vis' => VEH_HOME, 'feat' => (object)array_map(fn($f) => ['veh' => $f['veh'], 'vehp' => $f['vehp']], featuresAll())]);
 case 'vehicle/save': need('cfg_map'); // Fahrzeug: name, descr, kind_id, abbr, color, uuid ('' = Standard-UUID), major, minor (0–65535), cap (null = wie die Art), cap_max (nur mit cap: insgesamt, leer = nur je Art), active, mac (Batteriestand unter iOS, '' = entfernen, fehlt = unverändert)
  $old = null; if (!empty($in['id'])) { $old = vehById()[(int)$in['id']] ?? fail('Fahrzeug nicht gefunden', 404); }
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $kid = (int)($in['kind_id'] ?? 0); if (!in_array($kid, array_column(vehKinds(), 'id'), true)) fail('Fahrzeugart wählen');
  $u = trim((string)($in['uuid'] ?? '')); $u = $u === '' ? null : (beaconUuid($u) ?? fail('Die UUID hat nicht die Form XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX')); if ($u === beaconCfg()['uuid']) $u = null;
  if ($u !== null && !in_array($u, beaconCfg()['uuids'], true)) fail('Diese UUID ist nicht eingetragen. Trage sie oben bei «Weitere UUIDs» ein (iOS kann nur bekannte UUIDs überwachen).');
  $ma = (int)($in['major'] ?? -1); $mi = (int)($in['minor'] ?? -1); if ($ma < 0 || $ma > 65535 || $mi < 0 || $mi > 65535) fail('Major und Minor zwischen 0 und 65535');
  foreach (vehAll() as $x) if ($x['id'] !== ($old['id'] ?? 0) && ($x['uuid'] ?? null) === $u && $x['major'] === $ma && $x['minor'] === $mi) fail('Dieses Beacon (UUID, Major, Minor) gehört schon zu «' . $x['name'] . '»');
  [$ab, $co] = extStyle($in); $cap = array_key_exists('cap', $in) && $in['cap'] !== null ? json_encode((object)vehCarries($in['cap'])) : null;
  $row = [$nm, mb_substr(trim((string)($in['descr'] ?? '')), 0, 500), $kid, $ab, $co, $u, $ma, $mi, $cap, array_key_exists('active', $in) && empty($in['active']) ? 0 : 1, $cap === null ? null : vehMaxIn($in['cap_max'] ?? null)];
  $mac = array_key_exists('mac', $in) ? (trim((string)$in['mac']) === '' ? null : (macIn($in['mac']) ?? fail('Die MAC-Adresse hat nicht die Form AA:BB:CC:DD:EE:FF'))) : ($old['mac'] ?? null);
  if ($mac !== null) foreach (vehAll() as $x) if ($x['id'] !== ($old['id'] ?? 0) && ($x['mac'] ?? null) === $mac) fail('Diese MAC-Adresse gehört schon zu «' . $x['name'] . '»');
  $row[] = $mac;
  if ($old) { $db->prepare("UPDATE vehicles SET name=?, descr=?, kind_id=?, abbr=?, color=?, uuid=?, major=?, minor=?, cap=?, active=?, cap_max=?, mac=?" . ($old['kind_id'] !== $kid ? ', sort=NULL' : '') . " WHERE id=?")->execute([...$row, $old['id']]);
    if ($old['kind_id'] !== $kid || !$row[9]) { // andere Art bzw. deaktiviert: Verbund prüfen
      $by = vehById(); $kb = array_column(vehKinds(), null, 'id'); $v = $by[$old['id']];
      if ($v['carrier_id'] !== null && (!$row[9] || !isset($by[$v['carrier_id']]) || vehRoom($by[$v['carrier_id']], $kid, $by, $kb, $v['id']) < 0)) vehLinkSet($v['id'], null, true, $uid, null, false);
      if (!$row[9]) foreach ($by as $x) if ($x['carrier_id'] === $v['id']) { $db->prepare("UPDATE veh_links SET to_at=? WHERE vehicle_id=? AND to_at IS NULL")->execute([$now, $x['id']]); $db->prepare("UPDATE vehicles SET carrier_id=NULL, carrier_at=NULL, carrier_manual=0 WHERE id=?")->execute([$x['id']]); } } }
  else $db->prepare("INSERT INTO vehicles(name,descr,kind_id,abbr,color,uuid,major,minor,cap,active,cap_max,mac) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)")->execute($row);
  out(['ok' => true]);
 case 'vehicle/move': need('cfg_map'); $v = vehById()[(int)($in['id'] ?? 0)] ?? fail('Fahrzeug nicht gefunden', 404); // innerhalb seiner Art
  sortMove('vehicles', "SELECT id FROM vehicles WHERE COALESCE(deleted,0)=0 AND kind_id=" . (int)$v['kind_id'] . " ORDER BY " . SORT_ORDER, [], $v['id'], (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'vehicle/remove': need('cfg_map'); // löschen; kommt es in Einsätzen vor (Sichtungen, Verbund im Einsatz), nur als gelöscht markiert, damit Replay und Log stimmen
  $v = vehById()[(int)($in['id'] ?? 0)] ?? fail('Fahrzeug nicht gefunden', 404); $db->beginTransaction();
  // laufenden Verbund lösen: als Fahrzeug und als Träger
  $db->prepare("UPDATE veh_links SET to_at=? WHERE (vehicle_id=? OR carrier_id=?) AND to_at IS NULL")->execute([$now, $v['id'], $v['id']]); $db->prepare("DELETE FROM veh_cand WHERE a=? OR b=?")->execute([$v['id'], $v['id']]);
  $db->prepare("UPDATE vehicles SET carrier_id=NULL, carrier_at=NULL, carrier_manual=0 WHERE carrier_id=?")->execute([$v['id']]);
  $db->prepare("UPDATE participants SET veh_id=NULL WHERE veh_id=?")->execute([$v['id']]); $db->prepare("UPDATE participants SET veh_cand=NULL WHERE veh_cand=?")->execute([$v['id']]);
  if (in_array($v['id'], vehUsed(), true)) $db->prepare("UPDATE vehicles SET deleted=1, active=0, carrier_id=NULL, carrier_at=NULL, carrier_manual=0 WHERE id=?")->execute([$v['id']]);
  else { $db->prepare("DELETE FROM veh_links WHERE vehicle_id=? OR carrier_id=?")->execute([$v['id'], $v['id']]); $db->prepare("DELETE FROM vehicles WHERE id=?")->execute([$v['id']]); }
  $db->commit(); out(['ok' => true]);
 case 'vehicle/link': need('cfg_map'); // Verbund in der Verwaltung von Hand setzen; im laufenden Einsatz mit Log
  $inc = activeIncident(); vehLinkSet((int)($in['id'] ?? 0), isset($in['carrier']) && $in['carrier'] !== null ? (int)$in['carrier'] : null, true, $uid, $inc && feature($inc, 'veh') ? $inc : null); out(['ok' => true]);
 case 'vehicle/pos': need('cfg_map'); // Standort von Hand setzen (z. B. Magazin, Test ohne Beacon)
  $by = array_filter(vehById(), fn($v) => $v['active']); $id = (int)($in['id'] ?? 0); if (!isset($by[$id])) fail('Fahrzeug nicht gefunden', 404);
  $la = (float)($in['lat'] ?? 0); $lo = (float)($in['lon'] ?? 0); if (abs($la) > 90 || abs($lo) > 180 || ($la == 0 && $lo == 0)) fail('Ungültiger Standort');
  $inc = activeIncident(); $inc = $inc && feature($inc, 'veh') ? $inc : null;
  vehMove($id, $la, $lo, null, null, $inc, $by); if ($inc) logev((int)$inc['id'], $uid, 'veh', 'setzt den Standort von «' . $by[$id]['name'] . '» von Hand');
  out(['ok' => true]);
 }
 fail('Unbekannte Route', 404);
}
