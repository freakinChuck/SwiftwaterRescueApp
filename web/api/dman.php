<?php
/* ---------- Totmann-Funktion (Issue #242) ----------
 Eingebunden von index.php nach der Wasserzeit. Fällt eine Einsatzkraft aus (Sturz, Bewusstlosigkeit) und kann keinen Notruf auslösen, soll das trotzdem auffallen.
 Funktion «dman» in FEATURES (je Einsatztyp), Routen in FEATURE_ROUTES. Einstellung dman (Verwaltung → Funktionen → «Totmann», Recht cfg_func).
 Überwacht werden nur Teilnehmende mit geteiltem Standort, deren Spezialrolle (roles) oder Einrückoption (modes) eingeschaltet ist oder deren Wasserzeit läuft (water);
 so lösen bewusst stillstehende Posten (Sicherungsposten) keinen Fehlalarm aus, solange ihre Rolle nicht gewählt ist.
 - Stillstand: Meldungen treffen weiter ein, die Person hat sich aber still_min lang nicht mehr als still_m bewegt (Anker participants.dm_lat/dm_lon/dm_at,
   der Bewegungssensor der nativen App setzt ihn mit mv=1 ebenfalls zurück). Zuerst Rückfrage an die Person («Alles in Ordnung?», Stufe high),
   ohne Antwort nach reply_s Meldung an die Einsatzleitung mit letztem Standort, nach weiteren sos_s automatisch ein Notruf (sos.php), 0 = nie.
 - Kein Kontakt: seit lost_min keine Standortmeldung (Funkloch, Akku, Ausfall): mildere Meldung an die Einsatzleitung (Stufe lost_lvl), keine Rückfrage und kein Notruf.
 Ausgewertet bei jedem Polling (incident/state) wie wtCheck, ohne Cron, höchstens alle DM_CHK_S je Einsatz (Sperre über incidents.dm_chk).
 Tabelle dman (eine offene Meldung je Person). Push-Schlüssel d:<id> (Rückfrage), d:<id>:e (an die Einsatzleitung), d:<id>:l (kein Kontakt). */

foreach ([
  // kind still|lost; lat/lon/loc_at = letzter Standort; esc_at = an die Einsatzleitung gemeldet; sos_id = daraus ausgelöster Notruf;
  // end_why ok (Person) | lead (Einsatzleitung) | moved | contact | sos | off (nicht mehr überwacht) | left (Austritt, Einsatzende)
  "CREATE TABLE IF NOT EXISTS dman(id $ai, incident_id INT, user_id INT, kind $tx, at BIGINT, lat DOUBLE NULL, lon DOUBLE NULL, loc_at BIGINT NULL, esc_at BIGINT NULL, sos_id INT NULL,
    ended_at BIGINT NULL, ended_by INT NULL, end_why TEXT NULL)",
] as $s) $db->exec($s);
try { $db->exec("CREATE INDEX dman_inc ON dman(incident_id,ended_at)"); } catch (Throwable $e) {}
// participants: Anker der Bewegung (dm_lat/dm_lon seit dm_at), dm_on = seit wann überwacht; incidents.dm_chk = letzte Prüfung (Sperre)
foreach (['participants' => ['dm_lat DOUBLE NULL', 'dm_lon DOUBLE NULL', 'dm_at BIGINT NULL', 'dm_on BIGINT NULL'], 'incidents' => ['dm_chk BIGINT NULL']] as $t => $cs)
  foreach ($cs as $c) { try { $db->exec("ALTER TABLE $t ADD COLUMN $c"); } catch (Throwable $e) {} }
// Die Funktion ist standardmässig aus: einmalig bei allen Einsatztypen in feat_off aufnehmen (Sperrzeile dman_off_mig). Neue Einsatztypen
// übernehmen die Funktionen von ihrer Vorlage, die Einsatztypen der Erstinstallation entstehen vorher in index.php.
if (setting('dman_off_mig', '') === '') {
  $db->beginTransaction();
  try { $db->exec("INSERT INTO settings(k,v) VALUES('dman_off_mig','1')");
    $st = $db->prepare("UPDATE inc_kinds SET feat_off=? WHERE id=?");
    foreach ($db->query("SELECT id, feat_off FROM inc_kinds")->fetchAll() as $k) {
      $o = json_decode($k['feat_off'] ?? '[]', true) ?: [];
      if (!in_array('dman', $o, true)) { $o[] = 'dman'; $st->execute([json_encode(array_values($o)), (int)$k['id']]); } }
    $db->commit(); } catch (Throwable $e) { $db->rollBack(); } }

const DM_DEFAULT = ['roles' => [], 'modes' => [], 'water' => 1, 'still_min' => 5, 'still_m' => 20, 'reply_s' => 60, 'sos_s' => 60, 'lost' => 1, 'lost_min' => 5, 'lost_lvl' => 'normal', 'motion' => 1];
const DM_NUM = ['still_min' => [1, 60, 'Rückfrage nach Stillstand von (min)'], 'still_m' => [5, 200, 'Als Stillstand gilt eine Bewegung unter (m)'], 'reply_s' => [15, 600, 'Zeit für die Antwort (s)'],
  'sos_s' => [0, 1800, 'Danach automatisch ein Notruf nach (s, 0 = nie)'], 'lost_min' => [1, 60, '«Kein Kontakt» ohne Standortmeldung seit (min)']];
const DM_LVL = ['crit', 'high', 'normal', 'low'];
const DM_CHK_S = 5; // höchstens so oft je Einsatz prüfen
const DM_ALERT_S = 900; // Meldungen so lange in incident/state (für Geräte ohne Push), die Geräte entdoppeln über den Schlüssel

function dmIn($v) { $d = DM_DEFAULT; if (!is_array($v)) $v = []; $r = [];
  $r['roles'] = array_values(array_unique(array_map('intval', array_filter((array)($v['roles'] ?? []), 'is_numeric'))));
  $r['modes'] = array_values(array_unique(array_filter((array)($v['modes'] ?? []), fn($x) => is_string($x) && $x !== '' && strlen($x) <= 64)));
  foreach (['water', 'lost', 'motion'] as $k) $r[$k] = array_key_exists($k, $v) ? (int)!empty($v[$k]) : $d[$k];
  foreach (DM_NUM as $k => [$lo, $hi]) $r[$k] = isset($v[$k]) && is_numeric($v[$k]) ? (int)max($lo, min($hi, round((float)$v[$k]))) : $d[$k];
  $r['lost_lvl'] = isset($v['lost_lvl']) && in_array($v['lost_lvl'], DM_LVL, true) ? $v['lost_lvl'] : $d['lost_lvl']; return $r; }
function dmCfg() { static $c = null; return $c ?? ($c = dmIn(json_decode((string)setting('dman', ''), true))); }
function dmName($u) { return sosUname($u) ?? 'Einsatzkraft'; }
function dmMin($s) { return max(1, (int)floor(max(0, $s) / 60)); }

// Grund der Überwachung einer Teilnahme (Text für das Log) oder null
function dmWhy($inc, $p) { $c = dmCfg();
  if (!$p || (int)$p['user_id'] <= 0 || $p['left_at'] !== null || $p['mode'] === 'declined' || !modeShares($p['mode'])) return null;
  if ($p['role_id'] !== null && in_array((int)$p['role_id'], $c['roles'], true)) return 'Spezialrolle';
  if (in_array((string)$p['mode'], $c['modes'], true)) return 'Einrückoption';
  if ($c['water'] && feature($inc, 'wtime') && wtRunning($p['id'])) return 'im Wasser';
  return null; }
function dmOpen($incId, $u = null) { global $db; $s = $db->prepare("SELECT * FROM dman WHERE incident_id=? AND ended_at IS NULL" . ($u !== null ? ' AND user_id=' . (int)$u : '') . " ORDER BY id"); $s->execute([(int)$incId]); return $s->fetchAll(); }
function dmRow($id) { global $db; $s = $db->prepare("SELECT * FROM dman WHERE id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: null; }
function dmLeads($inc, $u) { return array_values(array_diff(sosLeadIds($inc), [(int)$u])); }
function dmWhere($r) { return $r['lat'] === null ? 'ohne Standort' : sprintf('letzter Standort %.5f, %.5f', (float)$r['lat'], (float)$r['lon']); }
function dmAsk($m) { return "Du hast dich seit $m min nicht mehr bewegt. Bitte «OK» antippen, sonst wird die Einsatzleitung alarmiert."; }

// Standortmeldung (incident/location, $p = Teilnahme vor der Meldung): Anker nachführen, offene Meldungen beenden bzw. ihren Standort nachführen.
// acc = Genauigkeit (nativ): eine Bewegung zählt erst über der Ungenauigkeit, damit springende Positionen den Stillstand nicht verdecken.
function dmLoc($inc, $p, $la, $lo, $in) { global $db, $now; if (!feature($inc, 'dman')) return; $c = dmCfg();
  $acc = isset($in['acc']) && is_numeric($in['acc']) ? (float)$in['acc'] : 0;
  $mv = $p['dm_at'] === null || $p['dm_lat'] === null || hav((float)$p['dm_lat'], (float)$p['dm_lon'], $la, $lo) > max($c['still_m'], min($acc, 100)) || ($c['motion'] && !empty($in['mv']));
  if ($mv) $db->prepare("UPDATE participants SET dm_lat=?,dm_lon=?,dm_at=? WHERE id=?")->execute([$la, $lo, $now, (int)$p['id']]);
  foreach (dmOpen($inc['id'], (int)$p['user_id']) as $r) {
    if ($r['kind'] === 'lost') dmEnd($inc, $r, null, 'contact');
    elseif ($mv && $r['sos_id'] === null) dmEnd($inc, $r, null, 'moved');
    else $db->prepare("UPDATE dman SET lat=?,lon=?,loc_at=? WHERE id=?")->execute([$la, $lo, $now, (int)$r['id']]); } }

function dmNew($inc, $p, $kind, $why) { global $db, $now; $u = (int)$p['user_id']; $c = dmCfg();
  $la = $p['lat'] === null ? null : (float)$p['lat']; $lo = $p['lon'] === null ? null : (float)$p['lon'];
  $db->prepare("INSERT INTO dman(incident_id,user_id,kind,at,lat,lon,loc_at) VALUES(?,?,?,?,?,?,?)")->execute([(int)$inc['id'], $u, $kind, $now, $la, $lo, $p['loc_at'] === null ? null : (int)$p['loc_at']]);
  $id = (int)$db->lastInsertId(); $r = dmRow($id);
  if ($kind === 'still') { $m = dmMin($now - (int)($p['dm_at'] ?? $p['dm_on'])); $m = max($m, $c['still_min']);
    logev($inc['id'], $u, 'dman', "bewegt sich seit $m min nicht mehr (Totmann, $why): Rückfrage an die Person");
    pushTo([$u], ['t' => 'Alles in Ordnung?', 'b' => dmAsk($m), 'tag' => 'd:' . $id] + pushLvl('high')); }
  else { $m = max(dmMin($now - (int)$p['loc_at']), $c['lost_min']);
    logev($inc['id'], $u, 'dman', "kein Kontakt seit $m min (Totmann, $why; " . dmWhere($r) . ')');
    pushTo(dmLeads($inc, $u), ['t' => 'Kein Kontakt', 'b' => dmName($u) . ": seit $m min keine Standortmeldung", 'tag' => 'd:' . $id . ':l'] + pushLvl($c['lost_lvl'])); }
  alog('info', 'inc', 'Totmann ' . ($kind === 'still' ? 'Rückfrage' : 'kein Kontakt'), ['id' => (int)$inc['id']]); }

// Meldung beenden; $by = wer (NULL = automatisch). Beim Abschluss durch die Person oder die Einsatzleitung beginnt der Stillstand neu.
function dmEnd($inc, $r, $by, $why) { global $db, $now; $u = (int)$r['user_id'];
  $s = $db->prepare("UPDATE dman SET ended_at=?,ended_by=?,end_why=? WHERE id=? AND ended_at IS NULL"); $s->execute([$now, $by, $why, (int)$r['id']]); if (!$s->rowCount()) return;
  if (in_array($why, ['ok', 'lead'], true)) $db->prepare("UPDATE participants SET dm_at=? WHERE incident_id=? AND user_id=?")->execute([$now, (int)$r['incident_id'], $u]);
  $txt = ['ok' => 'meldet sich: alles in Ordnung', 'moved' => 'bewegt sich wieder', 'contact' => 'meldet sich wieder (Standort)'][$why] ?? null;
  if ($why === 'lead') logev($inc['id'], $by, 'dman', 'hat Kontakt mit ' . dmName($u) . ' (Totmann-Meldung beendet)');
  elseif ($txt) logev($inc['id'], $u, 'dman', $txt . ' (Totmann)');
  // wer gewarnt wurde, erfährt, dass es vorbei ist (derselbe Schlüssel ersetzt die Meldung)
  if ($why !== 'sos' && ($r['esc_at'] !== null || $r['kind'] === 'lost')) {
    $tag = 'd:' . (int)$r['id'] . ($r['kind'] === 'lost' ? ':l' : ':e');
    pushTo(array_diff(dmLeads($inc, $u), [(int)$by]), ['t' => 'Totmann beendet', 'b' => dmName($u) . ': ' . ($why === 'lead' ? 'Kontakt hergestellt' : ($txt ?? 'nicht mehr überwacht')), 'tag' => $tag] + pushLvl('normal')); } }
// alle offenen beenden (Austritt, Entfernen, Einsatzende), ohne Log
function dmEndAll($inc, $u = null) { global $db, $now; $db->prepare("UPDATE dman SET ended_at=?,end_why='left' WHERE incident_id=? AND ended_at IS NULL" . ($u !== null ? ' AND user_id=' . (int)$u : ''))->execute([$now, (int)$inc['id']]); }

// offene Rückfrage weiterführen: ohne Antwort an die Einsatzleitung, danach Notruf
function dmStep($inc, $r) { global $db, $now; $c = dmCfg(); if ($r['kind'] !== 'still') return; $u = (int)$r['user_id'];
  if ($r['esc_at'] === null) { if ($now - (int)$r['at'] < $c['reply_s']) return;
    $s = $db->prepare("UPDATE dman SET esc_at=? WHERE id=? AND esc_at IS NULL"); $s->execute([$now, (int)$r['id']]); if (!$s->rowCount()) return;
    logev($inc['id'], $u, 'dman', 'antwortet nicht auf die Rückfrage (Totmann, ' . dmWhere($r) . '): Einsatzleitung alarmiert');
    pushTo(dmLeads($inc, $u), ['t' => 'Totmann', 'b' => dmName($u) . ' bewegt sich nicht und antwortet nicht. Bitte Kontakt aufnehmen.', 'tag' => 'd:' . (int)$r['id'] . ':e'] + pushLvl('high'));
    alog('warn', 'inc', 'Totmann ohne Antwort', ['id' => (int)$inc['id']]); return; }
  if (!$c['sos_s'] || $r['sos_id'] !== null || !feature($inc, 'sos') || $now - (int)$r['esc_at'] < $c['sos_s']) return;
  foreach (sosActive($inc['id']) as $x) if ((int)$x['user_id'] === $u) { $db->prepare("UPDATE dman SET sos_id=? WHERE id=?")->execute([(int)$x['id'], (int)$r['id']]); dmEnd($inc, $r, null, 'sos'); return; } // läuft schon
  $db->prepare("INSERT INTO sos(incident_id,user_id,at,lat,lon,loc_at) VALUES(?,?,?,?,?,?)")->execute([(int)$inc['id'], $u, $now, $r['lat'], $r['lon'], $r['loc_at']]); $sid = (int)$db->lastInsertId();
  $db->prepare("UPDATE dman SET sos_id=? WHERE id=?")->execute([$sid, (int)$r['id']]);
  logev($inc['id'], $u, 'sos', 'Notruf automatisch ausgelöst (Totmann: keine Bewegung und keine Antwort, ' . dmWhere($r) . ')');
  $x = sosRow($sid); sosPush($inc, $x); alog('warn', 'inc', 'Notruf durch Totmann ausgelöst', ['id' => (int)$inc['id'], 'n' => count(sosRecipients($inc, $x))]);
  dmEnd($inc, $r, null, 'sos'); }

// Prüfung bei jedem incident/state (Sperre über incidents.dm_chk)
function dmCheck($inc) { global $db, $now; $c = dmCfg(); $id = (int)$inc['id'];
  $s = $db->prepare("UPDATE incidents SET dm_chk=? WHERE id=? AND (dm_chk IS NULL OR dm_chk<=?)"); $s->execute([$now, $id, $now - DM_CHK_S]); if (!$s->rowCount()) return;
  $open = []; foreach (dmOpen($id) as $r) $open[(int)$r['user_id']] = $r;
  $sos = array_map(fn($x) => (int)$x['user_id'], sosActive($id)); // läuft ein Notruf, gibt es keine weitere Rückfrage
  $q = $db->prepare("SELECT * FROM participants WHERE incident_id=? AND user_id>0"); $q->execute([$id]);
  foreach ($q->fetchAll() as $p) { $u = (int)$p['user_id']; $r = $open[$u] ?? null; $why = dmWhy($inc, $p);
    if (!$why) { if ($p['dm_on'] !== null) $db->prepare("UPDATE participants SET dm_on=NULL WHERE id=?")->execute([(int)$p['id']]);
      if ($r && $r['sos_id'] === null) dmEnd($inc, $r, null, 'off'); continue; }
    if ($p['dm_on'] === null) { $db->prepare("UPDATE participants SET dm_on=? WHERE id=?")->execute([$now, (int)$p['id']]); $p['dm_on'] = $now; }
    if ($r) { dmStep($inc, $r); continue; }
    if ($p['loc_at'] === null || in_array($u, $sos, true)) continue; // noch nie gemeldet bzw. Notruf läuft
    $on = (int)$p['dm_on']; $loc = max((int)$p['loc_at'], $on); $still = max((int)($p['dm_at'] ?? $on), $on);
    if ($now - $loc >= $c['lost_min'] * 60) { if ($c['lost']) dmNew($inc, $p, 'lost', $why); }
    elseif ($now - $still >= $c['still_min'] * 60) dmNew($inc, $p, 'still', $why); } }

// incident/state: [dman, alerts]. list = offene Meldungen (eigene Rückfrage; der Einsatzleitung alle), watch = ich werde überwacht (Hinweis, Bewegungssensor)
function dmState($inc) { global $uid, $now, $db; dmCheck($inc); $c = dmCfg(); $lead = canManage($inc); $list = []; $al = [];
  foreach (dmOpen($inc['id']) as $r) { $r = ints($r, ['id', 'user_id', 'at', 'loc_at', 'esc_at']); $mine = $r['user_id'] === $uid;
    if (!$mine && !$lead) continue; if ($mine && $r['kind'] !== 'still') continue;
    $nm = dmName($r['user_id']);
    $list[] = ['id' => $r['id'], 'user_id' => $r['user_id'], 'name' => $nm, 'kind' => $r['kind'], 'at' => $r['at'], 'due' => $r['at'] + $c['reply_s'], 'esc' => $r['esc_at'] !== null ? 1 : 0,
      'lat' => $r['lat'] === null ? null : (float)$r['lat'], 'lon' => $r['lon'] === null ? null : (float)$r['lon'], 'loc_at' => $r['loc_at'], 'mine' => $mine ? 1 : 0];
    if ($now - $r['at'] > DM_ALERT_S + $c['reply_s']) continue;
    if ($mine) $al[] = ['tag' => 'd:' . $r['id'], 't' => 'Alles in Ordnung?', 'b' => dmAsk($c['still_min'] + intdiv(max(0, $now - $r['at']), 60)), 'lvl' => 'high'];
    elseif ($r['kind'] === 'lost') $al[] = ['tag' => 'd:' . $r['id'] . ':l', 't' => 'Kein Kontakt', 'b' => $nm . ': keine Standortmeldung seit ' . dmMin($now - (int)($r['loc_at'] ?? $r['at'])) . ' min', 'lvl' => $c['lost_lvl']];
    elseif ($r['esc_at'] !== null) $al[] = ['tag' => 'd:' . $r['id'] . ':e', 't' => 'Totmann', 'b' => $nm . ' bewegt sich nicht und antwortet nicht. Bitte Kontakt aufnehmen.', 'lvl' => 'high']; }
  $p = part($inc['id']);
  return [['list' => $list, 'watch' => dmWhy($inc, $p) ? 1 : 0, 'motion' => $c['motion'], 'still_min' => $c['still_min'], 'reply_s' => $c['reply_s'], 'sos_s' => feature($inc, 'sos') ? $c['sos_s'] : 0], $al]; }

// Routen (aufgerufen vor dem switch, beendet die Anfrage bei eigenen Routen)
function dmRoute($route) { global $db, $in, $uid, $now;
  if (!str_starts_with($route, 'dman/') && !str_starts_with($route, 'incident/dman/')) return;
  switch ($route) {
  case 'dman/cfg': need('cfg_func');
    out(['cfg' => dmCfg(), 'def' => DM_DEFAULT, 'num' => DM_NUM, 'lvls' => array_intersect_key(ALARM_LEVELS, array_flip(DM_LVL)), 'cats' => SEC_CATS,
      'roles' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'sec' => (int)$r['sec'], 'post' => (int)$r['is_post']], $db->query("SELECT id,name,sec,is_post FROM roles WHERE active=1 ORDER BY sec,name")->fetchAll()),
      'modes' => array_map(fn($m) => ['code' => $m['code'], 'name' => $m['name'], 'sec' => (int)$m['sec'], 'share' => (int)$m['share_location']], $db->query("SELECT code,name,sec,share_location FROM modes WHERE active=1 ORDER BY sec,id")->fetchAll())]);
  case 'dman/cfg/save': need('cfg_func'); setSetting('dman', json_encode(dmIn($in['cfg'] ?? null), JSON_UNESCAPED_UNICODE)); alog('info', 'cfg', 'Totmann-Einstellungen gespeichert'); out(['ok' => true]);
  }
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!feature($inc, 'dman')) fail('Die Totmann-Funktion ist für diesen Einsatztyp ausgeschaltet', 403);
  switch ($route) {
  case 'incident/dman/ok': // eigene Rückfrage beantworten («Alles in Ordnung»)
    foreach (dmOpen($inc['id'], $uid) as $r) dmEnd($inc, $r, $uid, 'ok');
    $db->prepare("UPDATE participants SET dm_at=? WHERE incident_id=? AND user_id=?")->execute([$now, (int)$inc['id'], $uid]);
    out(['ok' => true]);
  case 'incident/dman/end': // Einsatzleitung: Kontakt hergestellt (id)
    if (!canManage($inc)) fail('Nur die Einsatzleitung kann eine Totmann-Meldung beenden', 403);
    $r = dmRow($in['id'] ?? 0); if (!$r || (int)$r['incident_id'] !== (int)$inc['id']) fail('Keine laufende Totmann-Meldung', 404);
    if ($r['ended_at'] === null) dmEnd($inc, $r, $uid, 'lead'); out(['ok' => true]);
  }
  fail('Unbekannte Route', 404); }
