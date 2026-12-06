<?php
// Web-Push (RFC 8291, VAPID) und App-Push über FCM (Issue #67, #108)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in pushRoute() (vor dem switch aufgerufen).

// Push-Angaben zur Stufe (crit, stay, silent), gleich für Alarm, Nachrichten und Einsatzende
function pushLvl($l) { return ['crit' => $l === 'crit' ? 1 : 0, 'stay' => $l === 'high' ? 1 : 0, 'silent' => $l === 'low' ? 1 : 0]; }
function pushOk() { return function_exists('openssl_pkey_new') && function_exists('curl_multi_init') && function_exists('openssl_pkey_derive'); }
function vapid() { static $v = null; if ($v) return $v;
  $v = json_decode(setting('vapid', ''), true);
  if (!$v || empty($v['pem'])) { $k = ecNew(); openssl_pkey_export($k, $pem); $v = ['pub' => b64u(ecRaw($k)), 'pem' => $pem]; setSetting('vapid', json_encode($v)); }
  return $v; }
function vapidJwt($aud) { global $cfg; $v = vapid();
  $sub = $cfg['push_subject'] ?? ('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
  $h = b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . b64u(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
  openssl_sign($h, $der, openssl_pkey_get_private($v['pem']), OPENSSL_ALGO_SHA256);
  // DER (SEQUENCE{INTEGER r, INTEGER s}) → r||s mit je 32 Byte
  $o = 3 + (ord($der[1]) & 0x80 ? 1 : 0); $rl = ord($der[$o]); $r = substr($der, $o + 1, $rl); $o += 2 + $rl; $sl = ord($der[$o]); $sv = substr($der, $o + 1, $sl);
  $fix = fn($x) => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
  return $h . '.' . b64u($fix($r) . $fix($sv)); }
function pushEncrypt($payload, $p256dh, $auth) { // RFC 8291: ein Datensatz, aes128gcm
  $ua = b64ud($p256dh); $as = b64ud($auth); if (strlen($ua) !== 65 || strlen($as) < 16) return null;
  $eph = ecNew(); $ep = ecRaw($eph); $sec = openssl_pkey_derive(openssl_pkey_get_public(ecPub($ua)), $eph, 32); if ($sec === false) return null;
  $ikm = hash_hkdf('sha256', $sec, 32, "WebPush: info\0" . $ua . $ep, $as);
  $salt = random_bytes(16); $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt); $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
  $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
  return $salt . pack('N', 4096) . chr(65) . $ep . $ct . $tag; }
// Benachrichtigung für Personen vormerken; gesendet wird in out() nach der Antwort. $msg: t (Titel), b (Text), tag (wie die Quittierschlüssel der App), crit
function pushTo($userIds, $msg) { global $pushQ; if ((!pushOk() && !fcmOk()) || !$userIds) return; foreach (array_unique(array_map('intval', $userIds)) as $u) $pushQ[] = [$u, $msg]; }
// Ohne fastcgi_finish_request/litespeed_finish_request (IIS mit php-cgi) kann out() die Antwort nicht vor dem Senden beenden; z. B. «Alarm auslösen»
// wartete dann auf alle Push-Dienste. pushBg() übergibt die Warteschlange deshalb einer zweiten Anfrage an den eigenen Server (Route push/bg, pushBgRun,
// signiert mit settings.bg_key) und wartet höchstens PUSH_BG_MS: Die zweite Anfrage sendet weiter, auch wenn niemand mehr auf sie wartet (ignore_user_abort).
// Verbunden wird immer mit der eigenen Adresse (SERVER_ADDR, unter IIS LOCAL_ADDR), auch bei einem fremden Host-Header (dann scheitert TLS bzw. IIS kennt die Site nicht).
// Scheitert die Übergabe, sendet out() wie bisher selbst. config.php 'push_bg' => false schaltet die Übergabe aus.
const PUSH_BG_MS = 700;
function bgKey() { $k = setting('bg_key', ''); if (strlen($k) < 32) { $k = bin2hex(random_bytes(32)); setSetting('bg_key', $k); } return $k; }
function pushBg() { global $pushQ, $cfg; if (!$pushQ || ($cfg['push_bg'] ?? true) === false || !function_exists('curl_init')) return false;
  $ip = (string)($_SERVER['SERVER_ADDR'] ?? $_SERVER['LOCAL_ADDR'] ?? '127.0.0.1'); $port = (int)($_SERVER['SERVER_PORT'] ?? 0); $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
  if (!filter_var($ip, FILTER_VALIDATE_IP) || !$port || !preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9.-]+)$/', $host)) return false;
  $tls = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
  $q = json_encode($pushQ, JSON_UNESCAPED_UNICODE); $t = time(); $body = json_encode(['t' => $t, 'q' => $q, 'sig' => hash_hmac('sha256', $t . '.' . $q, bgKey())]);
  $url = ($tls ? 'https' : 'http') . '://' . $host . ':' . $port . ($_SERVER['SCRIPT_NAME'] ?? '/api/index.php') . '?r=push/bg';
  $h = curl_init($url);
  curl_setopt_array($h, CURL_CA + [CURLOPT_RESOLVE => [trim($host, '[]') . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)], CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
    CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT_MS => 500, CURLOPT_TIMEOUT_MS => PUSH_BG_MS, CURLOPT_NOSIGNAL => true]);
  $r = curl_exec($h); $e = curl_errno($h); $c = (int)curl_getinfo($h, CURLINFO_HTTP_CODE); $sent = curl_getinfo($h, CURLINFO_SIZE_UPLOAD) >= strlen($body);
  // übergeben: Anfrage ganz gesendet und Zeit abgelaufen (die zweite Anfrage sendet noch) oder schon fertig
  $ok = ($e === CURLE_OPERATION_TIMEDOUT && $sent) || ($c === 200 && (json_decode((string)$r, true)['ok'] ?? 0));
  if (!$ok) { alog('warn', 'push', 'Übergabe an Hintergrundanfrage fehlgeschlagen, Senden direkt', ['http' => $c ?: null, 'curl' => $e ?: null]); return false; }
  $pushQ = []; return true; }
// Route push/bg (vor der Anmeldung, nur mit gültiger Signatur): sendet die Warteschlange einer anderen Anfrage
function pushBgRun($in) { global $pushQ, $now; ignore_user_abort(true); set_time_limit(120);
  $t = (int)($in['t'] ?? 0); $q = (string)($in['q'] ?? '');
  if (abs($now - $t) > 60 || !hash_equals(hash_hmac('sha256', $t . '.' . $q, bgKey()), (string)($in['sig'] ?? ''))) fail('Nicht erlaubt', 403);
  $pushQ = array_values(array_filter((array)json_decode($q, true), fn($x) => is_array($x) && count($x) === 2 && is_int($x[0]) && is_array($x[1])));
  pushFlush(); out(['ok' => 1]); }
// Push in der Sprache der Person (Issue #66): t/b übersetzt, up = Titel gross schreiben
function pushLang($q, $ids) { global $db; $in = implode(',', array_fill(0, count($ids), '?')); $dl = langDefault(); $ul = [];
  try { $s = $db->prepare("SELECT id, lang, lang_ui FROM users WHERE id IN ($in)"); $s->execute($ids); foreach ($s->fetchAll() as $r) $ul[(int)$r['id']] = langOk($r['lang']) ? $r['lang'] : (langOk($r['lang_ui']) ? $r['lang_ui'] : $dl); } catch (Throwable $e) {}
  foreach ($q as &$x) { $l = $ul[$x[0]] ?? $dl; $m = $x[1];
    if (isset($m['t'])) $m['t'] = !empty($m['up']) ? i18nUp($l, $m['t']) : i18nTr($l, $m['t']); if (isset($m['b'])) $m['b'] = i18nTr($l, $m['b']); unset($m['up']); $x[1] = $m; }
  return $q; }
function pushFlush() { global $db, $pushQ; $q = $pushQ; $pushQ = []; if (!$q) return;
  $ids = array_values(array_unique(array_column($q, 0))); $in = implode(',', array_fill(0, count($ids), '?'));
  $subs = []; if (pushOk()) { $s = $db->prepare("SELECT s.* FROM push_subs s JOIN users u ON u.id=s.user_id WHERE u.active=1 AND s.user_id IN ($in)"); $s->execute($ids); $subs = $s->fetchAll(); }
  $mh = curl_multi_init(); $hs = []; $jwt = [];
  alog('info', 'push', 'Push ausgelöst', ['msgs' => count($q), 'users' => count($ids), 'web_subs' => count($subs), 'app' => fcmOk() ? 1 : 0]); // zeigt, dass überhaupt gesendet wird
  $q = pushLang($q, $ids); // je Person übersetzt (Issue #66)
  $hn = fcmQueue($mh, $q, $ids); // native Apps (Issue #108), im selben curl_multi
  foreach ($q as [$u, $m]) foreach ($subs as $sub) { if ((int)$sub['user_id'] !== $u || !empty($m['ping'])) continue; // stiller Test nur für Apps: Web-Push muss immer etwas anzeigen
    $pu = parse_url($sub['endpoint']); if (!$pu || !in_array($pu['scheme'] ?? '', ['https', 'http'], true)) continue;
    $aud = $pu['scheme'] . '://' . $pu['host'] . (isset($pu['port']) ? ':' . $pu['port'] : ''); $jwt[$aud] = $jwt[$aud] ?? vapidJwt($aud);
    $body = pushEncrypt(json_encode($m, JSON_UNESCAPED_UNICODE), $sub['p256dh'], $sub['auth']); if ($body === null) continue;
    $nk = $aud; $nc[$nk] = $nc[$nk] ?? netCheck($sub['endpoint']); if ($nc[$nk][0]) continue; // Issue #274: nur öffentliche Push-Dienste
    $h = curl_init($sub['endpoint']);
    curl_setopt_array($h, CURL_CA + $nc[$nk][1] + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
      CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: ' . (!empty($m['crit']) ? 3600 : 600), 'Urgency: high', 'Topic: ' . substr(preg_replace('/[^A-Za-z0-9_-]/', '_', (string)($m['rp'] ?? $m['tag'] ?? 'sw')), 0, 32), 'Authorization: vapid t=' . $jwt[$aud] . ', k=' . vapid()['pub']]]);
    curl_multi_add_handle($mh, $h); $hs[] = [$h, (int)$sub['id']]; }
  do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1); } while ($run && $st === CURLM_OK);
  $wok = 0; $wgone = 0;
  foreach ($hs as [$h, $id]) { $c = curl_getinfo($h, CURLINFO_HTTP_CODE); if ($c >= 200 && $c < 300) $wok++;
    elseif ($c === 404 || $c === 410) { $wgone++; $db->prepare("DELETE FROM push_subs WHERE id=?")->execute([$id]); } // abgelaufen
    else alog('warn', 'push', 'Web-Push abgelehnt', ['http' => $c, 'host' => parse_url((string)curl_getinfo($h, CURLINFO_EFFECTIVE_URL), PHP_URL_HOST), 'sub' => $id, 'err' => curl_error($h) ?: null]);
    curl_multi_remove_handle($mh, $h); }
  if ($hs) alog($wgone ? 'warn' : 'info', 'push', 'Web-Push an Push-Dienste übergeben', ['ok' => $wok, 'expired' => $wgone, 'failed' => count($hs) - $wok - $wgone]); // abgelaufene Abos werden gelöscht, das Gerät muss Push neu einschalten
  fcmDone($mh, $hn);
  curl_multi_close($mh); }
// Optional: config.php 'fcm' = Pfad zur JSON-Datei des Firebase-Dienstkontos des App-Projekts. iOS läuft über FCM zu Apple (APNs).
// Zugriffstoken per JWT (RS256, Dienstkonto) bei Google, zwischengespeichert in api/data/fcm_token.json bis kurz vor Ablauf. Fehler nur ins error_log.
function fcmCfg() { global $cfg; static $c = false; if ($c !== false) return $c; $c = null; $f = $cfg['fcm'] ?? null;
  if (!is_string($f) || $f === '' || !is_readable($f) || !function_exists('openssl_sign') || !function_exists('curl_multi_init')) return null;
  $j = json_decode((string)@file_get_contents($f), true);
  if (is_array($j) && !empty($j['project_id']) && !empty($j['client_email']) && !empty($j['private_key'])) $c = $j;
  return $c; }
// Warum App-Push nicht eingerichtet ist (für das Applikationslog), null = eingerichtet bzw. nicht vorgesehen ('fcm' fehlt in config.php)
function fcmWhy() { global $cfg; $f = $cfg['fcm'] ?? null; if (fcmOk()) return null;
  if (!is_string($f) || $f === '') return 'In config.php fehlt der Eintrag fcm (Pfad zur JSON-Datei des Firebase-Dienstkontos)';
  if (!is_readable($f)) return 'Datei des Firebase-Dienstkontos nicht lesbar: ' . basename($f);
  if (!function_exists('openssl_sign') || !function_exists('curl_multi_init')) return 'PHP ohne openssl oder curl';
  return 'Datei des Firebase-Dienstkontos ungültig (project_id, client_email oder private_key fehlt): ' . basename($f); }
function fcmOk() { return fcmCfg() !== null; }
// Gibt es Apps, die sich je für Push angemeldet haben oder als App angemeldet sind? Dann ist fehlendes FCM eine Warnung wert, sonst nicht (reine Web-Installation)
function pushNativeAny() { global $db; static $r = null; if ($r === null) { try { $r = (bool)$db->query("SELECT 1 FROM sessions LIMIT 1")->fetchColumn() || (bool)$db->query("SELECT 1 FROM push_native LIMIT 1")->fetchColumn(); } catch (Throwable $e) { $r = false; } } return $r; }
function fcmToken($renew = false) { $c = fcmCfg(); $f = __DIR__ . '/data/fcm_token.json'; if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true);
  $t = json_decode((string)@file_get_contents($f), true);
  if (!$renew && is_array($t) && ($t['email'] ?? '') === $c['client_email'] && (int)($t['exp'] ?? 0) > time() + 300 && !empty($t['token'])) return $t['token'];
  $now = time(); $h = b64u(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . b64u(json_encode(['iss' => $c['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
    'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600], JSON_UNESCAPED_SLASHES));
  $k = openssl_pkey_get_private($c['private_key']); if (!$k || !openssl_sign($h, $sig, $k, OPENSSL_ALGO_SHA256)) { alog('err', 'push', 'FCM: privater Schlüssel des Dienstkontos ungültig'); return null; }
  $ch = curl_init('https://oauth2.googleapis.com/token');
  curl_setopt_array($ch, CURL_CA + [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $h . '.' . b64u($sig)])]);
  $raw = curl_exec($ch); $r = json_decode((string)$raw, true);
  if (empty($r['access_token'])) { alog('err', 'push', 'FCM: kein Zugriffstoken', ['http' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'resp' => mb_substr((string)$raw, 0, 300)]); return null; }
  @file_put_contents($f, json_encode(['token' => $r['access_token'], 'exp' => $now + (int)($r['expires_in'] ?? 3600), 'email' => $c['client_email']]), LOCK_EX);
  return $r['access_token']; }
// Nachricht für ein Gerät: Android nur data (die App zeigt selbst an, auch Vollbild-Alarm), iOS mit alert und Stufe über APNs
// $snd = Wahl des Geräts je Einsatztyp (push_native.snd); kritisch spielt iOS den Ton aus dem Bundle der App, Android wählt ihn selbst (kind, ksnd)
function fcmMsg($tok, $pf, $u, $m, $snd = null) {
  if (!empty($m['ping'])) { // stiller Test der Erreichbarkeit (Issue #308): nur Daten, nichts anzeigen; iOS als Hintergrund-Push (content-available, vom System gedrosselt)
    $o = ['token' => $tok, 'data' => ['ping' => (string)$m['ping'], 'srv' => appBase(), 'uid' => (string)$u]];
    if ($pf !== 'ios') $o['android'] = ['priority' => 'HIGH', 'ttl' => '86400s'];
    if ($pf !== 'android') $o['apns'] = ['headers' => ['apns-priority' => '5', 'apns-push-type' => 'background'], 'payload' => ['aps' => ['content-available' => 1]]];
    return ['message' => $o]; }
  $tag = (string)($m['tag'] ?? 'sw'); $cr = !empty($m['crit']); $sy = !empty($m['stay']); $si = !empty($m['silent']);
  $d = ['t' => (string)($m['t'] ?? ''), 'b' => mb_substr((string)($m['b'] ?? ''), 0, 1000), 'tag' => $tag, 'crit' => $cr ? '1' : '0', 'stay' => $sy ? '1' : '0', 'silent' => $si ? '1' : '0', 'srv' => appBase(), 'uid' => (string)$u];
  if (isset($m['kind'])) { $d['kind'] = (string)$m['kind']; $d['ksnd'] = (string)($m['ksnd'] ?? ''); }
  if (isset($m['end'])) { $d['end'] = (string)$m['end']; $d['rt'] = empty($m['rt']) ? '0' : '1'; } // Einsatzende (Issue #174): Meldungen des Einsatzes schliessen
  $rp = (string)($m['rp'] ?? $tag); // ersetzt diese Meldung (z. B. den Alarm), auch eine noch nicht zugestellte
  $o = ['token' => $tok, 'data' => $d];
  if ($pf !== 'ios') $o['android'] = ['priority' => 'HIGH', 'ttl' => $cr ? '3600s' : '600s', 'collapse_key' => $rp];
  if ($pf !== 'android') { $aps = ['alert' => ['title' => $d['t'], 'body' => $d['b']], 'thread-id' => $tag];
    if ($cr) $aps += ['sound' => ['critical' => 1, 'name' => sndApns(sndIn(json_decode((string)$snd, true))[$d['kind'] ?? ''] ?? ($m['ksnd'] ?? null)), 'volume' => 1.0], 'interruption-level' => 'critical'];
    elseif ($sy) $aps += ['sound' => 'default', 'interruption-level' => 'time-sensitive'];
    elseif ($si) $aps += ['interruption-level' => 'passive'];
    else $aps['sound'] = 'default';
    $o['apns'] = ['headers' => ['apns-priority' => $si ? '5' : '10', 'apns-push-type' => 'alert', 'apns-collapse-id' => substr($rp, 0, 64)], 'payload' => ['aps' => $aps]]; }
  return ['message' => $o]; }
// Anfragen an FCM in $mh einreihen; Rückgabe [[handle, push_native.id], …]
function fcmQueue($mh, $q, $ids) { global $db, $cfg;
  if (!fcmOk()) { if (!empty($cfg['fcm']) || pushNativeAny()) alog('warn', 'push', 'App-Push nicht gesendet', ['why' => fcmWhy()]); return []; }
  $in = implode(',', array_fill(0, count($ids), '?'));
  $s = $db->prepare("SELECT n.* FROM push_native n JOIN users u ON u.id=n.user_id LEFT JOIN sessions se ON se.id=n.session_id WHERE u.active=1 AND (n.session_id IS NULL OR se.id IS NOT NULL) AND n.user_id IN ($in)");
  $s->execute($ids); $ns = $s->fetchAll();
  if (!$ns) { alog('info', 'push', 'App-Push: kein Gerät der Empfänger für Push angemeldet', ['users' => count($ids)]); return []; }
  if (!($at = fcmToken())) return [];
  $url = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode(fcmCfg()['project_id']) . '/messages:send'; $hn = [];
  foreach ($q as [$u, $m]) foreach ($ns as $n) { if ((int)$n['user_id'] !== $u || (isset($m['sids']) && !in_array((int)$n['session_id'], (array)$m['sids'], true))) continue; // sids: nur diese Gerätesitzungen (stiller Test, Issue #308)
    $h = curl_init($url);
    curl_setopt_array($h, CURL_CA + [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(fcmMsg($n['token'], (string)$n['platform'], $u, $m, $n['snd'] ?? null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
      CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'Authorization: Bearer ' . $at]]);
    curl_multi_add_handle($mh, $h); $hn[] = [$h, (int)$n['id']]; }
  return $hn; }
// Antworten auswerten: ungültige oder abgemeldete Tokens löschen, abgelehnter Zugriffstoken verwirft den Zwischenspeicher
function fcmDone($mh, $hn) { global $db; $ok = 0;
  foreach ($hn as [$h, $id]) { $c = curl_getinfo($h, CURLINFO_HTTP_CODE); if ($c === 200) $ok++;
    if ($c !== 200) { $e = json_decode((string)curl_multi_getcontent($h), true)['error'] ?? []; $st = (string)($e['status'] ?? ''); $msg = (string)($e['message'] ?? '');
      foreach ((array)($e['details'] ?? []) as $x) if (is_array($x) && !empty($x['errorCode'])) $st = (string)$x['errorCode']; // FcmError: UNREGISTERED, SENDER_ID_MISMATCH, …
      if ($c === 404 || $st === 'UNREGISTERED' || $st === 'SENDER_ID_MISMATCH' || ($st === 'INVALID_ARGUMENT' && stripos($msg, 'token') !== false)) $db->prepare("DELETE FROM push_native WHERE id=?")->execute([$id]);
      else { if ($c === 401) @unlink(__DIR__ . '/data/fcm_token.json'); alog('warn', 'push', 'App-Push (FCM) abgelehnt', ['http' => $c, 'status' => $st ?: null, 'msg' => mb_substr($msg, 0, 200) ?: null, 'sub' => $id]); } }
    curl_multi_remove_handle($mh, $h); }
  if ($hn) alog('info', 'push', 'App-Push an FCM übergeben', ['ok' => $ok, 'failed' => count($hn) - $ok]); }
function pushAlarm($inc, $skip, $only = null) { global $db; if (!pushOk() && !fcmOk()) return;
  foreach ($db->query("SELECT id,exercise_mode FROM users WHERE active=1")->fetchAll() as $u) { $id = (int)$u['id']; if (in_array($id, $skip, true) || ($only !== null && !in_array($id, $only, true))) continue;
    $l = alarmLvl($inc, (int)$u['exercise_mode']); if ($l === 'none') continue;
    $k = kindOf($inc); // kind/ksnd: Ton kritischer Alarme in der App (Issue #171)
    pushTo([$id], ['t' => $k['name'], 'up' => 1, 'b' => $inc['message'], 'tag' => 'i:' . $inc['id'], 'kind' => $k['id'], 'ksnd' => $k['snd'] ?? null] + pushLvl($l)); } }
// Einsatzende (Issue #174): Meldungen des Einsatzes zurücknehmen statt nur eine neue zu senden. end = Einsatz (das Gerät schliesst die Meldungen
// i:, m:, v:, k: dieses Einsatzes), rp = Schlüssel, den die Meldung ersetzt (iOS apns-collapse-id, Android collapse_key, Web Topic: ein noch nicht
// zugestellter Alarm wird schon beim Push-Dienst ersetzt), rt = nur zurücknehmen. Teilnehmende ($pt) erhalten «beendet» gemäss end_lvl (none = nur
// zurücknehmen), übrige Alarmierte (wie pushAlarm: aufgeboten, nicht abwesend, nicht Übungsleitung, Stufe nicht «Keine») nur die Rücknahme.
// Android zeigt bei rt nichts; Web-Push muss immer etwas anzeigen (sonst sperren Browser das Abo) und iOS ersetzt den Alarm: dort still «beendet».
function pushEnd($inc, $pt) { global $db; if (!pushOk() && !fcmOk()) return;
  $k = kindOf($inc); $id = (int)$inc['id']; $el = noteLvl($inc, 'end'); $pt = array_map('intval', $pt);
  $m = ['t' => $k['name'] . ' beendet', 'up' => 1, 'b' => $k['name'] . ' beendet.', 'tag' => 'e:' . $id, 'end' => $id, 'rp' => 'i:' . $id];
  pushTo($pt, $el !== 'none' ? $m + pushLvl($el) : $m + ['rt' => 1] + pushLvl('low'));
  $iv = incInvite($inc); $p = exPlan($inc); $lead = $p ? exLeads($p) : []; $rt = [];
  foreach ($db->query("SELECT id,exercise_mode FROM users WHERE active=1")->fetchAll() as $u) { $x = (int)$u['id'];
    if (in_array($x, $pt, true) || in_array($x, $lead, true) || ($iv !== null && !in_array($x, $iv, true)) || incAbsent($inc, $x) || $x === (int)($inc['created_by'] ?? 0) || alarmLvl($inc, (int)$u['exercise_mode']) === 'none') continue;
    $rt[] = $x; }
  pushTo($rt, ['b' => $k['name'] . ' beendet, der Alarm ist nicht mehr aktuell.', 'rt' => 1] + $m + pushLvl('low')); }

// Routen: push/key, push/subscribe, push/unsubscribe, push/native/subscribe, push/native/unsubscribe
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function pushRoute($route) { global $db, $ep, $in, $k, $now, $pf, $r, $s, $sid, $sn, $t, $uid;
 switch ($route) {
 default: return;
 case 'push/key': if ($sid && !fcmOk()) alog('warn', 'push', 'App fragt nach Push, App-Push ist nicht eingerichtet', ['why' => fcmWhy()]); // App-Sitzung ($sid): sonst bliebe das Log stumm
  $r = ['enabled' => pushOk(), 'key' => pushOk() ? vapid()['pub'] : null, 'native' => fcmOk() ? 1 : 0]; // öffentlicher VAPID-Schlüssel für pushManager.subscribe; native = FCM eingerichtet (Issue #108)
  // Mit token (FCM, im Body): ist dieses Gerät für mich gültig angemeldet? Die App meldet sich sonst neu an (Abo gelöscht, Sitzung entfernt, FCM erst später eingerichtet)
  $t = trim((string)($in['token'] ?? ''));
  if ($t !== '') { $s = $db->prepare("SELECT 1 FROM push_native n LEFT JOIN sessions se ON se.id=n.session_id WHERE n.token=? AND n.user_id=? AND (n.session_id IS NULL OR se.id IS NOT NULL)"); $s->execute([$t, $uid]); $r['registered'] = $s->fetchColumn() ? 1 : 0; $s->closeCursor(); }
  out($r);
 case 'push/subscribe': // endpoint, keys: {p256dh, auth}; ein Gerät gehört immer der zuletzt angemeldeten Person
  if (!pushOk()) fail('Push ist auf diesem Server nicht verfügbar (PHP ohne openssl/curl)');
  $ep = (string)($in['endpoint'] ?? ''); $k = $in['keys'] ?? [];
  if (!preg_match('~^https://~', $ep) || strlen($ep) > 1000 || strlen(b64ud((string)($k['p256dh'] ?? ''))) !== 65 || strlen(b64ud((string)($k['auth'] ?? ''))) < 16) fail('Ungültiges Abonnement');
  if (netCheck($ep)[0]) fail('Ungültiges Abonnement'); // Issue #274: nur öffentliche Push-Dienste
  $db->prepare("DELETE FROM push_subs WHERE endpoint=?")->execute([$ep]);
  $db->prepare("INSERT INTO push_subs(user_id,endpoint,p256dh,auth,created) VALUES(?,?,?,?,?)")->execute([$uid, $ep, $k['p256dh'], $k['auth'], $now]);
  out(['ok' => true]);
 case 'push/unsubscribe': $db->prepare("DELETE FROM push_subs WHERE endpoint=? AND user_id=?")->execute([(string)($in['endpoint'] ?? ''), $uid]); out(['ok' => true]);
 /* ---------- Native Apps (Issue #108): Push über Firebase Cloud Messaging, Gerätesitzungen ---------- */
 case 'push/native/subscribe': // token (FCM-Registrierungstoken), platform android|ios, snd {Typ-ID: Ton} (Issue #171); ein Token gehört immer der zuletzt angemeldeten Person bzw. Sitzung
  if (!fcmOk()) { alog('warn', 'push', 'App wollte sich für Push anmelden, Push ist nicht eingerichtet', ['why' => fcmWhy()]); fail('Push für die App ist auf diesem Server nicht eingerichtet'); }
  $t = trim((string)($in['token'] ?? '')); if ($t === '' || strlen($t) > 4096 || !preg_match('/^[\x21-\x7e]+$/', $t)) fail('Ungültiger Token');
  $pf = in_array($in['platform'] ?? '', ['android', 'ios'], true) ? $in['platform'] : '';
  $db->prepare("DELETE FROM push_native WHERE token=?")->execute([$t]);
  $sn = sndIn($in['snd'] ?? []); // Töne kritischer Alarme je Einsatztyp (Issue #171)
  $db->prepare("INSERT INTO push_native(user_id,session_id,token,platform,created,snd) VALUES(?,?,?,?,?,?)")->execute([$uid, $sid, $t, $pf, $now, $sn ? json_encode((object)$sn) : null]);
  alog('info', 'push', 'App für Push angemeldet', ['platform' => $pf ?: null]);
  out(['ok' => true]);
 case 'push/native/unsubscribe': $db->prepare("DELETE FROM push_native WHERE token=? AND user_id=?")->execute([trim((string)($in['token'] ?? '')), $uid]); out(['ok' => true]);
 }
 fail('Unbekannte Route', 404);
}
