<?php
/* ---------- Geschützter Speicher für Codes an festen Standorten (Issue #331) ----------
 Eingebunden von index.php nach den Statusmeldungen. Codes (z. B. Schlüsseltresor, Tor, Alarmanlage) hängen an permanenten festen Standorten (places.plan_id NULL).
 Ablage verschlüsselt (AES-256-GCM, Standort-ID als zusätzliche Authentisierung): Schlüssel in $cfg['code_key'] (Base64, 32 Byte) oder in der Datei
 api/data/codes.key (beim ersten Code erzeugt, nie im Git, vom Deployment nicht berührt). Ohne Schlüssel sind die gespeicherten Codes nicht mehr lesbar:
 Die Datei gehört in die Sicherung, getrennt von der Datenbank. Datenbankauszüge, Datenexport und Stammdaten enthalten den Code nie im Klartext.
 Rechte: codes = Codes abrufen (Einsatz-App und Verwaltung), codes_admin = erfassen, ändern, entfernen und das Protokoll einsehen.
 Bezeichnungen (ohne Code) liefert incident/state als place_codes nur an Personen mit einem der beiden Rechte; den Code selbst nur place/code/show.
 Jeder Abruf und jede Änderung steht im Zugriffsprotokoll place_code_log (wer, wann, Standort, Bezeichnung, Einsatz) und im Applikationslog (ohne Code),
 aufbewahrt CODE_LOG_DAYS Tage. */

const CODE_LOG_DAYS = 730;
const CODE_ACTS = ['view' => 'abgerufen', 'new' => 'erfasst', 'edit' => 'geändert', 'remove' => 'entfernt'];

foreach ([
  // val = verschlüsselter Code («v1:» + Base64 aus Nonce, Tag und Chiffrat); note = Hinweis ohne Geheimnis (z. B. «Tresor links neben dem Tor»)
  "CREATE TABLE IF NOT EXISTS place_codes(id $ai, place_id INT, label $tx, val TEXT, note $tx NULL, upd_at BIGINT NULL, upd_by INT NULL)",
  // Zugriffsprotokoll: act view|new|edit|remove; place_name/label = Stand beim Zugriff (bleibt nach dem Entfernen lesbar); incident_id = laufender Einsatz, aus dem abgerufen wurde
  "CREATE TABLE IF NOT EXISTS place_code_log(id $ai, at BIGINT, user_id INT NULL, place_id INT NULL, code_id INT NULL, place_name $tx NULL, label $tx NULL, act $tx, incident_id INT NULL)",
] as $s) $db->exec($s);
try { $db->exec("CREATE INDEX place_code_log_at ON place_code_log(at)"); } catch (Throwable $e) {}

function codeOk() { return function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true); }
// Schlüssel (32 Byte) oder null; $make: fehlende Datei anlegen, aber nur, solange es keine Codes gibt (sonst wären die vorhandenen verloren)
function codeKey($make = false) { global $cfg, $db; static $k = null; if ($k !== null) return $k;
  if (!empty($cfg['code_key'])) { $v = base64_decode((string)$cfg['code_key'], true); if ($v === false || strlen($v) !== 32) fail('code_key in config.php ist ungültig (32 Byte, Base64)', 500); return $k = $v; }
  $f = __DIR__ . '/data/codes.key';
  if (is_file($f)) { $v = base64_decode(trim((string)file_get_contents($f)), true); if ($v === false || strlen($v) !== 32) fail('Die Schlüsseldatei der Codes ist beschädigt', 500); return $k = $v; }
  if (!$make) return null;
  if ((int)$db->query("SELECT COUNT(*) FROM place_codes")->fetchColumn() > 0) fail('Der Schlüssel der Codes fehlt (api/data/codes.key). Datei aus der Sicherung zurückspielen.', 500);
  $v = random_bytes(32); if (@file_put_contents($f, base64_encode($v), LOCK_EX) === false) fail('Schlüssel der Codes konnte nicht gespeichert werden (api/data/ nicht beschreibbar)', 500);
  @chmod($f, 0600); alog('info', 'codes', 'Schlüssel für die Codes erzeugt'); return $k = $v; }
function codeEnc($plain, $placeId) { if (!codeOk()) fail('PHP ohne openssl (AES-256-GCM): Codes lassen sich nicht sicher speichern', 500);
  $n = random_bytes(12); $c = openssl_encrypt($plain, 'aes-256-gcm', codeKey(true), OPENSSL_RAW_DATA, $n, $t, 'place:' . (int)$placeId, 16);
  if ($c === false) fail('Verschlüsseln fehlgeschlagen', 500); return 'v1:' . base64_encode($n . $t . $c); }
function codeDec($val, $placeId) { $k = codeKey(); if ($k === null) fail('Der Schlüssel der Codes fehlt (api/data/codes.key). Datei aus der Sicherung zurückspielen.', 500);
  $b = str_starts_with((string)$val, 'v1:') ? base64_decode(substr($val, 3), true) : false; if ($b === false || strlen($b) < 28) fail('Der gespeicherte Code ist beschädigt', 500);
  $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16), 'place:' . (int)$placeId);
  if ($p === false) fail('Der Code lässt sich nicht entschlüsseln (falscher Schlüssel?)', 500); return $p; }
function codeSees() { return can('codes') || can('codes_admin'); }
// Bezeichnungen je Standort für die Einsatz-App: [{id, place_id, label, note}] oder null (ohne Recht); nie der Code
function codeList() { global $db; if (!codeSees()) return null;
  return array_map(fn($r) => ints($r, ['id', 'place_id']), $db->query("SELECT c.id,c.place_id,c.label,c.note FROM place_codes c JOIN places p ON p.id=c.place_id WHERE p.plan_id IS NULL AND p.active=1 ORDER BY c.place_id, c.label, c.id")->fetchAll()); }
function codeLog($act, $c, $placeName, $inc = null) { global $db, $uid, $now;
  $db->prepare("INSERT INTO place_code_log(at,user_id,place_id,code_id,place_name,label,act,incident_id) VALUES(?,?,?,?,?,?,?,?)")->execute([$now, $uid, (int)$c['place_id'], (int)$c['id'], $placeName, $c['label'], $act, $inc]);
  alog('info', 'codes', 'Code ' . CODE_ACTS[$act], ['place' => (int)$c['place_id'], 'code' => (int)$c['id']] + ($inc ? ['incident' => $inc] : []));
  if (random_int(1, 50) === 1) $db->prepare("DELETE FROM place_code_log WHERE at<?")->execute([$now - CODE_LOG_DAYS * 86400]); }
function codeRow($id) { global $db; $s = $db->prepare("SELECT c.*,p.name place_name FROM place_codes c JOIN places p ON p.id=c.place_id WHERE c.id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: fail('Code nicht gefunden', 404); }
// beim Entfernen eines festen Standorts (place/remove): Codes mit Protokoll entfernen
function codeDropPlace($placeId, $placeName) { global $db; $s = $db->prepare("SELECT id,place_id,label FROM place_codes WHERE place_id=?"); $s->execute([(int)$placeId]);
  foreach ($s->fetchAll() as $c) codeLog('remove', $c, $placeName); $db->prepare("DELETE FROM place_codes WHERE place_id=?")->execute([(int)$placeId]); }

function codeRoute($route) { global $db, $in, $uid, $now;
  switch ($route) {
  default: return;
  case 'place/codes': need('codes_admin'); // Verwaltung: alle Codes ohne Wert, mit letzter Änderung
    $nm = []; foreach ($db->query("SELECT id,name FROM users")->fetchAll() as $u) $nm[(int)$u['id']] = $u['name'];
    out(['ok' => codeOk() ? 1 : 0, 'key' => codeKey() !== null ? 1 : 0, 'list' => array_map(function ($r) use ($nm) { $r = ints($r, ['id', 'place_id', 'upd_at', 'upd_by']); $r['upd_name'] = $r['upd_by'] ? ($nm[$r['upd_by']] ?? null) : null; return $r; },
      $db->query("SELECT id,place_id,label,note,upd_at,upd_by FROM place_codes ORDER BY place_id, label, id")->fetchAll())]);
  case 'place/code/show': need('codes', 'codes_admin'); // Code im Klartext; inc = Einsatz, aus dem abgerufen wird (nur fürs Protokoll, muss laufen und die Person teilnehmen)
    $c = codeRow($in['id'] ?? 0); $inc = null;
    if (!empty($in['inc'])) { $s = $db->prepare("SELECT i.id FROM incidents i JOIN participants p ON p.incident_id=i.id AND p.user_id=? WHERE i.id=? AND i.ended_at IS NULL"); $s->execute([$uid, (int)$in['inc']]); $inc = $s->fetchColumn() ?: null; $s->closeCursor(); $inc = $inc ? (int)$inc : null; }
    $v = codeDec($c['val'], $c['place_id']); codeLog('view', $c, $c['place_name'], $inc);
    out(['id' => (int)$c['id'], 'label' => $c['label'], 'note' => $c['note'], 'code' => $v]);
  case 'place/code/save': need('codes_admin'); // id (fehlt = neu), place_id (nur neu), label, note, code (bei Änderung leer = unverändert)
    $lb = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['label'] ?? ''))), 0, 60); if ($lb === '') fail('Bezeichnung fehlt');
    $no = mb_substr(trim((string)($in['note'] ?? '')), 0, 200); $no = $no === '' ? null : $no;
    $cd = (string)($in['code'] ?? ''); if (mb_strlen($cd) > 500) fail('Der Code ist zu lang (höchstens 500 Zeichen)'); $cd = trim($cd);
    if (!empty($in['id'])) { $c = codeRow($in['id']);
      if ($cd !== '') $db->prepare("UPDATE place_codes SET label=?, note=?, val=?, upd_at=?, upd_by=? WHERE id=?")->execute([$lb, $no, codeEnc($cd, $c['place_id']), $now, $uid, (int)$c['id']]);
      else $db->prepare("UPDATE place_codes SET label=?, note=?, upd_at=?, upd_by=? WHERE id=?")->execute([$lb, $no, $now, $uid, (int)$c['id']]);
      $c['label'] = $lb; codeLog('edit', $c, $c['place_name']); out(['ok' => true, 'id' => (int)$c['id']]); }
    if ($cd === '') fail('Code fehlt');
    $s = $db->prepare("SELECT id,name FROM places WHERE id=? AND plan_id IS NULL"); $s->execute([(int)($in['place_id'] ?? 0)]); $p = $s->fetch() ?: fail('Fester Standort nicht gefunden', 404); $s->closeCursor();
    $db->prepare("INSERT INTO place_codes(place_id,label,val,note,upd_at,upd_by) VALUES(?,?,?,?,?,?)")->execute([(int)$p['id'], $lb, codeEnc($cd, $p['id']), $no, $now, $uid]);
    $id = (int)$db->lastInsertId(); codeLog('new', ['id' => $id, 'place_id' => (int)$p['id'], 'label' => $lb], $p['name']); out(['ok' => true, 'id' => $id]);
  case 'place/code/remove': need('codes_admin');
    $c = codeRow($in['id'] ?? 0); $db->prepare("DELETE FROM place_codes WHERE id=?")->execute([(int)$c['id']]); codeLog('remove', $c, $c['place_name']); out(['ok' => true]);
  case 'place/code/log': need('codes_admin'); // Zugriffsprotokoll, neueste zuerst; place_id = nur dieser Standort, before = ältere als diese ID (Seiten zu 200)
    $w = []; $a = []; if (!empty($in['place_id'])) { $w[] = 'l.place_id=?'; $a[] = (int)$in['place_id']; } if (!empty($in['before'])) { $w[] = 'l.id<?'; $a[] = (int)$in['before']; }
    $s = $db->prepare("SELECT l.*,u.name user_name FROM place_code_log l LEFT JOIN users u ON u.id=l.user_id" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY l.id DESC LIMIT 201"); $s->execute($a);
    $r = array_map(fn($x) => ints($x, ['id', 'at', 'user_id', 'place_id', 'code_id', 'incident_id']), $s->fetchAll());
    out(['rows' => array_slice($r, 0, 200), 'more' => count($r) > 200 ? 1 : 0, 'acts' => CODE_ACTS, 'days' => CODE_LOG_DAYS]);
  }
  fail('Unbekannte Route', 404);
}
