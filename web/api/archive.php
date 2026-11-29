<?php
// Einsatzarchiv (Issue #250): ein beendeter Einsatz vollständig als ZIP, unabhängig von der App (Aufbewahrung, Rechtsfälle, Übergabe an Behörden).
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in archRoute() (vor dem switch aufgerufen).
// Der Server liefert die Daten seitenweise (archive/table, wie dsar/org/table) und die Dateien (archive/file); ZIP, PDF, CSV, GeoJSON und GPX entstehen im Browser (admin/archiv.js).
// Quellen: live = aktueller Stand (ab der ersten Stufe der Anonymisierung immer anonym), snap = Sicherung vor der ersten endgültigen Stufe der Anonymisierung
// (archSnap in anonDo, Einstellung arch_auto je Einsatztyp, Vorgabe ein). Die Sicherung liegt in data/archive/<Einsatz>/ (info.json, je Tabelle NDJSON mit gzip,
// Sprachaufnahmen als Kopie) und bleibt bis zum endgültigen Löschen des Einsatzes (purgeDo). Nie dabei: Zugangstoken (DSAR_HIDE).

const ARCH_SKIP = ['aar_arch', 'aar_arch_img', 'aar_arch_part']; // gesichertes After Action Review: als eigenes PDF (archive/file kind=arch)
// Spalten mit Benutzerkonten: im anonymen Archiv durch die Bezeichnung ersetzt («Einsatzkraft 3», «Person 1»)
const ARCH_UCOLS = ['user_id', 'created_by', 'loc_by', 'rescued_by', 'by_user', 'done_by', 'fixed_by', 'ack_by', 'ended_by', 'from_user', 'updated_by', 'run_by', 'removed_by'];
// Tabellen des Archivs: der Einsatz selbst, alle Tabellen mit incident_id (PURGE_INC_TABLES) und die Mängel aus dem Einsatz (bleiben beim Fahrzeug)
function archTables() { return array_merge(['incidents'], array_values(array_diff(PURGE_INC_TABLES, ARCH_SKIP)), ['chk_defects']); }
function archDir($id) { return __DIR__ . '/data/archive/' . (int)$id; }
function archInfo($id) { $j = json_decode((string)@file_get_contents(archDir($id) . '/info.json'), true); return is_array($j) && !empty($j['created']) ? $j : null; }
function archOn($kindId) { $c = json_decode((string)setting('arch_auto', ''), true); return !is_array($c) || !array_key_exists((string)$kindId, $c) || (int)$c[(string)$kindId]; }
function archLive($t, $id, $o, $lim) { global $db;
  try { $s = $db->prepare("SELECT * FROM $t WHERE " . ($t === 'incidents' ? 'id' : 'incident_id') . "=? ORDER BY " . (DSAR_TABLES[$t][1] ?? 'id') . " LIMIT " . (int)$lim . " OFFSET " . (int)$o); $s->execute([(int)$id]); $r = $s->fetchAll(); $s->closeCursor(); return $r; }
  catch (Throwable $e) { return []; } } // fehlende Tabelle (ältere Datenbank)
function archCount($t, $id) { global $db; try { $s = $db->prepare("SELECT COUNT(*) FROM $t WHERE " . ($t === 'incidents' ? 'id' : 'incident_id') . "=?"); $s->execute([(int)$id]); $n = (int)$s->fetchColumn(); $s->closeCursor(); return $n; } catch (Throwable $e) { return 0; } }
// Zeilen einer gesicherten Tabelle ab o (höchstens lim Zeilen bzw. DSAR_BYTES Zeichen)
function archSnapRows($id, $t, $o = 0, $lim = PHP_INT_MAX) { $f = archDir($id) . "/$t.ndjson.gz"; if (!is_file($f)) return []; $g = gzopen($f, 'rb'); $r = []; $i = 0; $b = 0;
  while (($l = gzgets($g)) !== false) { if ($i++ < $o) continue; $r[] = json_decode($l, true); $b += strlen($l); if (count($r) >= $lim || $lim !== PHP_INT_MAX && $b > DSAR_BYTES) break; }
  gzclose($g); return $r; }
// beteiligte Konten (Name, Benutzername), Einrückoptionen, Spezialrollen, Funkkanäle, Fahrzeuge und Einsatztyp: zum Lesen der IDs im Archiv
function archRefs($inc) { global $db; $id = (int)$inc['id']; $u = []; $v = [];
  foreach (archTables() as $t) { $s = null; try { $s = $db->prepare("SELECT * FROM $t WHERE " . ($t === 'incidents' ? 'id' : 'incident_id') . "=?"); $s->execute([$id]); } catch (Throwable $e) { continue; }
    while ($r = $s->fetch()) { foreach (ARCH_UCOLS as $k) if (isset($r[$k]) && (int)$r[$k] > 0) $u[(int)$r[$k]] = 1;
      foreach (['vehicle_id', 'carrier_id', 'veh_id'] as $k) if (isset($r[$k]) && (int)$r[$k] > 0) $v[(int)$r[$k]] = 1;
      if ($t === 'messages' && $r['recipients']) foreach ((array)json_decode($r['recipients'], true) as $x) if ((int)$x > 0) $u[(int)$x] = 1; }
    $s->closeCursor(); }
  $in = fn($ids) => $ids ? implode(',', array_map('intval', array_keys($ids))) : '0';
  $q = function ($sql) use ($db) { try { return $db->query($sql)->fetchAll(); } catch (Throwable $e) { return []; } };
  $k = kinds()[(int)$inc['kind_id']] ?? null;
  return ['people' => array_map(fn($r) => ints($r, ['id']), $q("SELECT id,name,username FROM users WHERE id IN (" . $in($u) . ") ORDER BY id")),
    'modes' => array_map(fn($r) => ints($r, ['id']), $q("SELECT id,code,name FROM modes ORDER BY id")), 'roles' => array_map(fn($r) => ints($r, ['id']), $q("SELECT id,name,color FROM roles ORDER BY id")),
    'channels' => array_map(fn($r) => ints($r, ['id']), $q("SELECT id,name FROM voice_channels ORDER BY id")), 'vehicles' => array_map(fn($r) => ints($r, ['id']), $q("SELECT id,name FROM vehicles WHERE id IN (" . $in($v) . ") ORDER BY id")),
    'kind' => $k ? ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color']] : null]; }
// Sicherung vor der ersten endgültigen Stufe der Anonymisierung (anonDo, in derselben Transaktion vor jedem Schreiben). Die erste Sicherung bleibt.
// Schlägt sie fehl, bricht die Anonymisierung ab (wie beim gesicherten After Action Review: ohne Sicherung keine Anonymisierung).
function archSnap($inc) { global $db, $now; $id = (int)$inc['id'];
  if (!archOn($inc['kind_id']) || archInfo($id)) return;
  $d = archDir($id); if (!is_dir("$d/voice") && !@mkdir("$d/voice", 0775, true)) throw new RuntimeException('Einsatzarchiv: Ordner nicht anlegbar');
  $n = []; $voice = [];
  foreach (archTables() as $t) { $s = null; try { $s = $db->prepare("SELECT * FROM $t WHERE " . ($t === 'incidents' ? 'id' : 'incident_id') . "=? ORDER BY " . (DSAR_TABLES[$t][1] ?? 'id')); $s->execute([$id]); } catch (Throwable $e) { continue; }
    $g = gzopen("$d/$t.ndjson.gz", 'wb6'); if (!$g) throw new RuntimeException('Einsatzarchiv: Datei nicht schreibbar'); $c = 0;
    while ($r = $s->fetch()) { $r = dsarRow($t, $r); if (gzwrite($g, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n") === false) throw new RuntimeException('Einsatzarchiv: Datei nicht schreibbar'); $c++;
      if ($t === 'voice' && $r['file'] && ($p = voicePath($r)) && is_file($p)) { if (!@copy($p, "$d/voice/" . basename($r['file']))) throw new RuntimeException('Einsatzarchiv: Sprachaufnahme nicht kopierbar');
        $voice[] = ['id' => (int)$r['id'], 'file' => basename($r['file']), 'mime' => $r['mime'], 'rec_at' => (int)$r['rec_at']]; } }
    $s->closeCursor(); gzclose($g); $n[$t] = $c; }
  $info = ['created' => $now, 'version' => verInfo()['full'], 'tables' => $n, 'voice' => $voice, 'refs' => archRefs($inc)];
  if (@file_put_contents("$d/info.json", json_encode($info, JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('Einsatzarchiv: Datei nicht schreibbar'); // zuletzt: erst damit gilt die Sicherung
  alog('info', 'archive', 'Einsatzarchiv vor dem Anonymisieren gesichert', ['incident' => $id, 'rows' => array_sum($n), 'voice' => count($voice)]); }
function archPurge($id) { $d = archDir($id); if (!is_dir($d)) return; foreach (array_merge(glob("$d/voice/*") ?: [], glob("$d/*") ?: []) as $f) if (is_file($f)) @unlink($f); @rmdir("$d/voice"); @rmdir($d); }
// Bezeichnungen fürs anonyme Archiv: live wie anonCtx (dazu die Bezeichnungen des pseudonymisierten Replays), snap aus den gesicherten Tabellen und Namen
function archCtx($inc, $src) { $id = (int)$inc['id'];
  if ($src === 'snap') { $i = archInfo($id); $nm = []; foreach ($i['refs']['people'] ?? [] as $p) $nm[(int)$p['id']] = (string)$p['name'];
    $c = anonCtxOf(fn($t) => archSnapRows($id, $t), $nm); $inc = archSnapRows($id, 'incidents')[0] ?? $inc; }
  else $c = anonCtx($id);
  foreach ((array)json_decode((string)($inc['rp_anon'] ?? ''), true) as $p) if (isset($p['user_id'], $p['name'])) $c['u'][(int)$p['user_id']] = $c['u'][(int)$p['user_id']] ?? (string)$p['name'];
  return $c; }
// eine Zeile fürs Archiv: ohne Token; anonym (c) mit Bezeichnungen statt Konten und Namen, ohne Beschreibungen der Rettlinge und Antworten des Feedbacks
function archRow($t, $r, $c) { $r = dsarRow($t, $r); if (!$c) return $r;
  $who = fn($u) => $u === null ? null : ($c['u'][(int)$u] ?? 'Person'); $tx = fn($k, $kind = '') => array_key_exists($k, $r) ? anonText($r[$k], $c, $kind) : null;
  foreach (ARCH_UCOLS as $k) if (array_key_exists($k, $r) && $r[$k] !== null) $r[$k] = $who($r[$k]);
  switch ($t) {
  case 'incidents': $r['message'] = $tx('message'); break;
  case 'incident_log': $r['text'] = $tx('text', $r['kind'] ?? ''); if (array_key_exists('actor', $r)) $r['actor'] = $tx('actor'); break;
  case 'messages': foreach (['text', 'from_label', 'to_label'] as $k) if (array_key_exists($k, $r)) $r[$k] = $tx($k);
    if ($r['recipients'] !== null) $r['recipients'] = implode(', ', array_map($who, (array)json_decode($r['recipients'], true))); break;
  case 'voice': $r['transcript'] = $tx('transcript'); if (array_key_exists('from_label', $r)) $r['from_label'] = $tx('from_label'); $r['file'] = null; break;
  case 'voice_guests': $r['label'] = 'Gast ' . $r['id']; break;
  case 'voice_conf': $r['name'] = $r['user_id'] ?? ($r['guest_id'] ? 'Gast ' . $r['guest_id'] : 'Person'); break;
  case 'participants': if (array_key_exists('label', $r)) $r['label'] = $tx('label'); break;
  case 'rescuees': $r['name'] = $c['r'][(int)$r['id']] ?? $tx('name'); $r['descr'] = null; break;
  case 'externals': $r['name'] = $c['e'][(int)$r['id']] ?? $tx('name'); $r['descr'] = null; break;
  case 'pois': $r['name'] = $tx('name'); break;
  case 'fb_ans': $r['data'] = null; break;
  case 'fb_req': $r['note'] = null; if (array_key_exists('users', $r) && $r['users'] !== null) $r['users'] = implode(', ', array_map($who, (array)json_decode($r['users'], true))); break;
  case 'aar': $r['data'] = $tx('data'); break;
  case 'aar_img': $r['caption'] = $tx('caption'); break;
  case 'chk_defects': foreach (['note', 'fix_note'] as $k) if (array_key_exists($k, $r)) $r[$k] = $tx($k); break;
  case 'check_runs': if (array_key_exists('vals', $r)) $r['vals'] = $tx('vals'); break;
  case 'water_time': if (array_key_exists('src_txt', $r)) $r['src_txt'] = $tx('src_txt'); break;
  case 'hydro_note': $r['title'] = $tx('title'); $r['text'] = $tx('text'); break; }
  return $r; }
function archSrc($inc) { $s = (string)($GLOBALS['in']['src'] ?? $_GET['src'] ?? 'live'); if ($s === 'snap' && !archInfo($inc['id'])) fail('Für diesen Einsatz gibt es keine Sicherung vor dem Anonymisieren', 404); return $s === 'snap' ? 'snap' : 'live'; }
// anonym: live ab der ersten Stufe immer, sonst nach Wahl
function archAnon($inc, $src) { return $src === 'live' && anonAny($inc) || !empty($GLOBALS['in']['anon'] ?? $_GET['anon'] ?? null); }
function archInc() { global $in; $inc = incById($in['id'] ?? $_GET['id'] ?? 0); if ($inc['ended_at'] === null) fail('Nur beendete Einsätze lassen sich archivieren'); return $inc; }
function archAar($id) { global $db; $s = $db->prepare("SELECT status FROM aar WHERE incident_id=?"); $s->execute([(int)$id]); $a = $s->fetchColumn(); $s->closeCursor();
  $s = $db->prepare("SELECT pdf_at FROM aar_arch WHERE incident_id=?"); $s->execute([(int)$id]); $p = $s->fetchColumn(); $s->closeCursor();
  return ['status' => $a === false ? null : (int)$a, 'sealed' => $p !== false ? 1 : 0, 'pdf' => $p !== false && $p !== null ? 1 : 0]; }

// Routen: archive/info, archive/start, archive/table, archive/file (alle mit Recht archive)
// Die Fälle stehen wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function archRoute($route) { global $db, $in, $now;
 switch ($route) {
 default: return;
 case 'archive/info': need('archive'); // Auswahl im Dialog: Stand der Anonymisierung, Sicherung, After Action Review
  $inc = archInc(); $i = archInfo($inc['id']); $id = (int)$inc['id'];
  out(['id' => $id, 'forced' => anonAny($inc) ? 1 : 0, 'snap' => $i ? ['created' => (int)$i['created'], 'version' => $i['version'], 'voice' => count($i['voice'] ?? [])] : null,
    'voice' => count(array_filter(dsarQ("SELECT * FROM voice WHERE incident_id=? AND file IS NOT NULL", [$id]), fn($v) => ($p = voicePath($v)) && is_file($p))), 'aar' => archAar($id), 'auto' => archOn($inc['kind_id']) ? 1 : 0]);
 case 'archive/start': need('archive'); // id, src (live|snap), anon: Übersicht für den Export; steht im Applikationslog (ohne Inhalt)
  $inc = archInc(); $id = (int)$inc['id']; $src = archSrc($inc); $anon = archAnon($inc, $src); $i = $src === 'snap' ? archInfo($id) : null;
  $tb = []; foreach (archTables() as $t) $tb[] = ['t' => $t, 'label' => DSAR_TABLES[$t][0] ?? $t, 'n' => $i ? (int)($i['tables'][$t] ?? 0) : archCount($t, $id)];
  $voice = $anon ? [] : ($i ? $i['voice'] : array_values(array_map(fn($v) => ['id' => (int)$v['id'], 'mime' => $v['mime'], 'rec_at' => (int)$v['rec_at']], array_filter(dsarQ("SELECT * FROM voice WHERE incident_id=? AND file IS NOT NULL ORDER BY id", [$id]), fn($v) => ($p = voicePath($v)) && is_file($p)))));
  $aa = archAar($id);
  alog('info', 'archive', 'Einsatzarchiv exportiert', ['incident' => $id, 'src' => $src, 'anon' => $anon ? 1 : 0]);
  out(['meta' => dsarMeta(), 'src' => $src, 'anon' => $anon ? 1 : 0, 'snap_at' => $i ? (int)$i['created'] : null, 'snap_version' => $i['version'] ?? null, 'tables' => $tb,
    'refs' => $anon ? null : ($i ? $i['refs'] : archRefs($inc)), 'voice' => array_map(fn($v) => array_intersect_key($v, array_flip(['id', 'mime', 'rec_at'])), $voice), 'aar' => $aa, 'arch_pdf' => !$anon && $aa['pdf'] ? 1 : 0]);
 case 'archive/table': need('archive'); // id, src, anon, t, o: Zeilen einer Tabelle seitenweise (DSAR_PAGE Zeilen bzw. DSAR_BYTES Zeichen)
  $inc = archInc(); $id = (int)$inc['id']; $src = archSrc($inc); $t = (string)($in['t'] ?? ''); if (!in_array($t, archTables(), true)) fail('Unbekannte Tabelle');
  $o = max(0, (int)($in['o'] ?? 0)); $c = archAnon($inc, $src) ? archCtx($inc, $src) : null;
  $raw = $src === 'snap' ? archSnapRows($id, $t, $o, DSAR_PAGE) : archLive($t, $id, $o, DSAR_PAGE); $rows = []; $b = 0;
  foreach ($raw as $r) { $r = archRow($t, $r, $c); $rows[] = $r; $b += strlen((string)json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)); if ($b > DSAR_BYTES) break; }
  $tot = $src === 'snap' ? (int)(archInfo($id)['tables'][$t] ?? 0) : archCount($t, $id); $e = $o + count($rows);
  out(['rows' => $rows, 'next' => $rows && $e < $tot ? $e : null]);
 case 'archive/file': need('archive'); // Datei (kein JSON): kind voice = Durchsage (id) aus dem aktuellen Stand oder der Sicherung, arch = gesichertes PDF des After Action Review; nie im anonymen Archiv
  $inc = archInc(); $id = (int)$inc['id']; $src = archSrc($inc); if (archAnon($inc, $src)) fail('Im anonymen Archiv gibt es keine Dateien mit Namen oder Stimmen', 403);
  $k = (string)($_GET['kind'] ?? ''); $f = (int)($_GET['f'] ?? 0);
  if ($k === 'voice') {
    if ($src === 'snap') { $v = null; foreach (archInfo($id)['voice'] as $x) if ((int)$x['id'] === $f) $v = $x; $p = $v ? archDir($id) . '/voice/' . basename($v['file']) : null; }
    else { $v = dsarQ("SELECT * FROM voice WHERE id=? AND incident_id=?", [$f, $id])[0] ?? null; $p = $v ? voicePath($v) : null; }
    if (!$v || !$p || !is_file($p)) fail('Die Aufnahme gibt es nicht mehr', 404);
    header('Content-Type: ' . ($v['mime'] ?: 'application/octet-stream')); header('Content-Length: ' . filesize($p)); readfile($p); exit; }
  if ($k === 'arch') { $a = dsarQ("SELECT pdf_parts FROM aar_arch WHERE incident_id=? AND pdf_at IS NOT NULL", [$id])[0] ?? null; if (!$a) fail('Kein gesichertes PDF', 404);
    header('Content-Type: application/pdf'); $s = $db->prepare("SELECT data FROM aar_arch_part WHERE incident_id=? AND n=?");
    for ($n = 0; $n < (int)$a['pdf_parts']; $n++) { $s->execute([$id, $n]); echo base64_decode((string)$s->fetchColumn()); $s->closeCursor(); } exit; }
  fail('Unbekannte Datei');
 }
 fail('Unbekannte Route', 404);
}
