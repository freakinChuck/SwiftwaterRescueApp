<?php
/* ---------- Checklisten für Material und Fahrzeuge (Issue #248) ----------
 Eingebunden von index.php nach der Wasserzeit (mit Tabellen, deshalb nach dem Schema). Funktion «check» in FEATURES (je Einsatztyp), Recht «checks» für die Vorlagen und die Mängel.
 Vorlagen (checklists): Name, Punkte mit Text und Art (CHK_ITEM: Häkchen, Zahl, Text), gültig für Einsatztypen (kinds, NULL = alle), für alle Einsatzkräfte, Spezialrollen oder
 Fahrzeugarten (tgt, roles, vkinds) und zu einem Zeitpunkt (phase, CHK_PHASES): beim Annehmen, vor der Abfahrt, nach Einsatzende oder periodisch ohne Einsatz (nur Fahrzeuge, every_d Tage,
 zuständig grps = Einsatzgruppen, NULL = alle mit dem Recht checks). Ausgefüllt wird eine Kopie (check_runs: Punkte zum Zeitpunkt des Beginns, Werte vals {Punkt-ID: {v, at}}):
 je Person (alle, Spezialrolle) bzw. je Fahrzeug (gemeinsam für alle Teilnehmenden) und Einsatz; periodisch je Fahrzeug ohne Einsatz, nach dem Erledigen beginnt die nächste Frist.
 Im Einsatz Karte «Checklisten» im Register «Einsatz» (chkState in incident/state, Route incident/check, speichert jede Änderung sofort). Listen «nach Einsatzende» und fällige periodische
 erscheinen ohne Einsatz im Menü (chk_open) und unter «Meine Einsätze» (my/checks, my/check), bis sie erledigt sind (höchstens CHK_END_DAYS nach dem Einsatzende).
 Mängel (chk_defects) mit Bemerkung je Punkt, optional «einsatzrelevant» (rel): nur diese erscheinen im Einsatz beim Fahrzeug (vehState), alle in der Verwaltung → Einsatz → «Mängel»
 (checks/defects, defect/save, defect/fix), Fahrzeug dort optional «nicht einsatzbereit» (vehicles.unready, vehicle/ready). Log (Art check) und After Action Review (chkDoc). */

foreach ([
  // items = Punkte [{id, t, k}]; kinds/roles/vkinds/grps JSON-Listen von IDs (NULL = alle bzw. keine Einschränkung); every_d nur periodisch
  "CREATE TABLE IF NOT EXISTS checklists(id $ai, name $tx, descr TEXT NULL, items TEXT, kinds TEXT NULL, tgt $tx, roles TEXT NULL, vkinds TEXT NULL, phase $tx, every_d INT NULL, grps TEXT NULL,
    created BIGINT, sort INT DEFAULT 0, active INT DEFAULT 1)",
  // incident_id NULL = periodisch; user_id NULL = gemeinsam (Fahrzeug); name/items = Stand der Vorlage beim Beginn; vals {Punkt-ID: {v, at}}
  "CREATE TABLE IF NOT EXISTS check_runs(id $ai, list_id INT, incident_id INT NULL, veh_id INT NULL, user_id INT NULL, name $tx, items TEXT, vals TEXT, created BIGINT, created_by INT NULL,
    updated BIGINT NULL, done_at BIGINT NULL, done_by INT NULL)",
  // veh_id NULL = Material ohne Fahrzeug; run_id/item_id = Punkt der Checkliste (NULL = in der Verwaltung erfasst); rel = einsatzrelevant
  "CREATE TABLE IF NOT EXISTS chk_defects(id $ai, veh_id INT NULL, run_id INT NULL, item_id INT NULL, incident_id INT NULL, list_name TEXT NULL, item TEXT NULL, note TEXT, rel INT DEFAULT 0,
    created BIGINT, created_by INT NULL, fixed_at BIGINT NULL, fixed_by INT NULL, fix_note TEXT NULL)",
] as $s) $db->exec($s);
try { $db->exec("CREATE INDEX check_runs_inc ON check_runs(incident_id,list_id)"); } catch (Throwable $e) {}
try { $db->exec("CREATE INDEX check_runs_veh ON check_runs(veh_id,list_id)"); } catch (Throwable $e) {}
foreach (['unready INT DEFAULT 0', 'unready_note TEXT NULL', 'unready_at BIGINT NULL'] as $c) { try { $db->exec("ALTER TABLE vehicles ADD COLUMN $c"); } catch (Throwable $e) {} }

// Zeitpunkt: Schlüssel => [Bezeichnung, Erklärung]
const CHK_PHASES = ['accept' => ['Beim Annehmen', 'Im Einsatz, gleich nach dem Annehmen (z. B. persönliche Ausrüstung)'], 'depart' => ['Vor der Abfahrt', 'Im Einsatz, bevor das Fahrzeug losfährt'],
  'end' => ['Nach Einsatzende', 'Retablieren, Reinigung, defektes Material; erscheint nach dem Einsatz im Menü, bis sie erledigt ist'], 'period' => ['Periodisch', 'Kontrolle ohne Einsatz je Fahrzeug, z. B. monatlich; Fälligkeit im Kalender']];
const CHK_ITEM = ['chk' => 'Häkchen', 'num' => 'Zahl', 'txt' => 'Text'];
const CHK_TGT = ['all' => 'Alle Einsatzkräfte (je Person)', 'role' => 'Spezialrollen (je Person)', 'veh' => 'Fahrzeugarten (je Fahrzeug, gemeinsam)'];
const CHK_END_DAYS = 30; // Listen «nach Einsatzende» so lange nach dem Einsatz im Menü
const CHK_ITEMS_MAX = 100;

function chkJ($v) { $a = json_decode((string)$v, true); return is_array($a) ? $a : null; }
function chkRow($l) { $l = ints($l, ['id', 'every_d', 'created', 'sort', 'active']); $l['items'] = chkJ($l['items']) ?? [];
  foreach (['kinds', 'roles', 'vkinds', 'grps'] as $k) $l[$k] = $l[$k] === null ? null : idsIn(chkJ($l[$k]) ?? []); return $l; }
function chkLists($all = false) { global $db; return array_map('chkRow', $db->query("SELECT * FROM checklists" . ($all ? '' : ' WHERE active=1') . " ORDER BY " . SORT_ORDER)->fetchAll()); }
function chkList($id) { global $db; $s = $db->prepare("SELECT * FROM checklists WHERE id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ? chkRow($r) : fail('Checkliste nicht gefunden', 404); }
function chkOn() { return (bool)array_filter(featuresAll(), fn($f) => $f['check']); }
function chkKindOk($l, $inc) { return $l['kinds'] === null || in_array((int)kindOf($inc)['id'], $l['kinds'], true); }
// Vorlage prüfen (check/save); bestehende Punkte behalten ihre ID, neue erhalten die nächste
function chkIn($in, $old) { $s = fn($v, $n) => mb_substr(trim((string)$v), 0, $n);
  $name = $s($in['name'] ?? '', 120); if ($name === '') fail('Name fehlt');
  $phase = (string)($in['phase'] ?? ''); if (!isset(CHK_PHASES[$phase])) fail('Unbekannter Zeitpunkt');
  $tgt = (string)($in['tgt'] ?? 'all'); if (!isset(CHK_TGT[$tgt])) fail('Unbekannt, für wen die Liste gilt');
  if ($phase === 'period' && $tgt !== 'veh') fail('Periodische Kontrollen gibt es nur für Fahrzeuge');
  $max = 0; foreach ($old ? $old['items'] : [] as $x) $max = max($max, (int)$x['id']);
  $items = []; $seen = [];
  foreach (array_slice((array)($in['items'] ?? []), 0, CHK_ITEMS_MAX) as $x) { if (!is_array($x)) continue; $t = $s($x['t'] ?? '', 200); if ($t === '') continue;
    $k = isset(CHK_ITEM[$x['k'] ?? '']) ? $x['k'] : 'chk'; $id = (int)($x['id'] ?? 0); if ($id <= 0 || $id > $max || isset($seen[$id])) $id = ++$max; $seen[$id] = 1;
    $items[] = ['id' => $id, 't' => $t, 'k' => $k] + (($h = $s($x['h'] ?? '', 200)) !== '' ? ['h' => $h] : []); }
  if (!$items) fail('Mindestens ein Punkt nötig');
  $ids = fn($k) => isset($in[$k]) && is_array($in[$k]) ? idsIn($in[$k]) : null;
  $roles = $tgt === 'role' ? $ids('roles') : null; if ($tgt === 'role' && !$roles) fail('Mindestens eine Spezialrolle wählen');
  $vk = $tgt === 'veh' ? $ids('vkinds') : null; if ($tgt === 'veh' && !$vk) fail('Mindestens eine Fahrzeugart wählen');
  $every = $phase === 'period' ? max(1, min(730, (int)($in['every_d'] ?? 30))) : null;
  $kinds = $phase === 'period' ? null : $ids('kinds'); if ($kinds === []) $kinds = null;
  $grps = $phase === 'period' ? $ids('grps') : null; if ($grps === []) $grps = null;
  $j = fn($v) => $v === null ? null : json_encode(array_values($v));
  return ['name' => $name, 'descr' => $s($in['descr'] ?? '', 1000) ?: null, 'items' => json_encode($items, JSON_UNESCAPED_UNICODE), 'kinds' => $j($kinds), 'tgt' => $tgt, 'roles' => $j($roles), 'vkinds' => $j($vk),
    'phase' => $phase, 'every_d' => $every, 'grps' => $j($grps), 'active' => array_key_exists('active', $in) ? (int)!empty($in['active']) : 1]; }

// aktive Fahrzeuge, für die eine Fahrzeugliste gilt
function chkVehs($l) { if ($l['tgt'] !== 'veh') return []; return array_values(array_filter(vehById(), fn($v) => $v['active'] && in_array($v['kind_id'], $l['vkinds'] ?? [], true))); }
function chkVehName($vid) { if ($vid === null) return null; $v = vehById(true)[(int)$vid] ?? null; return $v ? $v['name'] : 'Fahrzeug'; }
// gilt eine Personenliste (alle, Spezialrolle) für diese Teilnahme
function chkForPart($l, $p) { if (!$p) return false; return $l['tgt'] === 'all' || ($l['tgt'] === 'role' && $p['role_id'] !== null && in_array((int)$p['role_id'], $l['roles'] ?? [], true)); }
// zuständig für periodische Kontrollen: Mitglied einer der Einsatzgruppen, ohne Gruppen alle mit dem Recht checks
function chkResp($l) { global $uid; return $l['grps'] === null ? can('checks') : (bool)array_intersect(userGrps($uid), $l['grps']); }
function chkName($u) { global $db; if ($u === null) return null; $s = $db->prepare("SELECT name FROM users WHERE id=?"); $s->execute([(int)$u]); $v = $s->fetchColumn(); $s->closeCursor(); return $v ?: '?'; }

// Durchgang suchen: im Einsatz je Liste und Person bzw. Fahrzeug, periodisch der offene je Liste und Fahrzeug
function chkRunFind($lid, $iid, $vid, $u) { global $db; $w = ['list_id=?']; $a = [(int)$lid];
  foreach (['incident_id' => $iid, 'veh_id' => $vid, 'user_id' => $u] as $k => $v) { if ($v === null) $w[] = "$k IS NULL"; else { $w[] = "$k=?"; $a[] = (int)$v; } }
  if ($iid === null) $w[] = 'done_at IS NULL';
  $s = $db->prepare("SELECT * FROM check_runs WHERE " . implode(' AND ', $w) . " ORDER BY id DESC LIMIT 1"); $s->execute($a); $r = $s->fetch(); $s->closeCursor(); return $r ?: null; }
function chkRunGet($id) { global $db; $s = $db->prepare("SELECT * FROM check_runs WHERE id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: fail('Checkliste nicht gefunden', 404); }
function chkDefectsOf($runId) { global $db; if (!$runId) return []; $s = $db->prepare("SELECT id,item_id,note,rel,fixed_at,created_by FROM chk_defects WHERE run_id=? ORDER BY id"); $s->execute([(int)$runId]);
  return array_map(fn($d) => ints($d, ['id', 'item_id', 'rel', 'fixed_at', 'created_by']), $s->fetchAll()); }
// beantwortet: Häkchen gesetzt, Zahl oder Text eingetragen, oder ein Mangel gemeldet
function chkCount($items, $vals, $defs) { $n = 0; $dm = array_flip(array_map(fn($d) => (int)$d['item_id'], $defs));
  foreach ($items as $x) { $v = $vals[(string)$x['id']]['v'] ?? null; if (($v !== null && $v !== '' && $v !== false) || isset($dm[(int)$x['id']])) $n++; } return $n; }
// Eintrag für die Geräte: Vorlage $l, Durchgang $run (oder null = noch nicht begonnen), Fahrzeug, Kontext (Einsatz bzw. Fälligkeit)
function chkEntry($l, $run, $vid, $extra = []) { $items = $run ? (chkJ($run['items']) ?? []) : $l['items']; $vals = $run ? (chkJ($run['vals']) ?? []) : []; $defs = $run ? chkDefectsOf($run['id']) : [];
  return ['key' => $l['id'] . ':' . ($vid ?? 0) . ':' . ($extra['inc_id'] ?? 0), 'list_id' => $l['id'], 'veh_id' => $vid, 'veh' => chkVehName($vid), 'name' => $run ? $run['name'] : $l['name'], 'descr' => $l['descr'], 'phase' => $l['phase'],
    'phase_name' => CHK_PHASES[$l['phase']][0], 'items' => $items, 'vals' => (object)array_map(fn($x) => $x['v'], $vals), 'defects' => $defs, 'run_id' => $run ? (int)$run['id'] : null,
    'n' => chkCount($items, $vals, $defs), 'total' => count($items), 'done_at' => $run && $run['done_at'] !== null ? (int)$run['done_at'] : null, 'done_by' => $run && $run['done_by'] !== null ? chkName($run['done_by']) : null] + $extra; }

// incident/state: Listen der eigenen Person (alle, Spezialrolle) und der Fahrzeuge (das eigene, schon begonnene), weitere Fahrzeuge zum Öffnen (more)
function chkState($inc) { global $db, $uid; $id = (int)$inc['id']; $p = part($id); $joined = $p && $p['mode'] !== 'declined' && $p['left_at'] === null;
  if (!$joined && !canManage($inc)) return null;
  $ls = array_values(array_filter(chkLists(), fn($l) => $l['phase'] !== 'period' && chkKindOk($l, $inc))); if (!$ls) return ['list' => [], 'more' => []];
  $s = $db->prepare("SELECT * FROM check_runs WHERE incident_id=?"); $s->execute([$id]); $runs = $s->fetchAll();
  $find = function ($lid, $vid, $u) use ($runs) { foreach ($runs as $r) if ((int)$r['list_id'] === $lid && ($r['veh_id'] === null ? null : (int)$r['veh_id']) === $vid && ($r['user_id'] === null ? null : (int)$r['user_id']) === $u) return $r; return null; };
  $used = array_map('intval', array_filter(array_column($runs, 'veh_id'), fn($v) => $v !== null)); if ($joined && $p['veh_id'] !== null) $used[] = (int)$p['veh_id'];
  $out = []; $more = [];
  foreach ($ls as $l) {
    if ($l['tgt'] !== 'veh') { if ($joined && chkForPart($l, $p)) $out[] = chkEntry($l, $find($l['id'], null, $uid), null); continue; }
    foreach (chkVehs($l) as $v) { if (in_array($v['id'], $used, true)) $out[] = chkEntry($l, $find($l['id'], $v['id'], null), $v['id']);
      elseif ($joined) { $more[$v['id']] ??= ['veh_id' => $v['id'], 'name' => $v['name'], 'lists' => []]; $more[$v['id']]['lists'][] = ['id' => $l['id'], 'name' => $l['name'], 'phase_name' => CHK_PHASES[$l['phase']][0]]; } } }
  return ['list' => $out, 'more' => array_values($more), 'can' => $joined ? 1 : 0]; }

// nächste Fälligkeit einer periodischen Kontrolle je Fahrzeug: letzte erledigte plus every_d Tage, noch nie = ab dem Anlegen der Vorlage
function chkDue($l, $vid) { global $db; $s = $db->prepare("SELECT MAX(done_at) FROM check_runs WHERE list_id=? AND veh_id=? AND incident_id IS NULL AND done_at IS NOT NULL"); $s->execute([$l['id'], (int)$vid]);
  $last = $s->fetchColumn(); $s->closeCursor(); return [$last ? (int)$last + 86400 * (int)$l['every_d'] : (int)$l['created'], $last ? (int)$last : null]; }
// offen ohne Einsatz: Listen «nach Einsatzende» eigener Einsätze und fällige periodische Kontrollen, für die ich zuständig bin
function chkMine() { global $db, $uid, $now; if (!chkOn()) return []; $ls = chkLists(); if (!$ls) return []; $out = [];
  $end = array_values(array_filter($ls, fn($l) => $l['phase'] === 'end'));
  if ($end) { $s = $db->prepare("SELECT i.*,p.role_id p_role,p.veh_id p_veh FROM incidents i JOIN participants p ON p.incident_id=i.id AND p.user_id=? AND p.mode<>'declined' WHERE i.ended_at IS NOT NULL AND i.ended_at>? ORDER BY i.ended_at DESC");
    $s->execute([$uid, $now - CHK_END_DAYS * 86400]);
    foreach ($s->fetchAll() as $i) { if (!feature($i, 'check')) continue; $iid = (int)$i['id']; $pp = ['role_id' => $i['p_role']];
      $q = $db->prepare("SELECT DISTINCT veh_id FROM check_runs WHERE incident_id=? AND veh_id IS NOT NULL"); $q->execute([$iid]); $vs = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); if ($i['p_veh'] !== null) $vs[] = (int)$i['p_veh'];
      $ctx = ['inc_id' => $iid, 'inc' => ['id' => $iid, 'message' => (int)$i['txt_anon'] ? '' : $i['message'], 'kind_name' => kindOf($i)['name'], 'kind_color' => kindOf($i)['color'], 'alarm_at' => (int)$i['alarm_at'], 'ended_at' => (int)$i['ended_at']]];
      foreach ($end as $l) { if (!chkKindOk($l, $i) || $l['created'] > (int)$i['ended_at']) continue;
        if ($l['tgt'] !== 'veh') { if (!chkForPart($l, $pp)) continue; $r = chkRunFind($l['id'], $iid, null, $uid); if (!$r || $r['done_at'] === null) $out[] = chkEntry($l, $r, null, $ctx); continue; }
        foreach (chkVehs($l) as $v) { if (!in_array($v['id'], $vs, true)) continue; $r = chkRunFind($l['id'], $iid, $v['id'], null); if (!$r || $r['done_at'] === null) $out[] = chkEntry($l, $r, $v['id'], $ctx); } } } }
  foreach ($ls as $l) { if ($l['phase'] !== 'period' || !chkResp($l)) continue;
    foreach (chkVehs($l) as $v) { [$due, $last] = chkDue($l, $v['id']); if ($due > $now) continue; $out[] = chkEntry($l, chkRunFind($l['id'], null, $v['id'], null), $v['id'], ['inc_id' => null, 'due_at' => $due, 'last_at' => $last]); } }
  return $out; }
// Kalender: Fälligkeiten der periodischen Kontrollen im Zeitraum (zuständig), Wiederholungen mit every_d
function chkCal($f, $t) { global $now; if (!chkOn()) return []; $o = [];
  foreach (chkLists() as $l) { if ($l['phase'] !== 'period' || !chkResp($l)) continue;
    foreach (chkVehs($l) as $v) { [$d] = chkDue($l, $v['id']); $st = 86400 * max(1, (int)$l['every_d']); if ($d < $f) $d = $d < $now && $f <= $now ? $now : $d + (int)ceil(($f - $d) / $st) * $st; // überfällig = heute
      for ($i = 0; $d < $t && $i < 200; $i++, $d += $st) if ($d >= $f) $o[] = ['name' => $l['name'], 'veh' => $v['name'], 'at' => $d, 'over' => $i === 0 && $d <= $now ? 1 : 0]; } }
  usort($o, fn($a, $b) => $a['at'] <=> $b['at']); return $o; }

// Fahrzeuge im Einsatz (vehState): nicht einsatzbereit und einsatzrelevante offene Mängel (Feedback zu #248: übrige nur in der Detailansicht der Verwaltung)
function chkVehFlags() { global $db; static $o = null; if ($o !== null) return $o; $o = [];
  try { foreach ($db->query("SELECT id,unready,unready_note FROM vehicles WHERE COALESCE(unready,0)=1")->fetchAll() as $v) $o[(int)$v['id']]['unready'] = $v['unready_note'] ?: ''; } catch (Throwable $e) {}
  foreach ($db->query("SELECT veh_id,item,note FROM chk_defects WHERE fixed_at IS NULL AND rel=1 AND veh_id IS NOT NULL ORDER BY id")->fetchAll() as $d) $o[(int)$d['veh_id']]['def'][] = trim(($d['item'] ? $d['item'] . ': ' : '') . $d['note']);
  return $o; }

// After Action Review (aarDoc): Checklisten und Mängel des Einsatzes, Namen wie die Einsatzkräfte ($c = anonCtx)
function chkDoc($id, $c) { global $db; $nm = fn($u) => $u === null ? null : ($c ? ($c['u'][(int)$u] ?? 'Einsatzkraft') : chkName($u));
  $s = $db->prepare("SELECT * FROM check_runs WHERE incident_id=? ORDER BY id"); $s->execute([(int)$id]); $runs = [];
  foreach ($s->fetchAll() as $r) { $items = chkJ($r['items']) ?? []; $defs = chkDefectsOf($r['id']);
    $runs[] = ['name' => $r['name'], 'veh' => chkVehName($r['veh_id'] === null ? null : (int)$r['veh_id']), 'who' => $r['user_id'] === null ? null : $nm($r['user_id']), 'n' => chkCount($items, chkJ($r['vals']) ?? [], $defs), 'total' => count($items),
      'done_at' => $r['done_at'] === null ? null : (int)$r['done_at'], 'done_by' => $nm($r['done_by'])]; }
  $s = $db->prepare("SELECT * FROM chk_defects WHERE incident_id=? ORDER BY id"); $s->execute([(int)$id]);
  $defs = array_map(fn($d) => ['veh' => chkVehName($d['veh_id'] === null ? null : (int)$d['veh_id']), 'list' => $d['list_name'], 'item' => $d['item'], 'note' => $c ? anonText($d['note'], $c) : $d['note'], 'rel' => (int)$d['rel'],
    'at' => (int)$d['created'], 'by' => $nm($d['created_by']), 'fixed_at' => $d['fixed_at'] === null ? null : (int)$d['fixed_at']], $s->fetchAll());
  return ['runs' => $runs, 'defects' => $defs]; }

// Wert eines Punkts prüfen: Häkchen 0/1, Zahl, Text; null = leer
function chkVal($k, $v) { if ($v === null || $v === '' || $v === false) return null;
  if ($k === 'chk') return empty($v) ? null : true;
  if ($k === 'num') { if (!is_numeric($v)) fail('Bitte eine Zahl eingeben'); return round((float)$v, 3); }
  $v = mb_substr(trim((string)$v), 0, 500); return $v === '' ? null : $v; }
// Änderung an einem Durchgang ($ctx: inc = Einsatz oder null, l = Vorlage, vid, u = Person oder null, run = bestehender oder null). Antwort: der Eintrag
function chkSet($ctx, $in, $extra = []) { global $db, $uid, $now; $l = $ctx['l']; $inc = $ctx['inc']; $run = $ctx['run']; $iid = $inc ? (int)$inc['id'] : null; $vid = $ctx['vid'];
  $where = $vid !== null ? ' für «' . chkVehName($vid) . '»' : '';
  if (!$run) { if (!empty($in['done']) === false && !isset($in['item']) && !isset($in['defect'])) return chkEntry($l, null, $vid, $extra);
    $db->prepare("INSERT INTO check_runs(list_id,incident_id,veh_id,user_id,name,items,vals,created,created_by,updated) VALUES(?,?,?,?,?,?,?,?,?,?)")
      ->execute([$l['id'], $iid, $vid, $ctx['u'], $l['name'], json_encode($l['items'], JSON_UNESCAPED_UNICODE), '{}', $now, $uid, $now]);
    $run = chkRunGet($db->lastInsertId()); }
  $items = chkJ($run['items']) ?? []; $byId = array_column($items, null, 'id');
  if (array_key_exists('done', $in)) { // erledigt bzw. wieder öffnen (periodisch: erledigt beginnt die nächste Frist)
    if (!empty($in['done'])) { if ($run['done_at'] === null) { $db->prepare("UPDATE check_runs SET done_at=?,done_by=?,updated=? WHERE id=?")->execute([$now, $uid, $now, $run['id']]);
        $nd = count(array_filter(chkDefectsOf($run['id']), fn($d) => $d['fixed_at'] === null));
        if ($iid) logev($iid, $uid, 'check', 'hat die Checkliste «' . $run['name'] . '»' . $where . ' erledigt' . ($nd ? " ($nd " . ($nd === 1 ? 'Mangel' : 'Mängel') . ')' : '')); } }
    else { if ($iid === null) fail('Eine erledigte periodische Kontrolle lässt sich nicht wieder öffnen; die nächste beginnt mit der Fälligkeit');
      $db->prepare("UPDATE check_runs SET done_at=NULL,done_by=NULL,updated=? WHERE id=?")->execute([$now, $run['id']]); if ($iid) logev($iid, $uid, 'check', 'öffnet die Checkliste «' . $run['name'] . '»' . $where . ' wieder'); }
  } elseif ($run['done_at'] !== null) fail('Die Checkliste ist erledigt. Zum Ändern zuerst «Wieder öffnen».');
  elseif (isset($in['item'])) { $x = $byId[(int)$in['item']] ?? fail('Punkt nicht gefunden', 404); $v = chkVal($x['k'], $in['v'] ?? null);
    $vals = chkJ($run['vals']) ?? []; if ($v === null) unset($vals[(string)$x['id']]); else $vals[(string)$x['id']] = ['v' => $v, 'at' => $now];
    $db->prepare("UPDATE check_runs SET vals=?,updated=? WHERE id=?")->execute([json_encode((object)$vals, JSON_UNESCAPED_UNICODE), $now, $run['id']]); }
  elseif (isset($in['defect']) && is_array($in['defect'])) { $d = $in['defect']; $x = $byId[(int)($d['item'] ?? 0)] ?? fail('Punkt nicht gefunden', 404);
    $note = mb_substr(trim((string)($d['note'] ?? '')), 0, 1000); if ($note === '') fail('Bitte den Mangel beschreiben'); $rel = $vid !== null && !empty($d['rel']) ? 1 : 0;
    $db->prepare("INSERT INTO chk_defects(veh_id,run_id,item_id,incident_id,list_name,item,note,rel,created,created_by) VALUES(?,?,?,?,?,?,?,?,?,?)")->execute([$vid, $run['id'], $x['id'], $iid, $run['name'], $x['t'], $note, $rel, $now, $uid]);
    if ($iid) logev($iid, $uid, 'check', 'meldet einen Mangel' . ($vid !== null ? ' an «' . chkVehName($vid) . '»' : '') . ' (' . $x['t'] . '): ' . $note . ($rel ? ' – einsatzrelevant' : ''));
    alog('info', 'cfg', 'Mangel gemeldet', ['veh' => $vid, 'rel' => $rel]); }
  elseif (isset($in['undefect'])) { $s = $db->prepare("SELECT * FROM chk_defects WHERE id=? AND run_id=?"); $s->execute([(int)$in['undefect'], $run['id']]); $d = $s->fetch(); $s->closeCursor(); if (!$d) fail('Mangel nicht gefunden', 404);
    if ($d['fixed_at'] !== null) fail('Der Mangel ist bereits behoben'); if ((int)$d['created_by'] !== $uid && !can('checks') && !($inc && canManage($inc))) fail('Nur wer den Mangel gemeldet hat, kann ihn zurückziehen', 403);
    $db->prepare("DELETE FROM chk_defects WHERE id=?")->execute([(int)$d['id']]); if ($iid) logev($iid, $uid, 'check', 'zieht den Mangel' . $where . ' zurück (' . $d['item'] . ')'); }
  return chkEntry($l, chkRunGet($run['id']), $vid, $extra); }

// Verwaltung → Einsatz → «Mängel»: je Fahrzeug offene und kürzlich behobene Mängel, Stand der periodischen Kontrollen
function chkDefectsAdm() { global $db, $now; $o = []; $ls = array_values(array_filter(chkLists(), fn($l) => $l['phase'] === 'period'));
  $rows = $db->query("SELECT d.*,u.name by_name,f.name fix_name,i.message inc_msg,i.txt_anon FROM chk_defects d LEFT JOIN users u ON u.id=d.created_by LEFT JOIN users f ON f.id=d.fixed_by LEFT JOIN incidents i ON i.id=d.incident_id
    WHERE d.fixed_at IS NULL OR d.fixed_at>" . (int)($now - 90 * 86400) . " ORDER BY d.created DESC")->fetchAll();
  $defs = []; foreach ($rows as $d) $defs[$d['veh_id'] === null ? 0 : (int)$d['veh_id']][] = ints($d, ['id', 'veh_id', 'run_id', 'item_id', 'incident_id', 'rel', 'created', 'created_by', 'fixed_at', 'fixed_by']) + ['inc_msg' => (int)$d['txt_anon'] ? '' : $d['inc_msg']];
  foreach ($defs as &$l) foreach ($l as &$d) unset($d['txt_anon']); unset($l, $d);
  foreach (vehAll() as $v) { $per = [];
    foreach ($ls as $l) if (in_array($v['kind_id'], $l['vkinds'] ?? [], true)) { [$due, $last] = chkDue($l, $v['id']); $per[] = ['list_id' => $l['id'], 'name' => $l['name'], 'every_d' => $l['every_d'], 'last_at' => $last, 'due_at' => $due, 'over' => $due <= $now ? 1 : 0, 'active' => $v['active']]; }
    $o[] = ['id' => $v['id'], 'name' => $v['name'], 'kind_id' => $v['kind_id'], 'abbr' => $v['abbr'], 'color' => $v['color'], 'active' => $v['active'], 'unready' => (int)($v['unready'] ?? 0), 'unready_note' => $v['unready_note'] ?? null,
      'unready_at' => isset($v['unready_at']) && $v['unready_at'] !== null ? (int)$v['unready_at'] : null, 'defects' => $defs[$v['id']] ?? [], 'periodic' => $per]; }
  return ['vehicles' => $o, 'other' => $defs[0] ?? [], 'kinds' => vehKinds()]; }

// Routen (aufgerufen vor dem switch, beendet die Anfrage bei eigenen Routen)
function chkRoute($route) { global $db, $in, $uid, $now;
  switch ($route) {
  case 'checks/cfg': need('checks'); // Vorlagen mit Auswahllisten
    $s = $db->query("SELECT list_id, COUNT(*) n FROM check_runs GROUP BY list_id"); $used = []; foreach ($s->fetchAll() as $r) $used[(int)$r['list_id']] = (int)$r['n'];
    out(['lists' => array_map(fn($l) => $l + ['runs' => $used[$l['id']] ?? 0], chkLists(true)), 'phases' => CHK_PHASES, 'types' => CHK_ITEM, 'tgts' => CHK_TGT,
      'kinds' => array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color'], 'sec' => (int)$k['sec'], 'on' => features($k['id'])['check']], kindsActive())),
      'roles' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'sec' => (int)$r['sec']], $db->query("SELECT id,name,sec FROM roles WHERE active=1 ORDER BY name")->fetchAll()), 'cats' => SEC_CATS, // sec = Kategorie (Issue #164): Rollen im Dialog nach den gewählten Einsatztypen gefiltert und gruppiert
      'vkinds' => array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'sym' => $k['sym']], vehKinds(false)),
      'groups' => array_map(fn($g) => ['id' => (int)$g['id'], 'name' => $g['name']], $db->query("SELECT id,name FROM inc_groups WHERE active=1 ORDER BY name")->fetchAll()), 'feat' => chkOn() ? 1 : 0]);
  case 'check/save': need('checks'); $id = (int)($in['id'] ?? 0); $old = $id ? chkList($id) : null; $r = chkIn($in, $old);
    if ($old) { $db->prepare("UPDATE checklists SET name=?,descr=?,items=?,kinds=?,tgt=?,roles=?,vkinds=?,phase=?,every_d=?,grps=?,active=? WHERE id=?")->execute([...array_values($r), $id]); }
    else { $mx = (int)$db->query("SELECT COALESCE(MAX(sort),0) FROM checklists")->fetchColumn();
      $db->prepare("INSERT INTO checklists(name,descr,items,kinds,tgt,roles,vkinds,phase,every_d,grps,active,created,sort) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([...array_values($r), $now, $mx + 1]); $id = (int)$db->lastInsertId(); }
    alog('info', 'cfg', $old ? 'Checkliste geändert' : 'Checkliste angelegt', ['id' => $id]); out(['ok' => true, 'id' => $id]);
  case 'check/move': need('checks'); sortMove('checklists', "SELECT id FROM checklists ORDER BY " . SORT_ORDER, [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
  case 'check/remove': need('checks'); $l = chkList($in['id'] ?? 0); // mit Durchgängen nur deaktivieren, damit Log, Auswertung und Mängel stimmen
    $s = $db->prepare("SELECT COUNT(*) FROM check_runs WHERE list_id=?"); $s->execute([$l['id']]); $n = (int)$s->fetchColumn(); $s->closeCursor();
    if ($n) { $db->prepare("UPDATE checklists SET active=0 WHERE id=?")->execute([$l['id']]); out(['ok' => true, 'off' => 1]); }
    $db->prepare("DELETE FROM checklists WHERE id=?")->execute([$l['id']]); alog('info', 'cfg', 'Checkliste entfernt', ['id' => $l['id']]); out(['ok' => true]);
  case 'checks/defects': need('checks'); out(chkDefectsAdm());
  case 'defect/save': need('checks'); // in der Verwaltung erfassen (veh_id, note, rel) bzw. ändern (id, note, rel)
    $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 1000); if ($note === '') fail('Bitte den Mangel beschreiben'); $rel = !empty($in['rel']) ? 1 : 0;
    if ($id = (int)($in['id'] ?? 0)) { $db->prepare("UPDATE chk_defects SET note=?,rel=? WHERE id=?")->execute([$note, $rel, $id]); out(['ok' => true]); }
    $vid = ($in['veh_id'] ?? null) ? (int)$in['veh_id'] : null; if ($vid !== null && !isset(vehById()[$vid])) fail('Fahrzeug nicht gefunden', 404);
    $db->prepare("INSERT INTO chk_defects(veh_id,note,rel,created,created_by,item) VALUES(?,?,?,?,?,?)")->execute([$vid, $note, $vid !== null ? $rel : 0, $now, $uid, mb_substr(trim((string)($in['item'] ?? '')), 0, 200) ?: null]); out(['ok' => true]);
  case 'defect/fix': need('checks'); // behoben (note = Bemerkung), undo = wieder offen
    $id = (int)($in['id'] ?? 0); if (!empty($in['undo'])) $db->prepare("UPDATE chk_defects SET fixed_at=NULL,fixed_by=NULL,fix_note=NULL WHERE id=?")->execute([$id]);
    else $db->prepare("UPDATE chk_defects SET fixed_at=?,fixed_by=?,fix_note=? WHERE id=? AND fixed_at IS NULL")->execute([$now, $uid, mb_substr(trim((string)($in['note'] ?? '')), 0, 1000) ?: null, $id]);
    out(['ok' => true]);
  case 'vehicle/ready': need('checks'); $v = vehById()[(int)($in['id'] ?? 0)] ?? fail('Fahrzeug nicht gefunden', 404); $u = !empty($in['unready']) ? 1 : 0;
    $db->prepare("UPDATE vehicles SET unready=?,unready_note=?,unready_at=? WHERE id=?")->execute([$u, $u ? (mb_substr(trim((string)($in['note'] ?? '')), 0, 300) ?: null) : null, $u ? $now : null, $v['id']]);
    alog('info', 'cfg', $u ? 'Fahrzeug nicht einsatzbereit' : 'Fahrzeug wieder einsatzbereit', ['id' => $v['id']]); out(['ok' => true]);
  case 'my/checks': out(['items' => chkMine()]); // offen ohne Einsatz (nach Einsatzende, periodisch fällig)
  case 'my/check': // ändern ohne laufenden Einsatz: run_id, sonst list_id + veh_id + inc_id (beendeter Einsatz mit Teilnahme) bzw. ohne inc_id periodisch
    if (!chkOn()) fail('Die Checklisten sind ausgeschaltet', 403);
    $run = !empty($in['run_id']) ? chkRunGet($in['run_id']) : null; $l = chkList($run ? $run['list_id'] : ($in['list_id'] ?? 0));
    $iid = $run ? ($run['incident_id'] === null ? null : (int)$run['incident_id']) : (($in['inc_id'] ?? null) ? (int)$in['inc_id'] : null);
    $vid = $run ? ($run['veh_id'] === null ? null : (int)$run['veh_id']) : (($in['veh_id'] ?? null) ? (int)$in['veh_id'] : null);
    if ($iid !== null) { $inc = incById($iid); if ($inc['ended_at'] === null) fail('Der Einsatz läuft noch; die Checkliste im Einsatz ausfüllen');
      $p = part($iid); if (!$p || $p['mode'] === 'declined') fail('Du hast nicht an diesem Einsatz teilgenommen', 403); if (!feature($inc, 'check')) fail('Die Checklisten sind für diesen Einsatztyp ausgeschaltet', 403);
      if ($vid === null) { if ($run && (int)$run['user_id'] !== $uid) fail('Das ist die Checkliste einer anderen Person', 403); if (!$run && !chkForPart($l, $p)) fail('Diese Checkliste gilt nicht für dich', 403); }
      elseif (!$run && !in_array($vid, array_column(chkVehs($l), 'id'), true)) fail('Diese Checkliste gilt nicht für dieses Fahrzeug');
      $run ??= chkRunFind($l['id'], $iid, $vid, $vid === null ? $uid : null);
      $ctx = ['inc_id' => $iid, 'inc' => ['id' => $iid, 'message' => (int)$inc['txt_anon'] ? '' : $inc['message'], 'kind_name' => kindOf($inc)['name'], 'kind_color' => kindOf($inc)['color'], 'alarm_at' => (int)$inc['alarm_at'], 'ended_at' => (int)$inc['ended_at']]];
      out(['item' => chkSet(['l' => $l, 'inc' => $inc, 'run' => $run, 'vid' => $vid, 'u' => $vid === null ? $uid : null], $in, $ctx)]); }
    if ($l['phase'] !== 'period' || $vid === null) fail('Diese Checkliste gehört zu einem Einsatz');
    if (!chkResp($l)) fail('Du bist für diese Kontrolle nicht zuständig', 403); if (!in_array($vid, array_column(chkVehs($l), 'id'), true)) fail('Diese Checkliste gilt nicht für dieses Fahrzeug');
    $run ??= chkRunFind($l['id'], null, $vid, null); [$due, $last] = chkDue($l, $vid);
    out(['item' => chkSet(['l' => $l, 'inc' => null, 'run' => $run, 'vid' => $vid, 'u' => null], $in, ['inc_id' => null, 'due_at' => $due, 'last_at' => $last])]);
  case 'incident/check': // im laufenden Einsatz: list_id, veh_id (Fahrzeugliste); item + v, defect {item, note, rel}, undefect, done 1/0; ohne Änderung nur lesen
    $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!feature($inc, 'check')) fail('Die Checklisten sind für diesen Einsatztyp ausgeschaltet', 403);
    $p = part($inc['id']); $joined = $p && $p['mode'] !== 'declined' && $p['left_at'] === null; if (!$joined && !canManage($inc)) fail('Du nimmst nicht am Einsatz teil', 403);
    $l = chkList($in['list_id'] ?? 0); if (!$l['active'] || $l['phase'] === 'period' || !chkKindOk($l, $inc)) fail('Diese Checkliste gilt nicht für diesen Einsatz');
    $vid = ($in['veh_id'] ?? null) ? (int)$in['veh_id'] : null;
    if ($l['tgt'] === 'veh') { if ($vid === null || !in_array($vid, array_column(chkVehs($l), 'id'), true)) fail('Diese Checkliste gilt nicht für dieses Fahrzeug'); $u = null; }
    else { if (!$joined || !chkForPart($l, $p)) fail('Diese Checkliste gilt nicht für dich', 403); $vid = null; $u = $uid; }
    out(['item' => chkSet(['l' => $l, 'inc' => $inc, 'run' => chkRunFind($l['id'], (int)$inc['id'], $vid, $u), 'vid' => $vid, 'u' => $u], $in)]);
  default: return; } }
