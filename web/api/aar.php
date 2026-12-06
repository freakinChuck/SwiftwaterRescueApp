<?php
// After Action Review und Einsatzfeedback (Issue #55, #103)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in aarRoute() (vor dem switch aufgerufen).

// Felder frei definierbar (Einstellung aar_cfg: Titel, Organisation, mitgelieferte Abschnitte, Felder), Werte je Einsatz in der Tabelle aar (JSON je Feld-ID).
// Das Dokument (Word/PDF) entsteht im Browser (admin.html, aarModel); der Server liefert nur die Daten. Logo als PNG-/JPEG-Data-URL in der Einstellung aar_logo.
const AAR_TYPES = ['head' => 'Zwischentitel', 'text' => 'Text einzeilig', 'area' => 'Text mehrzeilig', 'date' => 'Datum', 'time' => 'Uhrzeit', 'number' => 'Zahl', 'select' => 'Auswahl', 'check' => 'Ja/Nein', 'img' => 'Bilder'];
const AAR_IMG_MAX = 50; // Bilder je Review, je höchstens 3 MB (der Browser verkleinert auf 1600 px JPEG)
const AAR_AUTO = ['inc' => 'Einsatzdaten (Art, Zeiten, Kennzahlen)', 'people' => 'Einsatzkräfte', 'res' => 'Rettlinge', 'ext' => 'Externe Einsatzkräfte', 'wt' => 'Wasserzeiten', 'st' => 'Statusverlauf der Einsatzkräfte', 'chk' => 'Checklisten und Mängel', 'fb' => 'Feedback der Einsatzkräfte', 'log' => 'Einsatzlog'];
// Einsatzfeedback (Issue #103): Fragen an die Einsatzkräfte nach dem Einsatz, Antworten fürs After Action Review. Arten wie im Review ohne Bilder.
// on = Anfragen möglich, intro = Text über den Fragen, days = Frist (Tage), anon = Antworten in Review und Dokument ohne Namen («Rückmeldung N»),
// kinds = Einsatztypen, bei denen das Einsatzende das Feedback automatisch anfordert; seq wie im Review (nie wieder vergebene Feld-IDs)
const FB_TYPES = ['head' => 'Zwischentitel', 'text' => 'Text einzeilig', 'area' => 'Text mehrzeilig', 'date' => 'Datum', 'time' => 'Uhrzeit', 'number' => 'Zahl', 'select' => 'Auswahl', 'check' => 'Ja/Nein'];
const FB_DEFAULT = ['on' => 1, 'intro' => 'Deine Rückmeldung hilft, den Einsatz im After Action Review auszuwerten. Kurze Stichworte genügen.', 'days' => 7, 'anon' => 0, 'kinds' => [], 'seq' => 4, 'fields' => [
  ['id' => 'q1', 'type' => 'area', 'label' => 'Was lief aus deiner Sicht gut?', 'hint' => ''],
  ['id' => 'q2', 'type' => 'area', 'label' => 'Was lief weniger gut?', 'hint' => 'Probleme, Unklarheiten, Material'],
  ['id' => 'q3', 'type' => 'area', 'label' => 'Was sollten wir beim nächsten Mal anders machen?', 'hint' => ''],
  ['id' => 'q4', 'type' => 'select', 'label' => 'Wie beurteilst du den Einsatz insgesamt?', 'hint' => '', 'opts' => ['sehr gut', 'gut', 'genügend', 'ungenügend']],
]];
// Status je Review: 0 = in Arbeit, 1 = freigegeben (abgeschlossen, gesperrt, für Teilnehmende sichtbar), 2 = nicht relevant
const AAR_STATUS = [0 => 'in Arbeit', 1 => 'freigegeben', 2 => 'nicht relevant'];
const AAR_ARCH_PARTS = 400; const AAR_ARCH_CHUNK = 2200000; // gesichertes PDF: höchstens so viele Stücke zu je so vielen Zeichen Base64 (reicht für 50 Bilder zu 3 MB)
const AAR_DL = ['docx' => 'Word (.docx)', 'pdf' => 'PDF']; // Download je Format und Zustand erlaubt (Einstellung dl); Ansehen im Browser ist davon unabhängig
const AAR_DL_ST = ['wip' => 'In Arbeit', 'rel' => 'Freigegeben', 'nr' => 'Nicht relevant']; // «noch kein AAR» zählt als in Arbeit
// dl je Format und Zustand; die frühere Einstellung (nur Format ein/aus) gilt für «Freigegeben»
function aarDlNorm($d) { $r = []; foreach (AAR_DL as $k => $_) { $v = $d[$k] ?? null; foreach (AAR_DL_ST as $s => $__) $r[$k][$s] = is_array($v) ? (int)!empty($v[$s]) : ($s === 'rel' ? (int)($v ?? 1) : 0); } return $r; }
const AAR_DEFAULT = ['title' => 'After Action Review', 'org' => '', 'seq' => 13, 'auto' => ['inc' => 1, 'people' => 1, 'res' => 1, 'ext' => 1, 'wt' => 1, 'st' => 1, 'chk' => 1, 'fb' => 1, 'log' => 0], 'dl' => ['docx' => ['wip' => 0, 'rel' => 1, 'nr' => 0], 'pdf' => ['wip' => 0, 'rel' => 1, 'nr' => 0]], 'fields' => [
  ['id' => 'f1', 'type' => 'date', 'label' => 'Datum des Reviews', 'hint' => ''],
  ['id' => 'f2', 'type' => 'text', 'label' => 'Moderation', 'hint' => ''],
  ['id' => 'f3', 'type' => 'area', 'label' => 'Teilnehmende am Review', 'hint' => ''],
  ['id' => 'f4', 'type' => 'text', 'label' => 'Wetter und Wasserstand', 'hint' => ''],
  ['id' => 'f5', 'type' => 'head', 'label' => 'Ablauf', 'hint' => ''],
  ['id' => 'f6', 'type' => 'area', 'label' => 'Was war geplant?', 'hint' => 'Auftrag, Absicht, erwarteter Ablauf'],
  ['id' => 'f7', 'type' => 'area', 'label' => 'Was ist tatsächlich passiert?', 'hint' => 'Ablauf aus Sicht der Beteiligten'],
  ['id' => 'f8', 'type' => 'area', 'label' => 'Warum gab es Abweichungen?', 'hint' => ''],
  ['id' => 'f9', 'type' => 'head', 'label' => 'Erkenntnisse', 'hint' => ''],
  ['id' => 'f10', 'type' => 'area', 'label' => 'Was lief gut?', 'hint' => 'Beibehalten'],
  ['id' => 'f11', 'type' => 'area', 'label' => 'Was können wir verbessern?', 'hint' => ''],
  ['id' => 'f12', 'type' => 'area', 'label' => 'Massnahmen', 'hint' => 'Was, wer, bis wann'],
  ['id' => 'f13', 'type' => 'img', 'label' => 'Bilder', 'hint' => 'Fotos, Skizzen, Kartenausschnitte'],
]];
// Ab der Sicherung (aarArchive) gibt es das Review nur noch als PDF (Recht aar_arch), auch wenn die Anzeige wieder aufgehoben wird: nichts ansehen, nichts ändern
// Anonymisiert (jede Stufe ausser track, solange sie gilt): kein Review mehr. Ein freigegebenes wäre gesichert (aarSealed); bleibt eines ohne Sicherung, stammt es von vor der Sicherung und bleibt lesbar
const AAR_LOCK = "(i.rp_anon IS NOT NULL OR COALESCE(i.log_anon,0)<>0 OR COALESCE(i.view_anon,0)<>0 OR COALESCE(i.txt_anon,0)<>0 OR COALESCE(i.part_anon,0)<>0) AND NOT EXISTS (SELECT 1 FROM aar a WHERE a.incident_id=i.id AND a.status=1)";
function aarSealed($id) { global $db; $s = $db->prepare("SELECT 1 FROM aar_arch WHERE incident_id=?"); $s->execute([(int)$id]); $v = $s->fetchColumn(); $s->closeCursor(); if ($v !== false) fail('Dieses After Action Review ist gesichert und nur noch als PDF verfügbar.', 409);
  $s = $db->prepare("SELECT 1 FROM incidents i WHERE i.id=? AND " . AAR_LOCK); $s->execute([(int)$id]); $v = $s->fetchColumn(); $s->closeCursor(); if ($v !== false) fail('Dieser Einsatz ist anonymisiert, ein After Action Review ist nicht mehr möglich.', 409); }
function aarView($id) { global $db; if (empty($_GET['my'])) { need('aar', 'aar_rel'); aarSealed($id); return false; }
  if (myRuns() === 'off' || !myPart($id) || !myAar()) fail('Kein Zugriff auf diesen Einsatz', 403);
  $s = $db->prepare("SELECT status FROM aar WHERE incident_id=?"); $s->execute([$id]); $st = $s->fetchColumn(); $s->closeCursor();
  if ($st === false || (int)$st !== 1) fail('Dieses After Action Review ist nicht freigegeben', 403);
  aarSealed($id); return true; }
// Bearbeiten (Angaben, Bilder): Recht aar, Einsatz beendet, nicht freigegeben; danach gilt das Review als in Arbeit
function aarEditable($inc) { global $db; need('aar'); aarSealed($inc['id']);
  if ($inc['ended_at'] === null) fail('Ein After Action Review gibt es erst nach dem Einsatzende');
  $s = $db->prepare("SELECT status FROM aar WHERE incident_id=?"); $s->execute([(int)$inc['id']]); $st = $s->fetchColumn(); $s->closeCursor();
  if ($st !== false && (int)$st === 1) fail('Das After Action Review ist freigegeben. Zum Bearbeiten zuerst die Freigabe zurücknehmen.');
  return $st !== false; }
function aarTouch($id, $exists) { global $db, $now, $uid;
  if ($exists) $db->prepare("UPDATE aar SET updated=?,updated_by=?,status=0 WHERE incident_id=?")->execute([$now, $uid, $id]);
  else $db->prepare("INSERT INTO aar(incident_id,data,updated,updated_by,status) VALUES(?,'{}',?,?,0)")->execute([$id, $now, $uid]); }
// Einsatzfeedback (Issue #103): eine Anfrage je Einsatz, gefragt sind die Teilnehmenden (nicht abgelehnt, aktives Konto); offen bis zur Frist oder bis zum Abschliessen,
// nie mehr nach Freigabe, Sicherung oder Anonymisierung des Reviews (dann ist es für das Review zu spät)
function fbReq($id) { global $db; $s = $db->prepare("SELECT * FROM fb_req WHERE incident_id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: null; }
function fbAsked($r) { return $r ? array_map('intval', json_decode((string)$r['users'], true) ?: []) : []; }
function fbPeople($id) { global $db; $s = $db->prepare("SELECT DISTINCT p.user_id FROM participants p JOIN users u ON u.id=p.user_id WHERE p.incident_id=? AND p.mode<>'declined' AND p.user_id>0 AND u.active=1"); $s->execute([(int)$id]); return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); }
function fbAnswered($id) { global $db; $s = $db->prepare("SELECT user_id FROM fb_ans WHERE incident_id=? AND user_id IS NOT NULL"); $s->execute([(int)$id]); return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); }
function fbDay($t) { return (new DateTime('@' . $t))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('d.m.Y'); }
// anfordern oder erinnern: gefragt sind die bisher Gefragten und die aktuellen Teilnehmenden; Push an alle ohne Antwort (nicht an die auslösende Person); liefert die Anzahl
function fbRequest($inc, $days, $note, $by) { global $db, $now; $id = (int)$inc['id']; $old = fbReq($id);
  $users = array_values(array_unique(array_merge(fbAsked($old), fbPeople($id)))); $until = $now + $days * 86400;
  if ($old) $db->prepare("UPDATE fb_req SET until_at=?, note=?, users=?, closed_at=NULL, reminded=? WHERE incident_id=?")->execute([$until, $note, json_encode($users), $now, $id]);
  else $db->prepare("INSERT INTO fb_req(incident_id,created,created_by,until_at,note,users) VALUES(?,?,?,?,?,?)")->execute([$id, $now, $by, $until, $note, json_encode($users)]);
  $to = array_values(array_diff($users, fbAnswered($id), $by === null ? [] : [(int)$by]));
  pushTo($to, ['t' => 'Feedback zum ' . kindOf($inc)['name'], 'up' => 1, 'b' => 'Bitte gib bis ' . fbDay($until) . ' eine Rückmeldung zu «' . mb_substr((string)$inc['message'], 0, 80) . '».', 'tag' => 'f:' . $id] + pushLvl('normal'));
  return count($to); }
// offene Anfragen an eine Person (Meine Einsätze, Hinweis in der Einsatz-App), mit der eigenen Antwort
function fbMine($u) { global $db, $now; if (!aarCfg()['fb']['on']) return [];
  $s = $db->prepare("SELECT r.incident_id id,r.until_at,r.note,r.users,i.message,i.kind_id,i.alarm_at,i.ended_at FROM fb_req r JOIN incidents i ON i.id=r.incident_id
    WHERE r.closed_at IS NULL AND r.until_at>? AND i.ended_at IS NOT NULL AND NOT (" . AAR_LOCK . ") AND NOT EXISTS (SELECT 1 FROM aar_arch x WHERE x.incident_id=i.id) AND NOT EXISTS (SELECT 1 FROM aar a WHERE a.incident_id=i.id AND a.status=1) ORDER BY i.alarm_at DESC");
  $s->execute([$now]); $a = $db->prepare("SELECT data,updated FROM fb_ans WHERE incident_id=? AND user_id=?"); $out = [];
  foreach ($s->fetchAll() as $r) { if (!in_array((int)$u, fbAsked($r), true)) continue;
    $a->execute([(int)$r['id'], (int)$u]); $x = $a->fetch(); $a->closeCursor(); unset($r['users']);
    $r = kindAdd(ints($r, ['id', 'until_at', 'alarm_at', 'ended_at'])); $r['answered'] = $x ? (int)$x['updated'] : null; $r['data'] = $x ? (object)(json_decode($x['data'], true) ?: []) : (object)[];
    if (myRuns() === 'anon') $r['message'] = anonText($r['message'], anonCtx($r['id'], $u)); // Alarmmeldung wie in Meine Einsätze
    $out[] = $r; }
  return $out; }
// Antworten fürs Review: Namen gemäss Einstellung anon («Rückmeldung N») bzw. anonCtx ($c), Texte wie Nachrichten anonymisiert
function fbAnswers($id, $c) { global $db; $an = aarCfg()['fb']['anon']; $n = 0;
  $s = $db->prepare("SELECT a.id,a.user_id,a.data,a.updated,u.name FROM fb_ans a LEFT JOIN users u ON u.id=a.user_id WHERE a.incident_id=? ORDER BY a.created,a.id"); $s->execute([(int)$id]);
  return array_map(function ($a) use ($an, $c, &$n) { $n++; $u = $a['user_id'] === null ? null : (int)$a['user_id']; $d = json_decode((string)$a['data'], true) ?: [];
    if ($c) foreach ($d as $k => $v) $d[$k] = anonText((string)$v, $c);
    return ['id' => (int)$a['id'], 'name' => $an || $u === null ? "Rückmeldung $n" : ($c ? ($c['u'][$u] ?? 'Einsatzkraft') : ($a['name'] ?? "Rückmeldung $n")), 'at' => (int)$a['updated'], 'data' => (object)$d]; }, $s->fetchAll()); }
function fbData($inc, $c) { global $db, $now; $id = (int)$inc['id']; $cfg = aarCfg()['fb']; $r = fbReq($id); $ans = fbAnswers($id, $c); $req = null;
  if ($r) { $asked = fbAsked($r); $pend = array_values(array_diff($asked, fbAnswered($id))); $names = [];
    if (!$cfg['anon'] && !$c && $pend) { $s = $db->query('SELECT name FROM users WHERE id IN (' . implode(',', $pend) . ') ORDER BY name'); $names = $s->fetchAll(PDO::FETCH_COLUMN); }
    $by = $r['created_by'] === null ? null : ($c ? ($c['u'][(int)$r['created_by']] ?? 'Person') : ($db->query('SELECT name FROM users WHERE id=' . (int)$r['created_by'])->fetchColumn() ?: '?'));
    $req = ['created' => (int)$r['created'], 'by' => $by, 'until_at' => (int)$r['until_at'], 'note' => $r['note'], 'closed_at' => $r['closed_at'] === null ? null : (int)$r['closed_at'], 'reminded' => $r['reminded'] === null ? null : (int)$r['reminded'],
      'open' => $r['closed_at'] === null && (int)$r['until_at'] > $now ? 1 : 0, 'asked' => count($asked), 'answered' => count($asked) - count($pend), 'pending' => $names]; }
  return ['on' => $cfg['on'], 'days' => $cfg['days'], 'anon' => $cfg['anon'], 'fields' => $cfg['fields'], 'req' => $req, 'answers' => $ans, 'people' => count(fbPeople($id))]; }
function aarImgRow($img) { global $db; $s = $db->prepare("SELECT id,incident_id FROM aar_img WHERE id=?"); $s->execute([(int)$img]); $r = $s->fetch(); $s->closeCursor(); return $r ?: fail('Bild nicht gefunden', 404); }
// Inhalt des Dokuments (Route aar/get, Sicherung aarArchive); c = anonCtx oder null
function aarDoc($inc, $c, $anon, $forced, $mine, $self) { global $db; $id = (int)$inc['id']; $q = function ($sql) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); return $s->fetchAll(); };
  $a = $q("SELECT data,updated,updated_by,status,rel_at,rel_by FROM aar WHERE incident_id=?")[0] ?? null;
  $nm = fn($u) => $u === null ? null : ($c ? ($c['u'][(int)$u] ?? 'Person') : ($db->query('SELECT name FROM users WHERE id=' . (int)$u)->fetchColumn() ?: '?'));
  $rpa = $inc['rp_anon'] !== null;
  $parts = array_map(fn($p) => ['name' => $c && !$rpa ? ($c['u'][$p['user_id']] ?? 'Einsatzkraft') : $p['name'], 'mode' => $p['mode_name'] ?? null, 'role' => $p['role'] ?? null, 'joined' => $p['joined'] ?? null, 'left_at' => $p['left_at'] ?? null],
    $rpa ? (json_decode($inc['rp_anon'], true) ?: []) : replayParts($id));
  $res = array_map(function ($r) use ($c) { $r = ints($r, ['id', 'loc_at', 'rescued_at', 'created', 'removed']); if ($c) { $r['name'] = $c['r'][$r['id']] ?? 'Rettling'; $r['descr'] = null; } return $r; },
    $q("SELECT id,name,descr,lat,lon,loc_at,rescued_at,created,removed FROM rescuees WHERE incident_id=? ORDER BY id"));
  $ext = array_map(function ($r) use ($c) { $r = ints($r, ['id', 'created', 'removed']); if ($c) { $r['name'] = $c['e'][$r['id']] ?? 'Externe Einsatzkraft'; $r['descr'] = null; } return $r; },
    $q("SELECT e.id,e.name,e.descr,e.created,e.removed,r.name role FROM externals e LEFT JOIN roles r ON r.id=e.role_id WHERE e.incident_id=? ORDER BY e.id"));
  $first = function ($k) use ($q) { $v = $q("SELECT MIN(ts) v FROM incident_log WHERE incident_id=? AND kind='$k'")[0]['v'] ?? null; return $v === null ? null : (int)$v; };
  $plan = $inc['plan_id'] ? ($db->query('SELECT title FROM ex_plans WHERE id=' . (int)$inc['plan_id'])->fetchColumn() ?: null) : null;
  return ['inc' => ['id' => $id, 'message' => $c ? anonText($inc['message'], $c) : $inc['message'], 'alarm_at' => (int)$inc['alarm_at'], 'ended_at' => $inc['ended_at'] === null ? null : (int)$inc['ended_at'],
      'kind_name' => kindOf($inc)['name'], 'kind_color' => kindOf($inc)['color'], 'kind_id' => (int)kindOf($inc)['id'], 'recorded' => (int)$inc['recorded'], 'rp_anon' => $rpa ? 1 : 0, 'log_anon' => (int)$inc['log_anon'], 'creator' => $nm($inc['created_by']), 'plan' => $plan, 'flow_ms' => $inc['flow_ms'] === null ? null : (float)$inc['flow_ms'],
      'lat' => $inc['lat'] === null ? null : (float)$inc['lat'], 'lon' => $inc['lon'] === null ? null : (float)$inc['lon'], 'first_accept' => $first('accept'), 'first_area' => $first('area')],
    'anon' => $anon, 'forced' => $forced, 'people' => $parts, 'rescuees' => $res, 'externals' => $ext, 'log' => $mine && !myBtns()['log'] ? [] : logRows($id, true, $anon, $self), 'my_anon' => $mine && myRuns() === 'anon',
    'data' => $a ? (json_decode($a['data'], true) ?: (object)[]) : (object)[], 'updated' => $a && $a['updated'] !== null ? (int)$a['updated'] : null, 'updated_by' => $a ? $nm($a['updated_by']) : null,
    'status' => $a ? (int)$a['status'] : 0, 'rel_at' => $a && $a['rel_at'] !== null ? (int)$a['rel_at'] : null, 'rel_by' => $a ? $nm($a['rel_by']) : null,
    'wt' => wtDoc($id, $c), // Wasserzeiten (Issue #241)
    'st' => stDoc($id, $c), // Statusverlauf (Issue #306)
    'chk' => chkDoc($id, $c), // Checklisten und Mängel (Issue #248)
    'fb' => fbAnswers($id, $c), // Einsatzfeedback (Issue #103), Fragen in der Einstellung (aarCfg()['fb'])
    'imgs' => array_map(fn($r) => ints($r, ['id', 'w', 'h']), $q("SELECT id,field_id field,caption,w,h FROM aar_img WHERE incident_id=? ORDER BY id"))]; } // Bilder ohne Inhalt, der kommt einzeln über aar/img
// Sicherung vor dem Anonymisieren: Ein freigegebenes Review bleibt als PDF vollständig erhalten (Tabelle aar_arch, Recht aar_arch). Das PDF entsteht im Browser (jsPDF), die automatische Anonymisierung läuft aber ohne Browser:
// Deshalb hält anonDo in derselben Transaktion zuerst den Inhalt fest (snap, Bilder in aar_arch_img); der nächste Browser mit dem Recht erzeugt daraus das PDF. Danach ist es unveränderlich (pdf_at), und snap und Bilder entfallen.
function aarArchive($inc) { global $db, $now, $my; $id = (int)$inc['id'];
  $s = $db->prepare("SELECT status FROM aar WHERE incident_id=?"); $s->execute([$id]); $st = $s->fetchColumn(); $s->closeCursor(); if ($st === false || (int)$st !== 1) return;
  $s = $db->prepare(($my ? 'INSERT IGNORE' : 'INSERT OR IGNORE') . " INTO aar_arch(incident_id,created) VALUES(?,?)"); $s->execute([$id, $now]); if (!$s->rowCount()) return; // die erste Sicherung bleibt
  $fin = (int)$inc['log_anon'] || $inc['rp_anon'] !== null; $doc = aarDoc($inc, null, false, $fin, false, null);
  $doc['anon'] = $fin; $doc['cfg'] = aarCfg(); $doc['logo'] = setting('aar_logo', null); // Einrichtung mit sichern: spätere Änderungen betreffen das Archiv nicht
  $db->prepare("UPDATE aar_arch SET snap=? WHERE incident_id=?")->execute([json_encode($doc, JSON_UNESCAPED_UNICODE), $id]);
  $db->prepare("INSERT INTO aar_arch_img(incident_id,img_id,field_id,caption,data,w,h) SELECT incident_id,id,field_id,caption,data,w,h FROM aar_img WHERE incident_id=?")->execute([$id]); }
function aarArchRow($id) { global $db; $s = $db->prepare("SELECT incident_id,created,pdf_at,pdf_parts,pdf_name,pdf_sha FROM aar_arch WHERE incident_id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: fail('Keine Sicherung für diesen Einsatz', 404); }
function aarCfg() { $c = json_decode((string)setting('aar_cfg', ''), true);
  if (!is_array($c)) return AAR_DEFAULT + ['fb' => FB_DEFAULT];
  $c += AAR_DEFAULT; $a = []; foreach (AAR_AUTO as $k => $_) $a[$k] = (int)($c['auto'][$k] ?? AAR_DEFAULT['auto'][$k]); $c['auto'] = $a;
  $c['dl'] = aarDlNorm((array)$c['dl']); $c['fb'] = fbCfg($c['fb'] ?? null);
  return $c; }
// Felder prüfen (Review und Feedback); neue Felder erhalten eine nie zuvor vergebene ID ($pre + ++$seq)
function aarFieldsIn($fs, &$seq, $known, $types, $pre, $max) { $s = fn($v, $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $n); $f = []; $ids = [];
  $fs = (array)$fs; if (count($fs) > $max) fail("Höchstens $max Felder");
  foreach ($fs as $x) {
    if (!is_array($x)) fail('Ungültiges Feld');
    $t = (string)($x['type'] ?? ''); if (!isset($types[$t])) fail('Ungültige Feldart');
    $l = $s($x['label'] ?? '', 150); if ($l === '') fail('Jedes Feld braucht eine Bezeichnung');
    $id = (string)($x['id'] ?? '');
    if (!in_array($id, $known, true) || isset($ids[$id])) $id = $pre . ++$seq;
    $ids[$id] = 1; $r = ['id' => $id, 'type' => $t, 'label' => $l, 'hint' => $s($x['hint'] ?? '', 300)];
    if ($t === 'select') {
      $o = array_values(array_unique(array_filter(array_map(fn($v) => $s($v, 80), (array)($x['opts'] ?? [])), 'strlen')));
      if (!$o || count($o) > 30) fail("Auswahl «{$l}»: 1 bis 30 Werte angeben");
      $r['opts'] = $o;
    }
    $f[] = $r;
  }
  return $f; }
function fbCfg($c) { if (!is_array($c)) return FB_DEFAULT; $c += FB_DEFAULT;
  return ['on' => (int)!empty($c['on']), 'intro' => (string)$c['intro'], 'days' => max(1, min(90, (int)$c['days'])), 'anon' => (int)!empty($c['anon']),
    'kinds' => array_values(array_unique(array_map('intval', (array)$c['kinds']))), 'seq' => (int)$c['seq'], 'fields' => array_values((array)$c['fields'])]; }
function fbIn($in, $old) { $seq = (int)$old['seq']; $f = aarFieldsIn($in['fields'] ?? [], $seq, array_column($old['fields'], 'id'), FB_TYPES, 'q', 40);
  $d = (int)($in['days'] ?? 0); if ($d < 1 || $d > 90) fail('Frist für das Feedback: 1 bis 90 Tage');
  $ks = array_map('intval', array_keys(array_filter(kinds(), fn($k) => !$k['deleted'])));
  return ['on' => (int)!empty($in['on']), 'intro' => mb_substr(trim((string)($in['intro'] ?? '')), 0, 1000), 'days' => $d, 'anon' => (int)!empty($in['anon']),
    'kinds' => array_values(array_intersect(array_map('intval', (array)($in['kinds'] ?? [])), $ks)), 'seq' => $seq, 'fields' => $f]; }
// Einstellungen prüfen; neue Felder erhalten eine nie zuvor vergebene ID (seq), damit Werte entfernter Felder nie einem neuen Feld zufallen
function aarIn($in) { $old = aarCfg(); $s = fn($v, $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$v)), 0, $n);
  $seq = (int)$old['seq']; $f = aarFieldsIn($in['fields'] ?? [], $seq, array_column($old['fields'], 'id'), AAR_TYPES, 'f', 80);
  $a = []; foreach (AAR_AUTO as $k => $_) $a[$k] = (int)!empty(($in['auto'] ?? [])[$k]);
  $d = isset($in['dl']) ? aarDlNorm((array)$in['dl']) : $old['dl'];
  return ['title' => $s($in['title'] ?? '', 120) ?: AAR_DEFAULT['title'], 'org' => $s($in['org'] ?? '', 120), 'seq' => $seq, 'auto' => $a, 'dl' => $d, 'fields' => $f,
    'fb' => isset($in['fb']) && is_array($in['fb']) ? fbIn($in['fb'], $old['fb']) : $old['fb']]; }

// Routen: aar/cfg, aar/cfg/save, aar/logo, aar/get, aar/fb, aar/fb/request, aar/fb/close, my/fb, my/fb/save, aar/arch/pending, aar/arch/snap, aar/arch/img, aar/arch/put, aar/arch/done, aar/arch/part, aar/img, aar/img/add, aar/img/save, aar/img/remove, aar/save, aar/status
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function aarRoute($route) { global $anon, $b, $c, $cfg, $cur, $d, $db, $ex, $f, $fid, $fin, $forced, $h, $id, $in, $inc, $j, $k, $l, $m, $mine, $n, $nid, $note, $now, $o, $ok, $old, $parts, $r, $s, $self, $sha, $src, $st, $sz, $u, $uid, $v, $x;
 switch ($route) {
 default: return;
 case 'aar/cfg': if (myRuns() === 'off') need('aar', 'aar_rel', 'aar_cfg'); // mit Meine Einsätze für alle (Ansicht freigegebener Reviews)
  out(['cfg' => aarCfg(), 'logo' => setting('aar_logo', '') ?: null, 'types' => AAR_TYPES, 'auto' => AAR_AUTO, 'dls' => AAR_DL, 'dlst' => AAR_DL_ST, 'fbtypes' => FB_TYPES]);
 case 'aar/cfg/save': need('aar_cfg'); setSetting('aar_cfg', json_encode(aarIn($in), JSON_UNESCAPED_UNICODE)); out(['cfg' => aarCfg()]);
 case 'aar/logo': need('aar_cfg'); // PNG oder JPEG als Data-URL (der Browser verkleinert vorher), null = entfernen
  $l = $in['logo'] ?? null;
  if ($l !== null) {
    if (!is_string($l) || !preg_match('~^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$~', $l, $m)) fail('Nur PNG- oder JPEG-Bilder');
    $b = base64_decode($m[2], true);
    if ($b === false || strlen($b) > 1500000) fail('Das Bild ist zu gross (höchstens 1.5 MB)');
    if (!@getimagesizefromstring($b)) fail('Die Datei ist kein gültiges Bild');
  }
  setSetting('aar_logo', (string)$l); out(['ok' => true]);
 case 'aar/get': // Daten fürs Dokument; anon=1 oder endgültig anonymisiert: Bezeichnungen wie Issue #54 (die erfassten Angaben bleiben, wie sie geschrieben wurden)
  // my=1 (Meine Einsätze): nur freigegebene Reviews eigener Einsätze, Namen gemäss my_runs (anon: alle anderen anonym, die Person selbst mit Namen)
  $inc = incById($_GET['id'] ?? 0); $id = (int)$inc['id']; $mine = aarView($id);
  $fin = (int)$inc['log_anon'] || $inc['rp_anon'] !== null; $forced = $fin || (int)$inc['view_anon']; $self = $mine && !$fin ? $uid : null; // Anzeige anonymisiert: die Person selbst behält den Namen
  $anon = $forced || !empty($_GET['anon']) || $mine && myRuns() === 'anon'; $c = $anon ? anonCtx($id, $self) : null;
  out(aarDoc($inc, $c, $anon, $forced, $mine, $self) + ['ai' => $mine ? null : aiInc($inc)]); // ai: Modi des AI-Assistenten (nur Verwaltung)
 /* ---------- Einsatzfeedback (Issue #103): anfordern und lesen mit dem Recht aar, beantworten durch die Gefragten ---------- */
 case 'aar/fb': // Anfrage und Antworten eines Einsatzes (AAR-Arbeitsplatz); Namen wie aar/get
  $inc = incById($_GET['id'] ?? 0); $id = (int)$inc['id']; aarView($id);
  $forced = (int)$inc['log_anon'] || $inc['rp_anon'] !== null || (int)$inc['view_anon'];
  out(fbData($inc, $forced || !empty($_GET['anon']) ? anonCtx($id) : null));
 case 'aar/fb/request': // anfordern bzw. erinnern (erneut an alle ohne Antwort, neue Frist): id, days, note
  $inc = incById($in['id'] ?? 0); aarEditable($inc); $cfg = aarCfg()['fb'];
  if (!$cfg['on']) fail('Das Einsatzfeedback ist ausgeschaltet (Auswertung → After Action Review einrichten)');
  if (!array_filter($cfg['fields'], fn($f) => $f['type'] !== 'head')) fail('Es sind keine Fragen für das Feedback eingerichtet');
  if (!fbPeople($inc['id'])) fail('Keine Einsatzkräfte mit aktivem Konto, die gefragt werden könnten');
  $d = (int)($in['days'] ?? $cfg['days']); if ($d < 1 || $d > 90) fail('Frist: 1 bis 90 Tage');
  $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 500) ?: null;
  $n = fbRequest($inc, $d, $note, $uid); out(['sent' => $n] + fbData($inc, null));
 case 'aar/fb/close': // keine weiteren Antworten (wieder öffnen über aar/fb/request)
  $inc = incById($in['id'] ?? 0); need('aar'); aarSealed($inc['id']);
  $db->prepare("UPDATE fb_req SET closed_at=? WHERE incident_id=? AND closed_at IS NULL")->execute([$now, $inc['id']]); out(fbData($inc, null));
 case 'my/fb': // offene Anfragen an mich, auch ohne Einsicht in eigene Einsätze (my_runs)
  $c = aarCfg()['fb']; out(['intro' => $c['intro'], 'anon' => $c['anon'], 'fields' => $c['fields'], 'items' => fbMine($uid)]);
 case 'my/fb/save': // eigene Antwort, änderbar bis zur Frist; nur Felder der Einstellung, geprüft je Art
  $id = (int)($in['id'] ?? 0); if (!in_array($id, array_column(fbMine($uid), 'id'), true)) fail('Diese Feedback-Anfrage ist nicht mehr offen', 409);
  $d = is_array($in['data'] ?? null) ? $in['data'] : []; $o = [];
  foreach (aarCfg()['fb']['fields'] as $f) { if ($f['type'] === 'head') continue; $v = trim((string)($d[$f['id']] ?? '')); if ($v === '') continue; $l = $f['label'];
    if (mb_strlen($v) > 5000) fail("«{$l}»: höchstens 5000 Zeichen");
    $ok = match ($f['type']) { 'select' => in_array($v, $f['opts'], true), 'check' => $v === '1' || $v === '0', 'number' => is_numeric($v), 'date' => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v), 'time' => (bool)preg_match('/^\d{2}:\d{2}$/', $v), default => true };
    if (!$ok) fail("«{$l}»: ungültiger Wert");
    $o[$f['id']] = $f['type'] === 'text' ? mb_substr(preg_replace('/\s+/u', ' ', $v), 0, 2000) : $v; }
  if (!$o) fail('Bitte mindestens eine Frage beantworten');
  $j = json_encode($o, JSON_UNESCAPED_UNICODE); $u = $db->prepare("UPDATE fb_ans SET data=?, updated=? WHERE incident_id=? AND user_id=?"); $u->execute([$j, $now, $id, $uid]);
  if (!$u->rowCount()) $db->prepare("INSERT INTO fb_ans(incident_id,user_id,data,created,updated) VALUES(?,?,?,?,?)")->execute([$id, $uid, $j, $now, $now]);
  out(['ok' => true, 'at' => $now]);
 /* ---------- Vor dem Anonymisieren gesicherte Reviews, alles nur mit Recht aar_arch; das fertige PDF lässt sich nicht mehr ändern ---------- */
 case 'aar/arch/pending': need('aar_arch'); // Sicherungen, aus denen der Browser noch das PDF erzeugen muss
  out(['ids' => array_map('intval', $db->query("SELECT incident_id FROM aar_arch WHERE pdf_at IS NULL AND snap IS NOT NULL ORDER BY incident_id")->fetchAll(PDO::FETCH_COLUMN))]);
 case 'aar/arch/snap': need('aar_arch'); $r = aarArchRow($_GET['id'] ?? 0); if ($r['pdf_at'] !== null) fail('Das PDF liegt bereits vor');
  $s = $db->prepare("SELECT snap FROM aar_arch WHERE incident_id=?"); $s->execute([(int)$r['incident_id']]); out(['created' => (int)$r['created'], 'doc' => json_decode($s->fetchColumn(), true)]);
 case 'aar/arch/img': need('aar_arch'); $s = $db->prepare("SELECT data FROM aar_arch_img WHERE incident_id=? AND img_id=?"); $s->execute([(int)($_GET['id'] ?? 0), (int)($_GET['img'] ?? 0)]); $v = $s->fetchColumn(); if ($v === false) fail('Bild nicht gefunden', 404); out(['src' => $v]);
 case 'aar/arch/put': need('aar_arch'); // ein Stück des PDF: id, n, data (Base64)
  $r = aarArchRow($in['id'] ?? 0); if ($r['pdf_at'] !== null) fail('Das gesicherte PDF lässt sich nicht mehr ändern', 409);
  $n = (int)($in['n'] ?? -1); $d = (string)($in['data'] ?? ''); if ($n < 0 || $n >= AAR_ARCH_PARTS || $d === '' || strlen($d) > AAR_ARCH_CHUNK || base64_decode($d, true) === false) fail('Ungültiges Stück');
  $db->prepare("DELETE FROM aar_arch_part WHERE incident_id=? AND n=?")->execute([(int)$r['incident_id'], $n]);
  $db->prepare("INSERT INTO aar_arch_part(incident_id,n,data) VALUES(?,?,?)")->execute([(int)$r['incident_id'], $n, $d]); out(['ok' => true]);
 case 'aar/arch/done': need('aar_arch'); // alle Stücke da: id, parts, sha (SHA-256 des PDF), name; ab hier unveränderlich
  $r = aarArchRow($in['id'] ?? 0); $id = (int)$r['incident_id']; if ($r['pdf_at'] !== null) fail('Das gesicherte PDF lässt sich nicht mehr ändern', 409);
  $parts = (int)($in['parts'] ?? 0); if ($parts < 1 || $parts > AAR_ARCH_PARTS) fail('Ungültige Anzahl Stücke');
  $h = hash_init('sha256'); $s = $db->prepare("SELECT data FROM aar_arch_part WHERE incident_id=? AND n=?");
  for ($n = 0; $n < $parts; $n++) { $s->execute([$id, $n]); $v = $s->fetchColumn(); $s->closeCursor(); if ($v === false) fail('Es fehlen Stücke des PDF'); $v = base64_decode($v); if (!$n && substr($v, 0, 5) !== '%PDF-') fail('Das ist kein PDF'); hash_update($h, $v); }
  $sha = hash_final($h); if (!hash_equals($sha, (string)($in['sha'] ?? ''))) fail('Prüfsumme stimmt nicht');
  $db->beginTransaction();
  $u = $db->prepare("UPDATE aar_arch SET pdf_at=?,pdf_parts=?,pdf_name=?,pdf_sha=?,snap=NULL WHERE incident_id=? AND pdf_at IS NULL"); $u->execute([$now, $parts, mb_substr(basename((string)($in['name'] ?? 'AAR.pdf')), 0, 150), $sha, $id]);
  if (!$u->rowCount()) { $db->rollBack(); fail('Das gesicherte PDF lässt sich nicht mehr ändern', 409); }
  $db->prepare("DELETE FROM aar_arch_part WHERE incident_id=? AND n>=?")->execute([$id, $parts]); $db->prepare("DELETE FROM aar_arch_img WHERE incident_id=?")->execute([$id]);
  $db->commit(); out(['ok' => true]);
 case 'aar/arch/part': need('aar_arch'); // Abrufen: ein Stück mit den Angaben zum PDF; das Dokument setzt der Browser zusammen und prüft die Summe
  $r = aarArchRow($_GET['id'] ?? 0); if ($r['pdf_at'] === null) out(['pending' => true]);
  $s = $db->prepare("SELECT data FROM aar_arch_part WHERE incident_id=? AND n=?"); $s->execute([(int)$r['incident_id'], (int)($_GET['n'] ?? 0)]); $v = $s->fetchColumn(); if ($v === false) fail('Stück nicht gefunden', 404);
  out(['parts' => (int)$r['pdf_parts'], 'name' => $r['pdf_name'], 'sha' => $r['pdf_sha'], 'data' => $v]);
 case 'aar/img': // ein Bild als Data-URL (Zugriff wie aar/get)
  $r = aarImgRow($_GET['id'] ?? 0); aarView((int)$r['incident_id']);
  $s = $db->prepare("SELECT data FROM aar_img WHERE id=?"); $s->execute([(int)$r['id']]); out(['src' => $s->fetchColumn()]);
 case 'aar/img/add': // id = Einsatz, field = Feld der Art img oder area (im Text über die Marke [Bild <id>] platziert), src = JPEG/PNG als Data-URL, caption optional
  $inc = incById($in['id'] ?? 0); $id = (int)$inc['id']; $ex = aarEditable($inc);
  $fid = (string)($in['field'] ?? ''); if (!array_filter(aarCfg()['fields'], fn($f) => $f['id'] === $fid && ($f['type'] === 'img' || $f['type'] === 'area'))) fail('Unbekanntes Bilderfeld');
  $src = $in['src'] ?? null;
  if (!is_string($src) || !preg_match('~^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$~', $src, $m)) fail('Nur PNG- oder JPEG-Bilder');
  $b = base64_decode($m[2], true); if ($b === false || strlen($b) > 3000000) fail('Das Bild ist zu gross (höchstens 3 MB)');
  $sz = @getimagesizefromstring($b); if (!$sz) fail('Die Datei ist kein gültiges Bild');
  $s = $db->prepare("SELECT COUNT(*) FROM aar_img WHERE incident_id=?"); $s->execute([$id]); if ((int)$s->fetchColumn() >= AAR_IMG_MAX) fail('Höchstens ' . AAR_IMG_MAX . ' Bilder je Review');
  $db->beginTransaction();
  $db->prepare("INSERT INTO aar_img(incident_id,field_id,caption,data,w,h,created,created_by) VALUES(?,?,?,?,?,?,?,?)")->execute([$id, $fid, mb_substr(trim((string)($in['caption'] ?? '')), 0, 300), $src, (int)$sz[0], (int)$sz[1], $now, $uid]);
  $nid = (int)$db->lastInsertId(); aarTouch($id, $ex); $db->commit();
  out(['id' => $nid, 'w' => (int)$sz[0], 'h' => (int)$sz[1]]);
 case 'aar/img/save': // Beschriftung ändern
  $r = aarImgRow($in['img'] ?? 0); $id = (int)$r['incident_id']; $ex = aarEditable(incById($id));
  $db->prepare("UPDATE aar_img SET caption=? WHERE id=?")->execute([mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['caption'] ?? ''))), 0, 300), (int)$r['id']]); aarTouch($id, $ex); out(['ok' => true]);
 case 'aar/img/remove':
  $r = aarImgRow($in['img'] ?? 0); $id = (int)$r['incident_id']; $ex = aarEditable(incById($id));
  $db->prepare("DELETE FROM aar_img WHERE id=?")->execute([(int)$r['id']]);
  // auch die Marken in den Texten entfernen, sonst stünde dort nach einem Abbrechen des Formulars «[Bild 12]» als Text
  $s = $db->prepare("SELECT data FROM aar WHERE incident_id=?"); $s->execute([$id]); $d = json_decode((string)$s->fetchColumn(), true); $s->closeCursor();
  if (is_array($d)) { foreach ($d as $k => $v) if (is_string($v)) { $v = preg_replace('/\n?\[Bild ' . (int)$r['id'] . '\]/', '', $v); if (trim($v) === '') unset($d[$k]); else $d[$k] = $v; }
    $db->prepare("UPDATE aar SET data=? WHERE incident_id=?")->execute([json_encode((object)$d, JSON_UNESCAPED_UNICODE), $id]); }
  aarTouch($id, $ex); out(['ok' => true]);
 case 'aar/save': need('aar'); // nur Felder der Einstellungen; Werte entfernter Felder bleiben erhalten
  $inc = incById($in['id'] ?? 0); $id = (int)$inc['id']; aarSealed($id);
  if ($inc['ended_at'] === null) fail('Ein After Action Review gibt es erst nach dem Einsatzende');
  $s = $db->prepare("SELECT data,status FROM aar WHERE incident_id=?"); $s->execute([$id]); $old = $s->fetch(); $s->closeCursor(); $d = $old ? (json_decode((string)$old['data'], true) ?: []) : [];
  if ($old && (int)$old['status'] === 1) fail('Das After Action Review ist freigegeben. Zum Bearbeiten zuerst die Freigabe zurücknehmen.');
  $v = (array)($in['data'] ?? []);
  foreach (aarCfg()['fields'] as $f) if ($f['type'] !== 'head' && $f['type'] !== 'img' && array_key_exists($f['id'], $v)) {
    $x = $v[$f['id']]; if (!is_scalar($x) && $x !== null) fail('Ungültiger Wert');
    $x = mb_substr(str_replace("\r", '', trim((string)$x)), 0, 20000);
    if ($x === '') unset($d[$f['id']]); else $d[$f['id']] = $x;
  }
  // Speichern macht ein als nicht relevant markiertes Review wieder zu einem in Arbeit
  $j = json_encode((object)$d, JSON_UNESCAPED_UNICODE);
  if ($old) $db->prepare("UPDATE aar SET data=?,updated=?,updated_by=?,status=0 WHERE incident_id=?")->execute([$j, $now, $uid, $id]);
  else $db->prepare("INSERT INTO aar(incident_id,data,updated,updated_by,status) VALUES(?,?,?,?,0)")->execute([$id, $j, $now, $uid]);
  out(['ok' => true]);
 case 'aar/status': // 0 = in Arbeit, 1 = freigeben (Recht aar_rel, sperrt das Review), 2 = nicht relevant; Freigabe zurücknehmen ebenfalls nur mit aar_rel
  $inc = incById($in['id'] ?? 0); $id = (int)$inc['id']; $st = (int)($in['status'] ?? -1);
  if (!isset(AAR_STATUS[$st])) fail('Ungültiger Status');
  if ($inc['ended_at'] === null) fail('Ein After Action Review gibt es erst nach dem Einsatzende');
  $s = $db->prepare("SELECT status FROM aar WHERE incident_id=?"); $s->execute([$id]); $cur = $s->fetchColumn(); $s->closeCursor(); $cur = $cur === false ? null : (int)$cur;
  if ($st === 1 || $cur === 1) need('aar_rel'); else need('aar');
  aarSealed($id);
  if ($cur === null) $db->prepare("INSERT INTO aar(incident_id,data,status) VALUES(?,'{}',0)")->execute([$id]);
  $db->prepare("UPDATE aar SET status=?,rel_at=?,rel_by=? WHERE incident_id=?")->execute([$st, $st === 1 ? $now : null, $st === 1 ? $uid : null, $id]);
  out(['ok' => true]);

 /* ---------- Web-Push (Issue #67): Abonnement des Geräts ---------- */
 }
 fail('Unbekannte Route', 404);
}
