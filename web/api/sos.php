<?php
// Notruf SOS (Issue #240)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in sosRoute() (vor dem switch aufgerufen).

// Notruf (SOS, Issue #240): Einstellung sos. to = wer alarmiert wird (near = Einsatzleitung und Teilnehmende im Umkreis, lead = nur die Einsatzleitung, all = alle Teilnehmenden),
// radius_km = Umkreis bei near (Teilnehmende ohne Standort erhalten ihn nicht), hold = Sekunden langer Druck, countdown = Sekunden zum Abbrechen (0 = sofort),
// conf = Ton in der Live-Konferenz und beim Mithören des Funks (auch auf der Gastseite funk.html)
const SOS_DEFAULT = ['to' => 'near', 'radius_km' => 2, 'hold' => 2, 'countdown' => 5, 'conf' => 1];
const SOS_TO = ['near' => 'Einsatzleitung und Teilnehmende im Umkreis', 'lead' => 'Nur die Einsatzleitung', 'all' => 'Alle Teilnehmenden'];
function sosIn($v) { $d = SOS_DEFAULT; if (!is_array($v)) $v = []; $n = fn($k, $lo, $hi) => isset($v[$k]) && is_numeric($v[$k]) ? max($lo, min($hi, round((float)$v[$k], 1))) : $d[$k];
  return ['to' => isset($v['to']) && is_string($v['to']) && isset(SOS_TO[$v['to']]) ? $v['to'] : $d['to'], 'radius_km' => $n('radius_km', 0.1, 50), 'hold' => (int)$n('hold', 1, 5), 'countdown' => (int)$n('countdown', 0, 10),
    'conf' => array_key_exists('conf', $v) ? (int)!empty($v['conf']) : $d['conf']]; }
function sosCfg() { static $c = null; return $c ??= sosIn(json_decode(setting('sos', ''), true)); }
// Notruf (SOS, Issue #240): Empfänger je nach Einstellung (sosCfg.to): near = Einsatzleitung und Teilnehmende im Umkreis radius_km um den
// Standort des Notrufs (ohne Standort alle Teilnehmenden), lead = nur die Einsatzleitung, all = alle Teilnehmenden; nie die auslösende Person.
// Einsatzleitung wie canManage, aber für andere Personen: Einrückoption mit lead_rights, Spezialrolle mit is_lead, Ersteller, Recht inc_lead, Übungsleitung.
function sosLeadIds($inc) { global $db; $id = (int)$inc['id']; $out = [];
  $s = $db->prepare("SELECT p.user_id,p.mode,p.role_id,r.is_lead FROM participants p LEFT JOIN roles r ON r.id=p.role_id WHERE p.incident_id=? AND p.mode<>'declined' AND p.left_at IS NULL AND p.user_id>0"); $s->execute([$id]);
  foreach ($s->fetchAll() as $p) { $u = (int)$p['user_id'];
    if (leadMode($p['mode']) || (int)($p['is_lead'] ?? 0) || $u === (int)$inc['created_by'] || in_array('inc_lead', permsOf(userRoles($u)), true)) $out[] = $u; }
  $pl = exPlan($inc); if ($pl) $out = array_merge($out, exLeads($pl));
  return array_values(array_unique(array_merge($out, array_map('intval', fedJointLeads($id))))); }
function sosParts($incId) { global $db; $s = $db->prepare("SELECT user_id,lat,lon FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL AND user_id>0"); $s->execute([(int)$incId]); return $s->fetchAll(); }
function sosRecipients($inc, $row) { $c = sosCfg(); $lead = sosLeadIds($inc); $ids = $lead;
  if ($c['to'] !== 'lead') foreach (sosParts($inc['id']) as $p) { $u = (int)$p['user_id'];
    if ($c['to'] === 'all' || $row['lat'] === null || $p['lat'] === null || hav((float)$row['lat'], (float)$row['lon'], (float)$p['lat'], (float)$p['lon']) <= $c['radius_km'] * 1000) $ids[] = $u; }
  return array_values(array_diff(array_unique($ids), [(int)$row['user_id']])); }
function sosRow($id) { global $db; $s = $db->prepare("SELECT * FROM sos WHERE id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: null; }
function sosUname($u) { global $db; if (!$u) return null; $s = $db->prepare("SELECT name FROM users WHERE id=?"); $s->execute([(int)$u]); $n = $s->fetchColumn(); $s->closeCursor(); return $n === false ? null : $n; }
function sosActive($incId) { global $db; $s = $db->prepare("SELECT * FROM sos WHERE incident_id=? AND ended_at IS NULL ORDER BY id"); $s->execute([(int)$incId]); return $s->fetchAll(); }
// Liste für incident/state: to_me = die angemeldete Person wird alarmiert (Vollbild)
function sosPub($inc) { global $uid; if (!feature($inc, 'sos')) return [];
  return array_map(function ($r) use ($inc, $uid) { $r = ints($r, ['id', 'user_id', 'at', 'loc_at', 'ack_by', 'ack_at']);
    return ['id' => $r['id'], 'user_id' => $r['user_id'], 'name' => sosUname($r['user_id']), 'at' => $r['at'], 'lat' => $r['lat'] === null ? null : (float)$r['lat'], 'lon' => $r['lon'] === null ? null : (float)$r['lon'], 'loc_at' => $r['loc_at'],
      'ack_by' => $r['ack_by'], 'ack_name' => sosUname($r['ack_by']), 'ack_at' => $r['ack_at'], 'mine' => $r['user_id'] === $uid ? 1 : 0, 'to_me' => in_array($uid, sosRecipients($inc, $r), true) ? 1 : 0]; }, sosActive($inc['id'])); }
function sosCfgPub() { $c = sosCfg(); return ['hold' => $c['hold'], 'countdown' => $c['countdown'], 'conf' => $c['conf'], 'radius_km' => $c['radius_km'], 'to' => $c['to']]; }
function sosPush($inc, $row, $end = false) { $n = sosUname($row['user_id']) ?? 'Einsatzkraft';
  pushTo(sosRecipients($inc, $row), $end ? ['t' => 'SOS beendet', 'b' => $n . ': Notruf beendet', 'tag' => 'x:' . $row['id']] + pushLvl('normal')
    : ['t' => 'SOS', 'up' => 1, 'b' => $n . ' braucht Hilfe (Notruf)', 'tag' => 'x:' . $row['id']] + pushLvl('crit')); }
// Notrufe beenden (Einsatzende, Austritt, Entfernen); $u = nur die der Person
function sosEndAll($inc, $u = null, $by = null, $why = '') { global $db, $now; foreach (sosActive($inc['id']) as $r) { if ($u !== null && (int)$r['user_id'] !== (int)$u) continue;
  $db->prepare("UPDATE sos SET ended_at=?,ended_by=? WHERE id=? AND ended_at IS NULL")->execute([$now, $by, $r['id']]);
  logev($inc['id'], $by, 'sos', 'Notruf von ' . (sosUname($r['user_id']) ?? 'Einsatzkraft') . ' beendet' . $why); sosPush($inc, $r, true); } }

// Routen: incident/sos, incident/sos/ack
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function sosRoute($route) { global $db, $id, $in, $inc, $la, $lo, $me, $now, $p, $r, $uid, $x;
 switch ($route) {
 default: return;
 case 'incident/sos': // on=1: auslösen (lat/lon des Geräts, sonst Standort der Teilnahme); on=0: eigenen beenden; id: Notruf beenden (eigener oder Einsatzleitung)
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!empty($in['on'])) {
    if (!isActivePart((int)$inc['id'])) fail('Notruf nur mit Teilnahme am Einsatz', 403);
    foreach (sosActive($inc['id']) as $r) if ((int)$r['user_id'] === $uid) out(['ok' => true, 'id' => (int)$r['id']]); // läuft schon
    $p = part($inc['id']); $la = isset($in['lat']) && is_numeric($in['lat']) ? (float)$in['lat'] : ($p['lat'] !== null ? (float)$p['lat'] : null); $lo = isset($in['lon']) && is_numeric($in['lon']) ? (float)$in['lon'] : ($p['lon'] !== null ? (float)$p['lon'] : null);
    if ($la === null || $lo === null || abs($la) > 90 || abs($lo) > 180) { $la = null; $lo = null; }
    $db->prepare("INSERT INTO sos(incident_id,user_id,at,lat,lon,loc_at) VALUES(?,?,?,?,?,?)")->execute([$inc['id'], $uid, $now, $la, $lo, $la === null ? null : $now]); $id = (int)$db->lastInsertId();
    if ($la !== null && $p['mode'] !== 'declined' && modeShares($p['mode'])) $db->prepare("UPDATE participants SET lat=?,lon=?,loc_at=? WHERE incident_id=? AND user_id=?")->execute([$la, $lo, $now, $inc['id'], $uid]);
    logev($inc['id'], $uid, 'sos', 'löst einen Notruf (SOS) aus' . ($la !== null ? sprintf(' bei %.5f, %.5f', $la, $lo) : ' (ohne Standort)'));
    $r = sosRow($id); sosPush($inc, $r); alog('warn', 'inc', 'Notruf ausgelöst', ['id' => (int)$inc['id'], 'n' => count(sosRecipients($inc, $r))]);
    out(['ok' => true, 'id' => $id]);
  }
  $r = isset($in['id']) ? sosRow($in['id']) : null;
  if (!$r) foreach (sosActive($inc['id']) as $x) if ((int)$x['user_id'] === $uid) $r = $x;
  if (!$r || (int)$r['incident_id'] !== (int)$inc['id']) fail('Kein laufender Notruf', 404);
  if ($r['ended_at'] !== null) out(['ok' => true]);
  if ((int)$r['user_id'] !== $uid && !canManage($inc)) fail('Beenden kann nur die auslösende Person oder die Einsatzleitung', 403);
  $db->prepare("UPDATE sos SET ended_at=?,ended_by=? WHERE id=? AND ended_at IS NULL")->execute([$now, $uid, $r['id']]);
  logev($inc['id'], $uid, 'sos', (int)$r['user_id'] === $uid ? 'beendet den eigenen Notruf' : 'beendet den Notruf von ' . (sosUname($r['user_id']) ?? 'Einsatzkraft'));
  sosPush($inc, $r, true); out(['ok' => true]);

 case 'incident/sos/ack': // Notruf quittieren: id; die erste Quittung bleibt in ack_by, jede steht im Log
  $inc = activeIncident(); $r = $inc ? sosRow($in['id'] ?? 0) : null; if (!$r || (int)$r['incident_id'] !== (int)$inc['id'] || $r['ended_at'] !== null) fail('Kein laufender Notruf', 404);
  if ((int)$r['user_id'] === $uid) fail('Den eigenen Notruf kann man nicht quittieren');
  if (!isActivePart((int)$inc['id']) && !canManage($inc)) fail('Nur Teilnehmende können einen Notruf quittieren', 403);
  $db->prepare("UPDATE sos SET ack_by=?,ack_at=? WHERE id=? AND ack_by IS NULL")->execute([$uid, $now, $r['id']]);
  logev($inc['id'], $uid, 'sos', 'quittiert den Notruf von ' . (sosUname($r['user_id']) ?? 'Einsatzkraft'));
  pushTo([(int)$r['user_id']], ['t' => 'SOS quittiert', 'b' => ($me['name'] ?? 'Jemand') . ' hat deinen Notruf gesehen', 'tag' => 'y:' . $r['id']] + pushLvl('high'));
  out(['ok' => true]);

 }
 fail('Unbekannte Route', 404);
}
