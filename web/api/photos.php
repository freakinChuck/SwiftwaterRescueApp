<?php
/* ---------- Fotos mit Standort im Einsatz (Issue #305) ----------
 Eingebunden von index.php nach den abgesuchten Strecken. Funktion «photos» in FEATURES (je Einsatztyp).
 Einsatzkräfte halten Beobachtungen vor Ort als Foto fest (Standort, Genauigkeit, Blickrichtung aus dem Kompass, Bemerkung); die Einsatzleitung sieht sie auf der Karte.
 Das Gerät verkleinert das Bild (längste Seite px, JPEG-Qualität q); die Web-App schickt zusätzlich ein Vorschaubild (PH_THUMB px), sonst macht es der Server (phPrep).
 Dateien in api/data/photos/<Einsatz>/<id>.jpg und <id>_t.jpg (nicht im Webroot erreichbar, .htaccess in data), Abruf nur über photo/get mit Token.
 Tabelle photos: uid = wer (NULL nach dem Pseudonymisieren), at = Aufnahmezeit (aus einem Funkloch nachgesendet höchstens PH_BACK zurück), created = beim Server,
 lat/lon/acc = Standort beim Aufnehmen (fehlt ohne GPS), dir = Blickrichtung in Grad (Norden 0, fehlt ohne Kompass), note = Bemerkung, bytes = Grösse beider Dateien.
 Sichtbar für alle aktiven Teilnehmenden und die Einsatzleitung (wie Nachrichten), nach dem Einsatz wie das Log (incView, nicht in der anonymisierten Ansicht);
 nie in der öffentlichen Ansicht und nicht für Partnerorganisationen. Löschen: wer es aufgenommen hat oder die Einsatzleitung, solange der Einsatz läuft;
 danach mit dem Einsatz (dsar.php) bzw. der Stufe «Fotos löschen» der Anonymisierung (anon.php).
 Einstellung photos (Verwaltung → Funktionen → «Fotos», Recht cfg_func): mb = Speicher je Einsatz, px = längste Seite, q = JPEG-Qualität. */

foreach ([
  "CREATE TABLE IF NOT EXISTS photos(id $ai, incident_id INT, uid INT NULL, at BIGINT, created BIGINT, lat DOUBLE NULL, lon DOUBLE NULL, acc DOUBLE NULL, dir DOUBLE NULL, note TEXT NULL, w INT, h INT, bytes INT DEFAULT 0, file $tx NULL)",
] as $s) $db->exec($s);
try { $db->exec("CREATE INDEX photos_inc ON photos(incident_id,id)"); } catch (Throwable $e) {}

const PH_DEFAULT = ['mb' => 200, 'px' => 1600, 'q' => 75];
const PH_NUM = ['mb' => [10, 5000, 'Speicher je Einsatz (MB)'], 'px' => [800, 4000, 'Längste Seite der Fotos (Pixel)'], 'q' => [40, 95, 'JPEG-Qualität (%)']];
const PH_BYTES = 6 * 1048576; // ein Foto höchstens (nach dem Verkleinern auf dem Gerät)
const PH_THUMB = 320; // Vorschaubild, längste Seite
const PH_BACK = 24 * 3600; // nachgesendete Fotos: Aufnahmezeit höchstens so weit zurück
const PH_NOTE = 500;

function phIn($v) { $d = PH_DEFAULT; if (!is_array($v)) $v = []; $r = [];
  foreach (PH_NUM as $k => [$lo, $hi]) $r[$k] = isset($v[$k]) && is_numeric($v[$k]) ? (int)max($lo, min($hi, round((float)$v[$k]))) : $d[$k]; return $r; }
function phCfg() { static $c = null; return $c ?? ($c = phIn(json_decode((string)setting('photos', ''), true))); }
function phDir($incId) { return __DIR__ . '/data/photos/' . (int)$incId; }
function phPath($p, $thumb = false) { return $p['file'] ? phDir($p['incident_id']) . '/' . basename((string)$p['file'], '.jpg') . ($thumb ? '_t' : '') . '.jpg' : null; }
function phUsed($incId) { global $db; $s = $db->prepare("SELECT COALESCE(SUM(bytes),0) FROM photos WHERE incident_id=? AND file IS NOT NULL"); $s->execute([(int)$incId]); $n = (int)$s->fetchColumn(); $s->closeCursor(); return $n; }
// Dateien eines Fotos bzw. aller Fotos eines Einsatzes löschen (Zeilen bleiben bzw. gehen je nach Aufrufer)
function phUnlink($p) { foreach ([false, true] as $t) { $f = phPath($p, $t); if ($f && is_file($f)) @unlink($f); } }
function phPurgeDir($incId) { $d = phDir($incId); if (is_dir($d)) { foreach (glob($d . '/*') ?: [] as $f) @unlink($f); @rmdir($d); } }
// Bild aus Base64: Bytes und getimagesize; höchstens PH_BYTES
function phB64($b64, $what) { $bin = base64_decode(preg_replace('/^data:image\/[a-z]+;base64,/', '', (string)$b64), true);
  if ($bin === false || strlen($bin) < 100) fail("$what fehlt oder ist leer"); if (strlen($bin) > PH_BYTES) fail("$what ist zu gross");
  $sz = @getimagesizefromstring($bin); if (!$sz || $sz[0] < 1 || $sz[1] < 1) fail("$what ist kein Bild"); return [$bin, $sz]; }
function phGd() { return function_exists('imagecreatefromstring') && function_exists('imagejpeg') && function_exists('imagecopyresampled'); }
// EXIF-Ausrichtung in die Pixel übernehmen (nur gedreht, gespiegelte Ausrichtungen sind bei Kameras selten)
function phOrient($im, $bin) { if (!function_exists('exif_read_data') || substr($bin, 0, 2) !== "\xFF\xD8") return $im;
  $e = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bin)); $a = [3 => 180, 6 => -90, 8 => 90][(int)($e['Orientation'] ?? 1)] ?? 0;
  if ($a && ($r = imagerotate($im, $a, 0))) return $r; return $im; }
// als JPEG, längste Seite höchstens max (weisser Hintergrund); [Bytes, Breite, Höhe]
function phJpg($im, $max, $q) { $w = imagesx($im); $h = imagesy($im); $k = min(1, $max / max($w, $h)); $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
  $t = imagecreatetruecolor($nw, $nh); imagefill($t, 0, 0, imagecolorallocate($t, 255, 255, 255)); imagecopyresampled($t, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
  ob_start(); imagejpeg($t, null, $q); return [ob_get_clean(), $nw, $nh]; }
// Foto und Vorschaubild für die Ablage: die Web-App schickt beides fertig (JPEG ohne EXIF). Fehlt das Vorschaubild, ist das Foto kein JPEG, enthält es EXIF
// (native App: Kamera mit Ausrichtung und GPS-Angaben) oder ist es zu gross, rechnet der Server mit GD um; ohne GD dient das Foto auch als Vorschaubild.
function phPrep($in, $c) { [$bin, $sz] = phB64($in['data'] ?? '', 'Das Foto'); $jpeg = $sz[2] === IMAGETYPE_JPEG && substr($bin, 0, 2) === "\xFF\xD8";
  $tb = null; if (!empty($in['thumb'])) { [$tb, $ts] = phB64($in['thumb'], 'Das Vorschaubild'); if ($ts[2] !== IMAGETYPE_JPEG || max($ts[0], $ts[1]) > PH_THUMB + 8) fail('Das Vorschaubild ist ungültig'); }
  $big = max($sz[0], $sz[1]) > $c['px'] + 8;
  if (phGd() && (!$jpeg || $tb === null || $big || strpos(substr($bin, 0, 65536), "Exif\0\0") !== false)) {
    $im = @imagecreatefromstring($bin); if (!$im) fail('Das Foto lässt sich nicht lesen'); $im = phOrient($im, $bin);
    [$bin, $w, $h] = phJpg($im, $c['px'], $c['q']); $tb = phJpg($im, PH_THUMB, 70)[0]; return [$bin, $w, $h, $tb]; }
  if (!$jpeg) fail('Das Foto ist kein JPEG-Bild'); if ($big) fail('Das Foto ist zu gross (höchstens ' . $c['px'] . ' Pixel)');
  return [$bin, (int)$sz[0], (int)$sz[1], $tb ?? $bin]; }
// Liste für incident/state (ohne Bilddaten; die holt das Gerät einzeln über photo/get und hält sie zwischen)
function phRows($incId) { global $db;
  $s = $db->prepare("SELECT p.id,p.uid,p.at,p.lat,p.lon,p.acc,p.dir,p.note,p.w,p.h,u.name FROM photos p LEFT JOIN users u ON u.id=p.uid WHERE p.incident_id=? AND p.file IS NOT NULL ORDER BY p.at DESC, p.id DESC"); $s->execute([(int)$incId]);
  $r = array_map(function ($x) { foreach (['lat', 'lon', 'acc', 'dir'] as $k) if ($x[$k] !== null) $x[$k] = (float)$x[$k]; return ints($x, ['id', 'uid', 'at', 'w', 'h']); }, $s->fetchAll()); $s->closeCursor(); return $r; }
function phState($inc) { $c = phCfg(); return ['list' => phRows($inc['id']), 'px' => $c['px'], 'q' => $c['q'], 'mb' => $c['mb'], 'used' => phUsed($inc['id'])]; }
// darf die Person die Fotos dieses Einsatzes sehen? Laufend: aktive Teilnahme oder Einsatzleitung; beendet wie die Aufnahmen des Funks (voice/get) oder mit dem Recht aar
function phSee($inc) { if ($inc['ended_at'] === null) { if (!feature($inc, 'photos') || !incAllowed($inc) || !isActivePart((int)$inc['id']) && !canManage($inc)) fail('Keine Berechtigung für die Fotos dieses Einsatzes', 403); return; }
  if (can('aar') && empty($_GET['my'])) return; // After Action Review bearbeiten: Fotos übernehmen
  $vw = incView((int)$inc['id']); if ($vw && (!myBtns()['log'] || $vw === 2 || anonAny($inc))) fail('Fotos gibt es in der anonymisierten Ansicht nicht', 403); }
function phRow($id) { global $db; $s = $db->prepare("SELECT * FROM photos WHERE id=?"); $s->execute([(int)$id]); $p = $s->fetch(); $s->closeCursor(); return $p ?: fail('Foto nicht gefunden', 404); }
// Anonymisierung (anon.php): Personenbezug lösen (Stufen log und parts), Bemerkungen entfernen (texts), Fotos löschen (Stufe photos)
function phAnon($incId, $what) { global $db; $id = (int)$incId;
  if ($what === 'uid') $db->prepare("UPDATE photos SET uid=NULL WHERE incident_id=?")->execute([$id]);
  elseif ($what === 'note') $db->prepare("UPDATE photos SET note=NULL WHERE incident_id=?")->execute([$id]);
  elseif ($what === 'del') { $db->prepare("DELETE FROM photos WHERE incident_id=?")->execute([$id]); after(fn() => phPurgeDir($id)); } }
function phTodo($incId) { global $db; $s = $db->prepare("SELECT 1 FROM photos WHERE incident_id=? AND file IS NOT NULL"); $s->execute([(int)$incId]); $v = $s->fetchColumn(); $s->closeCursor(); return $v !== false; }

// Routen: photos/cfg, photos/cfg/save, photo/get, photos/list, incident/photo, incident/photo/save, incident/photo/remove
function phRoute($route) { global $db, $in, $uid, $now, $me;
  if (strncmp($route, 'photo', 5) !== 0 && strncmp($route, 'incident/photo', 14) !== 0) return;
  switch ($route) {
  case 'photos/cfg': need('cfg_func'); out(['cfg' => phCfg(), 'def' => PH_DEFAULT, 'num' => PH_NUM]);
  case 'photos/cfg/save': need('cfg_func'); setSetting('photos', json_encode(phIn($in['cfg'] ?? null))); alog('info', 'cfg', 'Einstellungen «Fotos» gespeichert'); out(['ok' => true]);
  case 'photo/get': // Bild (JPEG, kein JSON): id, t=1 Vorschaubild, dl=1 zum Speichern
    $p = phRow($_GET['id'] ?? 0); $inc = incById($p['incident_id']); phSee($inc);
    $f = phPath($p, !empty($_GET['t'])); if (!$f || !is_file($f)) fail('Das Foto wurde gelöscht', 404);
    header_remove('Content-Type'); header('Content-Type: image/jpeg'); header('Content-Length: ' . filesize($f)); header('Cache-Control: private, max-age=86400'); header('X-Content-Type-Options: nosniff');
    if (!empty($_GET['dl'])) header('Content-Disposition: attachment; filename="foto-' . (int)$inc['id'] . '-' . (int)$p['id'] . '.jpg"');
    readfile($f); exit;
  case 'photos/list': // Fotos eines (auch beendeten) Einsatzes, z. B. für das After Action Review: id = Einsatz
    $inc = incById($_GET['id'] ?? ($in['id'] ?? 0)); phSee($inc); out(['list' => phRows($inc['id'])]);
  }
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!feature($inc, 'photos')) fail('Die Funktion «Fotos» ist für diesen Einsatztyp ausgeschaltet', 403);
  switch ($route) {
  case 'incident/photo': // Foto hochladen: data, thumb (JPEG Base64), lat, lon, acc, dir, at (Aufnahmezeit), note, inc (Einsatz der Aufnahme, nachgesendet)
    if (!empty($in['inc']) && (int)$in['inc'] !== (int)$inc['id']) fail('Der Einsatz dieses Fotos ist beendet', 410);
    if (!isActivePart((int)$inc['id']) && !canManage($inc)) fail('Nur Teilnehmende können Fotos senden', 403);
    $c = phCfg(); [$bin, $w, $h, $tb] = phPrep($in, $c);
    $sz = strlen($bin) + strlen($tb);
    if (phUsed($inc['id']) + $sz > $c['mb'] * 1048576) fail('Der Speicher für Fotos dieses Einsatzes ist voll (' . $c['mb'] . ' MB). Die Einsatzleitung kann Fotos löschen.');
    $num = fn($k, $lo, $hi) => isset($in[$k]) && is_numeric($in[$k]) && (float)$in[$k] >= $lo && (float)$in[$k] <= $hi ? (float)$in[$k] : null;
    $la = $num('lat', -90, 90); $lo = $num('lon', -180, 180); if ($la === null || $lo === null || ($la == 0 && $lo == 0)) $la = $lo = null;
    $acc = $la === null ? null : $num('acc', 0, 100000); $dir = $num('dir', -3600, 3600); if ($dir !== null) $dir = fmod(fmod($dir, 360) + 360, 360);
    $at = (int)($in['at'] ?? $now); if ($at > $now + 60 || $at < $now - PH_BACK) $at = $now;
    $note = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['note'] ?? ''))), 0, PH_NOTE); if ($note === '') $note = null;
    $db->prepare("INSERT INTO photos(incident_id,uid,at,created,lat,lon,acc,dir,note,w,h,bytes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)")->execute([(int)$inc['id'], $uid, $at, $now, $la, $lo, $acc, $dir, $note, $w, $h, $sz]);
    $id = (int)$db->lastInsertId(); $d = phDir($inc['id']); if (!is_dir($d)) @mkdir($d, 0770, true);
    if (@file_put_contents("$d/$id.jpg", $bin) !== strlen($bin) || @file_put_contents("$d/{$id}_t.jpg", $tb) !== strlen($tb)) {
      @unlink("$d/$id.jpg"); $db->prepare("DELETE FROM photos WHERE id=?")->execute([$id]); alog('err', 'photo', 'Foto konnte nicht gespeichert werden', ['incident' => (int)$inc['id']]); fail('Das Foto konnte nicht gespeichert werden', 500); }
    $db->prepare("UPDATE photos SET file=? WHERE id=?")->execute(["$id.jpg", $id]);
    logev($inc['id'], $uid, 'photo', 'sendet ein Foto' . ($note !== null ? ' «' . $note . '»' : '') . ($la === null ? ' (ohne Standort)' : '') . ($at < $now - 120 ? ' (aufgenommen ' . date('H:i', $at) . ')' : ''));
    out(['ok' => true, 'id' => $id]);
  case 'incident/photo/save': // Bemerkung ändern: id, note (wer es aufgenommen hat oder die Einsatzleitung)
    $p = phRow($in['id'] ?? 0); if ((int)$p['incident_id'] !== (int)$inc['id'] || !$p['file']) fail('Foto nicht gefunden', 404);
    if ((int)$p['uid'] !== $uid && !canManage($inc)) fail('Nur wer das Foto aufgenommen hat oder die Einsatzleitung kann es ändern', 403);
    $note = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['note'] ?? ''))), 0, PH_NOTE);
    $db->prepare("UPDATE photos SET note=? WHERE id=?")->execute([$note === '' ? null : $note, $p['id']]);
    out(['ok' => true]);
  case 'incident/photo/remove': // id (wer es aufgenommen hat oder die Einsatzleitung)
    $p = phRow($in['id'] ?? 0); if ((int)$p['incident_id'] !== (int)$inc['id'] || !$p['file']) fail('Foto nicht gefunden', 404);
    if ((int)$p['uid'] !== $uid && !canManage($inc)) fail('Nur wer das Foto aufgenommen hat oder die Einsatzleitung kann es löschen', 403);
    $db->prepare("DELETE FROM photos WHERE id=?")->execute([$p['id']]); phUnlink($p);
    logev($inc['id'], $uid, 'photo', 'löscht ein Foto' . ((int)$p['uid'] !== $uid ? ' von ' . ($p['uid'] !== null ? (string)($db->query("SELECT name FROM users WHERE id=" . (int)$p['uid'])->fetchColumn() ?: 'einer Einsatzkraft') : 'einer Einsatzkraft') : '') . ($p['note'] ? ' «' . $p['note'] . '»' : ''));
    out(['ok' => true]);
  }
  fail('Unbekannte Route', 404); }
