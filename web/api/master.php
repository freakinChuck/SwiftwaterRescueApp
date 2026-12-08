<?php
/* Stammdaten exportieren und importieren (Issue #329): Einstellungen und vorbereitete Daten einer Installation wahlweise als JSON-Datei herunterladen
   und in einer anderen Installation (z. B. Partnerorganisation, Test- oder Produktivsystem) übernehmen. Verwaltung → System → «Stammdaten» (admin/stammdaten.js).
   Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in mdRoute() (vor dem switch aufgerufen).
   - Kategorien (MD_CATS) fassen Tabellen (MD_T) zusammen; exportiert und importiert wird je Kategorie, Einstellungen je Schlüssel (MD_SET).
   - Nie dabei: Personen und ihre Daten (Benutzer, Mitglieder, Einträge), Einsätze, Dokumente, Passwörter, Schlüssel und Zugangstoken (DSAR_SECRET liegt
     nicht in MD_SET), Laufzeitwerte der Fahrzeuge (Standort, Batterie, Verbund).
   - Abgleich über den Schlüssel der Tabelle (meist der Name, ohne Gross-/Kleinschreibung): gleicher Schlüssel = derselbe Eintrag. Modus upd aktualisiert
     vorhandene und legt fehlende an, add legt nur fehlende an. Gelöscht wird nie etwas.
   - Verweise (IDs anderer Einträge) werden umgeschlüsselt: zuerst über die im selben Import übernommenen Einträge, sonst über die mitgelieferten
     Namen (names) auf vorhandene Einträge gleichen Namens; ohne Gegenstück fällt der Verweis weg (Anzahl als Hinweis).
   - Spalten werden nur übernommen, wenn es sie im Zielsystem gibt (ältere oder neuere Version); die Datei trägt keine Spaltennamen in SQL.
   - Import mit dry=1 läuft vollständig in einer Transaktion und wird zurückgerollt (Vorschau mit denselben Zahlen). */

const MD_FORMAT = 'swiftwater-stammdaten';
const MD_VER = 1;
// Kategorien: Schlüssel => [Bezeichnung, Recht für den Import, Erklärung]
const MD_CATS = [
  'groups' => ['Einsatzgruppen', 'groups', 'Name, Farbe, Reihenfolge; ohne Mitglieder'],
  'roles' => ['Spezialrollen', 'cfg_inc', ''],
  'modes' => ['Einrückoptionen', 'cfg_inc', ''],
  'status' => ['Status', 'cfg_inc', 'Statusmeldungen der Einsatzkräfte'],
  'kinds' => ['Einsatztypen', 'cfg_inc', 'mit Funktionen, Alarmstufen und aufbietbaren Einsatzgruppen; neue Typen erhalten ein eigenes Recht zum Starten'],
  'uroles' => ['Benutzerrollen', 'uroles', 'Rechte und aufbietbare Einsatzgruppen; ohne Zuweisung an Personen, ohne Systemadministrator'],
  'skills' => ['Ausbildung', 'skills', 'Fähigkeiten der Ausbildungskontrolle; ohne Einträge der Personen'],
  'ext' => ['Vorlagen externer Einsatzkräfte', 'cfg_inc', ''],
  'places' => ['Feste Standorte', 'cfg_map', 'mit Kategorien, Eigenschaften und Navigationspunkten; ohne Standorte vorbereiteter Übungen'],
  'veh' => ['Fahrzeuge', 'cfg_map', 'Fahrzeugarten und Fahrzeuge mit Beacon; ohne Standort, Batterie und Verbund'],
  'channels' => ['Funkkanäle', 'cfg_conn', ''],
  'concepts' => ['Einsatzkonzepte', 'concepts', 'mit allen Elementen; Zuteilungen an Personen und Dokumente fallen weg'],
  'checks' => ['Checklisten', 'checks', 'Vorlagen; ohne ausgefüllte Listen und Mängel'],
  'flow' => ['Fliessgeschwindigkeit', 'cfg_map', 'Kennlinien der Messstationen und Abschnitte der Flussvermessung'],
];
// Tabellen in der Reihenfolge des Imports (Verweise nur auf frühere Tabellen, ausser selbst: self wird nach der Tabelle nachgeführt).
// key = Schlüsselspalten, where = nur diese Zeilen, only = nur diese Spalten, drop = diese Spalten nie, ref = Spalte => Tabelle (eine ID),
// list = Spalte => Tabelle (JSON-Liste von IDs, NULL bleibt NULL), obj = Spalte => Tabelle (JSON-Objekt mit IDs als Schlüssel), kids = [Tabelle, Fremdschlüssel]
const MD_T = [
  'inc_groups' => ['cat' => 'groups', 'key' => ['name']],
  'roles' => ['cat' => 'roles', 'key' => ['name']],
  'place_cats' => ['cat' => 'places', 'key' => ['name']],
  'place_props' => ['cat' => 'places', 'key' => ['name']],
  'places' => ['cat' => 'places', 'key' => ['name'], 'where' => 'plan_id IS NULL', 'ref' => ['cat_id' => 'place_cats'], 'list' => ['props' => 'place_props'],
    'drop' => ['plan_id', 'src_new', 'src_state', 'src_diff', 'src_chk'], 'kids' => ['place_nav', 'place_id']],
  'modes' => ['cat' => 'modes', 'key' => ['code'], 'ref' => ['tgt_id' => 'places', 'tgt2_id' => 'places']],
  'pstatus' => ['cat' => 'status', 'key' => ['code']],
  'inc_kinds' => ['cat' => 'kinds', 'key' => ['name'], 'where' => 'deleted=0', 'list' => ['grp_off' => 'inc_groups', 'grp_def' => 'inc_groups'], 'drop' => ['deleted']],
  'uroles' => ['cat' => 'uroles', 'key' => ['name'], 'where' => 'sys IS NULL', 'list' => ['grp_ids' => 'inc_groups'], 'drop' => ['sys']],
  'skills' => ['cat' => 'skills', 'key' => ['name'], 'list' => ['grp' => 'inc_groups', 'req_grp' => 'inc_groups']],
  'ext_templates' => ['cat' => 'ext', 'key' => ['name'], 'ref' => ['role_id' => 'roles']],
  'veh_kinds' => ['cat' => 'veh', 'key' => ['name'], 'obj' => ['carries' => 'veh_kinds']],
  'vehicles' => ['cat' => 'veh', 'key' => ['name'], 'where' => 'deleted=0', 'ref' => ['kind_id' => 'veh_kinds'], 'obj' => ['cap' => 'veh_kinds'],
    'only' => ['kind_id', 'name', 'descr', 'abbr', 'color', 'cap', 'cap_max', 'uuid', 'major', 'minor', 'mac', 'active', 'sort']],
  'voice_channels' => ['cat' => 'channels', 'key' => ['name']],
  'concepts' => ['cat' => 'concepts', 'key' => ['name'], 'list' => ['kinds' => 'inc_kinds'], 'drop' => ['created', 'created_by', 'updated', 'updated_by'], 'kids' => ['concept_items', 'concept_id']],
  'checklists' => ['cat' => 'checks', 'key' => ['name'], 'list' => ['kinds' => 'inc_kinds', 'roles' => 'roles', 'vkinds' => 'veh_kinds', 'grps' => 'inc_groups']],
  'hydro_curve' => ['cat' => 'flow', 'key' => ['station'], 'noid' => 1],
  'hydro_reach' => ['cat' => 'flow', 'key' => ['name', 'gwl']],
];
// Tabellen, deren Namen immer mitgehen, damit Verweise auch ohne die Kategorie auf vorhandene Einträge gleichen Namens zeigen
const MD_NAMES = ['inc_groups', 'roles', 'inc_kinds', 'ext_templates', 'place_cats', 'place_props', 'places', 'veh_kinds', 'vehicles', 'voice_channels'];
// Einstellungen: Schlüssel => [Bezeichnung (Bereich der Verwaltung), Recht]. Geheime (DSAR_SECRET) und technische (Sperrzeilen, Zeitpunkte, Zähler) nie.
// Einstellungen mit Einsatztypen, Kanälen oder Kategorien als Verweis werden umgeschlüsselt und je Typ mit der vorhandenen zusammengeführt (mdSetVal).
const MD_SET = [
  'lang' => ['Sprache', 'cfg_func'], 'rd_speeds' => ['Flussdistanz', 'cfg_func'], 'nav_off' => ['Navigation (ausgeschaltete Apps)', 'cfg_func'], 'nav_default' => ['Navigation (Vorgabe)', 'cfg_func'],
  'phone' => ['Direktanruf', 'cfg_func'], 'wtime' => ['Wasserzeit', 'cfg_func'], 'sos' => ['Notruf (SOS)', 'cfg_func'], 'dman' => ['Totmann', 'cfg_func'], 'swept' => ['Abgesuchte Strecken', 'cfg_func'], 'photos' => ['Fotos', 'cfg_func'],
  'msg_no_role' => ['Nachrichten ohne Spezialrolle', 'cfg_inc'], 'msg_read_all' => ['Alle Nachrichten lesen', 'cfg_inc'], 'sym' => ['Einsatzsymbole', 'cfg_inc'], 'snd_default' => ['Alarmton (Vorgabe)', 'cfg_inc'], 'status' => ['Status (Einstellungen)', 'cfg_inc'],
  'maps' => ['Kartenanbieter', 'cfg_map'], 'coord_sys' => ['Koordinaten', 'cfg_map'], 'speed_unit' => ['Einheit der Geschwindigkeit', 'cfg_map'], 'place_near_km' => ['Feste Standorte (Umkreis)', 'cfg_map'],
  'water_order' => ['Geodaten-Quellen (Reihenfolge)', 'cfg_map'], 'overpass_urls' => ['Geodaten-Quellen (Overpass-Server)', 'cfg_map'], 'overpass_ttl' => ['Geodaten-Quellen (Zwischenspeicher)', 'cfg_map'],
  'overpass_off' => ['Geodaten-Quellen (Overpass aus)', 'cfg_map'], 'overpass_on' => ['Geodaten-Quellen (Overpass vom Gerät)', 'cfg_map'], 'postgis' => ['Geodaten-Quellen (PostGIS, ohne Passwort)', 'cfg_map'],
  'pgapi' => ['Geodaten-Quellen (PostGIS-API, ohne Schlüssel)', 'cfg_map'], 'air' => ['Helikopter', 'cfg_map'], 'hydro' => ['Pegel & Abfluss', 'cfg_map'], 'meteo' => ['Unwetterwarnungen', 'cfg_map'],
  'flow' => ['Fliessgeschwindigkeit (Einstellungen)', 'cfg_map'], 'flow_fac' => ['Fliessgeschwindigkeit (Faktoren)', 'cfg_map'], 'beacon' => ['Fahrzeuge (Beacons)', 'cfg_map'], 'geo' => ['Geodaten übernehmen', 'geo'],
  'cc_kinds' => ['Einsatzkonzepte je Einsatztyp', 'concepts'], 'aar_cfg' => ['After Action Review', 'aar_cfg'], 'aar_logo' => ['Logo der Organisation', 'aar_cfg'],
  'my_runs' => ['Einsicht für Einsatzkräfte', 'cfg_my'], 'my_btns' => ['Einsicht für Einsatzkräfte (Knöpfe)', 'cfg_my'], 'anon_cfg' => ['Anonymisierung', 'anon'], 'arch_auto' => ['Anonymisierung (Sicherung)', 'anon'],
  'legal' => ['Impressum & Datenschutz', 'legal'], 'docs' => ['Dokumente (Einstellungen)', 'docs'], 'mail_in' => ['E-Mail-Alarm (ohne Passwort)', 'cfg_conn'], 'voice' => ['Funk & Konferenz (ohne Geheimnis)', 'cfg_conn'],
  'pw_rules' => ['Passwortregeln', 'users'], 'totp' => ['Zwei-Faktor-Anmeldung', 'users'], 'reach' => ['Erreichbarkeit', 'reach'], 'ai' => ['AI-Assistent (ohne Schlüssel)', 'cfg_ai'], 'applog_days' => ['Applikationslog (Aufbewahrung)', 'applog'],
];
const MD_MAX_SET = 6 * 1048576; // längster Wert einer Einstellung (Logo als Bild)

// Spalten einer Tabelle im Zielsystem (SQLite und MySQL)
function mdCols($t) { global $db, $my; static $c = []; if (isset($c[$t])) return $c[$t];
  $r = $my ? array_column($db->query("SHOW COLUMNS FROM $t")->fetchAll(), 'Field') : array_column($db->query("PRAGMA table_info($t)")->fetchAll(), 'name');
  return $c[$t] = $r; }
// Schlüssel eines Eintrags: Werte der Schlüsselspalten, getrimmt und klein (gleicher Name in anderer Schreibweise = derselbe Eintrag)
function mdKey($t, $r) { $k = []; foreach (MD_T[$t]['key'] as $c) { $v = trim((string)($r[$c] ?? '')); if ($v === '' && count(MD_T[$t]['key']) === 1) return null; $k[] = mb_strtolower($v); } return implode("\x1f", $k); }
function mdWhere($t) { return isset(MD_T[$t]['where']) ? ' WHERE ' . MD_T[$t]['where'] : ''; }
// Zeilen einer Tabelle für den Export (ohne ausgelassene Spalten), Kinder unter _kids
function mdRows($t) { global $db; $d = MD_T[$t]; $rows = [];
  $id = empty($d['noid']) ? 'id' : $d['key'][0];
  foreach ($db->query("SELECT * FROM $t" . mdWhere($t) . " ORDER BY $id")->fetchAll() as $r) {
    if (isset($d['only'])) $r = array_intersect_key($r, array_flip(array_merge(['id'], $d['only'])));
    foreach ($d['drop'] ?? [] as $c) unset($r[$c]);
    if (isset($d['kids'])) { [$kt, $fk] = $d['kids']; $s = $db->prepare("SELECT * FROM $kt WHERE $fk=? ORDER BY " . ($kt === 'concept_items' ? 'sort, id' : 'sort, id')); $s->execute([$r['id']]);
      $r['_kids'] = array_map(function ($k) use ($fk) { unset($k['id'], $k[$fk]); return $k; }, $s->fetchAll()); }
    $rows[] = $r; }
  return $rows; }
// Namen (Schlüssel) aller Einträge der Tabellen, auf die Verweise zeigen können
function mdNames() { global $db; $n = [];
  foreach (MD_NAMES as $t) { $n[$t] = (object)[]; $a = [];
    foreach ($db->query("SELECT * FROM $t" . mdWhere($t))->fetchAll() as $r) { $k = mdKey($t, $r); if ($k !== null) $a[(string)$r['id']] = $k; }
    $n[$t] = (object)$a; }
  return $n; }
// Recht zum Starten der Einsatztypen ({Recht: Typ-ID}), damit die Rechte der Benutzerrollen umgeschlüsselt werden können
function mdKindPerms() { global $db; $r = []; foreach ($db->query("SELECT id, perm FROM inc_kinds WHERE deleted=0")->fetchAll() as $k) if ($k['perm']) $r[$k['perm']] = (int)$k['id']; return (object)$r; }

/* ---------- Import ---------- */
$MD = null; // Zustand eines Imports: names (aus der Datei), kperm, map [Tabelle][alte ID] = neue ID|null, idx [Tabelle][Schlüssel] = [IDs], used [Tabelle][ID], drop (entfallene Verweise), warn
function mdIdx($t) { global $db, $MD; if (isset($MD['idx'][$t])) return $MD['idx'][$t]; $x = [];
  $id = empty(MD_T[$t]['noid']) ? 'id' : MD_T[$t]['key'][0];
  // Benutzerrollen: auch Systemrollen (gleicher Name wird nie überschrieben), Typen und Fahrzeuge ohne gelöschte
  foreach ($db->query("SELECT * FROM $t" . ($t === 'uroles' ? '' : mdWhere($t)) . " ORDER BY $id")->fetchAll() as $r) { $k = mdKey($t, $r); if ($k !== null) $x[$k][] = $r[$id]; }
  return $MD['idx'][$t] = $x; }
// neue ID zu einer ID der Quelle: im Import übernommen, sonst vorhandener Eintrag gleichen Namens, sonst null
function mdId($t, $old) { global $MD; $old = (int)$old; if ($old <= 0) return null;
  if (array_key_exists($old, $MD['map'][$t] ?? [])) return $MD['map'][$t][$old];
  $k = $MD['names'][$t][(string)$old] ?? null; $id = is_string($k) ? (mdIdx($t)[$k][0] ?? null) : null;
  return $MD['map'][$t][$old] = $id === null ? null : (int)$id; }
function mdJ($v) { if ($v === null || $v === '') return null; $j = is_string($v) ? json_decode($v, true) : $v; return is_array($j) ? $j : null; }
function mdDrop($n = 1) { global $MD; $MD['drop'] += $n; }
function mdList($t, $v) { $j = mdJ($v); if ($j === null) return $v === null || $v === '' ? $v : null; $r = [];
  foreach ($j as $x) { $n = mdId($t, $x); if ($n) $r[] = $n; else mdDrop(); } return json_encode(array_values(array_unique($r))); }
function mdObj($t, $v) { $j = mdJ($v); if ($j === null) return $v === null || $v === '' ? $v : null; $r = [];
  foreach ($j as $k => $x) { $n = mdId($t, $k); if ($n) $r[(string)$n] = $x; else mdDrop(); } return json_encode((object)$r); }
// Mitglieder der Funkkanäle: r<Spezialrolle> umschlüsseln, übrige (all, lead, ex, m<Einrückoption>) unverändert
function mdMembers($v) { $j = mdJ($v); if ($j === null) return $v; $r = [];
  foreach ($j as $x) { $x = (string)$x; if (preg_match('/^r(\d+)$/', $x, $m)) { $n = mdId('roles', $m[1]); if ($n) $r[] = 'r' . $n; else mdDrop(); } else $r[] = $x; }
  return json_encode(array_values(array_unique($r))); }
// Elemente eines Einsatzkonzepts: Verweise je Art (ccItemIn); ohne Pflichtverweis entfällt das Element (null)
function mdItem($k) { $had = !empty($k['role_id']); $k['role_id'] = $had ? mdId('roles', $k['role_id']) : null; if ($had && !$k['role_id']) mdDrop();
  $r = mdJ($k['refs'] ?? null) ?: []; $ids = function ($t, $v) { $o = []; foreach ((array)$v as $x) { $n = mdId($t, $x); if ($n) $o[] = $n; else mdDrop(); } return $o; };
  switch ($k['kind'] ?? '') {
    case 'post': if (!empty($r['users'])) { mdDrop(count((array)$r['users'])); $r['users'] = []; } $r['groups'] = $ids('inc_groups', $r['groups'] ?? []);
      if (!empty($r['veh'])) { $n = mdId('vehicles', $r['veh']); if (!$n) mdDrop(); $r['veh'] = $n; } break;
    case 'ext': if (!empty($r['tpl'])) { $n = mdId('ext_templates', $r['tpl']); if (!$n) mdDrop(); $r['tpl'] = $n; } break;
    case 'doc': mdDrop(count((array)($r['docs'] ?? []))); return null; // Dokumente gehen nicht mit
    case 'stop': $r['place'] = mdId('places', $r['place'] ?? 0); if (!$r['place']) { mdDrop(); return null; } break;
    case 'voice': $r['ids'] = $ids('voice_channels', $r['ids'] ?? []); if (!$r['ids']) return null; break;
    case 'invite': $r['groups'] = $ids('inc_groups', $r['groups'] ?? []); if (!$r['groups']) return null; break; }
  $k['refs'] = json_encode((object)$r); return $k; }
// Wert einer Zeile für die Spalte c: Skalare, alles andere als JSON
function mdVal($v) { return is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : (is_bool($v) ? (int)$v : $v); }
// eine Tabelle übernehmen; Zähler new/upd/skip in $st
function mdTable($t, $rows, $mode, &$st) { global $db, $MD; $d = MD_T[$t]; $cols = mdCols($t); $noid = !empty($d['noid']); $self = [];
  $skip = array_merge(['id', '_kids'], $d['drop'] ?? [], $t === 'inc_kinds' ? ['perm'] : []);
  foreach ($rows as $r) { if (!is_array($r)) continue; $k = mdKey($t, $r); if ($k === null) { $MD['warn'][] = 'Eintrag ohne Bezeichnung übersprungen (' . MD_CATS[$d['cat']][0] . ')'; continue; }
    $old = $noid ? null : (int)($r['id'] ?? 0);
    if (isset($d['only'])) $r = array_intersect_key($r, array_flip(array_merge(['id', '_kids'], $d['only'])));
    $v = []; foreach ($r as $c => $x) if (!in_array($c, $skip, true) && in_array($c, $cols, true) && (is_scalar($x) || $x === null || is_array($x))) $v[$c] = mdVal($x);
    // vorhandener Eintrag gleichen Schlüssels (jeder höchstens einmal je Import, damit gleichnamige Einträge der Datei nicht zusammenfallen)
    $hit = null; foreach (mdIdx($t)[$k] ?? [] as $cand) if (empty($MD['used'][$t][(string)$cand])) { $hit = $cand; break; }
    if ($hit !== null) { $MD['used'][$t][(string)$hit] = 1; if ($old) $MD['map'][$t][$old] = $noid ? null : (int)$hit;
      if ($mode !== 'upd' || ($t === 'uroles' && !mdRoleOk($hit))) { $st['skip']++; continue; } }
    // Verweise umschlüsseln; auf die eigene Tabelle erst nach allen Einträgen (pend)
    $pend = [];
    foreach ($d['ref'] ?? [] as $c => $rt) if (array_key_exists($c, $v) && $v[$c] !== null) { $n = mdId($rt, $v[$c]); if (!$n) mdDrop(); $v[$c] = $n; }
    foreach ($d['list'] ?? [] as $c => $rt) if (array_key_exists($c, $v)) $v[$c] = mdList($rt, $v[$c]);
    foreach ($d['obj'] ?? [] as $c => $rt) if (array_key_exists($c, $v)) { if ($rt === $t) { $pend[$c] = $v[$c]; unset($v[$c]); } else $v[$c] = mdObj($rt, $v[$c]); }
    if ($t === 'voice_channels') foreach (['hear', 'speak'] as $c) if (array_key_exists($c, $v)) $v[$c] = mdMembers($v[$c]);
    if ($t === 'uroles') $v['perms'] = mdPerms($v['perms'] ?? null);
    if ($hit !== null) {
      if ($v) $db->prepare("UPDATE $t SET " . implode(',', array_map(fn($c) => "$c=?", array_keys($v))) . " WHERE " . ($noid ? $d['key'][0] : 'id') . "=?")->execute(array_merge(array_values($v), [$hit]));
      $nid = $hit; $st['upd']++; }
    else { if ($t === 'places') $v['plan_id'] = null; if ($t === 'inc_kinds') $v['perm'] = 'start_0';
      $db->prepare("INSERT INTO $t(" . implode(',', array_keys($v)) . ") VALUES(" . implode(',', array_fill(0, count($v), '?')) . ")")->execute(array_values($v));
      $nid = $noid ? $r[$d['key'][0]] : (int)$db->lastInsertId(); $MD['idx'][$t][$k][] = $nid; $MD['used'][$t][(string)$nid] = 1; if ($old) $MD['map'][$t][$old] = (int)$nid;
      if ($t === 'inc_kinds') $db->prepare("UPDATE inc_kinds SET perm=? WHERE id=?")->execute(['start_' . $nid, $nid]); // eigenes Recht zum Starten wie bei kind/save
      $st['new']++; }
    foreach ($pend as $c => $x) $self[] = [$c, $x, $nid];
    if (isset($d['kids'])) mdKids($d['kids'], (int)$nid, $r['_kids'] ?? []); }
  foreach ($self as [$c, $x, $nid]) $db->prepare("UPDATE $t SET $c=? WHERE id=?")->execute([mdObj($t, $x), $nid]); }
// Kinder ersetzen (Navigationspunkte, Elemente der Konzepte)
function mdKids($kd, $pid, $kids) { global $db; [$kt, $fk] = $kd; $cols = mdCols($kt);
  $db->prepare("DELETE FROM $kt WHERE $fk=?")->execute([$pid]);
  foreach (is_array($kids) ? $kids : [] as $k) { if (!is_array($k)) continue;
    if ($kt === 'concept_items') { $k = mdItem($k); if ($k === null) continue; }
    $v = [$fk => $pid]; foreach ($k as $c => $x) if ($c !== 'id' && $c !== $fk && in_array($c, $cols, true) && (is_scalar($x) || $x === null || is_array($x))) $v[$c] = mdVal($x);
    $db->prepare("INSERT INTO $kt(" . implode(',', array_keys($v)) . ") VALUES(" . implode(',', array_fill(0, count($v), '?')) . ")")->execute(array_values($v)); } }
// Rechte einer Benutzerrolle: bekannte Rechte bleiben, Rechte zum Starten werden auf den Typ gleichen Namens umgeschlüsselt
function mdPerms($v) { global $db, $MD; $j = mdJ($v) ?: []; $kp = [];
  foreach ($db->query("SELECT id, perm FROM inc_kinds WHERE deleted=0")->fetchAll() as $k) $kp[(int)$k['id']] = $k['perm'];
  $r = []; foreach ($j as $p) { $p = (string)$p; if (isset(PERMS[$p])) { $r[] = $p; continue; }
    $src = $MD['kperm'][$p] ?? null; $n = $src ? mdId('inc_kinds', $src) : null; if ($n && isset($kp[$n])) $r[] = $kp[$n]; else mdDrop(); }
  return json_encode(array_values(array_unique($r))); }
// Benutzerrolle überschreiben: nie eine Systemrolle (Systemadministrator); Benutzerrollen übernehmen nur Administratoren (mdImport)
function mdRoleOk($id) { global $db, $MD; $s = $db->prepare("SELECT * FROM uroles WHERE id=?"); $s->execute([$id]); $o = $s->fetch(); $s->closeCursor();
  if (!$o || $o['sys'] !== null) { $MD['warn'][] = 'Benutzerrolle «' . ($o['name'] ?? '') . '» ist eine Systemrolle und bleibt unverändert'; return false; }
  return true; }
// Einstellung mit Verweisen umschlüsseln und mit der vorhandenen zusammenführen (Einträge anderer Einsatztypen bleiben)
function mdSetVal($k, $v) { $j = json_decode((string)$v, true); $old = json_decode((string)setting($k, ''), true); $old = is_array($old) ? $old : [];
  $kinds = function ($x, $o, $f = null) { $r = is_array($o) ? $o : []; foreach (is_array($x) ? $x : [] as $id => $y) { $n = mdId('inc_kinds', $id); if (!$n) { mdDrop(); continue; } $r[(string)$n] = $f ? $f($y) : $y; } return $r; };
  switch ($k) {
    case 'cc_kinds': case 'arch_auto': return is_array($j) ? json_encode((object)$kinds($j, $old)) : null;
    case 'anon_cfg': if (!is_array($j)) return null; foreach ($j as $st => $x) { if (!is_array($x)) continue; $o = $old[$st] ?? []; $x['days'] = (object)$kinds($x['days'] ?? [], $o['days'] ?? []); $old[$st] = $x; } return json_encode((object)$old);
    case 'mail_in': if (!is_array($j)) return null; $j['kinds'] = (object)$kinds($j['kinds'] ?? [], $old['kinds'] ?? []); return json_encode($j, JSON_UNESCAPED_UNICODE);
    case 'voice': if (!is_array($j)) return null;
      $j['kinds'] = (object)$kinds($j['kinds'] ?? [], $old['kinds'] ?? [], function ($y) { if (is_array($y) && isset($y['ch']) && is_array($y['ch'])) { $c = []; foreach ($y['ch'] as $x) { $n = mdId('voice_channels', $x); if ($n) $c[] = $n; else mdDrop(); } $y['ch'] = $c; } return $y; });
      return json_encode($j, JSON_UNESCAPED_UNICODE);
    case 'geo': if (!is_array($j)) return null; foreach ($j as $gk => $x) { if (!is_array($x)) continue;
        if (!empty($x['cat_id'])) { $n = mdId('place_cats', $x['cat_id']); if (!$n) mdDrop(); $x['cat_id'] = $n; }
        if (isset($x['props']) && is_array($x['props'])) { $p = []; foreach ($x['props'] as $y) { $n = mdId('place_props', $y); if ($n) $p[] = $n; else mdDrop(); } $x['props'] = $p; } $j[$gk] = $x; }
      return json_encode($j, JSON_UNESCAPED_UNICODE); }
  return (string)$v; }
function mdImport($data, $cats, $sets, $mode, $dry) { global $db, $MD, $KINDS, $me;
  if (!is_array($data) || ($data['format'] ?? '') !== MD_FORMAT) fail('Das ist keine Datei mit Stammdaten');
  if ((int)($data['ver'] ?? 0) > MD_VER) fail('Die Datei stammt aus einer neueren Version; bitte zuerst dieses System aktualisieren');
  $mode = $mode === 'add' ? 'add' : 'upd';
  $cats = array_values(array_intersect(array_keys(MD_CATS), (array)$cats)); $sets = array_values(array_intersect(array_keys(MD_SET), (array)$sets));
  foreach ($cats as $c) need(MD_CATS[$c][1]); foreach ($sets as $k) need(MD_SET[$k][1]);
  if (in_array('uroles', $cats, true) && !$me['is_admin']) fail('Benutzerrollen übernehmen nur Administratoren (Rechte, die du selbst nicht hast)', 403);
  if (!$cats && !$sets) fail('Bitte mindestens eine Kategorie oder Einstellung wählen');
  $names = []; foreach (MD_NAMES as $t) $names[$t] = is_array($data['names'][$t] ?? null) ? $data['names'][$t] : [];
  $MD = ['names' => $names, 'map' => [], 'idx' => [], 'used' => [], 'drop' => 0, 'warn' => [], 'kperm' => is_array($data['kperm'] ?? null) ? $data['kperm'] : []];
  $res = []; $db->beginTransaction();
  try {
    foreach (MD_T as $t => $d) { if (!in_array($d['cat'], $cats, true)) continue; $res[$d['cat']] = $res[$d['cat']] ?? ['new' => 0, 'upd' => 0, 'skip' => 0];
      $rows = $data['cats'][$d['cat']][$t] ?? []; if (is_array($rows)) mdTable($t, $rows, $mode, $res[$d['cat']]);
      if ($t === 'inc_kinds') $KINDS = null; }
    $sr = ['new' => 0, 'upd' => 0, 'skip' => 0];
    foreach ($sets as $k) { $v = $data['settings'][$k] ?? null; if (!is_string($v)) { $sr['skip']++; continue; }
      if (strlen($v) > MD_MAX_SET) { $MD['warn'][] = 'Einstellung «' . MD_SET[$k][0] . '» ist zu gross'; $sr['skip']++; continue; }
      $has = setting($k, null) !== null; if ($has && $mode !== 'upd') { $sr['skip']++; continue; }
      $nv = mdSetVal($k, $v); if ($nv === null) { $MD['warn'][] = 'Einstellung «' . MD_SET[$k][0] . '» ist ungültig'; $sr['skip']++; continue; }
      setSetting($k, $nv); $sr[$has ? 'upd' : 'new']++; }
    if ($sets) $res['settings'] = $sr;
    if ($dry) $db->rollBack(); else $db->commit();
  } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); alog('err', 'cfg', 'Import der Stammdaten fehlgeschlagen', ['err' => mb_substr($e->getMessage(), 0, 300)]); fail('Import fehlgeschlagen: ' . $e->getMessage()); }
  $KINDS = null;
  if (!$dry) alog('info', 'cfg', 'Stammdaten importiert', ['cats' => $cats, 'settings' => count($sets), 'mode' => $mode, 'res' => $res]);
  return ['res' => $res, 'drop' => $MD['drop'], 'warn' => array_values(array_unique($MD['warn'])), 'dry' => $dry ? 1 : 0]; }

function mdRoute($route) { global $db, $in, $now, $me;
 switch ($route) {
 default: return;
 case 'masterdata/info': need('masterdata'); // Kategorien mit Anzahl, vorhandene Einstellungen, Rechte für den Import
  $cs = []; foreach (MD_CATS as $c => [$l, $p, $h]) { $n = 0; foreach (MD_T as $t => $d) if ($d['cat'] === $c) { try { $n += (int)$db->query("SELECT COUNT(*) FROM $t" . mdWhere($t))->fetchColumn(); } catch (Throwable $e) {} }
    $cs[] = ['k' => $c, 'label' => $l, 'hint' => $h, 'n' => $n, 'can' => can($p) ? 1 : 0, 'admin' => $c === 'uroles' ? 1 : 0]; }
  $have = []; foreach ($db->query("SELECT k FROM settings")->fetchAll() as $r) $have[$r['k']] = 1;
  $ss = []; foreach (MD_SET as $k => [$l, $p]) $ss[] = ['k' => $k, 'label' => $l, 'set' => isset($have[$k]) ? 1 : 0, 'can' => can($p) ? 1 : 0];
  out(['cats' => $cs, 'settings' => $ss, 'admin' => $me['is_admin'] ? 1 : 0, 'ver' => MD_VER]);
 case 'masterdata/export': need('masterdata'); // cats = Kategorien, settings = Schlüssel
  $cats = array_values(array_intersect(array_keys(MD_CATS), (array)($in['cats'] ?? []))); $sets = array_values(array_intersect(array_keys(MD_SET), (array)($in['settings'] ?? [])));
  if (!$cats && !$sets) fail('Bitte mindestens eine Kategorie oder Einstellung wählen');
  $o = ['format' => MD_FORMAT, 'ver' => MD_VER, 'at' => $now, 'app' => verInfo()['full'] ?? '', 'org' => (string)(legalCfg()['org'] ?? ''), 'cats' => [], 'settings' => [], 'names' => mdNames(), 'kperm' => mdKindPerms()];
  foreach (MD_T as $t => $d) if (in_array($d['cat'], $cats, true)) $o['cats'][$d['cat']][$t] = mdRows($t);
  foreach ($sets as $k) { $v = setting($k, null); if ($v !== null) $o['settings'][$k] = (string)$v; }
  $o['cats'] = (object)$o['cats']; $o['settings'] = (object)$o['settings'];
  alog('info', 'cfg', 'Stammdaten exportiert', ['cats' => $cats, 'settings' => count($sets)]);
  out($o);
 case 'masterdata/import': need('masterdata'); // data = Inhalt der Datei, cats, settings, mode upd|add, dry 1 = nur Vorschau
  out(mdImport($in['data'] ?? null, $in['cats'] ?? [], $in['settings'] ?? [], (string)($in['mode'] ?? 'upd'), !empty($in['dry'])));
 } }
