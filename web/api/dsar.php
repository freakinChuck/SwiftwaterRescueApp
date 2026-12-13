<?php
// Datenschutzauszug und endgültiges Löschen (Issue #199, #211)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in dsarRoute() (vor dem switch aufgerufen).

// Auskunft je Person (Recht dsar, Auskunftsrecht nach DSG) und Datenexport der ganzen Organisation (Recht dsar_org). Der Server liefert die Daten,
// PDF und ZIP entstehen im Browser (wie das After Action Review). Nie dabei: Passwörter, Schlüssel und Zugangstoken (DSAR_HIDE, DSAR_SECRET).
// Jeder Auszug steht im Verlauf (Einstellung dsar_hist, höchstens DSAR_HIST) und im Applikationslog, ohne Inhalte.
const DSAR_HIST = 200;
const DSAR_SECRET = ['ai_key', 'bg_key', 'mail_in_key', 'mail_in_pass', 'pgapi_key', 'postgis_pass', 'vapid', 'voice_lk_secret', 'voice_tr_key']; // Einstellungen: Wert wird nie ausgegeben
const DSAR_HIDE = ['users' => ['pass_hash', 'token', 'totp_secret', 'totp_new', 'totp_rec'], 'sessions' => ['token'], 'push_subs' => ['endpoint', 'p256dh', 'auth'], 'push_native' => ['token'], 'voice_guests' => ['token'], 'incidents' => ['public_token'], 'ex_plans' => ['public_token'], 'fed_partners' => ['secret'], 'doc_ext' => ['token'], 'place_codes' => ['val']];
// Tabellen des Datenexports: Tabelle => [Bezeichnung, Sortierung]. Neue Tabellen hier aufnehmen (sonst fehlen sie im Export). Nicht dabei: ai_cache (Zwischenspeicher der AI-Antworten),
// veh_cand (Zwischenstand des automatischen Verbunds), aar_arch_part (gesicherte PDFs, als eigene Dateien über dsar/file).
const DSAR_TABLES = ['users' => ['Personen', 'id'], 'uroles' => ['Benutzerrollen', 'id'], 'user_uroles' => ['Zuweisung der Benutzerrollen', 'user_id,urole_id'], 'sessions' => ['Gerätesitzungen', 'id'],
  'push_subs' => ['Web-Push-Abonnements', 'id'], 'push_native' => ['Push der Apps', 'id'], 'reach_dev' => ['Erreichbarkeit der Geräte', 'id'], 'inc_groups' => ['Einsatzgruppen', 'id'], 'inc_group_members' => ['Mitglieder der Einsatzgruppen', 'group_id,user_id'],
  'absences' => ['Abwesenheiten', 'id'], 'avail_rules' => ['Regelmässige Einsatzzeiten', 'id'], 'skills' => ['Fähigkeiten (Ausbildung)', 'id'], 'user_skills' => ['Ausbildung je Person', 'id'],
  'inc_kinds' => ['Einsatztypen', 'id'], 'modes' => ['Einrückoptionen', 'id'], 'roles' => ['Spezialrollen', 'id'], 'incidents' => ['Einsätze', 'id'], 'participants' => ['Teilnahmen', 'id'],
  'incident_log' => ['Einsatzlog', 'id'], 'messages' => ['Nachrichten', 'id'], 'track' => ['Aufzeichnung (Standortverlauf)', 'id'], 'rec_periods' => ['Aufgezeichnete Zeiträume', 'id'],
  'air_track' => ['Aufzeichnung Luftfahrzeuge', 'id'], 'rescuees' => ['Rettlinge', 'id'], 'rescuee_marks' => ['Frühere Rettling-Markierungen', 'id'], 'water_time' => ['Wasserzeiten', 'id'], 'st_log' => ['Statusverlauf der Einsatzkräfte', 'id'], 'pstatus' => ['Status der Einsatzkräfte', 'id'], 'externals' => ['Externe Einsatzkräfte', 'id'],
  'pois' => ['Markierungen, Bereiche und Linien', 'id'], 'inc_hydro' => ['Pegel und Abfluss im Einsatz', 'id'], 'hydro_note' => ['Meldungen zur Fliessgeschwindigkeit', 'id'], 'hydro_curve' => ['Kennlinien der Messstationen', 'station'], 'hydro_reach' => ['Abschnitte der Gewässer', 'id'], 'voice' => ['Durchsagen (Funk)', 'id'], 'voice_channels' => ['Funkkanäle', 'id'],
  'voice_guests' => ['Funk-Links für Externe', 'id'], 'voice_conf' => ['Anwesenheit in der Konferenz', 'incident_id,ident'], 'voice_mute' => ['Stummschaltungen', 'incident_id,channel_id,ident'],
  'ex_plans' => ['Planungen (vorbereitete Übungen)', 'id'], 'ex_injects' => ['Elemente der Planungen', 'id'], 'ex_signups' => ['Anmeldungen zu Übungen', 'id'], 'ext_templates' => ['Vorlagen externe Einsatzkräfte', 'id'],
  'places' => ['Feste Standorte', 'id'], 'place_cats' => ['Kategorien fester Standorte', 'id'], 'place_props' => ['Eigenschaften fester Standorte', 'id'], 'place_nav' => ['Navigationspunkte', 'id'], 'place_codes' => ['Codes an festen Standorten (ohne Code)', 'id'], 'place_code_log' => ['Zugriffe auf Codes', 'id'],
  'veh_kinds' => ['Fahrzeugarten', 'id'], 'vehicles' => ['Fahrzeuge', 'id'], 'vehicle_seen' => ['Sichtungen der Fahrzeuge', 'id'], 'veh_links' => ['Verbund der Fahrzeuge', 'id'],
  'aar' => ['After Action Reviews', 'incident_id'], 'aar_img' => ['Bilder der After Action Reviews', 'id'], 'aar_arch' => ['Gesicherte After Action Reviews', 'incident_id'], 'aar_arch_img' => ['Bilder gesicherter Reviews', 'incident_id,img_id'],
  'fed_partners' => ['Partnerorganisationen', 'id'], 'fed_joint' => ['Gemeinsame Einsätze', 'id'], 'fed_joint_m' => ['Mitglieder gemeinsamer Einsätze', 'id'], 'fed_jmsg' => ['Gemeinsamer Nachrichtenkanal', 'id'], 'sos' => ['Notrufe (SOS)', 'id'], 'dman' => ['Totmann-Meldungen', 'id'], 'swept' => ['Abgesuchte Strecken', 'id'], 'photos' => ['Fotos im Einsatz (Angaben, ohne Bild)', 'id'],
  'fb_req' => ['Anfragen Einsatzfeedback', 'incident_id'], 'fb_ans' => ['Antworten Einsatzfeedback', 'id'], 'ai_usage' => ['Nutzung AI-Assistent', 'id'], 'app_log' => ['Applikationslog', 'id'],
  'doc_folders' => ['Ordner der Dokumentenablage', 'id'], 'docs' => ['Einträge der Dokumentenablage', 'id'], 'doc_files' => ['Dateien der Dokumentenablage (Angaben)', 'id'], 'doc_imgs' => ['Bilder in Seiten der Dokumentenablage', 'id'],
  'doc_user' => ['Favoriten und Lesebestätigungen', 'user_id,doc_id'], 'doc_ack_due' => ['Verlangte Lesebestätigungen', 'doc_id,user_id'], 'doc_sug' => ['Vorschläge zur Dokumentenablage', 'id'], 'doc_ext' => ['Dokumente für Externe', 'id'],
  'doc_view' => ['Eigene Anzeige der Dokumente', 'user_id,kid'], 'place_docs' => ['Dokumente an festen Standorten', 'place_id,doc_id'],
  'concepts' => ['Einsatzkonzepte', 'id'], 'concept_items' => ['Elemente der Einsatzkonzepte', 'id'], 'inc_concepts' => ['Einsatzkonzepte in Einsätzen', 'id'],
  'checklists' => ['Checklisten (Vorlagen)', 'id'], 'check_runs' => ['Ausgefüllte Checklisten', 'id'], 'chk_defects' => ['Mängel an Material und Fahrzeugen', 'id'],
  'overpass_stats' => ['Statistik Geodaten-Quellen', 'url,src'], 'settings' => ['Einstellungen', 'k']];
const DSAR_PAGE = 2000; const DSAR_BYTES = 3000000; // Zeilen bzw. Zeichen je Abfrage des Exports (Bilder als Data-URL sind gross)
function dsarHist($kind, $uid2 = null, $what = '') { global $uid, $me, $now; $h = json_decode((string)setting('dsar_hist', ''), true); $h = is_array($h) ? $h : [];
  array_unshift($h, ['at' => $now, 'by' => $uid, 'by_name' => $me['name'], 'kind' => $kind, 'user' => $uid2, 'what' => $what]);
  setSetting('dsar_hist', json_encode(array_slice($h, 0, DSAR_HIST), JSON_UNESCAPED_UNICODE));
  alog('info', 'dsar', $kind === 'org' ? 'Datenexport der Organisation erstellt' : 'Datenschutzauszug erstellt', array_filter(['user' => $uid2, 'what' => $what])); }
function dsarQ($sql, $p = []) { global $db; try { $s = $db->prepare($sql); $s->execute($p); return $s->fetchAll(); } catch (Throwable $e) { return []; } } // fehlende Tabellen älterer Installationen = leer
function dsarJ($v) { $j = is_string($v) ? json_decode($v, true) : null; return $j === null ? $v : $j; }
// Alle zu einer Person gespeicherten Daten, gegliedert wie das PDF. Einsätze mit gelösten Teilnahmen (Stufe parts) sind der Person nicht mehr zugeordnet.
function dsarUser($id) { global $db;
  $u = dsarQ("SELECT * FROM users WHERE id=?", [$id])[0] ?? null; if (!$u) fail('Person nicht gefunden', 404);
  $photo = (string)($u['photo'] ?? ''); foreach (array_merge(DSAR_HIDE['users'], ['photo', 'is_admin', 'is_planner']) as $k) unset($u[$k]);
  foreach (['place_view', 'ai_modes', 'hydro'] as $k) if (isset($u[$k])) $u[$k] = dsarJ($u[$k]);
  $nm = []; foreach (dsarQ("SELECT id,name FROM users") as $r) $nm[(int)$r['id']] = $r['name'];
  $who = fn($x) => $x === null ? null : ($nm[(int)$x] ?? ((int)$x > 0 ? 'Person ' . (int)$x : null));
  $mode = []; foreach (dsarQ("SELECT code,name FROM modes") as $r) $mode[$r['code']] = $r['name']; $mode['declined'] = 'abgelehnt';
  $role = []; foreach (dsarQ("SELECT id,name FROM roles") as $r) $role[(int)$r['id']] = $r['name'];
  $incs = []; foreach (dsarQ("SELECT p.*,i.message,i.alarm_at,i.ended_at,i.kind_id,i.is_exercise,i.txt_anon FROM participants p JOIN incidents i ON i.id=p.incident_id WHERE p.user_id=? ORDER BY i.alarm_at", [$id]) as $p) { $k = kindOf($p);
    $incs[] = ['incident_id' => (int)$p['incident_id'], 'kind' => $k['name'], 'alarm_at' => (int)$p['alarm_at'], 'ended_at' => $p['ended_at'] === null ? null : (int)$p['ended_at'], 'message' => (int)$p['txt_anon'] ? null : $p['message'],
      'mode' => $mode[$p['mode']] ?? $p['mode'], 'role' => $p['role_id'] === null ? null : ($role[(int)$p['role_id']] ?? null), 'left_at' => $p['left_at'] === null ? null : (int)$p['left_at'],
      'lat' => $p['lat'] === null ? null : (float)$p['lat'], 'lon' => $p['lon'] === null ? null : (float)$p['lon'], 'loc_at' => $p['loc_at'] === null ? null : (int)$p['loc_at'], 'vehicle_id' => isset($p['veh_id']) ? ($p['veh_id'] === null ? null : (int)$p['veh_id']) : null]; }
  $tn = []; foreach (dsarQ("SELECT incident_id, COUNT(*) n FROM track WHERE user_id=? GROUP BY incident_id", [$id]) as $r) $tn[(int)$r['incident_id']] = (int)$r['n'];
  foreach ($incs as &$x) $x['track_n'] = $tn[$x['incident_id']] ?? 0; unset($x);
  $recv = []; foreach (dsarQ("SELECT id,incident_id,from_user,from_label,text,recipients,created FROM messages WHERE recipients LIKE ? AND from_user<>?", ['%' . $id . '%', $id]) as $m)
    if (in_array($id, array_map('intval', json_decode((string)$m['recipients'], true) ?: []), true)) $recv[] = ['incident_id' => (int)$m['incident_id'], 'created' => (int)$m['created'], 'from' => $who($m['from_user']) ?? $m['from_label'], 'text' => $m['text']];
  $plans = []; foreach (dsarQ("SELECT id,title,leads,invite,created_by,plan_at,incident_id FROM ex_plans WHERE active=1") as $p) { $w = [];
    if (in_array($id, array_map('intval', json_decode((string)$p['leads'], true) ?: []), true)) $w[] = 'Übungsleitung';
    if (in_array($id, array_map('intval', json_decode((string)$p['invite'], true) ?: []), true)) $w[] = 'aufgeboten';
    if ((int)$p['created_by'] === $id) $w[] = 'erstellt';
    if ($w) $plans[] = ['id' => (int)$p['id'], 'title' => $p['title'], 'as' => implode(', ', $w), 'plan_at' => $p['plan_at'] === null ? null : (int)$p['plan_at']]; }
  $created = [];
  foreach (['rescuees' => 'Rettling', 'externals' => 'Externe Einsatzkraft', 'pois' => 'Markierung/Bereich/Linie'] as $t => $l) foreach (dsarQ("SELECT incident_id,name,created FROM $t WHERE created_by=?", [$id]) as $r) $created[] = ['what' => $l, 'incident_id' => (int)$r['incident_id'], 'name' => $r['name'], 'at' => (int)$r['created']];
  foreach (dsarQ("SELECT incident_id,lat,lon,ts FROM rescuee_marks WHERE user_id=?", [$id]) as $r) $created[] = ['what' => 'Rettling-Markierung', 'incident_id' => (int)$r['incident_id'], 'name' => round((float)$r['lat'], 5) . ', ' . round((float)$r['lon'], 5), 'at' => (int)$r['ts']];
  foreach (dsarQ("SELECT incident_id,updated FROM aar WHERE updated_by=?", [$id]) as $r) $created[] = ['what' => 'After Action Review zuletzt bearbeitet', 'incident_id' => (int)$r['incident_id'], 'name' => '', 'at' => (int)$r['updated']];
  foreach (dsarQ("SELECT incident_id,caption,created FROM aar_img WHERE created_by=?", [$id]) as $r) $created[] = ['what' => 'Bild im After Action Review', 'incident_id' => (int)$r['incident_id'], 'name' => (string)$r['caption'], 'at' => (int)$r['created']];
  usort($created, fn($a, $b) => $a['at'] <=> $b['at']);
  $fbF = []; foreach ((array)(fbCfg(json_decode((string)setting('aar_cfg', ''), true)['fb'] ?? null)['fields'] ?? []) as $f) $fbF[$f['id']] = $f['label'];
  $ch = []; foreach (dsarQ("SELECT id,name FROM voice_channels") as $r) $ch[(int)$r['id']] = $r['name'];
  $sk = []; foreach (dsarQ("SELECT id,name FROM skills") as $r) $sk[(int)$r['id']] = $r['name'];
  $rows = fn($sql, $map) => array_map($map, dsarQ($sql, [$id]));
  $t = fn($v) => $v === null ? null : (int)$v;
  return ['user' => $u, 'photo' => str_starts_with($photo, 'data:image/') ? $photo : null,
    'uroles' => array_column(userRoles($id), 'name'),
    'groups' => array_column(dsarQ("SELECT g.name FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id WHERE m.user_id=? ORDER BY g.pos,g.name", [$id]), 'name'),
    'sessions' => $rows("SELECT * FROM sessions WHERE user_id=? ORDER BY created", fn($r) => ['device' => $r['device'], 'platform' => $r['platform'], 'app_ver' => $r['app_ver'] ?? null, 'created' => $t($r['created']), 'last_seen' => $t($r['last_seen'])]),
    'push' => array_merge($rows("SELECT created,endpoint FROM push_subs WHERE user_id=?", fn($r) => ['kind' => 'Web-Push', 'service' => (string)parse_url((string)$r['endpoint'], PHP_URL_HOST), 'created' => $t($r['created'])]),
      $rows("SELECT created,platform FROM push_native WHERE user_id=?", fn($r) => ['kind' => 'App', 'service' => $r['platform'] === 'ios' ? 'Apple Push (über Firebase)' : 'Firebase Cloud Messaging', 'created' => $t($r['created'])])),
    'reach' => $rows("SELECT d.*, se.device FROM reach_dev d LEFT JOIN sessions se ON se.id=d.session_id WHERE d.user_id=? ORDER BY d.seen DESC", fn($r) => ['kind' => $r['kind'], 'name' => $r['device'] ?? $r['name'], 'state' => json_decode((string)$r['st'], true), 'seen' => $t($r['seen']), 'push_at' => $t($r['push_at']), 'ping_at' => $t($r['ping_at']), 'ack_at' => $t($r['ack_at'])]), // Issue #308
    'absences' => $rows("SELECT * FROM absences WHERE user_id=? ORDER BY from_at", fn($r) => ['kind' => $r['kind'] === 'sus' ? 'Einsatzfähigkeit ausgesetzt' : 'Abwesend', 'from_at' => $t($r['from_at']), 'until_at' => $t($r['until_at']), 'note' => $r['note'], 'by' => $who($r['created_by']), 'created_at' => $t($r['created_at']), 'removed' => (int)$r['removed']]),
    'rules' => $rows("SELECT * FROM avail_rules WHERE user_id=? ORDER BY id", fn($r) => ['mode' => $r['mode'] === 'off' ? 'regelmässig ausgesetzt' : 'Einsatzzeit', 'days' => implode(', ', array_values(array_filter(['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'], fn($d, $n) => (int)$r['days'] & (1 << $n), ARRAY_FILTER_USE_BOTH))),
      'from' => sprintf('%02d:%02d', intdiv((int)$r['t_from'], 60), (int)$r['t_from'] % 60), 'to' => sprintf('%02d:%02d', intdiv((int)$r['t_to'], 60), (int)$r['t_to'] % 60), 'note' => $r['note'], 'by' => $who($r['created_by']), 'created_at' => $t($r['created_at']), 'removed' => (int)$r['removed']]),
    'skills' => $rows("SELECT * FROM user_skills WHERE user_id=? ORDER BY done_at", fn($r) => ['skill' => $sk[(int)$r['skill_id']] ?? '?', 'done_at' => $t($r['done_at']), 'note' => $r['note'], 'by' => $who($r['created_by']), 'created_at' => $t($r['created_at']), 'removed' => (int)$r['removed']]),
    'signups' => $rows("SELECT s.*,p.title FROM ex_signups s LEFT JOIN ex_plans p ON p.id=s.plan_id WHERE s.user_id=? ORDER BY s.at", fn($r) => ['plan' => $r['title'], 'status' => $r['status'] === 'yes' ? 'nimmt teil' : 'nimmt nicht teil', 'note' => $r['note'], 'at' => $t($r['at'])]),
    'plans' => $plans, 'incidents' => $incs,
    'log' => $rows("SELECT incident_id,ts,kind,text FROM incident_log WHERE user_id=? ORDER BY ts", fn($r) => ['incident_id' => (int)$r['incident_id'], 'ts' => (int)$r['ts'], 'kind' => $r['kind'], 'text' => $r['text']]),
    'messages' => $rows("SELECT * FROM messages WHERE from_user=? ORDER BY created", fn($r) => ['incident_id' => (int)$r['incident_id'], 'created' => (int)$r['created'], 'text' => $r['text'], 'to' => $r['recipients'] === null ? 'alle' : implode(', ', array_map(fn($x) => $who($x) ?? '?', json_decode((string)$r['recipients'], true) ?: [])),
      'lat' => $r['lat'] === null ? null : (float)$r['lat'], 'lon' => $r['lon'] === null ? null : (float)$r['lon'], 'mark' => (int)$r['mark'] ? [(float)$r['mark_lat'], (float)$r['mark_lon']] : null]),
    'received' => $recv,
    'sos' => $rows("SELECT incident_id,at,lat,lon,loc_at,ack_at,ended_at FROM sos WHERE user_id=? ORDER BY at", fn($r) => ints($r, ['incident_id', 'at', 'loc_at', 'ack_at', 'ended_at'])), // Notruf (Issue #240)
    'dman' => $rows("SELECT incident_id,kind,at,lat,lon,loc_at,esc_at,sos_id,ended_at,end_why FROM dman WHERE user_id=? ORDER BY at", fn($r) => ints($r, ['incident_id', 'at', 'loc_at', 'esc_at', 'sos_id', 'ended_at'])), // Totmann (Issue #242)
    'swept' => $rows("SELECT incident_id,kind,k,lat,lon,at,v FROM swept WHERE uid=? ORDER BY at", fn($r) => ints($r, ['incident_id', 'at', 'v'])), // abgesuchte Strecken (Issue #243)
    'photos' => $rows("SELECT incident_id,at,lat,lon,dir,note,w,h FROM photos WHERE uid=? AND file IS NOT NULL ORDER BY at", fn($r) => ints($r, ['incident_id', 'at', 'w', 'h'])), // Fotos (Issue #305): Angaben; die Bilder selbst können Dritte zeigen und kommen nicht in den Auszug
    'cc_posts' => ccDsar($id), // zugeteilte Posten in Einsatzkonzepten (Issue #260)
    'jmsg' => $rows("SELECT j.incident_id,m.at,m.text FROM fed_jmsg m JOIN fed_joint j ON j.id=m.joint_id WHERE m.src=0 AND m.uid=? ORDER BY m.at", fn($r) => ['incident_id' => (int)$r['incident_id'], 'at' => (int)$r['at'], 'text' => $r['text']]), // gemeinsamer Kanal (Issue #60)
    'status' => $rows("SELECT l.*, s.name FROM st_log l JOIN participants p ON p.id=l.part_id LEFT JOIN pstatus s ON s.code=l.st WHERE p.user_id=? ORDER BY l.at", fn($r) => ['incident_id' => (int)$r['incident_id'], 'at' => (int)$r['at'], 'status' => $r['name'] ?? $r['st'], 'by' => $r['by_user'] === null ? 'automatisch' : $who($r['by_user']), 'target' => $r['tgt']]), // Statusmeldungen (Issue #306)
    'wtime' => $rows("SELECT w.* FROM water_time w JOIN participants p ON p.id=w.part_id WHERE p.user_id=? ORDER BY w.start_at", fn($r) => ['incident_id' => (int)$r['incident_id'], 'start_at' => (int)$r['start_at'], 'end_at' => $t($r['end_at']), 'suit' => wtSuitName($r['suit']), 'temp' => $r['temp'] === null ? null : (float)$r['temp'], 'limit_min' => intdiv((int)$r['lim_s'], 60), 'auto' => (int)$r['auto']]), // Wasserzeit (Issue #241)
    'checks' => $rows("SELECT * FROM check_runs WHERE user_id=? OR created_by=" . (int)$id . " OR done_by=" . (int)$id . " ORDER BY created", fn($r) => ['incident_id' => $t($r['incident_id']), 'vehicle_id' => $t($r['veh_id']), 'name' => $r['name'], 'own' => (int)$r['user_id'] === (int)$id ? 1 : 0, 'started_at' => (int)$r['created'], 'done_at' => $t($r['done_at']), 'done_by_me' => (int)$r['done_by'] === (int)$id ? 1 : 0]), // Checklisten (Issue #248)
    'defects' => $rows("SELECT * FROM chk_defects WHERE created_by=? OR fixed_by=" . (int)$id . " ORDER BY created", fn($r) => ['incident_id' => $t($r['incident_id']), 'vehicle_id' => $t($r['veh_id']), 'item' => $r['item'], 'note' => $r['note'], 'reported' => (int)$r['created_by'] === (int)$id ? 1 : 0, 'at' => (int)$r['created'], 'fixed_at' => $t($r['fixed_at']), 'fix_note' => (int)$r['fixed_by'] === (int)$id ? $r['fix_note'] : null]), // Mängel (Issue #248)
    'track' => $rows("SELECT * FROM track WHERE user_id=? ORDER BY incident_id,ts", fn($r) => ['incident_id' => (int)$r['incident_id'], 'ts' => (int)$r['ts'], 'lat' => (float)$r['lat'], 'lon' => (float)$r['lon'], 'vehicle_id' => isset($r['veh_id']) && $r['veh_id'] !== null ? (int)$r['veh_id'] : null]),
    'voice' => $rows("SELECT * FROM voice WHERE user_id=? ORDER BY rec_at", fn($r) => ['id' => (int)$r['id'], 'incident_id' => (int)$r['incident_id'], 'rec_at' => (int)$r['rec_at'], 'dur_s' => round((int)$r['dur_ms'] / 1000, 1), 'channel' => $ch[(int)$r['channel_id']] ?? null,
      'transcript' => $r['transcript'], 'audio' => ($p = voicePath($r)) && is_file($p) ? 1 : 0, 'mime' => $r['mime']]),
    'feedback' => $rows("SELECT * FROM fb_ans WHERE user_id=? ORDER BY created", function ($r) use ($fbF, $t) { $d = json_decode((string)$r['data'], true) ?: []; $o = [];
      foreach ($d as $k => $v) $o[] = [$fbF[$k] ?? $k, is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE)]; return ['incident_id' => (int)$r['incident_id'], 'created' => $t($r['created']), 'updated' => $t($r['updated']), 'answers' => $o]; }),
    'created' => $created,
    'docs' => ['user' => $rows("SELECT u.*,d.title FROM doc_user u LEFT JOIN docs d ON d.id=u.doc_id WHERE u.user_id=? ORDER BY u.doc_id", fn($r) => ['doc' => $r['title'] ?? ('Eintrag ' . (int)$r['doc_id']), 'fav' => (int)$r['fav'], 'seen_at' => $t($r['seen_at']), 'ack_at' => $t($r['ack_at']), 'ack_ver' => $t($r['ack_ver']), 'ack_free' => (int)$r['ack_free']]),
      'due' => $rows("SELECT a.*,d.title FROM doc_ack_due a LEFT JOIN docs d ON d.id=a.doc_id WHERE a.user_id=?", fn($r) => ['doc' => $r['title'] ?? ('Eintrag ' . (int)$r['doc_id']), 'ver' => (int)$r['ver'], 'since' => $t($r['since']), 'due_at' => $t($r['due_at'])]),
      'sug' => $rows("SELECT * FROM doc_sug WHERE user_id=? ORDER BY at", fn($r) => ['kind' => $r['kind'], 'title' => $r['title'], 'note' => $r['note'], 'file' => $r['name'], 'at' => $t($r['at']), 'state' => $r['state'], 'reason' => $r['reason']]),
      'edited' => $rows("SELECT id,title,created,updated,created_by,updated_by FROM docs WHERE created_by=? OR updated_by=" . (int)$id, fn($r) => ['doc' => $r['title'], 'created' => (int)$r['created_by'] === $id ? $t($r['created']) : null, 'updated' => (int)$r['updated_by'] === $id ? $t($r['updated']) : null])],
    'ai' => $rows("SELECT fn, COUNT(*) n, SUM(tokens) tokens, MIN(ts) first, MAX(ts) last FROM ai_usage WHERE user_id=? GROUP BY fn", fn($r) => ['fn' => $r['fn'], 'n' => (int)$r['n'], 'tokens' => (int)$r['tokens'], 'first' => $t($r['first']), 'last' => $t($r['last'])]),
    'vehicles' => $rows("SELECT id,name,seen_at FROM vehicles WHERE seen_uid=?", fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'seen_at' => $t($r['seen_at'])]),
    'codes' => $rows("SELECT at,place_name,label,act,incident_id FROM place_code_log WHERE user_id=? ORDER BY at DESC LIMIT 5000", fn($r) => ['at' => (int)$r['at'], 'place' => $r['place_name'], 'label' => $r['label'], 'act' => CODE_ACTS[$r['act']] ?? $r['act'], 'incident_id' => $r['incident_id'] === null ? null : (int)$r['incident_id']]), // Issue #331
    'applog' => $rows("SELECT at,lvl,cat,msg,route FROM app_log WHERE user_id=? ORDER BY at DESC LIMIT 5000", fn($r) => ['at' => (int)$r['at'], 'lvl' => $r['lvl'], 'cat' => APPLOG_CATS[$r['cat']] ?? $r['cat'], 'msg' => $r['msg'], 'route' => $r['route']]),
  ]; }
// Rahmen der Auszüge: Organisation, Logo, Aufbewahrung (Anonymisierung, Applikationslog), wer und wann
function dsarMeta() { global $me, $now; $l = (string)setting('aar_logo', ''); $lg = legalCfg();
  return ['at' => $now, 'by' => $me['name'], 'org' => orgInfo()['name'], 'legal' => array_intersect_key($lg, array_flip(['org', 'addr', 'contact', 'privacy'])), 'logo' => str_starts_with($l, 'data:image/') ? $l : null,
    'applog_days' => applogDays(), 'version' => verInfo()['full']]; }
// Mit dem Spezialrecht purge lassen sich auch Elemente löschen, die sonst nur deaktiviert werden oder gar nicht löschbar sind.
// Je Art: [Bezeichnung, nötiges Bereichsrecht]; purgeInfo beschreibt die Folgen (Rückfrage im Frontend), purgeDo löscht in einer Transaktion.
const PURGE_KINDS = ['incident' => ['Einsatz', 'stats'], 'user' => ['Benutzer', 'users'], 'mode' => ['Einrückoption', 'cfg_inc'], 'role' => ['Spezialrolle', 'cfg_inc'],
  'ext_template' => ['Vorlage externe Einsatzkraft', 'cfg_inc'], 'skill' => ['Fähigkeit', 'skills'], 'veh_kind' => ['Fahrzeugart', 'cfg_map'], 'vehicle' => ['Fahrzeug', 'cfg_map'], 'doc' => ['Eintrag der Dokumentenablage', 'docs'], 'doc_folder' => ['Ordner der Dokumentenablage', 'docs'], 'concept' => ['Einsatzkonzept', 'concepts']];
// Tabellen mit Daten eines Einsatzes (Spalte incident_id); neue Tabellen mit incident_id hier aufnehmen
const PURGE_INC_TABLES = ['participants', 'incident_log', 'messages', 'track', 'rec_periods', 'air_track', 'rescuees', 'rescuee_marks', 'externals', 'pois', 'inc_hydro',
  'voice', 'voice_guests', 'voice_conf', 'voice_mute', 'aar', 'aar_img', 'aar_arch', 'aar_arch_img', 'aar_arch_part', 'fb_req', 'fb_ans', 'vehicle_seen', 'veh_links', 'fed_joint', 'doc_ext', 'hydro_note', 'water_time', 'st_log', 'sos', 'dman', 'swept', 'photos', 'inc_concepts', 'check_runs', 'place_code_log'];
function purgeCnt($sql, $p) { global $db; try { $s = $db->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); } catch (Throwable $e) { return 0; } }
// Element laden und prüfen; liefert [Name, Folgen (Liste von Sätzen)]
function purgeInfo($k, $id) {
  global $db, $uid;
  if (!isset(PURGE_KINDS[$k])) fail('Unbekannte Art');
  need('purge'); need(PURGE_KINDS[$k][1]);
  $row = function ($sql) use ($db, $id, $k) { $s = $db->prepare($sql); $s->execute([$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: fail(PURGE_KINDS[$k][0] . ' nicht gefunden', 404); };
  $c = fn($sql) => purgeCnt($sql, [$id]); $why = []; $pl = fn($n, $a, $b) => "$n " . ($n === 1 ? $a : $b);
  if ($k === 'incident') { $r = $row("SELECT * FROM incidents WHERE id=?"); if ($r['ended_at'] === null) fail('Ein laufender Einsatz lässt sich nicht löschen; zuerst beenden');
    $why[] = 'Der Einsatz verschwindet mit Log, Nachrichten, Aufzeichnung, Rettlingen, Markierungen, Durchsagen, After Action Review und Feedback aus allen Auswertungen.';
    $n = $c("SELECT COUNT(*) FROM participants WHERE incident_id=?"); if ($n) $why[] = $pl($n, 'Teilnahme fehlt', 'Teilnahmen fehlen') . " danach in der Statistik pro Person und in «Meine Einsätze».";
    if ($c("SELECT COUNT(*) FROM aar_arch WHERE incident_id=?")) $why[] = 'Auch das gesicherte PDF des After Action Review wird gelöscht.';
    if ($c("SELECT COUNT(*) FROM ex_plans WHERE incident_id=?")) $why[] = 'Die vorbereitete Übung wird zurückgesetzt und kann neu durchgeführt werden.';
    return [mb_substr((string)$r['message'], 0, 80) ?: 'Einsatz ' . $id, $why]; }
  if ($k === 'user') { if ($id === $uid) fail('Das eigene Konto kann nicht gelöscht werden'); needUserEditable($id); $r = $row("SELECT * FROM users WHERE id=? AND COALESCE(purged,0)=0");
    $why[] = 'Konto, Anmeldungen, Rollen, Einsatzgruppen, Abwesenheiten, Ausbildung, Anmeldungen zu Übungen, Feedback und Profilbild werden gelöscht.';
    $n = $c("SELECT COUNT(*) FROM participants WHERE user_id=?"); if ($n) $why[] = "In " . $pl($n, 'Einsatz', 'Einsätzen') . " erscheint die Person danach als «Gelöschte Person» (auch in Log und Nachrichten); Standortverläufe und Nachrichten bleiben ohne Namen.";
    return [$r['name'], $why]; }
  if ($k === 'mode') { $r = $row("SELECT * FROM modes WHERE id=?");
    $s = $db->prepare("SELECT COUNT(*) FROM modes WHERE active=1 AND sec=? AND id<>?"); $s->execute([(int)$r['sec'], $id]); if ((int)$r['active'] && !(int)$s->fetchColumn()) fail('Mindestens eine Einrückoption für ' . SEC_CATS[(int)$r['sec']][1] . ' muss aktiv bleiben');
    $n = purgeCnt("SELECT COUNT(*) FROM participants WHERE mode=?", [$r['code']]); if ($n) $why[] = $pl($n, 'bisherige Teilnahme zeigt', 'bisherige Teilnahmen zeigen') . " danach statt «{$r['name']}» nur noch das Kürzel «{$r['code']}».";
    if (in_array($r['code'], ['base', 'direct', 'logistics', 'coordinator'], true)) $why[] = 'Es ist eine Standardoption; sie wird nicht neu angelegt.';
    return [$r['name'], $why]; }
  if ($k === 'role') { $r = $row("SELECT * FROM roles WHERE id=?");
    $n = $c("SELECT COUNT(*) FROM participants WHERE role_id=?") + $c("SELECT COUNT(*) FROM externals WHERE role_id=?"); if ($n) $why[] = $pl($n, 'Einsatzkraft in bisherigen Einsätzen erscheint', 'Einsatzkräfte in bisherigen Einsätzen erscheinen') . " danach ohne Spezialrolle.";
    $n = $c("SELECT COUNT(*) FROM ext_templates WHERE role_id=?") + $c("SELECT COUNT(*) FROM ex_injects WHERE role_id=?"); if ($n) $why[] = $pl($n, 'Vorlage bzw. Element vorbereiteter Übungen verliert', 'Vorlagen und Elemente vorbereiteter Übungen verlieren') . " die Spezialrolle.";
    $why[] = 'Funkkanäle verlieren die Rolle bei «Hören» und «Sprechen».';
    return [$r['name'], $why]; }
  if ($k === 'ext_template') { $r = $row("SELECT * FROM ext_templates WHERE id=?"); $why[] = 'Bereits erfasste externe Einsatzkräfte bleiben unverändert.'; return [$r['name'], $why]; }
  if ($k === 'skill') { $r = $row("SELECT * FROM skills WHERE id=?"); $n = $c("SELECT COUNT(*) FROM user_skills WHERE skill_id=?"); if ($n) $why[] = $pl($n, 'erfasste Ausbildung wird', 'erfasste Ausbildungen werden') . " mitgelöscht."; return [$r['name'], $why]; }
  if ($k === 'doc') { $r = $row("SELECT * FROM docs WHERE id=?"); $n = $c("SELECT COUNT(*) FROM doc_files WHERE doc_id=?"); if ($n) $why[] = $pl($n, 'Version der Datei wird', 'Versionen der Datei werden') . ' mitgelöscht.';
    $n = $c("SELECT COUNT(*) FROM doc_user WHERE doc_id=? AND ack_at IS NOT NULL"); if ($n) $why[] = $pl($n, 'Lesebestätigung geht', 'Lesebestätigungen gehen') . ' verloren (Einträge in der Ausbildung bleiben).'; return [$r['title'], $why]; }
  if ($k === 'doc_folder') { $r = $row("SELECT * FROM doc_folders WHERE id=?"); $ids = docFolderTree($id); $n = purgeCnt("SELECT COUNT(*) FROM docs WHERE folder_id IN (" . implode(',', $ids) . ")", []);
    if (count($ids) > 1) $why[] = $pl(count($ids) - 1, 'Unterordner wird', 'Unterordner werden') . ' mitgelöscht.'; if ($n) $why[] = $pl($n, 'Eintrag wird', 'Einträge werden') . ' mit allen Dateien, Lesebestätigungen und Vorschlägen mitgelöscht.'; return [$r['name'], $why]; }
  if ($k === 'concept') { $r = $row("SELECT * FROM concepts WHERE id=?"); $n = $c("SELECT COUNT(*) FROM concept_items WHERE concept_id=?"); if ($n) $why[] = $pl($n, 'Element wird', 'Elemente werden') . ' mitgelöscht.';
    $n = $c("SELECT COUNT(*) FROM inc_concepts WHERE concept_id=?"); if ($n) $why[] = 'In ' . $pl($n, 'Einsatz', 'Einsätzen') . ' bleiben die geladenen Markierungen und das Log; der Bezug zum Konzept entfällt.'; return [$r['name'], $why]; }
  if ($k === 'veh_kind') { $r = $row("SELECT * FROM veh_kinds WHERE id=?"); $n = $c("SELECT COUNT(*) FROM vehicles WHERE kind_id=?");
    if ($n) $why[] = $pl($n, 'Fahrzeug dieser Art wird', 'Fahrzeuge dieser Art werden') . " mitgelöscht, mit ihren Sichtungen und dem Verbund; sie fehlen danach auch im Replay bisheriger Einsätze.";
    return [$r['name'], $why]; }
  $r = $row("SELECT * FROM vehicles WHERE id=?"); $n = $c("SELECT COUNT(*) FROM vehicle_seen WHERE vehicle_id=?") + $c("SELECT COUNT(*) FROM veh_links WHERE vehicle_id=? OR carrier_id=?");
  $why[] = 'Das Fahrzeug fehlt danach auch im Replay und in den Fahrzeuglisten bisheriger Einsätze' . ($n ? " ($n Sichtungen und Verbindungen werden gelöscht)." : '.');
  return [$r['name'], $why];
}
function purgeVehicles($ids) { global $db; foreach ($ids as $v) { $v = (int)$v;
  foreach (["DELETE FROM vehicle_seen WHERE vehicle_id=?", "DELETE FROM veh_links WHERE vehicle_id=? OR carrier_id=?", "DELETE FROM veh_cand WHERE a=? OR b=?"] as $q) $db->prepare($q)->execute(substr_count($q, '?') === 2 ? [$v, $v] : [$v]);
  $db->prepare("UPDATE vehicles SET carrier_id=NULL, carrier_at=NULL, carrier_manual=0 WHERE carrier_id=?")->execute([$v]);
  $db->prepare("UPDATE participants SET veh_id=NULL WHERE veh_id=?")->execute([$v]); $db->prepare("UPDATE participants SET veh_cand=NULL WHERE veh_cand=?")->execute([$v]);
  try { $db->prepare("UPDATE track SET veh_id=NULL WHERE veh_id=?")->execute([$v]); } catch (Throwable $e) {}
  $db->prepare("DELETE FROM chk_defects WHERE veh_id=?")->execute([$v]); $db->prepare("DELETE FROM check_runs WHERE veh_id=?")->execute([$v]); // Checklisten und Mängel (Issue #248)
  $db->prepare("DELETE FROM vehicles WHERE id=?")->execute([$v]); } }
function purgeDo($k, $id, $name) {
  global $db, $uid, $now;
  $db->beginTransaction();
  if ($k === 'incident') {
    try { foreach (['fed_jmsg', 'fed_joint_m'] as $t) $db->prepare("DELETE FROM $t WHERE joint_id IN (SELECT id FROM fed_joint WHERE incident_id=?)")->execute([$id]); } catch (Throwable $e) {} // gemeinsamer Einsatz (Issue #60)
    foreach (PURGE_INC_TABLES as $t) { try { $db->prepare("DELETE FROM $t WHERE incident_id=?")->execute([$id]); } catch (Throwable $e) {} }
    try { $db->prepare("UPDATE ai_usage SET incident_id=NULL WHERE incident_id=?")->execute([$id]); } catch (Throwable $e) {}
    $db->prepare("UPDATE chk_defects SET incident_id=NULL, run_id=NULL WHERE incident_id=?")->execute([$id]); // Mängel bleiben beim Fahrzeug (Issue #248)
    $db->prepare("UPDATE incidents SET parent_id=NULL WHERE parent_id=?")->execute([$id]); $db->prepare("UPDATE vehicles SET seen_inc=NULL WHERE seen_inc=?")->execute([$id]);
    foreach ($db->query("SELECT id FROM ex_plans WHERE incident_id=" . (int)$id)->fetchAll() as $p) { // vorbereitete Übung wie ex/plan/reset zurücksetzen
      $db->prepare("UPDATE ex_plans SET incident_id=NULL WHERE id=?")->execute([$p['id']]);
      $db->prepare("UPDATE ex_injects SET released=NULL, released_by=NULL, rescuee_id=NULL, ext_id=NULL WHERE plan_id=?")->execute([$p['id']]);
      $db->prepare("DELETE FROM ex_signups WHERE plan_id=?")->execute([$p['id']]); }
    $db->prepare("DELETE FROM incidents WHERE id=?")->execute([$id]); archPurge($id); // gesichertes Einsatzarchiv (Issue #250)
  } elseif ($k === 'user') {
    foreach (['user_uroles', 'push_subs', 'inc_group_members', 'absences', 'avail_rules', 'sessions', 'push_native', 'reach_dev', 'user_skills', 'ex_signups', 'fb_ans', 'doc_user', 'doc_ack_due', 'doc_view'] as $t) $db->prepare("DELETE FROM $t WHERE user_id=?")->execute([$id]); docSugUser($id);
    foreach ($db->query("SELECT id,leads,invite FROM ex_plans")->fetchAll() as $p) { // aus Übungsleitung und Aufgebot vorbereiteter Übungen entfernen
      $fx = fn($j) => $j === null ? null : json_encode(array_values(array_filter((array)json_decode($j, true), fn($x) => (int)$x !== $id)));
      if ($fx($p['leads']) !== $p['leads'] || $fx($p['invite']) !== $p['invite']) $db->prepare("UPDATE ex_plans SET leads=?, invite=? WHERE id=?")->execute([$fx($p['leads']), $fx($p['invite']), $p['id']]); }
    // Name in Texten der Einsätze ersetzen (Log, Nachrichten, Durchsagen); die Zeile in users bleibt ohne Personendaten, damit Einsatzdaten gültig bleiben
    $gn = 'Gelöschte Person';
    if (mb_strlen($name) >= 2) foreach (['incident_log' => 'text', 'messages' => 'text', 'voice' => 'transcript'] as $t => $col) {
      $s = $db->prepare("SELECT id,$col FROM $t WHERE $col LIKE ?"); $s->execute(['%' . $name . '%']);
      foreach ($s->fetchAll() as $x) $db->prepare("UPDATE $t SET $col=? WHERE id=?")->execute([str_replace($name, $gn, (string)$x[$col]), $x['id']]); }
    try { $db->prepare("UPDATE app_log SET user_id=NULL WHERE user_id=?")->execute([$id]); } catch (Throwable $e) {}
    foreach ($db->query("SELECT id,refs FROM concept_items WHERE kind='post'")->fetchAll() as $x) { $rf = json_decode((string)$x['refs'], true) ?: []; if (in_array($id, idsIn($rf['users'] ?? []), true)) { $rf['users'] = array_values(array_diff(idsIn($rf['users']), [$id])); $db->prepare("UPDATE concept_items SET refs=? WHERE id=?")->execute([json_encode($rf), $x['id']]); } } // Zuteilung in Einsatzkonzepten (Issue #260)
    $db->prepare("UPDATE users SET name=?, username=?, pass_hash='', token=NULL, photo=NULL, phone=NULL, totp_secret=NULL, totp_new=NULL, totp_rec=NULL, active=0, must_change=0, purged=1 WHERE id=?")->execute([$gn, '#geloescht-' . $id, $id]);
    if (!adminCount()) { $db->rollBack(); fail('Mindestens eine aktive Person muss die Rolle Systemadministrator behalten'); }
  } elseif ($k === 'mode') { $db->prepare("DELETE FROM modes WHERE id=?")->execute([$id]);
  } elseif ($k === 'role') {
    foreach (['participants', 'externals', 'ext_templates', 'ex_injects'] as $t) $db->prepare("UPDATE $t SET role_id=NULL WHERE role_id=?")->execute([$id]);
    foreach ($db->query("SELECT id,hear,speak FROM voice_channels")->fetchAll() as $ch) { $fx = fn($j) => json_encode(array_values(array_filter((array)json_decode((string)$j, true), fn($m) => $m !== 'r' . $id)));
      if ($fx($ch['hear']) !== $ch['hear'] || $fx($ch['speak']) !== $ch['speak']) $db->prepare("UPDATE voice_channels SET hear=?, speak=? WHERE id=?")->execute([$fx($ch['hear']), $fx($ch['speak']), $ch['id']]); }
    $db->prepare("DELETE FROM roles WHERE id=?")->execute([$id]);
  } elseif ($k === 'ext_template') { $db->prepare("DELETE FROM ext_templates WHERE id=?")->execute([$id]);
  } elseif ($k === 'skill') { $db->prepare("DELETE FROM user_skills WHERE skill_id=?")->execute([$id]); $db->prepare("UPDATE docs SET ack_skill=NULL, ack_by=CASE WHEN ack_by='skill' THEN 'read' ELSE ack_by END WHERE ack_skill=?")->execute([$id]); $db->prepare("DELETE FROM skills WHERE id=?")->execute([$id]);
  } elseif ($k === 'veh_kind') { purgeVehicles($db->query("SELECT id FROM vehicles WHERE kind_id=" . (int)$id)->fetchAll(PDO::FETCH_COLUMN)); $db->prepare("DELETE FROM veh_kinds WHERE id=?")->execute([$id]);
    foreach ($db->query("SELECT id,carries FROM veh_kinds")->fetchAll() as $x) { $ca = (array)json_decode((string)$x['carries'], true); if (array_key_exists((string)$id, $ca)) { unset($ca[(string)$id]); $db->prepare("UPDATE veh_kinds SET carries=? WHERE id=?")->execute([json_encode((object)$ca), $x['id']]); } }
  } elseif ($k === 'concept') { $db->prepare("DELETE FROM concept_items WHERE concept_id=?")->execute([$id]); $db->prepare("UPDATE inc_concepts SET concept_id=NULL WHERE concept_id=?")->execute([$id]); $db->prepare("DELETE FROM concepts WHERE id=?")->execute([$id]);
  } elseif ($k === 'doc') { $dfiles[] = $id; docPurge([$id]);
  } elseif ($k === 'doc_folder') { $fids = docFolderTree($id); $dids = array_map('intval', $db->query("SELECT id FROM docs WHERE folder_id IN (" . implode(',', $fids) . ")")->fetchAll(PDO::FETCH_COLUMN)); $dfiles = $dids; docPurge($dids);
    foreach ($db->query("SELECT file FROM doc_sug WHERE file IS NOT NULL AND folder_id IN (" . implode(',', $fids) . ")")->fetchAll(PDO::FETCH_COLUMN) as $f) $sfiles[] = $f;
    $db->exec("DELETE FROM doc_sug WHERE folder_id IN (" . implode(',', $fids) . ")"); $db->exec("DELETE FROM doc_folders WHERE id IN (" . implode(',', $fids) . ")");
  } else purgeVehicles([$id]);
  $db->commit();
  foreach ($dfiles ?? [] as $d) { $dd = docDir($d); foreach (glob($dd . '/*') ?: [] as $f) @unlink($f); @rmdir($dd); } // Dateien der Dokumentenablage
  foreach ($sfiles ?? [] as $f) @unlink(docDir() . '/sug/' . basename($f));
  if ($k === 'incident') { // Dateien: Durchsagen, Zwischenspeicher der Helikopter
    $d = __DIR__ . '/data/voice/' . $id; if (is_dir($d)) { foreach (glob($d . '/*') ?: [] as $f) @unlink($f); @rmdir($d); }
    phPurgeDir($id); // Fotos (Issue #305)
    @unlink(__DIR__ . '/data/air/inc' . $id . '.json'); }
  alog('warn', $k === 'user' ? 'user' : ($k === 'incident' ? 'inc' : 'cfg'), PURGE_KINDS[$k][0] . ' endgültig gelöscht', ['id' => $id]); // ohne Namen (Personendaten)
}
function dsarTable($t) { if (!isset(DSAR_TABLES[$t])) fail('Unbekannte Tabelle'); return $t; }
function dsarRow($t, $r) { foreach (DSAR_HIDE[$t] ?? [] as $k) if (array_key_exists($k, $r)) $r[$k] = $r[$k] === null ? null : '(entfernt)';
  if ($t === 'settings' && in_array($r['k'], DSAR_SECRET, true)) $r['v'] = $r['v'] === null || $r['v'] === '' ? $r['v'] : '(entfernt)';
  if ($t === 'settings' && $r['k'] === 'mail_in_uid') $r['v'] = '(technisch)';
  return $r; }

// Routen: purge/info, purge, dsar/cfg, dsar/user, dsar/org, dsar/org/table, dsar/file
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function dsarRoute($route) { global $a, $b, $d, $db, $e, $f, $h, $id, $in, $k, $l, $n, $nm, $o, $p, $r, $rows, $s, $t, $tb, $v, $why;
 switch ($route) {
 default: return;
 case 'purge/info': // Issue #211: Folgen des endgültigen Löschens (Rückfrage); what = Art aus PURGE_KINDS, id
  [$nm, $why] = purgeInfo((string)($in['what'] ?? ''), (int)($in['id'] ?? 0)); out(['name' => $nm, 'label' => PURGE_KINDS[$in['what']][0], 'why' => $why]);
 case 'purge': // Issue #211: endgültig löschen (Recht purge plus Recht des Bereichs), nicht umkehrbar
  $k = (string)($in['what'] ?? ''); $id = (int)($in['id'] ?? 0); [$nm] = purgeInfo($k, $id); purgeDo($k, $id, $nm); out(['ok' => true]);
 case 'dsar/cfg': need('dsar', 'dsar_org'); $h = json_decode((string)setting('dsar_hist', ''), true);
  out(['people' => can('dsar') ? array_map(fn($r) => ints($r, ['id', 'active']), $db->query("SELECT id,name,username,active FROM users WHERE COALESCE(purged,0)=0 ORDER BY active DESC, name")->fetchAll()) : [],
    'hist' => is_array($h) ? $h : [], 'user' => can('dsar') ? 1 : 0, 'org' => can('dsar_org') ? 1 : 0]);
 case 'dsar/user': need('dsar'); $id = (int)($in['id'] ?? 0); $d = dsarUser($id);
  $f = in_array($in['fmt'] ?? '', ['pdf', 'zip'], true) ? $in['fmt'] : 'pdf'; dsarHist('user', $id, $f);
  out(['meta' => dsarMeta(), 'name' => $d['user']['name'], 'data' => $d]);
 case 'dsar/org': need('dsar_org'); $tb = [];
  foreach (DSAR_TABLES as $t => [$l]) { try { $n = (int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn(); } catch (Throwable $e) { $n = null; } $tb[] = ['t' => $t, 'label' => $l, 'n' => $n]; }
  $f = in_array($in['fmt'] ?? '', ['pdf', 'zip'], true) ? $in['fmt'] : 'pdf'; dsarHist('org', null, $f . (!empty($in['voice']) ? '+voice' : '') . (!empty($in['arch']) ? '+arch' : ''));
  out(['meta' => dsarMeta(), 'tables' => $tb, 'hidden' => DSAR_HIDE, 'secret' => DSAR_SECRET, 'skipped' => ['ai_cache' => 'Zwischenspeicher der AI-Antworten', 'veh_cand' => 'Zwischenstand des automatischen Fahrzeugverbunds', 'aar_arch_part' => 'gesicherte PDFs, als eigene Dateien', 'fed_nonce' => 'Einmalwerte signierter Anfragen der Partner (nur Minuten gültig)', 'archive' => 'vor dem Anonymisieren gesicherte Einsatzarchive (Dateien je Einsatz, Export in der Einsatzstatistik)'],
    'people' => array_map(fn($r) => ints($r, ['id', 'active', 'last_login']), $db->query("SELECT id,name,username,active,last_login FROM users WHERE COALESCE(purged,0)=0 ORDER BY name")->fetchAll()),
    'voice' => array_map(fn($r) => ints($r, ['id', 'incident_id']), array_values(array_filter(dsarQ("SELECT id,incident_id,file,mime FROM voice WHERE file IS NOT NULL ORDER BY id"), fn($v) => ($p = voicePath($v)) && is_file($p)))),
    'arch' => array_map(fn($r) => ints($r, ['incident_id', 'pdf_at']), dsarQ("SELECT incident_id,pdf_at,pdf_name FROM aar_arch WHERE pdf_at IS NOT NULL ORDER BY incident_id"))]);
 case 'dsar/org/table': need('dsar_org'); $t = dsarTable((string)($in['t'] ?? '')); $o = max(0, (int)($in['o'] ?? 0));
  $s = $db->prepare("SELECT * FROM $t ORDER BY " . DSAR_TABLES[$t][1] . " LIMIT " . DSAR_PAGE . " OFFSET $o"); $s->execute(); $rows = []; $b = 0;
  while ($r = $s->fetch()) { $r = dsarRow($t, $r); $rows[] = $r; $b += strlen((string)json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)); if ($b > DSAR_BYTES) break; }
  $s->closeCursor(); out(['rows' => $rows, 'next' => count($rows) === DSAR_PAGE || $b > DSAR_BYTES ? $o + count($rows) : null]);
 case 'dsar/file': // Datei zum Auszug (kein JSON): kind voice = Durchsage (dsar oder dsar_org), arch = gesichertes PDF eines After Action Review (dsar_org)
  $k = (string)($_GET['kind'] ?? ''); $id = (int)($_GET['id'] ?? 0);
  if ($k === 'voice') { need('dsar', 'dsar_org'); $v = dsarQ("SELECT * FROM voice WHERE id=?", [$id])[0] ?? null; if (!$v || !($p = voicePath($v)) || !is_file($p)) fail('Die Aufnahme gibt es nicht mehr', 404);
    header('Content-Type: ' . ($v['mime'] ?: 'application/octet-stream')); header('Content-Length: ' . filesize($p)); readfile($p); exit; }
  if ($k === 'arch') { need('dsar_org'); $a = dsarQ("SELECT pdf_parts FROM aar_arch WHERE incident_id=? AND pdf_at IS NOT NULL", [$id])[0] ?? null; if (!$a) fail('Kein gesichertes PDF', 404);
    header('Content-Type: application/pdf'); $s = $db->prepare("SELECT data FROM aar_arch_part WHERE incident_id=? AND n=?");
    for ($n = 0; $n < (int)$a['pdf_parts']; $n++) { $s->execute([$id, $n]); echo base64_decode((string)$s->fetchColumn()); $s->closeCursor(); } exit; }
  fail('Unbekannte Datei');
 }
 fail('Unbekannte Route', 404);
}
