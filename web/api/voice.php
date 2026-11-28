<?php
// Funk & Konferenz: Durchsagen, LiveKit, Kanäle (Issue #113)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in voiceRoute() (vor dem switch aufgerufen).

// Durchsagen (Sprechtaste) laufen über diesen Server: Aufnahme im Gerät, Upload (incident/voice, Base64), Verteilung beim Polling (incident/state: voice, voice_ch), Push mit Schlüssel v:<id>.
// Die Live-Konferenz läuft über einen eigenen LiveKit-Server (WebRTC; das Hosting erlaubt keine Echtzeitverbindungen). Dieser Server stellt nur Zugangstokens aus (JWT HS256, voiceLkToken)
// und entfernt Personen bzw. schliesst Räume über die Room-API (voiceLkApi). Wer in welcher Konferenz ist, melden die Geräte selbst (incident/voice/conf, Polling mit vc).
// Kanäle (voice_channels) frei definierbar; hear/speak = Listen von Mitgliedern (VOICE_MEMBERS): all = alle Teilnehmenden, lead = Einsatzleitung (wie canManage), ex = Übungsleitung,
// r<id> = Spezialrolle, m<code> = Einrückoption. Welche Kanäle ein Einsatztyp hat, steht in der Einstellung voice (kinds[Typ-ID].ch, null = alle), im Einsatz übersteuerbar (incidents.voice_ch).
// Einstellung voice (JSON, voiceCfg): max_s, listen (Mithören vorausgewählt), no_role (Personen ohne Spezialrolle dürfen sprechen), lk {on, url, key} (Secret getrennt in voice_lk_secret, nie an Geräte),
// tr {url, model, lang} (Schlüssel getrennt in voice_tr_key; ohne url die Basis-URL des AI-Assistenten, falls OpenAI-kompatibel), kinds {Typ-ID: VOICE_KIND}.
const VOICE_KEEP = ['both' => 'Aufnahme und Transkript', 'tr' => 'Nur Transkript (Aufnahme nach dem Einsatzende löschen)', 'audio' => 'Nur Aufnahme (ohne Transkription)', 'none' => 'Nichts (Aufnahme und Transkript nach dem Einsatzende löschen)'];
const VOICE_MIME = ['audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'aac', 'audio/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav'];
const VOICE_BYTES = 3145728; // höchstens 3 MB je Durchsage (60 s AAC mono ≈ 180 KB)
const VOICE_KIND = ['ann' => 1, 'conf' => 1, 'tr' => 1, 'guests' => 0, 'guest_speak' => 0, 'keep' => 'both', 'ch' => null, 'lvl' => null]; // je Einsatztyp; lvl null = Stufe der Nachrichten (msg_lvl)
const VOICE_STALE_S = 25; // Anwesenheit in der Konferenz: ohne Meldung so lange gilt man als ausgetreten
const VOICE_GUEST_H = 40; // Durchsagen je Link für Externe und Stunde
function voiceCfg() { $v = json_decode((string)setting('voice', ''), true); $v = is_array($v) ? $v : []; $b = fn($x, $d) => (int)($x ?? $d) ? 1 : 0;
  $lk = is_array($v['lk'] ?? null) ? $v['lk'] : []; $tr = is_array($v['tr'] ?? null) ? $v['tr'] : [];
  $r = ['ann' => $b($v['ann'] ?? null, 1), 'max_s' => max(5, min(120, (int)($v['max_s'] ?? 60))), 'listen' => $b($v['listen'] ?? null, 1), 'no_role' => $b($v['no_role'] ?? null, 1),
    'lk' => ['on' => $b($lk['on'] ?? null, 0), 'url' => (string)($lk['url'] ?? ''), 'key' => (string)($lk['key'] ?? '')],
    'tr' => ['url' => (string)($tr['url'] ?? ''), 'model' => (string)($tr['model'] ?? '') ?: 'whisper-1', 'lang' => (string)($tr['lang'] ?? '') ?: 'de'], 'kinds' => []];
  foreach (kinds() as $id => $k) { $x = is_array($v['kinds'][$id] ?? null) ? $v['kinds'][$id] : [];
    $r['kinds'][$id] = ['ann' => $b($x['ann'] ?? null, 1), 'conf' => $b($x['conf'] ?? null, 1), 'tr' => $b($x['tr'] ?? null, 1), 'guests' => $b($x['guests'] ?? null, 0), 'guest_speak' => $b($x['guest_speak'] ?? null, 0),
      'keep' => isset(VOICE_KEEP[$x['keep'] ?? '']) ? $x['keep'] : 'both', 'ch' => is_array($x['ch'] ?? null) ? array_values(array_unique(array_map('intval', $x['ch']))) : null,
      'lvl' => is_string($x['lvl'] ?? null) && isset(ALARM_LEVELS[$x['lvl']]) ? $x['lvl'] : null]; }
  return $r; }
function voiceKind($inc) { return voiceCfg()['kinds'][kindOf($inc)['id']] ?? VOICE_KIND; }
function voiceLkReady() { $c = voiceCfg()['lk']; return $c['on'] && preg_match('~^wss?://~i', $c['url']) && $c['key'] !== '' && (string)setting('voice_lk_secret', '') !== ''; }
// Durchsagen (Sprechtaste, gespeicherte Aufnahmen): global (ann) und je Einsatztyp ausschaltbar; ohne sie bleibt nur die Live-Konferenz, ohne Aufnahme
function voiceAnnOn($inc) { return feature($inc, 'voice') && voiceCfg()['ann'] && voiceKind($inc)['ann']; }
function voiceConfOn($inc) { return feature($inc, 'voice') && voiceLkReady() && voiceKind($inc)['conf']; }
// Transkriptionsdienst (OpenAI-kompatibel, POST <url>/audio/transcriptions); ohne eigene Adresse der AI-Assistent, sofern OpenAI-kompatibel eingerichtet
function voiceTrEp() { $c = voiceCfg()['tr']; $u = trim($c['url']); $k = (string)setting('voice_tr_key', '');
  if ($u === '') { $a = json_decode((string)setting('ai', ''), true); $a = is_array($a) ? $a : []; // Einstellung direkt lesen: AI_DEFAULT steht erst hinter den Routen ohne Anmeldung (Gastseite, legal)
    if (!empty($a['on']) && ($a['provider'] ?? 'openai') === 'openai' && trim((string)($a['base_url'] ?? '')) !== '') { $u = trim((string)$a['base_url']); $k = (string)setting('ai_key', ''); } }
  if (!preg_match('~^https?://~i', $u) || !function_exists('curl_init')) return null;
  return ['url' => rtrim($u, '/') . '/audio/transcriptions', 'key' => $k, 'model' => $c['model'], 'lang' => $c['lang'], 'host' => (string)(parse_url($u, PHP_URL_HOST) ?: '')]; }
function voiceTrOn($inc) { $k = voiceKind($inc); return feature($inc, 'voice') && $k['tr'] && in_array($k['keep'], ['both', 'tr'], true) && voiceTrEp() !== null; }
function voiceLvl($inc) { return voiceKind($inc)['lvl'] ?? noteLvl($inc, 'msg'); }
// Vorgaben beim ersten Aufruf: Alle, Leitung, Übungsleitung und je Spezialrolle ohne Leitungsrechte ein Kanal (die Sperrzeile in settings verhindert doppeltes Anlegen)
function voiceSeed() { global $db; static $done = false; if ($done) return; $done = true;
  if ($db->query("SELECT COUNT(*) c FROM voice_channels")->fetch()['c']) return;
  try { $db->exec("INSERT INTO settings(k,v) VALUES('voice_seed','1')"); } catch (Throwable $e) { return; }
  $st = $db->prepare("INSERT INTO voice_channels(name,sort,hear,speak,plans,active) VALUES(?,?,?,?,?,1)"); $n = 0;
  foreach ([['Alle', ['all', 'ex'], ['all', 'ex'], 0], ['Leitung', ['lead', 'ex'], ['lead', 'ex'], 0], ['Übungsleitung', ['ex', 'lead'], ['ex', 'lead'], 1]] as [$nm, $h, $sp, $pl]) $st->execute([$nm, ++$n, json_encode($h), json_encode($sp), $pl]);
  foreach ($db->query("SELECT id,name FROM roles WHERE active=1 AND is_lead=0 ORDER BY id")->fetchAll() as $r) $st->execute([$r['name'], ++$n, json_encode(['r' . $r['id'], 'lead', 'ex']), json_encode(['r' . $r['id'], 'lead', 'ex']), 0]); }
function voiceChannels($all = false) { global $db; voiceSeed();
  return array_map(fn($c) => ['id' => (int)$c['id'], 'name' => $c['name'], 'sort' => (int)$c['sort'], 'hear' => array_values(array_filter((array)(json_decode((string)$c['hear'], true) ?: []), 'is_string')),
    'speak' => array_values(array_filter((array)(json_decode((string)$c['speak'], true) ?: []), 'is_string')), 'plans' => (int)$c['plans'], 'active' => (int)$c['active']],
    $db->query("SELECT * FROM voice_channels" . ($all ? '' : ' WHERE active=1') . " ORDER BY sort, id")->fetchAll()); }
// Kanäle eines Einsatzes: Auswahl der Einsatzleitung (incidents.voice_ch), sonst die des Einsatztyps (null = alle aktiven); «nur Übungen» nur bei Typen mit vorbereiteten Übungen
function voiceIncCh($inc) { $sel = ($inc['voice_ch'] ?? null) !== null ? array_map('intval', json_decode((string)$inc['voice_ch'], true) ?: []) : voiceKind($inc)['ch']; $pl = kindOf($inc)['plans'];
  return array_values(array_filter(voiceChannels(), fn($c) => ($sel === null || in_array($c['id'], $sel, true)) && (!$c['plans'] || $pl))); }
// Mitgliedschaften einer Person im Einsatz (VOICE_MEMBERS): Übungsleitung ex und lead; mit Teilnahme all, m<Einrückoption>, r<Spezialrolle> und lead (wie canManage, aber für beliebige Personen)
function voiceTok($inc, $u) { global $db; $t = []; $p = part((int)$inc['id'], $u); $xp = exPlan($inc);
  if ($xp && in_array($u, exLeads($xp), true)) array_push($t, 'ex', 'lead');
  if ($p && $p['mode'] !== 'declined' && $p['left_at'] === null) { $t[] = 'all'; $t[] = 'm' . $p['mode']; if ($p['role_id'] !== null) $t[] = 'r' . (int)$p['role_id'];
    $lead = leadMode($p['mode']) || (int)$inc['created_by'] === $u || in_array('inc_lead', permsOf(userRoles($u)), true);
    if (!$lead && $p['role_id'] !== null) { $s = $db->prepare("SELECT is_lead FROM roles WHERE id=?"); $s->execute([$p['role_id']]); $lead = (int)$s->fetchColumn() === 1; $s->closeCursor(); }
    if ($lead) $t[] = 'lead'; }
  return array_values(array_unique($t)); }
// Sprechen: Leitung und Übungsleitung immer, sonst je Spezialrolle (roles.can_voice) bzw. Einstellung für Personen ohne Rolle (no_role)
function voiceMaySpeak($inc, $u, $tk) { global $db; if (in_array('lead', $tk, true)) return true; $p = part((int)$inc['id'], $u); if (!$p) return false;
  if ($p['role_id'] === null) return (bool)voiceCfg()['no_role'];
  $s = $db->prepare("SELECT can_voice FROM roles WHERE id=?"); $s->execute([$p['role_id']]); $v = $s->fetchColumn(); $s->closeCursor(); return $v === false || (int)$v === 1; }
// meine Kanäle im Einsatz: hear = hören, speak = sprechen (wer sprechen darf, hört den Kanal auch)
function voiceMine($inc, $u = null) { global $uid; $u = $u ?? $uid; $tk = voiceTok($inc, $u); if (!$tk) return []; $ms = voiceMaySpeak($inc, $u, $tk); $r = [];
  foreach (voiceIncCh($inc) as $c) { $sp = $ms && (bool)array_intersect($c['speak'], $tk); if ($sp || array_intersect($c['hear'], $tk)) $r[] = ['id' => $c['id'], 'name' => $c['name'], 'speak' => $sp ? 1 : 0]; }
  return $r; }
// wer einen Kanal hört (für Push): Teilnehmende und Übungsleitung
function voiceHearers($inc, $ch) { global $db; $s = $db->prepare("SELECT user_id FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL"); $s->execute([(int)$inc['id']]);
  $us = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); $xp = exPlan($inc); if ($xp) $us = array_merge($us, exLeads($xp));
  return array_values(array_filter(array_unique($us), fn($u) => in_array($ch, array_column(voiceMine($inc, $u), 'id'), true))); }
// Bezeichnung ohne Namen (für Externe und im Medienserver): Spezialrolle, sonst Einrückoption bzw. Übungsleitung
function voiceAnonName($inc, $u) { global $db; $s = $db->prepare("SELECT r.name rn, m.name mn FROM participants p LEFT JOIN roles r ON r.id=p.role_id LEFT JOIN modes m ON m.code=p.mode WHERE p.incident_id=? AND p.user_id=?"); $s->execute([(int)$inc['id'], (int)$u]); $x = $s->fetch(); $s->closeCursor();
  if ($x && ($x['rn'] || $x['mn'])) return $x['rn'] ?: $x['mn']; $xp = exPlan($inc); return $xp && in_array((int)$u, exLeads($xp), true) ? 'Übungsleitung' : 'Einsatzkraft'; }
function voiceRoom($incId, $ch) { return 'sw' . substr(sha1(appBase()), 0, 8) . '-' . (int)$incId . '-' . (int)$ch; }
function voiceJwt($claims) { $h = b64u(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])) . '.' . b64u(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
  return $h . '.' . b64u(hash_hmac('sha256', $h, (string)setting('voice_lk_secret', ''), true)); }
// Zugang zu einem Raum: nur Mikrofon, Senden nur mit Sprechrecht; gültig für den Beitritt, danach erneuert LiveKit selbst
function voiceLkToken($room, $ident, $name, $pub) { $c = voiceCfg()['lk']; $t = time();
  return voiceJwt(['iss' => $c['key'], 'sub' => $ident, 'name' => $name, 'nbf' => $t - 30, 'exp' => $t + 6 * 3600,
    'video' => ['room' => $room, 'roomJoin' => true, 'canPublish' => (bool)$pub, 'canSubscribe' => true, 'canPublishData' => false, 'canPublishSources' => ['microphone']]]); }
// Room-API (Twirp über HTTP(S) derselben Adresse): ListRooms, RemoveParticipant, DeleteRoom; [HTTP-Status, Antwort, Fehler]
function voiceLkApi($method, $body, $grant) { $c = voiceCfg()['lk']; if (!function_exists('curl_init') || !preg_match('~^wss?://~i', $c['url']) || $c['key'] === '' || (string)setting('voice_lk_secret', '') === '') return [0, null, 'nicht eingerichtet'];
  $base = preg_replace('~^ws(s?)://~i', 'http$1://', rtrim($c['url'], '/')); $t = time();
  [$ne, $no] = netCheck("$base/twirp/livekit.RoomService/$method"); if ($ne) { alog('warn', 'voice', "LiveKit $method: $ne"); return [0, null, $ne]; }
  $h = curl_init("$base/twirp/livekit.RoomService/$method");
  curl_setopt_array($h, CURL_CA + $no + [CURLOPT_POST => 1, CURLOPT_POSTFIELDS => json_encode((object)$body), CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . voiceJwt(['iss' => $c['key'], 'nbf' => $t - 30, 'exp' => $t + 600, 'video' => $grant])]]);
  $r = curl_exec($h); $code = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $e = curl_error($h); $j = is_string($r) ? json_decode($r, true) : null;
  if ($r === false || $code >= 400 || $code === 0) { $m = $e ?: (is_array($j) ? ($j['msg'] ?? '') : '') ?: "HTTP $code"; alog('warn', 'voice', "LiveKit $method: $m"); return [$code, $j, $m]; }
  return [$code, $j, '']; }
// Person aus allen Räumen eines Einsatzes entfernen (aus dem Einsatz entfernt, deaktiviert) bzw. Räume schliessen (Einsatzende); nach der Antwort, Fehler nur im Applikationslog
function voiceKick($incId, $ident) { global $db; if (!voiceLkReady()) return; $id = (int)$incId;
  $db->prepare("DELETE FROM voice_conf WHERE incident_id=? AND ident=?")->execute([$id, $ident]);
  after(function () use ($id, $ident) { foreach (voiceChannels(true) as $c) { $rm = voiceRoom($id, $c['id']); voiceLkApi('RemoveParticipant', ['room' => $rm, 'identity' => $ident], ['room' => $rm, 'roomAdmin' => true]); } }); }
function voiceCloseAll($incId) { global $db; $id = (int)$incId; $db->prepare("DELETE FROM voice_conf WHERE incident_id=?")->execute([$id]); if (!voiceLkReady()) return;
  after(function () use ($id) { foreach (voiceChannels(true) as $c) { $rm = voiceRoom($id, $c['id']); voiceLkApi('DeleteRoom', ['room' => $rm], ['roomCreate' => true]); } }); }
// Durchsage speichern: data = Base64 der Aufnahme; gibt die neue ID zurück
function voiceStore($inc, $ch, $uid0, $gid, $label, $in) { global $db, $now;
  $mime = strtolower(trim(explode(';', (string)($in['mime'] ?? ''))[0])); if (!isset(VOICE_MIME[$mime])) fail('Unbekanntes Audioformat');
  $bin = base64_decode((string)($in['data'] ?? ''), true); if ($bin === false || strlen($bin) < 200) fail('Die Aufnahme ist leer');
  if (strlen($bin) > VOICE_BYTES) fail('Die Aufnahme ist zu gross');
  $max = voiceCfg()['max_s']; $dur = max(0, min(($max + 5) * 1000, (int)($in['dur'] ?? 0)));
  $ra = (int)($in['rec_at'] ?? $now); if ($ra > $now + 60 || $ra < $now - 6 * 3600) $ra = $now; // Aufnahmezeitpunkt (nachgesendet aus einem Funkloch), höchstens 6 Stunden zurück
  $db->prepare("INSERT INTO voice(incident_id,user_id,guest_id,from_label,channel_id,rec_at,created,upd,dur_ms,mime,bytes,tr_state) VALUES(?,?,?,?,?,?,?,?,?,?,?,0)")
     ->execute([(int)$inc['id'], $uid0, $gid, $label, $ch, $ra, $now, $now, $dur, $mime, strlen($bin)]); $vid = (int)$db->lastInsertId();
  $dir = __DIR__ . '/data/voice/' . (int)$inc['id']; if (!is_dir($dir)) @mkdir($dir, 0770, true);
  $f = $vid . '.' . VOICE_MIME[$mime];
  if (@file_put_contents("$dir/$f", $bin) !== strlen($bin)) { $db->prepare("DELETE FROM voice WHERE id=?")->execute([$vid]); alog('err', 'voice', 'Durchsage konnte nicht gespeichert werden', ['incident' => (int)$inc['id']]); fail('Die Aufnahme konnte nicht gespeichert werden', 500); }
  $db->prepare("UPDATE voice SET file=? WHERE id=?")->execute([$f, $vid]);
  if (voiceTrOn($inc)) { $db->prepare("UPDATE voice SET tr_state=1 WHERE id=?")->execute([$vid]); after(fn() => voiceTranscribe($vid)); }
  return $vid; }
function voicePath($v) { return $v['file'] ? __DIR__ . '/data/voice/' . (int)$v['incident_id'] . '/' . basename($v['file']) : null; }
function voiceDelAudio($v) { global $db; $p = voicePath($v); if ($p && is_file($p)) @unlink($p); $db->prepare("UPDATE voice SET file=NULL, audio_del=?, upd=? WHERE id=?")->execute([time(), time(), (int)$v['id']]); }
function voiceDur($ms) { $s = (int)round($ms / 1000); return intdiv($s, 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT); }
// Transkription im Nachlauf (after): Aufnahme an den Dienst, Text speichern; danach gelten die Regeln der Aufbewahrung, falls der Einsatz schon beendet ist
function voiceTranscribe($vid) { global $db; $s = $db->prepare("SELECT v.*,i.ended_at,i.kind_id FROM voice v JOIN incidents i ON i.id=v.incident_id WHERE v.id=?"); $s->execute([(int)$vid]); $v = $s->fetch(); $s->closeCursor();
  if (!$v || !($p = voicePath($v)) || !is_file($p)) return; $ep = voiceTrEp(); $set = fn($st, $t) => $db->prepare("UPDATE voice SET tr_state=?, transcript=?, upd=? WHERE id=?")->execute([$st, $t, time(), (int)$vid]);
  if (!$ep) { $set(-1, null); return; }
  [$ne, $no] = netCheck($ep['url']); if ($ne) { $set(-1, null); alog('warn', 'voice', 'Transkription: ' . $ne, ['voice' => (int)$vid]); return; }
  $h = curl_init($ep['url']); $hd = $ep['key'] !== '' ? ['Authorization: Bearer ' . $ep['key']] : [];
  curl_setopt_array($h, CURL_CA + $no + [CURLOPT_POST => 1, CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 50, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $hd,
    CURLOPT_POSTFIELDS => ['file' => new CURLFile($p, (string)$v['mime'], 'audio.' . pathinfo($p, PATHINFO_EXTENSION)), 'model' => $ep['model'], 'language' => $ep['lang'], 'response_format' => 'json']]);
  $r = curl_exec($h); $code = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $j = is_string($r) ? json_decode($r, true) : null;
  if ($r === false || $code >= 400 || !is_array($j) || !isset($j['text'])) { $set(-1, null); alog('warn', 'voice', 'Transkription fehlgeschlagen: ' . ($r === false ? curl_error($h) : (is_array($j) ? (string)($j['error']['message'] ?? $j['error'] ?? "HTTP $code") : "HTTP $code")), ['host' => $ep['host'], 'voice' => (int)$vid]); return; }
  $set(2, mb_substr(trim((string)$j['text']), 0, 4000));
  if ($v['ended_at'] !== null && (voiceCfg()['kinds'][(int)$v['kind_id']]['keep'] ?? 'both') === 'tr') voiceDelAudio($v); }
// Aufbewahrung beim Einsatzende (keep): tr = Aufnahmen mit fertigem Transkript löschen (die übrigen folgen nach der Transkription bzw. bleiben bis zur Anonymisierung), none = Aufnahmen und Transkripte löschen
function voiceEnd($inc) { global $db; $k = voiceKind($inc)['keep']; if ($k === 'both' || $k === 'audio') return;
  $s = $db->prepare("SELECT * FROM voice WHERE incident_id=? AND file IS NOT NULL" . ($k === 'tr' ? ' AND tr_state=2' : '')); $s->execute([(int)$inc['id']]);
  foreach ($s->fetchAll() as $v) voiceDelAudio($v);
  if ($k === 'none') $db->prepare("UPDATE voice SET transcript=NULL, tr_state=0, upd=? WHERE incident_id=?")->execute([time(), (int)$inc['id']]); }
// Bezeichnung der sprechenden Person; anonym (Gastseite): Spezialrolle bzw. Einrückoption wie die öffentliche Ansicht
function voiceRows($incId, $where, $args, $anon = false) { global $db;
  $s = $db->prepare("SELECT v.id,v.channel_id,v.user_id,v.guest_id,v.from_label,v.rec_at,v.created,v.upd,v.dur_ms,v.file,v.transcript,v.tr_state,v.audio_del,u.name,r.name role_name,r.color role_color,m.name mode_name
    FROM voice v LEFT JOIN users u ON u.id=v.user_id LEFT JOIN participants p ON p.incident_id=v.incident_id AND p.user_id=v.user_id LEFT JOIN roles r ON r.id=p.role_id LEFT JOIN modes m ON m.code=p.mode
    WHERE v.incident_id=? $where ORDER BY v.id"); $s->execute(array_merge([(int)$incId], $args));
  return array_map(fn($v) => ['id' => (int)$v['id'], 'ch' => (int)$v['channel_id'], 'uid' => $anon || $v['user_id'] === null ? null : (int)$v['user_id'], 'guest' => $v['guest_id'] !== null ? 1 : 0,
    'name' => $v['guest_id'] !== null || $v['user_id'] === null ? (string)$v['from_label'] : ($anon ? ($v['role_name'] ?: ($v['mode_name'] ?: 'Einsatzkraft')) : $v['name']), 'color' => $v['role_color'],
    'rec_at' => (int)$v['rec_at'], 'at' => (int)$v['created'], 'upd' => (int)$v['upd'], 'dur' => (int)$v['dur_ms'], 'audio' => $v['file'] ? 1 : 0, 'tr' => $v['transcript'], 'trs' => (int)$v['tr_state']], $s->fetchAll()); }
// Anwesenheit in den Konferenzen; veraltete Meldungen entfernen (Gerät weg, App beendet) und als Austritt protokollieren
function voiceConfList($incId) { global $db, $now; $id = (int)$incId;
  $s = $db->prepare("SELECT * FROM voice_conf WHERE incident_id=? AND seen<?"); $s->execute([$id, $now - VOICE_STALE_S]);
  foreach ($s->fetchAll() as $c) { $d = $db->prepare("DELETE FROM voice_conf WHERE incident_id=? AND ident=? AND seen<?"); $d->execute([$id, $c['ident'], $now - VOICE_STALE_S]); if ($d->rowCount()) voiceConfLog($id, $c, false); }
  $s = $db->prepare("SELECT c.channel_id ch,c.ident,c.user_id,c.guest_id,c.name,c.joined,CASE WHEN m.ident IS NULL THEN 0 ELSE 1 END muted FROM voice_conf c LEFT JOIN voice_mute m ON m.incident_id=c.incident_id AND m.channel_id=c.channel_id AND m.ident=c.ident WHERE c.incident_id=? ORDER BY c.joined"); $s->execute([$id]);
  return array_map(fn($c) => ints($c, ['ch', 'user_id', 'guest_id', 'joined', 'muted']), $s->fetchAll()); }
// stumm geschaltet (voice_mute): Token ohne Senderecht; Stummschalten und Aufheben ändern das Recht im Raum sofort (UpdateParticipant)
function voiceMuted($incId, $ch, $ident) { global $db; $s = $db->prepare("SELECT 1 FROM voice_mute WHERE incident_id=? AND channel_id=? AND ident=?"); $s->execute([(int)$incId, (int)$ch, $ident]); $r = (bool)$s->fetchColumn(); $s->closeCursor(); return $r; }
function voiceLkPerm($incId, $ch, $ident, $pub) { if (!voiceLkReady()) return; $rm = voiceRoom($incId, $ch);
  after(function () use ($rm, $ident, $pub) { voiceLkApi('UpdateParticipant', ['room' => $rm, 'identity' => $ident, 'permission' => ['canSubscribe' => true, 'canPublish' => (bool)$pub, 'canPublishData' => false, 'canPublishSources' => ['MICROPHONE']]], ['room' => $rm, 'roomAdmin' => true]); }); }
function voiceChName($ch) { global $db; $s = $db->prepare("SELECT name FROM voice_channels WHERE id=?"); $s->execute([(int)$ch]); $n = $s->fetchColumn(); $s->closeCursor(); return $n === false ? 'Kanal' : $n; }
function voiceConfLog($incId, $c, $in) { global $db, $now; $t = ($in ? 'tritt der Konferenz «' : 'verlässt die Konferenz «') . voiceChName($c['channel_id']) . '»' . ($in ? ' bei' : '');
  $db->prepare("INSERT INTO incident_log(incident_id,ts,user_id,kind,text,actor) VALUES(?,?,?,?,?,?)")->execute([(int)$incId, $now, $c['user_id'] ?? null, 'conf', $t, ($c['user_id'] ?? null) === null ? $c['name'] : null]); }
// Anwesenheit melden: ch = Kanal (Beitritt bzw. weiterhin verbunden), 0 = verlassen
function voiceConfSet($inc, $ident, $u, $gid, $name, $ch) { global $db, $now, $my; $id = (int)$inc['id'];
  $s = $db->prepare("SELECT * FROM voice_conf WHERE incident_id=? AND ident=?"); $s->execute([$id, $ident]); $old = $s->fetch(); $s->closeCursor();
  if ($old && (int)$old['channel_id'] === $ch) { $db->prepare("UPDATE voice_conf SET seen=? WHERE incident_id=? AND ident=?")->execute([$now, $id, $ident]); return; }
  if ($old) { $db->prepare("DELETE FROM voice_conf WHERE incident_id=? AND ident=?")->execute([$id, $ident]); voiceConfLog($id, $old, false); }
  if ($ch) { $c = ['channel_id' => $ch, 'user_id' => $u, 'name' => $name];
    $db->prepare(($my ? 'REPLACE' : 'INSERT OR REPLACE') . " INTO voice_conf(incident_id,ident,channel_id,user_id,guest_id,name,joined,seen) VALUES(?,?,?,?,?,?,?,?)")->execute([$id, $ident, $ch, $u, $gid, $name, $now, $now]); voiceConfLog($id, $c, true); } }
// Link für Externe (k = token): gültig nur im laufenden Einsatz, solange nicht entfernt und beim Einsatztyp erlaubt
function voiceGuest() { global $db; $k = (string)($_GET['k'] ?? '');
  if (!preg_match('/^[0-9a-f]{32}$/', $k)) fail('Dieser Link ist ungültig.', 404);
  $s = $db->prepare("SELECT g.*,c.name ch_name FROM voice_guests g LEFT JOIN voice_channels c ON c.id=g.channel_id WHERE g.token=?"); $s->execute([$k]); $g = $s->fetch(); $s->closeCursor();
  if (!$g || $g['removed'] !== null) fail('Dieser Link ist ungültig oder wurde entfernt.', 404);
  $inc = incById($g['incident_id']);
  if ($inc['ended_at'] !== null) out(['ended' => 1, 'label' => $g['label'], 'kind_name' => kindOf($inc)['name']]);
  if (!feature($inc, 'voice') || !voiceKind($inc)['guests']) fail('Der Funk für Externe ist für diesen Einsatz ausgeschaltet.', 403);
  return [ints($g, ['id', 'incident_id', 'channel_id', 'speak']), $inc]; }
// Testaufnahme für «Testen» der Transkription: 1 s Stille als WAV (8 kHz, 16 Bit, mono)
function voiceWavSilence() { $n = 8000; $d = str_repeat("\0\0", $n); return 'RIFF' . pack('V', 36 + strlen($d)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data' . pack('V', strlen($d)) . $d; }

// Routen: incident/voice, voice/get, incident/voice/join, incident/voice/jjoin, incident/voice/conf, incident/voice/mute, incident/voice/channels, incident/voice/guest/save, incident/voice/guest/remove, voice/cfg, voice/cfg/save, voice/test
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function voiceRoute($route) { global $a, $act, $ai, $all, $b, $c, $ch, $chs, $code, $db, $e, $ep, $f, $g, $gid, $h, $i, $id, $ident, $ids, $in, $inc, $j, $k, $known, $ks, $l, $lb, $lk, $m, $me, $mem, $my, $n, $ne, $nm, $no, $now, $o, $old, $on, $p, $pub, $r, $rid, $s, $sp, $str, $t, $t0, $tk, $tmp, $tr, $tu, $uid, $url, $v, $vc, $vid, $vk, $vm, $vw, $x;
 switch ($route) {
 default: return;
 case 'incident/voice': // Durchsage hochladen: ch, data (Base64), mime, dur (ms), rec_at (Aufnahmezeit, z. B. aus einem Funkloch nachgesendet), inc (Einsatz der Aufnahme)
  $inc = activeIncident(); if (!$inc || (!empty($in['inc']) && (int)$in['inc'] !== (int)$inc['id'])) fail('Der Einsatz dieser Aufnahme ist beendet', 410);
  $ch = (int)($in['ch'] ?? 0); $c = array_values(array_filter(voiceMine($inc), fn($x) => $x['id'] === $ch))[0] ?? null;
  if (!$c || !$c['speak']) fail('In diesem Kanal darfst du nicht sprechen', 403);
  if (!voiceAnnOn($inc)) fail('Durchsagen sind ausgeschaltet', 403);
  $vid = voiceStore($inc, $ch, $uid, null, null, $in);
  if (($l = voiceLvl($inc)) !== 'none') pushTo(array_diff(voiceHearers($inc, $ch), [$uid]), ['t' => 'Durchsage «' . $c['name'] . '»', 'b' => $me['name'] . ' (' . voiceDur((int)($in['dur'] ?? 0)) . ')', 'tag' => 'v:' . $vid] + pushLvl($l));
  out(['ok' => true, 'id' => $vid]);
 case 'voice/get': // Aufnahme abspielen (Audio, kein JSON): laufender Einsatz mit hörbarem Kanal oder Einsatzleitung; beendete wie das Log (incView, my=1), nicht in anonymisierter Ansicht
  $s = $db->prepare("SELECT v.*,i.ended_at FROM voice v JOIN incidents i ON i.id=v.incident_id WHERE v.id=?"); $s->execute([(int)($_GET['id'] ?? 0)]); $v = $s->fetch(); $s->closeCursor();
  if (!$v) fail('Aufnahme nicht gefunden', 404); $inc = incById($v['incident_id']);
  if ($v['ended_at'] === null) { if (!incAllowed($inc) || (!canManage($inc) && !in_array((int)$v['channel_id'], array_column(voiceMine($inc), 'id'), true))) fail('Diesen Kanal hörst du nicht', 403); }
  else { $vw = incView((int)$inc['id']); if ($vw && (!myBtns()['log'] || $vw === 2 || anonAny($inc))) fail('Aufnahmen gibt es in der anonymisierten Ansicht nicht', 403); }
  if (!($p = voicePath($v)) || !is_file($p)) fail('Die Aufnahme wurde gelöscht', 404);
  header('Content-Type: ' . $v['mime']); header('Content-Length: ' . filesize($p)); header('Cache-Control: private, max-age=86400'); readfile($p); exit;
 case 'incident/voice/join': // Zugang zur Live-Konferenz eines Kanals (LiveKit): url, token; senden nur mit Sprechrecht
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!voiceConfOn($inc)) fail('Die Live-Konferenz ist für diesen Einsatz nicht verfügbar', 403);
  $ch = (int)($in['ch'] ?? 0); $c = array_values(array_filter(voiceMine($inc), fn($x) => $x['id'] === $ch))[0] ?? null; if (!$c) fail('Diesen Kanal hörst du nicht', 403);
  $vm = voiceMuted($inc['id'], $ch, 'u' . $uid) ? 1 : 0;
  out(['url' => voiceCfg()['lk']['url'], 'token' => voiceLkToken(voiceRoom($inc['id'], $ch), 'u' . $uid, voiceAnonName($inc, $uid), $c['speak'] && !$vm), 'room' => voiceRoom($inc['id'], $ch), 'speak' => $c['speak'], 'muted' => $vm]); // Name im Medienserver ohne Personendaten (auch Externe sind im Raum); die App zeigt die Namen aus voice_conf
 case 'incident/voice/jjoin': // gemeinsame Live-Konferenz eines gemeinsamen Einsatzes (Issue #60): LiveKit der auslösenden Organisation, sonst des ersten Mitglieds mit Konferenz
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!feature($inc, 'voice')) fail('Funk ist für diesen Einsatz ausgeschaltet', 403);
  out(fedVoiceJoin($inc));
 case 'incident/voice/conf': // Anwesenheit in der Konferenz melden: ch = verbunden mit diesem Kanal, 0 = verlassen (Log «tritt der Konferenz bei / verlässt sie»)
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); $ch = (int)($in['ch'] ?? 0);
  if ($ch && (!voiceConfOn($inc) || !in_array($ch, array_column(voiceMine($inc), 'id'), true))) fail('Diesen Kanal hörst du nicht', 403);
  voiceConfSet($inc, 'u' . $uid, $uid, null, $me['name'], $ch); out(['ok' => true]);
 case 'incident/voice/mute': // Einsatzleitung: jemanden in der Konferenz eines Kanals stumm schalten (on 1) bzw. die Stummschaltung aufheben (on 0); ident u<User-ID> bzw. g<Gast-ID>
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur die Einsatzleitung kann in der Konferenz stumm schalten', 403);
  $ch = (int)($in['ch'] ?? 0); $ident = (string)($in['ident'] ?? ''); $on = !empty($in['on']);
  if (!preg_match('/^[ug]\d+$/', $ident) || !in_array($ch, array_column(voiceIncCh($inc), 'id'), true)) fail('Ungültige Angaben');
  if ($ident === 'u' . $uid) fail('Dich selbst schaltest du über «Mikrofon offen» stumm.');
  $s = $db->prepare("SELECT name FROM voice_conf WHERE incident_id=? AND ident=?"); $s->execute([$inc['id'], $ident]); $nm = $s->fetchColumn(); $s->closeCursor();
  if ($nm === false && $ident[0] === 'u') { $s = $db->prepare("SELECT name FROM users WHERE id=?"); $s->execute([(int)substr($ident, 1)]); $nm = $s->fetchColumn(); $s->closeCursor(); }
  if ($nm === false) $nm = $ident[0] === 'u' ? 'Einsatzkraft' : 'Externe';
  if ($on) $db->prepare(($my ? 'REPLACE' : 'INSERT OR REPLACE') . " INTO voice_mute(incident_id,channel_id,ident,by_user,at) VALUES(?,?,?,?,?)")->execute([$inc['id'], $ch, $ident, $uid, $now]);
  else $db->prepare("DELETE FROM voice_mute WHERE incident_id=? AND channel_id=? AND ident=?")->execute([$inc['id'], $ch, $ident]);
  // Senderecht nach dem Aufheben: wie beim Beitritt (Sprechrecht im Kanal bzw. des Links)
  $pub = false; if (!$on) { if ($ident[0] === 'u') { $x = array_values(array_filter(voiceMine($inc, (int)substr($ident, 1)), fn($c) => $c['id'] === $ch))[0] ?? null; $pub = $x && $x['speak']; }
    else { $s = $db->prepare("SELECT speak FROM voice_guests WHERE id=? AND incident_id=?"); $s->execute([(int)substr($ident, 1), $inc['id']]); $pub = (int)$s->fetchColumn() && voiceKind($inc)['guest_speak']; $s->closeCursor(); } }
  voiceLkPerm($inc['id'], $ch, $ident, $pub);
  logev($inc['id'], $uid, 'conf', ($on ? 'schaltet ' : 'hebt die Stummschaltung von ') . $nm . ($on ? ' in der Konferenz «' : ' in der Konferenz «') . voiceChName($ch) . ($on ? '» stumm' : '» auf'));
  out(['ok' => true]);
 case 'incident/voice/channels': // Einsatzleitung: Kanäle dieses Einsatzes (ids), null = wie beim Einsatztyp
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur die Einsatzleitung kann die Kanäle anpassen', 403);
  $all = array_column(voiceChannels(), 'id');
  if (($in['ids'] ?? null) === null) { $db->prepare("UPDATE incidents SET voice_ch=NULL WHERE id=?")->execute([$inc['id']]); logev($inc['id'], $uid, 'voicech', 'setzt die Funkkanäle auf die Vorgabe des Einsatztyps zurück'); out(['ok' => true]); }
  $ids = array_values(array_intersect($all, idsIn($in['ids']))); if (!$ids) fail('Mindestens ein Kanal muss bleiben');
  $db->prepare("UPDATE incidents SET voice_ch=? WHERE id=?")->execute([json_encode($ids), $inc['id']]);
  $nm = array_column(voiceChannels(), 'name', 'id'); logev($inc['id'], $uid, 'voicech', 'setzt die Funkkanäle: ' . implode(', ', array_map(fn($i) => $nm[$i], $ids)));
  out(['ok' => true]);
 case 'incident/voice/guest/save': // Einsatzleitung: Link für Externe (label, ch, speak) erstellen; Antwort mit token für funk.html?k=
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur die Einsatzleitung kann Links für Externe erstellen', 403);
  $vk = voiceKind($inc); if (!$vk['guests']) fail('Links für Externe sind für «' . kindOf($inc)['name'] . '» ausgeschaltet', 403);
  $lb = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['label'] ?? ''))), 0, 80); if ($lb === '') fail('Bitte eine Bezeichnung angeben (z. B. Organisation)');
  $ch = (int)($in['ch'] ?? 0); if (!in_array($ch, array_column(voiceIncCh($inc), 'id'), true)) fail('Unbekannter Kanal');
  $sp = !empty($in['speak']) && $vk['guest_speak'] ? 1 : 0; $tk = bin2hex(random_bytes(16));
  $db->prepare("INSERT INTO voice_guests(incident_id,token,label,channel_id,speak,created,created_by) VALUES(?,?,?,?,?,?,?)")->execute([$inc['id'], $tk, $lb, $ch, $sp, $now, $uid]); $gid = (int)$db->lastInsertId();
  logev($inc['id'], $uid, 'voiceguest', 'erstellt einen Link für Externe «' . $lb . '» (Kanal «' . voiceChName($ch) . '», ' . ($sp ? 'hören und sprechen' : 'nur hören') . ')');
  out(['ok' => true, 'id' => $gid, 'token' => $tk]);
 case 'incident/voice/guest/remove': // Einsatzleitung: Link für Externe entfernen (ungültig, aus der Konferenz entfernt)
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur die Einsatzleitung kann Links für Externe entfernen', 403);
  $s = $db->prepare("SELECT * FROM voice_guests WHERE id=? AND incident_id=? AND removed IS NULL"); $s->execute([(int)($in['id'] ?? 0), $inc['id']]); $g = $s->fetch(); $s->closeCursor(); if (!$g) fail('Link nicht gefunden', 404);
  $db->prepare("UPDATE voice_guests SET removed=? WHERE id=?")->execute([$now, $g['id']]); voiceKick($inc['id'], 'g' . $g['id']);
  logev($inc['id'], $uid, 'voiceguest', 'entfernt den Link für Externe «' . $g['label'] . '»'); out(['ok' => true]);
 case 'voice/cfg': need('cfg_conn'); // Verwaltung → Konnektivität → «Funk & Konferenz»: Einstellung, Kanäle, Auswahl für Mitglieder; Secret und Schlüssel nie, nur ob gesetzt
  $vc = voiceCfg(); $ep = voiceTrEp(); $ai = aiCfg();
  out(['cfg' => $vc, 'lk_secret_set' => setting('voice_lk_secret', '') !== '' ? 1 : 0, 'tr_key_set' => setting('voice_tr_key', '') !== '' ? 1 : 0, 'lk_ready' => voiceLkReady() ? 1 : 0,
    'tr_ep' => $ep ? ['host' => $ep['host'], 'ai' => trim($vc['tr']['url']) === '' ? 1 : 0] : null, 'ai_openai' => (int)$ai['on'] && $ai['provider'] === 'openai' && trim((string)$ai['base_url']) !== '' ? 1 : 0, 'curl' => function_exists('curl_init') ? 1 : 0,
    'channels' => voiceChannels(true), 'keep' => VOICE_KEEP, 'levels' => array_map(fn($k, $v) => ['k' => $k, 'name' => $v[0]], array_keys(ALARM_LEVELS), ALARM_LEVELS),
    'roles' => array_map(fn($r) => ints($r, ['id', 'can_voice', 'is_lead', 'active']), $db->query("SELECT id,name,color,can_voice,is_lead,active FROM roles ORDER BY id")->fetchAll()),
    'modes' => array_map(fn($m) => ints($m, ['active']), $db->query("SELECT code,name,active FROM modes ORDER BY id")->fetchAll()),
    'kinds' => array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color'], 'plans' => $k['plans'], 'voice' => features($k['id'])['voice'], 'msg_lvl' => kindLvl($k, 'msg')], kindsActive())),
    'storage' => ['n' => (int)$db->query("SELECT COUNT(*) FROM voice WHERE file IS NOT NULL")->fetchColumn(), 'bytes' => (int)$db->query("SELECT COALESCE(SUM(bytes),0) FROM voice WHERE file IS NOT NULL")->fetchColumn()]]);
 case 'voice/cfg/save': need('cfg_conn'); // cfg wie voice/cfg; lk_secret/tr_key leer = behalten, *_clear = löschen; channels = vollständige Liste in der Reihenfolge (ohne id = neu; fehlende bleiben, active 0 = aus)
  $c = (array)($in['cfg'] ?? []); $old = voiceCfg(); $b = fn($v) => empty($v) ? 0 : 1; $str = fn($v, $n) => mb_substr(trim((string)$v), 0, $n);
  $lk = (array)($c['lk'] ?? []); $url = $str($lk['url'] ?? '', 300); if ($url !== '' && !preg_match('~^wss?://[^\s/]+~i', $url)) fail('Adresse des Medienservers: wss://… (bzw. ws:// nur im eigenen Netz)');
  $tr = (array)($c['tr'] ?? []); $tu = $str($tr['url'] ?? '', 300); if ($tu !== '' && !preg_match('~^https?://[^\s/]+~i', $tu)) fail('Adresse des Transkriptionsdienstes: https://…');
  $ks = []; foreach (kinds() as $id => $k) { $x = (array)($c['kinds'][$id] ?? []); $o = $old['kinds'][$id] ?? VOICE_KIND;
    $ks[$id] = ['ann' => $b($x['ann'] ?? $o['ann'] ?? 1), 'conf' => $b($x['conf'] ?? $o['conf']), 'tr' => $b($x['tr'] ?? $o['tr']), 'guests' => $b($x['guests'] ?? $o['guests']), 'guest_speak' => $b($x['guest_speak'] ?? $o['guest_speak']),
      'keep' => isset(VOICE_KEEP[$x['keep'] ?? '']) ? $x['keep'] : $o['keep'], 'ch' => array_key_exists('ch', $x) ? ($x['ch'] === null ? null : idsIn($x['ch'])) : $o['ch'],
      'lvl' => array_key_exists('lvl', $x) ? (is_string($x['lvl']) && isset(ALARM_LEVELS[$x['lvl']]) ? $x['lvl'] : null) : $o['lvl']]; }
  $db->beginTransaction();
  if (isset($in['channels'])) { $chs = array_values((array)$in['channels']); if (count($chs) > 40) fail('Höchstens 40 Kanäle'); $mem = fn($v) => array_values(array_unique(array_filter(array_map('strval', (array)$v), fn($t) => preg_match('/^(all|lead|ex|r\d{1,9}|m[A-Za-z0-9_]{1,40})$/', $t))));
    $known = array_column(voiceChannels(true), 'id'); $act = 0;
    foreach ($chs as $i => $x) { $x = (array)$x; $nm = $str($x['name'] ?? '', 60); if ($nm === '') { $db->rollBack(); fail('Jeder Kanal braucht einen Namen'); }
      $h = $mem($x['hear'] ?? []); $sp = $mem($x['speak'] ?? []); if (!$h && !$sp) { $db->rollBack(); fail("Kanal «{$nm}»: Wer hört ihn?"); }
      $a = $b($x['active'] ?? 1); $act += $a; $id = (int)($x['id'] ?? 0);
      if ($id && in_array($id, $known, true)) $db->prepare("UPDATE voice_channels SET name=?,sort=?,hear=?,speak=?,plans=?,active=? WHERE id=?")->execute([$nm, $i + 1, json_encode($h), json_encode($sp), $b($x['plans'] ?? 0), $a, $id]);
      else $db->prepare("INSERT INTO voice_channels(name,sort,hear,speak,plans,active) VALUES(?,?,?,?,?,?)")->execute([$nm, $i + 1, json_encode($h), json_encode($sp), $b($x['plans'] ?? 0), $a]); }
    if (!$act) { $db->rollBack(); fail('Mindestens ein Kanal muss aktiv bleiben'); } }
  setSetting('voice', json_encode(['ann' => $b($c['ann'] ?? $old['ann']), 'max_s' => max(5, min(120, (int)($c['max_s'] ?? $old['max_s']))), 'listen' => $b($c['listen'] ?? $old['listen']), 'no_role' => $b($c['no_role'] ?? $old['no_role']),
    'lk' => ['on' => $b($lk['on'] ?? 0), 'url' => $url, 'key' => $str($lk['key'] ?? '', 200)], 'tr' => ['url' => $tu, 'model' => $str($tr['model'] ?? '', 100) ?: 'whisper-1', 'lang' => preg_match('/^[a-z]{2}$/', (string)($tr['lang'] ?? '')) ? $tr['lang'] : 'de'], 'kinds' => $ks], JSON_UNESCAPED_UNICODE));
  foreach (['lk_secret' => 'voice_lk_secret', 'tr_key' => 'voice_tr_key'] as $f => $k) { if (!empty($in[$f . '_clear'])) setSetting($k, ''); elseif (trim((string)($in[$f] ?? '')) !== '') setSetting($k, trim((string)$in[$f])); }
  if (isset($in['can_voice']) && is_array($in['can_voice'])) foreach ($in['can_voice'] as $rid => $v) $db->prepare("UPDATE roles SET can_voice=? WHERE id=?")->execute([$b($v), (int)$rid]); // Sprechrecht je Spezialrolle
  $db->commit(); out(['ok' => true]);
 case 'voice/test': need('cfg_conn'); // what lk: Medienserver erreichbar (ListRooms mit Schlüssel); tr: Transkriptionsdienst mit 1 s Stille
  if (($in['what'] ?? '') === 'tr') { $ep = voiceTrEp(); if (!$ep) fail('Kein Transkriptionsdienst eingerichtet'); $t0 = microtime(true);
    $tmp = tempnam(sys_get_temp_dir(), 'swv'); file_put_contents($tmp, voiceWavSilence());
    [$ne, $no] = netCheck($ep['url']); if ($ne) { @unlink($tmp); fail('Transkription: ' . $ne); }
    $h = curl_init($ep['url']); curl_setopt_array($h, CURL_CA + $no + [CURLOPT_POST => 1, CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $ep['key'] !== '' ? ['Authorization: Bearer ' . $ep['key']] : [],
      CURLOPT_POSTFIELDS => ['file' => new CURLFile($tmp, 'audio/wav', 'test.wav'), 'model' => $ep['model'], 'language' => $ep['lang'], 'response_format' => 'json']]);
    $r = curl_exec($h); $code = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $e = curl_error($h); @unlink($tmp); $j = is_string($r) ? json_decode($r, true) : null;
    if ($r === false || $code >= 400 || !is_array($j) || !array_key_exists('text', $j)) fail('Transkription: ' . ($e ?: (is_array($j) ? (string)($j['error']['message'] ?? (is_string($j['error'] ?? null) ? $j['error'] : "HTTP $code")) : "HTTP $code")));
    out(['ok' => true, 'ms' => (int)round((microtime(true) - $t0) * 1000), 'host' => $ep['host']]); }
  if (!voiceLkReady()) fail('Medienserver nicht vollständig eingerichtet (eingeschaltet, Adresse, API-Key und Secret)');
  $t0 = microtime(true); [$code, $j, $e] = voiceLkApi('ListRooms', [], ['roomList' => true]); if ($e !== '') fail('Medienserver: ' . $e);
  out(['ok' => true, 'ms' => (int)round((microtime(true) - $t0) * 1000), 'rooms' => count((array)($j['rooms'] ?? []))]);
 }
 fail('Unbekannte Route', 404);
}
