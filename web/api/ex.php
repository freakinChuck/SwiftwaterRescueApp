<?php
// Vorbereitete Übungen, Übungsplan und Anmeldungen (Issue #29, #169)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in exRoute() (vor dem switch aufgerufen).

const EX_KINDS = ['pls' => 'PLS des Einsatzes', 'res' => 'Neuer Rettling', 'seen' => 'Rettling gesichtet', 'ext' => 'Neue externe Einsatzkraft', 'extdel' => 'Externe Einsatzkraft entfernen']; // Elemente vorbereiteter Übungen (Issue #29), steht vor public/state
function exPlan($inc) { global $db; if (empty($inc['plan_id'])) return null; $s = $db->prepare("SELECT * FROM ex_plans WHERE id=?"); $s->execute([(int)$inc['plan_id']]); return $s->fetch() ?: null; }
function exLeads($p) { return array_map('intval', json_decode($p['leads'] ?? '[]', true) ?: []); }
function exLead($inc) { global $uid; $p = exPlan($inc); if ($p && in_array($uid, exLeads($p), true)) return true; // gemeinsame Übung (Issue #60): Übungsleitung, von der auslösenden Organisation eingetragen
  return $uid && !empty($inc['id']) && in_array($uid, fedJointLeads($inc['id']), true); }
// Aufgebotene Personen (NULL = alle) und ob die angemeldete Person alarmiert wird; teilnehmen dürfen alle
function exInvite($p) { return $p['invite'] === null ? null : array_map('intval', json_decode($p['invite'], true) ?: []); }
// Übungsplan für die angemeldete Person: sichtbare, noch nicht beendete Übungen nach Datum (ohne Aufgebotsmeldung, sie soll überraschen); Namen der Angemeldeten nur für Übungsleitung und Übungsleiter
function exSched() { global $db, $uid, $now;
  $ps = $db->query("SELECT p.*,i.ended_at FROM ex_plans p LEFT JOIN incidents i ON i.id=p.incident_id WHERE p.active=1 AND p.sched=1 AND i.ended_at IS NULL ORDER BY p.plan_at IS NULL, p.plan_at, p.title")->fetchAll();
  if (!$ps) return []; $un = []; foreach ($db->query("SELECT id,name FROM users")->fetchAll() as $u) $un[(int)$u['id']] = $u['name']; $gn = array_column(grpRows(), 'name', 'id'); $pl = planner();
  return array_values(array_filter(array_map(function ($p) use ($un, $gn, $pl, $uid, $now) {
    if ($p['plan_at'] !== null && (int)($p['plan_end'] ?? $p['plan_at']) < $now - 43200 && $p['incident_id'] === null) return null; // längst vorbei und nie gestartet
    $k = kinds()[(int)$p['kind_id']] ?? null; $su = suRows((int)$p['id']); $mine = null; foreach ($su as $r) if ($r['user_id'] === $uid) $mine = ['status' => $r['status'], 'note' => $r['note']];
    $lead = in_array($uid, exLeads($p), true); $g = suGrp($p);
    return ['id' => (int)$p['id'], 'title' => $p['title'], 'kind' => $k ? ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color']] : null, 'at' => $p['plan_at'] === null ? null : (int)$p['plan_at'], 'end' => $p['plan_end'] === null ? null : (int)$p['plan_end'],
      'loc' => $p['plan_loc'], 'info' => $p['plan_info'], 'leads' => array_values(array_map(fn($i) => $un[$i] ?? '?', exLeads($p))), 'running' => $p['incident_id'] !== null ? 1 : 0, 'lead' => $lead ? 1 : 0,
      'su' => (int)$p['su_on'] ? ['open' => suOpen($p) ? 1 : 0, 'may' => suMay($p, $uid) ? 1 : 0, 'until' => $p['su_until'] === null ? null : (int)$p['su_until'], 'groups' => $g === null ? null : array_values(array_filter(array_map(fn($i) => $gn[$i] ?? null, $g))),
        'mine' => $mine, 'yes' => count(array_filter($su, fn($r) => $r['status'] === 'yes')), 'no' => count(array_filter($su, fn($r) => $r['status'] === 'no')), 'list' => $lead || $pl ? $su : null] : null]; }, $ps))); }
// Elemente einer vorbereiteten Übung, Zahlen als Zahlen
function exInjects($planId) { global $db; $s = $db->prepare("SELECT i.*,u.name released_name FROM ex_injects i LEFT JOIN users u ON u.id=i.released_by WHERE i.plan_id=? AND i.removed=0 ORDER BY i.id"); $s->execute([$planId]);
  return array_map(fn($r) => floats(ints($r, ['id', 'plan_id', 'ago', 'auto', 'ref_id', 'released', 'released_by', 'rescuee_id', 'removed', 'role_id', 'ext_id']), ['lat', 'lon']), $s->fetchAll()); }
// Element einer vorbereiteten Übung freigeben (ex/release, automatisch über exAuto mit $by NULL): PLS setzen bzw. Rettling erfassen oder seinen PLS neu setzen, Meldung an alle.
// Liefert NULL oder den Grund, warum es (noch) nicht geht; doppelte Freigaben (mehrere Geräte gleichzeitig) verhindert die Bedingung released IS NULL
function exRelease($inc, $j, $ago, $by) { global $db; $db->beginTransaction(); // ganz oder gar nicht, sonst bliebe ein Element ohne Rettling freigegeben
  try { $r = exRelease1($inc, $j, $ago, $by); $db->commit(); return $r; } catch (Throwable $e) { $db->rollBack(); throw $e; } }
function exRelease1($inc, $j, $ago, $by) { global $db, $now;
  $xk = $j['kind'] === 'ext' || $j['kind'] === 'extdel';
  if ($xk && !feature($inc, 'ext')) return 'Die Funktion «Externe Einsatzkräfte» ist für Übungen ausgeschaltet';
  if (!$xk && $j['kind'] !== 'pls' && !feature($inc, 'res')) return 'Die Funktion «Rettlinge» ist für Übungen ausgeschaltet';
  $ref = null;
  if ($j['kind'] === 'extdel') {
    $s = $db->prepare("SELECT e.* FROM ex_injects i JOIN externals e ON e.id=i.ext_id WHERE i.id=? AND i.plan_id=?"); $s->execute([(int)$j['ref_id'], (int)$inc['plan_id']]); $ref = $s->fetch();
    if (!$ref) return 'Zuerst die externe Einsatzkraft freigeben, die hier entfernt wird';
  }
  if ($j['kind'] === 'seen' && $j['ref_id'] !== null) {
    $s = $db->prepare("SELECT r.* FROM ex_injects i JOIN rescuees r ON r.id=i.rescuee_id WHERE i.id=? AND i.plan_id=? AND r.removed IS NULL"); $s->execute([(int)$j['ref_id'], (int)$inc['plan_id']]); $ref = $s->fetch();
    if (!$ref) return 'Zuerst den Rettling freigeben, der hier gesichtet wird';
  }
  $u = $db->prepare("UPDATE ex_injects SET released=?, released_by=? WHERE id=? AND released IS NULL"); $u->execute([$now, $by, $j['id']]);
  if (!$u->rowCount()) return null;
  $at = $now - 60 * $ago; $la = (float)$j['lat']; $lo = (float)$j['lon']; $pos = sprintf('%.5F, %.5F, %s', $la, $lo, hm($at));
  logev($inc['id'], $by, 'ex', $by ? "gibt «{$j['label']}» frei (" . EX_KINDS[$j['kind']] . ')' : "«{$j['label']}» automatisch freigegeben (" . EX_KINDS[$j['kind']] . ", {$j['auto']} min nach dem Start)");
  if ($j['kind'] === 'ext') { // wie incident/external/save; die Spezialrolle nur, wenn sie noch aktiv ist
    $s = $db->prepare("SELECT id,name FROM roles WHERE id=? AND active=1"); $s->execute([(int)$j['role_id']]); $ro = $s->fetch() ?: null;
    $db->prepare("INSERT INTO externals(incident_id,name,descr,role_id,abbr,color,lat,lon,created_by,created,manual) VALUES(?,?,?,?,?,?,?,?,?,?,0)")->execute([$inc['id'], $j['name'], (string)$j['descr'], $ro ? (int)$ro['id'] : null, $j['abbr'], $j['color'], $la, $lo, $by ?? (int)$inc['created_by'], $now]);
    $db->prepare("UPDATE ex_injects SET ext_id=? WHERE id=?")->execute([(int)$db->lastInsertId(), $j['id']]);
    logev($inc['id'], $by, 'ext', sprintf('erfasst die externe Einsatzkraft «%s» (%s, %.5F, %.5F)', $j['name'], $ro ? $ro['name'] : 'ohne Spezialrolle', $la, $lo));
  } elseif ($j['kind'] === 'extdel') { // schon von Hand entfernt: nur die Freigabe zählt
    if ($ref['removed'] === null) { $db->prepare("UPDATE externals SET removed=? WHERE id=?")->execute([$now, $ref['id']]); logev($inc['id'], $by, 'ext', "entfernt die externe Einsatzkraft «{$ref['name']}»"); }
  } elseif ($j['kind'] === 'pls') {
    $s = $db->prepare("SELECT lat FROM incidents WHERE id=?"); $s->execute([$inc['id']]); $had = $s->fetch()['lat'] !== null; // aktueller Stand, exAuto gibt evtl. mehrere nacheinander frei
    $db->prepare("UPDATE incidents SET lat=?, lon=?, pls_at=? WHERE id=?")->execute([$la, $lo, $at === (int)$inc['alarm_at'] ? null : $at, $inc['id']]);
    logev($inc['id'], $by, 'pls', ($had ? 'ändert' : 'setzt') . " den PLS des Einsatzes ($pos)");
  } elseif (!$ref) { // neuer Rettling, auch gesichtet (neu oder unbekannt): Rettling mit PLS am Element erfassen
    $nm = $j['name'];
    if ($nm === null) $nm = unknownName((int)$inc['id']); // unbekannter Rettling
    $db->prepare("INSERT INTO rescuees(incident_id,name,descr,created_by,created,pls_lat,pls_lon,pls_at) VALUES(?,?,?,?,?,?,?,?)")->execute([$inc['id'], $nm, (string)$j['descr'], $by ?? (int)$inc['created_by'], $now, $la, $lo, $at]);
    $db->prepare("UPDATE ex_injects SET rescuee_id=? WHERE id=?")->execute([(int)$db->lastInsertId(), $j['id']]);
    logev($inc['id'], $by, 'rescuee', ($j['kind'] === 'seen' ? 'meldet einen gesichteten Rettling und erfasst ihn als ' : 'erfasst den Rettling ') . "«{$nm}»" . ((string)$j['descr'] !== '' ? ": {$j['descr']}" : ''));
    logev($inc['id'], $by, 'rescuee', "setzt den PLS von «{$nm}» ($pos)");
  } else {
    $db->prepare("UPDATE rescuees SET pls_lat=?, pls_lon=?, pls_at=? WHERE id=?")->execute([$la, $lo, $at, $ref['id']]);
    logev($inc['id'], $by, 'rescuee', "meldet «{$ref['name']}» gesichtet und setzt den PLS neu ($pos)");
  }
  if (trim((string)$j['msg']) !== '' && feature($inc, 'msg')) // Meldung als Nachricht an alle (erscheint im Einsatzprotokoll über logRows)
    $db->prepare("INSERT INTO messages(incident_id,from_user,text,recipients,created) VALUES(?,?,?,NULL,?)")->execute([$inc['id'], $by ?? (int)$inc['created_by'], $j['msg'], $now]);
  return null;
}
// fällige automatische Freigaben (auto Minuten nach dem Start) bei jedem Polling erledigen, mit dem vorbereiteten PLS-Zeitpunkt (ohne: Drift ab der Freigabe).
// Eine Sichtung wartet, bis ihr Rettling freigegeben ist
function exAuto($inc) { global $db, $now;
  if (empty($inc['plan_id']) || $inc['ended_at'] !== null) return;
  $s = $db->prepare("SELECT * FROM ex_injects WHERE plan_id=? AND removed=0 AND released IS NULL AND auto IS NOT NULL AND auto<=? ORDER BY auto,id"); // direkt mit der Spalte vergleichen, sonst vergleicht SQLite den Parameter als Text
  $s->execute([(int)$inc['plan_id'], intdiv($now - (int)$inc['alarm_at'], 60)]); $js = $s->fetchAll();
  do { $n = 0; foreach ($js as $k => $j) if (exRelease($inc, $j, (int)$j['ago'], null) === null) { unset($js[$k]); $n++; } } while ($n && $js); // nochmals, falls eine Sichtung auf ein eben freigegebenes Element wartet
}
// vorbereitete Planungen, die diese Person starten darf (nur die eingetragene Leitung), auch während ein anderer Einsatz läuft
function exStartable() { global $db, $uid;
  return array_map(fn($p) => ['id' => (int)$p['id'], 'title' => $p['title'], 'invited' => $p['invite'] !== null ? 1 : 0, 'sec' => ($k = planKind($p)) ? $k['sec'] : 0, 'at' => (json_decode((string)$p['doc'], true) ?: [])['at'] ?? null],
    array_values(array_filter($db->query("SELECT id,title,leads,invite,kind_id,doc FROM ex_plans WHERE active=1 AND incident_id IS NULL ORDER BY title")->fetchAll(), fn($p) => in_array($uid, exLeads($p), true)))); }

// Routen: ex/start, ex/release, ex/plans, ex/parents, ex/signup, ex/plan/save, ex/partners, ex/partner/plans, ex/plan/copy, ex/plan/reset, ex/plan/remove, ex/inject/save, ex/inject/remove
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function exRoute($route) { global $ab, $abs, $ago, $anon, $auto, $co, $d, $db, $descr, $doc, $docIn, $e, $f, $gs, $ig, $in, $inc, $inv, $iv, $j, $js, $k, $kg, $kid, $kind, $kk, $kp, $l, $la, $label, $leads, $lo, $map, $msg, $n, $name, $nid, $note, $now, $npl, $o, $ok, $op, $own, $p, $pall, $par, $pd, $pg, $pgj, $pi, $pk, $pk0, $pkid, $pls, $plsAt, $pp, $prov, $ps, $q, $r, $rec, $ref, $refNull, $rid, $rs, $s, $sch, $schSet, $sm, $stt, $sy, $t0, $title, $tk, $tok, $tsIn, $uid, $v, $x, $xIn, $xe, $xj, $xk, $xl, $xld, $xlj;
 switch ($route) {
 default: return;
 case 'ex/start': // vorbereitete Übung starten: nur die Übungsleitung dieser Übung (auch Administratoren und Übungsleiter nur, wenn sie eingetragen sind); Alarm mit der Aufgebotsmeldung, ohne PLS (kommt über die Freigabe)
  $s = $db->prepare("SELECT * FROM ex_plans WHERE id=? AND active=1"); $s->execute([(int)($in['id'] ?? 0)]); $p = $s->fetch();
  if (!$p || $p['incident_id'] !== null) fail('Diese Übung ist nicht mehr startbar', 404);
  if (!in_array($uid, exLeads($p), true)) fail('Nur die Übungsleitung dieser Übung kann sie starten', 403);
  $kind = planKind($p); if (!$kind) fail('Kein aktiver Einsatztyp erlaubt vorbereitete Übungen (Verwaltung → Einsatztypen)'); $kid = $kind['id'];
  $rec = (int)$p['record'] && features($kid)['rec'] ? 1 : 0; $tok = features($kid)['pub'] ? $p['public_token'] : null;
  // Aufgebot (Issue #90): Gruppen (beim Start aufgelöst) und Einzelpersonen, ohne die Übungsleitung; beides leer = alle beim Typ aufbietbaren Gruppen.
  // Der Einsatztyp kann sich seit dem Vorbereiten geändert haben: Wer nicht zugelassen ist, fällt hier weg. Ohne aktive Einsatzgruppen wie bisher.
  $pg = idsIn(json_decode($p['grp_ids'] ?? '[]', true)); $pi = exInvite($p); $iv = null; $ig = null; $pall = !$pg && $pi === null; $kp = kindPeople($kind);
  // Angemeldete aufbieten (Issue #169): zusätzlich zur Auswahl, ohne Auswahl nur sie
  if ((int)$p['su_inv']) { $sy = suYes((int)$p['id']); if ($pall) { $pall = false; $pi = $sy; } else $pi = array_values(array_unique(array_merge($pi ?? [], $sy))); }
  if ($kp !== null) { $kg = kindGroups($kind); $pg = $pall ? $kg : array_values(array_intersect($pg, $kg)); if ($pi !== null) $pi = array_values(array_intersect($pi, $kp)); }
  if ($kp !== null || !$pall) { $iv = array_values(array_diff(array_unique(array_merge(grpMembers($pg), $pi ?? [])), exLeads($p))); $ig = ['g' => $pg, 'p' => $pi ?? []]; }
  $abs = array_values(array_diff($iv === null ? absentIds() : array_intersect(absentIds(), $iv), exLeads($p))); // Abwesende (Issue #91)
  $db->prepare("INSERT INTO incidents(message,alarm_at,created_by,is_exercise,kind_id,plan_id,public_token,public_anon,air,invite,inv_groups,inv_absent) VALUES(?,?,?,1,?,?,?,?,?,?,?,?)")->execute([$p['message'], $now, $uid, $kid, $p['id'], $tok, (int)$p['public_anon'], airCfg()['on'] ? airDef($kid) : null, $iv === null ? null : json_encode($iv), $ig === null ? null : json_encode($ig), $abs ? json_encode($abs) : null]);
  $nid = (int)$db->lastInsertId();
  $db->prepare("UPDATE ex_plans SET incident_id=? WHERE id=?")->execute([$nid, $p['id']]);
  if ($rec) setRec($nid, 1);
  // geplanter Sekundäreinsatz (Issue #164): Bezug und Übernahme gemäss Einsatzplan; der frühere Einsatz muss inzwischen beendet und nicht anonymisiert sein
  $pd = json_decode((string)$p['doc'], true) ?: []; $tk = null;
  if ($kind['sec'] && $kind['ref'] && $p['parent_id'] !== null) { $s = $db->prepare("SELECT * FROM incidents WHERE id=? AND ended_at IS NOT NULL AND part_anon=0 AND txt_anon=0"); $s->execute([(int)$p['parent_id']]);
    if ($par = $s->fetch()) { $t0 = $pd['take'] ?? []; $plsAt = null;
      if (!empty($t0['pls']) && $par['lat'] !== null) { $db->prepare("UPDATE incidents SET lat=?, lon=? WHERE id=?")->execute([(float)$par['lat'], (float)$par['lon'], $nid]); $plsAt = plsAt($par); }
      $tk = [$par, secTake($nid, $par, ['take_flow' => $t0['flow'] ?? 0, 'take_res' => $t0['res'] ?? 0], $plsAt)]; } }
  if ($kind['sec'] === 1) logev($nid, $uid, 'start', "startet den geplanten Sekundäreinsatz «{$p['title']}» ohne Alarm" . ($rec ? ' (mit Aufzeichnung)' : '') . ($iv === null ? '' : ', bietet ' . count($iv) . (count($iv) === 1 ? ' Person' : ' Personen') . ' auf (' . invText($ig['g'], $ig['p']) . ')') . ($abs ? ' (' . absText(count($abs)) . ')' : '') . ': ' . $p['message']);
  else logev($nid, $uid, 'start', ($kind['sec'] ? 'startet das geplante freie Ereignis' : 'startet die vorbereitete Übung') . " «{$p['title']}»" . ($rec ? ' (mit Aufzeichnung)' : '') . ($iv === null ? '' : ', alarmiert ' . count($iv) . (count($iv) === 1 ? ' aufgebotene Person' : ' aufgebotene Personen') . ' (' . invText($ig['g'], $ig['p']) . ')') . ($abs ? ' (' . absText(count($abs)) . ')' : '') . ': ' . $p['message']);
  if ($tk) logev($nid, $uid, 'parent', 'Folgeeinsatz zu «' . kindOf($tk[0])['name'] . '» vom ' . hm((int)$tk[0]['alarm_at']) . ': ' . $tk[0]['message'] . ($tk[1] ? ' (übernommen: ' . implode(', ', $tk[1]) . ')' : ''));
  elseif ($p['parent_id'] !== null && $kind['sec']) logev($nid, $uid, 'parent', 'Der Einsatz für den Bezug ist nicht beendet oder anonymisiert, es wurde nichts übernommen');
  if ($tok) logev($nid, $uid, 'pub', 'öffentliche Ansicht vorbereitet (' . ((int)$p['public_anon'] ? 'anonym, ohne Namen' : 'mit Namen') . ')');
  pushAlarm(['id' => $nid, 'kind_id' => $kid, 'message' => $p['message']], array_merge([$uid], exLeads($p), $abs), $iv); // wie alarmed(): nur Aufgebotene, nie die Übungsleitung
  // gemeinsame Übung (Issue #60): verknüpfte Einsätze bei den Partnerorganisationen, deren Übungsleitung wird dort nicht alarmiert
  if ($p['ext'] ?? null) { $xl = fedJointCheck($kid, json_decode($p['ext'], true)); if (is_array($xl) && $xl) jointInvite($nid, $xl, json_decode((string)$p['jleads'], true) ?: [], true); elseif (is_string($xl)) logev($nid, null, 'invite', 'Partnerorganisationen nicht aufgeboten: ' . $xl); }
  out(['id' => $nid]);
 case 'ex/release': // vorbereitetes Element freigeben (Übungsleitung, Administratoren oder Übungsleiter): erst jetzt wird es für alle sichtbar und fürs Suchgebiet relevant
  $inc = activeIncident(); if (!$inc || empty($inc['plan_id'])) fail('Keine vorbereitete Übung aktiv');
  if (!exLead($inc) && !planner()) fail('Nur die Übungsleitung kann vorbereitete Elemente freigeben', 403);
  $s = $db->prepare("SELECT * FROM ex_injects WHERE id=? AND plan_id=? AND removed=0"); $s->execute([(int)($in['id'] ?? 0), (int)$inc['plan_id']]); $j = $s->fetch();
  if (!$j) fail('Element nicht gefunden', 404);
  if ($j['released'] !== null) out(['ok' => true]); // schon freigegeben, z. B. gleichzeitig von zwei Personen
  // ohne vorbereiteten Zeitpunkt gibt ihn die Übungsleitung bei der Freigabe an (ago, Minuten vor jetzt)
  $ago = $j['ago'] !== null ? (int)$j['ago'] : (int)($in['ago'] ?? 0); if ($ago < 0 || $ago > 1440) fail('Zeitpunkt: 0 bis 1440 Minuten vor der Freigabe');
  if ($e = exRelease($inc, $j, $ago, $uid)) fail($e);
  out(['ok' => true]);
 case 'ex/plans': plannerOnly(); // alle vorbereiteten Übungen mit Elementen und Stand der Übung
  $ps = $db->query("SELECT p.*,i.alarm_at,i.ended_at FROM ex_plans p LEFT JOIN incidents i ON i.id=p.incident_id WHERE p.active=1 ORDER BY p.incident_id IS NOT NULL, i.alarm_at DESC, p.title")->fetchAll();
  // Durchführungen (auch vor einem Zurücksetzen) mit Log und Replay
  $rs = []; foreach ($db->query("SELECT id,plan_id,kind_id,alarm_at,ended_at,recorded FROM incidents WHERE plan_id IS NOT NULL ORDER BY alarm_at DESC")->fetchAll() as $r) $rs[(int)$r['plan_id']][] = ints($r, ['id', 'plan_id', 'kind_id', 'alarm_at', 'ended_at', 'recorded']);
  out(array_map(fn($p) => ['ext' => json_decode((string)($p['ext'] ?? ''), true) ?: null, 'jleads' => json_decode((string)($p['jleads'] ?? ''), true) ?: null, 'doc' => json_decode((string)$p['doc'], true) ?: null, 'leads' => exLeads($p), 'invite' => exInvite($p), 'grp_ids' => idsIn(json_decode($p['grp_ids'] ?? '[]', true)), 'injects' => exInjects((int)$p['id']), 'places' => placeSel($p), 'su_grp' => suGrp($p), 'signups' => suRows((int)$p['id']), 'own_places' => placesOf((int)$p['id'], true), 'runs' => aiRows($rs[(int)$p['id']] ?? [])] + ints($p, ['id', 'kind_id', 'record', 'public_anon', 'created_by', 'created', 'incident_id', 'alarm_at', 'ended_at', 'parent_id', 'plan_at', 'plan_end', 'sched', 'su_on', 'su_until', 'su_inv']), $ps));
 case 'ex/parents': plannerOnly(); out(secParents(true)); // geplante Sekundäreinsätze (Issue #164): Einsätze für den Bezug, auch der laufende
 case 'ex/signup': // Anmeldung zu einer vorbereiteten Übung (Issue #169): id, status yes|no|'' (zurückziehen), note
  $s = $db->prepare("SELECT * FROM ex_plans WHERE id=? AND active=1"); $s->execute([(int)($in['id'] ?? 0)]); $p = $s->fetch(); $s->closeCursor();
  if (!$p || !(int)$p['sched'] || !(int)$p['su_on']) fail('Für diese Übung gibt es keine Anmeldung', 404);
  if (!suOpen($p)) fail($p['incident_id'] !== null ? 'Die Übung läuft bereits' : 'Die Anmeldefrist ist abgelaufen');
  if (!suMay($p, $uid)) fail('Für diese Übung können sich nur Mitglieder bestimmter Einsatzgruppen anmelden', 403);
  $stt = (string)($in['status'] ?? ''); if (!in_array($stt, ['yes', 'no', ''], true)) fail('Ungültiger Status');
  $note = mb_substr(trim((string)($in['note'] ?? '')), 0, 200);
  $db->prepare("DELETE FROM ex_signups WHERE plan_id=? AND user_id=?")->execute([$p['id'], $uid]);
  if ($stt !== '') $db->prepare("INSERT INTO ex_signups(plan_id,user_id,status,note,at) VALUES(?,?,?,?,?)")->execute([$p['id'], $uid, $stt, $note === '' ? null : $note, $now]);
  out(['ok' => true]);
 case 'ex/plan/save': plannerOnly(); // anlegen oder ändern (nur vor dem Start): title, message, leads, invite (null = alle alarmieren), record, public, public_anon
  $title = mb_substr(trim((string)($in['title'] ?? '')), 0, 120); $msg = trim((string)($in['message'] ?? ''));
  if ($title === '') fail('Titel fehlt'); if ($msg === '') fail('Die Aufgebotsmeldung ist Pflicht');
  $leads = array_values(array_unique(array_map('intval', (array)($in['leads'] ?? []))));
  if (!$leads) fail('Mindestens eine Person als Übungsleitung wählen');
  $s = $db->prepare("SELECT COUNT(*) c FROM users WHERE active=1 AND id IN (" . implode(',', array_fill(0, count($leads), '?')) . ")"); $s->execute($leads);
  if ((int)$s->fetch()['c'] !== count($leads)) fail('Unbekannte oder deaktivierte Person in der Übungsleitung');
  $inv = null; // aufgeboten: ohne die Übungsleitung (wird ohnehin nicht alarmiert); grp_ids = Einsatzgruppen (Issue #90), zusätzlich zu den Einzelpersonen
  $pg = idsIn($in['grp_ids'] ?? []);
  if ($pg) { $s = $db->prepare("SELECT COUNT(*) c FROM inc_groups WHERE active=1 AND id IN (" . qm($pg) . ")"); $s->execute($pg); if ((int)$s->fetch()['c'] !== count($pg)) fail('Unbekannte oder deaktivierte Einsatzgruppe'); }
  $pgj = $pg ? json_encode($pg) : null;
  if (($in['invite'] ?? null) !== null || $pg) {
    $inv = array_values(array_diff(array_unique(array_map('intval', (array)($in['invite'] ?? []))), $leads));
    if (!$inv && !$pg) fail('Mindestens eine Einsatzgruppe oder Person aufbieten oder «Alle» alarmieren');
    $s = $db->prepare("SELECT COUNT(*) c FROM users WHERE active=1 AND id IN (" . ($inv ? qm($inv) : 'NULL') . ")"); $s->execute($inv);
    if ($inv && (int)$s->fetch()['c'] !== count($inv)) fail('Unbekannte oder deaktivierte Person bei den Aufgebotenen');
    $inv = json_encode($inv);
  }
  $rec = empty($in['record']) ? 0 : 1; $anon = empty($in['public_anon']) ? 0 : 1;
  // feste Standorte (Issue #96): null = alle permanenten, sonst die gewählten (nur bekannte permanente)
  $pls = null; if (array_key_exists('places', $in) && $in['places'] !== null) { $ok = array_column(placesOf(null), 'id'); $pls = json_encode(array_values(array_intersect($ok, array_map('intval', (array)$in['places'])))); }
  $pk = kinds()[(int)($in['kind_id'] ?? 0)] ?? null; if (isset($in['kind_id']) && (!$pk || !$pk['plans'] || $pk['deleted'] || !$pk['active'])) fail('Dieser Einsatztyp erlaubt keine vorbereiteten Übungen');
  $pkid = $pk ? $pk['id'] : (($x = planKind([])) ? $x['id'] : null);
  // geplanter Sekundäreinsatz (Issue #164): doc = Einsatzplan, parent_id = Bezug (auch der laufende Einsatz; übernommen wird beim Start); fehlt doc = unverändert
  $docIn = array_key_exists('doc', $in); $doc = null; $par = null; $kk = $pkid ? kinds()[$pkid] : null;
  if ($docIn && $kk && $kk['sec']) { $d = planDocIn($in['doc']); $doc = $d ? json_encode($d, JSON_UNESCAPED_UNICODE) : null;
    if (!empty($in['parent_id'])) { if (!$kk['ref']) fail('Dieser Einsatztyp bezieht sich nicht auf einen früheren Einsatz'); $op = 0; if (!empty($in['id'])) { $q = $db->prepare("SELECT parent_id FROM ex_plans WHERE id=?"); $q->execute([(int)$in['id']]); $op = (int)($q->fetchColumn() ?: 0); }
      if ((int)$in['parent_id'] !== $op && !in_array((int)$in['parent_id'], array_column(secParents(true), 'id'), true)) fail(
'Der Einsatz für den Bezug wurde nicht gefunden'); $par = (int)$in['parent_id']; }
    elseif ($kk['ref'] === 2) fail('Dieser Einsatztyp verlangt einen Bezug auf einen früheren Einsatz'); }
  // Übungsplan und Anmeldung (Issue #169): plan_at/plan_end (Unix-Zeit, end nach Beginn), plan_loc, plan_info, sched, su_on, su_grp (null = alle), su_until, su_inv; fehlt = unverändert
  $tsIn = fn($k) => ($in[$k] ?? null) === null || $in[$k] === '' ? null : (int)$in[$k];
  $sch = ['plan_at' => $tsIn('plan_at'), 'plan_end' => $tsIn('plan_end'), 'plan_loc' => mb_substr(trim((string)($in['plan_loc'] ?? '')), 0, 200) ?: null, 'plan_info' => mb_substr(trim((string)($in['plan_info'] ?? '')), 0, 2000) ?: null,
    'sched' => empty($in['sched']) ? 0 : 1, 'su_on' => empty($in['su_on']) ? 0 : 1, 'su_grp' => ($in['su_grp'] ?? null) === null ? null : json_encode(idsIn($in['su_grp'])), 'su_until' => $tsIn('su_until'), 'su_inv' => empty($in['su_inv']) ? 0 : 1];
  if ($sch['plan_end'] !== null && ($sch['plan_at'] === null || $sch['plan_end'] < $sch['plan_at'])) fail('Das Ende muss nach dem Beginn liegen');
  if ($sch['su_on'] && !$sch['sched']) fail('Anmelden geht nur bei Übungen im Übungsplan');
  if ($sch['su_on'] && $sch['plan_at'] === null) fail('Für die Anmeldung braucht die Übung ein Datum');
  if ($sch['su_until'] !== null && $sch['plan_at'] !== null && $sch['su_until'] > $sch['plan_at']) fail('Der Anmeldeschluss muss vor dem Beginn liegen');
  $schSet = array_key_exists('sched', $in);
  // gemeinsame Übung (Issue #60): ext = {Partner-ID: [Gruppen-IDs dort]}, jleads = {Partner-ID: [Konten der Übungsleitung dort]}; fehlt = unverändert
  $xIn = array_key_exists('ext', $in); $xj = null; $xlj = null;
  if ($xIn) { $xl = fedJointCheck($pkid, $in['ext']); if (is_string($xl)) fail($xl, 403);
    if ($xl) { $pp = []; foreach (fedExtPartners(true) as $o) $pp[$o['org']] = array_column($o['people'] ?? [], 'gid'); $xe = []; $xld = [];
      foreach ($xl as [$o, $gs]) { $xe[(string)$o] = $gs; $l = array_values(array_unique(array_map('intval', (array)(($in['jleads'] ?? [])[$o] ?? ($in['jleads'] ?? [])[(string)$o] ?? []))));
        if (array_diff($l, $pp[$o] ?? [])) fail('Unbekannte Person in der Übungsleitung einer Partnerorganisation'); if ($l) $xld[(string)$o] = $l; }
      $xj = json_encode($xe); $xlj = $xld ? json_encode($xld) : null; } }
  if (!empty($in['id'])) {
    $s = $db->prepare("SELECT * FROM ex_plans WHERE id=? AND active=1"); $s->execute([(int)$in['id']]); $p = $s->fetch() ?: fail('Übung nicht gefunden', 404);
    if ($p['incident_id'] !== null) fail('Die Übung wurde bereits gestartet');
    $tok = empty($in['public']) ? null : ($p['public_token'] ?? bin2hex(random_bytes(16)));
    $db->prepare("UPDATE ex_plans SET title=?, message=?, leads=?, invite=?, grp_ids=?, record=?, public_token=?, public_anon=?, kind_id=?, places=? WHERE id=?")->execute([$title, $msg, json_encode($leads), $inv, $pgj, $rec, $tok, $anon, $pk ? $pk['id'] : ($p['kind_id'] ?? $pkid), array_key_exists('places', $in) ? $pls : $p['places'], $p['id']]);
    if ($docIn) $db->prepare("UPDATE ex_plans SET doc=?, parent_id=? WHERE id=?")->execute([$doc, $par, $p['id']]);
    if ($xIn) $db->prepare("UPDATE ex_plans SET ext=?, jleads=? WHERE id=?")->execute([$xj, $xlj, $p['id']]);
    if ($schSet) $db->prepare("UPDATE ex_plans SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($sch))) . " WHERE id=?")->execute([...array_values($sch), $p['id']]);
    out(['ok' => true, 'id' => (int)$p['id']]);
  }
  $db->prepare("INSERT INTO ex_plans(title,message,leads,invite,grp_ids,record,public_token,public_anon,created_by,created,kind_id,places,doc,parent_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$title, $msg, json_encode($leads), $inv, $pgj, $rec, empty($in['public']) ? null : bin2hex(random_bytes(16)), $anon, $uid, $now, $pkid, $pls, $doc, $par]);
  $nid = (int)$db->lastInsertId();
  if ($schSet) $db->prepare("UPDATE ex_plans SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($sch))) . " WHERE id=?")->execute([...array_values($sch), $nid]);
  if ($xIn) $db->prepare("UPDATE ex_plans SET ext=?, jleads=? WHERE id=?")->execute([$xj, $xlj, $nid]);
  out(['ok' => true, 'id' => $nid]);
 case 'ex/partners': plannerOnly(); // gemeinsame Übungen (Issue #60): Partnerorganisationen mit Einsatzgruppen, Typen und Personen für die Übungsleitung dort
  out(fedExtPartners(true));
 case 'ex/partner/plans': out(fedPartnerPlans()); // gemeinsame Übungen der Partner, in denen ich als Übungsleitung eingetragen bin (nur lesend)
 case 'ex/plan/copy': plannerOnly(); // als neue, noch nicht gestartete Übung kopieren (mit allen Elementen, nicht freigegeben)
  $s = $db->prepare("SELECT * FROM ex_plans WHERE id=? AND active=1"); $s->execute([(int)($in['id'] ?? 0)]); $p = $s->fetch() ?: fail('Übung nicht gefunden', 404);
  $db->prepare("INSERT INTO ex_plans(kind_id,title,message,leads,invite,grp_ids,record,public_token,public_anon,created_by,created,places,doc,parent_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$p['kind_id'], mb_substr('Kopie von ' . $p['title'], 0, 120), $p['message'], $p['leads'], $p['invite'], $p['grp_ids'], $p['record'], $p['public_token'] === null ? null : bin2hex(random_bytes(16)), $p['public_anon'], $uid, $now, $p['places'], $p['doc'], $p['parent_id']]);
  $nid = (int)$db->lastInsertId(); $map = []; $js = exInjects((int)$p['id']);
  $db->prepare("UPDATE ex_plans SET ext=?, jleads=? WHERE id=?")->execute([$p['ext'] ?? null, $p['jleads'] ?? null, $nid]); // gemeinsame Übung (Issue #60)
  // Übungsplan übernehmen (Issue #169), aber nicht im Plan zeigen, bis Datum und Angaben angepasst sind; Anmeldungen gehören zur alten Übung
  $db->prepare("UPDATE ex_plans SET plan_at=?, plan_end=?, plan_loc=?, plan_info=?, sched=0, su_on=?, su_grp=?, su_until=?, su_inv=? WHERE id=?")->execute([$p['plan_at'], $p['plan_end'], $p['plan_loc'], $p['plan_info'], $p['su_on'], $p['su_grp'], $p['su_until'], $p['su_inv'], $nid]);
  foreach (placesOf((int)$p['id'], true) as $f) { $db->prepare("INSERT INTO places(plan_id,name,descr,abbr,color,lat,lon,active,cat_id,pts,line,sort,props,src_ref,src_kind,src_data,src_at) VALUES(?,?,?,?,?,?,?,1,?,?,?,?,?,?,?,?,?)")->execute([$nid, $f['name'], $f['descr'], $f['abbr'], $f['color'], $f['lat'], $f['lon'], $f['cat_id'], $f['pts'] ? json_encode($f['pts']) : null, $f['line'], $f['sort'], json_encode($f['props']), $f['src_ref'], $f['src_kind'], $f['src_data'] === null ? null : json_encode($f['src_data'], JSON_UNESCAPED_UNICODE), $f['src_at']]);
    $npl = (int)$db->lastInsertId(); placeNavSet($npl, array_map(fn($n) => [$n['lat'], $n['lon'], $n['note']], $f['nav'])); $db->prepare("INSERT INTO place_docs(place_id,doc_id) SELECT ?,doc_id FROM place_docs WHERE place_id=?")->execute([$npl, $f['id']]); } // mit Eigenschaften, Navigationspunkten und Quelle (Issue #182)
  foreach ($js as $j) {
    $db->prepare("INSERT INTO ex_injects(plan_id,kind,label,name,descr,lat,lon,ago,auto,msg,role_id,abbr,color) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$nid, $j['kind'], $j['label'], $j['name'], $j['descr'], $j['lat'], $j['lon'], $j['ago'], $j['auto'], $j['msg'], $j['role_id'], $j['abbr'], $j['color']]);
    $map[$j['id']] = (int)$db->lastInsertId();
  }
  foreach ($js as $j) if ($j['ref_id'] !== null && isset($map[$j['ref_id']])) // Verweise erst danach, sie können auch auf spätere Elemente zeigen
    $db->prepare("UPDATE ex_injects SET ref_id=? WHERE id=?")->execute([$map[$j['ref_id']], $map[$j['id']]]);
  out(['ok' => true, 'id' => $nid]);
 case 'ex/plan/reset': plannerOnly(); // beendete Übung zurücksetzen: wieder vorbereitet, alle Elemente nicht freigegeben; die bisherige Durchführung bleibt mit Log und Replay erhalten
  $s = $db->prepare("SELECT p.*,i.ended_at FROM ex_plans p LEFT JOIN incidents i ON i.id=p.incident_id WHERE p.id=? AND p.active=1"); $s->execute([(int)($in['id'] ?? 0)]); $p = $s->fetch() ?: fail('Übung nicht gefunden', 404);
  if ($p['incident_id'] === null) fail('Diese Übung ist noch nicht durchgeführt');
  if ($p['ended_at'] === null) fail('Die Übung läuft noch. Zuerst in der Einsatz-App beenden.');
  $db->beginTransaction();
  $db->prepare("UPDATE ex_plans SET incident_id=NULL WHERE id=?")->execute([$p['id']]);
  $db->prepare("UPDATE ex_injects SET released=NULL, released_by=NULL, rescuee_id=NULL, ext_id=NULL WHERE plan_id=?")->execute([$p['id']]);
  $db->prepare("DELETE FROM ex_signups WHERE plan_id=?")->execute([$p['id']]); // Anmeldungen galten der bisherigen Durchführung (Issue #169)
  // der öffentliche Link gilt wieder für die nächste Durchführung (Warteseite), nicht mehr für die beendete
  if ($p['public_token'] !== null) $db->prepare("UPDATE incidents SET public_token=NULL WHERE id=?")->execute([$p['incident_id']]);
  $db->commit();
  logev((int)$p['incident_id'], $uid, 'ex', "setzt die vorbereitete Übung «{$p['title']}» für eine neue Durchführung zurück");
  out(['ok' => true]);
 case 'ex/plan/remove': plannerOnly(); // entfernen (nicht während sie läuft); gestartete bleiben im Einsatzlog erhalten
  $s = $db->prepare("SELECT p.*,i.ended_at FROM ex_plans p LEFT JOIN incidents i ON i.id=p.incident_id WHERE p.id=? AND p.active=1"); $s->execute([(int)($in['id'] ?? 0)]); $p = $s->fetch() ?: fail('Übung nicht gefunden', 404);
  if ($p['incident_id'] !== null && $p['ended_at'] === null) fail('Die Übung läuft noch');
  $db->prepare("UPDATE ex_plans SET active=0, public_token=CASE WHEN incident_id IS NULL THEN NULL ELSE public_token END WHERE id=?")->execute([$p['id']]);
  out(['ok' => true]);
 case 'ex/inject/save': plannerOnly(); // Element anlegen oder ändern (nur nicht freigegebene): plan_id, kind, label, lat, lon, ago, auto, msg; res: name, descr; seen: ref_id ('new' mit name/descr, 'unk' mit descr oder Element-ID); ext: name, descr, role_id, abbr, color; extdel: ref_id (ext-Element, ohne lat/lon)
  $s = $db->prepare("SELECT p.*,i.ended_at FROM ex_plans p LEFT JOIN incidents i ON i.id=p.incident_id WHERE p.id=? AND p.active=1"); $s->execute([(int)($in['plan_id'] ?? 0)]); $p = $s->fetch() ?: fail('Übung nicht gefunden', 404);
  if ($p['ended_at'] !== null) fail('Die Übung ist beendet');
  $kind = (string)($in['kind'] ?? ''); if (!isset(EX_KINDS[$kind])) fail('Unbekannte Art');
  $label = mb_substr(trim((string)($in['label'] ?? '')), 0, 120); if ($label === '') fail('Bezeichnung fehlt');
  $xk = $kind === 'ext' || $kind === 'extdel'; $ref = null;
  if ($kind === 'extdel') { // Standort wie die externe Einsatzkraft, die entfernt wird
    $s = $db->prepare("SELECT id,lat,lon FROM ex_injects WHERE id=? AND plan_id=? AND removed=0 AND kind='ext'"); $s->execute([(int)($in['ref_id'] ?? 0), $p['id']]); $x = $s->fetch() ?: fail('Externe Einsatzkraft dieser Übung wählen');
    $ref = (int)$x['id']; $la = (float)$x['lat']; $lo = (float)$x['lon'];
  } else [$la, $lo] = llIn($in['lat'] ?? null, $in['lon'] ?? null);
  $ago = $xk ? 0 : (($in['ago'] ?? null) === null || $in['ago'] === '' ? null : (int)$in['ago']); // NULL = die Übungsleitung gibt den Zeitpunkt bei der Freigabe ein; externe ohne PLS
  if ($ago !== null && ($ago < 0 || $ago > 1440)) fail('Zeitpunkt: 0 bis 1440 Minuten vor der Freigabe');
  // seen: ref_id = 'new' (neuer Rettling mit Name), 'unk' (unbekannter Rettling) oder ein Element, das einen Rettling erfasst (res oder seen ohne ref_id)
  $sm = $kind === 'seen' ? (string)($in['ref_id'] ?? '') : ''; $own = $kind === 'res' || $sm === 'new' || $sm === 'unk';
  $name = $kind === 'res' || $sm === 'new' || $kind === 'ext' ? mb_substr(trim((string)($in['name'] ?? '')), 0, 80) : null; if ($name === '') fail($kind === 'ext' ? 'Name fehlt' : 'Name des Rettlings fehlt');
  $descr = $own || $kind === 'ext' ? mb_substr(trim((string)($in['descr'] ?? '')), 0, $kind === 'ext' ? 500 : 1000) : null;
  $rid = $kind === 'ext' ? roleIn($in['role_id'] ?? null, ($pk0 = planKind($p)) ? $pk0['sec'] : 0) : null; [$ab, $co] = $kind === 'ext' ? extStyle($in) : [null, null];
  if ($kind === 'seen' && !$own) { $s = $db->prepare("SELECT id FROM ex_injects WHERE id=? AND id<>? AND plan_id=? AND removed=0 AND (kind='res' OR (kind='seen' AND ref_id IS NULL))"); $s->execute([(int)$sm, (int)($in['id'] ?? 0), $p['id']]); $ref = (int)(($s->fetch() ?: [])['id'] ?? 0) ?: fail('Rettling wählen: neu, unbekannt oder ein Rettling dieser Übung'); }
  $auto = ($in['auto'] ?? null) === null || $in['auto'] === '' ? null : (int)$in['auto']; // NULL = nur von Hand freigeben
  if ($auto !== null && ($auto < 0 || $auto > 1440)) fail('Automatische Freigabe: 0 bis 1440 Minuten nach dem Start');
  $msg = mb_substr(trim((string)($in['msg'] ?? '')), 0, 2000);
  $v = [$kind, $label, $name, $descr, $la, $lo, $ago, $auto, $msg === '' ? null : $msg, $ref, $rid, $ab, $co];
  // Elemente, auf die andere verweisen (Rettling: res, seen ohne ref_id; externe Einsatzkraft: ext), dürfen das nicht verlieren
  $prov = fn($k, $refNull) => $k === 'ext' ? 'ext' : ($k === 'res' || ($k === 'seen' && $refNull) ? 'res' : null);
  if (!empty($in['id'])) {
    $s = $db->prepare("SELECT * FROM ex_injects WHERE id=? AND plan_id=? AND removed=0"); $s->execute([(int)$in['id'], $p['id']]); $j = $s->fetch() ?: fail('Element nicht gefunden', 404);
    if ($j['released'] !== null) fail('Freigegebene Elemente lassen sich nicht mehr ändern');
    if ($prov($j['kind'], $j['ref_id'] === null) !== $prov($kind, $ref === null)) { $s = $db->prepare("SELECT COUNT(*) c FROM ex_injects WHERE ref_id=? AND removed=0"); $s->execute([$j['id']]); if ((int)$s->fetch()['c']) fail('Auf dieses Element verweisen andere Elemente; zuerst diese ändern'); }
    $db->prepare("UPDATE ex_injects SET kind=?, label=?, name=?, descr=?, lat=?, lon=?, ago=?, auto=?, msg=?, ref_id=?, role_id=?, abbr=?, color=? WHERE id=?")->execute([...$v, $j['id']]);
    if ($kind === 'ext') $db->prepare("UPDATE ex_injects SET lat=?, lon=? WHERE ref_id=? AND kind='extdel'")->execute([$la, $lo, $j['id']]); // Entfernen am selben Ort
    out(['ok' => true]);
  }
  $db->prepare("INSERT INTO ex_injects(kind,label,name,descr,lat,lon,ago,auto,msg,ref_id,role_id,abbr,color,plan_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([...$v, $p['id']]);
  out(['ok' => true, 'id' => (int)$db->lastInsertId()]); // id: Übernehmen von Vorschlägen des AI-Assistenten verweist darauf
 case 'ex/inject/remove': plannerOnly(); // nur nicht freigegebene
  $s = $db->prepare("SELECT * FROM ex_injects WHERE id=? AND removed=0"); $s->execute([(int)($in['id'] ?? 0)]); $j = $s->fetch() ?: fail('Element nicht gefunden', 404);
  if ($j['released'] !== null) fail('Freigegebene Elemente lassen sich nicht entfernen');
  $s = $db->prepare("SELECT COUNT(*) c FROM ex_injects WHERE ref_id=? AND removed=0"); $s->execute([$j['id']]); if ((int)$s->fetch()['c']) fail('Auf dieses Element verweisen andere Elemente; zuerst diese entfernen');
  $db->prepare("UPDATE ex_injects SET removed=1 WHERE id=?")->execute([$j['id']]);
  out(['ok' => true]);

 }
 fail('Unbekannte Route', 404);
}
