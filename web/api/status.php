<?php
/* ---------- Statusmeldungen und Eintreffzeit der Einsatzkräfte (Issue #306) ----------
 Eingebunden von index.php nach der Wasserzeit. Funktion «status» in FEATURES (je Einsatztyp), Routen in FEATURE_ROUTES.
 Status je Teilnahme (participants.st = pstatus.code) neben der Einrückoption. Die Einrückoption gibt im Hintergrund ein Ziel vor (modes.tgt/tgt_id, Folgeziel tgt2/tgt2_id):
 pls = PLS des Einsatzes, cc = zugeteilter Posten eines geladenen Einsatzkonzepts (ohne Zuteilung der PLS), place = fester Standort (z. B. Stützpunkt), none = kein Ziel.
 Die Einsatzleitung setzt Ziele auch auf Markierungen und Kartenpunkte (incident/status/target), der Navigationsabsprung setzt das eigene Ziel (incident/status/nav).
 Automatik serverseitig in incident/location (stLoc): Ziel erreicht (Radius je Zielart am Einsatztyp) → «Am Stützpunkt» (mit Folgeziel) bzw. «Vor Ort»;
 Stützpunkt verlassen → «Unterwegs» zum Folgeziel. Die Automatik ändert nur die Systemstatus travel, base, nopos und lost, von Hand gesetzte bleiben.
 Optional (je Typ): wer «Vor Ort» ist und sich mehr als den doppelten Radius vom Ziel entfernt, wird «Unterwegs / Ziel unbekannt» (lost); die Warnung sieht nur die Einsatzleitung.
 Eintreffzeit: Luftlinie × Umwegfaktor ÷ Geschwindigkeit (geglättet aus den Standortmeldungen, stehend die Rückfallgeschwindigkeit), optional über einen eigenen
 Routingdienst (OSRM oder Valhalla, netCheck, CURL_CA, höchstens alle ST_ROUTE_S je Person und nach ST_ROUTE_M Bewegung; Ausfall = Luftlinie).
 «Im Wasser» (sys water) ist mit der Wasserzeit gekoppelt (stWater aus wtStart/wtStop, stSet startet bzw. beendet sie).
 Verlauf in st_log (part_id wie water_time, bleibt beim Anonymisieren) für Replay, After Action Review und Statistik pro Person; Statuswechsel zusätzlich im Einsatzlog (kind status).
 Einstellungen: Tabelle pstatus (Verwaltung → Einsatz → «Status», Recht cfg_inc), Einstellung status (JSON, stCfg: Umwegfaktor, Rückfallgeschwindigkeit, Routingdienst, je Einsatztyp
 ausgeblendete Status, Radien und Warnung). */

foreach ([
  // sys = Systemrolle (travel, base, site, water, relieved, nopos, lost) oder NULL; avail = zählt als verfügbar; sort = Reihenfolge
  "CREATE TABLE IF NOT EXISTS pstatus(id $ai, code $tx UNIQUE, name $tx, color $tx, sort INT DEFAULT 0, sys $tx NULL, avail INT DEFAULT 0, active INT DEFAULT 1)",
  // Verlauf: je Wechsel eine Zeile; by_user NULL = automatisch; tgt = Bezeichnung des Ziels beim Wechsel
  "CREATE TABLE IF NOT EXISTS st_log(id $ai, incident_id INT, part_id INT, at BIGINT, st $tx, by_user INT NULL, tgt $tx NULL)",
] as $s) $db->exec($s);
try { $db->exec("CREATE INDEX st_log_inc ON st_log(incident_id,at)"); } catch (Throwable $e) {}
// modes: Ziel und Folgeziel (tgt pls|cc|place|none, tgt_id = fester Standort), st0 = Anfangsstatus (NULL = automatisch);
// participants: Status (st, st_at, st_by, st_prev = vor «Im Wasser»), Ziel (tgt*, tgt2*), Eintreffzeit (eta_at, eta_src line|route|manual), geglättete Geschwindigkeit (st_spd, m/s),
// Routingdienst (st_rt_at/lat/lon = letzte Abfrage, st_rt_s = Fahrzeit in s)
foreach (['modes' => ["tgt $tx NULL", 'tgt_id INT NULL', "tgt2 $tx NULL", 'tgt2_id INT NULL', "st0 $tx NULL"],
  'participants' => ["st $tx NULL", 'st_at BIGINT NULL', 'st_by INT NULL', "st_prev $tx NULL", "tgt $tx NULL", 'tgt_id INT NULL', 'tgt_lat DOUBLE NULL', 'tgt_lon DOUBLE NULL', 'tgt_name TEXT NULL',
    "tgt2 $tx NULL", 'tgt2_id INT NULL', 'eta_at BIGINT NULL', "eta_src $tx NULL", 'st_spd DOUBLE NULL', 'st_rt_at BIGINT NULL', 'st_rt_lat DOUBLE NULL', 'st_rt_lon DOUBLE NULL', 'st_rt_s INT NULL']] as $t => $cs)
  foreach ($cs as $c) { try { $db->exec("ALTER TABLE $t ADD COLUMN $c"); } catch (Throwable $e) {} }

// Vorgaben beim ersten Aufruf (danach frei änderbar): [code, Name, Farbe, sys, verfügbar]
const ST_SEED = [['travel', 'Unterwegs', '#f59e0b', 'travel', 0], ['base', 'Am Stützpunkt', '#8b5cf6', 'base', 0], ['site', 'Vor Ort', '#16a34a', 'site', 1], ['task', 'Im Auftrag', '#2563eb', null, 0],
  ['water', 'Im Wasser', '#0891b2', 'water', 0], ['pause', 'Pause', '#6b7280', null, 0], ['relieved', 'Abgelöst', '#475569', 'relieved', 0], ['nopos', 'Kein Standort', '#9ca3af', 'nopos', 0],
  ['lost', 'Unterwegs / Ziel unbekannt', '#ea580c', 'lost', 0]];
const ST_SYS = ['travel' => 'Unterwegs (Automatik)', 'base' => 'Zwischenziel erreicht (Automatik)', 'site' => 'Am Ziel (Automatik)', 'water' => 'Im Wasser (Wasserzeit)', 'relieved' => 'Abgelöst (fragt nach Verlassen)', 'nopos' => 'Ohne Standort (Automatik)', 'lost' => 'Ziel unbekannt (Warnung)'];
const ST_AUTO = ['travel', 'base', 'nopos', 'lost']; // Status, die die Automatik ändern darf (dazu site für die Warnung «Ziel unbekannt»)
const ST_OFFSITE = ['travel', 'base', 'nopos', 'lost', 'relieved']; // zählen nicht als «vor Ort»
const ST_TGT = ['pls' => 'PLS', 'cc' => 'Posten gemäss Einsatzkonzept', 'place' => 'Fester Standort', 'none' => 'Kein Ziel'];
const ST_RKEYS = ['pls' => 'PLS', 'post' => 'Posten (Einsatzkonzept)', 'place' => 'Fester Standort', 'poi' => 'Markierung, Kartenpunkt, Navigation'];
const ST_DEFAULT = ['detour' => 1.4, 'v0' => 50, 'route' => ['kind' => 'osrm', 'url' => ''], 'kinds' => []];
const ST_KDEF = ['off' => [], 'r' => ['pls' => 300, 'post' => 100, 'place' => 100, 'poi' => 100], 'warn' => 0];
const ST_ROUTE_S = 60; // Routingdienst höchstens so oft je Person
const ST_ROUTE_M = 500; // … und erst nach so viel Bewegung (oder neuem Ziel)
const ST_ALERT_S = 900; // Warnung «Ziel unbekannt» so lange in incident/state

if (setting('st_seed', '') === '') { try { setSetting('st_seed', '1');
  if (!$db->query("SELECT COUNT(*) FROM pstatus")->fetchColumn()) { $i = $db->prepare("INSERT INTO pstatus(code,name,color,sort,sys,avail,active) VALUES(?,?,?,?,?,?,1)"); foreach (ST_SEED as $n => $r) $i->execute([$r[0], $r[1], $r[2], $n + 1, $r[3], $r[4]]); }
  // Ziele der bisherigen Einrückoptionen (Entscheid zu #306): Stützpunkt (fester Standort, in der Verwaltung zu wählen), danach PLS; direkt und Logistik zum PLS; übrige ohne Ziel
  $u = $db->prepare("UPDATE modes SET tgt=?,tgt2=? WHERE code=? AND tgt IS NULL");
  foreach ([['base', 'place', 'pls'], ['direct', 'pls', null], ['logistics', 'pls', null], ['coordinator', 'none', null], ['s_site', 'none', null], ['s_support', 'none', null], ['s_lead', 'none', null], ['f_site', 'none', null], ['f_support', 'none', null], ['f_lead', 'none', null]] as $r) $u->execute([$r[1], $r[2], $r[0]]);
  $db->exec("UPDATE modes SET tgt='pls' WHERE tgt IS NULL");
} catch (Throwable $e) {} }

function stIn($v) { $d = ST_DEFAULT; if (!is_array($v)) $v = []; $num = fn($x, $lo, $hi, $def) => is_numeric($x) ? max($lo, min($hi, (float)$x)) : $def;
  $r = ['detour' => round($num($v['detour'] ?? null, 1, 3, $d['detour']), 2), 'v0' => (int)round($num($v['v0'] ?? null, 5, 150, $d['v0']))];
  $ro = is_array($v['route'] ?? null) ? $v['route'] : []; $url = trim((string)($ro['url'] ?? ''));
  if ($url !== '' && !preg_match('~^https?://~i', $url)) fail('Die Adresse des Routingdienstes muss mit http:// oder https:// beginnen');
  $r['route'] = ['kind' => in_array($ro['kind'] ?? '', ['osrm', 'valhalla'], true) ? $ro['kind'] : 'osrm', 'url' => mb_substr(rtrim($url, '/'), 0, 300)];
  $codes = stCodes(); $r['kinds'] = [];
  foreach (is_array($v['kinds'] ?? null) ? $v['kinds'] : [] as $kid => $k) { if (!is_array($k) || !ctype_digit((string)$kid)) continue; $o = ['r' => []];
    $o['off'] = array_values(array_intersect($codes, array_filter((array)($k['off'] ?? []), 'is_string')));
    foreach (ST_KDEF['r'] as $rk => $rd) $o['r'][$rk] = (int)round($num(($k['r'] ?? [])[$rk] ?? null, 20, 5000, $rd));
    $o['warn'] = empty($k['warn']) ? 0 : 1; $r['kinds'][(string)(int)$kid] = $o; }
  return $r; }
function stCfg() { static $c = null; return $c ?? ($c = stIn(json_decode((string)setting('status', ''), true))); }
function stKind($inc) { $k = stCfg()['kinds'][(string)(int)kindOf($inc)['id']] ?? []; return ['off' => $k['off'] ?? [], 'r' => ($k['r'] ?? []) + ST_KDEF['r'], 'warn' => (int)($k['warn'] ?? 0)]; }
function stCodes() { global $db; return array_column($db->query("SELECT code FROM pstatus")->fetchAll(), 'code'); }
function stRows($all = false) { global $db; static $c = null; if ($c === null) $c = array_map(fn($r) => ints($r, ['id', 'sort', 'avail', 'active']), $db->query("SELECT * FROM pstatus ORDER BY sort, id")->fetchAll());
  return $all ? $c : array_values(array_filter($c, fn($r) => $r['active'])); }
function stBySys($sys) { foreach (stRows(true) as $r) if ($r['sys'] === $sys) return $r; return null; }
function stByCode($code) { foreach (stRows(true) as $r) if ($r['code'] === $code) return $r; return null; }
function stCodeOf($sys) { $r = stBySys($sys); return $r ? $r['code'] : $sys; }
function stSysOf($code) { $r = stByCode((string)$code); return $r ? $r['sys'] : null; }
function stNameOf($code) { $r = stByCode((string)$code); return $r ? $r['name'] : (string)$code; }
// für das Gerät: die beim Einsatztyp angebotenen Status (Systemstatus bleiben immer, damit die Automatik anzeigen kann)
function stList($inc) { $off = stKind($inc)['off']; return array_values(array_map(fn($r) => ['code' => $r['code'], 'name' => $r['name'], 'color' => $r['color'], 'sys' => $r['sys'], 'avail' => $r['avail'], 'pick' => in_array($r['code'], $off, true) || in_array($r['sys'], ['lost', 'nopos'], true) ? 0 : 1], stRows())); }

// Ziel einer Teilnahme auflösen: [lat, lon, Bezeichnung, Radius-Schlüssel] oder null (Ziel noch unbekannt, z. B. noch kein PLS)
function stTgtPos($inc, $p, $k, $id) { global $db;
  if ($k === 'pls') return $inc['lat'] !== null ? [(float)$inc['lat'], (float)$inc['lon'], 'PLS', 'pls'] : null;
  if ($k === 'cc') { $s = $db->prepare("SELECT name,pts,cc_users FROM pois WHERE incident_id=? AND removed IS NULL AND cc_users IS NOT NULL ORDER BY id"); $s->execute([(int)$inc['id']]);
    foreach ($s->fetchAll() as $x) { $us = json_decode((string)$x['cc_users'], true); if (!is_array($us) || !in_array((int)$p['user_id'], array_map('intval', $us), true)) continue;
      $c = stCenter(json_decode((string)$x['pts'], true)); if ($c) return [$c[0], $c[1], $x['name'] ?: 'Posten', 'post']; }
    return stTgtPos($inc, $p, 'pls', null); } // ohne Zuteilung: PLS (Entscheid zu #306)
  if ($k === 'place') { if (!$id) return null; $s = $db->prepare("SELECT name,lat,lon FROM places WHERE id=?"); $s->execute([(int)$id]); $x = $s->fetch(); $s->closeCursor();
    return $x && $x['lat'] !== null ? [(float)$x['lat'], (float)$x['lon'], $x['name'], 'place'] : null; }
  if ($k === 'poi') { $s = $db->prepare("SELECT name,pts FROM pois WHERE id=? AND incident_id=? AND removed IS NULL"); $s->execute([(int)$id, (int)$inc['id']]); $x = $s->fetch(); $s->closeCursor();
    $c = $x ? stCenter(json_decode((string)$x['pts'], true)) : null; return $c ? [$c[0], $c[1], $x['name'] ?: 'Markierung', 'poi'] : null; }
  if ($k === 'pt' || $k === 'nav') return $p['tgt_lat'] !== null ? [(float)$p['tgt_lat'], (float)$p['tgt_lon'], $p['tgt_name'] ?: 'Kartenpunkt', 'poi'] : null;
  return null; }
function stCenter($pts) { if (!is_array($pts) || !$pts) return null; $la = $lo = 0; $n = 0; foreach ($pts as $q) if (is_array($q) && count($q) >= 2 && is_numeric($q[0]) && is_numeric($q[1])) { $la += $q[0]; $lo += $q[1]; $n++; }
  return $n ? [$la / $n, $lo / $n] : null; }
function stTgtName($k, $id = null) { global $db; if ($k === 'place' && $id) { $s = $db->prepare("SELECT name FROM places WHERE id=?"); $s->execute([(int)$id]); $v = $s->fetchColumn(); $s->closeCursor(); if ($v) return $v; }
  return ['pls' => 'PLS', 'cc' => 'Posten', 'place' => 'Fester Standort', 'poi' => 'Markierung', 'pt' => 'Kartenpunkt', 'nav' => 'Navigationsziel'][$k] ?? ''; }

function stPart($partId) { global $db; $s = $db->prepare("SELECT * FROM participants WHERE id=?"); $s->execute([(int)$partId]); $r = $s->fetch(); $s->closeCursor(); return $r ?: null; }
function stUpd($partId, $set) { global $db; if (!$set) return; $db->prepare("UPDATE participants SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($set))) . " WHERE id=?")->execute([...array_values($set), (int)$partId]); }
// Status setzen: Log, Verlauf, Kopplung mit der Wasserzeit ($wt = false: Aufruf aus der Wasserzeit selbst). $by NULL = automatisch, $why = Grund für das Log
function stSet($inc, $p, $code, $by, $why = '', $wt = true) { global $db, $now; $old = $p['st'];
  if ($old === $code) return $p;
  $os = stSysOf($old); $ns = stSysOf($code); $set = ['st' => $code, 'st_at' => $now, 'st_by' => $by];
  if ($ns === 'water' && $os !== 'water') $set['st_prev'] = $old;
  if (!in_array($ns, ['travel', 'lost'], true)) { $set['eta_at'] = null; $set['eta_src'] = null; }
  stUpd($p['id'], $set); $p = array_merge($p, $set);
  $tg = $p['tgt'] && $p['tgt'] !== 'none' ? ($p['tgt_name'] ?: stTgtName($p['tgt'], $p['tgt_id'])) : null;
  $db->prepare("INSERT INTO st_log(incident_id,part_id,at,st,by_user,tgt) VALUES(?,?,?,?,?,?)")->execute([(int)$inc['id'], (int)$p['id'], $now, $code, $by, $tg]);
  $u = (int)$p['user_id']; $nm = stNameOf($code) . (in_array($ns, ['travel', 'lost'], true) && $tg && $ns !== 'lost' ? ' → ' . $tg : '');
  if ($by === null) logev($inc['id'], $u, 'status', "Status: $nm (automatisch" . ($why !== '' ? ", $why" : '') . ')');
  elseif ($by === $u) logev($inc['id'], $u, 'status', "Status: $nm" . ($why !== '' ? " ($why)" : ''));
  else logev($inc['id'], $by, 'status', 'setzt den Status von ' . stUname($u) . " auf $nm" . ($why !== '' ? " ($why)" : ''));
  if ($wt && feature($inc, 'wtime') && function_exists('wtRunning')) { $run = wtRunning($p['id']);
    if ($ns === 'water' && !$run) wtStart($inc, $p, wtSuitOf($p), $by ?? $u, $now, false);
    elseif ($os === 'water' && $ns !== 'water' && $run) wtStop($inc, $run, $by ?? $u, $now, false); }
  return $p; }
function stUname($u) { global $db; $s = $db->prepare("SELECT name FROM users WHERE id=?"); $s->execute([(int)$u]); $v = $s->fetchColumn(); $s->closeCursor(); return $v ?: '?'; }
// aus der Wasserzeit (wtStart/wtStop): Status «Im Wasser» setzen bzw. zum Status davor zurück
function stWater($inc, $partId, $on, $by) { if (!feature($inc, 'status')) return; $p = stPart($partId); if (!$p || !stBySys('water')) return;
  $is = stSysOf($p['st']) === 'water';
  if ($on && !$is) stSet($inc, $p, stCodeOf('water'), $by, 'Wasserzeit', false);
  elseif (!$on && $is) { $prev = $p['st_prev'] && stSysOf($p['st_prev']) !== 'water' && stByCode($p['st_prev']) ? $p['st_prev'] : stCodeOf('site'); stSet($inc, $p, $prev, $by, 'zurück an Land', false); } }

// Ziel setzen: $k pls|cc|place|poi|pt|nav|none; $k2/$id2 = Folgeziel. Status «Unterwegs» (ohne Standort «Kein Standort»), ausser bei none
function stTarget($inc, $p, $k, $id, $ll, $name, $k2, $id2, $by, $why = '') { $set = ['tgt' => $k, 'tgt_id' => $id, 'tgt_lat' => $ll ? $ll[0] : null, 'tgt_lon' => $ll ? $ll[1] : null, 'tgt_name' => $name, 'tgt2' => $k2, 'tgt2_id' => $id2,
    'eta_at' => null, 'eta_src' => null, 'st_rt_at' => null, 'st_rt_s' => null];
  stUpd($p['id'], $set); $p = array_merge($p, $set); if ($k === 'none') return $p;
  $share = modeShares($p['mode']) && $p['st'] !== stCodeOf('nopos');
  $p = stSet($inc, $p, stCodeOf($share ? 'travel' : 'nopos'), $by, $why);
  if ($share && $p['lat'] !== null) $p = stEval($inc, $p, (float)$p['lat'], (float)$p['lon']);
  return $p; }

// Beim Annehmen (incident/join): Ziel und Anfangsstatus aus der Einrückoption
function stJoin($inc, $uid) { if (!feature($inc, 'status')) return; $p = part($inc['id'], $uid); if (!$p) return; $m = modeRow($p['mode']); if (!$m) return;
  $k = $m['tgt'] ?: 'pls'; $share = (int)$m['share_location'];
  stUpd($p['id'], ['tgt' => null, 'tgt2' => null]); $p['tgt'] = null;
  if ($k === 'none' || !$share) { $set = ['tgt' => $k === 'none' ? 'none' : $k, 'tgt_id' => $m['tgt_id'], 'tgt_lat' => null, 'tgt_lon' => null, 'tgt_name' => null, 'tgt2' => $m['tgt2'], 'tgt2_id' => $m['tgt2_id'], 'eta_at' => null, 'eta_src' => null];
    stUpd($p['id'], $set); $p = array_merge($p, $set);
    $c = $m['st0'] && stByCode($m['st0']) ? $m['st0'] : stCodeOf($share ? 'site' : 'nopos');
    stSet($inc, $p, $c, $uid, 'Einrückoption ' . $m['name']); return; }
  // Ziel des Stützpunkts noch nicht gewählt: gleich das Folgeziel
  if ($k === 'place' && !$m['tgt_id']) { $k = $m['tgt2'] ?: 'pls'; $m['tgt_id'] = $m['tgt2_id']; $m['tgt2'] = null; $m['tgt2_id'] = null; }
  stTarget($inc, $p, $k, $m['tgt_id'] ? (int)$m['tgt_id'] : null, null, null, $m['tgt2'], $m['tgt2_id'] ? (int)$m['tgt2_id'] : null, $uid, 'Einrückoption ' . $m['name']);
  if ($m['st0'] && stByCode($m['st0']) && $m['st0'] !== stCodeOf('travel')) { $p = part($inc['id'], $uid); stSet($inc, $p, $m['st0'], $uid); } }

// Standortmeldung (incident/location): Geschwindigkeit glätten, Ziel prüfen, Eintreffzeit
function stLoc($inc, $p, $la, $lo) { global $now; if (!feature($inc, 'status') || $p['st'] === null) return;
  $set = []; if ($p['lat'] !== null && $p['loc_at'] !== null) { $dt = $now - (int)$p['loc_at'];
    if ($dt >= 2 && $dt <= 600) { $v = min(70, hav((float)$p['lat'], (float)$p['lon'], $la, $lo) / $dt); $set['st_spd'] = $p['st_spd'] === null ? $v : 0.6 * (float)$p['st_spd'] + 0.4 * $v; }
    elseif ($dt > 600) $set['st_spd'] = null; }
  stUpd($p['id'], $set); $p = array_merge($p, $set, ['lat' => $la, 'lon' => $lo, 'loc_at' => $now]);
  // Standort wieder da: «Kein Standort» (automatisch) wird «Unterwegs»
  if (stSysOf($p['st']) === 'nopos' && $p['st_by'] === null && $p['tgt'] && $p['tgt'] !== 'none') $p = stSet($inc, $p, stCodeOf('travel'), null, 'Standort wieder verfügbar');
  stEval($inc, $p, $la, $lo); }
function stEval($inc, $p, $la, $lo) { global $now; $sys = stSysOf($p['st']); $K = stKind($inc);
  if (!$p['tgt'] || $p['tgt'] === 'none') return $p;
  if (!in_array($sys, ST_AUTO, true) && !($sys === 'site' && $K['warn'])) return $p;
  $t = stTgtPos($inc, $p, $p['tgt'], $p['tgt_id']); if (!$t) { if ($p['eta_at'] !== null) stUpd($p['id'], ['eta_at' => null, 'eta_src' => null]); return $p; }
  $r = $K['r'][$t[3]] ?? 100; $d = hav($la, $lo, $t[0], $t[1]);
  if ($sys === 'base') { // am Zwischenziel: beim Verlassen weiter zum Folgeziel
    if ($d > 1.5 * $r) { $k2 = $p['tgt2'] ?: 'pls'; return stTarget($inc, $p, $k2, $p['tgt2_id'] ? (int)$p['tgt2_id'] : null, null, null, null, null, null, $t[2] . ' verlassen'); }
    return $p; }
  if ($sys === 'site') { if ($d > 2 * $r) return stSet($inc, $p, stCodeOf('lost'), null, 'mehr als ' . (2 * $r) . ' m vom Ziel ' . $t[2] . ' entfernt'); return $p; }
  if ($d <= $r) { // Ziel erreicht
    if ($sys === 'lost') return stSet($inc, $p, stCodeOf('site'), null, 'zurück bei ' . $t[2]);
    if ($p['tgt2'] && stBySys('base')) return stSet($inc, $p, stCodeOf('base'), null, $t[2] . ' erreicht');
    return stSet($inc, $p, stCodeOf('site'), null, $t[2] . ' erreicht'); }
  if ($sys !== 'travel') return $p;
  // Eintreffzeit: Routingdienst (frisch), sonst Luftlinie × Umwegfaktor ÷ Geschwindigkeit
  $c = stCfg(); $v = $p['st_spd'] !== null && (float)$p['st_spd'] >= 1 ? (float)$p['st_spd'] : $c['v0'] / 3.6;
  $eta = $now + (int)round($d * $c['detour'] / $v); $src = 'line';
  if ($p['st_rt_s'] !== null && $p['st_rt_at'] !== null && $now - (int)$p['st_rt_at'] <= 5 * ST_ROUTE_S) { $eta = (int)$p['st_rt_at'] + (int)$p['st_rt_s']; $src = 'route'; }
  if ($p['eta_src'] === 'manual' && $p['eta_at'] !== null && $p['st_spd'] === null) { $eta = (int)$p['eta_at']; $src = 'manual'; }
  stUpd($p['id'], ['eta_at' => $eta, 'eta_src' => $src]); $p['eta_at'] = $eta; $p['eta_src'] = $src;
  if ($c['route']['url'] !== '' && ($p['st_rt_at'] === null || $now - (int)$p['st_rt_at'] >= ST_ROUTE_S && ($p['st_rt_lat'] === null || hav((float)$p['st_rt_lat'], (float)$p['st_rt_lon'], $la, $lo) >= ST_ROUTE_M))) {
    stUpd($p['id'], ['st_rt_at' => $now, 'st_rt_lat' => $la, 'st_rt_lon' => $lo]); $pid = (int)$p['id']; $to = [$t[0], $t[1]];
    after(fn() => stRouteAsk($pid, [$la, $lo], $to)); }
  return $p; }
// Fahrzeit über den eigenen Routingdienst (Nachlauf); Ausfall: alog ohne Standorte, Luftlinie bleibt
// Anfrage an den Routingdienst ($c = kind, url) von $a nach $b: ['s' => Sekunden|null, 'm' => Meter|null, 'http' => Status, 'err' => Fehler|null, 'ms' => Dauer]
function stRouteCall($c, $a, $b) { $t0 = microtime(true);
  if ($c['kind'] === 'valhalla') { $url = $c['url'] . '/route'; $body = json_encode(['locations' => [['lat' => $a[0], 'lon' => $a[1]], ['lat' => $b[0], 'lon' => $b[1]]], 'costing' => 'auto', 'directions_options' => ['narrative' => false]]); }
  else { $url = $c['url'] . '/route/v1/driving/' . $a[1] . ',' . $a[0] . ';' . $b[1] . ',' . $b[0] . '?overview=false&steps=false'; $body = null; }
  [$err, $opt] = netCheck($url); if ($err) return ['s' => null, 'm' => null, 'http' => 0, 'err' => $err, 'ms' => 0];
  $h = curl_init($url); curl_setopt_array($h, CURL_CA + $opt + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => 'SwiftwaterRescue/status']
    + ($body !== null ? [CURLOPT_POST => 1, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type: application/json']] : []));
  $res = curl_exec($h); $code = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $cerr = $res === false ? curl_error($h) : '';
  $j = $res !== false ? json_decode((string)$res, true) : null; $ms = (int)round((microtime(true) - $t0) * 1000);
  $s = $c['kind'] === 'valhalla' ? ($j['trip']['summary']['time'] ?? null) : ($j['routes'][0]['duration'] ?? null);
  $m = $c['kind'] === 'valhalla' ? (isset($j['trip']['summary']['length']) ? $j['trip']['summary']['length'] * 1000 : null) : ($j['routes'][0]['distance'] ?? null);
  if (!is_numeric($s)) return ['s' => null, 'm' => null, 'http' => $code, 'ms' => $ms, 'err' => $cerr !== '' ? $cerr : ('Keine Route in der Antwort' . ($code ? " (HTTP $code)" : '') . (is_array($j) && isset($j['message']) ? ': ' . mb_substr((string)$j['message'], 0, 200) : (is_array($j) && isset($j['error']) ? ': ' . mb_substr((string)$j['error'], 0, 200) : '')))];
  return ['s' => (int)round((float)$s), 'm' => is_numeric($m) ? (int)round((float)$m) : null, 'http' => $code, 'err' => null, 'ms' => $ms]; }
function stRouteAsk($pid, $a, $b) { $c = stCfg()['route']; if ($c['url'] === '') return;
  $r = stRouteCall($c, $a, $b);
  if ($r['s'] === null) { alog('warn', 'status', 'Routingdienst ohne Ergebnis', ['kind' => $c['kind'], 'http' => $r['http'], 'err' => $r['err']]); return; }
  stUpd($pid, ['st_rt_s' => $r['s']]); }

// Navigationsabsprung (Knopf 🧭): Punkt als eigenes Ziel, ausser man ist schon dort
function stNav($inc, $p, $ll, $name) { if (!feature($inc, 'status') || $p['st'] === null) return;
  if ($p['lat'] !== null && hav((float)$p['lat'], (float)$p['lon'], $ll[0], $ll[1]) <= stKind($inc)['r']['poi']) return;
  if ($p['tgt_lat'] !== null && in_array($p['tgt'], ['pt', 'nav'], true) && hav((float)$p['tgt_lat'], (float)$p['tgt_lon'], $ll[0], $ll[1]) < 30) return; // dasselbe Ziel
  stTarget($inc, $p, 'nav', null, $ll, $name !== '' ? $name : 'Navigationsziel', null, null, (int)$p['user_id'], 'Navigation gestartet'); }

// incident/state: Statusliste, je Teilnahme (user_id => Angaben), Warnungen «Ziel unbekannt» für die Einsatzleitung
function stState($inc) { global $db, $now; $lead = canManage($inc); $K = stKind($inc); $o = []; $al = [];
  $q = $db->prepare("SELECT p.*,u.name FROM participants p LEFT JOIN users u ON u.id=p.user_id WHERE p.incident_id=? AND p.st IS NOT NULL"); $q->execute([(int)$inc['id']]);
  foreach ($q->fetchAll() as $p) { $t = $p['tgt'] && $p['tgt'] !== 'none' ? stTgtPos($inc, $p, $p['tgt'], $p['tgt_id']) : null; $sys = stSysOf($p['st']);
    $o[(int)$p['user_id']] = ['st' => $p['st'], 'at' => $p['st_at'] === null ? null : (int)$p['st_at'], 'auto' => $p['st_by'] === null ? 1 : 0,
      'eta' => $p['eta_at'] === null ? null : (int)$p['eta_at'], 'eta_src' => $p['eta_src'], 'tgt' => $p['tgt'] && $p['tgt'] !== 'none' ? ['k' => $p['tgt'], 'name' => $t ? $t[2] : stTgtName($p['tgt'], $p['tgt_id']), 'lat' => $t ? $t[0] : null, 'lon' => $t ? $t[1] : null] : null,
      'next' => $p['tgt2'] ? stTgtName($p['tgt2'], $p['tgt2_id']) : null];
    if ($lead && $sys === 'lost' && $p['left_at'] === null && $now - (int)$p['st_at'] <= ST_ALERT_S)
      $al[] = ['tag' => 'st:' . (int)$p['id'] . ':' . (int)$p['st_at'], 't' => 'Ziel unbekannt', 'b' => ($p['name'] ?: 'Eine Einsatzkraft') . ' hat sich vom Ziel entfernt und ist unterwegs mit unbekanntem Ziel.', 'lvl' => 'normal', 'lead' => 1]; }
  return [['list' => stList($inc), 'p' => (object)$o, 'r' => $K['r'], 'warn' => $K['warn']], $al]; }

// Replay: Verlauf je Person [user_id => [[Zeit, code], …]] und die Statusliste (auch deaktivierte)
function stReplay($id, $map = []) { global $db; try { $q = $db->prepare("SELECT s.at,s.st,p.user_id FROM st_log s JOIN participants p ON p.id=s.part_id WHERE s.incident_id=? ORDER BY s.at,s.id"); $q->execute([(int)$id]); } catch (Throwable $e) { return null; }
  $h = []; foreach ($q->fetchAll() as $r) $h[$map[(int)$r['user_id']] ?? (int)$r['user_id']][] = [(int)$r['at'], $r['st']]; if (!$h) return null;
  return ['h' => (object)$h, 'list' => array_map(fn($r) => ['code' => $r['code'], 'name' => $r['name'], 'color' => $r['color'], 'sys' => $r['sys']], stRows(true))]; }
// After Action Review (aarDoc): Statusverlauf je Person, Namen wie die Einsatzkräfte ($c = anonCtx)
function stDoc($id, $c) { global $db; try { $q = $db->prepare("SELECT s.at,s.st,s.tgt,s.by_user,p.user_id,p.label,u.name FROM st_log s JOIN participants p ON p.id=s.part_id LEFT JOIN users u ON u.id=p.user_id WHERE s.incident_id=? ORDER BY s.at,s.id"); $q->execute([(int)$id]); } catch (Throwable $e) { return []; }
  return array_map(fn($r) => ['name' => $c ? ($c['u'][(int)$r['user_id']] ?? 'Einsatzkraft') : ($r['name'] ?? ($r['label'] ?? 'Einsatzkraft')), 'at' => (int)$r['at'], 'st' => stNameOf($r['st']), 'color' => stByCode($r['st'])['color'] ?? null,
    'tgt' => $r['tgt'], 'auto' => $r['by_user'] === null ? 1 : 0], $q->fetchAll()); }
// Statistik pro Person (psRows): Eintreffzeit (Annahme bis zum ersten «Vor Ort») und Zeit vor Ort in s je «Einsatz:Person»
function stPs() { global $db, $now; try { $q = $db->query("SELECT s.at,s.st,p.incident_id,p.user_id,p.id pid,i.ended_at FROM st_log s JOIN participants p ON p.id=s.part_id JOIN incidents i ON i.id=s.incident_id ORDER BY s.part_id,s.at,s.id"); } catch (Throwable $e) { return []; }
  $o = []; $first = []; $cur = [];
  foreach ($q as $r) { $k = $r['incident_id'] . ':' . $r['user_id']; $sys = stSysOf($r['st']); $at = (int)$r['at'];
    if (!isset($first[$k])) $first[$k] = $at;
    if (isset($cur[$k]) && $cur[$k][1]) $o[$k]['site'] = ($o[$k]['site'] ?? 0) + max(0, $at - $cur[$k][0]);
    $on = !in_array($sys, ST_OFFSITE, true); $cur[$k] = [$at, $on, $r['ended_at']];
    if ($sys === 'site' && !isset($o[$k]['arr'])) $o[$k]['arr'] = max(0, $at - $first[$k]); }
  foreach ($cur as $k => [$at, $on, $end]) if ($on) $o[$k]['site'] = ($o[$k]['site'] ?? 0) + max(0, (int)($end ?? $now) - $at);
  return $o; }
// Verwaltung der Einrückoptionen (mode/save): Ziel, Folgeziel und Anfangsstatus prüfen
function stModeIn($in, $old) { global $db; $r = []; $tg = function ($k, $id) use ($db) { if ($k === null || $k === '') return [null, null]; if (!isset(ST_TGT[$k])) fail('Unbekanntes Ziel');
    if ($k !== 'place') return [$k, null]; if (empty($id)) return ['place', null];
    $s = $db->prepare("SELECT id FROM places WHERE id=? AND plan_id IS NULL"); $s->execute([(int)$id]); if (!$s->fetch()) fail('Fester Standort nicht gefunden'); return ['place', (int)$id]; };
  if (array_key_exists('tgt', $in)) { [$r['tgt'], $r['tgt_id']] = $tg((string)$in['tgt'], $in['tgt_id'] ?? null); if ($r['tgt'] === null) $r['tgt'] = 'pls'; }
  if (array_key_exists('tgt2', $in)) { [$r['tgt2'], $r['tgt2_id']] = $tg((string)$in['tgt2'], $in['tgt2_id'] ?? null); if ($r['tgt2'] === 'none') $r['tgt2'] = null; if (($r['tgt'] ?? $old['tgt'] ?? 'pls') === 'none') $r['tgt2'] = $r['tgt2_id'] = null; }
  if (array_key_exists('st0', $in)) { $v = (string)$in['st0']; if ($v !== '' && !stByCode($v)) fail('Unbekannter Status'); $r['st0'] = $v === '' ? null : $v; }
  return $r; }

// Routen (aufgerufen vor dem switch, beendet die Anfrage bei eigenen Routen)
function statusRoute($route) { global $db, $in, $uid, $now;
  if (!str_starts_with($route, 'status/') && !str_starts_with($route, 'incident/status')) return;
  switch ($route) {
  case 'status/cfg': need('cfg_inc');
    $ks = array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color'], 'on' => features($k['id'])['status']], array_filter(kinds(), fn($k) => !$k['deleted'])));
    $pl = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name']], $db->query("SELECT id,name FROM places WHERE plan_id IS NULL AND active=1 AND lat IS NOT NULL ORDER BY name")->fetchAll()); // Ziele der Einrückoptionen
    out(['list' => stRows(true), 'cfg' => stCfg(), 'def' => ST_DEFAULT, 'kdef' => ST_KDEF, 'sys' => ST_SYS, 'rkeys' => ST_RKEYS, 'tgts' => ST_TGT, 'kinds' => $ks, 'places' => $pl]);
  case 'status/route/test': need('cfg_inc'); // Routingdienst testen (ungespeichert, cfg = kind, url): Beispielfahrt Bern → Thun
    $c = stIn(['route' => $in['cfg'] ?? []])['route']; if ($c['url'] === '') fail('Keine Adresse angegeben');
    $r = stRouteCall($c, [46.9480, 7.4474], [46.7580, 7.6280]); alog($r['err'] ? 'warn' : 'info', 'status', 'Routingdienst getestet', ['kind' => $c['kind'], 'ok' => $r['err'] ? 0 : 1, 'ms' => $r['ms']]);
    out(['ok' => $r['err'] === null, 'kind' => $c['kind'], 's' => $r['s'], 'm' => $r['m'], 'ms' => $r['ms'], 'http' => $r['http'], 'err' => $r['err']]);
  case 'status/cfg/save': need('cfg_inc'); setSetting('status', json_encode(stIn($in['cfg'] ?? null), JSON_UNESCAPED_UNICODE)); out(['ok' => true]);
  case 'status/save': need('cfg_inc'); // id (0 = neu), name, color, avail, active; Systemstatus bleiben aktiv
    $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60); if ($nm === '') fail('Name fehlt');
    $col = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['color'] ?? '')) ? strtolower($in['color']) : '#6b7280'; $av = empty($in['avail']) ? 0 : 1; $ac = array_key_exists('active', $in) ? (empty($in['active']) ? 0 : 1) : 1;
    $id = (int)($in['id'] ?? 0);
    if ($id) { $s = $db->prepare("SELECT * FROM pstatus WHERE id=?"); $s->execute([$id]); $o = $s->fetch(); $s->closeCursor(); if (!$o) fail('Status nicht gefunden', 404);
      if ($o['sys'] !== null) $ac = 1; $db->prepare("UPDATE pstatus SET name=?,color=?,avail=?,active=? WHERE id=?")->execute([$nm, $col, $av, $ac, $id]); }
    else { $n = (int)$db->query("SELECT COALESCE(MAX(sort),0) FROM pstatus")->fetchColumn() + 1;
      $db->prepare("INSERT INTO pstatus(code,name,color,sort,sys,avail,active) VALUES(?,?,?,?,NULL,?,1)")->execute(['neu-' . bin2hex(random_bytes(6)), $nm, $col, $n, $av]);
      $id = (int)$db->lastInsertId(); $db->prepare("UPDATE pstatus SET code=? WHERE id=?")->execute(['s' . $id, $id]); }
    out(['ok' => true, 'id' => $id]);
  case 'status/order': need('cfg_inc'); $u = $db->prepare("UPDATE pstatus SET sort=? WHERE id=?"); foreach (array_values(idsIn($in['ids'] ?? [])) as $n => $id) $u->execute([$n + 1, $id]); out(['ok' => true]);
  }
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!feature($inc, 'status')) fail('Statusmeldungen sind für diesen Einsatztyp ausgeschaltet', 403);
  $lead = canManage($inc);
  $who = function () use ($inc, $lead, $uid, $in) { $u = (int)($in['user_id'] ?? $uid); if ($u !== $uid && !$lead) fail('Nur die Einsatzleitung kann den Status und das Ziel anderer Personen ändern', 403);
    $p = part($inc['id'], $u); if (!$p || $p['left_at'] !== null || $p['mode'] === 'declined') fail($u === $uid ? 'Du nimmst nicht am Einsatz teil' : 'Die Person ist nicht im Einsatz'); return $p; };
  switch ($route) {
  case 'incident/status': // code, optional user_id (Einsatzleitung), eta_min = Eintreffen in Minuten (von Hand, ohne Standort)
    $p = $who(); $code = (string)($in['code'] ?? ''); $r = stByCode($code); if (!$r || !$r['active']) fail('Unbekannter Status');
    if ($r['sys'] === 'lost') fail('Dieser Status wird nur automatisch gesetzt');
    if (in_array($code, stKind($inc)['off'], true) && $r['sys'] === null) fail('Dieser Status ist für diesen Einsatztyp ausgeschaltet');
    if ($p['st'] === null && $p['tgt'] === null) { stJoin($inc, (int)$p['user_id']); $p = part($inc['id'], (int)$p['user_id']); }
    $p = stSet($inc, $p, $code, $uid);
    if (isset($in['eta_min']) && $in['eta_min'] !== '' && $in['eta_min'] !== null) { $m = (int)$in['eta_min']; if ($m < 1 || $m > 600) fail('Eintreffen in 1 bis 600 Minuten');
      stUpd($p['id'], ['eta_at' => $now + 60 * $m, 'eta_src' => 'manual']); logev($inc['id'], $uid, 'status', ((int)$p['user_id'] === $uid ? 'meldet' : 'meldet für ' . stUname($p['user_id'])) . " Eintreffen in $m min"); }
    elseif ($r['sys'] === 'travel' && $p['lat'] !== null) stEval($inc, $p, (float)$p['lat'], (float)$p['lon']);
    out(['ok' => true]);
  case 'incident/status/target': // kind pls|cc|place|poi|pt|none, id (place/poi), lat/lon/name (pt); user_id = andere Person (Einsatzleitung, erhält eine Nachricht)
    $p = $who(); $k = (string)($in['kind'] ?? ''); if (!in_array($k, ['pls', 'cc', 'place', 'poi', 'pt', 'none'], true)) fail('Unbekanntes Ziel');
    $id = null; $ll = null; $name = null;
    if ($k === 'place') { $id = (int)($in['id'] ?? 0); $s = $db->prepare("SELECT name FROM places WHERE id=? AND active=1"); $s->execute([$id]); $name = $s->fetchColumn(); $s->closeCursor(); if (!$name) fail('Fester Standort nicht gefunden'); }
    if ($k === 'poi') { $id = (int)($in['id'] ?? 0); $s = $db->prepare("SELECT name FROM pois WHERE id=? AND incident_id=? AND removed IS NULL"); $s->execute([$id, (int)$inc['id']]); $name = $s->fetchColumn(); $s->closeCursor(); if ($name === false) fail('Markierung nicht gefunden'); $name = $name ?: 'Markierung'; }
    if ($k === 'pt') { $ll = llIn($in['lat'] ?? null, $in['lon'] ?? null); $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 80) ?: 'Kartenpunkt'; }
    $p = stTarget($inc, $p, $k, $id, $ll, $name, null, null, $uid, 'neues Ziel');
    $u = (int)$p['user_id']; $t = $k !== 'none' ? stTgtPos($inc, $p, $k, $id) : null; $tn = $t ? $t[2] : stTgtName($k, $id);
    if ($k === 'none') logev($inc['id'], $uid, 'status', $u === $uid ? 'entfernt das eigene Ziel' : 'entfernt das Ziel von ' . stUname($u));
    if ($u !== $uid && $k !== 'none' && feature($inc, 'msg')) { // Nachricht an die Person, mit Markierung am Ziel
      $db->prepare("INSERT INTO messages(incident_id,from_user,text,recipients,created,lat,lon,mark,mark_lat,mark_lon) VALUES(?,?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$inc['id'], $uid, "Neues Ziel: $tn", json_encode([$u]), $now, null, null, $t ? 1 : 0, $t ? $t[0] : null, $t ? $t[1] : null]);
      if (function_exists('pushTo')) pushTo([$u], ['t' => 'Neues Ziel', 'b' => "Neues Ziel: $tn", 'up' => 1, 'tag' => 'st:tgt:' . (int)$p['id']] + pushLvl('normal')); }
    out(['ok' => true]);
  case 'incident/status/nav': // Navigationsabsprung: lat, lon, name
    $p = part($inc['id']); if (!$p || $p['left_at'] !== null || $p['mode'] === 'declined') out(['ok' => true]);
    stNav($inc, $p, llIn($in['lat'] ?? null, $in['lon'] ?? null), mb_substr(trim((string)($in['name'] ?? '')), 0, 80)); out(['ok' => true]);
  case 'incident/status/nopos': // Gerät meldet: kein Standort (z. B. Ortung verweigert); nur wenn der Status automatisch ist
    $p = part($inc['id']); if (!$p || $p['left_at'] !== null || $p['mode'] === 'declined' || $p['st'] === null) out(['ok' => true]);
    if (in_array(stSysOf($p['st']), ['travel', 'lost'], true)) stSet($inc, $p, stCodeOf('nopos'), null, 'Ortung nicht verfügbar'); out(['ok' => true]);
  }
  fail('Unbekannte Route', 404); }
