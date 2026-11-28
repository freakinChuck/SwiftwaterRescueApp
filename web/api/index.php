<?php
// Swiftwater Rescue API – Aufruf: api/index.php?r=<route>
$cfg = require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// Sicherheits-Header (Issue #271): auch dort, wo .htaccess nicht greift (IIS, Server ohne mod_headers); HSTS nur über HTTPS
(function () { header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Referrer-Policy: strict-origin-when-cross-origin');
  header("Content-Security-Policy: frame-ancestors 'self'; object-src 'none'; base-uri 'self'");
  $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off' || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
  if ($https) header('Strict-Transport-Security: max-age=31536000'); })();
ini_set('serialize_precision', '-1'); // Zahlen im JSON kurz ausgeben (47.481 statt 47.48100000000000164…), Hosting-Einstellung übersteuern
// HTTPS-Abrufe unter Windows (lokales DEV mit IIS): Zertifikate aus dem Windows-Speicher, PHP bringt dort keine Liste mit (sonst schlägt jeder Abruf fehl, Feedback zu #125)
define('CURL_CA', PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA] : []);
// Schutz vor Anfragen an interne Adressen (SSRF, Issue #274): Abrufe zu Adressen aus der Verwaltung, von Partnern oder aus Push-Abos nur zu
// öffentlichen IP-Adressen über http/https, ohne Weiterleitungen; die geprüfte Adresse wird über CURLOPT_RESOLVE festgehalten (kein DNS-Rebinding).
// Ausnahmen in config.php: 'net_allow' => ['ollama.lan', '10.0.0.5'] (Hosts bzw. IP-Adressen, z. B. eigener AI-, LiveKit- oder PostGIS-API-Server
// im internen Netz) oder 'net_private' => true (alle internen Adressen). Läuft dieser Server selbst auf localhost (Entwicklung), gilt alles als erlaubt.
function netIpPub($ip) { return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
  && !preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|0\.|169\.254\.|fe80:|fc|fd|::ffff:)/i', $ip); }
function netFree($host) { $c = $GLOBALS['cfg'] ?? []; $h = strtolower(trim((string)$host, '[]'));
  if (!empty($c['net_private'])) return true;
  if (in_array($h, array_map(fn($x) => strtolower(trim((string)$x, '[]')), (array)($c['net_allow'] ?? [])), true)) return true;
  $self = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''))); return in_array(trim($self, '[]'), ['localhost', '127.0.0.1', '::1'], true) || PHP_SAPI === 'cli'; }
// Prüft Adresse bzw. Host; [Fehler|null, curl-Optionen]. $ports = erlaubte Ports (null = alle)
function netCheck($url, $hostOnly = false) { $p = $hostOnly ? ['host' => $url, 'scheme' => 'tcp'] : parse_url((string)$url);
  $sch = strtolower($p['scheme'] ?? ''); $h = trim((string)($p['host'] ?? ''), '[]');
  if ($h === '' || (!$hostOnly && !in_array($sch, ['http', 'https'], true))) return ['Ungültige Adresse', []];
  $port = (int)($p['port'] ?? ($sch === 'https' ? 443 : 80));
  $opt = [CURLOPT_FOLLOWLOCATION => false] + (defined('CURLOPT_PROTOCOLS') ? [CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS] : []);
  if (netFree($h)) return [null, $opt];
  if (filter_var($h, FILTER_VALIDATE_IP)) $ips = [$h];
  else { $ips = []; foreach ((array)@dns_get_record($h, DNS_A | DNS_AAAA) as $r) if (!empty($r['ip']) || !empty($r['ipv6'])) $ips[] = $r['ip'] ?? $r['ipv6'];
    if (!$ips) { $g = @gethostbynamel($h); $ips = $g ?: []; } }
  if (!$ips) return [null, $opt]; // nicht auflösbar: curl scheitert selbst (oder fragt über einen Proxy, der intern nicht weiterleitet)
  foreach ($ips as $ip) if (!netIpPub($ip)) { alog('warn', 'net', 'Abruf zu interner Adresse abgelehnt', ['host' => $h]); return ['Adresse im internen Netz nicht erlaubt: ' . $h . ' (Ausnahme in config.php mit net_allow)', []]; }
  if (!$hostOnly) $opt[CURLOPT_RESOLVE] = [$h . ':' . $port . ':' . (str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0])];
  return [null, $opt]; }
function out($d, $c = 200) { if ($c < 400 && isset(APPLOG_ROUTES[$GLOBALS['route'] ?? ''])) alogRoute($d); // Ereignis fürs Applikationslog (Issue #139)
  http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE);
  if (!empty($GLOBALS['pushQ']) || !empty($GLOBALS['AFTER'])) { // Web-Push erst nach der Antwort senden (Issue #67), damit z. B. «Alarm auslösen» nicht auf die Push-Dienste wartet
    ignore_user_abort(true); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request(); else flush(); // cyon läuft mit LiteSpeed
    try { if (!empty($GLOBALS['pushQ'])) pushFlush(); } catch (Throwable $e) { alog('err', 'push', 'Senden fehlgeschlagen: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); }
    // Nachlauf (after): Arbeiten, auf die niemand warten soll, z. B. Pegel und Abfluss beim BAFU abfragen (Issue #125)
    foreach ($GLOBALS['AFTER'] ?? [] as $f) { try { set_time_limit(60); $f(); } catch (Throwable $e) { alog('err', 'api', 'Nachlauf fehlgeschlagen: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } } }
  exit; }
function after($f) { $GLOBALS['AFTER'][] = $f; }
function fail($m, $c = 400) { out(['error' => $m], $c); }
// Unerwartete Fehler (z. B. Datenbank gesperrt) als JSON melden statt leerer 500-Antwort; offene Transaktion zurückrollen, Details ins Fehlerprotokoll
set_exception_handler(function ($e) { global $db;
  try { if ($db && $db->inTransaction()) $db->rollBack(); } catch (Throwable $x) {} // zuerst zurückrollen, sonst ginge der Log-Eintrag mit verloren
  alog('err', 'api', 'Serverfehler: ' . $e->getMessage(), ['type' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine()]);
  fail('Serverfehler, bitte nochmals versuchen', 500); });

/* ---------- Technisches Applikationslog (Issue #139) ---------- */
// Ereignisse, Warnungen und Fehler in der Tabelle app_log (Verwaltung → System → «Applikationslog», Recht applog), gelöscht nach applog_days Tagen.
// alog schreibt nie einen Fehler weiter (der Log-Eintrag darf eine Anfrage nicht scheitern lassen); Warnungen und Fehler gehen zusätzlich ins error_log des Servers.
// Nie Passwörter, Schlüssel oder Inhalte von Einsätzen ins Log, nur Kennungen und technische Angaben.
const APPLOG_LVL = ['info' => 'Ereignis', 'warn' => 'Warnung', 'err' => 'Fehler'];
const APPLOG_CATS = ['api' => 'Server', 'net' => 'Netzwerk', 'php' => 'PHP', 'auth' => 'Anmeldung', 'user' => 'Benutzer & Rollen', 'cfg' => 'Einstellungen', 'inc' => 'Einsatz', 'anon' => 'Anonymisierung',
  'push' => 'Push', 'overpass' => 'Geodaten-Quellen', 'air' => 'Helikopter', 'hydro' => 'Pegel & Abfluss', 'ai' => 'AI-Assistent', 'mail' => 'E-Mail-Alarm', 'voice' => 'Funk & Konferenz', 'geo' => 'Geodaten übernehmen', 'veh' => 'Fahrzeuge', 'dsar' => 'Datenschutz', 'fed' => 'Partnerorganisationen', 'docs' => 'Dokumente', 'client' => 'Browser & App'];
const APPLOG_MAX = 50; // höchstens so viele Einträge je Anfrage (z. B. Warnungen in einer Schleife)
const APPLOG_DAYS = 30; // Standard der Aufbewahrung in Tagen (Einstellung applog_days, 1–365)
// Erfolgreiche Anfragen dieser Routen sind Ereignisse (Eintrag in out(), also erst, wenn die Route durchgelaufen ist): Route => [Bereich, Text]
const APPLOG_ROUTES = ['hydro/curve/calc' => ['hydro', 'Kennlinie einer Messstation berechnet'], 'hydro/curve/save' => ['hydro', 'Kennlinie einer Messstation gespeichert'], 'hydro/reach/propose' => ['hydro', 'Abschnitte vorgeschlagen'], 'hydro/reach/save' => ['hydro', 'Abschnitt gespeichert'], 'hydro/reach/remove' => ['hydro', 'Abschnitt entfernt'], 'doc/folder/save' => ['docs', 'Ordner der Dokumentenablage gespeichert'], 'doc/save' => ['docs', 'Eintrag der Dokumentenablage gespeichert'], 'doc/upload/done' => ['docs', 'Datei der Dokumentenablage hochgeladen'],
  'doc/ack/cfg' => ['docs', 'Lesebestätigung eingestellt'], 'doc/sug' => ['docs', 'Vorschlag zur Dokumentenablage eingereicht'], 'doc/sug/take' => ['docs', 'Vorschlag übernommen'], 'doc/sug/reject' => ['docs', 'Vorschlag abgelehnt'],
  'docs/cfg/save' => ['cfg', 'Einstellungen der Dokumentenablage gespeichert'], 'incident/doc/ext/save' => ['docs', 'Dokument für Externe freigegeben'], 'incident/doc/ext/remove' => ['docs', 'Freigabe für Externe zurückgenommen'],
  'concept/save' => ['cfg', 'Einsatzkonzept gespeichert'], 'concept/active' => ['cfg', 'Einsatzkonzept aktiviert bzw. deaktiviert'], 'concept/remove' => ['cfg', 'Einsatzkonzept gelöscht'], 'concepts/cfg/save' => ['cfg', 'Verhalten der Einsatzkonzepte gespeichert'],
  'incident/concept/load' => ['inc', 'Einsatzkonzept geladen'], 'incident/concept/remove' => ['inc', 'Einsatzkonzept entfernt'],
  'logout' => ['auth', 'Abgemeldet'], 'me/password' => ['auth', 'Eigenes Passwort geändert'], 'me/totp/enable' => ['auth', 'Zwei-Faktor-Anmeldung eingeschaltet'], 'me/totp/disable' => ['auth', 'Zwei-Faktor-Anmeldung ausgeschaltet'], 'me/totp/recovery' => ['auth', 'Neue Wiederherstellungscodes erzeugt'], 'user/totp/reset' => ['auth', 'Zwei-Faktor-Anmeldung einer Person ausgeschaltet'], 'me/testalarm' => ['push', 'Persönlicher Testalarm angefordert'], 'me/session/remove' => ['auth', 'App-Sitzung abgemeldet'],
  'user/save' => ['user', 'Benutzer gespeichert'], 'user/password' => ['user', 'Passwort zurückgesetzt'], 'user/active' => ['user', 'Benutzer aktiviert bzw. deaktiviert'], 'user/delete' => ['user', 'Benutzer gelöscht'],
  'skill/save' => ['user', 'Fähigkeit der Ausbildung gespeichert'], 'skill/remove' => ['user', 'Fähigkeit der Ausbildung entfernt'], 'skill/entry/save' => ['user', 'Ausbildung erfasst'], 'skill/entry/remove' => ['user', 'Ausbildung entfernt'],
  'urole/save' => ['user', 'Benutzerrolle gespeichert'], 'urole/remove' => ['user', 'Benutzerrolle entfernt'], 'group/save' => ['user', 'Einsatzgruppe gespeichert'], 'group/delete' => ['user', 'Einsatzgruppe gelöscht'],
  'settings/save' => ['cfg', 'Einstellungen gespeichert'], 'ai/cfg/save' => ['cfg', 'AI-Assistent eingestellt'], 'anon/cfg/save' => ['cfg', 'Anonymisierung eingestellt'], 'aar/cfg/save' => ['cfg', 'After Action Review eingerichtet'], 'aar/fb/request' => ['inc', 'Einsatzfeedback angefordert'], 'aar/fb/close' => ['inc', 'Einsatzfeedback abgeschlossen'], 'my/fb/save' => ['inc', 'Einsatzfeedback abgegeben'],
  'kind/save' => ['cfg', 'Einsatztyp gespeichert'], 'kind/delete' => ['cfg', 'Einsatztyp gelöscht'], 'mode/save' => ['cfg', 'Einrückoption gespeichert'], 'role/save' => ['cfg', 'Spezialrolle gespeichert'],
  'incident/start' => ['inc', 'Einsatz gestartet'], 'ex/start' => ['inc', 'Vorbereitete Übung gestartet'], 'ex/signup' => ['inc', 'Anmeldung zu einer Übung'], 'incident/end' => ['inc', 'Einsatz beendet'],
  'incident/replay/delete' => ['anon', 'Aufzeichnung gelöscht'], 'anon/apply' => ['anon', 'Anonymisierung angewendet'], 'anon/undo' => ['anon', 'Anonymisierung zurückgenommen'],
  'overpass/stats/reset' => ['overpass', 'Statistik der Geodaten-Quellen zurückgesetzt'], 'voice/cfg/save' => ['voice', 'Funk & Konferenz eingestellt'], 'incident/voice/guest/save' => ['voice', 'Link für Externe erstellt'], 'incident/voice/guest/remove' => ['voice', 'Link für Externe entfernt'], 'mail/cfg/save' => ['mail', 'E-Mail-Alarm eingestellt'], 'mail/key/new' => ['mail', 'Neuer Schlüssel für Cron-Job und Webhook']];
$ALOG_N = 0;
function alog($lvl, $cat, $msg, $ctx = null) { global $db, $ALOG_N;
  $msg = mb_substr(trim((string)$msg), 0, 1000);
  if ($lvl !== 'info') error_log("[$lvl] $cat: $msg");
  if (!($db instanceof PDO) || ++$ALOG_N > APPLOG_MAX) return;
  $c = $ctx === null ? null : mb_substr((string)json_encode($ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 4000);
  try { $db->prepare("INSERT INTO app_log(at,lvl,cat,msg,ctx,user_id,route) VALUES(?,?,?,?,?,?,?)")->execute([time(), $lvl, $cat, $msg, $c, $GLOBALS['uid'] ?? null, mb_substr((string)($_GET['r'] ?? ''), 0, 60)]); }
  catch (Throwable $e) {} }
function applogDays() { $d = (int)setting('applog_days', APPLOG_DAYS); return $d >= 1 && $d <= 365 ? $d : APPLOG_DAYS; }
// Ereignis einer Route aus APPLOG_ROUTES: Kennung (id) und die Namen der übergebenen Felder, nie ihre Werte
function alogRoute($d) { global $in, $route; [$cat, $t] = APPLOG_ROUTES[$route];
  $x = []; if (isset($in['id']) && is_scalar($in['id'])) $x['id'] = (int)$in['id']; elseif (is_array($d) && isset($d['id']) && is_scalar($d['id'])) $x['id'] = (int)$d['id'];
  if ($route === 'user/active') $t = empty($in['active']) ? 'Benutzer deaktiviert' : 'Benutzer aktiviert';
  $k = array_values(array_diff(array_keys((array)$in), ['id', 'password', 'pass', 'old', 'new', 'key', 'token'])); if ($k) $x['fields'] = array_slice($k, 0, 30);
  alog('info', $cat, $t, $x ?: null); }
// PHP-Warnungen und Hinweise (mit @ unterdrückte nicht), danach wie bisher; fatale Fehler beim Beenden
set_error_handler(function ($no, $str, $file, $line) { if (!(error_reporting() & $no)) return false;
  alog(in_array($no, [E_WARNING, E_USER_WARNING, E_CORE_WARNING, E_COMPILE_WARNING, E_RECOVERABLE_ERROR, E_USER_ERROR], true) ? 'warn' : 'info', 'php', $str, ['file' => basename($file), 'line' => $line]);
  return false; });
register_shutdown_function(function () { $e = error_get_last();
  if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) alog('err', 'php', 'Abbruch: ' . $e['message'], ['file' => basename($e['file']), 'line' => $e['line']]); });

$db = new PDO($cfg['dsn'], $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$my = str_starts_with($cfg['dsn'], 'mysql');
// SQLite im WAL-Modus: Lesende blockieren Schreibende nicht (und umgekehrt). Sonst sperrt ein langer Request (z. B. Overpass) mit offenem
// Lesezugriff die Datenbank, sobald jemand schreiben will, und alle weiteren Requests laufen nach dem Timeout in einen Serverfehler.
if (!$my) { $db->exec('PRAGMA journal_mode=WAL'); $db->exec('PRAGMA busy_timeout=10000'); }
$ai = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
$tx = $my ? 'VARCHAR(190)' : 'TEXT';
foreach ([
 "CREATE TABLE IF NOT EXISTS users(id $ai, username $tx UNIQUE, name $tx, pass_hash $tx, is_admin INT DEFAULT 0, active INT DEFAULT 1, photo MEDIUMTEXT, token $tx, exercise_mode INT DEFAULT 0, must_change INT DEFAULT 0)",
 "CREATE TABLE IF NOT EXISTS roles(id $ai, name $tx, color $tx, is_lead INT DEFAULT 0, active INT DEFAULT 1, is_post INT DEFAULT 0, can_message INT DEFAULT 1)",
 // Aufzeichnung fürs Replay in der Verwaltung: record = aktueller Zustand (0 aus/beendet, 1 läuft, 2 pausiert), recorded=1 sobald Daten vorhanden sind
 // Öffentliche Ansicht ohne Login (public.html?k=<public_token>): public_token NULL = aus; public_anon=1 blendet Namen aus
 "CREATE TABLE IF NOT EXISTS incidents(id $ai, message TEXT, lat DOUBLE, lon DOUBLE, alarm_at BIGINT, ended_at BIGINT NULL, flow_ms DOUBLE NULL, created_by INT, is_exercise INT DEFAULT 0, record INT DEFAULT 0, recorded INT DEFAULT 0, public_token $tx NULL, public_anon INT DEFAULT 1, pls_at BIGINT NULL)",
 // Aufzeichnung: Standortverlauf je Einsatzkraft (user_id) bzw. markierte Standorte je Rettling (rescuee_id)
 "CREATE TABLE IF NOT EXISTS track(id $ai, incident_id INT, user_id INT NULL, rescuee_id INT NULL, ts BIGINT, lat DOUBLE, lon DOUBLE)",
 // Aufzeichnung der Luftfahrzeuge in der Relevanzzone (Issue #73): hex = Transponder-Adresse, alt in ft (barometrisch, 0 = am Boden), trk = Kurs
 "CREATE TABLE IF NOT EXISTS air_track(id $ai, incident_id INT, hex $tx, ts BIGINT, lat DOUBLE, lon DOUBLE, alt INT NULL, trk INT NULL, cs $tx NULL, reg $tx NULL, type $tx NULL, cat $tx NULL)",
 // Zeiträume, in denen aufgezeichnet wurde (stop NULL = läuft); Pausen liegen dazwischen
 "CREATE TABLE IF NOT EXISTS rec_periods(id $ai, incident_id INT, start BIGINT, stop BIGINT NULL)",
 "CREATE TABLE IF NOT EXISTS participants(id $ai, incident_id INT, user_id INT, mode $tx, role_id INT NULL, lat DOUBLE NULL, lon DOUBLE NULL, loc_at BIGINT NULL, left_at BIGINT NULL, log_lat DOUBLE NULL, log_lon DOUBLE NULL, log_at BIGINT NULL, fast_at BIGINT NULL, UNIQUE(incident_id,user_id))",
 // lat/lon: Standort der sendenden Person beim Senden; mark=1: als Markierung auf der Karte (mark_lat/mark_lon)
 "CREATE TABLE IF NOT EXISTS messages(id $ai, incident_id INT, from_user INT, text TEXT, recipients TEXT NULL, created BIGINT, lat DOUBLE NULL, lon DOUBLE NULL, mark INT DEFAULT 0, mark_lat DOUBLE NULL, mark_lon DOUBLE NULL, unmarked BIGINT NULL)",
 "CREATE TABLE IF NOT EXISTS incident_log(id $ai, incident_id INT, ts BIGINT, user_id INT NULL, kind $tx, text TEXT)",
 "CREATE TABLE IF NOT EXISTS rescuee_marks(id $ai, incident_id INT, user_id INT, lat DOUBLE, lon DOUBLE, ts BIGINT, manual INT DEFAULT 0)",
 // Einrückoptionen beim Annehmen eines Einsatzes; participants.mode verweist auf code
 // lead_rights: Option mit den Rechten der Einsatzleitung, aber ohne Spezialrolle (z. B. Koordinator KP Rück)
 // counts: zählt im Zähler am Kartenknopf «Einsatzkräfte» (Standard ja, Koordinator KP Rück nein)
 "CREATE TABLE IF NOT EXISTS modes(id $ai, code $tx UNIQUE, name $tx, share_location INT DEFAULT 1, active INT DEFAULT 1, lead_rights INT DEFAULT 0, counts INT DEFAULT 1)",
 // Einstellungen der Verwaltung als Schlüssel/Wert, z. B. msg_no_role
 "CREATE TABLE IF NOT EXISTS settings(k $tx PRIMARY KEY, v TEXT)",
 // Positionen, Bereiche und Linien (Issue #150) der Einsatzleitung: kind point|area|line, pts = JSON [[lat,lon],…]; removed = Zeitpunkt des Entfernens
 "CREATE TABLE IF NOT EXISTS pois(id $ai, incident_id INT, kind $tx, name $tx, color $tx, pts TEXT, created_by INT, created BIGINT, removed BIGINT NULL)",
 // Rettlinge (vermisste Personen) eines Einsatzes: letzter markierter Standort (lat/lon, loc_at, loc_by), gerettet (rescued_at, rescued_by); removed = entfernt
// pls_lat/pls_lon/pls_at: eigener PLS mit Zeitpunkt (Issue #24), NULL = PLS des Einsatzes
 "CREATE TABLE IF NOT EXISTS rescuees(id $ai, incident_id INT, name $tx, descr TEXT, lat DOUBLE NULL, lon DOUBLE NULL, loc_at BIGINT NULL, loc_by INT NULL, rescued_at BIGINT NULL, rescued_by INT NULL, created_by INT, created BIGINT, removed BIGINT NULL, pls_lat DOUBLE NULL, pls_lon DOUBLE NULL, pls_at BIGINT NULL)",
 // Externe Einsatzkräfte ohne App-Konto mit festem Standort (Issue #39), z. B. Sicherungs- und Beobachtungsposten der Feuerwehr; moved = zuletzt verschoben, removed = entfernt
 "CREATE TABLE IF NOT EXISTS externals(id $ai, incident_id INT, name $tx, descr TEXT, role_id INT NULL, lat DOUBLE, lon DOUBLE, created_by INT, created BIGINT, moved BIGINT NULL, removed BIGINT NULL)",
 // Vorlagen dafür aus der Verwaltung; lat/lon NULL = Standort beim Erfassen auf der Karte wählen; deaktiviert statt gelöscht
 // Web-Push-Abonnements je Gerät (Issue #67): endpoint des Push-Dienstes, Schlüssel des Browsers (p256dh, auth, base64url)
 "CREATE TABLE IF NOT EXISTS push_subs(id $ai, user_id INT, endpoint TEXT, p256dh $tx, auth $tx, created BIGINT)",
 // Gerätesitzungen der nativen Apps (Issue #108): je Anmeldung mit device ein eigener Token, damit eine Anmeldung im Browser die App nicht abmeldet (users.token bleibt für den Browser);
 // platform android|ios|'', last_seen höchstens alle 10 min nachgeführt
 "CREATE TABLE IF NOT EXISTS sessions(id $ai, user_id INT, token $tx UNIQUE, device $tx, platform $tx, created BIGINT, last_seen BIGINT)",
 // Nativer Push über Firebase Cloud Messaging (Issue #108): FCM-Token je App-Installation, session_id = Gerätesitzung (NULL = Anmeldung ohne device)
 "CREATE TABLE IF NOT EXISTS push_native(id $ai, user_id INT, session_id INT NULL, token TEXT, platform $tx, created BIGINT)",
 // Benutzerrollen (Issue #63): perms = JSON-Liste der Rechte (PERMS), sys 'admin' = Administrator (alle Rechte, auch künftige, nicht bearbeitbar), def = bei neuen Benutzern vorausgewählt.
 // Eine Person kann mehrere Rollen haben (user_uroles) und erhält alle Rechte all ihrer Rollen
 "CREATE TABLE IF NOT EXISTS uroles(id $ai, name $tx, perms TEXT, sys $tx NULL, def INT DEFAULT 0)",
 "CREATE TABLE IF NOT EXISTS user_uroles(user_id INT, urole_id INT, PRIMARY KEY(user_id, urole_id))",
 "CREATE TABLE IF NOT EXISTS ext_templates(id $ai, name $tx, descr TEXT, role_id INT NULL, lat DOUBLE NULL, lon DOUBLE NULL, active INT DEFAULT 1)",
 // Feste Standorte (Issue #96): plan_id NULL = permanent (Verwaltung), sonst nur für diese vorbereitete Übung
 "CREATE TABLE IF NOT EXISTS places(id $ai, plan_id INT NULL, name $tx, descr TEXT, abbr $tx NULL, color $tx NULL, lat DOUBLE, lon DOUBLE, active INT DEFAULT 1)",
 "CREATE TABLE IF NOT EXISTS place_cats(id $ai, name $tx, def_on INT DEFAULT 1)",
 // Eigenschaften fester Standorte (Issue #182), z. B. «Flusssperrung»: effect none (nur Anzeige), warn (Warnung in der Flussdistanz, Hervorhebung im Suchgebiet), stop (begrenzt das Suchgebiet wie ein Posten);
 // places.props = JSON-Liste der IDs; deaktiviert statt gelöscht (active), Reihenfolge sort wie die Kategorien
 "CREATE TABLE IF NOT EXISTS place_props(id $ai, name $tx, icon $tx NULL, color $tx NULL, effect $tx, sort INT NULL, active INT DEFAULT 1)",
 // Navigationspunkte fester Standorte (Issue #182): höchstens 10 je Standort, mit Kommentar (note); ohne gilt der Standort selbst
 "CREATE TABLE IF NOT EXISTS place_nav(id $ai, place_id INT, lat DOUBLE, lon DOUBLE, note $tx NULL, sort INT DEFAULT 0)",
 // Verwendung je Overpass-Server (Issue #45): src server = Abfrage vom Hosting, device = direkte Abfrage des Geräts (Rückfall); ok_ms = Summe der Antwortzeiten der erfolgreichen
 "CREATE TABLE IF NOT EXISTS overpass_stats(url $tx, src $tx, uses INT DEFAULT 0, ok INT DEFAULT 0, fails INT DEFAULT 0, ok_ms BIGINT DEFAULT 0, last_ok BIGINT NULL, last_fail BIGINT NULL, last_err $tx NULL, PRIMARY KEY(url, src))",
 // Vorbereitete Übungen (Issue #29): Titel (nur für Verwaltung, Übungsleitung und Warteseite), Aufgebotsmeldung (message), Übungsleitung (leads = JSON-Liste von User-IDs,
 // Rechte der Einsatzleitung, nicht Teil der Übung), invite (aufgebotene Personen, JSON-Liste von User-IDs, NULL = alle; nur sie werden alarmiert, teilnehmen dürfen alle), Aufzeichnung, vorbereiteter öffentlicher Link (public_token, schon vor dem Start gültig); incident_id = gestartete Übung; active 0 = entfernt
 "CREATE TABLE IF NOT EXISTS ex_plans(id $ai, title $tx, message TEXT, leads TEXT, record INT DEFAULT 1, public_token $tx NULL, public_anon INT DEFAULT 1, created_by INT, created BIGINT, incident_id INT NULL, active INT DEFAULT 1, invite TEXT NULL)",
 // Vorbereitete Elemente einer Übung, erst nach der Freigabe durch die Übungsleitung sichtbar: kind pls (PLS des Einsatzes setzen/verschieben), res (neuer Rettling mit PLS: name, descr),
 // seen (Rettling gesichtet: neuer PLS für den Rettling aus dem Element ref_id; ref_id NULL = neuer Rettling mit name bzw. unbekannter Rettling ohne name, erfasst bei der Freigabe); ago = Zeitpunkt des PLS in Minuten vor der Freigabe (NULL = Übungsleitung gibt ihn bei der Freigabe ein);
 // ext (neue externe Einsatzkraft: name, descr, role_id, abbr, color; ext_id nach der Freigabe), extdel (entfernt die externe Einsatzkraft aus dem Element ref_id, Standort wie dieses)
 // auto = automatisch freigeben so viele Minuten nach dem Übungsstart (NULL = nur von Hand; released_by NULL = automatisch freigegeben); msg = Meldung, geht bei der Freigabe als Nachricht an alle
 // Ausbildungskontrolle (Issue #117): Fähigkeiten (cat = Kategorie, exp none|months|year: Gültigkeit n Monate bzw. bis Ende des n-ten Kalenderjahres, warn = Tage Vorwarnung,
 // self = Person darf selbst erfassen, req = Pflicht (fehlend zählt als Warnung), grp = JSON-Gruppen, für die sie gilt, NULL = alle) und Einträge je Person (done_at = Datum der Ausbildung bzw. Auffrischung)
 "CREATE TABLE IF NOT EXISTS skills(id $ai, name $tx, descr TEXT NULL, cat $tx NULL, exp $tx, n INT DEFAULT 1, warn INT DEFAULT 30, self INT DEFAULT 1, req INT DEFAULT 0, grp TEXT NULL, sort INT NULL, active INT DEFAULT 1)",
 "CREATE TABLE IF NOT EXISTS user_skills(id $ai, user_id INT, skill_id INT, done_at BIGINT, note $tx NULL, created_by INT, created_at BIGINT, removed INT DEFAULT 0)",
 // Anmeldungen zu vorbereiteten Übungen (Issue #169): je Person und Übung eine Zeile, status yes (nimmt teil) | no (nimmt nicht teil), note = Bemerkung
 "CREATE TABLE IF NOT EXISTS ex_signups(id $ai, plan_id INT, user_id INT, status $tx, note $tx NULL, at BIGINT)",
 // Einsatzgruppen (Issue #90): pos = Reihenfolge, active 0 = deaktiviert; Mitglieder in inc_group_members; aufbietbar und vorausgewählt je Einsatztyp (inc_kinds)
 // (Tabellennamen nicht «groups»: in MySQL 8 reserviert)
 "CREATE TABLE IF NOT EXISTS inc_groups(id $ai, name $tx, color $tx, pos INT DEFAULT 0, active INT DEFAULT 1)",
 "CREATE TABLE IF NOT EXISTS inc_group_members(group_id INT, user_id INT, PRIMARY KEY(group_id, user_id))",
 // Abwesenheiten und ausgesetzte Einsatzfähigkeit (Issue #91): kind abs = abwesend, sus = Einsatzfähigkeit ausgesetzt (gleiche Wirkung: nicht aufgeboten, kein Alarm,
 // laufende Einsätze bleiben sichtbar, freiwillig beitreten erlaubt); until_at NULL = bis auf Weiteres; removed 1 = entfernt
 "CREATE TABLE IF NOT EXISTS absences(id $ai, user_id INT, from_at BIGINT, until_at BIGINT NULL, kind $tx, note TEXT NULL, created_by INT, created_at BIGINT, removed INT DEFAULT 0)",
 // Regelmässige Einsatzzeiten (Issue #180): mode on = Einsatzzeit (hat eine Person solche Regeln, ist sie ausserhalb aller nicht einsatzfähig), off = regelmässig ausgesetzt;
 // days = Wochentage als Bitmaske (1 = Montag … 64 = Sonntag), t_from/t_to = Minuten ab Mitternacht (Zeit Zürich; t_to <= t_from = über Mitternacht, gleich = 24 h)
 "CREATE TABLE IF NOT EXISTS avail_rules(id $ai, user_id INT, mode $tx, days INT, t_from INT, t_to INT, note TEXT NULL, created_by INT, created_at BIGINT, removed INT DEFAULT 0)",
 // Einsatztypen (Issue #90, ersetzen die feste Unterscheidung scharf/Übung): perm = Recht zum Starten (inc_start, ex_start, start_<id>), alarm = Alarmstufe (ALARM_LEVELS),
 // mode_up = Personen mit Übungsmodus kritisch alarmieren, rec/air = Vorauswahl Aufzeichnung/Helikopter, feat_off = ausgeschaltete Funktionen, grp_off = nicht aufbietbare Gruppen (Neues ist also aufbietbar),
 // grp_def = vorausgewählte Gruppen, persons = Einzelpersonen aufbietbar, open_all = auch Nicht-Aufgebotene sehen den Einsatz, plans = vorbereitete Übungen erlaubt;
 // deleted 1 = gelöscht: Zeile bleibt, damit bisherige Einsätze Name, Farbe, Funktionen und Fristen behalten
 "CREATE TABLE IF NOT EXISTS inc_kinds(id $ai, name $tx, color $tx, pos INT DEFAULT 0, active INT DEFAULT 1, deleted INT DEFAULT 0, perm $tx, alarm $tx, mode_up INT DEFAULT 0, rec INT DEFAULT 0, air INT DEFAULT 0, feat_off TEXT NULL, grp_off TEXT NULL, grp_def TEXT NULL, persons INT DEFAULT 0, open_all INT DEFAULT 0, plans INT DEFAULT 0)",
 "CREATE TABLE IF NOT EXISTS ex_injects(id $ai, plan_id INT, kind $tx, label $tx, name $tx NULL, descr TEXT NULL, lat DOUBLE, lon DOUBLE, ago INT DEFAULT 0, msg TEXT NULL, ref_id INT NULL, released BIGINT NULL, released_by INT NULL, rescuee_id INT NULL, removed INT DEFAULT 0, auto INT NULL, role_id INT NULL, abbr $tx NULL, color $tx NULL, ext_id INT NULL)",
  "CREATE TABLE IF NOT EXISTS aar(incident_id INT PRIMARY KEY, data MEDIUMTEXT, updated BIGINT, updated_by INT NULL)", // After Action Review (Issue #55)
  "CREATE TABLE IF NOT EXISTS aar_img(id $ai, incident_id INT, field_id $tx, caption TEXT, data MEDIUMTEXT, w INT, h INT, created BIGINT, created_by INT NULL)", // Bilder im After Action Review (Feldart img)
  // Vor dem Anonymisieren gesichertes Review (aarArchive): snap/aar_arch_img bis das PDF steht, das PDF in Stücken (aar_arch_part, unabhängig von Upload- und Paketgrenzen), unveränderlich ab pdf_at
  "CREATE TABLE IF NOT EXISTS aar_arch(incident_id INT PRIMARY KEY, created BIGINT, snap LONGTEXT NULL, pdf_at BIGINT NULL, pdf_parts INT NULL, pdf_name TEXT NULL, pdf_sha TEXT NULL)",
  "CREATE TABLE IF NOT EXISTS aar_arch_img(incident_id INT, img_id INT, field_id $tx, caption TEXT, data MEDIUMTEXT, w INT, h INT, PRIMARY KEY(incident_id,img_id))",
  "CREATE TABLE IF NOT EXISTS aar_arch_part(incident_id INT, n INT, data MEDIUMTEXT, PRIMARY KEY(incident_id,n))",
  // Einsatzfeedback (Issue #103): eine Anfrage je Einsatz (users = gefragte Personen, JSON), eine Antwort je Person (user_id NULL nach dem Lösen der Teilnahmen)
  "CREATE TABLE IF NOT EXISTS fb_req(incident_id INT PRIMARY KEY, created BIGINT, created_by INT NULL, until_at BIGINT, note TEXT NULL, users TEXT NULL, closed_at BIGINT NULL, reminded BIGINT NULL)",
  "CREATE TABLE IF NOT EXISTS fb_ans(id $ai, incident_id INT, user_id INT NULL, data MEDIUMTEXT, created BIGINT, updated BIGINT)",
  // AI-Assistent (Issue #111): jede Abfrage beim Anbieter (Kostenbremse, Statistik) und die letzte Antwort je Funktion und Objekt (Companion, keine doppelten Kosten)
  // Technisches Applikationslog (Issue #139): lvl info|warn|err, cat = Bereich (APPLOG_CATS), ctx = JSON mit technischen Angaben, user_id/route der Anfrage
 "CREATE TABLE IF NOT EXISTS app_log(id $ai, at BIGINT, lvl $tx, cat $tx, msg TEXT, ctx TEXT NULL, user_id INT NULL, route $tx NULL)",
 "CREATE TABLE IF NOT EXISTS ai_usage(id $ai, ts BIGINT, user_id INT, fn $tx, incident_id INT NULL, tokens INT DEFAULT 0, ok INT DEFAULT 1, err TEXT NULL)",
  "CREATE TABLE IF NOT EXISTS ai_cache(k VARCHAR(64) PRIMARY KEY, ts BIGINT, ctx_hash VARCHAR(64), text MEDIUMTEXT, tokens INT DEFAULT 0, model $tx NULL)",
  // Pegel und Abfluss (Issue #125): Werte der Messstationen des BAFU zu Beginn (phase start, sobald ein PLS bekannt ist) und am Ende (end) des Einsatzes;
  // dist = Distanz zum nächsten PLS in Metern, at = Zeitpunkt der Messung. incidents.hydro_s: NULL = Beginn noch nicht erfasst, > 0 erfasst, < 0 = -Zeitpunkt des letzten Fehlschlags
  // Funk & Konferenz (Issue #113): Durchsagen (voice, Audiodatei in api/data/voice/<Einsatz>/, file NULL = gelöscht bzw. nie gespeichert; tr_state 0 = keine Transkription, 1 = läuft, 2 = fertig, -1 = fehlgeschlagen;
  // upd = letzte Änderung fürs inkrementelle Polling), Kanäle (hear/speak = JSON-Listen von Mitgliedern, VOICE_MEMBERS; plans 1 = nur bei Typen mit vorbereiteten Übungen),
  // Links für Externe (voice_guests, token im Link), Anwesenheit in der Live-Konferenz (voice_conf, ident u<User-ID> bzw. g<Gast-ID>, seen = letzte Meldung des Geräts)
  "CREATE TABLE IF NOT EXISTS voice(id $ai, incident_id INT, user_id INT NULL, guest_id INT NULL, from_label $tx NULL, channel_id INT, rec_at BIGINT, created BIGINT, upd BIGINT, dur_ms INT DEFAULT 0, mime $tx NULL, bytes INT DEFAULT 0, file $tx NULL, transcript TEXT NULL, tr_state INT DEFAULT 0, audio_del BIGINT NULL)",
  "CREATE TABLE IF NOT EXISTS voice_channels(id $ai, name $tx, sort INT DEFAULT 0, hear TEXT, speak TEXT, plans INT DEFAULT 0, active INT DEFAULT 1)",
  "CREATE TABLE IF NOT EXISTS voice_guests(id $ai, incident_id INT, token $tx, label $tx, channel_id INT, speak INT DEFAULT 0, created BIGINT, created_by INT NULL, opened_at BIGINT NULL, removed BIGINT NULL)",
  "CREATE TABLE IF NOT EXISTS voice_conf(incident_id INT, ident $tx, channel_id INT, user_id INT NULL, guest_id INT NULL, name $tx, joined BIGINT, seen BIGINT, PRIMARY KEY(incident_id, ident))",
  // von der Einsatzleitung in der Konferenz eines Kanals stumm geschaltet (ident wie voice_conf), gilt bis zur Aufhebung bzw. zum Einsatzende, auch nach erneutem Beitritt
  "CREATE TABLE IF NOT EXISTS voice_mute(incident_id INT, channel_id INT, ident $tx, by_user INT NULL, at BIGINT, PRIMARY KEY(incident_id, channel_id, ident))",
  "CREATE TABLE IF NOT EXISTS inc_hydro(id $ai, incident_id INT, phase $tx, ts BIGINT, station $tx, name $tx, water $tx, lat DOUBLE, lon DOUBLE, dist INT NULL, flow DOUBLE NULL, height DOUBLE NULL, level DOUBLE NULL, temp DOUBLE NULL, danger INT NULL, at BIGINT NULL)",
  // Fahrzeuge mit BLE-Beacons (Issue #177): Arten, Fahrzeuge, Sichtungen im Einsatz (Replay), Verlauf des Verbunds, Kandidaten für den automatischen Verbund (a fährt mit b)
  "CREATE TABLE IF NOT EXISTS veh_kinds(id $ai, name $tx, icon $tx NULL, persons INT DEFAULT 1, water INT DEFAULT 0, carries TEXT NULL, active INT DEFAULT 1, sort INT NULL)",
  "CREATE TABLE IF NOT EXISTS vehicles(id $ai, kind_id INT, name $tx, descr TEXT NULL, abbr $tx NULL, color $tx NULL, cap TEXT NULL, uuid $tx NULL, major INT, minor INT, active INT DEFAULT 1, sort INT NULL, lat DOUBLE NULL, lon DOUBLE NULL, acc DOUBLE NULL, seen_at BIGINT NULL, seen_inc INT NULL, seen_rssi INT NULL, seen_uid INT NULL, own_lat DOUBLE NULL, own_lon DOUBLE NULL, own_at BIGINT NULL, carrier_id INT NULL, carrier_at BIGINT NULL, carrier_manual INT DEFAULT 0, lone_n INT DEFAULT 0, trip_lat DOUBLE NULL, trip_lon DOUBLE NULL, trip_at BIGINT NULL, fast_at BIGINT NULL)",
  "CREATE TABLE IF NOT EXISTS vehicle_seen(id $ai, vehicle_id INT, incident_id INT, ts BIGINT, lat DOUBLE, lon DOUBLE, acc DOUBLE NULL, rssi INT NULL)",
  "CREATE TABLE IF NOT EXISTS veh_links(id $ai, vehicle_id INT, carrier_id INT, incident_id INT NULL, from_at BIGINT, to_at BIGINT NULL, manual INT DEFAULT 0, by_user INT NULL)",
  "CREATE TABLE IF NOT EXISTS veh_cand(a INT, b INT, n INT DEFAULT 0, at BIGINT, full INT DEFAULT 0, PRIMARY KEY(a,b))",
  // Verbund eigenständiger Server (Issue #60, fed.php): Partner mit gemeinsamem Schlüssel, gemeinsame Einsätze (host = von uns ausgelöst), Mitglieder (nur bei der auslösenden Organisation), gemeinsamer Kanal
  "CREATE TABLE IF NOT EXISTS fed_partners(id $ai, name $tx, url TEXT, secret $tx, kid $tx, active INT DEFAULT 1, grp TEXT NULL, kinds TEXT NULL, info TEXT NULL, created BIGINT, last_ok BIGINT NULL, last_err TEXT NULL)",
  "CREATE TABLE IF NOT EXISTS fed_joint(id $ai, jkey $tx, incident_id INT, host INT DEFAULT 0, host_partner INT NULL, host_inc INT NULL, leads TEXT NULL, ended_at BIGINT NULL, created BIGINT)",
  "CREATE TABLE IF NOT EXISTS fed_nonce(kid VARCHAR(32), n VARCHAR(64), at BIGINT, PRIMARY KEY(kid,n))", // Issue #273: gesehene Einmalwerte signierter Anfragen
  "CREATE TABLE IF NOT EXISTS fed_joint_m(id $ai, joint_id INT, partner_id INT, inc INT, created BIGINT)",
  "CREATE TABLE IF NOT EXISTS fed_jmsg(id $ai, joint_id INT, src INT DEFAULT 0, uid INT, org $tx NULL, name $tx, text TEXT, at BIGINT)",
  // Notruf (SOS, Issue #240): je Auslösung eine Zeile; lat/lon/loc_at = letzter Standort (bei jeder Standortmeldung nachgeführt), ack_* = zuerst quittiert von, ended_* = beendet
  "CREATE TABLE IF NOT EXISTS sos(id $ai, incident_id INT, user_id INT, at BIGINT, lat DOUBLE NULL, lon DOUBLE NULL, loc_at BIGINT NULL, ack_by INT NULL, ack_at BIGINT NULL, ended_at BIGINT NULL, ended_by INT NULL)",
] as $s) $db->exec($s);
// Migrationen für ältere Installationen (schlagen bei vorhandenen Spalten still fehl)
// Aufgebot (Issue #90): incidents.invite = beim Start aufgelöste User-IDs (NULL = alle), inv_groups = aufgebotene Gruppen (JSON, gn = Namen gelöschter Gruppen), kind_id = Einsatztyp (is_exercise wird nicht mehr gelesen),
// open_join = Einsatzleitung erlaubt allen den Beitritt;
// ex_plans.grp_ids = aufgebotene Gruppen einer vorbereiteten Übung (zusätzlich zu invite = Einzelpersonen); uroles.grp_ids = Gruppen, die diese Rolle aufbieten darf (NULL = alle)
try { $db->exec("ALTER TABLE roles ADD COLUMN is_post INT DEFAULT 0"); $db->exec("UPDATE roles SET is_post=1 WHERE name LIKE 'Sicherungs%'"); } catch (Throwable $e) {}
try { $db->exec("ALTER TABLE modes ADD COLUMN lead_rights INT DEFAULT 0"); $db->exec("UPDATE modes SET lead_rights=1 WHERE code='coordinator'"); } catch (Throwable $e) {}
try { $db->exec("ALTER TABLE modes ADD COLUMN counts INT DEFAULT 1"); $db->exec("UPDATE modes SET counts=0 WHERE code='coordinator'"); } catch (Throwable $e) {}
// Ton für kritische Alarme (Issue #171): inc_kinds.snd = Vorgabe des Typs (NULL = Vorgabe der Organisation snd_default, Issue #223; 'system' = Ton des Systems), push_native.snd = Wahl des Geräts je Typ (JSON {Typ-ID: Schlüssel})
// Sekundäreinsätze (Issue #164): inc_kinds.sec = Kategorie (0 Primäreinsatz, 1 Sekundäreinsatz ohne Alarm, Alarmstufe immer «Keine»), inc_kinds.ref = Bezug auf einen früheren Einsatz
// (0 kein, 1 optional, 2 Pflicht; 2 = Freies Ereignis: Alarmstufe frei, eigene Einrückoptionen/Spezialrollen, Bezug wie Sekundäreinsatz), incidents.parent_id = Folgeeinsatz zu diesem Einsatz; roles.sec/modes.sec = Spezialrolle bzw. Einrückoption gilt für Sekundäreinsätze;
// ex_plans.doc = Einsatzplan (JSON, planDocIn), ex_plans.parent_id = Bezug eines geplanten Sekundäreinsatzes
foreach (['inc_kinds' => ["snd $tx NULL", "msg_lvl $tx NULL", "end_lvl $tx NULL", 'map_off TEXT NULL', 'map_def TEXT NULL', 'sec INT DEFAULT 0', 'ref INT DEFAULT 1'], 'modes' => ['sec INT DEFAULT 0'], 'push_native' => ['snd TEXT NULL'], 'aar' => ['status INT DEFAULT 0', 'rel_at BIGINT NULL', 'rel_by INT NULL'], 'roles' => ['can_message INT DEFAULT 1', 'can_voice INT DEFAULT 1', 'sec INT DEFAULT 0'], 'messages' => ['lat DOUBLE NULL', 'lon DOUBLE NULL', 'mark INT DEFAULT 0', 'mark_lat DOUBLE NULL', 'mark_lon DOUBLE NULL', 'unmarked BIGINT NULL', "from_label $tx NULL", 'to_label TEXT NULL'],'participants' => ["label $tx NULL", 'log_lat DOUBLE NULL', 'log_lon DOUBLE NULL', 'log_at BIGINT NULL', 'fast_at BIGINT NULL'], 'users' => ['is_planner INT DEFAULT 0', 'exercise_mode INT DEFAULT 0', 'must_change INT DEFAULT 0', "coord_sys $tx NULL", "nav_app $tx NULL", 'place_view TEXT NULL', 'ai_modes TEXT NULL', 'hydro TEXT NULL'], 'pois' => ["sym $tx NULL"], 'places' => ['cat_id INT NULL', 'pts TEXT NULL', 'sort INT NULL', 'line INT DEFAULT 0', 'props TEXT NULL', "src_ref $tx NULL", "src_kind $tx NULL", 'src_data TEXT NULL', 'src_new TEXT NULL', "src_state $tx NULL", 'src_diff TEXT NULL', 'src_at BIGINT NULL', 'src_chk BIGINT NULL'], 'place_cats' => ['sort INT NULL', 'prio INT DEFAULT 0'], 'externals' => ['manual INT DEFAULT 0', "abbr $tx NULL", "color $tx NULL"], 'ext_templates' => ["abbr $tx NULL", "color $tx NULL"], 'incidents' => ['is_exercise INT DEFAULT 0', 'record INT DEFAULT 0', 'recorded INT DEFAULT 0', "public_token $tx NULL", 'public_anon INT DEFAULT 1', 'pls_at BIGINT NULL', 'plan_id INT NULL', 'public_log INT DEFAULT 1', 'rp_anon TEXT NULL', 'log_anon INT DEFAULT 0', 'air INT NULL', 'view_anon INT DEFAULT 0', 'txt_anon INT DEFAULT 0', 'part_anon INT DEFAULT 0', 'kind_id INT NULL', 'invite TEXT NULL', 'inv_groups TEXT NULL', 'open_join INT DEFAULT 0', 'inv_absent TEXT NULL', 'hydro_s BIGINT NULL', 'stop_on INT DEFAULT 1', 'stop_off TEXT NULL', 'voice_ch TEXT NULL', 'voice_anon INT DEFAULT 0', 'parent_id INT NULL'], 'incident_log' => ["actor $tx NULL"], 'rescuees' => ['pls_lat DOUBLE NULL', 'pls_lon DOUBLE NULL', 'pls_at BIGINT NULL', "jkey $tx NULL"], 'ex_plans' => ['invite TEXT NULL', 'grp_ids TEXT NULL', 'kind_id INT NULL', 'places TEXT NULL', 'doc TEXT NULL', 'parent_id INT NULL', 'plan_at BIGINT NULL', 'plan_end BIGINT NULL', 'plan_loc TEXT NULL', 'plan_info TEXT NULL', 'sched INT DEFAULT 0', 'su_on INT DEFAULT 0', 'su_grp TEXT NULL', 'su_until BIGINT NULL', 'su_inv INT DEFAULT 0', 'ext TEXT NULL', 'jleads TEXT NULL'], 'uroles' => ['grp_ids TEXT NULL'], 'inc_groups' => ['show_name INT DEFAULT 1'], 'inc_hydro' => ['danger INT NULL'], 'ex_injects' => ['auto INT NULL', 'role_id INT NULL', "abbr $tx NULL", "color $tx NULL", 'ext_id INT NULL']] as $t => $cs)
  foreach ($cs as $c) { try { $db->exec("ALTER TABLE $t ADD COLUMN $c"); } catch (Throwable $e) {} }
// Fahrzeuge (Issue #177): participants.veh_id = im Fahrzeug (veh_at = zuletzt stark gesehen, veh_cand = Kandidat aus dem letzten Scan), track.veh_id = im Fahrzeug bei der Meldung,
// users.beacon = Fahrzeuge auch ausserhalb von Einsätzen melden (freiwillig)
foreach (['participants' => ['veh_id INT NULL', 'veh_at BIGINT NULL', 'veh_cand INT NULL'], 'track' => ['veh_id INT NULL'], 'users' => ['beacon INT DEFAULT 0', 'phone TEXT NULL', 'speed_unit TEXT NULL'], 'veh_kinds' => ['carry_max INT NULL'], 'vehicles' => ['cap_max INT NULL', 'deleted INT DEFAULT 0', 'mac TEXT NULL', 'batt INT NULL', 'batt_at BIGINT NULL', 'batt_mv INT NULL']] as $t => $cs) foreach ($cs as $c) { try { $db->exec("ALTER TABLE $t ADD COLUMN $c"); } catch (Throwable $e) {} }
try { $db->exec("CREATE INDEX vehicle_seen_inc ON vehicle_seen(incident_id,ts)"); } catch (Throwable $e) {}
// Standardarten beim ersten Aufruf (Sperre über die Zeile veh_mig wie bei den Einsatztypen): Zug-/Personenfahrzeug nimmt 1 Anhänger auf, Anhänger 1 Boot
if (!$db->query("SELECT COUNT(*) c FROM veh_kinds")->fetch()['c']) {
  $db->beginTransaction();
  try { $db->exec("INSERT INTO settings(k,v) VALUES('veh_mig','1')");
    $st = $db->prepare("INSERT INTO veh_kinds(name,icon,persons,water,carries,sort) VALUES(?,?,?,?,?,?)");
    $st->execute(['Boot', 'boat', 1, 1, '{}', 3]); $kb = (int)$db->lastInsertId();
    $st->execute(['Anhänger', 'trailer', 0, 0, json_encode([(string)$kb => 1]), 2]); $kt = (int)$db->lastInsertId();
    $st->execute(['Zug-/Personenfahrzeug', 'car', 1, 0, json_encode([(string)$kt => 1]), 1]);
    $db->commit(); } catch (Throwable $e) { $db->rollBack(); } }
// Letzte Anmeldung (Löschen nur für Personen, die sich nie angemeldet haben); bei der Migration gelten Konten mit eigenem Passwort oder Token als angemeldet (0 = Zeitpunkt unbekannt)
try { $db->exec("ALTER TABLE users ADD COLUMN last_login BIGINT NULL"); $db->exec("UPDATE users SET last_login=0 WHERE must_change=0 OR token IS NOT NULL"); } catch (Throwable $e) {}
// Version der nativen App je Gerätesitzung (Issue #175), aus der Anmeldung bzw. dem Header X-App-Version
try { $db->exec("ALTER TABLE sessions ADD COLUMN app_ver VARCHAR(40) NULL"); } catch (Throwable $e) {}
try { $db->exec("CREATE INDEX track_inc ON track(incident_id,ts)"); } catch (Throwable $e) {} // schlägt bei vorhandenem Index still fehl
// Bilder im After Action Review: einmalig ein Feld «Bilder» an bereits gespeicherte Einstellungen anhängen (der Standard hat es schon); entfernbar
if (setting('aar_img_mig', '') === '') { $c = json_decode((string)setting('aar_cfg', ''), true);
  if (is_array($c) && !array_filter((array)($c['fields'] ?? []), fn($f) => ($f['type'] ?? '') === 'img')) {
    $c['seq'] = (int)($c['seq'] ?? 12) + 1; $c['fields'][] = ['id' => 'f' . $c['seq'], 'type' => 'img', 'label' => 'Bilder', 'hint' => 'Fotos, Skizzen, Kartenausschnitte'];
    setSetting('aar_cfg', json_encode($c, JSON_UNESCAPED_UNICODE)); }
  setSetting('aar_img_mig', '1'); }
try { $db->exec("CREATE INDEX app_log_at ON app_log(at)"); } catch (Throwable $e) {}
// Eigenschaften fester Standorte (Issue #182): beim ersten Aufruf die Vorgaben anlegen, danach frei änderbar
if (setting('place_props_mig', '') === '') { if (!$db->query("SELECT COUNT(*) FROM place_props")->fetchColumn()) { $i = $db->prepare("INSERT INTO place_props(name,icon,color,effect,sort,active) VALUES(?,?,?,?,?,1)");
    foreach ([['Flusssperrung / nicht passierbar', '⛔', '#d62828', 'stop'], ['Treibgutfang (Rechen)', '🧲', '#9d4edd', 'stop'], ['Lebensgefahr (Walze, Rücklauf)', '⚠️', '#f77f00', 'warn'], ['Umtragestelle', '↪️', '#457b9d', 'none'],
      ['Einwasserung möglich', '🛶', '#2a9d8f', 'none'], ['Ausstieg möglich', '🪜', '#2a9d8f', 'none'], ['Zufahrt Fahrzeug', '🚒', '#6c757d', 'none'], ['Zufahrt nur zu Fuss', '🚶', '#6c757d', 'none']] as $n => $r) $i->execute([$r[0], $r[1], $r[2], $r[3], $n + 1]); }
  setSetting('place_props_mig', '1'); }
// Ausbildung (Issue #117): Pflicht je Einsatzgruppe (req_grp, NULL = für alle, für die die Fähigkeit gilt); Kalenderjahre neu ab 0 (0 = laufendes, 1 = Folgejahr)
try { $db->exec("ALTER TABLE skills ADD COLUMN req_grp TEXT NULL"); } catch (Throwable $e) {}
try { $db->exec("ALTER TABLE users ADD COLUMN purged INT DEFAULT 0"); } catch (Throwable $e) {}
try { $db->exec("ALTER TABLE users ADD COLUMN test_alarm TEXT NULL"); } catch (Throwable $e) {}
try { $db->exec("ALTER TABLE users ADD COLUMN pw_weak INTEGER NOT NULL DEFAULT 0"); } catch (Throwable $e) {} // Issue #268: Passwort erfüllt die Regeln nicht (bei der Anmeldung erkannt), must_change mit eigenem Hinweis
// Issue #284: Zwei-Faktor-Anmeldung mit einer TOTP-App (RFC 6238). totp_secret = Schlüssel (Base32), solange eingeschaltet; totp_new = «Schlüssel|Zeitpunkt» beim Einrichten,
// bis der erste Code bestätigt ist; totp_step = zuletzt verwendeter Zeitschritt (jeder Code gilt nur einmal); totp_rec = SHA-256 der unverbrauchten Wiederherstellungscodes (JSON)
foreach (['totp_secret TEXT NULL', 'totp_new TEXT NULL', 'totp_at BIGINT NULL', 'totp_step BIGINT NULL', 'totp_rec TEXT NULL'] as $c) { try { $db->exec("ALTER TABLE users ADD COLUMN $c"); } catch (Throwable $e) {} }
try { $db->exec("ALTER TABLE users ADD COLUMN lang TEXT NULL"); } catch (Throwable $e) {} // Mehrsprachigkeit (Issue #66): eigene Wahl, NULL = automatisch
try { $db->exec("ALTER TABLE users ADD COLUMN lang_ui TEXT NULL"); } catch (Throwable $e) {} // zuletzt angezeigte Sprache (Header X-Lang), für Push // persönlicher Testalarm (Issue #218): JSON {id, lvl, at} // endgültig gelöscht (Issue #211): Zeile ohne Personendaten, damit Einsatzdaten gültig bleiben
try { $db->exec("ALTER TABLE users ADD COLUMN token_seen BIGINT NULL"); } catch (Throwable $e) {} // Issue #270: letzte Verwendung des Browser-Tokens (Ablauf nach TOKEN_IDLE_S)
try { $db->exec("CREATE TABLE IF NOT EXISTS login_fail(k VARCHAR(190), at BIGINT)"); } catch (Throwable $e) {} // Issue #269: Fehlversuche je Benutzername (u:) und IP (i:)
try { $db->exec("CREATE INDEX login_fail_k ON login_fail(k,at)"); } catch (Throwable $e) {}
// Issue #270: Tokens nur noch als SHA-256 speichern (tokH); bisherige (48 hex) einmalig umrechnen, die Geräte bleiben angemeldet
if (setting('tok_hash_mig', '') === '') { foreach (['users', 'sessions'] as $t) foreach ($db->query("SELECT id,token FROM $t WHERE token IS NOT NULL")->fetchAll() as $r) if (strlen((string)$r['token']) !== 64) $db->prepare("UPDATE $t SET token=? WHERE id=?")->execute([tokH((string)$r['token']), $r['id']]);
  $db->exec("UPDATE users SET token_seen=" . time() . " WHERE token IS NOT NULL"); setSetting('tok_hash_mig', '1'); }
if (setting('photo_sec_mig', '') === '') { foreach ($db->query("SELECT id,photo FROM users WHERE photo IS NOT NULL")->fetchAll() as $r) if (!preg_match('~^data:image/(png|jpeg|webp|gif);base64,[A-Za-z0-9+/]+={0,2}$~', (string)$r['photo'])) $db->prepare("UPDATE users SET photo=NULL WHERE id=?")->execute([$r['id']]); foreach ($db->query("SELECT id,color FROM roles")->fetchAll() as $r) if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string)$r['color'])) $db->prepare("UPDATE roles SET color='#888888' WHERE id=?")->execute([$r['id']]); setSetting('photo_sec_mig', '1'); } // ungültige Profilbilder entfernen (Issue #267)
if (setting('skill_y0_mig', '') === '') { $db->exec("UPDATE skills SET n=n-1 WHERE exp='year' AND n>0"); setSetting('skill_y0_mig', '1'); }
try { $db->exec("CREATE INDEX air_track_inc ON air_track(incident_id,ts)"); } catch (Throwable $e) {}
try { $db->exec("CREATE INDEX voice_inc ON voice(incident_id,upd)"); } catch (Throwable $e) {}
if (!$db->query("SELECT COUNT(*) c FROM roles")->fetch()['c']) {
  $st = $db->prepare("INSERT INTO roles(name,color,is_lead,is_post) VALUES(?,?,?,?)");
  foreach ([['Einsatzleitung','#d62828',1,0],['Rettungsboot','#1d7fd1',0,0],['Rettungsschlitten','#e6a100',0,0],['Sicherungs- und Beobachtungsposten','#2a9d5c',0,1]] as $r) $st->execute($r);
}
if (!$db->query("SELECT COUNT(*) c FROM modes")->fetch()['c']) { // bisherige feste Optionen, Codes bleiben für bestehende Einsätze gültig
  $st = $db->prepare("INSERT INTO modes(code,name,share_location,lead_rights,counts) VALUES(?,?,?,?,?)");
  foreach ([['base','Anfahrt via Stützpunkt',1,0,1],['direct','Anfahrt direkt',1,0,1],['logistics','Logistik',1,0,1],['coordinator','Koordinator KP Rück',0,1,0]] as $r) $st->execute($r);
}
// Sekundäreinsätze (Issue #164): eigene Einrückoptionen und Spezialrollen, einmal angelegt (danach frei änderbar, auch deaktivierbar)
if (setting('sec_seed', '') === '') { try { setSetting('sec_seed', '1');
  if (!$db->query("SELECT COUNT(*) c FROM modes WHERE sec=1")->fetch()['c']) { $st = $db->prepare("INSERT INTO modes(code,name,share_location,lead_rights,counts,sec) VALUES(?,?,?,?,?,1)");
    foreach ([['s_site','Vor Ort',1,0,1],['s_support','Unterstützung (ohne Standort)',0,0,1],['s_lead','Leitung Sekundäreinsatz',1,1,1]] as $r) $st->execute($r); }
  if (!$db->query("SELECT COUNT(*) c FROM roles WHERE sec=1")->fetch()['c']) { $st = $db->prepare("INSERT INTO roles(name,color,is_lead,is_post,sec) VALUES(?,?,?,?,1)");
    foreach ([['Abschnittsleitung','#d62828',1,0],['Suchtrupp Ufer','#1d7fd1',0,0],['Suchtrupp Boot','#e6a100',0,0],['Beobachtungsposten','#2a9d5c',0,1]] as $r) $st->execute($r); }
} catch (Throwable $e) {} }
// Freie Ereignisse (Kategorie 2): eigene Einrückoptionen und Spezialrollen, einmal angelegt
if (setting('free_seed', '') === '') { try { setSetting('free_seed', '1');
  if (!$db->query("SELECT COUNT(*) c FROM modes WHERE sec=2")->fetch()['c']) { $st = $db->prepare("INSERT INTO modes(code,name,share_location,lead_rights,counts,sec) VALUES(?,?,?,?,?,2)");
    foreach ([['f_site','Vor Ort',1,0,1],['f_support','Unterstützung (ohne Standort)',0,0,1],['f_lead','Leitung Ereignis',1,1,1]] as $r) $st->execute($r); }
  if (!$db->query("SELECT COUNT(*) c FROM roles WHERE sec=2")->fetch()['c']) { $st = $db->prepare("INSERT INTO roles(name,color,is_lead,is_post,sec) VALUES(?,?,?,?,2)");
    foreach ([['Ereignisleitung','#d62828',1,0],['Posten','#2a9d5c',0,1]] as $r) $st->execute($r); }
} catch (Throwable $e) {} }
// Kategorien der Einsatztypen, Einrückoptionen und Spezialrollen: [Einzahl, Mehrzahl]
const SEC_CATS = [0 => ['Primäreinsatz', 'Primäreinsätze'], 1 => ['Sekundäreinsatz', 'Sekundäreinsätze'], 2 => ['Freies Ereignis', 'Freie Ereignisse']];
function secIn($v) { return max(0, min(2, (int)$v)); }
if (!$db->query("SELECT COUNT(*) c FROM users")->fetch()['c'])
  $db->prepare("INSERT INTO users(username,name,pass_hash,is_admin,must_change) VALUES(?,?,?,1,1)")->execute([$cfg['admin_user'], 'Administrator', password_hash($cfg['admin_pass'], PASSWORD_DEFAULT)]);
// Einsatztypen (Issue #90): beim ersten Aufruf «Einsatz» und «Übung» mit den bisherigen Einstellungen anlegen. Die Sperrzeile in settings sorgt dafür, dass gleichzeitige Anfragen das nur einmal tun
// (eine zweite wartet, bis die erste fertig ist, und schlägt dann am Primärschlüssel fehl).
if (!$db->query("SELECT COUNT(*) c FROM inc_kinds")->fetch()['c']) {
  $db->beginTransaction();
  try {
    $db->exec("INSERT INTO settings(k,v) VALUES('kinds_mig','1')");
    $sv = function ($k) use ($db) { $s = $db->prepare("SELECT v FROM settings WHERE k=?"); $s->execute([$k]); $v = $s->fetchColumn(); $s->closeCursor(); return $v === false ? null : $v; };
    $fo = json_decode($sv('features') ?? '', true) ?: []; $ac = json_decode($sv('air') ?? '', true) ?: []; $go = []; $gr = []; $ge = [];
    try { foreach ($db->query("SELECT id,for_real,def_real,def_ex FROM inc_groups")->fetchAll() as $g) { if (!(int)$g['for_real']) $go[] = (int)$g['id']; if ((int)$g['def_real']) $gr[] = (int)$g['id']; if ((int)$g['def_ex']) $ge[] = (int)$g['id']; } } catch (Throwable $e) {} // Spalten gab es nur im Entwurf von #90
    $st = $db->prepare("INSERT INTO inc_kinds(name,color,pos,perm,alarm,mode_up,rec,air,feat_off,grp_off,grp_def,persons,open_all,plans) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $st->execute(['Einsatz', '#ff4d2e', 1, 'inc_start', 'crit', 0, (int)($sv('rec_real') ?? 0), (int)($ac['def_real'] ?? 1), json_encode(array_values((array)($fo['real'] ?? []))), json_encode($go), json_encode($gr), 0, 0, 0]); $kr = (int)$db->lastInsertId();
    $st->execute(['Übung', '#1d7fd1', 2, 'ex_start', 'normal', 1, (int)($sv('rec_ex') ?? 1), (int)($ac['def_ex'] ?? 0), json_encode(array_values((array)($fo['ex'] ?? []))), '[]', json_encode($ge), 1, 1, 1]); $ke = (int)$db->lastInsertId();
    $db->prepare("UPDATE incidents SET kind_id=CASE WHEN is_exercise=1 THEN ? ELSE ? END WHERE kind_id IS NULL")->execute([$ke, $kr]);
    $db->prepare("UPDATE ex_plans SET kind_id=? WHERE kind_id IS NULL")->execute([$ke]);
    $ao = json_decode($sv('anon_cfg') ?? '', true);
    if (is_array($ao)) { foreach ($ao as $k => $x) if (is_array($x)) $ao[$k] = ['on' => $x['on'] ?? 1, 'days' => [$kr => $x['real'] ?? null, $ke => $x['ex'] ?? null]]; $db->prepare("UPDATE settings SET v=? WHERE k='anon_cfg'")->execute([json_encode($ao)]); }
    $db->commit();
    try { $db->exec("DROP TABLE IF EXISTS inc_types"); } catch (Throwable $e) {} // Vorauswahl-Typen aus dem Entwurf von #90 sind entfallen
  } catch (Throwable $e) { $db->rollBack(); if (!$db->query("SELECT COUNT(*) c FROM inc_kinds")->fetch()['c']) throw $e; }
}
// Berechtigungssystem (Issue #63): beim ersten Aufruf die bisherigen festen Benutzerrollen als Rollen anlegen und zuweisen
// (alle = Einsatzkraft, is_planner = zusätzlich Übungsleiter, is_admin = zusätzlich Systemadministrator). Die Spalten is_admin/is_planner gelten danach nicht mehr.
if (!$db->query("SELECT COUNT(*) c FROM uroles")->fetch()['c']) {
  $st = $db->prepare("INSERT INTO uroles(name,perms,sys,def) VALUES(?,?,?,?)"); $ids = [];
  foreach ([['Systemadministrator', [], 'admin', 0], ['Übungsleiter', ['ex_plan'], null, 0], ['Einsatzkraft', ['inc_start', 'ex_start'], null, 1]] as [$n, $p, $sy, $d]) { $st->execute([$n, json_encode($p), $sy, $d]); $ids[] = (int)$db->lastInsertId(); }
  $st = $db->prepare("INSERT INTO user_uroles(user_id,urole_id) VALUES(?,?)");
  foreach ($db->query("SELECT id,is_admin,is_planner FROM users")->fetchAll() as $u) {
    $st->execute([(int)$u['id'], $ids[2]]);
    if ((int)$u['is_admin']) $st->execute([(int)$u['id'], $ids[0]]); elseif ((int)$u['is_planner']) $st->execute([(int)$u['id'], $ids[1]]);
  }
}
// Die feste Rolle heisst Systemadministrator (früher «Administrator»)
if ($db->query("SELECT COUNT(*) c FROM uroles WHERE sys='admin' AND name='Administrator'")->fetch()['c'])
  $db->exec("UPDATE uroles SET name='Systemadministrator' WHERE sys='admin' AND name='Administrator'");

$route = $_GET['r'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$now = time();

/* ---------- Versionen (Issue #175) ---------- */
// Eine gemeinsame Version für Web, API und App (MAJOR.MINOR.PATCH, Datei VERSION im Hauptordner, Tags vX.Y.Z auf main).
// deploy.ps1 / deploy-dev.ps1 schreiben beim Ausliefern api/data/version.json: version (letzter Tag bzw. VERSION), full (mit Abstand und Commit, z. B. 0.1.0+12.abc1234),
// commit (= ?v= der Seiten), env (dev|test|prod), pr (DEV), at. Ohne Datei (lokal mit php -S) gilt VERSION aus dem Hauptordner mit «+lokal».
// API_LEVEL = Kompatibilitätsstufe der API, nur bei inkompatiblen Änderungen erhöhen; die App vergleicht sie (bei 0.x sagt MAJOR nichts darüber aus).
const API_LEVEL = 1;
const VER_RX = '/^\d{1,4}\.\d{1,4}\.\d{1,4}$/';
const VER_ENV = ['dev' => 'DEV', 'test' => 'Test', 'prod' => 'Produktiv', 'local' => 'lokal'];
function verInfo() { static $v = null; if ($v !== null) return $v;
  $j = json_decode((string)@file_get_contents(__DIR__ . '/data/version.json'), true);
  if (!is_array($j) || !preg_match(VER_RX, (string)($j['version'] ?? ''))) { $b = trim((string)@file_get_contents(dirname(__DIR__, 2) . '/VERSION')); $b = preg_match(VER_RX, $b) ? $b : '0.0.0';
    $j = ['version' => $b, 'full' => "$b+lokal", 'commit' => '', 'env' => 'local']; }
  $f = (string)($j['full'] ?? ''); $c = (string)($j['commit'] ?? ''); $c = preg_match('/^[0-9a-f]{4,40}$/', $c) ? $c : ''; $bd = (string)($j['build'] ?? '');
  // build = zufällige Kennung je Deployment (= ?v= der Seiten, Header X-Build, Issue #275), lässt sich keinem Commit zuordnen; ältere version.json ohne build: Commit
  return $v = ['version' => $j['version'], 'full' => preg_match('/^[0-9A-Za-z.+-]{1,60}$/', $f) ? $f : $j['version'], 'commit' => $c, 'build' => preg_match('/^[0-9a-z]{4,40}$/', $bd) ? $bd : $c,
    'env' => isset(VER_ENV[$j['env'] ?? '']) ? $j['env'] : 'test', 'pr' => is_numeric($j['pr'] ?? null) ? (int)$j['pr'] : null, 'at' => (int)($j['at'] ?? 0)]; }
// Angemeldet: auf dem Produktivsystem nur die Version, sonst mit Abstand, Commit und Umgebung (Rückmeldungen eindeutig zuordnen).
// Ohne Anmeldung ($full false: Routen version, org, legal) nur Release-Version und API-Stufe (Issue #275), sonst liesse sich der genaue Code-Stand nachschlagen
function verPub($full = true) { $v = verInfo(); $p = $v['env'] === 'prod';
  if (!$full) return ['version' => $v['version'], 'full' => $v['version'], 'api' => API_LEVEL];
  return ['version' => $v['version'], 'full' => $p ? $v['version'] : $v['full'], 'env' => $v['env'], 'env_name' => VER_ENV[$v['env']], 'commit' => $p ? '' : $v['commit'], 'pr' => $v['env'] === 'dev' ? $v['pr'] : null, 'api' => API_LEVEL]; }
// Versionen vergleichen (nur MAJOR.MINOR.PATCH, Zusätze wie +45 zählen nicht): <0, 0, >0
function verCmp($a, $b) { $x = array_map('intval', explode('.', preg_replace('/[^0-9.].*$/', '', (string)$a) . '.0.0')); $y = array_map('intval', explode('.', preg_replace('/[^0-9.].*$/', '', (string)$b) . '.0.0'));
  for ($i = 0; $i < 3; $i++) if ($x[$i] !== $y[$i]) return $x[$i] <=> $y[$i]; return 0; }
// Mindestversion der nativen App (Einstellung app_min, Verwaltung → System → «Versionen»): ältere Apps zeigen nur einen Hinweis, gesperrt wird nie; '' = kein Hinweis
function appMin() { $v = (string)setting('app_min', ''); return preg_match(VER_RX, $v) ? $v : ''; }
// Version der App aus der Anmeldung bzw. dem Header X-App-Version, z. B. 0.4.0+2611131200 (Version + Build); sonst ''
function appVer($s) { $s = trim((string)$s); return preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}(\+\d{1,12})?$/', $s) ? $s : ''; }
// Kennung des ausgelieferten Stands in jeder Antwort: Die Seiten vergleichen sie mit ihrem ?v= und bieten «Neu laden» an, wenn eine neuere Version ausgeliefert ist
if (verInfo()['build'] !== '') header('X-Build: ' . verInfo()['build']);
// Applikationslog: beim ersten Aufruf nach einem Deployment «Version a → b» (Stand in der Einstellung ver_seen)
try { $vi = verInfo(); if ($vi['env'] !== 'local' && ($vs = (string)setting('ver_seen', '')) !== $vi['full']) { setSetting('ver_seen', $vi['full']);
  alog('info', 'api', $vs === '' ? 'Version ' . $vi['full'] . ' ausgeliefert' : "Version $vs → " . $vi['full'], ['commit' => $vi['commit'], 'env' => $vi['env']] + ($vi['pr'] ? ['pr' => $vi['pr']] : [])); } } catch (Throwable $e) {}
// Version ohne Anmeldung (Anmeldung, legal.html, Kontenliste der App)
if ($route === 'version') out(verPub(false) + ['app_min' => appMin()]);
// Release Notes («Was ist neu», Datei changes.json, geschrieben von release.yml): nur ausgelieferte Versionen (bis zur eigenen), neueste zuerst; ohne Anmeldung
if ($route === 'changes') { $j = json_decode((string)@file_get_contents(dirname(__DIR__) . '/changes.json'), true); $cur = verInfo()['version'];
  $vs = array_values(array_filter(is_array($j['versions'] ?? null) ? $j['versions'] : [], fn($x) => is_array($x) && preg_match(VER_RX, (string)($x['version'] ?? '')) && ($cur === '0.0.0' || verCmp($x['version'], $cur) <= 0)));
  usort($vs, fn($a, $b) => verCmp($b['version'], $a['version']));
  out(['version' => $cur, 'versions' => array_map(fn($x) => ['version' => $x['version'], 'date' => mb_substr((string)($x['date'] ?? ''), 0, 10), 'items' => array_values(array_map(fn($t) => mb_substr((string)$t, 0, 500), array_filter((array)($x['items'] ?? []), 'is_string')))], $vs)]); }

$MODES = ['base' => 'Anfahrt via Stützpunkt', 'direct' => 'Anfahrt direkt', 'logistics' => 'Logistik', 'coordinator' => 'Koordinator KP Rück'];
// Einsatzlog: nur Fahrten mit Fahrzeug protokollieren (nicht zu Fuss, nicht auf dem Gewässer)
const VEHICLE_MS = 7;    // ab ca. 25 km/h zwischen zwei Standortmeldungen gilt eine Bewegung als Fahrt (Gehen/Laufen liegt deutlich darunter)
const TRIP_MIN_M = 500;  // kürzere Fahrten und GPS-Sprünge nicht protokollieren
const STOP_S = 90;       // so lange ohne schnelle Meldung = Fahrt beendet
const TRIP_LOG_S = 600;  // lange Fahrten zusätzlich alle 10 Minuten protokollieren
const COORDS = ['lv95', 'lv03', 'wgs84', 'wgs84dms']; // Koordinatensysteme für die Anzeige (Umrechnung im Frontend, COORD_SYS in common.js)
const SPEEDS = ['ms', 'kmh', 'both']; // Einheit der Geschwindigkeiten in der Anzeige (Issue #259, SPEED_UNITS in common.js): m/s, km/h, beides
function speedDefault(): string { $v = setting('speed_unit', 'ms'); return in_array($v, SPEEDS, true) ? $v : 'ms'; }
// Gewässernetz (OSM via Overpass) über den Server mit Datei-Cache in api/data/overpass/ (overpassServe)
const OVERPASS = ['https://overpass-api.de/api/interpreter', 'https://maps.mail.ru/osm/tools/overpass/api/interpreter', 'https://overpass.kumi.systems/api/interpreter'];
// Reihenfolge der Abfrage: Einstellung overpass_urls (JSON-Liste, in der Verwaltung unter «Geodaten-Quellen»), leer = OVERPASS
function overpassUrls() { $v = json_decode(setting('overpass_urls', ''), true); return is_array($v) && $v ? $v : OVERPASS; }
// Issue #75: ausgeschaltete Server (Einstellung overpass_off, JSON-Liste) und Zugriff ganz aus (overpass_on = 0); abgefragt werden nur die übrigen
function overpassOff() { $v = json_decode(setting('overpass_off', ''), true); return array_values(array_intersect(overpassUrls(), is_array($v) ? $v : [])); }
function overpassActive() { return setting('overpass_on', '1') === '1' ? array_values(array_diff(overpassUrls(), overpassOff())) : []; }
// Abschaltbare Funktionen (Issue #35), je für scharfe Einsätze und Übungen getrennt (Abschnitt «Funktionen» in der Verwaltung).
// Neue Funktionen hier aufnehmen (Schlüssel => Bezeichnung) und ihre Routen in FEATURE_ROUTES; das Frontend liest features aus incident/state bzw. me.
// Rechte für Benutzerrollen (Issue #63): Schlüssel => [Gruppe, Bezeichnung, Erklärung]. Neue Rechte hier aufnehmen; Administratoren haben sie automatisch.
// Rechte im Einsatz selbst (Nachrichten, Rettlinge, Markierungen …) regeln weiterhin Einsatzleitung, Spezialrollen und Einrückoptionen.
// Das Recht zum Starten gibt es je Einsatztyp, siehe permsAll()
const PERMS = [
  'inc_lead' => ['Einsatz-App', 'Jeden Einsatz leiten', 'Rechte der Einsatzleitung in jedem Einsatz, an dem die Person teilnimmt'],
  'veh_home' => ['Einsatz-App', 'Fahrzeuge ausserhalb von Einsätzen sehen', 'Standorte der Fahrzeuge (BLE-Beacons) auch ohne laufenden Einsatz auf der Karte, wenn die Verwaltung das unter «Fahrzeuge» so eingestellt hat'],
  'ex_plan' => ['Übungen', 'Übungen vorbereiten', 'Verwaltung → Übungen; im Einsatz die vorbereiteten Elemente sehen und freigeben'],
  'groups' => ['Verwaltung', 'Einsatzgruppen verwalten', 'Gruppen anlegen, ändern, deaktivieren und ihre Mitglieder bestimmen'],
  'skills' => ['Verwaltung', 'Ausbildung verwalten', 'Fähigkeiten der Ausbildungskontrolle einrichten (Gültigkeit, Vorwarnung, Gruppen) und die Einträge aller Personen erfassen und entfernen (die eigenen darf jede Person bei dafür freigegebenen Fähigkeiten selbst erfassen)'],
  'avail' => ['Verwaltung', 'Abwesenheiten verwalten', 'Abwesenheiten und ausgesetzte Einsatzfähigkeit aller Personen erfassen und entfernen (die eigenen darf jede Person selbst setzen)'],
  'users' => ['Verwaltung', 'Benutzer verwalten', 'Anlegen, bearbeiten, Passwort zurücksetzen, deaktivieren, nie angemeldete löschen, Benutzerrollen zuweisen'],
  'uroles' => ['Verwaltung', 'Benutzerrollen verwalten', 'Rollen anlegen, ändern und entfernen'],
  'cfg_inc' => ['Verwaltung', 'Einsatz einstellen', 'Einsatztypen (Alarmstufe, aufbietbare Einsatzgruppen), Einrückoptionen, Spezialrollen, Nachrichten, Vorlagen für externe Einsatzkräfte'],
  'cfg_func' => ['Verwaltung', 'Funktionen einstellen', 'Funktionen und Aufzeichnung je Einsatztyp, Flussdistanz, Navigation'],
  'cfg_map' => ['Verwaltung', 'Karte & Daten einstellen', 'Koordinaten, Geodaten-Quellen (PostGIS, Overpass), Helikopter, Pegel & Abfluss, feste Standorte, Fahrzeuge (BLE-Beacons)'],
  'cfg_ai' => ['Verwaltung', 'AI-Assistent einstellen', 'Anbieter, API-Schlüssel, erlaubte Modi je Benutzerrolle, Datenschutz und Limits des AI-Assistenten; Nutzung einsehen'],
  'stats' => ['Auswertung', 'Alle Einsätze auswerten', 'Einsatzstatistik, Log und Replay aller Einsätze'],
  'anon' => ['Auswertung', 'Anonymisieren und Aufzeichnungen löschen', 'Anonymisierung einstellen (Stufen, automatisch nach Tagen) und anwenden, auch für mehrere Einsätze; endgültige Stufen sind nicht umkehrbar'],
  'cfg_my' => ['Auswertung', 'Einsicht für Einsatzkräfte einstellen', 'Was Teilnehmende von ihren eigenen Einsätzen sehen (Meine Einsätze)'],
  'aar' => ['Auswertung', 'After Action Reviews erstellen', 'In der Einsatzstatistik je beendetem Einsatz die Angaben erfassen, als nicht relevant markieren, ansehen und herunterladen (ohne «Alle Einsätze auswerten» nur Liste und Kennzahlen, ohne Log und Replay)'],
  'aar_rel' => ['Auswertung', 'After Action Reviews freigeben', 'Als abgeschlossen freigeben (danach gesperrt und für die Teilnehmenden unter «Meine Einsätze» sichtbar) und Freigaben zurücknehmen'],
  'aar_cfg' => ['Auswertung', 'After Action Review einrichten', 'Felder, Dokumenttitel, Organisation, Logo, mitgelieferte Abschnitte und erlaubte Formate'],
  'legal' => ['Verwaltung', 'Impressum & Datenschutz einstellen', 'Angaben zur betreibenden Organisation, Kontakt und Zusatztexte der Seite «Impressum, Lizenzen & Datenschutz»'],
  'aar_arch' => ['Auswertung', 'Gesicherte After Action Reviews abrufen', 'Das vor dem Anonymisieren gesicherte, vollständige PDF eines freigegebenen Reviews abrufen, mit allen Namen'],
  'cfg_conn' => ['Verwaltung', 'Konnektivität einstellen', 'E-Mail-Alarm: Postfach, Schlüsselwörter und erlaubte Absender je Einsatztyp, Abruf über Cron-Job oder Webhook; Verlauf der eingegangenen E-Mails einsehen. Funk & Konferenz: Medienserver (LiveKit), Kanäle, Transkription, Aufbewahrung und Links für Externe je Einsatztyp. Partnerorganisationen: Vereinbarungen mit anderen Installationen (Adresse, Schlüssel, freigegebene Einsatzgruppen, Zuordnung der Einsatztypen)'],
  'docs' => ['Verwaltung', 'Dokumentenablage verwalten', 'Ordner mit Freigaben und Redaktion anlegen, alle Einträge bearbeiten, Lesebestätigungen und Vorschläge aller Ordner, Dateitypen, Speicher, Anzeige und Weitergabe an Externe einstellen (Issue #229)'],
  'concepts' => ['Verwaltung', 'Einsatzkonzepte verwalten', 'Vorbereitete Lagen für Gewässerabschnitte anlegen und ändern (Posten mit Zuteilung, Markierungen, Bereiche, Linien, Externe, Nachricht, Dokumente, Flusssperren, Funkkanäle, Nachbieten), Geltungsbereich und Verhalten je Einsatztyp einstellen (Issue #260)'],
  'geo' => ['Verwaltung', 'Geodaten übernehmen und abgleichen', 'Objekte am Gewässer (Wehre, Kraftwerke, Brücken …) aus OpenStreetMap als feste Standorte übernehmen, auch in vorbereitete Übungen, und Abweichungen zur Quelle prüfen und übernehmen'],
  'versions' => ['System', 'Versionen einsehen und einstellen', 'Ausgelieferte Version des Servers, Versionen der angemeldeten Apps und Mindestversion der App (Hinweis «Bitte App aktualisieren»)'],
  'applog' => ['System', 'Applikationslog einsehen', 'Technisches Applikationslog mit Ereignissen, Warnungen und Fehlern des Servers und der Geräte; Aufbewahrung einstellen'],
  'dsar' => ['Datenschutz', 'Datenschutzauszug je Person erstellen', 'Auskunft über alle gespeicherten Daten einer Person (Auskunftsbegehren nach Datenschutzgesetz) als PDF und als ZIP mit den Daten in maschinenlesbarer Form, mit Namen und Standorten'],
  'purge' => ['System', 'Endgültig löschen', 'Auch löschen, was sonst nur deaktiviert wird oder nicht löschbar ist: beendete Einsätze, Benutzer mit Einsatzdaten, Einrückoptionen, Spezialrollen, Vorlagen externer Einsatzkräfte, Fähigkeiten mit Einträgen, Fahrzeugarten und Fahrzeuge; nur zusammen mit dem Recht des jeweiligen Bereichs, nicht umkehrbar'],
  'dsar_org' => ['Datenschutz', 'Datenexport der Organisation erstellen', 'Alle Daten der Organisation als ZIP (je Tabelle JSON und CSV, auf Wunsch mit Sprachaufnahmen und gesicherten After Action Reviews) und eine Übersicht als PDF; ohne Passwörter, Schlüssel und Zugangstoken'],
];
// Alarmstufen der Einsatztypen (Issue #90), von stark nach schwach: Schlüssel => [Bezeichnung, Erklärung]; Einsatz-App und Service Worker setzen sie um
// Töne für kritische Alarme in der nativen App (Issue #171), gleicher Katalog wie alarmSounds in mobile/app/lib/sounds.dart (Dateien alarm_<Schlüssel>.wav
// in der App, erzeugt mit scripts/sounds/gen.py); Gruppen wie sndGroups. 'system' = Ton des Systems.
const ALARM_SOUNDS = ['horn2' => ['Zweiklanghorn (Martinshorn)', 'horn'], 'horn2_fast' => ['Zweiklanghorn schnell', 'horn'], 'hilo' => ['Hi-Lo', 'horn'], 'wail' => ['Heulton (Wail)', 'horn'], 'yelp' => ['Yelp', 'horn'], 'airhorn' => ['Presslufthorn', 'horn'],
  'siren_general' => ['Sirene «Allgemeiner Alarm»', 'siren'], 'siren_water' => ['Sirene «Wasseralarm» (verkürzt)', 'siren'], 'siren_mech' => ['Mechanische Sirene', 'siren'],
  'beep3' => ['Dreifachton', 'tone'], 'clock' => ['Digitalwecker', 'tone'], 'bell' => ['Alarmglocke', 'tone'], 'gong' => ['Gong-Dreiklang', 'tone'], 'pager' => ['Pager', 'tone'], 'rising' => ['Aufsteigende Tonfolge', 'tone']];
const SND_GROUPS = ['horn' => 'Signalhörner', 'siren' => 'Sirenen', 'tone' => 'Melodien und Signale'];
// Wahl eines Geräts ({Typ-ID: Schlüssel}); Schlüssel nur nach Muster geprüft, damit neue Töne einer neueren App ohne Änderung am Server gehen
// Vorgabe der Organisation (Issue #223): Einstellung snd_default, gilt für Typen ohne eigenen Ton (inc_kinds.snd NULL); Standard Martinshorn, 'system' = Ton des Systems
const SND_DEFAULT = 'horn2';
function sndDefault() { $v = (string)setting('snd_default', SND_DEFAULT); return $v === 'system' || isset(ALARM_SOUNDS[$v]) ? $v : SND_DEFAULT; }
function sndIn($v) { $r = []; foreach (is_array($v) ? $v : [] as $k => $x) if (ctype_digit((string)$k) && is_string($x) && preg_match('/^[a-z0-9_]{1,30}$/', $x) && count($r) < 100) $r[(string)$k] = $x; return $r; }
// Dateiname für APNs (iOS sucht ihn in Library/Sounds der App); fehlt die Datei, spielt iOS den Standardton
function sndApns($k) { return $k && $k !== 'system' && preg_match('/^[a-z0-9_]{1,30}$/', $k) ? "alarm_$k.wav" : 'default'; }
const ALARM_LEVELS = ['crit' => ['Kritisch', 'Vollbild-Alarm mit Dauerton und Vibration, Push bleibt stehen, bis man ihn antippt'], 'high' => ['Hoch', 'Vollbild-Alarm mit einmaligem Ton, Push bleibt stehen, bis man ihn antippt'], 'normal' => ['Normal', 'Hinweis mit kurzem Ton, normaler Push'], 'low' => ['Leise', 'Hinweis ohne Ton und Vibration, stiller Push'], 'none' => ['Keine', 'Kein Alarm und kein Push, der Einsatz erscheint nur in der App']];
// Einstellungen (settings/save) und das Recht, das sie ändern darf
const SETTING_PERMS = ['lang' => 'cfg_func', 'msg_no_role' => 'cfg_inc', 'msg_read_all' => 'cfg_inc', 'features' => 'cfg_func', 'air_kinds' => 'cfg_map', 'rd_speeds' => 'cfg_func', 'nav_off' => 'cfg_func', 'nav_default' => 'cfg_func', 'sym' => 'cfg_inc',
  'coord_sys' => 'cfg_map', 'speed_unit' => 'cfg_map', 'place_near_km' => 'cfg_map', 'overpass_ttl' => 'cfg_map', 'overpass_urls' => 'cfg_map', 'overpass_off' => 'cfg_map', 'overpass_on' => 'cfg_map', 'air' => 'cfg_map', 'my_runs' => 'cfg_my', 'my_btns' => 'cfg_my', 'legal' => 'legal', 'ai' => 'cfg_ai', 'hydro' => 'cfg_map', 'flow' => 'cfg_map', 'postgis' => 'cfg_map', 'pgapi' => 'cfg_map', 'water_order' => 'cfg_map', 'maps' => 'cfg_map', 'map_kinds' => 'cfg_map', 'applog_days' => 'applog', 'app_min' => 'versions', 'beacon' => 'cfg_map', 'phone' => 'cfg_func', 'sos' => 'cfg_func', 'snd_default' => 'cfg_inc', 'pw_rules' => 'users', 'totp' => 'users']; // ai: eigene Route ai/cfg/save (Prüfung aiIn), settings/save lehnt es ab
/* ---------- After Action Review (Issue #55) ---------- */
// Felder frei definierbar (Einstellung aar_cfg: Titel, Organisation, mitgelieferte Abschnitte, Felder), Werte je Einsatz in der Tabelle aar (JSON je Feld-ID).
// Das Dokument (Word/PDF) entsteht im Browser (admin.html, aarModel); der Server liefert nur die Daten. Logo als PNG-/JPEG-Data-URL in der Einstellung aar_logo.
const AAR_TYPES = ['head' => 'Zwischentitel', 'text' => 'Text einzeilig', 'area' => 'Text mehrzeilig', 'date' => 'Datum', 'time' => 'Uhrzeit', 'number' => 'Zahl', 'select' => 'Auswahl', 'check' => 'Ja/Nein', 'img' => 'Bilder'];
const AAR_IMG_MAX = 50; // Bilder je Review, je höchstens 3 MB (der Browser verkleinert auf 1600 px JPEG)
const AAR_AUTO = ['inc' => 'Einsatzdaten (Art, Zeiten, Kennzahlen)', 'people' => 'Einsatzkräfte', 'res' => 'Rettlinge', 'ext' => 'Externe Einsatzkräfte', 'wt' => 'Wasserzeiten', 'fb' => 'Feedback der Einsatzkräfte', 'log' => 'Einsatzlog'];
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
const AAR_DEFAULT = ['title' => 'After Action Review', 'org' => '', 'seq' => 13, 'auto' => ['inc' => 1, 'people' => 1, 'res' => 1, 'ext' => 1, 'wt' => 1, 'fb' => 1, 'log' => 0], 'dl' => ['docx' => ['wip' => 0, 'rel' => 1, 'nr' => 0], 'pdf' => ['wip' => 0, 'rel' => 1, 'nr' => 0]], 'fields' => [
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
// Zugriff auf ein Review: Verwaltung (aar, aar_rel) oder my=1 (Meine Einsätze: Teilnahme, freigegeben, my_runs nicht off)
// Statistik pro Person (Issue #87): eine Zeile je Teilnahme; $only = nur diese Person (Meine Statistik)
function psRows($only = null) { global $db, $now; $only = $only === null ? null : (int)$only;
  // Einsatzzeit = Summe der Abschnitte von «angenommen»/«wieder eingestiegen» bis «verlassen», der letzte bis Austritt (left_at) bzw. Einsatzende
  // Fahrten = Log-Einträge «move» (Luftlinie gemäss Log), Weg = Summe der aufgezeichneten Standorte (nur mit Aufzeichnung, Lücken über 120 s nicht, wie GAP_S im Replay)
  // Endgültig anonymisierte Einsätze bleiben personenbezogen: Log-Einträge tragen dann die Bezeichnung «Einsatzkraft N» (actor), die Spuren eine negative ID (rp_anon);
  // beide folgen der Reihenfolge der Teilnahmen (anonCtx, participants nach id), daraus ergibt sich wieder die Person
  $inc = []; foreach ($db->query("SELECT id,alarm_at,ended_at,is_exercise,kind_id,log_anon,rp_anon FROM incidents") as $r) $inc[(int)$r['id']] = kindAdd(ints($r, ['id', 'alarm_at', 'ended_at', 'is_exercise', 'log_anon']));
  $lab = []; $n = []; foreach ($db->query("SELECT incident_id,user_id FROM participants ORDER BY incident_id,id") as $r) { $i = (int)$r['incident_id']; $n[$i] = ($n[$i] ?? 0) + 1; $lab[$i]['Einsatzkraft ' . $n[$i]] = (int)$r['user_id']; }
  $neg = []; foreach ($inc as $i => $x) if ($x['rp_anon'] !== null) foreach (json_decode($x['rp_anon'], true) ?: [] as $p) if (isset($p['user_id'], $p['name'], $lab[$i][$p['name']])) $neg[$i][(int)$p['user_id']] = $lab[$i][$p['name']];
  $ev = []; foreach ($db->query("SELECT incident_id,user_id,actor,ts,kind,text FROM incident_log WHERE kind IN ('accept','leave','move','area') AND (user_id IS NOT NULL OR actor IS NOT NULL) ORDER BY ts, id") as $r) {
   $i = (int)$r['incident_id']; $u = $r['user_id'] !== null ? (int)$r['user_id'] : ($lab[$i][(string)$r['actor']] ?? null);
   if ($u !== null && ($only === null || $u === $only)) $ev[$i . ':' . $u][] = $r; }
  $tr = []; $last = []; foreach ($db->query("SELECT incident_id,user_id,ts,lat,lon FROM track WHERE user_id IS NOT NULL ORDER BY incident_id,user_id,ts,id") as $r) {
   $i = (int)$r['incident_id']; $u = (int)$r['user_id']; if ($u < 0) $u = $neg[$i][$u] ?? null;
   if ($u === null || ($only !== null && $u !== $only)) continue;
   $k = $i . ':' . $u; $l = $last[$k] ?? null;
   if ($l && (int)$r['ts'] - (int)$l['ts'] <= 120) $tr[$k] = ($tr[$k] ?? 0) + hav((float)$l['lat'], (float)$l['lon'], (float)$r['lat'], (float)$r['lon']);
   $last[$k] = $r; }
  $wt = wtPs(); // Wasserzeit (Issue #241)
  $rows = [];
  foreach ($db->query("SELECT p.incident_id,p.user_id,p.mode,p.left_at,u.name,u.username,u.active,m.name mode_name FROM participants p JOIN users u ON u.id=p.user_id LEFT JOIN modes m ON m.code=p.mode" . ($only === null ? '' : ' WHERE p.user_id=' . (int)$only)) as $p) {
   $i = $inc[(int)$p['incident_id']] ?? null; if (!$i) continue;
   $k = $p['incident_id'] . ':' . $p['user_id']; $e = $ev[$k] ?? []; $dec = $p['mode'] === 'declined';
   $dur = 0; $open = null; $first = null; $trips = 0; $km = 0.0; $area = null;
   foreach ($e as $x) { $t = (int)$x['ts'];
    if ($x['kind'] === 'accept') { if ($first === null) $first = $t; if ($open === null) $open = $t; }
    elseif ($x['kind'] === 'leave') { if ($open !== null) { $dur += $t - $open; $open = null; } }
    elseif ($x['kind'] === 'area') { if ($area === null) $area = $t; }
    elseif (preg_match('~ca\. ([0-9.]+) km~', $x['text'], $mm)) { $trips++; $km += (float)$mm[1]; } }
   $stop = $p['left_at'] !== null ? (int)$p['left_at'] : ($i['ended_at'] ?? $now);
   if ($open !== null && !$dec) $dur += max(0, $stop - $open);
   $row = ['incident_id' => $i['id'], 'kind_id' => $i['kind_id'], 'kind_name' => $i['kind_name'], 'kind_color' => $i['kind_color'], 'alarm_at' => $i['alarm_at'], 'declined' => $dec ? 1 : 0,
    'dur' => $dec ? 0 : $dur, 'react' => $first === null || (kindOf($i)['sec'] ?? 0) === 1 ? null : max(0, $first - $i['alarm_at']), 'area' => $area === null ? null : max(0, $area - $i['alarm_at']),
    'trips' => $trips, 'km' => round($km, 1), 'track_km' => isset($tr[$k]) ? round($tr[$k] / 1000, 1) : null, 'wt' => $wt[$k][0] ?? 0, 'wt_n' => $wt[$k][1] ?? 0, 'mode_name' => $dec ? null : $p['mode_name']];
   $row += ['user_id' => (int)$p['user_id'], 'name' => $p['name'], 'username' => $p['username'], 'active' => (int)$p['active']];
   $rows[] = $row; }

  return $rows; }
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
const FEATURES = ['area' => 'Suchgebiet', 'res' => 'Rettlinge', 'msg' => 'Nachrichten (mit Kartenmarkierungen)', 'poi' => 'Markierungen & Bereiche', 'ext' => 'Externe Einsatzkräfte',
                  'rd' => 'Werkzeug «Flussdistanz»', 'pub' => 'Öffentliche Ansicht', 'rec' => 'Aufzeichnung (Replay)', 'nav' => 'Navigation (Ziele an eine Navigations-App übergeben)', 'place' => 'Feste Standorte', 'hydro' => 'Pegel & Abfluss (BAFU)', 'pinfo' => 'Personeninfo (Infofenster beim Antippen einer Einsatzkraft)', 'geo' => 'Geodaten-Ebene (Objekte am Gewässer aus OpenStreetMap, zuschaltbar)', 'voice' => 'Funk (Durchsagen und Live-Konferenz)', 'veh' => 'Fahrzeuge (BLE-Beacons)', 'vehp' => 'Personen im Fahrzeug (Zuordnung über die Beacons)', 'call' => 'Direktanruf (Telefonnummer der Einsatzkräfte)', 'docs' => 'Dokumente (Unterlagen im Einsatz, an festen Standorten, für Externe)', 'wtime' => 'Wasserzeit (Überwachung der Zeit im Wasser)', 'sos' => 'Notruf (SOS-Knopf für Einsatzkräfte)', 'cc' => 'Einsatzkonzepte (vorbereitete Lagen laden, Vorschlag beim PLS)']; // Helikopter: eigener Hauptschalter und Schalter je Einsatz (airInc), nicht hier
// Navigations-Apps (Funktion «nav»): in der Verwaltung einzeln ausschaltbar (nav_off), Standard nav_default, pro Person users.nav_app
const NAV_APPS = ['google' => 'Google Maps', 'apple' => 'Apple Karten', 'waze' => 'Waze', 'geo' => 'Andere App (nur Android: Auswahl der Karten-Apps)'];
// Direktanruf (Issue #44): Telefonnummer je Person (users.phone), im Einsatz bei den Einsatzkräften (Funktion «call»). Einstellung phone: show = Nummer anzeigen,
// call = Knopf «Anrufen» (tel:), who = wer sie sieht (all = alle Teilnehmenden, lead = nur die Einsatzleitung), self = jede Person pflegt die eigene Nummer im Profil. Beides aus = nichts.
const PHONE_DEFAULT = ['show' => 0, 'call' => 0, 'who' => 'all', 'self' => 1];
const PHONE_WHO = ['all' => 'Alle, die den Einsatz angenommen haben', 'lead' => 'Nur die Einsatzleitung'];
function phoneIn($v) { $d = PHONE_DEFAULT; if (!is_array($v)) $v = []; $r = [];
  foreach (['show', 'call', 'self'] as $k) $r[$k] = array_key_exists($k, $v) ? (int)!empty($v[$k]) : $d[$k];
  $r['who'] = isset($v['who']) && is_string($v['who']) && isset(PHONE_WHO[$v['who']]) ? $v['who'] : $d['who']; return $r; }
function phoneCfg() { return phoneIn(json_decode(setting('phone', ''), true)); }
// Notruf (SOS, Issue #240): Einstellung sos. to = wer alarmiert wird (near = Einsatzleitung und Teilnehmende im Umkreis, lead = nur die Einsatzleitung, all = alle Teilnehmenden),
// radius_km = Umkreis bei near (Teilnehmende ohne Standort erhalten ihn nicht), hold = Sekunden langer Druck, countdown = Sekunden zum Abbrechen (0 = sofort),
// conf = Ton in der Live-Konferenz und beim Mithören des Funks (auch auf der Gastseite funk.html)
const SOS_DEFAULT = ['to' => 'near', 'radius_km' => 2, 'hold' => 2, 'countdown' => 5, 'conf' => 1];
const SOS_TO = ['near' => 'Einsatzleitung und Teilnehmende im Umkreis', 'lead' => 'Nur die Einsatzleitung', 'all' => 'Alle Teilnehmenden'];
function sosIn($v) { $d = SOS_DEFAULT; if (!is_array($v)) $v = []; $n = fn($k, $lo, $hi) => isset($v[$k]) && is_numeric($v[$k]) ? max($lo, min($hi, round((float)$v[$k], 1))) : $d[$k];
  return ['to' => isset($v['to']) && is_string($v['to']) && isset(SOS_TO[$v['to']]) ? $v['to'] : $d['to'], 'radius_km' => $n('radius_km', 0.1, 50), 'hold' => (int)$n('hold', 1, 5), 'countdown' => (int)$n('countdown', 0, 10),
    'conf' => array_key_exists('conf', $v) ? (int)!empty($v['conf']) : $d['conf']]; }
function sosCfg() { static $c = null; return $c ??= sosIn(json_decode(setting('sos', ''), true)); }
function phoneNorm($v) { $v = trim(preg_replace('/\s+/', ' ', (string)$v)); if ($v === '') return null; // erlaubt: Ziffern, +, Leerzeichen, - / ( ) .
  if (mb_strlen($v) > 30 || !preg_match('#^\+?[0-9 ()/.\-]+$#', $v) || preg_match_all('/[0-9]/', $v) < 3) fail('Ungültige Telefonnummer'); return $v; }
function phoneSee($inc) { $c = phoneCfg(); if (!$c['show'] && !$c['call'] || !feature($inc, 'call')) return false; // Nummern im Einsatz sichtbar?
  return canManage($inc) || $c['who'] === 'all' && isActivePart((int)$inc['id']); }
function navApps() { $off = json_decode(setting('nav_off', '[]'), true) ?: []; $a = array_values(array_diff(array_keys(NAV_APPS), $off)); return $a ?: ['google']; } // eingeschaltete, mindestens eine
// Einsatzsymbole für Markierungen (Issue #146): Dateien img/sym/<Schlüssel>.svg; Schlüssel = <Set>-<Name>, Set = Teil vor dem Bindestrich.
// Sets: sz = Signaturen aus dem «Behelf Einsatzführung Feuerwehr, Sanität und Polizei» des Kantons Schwyz (S. 6–7), sw = eigene Symbole der App.
// SYMBOLS: Schlüssel => [Kategorie, Name, Anker] (Anker 'b' = Standort am unteren Rand, z. B. Einsatzleitung auf dem Stab, sonst Mitte).
// Einstellung sym (JSON, symCfg): sets = eingeschaltete Sets, off = einzeln ausgeschaltete Symbole, free = Markierungen ohne Symbol (⚑ mit Farbe) erlaubt.
const SYM_SETS = ['sz' => ['Taktische Symbole', 'Taktische Symbole für den Schadenplatz (Feuerwehr, Sanität, Polizei)'], 'sw' => ['Swiftwater', 'Eigene Symbole der App für die Wasserrettung']];
const SYMBOLS = [
  'sz-el' => ['Führung', 'Einsatzleitung (Ei Ltg)', 'b'], 'sz-warterm' => ['Führung', 'Warteraum Rettungsmittel (Warterm)', 'c'], 'sz-helipl' => ['Führung', 'Helikopterlandeplatz (Helipl)', 'c'],
  'sz-patsst' => ['Sanität', 'Patientensammelstelle (Pat Sst)', 'c'], 'sz-sanhist' => ['Sanität', 'Sanitätshilfsstelle (San Hist)', 'c'], 'sz-tsst' => ['Sanität', 'Totensammelstelle (TSst)', 'c'],
  'sz-sstunv' => ['Betreuung', 'Sammelstelle Unverletzte (Sst Unv)', 'c'], 'sz-betreu' => ['Betreuung', 'Betreuungsstelle (Betreu Stel)', 'c'], 'sz-medien' => ['Betreuung', 'Medientreffpunkt (Medien Tpt)', 'c'], 'sz-streugut' => ['Betreuung', 'Streugut-Sammelstelle (Streugut Sst)', 'c'],
  'sw-ew' => ['Wasserrettung', 'Bootseinwasserung', 'c'], 'sw-bo' => ['Wasserrettung', 'Boot im Einsatz', 'c'], 'sw-sp' => ['Wasserrettung', 'Sicherungsposten', 'c'], 'sw-bp' => ['Wasserrettung', 'Beobachtungsposten', 'c'],
  'sw-tr' => ['Wasserrettung', 'Seilsicherung / Traverse', 'c'], 'sw-st' => ['Wasserrettung', 'Rettungsstelle Ufer', 'c'],
  'sw-kp' => ['Führung', 'Kommandoposten', 'c'], 'sw-tp' => ['Führung', 'Treffpunkt / Sammelplatz', 'c'], 'sw-br' => ['Führung', 'Bereitstellungsraum', 'c'],
  'sw-sh' => ['Sanität', 'Sanitätshilfsstelle', 'c'], 'sw-ps' => ['Sanität', 'Patientensammelstelle', 'c'], 'sw-hl' => ['Sanität', 'Helikopter-Landeplatz', 'c'], 'sw-am' => ['Sanität', 'Ambulanz', 'c'],
  'sw-fw' => ['Partner', 'Feuerwehr', 'c'], 'sw-po' => ['Partner', 'Polizei', 'c'], 'sw-zs' => ['Partner', 'Zivilschutz', 'c'],
  'sw-we' => ['Gefahren', 'Gefahrenstelle (Wehr, Schwelle)', 'c'], 'sw-wa' => ['Gefahren', 'Walze / Rücklauf', 'c'],
  'sw-ab' => ['Allgemein', 'Absperrung', 'c'], 'sw-md' => ['Allgemein', 'Materialdepot', 'c'], 'sw-pk' => ['Allgemein', 'Parkplatz Fahrzeuge', 'c'], 'sw-fo' => ['Allgemein', 'Fundort Gegenstand', 'c'],
];
function symCfg() { $v = json_decode(setting('sym', ''), true); return symNorm(is_array($v) ? $v : []); }
function symNorm($v) { return ['sets' => array_values(array_intersect(array_keys(SYM_SETS), array_filter((array)($v['sets'] ?? array_keys(SYM_SETS)), 'is_string'))),
  'off' => array_values(array_intersect(array_keys(SYMBOLS), array_filter((array)($v['off'] ?? []), 'is_string'))), 'free' => !array_key_exists('free', $v) || !empty($v['free']) ? 1 : 0]; }
function symPub($k) { [$c, $n, $a] = SYMBOLS[$k]; return ['k' => $k, 'set' => explode('-', $k)[0], 'cat' => $c, 'name' => $n, 'foot' => $a === 'b' ? 1 : 0]; }
function symActive($c = null) { $c = $c ?? symCfg(); $r = []; foreach (SYMBOLS as $k => $_) if (in_array(explode('-', $k)[0], $c['sets'], true) && !in_array($k, $c['off'], true)) $r[] = symPub($k); return $r; } // zur Wahl beim Setzen, in dieser Reihenfolge
function symRow($p) { $k = $p['sym'] ?? null; unset($p['sym']); return $p + ($k !== null && isset(SYMBOLS[$k]) ? ['sym' => $k, 'sym_name' => SYMBOLS[$k][1], 'sym_foot' => SYMBOLS[$k][2] === 'b' ? 1 : 0] : ['sym' => null]); } // mit Name und Anker, auch wenn das Symbol inzwischen ausgeschaltet ist
function navDefault() { $a = navApps(); $d = setting('nav_default', 'google'); return in_array($d, $a, true) ? $d : $a[0]; }
const FEATURE_ROUTES = ['incident/doc/ext/save' => 'docs', 'incident/doc/ext/remove' => 'docs', 'incident/mark' => 'res', 'incident/mark/remove' => 'res', 'incident/rescuee/save' => 'res', 'incident/rescuee/locate' => 'res', 'incident/rescuee/rescued' => 'res', 'incident/rescuee/remove' => 'res',
                        'incident/message' => 'msg', 'incident/message/unmark' => 'msg', 'incident/poi' => 'poi', 'incident/poi/remove' => 'poi',
                        'incident/external/save' => 'ext', 'incident/external/remove' => 'ext', 'incident/public' => 'pub', 'incident/record' => 'rec', 'incident/event' => 'area', 'incident/stops' => 'area',
                        'incident/voice' => 'voice', 'incident/voice/join' => 'voice', 'incident/voice/conf' => 'voice', 'incident/voice/mute' => 'voice', 'incident/voice/channels' => 'voice', 'incident/voice/guest/save' => 'voice', 'incident/voice/guest/remove' => 'voice', 'incident/vehicle/link' => 'veh', 'incident/wtime/start' => 'wtime', 'incident/wtime/stop' => 'wtime', 'incident/wtime/temp' => 'wtime', 'incident/wtime/suit' => 'wtime', 'incident/sos' => 'sos', 'incident/sos/ack' => 'sos',
                        'incident/concepts' => 'cc', 'incident/concept/load' => 'cc', 'incident/concept/run' => 'cc', 'incident/concept/drop' => 'cc', 'incident/concept/remove' => 'cc', 'incident/concept/dismiss' => 'cc'];
/* ---------- Fahrzeuge mit BLE-Beacons (Issue #177) ---------- */
// Ein Beacon (iBeacon: UUID, Major, Minor) sendet nur seine Kennung; den Standort liefert das Handy, das es sieht (nur die native App scannt).
// Einstellung beacon (JSON, beaconCfg/beaconIn): uuid = Standard-UUID der Organisation (beim ersten Bedarf erzeugt), uuids = höchstens 5 weitere für Beacons mit fester UUID
// (iOS überwacht je App höchstens 20 Regionen, verteilt auf alle Konten); home = Erkennen ausserhalb von Einsätzen erlaubt (je Person freiwillig, users.beacon),
// home_min = Abstand der Meldungen ausserhalb, inc_s = im Einsatz je Fahrzeug, stale_min = danach blass; app = Sichtbarkeit im Einsatz (wie Helikopter),
// home_vis = ausserhalb (all, perm = nur mit Recht veh_home, off); public = öffentliche Ansicht; assign/assign_rssi = Personen im Fahrzeug, link/link_rssi = Verbund automatisch.
const BEACON_DEFAULT = ['uuid' => '', 'uuids' => [], 'home' => 0, 'home_min' => 15, 'inc_s' => 30, 'stale_min' => 30, 'app' => 'all', 'home_vis' => 'perm', 'public' => 0, 'assign' => 1, 'assign_rssi' => -70, 'link' => 1, 'link_rssi' => -75];
const BEACON_NUM = ['home_min' => [1, 240, 'Abstand der Meldungen ausserhalb von Einsätzen (min)'], 'inc_s' => [5, 600, 'Abstand der Meldungen im Einsatz je Fahrzeug (s)'], 'stale_min' => [1, 1440, 'Blass nach (min ohne Sichtung)'],
  'assign_rssi' => [-100, -30, 'Signalschwelle «im Fahrzeug» (dBm)'], 'link_rssi' => [-100, -30, 'Signalschwelle Verbund (dBm)']];
const VEH_APP = ['all' => 'Alle', 'part' => 'Teilnehmende und Einsatzleitung', 'lead' => 'Nur die Einsatzleitung', 'off' => 'Niemand'];
const VEH_HOME = ['all' => 'Alle Angemeldeten', 'perm' => 'Nur mit dem Recht «Fahrzeuge ausserhalb von Einsätzen sehen»', 'off' => 'Niemand (der letzte Standort bleibt für den nächsten Einsatz)'];
// Symbole der Fahrzeugarten (Schlüssel => Zeichen); Anhänger haben kein eigenes Emoji
const VEH_ICONS = ['car' => '🚐', 'pick' => '🛻', 'truck' => '🚚', 'jeep' => '🚙', 'amb' => '🚑', 'fire' => '🚒', 'pol' => '🚓', 'trailer' => '⛓', 'boat' => '⛵', 'mboat' => '🚤', 'raft' => '🛶', 'quad' => '🏍', 'tractor' => '🚜'];
const VEH_SPLIT_M = 100; // eigene Sichtungen weiter auseinander = nicht mehr verbunden
const VEH_ASSIGN_S = 120; // «im Fahrzeug» endet, wenn das Beacon so lange nicht mehr stark gesehen wird
const VEH_LINK_N = 3; // so viele gemeinsame Sichtungen während der Fahrt bis zum automatischen Verbund
const VEH_OWN_S = 120; // eigene Sichtung so lange «frisch» für die Trennung über die Distanz
const OVERPASS_KEEP_S = 7 * 86400; // abgelaufene Einträge so lange als Rückfall behalten, falls Overpass nicht erreichbar ist
/* ---------- Anonymisierung in Stufen, einstellbar und automatisch (Issue #87) ---------- */
// Stufen in dieser Reihenfolge: [Bezeichnung, Beschreibung, endgültig]. Einstellung anon_cfg je Stufe: on = angeboten (aus: weder von Hand noch automatisch),
// real/ex = automatisch so viele Tage nach dem Einsatzende (null = nie). Spalten: view_anon, rp_anon, log_anon, txt_anon, part_anon; «Aufzeichnung löschen» setzt recorded 0.
// Ohne gespeicherte Einstellung gelten die Fristen aus ANON_DEFAULT (Tage nach dem Einsatzende, [scharf, Übung]).
const ANON_STEPS = [
  'view' => ['Anzeige anonymisieren', 'Log, Replay und After Action Review zeigen für alle nur noch Bezeichnungen wie «Einsatzkraft 3», «Rettling 1» (in «Meine Einsätze» die Person selbst mit Namen). Die Daten bleiben unverändert, die Stufe lässt sich aufheben.', 0],
  'voice' => ['Sprachaufnahmen löschen', 'Die Aufnahmen der Durchsagen (Funk) werden gelöscht. Im Einsatzprotokoll bleiben Zeitpunkt, Kanal, Dauer und ein allfälliges Transkript (Transkripte behandeln die Stufen «Einsatzprotokoll pseudonymisieren» und «Personenangaben und Freitexte entfernen» wie Nachrichten).', 1],
  'replay' => ['Replay pseudonymisieren', 'Die Standortverläufe verlieren die Verbindung zu den Benutzerkonten, das Replay zeigt nur noch Bezeichnungen (mit Einrückoption und Spezialrolle). Nur bei aufgezeichneten Einsätzen.', 1],
  'log' => ['Einsatzprotokoll pseudonymisieren', 'Log-Einträge und Nachrichten verlieren die Verbindung zu den Benutzerkonten, Namen im Text werden ersetzt, Beschreibungen der Rettlinge entfallen. Vornamen allein oder Spitznamen erkennt die Ersetzung nicht.', 1],
  'texts' => ['Personenangaben und Freitexte entfernen', 'Namen und Beschreibungen von Rettlingen und externen Einsatzkräften werden auch in den Einsatzdaten ersetzt, Bezeichnungen von Markierungen und Bereichen anonymisiert und Nachrichtentexte gelöscht. Pseudonymisiert vorher das Einsatzprotokoll.', 1],
  'parts' => ['Teilnahmen vom Konto lösen', 'Die Teilnahmen verlieren die Verbindung zu den Benutzerkonten: Der Einsatz fehlt danach in der Statistik pro Person und in «Meine Einsätze» der Teilnehmenden, Log, Replay und After Action Review zeigen nur noch Bezeichnungen. Pseudonymisiert vorher Replay und Einsatzprotokoll. Der Inhalt des After Action Reviews bleibt unverändert.', 1],
  'track' => ['Aufzeichnung löschen', 'Standortverläufe, aufgezeichnete Zeiträume und Helikopterspuren werden gelöscht, ein Replay gibt es danach nicht mehr.', 1],
];
const ANON_DEFAULT = ['view' => [90, 30], 'voice' => [90, 30], 'replay' => [180, 90], 'log' => [365, 180], 'texts' => [730, 365], 'parts' => [730, 365], 'track' => [365, 180]]; // steht vor den öffentlichen Routen (legal, Issue #102)
const EX_KINDS = ['pls' => 'PLS des Einsatzes', 'res' => 'Neuer Rettling', 'seen' => 'Rettling gesichtet', 'ext' => 'Neue externe Einsatzkraft', 'extdel' => 'Externe Einsatzkraft entfernen']; // Elemente vorbereiteter Übungen (Issue #29), steht vor public/state
/* ---------- Helikopter / Luftlage (Issue #73) ---------- */
// Positionen aus offenen ADS-B-Daten, immer über den Server (die Dienste erlauben keine Abfrage aus dem Browser, kein CORS), mit Datei-Cache je Einsatz
// in api/data/air/ (airServe). Alle Quellen sind gratis und ohne Schlüssel, aber nur für nicht-kommerzielle Nutzung gedacht (Vermerk in der Verwaltung).
// Steht vor public/state (public/air). Einstellung air = JSON, fehlende Werte aus AIR_DEFAULT (airCfg).
const AIR_SOURCES = [
  'adsbfi' => ['name' => 'adsb.fi (Open Data)', 'site' => 'https://adsb.fi', 'url' => 'https://opendata.adsb.fi/api/v3/lat/%s/lon/%s/dist/%d',
               'note' => 'Gratis, ohne Schlüssel, höchstens 1 Abfrage pro Sekunde. Nur für nicht-kommerzielle Nutzung.'],
  'adsblol' => ['name' => 'adsb.lol', 'site' => 'https://adsb.lol', 'url' => 'https://api.adsb.lol/v2/point/%s/%s/%d',
               'note' => 'Gratis, ohne Schlüssel. Daten unter der Open Database License (ODbL), Quellenangabe auf der Karte. Für nicht-kommerzielle Nutzung gedacht, Limits kann der Betreiber jederzeit ändern.'],
  'opensky' => ['name' => 'OpenSky Network', 'site' => 'https://opensky-network.org', 'url' => 'https://opensky-network.org/api/states/all?extended=1&lamin=%s&lomin=%s&lamax=%s&lomax=%s',
               'note' => 'Gratis nur für nicht-kommerzielle Nutzung (Forschung, gemeinnützige Zwecke). Ohne Konto nur rund 400 Abfragen pro Tag, das reicht für einen Einsatz nicht lange. Deshalb standardmässig aus, als letzter Rückfall gedacht.'],
];
const AIR_FILTERS = ['rescue' => 'Nur Rettungshelikopter (Liste unten)', 'heli' => 'Alle Helikopter, Rettungshelikopter hervorgehoben', 'all' => 'Alle Luftfahrzeuge (auch Flugzeuge, z. B. Suchflüge)'];
const AIR_APP = ['all' => 'Alle angemeldeten Personen', 'part' => 'Teilnehmende und Einsatzleitung', 'lead' => 'Nur Einsatzleitung', 'off' => 'Niemand'];
// Zahlen: [Standard, Minimum, Maximum]
const AIR_NUM = ['radius_km' => [15, 1, 500], 'max_alt_ft' => [10000, 500, 60000], 'max_age_s' => [60, 10, 600], 'trail_min' => [5, 0, 60], 'cache_s' => [5, 2, 120], 'home_km' => [0, 0, 500]]; // home_km: ohne Einsatz um die festen Standorte (Issue #130), 0 = aus
const AIR_DEFAULT = ['on' => 1, 'src' => ['adsbfi', 'adsblol'], 'order' => ['adsbfi', 'adsblol', 'opensky'], 'filter' => 'heli', 'app' => 'all', 'public' => 0, 'replay' => 1, 'rescue' => [['k' => 'RGA', 'n' => 'Rega'], ['k' => 'AAA', 'n' => 'Alpine Air Ambulance']]];
const AIR_MAX_M = 463000; // grösster Abfrageradius der Dienste (250 Seemeilen); ein grösserer Umkreis wird nur bis dahin abgefragt
const AIR_BACKOFF_S = 20; // nach einem Fehlschlag aller Quellen so lange nicht erneut abfragen
const AIR_REPLAY_S = 5;   // Aufzeichnung fürs Replay: höchstens ein Punkt je Luftfahrzeug in diesem Abstand
function airCfg() { $v = json_decode(setting('air', ''), true); $v = is_array($v) ? $v : []; $c = AIR_DEFAULT; $ks = array_keys(AIR_SOURCES);
  $c['order'] = array_values(array_unique(array_merge(array_values(array_intersect(array_filter((array)($v['order'] ?? []), 'is_string'), $ks)), AIR_DEFAULT['order'], $ks)));
  $c['src'] = array_values(array_intersect($c['order'], is_array($v['src'] ?? null) ? $v['src'] : AIR_DEFAULT['src'])); // eingeschaltete in der Reihenfolge
  foreach (['filter' => AIR_FILTERS, 'app' => AIR_APP] as $k => $o) if (is_string($v[$k] ?? null) && isset($o[$v[$k]])) $c[$k] = $v[$k];
  foreach (AIR_NUM as $k => [$d, $lo, $hi]) $c[$k] = is_numeric($v[$k] ?? null) ? (int)min(max((float)$v[$k], $lo), $hi) : $d;
  foreach (['on', 'public', 'replay'] as $k) if (isset($v[$k])) $c[$k] = $v[$k] ? 1 : 0;
  if (is_array($v['rescue'] ?? null)) $c['rescue'] = airRescueIn($v['rescue'], false);
  return $c; }
// Liste der Rettungshelikopter: k = Anfang des Rufzeichens oder Kennzeichens (z. B. RGA, HB-Z) bzw. Transponder-Adresse (6 Hex-Zeichen), n = Bezeichnung
function airRescueIn($a, $strict) { $o = [];
  foreach (array_slice((array)$a, 0, 60) as $x) {
    $k = strtoupper(trim((string)($x['k'] ?? ''))); $n = mb_substr(trim((string)($x['n'] ?? '')), 0, 40);
    if (!preg_match('/^[A-Z0-9-]{2,8}$/', $k) || $n === '') { if ($strict) fail('Ungültiger Eintrag in der Liste der Rettungshelikopter: «' . mb_substr($k ?: $n, 0, 20) . '» (Kennung 2–8 Zeichen A–Z, 0–9, «-», Bezeichnung nötig)'); continue; }
    $o[] = ['k' => $k, 'n' => $n]; }
  return $o; }
// Einstellung aus der Verwaltung prüfen (streng, Fehler statt stillem Korrigieren)
function airIn($v) { if (!is_array($v)) fail('Ungültige Einstellungen für Helikopter'); $ks = array_keys(AIR_SOURCES);
  $order = array_values(array_filter((array)($v['order'] ?? []), 'is_string')); $src = array_values(array_filter((array)($v['src'] ?? []), 'is_string'));
  if (array_diff($order, $ks) || array_diff($src, $ks)) fail('Unbekannte Datenquelle');
  if (!isset(AIR_FILTERS[$v['filter'] ?? '']) || !isset(AIR_APP[$v['app'] ?? ''])) fail('Ungültige Auswahl');
  $o = ['order' => array_values(array_unique(array_merge($order, $ks))), 'src' => array_values(array_unique($src)), 'filter' => $v['filter'], 'app' => $v['app'], 'public' => empty($v['public']) ? 0 : 1, 'replay' => empty($v['replay']) ? 0 : 1];
  $o['on'] = empty($v['on']) ? 0 : 1;
  foreach (AIR_NUM as $k => [$d, $lo, $hi]) { if (!is_numeric($v[$k] ?? null) || $v[$k] < $lo || $v[$k] > $hi) fail("Wert ausserhalb des Bereichs ($lo–$hi): $k"); $o[$k] = (int)$v[$k]; }
  $o['rescue'] = airRescueIn($v['rescue'] ?? [], true);
  return $o; }
// Rettungshelikopter? Bezeichnung aus der Liste oder null
function airRescue($a, $c) { $cs = strtoupper($a['cs'] ?? ''); $rg = strtoupper((string)($a['reg'] ?? ''));
  foreach ($c['rescue'] as $x) if (($cs !== '' && str_starts_with($cs, $x['k'])) || ($rg !== '' && str_starts_with($rg, $x['k'])) || strtolower($x['k']) === $a['hex']) return $x['n'];
  return null; }
// passt zum Filter der Verwaltung (Kategorie A7 = Rotorcraft nach ADS-B)
function airKind($a, $c) { return $c['filter'] === 'all' || airRescue($a, $c) !== null || ($c['filter'] === 'heli' && $a['cat'] === 'A7'); }
// Antworten der Quellen auf ein gemeinsames Format: hex, cs (Rufzeichen), reg, type, desc, cat, lat, lon, alt (ft, barometrisch), gnd, gs (kt), trk (Grad), vr (ft/min), at (Zeit der Position)
function airNorm($src, $j) { $out = []; $str = fn($x, $n = 40) => is_string($x) && trim($x) !== '' ? mb_substr(trim($x), 0, $n) : null; $num = fn($x) => is_int($x) || is_float($x);
  if ($src === 'opensky') { if (!array_key_exists('states', $j)) return null; $t0 = (int)($j['time'] ?? time());
    foreach ((array)$j['states'] as $s) { if (!is_array($s) || !$num($s[5] ?? null) || !$num($s[6] ?? null) || !is_string($s[0] ?? null)) continue;
      $out[] = ['hex' => strtolower($s[0]), 'cs' => $str($s[1] ?? null, 12), 'reg' => null, 'type' => null, 'desc' => null, 'cat' => ($s[17] ?? null) === 8 ? 'A7' : null, 'lat' => (float)$s[6], 'lon' => (float)$s[5],
                'alt' => $num($s[7] ?? null) ? (int)round($s[7] / 0.3048) : null, 'gnd' => !empty($s[8]), 'gs' => $num($s[9] ?? null) ? round($s[9] * 1.943844, 1) : null, 'trk' => $num($s[10] ?? null) ? (int)round($s[10]) : null,
                'vr' => $num($s[11] ?? null) ? (int)round($s[11] * 196.85) : null, 'at' => $num($s[3] ?? null) ? (int)$s[3] : $t0]; }
    return $out; }
  $ac = $j['ac'] ?? $j['aircraft'] ?? null; if (!is_array($ac)) return null;
  $now = $num($j['now'] ?? null) ? (float)$j['now'] : time(); if ($now > 1e11) $now /= 1000; // adsb.lol und v3: Millisekunden
  foreach ($ac as $a) { if (!is_array($a) || !$num($a['lat'] ?? null) || !$num($a['lon'] ?? null) || !is_string($a['hex'] ?? null)) continue;
    $alt = $a['alt_baro'] ?? null; $gnd = $alt === 'ground';
    $out[] = ['hex' => strtolower(ltrim($a['hex'], '~')), 'cs' => $str($a['flight'] ?? null, 12), 'reg' => $str($a['r'] ?? null, 12), 'type' => $str($a['t'] ?? null, 8), 'desc' => $str($a['desc'] ?? null), 'cat' => $str($a['category'] ?? null, 4),
              'lat' => (float)$a['lat'], 'lon' => (float)$a['lon'], 'alt' => $gnd ? 0 : ($num($alt) ? (int)$alt : ($num($a['alt_geom'] ?? null) ? (int)$a['alt_geom'] : null)), 'gnd' => $gnd,
              'gs' => $num($a['gs'] ?? null) ? round($a['gs'], 1) : null, 'trk' => $num($a['track'] ?? null) ? (int)round($a['track']) : ($num($a['true_heading'] ?? null) ? (int)round($a['true_heading']) : null),
              'vr' => $num($a['baro_rate'] ?? null) ? (int)$a['baro_rate'] : ($num($a['geom_rate'] ?? null) ? (int)$a['geom_rate'] : null), 'at' => (int)round($now - ($num($a['seen_pos'] ?? null) ? $a['seen_pos'] : ($num($a['seen'] ?? null) ? $a['seen'] : 0)))]; }
  return $out; }
function airGet($url) {
  if (!function_exists('curl_init')) { $r = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true, 'header' => "User-Agent: SwiftwaterRescue/0.1\r\n"]]));
    return [preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0] ?? '', $m) ? (int)$m[1] : 0, $r === false ? null : $r, $r === false ? 'Keine Antwort' : '']; }
  $c = curl_init($url); curl_setopt_array($c, CURL_CA + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_ENCODING => '', CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']);
  $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); $err = $r === false ? (curl_errno($c) === CURLE_OPERATION_TIMEDOUT ? 'Zeitüberschreitung' : curl_error($c)) : ''; 
  return [$code, $r === false ? null : $r, $err]; }
// Abruf je Quelle für die Anzeige in der Verwaltung (api/data/air/status.json); darf die Abfrage nie stören
function airStat($k, $ok, $ms, $err, $n) { if (!$ok) alog('warn', 'air', 'Quelle ohne Antwort: ' . (AIR_SOURCES[$k]['name'] ?? $k), ['err' => $err === null ? null : mb_substr((string)$err, 0, 200), 'ms' => (int)$ms]); try { $f = __DIR__ . '/data/air/status.json'; if (!is_dir(dirname($f))) @mkdir(dirname($f), 0775, true); $s = json_decode((string)@file_get_contents($f), true) ?: []; $x = $s[$k] ?? ['uses' => 0, 'fails' => 0];
  $x['uses']++; if ($ok) { $x['last_ok'] = time(); $x['ms'] = (int)$ms; $x['n'] = $n; } else { $x['fails']++; $x['last_fail'] = time(); $x['err'] = mb_substr((string)$err, 0, 150); }
  $s[$k] = $x; @file_put_contents("$f.tmp", json_encode($s)); @rename("$f.tmp", $f); } catch (Throwable $e) {} }
// erste Quelle mit gültiger Antwort für den Kreis (la, lo, rm Meter): [Quelle, Liste, abgedeckter Radius] oder null
function airFetch($srcs, $la, $lo, $rm) { $f = fn($x) => sprintf('%.4F', $x);
  $nm = (int)min(AIR_MAX_M / 1852, max(5, ceil($rm / 1852 / 5) * 5)); // Radius in Seemeilen, auf 5 aufgerundet (höchstens 250, Grenze der Dienste)
  foreach ($srcs as $k) { $S = AIR_SOURCES[$k];
    if ($k === 'opensky') { $d = $nm * 1852; $dla = $d / 111320; $dlo = $d / (111320 * max(.1, cos(deg2rad($la)))); $url = sprintf($S['url'], $f($la - $dla), $f($lo - $dlo), $f($la + $dla), $f($lo + $dlo)); }
    else $url = sprintf($S['url'], $f($la), $f($lo), $nm);
    $t = microtime(true); [$code, $body, $err] = airGet($url);
    $j = $code === 200 && $body !== null ? json_decode($body, true) : null; $list = is_array($j) ? airNorm($k, $j) : null;
    airStat($k, $list !== null, (microtime(true) - $t) * 1000, $err ?: ($code && $code !== 200 ? "HTTP $code" : ($code ? 'Ungültige Antwort' : 'Keine Antwort')), $list === null ? null : count($list));
    if ($list !== null) return [$k, $list, $nm * 1852]; }
  return null; }
// Relevanzzone: Kreise [lat, lon, Radius m, Art] um alle aktiven Positionen des Einsatzes. Um den PLS zusätzlich die Driftdistanz
// (Fliessgeschwindigkeit × Zeit seit dem PLS, höchstens 30 km wie das Gewässernetz), damit das ganze Suchgebiet abgedeckt ist.
function airZone($inc) { global $db, $now; $c = airCfg(); $R = $c['radius_km'] * 1000; $id = (int)$inc['id']; $z = []; $flow = $inc['flow_ms'] === null ? 0.0 : (float)$inc['flow_ms'] * max(0.5, 1 + flowAreaCfg($inc)['pct'] / 100); // mit dem Zuschlag des Suchgebiets
  $q = function ($sql) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); return $s->fetchAll(); };
  foreach (plsSources($inc, incRes($inc)) as $s) $z[] = [$s['lat'], $s['lon'], $R + min(30000, max(0, $flow * ($now - $s['at']))), 'pls'];
  foreach ($q("SELECT lat,lon FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL AND lat IS NOT NULL") as $p) $z[] = [(float)$p['lat'], (float)$p['lon'], $R, 'pos'];
  if (feature($inc, 'ext')) foreach (incExternals($id) as $e) $z[] = [$e['lat'], $e['lon'], $R, 'pos'];
  if (feature($inc, 'res')) foreach (incRescuees($id) as $r) if ($r['lat'] !== null && $r['rescued_at'] === null) $z[] = [$r['lat'], $r['lon'], $R, 'pos'];
  if (feature($inc, 'poi')) foreach ($q("SELECT pts FROM pois WHERE incident_id=? AND removed IS NULL") as $p) foreach (json_decode($p['pts'], true) ?: [] as $pt) if (is_array($pt) && count($pt) >= 2) $z[] = [(float)$pt[0], (float)$pt[1], $R, 'pos'];
  return $z; }
// Abfragekreise (Issue #107): Die Dienste liefern höchstens AIR_MAX_M um einen Punkt. Nahe Kreise der Zone werden zu einem zusammengefasst
// (umschliessender Kreis nicht grösser als beide zusammen), weit auseinanderliegende Gebiete einzeln abgefragt, höchstens AIR_MAX_Q Abfragen.
const AIR_MAX_Q = 6;
function airGroups($z) { $g = [];
  $join = function ($a, $b) { $d = hav($a[0], $a[1], $b[0], $b[1]); if ($d + $b[2] <= $a[2]) return $a; if ($d + $a[2] <= $b[2]) return $b;
    $t = (($d + $a[2] + $b[2]) / 2 - $a[2]) / $d; $la = $a[0] + ($b[0] - $a[0]) * $t; $lo = $a[1] + ($b[1] - $a[1]) * $t; // Mitte auf der Verbindungslinie
    return [$la, $lo, max(hav($la, $lo, $a[0], $a[1]) + $a[2], hav($la, $lo, $b[0], $b[1]) + $b[2])]; };
  foreach ($z as [$la, $lo, $r]) { foreach ($g as $x) if (hav($x[0], $x[1], $la, $lo) + $r <= $x[2]) continue 2; $g[] = [$la, $lo, $r]; } // gleiche bzw. enthaltene weglassen
  while (count($g) > 1) { $bi = $bj = $bm = null; $fi = $fj = $fm = null; $n = count($g);
    for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) { $m = $join($g[$i], $g[$j]);
      if ($fm === null || $m[2] < $fm[2]) [$fi, $fj, $fm] = [$i, $j, $m]; // kleinster gemeinsamer Kreis, falls es zu viele Abfragen wären
      if ($m[2] <= min(AIR_MAX_M, $g[$i][2] + $g[$j][2]) && ($bm === null || $m[2] < $bm[2])) [$bi, $bj, $bm] = [$i, $j, $m]; }
    if ($bm === null) { if ($n <= AIR_MAX_Q) break; [$bi, $bj, $bm] = [$fi, $fj, $fm]; }
    $g[$bi] = $bm; array_splice($g, $bj, 1); }
  return $g; }
function airInZone($a, $z) { foreach ($z as [$la, $lo, $r]) if (hav($la, $lo, $a['lat'], $a['lon']) <= $r) return true; return false; }
// sichtbar: Filter, Höhe, Alter und Relevanzzone
function airShow($a, $c, $z) { global $now; return airKind($a, $c) && ($a['gnd'] || $a['alt'] === null || $a['alt'] <= $c['max_alt_ft']) && $now - $a['at'] <= $c['max_age_s'] && airInZone($a, $z); }
// Lage für einen laufenden Einsatz: aus dem Cache (Datei je Einsatz, gültig cache_s und solange er die Zone abdeckt), sonst neu bei der ersten erreichbaren Quelle.
// Holt gerade ein anderer Request (Sperre belegt), gibt es ohne Warten den bisherigen Stand. Der Cache hält auch die Spuren (trail_min) und zeichnet fürs Replay auf.
function airServe($inc) { return airServeZ(airZone($inc), 'inc' . (int)$inc['id'], $inc, 'Noch kein Bezugspunkt: Helikopter erscheinen, sobald ein PLS oder Standorte bekannt sind.'); }
// Ohne Einsatz (Issue #130): Umkreis home_km um die aktiven permanenten festen Standorte (Bereiche: Schwerpunkt und Eckpunkte), 0 = aus; Cache api/data/air/home.json, keine Aufzeichnung
function airHomeZone() { $c = airCfg(); if (!$c['on'] || !$c['home_km']) return []; $R = $c['home_km'] * 1000; $z = [];
  foreach (placesOf(null) as $p) { if (!$p['active']) continue; foreach (array_merge([[$p['lat'], $p['lon']]], $p['pts'] ?: []) as $pt) $z[] = [(float)$pt[0], (float)$pt[1], $R, 'place', $p['name']]; }
  return $z; }
// Helikopter ohne Einsatz für alle Angemeldeten, solange die Einsatz-App sie überhaupt zeigt (app nicht off), eine Quelle an ist und es feste Standorte gibt
function airHomeOn() { $c = airCfg(); return $c['on'] && $c['home_km'] > 0 && $c['app'] !== 'off' && $c['src'] && airHomeZone(); }
// Lage für eine Zone: key = Name der Cache-Datei, inc = laufender Einsatz (Aufzeichnung fürs Replay) oder null; Distanz zum nächsten PLS (pls_m) bzw. festen Standort (near)
function airServeZ($z, $key, $inc, $info) { global $now, $db; $c = airCfg(); $id = $inc ? (int)$inc['id'] : 0;
  $base = ['air' => [], 'radius_km' => $inc ? $c['radius_km'] : $c['home_km'], 'now' => $now];
  if (!$c['src']) return $base + ['err' => 'Keine Datenquelle eingeschaltet (Verwaltung → Helikopter)'];
  if (!$z) return $base + ['info' => $info];
  $qs = airGroups($z);
  $dir = __DIR__ . '/data/air'; if (!is_dir($dir)) @mkdir($dir, 0775, true); $file = "$dir/$key.json";
  $read = function () use ($file) { clearstatcache(true, $file); $d = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null; return is_array($d) ? $d : null; };
  // gültig, solange jeder Abfragekreis in einem abgefragten liegt (cov); grösser als die Grenze der Dienste: deckt der Cache das Abfragbare ab, gilt er
  $ok = fn($d) => $d && isset($d['at'], $d['cov']) && $now - (int)$d['at'] < $c['cache_s'] && !array_filter($qs, function ($q) use ($d) { foreach ($d['cov'] as $v) if (hav($v[0], $v[1], $q[0], $q[1]) + min($q[2], AIR_MAX_M * .9) <= $v[2]) return false; return true; });
  $wait = fn($d) => $d && !empty($d['fail_at']) && $now - (int)$d['fail_at'] < AIR_BACKOFF_S;
  $d = $read();
  if (!$ok($d) && !$wait($d) && ($lk = @fopen("$file.lock", 'c')) && flock($lk, LOCK_EX | LOCK_NB)) {
    $d = $read();
    if (!$ok($d) && !$wait($d)) { set_time_limit(60);
      // je Abfragekreis etwas grösser, damit kleine Verschiebungen der Zone den Cache nicht ungültig machen; Abstand ≥ 1 s (Limit von adsb.fi)
      $all = []; $cov = []; $k = null; $miss = 0; $t0 = 0;
      foreach ($qs as [$la, $lo, $rm]) { if ($t0 && ($w = 1.05 - (microtime(true) - $t0)) > 0) usleep((int)($w * 1e6)); $t0 = microtime(true);
        $r = airFetch($c['src'], $la, $lo, $rm * 1.1); if (!$r) { $miss++; continue; }
        $k = $k ?? $r[0]; $cov[] = [$la, $lo, $r[2]]; foreach ($r[1] as $a) if (!isset($all[$a['hex']]) || $a['at'] > $all[$a['hex']]['at']) $all[$a['hex']] = $a; }
      if ($k !== null) { $list = array_values($all); $hist = $d['hist'] ?? []; $keep = max(120, $c['trail_min'] * 60); $ac = [];
        $rec = $inc && (int)$inc['record'] === 1 && $c['replay'] && feature($inc, 'rec');
        $ins = $rec ? $db->prepare("INSERT INTO air_track(incident_id,hex,ts,lat,lon,alt,trk,cs,reg,type,cat) VALUES(?,?,?,?,?,?,?,?,?,?,?)") : null;
        foreach ($list as $a) { if (!airKind($a, $c) || !preg_match('/^[0-9a-f]{6}$/', $a['hex'])) continue; $ac[$a['hex']] = $a;
          $h = $hist[$a['hex']] ?? []; $last = $h ? end($h) : null;
          if (!$last || $a['at'] > $last[0]) { $h[] = [$a['at'], round($a['lat'], 6), round($a['lon'], 6), $a['alt']]; $hist[$a['hex']] = $h;
            if ($ins && airShow($a, $c, $z) && (!$last || $a['at'] - ($d['rec'][$a['hex']] ?? 0) >= AIR_REPLAY_S)) { $ins->execute([$id, $a['hex'], $a['at'], $a['lat'], $a['lon'], $a['gnd'] ? 0 : $a['alt'], $a['trk'], $a['cs'], $a['reg'], $a['type'], $a['cat']]); $d['rec'][$a['hex']] = $a['at']; } } }
        foreach ($hist as $hx => $h) { $h = array_values(array_filter($h, fn($p) => $now - $p[0] <= $keep)); if ($h) $hist[$hx] = $h; else unset($hist[$hx], $d['rec'][$hx]); }
        $d = ['at' => $now, 'cov' => $cov, 'src' => $k, 'ac' => array_values($ac), 'hist' => $hist, 'rec' => $d['rec'] ?? []];
        if ($miss) { $d['fail_at'] = $now; $d['part'] = 1; } // nicht alle Gebiete erhalten: Pause wie bei einem Fehlschlag, Daten der übrigen bleiben
      } else { $d = $d ?: ['ac' => [], 'hist' => []]; $d['fail_at'] = $now; unset($d['part']); } // alle Quellen fehlgeschlagen: bisherige Daten behalten, Pause AIR_BACKOFF_S
      if (file_put_contents("$file.tmp", json_encode($d)) !== false) rename("$file.tmp", $file); }
    flock($lk, LOCK_UN); }
  if (!$d) return $base + ['info' => 'Luftlage wird geladen …'];
  $pls = array_values(array_filter($z, fn($x) => $x[3] === 'pls')); $pl = array_values(array_filter($z, fn($x) => $x[3] === 'place')); $out = [];
  foreach ($d['ac'] ?? [] as $a) { if (!airShow($a, $c, $z)) continue;
    $dist = null; foreach ($pls as [$pa, $po]) { $x = hav($pa, $po, $a['lat'], $a['lon']); $dist = $dist === null ? $x : min($dist, $x); }
    $near = null; foreach ($pl as $p) { $x = hav($p[0], $p[1], $a['lat'], $a['lon']); if (!$near || $x < $near['m']) $near = ['n' => $p[4], 'm' => (int)round($x)]; }
    $tr = $c['trail_min'] ? array_values(array_filter($d['hist'][$a['hex']] ?? [], fn($p) => $now - $p[0] <= $c['trail_min'] * 60)) : [];
    $out[] = $a + ['rescue' => airRescue($a, $c), 'pls_m' => $dist === null ? null : (int)round($dist), 'near' => $near, 'trail' => $tr]; }
  usort($out, fn($x, $y) => [$x['rescue'] === null, $x['pls_m'] ?? $x['near']['m'] ?? PHP_INT_MAX] <=> [$y['rescue'] === null, $y['pls_m'] ?? $y['near']['m'] ?? PHP_INT_MAX]); // Rettungshelikopter zuerst, dann nach Distanz
  $S = AIR_SOURCES[$d['src'] ?? ''] ?? null;
  return ['air' => $out, 'at' => isset($d['at']) ? (int)$d['at'] : null, 'src' => $S ? ['name' => $S['name'], 'site' => $S['site']] : null, 'err' => !empty($d['fail_at']) && $now - (int)$d['fail_at'] < 60 ? (empty($d['part']) ? 'Keine Datenquelle erreichbar, neuer Versuch folgt' : 'Nicht für alle Einsatzgebiete erreichbar, neuer Versuch folgt') : null, 'radius_km' => $base['radius_km'], 'now' => $now]; }
// Helikopter für diesen Einsatz an? Hauptschalter (on) und Schalter je Einsatz (incidents.air, beim Start gesetzt; NULL = Vorauswahl des Einsatztyps)
function airDef($kid) { $c = airCfg(); return $c['on'] ? (int)(kinds()[(int)$kid]['air'] ?? 0) : 0; }
function airInc($inc) { $c = airCfg(); if (!$c['on']) return false; $v = $inc['air'] ?? null; return $v === null || $v === '' ? (bool)airDef($inc['kind_id'] ?? 0) : (bool)(int)$v; }
// Wer sieht die Helikopter in der Einsatz-App (Einstellung app)
function airAllowed($inc) { $a = airCfg()['app']; if (!airInc($inc) || $a === 'off') return false; if ($a === 'all') return true;
  if (canManage($inc)) return true; return $a === 'part' && isActivePart((int)$inc['id']); }
// Replay: aufgezeichnete Luftfahrzeuge je Transponder-Adresse, Punkte [0, ts, lat, lon, alt, trk] (Zeit an Stelle 1 wie bei track)
function airReplay($id) { global $db; $c = airCfg(); if (!$c['replay']) return [];
  $s = $db->prepare("SELECT hex,ts,lat,lon,alt,trk,cs,reg,type,cat FROM air_track WHERE incident_id=? ORDER BY hex,ts,id"); $s->execute([$id]); $o = [];
  foreach ($s->fetchAll() as $r) { $h = $r['hex'];
    if (!isset($o[$h])) { $a = ['hex' => $h, 'cs' => $r['cs'], 'reg' => $r['reg'], 'type' => $r['type'], 'cat' => $r['cat']]; $o[$h] = $a + ['rescue' => airRescue($a, $c), 'pts' => []]; }
    foreach (['cs', 'reg', 'type'] as $k) if ($r[$k] !== null) $o[$h][$k] = $r[$k];
    $o[$h]['pts'][] = [0, (int)$r['ts'], (float)$r['lat'], (float)$r['lon'], $r['alt'] === null ? null : (int)$r['alt'], $r['trk'] === null ? null : (int)$r['trk']]; }
  return array_values($o); }

/* ---------- Pegel und Abfluss (Issue #125) ---------- */
// Messstationen und aktuelle Werte der Hydrologie des BAFU direkt von hydrodaten.admin.ch (offene Daten, Quellenangabe «BAFU»), immer über den Server mit Datei-Cache
// in api/data/hydro/bafu.json: Stationen und Messwerte aller Stationen in einem Abruf alle HYDRO_TTL (hydroBafu, hydroLocs, hydroLatest). Funktion «hydro» je Einsatztyp.
// Einsatz: zu Beginn (sobald ein PLS bekannt ist, Auslöser im Polling) und am Ende die Werte der nächsten Stationen um die PLS ins Log und in inc_hydro (hydroLog).
// Persönliche Stationen: users.hydro (JSON-Liste der Stations-IDs), im Menü der Einsatz-App und auf der Karte. Steht vor legal.
const HYDRO_API = 'https://api.existenz.ch/apiv1/hydro/'; // Schnittstelle (Quelle «api»)
const HYDRO_Q = 'app=swiftwater.rescue&version=0.1';
const HYDRO_WEB = 'https://www.hydrodaten.admin.ch/web-hydro-maps/'; // GeoJSON der Karte auf hydrodaten.admin.ch (Quelle «web»)
// Quellen in der Reihenfolge des Vorrangs, Angaben für Verwaltung und legal.html
const HYDRO_SOURCES = [
  'api' => ['name' => 'api.existenz.ch (Schnittstelle)', 'site' => 'https://api.existenz.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»',
            'note' => 'Gratis, ohne Schlüssel, privat betrieben (Existenz.ch), stellt die Daten des BAFU als Schnittstelle bereit: Abfluss, Pegel, Wassertemperatur, ohne Gefahrenstufe. Kein Anspruch auf Verfügbarkeit. Hat Vorrang.'],
  'web' => ['name' => 'hydrodaten.admin.ch (Webseite des BAFU)', 'site' => 'https://www.hydrodaten.admin.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»',
            'note' => 'Daten der Karte auf der Webseite des BAFU (keine dokumentierte Schnittstelle, der Aufbau kann sich ohne Ankündigung ändern), mit Gefahrenstufe und Einordnung. Ergänzt die Schnittstelle und springt ein, wenn sie nicht antwortet.'],
  // Quellen für die Fliessgeschwindigkeit (Issue #254, flow.php), nicht Teil des Abrufs der Messwerte
  'bafu' => ['name' => 'BAFU-Datenplattform (data.bafu.admin.ch)', 'site' => 'https://data.bafu.admin.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»', 'flow' => 1,
            'note' => 'Dokumentierte Schnittstelle des BAFU: Stundenwerte für die Kennlinien, Querprofile, Längenprofile und Bauwerke der Flussvermessung. Höchstens 500 Abfragen in 5 Minuten; die Kennlinien werden nachts neu berechnet.'],
  'fc' => ['name' => 'BAFU-Hochwasservorhersage (hydrodaten.admin.ch)', 'site' => 'https://www.hydrodaten.admin.ch', 'lic' => 'Offene Daten des BAFU, Quellenangabe «BAFU»', 'flow' => 1,
            'note' => 'Abflussvorhersage für rund 50 Stationen an grösseren Flüssen, bis 5 Tage, mit Spannweite (Median, Min./Max.). Ausgegeben mehrmals täglich, ohne Gewähr.'],
];
const HYDRO_OLD = 86400; // ältere Messwerte gelten als nicht aktuell
const HYDRO_TTL = 300; // Messwerte zwischenspeichern (BAFU misst alle 10 Minuten)
const HYDRO_MAX = 20;  // persönliche Messstationen je Person
const HYDRO_NUM = ['radius_km' => [15, 1, 100], 'n' => [3, 1, 10]]; // [Standard, Minimum, Maximum]: Umkreis um jeden PLS, Stationen je PLS
const HYDRO_DEFAULT = ['radius_km' => 15, 'n' => 3, 'lakes' => 0, 'src' => ['api' => 1, 'web' => 1, 'bafu' => 1, 'fc' => 1]];
const HYDRO_ID = '/^[A-Za-z0-9_-]{1,12}$/';
function hydroCfg() { $v = json_decode(setting('hydro', ''), true); $v = is_array($v) ? $v : []; $c = HYDRO_DEFAULT;
  foreach (HYDRO_NUM as $k => [$d, $lo, $hi]) if (is_numeric($v[$k] ?? null)) $c[$k] = (int)min(max((float)$v[$k], $lo), $hi);
  if (isset($v['lakes'])) $c['lakes'] = $v['lakes'] ? 1 : 0;
  foreach (HYDRO_SOURCES as $k => $x) if (isset($v['src'][$k])) $c['src'][$k] = $v['src'][$k] ? 1 : 0;
  return $c; }
function hydroIn($v) { if (!is_array($v)) fail('Ungültige Einstellung'); $o = [];
  foreach (HYDRO_NUM as $k => [$d, $lo, $hi]) { if (!is_numeric($v[$k] ?? null) || $v[$k] < $lo || $v[$k] > $hi) fail("Wert ausserhalb des Bereichs ($lo–$hi)"); $o[$k] = (int)$v[$k]; }
  $o['lakes'] = empty($v['lakes']) ? 0 : 1; $o['src'] = [];
  foreach (HYDRO_SOURCES as $k => $x) $o['src'][$k] = isset($v['src'][$k]) ? (empty($v['src'][$k]) ? 0 : 1) : hydroCfg()['src'][$k];
  return $o; }
// Datei-Cache mit Sperre: gültig ttl Sekunden, sonst neu holen (fetch liefert Daten oder null); bei Fehlschlag die bisherigen Daten und eine Minute Pause
function hydroFile($name, $ttl, $fetch) { $dir = __DIR__ . '/data/hydro'; if (!is_dir($dir)) @mkdir($dir, 0775, true); $f = "$dir/$name.json";
  $rd = function () use ($f) { clearstatcache(true, $f); $d = is_file($f) ? json_decode((string)@file_get_contents($f), true) : null; return is_array($d) ? $d : null; };
  $fresh = fn($d) => $d && (time() - (int)($d['at'] ?? 0) < $ttl || time() - (int)($d['fail_at'] ?? 0) < 60);
  $d = $rd(); if ($fresh($d)) return $d;
  $lk = @fopen("$f.lock", 'c'); if ($lk) flock($lk, LOCK_EX);
  $d = $rd();
  if (!$fresh($d)) { $t = microtime(true); $n = $fetch();
    $d = $n !== null ? ['at' => time(), 'data' => $n, 'ms' => (int)((microtime(true) - $t) * 1000)] : ($d ?: ['at' => 0, 'data' => null]) + ['fail_at' => time()];
    if ($n === null) $d['fail_at'] = time();
    if (file_put_contents("$f.tmp", json_encode($d, JSON_UNESCAPED_UNICODE)) !== false) rename("$f.tmp", $f); }
  if ($lk) flock($lk, LOCK_UN);
  return $d; }
// Quellen (Feedback zu #125), je in der Verwaltung schaltbar: «api» = Schnittstelle api.existenz.ch (Vorrang), «web» = Daten der Karte auf hydrodaten.admin.ch.
// Ein Abruf alle HYDRO_TTL: zuerst die API; die Webseite ergänzt, was der API fehlt (Gefahrenstufe, Einordnung, Stationen), und springt ganz ein, wenn die API nicht antwortet.
// Werte der API gehen immer vor. Bei Fehlschlag aller Quellen gelten die bisherigen Daten. Stand je Quelle in api/data/hydro/status.json (hydroStat).
function hydroBafu() { return hydroFile('bafu', HYDRO_TTL, function () { $on = hydroCfg()['src']; $locs = []; $vals = []; $ok = false;
    foreach (array_keys(HYDRO_SOURCES) as $k) { if (empty($on[$k]) || !empty(HYDRO_SOURCES[$k]['flow'])) continue; $r = hydroSrc($k); if (!$r) continue; $ok = true;
      foreach ($r['locs'] as $i => $s) $locs[$i] ??= $s;
      foreach ($r['vals'] as $i => $v) $vals[$i] = ($vals[$i] ?? []) + $v; } // vorhandene Werte (aus der API) bleiben
    return $ok && $locs ? ['locs' => $locs, 'vals' => $vals] : null; }); }
// eine Quelle abfragen und den Stand festhalten: ['locs' => …, 'vals' => …] oder null
function hydroSrc($k) { $t = microtime(true); $err = null;
  try { $r = ['api' => 'hydroApi', 'web' => 'hydroWeb', 'bafu' => 'flowSrcBafu', 'fc' => 'flowSrcFc'][$k](); } catch (Throwable $e) { $r = null; $err = $e->getMessage(); }
  if (!$r && !$err) $err = 'keine gültige Antwort';
  if (!$r) alog('warn', 'hydro', 'Quelle ohne Antwort: ' . (HYDRO_SOURCES[$k]['name'] ?? $k), ['err' => mb_substr((string)$err, 0, 200)]); // Applikationslog (Issue #139)
  hydroStat($k, ['ok' => $r ? 1 : 0, 'ms' => (int)((microtime(true) - $t) * 1000), 'err' => $err, 'stations' => $r ? count($r['locs']) : 0, 'values' => $r ? count($r['vals']) : 0]);
  return $r; }
function hydroStat($k = null, $v = null) { $f = __DIR__ . '/data/hydro/status.json'; $d = json_decode((string)@file_get_contents($f), true) ?: [];
  if ($k === null) return $d; $v['at'] = time(); $v['ok_at'] = $v['ok'] ? time() : ($d[$k]['ok_at'] ?? null); $d[$k] = $v;
  @file_put_contents($f, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX); return $d; }
// API: Stationsliste 7 Tage zwischengespeichert, Messwerte aller Stationen in einer Abfrage
function hydroApi() {
  $d = hydroFile('api_locs', 7 * 86400, function () {
    $j = json_decode((string)http_get(HYDRO_API . 'locations?' . HYDRO_Q), true); if (!is_array($j['payload'] ?? null)) return null; $o = [];
    foreach ($j['payload'] as $k => $e) { $x = $e['details'] ?? null; if (!is_array($x) || !is_numeric($x['lat'] ?? null) || !is_numeric($x['lon'] ?? null)) continue;
      $id = (string)($x['id'] ?? $k); if (!preg_match(HYDRO_ID, $id)) continue;
      $o[$id] = ['id' => $id, 'name' => mb_substr((string)($x['name'] ?? $id), 0, 80), 'water' => mb_substr((string)($x['water-body-name'] ?? ''), 0, 80), 'type' => ($x['water-body-type'] ?? '') === 'lake' ? 'lake' : 'river', 'lat' => (float)$x['lat'], 'lon' => (float)$x['lon']]; }
    return $o ?: null; });
  $locs = is_array($d['data'] ?? null) ? $d['data'] : []; if (!$locs) return null;
  $j = json_decode((string)http_get(HYDRO_API . 'latest?' . HYDRO_Q), true); if (!is_array($j['payload'] ?? null)) return null; $o = []; $old = time() - HYDRO_OLD;
  foreach ($j['payload'] as $r) { $l = (string)($r['loc'] ?? ''); $p = (string)($r['par'] ?? ''); if ($l === '' || !is_numeric($r['val'] ?? null) || !is_numeric($r['timestamp'] ?? null) || $r['timestamp'] < $old) continue;
    $k = ['flow' => 'flow', 'flow_ls' => 'flow', 'height' => 'height', 'height_abs' => 'level', 'temperature' => 'temp'][$p] ?? null; if (!$k) continue;
    $v = (float)$r['val']; if ($p === 'flow_ls') { if (isset($o[$l]['flow'])) continue; $v /= 1000; }
    $o[$l][$k] = round($v, 4); $o[$l]['at'] = max((int)($o[$l]['at'] ?? 0), (int)$r['timestamp']); }
  return ['locs' => $locs, 'vals' => $o]; }
// Webseite: GeoJSON der Karte auf hydrodaten.admin.ch (LV95), Abfluss/Pegel mit Schwellen der Gefahrenstufen und Einordnung, dazu die Wassertemperatur
function hydroWeb() { $locs = []; $vals = [];
    $num = fn($x) => is_string($x) && preg_match('/^\s*(-?\d+(?:\.\d+)?)/', $x, $m) ? (float)$m[1] : (is_numeric($x) ? (float)$x : null);
    $ts = fn($x) => is_string($x) && ($t = strtotime($x)) ? $t : null; $old = time() - HYDRO_OLD;
    foreach (['pq', 'temperature'] as $n) { $j = json_decode((string)http_get(HYDRO_WEB . "hydro_sensor_$n.geojson"), true); if (!is_array($j['features'] ?? null)) return null;
      $leg = $j['meta']['de']['legend'] ?? [];
      foreach ($j['features'] as $f) { $p = $f['properties'] ?? []; $id = (string)($p['key'] ?? ''); $c = $f['geometry']['coordinates'] ?? null;
        if (!preg_match(HYDRO_ID, $id) || !is_array($c) || !is_numeric($c[0] ?? null) || !is_numeric($c[1] ?? null)) continue;
        if (!isset($locs[$id])) { [$la, $lo] = lv95ll((float)$c[0], (float)$c[1]); $w = trim((string)($p['hydro_body_name'] ?? '')); $lb = trim((string)($p['label'] ?? $p['name'] ?? $id));
          $nm = $w !== '' && str_starts_with($lb, "$w - ") ? substr($lb, strlen($w) + 3) : $lb;
          $locs[$id] = ['id' => $id, 'name' => mb_substr($nm, 0, 80), 'water' => mb_substr($w, 0, 80), 'type' => ($p['kind'] ?? '') === 'lake' || str_starts_with((string)($p['icon'] ?? ''), 'lake') ? 'lake' : 'river', 'lat' => round($la, 6), 'lon' => round($lo, 6)]; }
        if (!empty($p['failure_text'])) continue; $v = &$vals[$id]; $v = (array)$v;
        $put = function ($k, $x, $t) use (&$v, $old) { if ($x === null || !$t || $t < $old) return; $v[$k] = round($x, 4); $v['at'] = max((int)($v['at'] ?? 0), $t); };
        if ($n === 'temperature') { $put('temp', $num($p['last_value'] ?? null), $ts($p['last_measured_at'] ?? null)); unset($v); continue; }
        $q = $num($p['sensor_discharge_last_value'] ?? null); $qu = (string)($p['sensor_discharge_last_value'] ?? '');
        if ($q !== null && str_ends_with($qu, 'l/s')) $q /= 1000; $put('flow', $q, $ts($p['sensor_discharge_measured_at'] ?? null));
        $h = $num($p['sensor_waterlevel_last_value'] ?? null); $hu = (string)($p['sensor_waterlevel_last_value'] ?? '');
        $put(str_contains($hu, 'ü.M') ? 'height' : 'level', $h, $ts($p['sensor_waterlevel_measured_at'] ?? null));
        // Gefahrenstufe 1–5 aus den Schwellen wl_1 … wl_4 (gleiche Grösse wie der Hauptwert), Einordnung des BAFU (sehr tief … sehr hoch)
        $mv = ($p['metric'] ?? '') === 'masl' ? ($v['height'] ?? null) : ($v['flow'] ?? null);
        if ($mv !== null) { $g = 1; $ok = false; $wl = []; foreach ([1, 2, 3, 4] as $i) { $w = $num($p["wl_$i"] ?? null); if ($w === null) continue; $ok = true; if (str_ends_with((string)$p["wl_$i"], 'l/s')) $w /= 1000; if ($mv >= $w) $g = $i + 1; $wl[$i - 1] = round($w, 3); } if ($ok) $v['danger'] = $g; if ($ok && ($p['metric'] ?? '') !== 'masl') $v['wl'] = array_replace([null, null, null, null], $wl); }
        if (isset($v['at']) && preg_match('/level_(\d)$/', (string)($p['icon'] ?? ''), $m) && isset($leg["level_$m[1]"])) $v['cls'] = mb_substr((string)$leg["level_$m[1]"], 0, 30);
        if (!$v) unset($vals[$id]); unset($v); } }
    return $locs ? ['locs' => $locs, 'vals' => $vals] : null; }
// Messstationen: {id: {id, name, water, type (river|lake), lat, lon}}
function hydroLocs() { $d = hydroBafu(); return is_array($d['data']['locs'] ?? null) ? $d['data']['locs'] : []; }
// aktuelle Werte je Station: flow (m³/s), height (Pegel m ü. M.), level (Pegel in m über dem Nullpunkt), temp (°C), danger (Gefahrenstufe 1–5), cls (Einordnung), at (Messzeit)
function hydroLatest() { $d = hydroBafu(); return [is_array($d['data']['vals'] ?? null) ? $d['data']['vals'] : [], $d]; }
// LV95 → WGS84 (Näherungsformeln von swisstopo, ca. 1 m)
function lv95ll($e, $n) { $y = ($e - 2600000) / 1e6; $x = ($n - 1200000) / 1e6;
  $lo = 2.6779094 + 4.728982 * $y + 0.791484 * $y * $x + 0.1306 * $y * $x * $x - 0.0436 * $y ** 3;
  $la = 16.9023892 + 3.238272 * $x - 0.270978 * $y * $y - 0.002528 * $x * $x - 0.0447 * $y * $y * $x - 0.0140 * $x ** 3;
  return [$la * 100 / 36, $lo * 100 / 36]; }
function hydroRow($s, $L) { $v = $L[$s['id']] ?? []; return $s + ['flow' => $v['flow'] ?? null, 'height' => $v['height'] ?? null, 'level' => $v['level'] ?? null, 'temp' => $v['temp'] ?? null, 'danger' => $v['danger'] ?? null, 'cls' => $v['cls'] ?? null, 'at' => $v['at'] ?? null]; }
function hydroName($r) { return ($r['water'] !== '' ? $r['water'] . ', ' : '') . $r['name']; }
function hydroNum($x, $d) { return number_format($x, $d, '.', '’'); }
function hydroText($r) { $p = [];
  if ($r['flow'] !== null) $p[] = 'Abfluss ' . hydroNum($r['flow'], $r['flow'] < 1 ? 3 : ($r['flow'] < 10 ? 2 : 1)) . ' m³/s';
  if ($r['height'] !== null) $p[] = 'Pegel ' . hydroNum($r['height'], 2) . ' m ü. M.';
  if ($r['level'] !== null) $p[] = 'Pegel ' . hydroNum($r['level'], 2) . ' m';
  if ($r['temp'] !== null) $p[] = 'Wassertemperatur ' . hydroNum($r['temp'], 1) . ' °C';
  if (($r['danger'] ?? null) !== null) $p[] = 'Gefahrenstufe ' . $r['danger'];
  if (!empty($r['cls'])) $p[] = (($r['type'] ?? '') === 'lake' ? 'Wasserstand ' : 'Abfluss ') . mb_strtolower($r['cls']);
  return $p ? implode(', ', $p) . ($r['at'] ? ', Messung ' . hm($r['at']) : '') : 'keine aktuellen Messwerte'; }
// Bezugspunkte des Einsatzes: PLS des Einsatzes und aller Rettlinge (auch gefundene: auch dort war das Wasser relevant)
function hydroRefs($inc) { $o = []; if ($inc['lat'] !== null) $o[] = [(float)$inc['lat'], (float)$inc['lon']];
  if (feature($inc, 'res')) foreach (incRescuees((int)$inc['id']) as $r) if ($r['pls_lat'] !== null) $o[] = [(float)$r['pls_lat'], (float)$r['pls_lon']];
  return $o; }
// je Bezugspunkt die n nächsten Stationen mit Messwerten im Umkreis (Seen nur mit lakes): {id: Station + dist}
function hydroNear($refs, $c, $L) { $sel = []; $locs = hydroLocs();
  foreach ($refs as [$la, $lo]) { $cand = [];
    foreach ($locs as $s) { if (($s['type'] === 'lake' && !$c['lakes']) || empty($L[$s['id']])) continue; $d = hav($la, $lo, $s['lat'], $s['lon']); if ($d <= $c['radius_km'] * 1000) $cand[] = $s + ['dist' => (int)round($d)]; }
    usort($cand, fn($a, $b) => $a['dist'] <=> $b['dist']);
    foreach (array_slice($cand, 0, $c['n']) as $s) if (!isset($sel[$s['id']]) || $s['dist'] < $sel[$s['id']]['dist']) $sel[$s['id']] = $s; }
  uasort($sel, fn($a, $b) => $a['dist'] <=> $b['dist']); return $sel; }
// Werte ins Log und in inc_hydro (phase start|end); false = BAFU nicht erreichbar (zu Beginn erneut versuchen)
function hydroLog($id, $phase) { global $db, $now;
  $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)$id]); $inc = $s->fetch(); $s->closeCursor(); if (!$inc || !feature($inc, 'hydro')) return true;
  $c = hydroCfg(); $refs = hydroRefs($inc); $W = $phase === 'start' ? 'zu Beginn' : 'am Einsatzende';
  [$L] = hydroLatest(); $locs = hydroLocs();
  if (!$L || !$locs) { if ($phase === 'end') logev($id, null, 'hydro', "Pegel und Abfluss $W: Messwerte des BAFU nicht abrufbar"); return false; }
  $sel = hydroNear($refs, $c, $L);
  if ($phase === 'end') { // dieselben Stationen wie zu Beginn, dazu die nächsten um die PLS am Ende
    $q = $db->prepare("SELECT DISTINCT station FROM inc_hydro WHERE incident_id=? AND phase='start'"); $q->execute([(int)$id]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $sid) if (!isset($sel[$sid]) && isset($locs[$sid])) { $d = null; foreach ($refs as [$la, $lo]) { $x = hav($la, $lo, $locs[$sid]['lat'], $locs[$sid]['lon']); $d = $d === null ? $x : min($d, $x); } $sel[$sid] = $locs[$sid] + ['dist' => $d === null ? null : (int)round($d)]; } }
  if (!$sel) { if ($refs) logev($id, null, 'hydro', "Pegel und Abfluss $W: keine Messstation des BAFU im Umkreis von {$c['radius_km']} km um den PLS"); return true; }
  $ins = $db->prepare("INSERT INTO inc_hydro(incident_id,phase,ts,station,name,water,lat,lon,dist,flow,height,level,temp,danger,at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
  foreach ($sel as $st) { $r = hydroRow($st, $L);
    $ins->execute([(int)$id, $phase, $now, $r['id'], $r['name'], $r['water'], $r['lat'], $r['lon'], $r['dist'], $r['flow'], $r['height'], $r['level'], $r['temp'], $r['danger'], $r['at']]);
    logev($id, null, 'hydro', "Pegel und Abfluss $W – " . ($r['water'] !== '' ? $r['water'] . ', ' : '') . $r['name'] . ($r['dist'] !== null ? ' (' . hydroNum($r['dist'] / 1000, 1) . ' km vom PLS)' : '') . ': ' . hydroText($r)); }
  return true; }
// erfasste Werte eines Einsatzes für incident/state und die Verwaltung
function hydroInc($id) { global $db; $s = $db->prepare("SELECT phase,ts,station,name,water,lat,lon,dist,flow,height,level,temp,danger,at FROM inc_hydro WHERE incident_id=? ORDER BY id"); $s->execute([(int)$id]);
  return array_map(fn($r) => floats(ints($r, ['ts', 'dist', 'at', 'danger']), ['lat', 'lon']) + ['v' => array_map(fn($x) => $x === null ? null : (float)$x, ['flow' => $r['flow'], 'height' => $r['height'], 'level' => $r['level'], 'temp' => $r['temp']]) + ['danger' => $r['danger']]], $s->fetchAll()); }
function hydroOn() { return (bool)array_filter(featuresAll(), fn($f) => $f['hydro']); } // ohne Einsatz: für einen der Einsatztypen an

/* ---------- Gewässernetz aus PostGIS (Issue #131) ---------- */
// Hauptquelle fürs Gewässernetz (Suchgebiet, Flussdistanz), vor Overpass: eine eigene PostgreSQL-Datenbank mit PostGIS, gefüllt aus dem OSM-Auszug der Schweiz
// (Geofabrik, scripts/postgis/). Tabelle mit den Spalten id (OSM-Weg), waterway, name, geom (LineString, SRID 4326). Antwortet sie nicht, gilt der bisherige Ablauf
// (Cache, Overpass, Rückfall im Gerät). Einstellung postgis (JSON), Passwort getrennt in postgis_pass (nie an Geräte, leer = behalten). Statistik als «postgis» in overpass_stats.
const PG_DEFAULT = ['on' => 0, 'host' => '', 'port' => 5432, 'db' => '', 'user' => '', 'table' => 'sw_waterways', 'ftable' => 'sw_features', 'ssl' => 'prefer']; // ftable: Objekte am Gewässer (Issue #182)
const PG_SSL = ['prefer' => 'Verschlüsselt, wenn der Server es anbietet', 'require' => 'Nur verschlüsselt', 'disable' => 'Unverschlüsselt (nur im eigenen Netz)'];
const PG_STAT = 'postgis'; // Schlüssel in overpass_stats
function pgCfg() { $v = json_decode(setting('postgis', ''), true); $v = is_array($v) ? $v : []; $c = PG_DEFAULT;
  foreach (['host', 'db', 'user', 'table', 'ftable'] as $k) if (is_string($v[$k] ?? null) && $v[$k] !== '') $c[$k] = $v[$k];
  if (is_numeric($v['port'] ?? null)) $c['port'] = (int)$v['port']; if (isset(PG_SSL[$v['ssl'] ?? ''])) $c['ssl'] = $v['ssl']; $c['on'] = empty($v['on']) ? 0 : 1;
  return $c; }
function pgIn($v) { if (!is_array($v)) fail('Ungültige Einstellung'); $s = fn($k) => trim((string)($v[$k] ?? ''));
  $o = ['on' => empty($v['on']) ? 0 : 1, 'host' => $s('host'), 'port' => (int)($v['port'] ?? 5432), 'db' => $s('db'), 'user' => $s('user'), 'table' => $s('table') ?: PG_DEFAULT['table'], 'ftable' => $s('ftable') ?: PG_DEFAULT['ftable'], 'ssl' => (string)($v['ssl'] ?? 'prefer')];
  if ($o['host'] !== '' && !preg_match('/^[A-Za-z0-9.:\[\]-]{1,200}$/', $o['host'])) fail('Ungültiger Host');
  if ($o['port'] < 1 || $o['port'] > 65535) fail('Ungültiger Port');
  foreach (['db' => 'Datenbank', 'user' => 'Benutzer'] as $k => $n) if ($o[$k] !== '' && !preg_match('/^[A-Za-z0-9_.@-]{1,63}$/', $o[$k])) fail("Ungültiger Name: $n");
  foreach (['table', 'ftable'] as $k) if (!preg_match('/^[a-z_][a-z0-9_]{0,62}(\.[a-z_][a-z0-9_]{0,62})?$/', $o[$k])) fail('Ungültige Tabelle (Kleinbuchstaben, Ziffern, «_», optional mit Schema: schema.tabelle)');
  if (!isset(PG_SSL[$o['ssl']])) fail('Ungültige Verschlüsselung');
  if ($o['on'] && ($o['host'] === '' || $o['db'] === '' || $o['user'] === '')) fail('Zum Einschalten braucht es Host, Datenbank und Benutzer');
  return $o; }
function pgReady() { $c = pgCfg(); return $c['on'] && $c['host'] !== '' && $c['db'] !== '' && $c['user'] !== '' && extension_loaded('pdo_pgsql'); }
function pgConnect($c, $pass) { if (!extension_loaded('pdo_pgsql')) throw new RuntimeException('PHP-Erweiterung pdo_pgsql fehlt auf dem Server');
  $h = trim($c['host'], '[]'); $p = new PDO("pgsql:host=$h;port={$c['port']};dbname={$c['db']};sslmode={$c['ssl']};connect_timeout=5", $c['user'], $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5]);
  $p->exec("SET statement_timeout = 15000"); return $p; }
function pgTable($c, $k = 'table') { return implode('.', array_map(fn($x) => '"' . $x . '"', explode('.', $c[$k]))); }
// Wege wie bei Overpass (type, id, nodes, geometry, tags waterway/name). Die Knoten-IDs gelten nur innerhalb der Antwort: gleiche Koordinaten = gleicher Knoten,
// so verbinden sich die Wege an Zusammenflüssen und Gabelungen wie mit den OSM-Knoten (die Tabelle braucht keine Knotenliste). Teile von MultiLineStrings erhalten negative IDs.
function pgWays($p, $c, $area) { $t = pgTable($c);
  if ($area[0] === 'around') { [, $r, $la, $lo] = $area; $deg = $r / 111320 / max(.05, cos(deg2rad($la)));
    $s = $p->prepare("SELECT id, waterway, name, ST_AsGeoJSON(geom, 7) g FROM $t WHERE waterway IN ('river','stream','canal') AND geom && ST_Expand(ST_SetSRID(ST_MakePoint(?, ?), 4326), ?) AND ST_DWithin(geom::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?) LIMIT 50001");
    $s->execute([$lo, $la, $deg, $lo, $la, $r]); }
  else { [, $so, $w, $n, $e] = $area;
    $s = $p->prepare("SELECT id, waterway, name, ST_AsGeoJSON(geom, 7) g FROM $t WHERE waterway IN ('river','stream','canal') AND geom && ST_MakeEnvelope(?, ?, ?, ?, 4326) AND ST_Intersects(geom, ST_MakeEnvelope(?, ?, ?, ?, 4326)) LIMIT 50001");
    $s->execute([$w, $so, $e, $n, $w, $so, $e, $n]); }
  $rows = $s->fetchAll(); if (count($rows) > 50000) throw new RuntimeException('Zu viele Gewässer im Ausschnitt');
  return pgRows(array_map(fn($r) => ['id' => $r['id'], 'waterway' => $r['waterway'], 'name' => $r['name'], 'g' => json_decode((string)$r['g'], true)], $rows)); }
// Zeilen (id, waterway, name, g = GeoJSON-Geometrie) in Wege wie bei Overpass; gemeinsam für PostGIS und die PostGIS-API. Ohne ganzzahlige id negative IDs.
function pgRows($rows) { $nid = []; $out = []; $neg = 0;
  foreach ($rows as $r) { $g = is_array($r['g'] ?? null) ? $r['g'] : []; $ty = $g['type'] ?? ''; $wid = is_numeric($r['id'] ?? null) && (int)$r['id'] > 0 ? (int)$r['id'] : null;
    if (!preg_match('/^(river|stream|canal)$/', (string)($r['waterway'] ?? ''))) continue;
    foreach ($ty === 'LineString' ? [$g['coordinates'] ?? null] : ($ty === 'MultiLineString' ? (array)($g['coordinates'] ?? []) : []) as $i => $cs) { if (!is_array($cs) || count($cs) < 2) continue; $nodes = []; $geo = [];
      foreach ($cs as $pt) { if (!is_array($pt) || !is_numeric($pt[0] ?? null) || !is_numeric($pt[1] ?? null)) continue 2;
        $k = sprintf('%.7F,%.7F', $pt[1], $pt[0]); $nodes[] = $nid[$k] ??= count($nid) + 1; $geo[] = ['lat' => (float)$pt[1], 'lon' => (float)$pt[0]]; }
      $out[] = ['type' => 'way', 'id' => $i || $wid === null ? --$neg : $wid, 'nodes' => $nodes, 'geometry' => $geo, 'tags' => ['waterway' => (string)$r['waterway']] + (is_string($r['name'] ?? null) && $r['name'] !== '' ? ['name' => mb_substr($r['name'], 0, 200)] : [])]; } }
  return $out; }
// Antwort als JSON wie Overpass oder null (Fehler zählt in der Statistik)
function pgFetch($area) { $t = microtime(true);
  try { $c = pgCfg(); $j = json_encode(['elements' => pgWays(pgConnect($c, (string)setting('postgis_pass', '')), $c, $area)], JSON_UNESCAPED_UNICODE); opStat(PG_STAT, 'server', true, (microtime(true) - $t) * 1000); return $j; }
  catch (Throwable $e) { opStat(PG_STAT, 'server', false, (microtime(true) - $t) * 1000, pgErr($e)); return null; } }
function pgErr($e) { $m = preg_replace('/\s+/', ' ', $e->getMessage()); $m = preg_replace('/^SQLSTATE\[[^\]]*\]\s*(\[\d+\]\s*)?/', '', $m); return mb_substr($m, 0, 150) ?: 'Fehler'; }

/* ---------- Gewässernetz über die PostGIS-API (github.com/ELSSwift/PostGISApi) ---------- */
// REST/GeoJSON-Dienst vor einer PostGIS-Datenbank (z. B. als Docker-Container auf einem Raspberry Pi), für Hostings ohne pdo_pgsql wie cyon.
// Abfrage: POST {url}/api/v1/layers/{layer}/query mit bbox (bei around zusätzlich dwithin in Metern), Filter waterway in river/stream/canal, Eigenschaften waterway und name,
// Seiten über offset bis numberMatched (der Layer begrenzt je Antwort auf maxFeatures). Der Layer braucht die Eigenschaften waterway und name, als id den OSM-Weg.
// Einstellung pgapi (JSON), API-Key getrennt in pgapi_key (Header X-API-Key, nie an Geräte, leer = behalten; ohne Key nur bei öffentlichen Layern). Statistik als «pgapi».
const PGA_DEFAULT = ['on' => 0, 'url' => '', 'layer' => 'sw_waterways', 'flayer' => 'sw_features']; // flayer: Objekte am Gewässer (Issue #182)
const PGA_STAT = 'pgapi'; // Schlüssel in overpass_stats
function pgaCfg() { $v = json_decode(setting('pgapi', ''), true); $v = is_array($v) ? $v : []; $c = PGA_DEFAULT;
  foreach (['url', 'layer', 'flayer'] as $k) if (is_string($v[$k] ?? null) && $v[$k] !== '') $c[$k] = $v[$k];
  $c['on'] = empty($v['on']) ? 0 : 1; return $c; }
function pgaIn($v) { if (!is_array($v)) fail('Ungültige Einstellung');
  $o = ['on' => empty($v['on']) ? 0 : 1, 'url' => rtrim(trim((string)($v['url'] ?? '')), '/'), 'layer' => trim((string)($v['layer'] ?? '')) ?: PGA_DEFAULT['layer'], 'flayer' => trim((string)($v['flayer'] ?? '')) ?: PGA_DEFAULT['flayer']];
  if ($o['url'] !== '' && (!preg_match('~^https?://[^/?#@\s]{1,200}(/[^?#\s]{0,200})?$~i', $o['url']))) fail('Ungültige Adresse (http:// oder https://, ohne Parameter)');
  foreach (['layer', 'flayer'] as $k) if (!preg_match('/^[A-Za-z0-9_.-]{1,100}$/', $o[$k])) fail('Ungültiger Layer (Buchstaben, Ziffern, «_», «-», «.»)');
  if ($o['on'] && $o['url'] === '') fail('Zum Einschalten braucht es die Adresse');
  return $o; }
function pgaReady() { $c = pgaCfg(); return $c['on'] && $c['url'] !== '' && function_exists('curl_init'); }
// Eine Anfrage an die API, Antwort als Array; Fehler mit Titel/Detail der Problem-Antwort (RFC 7807) bzw. HTTP-Code
function pgaReq($c, $key, $path, $body = null) { if (!function_exists('curl_init')) throw new RuntimeException('PHP-Erweiterung curl fehlt auf dem Server');
  $h = ['Accept: application/json, application/geo+json']; if ($key !== '') $h[] = 'X-API-Key: ' . $key; if ($body !== null) $h[] = 'Content-Type: application/json';
  [$ne, $no] = netCheck($c['url'] . $path); if ($ne) throw new RuntimeException($ne);
  $ch = curl_init($c['url'] . $path); curl_setopt_array($ch, CURL_CA + $no + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => $h, CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']
    + ($body !== null ? [CURLOPT_POST => 1, CURLOPT_POSTFIELDS => json_encode($body)] : []));
  $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  if ($r === false) throw new RuntimeException(curl_errno($ch) === CURLE_OPERATION_TIMEDOUT ? 'Zeitüberschreitung' : (curl_error($ch) ?: 'Keine Antwort'));
  $j = json_decode((string)$r, true);
  if ($code !== 200) { $m = is_array($j) ? trim(($j['title'] ?? '') . (isset($j['detail']) ? ': ' . $j['detail'] : '')) : '';
    throw new RuntimeException("HTTP $code" . ($code === 401 ? ' (API-Key fehlt oder ist ungültig)' : ($code === 403 ? ' (keine Berechtigung für den Layer)' : ($code === 404 ? ' (Layer oder Adresse nicht gefunden)' : ''))) . ($m !== '' ? " – $m" : '')); }
  if (!is_array($j)) throw new RuntimeException('Ungültige Antwort (kein JSON)');
  return $j; }
function pgaWays($c, $key, $area) {
  $q = ['filters' => [['column' => 'waterway', 'op' => 'in', 'value' => 'river,stream,canal']], 'properties' => ['waterway', 'name'], 'srid' => 4326, 'precision' => 7, 'limit' => 50000];
  if ($area[0] === 'around') { [, $r, $la, $lo] = $area; $dy = $r / 111320; $dx = $dy / max(.05, cos(deg2rad($la)));
    $q['bbox'] = [$lo - $dx, $la - $dy, $lo + $dx, $la + $dy]; $q['spatial'] = ['geometry' => ['type' => 'Point', 'coordinates' => [$lo, $la]], 'srid' => 4326, 'relation' => 'dwithin', 'distance' => $r, 'geography' => true]; }
  else { [, $so, $w, $n, $e] = $area; $q['bbox'] = [$w, $so, $e, $n]; }
  $path = '/api/v1/layers/' . rawurlencode($c['layer']) . '/query'; $rows = []; $off = 0; $all = null;
  for ($pg = 0; $pg < 50; $pg++) { $j = pgaReq($c, $key, $path, $q + ['offset' => $off, 'count' => $all === null]);
    if (!is_array($j['features'] ?? null)) throw new RuntimeException('Ungültige Antwort (keine FeatureCollection)');
    if ($all === null) { $all = (int)($j['numberMatched'] ?? count($j['features'])); if ($all > 50000) throw new RuntimeException('Zu viele Gewässer im Ausschnitt'); }
    foreach ($j['features'] as $f) $rows[] = ['id' => $f['id'] ?? null, 'waterway' => $f['properties']['waterway'] ?? null, 'name' => $f['properties']['name'] ?? null, 'g' => $f['geometry'] ?? null];
    $off += count($j['features']); if (!$j['features'] || $off >= $all) break; }
  if ($off < $all) throw new RuntimeException("Unvollständige Antwort ($off von $all Gewässern)");
  return pgRows($rows); }
function pgaFetch($area) { $t = microtime(true);
  try { $j = json_encode(['elements' => pgaWays(pgaCfg(), (string)setting('pgapi_key', ''), $area)], JSON_UNESCAPED_UNICODE); opStat(PGA_STAT, 'server', true, (microtime(true) - $t) * 1000); return $j; }
  catch (Throwable $e) { opStat(PGA_STAT, 'server', false, (microtime(true) - $t) * 1000, mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 150) ?: 'Fehler'); return null; } }

// Reihenfolge der Quellen fürs Gewässernetz: Einstellung water_order (JSON-Liste der Schlüssel aus WATER_SRC), fehlende in der Standardreihenfolge angehängt.
// Abgefragt werden nur eingerichtete (waterReady); der Rückfall im Gerät (Overpass direkt) kommt immer erst, wenn keine Quelle des Servers geantwortet hat.
const WATER_SRC = ['postgis' => 'PostGIS-Datenbank (direkt)', 'pgapi' => 'PostGIS-API', 'overpass' => 'Overpass-Server'];
function waterOrder() { $v = json_decode(setting('water_order', ''), true); $v = is_array($v) ? array_values(array_unique(array_filter($v, fn($k) => is_string($k) && isset(WATER_SRC[$k])))) : [];
  return array_merge($v, array_values(array_diff(array_keys(WATER_SRC), $v))); }
function waterReady() { return ['postgis' => pgReady(), 'pgapi' => pgaReady(), 'overpass' => (bool)overpassActive()]; }

/* ---------- Geodaten: Objekte am Gewässer (Issue #182) ---------- */
// Wehre, Kraftwerke, Brücken, Slipanlagen … aus OpenStreetMap für die Vorbereitungsansicht der Verwaltung («Geodaten übernehmen», Recht geo) und die zuschaltbare
// Geodaten-Ebene der Einsatz-App (Funktion geo). Quellen wie beim Gewässernetz (waterOrder): PostGIS (Tabelle ftable, scripts/postgis/waterways.lua), PostGIS-API (Layer flayer), Overpass.
// Abgefragt wird in Kacheln von GEO_TILE Grad (gleiche Kacheln für alle Geräte, Datei-Cache api/data/geo/ GEO_TTL lang, bei Ausfall bis GEO_KEEP alt).
// Übernommene feste Standorte merken sich die Quelle (places.src_ref = N/W/R + OSM-ID, src_data = Stand bei der Übernahme bzw. zuletzt behalten); geoCheck vergleicht täglich.
// GEO_KINDS: Schlüssel => [Bezeichnung, Kürzel auf der Karte, Symbol in Listen]; gleiche Schlüssel wie kind in sw_features
const GEO_KINDS = ['dam' => ['Staumauer / Damm', 'SM', '🧱'], 'weir' => ['Wehr / Schwelle', 'WE', '〰'], 'plant' => ['Wasserkraftwerk', 'KW', '⚡'], 'lock' => ['Schleuse', 'SL', '🚪'],
  'bridge' => ['Brücke über ein Gewässer', 'BR', '🌉'], 'slip' => ['Slipanlage / Einwasserung', 'EW', '🛶'], 'egress' => ['Ausstieg', 'AS', '🪜'], 'fall' => ['Wasserfall / Stromschnelle', 'WF', '🌊'],
  'rack' => ['Rechen / Treibgutfang', 'RE', '🧲'], 'rescue' => ['Rettungspunkt', 'RP', '🆘'], 'ring' => ['Rettungsring', 'RR', '🛟'], 'pier' => ['Steg / Anlegestelle', 'ST', '⚓']];
const GEO_AREA = ['plant' => 1, 'dam' => 1, 'pier' => 1, 'slip' => 1]; // als geschlossener Weg eine Fläche (wie area_kinds im Lua-Skript)
const GEO_KEEP_TAGS = ['name', 'bridge:name', 'ref', 'operator', 'description', 'note', 'access', 'website', 'wikidata', 'start_date', 'waterway', 'power', 'plant:source', 'generator:source',
  'plant:output:electricity', 'generator:output:electricity', 'leisure', 'man_made', 'emergency', 'highway', 'railway', 'bridge', 'bridge:structure', 'layer', 'canoe', 'whitewater', 'lock',
  'height', 'width', 'length', 'material', 'maxweight', 'maxheight', 'motorboat', 'boat', 'surface', 'fee', 'opening_hours', 'phone'];
const GEO_TILE = 0.1; // Kachelgrösse in Grad (ca. 11 × 8 km)
const GEO_TTL = 86400; const GEO_KEEP = 14 * 86400; const GEO_MAX = 5000; // Objekte je Kachel
const GEO_MOVE_M = 25; // Lageänderung ab so vielen Metern gilt als geändert
const PLACE_EFFECTS = ['none' => 'Nur Anzeige', 'warn' => 'Warnung (Flussdistanz, im Suchgebiet hervorgehoben)', 'stop' => 'Begrenzt das Suchgebiet (wie ein Sicherungsposten)'];
const PLACE_NAV_MAX = 10;
const SORT_ORDER = 'sort IS NULL, sort, name';
function geoHas($v, ...$ws) { foreach (explode(';', (string)$v) as $p) if (in_array(trim($p), $ws, true)) return true; return false; }
// Objektart aus den OSM-Merkmalen, wie classify in scripts/postgis/waterways.lua
function geoClassify($t, $isWay) { $ww = $t['waterway'] ?? null;
  if ($ww === 'dam') return 'dam'; if ($ww === 'weir' || $ww === 'drop') return 'weir';
  if ($ww === 'lock_gate' || ($t['lock'] ?? null) === 'yes') return 'lock';
  if ($ww === 'waterfall' || $ww === 'rapids' || geoHas($t['whitewater'] ?? '', 'rapid')) return 'fall';
  if ($ww === 'debris_screen' || ($t['man_made'] ?? null) === 'debris_screen') return 'rack';
  if ((($t['power'] ?? null) === 'plant' && ($t['plant:source'] ?? null) === 'hydro') || (($t['power'] ?? null) === 'generator' && ($t['generator:source'] ?? null) === 'hydro')) return 'plant';
  if (($t['leisure'] ?? null) === 'slipway' || geoHas($t['canoe'] ?? '', 'put_in') || geoHas($t['whitewater'] ?? '', 'put_in')) return 'slip';
  if (geoHas($t['canoe'] ?? '', 'egress') || geoHas($t['whitewater'] ?? '', 'egress')) return 'egress';
  if (($t['highway'] ?? null) === 'emergency_access_point' || ($t['emergency'] ?? null) === 'access_point') return 'rescue';
  if (($t['emergency'] ?? null) === 'life_ring') return 'ring';
  if (($t['man_made'] ?? null) === 'pier' || ($t['leisure'] ?? null) === 'marina') return 'pier';
  if ($isWay && isset($t['bridge']) && $t['bridge'] !== 'no' && (isset($t['highway']) || isset($t['railway']))) return 'bridge';
  return null; }
function geoTags($t) { $r = []; foreach (GEO_KEEP_TAGS as $k) if (isset($t[$k]) && is_scalar($t[$k]) && $t[$k] !== '') $r[$k] = mb_substr((string)$t[$k], 0, 200); return $r; }
// höchstens $n Punkte (gleichmässig ausgedünnt, Anfang und Ende bleiben)
function geoThin($pts, $n = 200) { $c = count($pts); if ($c <= $n) return $pts; $o = []; for ($i = 0; $i < $n; $i++) $o[] = $pts[(int)round($i * ($c - 1) / ($n - 1))]; return $o; }
// einheitliches Objekt: ref, kind, name, water, tags, lat/lon (Punkt, Mitte des Bereichs bzw. halbe Länge der Linie), pts (null = Punkt), line (0|1)
function geoItem($ref, $kind, $name, $water, $tags, $g) { if (!isset(GEO_KINDS[$kind]) || !is_array($g)) return null; $ty = $g['type'] ?? ''; $cs = $g['coordinates'] ?? null;
  $ll = fn($q) => is_array($q) && is_numeric($q[0] ?? null) && is_numeric($q[1] ?? null) ? [round((float)$q[1], 7), round((float)$q[0], 7)] : null;
  $ring = function ($r) use ($ll) { $p = array_values(array_filter(array_map($ll, (array)$r))); if (count($p) > 1 && $p[0] === $p[count($p) - 1]) array_pop($p); return $p; };
  $pts = null; $line = 0;
  if ($ty === 'Point') { $c = $ll($cs); if (!$c) return null; [$la, $lo] = $c; }
  elseif ($ty === 'LineString' || $ty === 'MultiLineString') { $p = array_values(array_filter(array_map($ll, $ty === 'LineString' ? (array)$cs : (array)($cs[0] ?? [])))); if (count($p) < 2) return null; $pts = geoThin($p); $line = 1; [$la, $lo] = lineMid($pts); }
  elseif ($ty === 'Polygon' || $ty === 'MultiPolygon') { $rs = $ty === 'Polygon' ? [$cs[0] ?? []] : array_map(fn($x) => $x[0] ?? [], (array)$cs); $best = [];
    foreach ($rs as $r) { $p = $ring($r); if (count($p) > count($best)) $best = $p; }
    if (count($best) < 3) return null; $pts = geoThin($best); $la = round(array_sum(array_column($pts, 0)) / count($pts), 7); $lo = round(array_sum(array_column($pts, 1)) / count($pts), 7); }
  else return null;
  $tags = geoTags(is_array($tags) ? $tags : []); $nm = trim((string)($name ?? '')) ?: ($tags['name'] ?? $tags['bridge:name'] ?? '');
  return ['ref' => $ref, 'kind' => $kind, 'name' => mb_substr($nm, 0, 120), 'water' => $water === null || $water === '' ? null : mb_substr((string)$water, 0, 120), 'tags' => (object)$tags, 'lat' => $la, 'lon' => $lo, 'pts' => $pts, 'line' => $line]; }
function geoBox($x, $y) { $t = GEO_TILE; return [round($y * $t, 5), round($x * $t, 5), round(($y + 1) * $t, 5), round(($x + 1) * $t, 5)]; } // [s, w, n, e]
function geoTileOf($la, $lo) { return [(int)floor($lo / GEO_TILE), (int)floor($la / GEO_TILE)]; }
function geoPg($bb) { [$s, $w, $n, $e] = $bb; $c = pgCfg(); $p = pgConnect($c, (string)setting('postgis_pass', '')); $t = pgTable($c, 'ftable');
  $q = $p->prepare("SELECT osm_type, osm_id, kind, name, water, tags::text tg, ST_AsGeoJSON(geom, 7) g FROM $t WHERE geom && ST_MakeEnvelope(?, ?, ?, ?, 4326) LIMIT " . (GEO_MAX + 1)); $q->execute([$w, $s, $e, $n]);
  $rows = $q->fetchAll(); if (count($rows) > GEO_MAX) throw new RuntimeException('Zu viele Objekte im Ausschnitt');
  return array_values(array_filter(array_map(fn($r) => geoItem(strtoupper(substr((string)$r['osm_type'], 0, 1)) . (int)$r['osm_id'], $r['kind'], $r['name'], $r['water'], json_decode((string)$r['tg'], true), json_decode((string)$r['g'], true)), $rows))); }
function geoPga($bb) { [$s, $w, $n, $e] = $bb; $c = pgaCfg(); $key = (string)setting('pgapi_key', '');
  $q = ['properties' => ['osm_type', 'osm_id', 'kind', 'name', 'water', 'tags'], 'srid' => 4326, 'precision' => 7, 'limit' => GEO_MAX, 'bbox' => [$w, $s, $e, $n]];
  $path = '/api/v1/layers/' . rawurlencode($c['flayer']) . '/query'; $out = []; $off = 0; $all = null;
  for ($pg = 0; $pg < 20; $pg++) { $j = pgaReq($c, $key, $path, $q + ['offset' => $off, 'count' => $all === null]);
    if (!is_array($j['features'] ?? null)) throw new RuntimeException('Ungültige Antwort (keine FeatureCollection)');
    if ($all === null) { $all = (int)($j['numberMatched'] ?? count($j['features'])); if ($all > GEO_MAX) throw new RuntimeException('Zu viele Objekte im Ausschnitt'); }
    foreach ($j['features'] as $f) { $pr = (array)($f['properties'] ?? []); $tg = $pr['tags'] ?? null; if (is_string($tg)) $tg = json_decode($tg, true);
      $ref = isset($pr['osm_type'], $pr['osm_id']) ? strtoupper(substr((string)$pr['osm_type'], 0, 1)) . (int)$pr['osm_id'] : 'X' . ($f['id'] ?? ($off + count($out)));
      if ($it = geoItem($ref, (string)($pr['kind'] ?? ''), $pr['name'] ?? null, $pr['water'] ?? null, $tg, $f['geometry'] ?? null)) $out[] = $it; }
    $off += count($j['features']); if (!$j['features'] || $off >= $all) break; }
  return $out; }
function geoQuery($bb) { $b = implode(',', array_map(fn($x) => sprintf('%.5F', $x), $bb));
  $nw = ['["waterway"~"^(dam|weir|drop|lock_gate|waterfall|rapids|debris_screen)$"]', '["lock"="yes"]', '["power"="plant"]["plant:source"="hydro"]', '["power"="generator"]["generator:source"="hydro"]',
    '["leisure"~"^(slipway|marina)$"]', '["canoe"]', '["whitewater"]', '["man_made"~"^(pier|debris_screen)$"]', '["highway"="emergency_access_point"]', '["emergency"~"^(access_point|life_ring)$"]'];
  $q = '[out:json][timeout:25];('; foreach ($nw as $f) $q .= "node$f($b);way$f($b);"; $q .= "way[\"bridge\"][\"bridge\"!=\"no\"][\"highway\"]($b);way[\"bridge\"][\"bridge\"!=\"no\"][\"railway\"]($b);";
  $q .= "way[\"waterway\"~\"^(river|stream|canal)$\"]($b););out geom;";
  $q .= "(relation[\"type\"=\"multipolygon\"][\"power\"=\"plant\"][\"plant:source\"=\"hydro\"]($b);relation[\"type\"=\"multipolygon\"][\"leisure\"=\"marina\"]($b););out center;";
  return $q; }
// Overpass-Antwort aufbereiten wie update.sh: Brücken nur über Gewässer, water = nächstes benanntes Gewässer (≤ ca. 100 m), über ein Raster von Abschnitten
function geoOverpass($bb) { $r = overpassFetch(geoQuery($bb)); if ($r === null) throw new RuntimeException('Overpass antwortet nicht');
  $els = json_decode($r, true)['elements'] ?? []; $segs = []; $grid = []; $G = 0.002; $cell = fn($la, $lo) => (int)floor($la / $G) . ':' . (int)floor($lo / $G);
  foreach ($els as $e) { $t = $e['tags'] ?? []; if (($e['type'] ?? '') !== 'way' || !preg_match('/^(river|stream|canal)$/', (string)($t['waterway'] ?? ''))) continue; $g = $e['geometry'] ?? [];
    for ($i = 1; $i < count($g); $i++) { $a = $g[$i - 1]; $b = $g[$i]; if (!isset($a['lat'], $b['lat'])) continue; $k = count($segs); $segs[] = [$a['lat'], $a['lon'], $b['lat'], $b['lon'], $t['name'] ?? null];
      for ($la = min($a['lat'], $b['lat']); $la <= max($a['lat'], $b['lat']) + $G; $la += $G) for ($lo = min($a['lon'], $b['lon']); $lo <= max($a['lon'], $b['lon']) + $G; $lo += $G) $grid[$cell($la, $lo)][$k] = 1; } }
  $near = function ($la, $lo, $max) use (&$segs, &$grid, $cell, $G) { $best = null; $bd = $max; $kx = cos(deg2rad($la)) * 111320;
    for ($i = -1; $i <= 1; $i++) for ($j = -1; $j <= 1; $j++) foreach (array_keys($grid[$cell($la + $i * $G, $lo + $j * $G)] ?? []) as $k) { [$a1, $o1, $a2, $o2, $nm] = $segs[$k];
      $ax = ($o1 - $lo) * $kx; $ay = ($a1 - $la) * 111320; $bx = ($o2 - $lo) * $kx; $by = ($a2 - $la) * 111320; $dx = $bx - $ax; $dy = $by - $ay; $l = $dx * $dx + $dy * $dy;
      $f = $l > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $l)) : 0; $d = hypot($ax + $f * $dx, $ay + $f * $dy); if ($d < $bd && ($nm !== null || $best === null)) { $bd = $d; $best = [$nm, $d]; } }
    return $best; };
  $cross = function ($pts) use (&$segs, &$grid, $cell) { for ($i = 1; $i < count($pts); $i++) { [$a1, $o1] = $pts[$i - 1]; [$a2, $o2] = $pts[$i];
      $ks = []; foreach ([[$a1, $o1], [$a2, $o2], [($a1 + $a2) / 2, ($o1 + $o2) / 2]] as [$la, $lo]) $ks += $grid[$cell($la, $lo)] ?? [];
      foreach (array_keys($ks) as $k) if (geoSegX([$a1, $o1], [$a2, $o2], [$segs[$k][0], $segs[$k][1]], [$segs[$k][2], $segs[$k][3]])) return true; } return false; };
  $out = [];
  foreach ($els as $e) { $t = $e['tags'] ?? []; $ty = $e['type'] ?? ''; if (!is_array($t)) continue; $kind = geoClassify($t, $ty === 'way'); if ($kind === null) continue;
    if ($ty === 'node') $g = ['type' => 'Point', 'coordinates' => [$e['lon'] ?? null, $e['lat'] ?? null]];
    elseif ($ty === 'relation') { if (!isset($e['center'])) continue; $g = ['type' => 'Point', 'coordinates' => [$e['center']['lon'], $e['center']['lat']]]; }
    else { $cs = array_map(fn($q) => [$q['lon'] ?? null, $q['lat'] ?? null], (array)($e['geometry'] ?? [])); $closed = count($cs) > 3 && $cs[0] === $cs[count($cs) - 1];
      $g = $closed && isset(GEO_AREA[$kind]) && ($t['area'] ?? '') !== 'no' ? ['type' => 'Polygon', 'coordinates' => [$cs]] : ['type' => 'LineString', 'coordinates' => $cs]; }
    $it = geoItem(strtoupper($ty[0]) . (int)($e['id'] ?? 0), $kind, null, null, $t, $g); if (!$it) continue;
    if ($kind === 'bridge' && !$cross($it['pts'] ?? [])) continue;
    $nb = $near($it['lat'], $it['lon'], 100); if ($nb && $nb[0] !== null) $it['water'] = mb_substr($nb[0], 0, 120);
    $out[] = $it; if (count($out) > GEO_MAX) throw new RuntimeException('Zu viele Objekte im Ausschnitt'); }
  return $out; }
// schneiden sich die Strecken p1–p2 und q1–q2? (Koordinaten [lat, lon], eben gerechnet, genügt für kurze Abschnitte)
function geoSegX($p1, $p2, $q1, $q2) { $o = fn($a, $b, $c) => ($b[1] - $a[1]) * ($c[0] - $a[0]) - ($b[0] - $a[0]) * ($c[1] - $a[1]);
  $d1 = $o($q1, $q2, $p1); $d2 = $o($q1, $q2, $p2); $d3 = $o($p1, $p2, $q1); $d4 = $o($p1, $p2, $q2);
  return (($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0)) && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0)); }
function geoReady() { return waterReady(); }
// Objekte einer Kachel: Cache, sonst Quellen in der Reihenfolge waterOrder; Ausfall: alte Daten bis GEO_KEEP, sonst Fehler. Liefert ['items', 'src', 'at', 'stale']
function geoTile($x, $y) { global $now; $dir = __DIR__ . '/data/geo'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $file = "$dir/t{$x}_{$y}.json"; $read = function ($ok) use ($file) { clearstatcache(true, $file); if (!is_file($file)) return null; $j = json_decode((string)@file_get_contents($file), true); return is_array($j) && $ok(time() - filemtime($file)) ? $j : null; };
  if ($j = $read(fn($a) => $a < GEO_TTL)) return $j + ['stale' => 0];
  $lk = @fopen("$file.lock", 'c'); if ($lk) flock($lk, LOCK_EX);
  if ($j = $read(fn($a) => $a < GEO_TTL)) return $j + ['stale' => 0];
  if (mt_rand(1, 50) === 1) foreach (glob("$dir/t*") ?: [] as $f) if ($now - filemtime($f) > GEO_KEEP) @unlink($f);
  $rd = geoReady(); $err = []; set_time_limit(120); $bb = geoBox($x, $y);
  foreach (array_filter(waterOrder(), fn($k) => $rd[$k]) as $src) { $t = microtime(true);
    try { $items = $src === 'postgis' ? geoPg($bb) : ($src === 'pgapi' ? geoPga($bb) : geoOverpass($bb));
      if ($src !== 'overpass') opStat($src === 'postgis' ? PG_STAT : PGA_STAT, 'server', true, (microtime(true) - $t) * 1000);
      $j = ['items' => $items, 'src' => $src, 'at' => time()]; if (file_put_contents("$file.tmp", json_encode($j, JSON_UNESCAPED_UNICODE)) !== false) rename("$file.tmp", $file); return $j + ['stale' => 0]; }
    catch (Throwable $e) { $m = $src === 'postgis' ? pgErr($e) : mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 150); $err[] = WATER_SRC[$src] . ': ' . $m;
      if ($src !== 'overpass') opStat($src === 'postgis' ? PG_STAT : PGA_STAT, 'server', false, (microtime(true) - $t) * 1000, $m); } }
  if ($j = $read(fn($a) => $a < GEO_KEEP)) return $j + ['stale' => 1];
  alog('warn', 'geo', 'Geodaten nicht erreichbar', ['tile' => "$x,$y", 'err' => $err ? implode(' | ', $err) : 'keine Quelle eingerichtet']);
  throw new RuntimeException($err ? implode('; ', $err) : 'Keine Quelle für Geodaten eingerichtet (Verwaltung → Geodaten-Quellen)'); }
// Einstellung geo (JSON): je Objektart cat_id (Kategorie beim Übernehmen), props (Eigenschaften), color, abbr, live (in der Geodaten-Ebene der Einsatz-App angeboten, Standard an)
const GEO_SHAPES = ['src', 'point'];
const GEO_MERGE_MAX = 20; // höchstens so viele Objekte zu einem Standort zusammengefasst
function geoCfg() { $v = json_decode(setting('geo', ''), true); $v = is_array($v) ? $v : []; $r = [];
  foreach (GEO_KINDS as $k => [$n, $ab]) { $c = is_array($v[$k] ?? null) ? $v[$k] : [];
    $r[$k] = ['cat_id' => isset($c['cat_id']) && is_numeric($c['cat_id']) ? (int)$c['cat_id'] : null, 'props' => array_values(array_map('intval', array_filter((array)($c['props'] ?? []), 'is_numeric'))),
      'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($c['color'] ?? '')) ? $c['color'] : '#5c677d', 'abbr' => mb_substr(trim((string)($c['abbr'] ?? $ab)), 0, 4), 'live' => !array_key_exists('live', $c) || !empty($c['live']) ? 1 : 0,
      'shape' => in_array($c['shape'] ?? '', GEO_SHAPES, true) ? $c['shape'] : 'src']; } // shape: src = wie in der Quelle (Punkt, Linie, Fläche), point = immer als Punkt

  return $r; }
function geoKindsPub() { $c = geoCfg(); $r = []; foreach (GEO_KINDS as $k => [$n, $ab, $ic]) $r[] = ['k' => $k, 'name' => $n, 'abbr' => $ab, 'icon' => $ic, 'live' => $c[$k]['live']]; return $r; }
function geoLiveOn($inc = null) { return $inc ? feature($inc, 'geo') : (bool)array_filter(featuresAll(), fn($f) => $f['geo']); }
// Stand eines Objekts für den Abgleich: Name, Merkmale, Lage
function geoSnap($it) { return ['kind' => $it['kind'], 'name' => (string)$it['name'], 'water' => $it['water'] ?? null, 'tags' => (array)$it['tags'], 'lat' => (float)$it['lat'], 'lon' => (float)$it['lon'], 'pts' => $it['pts'] ?? null, 'line' => (int)($it['line'] ?? 0)]; }
function geoSnapIn($o) { return geoSnap(['tags' => (array)($o['tags'] ?? [])] + $o + ['name' => '', 'water' => null, 'pts' => null, 'line' => 0]); } // Stand aus einem Objekt der App (geprüft in placeSave)
function geoDiff($a, $b) { $d = [];
  if (($a['name'] ?? '') !== ($b['name'] ?? '')) $d['name'] = [$a['name'] ?? '', $b['name'] ?? ''];
  $ta = (array)($a['tags'] ?? []); $tb = (array)($b['tags'] ?? []); $tk = []; foreach (array_unique(array_merge(array_keys($ta), array_keys($tb))) as $k) if ($k !== 'name' && ($ta[$k] ?? null) !== ($tb[$k] ?? null)) $tk[] = $k; if ($tk) $d['tags'] = $tk;
  $m = hav($a['lat'], $a['lon'], $b['lat'], $b['lon']); $pa = $a['pts'] ?? null; $pb = $b['pts'] ?? null;
  if (($pa === null) !== ($pb === null) || (int)($a['line'] ?? 0) !== (int)($b['line'] ?? 0)) $d['shape'] = 1;
  elseif ($pa && (count($pa) !== count($pb) || max(array_map(fn($p, $q) => hav($p[0], $p[1], $q[0], $q[1]), $pa, $pb)) > GEO_MOVE_M)) $d['shape'] = 1;
  if ($m > GEO_MOVE_M) $d['moved'] = (int)round($m);
  return $d; }
// Abgleich übernommener Standorte mit der Quelle: höchstens $max Standorte, die am längsten nicht geprüft wurden (bzw. $ids); Kachel nicht erreichbar = unverändert lassen
function geoCheck($max = 20, $ids = null, $force = false) { global $db; $t = time();
  $w = $ids !== null ? ' AND id IN (' . (implode(',', array_map('intval', $ids)) ?: '0') . ')' : ($force ? '' : ' AND (src_chk IS NULL OR src_chk<' . ($t - GEO_TTL) . ')');
  $rows = $db->query("SELECT id,src_ref,src_data,src_state FROM places WHERE src_ref IS NOT NULL$w ORDER BY src_chk IS NOT NULL, src_chk LIMIT " . (int)$max)->fetchAll();
  $tiles = []; $res = ['checked' => 0, 'changed' => 0, 'gone' => 0, 'failed' => 0];
  // ein Objekt in den Kacheln um seinen letzten Stand suchen: [gefunden oder null, alle Kacheln erreichbar]
  $find = function ($sd, $ref) use (&$tiles) { $cand = [geoTileOf($sd['lat'], $sd['lon'])]; foreach ([$sd['pts'][0] ?? null, $sd['pts'] ? end($sd['pts']) : null] as $q) if ($q) $cand[] = geoTileOf($q[0], $q[1]);
    $ok = true; foreach (array_unique(array_map(fn($c) => $c[0] . ',' . $c[1], $cand)) as $tk) { if (!isset($tiles[$tk])) { [$x, $y] = array_map('intval', explode(',', $tk)); try { $tiles[$tk] = array_column(geoTile($x, $y)['items'], null, 'ref'); } catch (Throwable $e) { $tiles[$tk] = false; } }
      if ($tiles[$tk] === false) { $ok = false; continue; } if (isset($tiles[$tk][$ref])) return [$tiles[$tk][$ref], true]; }
    return [null, $ok]; };
  foreach ($rows as $r) { $sd = json_decode((string)$r['src_data'], true); if (!is_array($sd)) { $db->prepare("UPDATE places SET src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); continue; }
    if (isset($sd['multi'])) { // zusammengefasster Standort: jedes Objekt einzeln, Abweichung je Objekt in parts; «nicht mehr vorhanden» erst, wenn alle fehlen
      $refs = explode(',', (string)$r['src_ref']); $nw = []; $parts = []; $fail = false; $gone = 0;
      foreach ($sd['multi'] as $i => $one) { $ref = $refs[$i] ?? ''; [$f, $ok] = $find($one, $ref);
        if (!$f && !$ok) { $fail = true; break; } if (!$f) { $gone++; $nw[] = null; $parts[] = ['ref' => $ref, 'gone' => 1]; continue; }
        $n1 = geoSnap($f); $nw[] = $n1; $d = geoDiff($one, $n1); if ($d) $parts[] = ['ref' => $ref] + $d; }
      if ($fail) { $res['failed']++; continue; }
      if ($gone === count($sd['multi'])) { $db->prepare("UPDATE places SET src_state='gone', src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); $res['gone']++; }
      elseif ($parts) { $db->prepare("UPDATE places SET src_state='changed', src_new=?, src_diff=?, src_chk=? WHERE id=?")->execute([json_encode(['multi' => $nw], JSON_UNESCAPED_UNICODE), json_encode(['parts' => $parts], JSON_UNESCAPED_UNICODE), $t, (int)$r['id']]); $res['changed']++; }
      else $db->prepare("UPDATE places SET src_state=NULL, src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]);
      $res['checked']++; continue; }
    [$found, $ok] = $find($sd, $r['src_ref']);
    if (!$found && !$ok) { $res['failed']++; continue; }
    if (!$found) { $db->prepare("UPDATE places SET src_state='gone', src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); $res['gone']++; }
    else { $nw = geoSnap($found); $d = geoDiff($sd, $nw);
      if ($d) { $db->prepare("UPDATE places SET src_state='changed', src_new=?, src_diff=?, src_chk=? WHERE id=?")->execute([json_encode($nw, JSON_UNESCAPED_UNICODE), json_encode($d, JSON_UNESCAPED_UNICODE), $t, (int)$r['id']]); $res['changed']++; }
      else $db->prepare("UPDATE places SET src_state=NULL, src_new=NULL, src_diff=NULL, src_chk=? WHERE id=?")->execute([$t, (int)$r['id']]); }
    $res['checked']++; }
  if ($res['checked'] || $res['failed']) alog($res['failed'] ? 'warn' : 'info', 'geo', 'Abgleich fester Standorte mit der Quelle', $res);
  return $res; }
// täglich im Nachlauf, höchstens alle 10 min ein Lauf mit 20 Standorten (keine Wartezeit für die Person, die gerade fragt); Sperre über das UPDATE von geo_chk_at
function geoAuto() { global $db; $t = time(); $last = setting('geo_chk_at', ''); if ($last !== '' && (int)$last > $t - 600) return;
  if (!$db->query("SELECT COUNT(*) FROM places WHERE src_ref IS NOT NULL AND (src_chk IS NULL OR src_chk<" . ($t - GEO_TTL) . ")")->fetchColumn()) return;
  if ($last === '') { setSetting('geo_chk_at', '0'); $last = '0'; }
  $u = $db->prepare("UPDATE settings SET v=? WHERE k='geo_chk_at' AND v=?"); $u->execute([(string)$t, $last]); if (!$u->rowCount()) return;
  after(fn() => geoCheck(20)); }

/* ---------- E-Mail-Alarm (Issue #65, Verwaltung → Konnektivität → «E-Mail-Alarm», Recht cfg_conn) ---------- */
// Ein Einsatz startet über eine eingehende E-Mail: Schlüsselwörter je Einsatztyp, nur von erlaubten Adressen oder Domains (je Typ).
// Eingang über ein IMAP-Postfach (eigener kleiner Client über Sockets, die PHP-Erweiterung imap fehlt ab PHP 8.4) oder als Webhook (rohe E-Mail per POST).
// Abruf: bei Anfragen angemeldeter Geräte höchstens alle every Sekunden im Nachlauf (after), dazu Route mail/poll mit Schlüssel für einen Cron-Job des Hostings
// (damit auch ein Alarm ankommt, wenn keine App offen ist). Gestartet wird ohne Person (created_by NULL, Log «System»), Aufgebot = aufbietbare Gruppen des Typs bzw. die gewählten.
// Einstellung mail_in (JSON, mailCfg/mailIn), Passwort getrennt in mail_in_pass (nie an Geräte), Schlüssel mail_in_key, Stand mail_in_uid (UIDVALIDITY:UID), mail_in_st, Verlauf mail_in_hist.
const MAIL_DEFAULT = ['on' => 0, 'host' => '', 'port' => 993, 'sec' => 'ssl', 'user' => '', 'folder' => 'INBOX', 'every' => 60, 'age' => 30, 'where' => 'all', 'auth' => 0, 'pls' => 1, 'body' => 1, 'kinds' => []];
const MAIL_SEC = ['ssl' => 'SSL/TLS (Port 993)', 'tls' => 'STARTTLS (Port 143)', 'none' => 'Unverschlüsselt (nur zum Testen)'];
const MAIL_WHERE = ['subject' => 'Nur im Betreff', 'all' => 'Im Betreff oder im Text'];
const MAIL_HIST = 30;   // so viele zuletzt verarbeitete E-Mails im Verlauf der Verwaltung
const MAIL_MAX = 20;    // höchstens so viele neue E-Mails je Abruf
const MAIL_BYTES = 262144; // von jeder E-Mail nur der Anfang (Kopf und Text, Anhänge interessieren nicht)
const MAIL_RES = ['start' => 'Einsatz gestartet', 'busy' => 'Einsatz dieses Typs läuft bereits (im Log vermerkt)', 'nomatch' => 'Kein Schlüsselwort', 'sender' => 'Absender nicht erlaubt', 'auth' => 'Absender nicht bestätigt (SPF/DKIM/DMARC)',
  'old' => 'Zu alt', 'dup' => 'Schon verarbeitet', 'nogroup' => 'Keine aufbietbaren Personen', 'err' => 'Fehler'];
function mailCfg($v = null) { if ($v === null) $v = json_decode(setting('mail_in', ''), true); $v = is_array($v) ? $v : []; $c = MAIL_DEFAULT;
  foreach (['host', 'user', 'folder'] as $k) if (is_string($v[$k] ?? null)) $c[$k] = mb_substr(trim($v[$k]), 0, 200);
  if ($c['folder'] === '') $c['folder'] = 'INBOX';
  foreach (['on', 'auth', 'pls', 'body'] as $k) if (isset($v[$k])) $c[$k] = empty($v[$k]) ? 0 : 1;
  if (isset(MAIL_SEC[$v['sec'] ?? ''])) $c['sec'] = $v['sec']; if (isset(MAIL_WHERE[$v['where'] ?? ''])) $c['where'] = $v['where'];
  foreach (['port' => [1, 65535], 'every' => [30, 3600], 'age' => [1, 1440]] as $k => [$a, $b]) if (isset($v[$k]) && is_numeric($v[$k])) $c[$k] = max($a, min($b, (int)$v[$k]));
  $ks = [];
  foreach (is_array($v['kinds'] ?? null) ? $v['kinds'] : [] as $id => $r) { if (!is_array($r) || (int)$id <= 0) continue;
    $l = fn($x) => array_values(array_unique(array_filter(array_map(fn($s) => mb_substr(trim((string)$s), 0, 120), is_array($x) ? $x : []), fn($s) => $s !== '')));
    $ks[(string)(int)$id] = ['on' => empty($r['on']) ? 0 : 1, 'words' => array_slice($l($r['words'] ?? []), 0, 30), 'from' => array_map('mb_strtolower', array_slice($l($r['from'] ?? []), 0, 50)), 'groups' => isset($r['groups']) && is_array($r['groups']) ? idsIn($r['groups']) : null]; }
  $c['kinds'] = $ks; return $c; }
// Prüfung der Eingabe aus der Verwaltung (wirft die Meldung als Fehler)
function mailIn($v) { if (!is_array($v)) fail('Ungültige Einstellung');
  $r = mailCfg($v);
  if ($r['host'] !== '' && !preg_match('/^[a-z0-9.-]+$/i', $r['host'])) fail('Ungültiger Host des Postfachs');
  if ($r['on'] && ($r['host'] === '' || $r['user'] === '')) fail('Für den Abruf braucht es Host und Benutzername des Postfachs (oder nur den Webhook verwenden und den Abruf ausschalten)');
  foreach ($r['kinds'] as $id => $k) { if (!isset(kinds()[(int)$id])) unset($r['kinds'][$id]); elseif ($k['on'] && !$k['from']) fail('Bei «' . kinds()[(int)$id]['name'] . '» braucht es mindestens einen erlaubten Absender'); // Schlüsselwörter optional (Issue #170)
    foreach ($k['from'] as $f) if (!preg_match('/^(@?[a-z0-9.-]+\.[a-z]{2,}|[^@\s]+@[a-z0-9.-]+\.[a-z]{2,})$/i', $f)) fail('Ungültiger Absender «' . $f . '» (Adresse wie alarm@beispiel.ch oder Domain wie beispiel.ch)'); }
  return $r; }
function mailReady($c = null) { $c = $c ?? mailCfg(); return $c['on'] && $c['host'] !== '' && $c['user'] !== '' && array_filter($c['kinds'], fn($k) => $k['on']); }
function mailKey() { $k = (string)setting('mail_in_key', ''); if (!preg_match('/^[0-9a-f]{40}$/', $k)) { $k = bin2hex(random_bytes(20)); setSetting('mail_in_key', $k); } return $k; }
function mailKeyOk() { $k = (string)($_GET['key'] ?? ''); $s = (string)setting('mail_in_key', ''); return $s !== '' && preg_match('/^[0-9a-f]{40}$/', $k) && hash_equals($s, $k); }

/* IMAP über Sockets: nur LOGIN, SELECT, UID SEARCH, UID FETCH, UID STORE, LOGOUT */
function imapOpen($c, $pass) { if ($ne = netCheck($c['host'], true)[0]) throw new RuntimeException($ne); // Issue #274
  $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $c['host']]]);
  $fp = @stream_socket_client(($c['sec'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['port'], $no, $err, 10, STREAM_CLIENT_CONNECT, $ctx);
  if (!$fp) throw new RuntimeException('Keine Verbindung zu ' . $c['host'] . ':' . $c['port'] . ($err ? ' (' . $err . ')' : ''));
  stream_set_timeout($fp, 20); $g = fgets($fp); if ($g === false || !preg_match('/^\* (OK|PREAUTH)/i', $g)) throw new RuntimeException('Unerwartete Begrüssung des Servers');
  $im = ['fp' => $fp, 'n' => 0];
  if ($c['sec'] === 'tls') { imapCmd($im, 'STARTTLS'); if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0))) throw new RuntimeException('STARTTLS fehlgeschlagen'); }
  $q = fn($s) => '"' . addcslashes($s, "\\\"") . '"';
  if (preg_match('/[\r\n]/', $c['user'] . $pass)) throw new RuntimeException('Ungültige Zugangsdaten');
  try { imapCmd($im, 'LOGIN ' . $q($c['user']) . ' ' . $q($pass)); } catch (RuntimeException $e) { throw new RuntimeException('Anmeldung am Postfach fehlgeschlagen'); }
  return $im; }
// Befehl senden, Antwort lesen: Liste der ungetaggten Antworten je ['t' => Text, 'lit' => [Literale]]; wirft bei NO/BAD
function imapCmd(&$im, $cmd) { $tag = 'S' . (++$im['n']); fwrite($im['fp'], "$tag $cmd\r\n"); $items = []; $cur = null;
  while (true) { $l = fgets($im['fp']); if ($l === false) throw new RuntimeException(stream_get_meta_data($im['fp'])['timed_out'] ? 'Zeitüberschreitung beim Postfach' : 'Verbindung zum Postfach unterbrochen');
    if ($cur === null) { if (str_starts_with($l, "$tag ")) { if (!preg_match('/^' . $tag . ' OK/i', $l)) throw new RuntimeException('Postfach meldet: ' . mb_substr(trim(substr($l, strlen($tag) + 1)), 0, 150)); break; }
      $cur = ['t' => '', 'lit' => []]; }
    $cur['t'] .= $l;
    if (preg_match('/\{(\d+)\}\r\n$/', $l, $m)) { $n = (int)$m[1]; $d = ''; while (strlen($d) < $n) { $x = fread($im['fp'], min(65536, $n - strlen($d))); if ($x === false || $x === '') throw new RuntimeException('Verbindung zum Postfach unterbrochen'); $d .= $x; } $cur['lit'][] = $d; continue; }
    $items[] = $cur; $cur = null; }
  return $items; }
function imapClose(&$im) { try { imapCmd($im, 'LOGOUT'); } catch (Throwable $e) {} @fclose($im['fp']); }
function imapSelect(&$im, $folder) { $r = imapCmd($im, 'SELECT "' . addcslashes($folder, "\\\"") . '"'); $o = ['validity' => 0, 'next' => 0, 'exists' => 0];
  foreach ($r as $x) { if (preg_match('/UIDVALIDITY (\d+)/i', $x['t'], $m)) $o['validity'] = (int)$m[1]; if (preg_match('/UIDNEXT (\d+)/i', $x['t'], $m)) $o['next'] = (int)$m[1]; if (preg_match('/^\* (\d+) EXISTS/i', $x['t'], $m)) $o['exists'] = (int)$m[1]; }
  return $o; }
function imapUids(&$im, $from) { $u = [];
  foreach (imapCmd($im, 'UID SEARCH UID ' . max(1, $from) . ':*') as $x) if (preg_match('/^\* SEARCH([\d ]*)/i', $x['t'], $m)) foreach (preg_split('/\s+/', trim($m[1])) as $n) if ($n !== '' && (int)$n >= $from) $u[] = (int)$n;
  sort($u); return $u; }
function imapFetch(&$im, $uid) { foreach (imapCmd($im, "UID FETCH $uid (BODY.PEEK[]<0." . MAIL_BYTES . '>)') as $x) if ($x['lit']) return $x['lit'][0]; return null; }

/* E-Mail zerlegen: Absender, Betreff, Datum, Message-ID, Authentication-Results und Text (text/plain bevorzugt, sonst HTML ohne Tags) */
function mailHeaders($h) { $h = preg_replace("/\r?\n[ \t]+/", ' ', $h); $r = [];
  foreach (preg_split("/\r?\n/", $h) as $l) if (preg_match('/^([!-9;-~]+):\s*(.*)$/', $l, $m)) $r[strtolower($m[1])][] = trim($m[2]);
  return $r; }
function mailDec($s) { $d = @iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8'); return $d === false ? $s : $d; }
function mailUtf8($s, $cs) { $cs = strtolower(trim($cs, " \"'")) ?: 'utf-8'; if ($cs === 'utf-8' || $cs === 'us-ascii') return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
  $d = @iconv($cs, 'UTF-8//IGNORE', $s); return $d === false ? mb_convert_encoding($s, 'UTF-8', 'Windows-1252') : $d; }
function mailPart($raw, $depth = 0) { $p = preg_split("/\r?\n\r?\n/", $raw, 2); $h = mailHeaders($p[0]); $b = $p[1] ?? '';
  $ct = strtolower($h['content-type'][0] ?? 'text/plain'); $te = strtolower(trim($h['content-transfer-encoding'][0] ?? ''));
  if (str_starts_with($ct, 'multipart/') && $depth < 5 && preg_match('/boundary\s*=\s*("([^"]+)"|[^;\s]+)/i', $h['content-type'][0], $m)) {
    $bd = ($m[2] ?? '') !== '' ? $m[2] : $m[1]; $plain = null; $html = null;
    foreach (array_slice(explode('--' . $bd, $b), 1) as $x) { if (str_starts_with($x, '--')) break; [$t, $kind] = mailPart(ltrim($x, "\r\n"), $depth + 1);
      if ($kind === 'plain' && $plain === null) $plain = $t; elseif ($kind === 'html' && $html === null) $html = $t; }
    return $plain !== null ? [$plain, 'plain'] : ($html !== null ? [$html, 'plain'] : ['', 'none']); }
  if (!str_starts_with($ct, 'text/plain') && !str_starts_with($ct, 'text/html')) return ['', 'none'];
  if ($te === 'base64') $b = base64_decode(preg_replace('/\s+/', '', $b)) ?: ''; elseif ($te === 'quoted-printable') $b = quoted_printable_decode($b);
  $b = mailUtf8($b, preg_match('/charset\s*=\s*("?)([^";\s]+)\1/i', $h['content-type'][0] ?? '', $m) ? $m[2] : 'utf-8');
  if (str_starts_with($ct, 'text/html')) { $b = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $b); $b = preg_replace('#<(br|/p|/div|/tr|/li|/h\d)\b[^>]*>#i', "\n", $b); return [html_entity_decode(strip_tags($b), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'html']; }
  return [$b, 'plain']; }
function mailParse($raw) { $raw = (string)$raw; $p = preg_split("/\r?\n\r?\n/", $raw, 2); $h = mailHeaders($p[0]);
  $from = mailDec($h['from'][0] ?? ''); $addr = preg_match('/<([^<>\s]+@[^<>\s]+)>/', $from, $m) ? $m[1] : (preg_match('/([^\s<>"]+@[^\s<>"]+)/', $from, $m) ? $m[1] : '');
  $t = mailPart($raw)[0]; $t = trim(preg_replace("/[ \t\x{00a0}]+/u", ' ', preg_replace("/\r\n?/", "\n", $t)));
  $d = strtotime($h['date'][0] ?? '') ?: null;
  return ['from' => mb_strtolower(trim($addr, '.')), 'from_name' => trim(preg_replace('/<[^>]*>/', '', $from), ' "'), 'subject' => trim(mailDec($h['subject'][0] ?? '')), 'date' => $d,
    'id' => mb_substr(trim($h['message-id'][0] ?? ''), 0, 200), 'auth' => strtolower($h['authentication-results'][0] ?? ''), 'text' => mb_substr($t, 0, 20000)]; }

/* Regeln: erster aktiver Einsatztyp (Reihenfolge der Verwaltung), dessen Schlüsselwort vorkommt und dessen Absenderliste passt */
function mailFromOk($addr, $list) { if ($addr === '' || !str_contains($addr, '@')) return false; $dom = substr($addr, strrpos($addr, '@') + 1);
  foreach ($list as $f) { $f = mb_strtolower($f); if (str_contains(ltrim($f, '@'), '@')) { if ($f === $addr) return true; continue; } $f = ltrim($f, '@'); if ($dom === $f || str_ends_with($dom, '.' . $f)) return true; }
  return false; }
function mailWord($w, $t) { return (bool)preg_match('/(?<![\p{L}\p{N}])' . preg_quote($w, '/') . '(?![\p{L}\p{N}])/iu', $t); }
// Absender bestätigt: der oberste Authentication-Results-Kopf (vom eigenen Mailserver) meldet dmarc, dkim oder spf «pass»
function mailAuthOk($m) { return (bool)preg_match('/\b(dmarc|dkim|spf)=pass\b/', $m['auth']); }
// Typen ohne Schlüsselwort (Issue #170) gelten für jede E-Mail ihrer Absender, aber erst nach allen Typen mit passendem Schlüsselwort
function mailMatch($m, $c) { $t = $c['where'] === 'subject' ? $m['subject'] : $m['subject'] . "\n" . $m['text']; $word = false;
  foreach ([true, false] as $withWords) foreach (kindsActive() as $id => $k) { $r = $c['kinds'][(string)$id] ?? null; if (!$r || !$r['on'] || (bool)$r['words'] !== $withWords) continue;
    $w = $withWords ? array_values(array_filter($r['words'], fn($x) => mailWord($x, $t))) : ['']; if (!$w) continue; if ($withWords) $word = true;
    if (!mailFromOk($m['from'], $r['from'])) continue;
    return ['kind' => $k, 'rule' => $r, 'word' => $w[0]]; }
  return ['kind' => null, 'res' => $word ? 'sender' : 'nomatch']; }
// Koordinaten im Text: LV95 (2 600 000 / 1 200 000), LV03 (600 000 / 200 000), WGS84 dezimal (47.123, 8.123; auch in Kartenlinks)
function mailCoord($t) { $n = '(\d{1,3}(?:[\'’ ]?\d{3})+(?:\.\d+)?)'; $num = fn($s) => (float)preg_replace('/[\'’ ]/u', '', $s);
  if (preg_match_all('/(?<![\d.])' . $n . '\s*[\/,;]?\s*' . $n . '(?![\d.])/u', $t, $mm, PREG_SET_ORDER)) foreach ($mm as $m) { $e = $num($m[1]); $no = $num($m[2]);
    if ($e < 1e6 && $no < 1e6) { $e += 2e6; $no += 1e6; }
    if ($e >= 2480000 && $e <= 2840000 && $no >= 1070000 && $no <= 1300000) return lv95ll($e, $no); }
  if (preg_match('/(?<![\d.])([-]?\d{1,2}\.\d{3,})\s*°?\s*[NS]?\s*[,;\/ ]\s*([-]?\d{1,3}\.\d{3,})(?![\d.])/u', $t, $m)) { $la = (float)$m[1]; $lo = (float)$m[2]; if (abs($la) <= 90 && abs($lo) <= 180 && ($la != 0 || $lo != 0)) return [$la, $lo]; }
  return null; }
function mailHist($e) { $h = json_decode((string)setting('mail_in_hist', ''), true); $h = is_array($h) ? $h : []; array_unshift($h, $e); setSetting('mail_in_hist', json_encode(array_slice($h, 0, MAIL_HIST), JSON_UNESCAPED_UNICODE)); }
function mailSeen($id) { if ($id === '') return false; foreach (json_decode((string)setting('mail_in_hist', ''), true) ?: [] as $e) if (($e['mid'] ?? '') === $id) return true; return false; }
// Eine E-Mail verarbeiten (src imap|hook): Ergebnis aus MAIL_RES, Eintrag im Verlauf und im Applikationslog (ohne Absender und Inhalt)
function mailHandle($raw, $src) { global $db, $now; $c = mailCfg(); $m = mailParse($raw);
  $e = ['at' => $now, 'src' => $src, 'from' => mb_substr($m['from'], 0, 120), 'subj' => mb_substr($m['subject'], 0, 160), 'mid' => $m['id']]; $res = null; $hit = null;
  if (mailSeen($m['id'])) return 'dup';
  if ($m['date'] && $m['date'] < $now - $c['age'] * 60) $res = 'old';
  if (!$res) { $hit = mailMatch($m, $c); if (!$hit['kind']) $res = $hit['res']; }
  if (!$res && $c['auth'] && !mailAuthOk($m)) $res = 'auth';
  if (!$res) { $k = $hit['kind']; $e['kind'] = $k['id']; $e['word'] = $hit['word'];
    $msg = $m['subject'] !== '' ? $m['subject'] : 'Alarm per E-Mail'; if ($c['body'] && $m['text'] !== '') $msg .= ' – ' . preg_replace('/\s+/u', ' ', $m['text']);
    $msg = mb_substr($msg, 0, 1000);
    try { $db->beginTransaction(); $act = array_values(array_filter(runningIncidents(), fn($r) => (int)$r['kind_id'] === (int)$k['id']))[0] ?? null; // Issue #167: parallel möglich, nur ein laufender desselben Typs gilt als derselbe Alarm
      if ($act) { logev((int)$act['id'], null, 'mail', 'Alarm-E-Mail eingegangen (' . $k['name'] . ', von ' . $m['from'] . '), kein neuer Einsatz, weil bereits einer dieses Typs läuft: ' . $msg); $res = 'busy'; $e['inc'] = (int)$act['id']; }
      else { $r = mailStart($k, $hit['rule'], $msg, $c['pls'] ? mailCoord($m['subject'] . "\n" . $m['text']) : null, $m, $c); $res = $r ? 'start' : 'nogroup'; if ($r) $e['inc'] = $r; }
      $db->commit(); }
    catch (Throwable $x) { if ($db->inTransaction()) $db->rollBack(); $res = 'err'; alog('err', 'mail', 'E-Mail-Alarm: Start fehlgeschlagen: ' . $x->getMessage(), ['file' => basename($x->getFile()), 'line' => $x->getLine()]); } }
  $e['res'] = $res; mailHist($e);
  alog($res === 'start' ? 'info' : ($res === 'err' || $res === 'nogroup' ? 'warn' : 'info'), 'mail', 'E-Mail-Alarm: ' . MAIL_RES[$res], array_filter(['src' => $src, 'kind' => $e['kind'] ?? null, 'incident' => $e['inc'] ?? null]));
  return $res; }
// Einsatz starten wie incident/start, ohne Person: Aufgebot = aufbietbare Gruppen des Typs (bzw. die gewählten davon), Alarmeingang = Datum der E-Mail (höchstens Frist age)
function mailStart($k, $rule, $msg, $pls, $m, $c) { global $db, $now; $kid = $k['id'];
  $ids = null; $ig = null;
  if (grpRows(true)) { $g = kindGroups($k); if ($rule['groups'] !== null) $g = array_values(array_intersect($g, $rule['groups'])); $ids = grpMembers($g); if (!$ids) return 0; $ig = ['g' => $g, 'p' => []]; }
  $abs = $ids === null ? absentIds() : array_values(array_intersect(absentIds(), $ids));
  $at = $m['date'] && $m['date'] <= $now ? max($m['date'], $now - $c['age'] * 60) : $now;
  $rec = $k['rec'] && features($kid)['rec'] ? 1 : 0; $air = airCfg()['on'] ? airDef($kid) : null;
  $db->prepare("INSERT INTO incidents(message,lat,lon,alarm_at,created_by,is_exercise,air,kind_id,invite,inv_groups,inv_absent) VALUES(?,?,?,?,?,?,?,?,?,?,?)")->execute([$msg, $pls[0] ?? null, $pls[1] ?? null, $at, null, $k['plans'] ? 1 : 0, $air, $kid, $ids === null ? null : json_encode($ids), $ig === null ? null : json_encode($ig), $abs ? json_encode($abs) : null]);
  $nid = (int)$db->lastInsertId(); if ($rec) setRec($nid, 1);
  logev($nid, null, 'start', 'Einsatz per E-Mail gestartet (' . $k['name'] . ', von ' . $m['from'] . ($rec ? ', mit Aufzeichnung' : '') . ($air ? ', mit Helikoptern' : '') . ($pls ? ', PLS aus der E-Mail' : ', ohne PLS') . '): ' . $msg);
  if ($ig) logev($nid, null, 'invite', 'bietet auf: ' . invText($ig['g'], []) . ' (' . (($n = count($ids)) === 1 ? '1 Person' : $n . ' Personen') . ($abs ? ', davon ' . absText(count($abs)) : '') . ')');
  elseif ($abs) logev($nid, null, 'invite', absText(count($abs)));
  pushAlarm(['id' => $nid, 'kind_id' => $kid, 'message' => $msg], $abs, $ids);
  return $nid; }
// Postfach abrufen: neue E-Mails seit dem letzten Stand (UID), beim ersten Abruf bzw. neuer UIDVALIDITY nur den Stand merken (alte E-Mails lösen nie aus)
function mailPoll($manual = false) { global $now; $c = mailCfg(); if (!mailReady($c)) return ['ok' => 0, 'err' => 'E-Mail-Alarm ist nicht eingerichtet oder ausgeschaltet', 'n' => 0];
  $lf = __DIR__ . '/data/mail.lock'; @mkdir(dirname($lf), 0775, true); $lk = @fopen($lf, 'c'); if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return ['ok' => 0, 'err' => 'Ein Abruf läuft bereits', 'n' => 0, 'busy' => 1];
  $out = ['ok' => 1, 'n' => 0, 'res' => []]; $t = microtime(true);
  try { set_time_limit(90); $im = imapOpen($c, (string)setting('mail_in_pass', '')); $sel = imapSelect($im, $c['folder']);
    $st = explode(':', (string)setting('mail_in_uid', '')); $last = count($st) === 2 && (int)$st[0] === $sel['validity'] ? (int)$st[1] : null;
    if ($last === null) { $u = imapUids($im, 1); $last = max($sel['next'] - 1, $u ? end($u) : 0, 0); $out['init'] = 1; }
    else foreach (array_slice(imapUids($im, $last + 1), 0, MAIL_MAX) as $u) { $raw = imapFetch($im, $u); $last = $u;
      if ($raw !== null) { $r = mailHandle($raw, 'imap'); $out['res'][] = $r; $out['n']++; try { imapCmd($im, "UID STORE $u +FLAGS.SILENT (\\Seen)"); } catch (Throwable $e) {} }
      setSetting('mail_in_uid', $sel['validity'] . ':' . $last); }
    setSetting('mail_in_uid', $sel['validity'] . ':' . $last); imapClose($im); }
  catch (Throwable $e) { $out = ['ok' => 0, 'err' => mb_substr($e->getMessage(), 0, 200), 'n' => $out['n']]; alog('warn', 'mail', 'E-Mail-Alarm: Abruf fehlgeschlagen: ' . $out['err']); }
  setSetting('mail_in_st', json_encode(['at' => $now, 'ok' => $out['ok'], 'err' => $out['err'] ?? null, 'n' => $out['n'], 'ms' => (int)((microtime(true) - $t) * 1000), 'manual' => $manual ? 1 : 0], JSON_UNESCAPED_UNICODE));
  flock($lk, LOCK_UN); fclose($lk); return $out; }
// Abruf im Nachlauf einer Anfrage, höchstens alle every Sekunden (Sperre über das UPDATE, wie anonAuto); Push danach selbst senden, out() hat schon gesendet
function mailAuto() { global $db, $now, $my; $c = mailCfg(); if (!mailReady($c)) return;
  $v = (string)setting('mail_in_at', ''); if ($v === '') setSetting('mail_in_at', '0'); if ((int)$v > $now - $c['every']) return;
  $u = $db->prepare("UPDATE settings SET v=? WHERE k='mail_in_at' AND v=?"); $u->execute([(string)$now, $v === '' ? '0' : $v]); if (!$u->rowCount()) return;
  after(function () { mailPoll(); if (!empty($GLOBALS['pushQ'])) pushFlush(); }); }
// Cron-Job des Hostings (ohne Anmeldung, mit Schlüssel): ?r=mail/poll&key=…
if ($route === 'mail/poll' && isset($_GET['key'])) { if (!mailKeyOk()) fail('Ungültiger Schlüssel', 403);
  $c = mailCfg(); if (!mailReady($c)) fail('E-Mail-Alarm ist nicht eingerichtet oder ausgeschaltet', 409);
  setSetting('mail_in_at', (string)$now); $r = mailPoll(); out(['ok' => $r['ok'], 'n' => $r['n'], 'res' => $r['res'] ?? [], 'err' => $r['err'] ?? null]); }
// Webhook (ohne Anmeldung, mit Schlüssel): rohe E-Mail (RFC 822) als Inhalt eines POST, z. B. aus einer Weiterleitung des Mailservers an ein Skript oder einem E-Mail-Dienst
if ($route === 'mail/hook') { if (!mailKeyOk()) fail('Ungültiger Schlüssel', 403);
  $c = mailCfg(); if (!array_filter($c['kinds'], fn($k) => $k['on'])) fail('Für keinen Einsatztyp ist der E-Mail-Alarm eingeschaltet', 409);
  $raw = file_get_contents('php://input', false, null, 0, 2 * 1048576); if (!is_string($raw) || trim($raw) === '') fail('Leere E-Mail');
  $r = mailHandle($raw, 'hook'); out(['ok' => 1, 'res' => $r, 'text' => MAIL_RES[$r]]); }

/* ---------- Schutz der Anmeldung (Issue #269, #270) ---------- */
// Tokens: in users.token und sessions.token steht nur der SHA-256-Wert, das Gerät erhält den Token selbst.
// Ablauf ohne Verwendung: Browser TOKEN_IDLE_S, App-Sitzungen SESS_IDLE_S (Sitzungen mit Push-Anmeldung laufen nicht ab, sonst endete die Alarmierung still).
// Fehlversuche: höchstens LOGIN_MAX_U je Benutzername und LOGIN_MAX_IP je IP-Adresse in LOGIN_WIN Sekunden, danach 429 mit Retry-After.
const TOKEN_IDLE_S = 90 * 86400; const SESS_IDLE_S = 180 * 86400;
const LOGIN_WIN = 900; const LOGIN_MAX_U = 5; const LOGIN_MAX_IP = 30;
const LOGIN_DUMMY = '$2y$10$yEvao5U2uX9OhO0ITIvmcuQgsPlw6UtzQOnY5Yuru4tbQ8a2lr56e'; // gleiche Rechenzeit bei unbekanntem Benutzernamen
function tokH($t) { return hash('sha256', (string)$t); }
function loginKeys($un) { return ['u:' . mb_substr(mb_strtolower(trim((string)$un)), 0, 120) => LOGIN_MAX_U, 'i:' . (string)($_SERVER['REMOTE_ADDR'] ?? '') => LOGIN_MAX_IP]; }
function loginWait($keys) { global $db; $w = 0; $t0 = time() - LOGIN_WIN; // Sekunden bis zum nächsten Versuch, 0 = erlaubt
  foreach ($keys as $k => $max) { $s = $db->prepare("SELECT at FROM login_fail WHERE k=? AND at>? ORDER BY at DESC"); $s->execute([$k, $t0]); $a = $s->fetchAll(PDO::FETCH_COLUMN);
    if (count($a) >= $max) $w = max($w, (int)$a[$max - 1] + LOGIN_WIN - time()); }
  return max(0, $w); }
function loginGuard($keys) { if ($w = loginWait($keys)) { header('Retry-After: ' . $w); alog('warn', 'auth', 'Anmeldung gesperrt (zu viele Fehlversuche)', ['keys' => count($keys)]); fail('Zu viele Fehlversuche, bitte in ' . max(1, (int)ceil($w / 60)) . ' min erneut versuchen', 429); } }
function loginFail($keys) { global $db; $s = $db->prepare("INSERT INTO login_fail(k,at) VALUES(?,?)"); foreach (array_keys($keys) as $k) $s->execute([$k, time()]);
  $db->prepare("DELETE FROM login_fail WHERE at<?")->execute([time() - 86400]); }
function loginClear($k) { global $db; $db->prepare("DELETE FROM login_fail WHERE k=?")->execute([$k]); }
// Zwei-Faktor-Anmeldung (Issue #284): TOTP nach RFC 6238 (SHA-1, 6 Ziffern, 30 s, wie Google Authenticator, Microsoft Authenticator, Aegis, 1Password …), ohne Bibliothek.
// Einstellung totp {on}: on 0 = niemand kann sie neu einrichten (eingerichtete gelten weiter). Codes ±1 Zeitschritt, jeder höchstens einmal (totp_step).
// Wiederherstellungscodes: TOTP_REC_N Stück, je einmal verwendbar, an Stelle des Codes bei der Anmeldung; Verwaltung (Recht users) kann die 2FA einer Person ausschalten (user/totp/reset).
const TOTP_STEP = 30; const TOTP_REC_N = 10; const TOTP_SETUP_S = 900; const TOTP_B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function b32enc($b) { $bits = ''; foreach (str_split($b) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
  $o = ''; foreach (str_split($bits, 5) as $x) $o .= TOTP_B32[bindec(str_pad($x, 5, '0'))]; return $o; }
function b32dec($s) { $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', (string)$s)); if ($s === '') return ''; $bits = '';
  foreach (str_split($s) as $c) $bits .= str_pad(decbin(strpos(TOTP_B32, $c)), 5, '0', STR_PAD_LEFT);
  $o = ''; foreach (str_split($bits, 8) as $x) if (strlen($x) === 8) $o .= chr(bindec($x)); return $o; }
function totpAt($key, $step) { $h = hash_hmac('sha1', pack('N*', $step >> 32, $step & 0xffffffff), $key, true); $o = ord($h[19]) & 15;
  $n = (((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3])) % 1000000; return str_pad((string)$n, 6, '0', STR_PAD_LEFT); }
// Zeitschritt des passenden Codes (> $last), 0 = falsch
function totpMatch($sec, $code, $last = 0) { $code = preg_replace('/\D/', '', (string)$code); if (strlen($code) !== 6 || (string)$sec === '') return 0;
  $k = b32dec($sec); $t = intdiv(time(), TOTP_STEP); $hit = 0;
  for ($d = -1; $d <= 1; $d++) { $st = $t + $d; if (hash_equals(totpAt($k, $st), $code) && $st > (int)$last) $hit = $st; } return $hit; }
function totpRecNorm($c) { return strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string)$c)); }
function totpRecNew() { $al = 'abcdefghjkmnpqrstuvwxyz23456789'; $r = [];
  for ($i = 0; $i < TOTP_REC_N; $i++) { $x = ''; for ($j = 0; $j < 10; $j++) $x .= $al[random_int(0, strlen($al) - 1)]; $r[] = substr($x, 0, 5) . '-' . substr($x, 5); } return $r; }
function totpRecJson($cs) { return json_encode(array_map(fn($c) => hash('sha256', totpRecNorm($c)), $cs)); }
// Code oder Wiederherstellungscode der Person $u (Zeile aus users) prüfen und verbrauchen: 'totp' | 'rec' | null (falsch oder schon verwendet)
function totpUse($u, $code) { global $db; $id = (int)$u['id'];
  if ($st = totpMatch($u['totp_secret'], $code, (int)($u['totp_step'] ?? 0))) { $s = $db->prepare("UPDATE users SET totp_step=? WHERE id=? AND COALESCE(totp_step,0)<?"); $s->execute([$st, $id, $st]); return $s->rowCount() ? 'totp' : null; }
  $n = totpRecNorm($code); if (strlen($n) !== 10) return null; $h = hash('sha256', $n); $l = json_decode((string)($u['totp_rec'] ?? ''), true) ?: [];
  $i = array_search($h, $l, true); if ($i === false) return null; array_splice($l, $i, 1);
  $s = $db->prepare("UPDATE users SET totp_rec=? WHERE id=? AND totp_rec=?"); $s->execute([json_encode($l), $id, $u['totp_rec']]);
  if (!$s->rowCount()) return null; alog('warn', 'auth', 'Wiederherstellungscode verwendet', ['left' => count($l)]); return 'rec'; }
function totpCfg() { $c = json_decode((string)setting('totp', ''), true); return ['on' => is_array($c) && isset($c['on']) && !$c['on'] ? 0 : 1]; }
// Stand der eigenen 2FA (me.totp): on, at = eingeschaltet seit, rec = verbleibende Wiederherstellungscodes, allowed = darf neu einrichten
function totpMe($id) { global $db; $s = $db->prepare("SELECT totp_secret,totp_at,totp_rec FROM users WHERE id=?"); $s->execute([$id]); $u = $s->fetch() ?: []; $s->closeCursor(); $on = (string)($u['totp_secret'] ?? '') !== '';
  return ['on' => $on ? 1 : 0, 'at' => $on ? (int)$u['totp_at'] : null, 'rec' => $on ? count(json_decode((string)$u['totp_rec'], true) ?: []) : 0, 'allowed' => totpCfg()['on']]; }
// Bezeichnung in der App: Organisation, sonst Host; Konto = Benutzername
function totpUri($sec, $un) { $is = orgInfo()['name'] ?: (string)($_SERVER['HTTP_HOST'] ?? 'Swiftwater Rescue'); $is = str_replace(':', ' ', $is);
  return 'otpauth://totp/' . rawurlencode($is) . ':' . rawurlencode($un) . '?secret=' . $sec . '&issuer=' . rawurlencode($is) . '&algorithm=SHA1&digits=6&period=' . TOTP_STEP; }
// Passwortregeln (Issue #268), Konstanten vor der Route login (pwWeak steht bei den Benutzerfunktionen); einstellbar in pw_rules (Verwaltung → Personen → «Passwortregeln», Recht users)
// min = Mindestlänge, user = nicht der Benutzername, common = nicht in PW_COMMON, classes = so viele der vier Zeichenarten (0 = keine Vorgabe), login = bei der Anmeldung prüfen, words = eigene verbotene Begriffe (Teil des Passworts)
const PW_DEFAULT = ['min' => 10, 'user' => 1, 'common' => 1, 'classes' => 0, 'login' => 1, 'words' => []];
const PW_NUM = ['min' => [4, 128], 'classes' => [0, 4]];
const PW_WORDS_MAX = 200;
function pwIn($v) { $d = PW_DEFAULT; if (!is_array($v)) $v = []; $r = [];
  foreach (PW_NUM as $k => [$lo, $hi]) { $x = $v[$k] ?? $d[$k]; $r[$k] = is_numeric($x) ? max($lo, min($hi, (int)$x)) : $d[$k]; }
  foreach (['user', 'common', 'login'] as $k) $r[$k] = empty($v[$k] ?? $d[$k]) ? 0 : 1;
  $w = $v['words'] ?? []; if (is_string($w)) $w = preg_split('/[\r\n,]+/u', $w); if (!is_array($w)) $w = [];
  $w = array_filter(array_map(fn($x) => mb_strtolower(mb_substr(trim((string)$x), 0, 60)), $w), fn($x) => mb_strlen($x) >= 3);
  $r['words'] = array_slice(array_values(array_unique($w)), 0, PW_WORDS_MAX); return $r; }
function pwCfg() { return pwIn(json_decode(setting('pw_rules', ''), true)); }
function pwPub() { $c = pwCfg(); $c['words'] = $c['words'] ? 1 : 0; unset($c['login']); return $c; } // an die Geräte (Hinweis im Dialog «Passwort ändern»), ohne die Begriffe
const PW_COMMON = ['1234567890', '0123456789', '12345678910', '1234567891', '9876543210', 'qwertzuiop', 'qwertyuiop', 'asdfghjkl', 'passwort123', 'password123', 'password1234', 'passwort1234', 'administrator', 'admin12345', 'admin123456', 'adminadmin', 'swiftwater', 'swiftwater1', 'swiftwaterrescue', 'wasserrettung', 'rettung123', 'sommer2026', 'winter2026', 'iloveyou12', '1111111111', '0000000000', 'aaaaaaaaaa', 'abcdefghij', 'abc1234567', 'letmein123', 'willkommen', 'willkommen1', 'changeme123', 'bitte-aendern'];
if ($route === 'login') {
  $lk = loginKeys($in['username'] ?? ''); loginGuard($lk);
  $st = $db->prepare("SELECT * FROM users WHERE username=? AND active=1"); $st->execute([(string)($in['username'] ?? '')]);
  $u = $st->fetch(); $pwOk = password_verify((string)($in['password'] ?? ''), $u ? (string)$u['pass_hash'] : LOGIN_DUMMY) && $u;
  if (!$pwOk) { loginFail($lk); alog('warn', 'auth', 'Anmeldung fehlgeschlagen', ['username' => mb_substr((string)($in['username'] ?? ''), 0, 60), 'known' => $u ? 1 : 0]); fail('Benutzername oder Passwort falsch', 401); }
  // Issue #284: mit Zwei-Faktor-Anmeldung zusätzlich der Code (otp) bzw. ein Wiederherstellungscode; ohne otp 401 mit otp 1, das Gerät fragt nach dem Code
  if ((string)($u['totp_secret'] ?? '') !== '') { $oc = trim((string)($in['otp'] ?? ''));
    if ($oc === '') out(['error' => 'Bitte den Code aus der Authenticator-App eingeben', 'otp' => 1], 401);
    if (!totpUse($u, $oc)) { loginFail($lk); alog('warn', 'auth', 'Anmeldung fehlgeschlagen (Code der Zwei-Faktor-Anmeldung)', ['username' => mb_substr((string)$u['username'], 0, 60)]); out(['error' => 'Der Code ist falsch oder abgelaufen', 'otp' => 1], 401); } }
  loginClear(array_key_first($lk));
  $db->prepare("DELETE FROM push_native WHERE session_id IN (SELECT id FROM sessions WHERE user_id=? AND last_seen<?)")->execute([$u['id'], time() - SESS_IDLE_S]); // abgelaufene Sitzungen aufräumen (Issue #270)
  $weak = pwCfg()['login'] && pwWeak((string)$in['password'], $u['username']) !== null; // Issue #268: Passwort erfüllt die Regeln nicht = zuerst ein neues setzen
  if ($weak && !(int)$u['must_change']) $db->prepare("UPDATE users SET must_change=1, pw_weak=1 WHERE id=?")->execute([$u['id']]);
  elseif (!$weak && (int)($u['pw_weak'] ?? 0)) $db->prepare("UPDATE users SET must_change=0, pw_weak=0 WHERE id=?")->execute([$u['id']]); // Regeln inzwischen gelockert bzw. Prüfung aus
  $uid = (int)$u['id']; alog('info', 'auth', 'Angemeldet', ['app' => trim((string)($in['device'] ?? '')) !== '' ? 1 : 0, 'platform' => in_array($in['platform'] ?? '', ['android', 'ios'], true) ? $in['platform'] : null]); // Applikationslog (Issue #139)
  $t = bin2hex(random_bytes(24));
  // Native App (Issue #108): mit device eine eigene Gerätesitzung, andere Geräte bleiben angemeldet; höchstens 20 je Person (die ältesten fallen weg)
  $dev = mb_substr(trim(preg_replace('/[\x00-\x1f]/u', ' ', (string)($in['device'] ?? ''))), 0, 80);
  if ($dev !== '') { $pf = in_array($in['platform'] ?? '', ['android', 'ios'], true) ? $in['platform'] : '';
    $db->prepare("INSERT INTO sessions(user_id,token,device,platform,created,last_seen,app_ver) VALUES(?,?,?,?,?,?,?)")->execute([$u['id'], tokH($t), $dev, $pf, time(), time(), appVer($in['app_ver'] ?? '') ?: null]);
    $db->prepare("UPDATE users SET last_login=? WHERE id=?")->execute([time(), $u['id']]);
    $s = $db->prepare("SELECT id FROM sessions WHERE user_id=? ORDER BY last_seen DESC, id DESC"); $s->execute([$u['id']]);
    foreach (array_slice($s->fetchAll(PDO::FETCH_COLUMN), 20) as $x) { $db->prepare("DELETE FROM push_native WHERE session_id=?")->execute([$x]); $db->prepare("DELETE FROM sessions WHERE id=?")->execute([$x]); }
    out(['token' => $t, 'session' => 1]); }
  $db->prepare("UPDATE users SET token=?, token_seen=?, last_login=? WHERE id=?")->execute([tokH($t), time(), time(), $u['id']]);
  out(['token' => $t]);
}

/* ---------- Kartenanbieter (Issue #106) ---------- */
// Katalog der Grundkarten, nur gratis und ohne Schlüssel. kind: sat Luftbild, topo, street, vec (eigene Vektorkarte); url: Vorlage für Leaflet ({s} mit sub),
// max = höchster Zoom der Karte, nat = höchster Zoom des Anbieters (darüber hochskaliert), cover = Abdeckung [s, w, n, e] (null = weltweit),
// def = standardmässig eingeschaltet.
// own = eigene OSM-Karte als PMTiles-Datei im Webroot (MAP_OWN_FILE), nur wählbar, solange die Datei vorhanden ist (scripts/tiles/).
const MAP_CH = [45.8, 5.95, 47.82, 10.5];
const MAP_SOURCES = [
  'swisstopo_sat' => ['name' => 'Luftbild (swisstopo)', 'kind' => 'sat', 'url' => 'https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.swissimage/default/current/3857/{z}/{x}/{y}.jpeg', 'attr' => '&copy; swisstopo', 'max' => 19, 'nat' => 18, 'cover' => MAP_CH, 'def' => 1,
    'site' => 'https://www.swisstopo.admin.ch', 'terms' => 'https://www.geo.admin.ch/de/nutzungsbedingungen', 'lic' => 'OGD, frei nutzbar', 'area' => 'Schweiz und Liechtenstein',
    'note' => 'SWISSIMAGE, Auflösung bis 10 cm. Quellenangabe «© swisstopo» Pflicht, Dienst nach «Fair Use» (keine Massendownloads). Ausserhalb der Schweiz und Liechtensteins leer.'],
  'eox_s2' => ['name' => 'Luftbild weltweit (Sentinel-2)', 'kind' => 'sat', 'url' => 'https://tiles.maps.eox.at/wmts/1.0.0/s2cloudless-2023_3857/default/g/{z}/{y}/{x}.jpg', 'attr' => '<a href="https://s2maps.eu" target="_blank" rel="noopener">Sentinel-2 cloudless</a> by EOX IT Services GmbH (Contains modified Copernicus Sentinel data 2023)', 'max' => 19, 'nat' => 15, 'cover' => null, 'def' => 1,
    'site' => 'https://s2maps.eu', 'terms' => 'https://s2maps.eu', 'lic' => 'CC BY-NC-SA 4.0', 'area' => 'weltweit',
    'note' => 'Satellitenbild ohne Wolken, Auflösung 10 m: Flussläufe, Seen und Wälder sind erkennbar, Häuser und Wege kaum. Nur für nicht-kommerzielle Nutzung, Quellenangabe Pflicht.'],
  'swisstopo' => ['name' => 'Landeskarte (swisstopo)', 'kind' => 'topo', 'url' => 'https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-farbe/default/current/3857/{z}/{x}/{y}.jpeg', 'attr' => '&copy; swisstopo', 'max' => 19, 'nat' => 18, 'cover' => MAP_CH, 'def' => 1,
    'site' => 'https://www.swisstopo.admin.ch', 'terms' => 'https://www.geo.admin.ch/de/nutzungsbedingungen', 'lic' => 'OGD, frei nutzbar', 'area' => 'Schweiz und Liechtenstein',
    'note' => 'Landeskarten farbig. Quellenangabe «© swisstopo» Pflicht, «Fair Use».'],
  'swisstopo_grey' => ['name' => 'Landeskarte grau (swisstopo)', 'kind' => 'topo', 'url' => 'https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-grau/default/current/3857/{z}/{x}/{y}.jpeg', 'attr' => '&copy; swisstopo', 'max' => 19, 'nat' => 18, 'cover' => MAP_CH, 'def' => 0,
    'site' => 'https://www.swisstopo.admin.ch', 'terms' => 'https://www.geo.admin.ch/de/nutzungsbedingungen', 'lic' => 'OGD, frei nutzbar', 'area' => 'Schweiz und Liechtenstein',
    'note' => 'Landeskarten in Graustufen, farbige Marker sind darauf gut lesbar. Quellenangabe «© swisstopo» Pflicht, «Fair Use».'],
  'osm' => ['name' => 'OpenStreetMap', 'kind' => 'street', 'url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', 'attr' => '&copy; OpenStreetMap-Mitwirkende', 'max' => 19, 'nat' => 19, 'cover' => null, 'def' => 1,
    'site' => 'https://www.openstreetmap.org', 'terms' => 'https://operations.osmfoundation.org/policies/tiles/', 'lic' => 'ODbL, Tile Usage Policy', 'area' => 'weltweit',
    'note' => 'Kachelserver der OSM Foundation, Gratisangebot ohne Zusicherung: kein starker Verkehr, kein Vorausladen ganzer Gebiete. Quellenangabe Pflicht.'],
  'osm_hot' => ['name' => 'OSM Humanitarian', 'kind' => 'street', 'url' => 'https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png', 'sub' => 'abc', 'attr' => '&copy; OpenStreetMap-Mitwirkende, Darstellung: Humanitarian OpenStreetMap Team, OSM France', 'max' => 19, 'nat' => 19, 'cover' => null, 'def' => 0,
    'site' => 'https://www.hotosm.org', 'terms' => 'https://www.openstreetmap.fr/fonds-de-carte/', 'lic' => 'CC0 (Darstellung), Daten ODbL', 'area' => 'weltweit',
    'note' => 'Darstellung für humanitäre Einsätze, betrieben von OSM France. «Fair Use», ohne Zusicherung.'],
  'own' => ['name' => 'OSM-Karte (eigener Server)', 'kind' => 'vec', 'vec' => 1, 'url' => 'tiles/osm.pmtiles', 'attr' => '&copy; OpenStreetMap-Mitwirkende, <a href="https://protomaps.com" target="_blank" rel="noopener">Protomaps</a>', 'max' => 19, 'nat' => 15, 'cover' => null, 'def' => 1,
    'site' => 'https://protomaps.com', 'terms' => 'https://www.openstreetmap.org/copyright', 'lic' => 'ODbL', 'area' => 'gemäss Datei',
    'note' => 'Vektorkarte aus OpenStreetMap-Daten als Datei auf dem eigenen Webserver (scripts/tiles/), Gewässer hervorgehoben. Es gehen keine Kartenausschnitte an Dritte. Wählbar, sobald die Datei hochgeladen ist; in der nativen App noch nicht.'],
];
const MAP_DEFAULT = 'swisstopo_sat';
const MAP_OWN_FILE = __DIR__ . '/../tiles/osm.pmtiles';
// Kopf der eigenen PMTiles-Datei (Version 3, 127 Byte): Zoomstufen, Ausschnitt, Kacheltyp; null = keine gültige Datei
function mapOwn() { static $r = false; if ($r !== false) return $r; $r = null; $f = MAP_OWN_FILE;
  if (!is_file($f) || !($h = @fopen($f, 'rb'))) return $r; $b = fread($h, 127); fclose($h);
  if (strlen($b) < 127 || substr($b, 0, 7) !== 'PMTiles' || ord($b[7]) !== 3) return $r;
  $i32 = function ($o) use ($b) { $v = unpack('V', substr($b, $o, 4))[1]; return $v >= 0x80000000 ? $v - 0x100000000 : $v; };
  $r = ['size' => (int)filesize($f), 'mtime' => (int)filemtime($f), 'type' => ord($b[99]), 'minz' => ord($b[100]), 'maxz' => ord($b[101]),
    'bounds' => [round($i32(106) / 1e7, 5), round($i32(102) / 1e7, 5), round($i32(114) / 1e7, 5), round($i32(110) / 1e7, 5)]]; // [s, w, n, e]
  return $r; }
function mapAvail($k) { return $k !== 'own' || (mapOwn() && mapOwn()['type'] === 1); } // 1 = Vektorkacheln (MVT)
// Einstellung maps: order = alle Schlüssel (fehlende hinten angehängt), on = eingeschaltete, def = Standard
function mapsCfg() { $v = json_decode(setting('maps', ''), true); $v = is_array($v) ? $v : []; $ks = array_keys(MAP_SOURCES);
  $order = array_values(array_unique(array_merge(array_values(array_intersect(array_filter((array)($v['order'] ?? []), 'is_string'), $ks)), $ks)));
  $on = is_array($v['on'] ?? null) ? array_values(array_intersect($order, $v['on'])) : array_values(array_filter($order, fn($k) => MAP_SOURCES[$k]['def']));
  $def = is_string($v['def'] ?? null) && in_array($v['def'], $on, true) ? $v['def'] : (in_array(MAP_DEFAULT, $on, true) ? MAP_DEFAULT : ($on[0] ?? MAP_DEFAULT));
  return ['order' => $order, 'on' => $on ?: [MAP_DEFAULT], 'def' => $def]; }
function mapsIn($v) { if (!is_array($v)) fail('Ungültige Einstellung für die Kartenanbieter'); $ks = array_keys(MAP_SOURCES);
  $order = array_values(array_filter((array)($v['order'] ?? []), 'is_string')); $on = array_values(array_unique(array_filter((array)($v['on'] ?? []), 'is_string')));
  if (array_diff($order, $ks) || array_diff($on, $ks)) fail('Unbekannter Kartenanbieter');
  if (!$on) fail('Mindestens ein Kartenanbieter muss eingeschaltet bleiben');
  if (!in_array($v['def'] ?? '', $on, true)) fail('Der Standard muss ein eingeschalteter Kartenanbieter sein');
  return ['order' => array_values(array_unique(array_merge($order, $ks))), 'on' => $on, 'def' => $v['def']]; }
// fürs Frontend: ein Anbieter (bounds [[s, w], [n, e]])
function mapPub($k) { $S = MAP_SOURCES[$k]; $c = $S['cover'];
  if ($k === 'own' && ($o = mapOwn())) { $c = $o['bounds']; $S['nat'] = min($S['nat'], max(1, $o['maxz'])); }
  $r = ['k' => $k, 'label' => $S['name'], 'kind' => $S['kind'], 'url' => $S['url'], 'attr' => $S['attr'], 'max' => $S['max'], 'nat' => $S['nat'], 'bounds' => $c ? [[$c[0], $c[1]], [$c[2], $c[3]]] : null];
  if (!empty($S['sub'])) $r['sub'] = $S['sub']; if (!empty($S['vec'])) $r['vec'] = 1;
  return $r; }
// Anbieter für ein Gerät: global eingeschaltete ohne die des Einsatztyps (kid null = ohne Einsatz), in der eingestellten Reihenfolge; def = Standard des Typs, sonst der globale
function mapsFor($kid = null) { $c = mapsCfg(); $k = $kid !== null ? (kinds()[(int)$kid] ?? null) : null; $off = $k ? $k['map_off'] : [];
  $ks = array_values(array_filter($c['order'], fn($x) => in_array($x, $c['on'], true) && !in_array($x, $off, true) && mapAvail($x)));
  $list = array_map('mapPub', $ks);
  if (!$list) $list[] = mapPub(MAP_DEFAULT);
  $have = array_column($list, 'k'); $def = $k && in_array($k['map_def'] ?? '', $have, true) ? $k['map_def'] : (in_array($c['def'], $have, true) ? $c['def'] : $have[0]);
  return ['maps' => $list, 'map_def' => $def]; }
// Anbieter, die Geräte zurzeit laden können (Lizenzen und Datenschutz in legal.html): je aktivem Einsatztyp bzw. ohne Einsatz
function mapsUsed($ks) { $u = []; $add = function ($r, $kid) use (&$u) { foreach ($r['maps'] as $m) $u[$m['k']][$kid] = 1; };
  $add(mapsFor(null), 'none'); foreach ($ks as $k) $add(mapsFor($k['id']), $k['id']);
  $r = []; foreach (array_keys(MAP_SOURCES) as $k) { if (!isset($u[$k])) continue; $S = MAP_SOURCES[$k];
    $r[] = ['k' => $k, 'name' => $S['name'], 'site' => $S['site'], 'terms' => $S['terms'], 'lic' => $S['lic'], 'area' => $S['area'], 'note' => $S['note'], 'host' => !empty($S['vec']) ? '' : (string)parse_url(str_replace('{s}.', '', $S['url']), PHP_URL_HOST),
      'own' => !empty($S['vec']) ? 1 : 0, 'none' => (int)isset($u[$k]['none']), 'on' => (object)array_map(fn($x) => (int)isset($u[$k][$x['id']]), $ks)]; }
  return $r; }

/* ---------- Funk & Konferenz (Issue #113) ---------- */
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
/* ---------- Impressum, Lizenzen & Datenschutz (Issue #102) ---------- */
// Seite legal.html, ohne Anmeldung. Angaben der Organisation in der Einstellung legal (JSON, LEGAL_FIELDS, legalCfg), geändert über settings/save (Recht legal).
// Dazu der aktuelle Stand der Einstellungen, damit die Datenschutzerklärung stimmt: Funktionen, Overpass, Helikopter, Push, Fristen der Anonymisierung.
const LEGAL_FIELDS = ['org' => [120, 'Organisation'], 'addr' => [400, 'Adresse'], 'contact' => [300, 'Kontakt'], 'resp' => [200, 'Verantwortliche Person'], 'privacy' => [300, 'Kontakt für Datenschutzfragen'],
  'hosting' => [300, 'Hosting'], 'note' => [4000, 'Zusatztext Impressum'], 'privacy_note' => [4000, 'Zusatztext Datenschutz']];
function legalCfg() { $v = json_decode(setting('legal', ''), true); $v = is_array($v) ? $v : []; $r = [];
  foreach (LEGAL_FIELDS as $k => [$n]) $r[$k] = is_string($v[$k] ?? null) ? mb_substr(trim($v[$k]), 0, $n) : '';
  return $r; }
/* ---------- Organisation und Logo in der App (Issue #123) ---------- */
// Logo = Logo des After Action Review (Einstellung aar_logo, Verwaltung → «After Action Review einrichten»), Name = Organisation aus «Rechtliches»,
// sonst die des AAR. Ohne Anmeldung (Anmeldeseite, öffentliche Ansicht, Kontenliste der App): org liefert Name und Stand des Logos (logo = Kurzwert
// zum Neuladen, null = keines), org/logo das Bild selbst (zwischenspeicherbar, die Adresse ändert sich mit dem Stand).
function orgInfo() { $l = (string)setting('aar_logo', ''); $n = legalCfg()['org']; if ($n === '') $n = trim((string)(json_decode((string)setting('aar_cfg', ''), true)['org'] ?? ''));
  return ['name' => mb_substr($n, 0, 120), 'logo' => $l !== '' ? substr(sha1($l), 0, 12) : null]; }
/* ---------- Mehrsprachigkeit (Issue #66) ----------
   Übersetzt wird beim Anzeigen (web/i18n.js, App lib/i18n.dart); der Server liefert deutsche Texte. Ausnahme: Push, den kein Gerät mehr
   übersetzen kann (Web-Push zeigt der Browser, iOS zeigt APNs). pushFlush übersetzt deshalb Titel und Text je Person mit demselben
   Wörterbuch (web/i18n/<Sprache>.json, Schlüssel = deutscher Text, Vorlagen mit {0} …), Sprache = users.lang, sonst die zuletzt angezeigte
   (users.lang_ui aus dem Header X-Lang), sonst die Vorgabe der Organisation (Einstellung lang). */
const LANGS = ['de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'it' => 'Italiano'];
const LANG_AI = ['de' => 'Deutsch in Schweizer Rechtschreibung', 'en' => 'Englisch (English)', 'fr' => 'Französisch (français)', 'it' => 'Italienisch (italiano)'];
function langDefault() { $l = (string)setting('lang', 'de'); return isset(LANGS[$l]) ? $l : 'de'; }
function langOk($l) { return is_string($l) && isset(LANGS[$l]); }
$I18N = [];
function i18nDict($l) { global $I18N; if (isset($I18N[$l])) return $I18N[$l];
  $d = ['ex' => [], 'tp' => []]; $j = $l === 'de' ? null : json_decode((string)@file_get_contents(dirname(__DIR__) . '/i18n/' . $l . '.json'), true);
  if (is_array($j)) foreach ($j as $k => $v) { if (!is_string($v) || $v === '') continue;
    if (!preg_match('/\{\d+\}/', $k)) { $d['ex'][$k] = $v; continue; }
    $lit = preg_split('/\{\d+\}/', $k); preg_match_all('/\{(\d+)\}/', $k, $m); $long = ''; foreach ($lit as $x) if (mb_strlen($x) > mb_strlen($long)) $long = $x;
    if (strlen(preg_replace('/[^A-Za-z]/', '', $long)) < 3) continue;
    $d['tp'][] = ['re' => '/^' . implode('(.*?)', array_map(fn($x) => preg_quote($x, '/'), $lit)) . '$/su', 'idx' => array_map('intval', $m[1]), 'out' => $v, 'long' => $long, 'n' => mb_strlen(implode('', $lit))]; }
  usort($d['tp'], fn($a, $b) => $b['n'] <=> $a['n']);
  return $I18N[$l] = $d; }
// einen Text übersetzen (wie tr in i18n.js), unbekannte bleiben deutsch
function i18nTr($l, $s) { $s = (string)$s; if ($l === 'de' || !langOk($l) || trim($s) === '') return $s;
  if (preg_match('/\n\s*\n/', $s)) return implode("\n\n", array_map(fn($p) => i18nTr($l, $p), preg_split('/\n\s*\n/', $s)));
  $d = i18nDict($l); $k = trim(preg_replace('/[\s\x{00a0}]+/u', ' ', $s));
  if (isset($d['ex'][$k])) return $d['ex'][$k];
  $best = null; $bs = -1; $bn = -1; // wie i18n.js: unter gleich langen Treffern die mit bekannten Teilen
  foreach ($d['tp'] as $t) { if ($best && $t['n'] < $bn) break; if (mb_strlen($k) < $t['n'] || ($t['long'] !== '' && strpos($k, $t['long']) === false) || !preg_match($t['re'], $k, $m)) continue;
    $cap = []; $sc = 0; foreach ($t['idx'] as $i => $n) { $cap[$n] = $m[$i + 1]; $v = trim($m[$i + 1]); if (isset($d['ex'][$v]) || !preg_match('/\pL{2}/u', $v)) $sc++; }
    if ($sc > $bs) { $best = [$t, $cap]; $bs = $sc; $bn = $t['n']; } }
  if ($best) { [$t, $cap] = $best;
    return preg_replace_callback('/\{(\d+)\}/', function ($x) use ($cap, $d) { $v = $cap[(int)$x[1]] ?? $x[0]; $vk = trim($v); if (!isset($d['ex'][$vk])) return $v; preg_match('/^\s*/u', $v, $p); preg_match('/\s*$/u', $v, $q); return $p[0] . $d['ex'][$vk] . $q[0]; }, $t['out']); }
  if (preg_match('/:$/u', $k) && mb_strlen($k) > 2) { $b = i18nTr($l, mb_substr($k, 0, -1)); if ($b !== mb_substr($k, 0, -1)) return $b . ($l === 'fr' ? ' :' : ':'); }
  return $s; }
// Grossbuchstaben (Titel von Push «EINSATZ»): in gemischter Schreibweise übersetzen, dann wieder gross
function i18nUp($l, $s) { return mb_strtoupper(i18nTr($l, $s)); }
// Sprache der laufenden Anfrage (für den AI-Assistenten): eigene Wahl, sonst Header X-Lang, sonst Vorgabe
function reqLang() { global $me; $l = $me['lang'] ?? null; if (langOk($l)) return $l; $h = (string)($_SERVER['HTTP_X_LANG'] ?? ''); return langOk($h) ? $h : langDefault(); }
if ($route === 'org') out(orgInfo() + ['version' => verPub(false), 'lang' => langDefault()]);
if ($route === 'org/logo') { $l = (string)setting('aar_logo', '');
  if (!preg_match('~^data:(image/(?:png|jpeg));base64,([A-Za-z0-9+/=]+)$~', $l, $m) || ($b = base64_decode($m[2], true)) === false) { http_response_code(404); exit; }
  $et = '"' . substr(sha1($l), 0, 16) . '"'; header('ETag: ' . $et); header('Cache-Control: public, max-age=86400');
  if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $et) { http_response_code(304); exit; }
  header('Content-Type: ' . $m[1]); header('Content-Length: ' . strlen($b)); header('X-Content-Type-Options: nosniff'); echo $b; exit; }
if ($route === 'legal') {
  // Funktionen und Anonymisierungsfristen je aktivem Einsatztyp (Issue #90): kinds = Spalten, on/days = {Typ-ID: Wert}
  $air = airCfg(); $ks = kindsActive(); $fk = array_map(fn($k) => features($k['id']), $ks);
  // AI-Assistent (Issue #111): Einstellung direkt lesen, AI_DEFAULT steht erst weiter unten; Datenschutz je Einsatztyp (fehlt = an, früher ein Wert für alle)
  $ai = json_decode((string)setting('ai', ''), true); $ai = is_array($ai) ? $ai : []; $aiPv = $ai['provider'] ?? 'openai'; $aiU = trim((string)($ai['base_url'] ?? ''));
  $aiOn = !empty($ai['on']) && trim((string)($ai['model'] ?? '')) !== '' && ($aiPv === 'anthropic' ? (string)setting('ai_key', '') !== '' : $aiU !== '');
  $aiP = fn($p) => (object)array_map(fn($k) => is_array($ai[$p] ?? null) ? (int)($ai[$p][(string)$k['id']] ?? 1) : (int)($ai[$p] ?? 1), $ks);
  out(['ai' => ['on' => $aiOn ? 1 : 0, 'host' => $aiOn ? ($aiPv === 'anthropic' && $aiU === '' ? 'api.anthropic.com' : (string)(parse_url($aiU, PHP_URL_HOST) ?: '')) : '', 'anon' => $aiP('anon'), 'round_loc' => $aiP('round_loc')],
    'cfg' => legalCfg(), 'org_info' => orgInfo(), 'updated' => (int)setting('legal_at', '0'), 'version' => verPub(false),
    'kinds' => array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color']], $ks)),
    'features' => array_map(fn($k) => ['k' => $k, 'name' => FEATURES[$k], 'on' => (object)array_map(fn($f) => $f[$k], $fk)], array_keys(FEATURES)),
    'overpass' => ['servers' => overpassActive(), 'ttl' => (int)setting('overpass_ttl', '120'), 'postgis' => pgReady() ? 1 : 0, 'pgapi' => pgaReady() ? 1 : 0, 'order' => array_values(array_filter(waterOrder(), fn($k) => waterReady()[$k]))],
    'phone' => phoneCfg(), // Direktanruf (Issue #44)
    'geo_linked' => (int)$db->query("SELECT COUNT(*) FROM places WHERE src_ref IS NOT NULL AND active=1")->fetchColumn(), // aus OpenStreetMap übernommene feste Standorte (Issue #182)
    'hydro' => (object)array_map(fn($f) => $f['hydro'], $fk), // Pegel & Abfluss (Issue #125) je Einsatztyp
    'hydro_src' => array_values(array_map(fn($k) => ['k' => $k] + HYDRO_SOURCES[$k], array_keys(array_filter(hydroCfg()['src'])))), // eingeschaltete Quellen in der Reihenfolge des Vorrangs
    'air_home' => (int)$air['home_km'], 'maps' => mapsUsed($ks), // Kartenanbieter (Issue #106): none = ohne Einsatz, on = je Einsatztyp
    'air' => ['on' => (int)$air['on'], 'public' => (int)$air['public'], 'replay' => (int)$air['replay'], 'src' => array_map(fn($k) => ['name' => AIR_SOURCES[$k]['name'], 'site' => AIR_SOURCES[$k]['site']], $air['src'])],
    'veh' => (function () use ($fk) { $c = beaconCfg(); return ['on' => array_filter($fk, fn($f) => $f['veh']) ? 1 : 0, 'home' => $c['home'], 'home_vis' => $c['home_vis'], 'assign' => $c['assign'] && array_filter($fk, fn($f) => $f['veh'] && $f['vehp']) ? 1 : 0, 'public' => $c['public']]; })(), // Fahrzeuge (Issue #177)
    'voice' => (function () use ($ks, $fk) { $vc = voiceCfg(); $ep = voiceTrEp(); // Funk & Konferenz (Issue #113): Medienserver und Transkriptionsdienst als Empfänger, Aufbewahrung je Einsatztyp
      return ['lk' => voiceLkReady() ? (string)(parse_url(preg_replace('~^ws~i', 'http', $vc['lk']['url']), PHP_URL_HOST) ?: '') : '', 'tr' => $ep ? $ep['host'] : '',
        'kinds' => (object)array_map(fn($k) => ['on' => $fk[$k['id']]['voice'], 'conf' => $vc['kinds'][$k['id']]['conf'], 'tr' => $vc['kinds'][$k['id']]['tr'], 'keep' => VOICE_KEEP[$vc['kinds'][$k['id']]['keep']], 'guests' => $vc['kinds'][$k['id']]['guests']], $ks)]; })(),
    'push' => pushOk() ? 1 : 0, 'push_native' => fcmOk() ? 1 : 0, 'applog_days' => applogDays(),
    'fed' => (function () { global $db; try { return array_map(fn($p) => ['name' => $p['name'], 'host' => (string)(parse_url($p['url'], PHP_URL_HOST) ?: '')], $db->query("SELECT name, url FROM fed_partners WHERE active=1 ORDER BY name")->fetchAll()); } catch (Throwable $e) { return []; } })(), // Partnerorganisationen (Issue #60) als Empfänger in gemeinsamen Einsätzen
    'mail_in' => array_filter(mailCfg()['kinds'], fn($k) => $k['on']) ? 1 : 0, // E-Mail-Alarm (Issue #65)
     'anon' => array_map(fn($k, $c) => ['k' => $k, 'name' => ANON_STEPS[$k][0], 'on' => $c['on'], 'days' => (object)array_intersect_key($c['days'], $ks)], array_keys(anonCfg()), anonCfg())]);
}

// Öffentliche Ansicht (Public Mode): ohne Anmeldung, nur lesend, nur mit dem geheimen Link der Einsatzleitung (k = public_token).
// Geliefert wird nur, was zum Zuschauen nötig ist: keine Profilbilder, keine Benutzer-IDs; das Einsatzprotokoll (mit Nachrichten) nur mit public_log (Issue #54).
// Anonym (public_anon=1): statt Namen nur Spezialrolle bzw. Einrückoption, Rettlinge nummeriert und ohne Beschreibung.
function pubIncident() { global $db; $k = (string)($_GET['k'] ?? '');
  $s = $db->prepare("SELECT * FROM incidents WHERE public_token=?"); $s->execute([$k]); $inc = $s->fetch(); $s->closeCursor();
  if (!preg_match('/^[0-9a-f]{32}$/', $k) || !$inc || !feature($inc, 'pub')) fail('Dieser Link ist ungültig oder die öffentliche Ansicht wurde beendet.', 404);
  return $inc; }
// Gewässernetz fürs Suchgebiet: nur um einen PLS des Suchgebiets (la/lo, siehe plsSources) des laufenden Einsatzes, Radius m wie in der Einsatz-App (netRadius), gleicher Cache
if ($route === 'public/net') {
  $inc = pubIncident(); if ($inc['ended_at'] !== null) fail('Der Einsatz ist beendet.', 404);
  if (!feature($inc, 'area')) fail('Das Suchgebiet ist ausgeschaltet.', 403);
  $r = (int)(ceil(min(max(5000, (float)($_GET['m'] ?? 0)), 30000) / 1000) * 1000);
  $la = (float)($_GET['la'] ?? 0); $lo = (float)($_GET['lo'] ?? 0);
  $src = array_values(array_filter(plsSources($inc, incRes($inc)), fn($s) => abs($s['lat'] - $la) < 1e-6 && abs($s['lon'] - $lo) < 1e-6))[0] ?? fail('Kein PLS für das Suchgebiet', 404);
  $x = ['around' => [$r, $src['lat'], $src['lon']]]; overpassServe(overpassQuery($x), overpassArea($x));
}
// Helikopter in der öffentlichen Ansicht (Issue #73): nur mit Einstellung public, gleicher Cache wie die Einsatz-App
if ($route === 'public/air') {
  $inc = pubIncident(); if ($inc['ended_at'] !== null) fail('Der Einsatz ist beendet.', 404);
  if (!airInc($inc) || !airCfg()['public']) fail('Helikopter werden in der öffentlichen Ansicht nicht gezeigt.', 403);
  out(airServe($inc));
}
if ($route === 'public/state') {
  // vorbereitete Übung (Issue #29): Der Link gilt schon vor dem Start; bis dahin nur Titel und «noch nicht begonnen», ohne Aufgebotsmeldung
  $k = (string)($_GET['k'] ?? ''); $s = $db->prepare("SELECT title,kind_id FROM ex_plans WHERE public_token=? AND active=1 AND incident_id IS NULL"); $s->execute([$k]); $wp = $s->fetch(); $s->closeCursor();
  if ($wp && preg_match('/^[0-9a-f]{32}$/', $k)) out(kindAdd(['waiting' => 1, 'title' => $wp['title'], 'kind_id' => $wp['kind_id'], 'now' => $now]));
  $inc = pubIncident(); if ($inc['plan_id'] !== null) { exAuto($inc); $inc = pubIncident(); }
  $pi = ['message' => $inc['message'], 'kind_name' => kindOf($inc)['name'], 'kind_color' => kindOf($inc)['color'], 'alarm_at' => (int)$inc['alarm_at'], 'ended_at' => $inc['ended_at'] === null ? null : (int)$inc['ended_at']];
  if ($inc['ended_at'] !== null) out(['incident' => $pi, 'now' => $now]);
  $id = (int)$inc['id']; $anon = (int)$inc['public_anon'] === 1; $c = $anon ? anonCtx($id) : null; // anonym: Rettlinge wie im anonymisierten Protokoll nummeriert (Issue #54)
  $pi += ['lat' => $inc['lat'] === null ? null : (float)$inc['lat'], 'lon' => $inc['lon'] === null ? null : (float)$inc['lon'], 'pls_at' => plsAt($inc), 'flow_ms' => $inc['flow_ms'] === null ? null : (float)$inc['flow_ms']];
  $roles = array_map(fn($r) => ints($r, ['id', 'is_post']), $db->query("SELECT id,name,color,is_post FROM roles ORDER BY id")->fetchAll());
  $rn = array_column($roles, 'name', 'id');
  $ps = $db->prepare("SELECT p.id pid,p.role_id,p.lat,p.lon,p.loc_at,u.name,m.name mode_name FROM participants p JOIN users u ON u.id=p.user_id LEFT JOIN modes m ON m.code=p.mode WHERE p.incident_id=? AND p.mode<>'declined' AND p.left_at IS NULL ORDER BY p.id");
  $ps->execute([$id]); $parts = [];
  foreach ($ps->fetchAll() as $p) { // id = Teilnahme (participants.id), stabil fürs Folgen, keine Benutzer-ID
    $rid = $p['role_id'] === null ? null : (int)$p['role_id'];
    $parts[] = ['id' => (int)$p['pid'], 'name' => $anon ? ($rid !== null && isset($rn[$rid]) ? $rn[$rid] : ($p['mode_name'] ?: 'Einsatzkraft')) : $p['name'], 'mode_name' => $p['mode_name'], 'role_id' => $rid,
                'lat' => $p['lat'] === null ? null : (float)$p['lat'], 'lon' => $p['lon'] === null ? null : (float)$p['lon'], 'loc_at' => $p['loc_at'] === null ? null : (int)$p['loc_at']];
  }
  foreach (feature($inc, 'ext') ? incExternals($id) : [] as $e) // externe Einsatzkräfte (Issue #39): id negativ, damit sie sich nicht mit Teilnahmen überschneidet; ohne Beschreibung
    $parts[] = ['id' => -$e['id'], 'name' => $anon ? ($e['role_id'] !== null && isset($rn[$e['role_id']]) ? $rn[$e['role_id']] : 'Externe Einsatzkraft') : $e['name'], 'mode_name' => 'Extern', 'role_id' => $e['role_id'], 'lat' => $e['lat'], 'lon' => $e['lon'], 'loc_at' => $e['moved'] ?? $e['created'], 'ext' => 1, 'color' => $e['color']];
  $po = $db->prepare("SELECT id,kind,name,color,pts,sym FROM pois WHERE incident_id=? AND removed IS NULL ORDER BY id"); $po->execute([$id]);
  $pois = !feature($inc, 'poi') ? [] : array_map(fn($p) => symRow(['pts' => json_decode($p['pts'], true) ?: []] + ints($p, ['id'])), $po->fetchAll());
  $res = [];
  foreach (incRes($inc) as $n => $r) $res[] = ['name' => $anon ? ($c['r'][$r['id']] ?? 'Rettling ' . ($n + 1)) : $r['name'], 'descr' => $anon ? null : $r['descr']] + array_intersect_key($r, array_flip(['id', 'lat', 'lon', 'loc_at', 'rescued_at', 'pls_lat', 'pls_lon', 'pls_at']));
  $stops = array_map(fn($x) => ['lat' => $x['lat'], 'lon' => $x['lon'], 'pts' => $x['pts'], 'line' => $x['line']], incStops($inc)); // Flusssperren (Issue #182): nur die Lage, ohne Namen
  out(['incident' => $pi, 'sources' => plsSources($inc, $res), 'stops' => $stops, 'anon' => $anon ? 1 : 0, 'roles' => $roles, 'participants' => $parts, 'pois' => $pois, 'rescuees' => $res, 'coord_sys' => setting('coord_sys', 'lv95'), 'speed_unit' => speedDefault(), 'features' => features($inc['kind_id']), 'flow_area' => flowAreaPub($inc, features($inc['kind_id'])), 'air' => airInc($inc) && airCfg()['public'] ? 1 : 0] + mapsFor($inc['kind_id']) + ['veh' => beaconCfg()['public'] && feature($inc, 'veh') ? vehState($inc, true) : null, 'log' => (int)$inc['public_log'] ? array_slice(logRows($id, false, $anon), 0, 300) : null, 'now' => $now]); // features: Fenster «Ansicht» (Issue #48); log: Einsatzprotokoll live, neueste zuerst, anonym wie die Ansicht (Issue #54, public_log)
}

require __DIR__ . '/flow.php'; // Fliessgeschwindigkeit an den Messstationen (Issue #254): Kennlinien, Vorhersage, Abschnitte, Meldungen, flowRoute()
require __DIR__ . '/docs.php'; // Dokumentenablage (Issue #229): Tabellen, Routen ohne Anmeldung (ext/doc, guest/docs), docRoute()
require __DIR__ . '/wtime.php'; // Wasserzeit-Überwachung (Issue #241): Tabelle water_time, wtState, wtLoc, wtRoute()
require __DIR__ . '/concepts.php'; // Einsatzkonzepte (Issue #260): Tabellen, ccRoute(), ccCheck/ccState im Polling

// Funk für Externe (Issue #113): Gastseite funk.html?k=<token> ohne Anmeldung, nur der Kanal des Links; keine Karte, keine Standorte, Einsatzkräfte nur mit Spezialrolle bzw. Einrückoption
if (strncmp($route, 'guest/', 6) === 0) {
  [$g, $inc] = voiceGuest(); $gl = $g['label'] . ' (extern)'; $ch = (int)$g['channel_id'];
  if (!in_array($ch, array_column(voiceIncCh($inc), 'id'), true)) fail('Der Kanal dieses Links ist im Einsatz nicht mehr aktiv.', 403);
  $conf = voiceConfOn($inc);
  if ($route === 'guest/state') { // vs = Stand des letzten Abrufs (Durchsagen inkrementell), vc = in der Konferenz verbunden (1) bzw. nicht (0, verlässt sie)
    if ($g['opened_at'] === null) { $db->prepare("UPDATE voice_guests SET opened_at=? WHERE id=?")->execute([$now, $g['id']]); logev($inc['id'], null, 'voiceguest', 'Link für Externe «' . $g['label'] . '» erstmals geöffnet'); }
    if (isset($_GET['vc'])) voiceConfSet($inc, 'g' . $g['id'], null, $g['id'], $gl, (int)$_GET['vc'] && $conf ? $ch : 0);
    $vs = (int)($_GET['vs'] ?? 0); $k = kindOf($inc);
    out(['label' => $g['label'], 'speak' => $g['speak'] && voiceKind($inc)['guest_speak'] ? 1 : 0, 'ch' => ['id' => $ch, 'name' => $g['ch_name']], 'conf' => $conf ? 1 : 0, 'ann' => voiceAnnOn($inc) ? 1 : 0, 'max_s' => voiceCfg()['max_s'],
      'incident' => ['message' => $inc['message'], 'kind_name' => $k['name'], 'kind_color' => $k['color'], 'alarm_at' => (int)$inc['alarm_at']],
      'voice' => voiceRows($inc['id'], 'AND v.channel_id=? AND v.upd>=?' . ($vs ? '' : ' AND v.id>(SELECT COALESCE(MAX(id),0)-100 FROM voice WHERE incident_id=v.incident_id)'), [$ch, $vs], true),
      'conf_list' => array_values(array_map(fn($c) => $c['user_id'] !== null ? ['name' => voiceAnonName($inc, $c['user_id']), 'user_id' => null] + $c : $c, array_filter(voiceConfList($inc['id']), fn($c) => $c['ch'] === $ch))), 'now' => $now,
      'sos' => feature($inc, 'sos') && sosCfg()['conf'] ? array_map(fn($r) => ['id' => (int)$r['id'], 'at' => (int)$r['at'], 'name' => voiceAnonName($inc, (int)$r['user_id'])], sosActive($inc['id'])) : []]); } // Einsatzkräfte ohne Namen; Notruf (Issue #240) mit Ton im Kanal, ohne Standort
  if ($route === 'guest/voice') { if (!$g['speak'] || !voiceKind($inc)['guest_speak']) fail('Über diesen Link darf nur zugehört werden.', 403);
    if (!voiceAnnOn($inc)) fail('Durchsagen sind ausgeschaltet', 403);
    $s = $db->prepare("SELECT COUNT(*) c, MAX(created) m FROM voice WHERE guest_id=? AND created>?"); $s->execute([$g['id'], $now - 3600]); $x = $s->fetch(); $s->closeCursor();
    if ((int)$x['c'] >= VOICE_GUEST_H || (int)$x['m'] > $now - 2) fail('Zu viele Durchsagen, bitte kurz warten.', 429);
    $vid = voiceStore($inc, $ch, null, $g['id'], $gl, $in);
    if (($l = voiceLvl($inc)) !== 'none') pushTo(voiceHearers($inc, $ch), ['t' => 'Durchsage «' . $g['ch_name'] . '»', 'b' => $gl . ' (' . voiceDur((int)($in['dur'] ?? 0)) . ')', 'tag' => 'v:' . $vid] + pushLvl($l));
    out(['ok' => true, 'id' => $vid]); }
  if ($route === 'guest/voice/get') { $s = $db->prepare("SELECT * FROM voice WHERE id=? AND incident_id=? AND channel_id=?"); $s->execute([(int)($_GET['id'] ?? 0), $inc['id'], $ch]); $v = $s->fetch(); $s->closeCursor();
    if (!$v || !($p = voicePath($v)) || !is_file($p)) fail('Aufnahme nicht gefunden', 404);
    header('Content-Type: ' . $v['mime']); header('Content-Length: ' . filesize($p)); header('Cache-Control: private, max-age=86400'); readfile($p); exit; }
  if ($route === 'guest/voice/join') { if (!$conf) fail('Die Live-Konferenz ist nicht eingerichtet.', 403);
    $gsp = $g['speak'] && voiceKind($inc)['guest_speak'] ? 1 : 0; $gm = voiceMuted($inc['id'], $ch, 'g' . $g['id']) ? 1 : 0;
    out(['url' => voiceCfg()['lk']['url'], 'token' => voiceLkToken(voiceRoom($inc['id'], $ch), 'g' . $g['id'], $gl, $gsp && !$gm), 'room' => voiceRoom($inc['id'], $ch), 'speak' => $gsp, 'muted' => $gm]); }
  fail('Unbekannte Route', 404);
}

require __DIR__ . '/fed.php'; // Verbund eigenständiger Server (Issue #60)
$tok = (string)($_SERVER['HTTP_X_TOKEN'] ?? ''); $sid = null; // $sid = Gerätesitzung der nativen App (Issue #108), null = Anmeldung über users.token (Browser)
$ucols = 'u.id,u.username,u.name,u.photo,u.exercise_mode,u.must_change,u.pw_weak,u.coord_sys,u.speed_unit,u.nav_app,u.place_view,u.ai_modes,u.hydro,u.beacon,u.phone,u.lang,u.lang_ui';
$tokh = tokH($tok); // Issue #270: gespeichert ist nur der Hash
$me = null; if ($tok !== '') { $st = $db->prepare("SELECT $ucols, u.token_seen FROM users u WHERE u.token=? AND u.active=1"); $st->execute([$tokh]); $me = $st->fetch() ?: null; $st->closeCursor();
  if ($me) { $ts = (int)$me['token_seen']; unset($me['token_seen']);
    if ($ts && $ts < $now - TOKEN_IDLE_S) { $db->prepare("UPDATE users SET token=NULL WHERE id=?")->execute([$me['id']]); $me = null; alog('info', 'auth', 'Anmeldung im Browser abgelaufen'); } // zu lange nicht verwendet
    elseif ($ts < $now - 600) $db->prepare("UPDATE users SET token_seen=? WHERE id=?")->execute([$now, $me['id']]); } } // Lesezugriff sofort beenden, nicht erst am Ende des Requests
if (!$me && $tok !== '') { $st = $db->prepare("SELECT $ucols, s.id sid, s.last_seen, s.app_ver, (SELECT COUNT(*) FROM push_native n WHERE n.session_id=s.id) np FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token=? AND u.active=1"); $st->execute([$tokh]); $me = $st->fetch() ?: null; $st->closeCursor();
  if ($me && !(int)$me['np'] && (int)$me['last_seen'] < $now - SESS_IDLE_S) { $db->prepare("DELETE FROM sessions WHERE id=?")->execute([$me['sid']]); $me = null; alog('info', 'auth', 'Sitzung der App abgelaufen'); } // Issue #270
  if ($me) { $sid = (int)$me['sid']; unset($me['np']); if ((int)$me['last_seen'] < $now - 600) $db->prepare("UPDATE sessions SET last_seen=? WHERE id=?")->execute([$now, $sid]);
    $av = appVer($_SERVER['HTTP_X_APP_VERSION'] ?? ''); if ($av !== '' && $av !== (string)$me['app_ver']) $db->prepare("UPDATE sessions SET app_ver=? WHERE id=?")->execute([$av, $sid]); // Version der App nachführen (Issue #175)
    unset($me['sid'], $me['last_seen'], $me['app_ver']); } }
// signierte Anfrage eines Partnerservers (fed/*): ohne Konto, nur die Routen in fedServe
if (!$me && strncmp($route, 'fed/', 4) === 0 && !empty($_SERVER['HTTP_X_FED_KEY'])) { $FED = fedAuth(); $me = ['id' => 0, 'username' => '', 'name' => 'System', 'photo' => null, 'exercise_mode' => 0, 'must_change' => 0, 'pw_weak' => 0, 'coord_sys' => null, 'speed_unit' => null, 'nav_app' => null, 'place_view' => null, 'ai_modes' => null, 'hydro' => null, 'beacon' => 0, 'phone' => null]; }
if (!$me) fail('Nicht angemeldet', 401);
if ($uid0 = (int)($me['id'] ?? 0)) { $hl = (string)($_SERVER['HTTP_X_LANG'] ?? ''); if (langOk($hl) && $hl !== (string)($me['lang_ui'] ?? '')) $db->prepare("UPDATE users SET lang_ui=? WHERE id=?")->execute([$hl, $uid0]); } // angezeigte Sprache für Push (Issue #66)
unset($me['lang_ui']);
$me = ints($me, ['id', 'exercise_mode', 'must_change', 'beacon', 'pw_weak']); $me['place_view'] = (object)placeView($me['place_view'] ?? null); unset($me['is_admin'], $me['is_planner']); $uid = $me['id'];
$me['ai_modes'] = json_decode((string)$me['ai_modes'], true) ?: []; // AI-Assistent (Issue #111): gewählter Modus je Funktion
$me['hydro'] = array_values(array_filter((array)(json_decode((string)$me['hydro'], true) ?: []), 'is_string')); // persönliche Messstationen (Issue #125)
// Benutzerrollen und Rechte (Issue #63): Vereinigung aller Rollen; is_admin = hat die Rolle Systemadministrator (alle Rechte)
$me['uroles'] = userRoles($uid); $me['is_admin'] = (int)array_reduce($me['uroles'], fn($c, $r) => $c || $r['sys'] === 'admin', false); $me['perms'] = permsOf($me['uroles']);
// Nach einem Zurücksetzen durch die Verwaltung ist nur der Passwortwechsel erlaubt
if ($me['must_change'] && !in_array($route, ['me', 'me/password', 'logout'])) fail('Bitte zuerst ein eigenes Passwort setzen', 403);

/* ---------- Hilfsfunktionen ---------- */
function ints($r, $ks) { foreach ($ks as $k) if (isset($r[$k])) $r[$k] = (int)$r[$k]; return $r; }
function floats($r, $ks) { foreach ($ks as $k) if (isset($r[$k])) $r[$k] = (float)$r[$k]; return $r; }
// Rechte (Issue #63): can() prüft ein Recht der angemeldeten Person, need() lehnt ohne ab
function can($p) { global $me; return in_array($p, $me['perms'], true); }
function need(...$ps) { foreach ($ps as $p) if (can($p)) return; fail('Dafür fehlt dir das Recht «' . (permsAll()[$ps[0]][1] ?? $ps[0]) . '»', 403); }
// Übungen vorbereiten (Issue #29): Recht ex_plan
function planner() { return can('ex_plan'); }
function plannerOnly() { need('ex_plan'); }
// Log und Replay eines Einsatzes: Administratoren alle, Übungsleiter die Durchführungen vorbereiteter Übungen (Verwaltung → Übungen),
// Teilnehmende ihre beendeten Einsätze (Issue #61, «Meine Einsätze», Einstellung my_runs). Rückgabe: 0 = Verwaltung, 1 = teilgenommen, mit allen Daten,
// 2 = teilgenommen, nur anonym ausser sich selbst. Endgültig anonymisierte Daten (rp_anon, log_anon) bleiben für alle anonym.
const MY_RUNS = ['off' => 'Ausgeschaltet', 'anon' => 'Anonymisiert (ausser sich selbst)', 'full' => 'Mit allen Daten'];
function myRuns() { $v = setting('my_runs', 'anon'); return isset(MY_RUNS[$v]) ? $v : 'anon'; }
// Knöpfe in «Meine Einsätze» (Einstellung my_btns); noch nicht gespeichert: Word und PDF wie in der Einrichtung des After Action Review (dl, Freigegeben), der Rest an
const MY_BTNS = ['log' => 'Log', 'replay' => 'Replay', 'aar' => 'After Action Review ansehen', 'docx' => 'After Action Review als Word', 'pdf' => 'After Action Review als PDF'];
function myBtns() { $v = json_decode(setting('my_btns', '') ?: 'null', true); $dl = aarCfg()['dl']; $r = []; foreach (MY_BTNS as $k => $_) $r[$k] = is_array($v) && isset($v[$k]) ? (int)!empty($v[$k]) : (isset($dl[$k]) ? (int)$dl[$k]['rel'] : 1); return $r; }
// Für Einsatzkräfte gibt es nur «anonymisiert»: Jede Stufe ausser track macht Log und Replay in «Meine Einsätze» anonym, auch bei my_runs full
function anonAny($i) { return $i['rp_anon'] !== null || (int)$i['log_anon'] || (int)$i['view_anon'] || (int)$i['txt_anon'] || (int)$i['part_anon']; }
function myAar() { $b = myBtns(); return $b['aar'] || $b['docx'] || $b['pdf']; } // Word und PDF entstehen im Browser aus denselben Daten wie die Ansicht
function myPart($id) { global $db, $uid; $s = $db->prepare("SELECT 1 FROM participants p JOIN incidents i ON i.id=p.incident_id WHERE p.incident_id=? AND p.user_id=? AND p.mode<>'declined' AND i.ended_at IS NOT NULL"); $s->execute([$id, $uid]); $r = (bool)$s->fetch(); $s->closeCursor(); return $r; }
// my=1 (Meine Einsätze): Ansicht als Einsatzkraft, auch für Administratoren und Übungsleiter, also nur eigene Einsätze gemäss my_runs
function incView($id) { global $db; $my = !empty($_GET['my']); if (can('stats') && !$my) return 0;
  if (planner() && !$my) { $s = $db->prepare("SELECT plan_id FROM incidents WHERE id=?"); $s->execute([$id]); $r = $s->fetch(); if ($r && $r['plan_id'] !== null) return 0; }
  if (myRuns() !== 'off' && myPart($id)) return myRuns() === 'full' ? 1 : 2;
  fail($my ? 'Kein Zugriff auf diesen Einsatz' : 'Dafür fehlt dir das Recht «' . PERMS['stats'][1] . '»', 403); }
// Benutzerrollen einer Person [{id, name, sys}] und die Rechte daraus (Administrator: alle aus PERMS)
function userRoles($u) { global $db; $s = $db->prepare("SELECT r.id,r.name,r.perms,r.sys FROM user_uroles x JOIN uroles r ON r.id=x.urole_id WHERE x.user_id=? ORDER BY r.id"); $s->execute([$u]);
  $r = array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'sys' => $x['sys'], 'perms' => rolePerms($x)], $s->fetchAll()); $s->closeCursor(); return $r; }
function rolePerms($r) { return $r['sys'] === 'admin' ? array_keys(permsAll()) : array_values(array_intersect(array_keys(permsAll()), json_decode($r['perms'] ?? '[]', true) ?: [])); }
function permsOf($roles) { $p = []; foreach ($roles as $r) $p = array_merge($p, $r['perms']); return array_values(array_intersect(array_keys(permsAll()), $p)); }
// Nur Rechte vergeben oder entziehen, die man selbst hat (sonst könnte sich jemand mit «Benutzer verwalten» zum Administrator machen)
function permsMine($ps) { global $me; return !array_diff($ps, $me['perms']); }
function uroleRow($id) { global $db; $s = $db->prepare("SELECT * FROM uroles WHERE id=?"); $s->execute([(int)$id]); $r = $s->fetch(); $s->closeCursor(); return $r ?: null; }
// Wer die Rolle Systemadministrator hat und aktiv ist; mindestens eine Person muss bleiben
function adminCount() { global $db; return (int)$db->query("SELECT COUNT(DISTINCT u.id) c FROM users u JOIN user_uroles x ON x.user_id=u.id JOIN uroles r ON r.id=x.urole_id WHERE u.active=1 AND r.sys='admin'")->fetch()['c']; }
// Benutzer bearbeiten (Name, Passwort, Rollen, deaktivieren) nur, wenn er keine Rechte hat, die man selbst nicht hat
function userEditable($id) { return permsMine(permsOf(userRoles($id))); }
// Konten, die irgendwo in Einsatz- oder Übungsdaten vorkommen (dürfen nie gelöscht werden, nur deaktiviert)
function usersUsed() { global $db; $q = []; foreach (['participants' => 'user_id', 'messages' => 'from_user', 'incident_log' => 'user_id', 'incidents' => 'created_by', 'track' => 'user_id', 'rescuee_marks' => 'user_id', 'pois' => 'created_by', 'rescuees' => 'created_by', 'externals' => 'created_by', 'ex_plans' => 'created_by', 'ex_injects' => 'released_by', 'voice' => 'user_id'] as $t => $c) $q[] = "SELECT $c u FROM $t WHERE $c IS NOT NULL";
  foreach (['loc_by', 'rescued_by'] as $c) $q[] = "SELECT $c u FROM rescuees WHERE $c IS NOT NULL";
  return array_flip(array_map('intval', $db->query("SELECT DISTINCT u FROM (" . implode(' UNION ', $q) . ") x")->fetchAll(PDO::FETCH_COLUMN))); }
function needUserEditable($id) { if (!userEditable($id)) fail('Diese Person hat Rechte, die du selbst nicht hast; nur jemand mit diesen Rechten kann sie bearbeiten', 403); }
// Profilbild (Issue #267): nur PNG, JPEG, WebP oder GIF als Base64-Data-URL
function photoOk($v) { return is_string($v) && preg_match('~^data:image/(png|jpeg|webp|gif);base64,[A-Za-z0-9+/]+={0,2}$~', $v) === 1; }
// Passwortregeln (Issue #268) gemäss pw_rules (pwCfg): Mindestlänge, nicht der Benutzername, kein häufiges Passwort (PW_COMMON, ohne Gross-/Kleinschreibung), eigene Begriffe, Zeichenarten
function pwWeak($p, $un = '') { // Grund als Text, null = in Ordnung
  if (!is_string($p) || $p === '') return 'Das Passwort darf nicht leer sein';
  $c = pwCfg();
  if (mb_strlen($p) < $c['min']) return 'Das Passwort muss mindestens ' . $c['min'] . ' Zeichen lang sein';
  $l = mb_strtolower($p);
  if ($c['user'] && $un !== '' && $l === mb_strtolower((string)$un)) return 'Das Passwort darf nicht der Benutzername sein';
  if ($c['common'] && (in_array($l, PW_COMMON, true) || preg_match('/^(.)\1+$/u', $p))) return 'Dieses Passwort ist zu häufig, bitte ein anderes wählen';
  foreach ($c['words'] as $w) if (mb_strpos($l, $w) !== false) return 'Das Passwort enthält einen nicht erlaubten Begriff';
  if ($c['classes'] && preg_match('/\p{Ll}/u', $p) + preg_match('/\p{Lu}/u', $p) + preg_match('/\p{N}/u', $p) + preg_match('/[^\p{L}\p{N}]/u', $p) < $c['classes'])
    return 'Das Passwort muss mindestens ' . $c['classes'] . ' der Zeichenarten Kleinbuchstaben, Grossbuchstaben, Ziffern und Sonderzeichen enthalten';
  return null; }
function pwCheck($p, $un = '') { if (($w = pwWeak($p, $un)) !== null) fail($w); }
// Einsatztypen (Issue #90): alle Zeilen, auch gelöschte (bisherige Einsätze behalten ihre Einstellungen); $KINDS = Zwischenspeicher je Anfrage
$KINDS = null;
function kinds() { global $db, $KINDS; if ($KINDS === null) { $KINDS = []; foreach ($db->query("SELECT * FROM inc_kinds ORDER BY pos, name")->fetchAll() as $k) { $k = ints($k, ['id', 'pos', 'active', 'deleted', 'mode_up', 'rec', 'air', 'persons', 'open_all', 'plans', 'sec', 'ref']); if ($k['sec'] === 1) { $k['alarm'] = 'none'; $k['mode_up'] = 0; } elseif (!$k['sec']) $k['ref'] = 0; foreach (['feat_off', 'grp_off', 'grp_def', 'map_off'] as $c) $k[$c] = json_decode($k[$c] ?? '[]', true) ?: []; $k['snd_own'] = $k['snd']; $k['snd'] = $k['snd'] ?? sndDefault(); $KINDS[$k['id']] = $k; } } return $KINDS; }
function kindsActive() { return array_filter(kinds(), fn($k) => $k['active'] && !$k['deleted']); }
function kindOf($inc) { $ks = kinds(); return $ks[(int)($inc['kind_id'] ?? 0)] ?? reset($ks); }
function kindAdd($r) { $k = kindOf($r); $r['kind_id'] = $k['id']; $r['kind_name'] = $k['name']; $r['kind_color'] = $k['color']; return $r; }
// fürs Frontend: was Startformular, Menü und Filter brauchen; air null = Hauptschalter aus
function kindPub($k) { return ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color'], 'alarm' => $k['alarm'], 'alarm_name' => ALARM_LEVELS[$k['alarm']][0] ?? $k['alarm'], 'mode_up' => $k['mode_up'], 'msg_lvl' => kindLvl($k, 'msg'), 'end_lvl' => kindLvl($k, 'end'), 'rec' => $k['rec'], 'air' => airCfg()['on'] ? $k['air'] : null, 'grp_off' => $k['grp_off'], 'grp_def' => $k['grp_def'], 'persons' => $k['persons'], 'open_all' => $k['open_all'], 'plans' => $k['plans'], 'sec' => $k['sec'], 'ref' => $k['ref'], 'snd' => $k['snd'] ?? null, 'can' => can($k['perm']) && kindMember($k) ? 1 : 0, 'no_grp' => can($k['perm']) && !kindMember($k) ? 1 : 0, 'features' => features($k['id'])]; }
function kindsPub() { return array_values(array_map('kindPub', kindsActive())); }
// Einsatztyp beim Start; ohne kind_id wie früher is_exercise (Geräte mit noch nicht neu geladener App)
function kindStart($in) { $ks = kinds(); $k = null; if (isset($in['kind_id'])) $k = $ks[(int)$in['kind_id']] ?? null; else foreach ($ks as $x) if ($x['perm'] === (empty($in['is_exercise']) ? 'inc_start' : 'ex_start')) $k = $x;
  if (!$k || $k['deleted'] || !$k['active']) fail('Unbekannter oder deaktivierter Einsatztyp'); return $k; }
// Einsatztyp einer vorbereiteten Übung: der eingetragene, sonst der erste, der vorbereitete Übungen erlaubt
function planKind($p) { $k = kinds()[(int)($p['kind_id'] ?? 0)] ?? null; if ($k && $k['plans'] && $k['active'] && !$k['deleted']) return $k; foreach (kindsActive() as $x) if ($x['plans']) return $x; return null; }
// Rechte: je Einsatztyp eines zum Starten, dann die festen aus PERMS
function permsAll() { static $p = null; if ($p === null) { $p = []; foreach (kinds() as $k) if (!$k['deleted']) $p[$k['perm']] = ['Einsatz-App', '«' . $k['name'] . '» starten', $k['sec'] === 1 ? 'Sekundäreinsatz «' . $k['name'] . '» starten (ohne Alarm; welche Einsatzgruppen, legt die Benutzerrolle fest)' : ($k['sec'] ? 'Freies Ereignis «' : 'Einsatztyp «') . $k['name'] . '» auslösen (Alarmstufe ' . (ALARM_LEVELS[$k['alarm']][0] ?? $k['alarm']) . '; welche Einsatzgruppen, legt die Benutzerrolle fest)']; $p += PERMS; } return $p; }
// Alarmstufe für eine Person: die des Einsatztyps; Personen mit Übungsmodus kritisch, wenn der Typ das vorsieht
function alarmLvl($inc, $exm) { $k = kindOf($inc); return $exm && $k['mode_up'] ? 'crit' : (isset(ALARM_LEVELS[$k['alarm']]) ? $k['alarm'] : 'crit'); }
// Stufe je Meldungstyp (Issue #168): msg = Nachrichten (auch «aus Einsatz entfernt»), end = Einsatzende; Werte aus ALARM_LEVELS, «Keine» = keine Meldung.
// NULL = Vorgabe aus der Alarmstufe wie vor #168: Leise bei Alarm Leise/Keine, sonst Normal. Der Übungsmodus betrifft nur den Alarm.
function lvlDef($alarm) { return in_array($alarm, ['low', 'none'], true) ? 'low' : 'normal'; }
function kindLvl($k, $t) { $v = $k[$t . '_lvl'] ?? null; return is_string($v) && isset(ALARM_LEVELS[$v]) ? $v : lvlDef($k['alarm'] ?? 'crit'); }
function noteLvl($inc, $t) { return kindLvl(kindOf($inc), $t); }
// Push-Angaben zur Stufe (crit, stay, silent), gleich für Alarm, Nachrichten und Einsatzende
function pushLvl($l) { return ['crit' => $l === 'crit' ? 1 : 0, 'stay' => $l === 'high' ? 1 : 0, 'silent' => $l === 'low' ? 1 : 0]; }
function critical($inc) { global $me; return alarmLvl($inc, $me['exercise_mode']) === 'crit'; }
function part($incId, $u = null) { global $db, $uid; $s = $db->prepare("SELECT * FROM participants WHERE incident_id=? AND user_id=?"); $s->execute([$incId, $u ?? $uid]); return $s->fetch(); }
function isActivePart($incId) { $p = part($incId); return $p && $p['mode'] !== 'declined' && $p['left_at'] === null; }
// Einsatzleitung: Spezialrolle mit is_lead oder Einrückoption mit lead_rights (z. B. Koordinator KP Rück)
function isLead($incId) {
  global $db; $p = part($incId);
  if (!$p || $p['left_at'] !== null || $p['mode'] === 'declined') return false;
  if (leadMode($p['mode'])) return true;
  if ($p['role_id'] === null) return false;
  $s = $db->prepare("SELECT is_lead FROM roles WHERE id=?"); $s->execute([$p['role_id']]); $r = $s->fetch();
  return $r && (int)$r['is_lead'];
}
function leadMode($code) { $m = modeRow($code); return $m && (int)$m['lead_rights']; }
// Einsatzleitung nur mit Teilnahme (Einrückoption gewählt, nicht abgelehnt/ausgetreten, Issue #82); die Übungsleitung auch ohne
function canManage($inc) { global $uid; return exLead($inc) || isActivePart((int)$inc['id']) && (can('inc_lead') || (int)$inc['created_by'] === $uid || isLead((int)$inc['id'])); }
// Vorbereitete Übung eines Einsatzes (Issue #29) und ob die angemeldete Person sie leitet (Übungsleitung: Rechte der Einsatzleitung, wird nicht alarmiert, kann zusätzlich teilnehmen)
// Feste Standorte (Issue #96): permanente bei scharfen Einsätzen und spontanen Übungen alle aktiven; bei vorbereiteten Übungen die gewählten (ex_plans.places, JSON, NULL = alle) plus die eigenen der Übung
// Bereich (Polygon) statt Punkt: pts = JSON [[lat, lon], …] mit 3–200 Eckpunkten, lat/lon = Mitte (für Navigation und Startansicht); NULL = Punkt
// Linie (Issue #134, z. B. Fahrrinne): line = 1, pts mit 2–200 Punkten in Zeichenreihenfolge, lat/lon = Punkt auf halber Länge
function placeRow($r) { $r = floats(ints($r, ['id', 'plan_id', 'active', 'sort', 'line']), ['lat', 'lon']); $r['cat_id'] = $r['cat_id'] === null ? null : (int)$r['cat_id']; $r['line'] = empty($r['line']) ? 0 : 1;
  $p = $r['pts'] === null ? null : json_decode($r['pts'], true); $r['pts'] = is_array($p) && count($p) >= ($r['line'] ? 2 : 3) ? array_map(fn($q) => [(float)$q[0], (float)$q[1]], $p) : null; if (!$r['pts']) $r['line'] = 0;
  // Issue #182: Eigenschaften (IDs), Quelle (src_ref, Stand des Abgleichs: src_state changed|gone, src_diff, src_new = neuer Stand der Quelle), src_chk = zuletzt geprüft
  $r['props'] = array_values(array_map('intval', array_filter((array)json_decode((string)($r['props'] ?? ''), true), 'is_numeric')));
  foreach (['src_data', 'src_new', 'src_diff'] as $k) if (array_key_exists($k, $r)) $r[$k] = $r[$k] === null ? null : json_decode($r[$k], true);
  foreach (['src_at', 'src_chk'] as $k) if (array_key_exists($k, $r) && $r[$k] !== null) $r[$k] = (int)$r[$k];
  return $r; }
// Navigationspunkte je Standort (Issue #182): [{lat, lon, note}] in der Reihenfolge der Verwaltung
function placeNav($ids) { global $db; $ids = array_values(array_unique(array_map('intval', $ids))); if (!$ids) return [];
  $r = []; foreach ($db->query("SELECT place_id,lat,lon,note FROM place_nav WHERE place_id IN (" . implode(',', $ids) . ") ORDER BY place_id, sort, id")->fetchAll() as $n) $r[(int)$n['place_id']][] = ['lat' => (float)$n['lat'], 'lon' => (float)$n['lon'], 'note' => (string)($n['note'] ?? '')];
  return $r; }
function placeNavIn($v) { if (!is_array($v)) fail('Ungültige Navigationspunkte'); if (count($v) > PLACE_NAV_MAX) fail('Höchstens ' . PLACE_NAV_MAX . ' Navigationspunkte je Standort');
  return array_map(function ($q) { if (!is_array($q) || !isset($q['lat'], $q['lon'])) fail('Ungültiger Navigationspunkt'); [$la, $lo] = llIn($q['lat'], $q['lon']); return [$la, $lo, mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($q['note'] ?? ''))), 0, 120)]; }, array_values($v)); }
function placeNavSet($id, $nav) { global $db; $db->prepare("DELETE FROM place_nav WHERE place_id=?")->execute([(int)$id]); $i = $db->prepare("INSERT INTO place_nav(place_id,lat,lon,note,sort) VALUES(?,?,?,?,?)");
  foreach ($nav as $n => [$la, $lo, $no]) $i->execute([(int)$id, $la, $lo, $no === '' ? null : $no, $n]); }
// Rechte für feste Standorte: permanente mit cfg_map (bzw. $geo: Übernahme aus Geodaten mit Recht geo), einer vorbereiteten Übung mit ex_plan, nur vor deren Start
function placeAllowed($pid, $geo = false) { global $db; if ($pid === null) { if (!$geo) need('cfg_map'); return; }
  plannerOnly(); $s = $db->prepare("SELECT incident_id FROM ex_plans WHERE id=? AND active=1"); $s->execute([$pid]); $p = $s->fetch() ?: fail('Übung nicht gefunden', 404); if ($p['incident_id'] !== null) fail('Die Übung wurde bereits gestartet'); }
// fester Standort anlegen ($old null) oder ändern, liefert die ID. Felder: name, descr, abbr, color, lat/lon bzw. pts (line), active, cat_id, props, nav;
// src = Objekt aus den Geodaten (nur beim Anlegen: Verknüpfung mit der Quelle, Stand für den Abgleich; Lage aus dem Objekt, falls nicht übergeben)
function placeSave($in, $old, $pid) { global $db, $now;
  $src = !$old && is_array($in['src'] ?? null) ? $in['src'] : null; $multi = null;
  if (!$old && is_array($in['srcs'] ?? null)) { // mehrere Objekte zu einem Standort zusammengefasst: Lage und Name aus dem Formular, Quelle = alle Objekte
    $multi = array_values($in['srcs']); if (count($multi) < 2 || count($multi) > GEO_MERGE_MAX) fail('Zusammenfassen: 2–' . GEO_MERGE_MAX . ' Objekte');
    foreach ($multi as $o) if (!is_array($o) || !preg_match('/^[NWRX]\d{1,15}$/', (string)($o['ref'] ?? '')) || !isset(GEO_KINDS[$o['kind'] ?? '']) || !is_numeric($o['lat'] ?? null) || !is_numeric($o['lon'] ?? null)) fail('Ungültiges Objekt der Geodaten');
    if (count(array_unique(array_column($multi, 'ref'))) !== count($multi)) fail('Ein Objekt ist doppelt ausgewählt'); $src = null; }
  if ($src) { if (!preg_match('/^[NWRX]\d{1,15}$/', (string)($src['ref'] ?? '')) || !isset(GEO_KINDS[$src['kind'] ?? ''])) fail('Ungültiges Objekt der Geodaten');
    if (!isset($in['lat']) && !isset($in['pts'])) { if (!empty($src['pts'])) { $in['pts'] = $src['pts']; $in['line'] = $src['line'] ?? 0; } else { $in['lat'] = $src['lat'] ?? null; $in['lon'] = $src['lon'] ?? null; } }
    if (trim((string)($in['name'] ?? '')) === '') $in['name'] = geoName($src); }
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $de = mb_substr(trim((string)($in['descr'] ?? '')), 0, 500); [$ab, $co] = extStyle($in);
  $ln = !empty($in['line']) ? 1 : 0; // Linie (Issue #134, z. B. Fahrrinne): pts mit 2–200 Punkten
  $pts = null; if (!empty($in['pts'])) { $pts = placePts($in['pts'], $ln); $ll = $ln ? lineMid($pts) : [round(array_sum(array_column($pts, 0)) / count($pts), 7), round(array_sum(array_column($pts, 1)) / count($pts), 7)]; } // Bereich: Mitte = Schwerpunkt der Eckpunkte, Linie: Punkt auf halber Länge
  elseif ($ln) fail('Eine Linie braucht 2–200 Punkte');
  elseif (!isset($in['lat'], $in['lon']) || $in['lat'] === '' || $in['lon'] === '') fail('Standort fehlt'); else $ll = llIn($in['lat'], $in['lon']);
  $pj = $pts ? json_encode($pts) : null; if ($pts) $ab = null; // Bereiche und Linien haben kein Kürzel (nur Marker zeigen es)
  $ac = $pid !== null || !array_key_exists('active', $in) || !empty($in['active']) ? 1 : 0;
  $cid = null; if (!empty($in['cat_id'])) { $s = $db->prepare("SELECT id FROM place_cats WHERE id=?"); $s->execute([(int)$in['cat_id']]); $cid = $s->fetchColumn() ? (int)$in['cat_id'] : fail('Kategorie nicht gefunden', 404); }
  $pr = array_key_exists('props', $in) ? json_encode(placePropsIn($in['props'])) : ($old ? $old['props'] : null); $nav = array_key_exists('nav', $in) ? placeNavIn($in['nav']) : null;
  if ($old) { $db->prepare("UPDATE places SET name=?,descr=?,abbr=?,color=?,lat=?,lon=?,active=?,cat_id=?,pts=?,line=?,sort=?,props=? WHERE id=?")->execute([$nm, $de, $ab, $co, $ll[0], $ll[1], $ac, $cid, $pj, $ln, ($old['cat_id'] === null ? null : (int)$old['cat_id']) === $cid ? $old['sort'] : null, $pr, (int)$old['id']]); $id = (int)$old['id']; } // andere Kategorie: dort ans Ende
  else { $db->prepare("INSERT INTO places(plan_id,name,descr,abbr,color,lat,lon,active,cat_id,pts,line,props,src_ref,src_kind,src_data,src_at,src_chk) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
      ->execute([$pid, $nm, $de, $ab, $co, $ll[0], $ll[1], $ac, $cid, $pj, $ln, $pr, $src ? $src['ref'] : ($multi ? implode(',', array_column($multi, 'ref')) : null), $src ? $src['kind'] : ($multi ? $multi[0]['kind'] : null),
        $src ? json_encode(geoSnapIn($src), JSON_UNESCAPED_UNICODE) : ($multi ? json_encode(['multi' => array_map('geoSnapIn', $multi)], JSON_UNESCAPED_UNICODE) : null), $src || $multi ? $now : null, $src || $multi ? $now : null]);
    $id = (int)$db->lastInsertId(); }
  if ($nav !== null) placeNavSet($id, $nav);
  return $id; }
// Vorschlag für den Namen eines Objekts: OSM-Name, sonst Art und Gewässer (z. B. «Wehr / Schwelle Aare»)
function geoName($it) { $n = trim((string)($it['name'] ?? '')); if ($n !== '') return $n; $k = GEO_KINDS[$it['kind'] ?? ''][0] ?? 'Objekt'; return trim($k . (!empty($it['water']) ? ' ' . $it['water'] : '')); }
// Eigenschaften fester Standorte (Issue #182), effect: PLACE_EFFECTS
function placeProps($all = false) { global $db; return array_map(fn($r) => ints($r, ['id', 'sort', 'active']), $db->query("SELECT id,name,icon,color,effect,sort,active FROM place_props" . ($all ? '' : ' WHERE active=1') . " ORDER BY " . SORT_ORDER)->fetchAll()); }
function placePropsIn($v) { $ok = array_column(placeProps(), 'id'); return array_values(array_intersect($ok, array_map('intval', array_filter((array)$v, 'is_numeric')))); }
// wirksame Flusssperren eines Einsatzes: feste Standorte des Einsatzes mit einer Eigenschaft der Wirkung stop, solange die Einsatzleitung sie berücksichtigt (stop_on) und nicht einzeln ausgenommen (stop_off)
function stopOff($inc) { $v = $inc['stop_off'] ?? null; return array_values(array_map('intval', array_filter(is_array($v) ? $v : (array)json_decode((string)$v, true), 'is_numeric'))); } // auch schon umgewandelt (incident/state)
function incStops($inc, $pl = null) { if (!feature($inc, 'area') || !(int)($inc['stop_on'] ?? 1)) return [];
  $eff = array_column(array_filter(placeProps(), fn($p) => $p['effect'] === 'stop'), 'name', 'id'); if (!$eff) return []; $off = stopOff($inc); $r = [];
  foreach ($pl ?? incPlaces($inc) as $f) { $why = array_values(array_intersect_key($eff, array_flip($f['props']))); if (!$why || in_array($f['id'], $off, true)) continue;
    $r[] = ['id' => $f['id'], 'name' => $f['name'], 'why' => $why[0], 'lat' => $f['lat'], 'lon' => $f['lon'], 'pts' => $f['pts'], 'line' => $f['line']]; }
  return $r; }
function placePts($v, $line = false) { $n = $line ? 2 : 3; if (!is_array($v) || count($v) < $n || count($v) > 200) fail($line ? 'Eine Linie braucht 2–200 Punkte' : 'Ein Bereich braucht 3–200 Eckpunkte'); return array_map(fn($q) => is_array($q) && count($q) === 2 ? llIn($q[0], $q[1]) : fail('Ungültige Koordinaten'), array_values($v)); }
// Punkt auf halber Länge einer Linie (Navigation, Liste)
function lineMid($pts) { $d = [0]; for ($i = 1; $i < count($pts); $i++) $d[] = $d[$i - 1] + hav($pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1]);
  $h = end($d) / 2; for ($i = 1; $i < count($pts); $i++) if ($d[$i] >= $h) { $f = $d[$i] > $d[$i - 1] ? ($h - $d[$i - 1]) / ($d[$i] - $d[$i - 1]) : 0;
    return [round($pts[$i - 1][0] + ($pts[$i][0] - $pts[$i - 1][0]) * $f, 7), round($pts[$i - 1][1] + ($pts[$i][1] - $pts[$i - 1][1]) * $f, 7)]; }
  return [$pts[0][0], $pts[0][1]]; }
// Kategorien fester Standorte: def_on = Standard eingeblendet; prio = im Fenster «Markierungen» immer zuoberst, unabhängig vom Einsatzgebiet; pro Person übersteuert in users.place_view (JSON {Kategorie-ID: 0|1}, '0' = ohne Kategorie)
// Reihenfolge (sort, in der Verwaltung mit ↑/↓): Kategorien untereinander, Standorte innerhalb ihrer Kategorie; NULL (noch nie verschoben, neu) nach den sortierten, nach Name
// SORT_ORDER steht weiter oben (bei PLACE_EFFECTS), weil public/state die Flusssperren braucht
function placeCats() { global $db; return array_map(fn($r) => ints($r, ['id', 'def_on', 'prio']), $db->query("SELECT id,name,def_on,prio FROM place_cats ORDER BY " . SORT_ORDER)->fetchAll()); }
// Eintrag $id in der Liste (Abfrage $sql mit $args, liefert id in der geltenden Reihenfolge) um eine Stelle verschieben ($dir -1/1) und die ganze Liste neu nummerieren
function sortMove($tbl, $sql, $args, $id, $dir) { global $db; $s = $db->prepare($sql); $s->execute($args); $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
  $i = array_search($id, $ids, true); if ($i === false) fail('Nicht gefunden', 404); $j = $i + ($dir < 0 ? -1 : 1);
  if ($j >= 0 && $j < count($ids)) { [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
  $u = $db->prepare("UPDATE $tbl SET sort=? WHERE id=?"); $db->beginTransaction(); foreach ($ids as $n => $x) $u->execute([$n + 1, $x]); $db->commit(); }
// zusätzlich lbl = Namen auf der Karte (0 = nur beim Darüberfahren/im Popup)
function placeView($v) { $o = []; foreach ((array)(is_string($v) ? json_decode($v, true) : $v) as $k => $x) if (preg_match('/^\d{1,9}$/', (string)$k)) $o[(string)(int)$k] = empty($x) ? 0 : 1; elseif ($k === 'lbl') $o['lbl'] = empty($x) ? 0 : 1; return $o; }
function placesOf($planId, $src = false) { global $db; $s = $db->prepare("SELECT id,plan_id,cat_id,name,descr,abbr,color,lat,lon,pts,line,active,sort,props,src_ref,src_kind" . ($src ? ',src_data,src_new,src_state,src_diff,src_at,src_chk' : '') . " FROM places WHERE plan_id" . ($planId === null ? ' IS NULL' : '=?') . " ORDER BY " . SORT_ORDER); $s->execute($planId === null ? [] : [(int)$planId]);
  $r = array_map('placeRow', $s->fetchAll()); $nv = placeNav(array_column($r, 'id')); foreach ($r as &$f) $f['nav'] = $nv[$f['id']] ?? []; unset($f); return $r; } // $src: Stand des Abgleichs mitliefern (Verwaltung)
function placeSel($p) { $v = $p['places'] ?? null; return $v === null ? null : array_values(array_map('intval', (array)json_decode($v, true))); }
function incPlaces($inc) { if (!feature($inc, 'place')) return [];
  $pl = array_values(array_filter(placesOf(null), fn($r) => $r['active']));
  if (!empty($inc['plan_id']) && ($p = exPlan($inc))) { $sel = placeSel($p); if ($sel !== null) $pl = array_values(array_filter($pl, fn($r) => in_array($r['id'], $sel, true)));
    $pl = array_merge($pl, placesOf((int)$p['id'])); }
  return array_map(fn($r) => array_diff_key($r, ['active' => 1]), $pl); }
/* ---------- Fahrzeuge mit BLE-Beacons (Issue #177) ---------- */
// Fahrzeugarten (veh_kinds): persons = nimmt Personen auf, carries = welche Arten es aufnimmt bzw. zieht, je mit Höchstzahl ({Art-ID: Anzahl|null}, null = unbegrenzt),
// carry_max = insgesamt höchstens so viele aufgenommene Fahrzeuge (NULL = nur je Art begrenzt, z. B. eine Anhängerkupplung für zwei Anhängerarten),
// water = Wasserfahrzeug. Fahrzeuge (vehicles): cap übersteuert carries der Art (NULL = wie die Art), dann gilt cap_max statt carry_max; lat/lon/seen_at = Standort (bei einem Verbund der ganzen Kette),
// own_* = letzte eigene Sichtung (für die Trennung über die Distanz), carrier_id = worauf bzw. woran es hängt (Verlauf in veh_links).
// Ein aufgenommenes Fahrzeug nimmt selbst keine Personen auf.
function beaconUuid($s) { $s = strtoupper(trim((string)$s)); if (preg_match('/^[0-9A-F]{32}$/', $s)) $s = substr($s, 0, 8) . '-' . substr($s, 8, 4) . '-' . substr($s, 12, 4) . '-' . substr($s, 16, 4) . '-' . substr($s, 20);
  return preg_match('/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/', $s) ? $s : null; }
function beaconNorm($v) { $c = BEACON_DEFAULT; $v = is_array($v) ? $v : [];
  foreach (['home', 'public', 'assign', 'link'] as $k) if (array_key_exists($k, $v)) $c[$k] = empty($v[$k]) ? 0 : 1;
  foreach (BEACON_NUM as $k => [$a, $b]) if (isset($v[$k]) && is_numeric($v[$k])) $c[$k] = max($a, min($b, (int)round((float)$v[$k])));
  if (isset($v['app'], VEH_APP[$v['app']])) $c['app'] = $v['app'];
  if (isset($v['home_vis'], VEH_HOME[$v['home_vis']])) $c['home_vis'] = $v['home_vis'];
  $c['uuid'] = beaconUuid($v['uuid'] ?? '') ?? '';
  $c['uuids'] = array_slice(array_values(array_unique(array_filter(array_map('beaconUuid', is_array($v['uuids'] ?? null) ? $v['uuids'] : []), fn($u) => $u !== null && $u !== $c['uuid']))), 0, 5);
  return $c; }
function beaconCfg() { if (isset($GLOBALS['BCFG'])) return $GLOBALS['BCFG']; $c = beaconNorm(json_decode((string)setting('beacon', ''), true));
  if ($c['uuid'] === '') { $h = bin2hex(random_bytes(16)); $h[12] = '4'; $c['uuid'] = beaconUuid($h); setSetting('beacon', json_encode($c)); } // Version 4 (zufällig)
  return $GLOBALS['BCFG'] = $c; }
function beaconIn($v) { if (!is_array($v)) fail('Ungültige Einstellung');
  if (beaconUuid($v['uuid'] ?? '') === null) fail('Die UUID hat nicht die Form XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX');
  $u = is_array($v['uuids'] ?? null) ? $v['uuids'] : []; foreach ($u as $x) if (beaconUuid($x) === null) fail('Ungültige weitere UUID: ' . mb_substr((string)$x, 0, 40));
  if (count($u) > 5) fail('Höchstens 5 weitere UUIDs');
  unset($GLOBALS['BCFG']); return beaconNorm($v); }
function vehCarries($v) { $v = is_string($v) ? json_decode($v, true) : $v; $o = [];
  foreach (is_array($v) ? $v : [] as $k => $n) if (preg_match('/^\d{1,9}$/', (string)$k)) $o[(string)(int)$k] = $n === null || $n === '' ? null : max(1, min(99, (int)$n));
  return $o; }
function vehMaxIn($n) { return $n === null || $n === '' ? null : max(1, min(99, (int)$n)); } // Gesamtzahl: leer = nur je Art begrenzt
function vehKinds($all = true) { global $db; $r = [];
  foreach ($db->query("SELECT * FROM veh_kinds ORDER BY " . SORT_ORDER)->fetchAll() as $k) { if (!$all && !(int)$k['active']) continue;
    $k = ints($k, ['id', 'persons', 'water', 'active', 'sort', 'carry_max']); $k['carries'] = (object)vehCarries($k['carries']); $k['sym'] = VEH_ICONS[$k['icon'] ?? ''] ?? '🚐'; $r[] = $k; }
  return $r; }
function vehRow($v) { $v = floats(ints($v, ['id', 'kind_id', 'major', 'minor', 'active', 'sort', 'seen_at', 'seen_inc', 'seen_rssi', 'seen_uid', 'own_at', 'carrier_id', 'carrier_at', 'carrier_manual', 'lone_n', 'trip_at', 'fast_at', 'cap_max', 'batt', 'batt_at', 'batt_mv']), ['lat', 'lon', 'acc', 'own_lat', 'own_lon', 'trip_lat', 'trip_lon']);
  $v['cap'] = $v['cap'] === null ? null : vehCarries($v['cap']); return $v; }
// $del: auch gelöschte (nur fürs Replay, sie bleiben dort mit Name und Art)
function vehAll($del = false) { global $db; return array_map('vehRow', $db->query("SELECT * FROM vehicles" . ($del ? '' : ' WHERE COALESCE(deleted,0)=0') . " ORDER BY " . SORT_ORDER)->fetchAll()); }
// Fahrzeuge, die in Einsätzen vorkommen (Sichtungen oder Verbund im Einsatz, als Fahrzeug oder Träger): Löschen markiert sie nur als gelöscht
function vehUsed() { global $db; return array_map('intval', $db->query("SELECT vehicle_id FROM vehicle_seen UNION SELECT vehicle_id FROM veh_links WHERE incident_id IS NOT NULL UNION SELECT carrier_id FROM veh_links WHERE incident_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN)); }
// MAC-Adresse «AA:BB:CC:DD:EE:FF» (Trennzeichen frei), sonst null
function macIn($v) { $h = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string)$v)); return strlen($h) === 12 ? implode(':', str_split($h, 2)) : null; }
// Batteriestand der Beacons (Issue #224, Frame «Device Info» von DX-Smart oder Eddystone-TLM): [{id, pct, mac?, mv?}]; mv = Spannung aus TLM (sonst NULL); lernt die MAC, solange beim Fahrzeug keine eingetragen ist
function vehBatt($list) { global $db, $now; if (!is_array($list) || !$list) return 0; $by = vehById(); $n = 0;
  foreach (array_slice($list, 0, 50) as $b) { $id = (int)($b['id'] ?? 0); $p = $b['pct'] ?? null; if (!isset($by[$id]) || !is_numeric($p) || $p < 0 || $p > 100) continue;
    $m = macIn($b['mac'] ?? ''); $learn = $m !== null && empty($by[$id]['mac']);
    $mv = isset($b['mv']) && is_numeric($b['mv']) && $b['mv'] >= 1000 && $b['mv'] <= 4000 ? (int)$b['mv'] : null;
    $db->prepare("UPDATE vehicles SET batt=?, batt_at=?, batt_mv=?" . ($learn ? ', mac=?' : '') . " WHERE id=?")->execute($learn ? [(int)$p, $now, $mv, $m, $id] : [(int)$p, $now, $mv, $id]); $n++; }
  return $n; }
function vehById($del = false) { $o = []; foreach (vehAll($del) as $v) $o[$v['id']] = $v; return $o; }
function vehCap($v, $kb) { return $v['cap'] ?? (array)($kb[$v['kind_id']]['carries'] ?? []); } // Höchstzahlen {Art-ID: Anzahl|null}
function vehCapMax($v, $kb) { return $v['cap'] !== null ? ($v['cap_max'] ?? null) : ($kb[$v['kind_id']]['carry_max'] ?? null); } // insgesamt höchstens (null = nur je Art)
// Platz auf dem Träger für ein Fahrzeug der Art $kid: -1 = nimmt diese Art nicht auf, PHP_INT_MAX = unbegrenzt, sonst freie Plätze ($except zählt nicht mit);
// die Gesamtzahl (vehCapMax) begrenzt zusätzlich über alle Arten
function vehRoom($car, $kid, $by, $kb, $except = 0) { $cap = vehCap($car, $kb); if (!array_key_exists((string)$kid, $cap)) return -1; $m = $cap[(string)$kid];
  $on = array_filter($by, fn($x) => $x['active'] && $x['carrier_id'] === $car['id'] && $x['id'] !== $except);
  $r = $m === null ? PHP_INT_MAX : $m - count(array_filter($on, fn($x) => $x['kind_id'] === (int)$kid));
  $t = vehCapMax($car, $kb); return $t === null ? $r : min($r, $t - count($on)); }
function vehUp($id, $by) { $o = []; for ($i = 0; $i < 20 && isset($by[$id]) && $by[$id]['carrier_id'] !== null; $i++) { $id = $by[$id]['carrier_id']; if (in_array($id, $o, true)) break; $o[] = $id; } return $o; } // Träger, Träger des Trägers …
function vehRoot($id, $by) { $u = vehUp($id, $by); return $u ? end($u) : $id; }
function vehTree($id, $by) { $o = [$id]; for ($i = 0; $i < count($o) && $i < 50; $i++) foreach ($by as $x) if ($x['carrier_id'] === $o[$i] && !in_array($x['id'], $o, true)) $o[] = $x['id']; return $o; } // Fahrzeug und alles, was es (mittelbar) trägt
function vehPersons($v, $kb) { return !empty($kb[$v['kind_id']]['persons']) && $v['carrier_id'] === null; } // kann jetzt Personen aufnehmen
function vehVerb($car, $kb) { return !empty($kb[$car['kind_id']]['persons']) ? 'hang' : 'load'; } // an ein Fahrzeug mit Personen angehängt, sonst verladen
function vehLinkText($v, $car, $on, $kb, $auto, $where = '') { $h = vehVerb($car, $kb) === 'hang'; $a = '«' . $v['name'] . '»'; $b = '«' . $car['name'] . '»';
  if ($auto) return $on ? ($h ? "$a an $b angehängt (automatisch)" : "$a auf $b verladen (automatisch)") : ($h ? "$a von $b abgehängt" : "$a von $b abgeladen") . ($where !== '' ? " bei $where" : '') . ' (automatisch)';
  return $on ? ($h ? "hängt $a an $b an" : "verlädt $a auf $b") : ($h ? "hängt $a von $b ab" : "lädt $a von $b ab") . ($where !== '' ? " bei $where" : ''); }
// Verbund setzen bzw. lösen ($cid null). $strict: Fehler melden (fail), sonst false zurückgeben (Automatik). $inc: Log im Einsatz.
function vehLinkSet($vid, $cid, $manual, $by_user, $inc, $strict = true) { global $db, $now;
  $by = vehById(); $kb = array_column(vehKinds(), null, 'id'); $err = function ($m, $c = 400) use ($strict) { if ($strict) fail($m, $c); return false; };
  $v = $by[$vid] ?? null; if (!$v || !$v['active']) return $err('Fahrzeug nicht gefunden', 404);
  $car = $cid === null ? null : ($by[$cid] ?? null);
  if ($cid !== null) { if (!$car || !$car['active']) return $err('Träger nicht gefunden', 404);
    if ($cid === $vid || in_array($vid, vehUp($cid, $by), true)) return $err('«' . $car['name'] . '» wird selbst von «' . $v['name'] . '» getragen');
    if ($v['carrier_id'] !== $cid) { $room = vehRoom($car, $v['kind_id'], $by, $kb, $vid);
      if ($room < 0) return $err('«' . $car['name'] . '» kann «' . ($kb[$v['kind_id']]['name'] ?? 'diese Art') . '» nicht aufnehmen');
      if ($room < 1) return $err('«' . $car['name'] . '» ist voll'); } }
  if ($v['carrier_id'] === $cid) { if ($manual && $cid !== null && !$v['carrier_manual']) $db->prepare("UPDATE vehicles SET carrier_manual=1 WHERE id=?")->execute([$vid]); return true; }
  $iid = $inc ? (int)$inc['id'] : null; $old = $v['carrier_id'] !== null ? ($by[$v['carrier_id']] ?? null) : null;
  $db->prepare("UPDATE veh_links SET to_at=? WHERE vehicle_id=? AND to_at IS NULL")->execute([$now, $vid]);
  if ($cid !== null) $db->prepare("INSERT INTO veh_links(vehicle_id,carrier_id,incident_id,from_at,manual,by_user) VALUES(?,?,?,?,?,?)")->execute([$vid, $cid, $iid, $now, $manual ? 1 : 0, $by_user]);
  $db->prepare("UPDATE vehicles SET carrier_id=?, carrier_at=?, carrier_manual=?, lone_n=0 WHERE id=?")->execute([$cid, $cid === null ? null : $now, $cid !== null && $manual ? 1 : 0, $vid]);
  if ($car && $car['lat'] !== null && ($v['seen_at'] === null || (int)$car['seen_at'] >= (int)$v['seen_at'])) { // Kette steht beim Träger
    $u = $db->prepare("UPDATE vehicles SET lat=?, lon=?, acc=?, seen_at=? WHERE id=?"); $by[$vid]['carrier_id'] = $cid; foreach (vehTree($vid, $by) as $x) $u->execute([$car['lat'], $car['lon'], $car['acc'], $car['seen_at'], $x]); }
  if ($car && $iid) $db->prepare("UPDATE participants SET veh_id=NULL, veh_cand=NULL WHERE incident_id=? AND veh_id=?")->execute([$iid, $vid]); // aufgenommen: niemand mehr an Bord
  if ($iid && ($car || $old)) { $where = !$car && $v['lat'] !== null ? placeName((float)$v['lat'], (float)$v['lon']) : '';
    if ($old) logev($iid, $manual ? $by_user : null, 'veh', vehLinkText($v, $old, false, $kb, !$manual, $where));
    if ($car) logev($iid, $manual ? $by_user : null, 'veh', vehLinkText($v, $car, true, $kb, !$manual)); }
  return true; }
// Sichtung eines Fahrzeugs: Standort der ganzen Kette nachführen, eigene Sichtung merken, Verbund über die Distanz prüfen, im Einsatz Log und Aufzeichnung.
// $by wird nachgeführt (Referenz). $rssi null = Standort von Hand bzw. Fahrzeug folgt der Person an Bord.
function vehMove($vid, $la, $lo, $acc, $rssi, $inc, &$by, $uid_ = null, $at = null) { global $db, $now; $t = $at ?? $now; $v = $by[$vid] ?? null; if (!$v) return;
  $c = beaconCfg(); $iid = $inc ? (int)$inc['id'] : null;
  if ($c['link']) { // getrennt, wenn eigene frische Sichtungen weiter als VEH_SPLIT_M auseinanderliegen (Träger bzw. aufgenommene Fahrzeuge)
    $pairs = []; if ($v['carrier_id'] !== null && isset($by[$v['carrier_id']])) $pairs[] = [$vid, $v['carrier_id'], $by[$v['carrier_id']]];
    foreach ($by as $x) if ($x['carrier_id'] === $vid) $pairs[] = [$x['id'], $vid, $x];
    foreach ($pairs as [$a, $b, $o]) if ($o['own_at'] !== null && $t - $o['own_at'] <= VEH_OWN_S && $o['own_lat'] !== null && hav($o['own_lat'], $o['own_lon'], $la, $lo) > VEH_SPLIT_M) {
      if (vehLinkSet($a, null, false, null, $inc, false)) $by = vehById(); } }
  $v = $by[$vid]; $tree = vehTree(vehRoot($vid, $by), $by);
  $u = $db->prepare("UPDATE vehicles SET lat=?, lon=?, acc=?, seen_at=?" . ($iid ? ", seen_inc=$iid" : '') . " WHERE id=?");
  foreach ($tree as $x) { $u->execute([$la, $lo, $acc, $t, $x]); $by[$x]['lat'] = $la; $by[$x]['lon'] = $lo; $by[$x]['acc'] = $acc; $by[$x]['seen_at'] = $t; if ($iid) $by[$x]['seen_inc'] = $iid; }
  if ($rssi !== null) { $db->prepare("UPDATE vehicles SET own_lat=?, own_lon=?, own_at=?, seen_rssi=?, seen_uid=? WHERE id=?")->execute([$la, $lo, $t, $rssi, $uid_, $vid]);
    $by[$vid] = array_merge($by[$vid], ['own_lat' => $la, 'own_lon' => $lo, 'own_at' => $t, 'seen_rssi' => $rssi, 'seen_uid' => $uid_]); }
  if (!$iid) return;
  if ($v['seen_inc'] !== $iid) logev($iid, null, 'veh', '«' . $v['name'] . '» gesehen bei ' . placeName($la, $lo));
  if ((int)$inc['record'] === 1) { $s = $db->prepare("INSERT INTO vehicle_seen(vehicle_id,incident_id,ts,lat,lon,acc,rssi) VALUES(?,?,?,?,?,?,?)"); foreach ($tree as $x) $s->execute([$x, $iid, $t, $la, $lo, $acc, $x === $vid ? $rssi : null]); }
  vehTrip($by[vehRoot($vid, $by)], $v, $la, $lo, $iid, $by); }
// Fahrten der Kette (beim obersten Fahrzeug), wie bei Personen: schnell = ≥ VEHICLE_MS zwischen zwei Sichtungen, Ende nach STOP_S, mindestens TRIP_MIN_M
function vehTrip($r, $prev, $la, $lo, $iid, $by) { global $db, $now; if ($prev['lat'] === null || $prev['seen_at'] === null) return;
  $dt = $now - (int)$prev['seen_at']; $fast = $dt >= 4 && hav($prev['lat'], $prev['lon'], $la, $lo) / $dt >= VEHICLE_MS;
  $set = fn($a, $b, $c, $f) => $db->prepare("UPDATE vehicles SET trip_lat=?, trip_lon=?, trip_at=?, fast_at=? WHERE id=?")->execute([$a, $b, $c, $f, $r['id']]);
  if ($r['fast_at'] === null) { if ($fast) $set($prev['lat'], $prev['lon'], (int)$prev['seen_at'], $now); return; }
  $end = !$fast && $now - $r['fast_at'] >= STOP_S; $long = $fast && $now - (int)$r['trip_at'] >= TRIP_LOG_S;
  if (!$end && !$long) { if ($fast) $db->prepare("UPDATE vehicles SET fast_at=? WHERE id=?")->execute([$now, $r['id']]); return; }
  $d = hav($r['trip_lat'], $r['trip_lon'], $la, $lo);
  if ($d >= TRIP_MIN_M) { $t = max(1, ($end ? $r['fast_at'] : $now) - (int)$r['trip_at']); $a = placeName($r['trip_lat'], $r['trip_lon']); $b = placeName($la, $lo);
    $with = array_map(fn($x) => '«' . $by[$x]['name'] . '»', array_slice(vehTree($r['id'], $by), 1));
    logev($iid, null, 'veh', '«' . $r['name'] . '»' . ($with ? ' mit ' . implode(', ', $with) : '') . ($a === $b ? " fährt innerhalb von $a" : " fährt von $a " . ($end ? 'nach' : 'Richtung') . " $b")
      . ' (ca. ' . number_format($d / 1000, 1, '.', '') . ' km Luftlinie, Ø ' . round($d / $t * 3.6) . ' km/h' . ($end ? '' : ', unterwegs') . ')'); }
  $end ? $set(null, null, null, null) : $set($la, $lo, $now, $now); }
// Standortmeldung im Einsatz mit den Beacons des letzten Scans ($list null = Meldung ohne Scan): Standorte, Personen im Fahrzeug, Verbund. Liefert skip {Fahrzeug-ID: Sekunden}.
function vehReport($inc, $p, $la, $lo, $acc, $list, $fast, $water) { global $db, $now, $uid;
  $c = beaconCfg(); $F = features($inc['kind_id']); if (!$F['veh']) return [];
  $by = array_filter(vehById(), fn($v) => $v['active']); $kb = array_column(vehKinds(), null, 'id'); $iid = (int)$inc['id']; $skip = [];
  $seen = []; foreach ((array)$list as $b) { $id = (int)($b['id'] ?? 0); $r = (int)round((float)($b['rssi'] ?? -100)); if (isset($by[$id]) && $r < 0 && $r > -127) $seen[$id] = max($seen[$id] ?? -127, $r); }
  // Personen im Fahrzeug: in zwei Scans hintereinander das stärkste passende Beacon über assign_rssi
  $cur = $p['veh_id'] === null ? null : (int)$p['veh_id']; $vehp = $F['vehp'] && $c['assign'];
  $setP = fn($v, $at, $cand) => $db->prepare("UPDATE participants SET veh_id=?, veh_at=?, veh_cand=? WHERE incident_id=? AND user_id=?")->execute([$v, $at, $cand, $iid, $uid]);
  if (!$vehp) { if ($cur !== null || $p['veh_cand'] !== null) $setP(null, null, null); $cur = null; }
  else {
    if ($cur !== null && (!isset($by[$cur]) || !vehPersons($by[$cur], $kb))) { $setP(null, null, null); $cur = null; }
    if ($list !== null) { $best = null; foreach ($seen as $id => $r) if ($r >= $c['assign_rssi'] && vehPersons($by[$id], $kb) && ($best === null || $r > $seen[$best])) $best = $id;
      if ($best !== null && $best === $cur) $setP($cur, $now, null);
      elseif ($best !== null && (int)$p['veh_cand'] === $best) { $setP($best, $now, null); $cur = $best; }
      elseif ($best !== null) $setP($cur, $p['veh_at'], $best);
      elseif ($cur !== null && $now - (int)$p['veh_at'] > VEH_ASSIGN_S) { $setP(null, null, null); $cur = null; } }
    elseif ($cur !== null && $now - (int)$p['veh_at'] > VEH_ASSIGN_S) { $setP(null, null, null); $cur = null; } }
  // Standorte: je Fahrzeug höchstens alle inc_s, ausser das Signal ist stärker als das der letzten Meldung
  foreach ($seen as $id => $r) { $v = $by[$id];
    if ($id !== $cur && $v['seen_at'] !== null && $v['seen_inc'] === $iid && $now - $v['seen_at'] < $c['inc_s'] && $v['seen_uid'] !== $uid && $r < (int)$v['seen_rssi']) { $skip[$id] = $c['inc_s'] - ($now - $v['seen_at']); continue; }
    vehMove($id, $la, $lo, $acc, $r, $inc, $by, $uid); }
  if ($cur !== null && !isset($seen[$cur]) && isset($by[$cur])) vehMove($cur, $la, $lo, $acc, null, $inc, $by); // das Fahrzeug folgt der Person an Bord
  if ($c['link'] && $list !== null) vehAutoLink($seen, $by, $kb, $fast, $water, $inc, $c);
  return $skip; }
// Verbund automatisch: verbinden nur während der Fahrt (was gemeinsam fährt), trennen bei Wasser, allein gesehenem aufgenommenem Fahrzeug (zweimal) oder Distanz (vehMove)
function vehAutoLink($seen, &$by, $kb, $fast, $water, $inc, $c) { global $db, $now;
  $strong = array_filter($seen, fn($r) => $r >= $c['link_rssi']); $chg = false;
  foreach ($strong as $a => $ra) { $v = $by[$a] ?? null; if (!$v || $v['carrier_id'] === null) continue;
    if ($water && !$fast && !empty($kb[$v['kind_id']]['water']) && $ra >= $c['assign_rssi']) { $chg = vehLinkSet($a, null, false, null, $inc, false) || $chg; continue; } // Boot auf dem Wasser
    if ($v['carrier_manual']) continue;
    if (isset($seen[$v['carrier_id']])) { if ($v['lone_n']) $db->prepare("UPDATE vehicles SET lone_n=0 WHERE id=?")->execute([$a]); continue; }
    if ($v['lone_n'] + 1 >= 2) $chg = vehLinkSet($a, null, false, null, $inc, false) || $chg; else $db->prepare("UPDATE vehicles SET lone_n=? WHERE id=?")->execute([$v['lone_n'] + 1, $a]); }
  if ($chg) $by = array_filter(vehById(), fn($v) => $v['active']);
  if (!$fast) return;
  foreach ($strong as $a => $ra) { $v = $by[$a] ?? null; if (!$v || $v['carrier_manual']) continue;
    $best = null; $bs = -999; $full = null;
    foreach ($strong as $b => $rb) { if ($b === $a || !isset($by[$b]) || in_array($a, vehUp($b, $by), true)) continue; $room = vehRoom($by[$b], $v['kind_id'], $by, $kb, $a); if ($room < 0) continue;
      if ($room < 1) { $full = $full ?? $b; continue; } if (min($ra, $rb) > $bs) { $bs = min($ra, $rb); $best = $b; } }
    $b = $best ?? $full; if ($b === null || $v['carrier_id'] === $b) continue;
    $s = $db->prepare("SELECT n,at FROM veh_cand WHERE a=? AND b=?"); $s->execute([$a, $b]); $r = $s->fetch(); $s->closeCursor();
    $n = $r && $now - (int)$r['at'] <= 600 ? (int)$r['n'] + 1 : 1;
    if ($r) $db->prepare("UPDATE veh_cand SET n=?, at=?, full=? WHERE a=? AND b=?")->execute([$n, $now, $best === null ? 1 : 0, $a, $b]);
    else $db->prepare("INSERT INTO veh_cand(a,b,n,at,full) VALUES(?,?,?,?,?)")->execute([$a, $b, $n, $now, $best === null ? 1 : 0]);
    if ($best !== null && $n >= VEH_LINK_N && vehLinkSet($a, $best, false, null, $inc, false)) { $db->prepare("DELETE FROM veh_cand WHERE a=?")->execute([$a]); $by = array_filter(vehById(), fn($v) => $v['active']); } } }
// Wer sieht Fahrzeuge: im Einsatz gemäss app (wie Helikopter), ohne Einsatz gemäss home_vis; immer nur, wenn die Funktion an ist (ohne Einsatz: für einen Einsatztyp)
function vehVisible($inc) { $c = beaconCfg();
  if ($inc) { if (!feature($inc, 'veh') || $c['app'] === 'off') return false; if ($c['app'] === 'all' || canManage($inc)) return true; return $c['app'] === 'part' && isActivePart((int)$inc['id']); }
  if (!array_filter(featuresAll(), fn($f) => $f['veh'])) return false; return $c['home_vis'] === 'all' || ($c['home_vis'] === 'perm' && can('veh_home')); }
function vehKindPub($k) { return ['id' => $k['id'], 'name' => $k['name'], 'sym' => $k['sym'], 'persons' => $k['persons'], 'water' => $k['water'], 'carries' => $k['carries'], 'carry_max' => $k['carry_max']]; }
// Fahrzeuge für incident/state ($inc null = ohne Einsatz) und public/state ($pub: ohne Personen an Bord und Hinweise)
function vehState($inc, $pub = false) { global $db, $now; $c = beaconCfg();
  $kinds = vehKinds(); $kb = array_column($kinds, null, 'id'); $all = array_filter(vehById(), fn($v) => $v['active']);
  $crew = []; if ($inc && !$pub && feature($inc, 'vehp')) { $s = $db->prepare("SELECT user_id,veh_id FROM participants WHERE incident_id=? AND veh_id IS NOT NULL AND left_at IS NULL AND mode<>'declined'"); $s->execute([(int)$inc['id']]);
    foreach ($s->fetchAll() as $r) $crew[(int)$r['veh_id']][] = (int)$r['user_id']; }
  $list = [];
  foreach ($all as $v) { $room = []; foreach (vehCap($v, $kb) as $k => $m) $room[$k] = ['n' => count(array_filter($all, fn($x) => $x['carrier_id'] === $v['id'] && $x['kind_id'] === (int)$k)), 'max' => $m];
    $list[] = ['id' => $v['id'], 'kind_id' => $v['kind_id'], 'name' => $v['name'], 'descr' => $pub ? null : $v['descr'], 'abbr' => $v['abbr'], 'color' => $v['color'], 'lat' => $v['lat'], 'lon' => $v['lon'], 'acc' => $v['acc'], 'seen_at' => $v['seen_at'],
      'inc' => $inc && $v['seen_inc'] === (int)$inc['id'] ? 1 : 0, 'batt' => $pub ? null : $v['batt'], 'batt_at' => $pub ? null : $v['batt_at'], 'batt_mv' => $pub ? null : $v['batt_mv'], 'carrier_id' => $v['carrier_id'], 'carrier_manual' => $v['carrier_manual'], 'room' => (object)$room,
      'room_all' => ['n' => count(array_filter($all, fn($x) => $x['carrier_id'] === $v['id'])), 'max' => vehCapMax($v, $kb)]] + ($pub ? [] : ['crew' => $crew[$v['id']] ?? []]); }
  $hints = []; if ($inc && !$pub) { $s = $db->prepare("SELECT a,b FROM veh_cand WHERE full=1 AND n>=? AND at>=?"); $s->execute([VEH_LINK_N, $now - 600]);
    foreach ($s->fetchAll() as $r) if (isset($all[(int)$r['a']], $all[(int)$r['b']]) && $all[(int)$r['a']]['carrier_id'] !== (int)$r['b']) $hints[] = ['id' => (int)$r['a'], 'carrier' => (int)$r['b']]; }
  return ['kinds' => array_values(array_map('vehKindPub', array_filter($kinds, fn($k) => $k['active'] || array_filter($all, fn($v) => $v['kind_id'] === $k['id'])))), 'list' => $list, 'hints' => $hints, 'stale_min' => $c['stale_min'],
    'can_link' => $pub ? 0 : ($inc ? (isActivePart((int)$inc['id']) || canManage($inc) ? 1 : 0) : (can('cfg_map') ? 1 : 0))]; }
// Für die native App (me.beacon): wonach sie sucht. null = nichts zu tun (Funktion überall aus oder keine aktiven Fahrzeuge)
function beaconMe() { if (!array_filter(featuresAll(), fn($f) => $f['veh'])) return null; $c = beaconCfg(); $kb = array_column(vehKinds(), null, 'id');
  $l = array_values(array_filter(vehAll(), fn($v) => $v['active'])); if (!$l) return null;
  $l = array_map(fn($v) => ['id' => $v['id'], 'name' => $v['name'], 'uuid' => $v['uuid'] ?: $c['uuid'], 'major' => $v['major'], 'minor' => $v['minor'], 'mac' => $v['mac'] ?? null, 'water' => (int)!empty($kb[$v['kind_id']]['water'])], $l);
  return ['uuids' => array_values(array_unique(array_column($l, 'uuid'))), 'list' => $l, 'inc_s' => $c['inc_s'], 'home' => $c['home'], 'home_min' => $c['home_min'], 'assign' => $c['assign'], 'link' => $c['link'], 'assign_rssi' => $c['assign_rssi'], 'link_rssi' => $c['link_rssi']]; }
// Replay: Fahrzeuge mit Sichtungen dieses Einsatzes (Punkte [id, ts, lat, lon] wie track), Verbund als [Fahrzeug, Träger, von, bis]
function vehReplay($id) { global $db; $s = $db->prepare("SELECT vehicle_id,ts,lat,lon FROM vehicle_seen WHERE incident_id=? ORDER BY ts,id"); $s->execute([$id]);
  $pts = array_map(fn($r) => [(int)$r['vehicle_id'], (int)$r['ts'], (float)$r['lat'], (float)$r['lon']], $s->fetchAll());
  $s = $db->prepare("SELECT vehicle_id,carrier_id,from_at,to_at FROM veh_links WHERE incident_id=? OR (from_at<=(SELECT COALESCE(ended_at, 9999999999) FROM incidents WHERE id=?) AND (to_at IS NULL OR to_at>=(SELECT alarm_at FROM incidents WHERE id=?))) ORDER BY from_at,id"); $s->execute([$id, $id, $id]);
  $links = array_map(fn($r) => [(int)$r['vehicle_id'], (int)$r['carrier_id'], (int)$r['from_at'], $r['to_at'] === null ? null : (int)$r['to_at']], $s->fetchAll());
  $ids = array_unique(array_merge(array_column($pts, 0), array_column($links, 0), array_column($links, 1))); if (!$ids) return null;
  $by = vehById(true); $kinds = array_column(vehKinds(), null, 'id'); $vs = [];
  foreach ($ids as $v) if (isset($by[$v])) $vs[] = ['id' => $v, 'kind_id' => $by[$v]['kind_id'], 'name' => $by[$v]['name'], 'abbr' => $by[$v]['abbr'], 'color' => $by[$v]['color']];
  return ['kinds' => array_values(array_map('vehKindPub', array_filter($kinds, fn($k) => in_array($k['id'], array_column($vs, 'kind_id'), true)))), 'list' => $vs, 'pts' => $pts, 'links' => $links]; }
function exPlan($inc) { global $db; if (empty($inc['plan_id'])) return null; $s = $db->prepare("SELECT * FROM ex_plans WHERE id=?"); $s->execute([(int)$inc['plan_id']]); return $s->fetch() ?: null; }
function exLeads($p) { return array_map('intval', json_decode($p['leads'] ?? '[]', true) ?: []); }
function exLead($inc) { global $uid; $p = exPlan($inc); if ($p && in_array($uid, exLeads($p), true)) return true; // gemeinsame Übung (Issue #60): Übungsleitung, von der auslösenden Organisation eingetragen
  return $uid && !empty($inc['id']) && in_array($uid, fedJointLeads($inc['id']), true); }
// Aufgebotene Personen (NULL = alle) und ob die angemeldete Person alarmiert wird; teilnehmen dürfen alle
function exInvite($p) { return $p['invite'] === null ? null : array_map('intval', json_decode($p['invite'], true) ?: []); }
// Aufgebot eines Einsatzes (Issue #90): incidents.invite (beim Start aufgelöst), bei älteren vorbereiteten Übungen das Aufgebot der Übung; NULL = alle
function incInvite($inc) { $g = json_decode($inc['inv_groups'] ?? 'null', true); if (!empty($g['all'])) return null; if (($inc['invite'] ?? null) !== null) return array_map('intval', json_decode($inc['invite'], true) ?: []); $p = exPlan($inc); return $p ? exInvite($p) : null; }
function alarmed($inc) { global $uid; if (exLead($inc) || incAbsent($inc, $uid)) return false; $v = incInvite($inc); return $v === null || in_array($uid, $v, true); }
// Darf die Person den laufenden Einsatz sehen und ihm beitreten? Einsatztyp mit open_all: alle Mitglieder der beim Typ zugelassenen Gruppen (Nicht-Aufgebotene mit Hinweis). Sonst mit Aufgebot: nur Aufgebotene,
// bisherige Teilnehmende, wer ihn gestartet hat, wer jeden Einsatz leiten darf, die Übungsleitung, oder alle, wenn die Einsatzleitung den Beitritt für alle erlaubt (open_join)
function incAllowed($inc) { global $uid; $k = kindOf($inc); if (($k['open_all'] && kindMember($k)) || (int)($inc['open_join'] ?? 0) || (int)$inc['created_by'] === $uid || can('inc_lead') || exLead($inc)) return true;
  $v = incInvite($inc); if ($v === null || in_array($uid, $v, true)) return true; $p = part((int)$inc['id']); return $p && $p['mode'] !== 'declined'; }
// Abwesenheiten (Issue #91): abwesende Personen werden beim Aufbieten nicht alarmiert (incidents.inv_absent), bleiben aber im Aufgebot (sehen den Einsatz, dürfen beitreten)
function absentIds() { global $db, $now; $s = $db->prepare("SELECT DISTINCT a.user_id FROM absences a JOIN users u ON u.id=a.user_id WHERE a.removed=0 AND u.active=1 AND a.from_at<=? AND (a.until_at IS NULL OR a.until_at>?)"); $s->execute([$now, $now]);
  return array_values(array_unique(array_merge(array_map('intval', array_column($s->fetchAll(), 'user_id')), ruleAbsentIds()))); } // dazu regelmässige Einsatzzeiten (Issue #180)
// Regelmässige Einsatzzeiten (Issue #180), siehe Tabelle avail_rules
const RULE_MAX = 20; // je Person
function availRules($u = null) { global $db; $s = $db->prepare("SELECT r.*,u.name FROM avail_rules r JOIN users u ON u.id=r.user_id WHERE r.removed=0 AND u.active=1" . ($u ? ' AND r.user_id=?' : '') . " ORDER BY u.name, r.mode, r.t_from, r.id"); $s->execute($u ? [(int)$u] : []);
  return array_map(fn($r) => ints($r, ['id', 'user_id', 'days', 't_from', 't_to', 'created_by', 'created_at']), $s->fetchAll()); }
function rulesBy($rs) { $r = []; foreach ($rs as $x) $r[$x['user_id']][] = $x; return $r; }
// Regel trifft zum Zeitpunkt t zu (Zeit Zürich); über Mitternacht zählt der Teil nach Mitternacht zum Vortag der Regel
function ruleHit($r, $t) { $d = (new DateTime('@' . $t))->setTimezone(new DateTimeZone('Europe/Zurich')); $wd = (int)$d->format('N') - 1; $m = (int)$d->format('G') * 60 + (int)$d->format('i');
  $on = fn($w) => ($r['days'] >> (($w + 7) % 7)) & 1; $f = $r['t_from']; $to = $r['t_to'];
  return $f < $to ? $on($wd) && $m >= $f && $m < $to : ($on($wd) && $m >= $f) || ($on($wd - 1) && $m < $to); }
// rs = Regeln einer Person: ausgesetzt (off) trifft zu oder es gibt Einsatzzeiten (on) und keine trifft zu
function ruleAbsent($rs, $t) { $on = false; foreach ($rs as $r) { if ($r['mode'] === 'off' && ruleHit($r, $t)) return 'off'; if ($r['mode'] === 'on') $on = true; }
  if (!$on) return null; foreach ($rs as $r) if ($r['mode'] === 'on' && ruleHit($r, $t)) return null; return 'on'; }
function ruleAbsentIds() { global $now; $r = []; foreach (rulesBy(availRules()) as $u => $rs) if (ruleAbsent($rs, $now)) $r[] = (int)$u; return $r; }
// nächster Zeitpunkt, ab dem die Person nach den Regeln wieder einsatzfähig ist (höchstens 8 Tage voraus, sonst null)
function ruleNext($rs, $t) { $tz = new DateTimeZone('Europe/Zurich'); $c = []; $d0 = (new DateTime('@' . $t))->setTimezone($tz); $d0->setTime(0, 0);
  for ($i = -1; $i <= 8; $i++) { $d = (clone $d0)->modify(($i >= 0 ? '+' : '') . $i . ' days'); foreach ($rs as $r) foreach ([$r['t_from'], $r['t_to']] as $m) { $x = (clone $d)->setTime(intdiv($m % 1440, 60), $m % 60)->getTimestamp() + ($m === 1440 ? 86400 : 0); if ($x > $t) $c[$x] = 1; } }
  ksort($c); foreach (array_keys($c) as $x) if (!ruleAbsent($rs, $x)) return $x; return null; }
function incAbsent($inc, $u) { return in_array($u, array_map('intval', json_decode($inc['inv_absent'] ?? '[]', true) ?: []), true); }
// laufende Abwesenheit je Person: kind, until (NULL = bis auf Weiteres; bei mehreren die längste), note
function absNow($u = null) { global $db, $now; $s = $db->prepare("SELECT user_id,kind,until_at,note FROM absences WHERE removed=0 AND from_at<=? AND (until_at IS NULL OR until_at>?)" . ($u ? ' AND user_id=' . (int)$u : '') . " ORDER BY until_at IS NULL, until_at"); $s->execute([$now, $now]);
  $r = []; foreach ($s->fetchAll() as $a) $r[(int)$a['user_id']] = ['kind' => $a['kind'], 'until' => $a['until_at'] === null ? null : (int)$a['until_at'], 'note' => $a['note']];
  foreach (rulesBy(availRules($u)) as $id => $rs) if (!isset($r[$id]) && ($w = ruleAbsent($rs, $now))) $r[$id] = ['kind' => 'rule', 'why' => $w, 'until' => ruleNext($rs, $now), 'note' => null]; // regelmässig (Issue #180): why on = ausserhalb der Einsatzzeiten, off = regelmässig ausgesetzt
  return $r; }
function absText($n) { return $n === 1 ? '1 Person abwesend, nicht alarmiert' : "$n Personen abwesend, nicht alarmiert"; }
// Ausbildungskontrolle (Issue #117)
const SKILL_EXP = ['none' => 'Unbegrenzt gültig', 'months' => 'Gültig für eine Anzahl Monate', 'year' => 'Gültig bis Ende Kalenderjahr'];
function skillRows($all = false) { global $db; return array_map(function ($k) { $k = ints($k, ['id', 'n', 'warn', 'self', 'req', 'sort', 'active']); $k['grp'] = $k['grp'] === null ? null : idsIn(json_decode($k['grp'], true) ?: []); $k['req_grp'] = ($k['req_grp'] ?? null) === null ? null : idsIn(json_decode($k['req_grp'], true) ?: []); return $k; },
  $db->query("SELECT * FROM skills" . ($all ? '' : ' WHERE active=1') . " ORDER BY active DESC, sort IS NULL, sort, cat, name")->fetchAll()); }
// gilt die Fähigkeit für die Person? (grp NULL = alle, sonst Mitglied einer der Gruppen; $mg = Gruppen der Person)
function skillFor($k, $mg) { return $k['grp'] === null || array_intersect($k['grp'], $mg); }
// Pflicht für die Person? (req und req_grp NULL = alle, für die sie gilt, sonst Mitglied einer der Pflicht-Gruppen)
function skillReq($k, $mg) { return $k['req'] && ($k['req_grp'] === null || array_intersect($k['req_grp'], $mg)); }
function userGrps($u) { global $db; $s = $db->prepare("SELECT m.group_id FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id WHERE g.active=1 AND m.user_id=?"); $s->execute([$u]); return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); }
// Ablauf: months = Datum + n Monate; year = Ende des Kalenderjahres (n = 0 laufendes Jahr, 1 = Folgejahr …), jeweils Zeit Zürich; none = null
function skillExp($k, $d) { $tz = new DateTimeZone('Europe/Zurich'); $t = (new DateTime('@' . (int)$d))->setTimezone($tz);
  if ($k['exp'] === 'months') { $t->modify('+' . max(1, (int)$k['n']) . ' months'); return $t->getTimestamp(); }
  if ($k['exp'] === 'year') { $y = (int)$t->format('Y') + max(0, (int)$k['n']) + 1; return (new DateTime("$y-01-01 00:00:00", $tz))->getTimestamp() - 1; }
  return null; }
// Stand: ok, warn (läuft in den nächsten warn Tagen ab bzw. Pflicht und fehlt), exp (abgelaufen), none (nicht erfasst, keine Pflicht)
function skillState($k, $e, $req) { global $now; if (!$e) return $req ? 'miss' : 'none'; $x = skillExp($k, $e['done_at']); if ($x === null) return 'ok'; if ($x < $now) return 'exp'; return $x - $k['warn'] * 86400 < $now ? 'warn' : 'ok'; }
// letzte Einträge je Person und Fähigkeit: [user][skill] = Eintrag
function skillLast($uids = null) { global $db; $q = "SELECT * FROM user_skills WHERE removed=0" . ($uids ? ' AND user_id IN (' . qm($uids) . ')' : '') . " ORDER BY done_at, id"; $s = $db->prepare($q); $s->execute($uids ?: []);
  $r = []; foreach ($s->fetchAll() as $e) $r[(int)$e['user_id']][(int)$e['skill_id']] = ints($e, ['id', 'user_id', 'skill_id', 'done_at', 'created_by', 'created_at']); return $r; }
function skillCell($k, $e, $mg) { $q = skillReq($k, $mg); return ['req' => $q ? 1 : 0, 'done' => $e ? $e['done_at'] : null, 'exp' => $e ? skillExp($k, $e['done_at']) : null, 'state' => skillState($k, $e, $q), 'note' => $e['note'] ?? null, 'eid' => $e['id'] ?? null]; }
// eigene Übersicht: geltende Fähigkeiten mit Stand; Zusammenfassung für me (Anzahl abgelaufen, bald ablaufend, fehlende Pflicht)
function skillMine($u) { $mg = userGrps($u); $l = skillLast([$u])[$u] ?? []; $r = [];
  foreach (skillRows() as $k) if (skillFor($k, $mg)) $r[] = ['skill' => $k] + skillCell($k, $l[$k['id']] ?? null, $mg); return $r; }
function skillSum($u) { $m = skillMine($u); $c = ['n' => count($m), 'exp' => 0, 'warn' => 0, 'miss' => 0]; foreach ($m as $x) if (isset($c[$x['state']])) $c[$x['state']]++; return $c; } // n = geltende Fähigkeiten
// Übungsplan und Anmeldungen (Issue #169): sched = im Übungsplan aller sichtbar; su_on = Anmeldung offen für Mitglieder von su_grp (JSON, NULL = alle aktiven Personen, [] = niemand),
// bis su_until (NULL = bis zum Start); su_inv = beim Start die Angemeldeten aufbieten (zusätzlich zur Auswahl, ohne Auswahl nur sie)
function suGrp($p) { return $p['su_grp'] === null ? null : idsIn(json_decode($p['su_grp'], true) ?: []); }
function suMay($p, $u) { $g = suGrp($p); return $g === null || in_array($u, grpMembers($g), true); }
function suOpen($p) { global $now; return (int)$p['su_on'] && $p['incident_id'] === null && ($p['su_until'] === null || $now < (int)$p['su_until']); }
function suRows($pid) { global $db; $s = $db->prepare("SELECT s.user_id,s.status,s.note,s.at,u.name FROM ex_signups s JOIN users u ON u.id=s.user_id WHERE s.plan_id=? ORDER BY s.status DESC, u.name"); $s->execute([$pid]);
  return array_map(fn($r) => ints($r, ['user_id', 'at']), $s->fetchAll()); }
function suYes($pid) { global $db; $s = $db->prepare("SELECT s.user_id FROM ex_signups s JOIN users u ON u.id=s.user_id WHERE s.plan_id=? AND s.status='yes' AND u.active=1"); $s->execute([$pid]); return array_map('intval', array_column($s->fetchAll(), 'user_id')); }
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
// Einsatzgruppen (Issue #90)
function idsIn($v) { return array_values(array_unique(array_filter(array_map('intval', (array)$v), fn($x) => $x > 0))); }
function qm($a) { return implode(',', array_fill(0, count($a), '?')); }
function grpRows($active = false) { global $db; return array_map(fn($g) => ints($g, ['id', 'pos', 'active', 'show_name']), $db->query("SELECT id,name,color,pos,active,show_name FROM inc_groups" . ($active ? ' WHERE active=1' : '') . " ORDER BY active DESC, pos, name")->fetchAll()); }
function grpMembers($gids) { global $db; if (!$gids) return []; // aktive Personen der aktiven Gruppen
  $s = $db->prepare("SELECT DISTINCT m.user_id FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id JOIN users u ON u.id=m.user_id WHERE g.active=1 AND u.active=1 AND m.group_id IN (" . qm($gids) . ")"); $s->execute($gids);
  return array_map('intval', array_column($s->fetchAll(), 'user_id')); }
// Für einen Einsatztyp zugelassene Gruppen: aktiv und beim Typ aufbietbar. Nur ihre Mitglieder können ihn starten und dafür aufgeboten werden.
function kindGroups($k) { return array_values(array_diff(array_column(grpRows(true), 'id'), array_map('intval', $k['grp_off']))); }
// Mitglieder der zugelassenen Gruppen; null = keine Einschränkung (es gibt keine aktive Einsatzgruppe)
function kindPeople($k) { return grpRows(true) ? grpMembers(kindGroups($k)) : null; }
function kindMember($k) { static $mine = null, $any; if ($mine === null) { $mine = array_column(myGroups(), 'id'); $any = (bool)grpRows(true); } return !$any || (bool)array_diff($mine, array_map('intval', $k['grp_off'])); }
function grpNames($gids, $gone = []) { global $db; if (!$gids) return []; $s = $db->prepare("SELECT id,name FROM inc_groups WHERE id IN (" . qm($gids) . ")"); $s->execute($gids); $n = array_column($s->fetchAll(), 'name', 'id') + (array)$gone; // gone = Namen gelöschter Gruppen
  return array_values(array_filter(array_map(fn($g) => $n[$g] ?? null, $gids))); }
// Gruppen, die die Person aufbieten darf (Issue #90, Antwort 2): nur Benutzerrollen mit dem Recht zum Starten zählen; NULL = alle (auch «alle Personen alarmieren»)
function startGroups($k) { global $db, $uid, $me; if ($me['is_admin']) return null; $perm = $k['perm']; $r = [];
  $s = $db->prepare("SELECT r.perms,r.grp_ids FROM user_uroles x JOIN uroles r ON r.id=x.urole_id WHERE x.user_id=?"); $s->execute([$uid]);
  foreach ($s->fetchAll() as $x) { if (!in_array($perm, json_decode($x['perms'] ?? '[]', true) ?: [], true)) continue; if ($x['grp_ids'] === null) return null; $r = array_merge($r, idsIn(json_decode($x['grp_ids'], true))); }
  return array_values(array_unique($r)); }
// fürs Nachbieten: wer den Typ starten darf, ist auf dieselben Gruppen beschränkt; eine Einsatzleitung ohne dieses Recht darf alle aufbietbaren Gruppen nachbieten
function addGroups($k) { return can($k['perm']) ? startGroups($k) : null; }
// Auswahl beim Start bzw. Nachbieten prüfen und auflösen: Gruppen (nur die beim Typ aufbietbaren), Einzelpersonen nur, wenn der Typ das erlaubt; $allowed = startGroups/addGroups
function resolveInvite($k, $groups, $persons, $allowed) { global $db;
  $g = idsIn($groups); $p = $k['persons'] ? idsIn($persons) : [];
  if ($g) { $s = $db->prepare("SELECT id FROM inc_groups WHERE active=1 AND id IN (" . qm($g) . ")"); $s->execute($g); $ok = $s->fetchAll();
    if (count($ok) !== count($g)) fail('Unbekannte oder deaktivierte Einsatzgruppe');
    if (array_intersect($g, array_map('intval', $k['grp_off']))) fail('Diese Einsatzgruppe ist bei «' . $k['name'] . '» nicht aufbietbar'); }
  if ($allowed !== null && array_diff($g, $allowed)) fail('Diese Einsatzgruppe darfst du nicht aufbieten', 403);
  if ($p) { $s = $db->prepare("SELECT COUNT(*) c FROM users WHERE active=1 AND id IN (" . qm($p) . ")"); $s->execute($p); if ((int)$s->fetch()['c'] !== count($p)) fail('Unbekannte oder deaktivierte Person');
    if (($kp = kindPeople($k)) !== null && array_diff($p, $kp)) fail('Aufgeboten werden kann nur, wer einer bei «' . $k['name'] . '» aufbietbaren Einsatzgruppe angehört');
    if ($allowed !== null && array_diff($p, grpMembers($allowed))) fail('Einzelpersonen darfst du nur aus deinen Einsatzgruppen aufbieten', 403); }
  return [array_values(array_unique(array_merge(grpMembers($g), $p))), $g, $p]; }
// Aufgebot zur Anzeige: null = alle, sonst Gruppen (Namen), Anzahl Einzelpersonen und Anzahl Aufgebotene
function invInfo($inc) { $na = count(json_decode($inc['inv_absent'] ?? '[]', true) ?: []); $v = incInvite($inc); $g = json_decode($inc['inv_groups'] ?? 'null', true) ?: [];
  $x = array_map(fn($o) => ['org' => (int)$o['o'], 'name' => $o['n'], 'groups' => $o['gn'] ?? [], 'n' => (int)($o['c'] ?? 0)], $g['x'] ?? []); // Partnerorganisationen (Issue #60)
  if ($v === null) return $na || $x ? ['all' => 1, 'groups' => [], 'persons' => 0, 'n' => null, 'absent' => $na, 'ext' => $x] : null;
  return ['groups' => grpNames(idsIn($g['g'] ?? []), $g['gn'] ?? []), 'persons' => count($g['p'] ?? []), 'n' => count($v), 'absent' => $na, 'ext' => $x]; }
function myGroups() { global $db, $uid; $s = $db->prepare("SELECT g.id,g.name,g.color FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id WHERE m.user_id=? AND g.active=1 ORDER BY g.pos, g.name"); $s->execute([$uid]); return array_map(fn($g) => ints($g, ['id']), $s->fetchAll()); }
function invText($g, $p) { $t = grpNames($g); if ($p) $t[] = count($p) === 1 ? '1 Einzelperson' : count($p) . ' Einzelpersonen'; return implode(', ', $t); }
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
function canFlow($inc) { return canManage($inc) || isActivePart((int)$inc['id']); }
function modeRow($code) { global $db; $s = $db->prepare("SELECT * FROM modes WHERE code=?"); $s->execute([$code]); return $s->fetch() ?: null; }
function modeShares($code) { $m = modeRow($code); return !$m || (int)$m['share_location']; }
function setting($k, $d) { global $db; $s = $db->prepare("SELECT v FROM settings WHERE k=?"); $s->execute([$k]); $r = $s->fetch(); return $r ? $r['v'] : $d; }
function setSetting($k, $v) { global $db, $my; $db->prepare($my ? "INSERT INTO settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)" : "INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute([$k, $v]); }
// Nachrichten senden: nur wer den Einsatz angenommen hat; wer den Einsatz verwalten darf, immer;
// sonst je nach Spezialrolle (roles.can_message) bzw. Einstellung für Personen ohne Rolle (msg_no_role)
function canMessage($inc) {
  global $db; if (exLead($inc)) return true; // Übungsleitung darf senden, ohne teilzunehmen
  $p = part((int)$inc['id']);
  if (!$p || $p['mode'] === 'declined' || $p['left_at'] !== null) return false;
  if (canManage($inc)) return true;
  if ($p['role_id'] === null) return (bool)(int)setting('msg_no_role', '1');
  $s = $db->prepare("SELECT can_message FROM roles WHERE id=?"); $s->execute([$p['role_id']]); $r = $s->fetch();
  return !$r || (bool)(int)$r['can_message'];
}
// Parallele Einsätze (Issue #167): mehrere Einsätze können gleichzeitig laufen. Das Gerät wählt den angezeigten mit dem Header X-Inc (selInc);
// ohne Wahl (ältere Geräte, native App) bzw. bei beendetem gewähltem: der Einsatz, an dem man teilnimmt, sonst der neuste, den man sehen darf, sonst der neuste.
// Standortmeldungen gehen immer an den Einsatz, an dem man teilnimmt (man kann einen anderen ansehen). Eine Person nimmt höchstens an einem teil (incident/join).
function runningIncidents() { global $db; return $db->query("SELECT * FROM incidents WHERE ended_at IS NULL ORDER BY id DESC")->fetchAll(); }
function myRunning() { global $db, $uid; if (!$uid) return null; $s = $db->prepare("SELECT i.* FROM incidents i JOIN participants p ON p.incident_id=i.id AND p.user_id=? WHERE i.ended_at IS NULL AND p.mode<>'declined' AND p.left_at IS NULL ORDER BY i.id DESC LIMIT 1"); $s->execute([$uid]); $r = $s->fetch() ?: null; $s->closeCursor(); return $r; }
function selInc() { $v = (string)($_SERVER['HTTP_X_INC'] ?? ''); return ctype_digit($v) ? (int)$v : 0; }
function activeIncident() { global $uid, $route;
  $rs = runningIncidents(); if (count($rs) < 2) return $rs[0] ?? null;
  if (in_array($route, ['incident/location', 'beacon/report'], true) && ($m = myRunning())) return $m;
  if ($id = selInc()) foreach ($rs as $r) if ((int)$r['id'] === $id) return $r;
  if ($m = myRunning()) return $m;
  if ($uid) foreach ($rs as $r) if (incAllowed($r)) return $r;
  return $rs[0]; }
// Laufende Einsätze für die Auswahl im Gerät (incident/state, incidents): nur die, die man sehen darf; mine = nimmt teil, alarm = alarmiert (wie alarmed())
function incList() { global $me; $o = [];
  foreach (runningIncidents() as $r) { if (!incAllowed($r)) continue; $p = part((int)$r['id']); $k = kindOf($r);
    $o[] = ['id' => (int)$r['id'], 'message' => (int)$r['txt_anon'] ? '' : $r['message'], 'alarm_at' => (int)$r['alarm_at'], 'kind_id' => (int)$r['kind_id'], 'kind_name' => $k['name'], 'kind_color' => $k['color'], 'sec' => incSec($r),
      'mine' => $p && $p['mode'] !== 'declined' && $p['left_at'] === null ? 1 : 0, 'joined' => $p ? 1 : 0, 'alarm' => alarmed($r) ? 1 : 0, 'ex_lead' => exLead($r) ? 1 : 0,
      'level' => alarmLvl($r, $me['exercise_mode']), 'end_level' => noteLvl($r, 'end')]; }
  return $o; }
// Lage der übrigen laufenden Einsätze für die Karte (incident/state mit oth=1, others): nur lesend, ohne Nachrichten und Suchgebiet;
// PLS, Markierungen/Bereiche/Linien, Rettlinge mit Standort, Externe und Einsatzkräfte mit Standort, je nach den Funktionen des Einsatztyps
function incOther($r) { global $db; $id = (int)$r['id']; $F = features($r['kind_id']); $res = incRes($r);
  $pois = []; if ($F['poi']) { $s = $db->prepare("SELECT id,kind,name,color,pts,sym FROM pois WHERE incident_id=? AND removed IS NULL ORDER BY id"); $s->execute([$id]);
    $pois = array_map(fn($p) => symRow(array_merge(ints($p, ['id']), ['pts' => json_decode($p['pts'], true) ?: []])), $s->fetchAll()); }
  $s = $db->prepare("SELECT p.user_id,p.role_id,p.lat,p.lon,u.name FROM participants p JOIN users u ON u.id=p.user_id WHERE p.incident_id=? AND p.mode<>'declined' AND p.left_at IS NULL AND p.lat IS NOT NULL"); $s->execute([$id]);
  return ['id' => $id, 'pls' => plsSources($r, $res), 'pois' => $pois,
    'res' => array_values(array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'lat' => (float)$x['lat'], 'lon' => (float)$x['lon'], 'rescued' => $x['rescued_at'] !== null ? 1 : 0], array_filter($res, fn($x) => $x['lat'] !== null))),
    'ext' => $F['ext'] ? array_values(array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'abbr' => $x['abbr'] ?? null, 'color' => $x['color'] ?? null, 'lat' => (float)$x['lat'], 'lon' => (float)$x['lon']], array_filter(incExternals($id), fn($x) => $x['lat'] !== null))) : [],
    'ppl' => array_map(fn($p) => ['id' => (int)$p['user_id'], 'name' => $p['name'], 'role_id' => $p['role_id'] === null ? null : (int)$p['role_id'], 'lat' => (float)$p['lat'], 'lon' => (float)$p['lon']], $s->fetchAll())]; }
// eigene Teilnahme an einem laufenden Einsatz (Standort teilen, auch wenn ein anderer angezeigt wird)
function myIncPub() { $m = myRunning(); if (!$m) return null; $p = part((int)$m['id']); return ['id' => (int)$m['id'], 'mode' => $p['mode'], 'message' => $m['message'], 'kind_name' => kindOf($m)['name']]; }
// vorbereitete Planungen, die diese Person starten darf (nur die eingetragene Leitung), auch während ein anderer Einsatz läuft
function exStartable() { global $db, $uid;
  return array_map(fn($p) => ['id' => (int)$p['id'], 'title' => $p['title'], 'invited' => $p['invite'] !== null ? 1 : 0, 'sec' => ($k = planKind($p)) ? $k['sec'] : 0, 'at' => (json_decode((string)$p['doc'], true) ?: [])['at'] ?? null],
    array_values(array_filter($db->query("SELECT id,title,leads,invite,kind_id,doc FROM ex_plans WHERE active=1 AND incident_id IS NULL ORDER BY title")->fetchAll(), fn($p) => in_array($uid, exLeads($p), true)))); }
// Rettling ohne Namen (Issue #86, Sichtungen in Übungen): «Unbekannter Rettling», fortlaufend, falls es schon unbekannte gibt
function unknownName($incId) { global $db;
  $s = $db->prepare("SELECT COUNT(*) c FROM rescuees WHERE incident_id=? AND name LIKE 'Unbekannter Rettling%'"); $s->execute([$incId]); $n = (int)$s->fetch()['c'];
  return 'Unbekannter Rettling' . ($n ? ' ' . ($n + 1) : ''); }
// Rettlinge eines Einsatzes (ohne entfernte), Zahlen als Zahlen
function incRescuees($id) { global $db;
  $s = $db->prepare("SELECT r.id,r.name,r.descr,r.lat,r.lon,r.loc_at,r.loc_by,r.rescued_at,r.rescued_by,r.created_by,r.created,r.pls_lat,r.pls_lon,r.pls_at,a.name loc_name,b.name rescued_name FROM rescuees r LEFT JOIN users a ON a.id=r.loc_by LEFT JOIN users b ON b.id=r.rescued_by WHERE r.incident_id=? AND r.removed IS NULL ORDER BY r.id");
  $s->execute([$id]); return array_map(fn($r) => floats(ints($r, ['id', 'loc_at', 'loc_by', 'rescued_at', 'rescued_by', 'created_by', 'created', 'pls_at']), ['lat', 'lon', 'pls_lat', 'pls_lon']), $s->fetchAll()); }
// Externe Einsatzkräfte eines Einsatzes (ohne entfernte), Zahlen als Zahlen
function incExternals($id) { global $db;
  $s = $db->prepare("SELECT e.id,e.name,e.descr,e.role_id,e.abbr,e.color,e.lat,e.lon,e.created_by,e.created,e.moved,e.cc_id,u.name by_name FROM externals e LEFT JOIN users u ON u.id=e.created_by WHERE e.incident_id=? AND e.removed IS NULL ORDER BY e.id");
  $s->execute([$id]); return array_map(fn($r) => floats(ints($r, ['id', 'role_id', 'created_by', 'created', 'moved', 'cc_id']), ['lat', 'lon']), $s->fetchAll()); }
// Kürzel (max. 4 Zeichen) und Farbe (#rrggbb) externer Einsatzkräfte und ihrer Vorlagen; leer = null
function extStyle($in) { $a = mb_substr(trim((string)($in['abbr'] ?? '')), 0, 4); $c = (string)($in['color'] ?? '');
  return [$a === '' ? null : $a, preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : null]; }
// Spezialrolle aus der Anfrage: aktive Rolle oder null
// $sec = Kategorie des Einsatzes (Issue #164): Spezialrollen gelten nur für Primär- oder nur für Sekundäreinsätze; $soft = Rolle der anderen Kategorie still weglassen (Vorlagen externer Einsatzkräfte)
function roleIn($v, $sec = null, $soft = false) { global $db; if (empty($v)) return null;
  $s = $db->prepare("SELECT id,sec FROM roles WHERE id=? AND active=1"); $s->execute([(int)$v]); $r = $s->fetch(); if (!$r) fail('Unbekannte Spezialrolle');
  if ($sec !== null && (int)$r['sec'] !== (int)$sec) return $soft ? null : fail('Diese Spezialrolle gilt nur für ' . SEC_CATS[(int)$r['sec']][1]);
  return (int)$v; }
// Kategorie eines Einsatzes bzw. einer vorbereiteten Übung: 1 = Sekundäreinsatz (Issue #164)
function incSec($inc) { return (int)(kindOf($inc)['sec'] ?? 0); }
// Einsatzplan eines geplanten Sekundäreinsatzes (Issue #164): at = geplanter Beginn, meet = Treffpunkt, goal = Auftrag, tasks = [{who, task}] (höchstens 30), info = weitere Angaben,
// take = beim Start vom Bezug übernehmen {pls, flow, res}; leere Felder entfallen
function planDocIn($v) { if (!is_array($v)) return null; $t = fn($k, $n) => mb_substr(trim((string)($v[$k] ?? '')), 0, $n); $d = [];
  if (!empty($v['at'])) { if (!is_numeric($v['at'])) fail('Ungültiger geplanter Beginn'); $d['at'] = (int)$v['at']; }
  foreach (['meet' => 300, 'goal' => 2000, 'info' => 4000] as $k => $n) if (($x = $t($k, $n)) !== '') $d[$k] = $x;
  $ts = []; foreach (array_slice(is_array($v['tasks'] ?? null) ? $v['tasks'] : [], 0, 30) as $x) { $w = mb_substr(trim((string)($x['who'] ?? '')), 0, 120); $a = mb_substr(trim((string)($x['task'] ?? '')), 0, 1000); if ($w !== '' || $a !== '') $ts[] = ['who' => $w, 'task' => $a]; }
  if ($ts) $d['tasks'] = $ts;
  $tk = array_filter(['pls' => !empty($v['take']['pls']) ? 1 : 0, 'flow' => !empty($v['take']['flow']) ? 1 : 0, 'res' => !empty($v['take']['res']) ? 1 : 0]); if ($tk) $d['take'] = $tk;
  return $d ?: null; }
// Koordinaten aus der Anfrage (WGS84), gerundet; ungültig = Fehler
function llIn($la, $lo) { if (!is_numeric($la) || !is_numeric($lo) || abs($la) > 90 || abs($lo) > 180) fail('Ungültige Koordinaten'); return [round((float)$la, 7), round((float)$lo, 7)]; }
// Zeitpunkt des Einsatz-PLS (Beginn der Drift): eigener Zeitpunkt, sonst Alarmeingang
function plsAt($inc) { return (int)($inc['pls_at'] ?? $inc['alarm_at']); }
// Sekundäreinsatz als Folgeeinsatz (Issue #164): Bezug setzen und auf Wunsch übernehmen (take_pls: PLS mit dem ursprünglichen Zeitpunkt, take_flow: Fliessgeschwindigkeit,
// take_res: Rettlinge, die beim Ende noch vermisst waren, je mit eigenem PLS bzw. dem des früheren Einsatzes); liefert die übernommenen Teile für das Log
function secTake($nid, $par, $in, $plsAt) { global $db, $uid, $now; $tk = [];
  $db->prepare("UPDATE incidents SET parent_id=? WHERE id=?")->execute([(int)$par['id'], $nid]);
  if ($plsAt !== null) { $db->prepare("UPDATE incidents SET pls_at=? WHERE id=?")->execute([$plsAt, $nid]); $tk[] = 'PLS'; }
  if (!empty($in['take_flow']) && $par['flow_ms'] !== null) { $db->prepare("UPDATE incidents SET flow_ms=?, flow_src='man' WHERE id=?")->execute([(float)$par['flow_ms'], $nid]); $tk[] = 'Fliessgeschwindigkeit'; }
  if (!empty($in['take_res'])) { $s = $db->prepare("SELECT * FROM rescuees WHERE incident_id=? AND removed IS NULL AND rescued_at IS NULL AND lat IS NULL ORDER BY id"); $s->execute([(int)$par['id']]); $n = 0;
    foreach ($s->fetchAll() as $r) { $pl = $r['pls_lat'] !== null ? [$r['pls_lat'], $r['pls_lon'], $r['pls_at']] : ($par['lat'] !== null ? [$par['lat'], $par['lon'], plsAt($par)] : [null, null, null]);
      $db->prepare("INSERT INTO rescuees(incident_id,name,descr,created_by,created,pls_lat,pls_lon,pls_at) VALUES(?,?,?,?,?,?,?,?)")->execute([$nid, $r['name'], $r['descr'], $uid, $now, $pl[0], $pl[1], $pl[2]]); $n++; }
    if ($n) $tk[] = $n === 1 ? '1 vermisster Rettling' : "$n vermisste Rettlinge"; }
  return $tk; }
// Frühere Einsätze, auf die sich ein Sekundäreinsatz beziehen kann: beendet in den letzten 30 Tagen, nicht anonymisiert, neuste zuerst
// $run = auch den laufenden Einsatz (beim Planen eines Sekundäreinsatzes; gestartet wird erst nach seinem Ende)
function secParents($run = false) { global $db, $now; $s = $db->prepare("SELECT id,message,alarm_at,ended_at,kind_id,lat,lon,flow_ms FROM incidents WHERE (ended_at>?" . ($run ? " OR ended_at IS NULL" : '') . ") AND part_anon=0 AND txt_anon=0 ORDER BY ended_at IS NULL DESC, ended_at DESC LIMIT 20"); $s->execute([$now - 30 * 86400]);
  return array_map(function ($r) use ($db) { $c = $db->prepare("SELECT COUNT(*) c FROM rescuees WHERE incident_id=? AND removed IS NULL AND rescued_at IS NULL AND lat IS NULL"); $c->execute([$r['id']]); $k = kindOf($r);
    return ['id' => (int)$r['id'], 'message' => $r['message'], 'alarm_at' => (int)$r['alarm_at'], 'ended_at' => $r['ended_at'] === null ? null : (int)$r['ended_at'], 'kind_name' => $k['name'], 'kind_color' => $k['color'], 'pls' => $r['lat'] !== null ? 1 : 0, 'flow' => $r['flow_ms'] !== null ? 1 : 0, 'missing' => (int)$c->fetch()['c']]; }, $s->fetchAll()); }
// PLS fürs Suchgebiet (Issue #24): Gibt es Rettlinge, zählen nur die vermissten (kein Standort, nicht gerettet), je mit eigenem PLS
// oder dem des Einsatzes; ohne Rettlinge der PLS des Einsatzes. Gleiche PLS (Ort und Zeit) werden zusammengefasst, names = Rettlinge.
function plsSources($inc, $res) {
  $ip = $inc['lat'] !== null ? ['lat' => (float)$inc['lat'], 'lon' => (float)$inc['lon'], 'at' => plsAt($inc), 'own' => 0] : null;
  if (!$res) return $ip ? [$ip + ['names' => []]] : [];
  $out = [];
  foreach ($res as $r) {
    if ($r['rescued_at'] !== null || $r['lat'] !== null) continue;
    $p = $r['pls_lat'] !== null ? ['lat' => (float)$r['pls_lat'], 'lon' => (float)$r['pls_lon'], 'at' => (int)$r['pls_at'], 'own' => 1] : $ip;
    if (!$p) continue;
    $k = sprintf('%.7F,%.7F,%d', $p['lat'], $p['lon'], $p['at']);
    $out[$k] = $out[$k] ?? $p + ['names' => []]; $out[$k]['names'][] = $r['name'];
  }
  return array_values($out);
}
// PLS aus der Anfrage (lat, lon, at): Koordinaten gültig, Zeitpunkt höchstens 7 Tage zurück und nicht in der Zukunft (fehlt = $def)
function plsIn($p, $def) { global $now;
  if (!is_array($p) || !isset($p['lat'], $p['lon']) || !is_numeric($p['lat']) || !is_numeric($p['lon']) || abs($p['lat']) > 90 || abs($p['lon']) > 180) fail('Ungültige Koordinaten für den PLS');
  $at = !empty($p['at']) ? (int)$p['at'] : $def;
  if ($at > $now + 60) fail('Der Zeitpunkt des PLS darf nicht in der Zukunft liegen');
  if ($at < $now - 7 * 86400) fail('Der Zeitpunkt des PLS liegt mehr als 7 Tage zurück');
  return [round((float)$p['lat'], 7), round((float)$p['lon'], 7), $at]; }
// Zeit für Log-Texte (Schweizer Zeit)
function hm($t) { return (new DateTime('@' . $t))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('d.m. H:i'); }
function rescuee($inc, $id) { global $db; $s = $db->prepare("SELECT * FROM rescuees WHERE id=? AND incident_id=? AND removed IS NULL"); $s->execute([(int)$id, $inc['id']]); return $s->fetch() ?: fail('Rettling nicht gefunden', 404); }
// Funktionen (FEATURES) je Einsatztyp: inc_kinds.feat_off = ausgeschaltete Schlüssel, Neues ist also an
function features($kid) { $off = kinds()[(int)$kid]['feat_off'] ?? []; $r = []; foreach (FEATURES as $k => $_) $r[$k] = in_array($k, $off, true) ? 0 : 1; return $r; }
function feature($inc, $k) { return (bool)features(kindOf($inc)['id'])[$k]; }
function featuresAll() { $r = []; foreach (kindsActive() as $id => $_) $r[$id] = features($id); return $r; }
// Rettlinge des Einsatzes, leer bei ausgeschalteter Funktion (dann zählt fürs Suchgebiet nur der PLS des Einsatzes)
function incRes($inc) { return feature($inc, 'res') ? incRescuees((int)$inc['id']) : []; }
// Werkzeug Flussdistanz: Vergleichsgeschwindigkeiten in km/h (Einstellung rd_speeds, kommagetrennt)
// Fenster «Markierungen»: feste Standorte gelten als «im Einsatzgebiet» bis zu dieser Distanz vom Suchgebiet (km, 0–200, Standard 10; 0 = nur im Suchgebiet)
function placeNearKm() { $v = setting('place_near_km', ''); return is_numeric($v) ? max(0.0, min(200.0, (float)$v)) : 10.0; }
function rdSpeeds() { return array_map('floatval', array_filter(explode(',', setting('rd_speeds', '10,20,30')), 'strlen')); }
// Aufzeichnung umschalten: Zeitraum öffnen (an) bzw. schliessen (aus), record = neuer Zustand
function setRec($incId, $state) { global $db, $now;
  $db->prepare("UPDATE rec_periods SET stop=? WHERE incident_id=? AND stop IS NULL")->execute([$now, $incId]);
  if ($state === 1) $db->prepare("INSERT INTO rec_periods(incident_id,start) VALUES(?,?)")->execute([$incId, $now]);
  $db->prepare("UPDATE incidents SET record=?" . ($state === 1 ? ', recorded=1' : '') . " WHERE id=?")->execute([$state, $incId]); }
/* ---------- Web-Push (Issue #67) ---------- */
// Payload verschlüsselt nach RFC 8291 (aes128gcm), Absender per VAPID (RFC 8292, ES256). Nur PHP mit openssl und curl, keine Bibliothek.
// Schlüsselpaar wird beim ersten Bedarf erzeugt und in settings (vapid) gespeichert. Ohne openssl/curl gibt es keinen Push, die App pollt wie bisher.
function b64u($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64ud($s) { return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }
function pushOk() { return function_exists('openssl_pkey_new') && function_exists('curl_multi_init') && function_exists('openssl_pkey_derive'); }
function ecRaw($k) { $d = openssl_pkey_get_details($k)['ec']; return "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT); } // unkomprimierter Punkt, 65 Byte
function ecNew() { return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]); }
function ecPub($raw) { // öffentlicher P-256-Schlüssel (65 Byte) als PEM für openssl
  return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n"; }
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
  foreach ($q as [$u, $m]) foreach ($subs as $sub) { if ((int)$sub['user_id'] !== $u) continue;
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
/* ---------- Nativer Push über Firebase Cloud Messaging, HTTP v1 (Issue #108) ---------- */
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
// Basis der Web-App ohne api/ (Host und Pfad, z. B. example.ch/swiftwater/), damit die App weiss, von welchem Backend die Nachricht kommt
function appBase() { $d = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php'))); return ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim($d === '.' ? '' : $d, '/') . '/'; }
// Nachricht für ein Gerät: Android nur data (die App zeigt selbst an, auch Vollbild-Alarm), iOS mit alert und Stufe über APNs
// $snd = Wahl des Geräts je Einsatztyp (push_native.snd); kritisch spielt iOS den Ton aus dem Bundle der App, Android wählt ihn selbst (kind, ksnd)
function fcmMsg($tok, $pf, $u, $m, $snd = null) { $tag = (string)($m['tag'] ?? 'sw'); $cr = !empty($m['crit']); $sy = !empty($m['stay']); $si = !empty($m['silent']);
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
  foreach ($q as [$u, $m]) foreach ($ns as $n) { if ((int)$n['user_id'] !== $u) continue;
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
// alle aktiven Benutzer ausser $skip (IDs), bei Aufgebot nur die aufgebotenen ($only, NULL = alle); Stufe wie alarmLvl je Person, «Keine» sendet nichts
// Persönlicher Testalarm (Issue #218): fällig ab at, danach TEST_ALARM_S lang im Polling (incident/state), damit ihn auch Geräte ohne Push zeigen.
// Tag t:<id> (eigener Quittierschlüssel, kein Einsatz), Stufe wie ein Alarm (crit/high Vollbild in der App).
const TEST_ALARM_LVL = ['crit', 'high', 'normal', 'low'];
const TEST_ALARM_S = 300;
function testAlarmMsg($t) { return ['t' => 'Testalarm', 'up' => 1, 'b' => 'Persönlicher Testalarm, Stufe «' . ALARM_LEVELS[$t['lvl']][0] . '». Kein Einsatz, einfach quittieren.', 'tag' => 't:' . $t['id']]; }
function testAlarmOf($uid) { global $db; $s = $db->prepare("SELECT test_alarm FROM users WHERE id=?"); $s->execute([$uid]); $v = $s->fetchColumn(); $s->closeCursor();
  $t = $v ? json_decode($v, true) : null; return is_array($t) && isset($t['id'], $t['lvl'], $t['at']) && in_array($t['lvl'], TEST_ALARM_LVL, true) ? $t : null; }
function testAlarmDue($uid) { global $now; $t = testAlarmOf($uid); if (!$t || $t['at'] > $now || $now - $t['at'] > TEST_ALARM_S) return null;
  return ['id' => (int)$t['id'], 'lvl' => $t['lvl'], 'at' => (int)$t['at']] + testAlarmMsg($t); }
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
function logev($incId, $userId, $kind, $text) { global $db, $now; $db->prepare("INSERT INTO incident_log(incident_id,ts,user_id,kind,text) VALUES(?,?,?,?,?)")->execute([$incId, $now, $userId, $kind, $text]); }
function hav($a, $b, $c, $d) { $p1 = deg2rad($a); $p2 = deg2rad($c); $dp = $p2 - $p1; $dl = deg2rad($d - $b); $x = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2; return 12742000 * asin(min(1, sqrt($x))); }
function avg($a) { $a = array_values(array_filter($a, fn($x) => $x !== null)); return $a ? round(array_sum($a) / count($a), 1) : null; }
function http_get($url) {
  if (function_exists('curl_init')) { $c = curl_init($url); curl_setopt_array($c, CURL_CA + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']); $r = curl_exec($c); return $r; }
  return @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: SwiftwaterRescue/0.1\r\n"]]));
}
// Gewässernetz über den Server mit Datei-Cache, damit gleiche Abfragen (z. B. Suchgebiet aller Geräte eines Einsatzes) nur einmal
// zu Overpass gehen. Haltedauer: Einstellung overpass_ttl in Minuten (Standard 120, 0 = kein Cache).
// Quellen in der eingestellten Reihenfolge (waterOrder): PostGIS direkt (Issue #131), PostGIS-API, Overpass-Server; nur eingerichtete, PostGIS und API nur mit area
// (Ausschnitt aus overpassArea). Header X-Source postgis|pgapi|overpass.
function overpassServe($q, $area = null) { global $now;
  $ttl = max(0, (int)setting('overpass_ttl', '120')) * 60;
  $dir = __DIR__ . '/data/overpass'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $file = "$dir/" . sha1($q) . '.json';
  $hit = function () use ($ttl, $file) { clearstatcache(true, $file); if (!$ttl || !is_file($file) || time() - filemtime($file) >= $ttl) return false; header('X-Cache: HIT'); readfile($file); exit; };
  $hit();
  $rd = waterReady(); if ($area === null) $rd['postgis'] = $rd['pgapi'] = false; $op = $rd['overpass'];
  $srcs = array_values(array_filter(waterOrder(), fn($k) => $rd[$k]));
  if (!$srcs) { // Zugriff auf Overpass in der Verwaltung ausgeschaltet (Issue #75) und weder PostGIS noch API: nur noch Daten aus dem Cache, auch abgelaufene, ohne Rückfall im Gerät
    clearstatcache(true, $file); if (is_file($file)) { header('X-Cache: STALE'); readfile($file); exit; }
    fail('Overpass ist in der Verwaltung ausgeschaltet', 503);
  }
  // Sperre je Abfrage: gleichzeitige Anfragen warten auf die erste und lesen danach den Cache, statt selbst zu Overpass zu gehen
  $lk = @fopen("$file.lock", 'c'); if ($lk) flock($lk, LOCK_EX);
  $hit();
  foreach (array_merge(glob("$dir/*.json") ?: [], glob("$dir/*.lock") ?: [], glob("$dir/*.want") ?: []) as $x) if ($now - filemtime($x) > max($ttl, OVERPASS_KEEP_S)) @unlink($x); // aufräumen, auch als Rückfall zu alt
  set_time_limit(90);
  $r = null; foreach ($srcs as $src) { $r = $src === 'postgis' ? pgFetch($area) : ($src === 'pgapi' ? pgaFetch($area) : overpassFetch($q)); if ($r !== null) break; }
  if ($r !== null) { if ($ttl && file_put_contents("$file.tmp", $r) !== false) rename("$file.tmp", $file); header('X-Cache: MISS'); header("X-Source: $src"); echo $r; }
  elseif (is_file($file)) { header('X-Cache: STALE'); readfile($file); } // nicht erreichbar: abgelaufene Daten sind besser als keine
  elseif ($op) { @file_put_contents("$file.want", json_encode(['uid' => (int)($GLOBALS['uid'] ?? 0), 'at' => time()])); // Issue #272: nur danach nimmt overpass/put ein Ergebnis an
    out(['error' => 'Overpass antwortet nicht', 'query' => $q, 'servers' => overpassActive()], 502); } // mit Abfrage und Servern: das Gerät fragt Overpass dann selbst (overpassNet in common.js)
  else fail('PostGIS bzw. die PostGIS-API antwortet nicht, und Overpass ist in der Verwaltung ausgeschaltet', 503);
  exit;
}
// Gewässernetz für Berechnungen des Servers (Issue #281: weitere Flussläufe im Vorschlag): Liste der Wege oder null; derselbe Cache wie overpass, ohne Rückfall im Gerät
function waterNet($in) { $area = overpassArea($in); $q = overpassQuery($in); $ttl = max(0, (int)setting('overpass_ttl', '120')) * 60;
  $dir = __DIR__ . '/data/overpass'; if (!is_dir($dir)) @mkdir($dir, 0775, true); $file = "$dir/" . sha1($q) . '.json';
  $rd = waterReady(); $srcs = array_values(array_filter(waterOrder(), fn($k) => $rd[$k])); $get = fn() => json_decode((string)@file_get_contents($file), true)['elements'] ?? null;
  clearstatcache(true, $file); if (is_file($file) && (!$srcs || ($ttl && time() - filemtime($file) < $ttl))) return $get();
  $r = null; foreach ($srcs as $src) { $r = $src === 'postgis' ? pgFetch($area) : ($src === 'pgapi' ? pgaFetch($area) : overpassFetch($q)); if ($r !== null) break; }
  if ($r !== null) { if ($ttl && file_put_contents("$file.tmp", $r) !== false) rename("$file.tmp", $file); return json_decode($r, true)['elements'] ?? null; }
  return is_file($file) ? $get() : null; }
// Rückfall (Issue #28): Vom Hosting aus lehnt Overpass oft ab, vom Gerät aus nicht. Das Gerät liefert sein Ergebnis hier für den Cache
// aller ab. Der Schlüssel kommt aus denselben Parametern wie bei overpass; gespeichert werden nur geprüfte Wege mit den nötigen Feldern.
// Issue #272: Angenommen wird nur, wenn der Server dieser Person für genau diese Abfrage vor höchstens OVERPASS_PUT_S mit 502 geantwortet hat (Datei .want),
// und jeder Weg muss mit mindestens einem Punkt im abgefragten Ausschnitt liegen (plus OVERPASS_PUT_M Rand). Sonst liesse sich der Cache für alle mit erfundenen Gewässern füllen.
const OVERPASS_PUT_S = 600; const OVERPASS_PUT_M = 5000;
function overpassPut($q, $els, $area = null) { global $uid;
  $ttl = max(0, (int)setting('overpass_ttl', '120')) * 60;
  if (!overpassActive()) out(['ok' => true]); // Overpass ausgeschaltet: nichts annehmen
  if (!is_array($els) || count($els) > 50000) fail('Ungültiges Gewässernetz');
  $wf = __DIR__ . '/data/overpass/' . sha1($q) . '.json.want'; $want = is_file($wf) ? json_decode((string)@file_get_contents($wf), true) : null;
  if (!is_array($want) || (int)($want['uid'] ?? 0) !== (int)$uid || time() - (int)($want['at'] ?? 0) > OVERPASS_PUT_S) { alog('warn', 'api', 'Gewässernetz vom Gerät abgelehnt (keine offene Abfrage)'); fail('Für diese Abfrage wird kein Gewässernetz erwartet', 409); }
  // Ausschnitt als [s, w, n, e] mit Rand
  $bb = null; if ($area) { $dl = OVERPASS_PUT_M / 111320;
    if ($area[0] === 'around') { $r = $area[1] / 111320; $dlo = ($r + $dl) / max(0.01, cos(deg2rad($area[2]))); $bb = [$area[2] - $r - $dl, $area[3] - $dlo, $area[2] + $r + $dl, $area[3] + $dlo]; }
    else { $dlo = $dl / max(0.01, cos(deg2rad(($area[1] + $area[3]) / 2))); $bb = [$area[1] - $dl, $area[2] - $dlo, $area[3] + $dl, $area[4] + $dlo]; } }
  $num = fn($x, $m) => (is_int($x) || is_float($x)) && abs($x) <= $m;
  $w = [];
  foreach ($els as $e) {
    $n = $e['nodes'] ?? null; $g = $e['geometry'] ?? null; $t = $e['tags'] ?? [];
    if (($e['type'] ?? '') !== 'way' || !is_int($e['id'] ?? null) || !is_array($n) || !is_array($g) || count($n) < 2 || count($n) !== count($g) || count($n) > 100000) fail('Ungültiges Gewässernetz');
    if (!is_array($t) || !preg_match('/^(river|stream|canal)$/', (string)($t['waterway'] ?? ''))) fail('Ungültiges Gewässernetz');
    $p = [];
    foreach ($n as $k => $id) {
      if (!is_int($id) || !$num($g[$k]['lat'] ?? null, 90) || !$num($g[$k]['lon'] ?? null, 180)) fail('Ungültiges Gewässernetz');
      $p[] = ['lat' => (float)$g[$k]['lat'], 'lon' => (float)$g[$k]['lon']];
    }
    if ($bb && !array_filter($p, fn($x) => $x['lat'] >= $bb[0] && $x['lat'] <= $bb[2] && $x['lon'] >= $bb[1] && $x['lon'] <= $bb[3])) fail('Ungültiges Gewässernetz (ausserhalb des Ausschnitts)');
    $w[] = ['type' => 'way', 'id' => $e['id'], 'nodes' => array_values($n), 'geometry' => $p, 'tags' => ['waterway' => $t['waterway']] + (is_string($t['name'] ?? null) ? ['name' => mb_substr($t['name'], 0, 200)] : [])];
  }
  $dir = __DIR__ . '/data/overpass'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
  $file = "$dir/" . sha1($q) . '.json'; clearstatcache(true, $file);
  if (!$ttl || (is_file($file) && time() - filemtime($file) < $ttl)) out(['ok' => true]); // kein Cache bzw. schon aktuell: nichts überschreiben
  $tmp = "$file." . bin2hex(random_bytes(4)) . '.tmp';
  if (file_put_contents($tmp, json_encode(['elements' => $w])) !== false) { rename($tmp, $file); @unlink($wf); }
  out(['ok' => true]);
}
// Ausschnitt aus den Parametern, geprüft und auf 5 Nachkommastellen gerundet wie in der Overpass-Abfrage: ['around', m, lat, lon] oder ['bbox', s, w, n, e]
function overpassArea($in) { $f = fn($x) => (float)sprintf('%.5F', (float)$x);
  if (isset($in['around'])) {
    [$r, $la, $lo] = array_map('floatval', array_values((array)$in['around']) + [0, 0, 0]);
    if ($r < 100 || $r > 30000 || abs($la) > 90 || abs($lo) > 180) fail('Ungültiger Umkreis');
    return ['around', (int)round($r), $f($la), $f($lo)];
  }
  if (isset($in['bbox'])) {
    [$s, $w, $n, $e] = array_map('floatval', array_values((array)$in['bbox']) + [0, 0, 0, 0]);
    if ($s >= $n || $w >= $e || $n - $s > 1 || $e - $w > 1.5 || abs($s) > 90 || abs($n) > 90 || abs($w) > 180 || abs($e) > 180) fail('Ungültiger Ausschnitt');
    return ['bbox', $f($s), $f($w), $f($n), $f($e)];
  }
  fail('Ausschnitt fehlt'); }
function overpassQuery($in) { // Abfrage aus Parametern bauen (keine freien Abfragen über den Server)
  $a = overpassArea($in); $f = fn($x) => sprintf('%.5F', $x);
  $sel = $a[0] === 'around' ? 'around:' . $a[1] . ',' . $f($a[2]) . ',' . $f($a[3]) : implode(',', array_map($f, array_slice($a, 1)));
  return '[out:json][timeout:25];way(' . $sel . ')["waterway"~"^(river|stream|canal)$"];out geom;';
}
function overpassFetch($q) { // erste Antwort mit elements, sonst null; jeder Versuch zählt in der Statistik (opStat)
  foreach (overpassActive() as $url) {
    $t = microtime(true); $err = '';
    [$ne, $no] = netCheck($url); $code = 0; $r = false;
    if ($ne) $err = $ne;
    elseif (function_exists('curl_init')) {
      $c = curl_init($url); curl_setopt_array($c, CURL_CA + $no + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 15, CURLOPT_POST => 1, CURLOPT_POSTFIELDS => http_build_query(['data' => $q]), CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']);
      $r = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
      if ($r === false) $err = curl_errno($c) === CURLE_OPERATION_TIMEDOUT ? 'Zeitüberschreitung' : curl_error($c);
    } else {
      $r = @file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'timeout' => 15, 'ignore_errors' => true, 'header' => "Content-Type: application/x-www-form-urlencoded\r\nUser-Agent: SwiftwaterRescue/0.1\r\n", 'content' => http_build_query(['data' => $q])]]));
      $code = preg_match('/^HTTP\/\S+ (\d{3})/', $http_response_header[0] ?? '', $m) ? (int)$m[1] : 0;
      if ($r === false) $err = 'Keine Antwort';
    }
    $good = $code === 200 && is_string($r) && isset(json_decode($r, true)['elements']);
    opStat($url, 'server', $good, (microtime(true) - $t) * 1000, $good ? null : ($err ?: ($code !== 200 ? "HTTP $code" : 'Ungültige Antwort')));
    if ($good) return $r;
  }
  return null;
}
// Verwendungsstatistik je Overpass-Server und Quelle (Issue #45, Tabelle overpass_stats); darf die Abfrage nie stören
function opStat($url, $src, $ok, $ms, $err = null) { global $db;
  if (!$ok) alog('warn', 'overpass', ($url === PG_STAT ? 'PostGIS' : ($url === PGA_STAT ? 'PostGIS-API' : 'Overpass')) . ($src === 'device' ? ' (vom Gerät gemeldet)' : '') . ' ohne Antwort', ['url' => $url, 'err' => $err === null ? null : mb_substr($err, 0, 200), 'ms' => (int)$ms]); // Applikationslog (Issue #139)
  try {
    $now = time(); $err = $err === null ? null : mb_substr($err, 0, 150);
    $u = $db->prepare($ok ? "UPDATE overpass_stats SET uses=uses+1, ok=ok+1, ok_ms=ok_ms+?, last_ok=? WHERE url=? AND src=?" : "UPDATE overpass_stats SET uses=uses+1, fails=fails+1, last_fail=?, last_err=? WHERE url=? AND src=?");
    $p = $ok ? [(int)$ms, $now, $url, $src] : [$now, $err, $url, $src];
    $u->execute($p); if ($u->rowCount()) return;
    if (setting('overpass_stats_since', '') === '') setSetting('overpass_stats_since', (string)$now);
    try { $db->prepare("INSERT INTO overpass_stats(url,src,uses,ok,fails,ok_ms,last_ok,last_fail,last_err) VALUES(?,?,1,?,?,?,?,?,?)")->execute([$url, $src, $ok ? 1 : 0, $ok ? 0 : 1, $ok ? (int)$ms : 0, $ok ? $now : null, $ok ? null : $now, $err]); }
    catch (Throwable $e) { $u->execute($p); } // gleichzeitig angelegt: dann zählen
  } catch (Throwable $e) {}
}
// Ortsname zu Koordinaten: swisstopo-Ortschaftenverzeichnis, ausserhalb der Schweiz OpenStreetMap (Nominatim), sonst Koordinaten
function placeName($la, $lo) {
  $r = json_decode(http_get('https://api3.geo.admin.ch/rest/services/api/MapServer/identify?geometryType=esriGeometryPoint&sr=4326&tolerance=0&returnGeometry=false&lang=de&layers=all:ch.swisstopo-vd.ortschaftenverzeichnis_plz&geometry=' . sprintf('%.6F,%.6F', $lo, $la)) ?: '', true);
  $n = $r['results'][0]['attributes']['langtext'] ?? null;
  if (is_string($n) && $n !== '') return $n;
  $r = json_decode(http_get('https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=14&accept-language=de&' . sprintf('lat=%.6F&lon=%.6F', $la, $lo)) ?: '', true);
  foreach (['village', 'town', 'city', 'suburb', 'hamlet', 'municipality'] as $k) if (!empty($r['address'][$k])) return $r['address'][$k];
  return sprintf('%.4F, %.4F', $la, $lo);
}
// Einsatzprotokoll: Log-Einträge plus alle Nachrichten im Volltext mit Empfängern (aus der Nachrichtentabelle,
// daher auch für ältere Einsätze vollständig); sortiert nach Zeit
// anon: anonymisierte Fassung (Issue #54, anonCtx/anonText); nach dem endgültigen Anonymisieren (log_anon) stehen die Bezeichnungen in actor, from_label und to_label
function logRows($id, $asc = false, $anon = false, $self = null) {
  global $db;
  $s = $db->prepare("SELECT l.id,l.ts,l.kind,l.text,l.user_id uid,COALESCE(u.name,l.actor) name FROM incident_log l LEFT JOIN users u ON u.id=l.user_id WHERE l.incident_id=? AND l.kind<>'message' ORDER BY l.id DESC LIMIT 500");
  $s->execute([$id]);
  $rows = array_map(fn($r) => ints($r, ['id', 'ts']), $s->fetchAll());
  $names = $db->query("SELECT id,name FROM users")->fetchAll(PDO::FETCH_KEY_PAIR);
  $c = $anon ? anonCtx($id, $self) : null;
  $who = fn($u) => $c ? ($c['u'][(int)$u] ?? 'Person') : ($names[$u] ?? '?');
  $m = $db->prepare("SELECT m.id,m.created,m.text,m.recipients,m.to_label,m.lat,m.lon,m.mark,m.mark_lat,m.mark_lon,m.from_user uid,COALESCE(u.name,m.from_label) name FROM messages m LEFT JOIN users u ON u.id=m.from_user WHERE m.incident_id=? ORDER BY m.id DESC LIMIT 500");
  $m->execute([$id]);
  $ll = fn($a, $b) => sprintf('%.5F, %.5F', $a, $b);
  foreach ($m->fetchAll() as $r) {
    $to = $r['to_label'] ?? ($r['recipients'] === null ? 'alle' : implode(', ', array_map($who, json_decode($r['recipients'], true) ?: [])));
    $extra = ($r['lat'] !== null ? ' · Standort ' . $ll($r['lat'], $r['lon']) : '') . ($r['mark_lat'] !== null ? ' · Kartenmarkierung ' . $ll($r['mark_lat'], $r['mark_lon']) . ((int)$r['mark'] ? '' : ' (entfernt)') : '');
    $rows[] = ['id' => 1000000000 + (int)$r['id'], 'ts' => (int)$r['created'], 'kind' => 'message', 'text' => "Nachricht an $to: " . ($c ? anonText($r['text'], $c) : $r['text']) . $extra, 'name' => $r['name'], 'uid' => $r['uid']];
  }
  // Durchsagen (Funk, Issue #113): Kanal, Dauer, Transkript; voice = ID für die Wiedergabe (voice/get), audio 0 = Aufnahme gelöscht, ch = Kanal (incident/state zeigt nur hörbare)
  $v = $db->prepare("SELECT v.id,v.created,v.rec_at,v.channel_id,v.dur_ms,v.file,v.transcript,v.user_id uid,COALESCE(u.name,v.from_label) name,c.name ch FROM voice v LEFT JOIN users u ON u.id=v.user_id LEFT JOIN voice_channels c ON c.id=v.channel_id WHERE v.incident_id=? ORDER BY v.id DESC LIMIT 500");
  $v->execute([$id]);
  foreach ($v->fetchAll() as $r) { $t = $r['transcript'];
    $rows[] = ['id' => 2000000000 + (int)$r['id'], 'ts' => (int)$r['created'], 'kind' => 'voice', 'text' => 'Durchsage auf Kanal «' . ($r['ch'] ?? 'Kanal') . '» (' . voiceDur((int)$r['dur_ms']) . ')' . ((int)$r['rec_at'] < (int)$r['created'] - 30 ? ', aufgenommen ' . hm((int)$r['rec_at']) : '')
      . ($t !== null && $t !== '' ? ': «' . ($c ? anonText($t, $c) : $t) . '»' : ''), 'name' => $r['name'], 'uid' => $r['uid'], 'voice' => (int)$r['id'], 'audio' => $r['file'] ? 1 : 0, 'ch' => (int)$r['channel_id']]; }
  foreach ($rows as &$r) {
    if ($c) { if ($r['uid'] !== null) $r['name'] = $who($r['uid']); if ($r['kind'] !== 'message' && $r['kind'] !== 'voice') $r['text'] = anonText($r['text'], $c, $r['kind']); }
    unset($r['uid']);
  }
  unset($r);
  usort($rows, fn($a, $b) => $asc ? [$a['ts'], $a['id']] <=> [$b['ts'], $b['id']] : [$b['ts'], $b['id']] <=> [$a['ts'], $a['id']]);
  return array_slice($rows, 0, 1000);
}
/* ---------- Anonymisieren (Issue #54) ---------- */
// Bezeichnungen je Einsatz: Teilnehmende «Einsatzkraft N» (Reihenfolge der Teilnahme), übrige beteiligte Konten (Ersteller, Verwaltung) «Person N»,
// Rettlinge «Rettling N», externe Einsatzkräfte «Externe Einsatzkraft N» (je in der Reihenfolge der Erfassung, auch entfernte).
// Frühere Namen aus Umbenennungen im Log gelten mit. map: Text → Ersatz; ersetzt werden ganze Namen (nicht innerhalb von Wörtern), längste zuerst.
function anonCtx($id, $self = null) { global $db;
  $q = function ($sql) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); return array_column($s->fetchAll(), 'v'); };
  $u = []; $n = 0; $o = 0;
  foreach ($q("SELECT user_id v FROM participants WHERE incident_id=? ORDER BY id") as $x) $u[(int)$x] = 'Einsatzkraft ' . ++$n;
  foreach (array_merge($q("SELECT created_by v FROM incidents WHERE id=?"), $q("SELECT user_id v FROM incident_log WHERE incident_id=? AND user_id IS NOT NULL ORDER BY id"), $q("SELECT from_user v FROM messages WHERE incident_id=? AND from_user IS NOT NULL ORDER BY id")) as $x)
    if ($x !== null && !isset($u[(int)$x])) $u[(int)$x] = 'Person ' . ++$o;
  $nm = $db->query("SELECT id,name FROM users")->fetchAll(PDO::FETCH_KEY_PAIR);
  $map = [];
  // self (Issue #61): die eigene Person behält ihren Namen («anonymisiert ausser sich selbst»), die übrigen behalten ihre Nummern
  if ($self !== null && isset($u[$self], $nm[$self])) $u[$self] = $nm[$self];
  foreach ($u as $k => $l) if ($k !== $self && isset($nm[$k]) && mb_strlen(trim($nm[$k])) >= 2) $map[(string)$nm[$k]] = $l;
  // gleicher Name = gleiche Bezeichnung (das Log kennt nur Namen, z. B. entfernt und neu erfasst)
  $lab = function ($sql, $pre) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); $r = []; $byName = []; foreach ($s->fetchAll() as $x) { $nx = (string)$x['name']; $byName[$nx] = $byName[$nx] ?? $pre . (count($byName) + 1); $r[(int)$x['id']] = [$byName[$nx], $nx]; } return $r; };
  $res = $lab("SELECT id,name FROM rescuees WHERE incident_id=? ORDER BY id", 'Rettling ');
  $ext = $lab("SELECT id,name FROM externals WHERE incident_id=? ORDER BY id", 'Externe Einsatzkraft ');
  $rn = []; foreach ($res as [$l, $x]) $rn[$x] = $rn[$x] ?? $l;
  $en = []; foreach ($ext as [$l, $x]) $en[$x] = $en[$x] ?? $l;
  // Umbenennungen rückwärts: der alte Name erhält die Bezeichnung des neuen
  $s = $db->prepare("SELECT kind,text FROM incident_log WHERE incident_id=? AND kind IN ('rescuee','ext') ORDER BY id DESC"); $s->execute([$id]);
  foreach ($s->fetchAll() as $r) {
    if ($r['kind'] === 'rescuee' && preg_match('/^ändert den Rettling «([^»]*)» zu «([^»]*)»/u', $r['text'], $m) && isset($rn[$m[2]])) $rn[$m[1]] = $rn[$m[1]] ?? $rn[$m[2]];
    if ($r['kind'] === 'ext' && preg_match('/^ändert die externe Einsatzkraft «([^»]*)» zu «([^»]*)»/u', $r['text'], $m) && isset($en[$m[2]])) $en[$m[1]] = $en[$m[1]] ?? $en[$m[2]];
  }
  foreach ($rn as $x => $l) { $map["«{$x}»"] = "«{$l}»"; if (mb_strlen($x) >= 3 && !isset($map[(string)$x])) $map[(string)$x] = $l; } // Rettlinge auch ohne «» (z. B. in Nachrichten)
  foreach ($en as $x => $l) $map["«{$x}»"] = $map["«{$x}»"] ?? "«{$l}»";
  $keys = array_map('strval', array_keys($map)); usort($keys, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
  $re = $keys ? '/(?<![\p{L}\p{N}])(?:' . implode('|', array_map(fn($k) => preg_quote($k, '/'), $keys)) . ')(?![\p{L}\p{N}])/u' : null;
  return ['u' => $u, 'r' => array_map(fn($x) => $x[0], $res), 'e' => array_map(fn($x) => $x[0], $ext), 'map' => $map, 're' => $re];
}
// Text anonymisieren: Namen ersetzen; bei Rettlingen fällt die Beschreibung weg («…»: Beschreibung)
function anonText($t, $c, $kind = '') {
  if ($t === null || $t === '') return $t;
  if ($kind === 'rescuee') $t = preg_replace('/^((?:erfasst|ändert|meldet einen).*?»): .*$/su', '$1', $t);
  if (!$c['re']) return $t;
  $r = preg_replace_callback($c['re'], fn($m) => $c['map'][$m[0]] ?? $m[0], $t);
  return $r ?? '(Text nicht anonymisierbar)';
}
function anonCfg() { $c = json_decode(setting('anon_cfg', ''), true); $c = is_array($c) ? $c : []; $r = [];
  $d = fn($v) => $v === null || $v === '' || !is_numeric($v) ? null : max(0, min(36500, (int)$v));
  foreach (ANON_STEPS as $k => $_) { $x = is_array($c[$k] ?? null) ? $c[$k] : null; $days = []; // fehlt die Stufe: Vorgabe des Typs, days je Einsatztyp (auch gelöschte, ihre Einsätze laufen weiter nach ihrer Frist)
    foreach (kinds() as $id => $kd) $days[$id] = $d($x !== null ? ($x['days'][$id] ?? null) : anonDef($k, $kd));
    $r[$k] = ['on' => (int)($x['on'] ?? 1) ? 1 : 0, 'days' => $days]; }
  return $r; }
// Vorgabe aus ANON_DEFAULT: nur die beiden angelegten Typen, neue übernehmen die Fristen beim Anlegen
function anonDef($step, $kd) { $i = $kd['perm'] === 'inc_start' ? 0 : ($kd['perm'] === 'ex_start' ? 1 : null); return $i === null ? null : (ANON_DEFAULT[$step][$i] ?? null); }
// würde die Stufe an diesem Einsatz etwas ändern?
function anonTodo($inc, $k) { switch ($k) {
  case 'view': return !(int)$inc['view_anon'];
  case 'voice': global $db; $s = $db->prepare("SELECT 1 FROM voice WHERE incident_id=? AND file IS NOT NULL"); $s->execute([(int)$inc['id']]); $v = $s->fetchColumn(); $s->closeCursor(); return $v !== false; // Sprachaufnahmen (Issue #113)
  case 'replay': return (int)$inc['recorded'] && $inc['rp_anon'] === null;
  case 'log': return !(int)$inc['log_anon'];
  case 'texts': return !(int)$inc['txt_anon'];
  case 'parts': return !(int)$inc['part_anon'];
  case 'track': return (bool)(int)$inc['recorded']; } return false; }
// eine Stufe an einem beendeten Einsatz ausführen, in einer Transaktion; false = nichts zu tun (schon erledigt, nicht beendet, keine Aufzeichnung)
// how: Zusatz im Log, z. B. «(Verwaltung)» oder «(automatisch …)». Die Einträge stehen ohne Person (wie Issue #54).
function anonDo($id, $k, $how) { global $db;
  $db->beginTransaction();
  try {
    $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)$id]); $inc = $s->fetch(); $s->closeCursor();
    if (!$inc || $inc['ended_at'] === null || !anonTodo($inc, $k)) { $db->rollBack(); return false; }
    if ($k !== 'track' && $k !== 'voice') aarArchive($inc); // vor dem ersten Eingriff, in derselben Transaktion: ohne Sicherung keine Anonymisierung («Aufzeichnung löschen» betrifft das Review nicht)
    if ($k === 'texts' && !(int)$inc['log_anon'] && anonStep($inc, 'log', $how)) $inc['log_anon'] = 1; // Freitexte setzen das pseudonymisierte Protokoll voraus (danach fehlten die Namen für die Ersetzung)
    if ($k === 'parts') { // Replay und Protokoll brauchen die Konten für ihre Bezeichnungen, also zuerst
      if ((int)$inc['recorded'] && $inc['rp_anon'] === null && anonStep($inc, 'replay', $how)) $inc['rp_anon'] = '[]';
      if (!(int)$inc['log_anon'] && anonStep($inc, 'log', $how)) $inc['log_anon'] = 1; }
    $ok = anonStep($inc, $k, $how);
    $db->commit(); return $ok;
  } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; } }
// zuerst schreibend sperren (UPDATE mit Bedingung): bei zwei gleichzeitigen Anfragen läuft nur eine durch
function anonStep($inc, $k, $how) { global $db; $id = (int)$inc['id'];
  $claim = function ($sql) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); return $s->rowCount() > 0; };
  switch ($k) {
  case 'view':
    if (!$claim("UPDATE incidents SET view_anon=1 WHERE id=? AND view_anon=0")) return false;
    logev($id, null, 'anon', "Anzeige anonymisiert $how"); return true;
  case 'voice': // Sprachaufnahmen löschen (Issue #113); Transkripte bleiben, sie folgen den Stufen log und texts
    $s = $db->prepare("SELECT * FROM voice WHERE incident_id=? AND file IS NOT NULL"); $s->execute([$id]); $vs = $s->fetchAll(); if (!$vs) return false;
    foreach ($vs as $v) voiceDelAudio($v);
    $db->prepare("UPDATE incidents SET voice_anon=1 WHERE id=?")->execute([$id]);
    logev($id, null, 'anon', "Sprachaufnahmen gelöscht $how"); return true;
  case 'replay':
    if (!$claim("UPDATE incidents SET rp_anon='[]' WHERE id=? AND rp_anon IS NULL AND recorded=1")) return false;
    $c = anonCtx($id); $people = [];
    $up = $db->prepare("UPDATE track SET user_id=? WHERE incident_id=? AND user_id=?"); $us = $db->prepare("UPDATE sos SET user_id=? WHERE incident_id=? AND user_id=?"); // Notruf (Issue #240) wie die Spuren
    foreach (replayParts($id) as $p) { $pid = -(count($people) + 1); $up->execute([$pid, $id, $p['user_id']]); $us->execute([$pid, $id, $p['user_id']]);
      $people[] = ['user_id' => $pid, 'name' => $c['u'][$p['user_id']] ?? 'Einsatzkraft'] + array_intersect_key($p, array_flip(['mode', 'role_id', 'left_at', 'role', 'color', 'mode_name', 'joined'])); }
    $db->prepare("DELETE FROM track WHERE incident_id=? AND user_id>0")->execute([$id]); // Verläufe ohne Teilnahme (z. B. abgelehnt)
    $db->prepare("UPDATE sos SET lat=NULL, lon=NULL, ack_by=NULL, ended_by=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE participants SET lat=NULL, lon=NULL, loc_at=NULL, log_lat=NULL, log_lon=NULL, log_at=NULL, fast_at=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE incidents SET rp_anon=? WHERE id=?")->execute([json_encode($people), $id]);
    logev($id, null, 'anon', "Replay anonymisiert $how"); return true;
  case 'log':
    if (!$claim("UPDATE incidents SET log_anon=1 WHERE id=? AND log_anon=0")) return false;
    $c = anonCtx($id); $who = fn($u) => $c['u'][(int)$u] ?? 'Person';
    $s = $db->prepare("SELECT id,user_id,kind,text,actor FROM incident_log WHERE incident_id=?"); $s->execute([$id]);
    $up = $db->prepare("UPDATE incident_log SET text=?, actor=?, user_id=NULL WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['text'], $c, $r['kind']), $r['user_id'] !== null ? $who($r['user_id']) : $r['actor'], $r['id']]);
    $s = $db->prepare("SELECT id,from_user,from_label,recipients,to_label,text FROM messages WHERE incident_id=?"); $s->execute([$id]);
    $up = $db->prepare("UPDATE messages SET text=?, from_label=?, to_label=?, from_user=NULL, recipients=NULL WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['text'], $c), $r['from_user'] !== null ? $who($r['from_user']) : $r['from_label'],
      $r['to_label'] ?? ($r['recipients'] === null ? 'alle' : implode(', ', array_map($who, json_decode($r['recipients'], true) ?: []))), $r['id']]);
    $s = $db->prepare("SELECT id,user_id,from_label,transcript FROM voice WHERE incident_id=?"); $s->execute([$id]); // Durchsagen (Issue #113) wie Nachrichten
    $up = $db->prepare("UPDATE voice SET transcript=?, from_label=?, user_id=NULL WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['transcript'], $c), $r['user_id'] !== null ? $who($r['user_id']) : $r['from_label'], $r['id']]);
    $db->prepare("UPDATE incidents SET message=? WHERE id=?")->execute([anonText($inc['message'], $c), $id]);
    logev($id, null, 'anon', "Einsatzprotokoll anonymisiert $how"); return true;
  case 'texts':
    if (!$claim("UPDATE incidents SET txt_anon=1 WHERE id=? AND txt_anon=0")) return false;
    $c = anonCtx($id); // vor dem Umbenennen: Bezeichnungen aus den bisherigen Namen
    $up = $db->prepare("UPDATE rescuees SET name=?, descr=NULL WHERE id=?"); foreach ($c['r'] as $rid => $l) $up->execute([$l, $rid]);
    $up = $db->prepare("UPDATE externals SET name=?, descr=NULL WHERE id=?"); foreach ($c['e'] as $eid => $l) $up->execute([$l, $eid]);
    $s = $db->prepare("SELECT id,name FROM pois WHERE incident_id=?"); $s->execute([$id]); $up = $db->prepare("UPDATE pois SET name=? WHERE id=?");
    foreach ($s->fetchAll() as $r) $up->execute([anonText($r['name'], $c), $r['id']]);
    $db->prepare("UPDATE messages SET text='(Text entfernt)' WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE voice SET transcript='(Text entfernt)' WHERE incident_id=? AND transcript IS NOT NULL")->execute([$id]); // Transkripte der Durchsagen (Issue #113)
    $db->prepare("DELETE FROM fb_ans WHERE incident_id=?")->execute([$id]); $db->prepare("UPDATE fb_req SET note=NULL, closed_at=COALESCE(closed_at,?) WHERE incident_id=?")->execute([time(), $id]); // Einsatzfeedback (Issue #103): Freitexte; ein freigegebenes Review hat es vorher gesichert
    logev($id, null, 'anon', "Personenangaben und Freitexte entfernt $how"); return true;
  case 'parts': // negative ID in derselben Reihenfolge wie die Standortverläufe des Replays (Teilnahmen ohne Abgelehnte nach id, danach die Abgelehnten), Bezeichnung in label
    if (!$claim("UPDATE incidents SET part_anon=1 WHERE id=? AND part_anon=0")) return false;
    $c = anonCtx($id); $s = $db->prepare("SELECT id,user_id FROM participants WHERE incident_id=? ORDER BY CASE WHEN mode='declined' THEN 1 ELSE 0 END, id"); $s->execute([$id]);
    $up = $db->prepare("UPDATE participants SET user_id=?, label=?, lat=NULL, lon=NULL, loc_at=NULL, log_lat=NULL, log_lon=NULL, log_at=NULL, fast_at=NULL WHERE id=?"); $n = 0;
    $us = $db->prepare("UPDATE sos SET user_id=? WHERE incident_id=? AND user_id=?"); // Notruf (Issue #240): dieselbe negative ID
    foreach ($s->fetchAll() as $r) { $u = (int)$r['user_id']; $up->execute([-(++$n), $u < 0 ? null : ($c['u'][$u] ?? 'Einsatzkraft'), $r['id']]); if ($u > 0) $us->execute([-$n, $id, $u]); }
    $db->prepare("UPDATE sos SET lat=NULL, lon=NULL, ack_by=NULL, ended_by=NULL WHERE incident_id=?")->execute([$id]);
    // übrige Verweise auf Konten in den Einsatzdaten (ausgelöst von, erfasst/markiert/gerettet von); das After Action Review bleibt unverändert
    $db->prepare("UPDATE incidents SET created_by=NULL WHERE id=?")->execute([$id]);
    $db->prepare("UPDATE rescuees SET created_by=NULL, loc_by=NULL, rescued_by=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE fb_ans SET user_id=NULL WHERE incident_id=?")->execute([$id]); $db->prepare("UPDATE fb_req SET users=NULL, created_by=NULL WHERE incident_id=?")->execute([$id]); // Einsatzfeedback (Issue #103)
    foreach (['externals', 'pois'] as $t) $db->prepare("UPDATE $t SET created_by=NULL WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE veh_links SET by_user=NULL WHERE incident_id=?")->execute([$id]); // Fahrzeuge (Issue #177): wer verladen hat
    logev($id, null, 'anon', "Teilnahmen vom Konto gelöst $how"); return true;
  case 'track':
    if (!$claim("UPDATE incidents SET record=0, recorded=0, rp_anon=NULL WHERE id=? AND recorded=1")) return false;
    foreach (['track', 'rec_periods', 'air_track', 'vehicle_seen'] as $t) $db->prepare("DELETE FROM $t WHERE incident_id=?")->execute([$id]);
    $db->prepare("UPDATE sos SET lat=NULL, lon=NULL WHERE incident_id=?")->execute([$id]); // Notruf (Issue #240): Standort gehört zur Aufzeichnung
    logev($id, null, 'anon', "Aufzeichnung gelöscht $how"); return true; }
  return false; }
// automatisch fällige Stufen (kein Cron: höchstens alle 10 Minuten bei einer Anfrage, je Lauf höchstens 20 Schritte, der Rest beim nächsten Mal)
function anonAuto() { global $db, $now;
  if ((int)setting('anon_auto_at', 0) > $now - 600) return; setSetting('anon_auto_at', (string)$now);
  $n = 0;
  foreach (anonCfg() as $k => $c) { if (!$c['on']) continue;
    foreach ($c['days'] as $kid => $dd) { if ($dd === null) continue;
      $s = $db->prepare("SELECT * FROM incidents WHERE ended_at IS NOT NULL AND ended_at<=? AND kind_id=? ORDER BY ended_at"); $s->execute([$now - $dd * 86400, $kid]);
      foreach ($s->fetchAll() as $inc) { if (!anonTodo($inc, $k)) continue;
        if (anonDo((int)$inc['id'], $k, '(automatisch, ' . ($dd ? $dd . ($dd === 1 ? ' Tag' : ' Tage') . ' nach dem Einsatzende' : 'beim Einsatzende') . ')')) { $n++; alog('info', 'anon', 'Automatisch anonymisiert: ' . ANON_STEPS[$k][0], ['incident' => (int)$inc['id'], 'step' => $k, 'days' => $dd]); }
        if ($n >= 20) { setSetting('anon_auto_at', (string)($now - 540)); return; } } } } }
// Einsatzkräfte fürs Replay: Spezialrolle mit Stand am Ende (Rollenwechsel stehen im Log); joined = erste Annahme (nach dem Anonymisieren des Protokolls: erste Standortmeldung)
function replayParts($id) { global $db;
  $s = $db->prepare("SELECT p.user_id,p.mode,p.role_id,p.left_at,COALESCE(u.name,p.label,'Einsatzkraft') name,r.name role,r.color,m.name mode_name,COALESCE((SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=p.incident_id AND l.user_id=p.user_id AND l.kind='accept'),(SELECT MIN(ts) FROM track t WHERE t.incident_id=p.incident_id AND t.user_id=p.user_id)) joined
     FROM participants p LEFT JOIN users u ON u.id=p.user_id LEFT JOIN roles r ON r.id=p.role_id LEFT JOIN modes m ON m.code=p.mode WHERE p.incident_id=? AND p.mode<>'declined' ORDER BY p.id"); // label: vom Konto gelöste Teilnahme
  $s->execute([$id]); return array_map(fn($r) => ints($r, ['user_id', 'role_id', 'left_at', 'joined']), $s->fetchAll()); }
function incById($id) { global $db; $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)$id]); return $s->fetch() ?: fail('Einsatz nicht gefunden', 404); }

/* ---------- AI-Assistent (Issue #111) ---------- */
// Der Server baut den Kontext je Funktion selbst (gleiche Rechte wie die Ansicht) und fragt den Anbieter per curl; ein API-Schlüssel verlässt den Server nie.
// Funktionen: Schlüssel => [Bezeichnung, Bereich, Companion möglich, Beschreibung]
// Bereich: inc = je Einsatztyp (dazu Spezialrollen im Einsatz), plan = je Einsatztyp mit vorbereiteten Übungen, adm = Verwaltung ohne Einsatz, any = Einsatztypen und Verwaltung
const AI_FN = [
  'aar' => ['After Action Review', 'inc', 1, 'Entwürfe für die Textfelder aus Einsatzdaten und Einsatzlog; begleitend: Entwurf für die leeren Felder beim Öffnen'],
  'log' => ['Zusammenfassung des Einsatzlogs', 'inc', 1, 'Zusammenfassung in Worten zum Log (Verwaltung und Meine Einsätze); begleitend: beim Öffnen des Logs'],
  'sit' => ['Lagezusammenfassung im Einsatz', 'inc', 1, 'Kurze Lagezusammenfassung im laufenden Einsatz (☰-Menü); begleitend: höchstens alle 5 Minuten neu'],
  'plan' => ['Übungsvorbereitung', 'plan', 0, 'Vorschläge für weitere Elemente, Meldungen und den Ablauf einer vorbereiteten Übung'],
  'stats' => ['Statistik in Worten', 'adm', 0, 'Auswertung der Einsatzstatistik in Worten: Entwicklung, Auffälligkeiten'],
  'chat' => ['Freie Fragen', 'any', 0, 'Eigene Fragen im Fenster des AI-Assistenten zu den Daten der jeweiligen Ansicht (Einsatz, Log, Übung, Statistik); in der Verwaltung auch ohne Daten'],
];
const AI_MODES = ['off' => 'Aus', 'cmd' => 'Auf Abruf', 'comp' => 'Begleitend'];
const AI_RANK = ['off' => 0, 'cmd' => 1, 'comp' => 2];
const AI_PROV = ['openai' => 'OpenAI-kompatibel (Chat Completions, auch Ollama, LM Studio)', 'anthropic' => 'Anthropic (Claude)'];
// anon, round_loc: je Einsatztyp {Typ-ID: 0|1}, fehlt = 1; matrix {u<Benutzerrolle>|r<Spezialrolle>: {Funktion: {Typ-ID|adm: Modus}}}
const AI_DEFAULT = ['on' => 0, 'provider' => 'openai', 'base_url' => '', 'model' => '', 'timeout' => 60, 'max_tokens' => 1500, 'anon' => [], 'round_loc' => [], 'day_limit' => 200, 'user_limit' => 30, 'matrix' => null];
const AI_SIT_S = 300; // Lagezusammenfassung: so lange gilt die letzte Antwort (Companion)
const AI_CHAT_N = 10; // freie Fragen: so viele frühere Fragen mit Antwort gehen mit
// Spalten der Freigabe je Funktion: aktive Einsatztypen (ID als Text) und/oder 'adm'
function aiCtxs($fn) { $s = AI_FN[$fn][1]; $r = [];
  if ($s !== 'adm') foreach (kindsActive() as $k) if ($s !== 'plan' || $k['plans']) $r[] = (string)$k['id'];
  if ($s === 'adm' || $s === 'any') $r[] = 'adm'; return $r; }
// gilt auch für Einsätze gelöschter Typen (deren Einstellung bleibt)
function aiCtxOk($fn, $ctx) { $s = AI_FN[$fn][1]; if ($ctx === 'adm') return $s === 'adm' || $s === 'any'; if ($s === 'adm' || !ctype_digit($ctx)) return false;
  $k = kinds()[(int)$ctx] ?? null; return $k && ($s !== 'plan' || $k['plans']); }
// Einstellung ai (ohne Schlüssel, der steht getrennt in ai_key). Ältere Fassungen: Rollen-ID ohne «u», Arten real/ex (= Typen ohne/mit vorbereiteten Übungen), anon/round_loc als ein Wert
// Ohne Einstellung: Systemadministrator überall auf Abruf, ausser Lagezusammenfassung bei Typen ohne vorbereitete Übungen (scharfe Einsätze)
function aiCfg() { global $AI_CFG, $db; if ($AI_CFG !== null) return $AI_CFG;
  $c = json_decode((string)setting('ai', ''), true); $c = (is_array($c) ? $c : []) + AI_DEFAULT; $ks = kinds();
  if (is_array($c['matrix'])) { $m = [];
    foreach ($c['matrix'] as $r => $fs) { $r = (string)$r; if (ctype_digit($r)) $r = 'u' . $r; if (!is_array($fs)) continue;
      foreach ($fs as $f => $xs) foreach ((array)$xs as $x => $v) { $x = (string)$x;
        if ($x === 'real' || $x === 'ex') { foreach ($ks as $k) if (!$k['deleted'] && (bool)$k['plans'] === ($x === 'ex')) $m[$r][$f][(string)$k['id']] = $m[$r][$f][(string)$k['id']] ?? $v; }
        else $m[$r][$f][$x] = $v; } }
    $c['matrix'] = $m; }
  else { $c['matrix'] = [];
    foreach ($db->query("SELECT id FROM uroles WHERE sys='admin'")->fetchAll(PDO::FETCH_COLUMN) as $r) foreach (AI_FN as $f => $_) foreach (aiCtxs($f) as $x)
      $c['matrix']['u' . $r][$f][$x] = $f === 'sit' && !($ks[(int)$x]['plans'] ?? 0) ? 'off' : 'cmd'; }
  foreach (['anon', 'round_loc'] as $p) { $v = $c[$p]; $c[$p] = []; foreach ($ks as $k) $c[$p][(string)$k['id']] = is_array($v) ? (int)($v[(string)$k['id']] ?? 1) : (int)$v; }
  return $AI_CFG = $c; }
// Datenschutz je Einsatztyp (Namen ersetzen, Koordinaten runden); Verwaltung ohne Einsatz: immer an
function aiPriv($ctx, $p) { return $ctx === 'adm' ? 1 : (int)(aiCfg()[$p][(string)$ctx] ?? 1); }
function aiKey() { return (string)setting('ai_key', ''); }
// eingerichtet: eingeschaltet, Modell, bei Anthropic ein Schlüssel, sonst eine Basis-URL (eigene Server wie Ollama brauchen keinen Schlüssel)
function aiReady() { $c = aiCfg(); return (int)$c['on'] && trim((string)$c['model']) !== '' && ($c['provider'] === 'anthropic' ? aiKey() !== '' : trim((string)$c['base_url']) !== ''); }
// höchster erlaubter Modus über alle Benutzerrollen der Person und, im Einsatz, ihre Spezialrolle (wie die Rechte: der höchste gilt)
function aiMax($fn, $ctx, $role = null) { global $me; $ctx = (string)$ctx; if (!aiReady() || !isset(AI_FN[$fn]) || !aiCtxOk($fn, $ctx)) return 'off'; $m = aiCfg()['matrix']; $r = 0;
  foreach ($me['uroles'] as $u) $r = max($r, AI_RANK[$m['u' . $u['id']][$fn][$ctx] ?? 'off'] ?? 0);
  if ($role && $ctx !== 'adm' && AI_FN[$fn][1] !== 'plan') $r = max($r, AI_RANK[$m['r' . (int)$role][$fn][$ctx] ?? 'off'] ?? 0);
  if (!AI_FN[$fn][2]) $r = min($r, 1); return array_search($r, AI_RANK, true); }
// gewählter Modus der Person (users.ai_modes, fehlt = höchster erlaubter), höchstens der erlaubte
function aiMode($fn, $ctx, $role = null) { global $me; $mx = aiMax($fn, $ctx, $role); $w = $me['ai_modes'][$fn] ?? null; return is_string($w) && isset(AI_RANK[$w]) && AI_RANK[$w] < AI_RANK[$mx] ? $w : $mx; }
// Spezialrolle der Person im Einsatz (nur mit Teilnahme)
function aiRole($inc) { $p = part((int)$inc['id']); return $p && $p['mode'] !== 'declined' && $p['role_id'] !== null ? (int)$p['role_id'] : null; }
// Modi der einsatzbezogenen Funktionen je Einsatz (Zeilen mit id und kind_id): ai = {Funktion: Modus}, ohne eingerichteten Assistenten nichts
function aiRows($rows) { global $db, $uid; if (!aiReady()) return $rows;
  $s = $db->prepare("SELECT incident_id,role_id FROM participants WHERE user_id=? AND mode<>'declined'"); $s->execute([$uid]); $ro = $s->fetchAll(PDO::FETCH_KEY_PAIR);
  foreach ($rows as &$r) { $o = []; foreach (AI_FN as $f => $d) if ($d[1] === 'inc' || $d[1] === 'any') $o[$f] = aiMode($f, (string)(int)$r['kind_id'], $ro[(int)$r['id']] ?? null); $r['ai'] = $o; }
  unset($r); return $rows; }
function aiInc($inc) { return aiReady() ? aiRows([$inc])[0]['ai'] : null; }
// für me: je Funktion die Modi je Bereich (ohne Spezialrolle), den höchsten erlaubten (Profil, mit Spezialrollen) und die Wahl; null = für diese Person gibt es keinen AI-Assistenten
function aiMe() { global $me, $db; if (!aiReady()) return null; $r = []; $roles = array_map('intval', $db->query("SELECT id FROM roles WHERE active=1")->fetchAll(PDO::FETCH_COLUMN));
  foreach (AI_FN as $f => $x) { $mx = 0; $m = [];
    foreach (aiCtxs($f) as $k) { $m[$k] = aiMode($f, $k); $mx = max($mx, AI_RANK[aiMax($f, $k)]); if ($k !== 'adm') foreach ($roles as $ro) $mx = max($mx, AI_RANK[aiMax($f, $k, $ro)]); }
    if ($mx) $r[$f] = ['name' => $x[0], 'descr' => $x[3], 'modes' => (object)$m, 'max' => array_search($mx, AI_RANK, true), 'choice' => $me['ai_modes'][$f] ?? null]; }
  return $r ?: null; }
function aiT($ts) { return $ts === null ? '–' : (new DateTime('@' . (int)$ts))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('d.m.Y H:i'); }
function aiHm($ts) { return $ts === null ? '–' : (new DateTime('@' . (int)$ts))->setTimezone(new DateTimeZone('Europe/Zurich'))->format('H:i'); }
function aiDur($s) { $s = max(0, (int)$s); return $s >= 3600 ? floor($s / 3600) . ' h ' . floor($s % 3600 / 60) . ' min' : floor($s / 60) . ' min'; }
// Standorte gerundet senden: Koordinaten auf 3 Nachkommastellen (ca. 100 m)
function aiRound($t) { return preg_replace('/(?<![\d.])(\d{1,3}\.\d{3})\d+/', '$1', $t); }
// Einsatz als Text für die KI; c = anonCtx (Bezeichnungen statt Namen) oder null
function aiIncText($inc, $c, $withLog = true) { $d = aarDoc($inc, $c, (bool)$c, false, false, null); $i = $d['inc']; $L = [];
  $L[] = 'Einsatztyp «' . kindOf($inc)['name'] . '»' . ($i['plan'] ? ' (vorbereitete Übung «' . ($c ? anonText($i['plan'], $c) : $i['plan']) . '»)' : '') . ', Alarm ' . aiT($i['alarm_at']) . ($i['ended_at'] ? ', Ende ' . aiT($i['ended_at']) . ', Dauer ' . aiDur($i['ended_at'] - $i['alarm_at']) : ', läuft seit ' . aiDur(time() - $i['alarm_at']));
  $L[] = 'Alarmmeldung: ' . ($i['message'] ?: '–');
  if ($i['creator']) $L[] = 'Ausgelöst von: ' . $i['creator'];
  if ($i['flow_ms'] !== null) $L[] = 'Fliessgeschwindigkeit: ' . round($i['flow_ms'] * 3.6, 1) . ' km/h';
  if ($i['lat'] !== null) $L[] = 'PLS (Point last seen) des Einsatzes: ' . sprintf('%.5F, %.5F', $i['lat'], $i['lon']);
  if ($i['first_accept']) $L[] = 'Erste Annahme: ' . aiDur($i['first_accept'] - $i['alarm_at']) . ' nach dem Alarm';
  if ($i['first_area']) $L[] = 'Suchgebiet erstmals erreicht: ' . aiDur($i['first_area'] - $i['alarm_at']) . ' nach dem Alarm';
  $L[] = ''; $L[] = 'Einsatzkräfte (' . count($d['people']) . '):';
  foreach ($d['people'] as $p) $L[] = '- ' . $p['name'] . ($p['mode'] ? ', ' . $p['mode'] : '') . ($p['role'] ? ', Spezialrolle ' . $p['role'] : '') . ($p['joined'] ? ', dabei ab ' . aiHm($p['joined']) : '') . ($p['left_at'] ? ', ausgetreten ' . aiHm($p['left_at']) : '');
  $res = array_filter($d['rescuees'], fn($r) => !$r['removed']);
  if ($res) { $L[] = ''; $L[] = 'Rettlinge:'; foreach ($res as $r) $L[] = '- ' . $r['name'] . ($r['loc_at'] ? ', Fundort gemeldet ' . aiHm($r['loc_at']) : ', vermisst') . ($r['rescued_at'] ? ', gerettet ' . aiHm($r['rescued_at']) : ''); }
  $ext = array_filter($d['externals'], fn($r) => !$r['removed']);
  if ($ext) { $L[] = ''; $L[] = 'Externe Einsatzkräfte:'; foreach ($ext as $r) $L[] = '- ' . $r['name'] . ($r['role'] ? ' (' . $r['role'] . ')' : '') . ($r['descr'] ? ': ' . $r['descr'] : ''); }
  if ($withLog) { $L[] = ''; $L[] = 'Einsatzlog (chronologisch, Zeit Person: Eintrag):'; $n = 0;
    foreach ($d['log'] as $r) { if (++$n > 600) { $L[] = '… (weitere Einträge gekürzt)'; break; } $L[] = aiHm($r['ts']) . ' ' . ($r['name'] ?: 'System') . ': ' . mb_substr((string)$r['text'], 0, 500); } }
  return [implode("\n", $L), $d]; }
const AI_SYS = 'Du unterstützt eine Einsatzgruppe der Wasserrettung (Fliessgewässer, Schweiz). Schreibe auf Deutsch in Schweizer Rechtschreibung (immer «ss», nie «ß»), sachlich und knapp. '
  . 'Bezeichnungen wie «Einsatzkraft 3», «Person 1», «Rettling 2» oder «Externe Einsatzkraft 1» sind Pseudonyme: übernimm sie unverändert und versuche nie, Personen zu erraten.';
const AI_FACTS = ' Stütze dich nur auf die gelieferten Daten und erfinde keine Fakten, Zeiten, Namen oder Zahlen; fehlt etwas, schreibe «(bitte ergänzen)».';
// Anfrage beim Anbieter: msgs = Text oder Liste [role, content] (user/assistant abwechselnd); Rückgabe [Text, Tokens, Modell], Fehler als AiErr
function aiCall($sys, $msgs, $maxTok = null) { $c = aiCfg(); $key = aiKey(); $rl = reqLang(); if ($rl !== 'de') $sys .= ' Antworte in der Sprache ' . LANG_AI[$rl] . ' (die Daten sind deutsch; JSON-Schlüssel und Bezugspunkte unverändert).'; // Mehrsprachigkeit (Issue #66)
  if ($c['provider'] === 'anthropic' && $key === '') fail('Für Anthropic ist kein API-Schlüssel hinterlegt', 503);
  if (!function_exists('curl_init')) fail('Auf dem Server fehlt curl', 503);
  if (is_string($msgs)) $msgs = [['role' => 'user', 'content' => $msgs]];
  $mt = (int)($maxTok ?? $c['max_tokens']); $model = trim((string)$c['model']); @set_time_limit((int)$c['timeout'] + 20);
  if ($c['provider'] === 'anthropic') { $url = rtrim(trim((string)$c['base_url']) ?: 'https://api.anthropic.com', '/') . '/v1/messages';
    $h = ['Content-Type: application/json', 'x-api-key: ' . $key, 'anthropic-version: 2023-06-01'];
    $body = ['model' => $model, 'max_tokens' => $mt, 'system' => $sys, 'messages' => $msgs]; }
  else { $url = rtrim(trim((string)$c['base_url']), '/') . '/chat/completions'; $h = ['Content-Type: application/json']; if ($key !== '') $h[] = 'Authorization: Bearer ' . $key;
    $body = ['model' => $model, 'max_tokens' => $mt, 'temperature' => 0.3, 'messages' => array_merge([['role' => 'system', 'content' => $sys]], $msgs)]; }
  [$ne, $no] = netCheck($url); if ($ne) throw new AiErr($ne);
  $k = curl_init($url); curl_setopt_array($k, CURL_CA + $no + [CURLOPT_POST => 1, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => 1,
    CURLOPT_TIMEOUT => (int)$c['timeout'], CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']);
  $r = curl_exec($k); $code = curl_getinfo($k, CURLINFO_HTTP_CODE); $err = $r === false ? (curl_errno($k) === CURLE_OPERATION_TIMEDOUT ? 'Zeitüberschreitung' : curl_error($k)) : ''; // ohne curl_close: wirkungslos seit PHP 8.0, veraltet ab 8.5
  if ($r === false) throw new AiErr('Keine Antwort vom AI-Anbieter: ' . $err);
  $j = json_decode($r, true);
  if ($code !== 200) { $m = is_array($j) ? ($j['error']['message'] ?? (is_string($j['error'] ?? null) ? $j['error'] : null) ?? $j['message'] ?? null) : null; throw new AiErr('AI-Anbieter (HTTP ' . $code . '): ' . mb_substr((string)($m ?? $r), 0, 300)); }
  if ($c['provider'] === 'anthropic') { $t = implode('', array_map(fn($x) => $x['text'] ?? '', array_filter((array)($j['content'] ?? []), fn($x) => ($x['type'] ?? '') === 'text'))); $tok = (int)($j['usage']['input_tokens'] ?? 0) + (int)($j['usage']['output_tokens'] ?? 0); }
  else { $t = (string)($j['choices'][0]['message']['content'] ?? ''); $tok = (int)($j['usage']['total_tokens'] ?? 0); }
  if (trim($t) === '') throw new AiErr('Der AI-Anbieter lieferte keine Antwort');
  return [trim($t), $tok, (string)($j['model'] ?? $model)]; }
class AiErr extends Exception {}
function aiUse($fn, $incId, $tok, $ok, $err = null) { global $db, $now, $uid; if (!$ok) alog('warn', 'ai', 'Anfrage fehlgeschlagen', ['fn' => $fn, 'incident' => $incId, 'err' => $err === null ? null : mb_substr((string)$err, 0, 200)]);
$db->prepare("INSERT INTO ai_usage(ts,user_id,fn,incident_id,tokens,ok,err) VALUES(?,?,?,?,?,?,?)")->execute([$now, $uid, $fn, $incId, (int)$tok, $ok ? 1 : 0, $err === null ? null : mb_substr($err, 0, 300)]); }
// Kostenbremse: Abfragen der letzten 24 Stunden gesamt und je Person (0 = unbegrenzt)
function aiLimit() { global $db, $now, $uid; $c = aiCfg();
  $q = fn($w, $a) => (int)(function () use ($db, $w, $a) { $s = $db->prepare("SELECT COUNT(*) FROM ai_usage WHERE ts>? $w"); $s->execute($a); $v = $s->fetchColumn(); $s->closeCursor(); return $v; })();
  if ((int)$c['day_limit'] && $q('', [$now - 86400]) >= (int)$c['day_limit']) fail('Tageslimit des AI-Assistenten erreicht (' . (int)$c['day_limit'] . ' Abfragen in 24 Stunden)', 429);
  if ((int)$c['user_limit'] && $q('AND user_id=?', [$now - 86400, $uid]) >= (int)$c['user_limit']) fail('Dein Tageslimit für den AI-Assistenten ist erreicht (' . (int)$c['user_limit'] . ' Abfragen in 24 Stunden)', 429); }
// Pseudonyme der Antwort zurück in die Namen, die die Person sehen darf: c = Kontext der Anfrage, cv = anonCtx der Ansicht oder null (Namen)
function aiDeanon($t, $c, $cv, $id) { global $db; if (!$c) return $t; $map = [];
  $nm = $db->query("SELECT id,name FROM users")->fetchAll(PDO::FETCH_KEY_PAIR);
  foreach ($c['u'] as $u => $l) $map[$l] = $cv ? ($cv['u'][$u] ?? $l) : ($nm[$u] ?? $l);
  foreach (['r' => 'rescuees', 'e' => 'externals'] as $k => $tb) { $s = $db->prepare("SELECT id,name FROM $tb WHERE incident_id=?"); $s->execute([$id]); $n = $s->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($c[$k] as $x => $l) $map[$l] = $map[$l] ?? ($cv ? ($cv[$k][$x] ?? $l) : (trim((string)($n[$x] ?? '')) !== '' ? $n[$x] : $l)); }
  $map = array_filter($map, fn($v, $k) => $v !== $k, ARRAY_FILTER_USE_BOTH); if (!$map) return $t;
  $ks = array_keys($map); usort($ks, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
  return preg_replace_callback('/(?<![\p{L}\p{N}])(?:' . implode('|', array_map(fn($k) => preg_quote($k, '/'), $ks)) . ')(?![\p{L}\p{N}])/u', fn($m) => $map[$m[0]], $t) ?? $t; }
function aiJson($t) { if (preg_match('/\{.*\}/s', $t, $m)) { $j = json_decode($m[0], true); if (is_array($j)) return $j; } return null; }
// Übungsvorbereitung: vorgeschlagene Elemente prüfen und Standorte aus Bezugspunkt + Versatz (Meter Ost/Nord) berechnen.
// Ergebnis je Element in den Feldern von ex/inject/save; ref/of = E<id> (bestehend) oder N… (anderer Vorschlag, wird beim Erstellen ersetzt); ll null = kein Bezugspunkt
function aiPlanEls($L, $refs) { global $db; $R = [];
  foreach ($db->query("SELECT id,name FROM roles WHERE active=1")->fetchAll() as $r) $R[mb_strtolower(trim($r['name']))] = (int)$r['id'];
  $S = fn($v, $n) => mb_substr(trim(is_scalar($v) ? (string)$v : ''), 0, $n);
  $M = fn($v) => is_numeric($v) && $v >= 0 && $v <= 1440 ? (int)round($v) : null;
  $out = []; $own = [];
  foreach (array_slice(is_array($L) ? array_values($L) : [], 0, 12) as $e) { if (!is_array($e)) continue;
    $k = (string)($e['kind'] ?? ''); if (!isset(EX_KINDS[$k])) continue;
    $label = $S($e['label'] ?? '', 120); if ($label === '') continue;
    $key = preg_replace('/[^A-Za-z0-9]/', '', (string)($e['key'] ?? '')) ?: 'N' . (count($out) + 1); if (isset($refs[$key]) || isset($own[$key])) $key = 'N' . (count($out) + 1) . 'x';
    $o = ['key' => $key, 'kind' => $k, 'label' => $label, 'msg' => $S($e['msg'] ?? '', 2000), 'auto' => $M($e['auto'] ?? null), 'ago' => in_array($k, ['pls', 'res', 'seen'], true) ? $M($e['ago'] ?? null) : 0, 'll' => null, 'at' => null, 'east_m' => 0, 'north_m' => 0];
    $find = fn($r) => $refs[$r] ?? $own[$r] ?? null;
    if ($k === 'extdel') { $of = (string)($e['of'] ?? ''); $t = $find($of); if (!$t || $t['k'] !== 'ext') continue; $o['of'] = $of; $o['ll'] = $t['ll']; $o['at'] = $t['label']; }
    else { $at = (string)($e['at'] ?? ''); $t = $find($at);
      if ($t && $t['ll']) { $ea = max(-30000, min(30000, (float)($e['east_m'] ?? 0))); $no = max(-30000, min(30000, (float)($e['north_m'] ?? 0)));
        $la = $t['ll'][0] + $no / 111320; $o['ll'] = [round($la, 6), round($t['ll'][1] + $ea / (111320 * cos(deg2rad($la))), 6)]; $o['at'] = $t['label']; $o['east_m'] = (int)round($ea); $o['north_m'] = (int)round($no); } }
    if ($k === 'res' || $k === 'ext') $o['name'] = $S($e['name'] ?? '', 80) ?: mb_substr($label, 0, 80);
    if ($k === 'res' || $k === 'seen' || $k === 'ext') $o['descr'] = $S($e['descr'] ?? '', $k === 'ext' ? 500 : 1000);
    if ($k === 'seen') { $of = (string)($e['of'] ?? 'unk'); $t = $find($of);
      if ($of === 'new') $o['name'] = $S($e['name'] ?? '', 80) ?: mb_substr($label, 0, 80);
      elseif ($t && $t['k'] === 'res') { $o['of'] = $of; $o['of_label'] = $t['label']; } else $of = 'unk';
      if ($of === 'new' || $of === 'unk') $o['of'] = $of; }
    if ($k === 'ext') { $rn = mb_strtolower($S($e['role'] ?? '', 80)); $o['role_id'] = $R[$rn] ?? null; $o['role'] = $o['role_id'] ? $S($e['role'], 80) : null; $o['abbr'] = $S($e['abbr'] ?? '', 4); }
    $own[$key] = ['ll' => $o['ll'], 'label' => $label, 'k' => $k === 'ext' ? 'ext' : ($k === 'res' || $k === 'seen' && in_array($o['of'] ?? '', ['new', 'unk'], true) ? 'res' : null)];
    $out[] = $o; }
  return $out; }
// Eingaben der Verwaltung prüfen (ai/cfg/save)
function aiIn($in) { global $db; $o = aiCfg(); $c = [];
  $c['on'] = (int)!empty($in['on'] ?? $o['on']);
  $c['provider'] = (string)($in['provider'] ?? $o['provider']); if (!isset(AI_PROV[$c['provider']])) fail('Unbekannter Anbieter');
  $u = trim((string)($in['base_url'] ?? $o['base_url']));
  // eigene Server (z. B. Ollama im eigenen Netz) auch über http
  if ($u !== '' && (strlen($u) > 300 || !filter_var($u, FILTER_VALIDATE_URL) || !preg_match('#^https?://[^/?\#@\s]+(/|$)#i', $u))) fail('Ungültige Basis-URL (https://… oder http://…)');
  if ($u === '' && $c['provider'] === 'openai' && $c['on']) fail('Für OpenAI-kompatible Anbieter braucht es eine Basis-URL');
  $c['base_url'] = $u;
  $c['model'] = mb_substr(trim((string)($in['model'] ?? $o['model'])), 0, 120); if ($c['on'] && $c['model'] === '') fail('Bitte ein Modell angeben');
  foreach (['timeout' => [5, 300], 'max_tokens' => [100, 8000], 'day_limit' => [0, 100000], 'user_limit' => [0, 10000]] as $k => [$a, $b]) {
    $v = $in[$k] ?? $o[$k]; if (!is_numeric($v) || (int)$v < $a || (int)$v > $b) fail("Ungültiger Wert für $k ($a bis $b)"); $c[$k] = (int)$v; }
  // Datenschutz je Einsatztyp; nicht übergebene (z. B. gelöschte Typen) behalten ihren Wert
  foreach (['anon', 'round_loc'] as $p) { $c[$p] = $o[$p]; foreach ((array)($in[$p] ?? []) as $k => $v) if (isset(kinds()[(int)$k]) && ctype_digit((string)$k)) $c[$p][(string)$k] = (int)!empty($v); $c[$p] = (object)$c[$p]; }
  $ids = ['u' => array_map('strval', $db->query("SELECT id FROM uroles")->fetchAll(PDO::FETCH_COLUMN)), 'r' => array_map('strval', $db->query("SELECT id FROM roles")->fetchAll(PDO::FETCH_COLUMN))]; $m = [];
  foreach ((array)($in['matrix'] ?? $o['matrix']) as $r => $fs) { $r = (string)$r; $t = substr($r, 0, 1); if (!isset($ids[$t]) || !in_array(substr($r, 1), $ids[$t], true) || !is_array($fs)) continue;
    foreach ($fs as $f => $ks) { if (!isset(AI_FN[$f]) || !is_array($ks) || $t === 'r' && AI_FN[$f][1] !== 'inc' && AI_FN[$f][1] !== 'any') continue;
      foreach ($ks as $k => $v) { $k = (string)$k; if (!aiCtxOk($f, $k) || $t === 'r' && $k === 'adm' || !isset(AI_MODES[$v])) continue; if ($v === 'comp' && !AI_FN[$f][2]) $v = 'cmd'; $m[$r][$f][$k] = $v; } } }
  $c['matrix'] = (object)$m; return $c; }
// Kontext und Auftrag je Funktion; prüft die Rechte wie die zugehörige Ansicht.
// Rückgabe: p = Auftrag mit Daten, data = nur die Daten (freie Fragen), ctx = Einsatztyp-ID oder adm, inc = Einsatz-ID, c = anonCtx der Anfrage, cv = der Ansicht, role = Spezialrolle, x = Zusatz
// chat = 1: nur die Daten (freie Fragen dazu), ohne die Prüfungen des Auftrags (z. B. AAR: alle Felder ausgefüllt)
function aiTask($fn, $in) { global $db, $uid, $now; $q = trim(mb_substr((string)($in['q'] ?? ''), 0, 2000)); $chat = !empty($in['chat']);
  $wish = $q !== '' && !$chat ? "\n\nZusätzlicher Wunsch der Person: $q" : '';
  if ($fn === 'aar') { $inc = incById($in['id'] ?? 0); aarEditable($inc); $id = (int)$inc['id']; $ctx = (string)(int)$inc['kind_id'];
    $forced = (int)$inc['log_anon'] || $inc['rp_anon'] !== null || (int)$inc['view_anon']; $c = aiPriv($ctx, 'anon') || $forced ? anonCtx($id) : null; $cv = $forced ? anonCtx($id) : null;
    [$txt, $d] = aiIncText($inc, $c); $data = (array)$d['data'];
    $known = []; foreach (aarCfg()['fields'] as $f) if (in_array($f['type'], ['head', 'img'], true) || trim(is_scalar($data[$f['id']] ?? '') ? (string)($data[$f['id']] ?? '') : 'x') === '') continue; else $known[] = '- ' . $f['label'] . ': ' . mb_substr(is_scalar($data[$f['id']]) ? (string)$data[$f['id']] : json_encode($data[$f['id']], JSON_UNESCAPED_UNICODE), 0, 1500);
    $dt = "=== Einsatzdaten ===\n$txt" . ($known ? "\n\n=== Bereits erfasste Angaben im After Action Review ===\n" . implode("\n", $known) : '');
    $r = ['data' => $dt, 'ctx' => $ctx, 'inc' => $id, 'c' => $c, 'cv' => $cv, 'role' => aiRole($inc), 'p' => '', 'x' => []]; if ($chat) return $r;
    $fs = array_values(array_filter(aarCfg()['fields'], fn($f) => in_array($f['type'], ['text', 'area'], true)));
    $only = isset($in['field']) ? (string)$in['field'] : null; if ($only !== null) $fs = array_values(array_filter($fs, fn($f) => $f['id'] === $only));
    elseif (empty($in['all'])) $fs = array_values(array_filter($fs, fn($f) => trim((string)($data[$f['id']] ?? '')) === ''));
    if (!$fs) fail($only !== null ? 'Für dieses Feld gibt es keinen Vorschlag' : 'Alle Textfelder sind bereits ausgefüllt');
    $ask = implode("\n", array_map(fn($f) => '- ' . $f['id'] . ' (' . ($f['type'] === 'area' ? 'mehrzeilig, einige Sätze oder Stichpunkte' : 'einzeilig, kurz') . '): ' . $f['label'] . ($f['hint'] ? ' – Hinweis: ' . $f['hint'] : '') . (trim((string)($data[$f['id']] ?? '')) !== '' ? "\n  Bisheriger Text (überarbeiten, Inhalt beibehalten): " . mb_substr((string)$data[$f['id']], 0, 3000) : ''), $fs));
    $r['p'] = "Erstelle Entwürfe für Felder eines After Action Review (Nachbesprechung) zu diesem Einsatz.\n\n$dt\n\n"
      . "=== Gesuchte Felder (ID, Art: Bezeichnung) ===\n$ask\n\nAntworte ausschliesslich mit einem JSON-Objekt {\"<Feld-ID>\": \"<Text>\"} für genau diese Felder, ohne weitere Erklärung. Was sich aus den Daten nicht ableiten lässt (z. B. Bewertungen, Gefühle, Lehren), formuliere als Frage zur Nachbesprechung oder «(bitte ergänzen)».$wish";
    $r['x'] = ['fields' => array_column($fs, 'id'), 'key' => $only ?? (empty($in['all']) ? 'empty' : 'all')]; return $r; }
  if ($fn === 'log') { $inc = incById($in['id'] ?? 0); $id = (int)$inc['id']; $ctx = (string)(int)$inc['kind_id']; $v = incView($id); if ($v && !myBtns()['log']) fail('Das Einsatzlog ist für Einsatzkräfte ausgeschaltet', 403);
    $va = $v === 2 || (int)$inc['view_anon'] || ($v && anonAny($inc)); $self = $v ? $uid : null; $c = aiPriv($ctx, 'anon') || $va ? anonCtx($id) : null; $cv = $va ? anonCtx($id, $self) : null;
    [$txt] = aiIncText($inc, $c);
    $p = "Fasse diesen Einsatz anhand der Daten und des Einsatzlogs zusammen. Gliederung mit kurzen Zwischentiteln: Überblick (2–3 Sätze), Ablauf mit den wichtigsten Zeitpunkten, Kräfte und Rettlinge, Auffälligkeiten (z. B. lange Wartezeiten, offene Punkte). Höchstens 300 Wörter, keine Bewertung von Personen.\n\n$txt$wish";
    return ['p' => $p, 'data' => $txt, 'ctx' => $ctx, 'inc' => $id, 'c' => $c, 'cv' => $cv, 'role' => aiRole($inc), 'x' => ['key' => $v ? "v$v:$self" : 'adm']]; }
  if ($fn === 'sit') { $inc = activeIncident(); if (!$inc || (int)$inc['id'] !== (int)($in['id'] ?? 0)) fail('Der Einsatz läuft nicht mehr', 409); $id = (int)$inc['id']; $ctx = (string)(int)$inc['kind_id'];
    $pp = part($id); if (!(($pp && $pp['mode'] !== 'declined') || canManage($inc) || exLead($inc))) fail('Die Lagezusammenfassung gibt es nur für Teilnehmende', 403);
    $c = aiPriv($ctx, 'anon') ? anonCtx($id) : null; [$txt, $d] = aiIncText($inc, $c, false);
    $s = $db->prepare("SELECT p.user_id,p.lat,p.lon,p.loc_at,p.left_at,p.mode FROM participants p WHERE p.incident_id=? AND p.mode<>'declined'"); $s->execute([$id]); $loc = [];
    foreach ($s->fetchAll() as $r) if ($r['lat'] !== null && $r['left_at'] === null) $loc[] = '- ' . ($c ? ($c['u'][(int)$r['user_id']] ?? 'Einsatzkraft') : ($db->query('SELECT name FROM users WHERE id=' . (int)$r['user_id'])->fetchColumn() ?: '?')) . ': ' . sprintf('%.5F, %.5F', $r['lat'], $r['lon']) . ($r['loc_at'] ? ' (Stand ' . aiHm($r['loc_at']) . ')' : '');
    $src = array_map(fn($x) => sprintf('%.5F, %.5F', $x['lat'], $x['lon']) . (isset($x['at']) ? ' seit ' . aiHm($x['at']) : ''), plsSources($inc, incRes($inc)));
    $log = array_slice($d['log'], -80); $lt = implode("\n", array_map(fn($r) => aiHm($r['ts']) . ' ' . ($r['name'] ?: 'System') . ': ' . mb_substr((string)$r['text'], 0, 300), $log));
    $dt = "Jetzt: " . aiHm($now) . "\n\n$txt\n\nPLS fürs Suchgebiet:\n" . ($src ? '- ' . implode("\n- ", $src) : '–') . "\n\nStandorte der Einsatzkräfte:\n" . ($loc ? implode("\n", $loc) : '–') . "\n\nLetzte Log-Einträge und Nachrichten:\n" . ($lt ?: '–');
    $p = "Erstelle eine kurze Lagezusammenfassung für den laufenden Einsatz. Höchstens 8 kurze Punkte: Lage und Auftrag, Suchgebiet/PLS, eingesetzte Kräfte und Positionen, Rettlinge, offene Punkte und nächste sinnvolle Schritte (nur als Hinweis, keine Befehle).\n\n$dt$wish";
    return ['p' => $p, 'data' => $dt, 'ctx' => $ctx, 'inc' => $id, 'c' => $c, 'cv' => null, 'role' => aiRole($inc), 'x' => ['key' => 'u']]; }
  if ($fn === 'plan') { plannerOnly(); $s = $db->prepare("SELECT * FROM ex_plans WHERE id=? AND active=1"); $s->execute([(int)($in['id'] ?? 0)]); $pl = $s->fetch(); $s->closeCursor(); if (!$pl) fail('Übung nicht gefunden', 404);
    $k = planKind($pl); if (!$k) fail('Kein Einsatztyp erlaubt vorbereitete Übungen', 409);
    $roles = $db->query("SELECT name FROM roles WHERE active=1 ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    // Bezugspunkte für neue Elemente: bestehende Elemente (E<id>) und die festen Standorte der Übung (P<id>); Koordinaten rechnet aiPlanEls aus Versatz in Metern
    $J = exInjects((int)$pl['id']); $refs = [];
    foreach ($J as $j) if ($j['lat'] !== null) $refs['E' . $j['id']] = ['ll' => [(float)$j['lat'], (float)$j['lon']], 'k' => $j['kind'] === 'ext' ? 'ext' : ($j['kind'] === 'res' || $j['kind'] === 'seen' && $j['ref_id'] === null ? 'res' : null), 'label' => $j['label']];
    $fp = array_values(array_filter(placesOf(null), fn($r) => $r['active'])); $sel = placeSel($pl); if ($sel !== null) $fp = array_values(array_filter($fp, fn($r) => in_array($r['id'], $sel, true)));
    $fp = array_merge($fp, placesOf((int)$pl['id']));
    // Navigationspunkte (Issue #182) als eigene Bezugspunkte P<id>N<n>, Eigenschaften (z. B. Flusssperrung) im Text
    $pn = array_column(placeProps(), 'name', 'id');
    foreach ($fp as $r) { $refs['P' . $r['id']] = ['ll' => [(float)$r['lat'], (float)$r['lon']], 'k' => null, 'label' => $r['name']];
      foreach ($r['nav'] as $n => $v) $refs['P' . $r['id'] . 'N' . ($n + 1)] = ['ll' => [$v['lat'], $v['lon']], 'k' => null, 'label' => $r['name'] . ', Navigationspunkt ' . ($v['note'] ?: $n + 1)]; }
    $pt = implode("\n", array_map(fn($r) => '- [P' . $r['id'] . '] ' . $r['name'] . ($r['descr'] ? ', ' . $r['descr'] : '') . sprintf(', Standort %.5F, %.5F', $r['lat'], $r['lon'])
      . (($q = array_values(array_intersect_key($pn, array_flip($r['props'])))) ? ', Eigenschaften: ' . implode(', ', $q) : '')
      . implode('', array_map(fn($v, $n) => sprintf('; [P%dN%d] Navigationspunkt %s %.5F, %.5F', $r['id'], $n + 1, $v['note'] ? '«' . $v['note'] . '»' : '', $v['lat'], $v['lon']), $r['nav'], array_keys($r['nav']))), $fp));
    $el = array_map(fn($j) => '- [E' . $j['id'] . '] ' . (EX_KINDS[$j['kind']] ?? $j['kind']) . ': ' . $j['label'] . ($j['name'] ? ', Name ' . $j['name'] : '') . ($j['descr'] ? ', ' . $j['descr'] : '') . ($j['lat'] !== null ? sprintf(', Standort %.5F, %.5F', $j['lat'], $j['lon']) : '') . ($j['auto'] !== null ? ', automatisch ' . (int)$j['auto'] . ' min nach dem Start' : ', Freigabe von Hand') . ((int)$j['ago'] ? ', PLS ' . (int)$j['ago'] . ' min vor der Freigabe' : '') . ($j['msg'] ? ', Meldung: ' . $j['msg'] : '') . ($j['released'] !== null ? ' (bereits freigegeben)' : ''), $J);
    $dt = "Übung (Einsatztyp «{$k['name']}»): {$pl['title']}\nAufgebotsmeldung: " . ($pl['message'] ?: '–') . "\nSpezialrollen: " . (implode(', ', $roles) ?: '–') . "\n\nBisherige Elemente (Arten: " . implode(', ', EX_KINDS) . "):\n" . ($el ? implode("\n", $el) : '– (noch keine)') . "\n\nFeste Standorte:\n" . ($pt ?: '–');
    if (!empty($in['chat'])) return ['p' => '', 'data' => $dt, 'ctx' => (string)$k['id'], 'inc' => null, 'c' => null, 'cv' => null, 'role' => null, 'x' => []];
    $p = "Hilf bei der Vorbereitung einer Übung mit Vorschlägen für weitere Elemente. Antworte nur mit einem JSON-Objekt, ohne Text davor oder danach:\n"
      . "{\"text\": \"Hinweise zum Ablauf und zu Lernzielen, höchstens 200 Wörter\", \"elements\": [höchstens 8 neue Elemente in der Reihenfolge des Ablaufs]}\n"
      . "Jedes Element: {\"key\": \"N1\" (eigene Kennung N1, N2 …), \"kind\": \"pls|res|seen|ext|extdel\", \"label\": \"Bezeichnung\", \"name\": \"Name (bei res, ext und seen mit of new)\", \"descr\": \"Beschreibung (res, seen, ext)\", "
      . "\"at\": \"Bezugspunkt: E… (bestehendes Element), P… (fester Standort) oder N… (früheres neues Element)\", \"east_m\": Meter nach Osten (negativ = Westen), \"north_m\": Meter nach Norden (negativ = Süden), "
      . "\"of\": \"bei seen: gesichteter Rettling (E…/N… eines Elements res oder seen) oder new (neuer Rettling) oder unk (unbekannter Rettling); bei extdel: die externe Einsatzkraft (E…/N… eines Elements ext), dann ohne at\", "
      . "\"role\": \"Spezialrolle aus der Liste (nur ext)\", \"abbr\": \"Kürzel bis 4 Zeichen (nur ext)\", \"auto\": Minuten nach dem Start für die automatische Freigabe oder null (von Hand), \"ago\": PLS-Zeitpunkt in Minuten vor der Freigabe oder null (nur pls, res, seen), \"msg\": \"Meldung an die Teilnehmenden bei der Freigabe\"}\n"
      . "Arten: pls = PLS des Einsatzes setzen oder verschieben, res = neuer vermisster Rettling mit eigenem PLS, seen = Rettling gesichtet (neuer PLS), ext = externe Einsatzkraft (z. B. Posten einer anderen Organisation), extdel = externe Einsatzkraft abziehen. "
      . "Standorte immer relativ zu einem Bezugspunkt mit Versatz in Metern, keine Koordinaten und keine erfundenen Ortsnamen. Die Fliessrichtung ist nicht bekannt: leite sie aus den bestehenden Elementen ab, sonst kleine Abstände (bis ca. 1 km). Ohne Bezugspunkt at weglassen.\n\n$dt$wish";
    return ['p' => $p, 'data' => $dt, 'ctx' => (string)$k['id'], 'inc' => null, 'c' => null, 'cv' => null, 'role' => null, 'x' => ['key' => 'p' . (int)$pl['id'], 'refs' => $refs]]; }
  if ($fn === 'stats') { need('stats'); $rows = $db->query("SELECT i.id,i.kind_id,i.alarm_at,i.ended_at,(SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode<>'declined') acc,(SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='accept') fa,(SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='area') far,(SELECT COUNT(*) FROM rescuees r WHERE r.incident_id=i.id AND r.removed IS NULL) res,(SELECT COUNT(*) FROM rescuees r WHERE r.incident_id=i.id AND r.removed IS NULL AND r.rescued_at IS NOT NULL) rsd FROM incidents i WHERE i.ended_at IS NOT NULL ORDER BY i.id DESC LIMIT 200")->fetchAll();
    if (!$rows) fail('Es gibt noch keine beendeten Einsätze');
    $L = array_map(fn($r) => '- ' . kindOf($r)['name'] . ' ' . aiT($r['alarm_at']) . ', Dauer ' . aiDur($r['ended_at'] - $r['alarm_at']) . ', ' . (int)$r['acc'] . ' Einsatzkräfte' . ($r['fa'] ? ', erste Annahme nach ' . aiDur($r['fa'] - $r['alarm_at']) : '') . ($r['far'] ? ', Suchgebiet nach ' . aiDur($r['far'] - $r['alarm_at']) : '') . ((int)$r['res'] ? ', Rettlinge ' . (int)$r['res'] . ' (gerettet ' . (int)$r['rsd'] . ')' : ''), $rows);
    $dt = "Beendete Einsätze (neueste zuerst, heute ist " . aiT($now) . ", Einsatztyp am Anfang jeder Zeile):\n" . implode("\n", $L);
    $p = "Werte diese Einsatzstatistik in Worten aus (ohne Personen): Anzahl und Entwicklung je Einsatztyp, Reaktionszeiten (Alarm bis erste Annahme, bis Suchgebiet), Anzahl Einsatzkräfte, Auffälligkeiten und Anregungen. Die Einsatztypen getrennt betrachten (Übungen nicht mit scharfen Einsätzen vermischen). Höchstens 300 Wörter.\n\n$dt$wish";
    return ['p' => $p, 'data' => $dt, 'ctx' => 'adm', 'inc' => null, 'c' => null, 'cv' => null, 'role' => null, 'x' => ['key' => 's']]; }
  fail('Unbekannte Funktion'); }
// Aufgebot (Issue #90): Wer nicht aufgeboten ist, sieht einen Einsatz ohne open_all des Typs nicht und kann nichts daran tun (ausser die Einsatzleitung erlaubt allen den Beitritt, open_join)
if (strncmp($route, 'incident/', 9) === 0 && !in_array($route, ['incident/start', 'incident/state', 'incident/log', 'incident/replay', 'incident/anon/replay', 'incident/anon/log', 'incident/replay/delete'], true) && ($inc = activeIncident()) && !incAllowed($inc))
  fail('Du bist für diesen Einsatz nicht aufgeboten', 403);

// Einrückoption ohne Standortfreigabe: Standortmeldungen werden nicht gespeichert (serverseitig erzwungen)
if ($route === 'incident/location' && ($inc = activeIncident()) && ($p = part($inc['id'])) && !modeShares($p['mode'])) out(['ok' => true, 'shared' => false]);

/* ---------- Datenschutzauszug (Issue #199) ---------- */
// Auskunft je Person (Recht dsar, Auskunftsrecht nach DSG) und Datenexport der ganzen Organisation (Recht dsar_org). Der Server liefert die Daten,
// PDF und ZIP entstehen im Browser (wie das After Action Review). Nie dabei: Passwörter, Schlüssel und Zugangstoken (DSAR_HIDE, DSAR_SECRET).
// Jeder Auszug steht im Verlauf (Einstellung dsar_hist, höchstens DSAR_HIST) und im Applikationslog, ohne Inhalte.
const DSAR_HIST = 200;
const DSAR_SECRET = ['ai_key', 'mail_in_key', 'mail_in_pass', 'pgapi_key', 'postgis_pass', 'vapid', 'voice_lk_secret', 'voice_tr_key']; // Einstellungen: Wert wird nie ausgegeben
const DSAR_HIDE = ['users' => ['pass_hash', 'token', 'totp_secret', 'totp_new', 'totp_rec'], 'sessions' => ['token'], 'push_subs' => ['endpoint', 'p256dh', 'auth'], 'push_native' => ['token'], 'voice_guests' => ['token'], 'incidents' => ['public_token'], 'ex_plans' => ['public_token'], 'fed_partners' => ['secret'], 'doc_ext' => ['token']];
// Tabellen des Datenexports: Tabelle => [Bezeichnung, Sortierung]. Neue Tabellen hier aufnehmen (sonst fehlen sie im Export). Nicht dabei: ai_cache (Zwischenspeicher der AI-Antworten),
// veh_cand (Zwischenstand des automatischen Verbunds), aar_arch_part (gesicherte PDFs, als eigene Dateien über dsar/file).
const DSAR_TABLES = ['users' => ['Personen', 'id'], 'uroles' => ['Benutzerrollen', 'id'], 'user_uroles' => ['Zuweisung der Benutzerrollen', 'user_id,urole_id'], 'sessions' => ['Gerätesitzungen', 'id'],
  'push_subs' => ['Web-Push-Abonnements', 'id'], 'push_native' => ['Push der Apps', 'id'], 'inc_groups' => ['Einsatzgruppen', 'id'], 'inc_group_members' => ['Mitglieder der Einsatzgruppen', 'group_id,user_id'],
  'absences' => ['Abwesenheiten', 'id'], 'avail_rules' => ['Regelmässige Einsatzzeiten', 'id'], 'skills' => ['Fähigkeiten (Ausbildung)', 'id'], 'user_skills' => ['Ausbildung je Person', 'id'],
  'inc_kinds' => ['Einsatztypen', 'id'], 'modes' => ['Einrückoptionen', 'id'], 'roles' => ['Spezialrollen', 'id'], 'incidents' => ['Einsätze', 'id'], 'participants' => ['Teilnahmen', 'id'],
  'incident_log' => ['Einsatzlog', 'id'], 'messages' => ['Nachrichten', 'id'], 'track' => ['Aufzeichnung (Standortverlauf)', 'id'], 'rec_periods' => ['Aufgezeichnete Zeiträume', 'id'],
  'air_track' => ['Aufzeichnung Luftfahrzeuge', 'id'], 'rescuees' => ['Rettlinge', 'id'], 'rescuee_marks' => ['Frühere Rettling-Markierungen', 'id'], 'water_time' => ['Wasserzeiten', 'id'], 'externals' => ['Externe Einsatzkräfte', 'id'],
  'pois' => ['Markierungen, Bereiche und Linien', 'id'], 'inc_hydro' => ['Pegel und Abfluss im Einsatz', 'id'], 'hydro_note' => ['Meldungen zur Fliessgeschwindigkeit', 'id'], 'hydro_curve' => ['Kennlinien der Messstationen', 'station'], 'hydro_reach' => ['Abschnitte der Gewässer', 'id'], 'voice' => ['Durchsagen (Funk)', 'id'], 'voice_channels' => ['Funkkanäle', 'id'],
  'voice_guests' => ['Funk-Links für Externe', 'id'], 'voice_conf' => ['Anwesenheit in der Konferenz', 'incident_id,ident'], 'voice_mute' => ['Stummschaltungen', 'incident_id,channel_id,ident'],
  'ex_plans' => ['Planungen (vorbereitete Übungen)', 'id'], 'ex_injects' => ['Elemente der Planungen', 'id'], 'ex_signups' => ['Anmeldungen zu Übungen', 'id'], 'ext_templates' => ['Vorlagen externe Einsatzkräfte', 'id'],
  'places' => ['Feste Standorte', 'id'], 'place_cats' => ['Kategorien fester Standorte', 'id'], 'place_props' => ['Eigenschaften fester Standorte', 'id'], 'place_nav' => ['Navigationspunkte', 'id'],
  'veh_kinds' => ['Fahrzeugarten', 'id'], 'vehicles' => ['Fahrzeuge', 'id'], 'vehicle_seen' => ['Sichtungen der Fahrzeuge', 'id'], 'veh_links' => ['Verbund der Fahrzeuge', 'id'],
  'aar' => ['After Action Reviews', 'incident_id'], 'aar_img' => ['Bilder der After Action Reviews', 'id'], 'aar_arch' => ['Gesicherte After Action Reviews', 'incident_id'], 'aar_arch_img' => ['Bilder gesicherter Reviews', 'incident_id,img_id'],
  'fed_partners' => ['Partnerorganisationen', 'id'], 'fed_joint' => ['Gemeinsame Einsätze', 'id'], 'fed_joint_m' => ['Mitglieder gemeinsamer Einsätze', 'id'], 'fed_jmsg' => ['Gemeinsamer Nachrichtenkanal', 'id'], 'sos' => ['Notrufe (SOS)', 'id'],
  'fb_req' => ['Anfragen Einsatzfeedback', 'incident_id'], 'fb_ans' => ['Antworten Einsatzfeedback', 'id'], 'ai_usage' => ['Nutzung AI-Assistent', 'id'], 'app_log' => ['Applikationslog', 'id'],
  'doc_folders' => ['Ordner der Dokumentenablage', 'id'], 'docs' => ['Einträge der Dokumentenablage', 'id'], 'doc_files' => ['Dateien der Dokumentenablage (Angaben)', 'id'], 'doc_imgs' => ['Bilder in Seiten der Dokumentenablage', 'id'],
  'doc_user' => ['Favoriten und Lesebestätigungen', 'user_id,doc_id'], 'doc_ack_due' => ['Verlangte Lesebestätigungen', 'doc_id,user_id'], 'doc_sug' => ['Vorschläge zur Dokumentenablage', 'id'], 'doc_ext' => ['Dokumente für Externe', 'id'],
  'doc_view' => ['Eigene Anzeige der Dokumente', 'user_id,kid'], 'place_docs' => ['Dokumente an festen Standorten', 'place_id,doc_id'],
  'concepts' => ['Einsatzkonzepte', 'id'], 'concept_items' => ['Elemente der Einsatzkonzepte', 'id'], 'inc_concepts' => ['Einsatzkonzepte in Einsätzen', 'id'],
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
    'cc_posts' => ccDsar($id), // zugeteilte Posten in Einsatzkonzepten (Issue #260)
    'jmsg' => $rows("SELECT j.incident_id,m.at,m.text FROM fed_jmsg m JOIN fed_joint j ON j.id=m.joint_id WHERE m.src=0 AND m.uid=? ORDER BY m.at", fn($r) => ['incident_id' => (int)$r['incident_id'], 'at' => (int)$r['at'], 'text' => $r['text']]), // gemeinsamer Kanal (Issue #60)
    'wtime' => $rows("SELECT w.* FROM water_time w JOIN participants p ON p.id=w.part_id WHERE p.user_id=? ORDER BY w.start_at", fn($r) => ['incident_id' => (int)$r['incident_id'], 'start_at' => (int)$r['start_at'], 'end_at' => $t($r['end_at']), 'suit' => wtSuitName($r['suit']), 'temp' => $r['temp'] === null ? null : (float)$r['temp'], 'limit_min' => intdiv((int)$r['lim_s'], 60), 'auto' => (int)$r['auto']]), // Wasserzeit (Issue #241)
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
    'applog' => $rows("SELECT at,lvl,cat,msg,route FROM app_log WHERE user_id=? ORDER BY at DESC LIMIT 5000", fn($r) => ['at' => (int)$r['at'], 'lvl' => $r['lvl'], 'cat' => APPLOG_CATS[$r['cat']] ?? $r['cat'], 'msg' => $r['msg'], 'route' => $r['route']]),
  ]; }
// Rahmen der Auszüge: Organisation, Logo, Aufbewahrung (Anonymisierung, Applikationslog), wer und wann
function dsarMeta() { global $me, $now; $l = (string)setting('aar_logo', ''); $lg = legalCfg();
  return ['at' => $now, 'by' => $me['name'], 'org' => orgInfo()['name'], 'legal' => array_intersect_key($lg, array_flip(['org', 'addr', 'contact', 'privacy'])), 'logo' => str_starts_with($l, 'data:image/') ? $l : null,
    'applog_days' => applogDays(), 'version' => verInfo()['full']]; }
/* ---------- Endgültig löschen (Issue #211) ---------- */
// Mit dem Spezialrecht purge lassen sich auch Elemente löschen, die sonst nur deaktiviert werden oder gar nicht löschbar sind.
// Je Art: [Bezeichnung, nötiges Bereichsrecht]; purgeInfo beschreibt die Folgen (Rückfrage im Frontend), purgeDo löscht in einer Transaktion.
const PURGE_KINDS = ['incident' => ['Einsatz', 'stats'], 'user' => ['Benutzer', 'users'], 'mode' => ['Einrückoption', 'cfg_inc'], 'role' => ['Spezialrolle', 'cfg_inc'],
  'ext_template' => ['Vorlage externe Einsatzkraft', 'cfg_inc'], 'skill' => ['Fähigkeit', 'skills'], 'veh_kind' => ['Fahrzeugart', 'cfg_map'], 'vehicle' => ['Fahrzeug', 'cfg_map'], 'doc' => ['Eintrag der Dokumentenablage', 'docs'], 'doc_folder' => ['Ordner der Dokumentenablage', 'docs'], 'concept' => ['Einsatzkonzept', 'concepts']];
// Tabellen mit Daten eines Einsatzes (Spalte incident_id); neue Tabellen mit incident_id hier aufnehmen
const PURGE_INC_TABLES = ['participants', 'incident_log', 'messages', 'track', 'rec_periods', 'air_track', 'rescuees', 'rescuee_marks', 'externals', 'pois', 'inc_hydro',
  'voice', 'voice_guests', 'voice_conf', 'voice_mute', 'aar', 'aar_img', 'aar_arch', 'aar_arch_img', 'aar_arch_part', 'fb_req', 'fb_ans', 'vehicle_seen', 'veh_links', 'fed_joint', 'doc_ext', 'hydro_note', 'water_time', 'sos', 'inc_concepts'];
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
  $db->prepare("DELETE FROM vehicles WHERE id=?")->execute([$v]); } }
function purgeDo($k, $id, $name) {
  global $db, $uid, $now;
  $db->beginTransaction();
  if ($k === 'incident') {
    try { foreach (['fed_jmsg', 'fed_joint_m'] as $t) $db->prepare("DELETE FROM $t WHERE joint_id IN (SELECT id FROM fed_joint WHERE incident_id=?)")->execute([$id]); } catch (Throwable $e) {} // gemeinsamer Einsatz (Issue #60)
    foreach (PURGE_INC_TABLES as $t) { try { $db->prepare("DELETE FROM $t WHERE incident_id=?")->execute([$id]); } catch (Throwable $e) {} }
    try { $db->prepare("UPDATE ai_usage SET incident_id=NULL WHERE incident_id=?")->execute([$id]); } catch (Throwable $e) {}
    $db->prepare("UPDATE incidents SET parent_id=NULL WHERE parent_id=?")->execute([$id]); $db->prepare("UPDATE vehicles SET seen_inc=NULL WHERE seen_inc=?")->execute([$id]);
    foreach ($db->query("SELECT id FROM ex_plans WHERE incident_id=" . (int)$id)->fetchAll() as $p) { // vorbereitete Übung wie ex/plan/reset zurücksetzen
      $db->prepare("UPDATE ex_plans SET incident_id=NULL WHERE id=?")->execute([$p['id']]);
      $db->prepare("UPDATE ex_injects SET released=NULL, released_by=NULL, rescuee_id=NULL, ext_id=NULL WHERE plan_id=?")->execute([$p['id']]);
      $db->prepare("DELETE FROM ex_signups WHERE plan_id=?")->execute([$p['id']]); }
    $db->prepare("DELETE FROM incidents WHERE id=?")->execute([$id]);
  } elseif ($k === 'user') {
    foreach (['user_uroles', 'push_subs', 'inc_group_members', 'absences', 'avail_rules', 'sessions', 'push_native', 'user_skills', 'ex_signups', 'fb_ans', 'doc_user', 'doc_ack_due', 'doc_view'] as $t) $db->prepare("DELETE FROM $t WHERE user_id=?")->execute([$id]); docSugUser($id);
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
    @unlink(__DIR__ . '/data/air/inc' . $id . '.json'); }
  alog('warn', $k === 'user' ? 'user' : ($k === 'incident' ? 'inc' : 'cfg'), PURGE_KINDS[$k][0] . ' endgültig gelöscht', ['id' => $id]); // ohne Namen (Personendaten)
}
function dsarTable($t) { if (!isset(DSAR_TABLES[$t])) fail('Unbekannte Tabelle'); return $t; }
function dsarRow($t, $r) { foreach (DSAR_HIDE[$t] ?? [] as $k) if (array_key_exists($k, $r)) $r[$k] = $r[$k] === null ? null : '(entfernt)';
  if ($t === 'settings' && in_array($r['k'], DSAR_SECRET, true)) $r['v'] = $r['v'] === null || $r['v'] === '' ? $r['v'] : '(entfernt)';
  if ($t === 'settings' && $r['k'] === 'mail_in_uid') $r['v'] = '(technisch)';
  return $r; }

// ausgeschaltete Funktionen serverseitig sperren (FEATURE_ROUTES)
if (array_key_exists($route, FEATURE_ROUTES) && ($inc = activeIncident()) && !feature($inc, FEATURE_ROUTES[$route]))
  fail('Die Funktion «' . FEATURES[FEATURE_ROUTES[$route]] . '» ist für «' . kindOf($inc)['name'] . '» ausgeschaltet', 403);

try { anonAuto(); } catch (Throwable $e) { alog('err', 'anon', 'Automatische Anonymisierung fehlgeschlagen: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } // fällige automatische Anonymisierung (Issue #87)
// Applikationslog (Issue #139): Einträge älter als applog_days löschen, höchstens einmal pro Stunde
try { if ((int)setting('applog_purge_at', 0) < $now - 3600) { setSetting('applog_purge_at', (string)$now); $db->prepare("DELETE FROM app_log WHERE at<?")->execute([$now - applogDays() * 86400]); } } catch (Throwable $e) {}
try { if (!$me['must_change']) geoAuto(); } catch (Throwable $e) { alog('err', 'geo', 'Abgleich der Geodaten: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } // Abgleich übernommener Standorte mit der Quelle (Issue #182), täglich im Nachlauf
if (strncmp($route, 'fed/', 4) === 0) $FED ? fedServe($route) : fedAdmin($route); // Verbund (Issue #60)
try { if (!$me['must_change']) mailAuto(); } catch (Throwable $e) { alog('err', 'mail', 'E-Mail-Alarm: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } // E-Mail-Alarm (Issue #65): Postfach im Nachlauf abrufen, höchstens alle every Sekunden
flowRoute($route); // Fliessgeschwindigkeit (Issue #254), Routen hydro/flow, hydro/along, hydro/curve*, hydro/reach*
docRoute($route); // Dokumentenablage (Issue #229), beendet die Anfrage bei eigenen Routen
wtRoute($route); // Wasserzeit (Issue #241), ebenso
ccRoute($route); // Einsatzkonzepte (Issue #260)
switch ($route) {
 case 'me': out(['me' => $me + mapsFor(null) + ['lang_default' => langDefault(), 'langs' => LANGS, 'phone_cfg' => phoneCfg(), 'coord_default' => setting('coord_sys', 'lv95'), 'speed_default' => speedDefault(), 'rd_speeds' => rdSpeeds(), 'kinds' => kindsPub(), 'nav_apps' => navApps(), 'nav_default' => navDefault(), 'symbols' => symActive(), 'sym_free' => symCfg()['free'], 'sym_sets' => array_map(fn($x) => $x[0], SYM_SETS), 'features' => featuresAll(), 'my_runs' => myRuns(), 'groups' => myGroups(), 'absent' => absNow($uid)[$uid] ?? null, 'ai' => aiMe(), 'org' => legalCfg()['org'], 'org_info' => orgInfo(), 'session' => $sid ? 1 : 0, 'version' => verPub(), 'app_min' => appMin(), 'beacon_cfg' => beaconMe(), 'skills' => skillSum($uid), 'docs' => docMe(), 'docs_cfg' => docCfgPub(), 'wt' => wtMe($uid), 'sos_cfg' => sosCfgPub(), 'pw_rules' => pwPub(), 'totp' => totpMe($uid)]]); // skills: Ausbildung (Issue #117), Anzahl abgelaufen/bald/fehlende Pflicht // org: Name der Organisation, damit die native App das Backend benennen kann (Issue #108); session 1 = Gerätesitzung // ai: AI-Assistent je Funktion (Issue #111) // my_runs: Meine Einsätze (Issue #61); coord_sys null = Standard der Verwaltung; rd_speeds für das Werkzeug Flussdistanz; kinds: Einsatztypen für «… starten»; features je Einsatztyp für die Flussdistanz ohne Einsatz
 case 'roles': out(array_map(fn($r) => ints($r, ['id', 'is_lead', 'is_post', 'can_message', 'can_voice', 'sec']), $db->query("SELECT id,name,color,is_lead,is_post,can_message,can_voice,sec FROM roles WHERE active=1 ORDER BY id")->fetchAll())); // sec: Spezialrolle für Sekundäreinsätze (Issue #164)
 case 'modes': // alle, auch deaktivierte (für die Anzeige bestehender Teilnahmen); sec: Einrückoption für Sekundäreinsätze (Issue #164)
  out(array_map(fn($r) => ints($r, ['id', 'share_location', 'active', 'lead_rights', 'counts', 'sec']), $db->query("SELECT id,code,name,share_location,active,lead_rights,counts,sec FROM modes ORDER BY id")->fetchAll()));

 case 'overpass': // Gewässernetz für Suchgebiet und Flussdistanz (alle angemeldeten Personen): around [m, lat, lon] oder bbox [s, w, n, e]; Antwort wie Overpass
  overpassServe(overpassQuery($in), overpassArea($in));
 case 'overpass/stat': // Ergebnisse der direkten Abfragen des Geräts (Rückfall bei 502) für die Statistik: results [{url, ok, ms, err}], nur hinterlegte Server
  foreach (array_slice((array)($in['results'] ?? []), 0, 8) as $x) {
    if (!is_array($x) || !in_array($x['url'] ?? null, overpassActive(), true)) continue;
    opStat($x['url'], 'device', !empty($x['ok']), min(max(0, (float)($x['ms'] ?? 0)), 120000), empty($x['ok']) ? (mb_substr(trim((string)($x['err'] ?? '')), 0, 150) ?: 'Fehler') : null);
  }
  out(['ok' => true]);
 case 'overpass/stats': need('cfg_map'); // Statistik für die Verwaltung (Geodaten-Quellen)
  out(['since' => (int)setting('overpass_stats_since', '0') ?: null, 'rows' => array_map(fn($r) => ints($r, ['uses', 'ok', 'fails', 'ok_ms', 'last_ok', 'last_fail']), $db->query("SELECT * FROM overpass_stats ORDER BY url, src")->fetchAll())]);
 case 'overpass/stats/reset': need('cfg_map');
  $db->exec("DELETE FROM overpass_stats"); setSetting('overpass_stats_since', (string)time()); out(['ok' => true]);
 case 'overpass/put': // Ergebnis einer direkten Abfrage des Geräts (Rückfall bei 502), gleiche Parameter wie overpass plus elements
  overpassPut(overpassQuery($in), $in['elements'] ?? null, overpassArea($in));

 case 'incident/air': // Helikopter in der Relevanzzone des laufenden Einsatzes (Issue #73), Abruf alle paar Sekunden durch die Einsatz-App
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz', 404);
  if (!airAllowed($inc)) fail('Helikopter sind für dich nicht freigegeben', 403);
  out(airServe($inc));
 case 'air/home': // Helikopter ohne Einsatz (Issue #130): im Umkreis home_km um die aktiven permanenten festen Standorte, alle Angemeldeten
  if (!airHomeOn()) fail('Helikopter ohne Einsatz sind ausgeschaltet', 403);
  out(airServeZ(airHomeZone(), 'home', null, 'Keine aktiven festen Standorte'));
 /* ---------- Pegel und Abfluss (Issue #125) ---------- */
 case 'hydro': // Messstationen mit aktuellen Werten: ids = Liste der Stations-IDs, ohne ids alle (Auswahl im Profil); alle Angemeldeten, solange die Funktion für einen Einsatztyp an ist
  $inc = activeIncident(); if (!hydroOn() && !($inc && feature($inc, 'hydro'))) fail('Pegel & Abfluss ist ausgeschaltet', 403);
  $locs = hydroLocs(); [$L, $raw] = hydroLatest(); $ids = isset($in['ids']) ? array_slice(array_map('strval', (array)$in['ids']), 0, 60) : array_keys($locs); $o = [];
  foreach ($ids as $i) if (isset($locs[$i])) $o[] = hydroRow($locs[$i], $L);
  out(['stations' => $o, 'at' => (int)($raw['at'] ?? 0) ?: null, 'err' => !array_filter(hydroCfg()['src']) ? 'Keine Datenquelle eingeschaltet (Verwaltung → Pegel & Abfluss)' : (!$locs ? 'Messstationen des BAFU nicht abrufbar' : (!$L ? 'Messwerte des BAFU nicht abrufbar' : null))]);
 case 'hydro/status': need('cfg_map'); // Verwaltung: Stand der Zwischenspeicher, «Jetzt abrufen» mit fresh=1 (verwirft die zwischengespeicherten Messwerte)
  if (!empty($in['fresh'])) @unlink(__DIR__ . '/data/hydro/bafu.json');
  $t = microtime(true); $locs = hydroLocs(); [$L, $raw] = hydroLatest(); $ms = (int)((microtime(true) - $t) * 1000);
  out(['stations' => count($locs), 'rivers' => count(array_filter($locs, fn($s) => $s['type'] === 'river')), 'values' => count($L), 'at' => (int)($raw['at'] ?? 0) ?: null, 'fail_at' => (int)($raw['fail_at'] ?? 0) ?: null, 'ms' => $ms, 'status' => (object)hydroStat()]);
 case 'hydro/test': need('cfg_map'); // Verwaltung: eine Quelle direkt abfragen (ohne Zwischenspeicher der Messwerte), mit Beispiel Aare Brugg (2016)
  $k = (string)($in['src'] ?? ''); if (!isset(HYDRO_SOURCES[$k])) fail('Unbekannte Datenquelle');
  $t = microtime(true); $r = hydroSrc($k); $ms = (int)((microtime(true) - $t) * 1000);
  if (!$r) out(['ok' => false, 'ms' => $ms, 'err' => hydroStat()[$k]['err'] ?? null]);
  $ex = isset($r['locs']['2016']) ? hydroRow($r['locs']['2016'], $r['vals']) : null;
  out(['ok' => true, 'ms' => $ms, 'stations' => count($r['locs']), 'values' => count($r['vals']), 'example' => $ex ? hydroName($ex) . ': ' . hydroText($ex) : null]);
 /* ---------- Gewässernetz aus PostGIS (Issue #131) ---------- */
 case 'postgis/test': need('cfg_map'); // Verbindung, Tabelle und eine Beispielabfrage (Umkreis 5 km um lat/lon, Standard Bern); cfg = noch nicht gespeicherte Einstellung, Passwort leer = gespeichertes
  $c = isset($in['cfg']) ? pgIn(['on' => 0] + (array)$in['cfg']) : pgCfg(); $pw = is_string($in['cfg']['pass'] ?? null) && $in['cfg']['pass'] !== '' ? $in['cfg']['pass'] : (string)setting('postgis_pass', '');
  if ($c['host'] === '' || $c['db'] === '' || $c['user'] === '') out(['ok' => false, 'err' => 'Host, Datenbank und Benutzer angeben']);
  $t = microtime(true); $r = ['ok' => false, 'ext' => extension_loaded('pdo_pgsql') ? 1 : 0];
  try { $p = pgConnect($c, $pw); $r['connect_ms'] = (int)((microtime(true) - $t) * 1000);
    $r['postgis'] = (string)$p->query("SELECT PostGIS_Lib_Version()")->fetchColumn();
    $tb = explode('.', $c['table']); $s = $p->prepare("SELECT to_regclass(?)"); $s->execute([pgTable($c)]); if (!$s->fetchColumn()) throw new RuntimeException('Tabelle ' . $c['table'] . ' nicht gefunden');
    $s = $p->prepare("SELECT Find_SRID(?, ?, 'geom')"); $s->execute([count($tb) > 1 ? $tb[0] : 'public', end($tb)]); $r['srid'] = (int)$s->fetchColumn();
    if ($r['srid'] !== 4326) throw new RuntimeException('Spalte geom hat SRID ' . $r['srid'] . ', nötig ist 4326 (WGS84)');
    $s = $p->prepare("SELECT reltuples::bigint FROM pg_class WHERE oid = to_regclass(?)"); $s->execute([pgTable($c)]); $r['rows'] = (int)$s->fetchColumn(); // Schätzung der Statistik, ohne die ganze Tabelle zu zählen
    $la = is_numeric($in['lat'] ?? null) ? (float)$in['lat'] : 46.948; $lo = is_numeric($in['lon'] ?? null) ? (float)$in['lon'] : 7.4474;
    $t2 = microtime(true); $w = pgWays($p, $c, ['around', 5000, $la, $lo]); $r['query_ms'] = (int)((microtime(true) - $t2) * 1000);
    $r['ways'] = count($w); $r['names'] = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => $x['tags']['name'] ?? null, $w)))), 0, 8); $r['ok'] = true; }
  catch (Throwable $e) { $r['err'] = pgErr($e); }
  $r['ms'] = (int)((microtime(true) - $t) * 1000); out($r);
 /* E-Mail-Alarm (Issue #65): Einstellung, Test der Verbindung, Prüfen einer Beispiel-E-Mail, Abruf von Hand, Schlüssel für Cron-Job und Webhook */
 case 'mail/cfg': need('cfg_conn');
  $c = mailCfg(); $st = json_decode((string)setting('mail_in_st', ''), true);
  out(['cfg' => ['kinds' => (object)$c['kinds']] + $c, 'pass_set' => (string)setting('mail_in_pass', '') !== '' ? 1 : 0, 'key' => mailKey(), 'ready' => mailReady($c) ? 1 : 0, 'st' => is_array($st) ? $st : null,
    'hist' => json_decode((string)setting('mail_in_hist', ''), true) ?: [], 'sec' => MAIL_SEC, 'where' => MAIL_WHERE, 'res' => MAIL_RES, 'ssl' => extension_loaded('openssl') ? 1 : 0,
    'kinds' => array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color'], 'grp_off' => array_map('intval', $k['grp_off'])], kindsActive())),
    'groups' => array_map(fn($g) => ['id' => $g['id'], 'name' => $g['name'], 'color' => $g['color']], grpRows(true))]);
 case 'mail/cfg/save': need('cfg_conn');
  $c = mailIn($in['cfg'] ?? null); $o = mailCfg();
  if ($o['host'] !== $c['host'] || $o['user'] !== $c['user'] || $o['folder'] !== $c['folder']) setSetting('mail_in_uid', ''); // anderes Postfach: Stand neu merken, alte E-Mails lösen nicht aus
  setSetting('mail_in', json_encode($c, JSON_UNESCAPED_UNICODE));
  if (!empty($in['pass_clear'])) setSetting('mail_in_pass', ''); elseif (is_string($in['pass'] ?? null) && $in['pass'] !== '') setSetting('mail_in_pass', mb_substr($in['pass'], 0, 300));
  out(['ok' => true]);
 case 'mail/test': need('cfg_conn'); // Verbindung prüfen (ungespeicherte Angaben, Passwort leer = gespeichertes), nichts wird verarbeitet
  $c = mailCfg(is_array($in['cfg'] ?? null) ? $in['cfg'] : null); if ($c['host'] === '' || $c['user'] === '') fail('Bitte Host und Benutzername angeben');
  if (!preg_match('/^[a-z0-9.-]+$/i', $c['host'])) fail('Ungültiger Host des Postfachs');
  $pw = is_string($in['pass'] ?? null) && $in['pass'] !== '' ? $in['pass'] : (string)setting('mail_in_pass', ''); $t = microtime(true);
  try { $im = imapOpen($c, $pw); $sel = imapSelect($im, $c['folder']); imapClose($im); out(['ok' => 1, 'ms' => (int)((microtime(true) - $t) * 1000), 'exists' => $sel['exists'], 'folder' => $c['folder']]); }
  catch (Throwable $e) { out(['ok' => 0, 'err' => mb_substr($e->getMessage(), 0, 200)]); }
 case 'mail/check': need('cfg_conn'); // Beispiel-E-Mail gegen die (ungespeicherten) Regeln prüfen, ohne zu starten
  $c = mailCfg(is_array($in['cfg'] ?? null) ? $in['cfg'] : null);
  $m = ['from' => mb_strtolower(trim((string)($in['from'] ?? ''))), 'subject' => trim((string)($in['subject'] ?? '')), 'text' => trim((string)($in['text'] ?? '')), 'auth' => '', 'date' => null, 'id' => ''];
  $h = mailMatch($m, $c); $pl = $c['pls'] ? mailCoord($m['subject'] . "\n" . $m['text']) : null;
  $msg = ($m['subject'] !== '' ? $m['subject'] : 'Alarm per E-Mail') . ($c['body'] && $m['text'] !== '' ? ' – ' . preg_replace('/\s+/u', ' ', $m['text']) : '');
  out(['kind' => $h['kind'] ? ['id' => $h['kind']['id'], 'name' => $h['kind']['name']] : null, 'word' => $h['word'] ?? null, 'res' => $h['res'] ?? 'start', 'text' => MAIL_RES[$h['res'] ?? 'start'], 'pls' => $pl, 'message' => mb_substr($msg, 0, 1000), 'auth' => $c['auth']]);
 case 'mail/poll': need('cfg_conn'); // von Hand «Jetzt abrufen»
  setSetting('mail_in_at', (string)$now); $r = mailPoll(true); out($r + ['st' => json_decode((string)setting('mail_in_st', ''), true)]);
 case 'mail/key/new': need('cfg_conn'); setSetting('mail_in_key', bin2hex(random_bytes(20))); out(['key' => mailKey()]);
 case 'mail/hist/clear': need('cfg_conn'); setSetting('mail_in_hist', '[]'); out(['ok' => true]);
 case 'pgapi/test': need('cfg_map'); // PostGIS-API: Erreichbarkeit (/health), Layer (SRID, Geometrie, Eigenschaften) und Beispielabfrage 5 km um lat/lon (Standard Bern); cfg = ungespeichert, Key leer = gespeicherter
  $c = isset($in['cfg']) ? pgaIn(['on' => 0] + (array)$in['cfg']) : pgaCfg(); $key = is_string($in['cfg']['key'] ?? null) && trim($in['cfg']['key']) !== '' ? trim($in['cfg']['key']) : (string)setting('pgapi_key', '');
  if ($c['url'] === '') out(['ok' => false, 'err' => 'Adresse angeben']);
  $t = microtime(true); $r = ['ok' => false];
  try { $h = pgaReq($c, '', '/health'); $r['health_ms'] = (int)((microtime(true) - $t) * 1000); $r['version'] = mb_substr((string)($h['version'] ?? ''), 0, 40);
    $m = pgaReq($c, $key, '/api/v1/layers/' . rawurlencode($c['layer']));
    $r['srid'] = (int)($m['srid'] ?? 0); $r['geom'] = mb_substr((string)($m['geometryType'] ?? ''), 0, 40); $r['max'] = (int)($m['maxFeatures'] ?? 0);
    $props = array_map(fn($p) => (string)($p['name'] ?? ''), (array)($m['properties'] ?? []));
    $miss = array_values(array_diff(['waterway', 'name'], $props)); if ($miss) throw new RuntimeException('Layer ohne Eigenschaft ' . implode(', ', $miss));
    if (empty($m['idColumn'])) $r['warn'] = 'Layer ohne idColumn: die Wege erhalten eigene IDs';
    $la = is_numeric($in['lat'] ?? null) ? (float)$in['lat'] : 46.948; $lo = is_numeric($in['lon'] ?? null) ? (float)$in['lon'] : 7.4474;
    $t2 = microtime(true); $w = pgaWays($c, $key, ['around', 5000, $la, $lo]); $r['query_ms'] = (int)((microtime(true) - $t2) * 1000);
    $r['ways'] = count($w); $r['names'] = array_slice(array_values(array_unique(array_filter(array_map(fn($x) => $x['tags']['name'] ?? null, $w)))), 0, 8); $r['ok'] = true; }
  catch (Throwable $e) { $r['err'] = mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200); }
  $r['ms'] = (int)((microtime(true) - $t) * 1000); out($r);
 /* ---------- AI-Assistent (Issue #111) ---------- */
 case 'ai/cfg': need('cfg_ai'); $c = aiCfg();
  $u = fn($w, $a) => (function () use ($db, $w, $a) { $s = $db->prepare("SELECT COUNT(*) n, COALESCE(SUM(tokens),0) t, COALESCE(SUM(CASE WHEN ok=0 THEN 1 ELSE 0 END),0) e FROM ai_usage WHERE ts>? $w"); $s->execute($a); $r = $s->fetch(); $s->closeCursor(); return ints($r, ['n', 't', 'e']); })();
  $fu = $db->prepare("SELECT fn, COUNT(*) n, COALESCE(SUM(tokens),0) t FROM ai_usage WHERE ts>? GROUP BY fn"); $fu->execute([$now - 30 * 86400]);
  $last = $db->query("SELECT a.ts,a.fn,a.incident_id,a.tokens,a.ok,a.err,u.name FROM ai_usage a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 10")->fetchAll();
  // Freigabe: Bereiche = aktive Einsatztypen und Verwaltung; Spalten = Benutzerrollen (u…) und Spezialrollen im Einsatz (r…)
  out(['cfg' => $c, 'has_key' => aiKey() !== '' ? 1 : 0, 'ready' => aiReady() ? 1 : 0, 'fn' => array_map(fn($x) => ['name' => $x[0], 'scope' => $x[1], 'comp' => $x[2], 'descr' => $x[3]], AI_FN),
   'ctx' => array_map(fn($f) => aiCtxs($f), array_combine(array_keys(AI_FN), array_keys(AI_FN))), 'modes' => AI_MODES, 'prov' => AI_PROV, 'curl' => function_exists('curl_init') ? 1 : 0,
   'kinds' => array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color'], 'plans' => $k['plans']], kindsActive())),
   'uroles' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'sys' => $r['sys']], $db->query("SELECT id,name,sys FROM uroles ORDER BY id")->fetchAll()),
   'roles' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'color' => $r['color']], $db->query("SELECT id,name,color FROM roles WHERE active=1 ORDER BY id")->fetchAll()),
   'usage' => ['day' => $u('', [$now - 86400]), 'month' => $u('', [$now - 30 * 86400]), 'fn' => array_map(fn($r) => ints($r, ['n', 't']), $fu->fetchAll()), 'last' => array_map(fn($r) => ints($r, ['ts', 'incident_id', 'tokens', 'ok']), $last)]]);
 case 'ai/cfg/save': need('cfg_ai'); $c = aiIn($in);
  if (isset($in['key']) && trim((string)$in['key']) !== '') { $k = trim((string)$in['key']); if (strlen($k) > 500 || preg_match('/\s/', $k)) fail('Ungültiger API-Schlüssel'); setSetting('ai_key', $k); }
  if (!empty($in['key_clear'])) setSetting('ai_key', '');
  if ($c['on'] && $c['provider'] === 'anthropic' && aiKey() === '') fail('Für Anthropic bitte zuerst einen API-Schlüssel hinterlegen');
  setSetting('ai', json_encode($c, JSON_UNESCAPED_UNICODE)); $AI_CFG = null; out(['ok' => true, 'ready' => aiReady() ? 1 : 0]);
 case 'ai/test': need('cfg_ai'); $t0 = microtime(true);
  try { [$t, $tok, $model] = aiCall('Antworte kurz auf Deutsch.', 'Antworte nur mit: Verbindung funktioniert.', 50); }
  catch (AiErr $e) { aiUse('test', null, 0, 0, $e->getMessage()); fail($e->getMessage(), 502); }
  aiUse('test', null, $tok, 1); out(['text' => $t, 'ms' => (int)round((microtime(true) - $t0) * 1000), 'tokens' => $tok, 'model' => $model]);
 case 'ai/ask': // fn, id, q (zusätzlicher Wunsch), auto (begleitend), fresh (Cache übergehen), field/all (aar); my=1 im GET für Meine Einsätze
  // fn chat (freie Fragen): about = Funktion, deren Daten mitgehen (leer = ohne Daten, nur Verwaltung), id, q = Frage, msgs = frühere [{q, a}]
  $fn = (string)($in['fn'] ?? ''); if (!isset(AI_FN[$fn])) fail('Unbekannte Funktion');
  if (!aiReady()) fail('Der AI-Assistent ist nicht eingerichtet', 503);
  if ($fn === 'chat') { $ab = (string)($in['about'] ?? ''); if ($ab !== '' && (!isset(AI_FN[$ab]) || $ab === 'chat')) fail('Unbekannte Funktion');
    $q = trim(mb_substr((string)($in['q'] ?? ''), 0, 2000)); if ($q === '') fail('Bitte eine Frage eingeben');
    $t = $ab !== '' ? aiTask($ab, ['chat' => 1, 'q' => ''] + $in) : ['ctx' => 'adm', 'inc' => null, 'c' => null, 'cv' => null, 'data' => '', 'role' => null];
    if (AI_RANK[aiMode('chat', $t['ctx'], $t['role'])] < 1) fail('Freie Fragen an den AI-Assistenten sind für dich hier nicht freigegeben', 403);
    $an = fn($s) => $t['c'] ? anonText($s, $t['c']) : $s; $msgs = []; // Namen in den Fragen wie in den Daten ersetzen
    foreach (array_slice(array_values(array_filter((array)($in['msgs'] ?? []), 'is_array')), -AI_CHAT_N) as $m) { $a = trim(mb_substr((string)($m['q'] ?? ''), 0, 2000)); $b = trim(mb_substr((string)($m['a'] ?? ''), 0, 6000));
      if ($a !== '' && $b !== '') array_push($msgs, ['role' => 'user', 'content' => $an($a)], ['role' => 'assistant', 'content' => $an($b)]); }
    $msgs[] = ['role' => 'user', 'content' => $an($q)];
    $sys = AI_SYS . ($t['data'] !== '' ? ' Beantworte die Fragen der Person zu den folgenden Daten. Zeiten, Namen und Zahlen nur aus den Daten; was sich daraus nicht beantworten lässt, sage offen. Allgemeine Fachfragen beantworte nach bestem Wissen und weise auf Unsicherheiten hin.' . "\n\n=== Daten ===\n" . $t['data']
      : ' Beantworte die Fragen der Person. Es liegen keine Einsatzdaten vor. Fachfragen (z. B. Wasserrettung, Ausbildung, Organisation) beantworte nach bestem Wissen und weise auf Unsicherheiten hin; verbindlich sind die Vorgaben der eigenen Organisation.');
    if (aiPriv($t['ctx'], 'round_loc')) $sys = aiRound($sys);
    aiLimit();
    try { [$txt, $tok] = aiCall($sys, $msgs); }
    catch (AiErr $e) { aiUse('chat', $t['inc'], 0, 0, $e->getMessage()); fail($e->getMessage(), 502); }
    aiUse('chat', $t['inc'], $tok, 1);
    out(['text' => aiDeanon($txt, $t['c'], $t['cv'], $t['inc']), 'cached' => 0, 'ts' => $now, 'tokens' => (int)$tok, 'fn' => 'chat', 'anon' => $t['c'] ? 1 : 0]); }
  $t = aiTask($fn, $in); $prompt = $t['p']; $ctx = $t['ctx']; $incId = $t['inc']; $c = $t['c']; $cv = $t['cv']; $x = $t['x'];
  $mode = aiMode($fn, $ctx, $t['role']); $auto = !empty($in['auto']); $q = trim((string)($in['q'] ?? ''));
  if (AI_RANK[$mode] < ($auto ? 2 : 1)) fail($auto ? 'Der begleitende Modus ist für dich nicht eingeschaltet' : 'Diese Funktion des AI-Assistenten ist für dich nicht freigegeben', 403);
  $cfg = aiCfg(); if (aiPriv($ctx, 'round_loc')) $prompt = aiRound($prompt);
  $ck = sha1($fn . '|' . ($incId ?? '') . '|' . $x['key']); $hash = sha1($cfg['model'] . '|' . $prompt);
  $deliver = function ($t, $cached, $ts, $tok) use ($fn, $c, $cv, $incId, $x) { $t = aiDeanon($t, $c, $cv, $incId);
    $o = ['text' => $t, 'cached' => $cached ? 1 : 0, 'ts' => (int)$ts, 'tokens' => (int)$tok, 'fn' => $fn, 'anon' => $c ? 1 : 0];
    if ($fn === 'aar') { $j = aiJson($t); if (!$j) fail('Die Antwort des AI-Anbieters liess sich nicht auswerten', 502);
      $o['fields'] = (object)array_filter(array_map(fn($v) => is_scalar($v) ? trim((string)$v) : null, array_intersect_key($j, array_flip($x['fields']))), fn($v) => $v !== null && $v !== ''); unset($o['text']); }
    if ($fn === 'plan') { $j = aiJson($t); // Text plus übernehmbare Elemente; ohne auswertbares JSON nur der Text
      if ($j && (isset($j['text']) || isset($j['elements']))) { $o['text'] = is_scalar($j['text'] ?? null) ? trim((string)$j['text']) : ''; $o['els'] = aiPlanEls($j['elements'] ?? [], $x['refs'] ?? []); } else $o['els'] = []; }
    out($o); };
  if ($q === '' && empty($in['fresh'])) { $s = $db->prepare("SELECT * FROM ai_cache WHERE k=?"); $s->execute([$ck]); $r = $s->fetch(); $s->closeCursor();
    if ($r && ($r['ctx_hash'] === $hash || $auto && ($fn === 'aar' || $fn === 'sit' && $now - (int)$r['ts'] < AI_SIT_S))) $deliver($r['text'], true, $r['ts'], $r['tokens']); }
  aiLimit();
  try { [$t, $tok, $model] = aiCall(AI_SYS . AI_FACTS, $prompt); }
  catch (AiErr $e) { aiUse($fn, $incId, 0, 0, $e->getMessage()); fail($e->getMessage(), 502); }
  aiUse($fn, $incId, $tok, 1);
  if ($q === '') { $db->prepare("DELETE FROM ai_cache WHERE k=?")->execute([$ck]); $db->prepare("INSERT INTO ai_cache(k,ts,ctx_hash,text,tokens,model) VALUES(?,?,?,?,?,?)")->execute([$ck, $now, $hash, $t, $tok, $model]); }
  $deliver($t, false, $now, $tok);

 case 'air/test': need('cfg_map'); // Verwaltung: eine Quelle direkt abfragen (ohne Cache), Umkreis 120 NM um die Mitte der Schweiz
  $k = (string)($in['src'] ?? ''); if (!isset(AIR_SOURCES[$k])) fail('Unbekannte Datenquelle');
  $c = airCfg(); $t = microtime(true); $r = airFetch([$k], 46.8, 8.2, 120 * 1852); $ms = (int)((microtime(true) - $t) * 1000);
  if (!$r) out(['ok' => false, 'ms' => $ms, 'status' => json_decode((string)@file_get_contents(__DIR__ . '/data/air/status.json'), true)[$k] ?? null]);
  $h = array_values(array_filter($r[1], fn($a) => $a['cat'] === 'A7' || airRescue($a, $c) !== null));
  out(['ok' => true, 'ms' => $ms, 'total' => count($r[1]), 'heli' => array_map(fn($a) => ['cs' => $a['cs'], 'hex' => $a['hex'], 'reg' => $a['reg'], 'type' => $a['type'], 'alt' => $a['gnd'] ? 0 : $a['alt'], 'rescue' => airRescue($a, $c), 'age' => $now - $a['at']], $h)]);

 case 'incident/start':
  $kind = kindStart($in); $kid = $kind['id']; need($kind['perm']); // Recht je Einsatztyp (Issue #63, #90)
  if (!kindMember($kind)) fail('Du bist in keiner Einsatzgruppe, die bei «' . $kind['name'] . '» aufbietbar ist', 403);
  if (trim($in['message'] ?? '') === '') fail('Die Meldung ist Pflicht');
  $at = !empty($in['alarm_at']) ? (int)$in['alarm_at'] : $now;
  if ($at > $now + 60) fail('Der Alarmeingang darf nicht in der Zukunft liegen');
  if ($at < $now - 7 * 86400) fail('Der Alarmeingang liegt mehr als 7 Tage zurück');
  // PLS optional (Issue #24): ohne PLS gibt es ein Suchgebiet erst mit dem PLS eines Rettlings; Zeitpunkt des PLS = Alarmeingang
  $pls = isset($in['lat'], $in['lon']) && $in['lat'] !== '' && $in['lon'] !== '' ? plsIn($in, $at) : [null, null];
  // Sekundäreinsatz (Issue #164): optional Folgeeinsatz zu einem beendeten Einsatz (parent_id), daraus PLS samt Zeitpunkt, Fliessgeschwindigkeit und vermisste Rettlinge übernehmen
  $par = null; $plsAt = null;
  if (empty($in['parent_id']) && $kind['ref'] === 2) fail('Dieser Einsatztyp verlangt einen Bezug auf einen früheren Einsatz');
  if (!empty($in['parent_id'])) { if (!$kind['sec'] || !$kind['ref']) fail('Dieser Einsatztyp bezieht sich nicht auf einen früheren Einsatz');
    $s = $db->prepare("SELECT * FROM incidents WHERE id=? AND ended_at IS NOT NULL"); $s->execute([(int)$in['parent_id']]); $par = $s->fetch() ?: fail('Der frühere Einsatz wurde nicht gefunden', 404);
    if ((int)$par['part_anon'] || (int)$par['txt_anon']) fail('Der frühere Einsatz ist bereits anonymisiert');
    if (!empty($in['take_pls']) && $pls[0] === null && $par['lat'] !== null) { $pls = [(float)$par['lat'], (float)$par['lon']]; $plsAt = plsAt($par); } }
  $rec = empty($in['record']) || !features($kid)['rec'] ? 0 : 1;
  $air = airCfg()['on'] ? (isset($in['air']) ? (empty($in['air']) ? 0 : 1) : airDef($kid)) : null; // Helikopter: Häkchen beim Start, sonst Vorauswahl; Hauptschalter aus = offen lassen (NULL)
  // Aufgebot (Issue #90): groups, persons (wenn der Typ das erlaubt) oder invite_all=1 (alle beim Typ aufbietbaren Gruppen); ohne aktive Einsatzgruppen wie bisher alle
  $allowed = startGroups($kind); $ids = null; $ig = null;
  $xl = fedJointCheck($kid, $in['ext'] ?? null); if (is_string($xl)) fail($xl, 403); // Partnerorganisationen (Issue #60): eigene, verknüpfte Einsätze dort
  $own = !empty($in['invite_all']) || ($in['groups'] ?? []) || ($in['persons'] ?? []); // Auswahl der eigenen Organisation; ohne sie und mit Partnern wird hier niemand aufgeboten
  if (grpRows(true)) { if (!empty($in['invite_all'])) { if ($allowed !== null) fail('Du darfst nur bestimmte Einsatzgruppen aufbieten', 403); $in['groups'] = kindGroups($kind); $in['persons'] = []; }
    [$ids, $g, $pp] = resolveInvite($kind, $in['groups'] ?? [], $in['persons'] ?? [], $allowed);
    if (!$g && !$pp && !$xl) fail('Bitte mindestens eine Einsatzgruppe aufbieten');
    if (($g || $pp) && !array_diff($ids, [$uid])) fail('Die gewählten Einsatzgruppen haben keine (weiteren) aktiven Mitglieder');
    $ig = ['g' => $g, 'p' => $pp]; }
  elseif ($xl && !$own) { $ids = []; $ig = ['g' => [], 'p' => []]; } // ohne Einsatzgruppen: nur die Partner, nicht alle hier
  if ($xl && $allowed !== null) fail('Andere Organisationen darf nur aufbieten, wer alle Einsatzgruppen aufbieten darf', 403);
  $abs = array_values(array_diff($ids === null ? absentIds() : array_intersect(absentIds(), $ids), [$uid])); // Abwesende (Issue #91): aufgeboten, aber kein Alarm
  $db->prepare("INSERT INTO incidents(message,lat,lon,alarm_at,created_by,is_exercise,air,kind_id,invite,inv_groups,inv_absent) VALUES(?,?,?,?,?,?,?,?,?,?,?)")->execute([$in['message'], $pls[0], $pls[1], $at, $uid, $kind['plans'] ? 1 : 0, $air, $kid, $ids === null ? null : json_encode($ids), $ig === null ? null : json_encode($ig), $abs ? json_encode($abs) : null]);
  $nid = (int)$db->lastInsertId();
  if ($rec) setRec($nid, 1);
  logev($nid, $uid, 'start', 'hat ' . [0 => 'den Einsatz', 1 => 'den Sekundäreinsatz ohne Alarm', 2 => 'das freie Ereignis'][$kind['sec']] . ' gestartet (' . $kind['name'] . ($rec ? ', mit Aufzeichnung' : '') . ($air ? ', mit Helikoptern' : '') . ($pls[0] === null ? ', ohne PLS' : '') . '): ' . $in['message']);
  if ($par) { $tk = secTake($nid, $par, $in, $plsAt);
    logev($nid, $uid, 'parent', 'Folgeeinsatz zu «' . kindOf($par)['name'] . '» vom ' . hm((int)$par['alarm_at']) . ': ' . $par['message'] . ($tk ? ' (übernommen: ' . implode(', ', $tk) . ')' : '')); }
  if ($ig && ($ig['g'] || $ig['p'])) logev($nid, $uid, 'invite', 'bietet auf: ' . invText($ig['g'], $ig['p']) . ' (' . (($n = count(array_diff($ids, [$uid]))) === 1 ? '1 Person' : $n . ' Personen') . ($abs ? ', davon ' . absText(count($abs)) : '') . ')');
  elseif ($abs) logev($nid, $uid, 'invite', absText(count($abs)));
  pushAlarm(['id' => $nid, 'kind_id' => $kid, 'message' => $in['message']], array_merge([$uid], $abs), $ids);
  if ($xl) jointInvite($nid, $xl);
  out(['id' => $nid]);

 case 'incident/state': // Polling-Endpunkt: ?since=<letzte Nachrichten-ID>
  $inc = activeIncident(); $xa = 0;
  foreach (runningIncidents() as $r) if ($r['plan_id'] !== null) { exAuto($r); $xa = 1; } // fällige automatische Freigaben, aller laufenden (Issue #167)
  if ($xa) $inc = activeIncident();
  $blocked = $inc && !incAllowed($inc); // nicht aufgeboten (Issue #90): nur ein Hinweis, keine Daten
  if (!$inc || $blocked) {
    $last = $db->query("SELECT id,ended_at FROM incidents WHERE ended_at IS NOT NULL ORDER BY id DESC LIMIT 1")->fetch();
    // vorbereitete Übungen, die diese Person starten darf: nur die Übungsleitung der Übung (sonst fehlten ihr nach dem Start die Funktionen der Übungsleitung)
    $xp = array_values(array_filter($db->query("SELECT id,title,leads,invite,kind_id,doc FROM ex_plans WHERE active=1 AND incident_id IS NULL ORDER BY title")->fetchAll(), fn($p) => in_array($uid, exLeads($p), true)));
    // feste Standorte auch ohne Einsatz (Änderungswunsch #96): die aktiven permanenten, solange die Funktion für einen der Einsatztypen an ist
    $fpl = array_filter(featuresAll(), fn($f) => $f['place']) ? array_values(array_map(fn($r) => array_diff_key($r, ['active' => 1]), array_filter(placesOf(null), fn($r) => $r['active']))) : [];
    if ($blocked) $xp = [];
    out(['test_alarm' => testAlarmDue($uid), 'incident' => null, 'incidents' => [], 'my_inc' => null, 'fb_open' => count(array_filter(fbMine($uid), fn($x) => !$x['answered'])), 'air_home' => airHomeOn() ? 1 : 0, 'flow_map' => hydroOn() ? flowMapInfo() : null, 'my_abs' => absNow($uid)[$uid] ?? null, 'blocked' => $blocked ? 1 : 0, 'last_ended' => $last ?: null, 'places' => $fpl, 'docs' => docState(null, $fpl), 'place_cats' => placeCats(), 'veh' => !$blocked && vehVisible(null) ? vehState(null) : null, 'place_props' => placeProps(), 'geo_kinds' => geoLiveOn() ? geoKindsPub() : [], 'kinds' => kindsPub(), 'features' => featuresAll()] + mapsFor(null) + ['ex_sched' => exSched(), 'ex_plans' => array_map(fn($p) => ['id' => (int)$p['id'], 'title' => $p['title'], 'invited' => $p['invite'] !== null ? 1 : 0, 'sec' => ($k = planKind($p)) ? $k['sec'] : 0, 'at' => (json_decode((string)$p['doc'], true) ?: [])['at'] ?? null], $xp)]); // sec: geplanter Sekundäreinsatz (Issue #164), at = geplanter Beginn // features: Flussdistanz ohne Einsatz
  }
  $inc['id'] = (int)$inc['id']; $inc['plan_id'] = $inc['plan_id'] === null ? null : (int)$inc['plan_id']; $inc = floats($inc, ['lat', 'lon']); $inc['pls_at'] = plsAt($inc); $inc['alarm_at'] = (int)$inc['alarm_at']; $inc['created_by'] = (int)$inc['created_by']; $inc = kindAdd($inc); $inc['kind'] = kindPub(kindOf($inc)); $inc['record'] = (int)$inc['record']; $inc['recorded'] = (int)$inc['recorded'];
  if ($inc['flow_ms'] !== null) $inc['flow_ms'] = (float)$inc['flow_ms'];
  $inc['parent'] = null; if ($inc['parent_id'] !== null) { $s = $db->prepare("SELECT id,message,alarm_at,kind_id FROM incidents WHERE id=?"); $s->execute([(int)$inc['parent_id']]); if ($pr = $s->fetch()) $inc['parent'] = ['id' => (int)$pr['id'], 'message' => (int)$inc['txt_anon'] ? '' : $pr['message'], 'alarm_at' => (int)$pr['alarm_at'], 'kind_name' => kindOf($pr)['name']]; } unset($inc['parent_id']); // Folgeeinsatz (Issue #164)
  $id = $inc['id']; $since = (int)($_GET['since'] ?? 0); $F = features($inc['kind_id']); // ausgeschaltete Funktionen liefern nichts
  if ($F['cc'] && ccCheck($inc)) { $s = $db->prepare("SELECT stop_off,voice_ch,air,record,recorded,invite,inv_groups,inv_absent,cc_fit FROM incidents WHERE id=?"); $s->execute([$id]); $inc = array_merge($inc, $s->fetch() ?: []); $inc['record'] = (int)$inc['record']; $inc['recorded'] = (int)$inc['recorded']; } // Einsatzkonzepte (Issue #260): PLS geändert = Vorschlag bzw. automatisch laden
  // Pegel und Abfluss zu Beginn (Issue #125): sobald ein PLS bekannt ist, einmal nach der Antwort (Sperre über das UPDATE); BAFU nicht erreichbar = nach 2 Minuten erneut
  $hs = $inc['hydro_s'] === null ? null : (int)$inc['hydro_s'];
  if ($F['hydro'] && ($hs === null || ($hs < 0 && -$hs < $now - 120)) && hydroRefs($inc)) {
    $u = $db->prepare("UPDATE incidents SET hydro_s=? WHERE id=? AND (hydro_s IS NULL OR (hydro_s<0 AND hydro_s>?))"); $u->execute([$now, $id, -($now - 120)]);
    if ($u->rowCount()) after(function () use ($id) { global $db; if (!hydroLog($id, 'start')) $db->prepare("UPDATE incidents SET hydro_s=? WHERE id=?")->execute([-time(), $id]); }); }
  unset($inc['hydro_s'], $inc['cc_key'], $inc['cc_fit']); if ($F['hydro']) { flowSync($inc); flowPoll($inc); } unset($inc['flow_chk']); // flowSync: Grundgeschwindigkeit aus den Messstationen (Feedback zu PR #257) // Meldungen zur Fliessgeschwindigkeit (Issue #254)
  $inc['stop_on'] = (int)($inc['stop_on'] ?? 1); $inc['stop_off'] = stopOff($inc); $ipl = incPlaces($inc); // Flusssperren (Issue #182)
  $ps = $db->prepare("SELECT p.user_id,p.mode,p.role_id,p.lat,p.lon,p.loc_at,p.left_at,p.veh_id,u.name,u.photo,u.phone FROM participants p JOIN users u ON u.id=p.user_id WHERE p.incident_id=?");
  $ps->execute([$id]); $phSee = phoneSee($inc); // Direktanruf (Issue #44): Telefonnummern nur gemäss Einstellung phone
  $isP = isActivePart($id);
  $msgs = []; $msgMarks = [];
  // Lesen: alle, die den Einsatz angenommen haben; mit Einstellung msg_read_all auch alle anderen angemeldeten Personen
  $xl = exLead($inc); // Übungsleitung (Issue #29)
  $canRead = $F['msg'] && ($isP || $xl || setting('msg_read_all', '0') === '1');
  if ($canRead) { // recipients = wer benachrichtigt wird (null = alle)
    $ms = $db->prepare("SELECT m.id,m.from_user,m.text,m.created,m.recipients,m.lat,m.lon,m.mark_lat,m.mark_lon,u.name from_name FROM messages m JOIN users u ON u.id=m.from_user WHERE m.incident_id=? AND m.id>? ORDER BY m.id");
    $ms->execute([$id, $since]);
    $msgs = array_map(fn($m) => floats(ints($m, ['id', 'from_user', 'created']), ['lat', 'lon', 'mark_lat', 'mark_lon']), $ms->fetchAll());
    // aktuelle Kartenmarkierungen separat (nicht inkrementell), damit entfernte Markierungen bei allen verschwinden
    $mm = $db->prepare("SELECT m.id,m.from_user,m.text,m.created,m.mark_lat lat,m.mark_lon lon,u.name from_name FROM messages m JOIN users u ON u.id=m.from_user WHERE m.incident_id=? AND m.mark=1 ORDER BY m.id");
    $mm->execute([$id]);
    $msgMarks = array_map(fn($m) => floats(ints($m, ['id', 'from_user', 'created']), ['lat', 'lon']), $mm->fetchAll());
  }
  $mk = $db->prepare("SELECT m.id,m.user_id,m.lat,m.lon,m.ts,m.manual,u.name FROM rescuee_marks m LEFT JOIN users u ON u.id=m.user_id WHERE m.incident_id=? ORDER BY m.id");
  $mk->execute([$id]);
  $marks = !$F['res'] ? [] : array_map(fn($m) => ints(array_merge($m, ['lat' => (float)$m['lat'], 'lon' => (float)$m['lon']]), ['id', 'user_id', 'ts', 'manual']), $mk->fetchAll());
  // Positionen und Bereiche der Einsatzleitung: für alle sichtbar, immer vollständig (Entfernen kommt bei allen an)
  $po = $db->prepare("SELECT p.id,p.kind,p.name,p.color,p.pts,p.sym,p.created_by,p.created,p.cc_id,p.cc_role,p.cc_users,u.name by_name FROM pois p LEFT JOIN users u ON u.id=p.created_by WHERE p.incident_id=? AND p.removed IS NULL ORDER BY p.id");
  $po->execute([$id]);
  $pois = !$F['poi'] ? [] : array_map(fn($p) => symRow(array_merge(ints($p, ['id', 'created_by', 'created', 'cc_id', 'cc_role']), ['pts' => json_decode($p['pts'], true) ?: [], 'cc_users' => $p['cc_users'] === null ? null : json_decode($p['cc_users'], true)])), $po->fetchAll()); // cc_*: aus einem Einsatzkonzept (Issue #260), cc_role/cc_users = Posten
  // Rettlinge: für alle sichtbar, immer vollständig
  $rescuees = incRes($inc);
  $cf = canFlow($inc);
  // Öffentliche Ansicht: alle sehen, ob sie eingeschaltet ist (public); den geheimen Link (public_token) nur die Einsatzleitung
  $inc['public'] = $inc['public_token'] !== null ? 1 : 0; $inc['public_anon'] = (int)$inc['public_anon']; $inc['public_log'] = (int)$inc['public_log'];
  if (!canManage($inc)) unset($inc['public_token']);
  $inc['aufgebot'] = invInfo($inc); $inc['open_join'] = (int)$inc['open_join']; $absent = incAbsent($inc, $uid) ? 1 : 0; $alarm = alarmed($inc); unset($inc['invite'], $inc['inv_groups'], $inc['inv_absent']); // Aufgebot (Issue #90), Abwesende (Issue #91)
  // Externe Einsatzkräfte für alle; Vorlagen nur für die Einsatzleitung (nur sie erfasst Externe)
  // Einsatz-Vorlagen: von Hand erfasste Externe dieses Einsatzes (auch entfernte), je Name die neuste, ohne Standort und ohne Namen der Verwaltungsvorlagen
  $ext = $F['ext'] ? incExternals($id) : []; $tpl = []; $itpl = [];
  if ($F['ext'] && canManage($inc)) {
    $tpl = array_map(fn($r) => floats(ints($r, ['id', 'role_id']), ['lat', 'lon']), $db->query("SELECT id,name,descr,role_id,abbr,color,lat,lon FROM ext_templates WHERE active=1 ORDER BY name")->fetchAll());
    $seen = array_fill_keys(array_map(fn($t) => mb_strtolower($t['name']), $tpl), 1);
    $s = $db->prepare("SELECT name,descr,role_id,abbr,color FROM externals WHERE incident_id=? AND manual=1 ORDER BY id DESC"); $s->execute([$id]);
    foreach ($s->fetchAll() as $r) { $k = mb_strtolower($r['name']); if (isset($seen[$k])) continue; $seen[$k] = 1; $itpl[] = ints($r, ['role_id']); }
    usort($itpl, fn($x, $y) => strcasecmp($x['name'], $y['name']));
  }
  // Personeninfo (Issue #105): alle aktiven Einsatzgruppen (unabhängig von «Farbe beim Namen») und je Teilnahme die Gruppen der Person
  $pg = null; if ($F['pinfo']) { $pg = ['g' => array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'color' => $x['color']], grpRows(true)), 'm' => []];
    $s = $db->prepare("SELECT m.user_id,m.group_id FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id JOIN participants p ON p.user_id=m.user_id AND p.incident_id=? WHERE g.active=1 ORDER BY g.pos, g.name"); $s->execute([$id]); foreach ($s->fetchAll() as $x) $pg['m'][(int)$x['user_id']][] = (int)$x['group_id']; }
  // Funk (Issue #113): meine Kanäle, Durchsagen der hörbaren Kanäle seit vs (inkrementell nach upd), Anwesenheit in den Konferenzen (vc = mein Kanal in der Konferenz, 0 = keiner);
  // Einsatzleitung zusätzlich alle Kanäle (Kanäle anpassen) und die Links für Externe. Das Log zeigt Durchsagen nur aus hörbaren Kanälen (Einsatzleitung alle).
  // Ohne vs (z. B. die Überwachung der App im Hintergrund) keine Durchsagen, nur die Kanäle; die neusten v (ID) und vat (Zeit) für Meldungen ohne Push.
  $vo = null; $vmids = []; $vcm = canManage($inc);
  if ($F['voice']) { $vmine = voiceMine($inc); $vmids = array_column($vmine, 'id'); $vconf = voiceConfOn($inc); $vk = voiceKind($inc); $vcf = voiceCfg();
    if (isset($_GET['vc'])) { $vch = (int)$_GET['vc']; if (!$vconf || !in_array($vch, $vmids, true)) $vch = 0; voiceConfSet($inc, 'u' . $uid, $uid, null, $me['name'], $vch); }
    $vs = (int)($_GET['vs'] ?? 0); $vlast = $vmids ? ($db->query("SELECT id,user_id FROM voice WHERE incident_id=" . (int)$id . " AND channel_id IN (" . implode(',', $vmids) . ") ORDER BY id DESC LIMIT 1")->fetch() ?: null) : null;
    $vo = ['ch' => $vmine, 'items' => $vmids && isset($_GET['vs']) ? voiceRows($id, 'AND v.channel_id IN (' . implode(',', $vmids) . ') AND v.upd>=?' . ($vs ? '' : ' AND v.id>(SELECT COALESCE(MAX(x.id),0)-200 FROM voice x WHERE x.incident_id=v.incident_id)'), [$vs]) : [],
      'v' => $vlast ? (int)$vlast['id'] : 0, 'vu' => $vlast && $vlast['user_id'] !== null ? (int)$vlast['user_id'] : null,
      'ann' => voiceAnnOn($inc) ? 1 : 0, 'conf' => $vconf ? 1 : 0, 'conf_list' => array_values(array_filter(voiceConfList($id), fn($c) => in_array($c['ch'], $vmids, true))), 'tr' => voiceTrOn($inc) ? 1 : 0, 'max_s' => $vcf['max_s'], 'listen' => $vcf['listen'], 'keep' => $vk['keep']];
    if ($vcm) { $ion = array_column(voiceIncCh($inc), 'id');
      $vo['all_ch'] = array_values(array_map(fn($c) => ['id' => $c['id'], 'name' => $c['name'], 'on' => in_array($c['id'], $ion, true) ? 1 : 0], array_filter(voiceChannels(), fn($c) => !$c['plans'] || kindOf($inc)['plans'])));
      $vo['inc_ch'] = $inc['voice_ch'] !== null ? 1 : 0; $vo['guests'] = $vk['guests']; $vo['guest_speak'] = $vk['guest_speak'];
      $s = $db->prepare("SELECT id,label,channel_id ch,speak,token,created,opened_at FROM voice_guests WHERE incident_id=? AND removed IS NULL ORDER BY id"); $s->execute([$id]);
      $vo['guest_links'] = $vk['guests'] ? array_map(fn($g) => ints($g, ['id', 'ch', 'speak', 'created', 'opened_at']), $s->fetchAll()) : []; } }
  unset($inc['voice_ch'], $inc['voice_anon']);
  $il = incList(); $oth = isset($_GET['oth']) && count($il) > 1 ? array_values(array_map('incOther', array_filter(runningIncidents(), fn($r) => (int)$r['id'] !== $id && in_array((int)$r['id'], array_column($il, 'id'), true)))) : [];
  [$wt, $wal] = $F['wtime'] ? wtState($inc) : [null, []]; foreach (['wt_temp', 'wt_temp_at', 'wt_temp_by', 'wt_bafu', 'wt_bafu_txt', 'wt_bafu_at'] as $k) unset($inc[$k]); // Wasserzeit (Issue #241)
  $joint = fedJointState($inc, $F, $canRead, $oth); // gemeinsamer Einsatz mit Partnerorganisationen (Issue #60): Lage auf der Karte, gemeinsamer Kanal und Konferenz
  out(['cc' => $F['cc'] ? ccState($inc) : null, 'sos' => sosPub($inc), 'sos_cfg' => feature($inc, 'sos') ? sosCfgPub() : null, 'test_alarm' => testAlarmDue($uid), 'joint' => $joint, 'incident' => $inc, 'incidents' => $il, 'others' => $oth, 'my_inc' => myIncPub(), 'start_plans' => exStartable(), 'kinds' => kindsPub(), 'voice' => $vo, 'pois' => $pois, 'rescuees' => $rescuees, 'externals' => $ext, 'places' => $ipl, 'docs' => docState($inc, $ipl), 'place_cats' => placeCats(), 'place_props' => placeProps(), 'place_near_km' => placeNearKm(), 'stops' => incStops($inc, $ipl), 'geo_kinds' => $F['geo'] ? geoKindsPub() : [], 'ext_templates' => $tpl, 'ext_inc_templates' => $itpl, 'sources' => plsSources($inc, $rescuees),
       'phone_cfg' => $phSee ? ['show' => phoneCfg()['show'], 'call' => phoneCfg()['call']] : null, // Direktanruf (Issue #44): null = keine Nummern
       'participants' => array_map(function ($p) use ($pg, $F, $phSee) { if (!$phSee || $p['phone'] === null || $p['left_at'] !== null || $p['mode'] === 'declined') unset($p['phone']); /* nur aktive Teilnahmen */ foreach (['lat', 'lon'] as $k) if ($p[$k] !== null) $p[$k] = (float)$p[$k]; if ($pg) $p['groups'] = $pg['m'][(int)$p['user_id']] ?? []; if (!$F['vehp'] || !$F['veh']) unset($p['veh_id']); return ints($p, ['user_id', 'role_id', 'left_at', 'loc_at', 'veh_id']); }, $ps->fetchAll()),
       'groups' => $pg ? $pg['g'] : [], 'marks' => $marks, 'messages' => $msgs, 'msg_marks' => $msgMarks,'me' => part($id) ?: null, 'is_lead' => isLead($id), 'can_manage' => canManage($inc), 'ai' => aiInc($inc), 'can_flow' => $cf, 'can_message' => $F['msg'] && canMessage($inc), 'can_read_messages' => $canRead, 'critical' => critical($inc), 'level' => alarmLvl($inc, $me['exercise_mode']), 'msg_level' => noteLvl($inc, 'msg'), 'end_level' => noteLvl($inc, 'end'), 'alarm' => $alarm, 'absent' => $absent, 'my_abs' => absNow($uid)[$uid] ?? null, 'features' => $F,
       'air' => airAllowed($inc) ? 1 : 0, 'air_inc' => airCfg()['on'] ? (airInc($inc) ? 1 : 0) : null, 'ex_lead' => $xl, 'ex_title' => $inc['plan_id'] && ($xl || planner()) ? (exPlan($inc)['title'] ?? null) : null, 'plan' => $inc['plan_id'] && $inc['kind']['sec'] && ($xp0 = exPlan($inc)) ? ['title' => $xp0['title'], 'doc' => json_decode((string)$xp0['doc'], true) ?: null] : null, // Einsatzplan eines geplanten Sekundäreinsatzes (Issue #164), für alle
 'ex_injects' => $inc['plan_id'] && ($xl || planner()) ? exInjects((int)$inc['plan_id']) : [],
       'log' => $cf ? array_values(array_filter(logRows($id), fn($l) => $l['kind'] !== 'voice' || $vcm || in_array($l['ch'], $vmids, true))) : null, 'veh' => vehVisible($inc) ? vehState($inc) : null, 'hydro' => $F['hydro'] ? hydroInc($id) : [], 'flow_pred' => $F['hydro'] ? flowIncPred($inc, $F) : null, 'flow_map' => $F['hydro'] ? flowMapInfo() : null, 'flow_area' => flowAreaPub($inc, $F), 'wtime' => $wt, 'alerts' => $wal, 'now' => $now] + mapsFor($inc['kind_id'])); // maps/map_def: Kartenanbieter des Einsatztyps (Issue #106)

 case 'incident/invite/add': // Nachbieten (Issue #90, Einsatzleitung): groups, persons (wenn der Typ das erlaubt) oder all=1; Alarm nur an die neu Aufgebotenen
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!canManage($inc)) fail('Nur die Einsatzleitung kann nachbieten', 403);
  $kind = kindOf($inc); $old = incInvite($inc); $allowed = addGroups($kind);
  $xl = fedJointCheck($kind['id'], $in['ext'] ?? null); if (is_string($xl)) fail($xl, 403); // Partnerorganisationen (Issue #60)
  if ($xl && $allowed !== null) fail('Andere Organisationen darf nur aufbieten, wer alle Einsatzgruppen aufbieten darf', 403);
  if ($xl && !($in['groups'] ?? []) && !($in['persons'] ?? []) && empty($in['all'])) { $r = jointInvite($inc['id'], $xl); out(['ok' => true, 'added' => 0, 'absent' => 0, 'ext' => $r]); }
  if ($old === null) fail('Es sind bereits alle Personen aufgeboten'); $o = json_decode($inc['inv_groups'] ?? 'null', true) ?: ['g' => [], 'p' => $old];
  if (!empty($in['all'])) { if ($allowed !== null) fail('Du darfst nur bestimmte Einsatzgruppen aufbieten', 403); $in['groups'] = kindGroups($kind); $in['persons'] = []; } // alle beim Typ aufbietbaren Gruppen
  [$new, $g, $pp] = resolveInvite($kind, $in['groups'] ?? [], $in['persons'] ?? [], $allowed);
  if (!$g && !$pp) fail('Bitte mindestens eine Einsatzgruppe wählen');
  $inv = json_encode(array_values(array_unique(array_merge($old, $new)))); $o = ['g' => idsIn(array_merge($o['g'] ?? [], $g)), 'p' => idsIn(array_merge($o['p'] ?? [], $pp))]; $txt = invText($g, $pp);
  $skip = ($p = exPlan($inc)) ? exLeads($p) : []; // die Übungsleitung wird nie alarmiert
  $new = array_values(array_diff($new, $old, $skip, [$uid]));
  $abs = array_values(array_intersect($new, absentIds())); $new = array_values(array_diff($new, $abs)); // Abwesende (Issue #91): aufgeboten, aber kein Alarm
  $ia = array_values(array_unique(array_merge(array_map('intval', json_decode($inc['inv_absent'] ?? '[]', true) ?: []), $abs)));
  $db->prepare("UPDATE incidents SET invite=?, inv_groups=?, inv_absent=? WHERE id=?")->execute([$inv, json_encode($o), $ia ? json_encode($ia) : null, $inc['id']]);
  logev($inc['id'], $uid, 'invite', 'bietet nach: ' . $txt . ' (' . (count($new) === 1 ? '1 weitere Person' : count($new) . ' weitere Personen') . ($abs ? ', dazu ' . absText(count($abs)) : '') . ')');
  if ($new) pushAlarm($inc, [], $new);
  $r = $xl ? jointInvite($inc['id'], $xl) : [];
  out(['ok' => true, 'added' => count($new), 'absent' => count($abs), 'ext' => $r]);
 case 'incident/open': // Beitritt für alle erlauben (Issue #90, Einsatzleitung): on = 1/0
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!canManage($inc)) fail('Nur die Einsatzleitung kann das ändern', 403);
  $on = empty($in['on']) ? 0 : 1;
  if ($on !== (int)$inc['open_join']) { $db->prepare("UPDATE incidents SET open_join=? WHERE id=?")->execute([$on, $inc['id']]);
    logev($inc['id'], $uid, 'invite', $on ? 'erlaubt allen den Beitritt' : 'erlaubt den Beitritt nur noch den Aufgebotenen'); }
  out(['ok' => true]);
 case 'start/options': // Startformular und Nachbieten (Issue #90): Einsatztypen, aktive Gruppen mit Anzahl aktiver Mitglieder, je Typ die erlaubten Gruppen (null = alle, dann auch «alle Personen»)
  $gs = grpRows(true); $cnt = [];
  foreach ($db->query("SELECT m.group_id,COUNT(*) c FROM inc_group_members m JOIN users u ON u.id=m.user_id WHERE u.active=1 GROUP BY m.group_id")->fetchAll() as $x) $cnt[(int)$x['group_id']] = (int)$x['c'];
  $ab = absentIds(); $na = []; if ($ab) { $s = $db->prepare("SELECT group_id,COUNT(*) c FROM inc_group_members WHERE user_id IN (" . qm($ab) . ") GROUP BY group_id"); $s->execute($ab); foreach ($s->fetchAll() as $x) $na[(int)$x['group_id']] = (int)$x['c']; }
  foreach ($gs as &$g) { $g['n'] = $cnt[$g['id']] ?? 0; $g['na'] = $na[$g['id']] ?? 0; } unset($g); // na = davon abwesend (Issue #91)
  $sg = []; $ag = []; $pl = []; foreach (kindsActive() as $id => $k) { $sg[$id] = can($k['perm']) && kindMember($k) ? startGroups($k) : []; $ag[$id] = addGroups($k); }
  // Einzelpersonen (Typen mit persons): alle aktiven, mit Einschränkung nur Mitglieder der erlaubten Gruppen
  foreach (kindsActive() as $id => $k) if ($k['persons']) foreach ([$sg[$id], $ag[$id]] as $a) { if ($a === null) { $pl = null; break 2; } $pl = array_merge($pl, $a); }
  if ($pl !== null) $pl = grpMembers(array_values(array_unique($pl)));
  $people = array_values(array_filter(array_map(fn($r) => ints($r, ['id']) + ['absent' => in_array((int)$r['id'], $ab, true) ? 1 : 0], $db->query("SELECT id,name FROM users WHERE active=1 ORDER BY name")->fetchAll()), fn($r) => $pl === null || in_array($r['id'], $pl, true)));
  $pr = array_filter(kindsActive(), fn($k) => $k['sec'] && can($k['perm'])) ? secParents() : []; // Sekundäreinsätze (Issue #164): frühere Einsätze für den Bezug
  $ext = in_array(null, $sg, true) || in_array(null, $ag, true) ? fedExtPartners() : []; // Partnerorganisationen (Issue #60), nur wer alle Gruppen aufbieten darf
  out(['ext' => $ext, 'groups' => $gs, 'kinds' => kindsPub(), 'parents' => $pr, 'start' => (object)$sg, 'add' => (object)$ag, 'people' => $people, 'kind_people' => (object)array_map('kindPeople', kindsActive()), 'kind_absent' => (object)array_map(fn($k) => ($kp = kindPeople($k)) === null ? count($ab) : count(array_intersect($ab, $kp)), kindsActive())]);
 case 'incident/join': // mode: code einer aktiven Einrückoption oder declined
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  $mode = (string)($in['mode'] ?? '');
  $m = $mode === 'declined' ? null : modeRow($mode);
  if ($mode !== 'declined' && (!$m || !(int)$m['active'])) fail('Ungültige Auswahl');
  if ($m && (int)$m['sec'] !== incSec($inc)) fail('Diese Einrückoption gilt nicht für diese Art von Einsatz'); // Issue #164: eigene Einrückoptionen für Sekundäreinsätze
  $prev = part($inc['id']);
  // Parallele Einsätze (Issue #167): höchstens an einem teilnehmen; der Beitritt verlässt den anderen (das Gerät fragt vorher nach)
  if ($mode !== 'declined') foreach (runningIncidents() as $o) if ((int)$o['id'] !== (int)$inc['id'] && isActivePart((int)$o['id'])) {
    $db->prepare("UPDATE participants SET left_at=?, role_id=NULL WHERE incident_id=? AND user_id=?")->execute([$now, $o['id'], $uid]);
    logev((int)$o['id'], $uid, 'leave', 'hat den Einsatz verlassen (wechselt zu «' . kindOf($inc)['name'] . '»: ' . mb_substr((string)$inc['message'], 0, 80) . ')');
    if (!exLead($o)) voiceKick((int)$o['id'], 'u' . $uid); }
  $db->prepare($my ? "INSERT INTO participants(incident_id,user_id,mode) VALUES(?,?,?) ON DUPLICATE KEY UPDATE mode=VALUES(mode), left_at=NULL"
                   : "INSERT INTO participants(incident_id,user_id,mode) VALUES(?,?,?) ON CONFLICT(incident_id,user_id) DO UPDATE SET mode=excluded.mode, left_at=NULL")->execute([$inc['id'], $uid, $mode]);
  // Option ohne Standortfreigabe (z. B. Koordinator KP Rück): bisherigen Standort von der Karte nehmen
  if ($m && !(int)$m['share_location']) $db->prepare("UPDATE participants SET lat=NULL, lon=NULL, loc_at=NULL WHERE incident_id=? AND user_id=?")->execute([$inc['id'], $uid]);
  if ($m && (int)$m['lead_rights']) $db->prepare("UPDATE participants SET role_id=NULL WHERE incident_id=? AND user_id=?")->execute([$inc['id'], $uid]); // Leitungsrechte ohne Spezialrolle
  if (!$prev || $prev['mode'] !== $mode || $prev['left_at'] !== null) {
    if ($mode === 'declined') logev($inc['id'], $uid, 'decline', 'hat den Einsatz abgelehnt');
    else logev($inc['id'], $uid, 'accept', ($prev && $prev['left_at'] !== null ? 'ist wieder eingestiegen' : 'hat den Einsatz angenommen') . ' (' . $m['name'] . ')');
  }
  if ($mode !== 'declined') ccJoin($inc, $uid); // zugeteilte Posten geladener Einsatzkonzepte (Issue #260)
  out(['ok' => true]);

 case 'incident/leave':
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  $p = part($inc['id']);
  $db->prepare("UPDATE participants SET left_at=?, role_id=NULL WHERE incident_id=? AND user_id=?")->execute([$now, $inc['id'], $uid]);
  if ($p && $p['left_at'] === null && $p['mode'] !== 'declined') logev($inc['id'], $uid, 'leave', 'hat den Einsatz verlassen');
  if ($p) wtClose($inc['id'], $p['id']); // laufende Wasserzeit endet (Issue #241)
  sosEndAll($inc, $uid, $uid, ' (Einsatz verlassen)');
  if (!exLead($inc)) voiceKick($inc['id'], 'u' . $uid); // Live-Konferenz (Issue #113): ohne Teilnahme kein Funk (die Übungsleitung bleibt)
  out(['ok' => true]);

 case 'incident/role': // eigene Spezialrolle: role_id oder null
  $inc = activeIncident(); $p = $inc ? part($inc['id']) : null; if (!$p) fail('Nicht im Einsatz');
  if (leadMode($p['mode'])) fail('Mit dieser Einrückoption gibt es keine Spezialrolle');
  $rid = roleIn($in['role_id'] ?? null, incSec($inc));
  if ($rid !== ($p['role_id'] !== null ? (int)$p['role_id'] : null)) {
    $db->prepare("UPDATE participants SET role_id=? WHERE incident_id=? AND user_id=?")->execute([$rid, $inc['id'], $uid]);
    if ($rid) { $s = $db->prepare("SELECT name FROM roles WHERE id=?"); $s->execute([$rid]); logev($inc['id'], $uid, 'role', 'übernimmt die Rolle ' . ($s->fetch()['name'] ?? '?')); }
    else logev($inc['id'], $uid, 'role', 'legt die Spezialrolle ab');
  }
  out(['ok' => true]);

 case 'incident/role/set': // Einsatzleitung setzt die Spezialrolle einer Einsatzkraft: user_id, role_id oder null
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur die Einsatzleitung kann Spezialrollen anderer Personen ändern', 403);
  $t = (int)($in['user_id'] ?? 0); $p = part($inc['id'], $t);
  if (!$p || $p['left_at'] !== null || $p['mode'] === 'declined') fail('Die Person ist nicht im Einsatz');
  if (leadMode($p['mode'])) fail('Mit dieser Einrückoption gibt es keine Spezialrolle');
  $rid = roleIn($in['role_id'] ?? null, incSec($inc)); $rn = null;
  if ($rid) { $s = $db->prepare("SELECT name FROM roles WHERE id=?"); $s->execute([$rid]); $rn = $s->fetch()['name'] ?? '?'; }
  if ($rid !== ($p['role_id'] !== null ? (int)$p['role_id'] : null)) {
    $db->prepare("UPDATE participants SET role_id=? WHERE incident_id=? AND user_id=?")->execute([$rid, $inc['id'], $t]);
    $s = $db->prepare("SELECT name FROM users WHERE id=?"); $s->execute([$t]); $who = $s->fetch()['name'] ?? '?';
    logev($inc['id'], $uid, 'role', $rid ? "teilt $who die Rolle $rn zu" : "entfernt die Spezialrolle von $who");
  }
  out(['ok' => true]);

 case 'incident/location': // water=1: Gerät liegt am Gewässer (z. B. Boot), manual=1: von Hand gesetzt; beides zählt nicht als Fahrt
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  $p = part($inc['id']); if (!$p || $p['left_at'] !== null || $p['mode'] === 'declined') out(['ok' => true]);
  $la = (float)$in['lat']; $lo = (float)$in['lon'];
  $db->prepare("UPDATE participants SET lat=?,lon=?,loc_at=? WHERE incident_id=? AND user_id=?")->execute([$la, $lo, $now, $inc['id'], $uid]);
  $db->prepare("UPDATE sos SET lat=?,lon=?,loc_at=? WHERE incident_id=? AND user_id=? AND ended_at IS NULL")->execute([$la, $lo, $now, $inc['id'], $uid]); // Notruf (Issue #240): Standort nachführen
  if ((int)$inc['record'] === 1) $db->prepare("INSERT INTO track(incident_id,user_id,ts,lat,lon,veh_id) VALUES(?,?,?,?,?,?)")->execute([$inc['id'], $uid, $now, $la, $lo, $p['veh_id'] === null ? null : (int)$p['veh_id']]);
  // Fahrt erkennen: Start = letzte Position vor der ersten schnellen Meldung (log_*), fast_at = letzte schnelle Meldung
  $dt = $p['loc_at'] !== null ? $now - (int)$p['loc_at'] : 0;
  $fast = $dt >= 4 && empty($in['water']) && empty($in['manual']) && hav((float)$p['lat'], (float)$p['lon'], $la, $lo) / $dt >= VEHICLE_MS;
  $trip = fn($a, $b, $c, $f) => $db->prepare("UPDATE participants SET log_lat=?,log_lon=?,log_at=?,fast_at=? WHERE incident_id=? AND user_id=?")->execute([$a, $b, $c, $f, $inc['id'], $uid]);
  if ($p['fast_at'] === null) { if ($fast) $trip((float)$p['lat'], (float)$p['lon'], (int)$p['loc_at'], $now); }
  else {
    $end = !$fast && $now - (int)$p['fast_at'] >= STOP_S; $long = $fast && $now - (int)$p['log_at'] >= TRIP_LOG_S;
    if ($end || $long) {
      $d = hav((float)$p['log_lat'], (float)$p['log_lon'], $la, $lo);
      if ($d >= TRIP_MIN_M) {
        $t = max(1, ($end ? (int)$p['fast_at'] : $now) - (int)$p['log_at']); $a = placeName((float)$p['log_lat'], (float)$p['log_lon']); $b = placeName($la, $lo);
        logev($inc['id'], $uid, 'move', ($a === $b ? "fährt innerhalb von $a" : "fährt von $a " . ($end ? 'nach' : 'Richtung') . " $b")
          . ' (ca. ' . number_format($d / 1000, 1, '.', '') . ' km Luftlinie, Ø ' . round($d / $t * 3.6) . ' km/h' . ($end ? '' : ', unterwegs') . ')');
      }
      $end ? $trip(null, null, null, null) : $trip($la, $lo, $now, $now); // lange Fahrt: ab hier neuer Abschnitt
    } elseif ($fast) $db->prepare("UPDATE participants SET fast_at=? WHERE incident_id=? AND user_id=?")->execute([$now, $inc['id'], $uid]);
  }
  // Fahrzeuge (Issue #177): beacons = Beacons des letzten Scans der nativen App [{id, rssi}], acc = Genauigkeit; skip = Fahrzeuge, die das Gerät vorerst nicht melden muss
  // batt = Batteriestand der Beacons [{id, pct, mac?}] (Issue #224)
  if (isset($in['batt']) && feature($inc, 'veh')) vehBatt($in['batt']);
  $vf = $dt >= 4 && empty($in['manual']) && hav((float)$p['lat'], (float)$p['lon'], $la, $lo) / $dt >= VEHICLE_MS; // fährt (auch auf dem Wasser)
  wtLoc($inc, $p, $in, $vf); // Wasserzeit (Issue #241): automatisch erkennen über wd (Abstand zur Gewässerachse)
  $sk = array_key_exists('beacons', $in) || $p['veh_id'] !== null ? vehReport($inc, $p, $la, $lo, isset($in['acc']) ? min(10000, max(0, (float)$in['acc'])) : null, array_key_exists('beacons', $in) ? (is_array($in['beacons']) ? array_slice($in['beacons'], 0, 50) : []) : null, $vf, !empty($in['water'])) : [];
  out(['ok' => true] + ($sk ? ['skip' => (object)$sk] : []));

 case 'incident/event': // vom Gerät erkannte Ereignisse, z. B. Suchgebiet erreicht
  $inc = activeIncident(); if (!$inc || !isActivePart($inc['id'])) fail('Nicht im Einsatz');
  if (($in['kind'] ?? '') === 'area') {
    $s = $db->prepare("SELECT COUNT(*) c FROM incident_log WHERE incident_id=? AND user_id=? AND kind='area'"); $s->execute([$inc['id'], $uid]);
    if (!$s->fetch()['c']) logev($inc['id'], $uid, 'area', 'hat das Suchgebiet erreicht');
  }
  out(['ok' => true]);

 case 'incident/flow': // Fliessgeschwindigkeit in m/s (Teilnehmende und Verwaltung)
  $inc = activeIncident(); if (!$inc || !canFlow($inc)) fail('Nur Personen, die am Einsatz teilnehmen, können die Fliessgeschwindigkeit setzen', 403);
  $v = round((float)($in['flow_ms'] ?? 0), 2); if ($v <= 0 || $v > 15) fail('Fliessgeschwindigkeit muss zwischen 0 und 15 m/s liegen'); // Eingabe in km/h rechnet das Gerät um (Issue #259)
  $db->prepare("UPDATE incidents SET flow_ms=?, flow_pt=NULL, flow_src='man' WHERE id=?")->execute([$v, $inc['id']]); // von Hand gesetzt: kein Messpunkt mehr, nicht mehr aus den Messstationen (Geschwindigkeit je Abschnitt, flow.php)
  $src = mb_substr(trim((string)($in['src'] ?? '')), 0, 120); // übernommen aus der Vorhersage einer Messstation (Issue #254)
  logev($inc['id'], $uid, 'flow', $src !== '' ? 'übernimmt die Fliessgeschwindigkeit ' . $v . ' m/s (' . round($v * 3.6, 1) . ' km/h, ' . $src . ')' : 'setzt die Fliessgeschwindigkeit auf ' . $v . ' m/s (' . round($v * 3.6, 1) . ' km/h)');
  out(['ok' => true]);

 case 'incident/mark': // Position des Rettlings: alle Teilnehmenden (eigener Standort), manuell nur Einsatzleitung
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  $man = !empty($in['manual']);
  if ($man ? !canManage($inc) : !isActivePart($inc['id'])) fail($man ? 'Nur die Einsatzleitung kann die Position manuell setzen' : 'Nur Personen, die den Einsatz angenommen haben, können markieren', 403);
  if (!isset($in['lat'], $in['lon'])) fail('Standort fehlt');
  $la = (float)$in['lat']; $lo = (float)$in['lon'];
  if (!$man) $db->prepare("DELETE FROM rescuee_marks WHERE incident_id=? AND user_id=? AND manual=0")->execute([$inc['id'], $uid]);
  $db->prepare("INSERT INTO rescuee_marks(incident_id,user_id,lat,lon,ts,manual) VALUES(?,?,?,?,?,?)")->execute([$inc['id'], $uid, $la, $lo, $now, $man ? 1 : 0]);
  logev($inc['id'], $uid, 'mark', $man ? 'setzt die Position des Rettlings manuell' : 'markiert die Position des Rettlings an eigenem Standort');
  out(['ok' => true]);

 case 'incident/mark/remove': // Einsatzleitung/Verwaltung alle, sonst nur eigene
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  $s = $db->prepare("SELECT * FROM rescuee_marks WHERE id=? AND incident_id=?"); $s->execute([(int)($in['id'] ?? 0), $inc['id']]); $m = $s->fetch();
  if (!$m) fail('Markierung nicht gefunden', 404);
  if (!canManage($inc) && (int)$m['user_id'] !== $uid) fail('Nur die Einsatzleitung kann fremde Markierungen entfernen', 403);
  $db->prepare("DELETE FROM rescuee_marks WHERE id=?")->execute([$m['id']]);
  logev($inc['id'], $uid, 'markdel', (int)$m['user_id'] === $uid ? 'entfernt die eigene Markierung des Rettlings' : 'entfernt eine Markierung des Rettlings');
  out(['ok' => true]);

 case 'incident/stops': // Flusssperren (Issue #182): on = alle berücksichtigen (1) bzw. nicht (0); id + off = einen Standort ausnehmen (1) bzw. wieder berücksichtigen (0); nur Einsatzleitung
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!canManage($inc)) fail('Nur die Einsatzleitung kann Flusssperren ein- und ausschalten', 403);
  if (array_key_exists('on', $in)) { $on = empty($in['on']) ? 0 : 1; if ($on !== (int)($inc['stop_on'] ?? 1)) { $db->prepare("UPDATE incidents SET stop_on=? WHERE id=?")->execute([$on, $inc['id']]);
      logev($inc['id'], $uid, 'stop', $on ? 'berücksichtigt die Flusssperren fester Standorte wieder im Suchgebiet' : 'berücksichtigt die Flusssperren fester Standorte im Suchgebiet nicht mehr'); } }
  if (!empty($in['id'])) { $pl = array_column(incPlaces($inc), null, 'id'); $f = $pl[(int)$in['id']] ?? fail('Standort nicht gefunden', 404); $off = stopOff($inc); $x = !empty($in['off']);
    if ($x !== in_array($f['id'], $off, true)) { $off = $x ? array_values(array_unique(array_merge($off, [$f['id']]))) : array_values(array_diff($off, [$f['id']]));
      $db->prepare("UPDATE incidents SET stop_off=? WHERE id=?")->execute([$off ? json_encode($off) : null, $inc['id']]);
      logev($inc['id'], $uid, 'stop', ($x ? 'berücksichtigt die Flusssperre «' : 'berücksichtigt die Flusssperre «') . $f['name'] . ($x ? '» im Suchgebiet nicht mehr' : '» wieder im Suchgebiet')); } }
  out(['ok' => true]);
 case 'incident/poi': // Position (kind=point, 1 Punkt), Bereich (kind=area, Polygon mit 3–200 Punkten) oder Linie (kind=line, 2–200 Punkte, Issue #150) markieren: nur Einsatzleitung
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann Markierungen und Bereiche setzen', 403);
  $kind = in_array($in['kind'] ?? '', ['area', 'line'], true) ? $in['kind'] : 'point';
  $sym = null; // Einsatzsymbol (Issue #146): nur bei Markierungen, nur eingeschaltete; ohne Symbol nur, solange die Verwaltung das erlaubt
  if ($kind === 'point') { $sym = trim((string)($in['sym'] ?? '')) ?: null; $sa = symActive();
    if ($sym !== null && !in_array($sym, array_column($sa, 'k'), true)) fail('Dieses Symbol steht nicht zur Wahl');
    if ($sym === null && !symCfg()['free'] && $sa) fail('Bitte ein Symbol wählen'); }
  $name = trim((string)($in['name'] ?? ''));
  if ($name === '' && $sym !== null) $name = SYMBOLS[$sym][1];
  if ($name === '') fail('Bezeichnung fehlt');
  $name = mb_substr($name, 0, 80);
  $col = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['color'] ?? '')) ? $in['color'] : '#ff9f1c';
  $pts = [];
  foreach ((array)($in['pts'] ?? []) as $q) {
    if (!is_array($q) || count($q) !== 2 || !is_numeric($q[0]) || !is_numeric($q[1]) || abs($q[0]) > 90 || abs($q[1]) > 180) fail('Ungültige Koordinaten');
    $pts[] = [round((float)$q[0], 7), round((float)$q[1], 7)];
  }
  $min = ['point' => 1, 'line' => 2, 'area' => 3][$kind];
  if ($kind === 'point' ? count($pts) !== 1 : count($pts) < $min || count($pts) > 200) fail(['point' => 'Für eine Markierung ist genau ein Punkt nötig', 'line' => 'Eine Linie braucht 2 bis 200 Punkte', 'area' => 'Ein Bereich braucht 3 bis 200 Punkte'][$kind]);
  $db->prepare("INSERT INTO pois(incident_id,kind,name,color,pts,sym,created_by,created) VALUES(?,?,?,?,?,?,?,?)")->execute([$inc['id'], $kind, $name, $col, json_encode($pts), $sym, $uid, $now]);
  $pid = (int)$db->lastInsertId();
  if ($kind === 'point') $txt = sprintf('setzt die Markierung «%s»%s (%.5F, %.5F)', $name, $sym !== null && $name !== SYMBOLS[$sym][1] ? ' (Symbol ' . SYMBOLS[$sym][1] . ')' : '', $pts[0][0], $pts[0][1]);
  elseif ($kind === 'line') { $m = 0; for ($j = 1; $j < count($pts); $j++) $m += hav($pts[$j - 1][0], $pts[$j - 1][1], $pts[$j][0], $pts[$j][1]);
    $txt = sprintf('zeichnet die Linie «%s» (%d Punkte, ca. %s km)', $name, count($pts), number_format($m / 1000, $m < 10000 ? 2 : 1, '.', "'")); }
  else { // Fläche grob über lokale Projektion (Shoelace), reicht für die Angabe im Log
    $k = 111320 * cos(deg2rad($pts[0][0])); $a = 0; $n = count($pts);
    for ($j = 0; $j < $n; $j++) { $p = $pts[$j]; $q = $pts[($j + 1) % $n]; $a += $p[1] * $k * $q[0] * 111320 - $q[1] * $k * $p[0] * 111320; }
    $txt = sprintf('markiert den Bereich «%s» (%d Punkte, ca. %s ha)', $name, $n, number_format(abs($a) / 2 / 10000, 1, '.', "'"));
  }
  logev($inc['id'], $uid, 'poi', $txt);
  out(['ok' => true, 'id' => $pid]);

 case 'incident/poi/remove': // Position, Bereich oder Linie entfernen: nur Einsatzleitung (bleibt in der Datenbank, removed gesetzt)
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann Markierungen und Bereiche entfernen', 403);
  $s = $db->prepare("SELECT * FROM pois WHERE id=? AND incident_id=? AND removed IS NULL"); $s->execute([(int)($in['id'] ?? 0), $inc['id']]); $p = $s->fetch();
  if (!$p) fail('Markierung nicht gefunden', 404);
  $db->prepare("UPDATE pois SET removed=? WHERE id=?")->execute([$now, $p['id']]);
  logev($inc['id'], $uid, 'poidel', (['area' => 'entfernt den Bereich «', 'line' => 'entfernt die Linie «'][$p['kind']] ?? 'entfernt die Markierung «') . $p['name'] . '»');
  out(['ok' => true]);

 // Rettlinge: erfassen, bearbeiten, Standort und «gerettet» markieren dürfen alle im Einsatz, entfernen nur die Einsatzleitung
 case 'incident/rescuee/save': // id fehlt = neu; name (leer = «Unbekannter Rettling»), descr; pls: {lat, lon, at} = eigener PLS, null = PLS des Einsatzes, fehlt = unverändert
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!isActivePart($inc['id']) && !canManage($inc)) fail('Nur Personen, die den Einsatz angenommen haben, können Rettlinge erfassen', 403);
  $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); $descr = mb_substr(trim((string)($in['descr'] ?? '')), 0, 1000);
  $r = !empty($in['id']) ? rescuee($inc, $in['id']) : null;
  if ($name === '') $name = $r && strpos($r['name'], 'Unbekannter Rettling') === 0 ? $r['name'] : unknownName((int)$inc['id']);
  $hasPls = array_key_exists('pls', $in); $pls = $hasPls && $in['pls'] !== null ? plsIn($in['pls'], plsAt($inc)) : [null, null, null];
  $plsTxt = fn($n) => $pls[0] === null ? "übernimmt für «{$n}» den PLS des Einsatzes" : sprintf('setzt den PLS von «%s» (%.5F, %.5F, %s)', $n, $pls[0], $pls[1], hm($pls[2]));
  if ($r) {
    $db->prepare("UPDATE rescuees SET name=?, descr=? WHERE id=?")->execute([$name, $descr, $r['id']]);
    if ($r['name'] !== $name || (string)$r['descr'] !== $descr) logev($inc['id'], $uid, 'rescuee', ($r['name'] !== $name ? "ändert den Rettling «{$r['name']}» zu «{$name}»" : "ändert die Beschreibung von «{$name}»") . ($descr !== '' ? ": {$descr}" : ''));
    $old = [$r['pls_lat'] === null ? null : round((float)$r['pls_lat'], 7), $r['pls_lon'] === null ? null : round((float)$r['pls_lon'], 7), $r['pls_at'] === null ? null : (int)$r['pls_at']];
    if ($hasPls && $old !== $pls) {
      $db->prepare("UPDATE rescuees SET pls_lat=?, pls_lon=?, pls_at=? WHERE id=?")->execute([...$pls, $r['id']]);
      logev($inc['id'], $uid, 'rescuee', $plsTxt($name));
    }
    fedResSync($inc['id'], $r['id'], 'rescuee', $r['name'] !== $name || (string)$r['descr'] !== $descr || ($hasPls && $old !== $pls) ? "bearbeitet den Rettling «{$name}»" : '');
    out(['ok' => true, 'id' => (int)$r['id']]);
  }
  $db->prepare("INSERT INTO rescuees(incident_id,name,descr,created_by,created,pls_lat,pls_lon,pls_at) VALUES(?,?,?,?,?,?,?,?)")->execute([$inc['id'], $name, $descr, $uid, $now, ...$pls]);
  $rid = (int)$db->lastInsertId();
  logev($inc['id'], $uid, 'rescuee', "erfasst den Rettling «{$name}»" . ($descr !== '' ? ": {$descr}" : ''));
  if ($pls[0] !== null) logev($inc['id'], $uid, 'rescuee', $plsTxt($name));
  fedResSync($inc['id'], $rid, 'rescuee', "erfasst den Rettling «{$name}»" . ($descr !== '' ? ": {$descr}" : ''));
  out(['ok' => true, 'id' => $rid]);

 case 'incident/rescuee/locate': // own=1: eigener geteilter Standort (serverseitig), clear=1: Fundort zurücksetzen (Issue #85), sonst lat/lon (auf der Karte gewählt)
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!isActivePart($inc['id']) && !canManage($inc)) fail('Nur Personen, die den Einsatz angenommen haben, können den Standort markieren', 403);
  $r = rescuee($inc, $in['id'] ?? 0);
  if (!empty($in['clear'])) { // wieder vermisst (ohne Standort), zählt wieder fürs Suchgebiet; im Replay ab hier ohne Standort (track ohne lat/lon)
    if ($r['lat'] === null) out(['ok' => true]);
    $db->prepare("UPDATE rescuees SET lat=NULL, lon=NULL, loc_at=NULL, loc_by=NULL WHERE id=?")->execute([$r['id']]);
    if ((int)$inc['record'] === 1) $db->prepare("INSERT INTO track(incident_id,rescuee_id,ts,lat,lon) VALUES(?,?,?,NULL,NULL)")->execute([$inc['id'], $r['id'], $now]);
    logev($inc['id'], $uid, 'resmark', "setzt den Fundort von «{$r['name']}» zurück");
    fedResSync($inc['id'], $r['id'], 'resmark', "setzt den Fundort von «{$r['name']}» zurück");
    out(['ok' => true]);
  }
  if (!empty($in['own'])) {
    $p = part($inc['id']);
    if (!$p || $p['lat'] === null) fail('Dein Standort ist nicht bekannt: Standortfreigabe erlauben oder Position auf der Karte wählen');
    [$la, $lo] = [(float)$p['lat'], (float)$p['lon']];
  } else {
    if (!isset($in['lat'], $in['lon']) || !is_numeric($in['lat']) || !is_numeric($in['lon']) || abs($in['lat']) > 90 || abs($in['lon']) > 180) fail('Ungültige Koordinaten');
    [$la, $lo] = [round((float)$in['lat'], 7), round((float)$in['lon'], 7)];
  }
  $db->prepare("UPDATE rescuees SET lat=?, lon=?, loc_at=?, loc_by=? WHERE id=?")->execute([$la, $lo, $now, $uid, $r['id']]);
  if ((int)$inc['record'] === 1) $db->prepare("INSERT INTO track(incident_id,rescuee_id,ts,lat,lon) VALUES(?,?,?,?,?)")->execute([$inc['id'], $r['id'], $now, $la, $lo]); // frühere Standorte fürs Replay
  logev($inc['id'], $uid, 'resmark', $t = sprintf('markiert den Standort von «%s» %s (%.5F, %.5F)', $r['name'], !empty($in['own']) ? 'am eigenen Standort' : 'auf der Karte', $la, $lo));
  fedResSync($inc['id'], $r['id'], 'resmark', $t);
  out(['ok' => true]);

 case 'incident/rescuee/rescued': // rescued=1 gerettet, 0 = zurücknehmen
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!isActivePart($inc['id']) && !canManage($inc)) fail('Nur Personen, die den Einsatz angenommen haben, können Rettlinge als gerettet markieren', 403);
  $r = rescuee($inc, $in['id'] ?? 0); $on = !empty($in['rescued']);
  if ($on === ($r['rescued_at'] !== null)) out(['ok' => true]); // unverändert, z. B. gleichzeitig von zwei Personen
  $db->prepare("UPDATE rescuees SET rescued_at=?, rescued_by=? WHERE id=?")->execute($on ? [$now, $uid, $r['id']] : [null, null, $r['id']]);
  logev($inc['id'], $uid, 'rescued', $t = $on ? "meldet «{$r['name']}» als gerettet" : "nimmt «gerettet» bei «{$r['name']}» zurück");
  fedResSync($inc['id'], $r['id'], 'rescued', $t);
  out(['ok' => true]);

 case 'incident/rescuee/remove': // nur Einsatzleitung (bleibt in der Datenbank, removed gesetzt)
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann Rettlinge entfernen', 403);
  $r = rescuee($inc, $in['id'] ?? 0);
  $db->prepare("UPDATE rescuees SET removed=? WHERE id=?")->execute([$now, $r['id']]);
  logev($inc['id'], $uid, 'rescuee', "entfernt den Rettling «{$r['name']}»");
  fedResSync($inc['id'], $r['id'], 'rescuee', "entfernt den Rettling «{$r['name']}»");
  out(['ok' => true]);

 // Externe Einsatzkräfte ohne App-Konto mit festem Standort (Issue #39): nur Einsatzleitung
 case 'incident/external/save': // id fehlt = neu (lat, lon Pflicht); name, descr, role_id; lat/lon bei bestehenden = verschieben
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann externe Einsatzkräfte erfassen', 403);
  $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); $descr = mb_substr(trim((string)($in['descr'] ?? '')), 0, 500);
  if ($name === '') fail('Name fehlt');
  $rid = roleIn($in['role_id'] ?? null, incSec($inc), true); $ll = isset($in['lat'], $in['lon']) ? llIn($in['lat'], $in['lon']) : null; [$ab, $co] = extStyle($in);
  $rn = function ($r) use ($db) { if ($r === null) return 'ohne Spezialrolle'; $s = $db->prepare("SELECT name FROM roles WHERE id=?"); $s->execute([$r]); return $s->fetch()['name'] ?? '?'; };
  if (!empty($in['id'])) {
    $s = $db->prepare("SELECT * FROM externals WHERE id=? AND incident_id=? AND removed IS NULL"); $s->execute([(int)$in['id'], $inc['id']]); $e = $s->fetch() ?: fail('Externe Einsatzkraft nicht gefunden', 404);
    $old = $e['role_id'] === null ? null : (int)$e['role_id'];
    $db->prepare("UPDATE externals SET name=?, descr=?, role_id=?, abbr=?, color=? WHERE id=?")->execute([$name, $descr, $rid, $ab, $co, $e['id']]);
    if ($e['name'] !== $name || (string)$e['descr'] !== $descr || $old !== $rid) logev($inc['id'], $uid, 'ext', "ändert die externe Einsatzkraft «{$e['name']}»" . ($e['name'] !== $name ? " zu «{$name}»" : '') . ($old !== $rid ? ' (' . $rn($rid) . ')' : ''));
    if ($ll && $ll !== [round((float)$e['lat'], 7), round((float)$e['lon'], 7)]) {
      $db->prepare("UPDATE externals SET lat=?, lon=?, moved=? WHERE id=?")->execute([$ll[0], $ll[1], $now, $e['id']]);
      logev($inc['id'], $uid, 'ext', sprintf('verschiebt die externe Einsatzkraft «%s» (%.5F, %.5F)', $name, $ll[0], $ll[1]));
    }
    out(['ok' => true, 'id' => (int)$e['id']]);
  }
  if (!$ll) fail('Standort fehlt');
  // manual = von Hand erfasst (nicht ab Vorlage): steht danach für den Rest des Einsatzes als Vorlage bereit
  $db->prepare("INSERT INTO externals(incident_id,name,descr,role_id,abbr,color,lat,lon,created_by,created,manual) VALUES(?,?,?,?,?,?,?,?,?,?,?)")->execute([$inc['id'], $name, $descr, $rid, $ab, $co, $ll[0], $ll[1], $uid, $now, empty($in['manual']) ? 0 : 1]);
  $nid = (int)$db->lastInsertId();
  logev($inc['id'], $uid, 'ext', sprintf('erfasst die externe Einsatzkraft «%s» (%s, %.5F, %.5F)', $name, $rn($rid), $ll[0], $ll[1]));
  out(['ok' => true, 'id' => $nid]);

 case 'incident/external/remove': // nur Einsatzleitung (bleibt in der Datenbank, removed gesetzt)
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann externe Einsatzkräfte entfernen', 403);
  $s = $db->prepare("SELECT * FROM externals WHERE id=? AND incident_id=? AND removed IS NULL"); $s->execute([(int)($in['id'] ?? 0), $inc['id']]); $e = $s->fetch() ?: fail('Externe Einsatzkraft nicht gefunden', 404);
  $db->prepare("UPDATE externals SET removed=? WHERE id=?")->execute([$now, $e['id']]);
  logev($inc['id'], $uid, 'ext', "entfernt die externe Einsatzkraft «{$e['name']}»");
  out(['ok' => true]);

 case 'incident/kick': // Einsatzkraft aus dem Einsatz entfernen (Wiedereinstieg bleibt möglich)
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur Einsatzleitung, Administratoren oder die Person, die den Einsatz gestartet hat, können Einsatzkräfte entfernen', 403);
  $t = (int)($in['user_id'] ?? 0);
  if ($t === $uid) fail('Zum Verlassen den Knopf «Einsatz verlassen» verwenden');
  $p = part($inc['id'], $t);
  if (!$p || $p['left_at'] !== null || $p['mode'] === 'declined') fail('Die Person ist nicht im Einsatz');
  $db->prepare("UPDATE participants SET left_at=?, role_id=NULL WHERE incident_id=? AND user_id=?")->execute([$now, $inc['id'], $t]);
  $s = $db->prepare("SELECT name FROM users WHERE id=?"); $s->execute([$t]);
  logev($inc['id'], $uid, 'kick', 'hat ' . ($s->fetch()['name'] ?? '?') . ' aus dem Einsatz entfernt');
  wtClose($inc['id'], $p['id']); // laufende Wasserzeit endet (Issue #241)
  voiceKick($inc['id'], 'u' . $t); // auch aus der Live-Konferenz (Issue #113)
  sosEndAll($inc, $t, $uid, ' (aus dem Einsatz entfernt)');
  out(['ok' => true]);

 case 'incident/message': // to: leer = alle Teilnehmenden, sonst Liste von User-IDs (nur Teilnehmende)
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!isActivePart($inc['id']) && !exLead($inc)) fail('Nachrichten können nur Personen senden, die den Einsatz angenommen haben');
  if (!canMessage($inc)) fail('Deine Rolle darf keine Nachrichten senden', 403);
  if (trim($in['text'] ?? '') === '') fail('Text fehlt');
  $s = $db->prepare("SELECT user_id FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL"); $s->execute([$inc['id']]);
  $act = array_map('intval', array_column($s->fetchAll(), 'user_id'));
  $to = null;
  if (!empty($in['to'])) { $to = array_values(array_intersect(array_map('intval', $in['to']), $act)); if (!$to) fail('Die gewählten Personen haben den Einsatz nicht angenommen'); }
  // Standort der sendenden Person (nur wenn sie ihn teilt); Markierung an mark_lat/mark_lon oder am eigenen Standort
  $p = part($inc['id']); $la = $p && $p['lat'] !== null ? (float)$p['lat'] : null; $lo = $p && $p['lon'] !== null ? (float)$p['lon'] : null; // Übungsleitung: keine Teilnahme, kein Standort
  $mk = !empty($in['mark']) ? 1 : 0; $mla = $mlo = null;
  if ($mk) {
    $ok = isset($in['mark_lat'], $in['mark_lon']) && is_numeric($in['mark_lat']) && is_numeric($in['mark_lon']) && abs($in['mark_lat']) <= 90 && abs($in['mark_lon']) <= 180;
    [$mla, $mlo] = $ok ? [(float)$in['mark_lat'], (float)$in['mark_lon']] : [$la, $lo];
    if ($mla === null) fail('Für die Markierung ist ein Standort nötig: Position auf der Karte wählen');
  }
  $db->prepare("INSERT INTO messages(incident_id,from_user,text,recipients,created,lat,lon,mark,mark_lat,mark_lon) VALUES(?,?,?,?,?,?,?,?,?,?)")
     ->execute([$inc['id'], $uid, $in['text'], $to === null ? null : json_encode($to), $now, $la, $lo, $mk, $mla, $mlo]);
  // Push nur an die Empfänger (keine Auswahl = alle Teilnehmenden), nicht an die sendende Person
  if (($ml = noteLvl($inc, 'msg')) !== 'none') pushTo(array_diff($to ?? $act, [$uid]), ['t' => 'Nachricht von ' . $me['name'], 'b' => mb_substr($in['text'], 0, 300), 'tag' => 'm:' . $db->lastInsertId()] + pushLvl($ml));
  out(['ok' => true]); // im Einsatzprotokoll erscheint die Nachricht über logRows()

 case 'incident/message/unmark': // Kartenmarkierung einer Nachricht entfernen: sendende Person oder Einsatzleitung
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  $s = $db->prepare("SELECT * FROM messages WHERE id=? AND incident_id=? AND mark=1"); $s->execute([(int)($in['id'] ?? 0), $inc['id']]); $m = $s->fetch();
  if (!$m) fail('Markierung nicht gefunden', 404);
  if ((int)$m['from_user'] !== $uid && !canManage($inc)) fail('Nur wer die Nachricht gesendet hat oder die Einsatzleitung kann die Markierung entfernen', 403);
  $db->prepare("UPDATE messages SET mark=0, unmarked=? WHERE id=?")->execute([$now, $m['id']]);
  logev($inc['id'], $uid, 'markdel', 'entfernt die Kartenmarkierung der Nachricht «' . mb_substr($m['text'], 0, 60) . '»');
  out(['ok' => true]);

 /* ---------- Funk & Konferenz (Issue #113) ---------- */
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
 case 'incident/jmsg': // gemeinsamer Nachrichtenkanal (Issue #60): text; ohne Benachrichtigung, steht im Log aller verknüpften Einsätze
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!feature($inc, 'msg') || !((isActivePart($inc['id']) && canMessage($inc)) || canManage($inc))) fail('Du darfst im gemeinsamen Kanal nicht schreiben', 403);
  $t = trim((string)($in['text'] ?? '')); if ($t === '') fail('Bitte einen Text eingeben');
  out(['ok' => true, 'id' => fedJmsg($inc, mb_substr($t, 0, 2000))]);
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
 case 'incident/air/set': // Helikopter für diesen Einsatz ein- oder ausschalten (Einsatzleitung), nur bei eingeschaltetem Hauptschalter
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann die Helikopter ein- und ausschalten', 403);
  if (!airCfg()['on']) fail('Helikopterdaten sind in der Verwaltung ausgeschaltet', 403);
  $on = empty($in['on']) ? 0 : 1; if (airInc($inc) === (bool)$on) out(['ok' => true]);
  $db->prepare("UPDATE incidents SET air=? WHERE id=?")->execute([$on, $inc['id']]);
  logev($inc['id'], $uid, 'air', $on ? 'schaltet die Helikopter ein' : 'schaltet die Helikopter aus');
  out(['ok' => true]);

 case 'incident/record': // Aufzeichnung steuern (Einsatzleitung): start (auch nach «beenden» wieder), pause, resume, stop
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann die Aufzeichnung steuern', 403);
  $cur = (int)$inc['record']; $a = (string)($in['action'] ?? '');
  // erlaubte Übergänge: Ziel-Zustand und Log-Text je Aktion
  $T = ['start' => [[0], 1, (int)$inc['recorded'] ? 'nimmt die Aufzeichnung wieder auf' : 'startet die Aufzeichnung'], 'pause' => [[1], 2, 'pausiert die Aufzeichnung'],
        'resume' => [[2], 1, 'setzt die Aufzeichnung fort'], 'stop' => [[1, 2], 0, 'beendet die Aufzeichnung']];
  if (!isset($T[$a])) fail('Unbekannte Aktion');
  if (!in_array($cur, $T[$a][0], true)) out(['ok' => true, 'record' => $cur]); // schon im gewünschten Zustand, z. B. gleichzeitig von zwei Personen
  setRec((int)$inc['id'], $T[$a][1]);
  logev($inc['id'], $uid, 'rec', $T[$a][2]);
  out(['ok' => true, 'record' => $T[$a][1]]);

 case 'incident/public': // Öffentliche Ansicht (nur Einsatzleitung): on = ein/aus, anon = Namen ausblenden, log = Einsatzprotokoll zeigen (Issue #54). Ausschalten macht den Link ungültig, beim nächsten Einschalten gibt es einen neuen.
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann die öffentliche Ansicht steuern', 403);
  $was = $inc['public_token'] !== null; $wasAnon = (int)$inc['public_anon'] === 1;
  $on = array_key_exists('on', $in) ? !empty($in['on']) : $was; $anon = array_key_exists('anon', $in) ? !empty($in['anon']) : $wasAnon;
  $wasLog = (int)$inc['public_log'] === 1; $lg = array_key_exists('log', $in) ? !empty($in['log']) : $wasLog;
  $t = $on ? ($inc['public_token'] ?? bin2hex(random_bytes(16))) : null;
  $db->prepare("UPDATE incidents SET public_token=?, public_anon=?, public_log=? WHERE id=?")->execute([$t, $anon ? 1 : 0, $lg ? 1 : 0, $inc['id']]);
  $how = ($anon ? 'anonym, ohne Namen' : 'mit Namen') . ($lg ? ', mit Einsatzprotokoll' : ', ohne Einsatzprotokoll');
  if ($on && !$was) logev($inc['id'], $uid, 'pub', "schaltet die öffentliche Ansicht ein ($how)");
  elseif (!$on && $was) logev($inc['id'], $uid, 'pub', 'schaltet die öffentliche Ansicht aus');
  elseif ($on && ($anon !== $wasAnon || $lg !== $wasLog)) logev($inc['id'], $uid, 'pub', "stellt die öffentliche Ansicht um ($how)");
  out(['ok' => true, 'public_token' => $t]);

 case 'incident/pls': // PLS des Einsatzes setzen, verschieben oder entfernen (Einsatzleitung): lat, lon, at (fehlt = Alarmeingang) oder clear=1
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!canManage($inc)) fail('Nur die Einsatzleitung kann den PLS des Einsatzes ändern', 403);
  if (!empty($in['clear'])) {
    $db->prepare("UPDATE incidents SET lat=NULL, lon=NULL, pls_at=NULL WHERE id=?")->execute([$inc['id']]);
    logev($inc['id'], $uid, 'pls', 'entfernt den PLS des Einsatzes');
    out(['ok' => true]);
  }
  [$la, $lo, $at] = plsIn($in, (int)$inc['alarm_at']);
  $db->prepare("UPDATE incidents SET lat=?, lon=?, pls_at=? WHERE id=?")->execute([$la, $lo, $at === (int)$inc['alarm_at'] ? null : $at, $inc['id']]);
  logev($inc['id'], $uid, 'pls', sprintf('%s den PLS des Einsatzes (%.5F, %.5F, %s)', $inc['lat'] === null ? 'setzt' : 'ändert', $la, $lo, hm($at)));
  out(['ok' => true]);

 /* ---------- Notruf (SOS, Issue #240) ---------- */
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

 case 'incident/end':
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur Einsatzleitung, Administratoren oder die Person, die den Einsatz gestartet hat, können den Einsatz beenden', 403);
  if ((int)$inc['record']) setRec((int)$inc['id'], 0); // laufende Aufzeichnung endet mit dem Einsatz
  $db->prepare("UPDATE incidents SET ended_at=? WHERE id=?")->execute([$now, $inc['id']]);
  logev($inc['id'], $uid, 'end', 'hat den Einsatz beendet');
  wtClose($inc['id']); // laufende Wasserzeiten enden mit dem Einsatz (Issue #241)
  sosEndAll($inc, null, $uid, ' (Einsatzende)'); // Notruf (Issue #240)
  voiceCloseAll($inc['id']); voiceEnd($inc); // Funk (Issue #113): Konferenzräume schliessen, Aufbewahrung der Durchsagen gemäss Einsatztyp
  fedJointEnd($inc); // gemeinsamer Einsatz (Issue #60): beendet die auslösende Organisation, enden die verknüpften Einsätze der Partner mit
  if (feature($inc, 'hydro')) { $hid = (int)$inc['id']; after(fn() => hydroLog($hid, 'end')); } // Pegel und Abfluss am Einsatzende (Issue #125), nach der Antwort
  $fc = aarCfg()['fb']; if ($fc['on'] && in_array((int)kindOf($inc)['id'], $fc['kinds'], true) && fbPeople($inc['id'])) { $fn = fbRequest($inc, $fc['days'], null, null); alog('info', 'inc', 'Einsatzfeedback automatisch angefordert', ['id' => (int)$inc['id'], 'n' => $fn]); } // Issue #103
  $s = $db->prepare("SELECT user_id FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL AND user_id<>?"); $s->execute([$inc['id'], $uid]);
  pushEnd($inc, array_column($s->fetchAll(), 'user_id')); // Issue #174: Meldungen des Einsatzes auf den Geräten zurücknehmen, Teilnehmende erhalten «beendet» anstelle des Alarms
  out(['ok' => true]);

 /* ---------- Vorbereitete Übungen (Issue #29) ---------- */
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

 case 'incident/log': $v = incView((int)($_GET['id'] ?? 0)); if ($v && !myBtns()['log']) fail('Das Einsatzlog ist für Einsatzkräfte ausgeschaltet', 403); // anon=1: anonymisierte Fassung (Issue #54); Teilnehmende (Issue #61) behalten den eigenen Namen, bei my_runs anon immer anonym
  $inc = incById($_GET['id'] ?? 0); out(logRows((int)$inc['id'], true, $v === 2 || !empty($_GET['anon']) || (int)$inc['view_anon'] || ($v && anonAny($inc)), $v ? $uid : null)); // view_anon: Anzeige anonymisiert (Issue #87)

 case 'incident/replay': $v = incView((int)($_GET['id'] ?? 0)); if ($v && !myBtns()['replay']) fail('Das Replay ist für Einsatzkräfte ausgeschaltet', 403); $self = $v ? $uid : null; // alle Daten eines aufgezeichneten Einsatzes für das Replay in der Verwaltung; anon=1: ohne Personendaten (Issue #54)
  $inc = incById($_GET['id'] ?? 0);
  if (!(int)$inc['recorded']) fail('Für diesen Einsatz gibt es keine Aufzeichnung');
  $id = (int)$inc['id']; $q = function ($sql) use ($db, $id) { $s = $db->prepare($sql); $s->execute([$id]); return $s->fetchAll(); };
  // endgültig anonymisiertes Replay (rp_anon): Einsatzkräfte ohne Verbindung zu Konten, Standortverläufe mit negativer ID; immer anonym
  $rpa = $inc['rp_anon'] !== null; $va = (int)$inc['view_anon']; $fa = $v && anonAny($inc); $anon = $rpa || $va || $fa || $v === 2 || !empty($_GET['anon']); $c = $anon ? anonCtx($id, $self) : null;
  $parts = $rpa ? (json_decode($inc['rp_anon'], true) ?: []) : replayParts($id);
  if ($anon && !$rpa) foreach ($parts as &$p) $p['name'] = $c['u'][$p['user_id']] ?? 'Einsatzkraft';
  unset($p);
  // Teilnehmende (Issue #61): eigene Person markiert (me); anonym ohne Konto-IDs der anderen (Spuren mit negativer ID wie bei rp_anon)
  $uidMap = [];
  if ($self !== null && !$rpa) foreach ($parts as $i => &$p) { if ($p['user_id'] === $self) $p['me'] = 1; elseif ($anon) { $uidMap[$p['user_id']] = -($i + 1); $p['user_id'] = -($i + 1); } }
  unset($p);
  // Verlauf kompakt als [id, ts, lat, lon], bei Personen im Fahrzeug an 5. Stelle die Fahrzeug-ID (Issue #177)
  $tr = ['u' => [], 'r' => []];
  foreach ($q("SELECT user_id,rescuee_id,ts,lat,lon,veh_id FROM track WHERE incident_id=? ORDER BY ts,id") as $r)
    $r['user_id'] !== null ? $tr['u'][] = array_merge([$uidMap[(int)$r['user_id']] ?? (int)$r['user_id'], (int)$r['ts'], (float)$r['lat'], (float)$r['lon']], $r['veh_id'] !== null ? [(int)$r['veh_id']] : []) : $tr['r'][] = [(int)$r['rescuee_id'], (int)$r['ts'], $r['lat'] === null ? null : (float)$r['lat'], $r['lon'] === null ? null : (float)$r['lon']]; // ohne lat/lon = Fundort zurückgesetzt
  $pois = array_map(fn($r) => symRow(['pts' => json_decode($r['pts'], true)] + ints($r, ['id', 'created', 'removed'])), $q("SELECT id,kind,name,color,pts,sym,created,removed FROM pois WHERE incident_id=? ORDER BY id"));
  $res = array_map(fn($r) => floats(ints($r, ['id', 'created', 'removed', 'loc_at', 'rescued_at', 'pls_at']), ['lat', 'lon', 'pls_lat', 'pls_lon']), $q("SELECT id,name,descr,lat,lon,loc_at,rescued_at,created,removed,pls_lat,pls_lon,pls_at FROM rescuees WHERE incident_id=? ORDER BY id"));
  $marks = array_map(fn($r) => floats(ints($r, ['id', 'created', 'unmarked', 'mark', 'uid']), ['mark_lat', 'mark_lon']), $q("SELECT m.id,m.text,m.created,m.mark,m.unmarked,m.mark_lat,m.mark_lon,m.from_user uid,COALESCE(u.name,m.from_label) name FROM messages m LEFT JOIN users u ON u.id=m.from_user WHERE m.incident_id=? AND m.mark_lat IS NOT NULL ORDER BY m.id"));
  $flow = array_map(fn($r) => ints($r, ['ts']), $q("SELECT ts,text FROM incident_log WHERE incident_id=? AND kind='flow' ORDER BY ts,id"));
  // externe Einsatzkräfte: Standort und Spezialrolle mit Stand Einsatzende
  $ext = array_map(fn($r) => floats(ints($r, ['id', 'role_id', 'created', 'removed']), ['lat', 'lon']), $q("SELECT id,name,descr,role_id,abbr,color,lat,lon,created,removed FROM externals WHERE incident_id=? ORDER BY id"));
  if ($anon) { // Rettlinge und Externe nummeriert, ohne Beschreibung; Nachrichten-Markierungen mit Bezeichnung der sendenden Person
    foreach ($res as &$r) { $r['name'] = $c['r'][$r['id']] ?? 'Rettling'; $r['descr'] = null; }
    unset($r);
    foreach ($ext as &$r) { $r['name'] = $c['e'][$r['id']] ?? 'Externe Einsatzkraft'; $r['descr'] = null; }
    unset($r);
    foreach ($marks as &$r) { if (isset($r['uid'])) $r['name'] = $c['u'][$r['uid']] ?? 'Person'; $r['text'] = anonText($r['text'], $c); }
    unset($r);
    $inc['message'] = anonText($inc['message'], $c);
  }
  foreach ($marks as &$r) unset($r['uid']);
  unset($r);
  $per = array_map(fn($r) => ints($r, ['start', 'stop']), $q("SELECT start,stop FROM rec_periods WHERE incident_id=? ORDER BY start,id"));
  $inc = kindAdd(floats(ints($inc, ['id', 'alarm_at', 'ended_at', 'created_by', 'is_exercise', 'record', 'recorded', 'log_anon']), ['lat', 'lon', 'flow_ms'])); $inc['pls_at'] = plsAt($inc);
  unset($inc['public_token']); $inc['rp_anon'] = $rpa ? 1 : 0; if ($anon && $v) $inc['created_by'] = null;
  out(['incident' => $inc, 'anon' => $anon ? 1 : 0, 'forced' => $v === 2 || $va || $fa ? 1 : 0, 'view_anon' => $va, 'periods' => $per, 'participants' => $parts, 'track' => $tr['u'], 'rtrack' => $tr['r'], 'pois' => $pois, 'rescuees' => $res, 'externals' => $ext, 'marks' => $marks, 'flow' => $flow, 'sos' => array_map(fn($r) => [$uidMap[(int)$r['user_id']] ?? (int)$r['user_id'], (int)$r['at'], $r['ended_at'] === null ? null : (int)$r['ended_at'], $r['ack_at'] === null ? null : (int)$r['ack_at']], $q("SELECT user_id,at,ended_at,ack_at FROM sos WHERE incident_id=? ORDER BY id")), 'air' => airReplay($id), 'veh' => feature($inc, 'veh') || $db->query("SELECT 1 FROM vehicle_seen WHERE incident_id=" . (int)$id . " LIMIT 1")->fetch() ? vehReplay($id) : null, 'log' => $v && !myBtns()['log'] ? array_values(array_filter(logRows($id, true, $anon, $self), fn($l) => ($l['kind'] ?? '') === 'pls')) : logRows($id, true, $anon, $self), 'now' => $now] + mapsFor($inc['kind_id'])); // air: Helikopter (Issue #73); maps: Kartenanbieter des Einsatztyps (Issue #106)

 // Endgültig anonymisieren (Issue #54, nur Verwaltung, nur beendete Einsätze, nicht umkehrbar). Zwei getrennte Funktionen:
 // Replay: Einsatzkräfte im Replay ohne Verbindung zu den Konten (Bezeichnung, Einrückoption, Spezialrolle in rp_anon), Standortverläufe mit negativer ID,
 //   letzte Standorte der Teilnahmen gelöscht; das Replay zeigt danach auch Rettlinge, Externe und Log nur noch anonym. Einsatzprotokoll und Statistik bleiben (Statistik pro Person weiter personenbezogen, psRows).
 // Einsatzprotokoll: Log-Einträge und Nachrichten ohne Konto (Bezeichnung in actor, from_label, to_label), Namen im Text ersetzt, ebenso in der Alarmmeldung.
 case 'incident/anon/replay': need('anon'); // einzelne Stufen wie bisher (Issue #54); allgemein: anon/apply
  $inc = incById($in['id'] ?? 0);
  if ($inc['ended_at'] === null) fail('Nur beendete Einsätze lassen sich anonymisieren');
  if (!(int)$inc['recorded']) fail('Für diesen Einsatz gibt es keine Aufzeichnung');
  if (!anonDo((int)$inc['id'], 'replay', '(Verwaltung)')) fail('Das Replay ist bereits anonymisiert');
  out(['ok' => true]);
 case 'incident/anon/log': need('anon');
  $inc = incById($in['id'] ?? 0);
  if ($inc['ended_at'] === null) fail('Nur beendete Einsätze lassen sich anonymisieren');
  if (!anonDo((int)$inc['id'], 'log', '(Verwaltung)')) fail('Das Einsatzprotokoll ist bereits anonymisiert');
  out(['ok' => true]);
 /* ---------- Anonymisierung einstellen und anwenden (Issue #87) ---------- */
 case 'anon/cfg': need('anon'); // Stufen, Einstellung und alle beendeten Einsätze mit ihrem Stand (für die Massenanonymisierung)
  $rows = array_map(fn($r) => kindAdd(ints($r, ['id', 'alarm_at', 'ended_at', 'recorded', 'rp_anon', 'log_anon', 'view_anon', 'txt_anon', 'part_anon', 'accepted', 'rec_del', 'voice_anon', 'voice_todo'])), $db->query(
    "SELECT i.id,i.message,i.alarm_at,i.ended_at,i.kind_id,i.recorded,CASE WHEN i.rp_anon IS NULL THEN 0 ELSE 1 END rp_anon,i.log_anon,i.view_anon,i.txt_anon,i.part_anon,COALESCE(i.voice_anon,0) voice_anon,
      (SELECT COUNT(*) FROM voice v WHERE v.incident_id=i.id AND v.file IS NOT NULL) voice_todo,
      (SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode<>'declined') accepted,
      (SELECT COUNT(*) FROM incident_log l WHERE l.incident_id=i.id AND (l.kind='anon' AND l.text LIKE 'Aufzeichnung gelöscht%' OR l.kind='rec' AND l.text LIKE 'löscht die Aufzeichnung%')) rec_del FROM incidents i WHERE i.ended_at IS NOT NULL ORDER BY i.alarm_at DESC, i.id DESC")->fetchAll()); // rec_del: Aufzeichnung gelöscht, sonst nicht von «nie aufgezeichnet» zu unterscheiden; aus dem Log, gilt also auch für bereits gelöschte
  $kl = array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color']], array_filter(kinds(), fn($k) => !$k['deleted'])));
  out(['kinds' => $kl, 'steps' => array_map(function ($k, $v) { $def = []; foreach (kinds() as $id => $kd) if (!$kd['deleted'] && ($x = anonDef($k, $kd)) !== null) $def[$id] = $x; return ['key' => $k, 'name' => $v[0], 'descr' => $v[1], 'final' => $v[2], 'def' => (object)$def]; }, array_keys(ANON_STEPS), ANON_STEPS), 'cfg' => anonCfg(), 'incidents' => $rows]);
 case 'anon/cfg/save': need('anon'); // cfg: {Stufe: {on, days: {Einsatztyp: Tage}}}, Tage leer = nie; gelöschte Typen behalten ihre Frist
  $c = is_array($in['cfg'] ?? null) ? $in['cfg'] : fail('Ungültige Einstellung'); $r = []; $oc = anonCfg();
  foreach (ANON_STEPS as $k => $_) { $x = is_array($c[$k] ?? null) ? $c[$k] : []; $days = [];
    foreach (kinds() as $id => $kd) { if (!array_key_exists($id, (array)($x['days'] ?? []))) { $days[$id] = $oc[$k]['days'][$id] ?? null; continue; }
      $v = $x['days'][$id]; if ($v !== null && $v !== '' && (!is_numeric($v) || (int)$v < 0 || (int)$v > 36500)) fail('Tage: 0 bis 36500 oder leer (nie)'); $days[$id] = $v === null || $v === '' ? null : (int)$v; }
    $r[$k] = ['on' => empty($x['on']) ? 0 : 1, 'days' => $days]; }
  setSetting('anon_cfg', json_encode($r)); setSetting('anon_auto_at', '0'); out(['cfg' => anonCfg()]);
 case 'anon/apply': need('anon'); // ids = Einsätze (beendete, höchstens 1000), steps = Stufen; je Einsatz in der Reihenfolge der Stufen, schon Erledigtes wird übersprungen
  $ids = array_values(array_unique(array_map('intval', is_array($in['ids'] ?? null) ? $in['ids'] : [])));
  $steps = array_values(array_intersect(array_keys(ANON_STEPS), is_array($in['steps'] ?? null) ? $in['steps'] : []));
  if (!$ids) fail('Keine Einsätze gewählt'); if (count($ids) > 1000) fail('Höchstens 1000 Einsätze auf einmal');
  if (!$steps) fail('Bitte mindestens eine Stufe wählen');
  $cfg = anonCfg(); foreach ($steps as $k) if (!$cfg[$k]['on']) fail('Die Stufe «' . ANON_STEPS[$k][0] . '» ist ausgeschaltet');
  @set_time_limit(300); $done = array_fill_keys($steps, 0); $n = 0;
  foreach ($ids as $id) { $any = false; foreach ($steps as $k) if (anonDo($id, $k, '(Verwaltung)')) { $done[$k]++; $any = true; } if ($any) $n++; }
  out(['done' => $done, 'incidents' => $n]);
 case 'anon/undo': need('anon'); // nur die umkehrbare Stufe «Anzeige anonymisieren» aufheben
  $ids = array_values(array_unique(array_map('intval', is_array($in['ids'] ?? null) ? $in['ids'] : []))); if (!$ids) fail('Keine Einsätze gewählt');
  $up = $db->prepare("UPDATE incidents SET view_anon=0 WHERE id=? AND view_anon=1"); $n = 0;
  foreach ($ids as $id) { $up->execute([$id]); if ($up->rowCount()) { logev($id, null, 'anon', 'Anonymisierte Anzeige aufgehoben (Verwaltung)'); $n++; } }
  out(['incidents' => $n]);

 case 'incident/replay/delete': need('anon'); // Aufzeichnung eines Einsatzes löschen (Standortverläufe und Zeiträume); Log, Nachrichten usw. bleiben
  $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)($in['id'] ?? 0)]); $inc = $s->fetch();
  if (!$inc) fail('Einsatz nicht gefunden', 404);
  if (!(int)$inc['recorded']) fail('Für diesen Einsatz gibt es keine Aufzeichnung');
  foreach (['track', 'rec_periods', 'air_track', 'vehicle_seen'] as $t) $db->prepare("DELETE FROM $t WHERE incident_id=?")->execute([$inc['id']]);
  if ($inc['ended_at'] !== null) $db->prepare("UPDATE sos SET lat=NULL, lon=NULL WHERE incident_id=?")->execute([$inc['id']]);
  $db->prepare("UPDATE incidents SET record=0, recorded=0, rp_anon=NULL WHERE id=?")->execute([$inc['id']]); // läuft der Einsatz noch, endet auch die Aufzeichnung
  logev($inc['id'], $uid, 'rec', 'löscht die Aufzeichnung' . ($inc['ended_at'] === null ? ' (Aufzeichnung beendet)' : ''));
  out(['ok' => true]);

 case 'my/incidents': // Meine Einsätze (Issue #61): beendete Einsätze, an denen die Person teilgenommen hat (nicht abgelehnt), für Log und Replay
  if (myRuns() === 'off') fail('Die Einsicht in eigene Einsätze ist ausgeschaltet', 403);
  $s = $db->prepare("SELECT i.id,i.message,i.alarm_at,i.ended_at,i.kind_id,i.recorded,CASE WHEN i.rp_anon IS NULL THEN 0 ELSE 1 END rp_anon,i.log_anon,i.view_anon,i.txt_anon,m.name mode_name,(SELECT a.rel_at FROM aar a WHERE a.incident_id=i.id AND a.status=1 AND NOT EXISTS (SELECT 1 FROM aar_arch r WHERE r.incident_id=i.id)) aar_rel,(SELECT COUNT(*) FROM aar_arch r WHERE r.incident_id=i.id) aar_arch,(SELECT a.rel_at FROM aar a WHERE a.incident_id=i.id AND a.status=1) aar_at
    FROM participants p JOIN incidents i ON i.id=p.incident_id LEFT JOIN modes m ON m.code=p.mode WHERE p.user_id=? AND p.mode<>'declined' AND i.ended_at IS NOT NULL ORDER BY i.alarm_at DESC, i.id DESC");
  $s->execute([$uid]); $rows = array_map(fn($r) => kindAdd(ints($r, ['id', 'alarm_at', 'ended_at', 'recorded', 'rp_anon', 'log_anon', 'view_anon', 'txt_anon', 'aar_rel', 'aar_arch', 'aar_at'])), $s->fetchAll()); // aar_rel: Review verfügbar (Zeitpunkt der Freigabe, Issue #55); aar_at: freigegeben, auch wenn gesichert
  if (myRuns() === 'anon') foreach ($rows as &$r) $r['message'] = anonText($r['message'], anonCtx($r['id'], $uid)); // Alarmmeldung wie im Log
  unset($r);
  if (!myAar()) foreach ($rows as &$r) { $r['aar_rel'] = null; if (empty($r['aar_arch']) || !can('aar_arch')) $r['aar_at'] = null; }
  unset($r);
  if (!can('aar_arch')) foreach ($rows as &$r) unset($r['aar_arch']); // das gesicherte PDF nur mit dem Recht, unabhängig von my_btns
  unset($r);
  out(['mode' => myRuns(), 'btns' => myBtns(), 'incidents' => aiRows($rows)]); // ai: Modi des AI-Assistenten je Einsatz (Issue #111)
 case 'my/stats': // Meine Statistik (Issue #87): nur die eigenen Teilnahmen, für alle Angemeldeten, auch aus endgültig anonymisierten Einsätzen
  out(['rows' => psRows($uid)]);
 case 'stats': need('stats', 'aar', 'aar_rel', 'aar_arch'); // mit nur aar (After Action Review, Issue #55) ohne Log und Replay, die prüfen incView
  $rows = array_map(fn($r) => kindAdd(ints($r, ['id', 'alarm_at', 'ended_at', 'created_by', 'is_exercise', 'record', 'recorded', 'accepted', 'declined', 'first_accept', 'first_area', 'rp_anon', 'log_anon', 'view_anon', 'txt_anon', 'part_anon', 'aar_at', 'aar_st', 'aar_arch', 'aar_lock'])), $db->query(
   "SELECT i.id,i.message,i.alarm_at,i.ended_at,i.created_by,i.is_exercise,i.kind_id,i.invite,i.inv_groups,i.record,i.recorded,CASE WHEN i.rp_anon IS NULL THEN 0 ELSE 1 END rp_anon,i.log_anon,i.view_anon,i.txt_anon,i.part_anon,u.name creator,(SELECT a.updated FROM aar a WHERE a.incident_id=i.id) aar_at,(SELECT a.status FROM aar a WHERE a.incident_id=i.id) aar_st,(SELECT COUNT(*) FROM aar_arch r WHERE r.incident_id=i.id) aar_arch,CASE WHEN " . AAR_LOCK . " THEN 1 ELSE 0 END aar_lock,
     (SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode<>'declined') accepted,
     (SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode='declined') declined,
     (SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='accept') first_accept,
     (SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='area') first_area
    FROM incidents i LEFT JOIN users u ON u.id=i.created_by ORDER BY i.id DESC")->fetchAll());
  foreach ($rows as &$r) { $r['aufgebot'] = invInfo($r); unset($r['invite'], $r['inv_groups']); } unset($r); // Issue #90
  foreach ($rows as &$r) { $r['aar_seal'] = $r['aar_arch']; if (!can('aar_arch')) unset($r['aar_arch']); } unset($r); // aar_seal: Review nur noch als PDF, sehen alle; das PDF selbst nur mit dem Recht
  $ended = array_filter($rows, fn($r) => $r['ended_at']);
  out(['incidents' => aiRows($rows), 'totals' => [
    'count' => count($rows), 'ended' => count($ended), 'exercises' => count(array_filter($rows, fn($r) => $r['is_exercise'])),
    'avg_duration' => avg(array_map(fn($r) => $r['ended_at'] - $r['alarm_at'], $ended)),
    'avg_accepted' => avg(array_column($rows, 'accepted')),
    'avg_first_accept' => avg(array_map(fn($r) => $r['first_accept'] === null ? null : $r['first_accept'] - $r['alarm_at'], $rows)),
    'avg_first_area' => avg(array_map(fn($r) => $r['first_area'] === null ? null : $r['first_area'] - $r['alarm_at'], $rows))]]);

 case 'stats/people': need('stats'); // Statistik pro Person (Issue #87): eine Zeile je Teilnahme, ausgewertet (Zeitraum, Einsatz, Art) im Frontend
  out(['rows' => psRows()]);

 /* ---------- After Action Review (Issue #55) ---------- */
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
 case 'logout': // eigene Gerätesitzung samt ihren App-Abos löschen, sonst den Browser-Token
  if ($sid) { $db->prepare("DELETE FROM push_native WHERE session_id=?")->execute([$sid]); $db->prepare("DELETE FROM sessions WHERE id=?")->execute([$sid]); }
  else { $db->prepare("UPDATE users SET token=NULL WHERE id=?")->execute([$uid]); $db->prepare("DELETE FROM push_native WHERE user_id=? AND session_id IS NULL")->execute([$uid]); }
  out(['ok' => true]);
 case 'me/sessions': // eigene Gerätesitzungen ohne Token; cur 1 = diese Sitzung
  $s = $db->prepare("SELECT id,device,platform,created,last_seen,app_ver FROM sessions WHERE user_id=? ORDER BY last_seen DESC, id DESC"); $s->execute([$uid]);
  out(array_map(fn($r) => ints($r, ['id', 'created', 'last_seen']) + ['cur' => (int)$r['id'] === $sid ? 1 : 0], $s->fetchAll()));
 case 'versions': // Verwaltung → System → «Versionen» (Issue #175): ausgelieferter Stand, Mindestversion, Gerätesitzungen der Apps aktiver Personen mit ihrer Version
  need('versions');
  $s = $db->query("SELECT s.id,s.user_id,u.name,s.device,s.platform,s.app_ver,s.created,s.last_seen FROM sessions s JOIN users u ON u.id=s.user_id WHERE u.active=1 ORDER BY s.last_seen DESC, s.id DESC LIMIT 2000");
  out(['server' => verInfo() + ['env_name' => VER_ENV[verInfo()['env']]], 'api' => API_LEVEL, 'app_min' => appMin(), 'apps' => array_map(fn($r) => ints($r, ['id', 'user_id', 'created', 'last_seen']), $s->fetchAll())]);
 case 'me/session/remove': // id; meldet die App auf diesem Gerät ab (sie erhält beim nächsten Aufruf 401)
  $x = (int)($in['id'] ?? 0); $s = $db->prepare("DELETE FROM sessions WHERE id=? AND user_id=?"); $s->execute([$x, $uid]);
  if (!$s->rowCount()) fail('Sitzung nicht gefunden', 404);
  $db->prepare("DELETE FROM push_native WHERE session_id=?")->execute([$x]); out(['ok' => true]);
 /* ---------- Abwesenheiten (Issue #91): eigene immer, die anderer Personen mit dem Recht avail ---------- */
 case 'absences': // laufende und künftige Einträge: eigene, user=<id> oder all=1 (beides mit avail)
  $all = !empty($_GET['all']); $u = (int)($_GET['user'] ?? 0) ?: $uid; if ($all || $u !== $uid) need('avail');
  $s = $db->prepare("SELECT a.id,a.user_id,a.from_at,a.until_at,a.kind,a.note,a.created_by,a.created_at,u.name,c.name by_name FROM absences a JOIN users u ON u.id=a.user_id LEFT JOIN users c ON c.id=a.created_by
    WHERE a.removed=0 AND (a.until_at IS NULL OR a.until_at>?)" . ($all ? ' AND u.active=1' : ' AND a.user_id=?') . " ORDER BY a.from_at, u.name");
  $s->execute($all ? [$now] : [$now, $u]);
  out(array_map(fn($a) => ints($a, ['id', 'user_id', 'from_at', 'until_at', 'created_by', 'created_at']) + ['now' => (int)$a['from_at'] <= $now ? 1 : 0], $s->fetchAll()));
 case 'absence/save': // id (ändern), user_id (andere nur mit avail), from (leer = jetzt), until (null = bis auf Weiteres), kind abs|sus, note
  $id = (int)($in['id'] ?? 0); $old = null;
  if ($id) { $s = $db->prepare("SELECT * FROM absences WHERE id=? AND removed=0"); $s->execute([$id]); $old = $s->fetch(); if (!$old) fail('Eintrag nicht gefunden', 404); }
  $u = $old ? (int)$old['user_id'] : ((int)($in['user_id'] ?? 0) ?: $uid); if ($u !== $uid) need('avail');
  $s = $db->prepare("SELECT id FROM users WHERE id=? AND active=1"); $s->execute([$u]); if (!$s->fetch()) fail('Unbekannte oder deaktivierte Person');
  $from = !empty($in['from']) ? (int)$in['from'] : $now; if ($from < $now - 60 && !$old) $from = $now;
  $until = isset($in['until']) && $in['until'] !== '' && $in['until'] !== null ? (int)$in['until'] : null;
  if ($until !== null && $until <= max($from, $now)) fail('«Bis» muss nach «Von» und in der Zukunft liegen');
  if ($from > $now + 2 * 366 * 86400) fail('«Von» liegt zu weit in der Zukunft');
  $k = in_array($in['kind'] ?? '', ['abs', 'sus'], true) ? $in['kind'] : 'abs'; $nt = mb_substr(trim((string)($in['note'] ?? '')), 0, 200); $nt = $nt === '' ? null : $nt;
  if ($old) $db->prepare("UPDATE absences SET from_at=?,until_at=?,kind=?,note=? WHERE id=?")->execute([$from, $until, $k, $nt, $id]);
  else { $db->prepare("INSERT INTO absences(user_id,from_at,until_at,kind,note,created_by,created_at) VALUES(?,?,?,?,?,?,?)")->execute([$u, $from, $until, $k, $nt, $uid, $now]); $id = (int)$db->lastInsertId(); }
  out(['ok' => true, 'id' => $id]);
 case 'absence/remove': // id; beendet bzw. löscht den Eintrag
  $s = $db->prepare("SELECT * FROM absences WHERE id=? AND removed=0"); $s->execute([(int)($in['id'] ?? 0)]); $a = $s->fetch(); if (!$a) fail('Eintrag nicht gefunden', 404);
  if ((int)$a['user_id'] !== $uid) need('avail');
  $db->prepare("UPDATE absences SET removed=1 WHERE id=?")->execute([(int)$a['id']]); out(['ok' => true]);
 /* ---------- Regelmässige Einsatzzeiten (Issue #180): eigene immer, die anderer Personen mit avail ---------- */
 case 'avail/rules': // eigene; user=<id> oder all=1 mit avail; now = Stand jetzt (null, on = ausserhalb der Einsatzzeiten, off = ausgesetzt)
  $all = !empty($_GET['all']); $u = (int)($_GET['user'] ?? 0) ?: $uid; if ($all || $u !== $uid) need('avail');
  $rs = availRules($all ? null : $u); $st = []; foreach (rulesBy($rs) as $id => $x) $st[$id] = ruleAbsent($x, $now);
  out(['rules' => $rs, 'now' => $all ? (object)$st : ($st[$u] ?? null)]);
 case 'avail/rule/save': // id (ändern), user_id (andere nur mit avail), mode on|off, days (Bitmaske 1–127), from/to (Minuten 0–1439), note
  $id = (int)($in['id'] ?? 0); $old = null;
  if ($id) { $s = $db->prepare("SELECT * FROM avail_rules WHERE id=? AND removed=0"); $s->execute([$id]); $old = $s->fetch(); if (!$old) fail('Eintrag nicht gefunden', 404); }
  $u = $old ? (int)$old['user_id'] : ((int)($in['user_id'] ?? 0) ?: $uid); if ($u !== $uid) need('avail');
  $s = $db->prepare("SELECT id FROM users WHERE id=? AND active=1"); $s->execute([$u]); if (!$s->fetch()) fail('Unbekannte oder deaktivierte Person');
  $md = ($in['mode'] ?? '') === 'on' ? 'on' : 'off'; $dy = (int)($in['days'] ?? 0); if ($dy < 1 || $dy > 127) fail('Mindestens einen Wochentag wählen');
  $f = (int)($in['from'] ?? -1); $t = (int)($in['to'] ?? -1); if ($f < 0 || $f > 1439 || $t < 0 || $t > 1439) fail('Ungültige Uhrzeit');
  $nt = mb_substr(trim((string)($in['note'] ?? '')), 0, 200); $nt = $nt === '' ? null : $nt;
  if (!$old && count(availRules($u)) >= RULE_MAX) fail('Höchstens ' . RULE_MAX . ' Regeln je Person');
  if ($old) $db->prepare("UPDATE avail_rules SET mode=?,days=?,t_from=?,t_to=?,note=? WHERE id=?")->execute([$md, $dy, $f, $t, $nt, $id]);
  else { $db->prepare("INSERT INTO avail_rules(user_id,mode,days,t_from,t_to,note,created_by,created_at) VALUES(?,?,?,?,?,?,?,?)")->execute([$u, $md, $dy, $f, $t, $nt, $uid, $now]); $id = (int)$db->lastInsertId(); }
  out(['ok' => true, 'id' => $id]);
 case 'avail/rule/remove': // id
  $s = $db->prepare("SELECT * FROM avail_rules WHERE id=? AND removed=0"); $s->execute([(int)($in['id'] ?? 0)]); $a = $s->fetch(); if (!$a) fail('Eintrag nicht gefunden', 404);
  if ((int)$a['user_id'] !== $uid) need('avail');
  $db->prepare("UPDATE avail_rules SET removed=1 WHERE id=?")->execute([(int)$a['id']]); out(['ok' => true]);
 /* ---------- Kalender (Issue #181): alle terminlichen Angaben eines Zeitraums ---------- */
 case 'calendar': // from, to (Unix-Zeit, höchstens 100 Tage); all=1 = Abwesenheiten und Einsatzzeiten aller Personen (Recht avail)
  $f = (int)($_GET['from'] ?? 0); $t = (int)($_GET['to'] ?? 0); if ($f <= 0 || $t <= $f || $t - $f > 100 * 86400) fail('Ungültiger Zeitraum');
  $all = !empty($_GET['all']); if ($all) need('avail');
  $s = $db->prepare("SELECT a.id,a.user_id,a.from_at,a.until_at,a.kind,a.note,u.name FROM absences a JOIN users u ON u.id=a.user_id WHERE a.removed=0 AND u.active=1 AND a.from_at<? AND (a.until_at IS NULL OR a.until_at>?)" . ($all ? '' : ' AND a.user_id=?') . " ORDER BY a.from_at, u.name");
  $s->execute($all ? [$t, $f] : [$t, $f, $uid]); $abs = array_map(fn($a) => ints($a, ['id', 'user_id', 'from_at', 'until_at']), $s->fetchAll());
  // Einsätze: mit Recht stats alle, sonst die eigenen Teilnahmen (nicht abgelehnt); Alarmmeldung mit stats, sonst gemäss my_runs (anon wie «Meine Einsätze»), laufende ohne
  $st = can('stats'); $mr = myRuns();
  $s = $db->prepare("SELECT i.id,i.message,i.alarm_at,i.ended_at,i.kind_id,i.txt_anon,(SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.user_id=? AND p.mode<>'declined') mine FROM incidents i WHERE i.alarm_at<? AND (i.ended_at IS NULL OR i.ended_at>?) ORDER BY i.alarm_at");
  $s->execute([$uid, $t, $f]);
  $incs = []; foreach ($s->fetchAll() as $r) { $r = kindAdd(ints($r, ['id', 'alarm_at', 'ended_at', 'kind_id', 'mine', 'txt_anon'])); if (!$st && !$r['mine']) continue; $r['mine'] = $r['mine'] ? 1 : 0;
    if (!$st) $r['message'] = $mr === 'off' || $r['txt_anon'] || $r['ended_at'] === null ? null : ($mr === 'anon' ? anonText($r['message'], anonCtx($r['id'], $uid)) : $r['message']);
    unset($r['txt_anon']); $incs[] = $r; }
  // geplante Übungen und Einsätze: Übungsplan (exSched), für Übungsleiter dazu alle Planungen mit Datum
  $kp = fn($k) => $k ? ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color']] : null;
  $pl = []; foreach (exSched() as $p) if ($p['at'] !== null && $p['at'] < $t && ($p['end'] ?? $p['at']) >= $f) $pl[$p['id']] = ['id' => $p['id'], 'title' => $p['title'], 'kind' => $p['kind'], 'at' => $p['at'], 'end' => $p['end'], 'loc' => $p['loc'], 'running' => $p['running'], 'sched' => 1, 'su' => $p['su'] ? ['mine' => $p['su']['mine']['status'] ?? null, 'note' => $p['su']['mine']['note'] ?? null, 'open' => $p['su']['open'], 'may' => $p['su']['may'], 'until' => $p['su']['until'] ?? null] : null];
  if (planner()) { $s = $db->prepare("SELECT id,title,kind_id,plan_at,plan_end,plan_loc,sched,incident_id FROM ex_plans WHERE active=1 AND plan_at IS NOT NULL AND plan_at<? AND COALESCE(plan_end,plan_at)>=?"); $s->execute([$t, $f]);
    foreach ($s->fetchAll() as $p) if (!isset($pl[(int)$p['id']])) $pl[(int)$p['id']] = ['id' => (int)$p['id'], 'title' => $p['title'], 'kind' => $kp(kinds()[(int)$p['kind_id']] ?? null), 'at' => (int)$p['plan_at'], 'end' => $p['plan_end'] === null ? null : (int)$p['plan_end'], 'loc' => $p['plan_loc'], 'running' => $p['incident_id'] !== null ? 1 : 0, 'sched' => (int)$p['sched'], 'su' => null]; }
  $pl = array_values($pl); usort($pl, fn($a, $b) => $a['at'] <=> $b['at']);
  // Ausbildung (Issue #117): eigene Fähigkeiten, die im Zeitraum ablaufen
  $sk = []; foreach (skillMine($uid) as $x) if ($x['exp'] !== null && $x['exp'] >= $f && $x['exp'] < $t) $sk[] = ['name' => $x['skill']['name'], 'exp' => $x['exp'], 'state' => $x['state']];
  out(['abs' => $abs, 'rules' => availRules($all ? null : $uid), 'incs' => $incs, 'plans' => $pl, 'skills' => $sk, 'all' => $all ? 1 : 0]);
 // Ausbildungskontrolle (Issue #117)
 case 'me/skills': // eigene Fähigkeiten mit Stand und Verlauf; user=<id> mit Recht skills
  $u = (int)($_GET['user'] ?? 0) ?: $uid; if ($u !== $uid) need('skills');
  $s = $db->prepare("SELECT e.id,e.skill_id,e.done_at,e.note,e.created_by,e.created_at,c.name by_name FROM user_skills e LEFT JOIN users c ON c.id=e.created_by WHERE e.removed=0 AND e.user_id=? ORDER BY e.done_at DESC, e.id DESC"); $s->execute([$u]);
  $h = []; foreach ($s->fetchAll() as $e) $h[(int)$e['skill_id']][] = ints($e, ['id', 'skill_id', 'done_at', 'created_by', 'created_at']);
  out(['items' => array_map(fn($x) => $x + ['hist' => $h[$x['skill']['id']] ?? []], skillMine($u)), 'exp' => SKILL_EXP]);
 case 'skills/cfg': need('skills'); out(['skills' => skillRows(true), 'exp' => SKILL_EXP, 'groups' => grpRows()]);
 case 'skill/save': need('skills'); // id, name, descr, cat, exp, n, warn, self, req, req_grp (null = alle, für die sie gilt), grp (null = alle), active
  $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 120); if ($name === '') fail('Name fehlt');
  $exp = (string)($in['exp'] ?? 'none'); if (!isset(SKILL_EXP[$exp])) fail('Unbekannte Gültigkeit');
  $n = (int)($in['n'] ?? 1); if ($exp === 'months' && ($n < 1 || $n > 240)) fail('Gültigkeit: 1 bis 240 Monate'); if ($exp === 'year' && ($n < 0 || $n > 20)) fail('Gültigkeit: 0 bis 20 Folgejahre');
  $warn = (int)($in['warn'] ?? 30); if ($warn < 0 || $warn > 730) fail('Vorwarnung: 0 bis 730 Tage');
  $gl = ($in['grp'] ?? null) === null ? null : idsIn($in['grp']); $grp = $gl === null ? null : json_encode($gl);
  $req = empty($in['req']) ? 0 : 1; $rg = !$req || ($in['req_grp'] ?? null) === null ? null : idsIn($in['req_grp']); // Pflicht-Gruppen nur innerhalb der Gruppen, für die sie gilt
  if ($rg !== null && $gl !== null) $rg = array_values(array_intersect($rg, $gl)); if ($req && $rg !== null && !$rg) fail('Pflicht: mindestens eine Einsatzgruppe wählen');
  $v = [$name, mb_substr(trim((string)($in['descr'] ?? '')), 0, 1000) ?: null, mb_substr(trim((string)($in['cat'] ?? '')), 0, 80) ?: null, $exp, $exp === 'none' ? 1 : $n, $warn, empty($in['self']) ? 0 : 1, $req, $rg === null ? null : json_encode($rg), $grp, array_key_exists('active', $in) && empty($in['active']) ? 0 : 1];
  if (!empty($in['id'])) { $db->prepare("UPDATE skills SET name=?,descr=?,cat=?,exp=?,n=?,warn=?,self=?,req=?,req_grp=?,grp=?,active=? WHERE id=?")->execute([...$v, (int)$in['id']]); out(['ok' => true, 'id' => (int)$in['id']]); }
  $db->prepare("INSERT INTO skills(name,descr,cat,exp,n,warn,self,req,req_grp,grp,active) VALUES(?,?,?,?,?,?,?,?,?,?,?)")->execute($v); out(['ok' => true, 'id' => (int)$db->lastInsertId()]);
 case 'skill/move': need('skills'); sortMove('skills', "SELECT id FROM skills ORDER BY active DESC, sort IS NULL, sort, cat, name", [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'skill/remove': need('skills'); // ohne Einträge löschen, sonst deaktivieren (Einträge bleiben)
  $id = (int)($in['id'] ?? 0); $s = $db->prepare("SELECT COUNT(*) FROM user_skills WHERE skill_id=?"); $s->execute([$id]);
  if ((int)$s->fetchColumn()) { $db->prepare("UPDATE skills SET active=0 WHERE id=?")->execute([$id]); out(['ok' => true, 'kept' => 1]); }
  $db->prepare("DELETE FROM skills WHERE id=?")->execute([$id]); $db->prepare("UPDATE docs SET ack_skill=NULL, ack_by=CASE WHEN ack_by='skill' THEN 'read' ELSE ack_by END WHERE ack_skill=?")->execute([$id]); out(['ok' => true, 'kept' => 0]);
 case 'skills/matrix': need('skills'); // alle aktiven Personen × aktive Fähigkeiten: cells[user][skill] nur für geltende
  $ks = skillRows(); $us = $db->query("SELECT id,name FROM users WHERE active=1 ORDER BY name")->fetchAll(); $l = skillLast(); $mg = [];
  foreach ($db->query("SELECT m.user_id,m.group_id FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id WHERE g.active=1")->fetchAll() as $x) $mg[(int)$x['user_id']][] = (int)$x['group_id'];
  $cells = []; foreach ($us as $u) { $i = (int)$u['id']; foreach ($ks as $k) if (skillFor($k, $mg[$i] ?? [])) $cells[$i][$k['id']] = skillCell($k, $l[$i][$k['id']] ?? null, $mg[$i] ?? []); }
  out(['skills' => $ks, 'users' => array_map(fn($u) => ints($u, ['id']) + ['groups' => $mg[(int)$u['id']] ?? []], $us), 'cells' => (object)$cells, 'groups' => grpRows(true)]); // groups je Person: aktive Einsatzgruppen (Filter)
 case 'skill/entry/save': // user_id (andere mit skills), skill_id, done (Unix-Zeit), note; eigene nur bei Fähigkeiten mit self (oder mit Recht skills)
  $u = (int)($in['user_id'] ?? 0) ?: $uid; if ($u !== $uid) need('skills');
  $k = null; foreach (skillRows() as $x) if ($x['id'] === (int)($in['skill_id'] ?? 0)) $k = $x; if (!$k) fail('Unbekannte oder deaktivierte Fähigkeit', 404);
  if ($u === $uid && !$k['self'] && !can('skills')) fail('Diese Fähigkeit trägt die Verwaltung ein', 403);
  $s = $db->prepare("SELECT id FROM users WHERE id=? AND active=1"); $s->execute([$u]); if (!$s->fetch()) fail('Unbekannte oder deaktivierte Person');
  $d = (int)($in['done'] ?? 0); if ($d <= 0 || $d > $now + 86400) fail('Datum fehlt oder liegt in der Zukunft'); if ($d < $now - 60 * 366 * 86400) fail('Datum zu weit zurück');
  $nt = mb_substr(trim((string)($in['note'] ?? '')), 0, 300);
  $db->prepare("INSERT INTO user_skills(user_id,skill_id,done_at,note,created_by,created_at) VALUES(?,?,?,?,?,?)")->execute([$u, $k['id'], $d, $nt === '' ? null : $nt, $uid, $now]);
  out(['ok' => true, 'id' => (int)$db->lastInsertId()]);
 case 'skill/entry/remove': // id; eigene selbst erfasste bei Fähigkeiten mit self, sonst Recht skills
  $s = $db->prepare("SELECT e.*,k.self FROM user_skills e JOIN skills k ON k.id=e.skill_id WHERE e.id=? AND e.removed=0"); $s->execute([(int)($in['id'] ?? 0)]); $e = $s->fetch(); if (!$e) fail('Eintrag nicht gefunden', 404);
  if (!can('skills') && ((int)$e['user_id'] !== $uid || (int)$e['created_by'] !== $uid || !(int)$e['self'])) fail('Diesen Eintrag kann nur die Verwaltung entfernen', 403);
  $db->prepare("UPDATE user_skills SET removed=1 WHERE id=?")->execute([(int)$e['id']]); out(['ok' => true]);
 case 'me/password': // eigenes Passwort ändern (aktuelles Passwort nötig)
  $pk = ['p:' . $uid => LOGIN_MAX_U]; loginGuard($pk); // Issue #269: Raten des aktuellen Passworts begrenzen
  $s = $db->prepare("SELECT pass_hash FROM users WHERE id=?"); $s->execute([$uid]);
  if (!password_verify((string)($in['old'] ?? ''), $s->fetch()['pass_hash'])) { loginFail($pk); fail('Das aktuelle Passwort ist falsch', 403); }
  loginClear('p:' . $uid);
  pwCheck($in['new'] ?? '', $me['username']);
  if (hash_equals((string)($in['old'] ?? ''), (string)$in['new'])) fail('Das neue Passwort muss sich vom bisherigen unterscheiden');
  $db->prepare("UPDATE users SET pass_hash=?, must_change=0, pw_weak=0 WHERE id=?")->execute([password_hash($in['new'], PASSWORD_DEFAULT), $uid]);
  // Issue #270: andere Geräte abmelden (Standard), mit keep 1 bleiben sie angemeldet (Häkchen im Dialog). Diese Sitzung bzw. dieser Browser bleibt.
  // Web-Push-Abos aller Browser fallen weg; der eigene meldet sich beim nächsten pushSync wieder an.
  $n = 0; if (empty($in['keep'])) {
    $x = $db->prepare("SELECT id FROM sessions WHERE user_id=? AND id<>?"); $x->execute([$uid, (int)$sid]); $ids = $x->fetchAll(PDO::FETCH_COLUMN); $n = count($ids);
    foreach ($ids as $i) { $db->prepare("DELETE FROM push_native WHERE session_id=?")->execute([$i]); $db->prepare("DELETE FROM sessions WHERE id=?")->execute([$i]); }
    if ($sid) { $db->prepare("UPDATE users SET token=NULL WHERE id=?")->execute([$uid]); $db->prepare("DELETE FROM push_native WHERE user_id=? AND session_id IS NULL")->execute([$uid]); }
    $db->prepare("DELETE FROM push_subs WHERE user_id=?")->execute([$uid]); }
  out(['ok' => true, 'others' => $n]);
 /* ---------- Zwei-Faktor-Anmeldung (Issue #284) ---------- */
 // Einrichten in zwei Schritten: setup (Passwort) erzeugt einen Schlüssel für die App, enable (erster Code) schaltet ein und liefert die Wiederherstellungscodes einmal.
 // Ausschalten und neue Wiederherstellungscodes mit Passwort und Code (bzw. Wiederherstellungscode). Falsche Passwörter und Codes zählen wie bei me/password (p:<User-ID>).
 case 'me/totp': out(totpMe($uid));
 case 'me/totp/setup': case 'me/totp/disable': case 'me/totp/recovery':
  $pk = ['p:' . $uid => LOGIN_MAX_U]; loginGuard($pk);
  $s = $db->prepare("SELECT id,pass_hash,totp_secret,totp_step,totp_rec FROM users WHERE id=?"); $s->execute([$uid]); $u = $s->fetch(); $s->closeCursor();
  if (!password_verify((string)($in['password'] ?? ''), (string)$u['pass_hash'])) { loginFail($pk); fail('Das Passwort ist falsch', 403); }
  $on = (string)($u['totp_secret'] ?? '') !== '';
  if ($route === 'me/totp/setup') { if ($on) fail('Die Zwei-Faktor-Anmeldung ist schon eingeschaltet', 409); if (!totpCfg()['on']) fail('Die Verwaltung hat das Einrichten der Zwei-Faktor-Anmeldung ausgeschaltet', 403);
    loginClear('p:' . $uid); $sec = b32enc(random_bytes(20));
    $db->prepare("UPDATE users SET totp_new=? WHERE id=?")->execute([$sec . '|' . $now, $uid]);
    out(['secret' => trim(chunk_split($sec, 4, ' ')), 'uri' => totpUri($sec, $me['username'])]); }
  if (!$on) fail('Die Zwei-Faktor-Anmeldung ist nicht eingeschaltet', 409);
  if (!totpUse($u, $in['code'] ?? '')) { loginFail($pk); fail('Der Code ist falsch oder abgelaufen', 403); }
  loginClear('p:' . $uid);
  if ($route === 'me/totp/disable') { $db->prepare("UPDATE users SET totp_secret=NULL, totp_new=NULL, totp_at=NULL, totp_step=NULL, totp_rec=NULL WHERE id=?")->execute([$uid]); out(['ok' => 1]); }
  $rc = totpRecNew(); $db->prepare("UPDATE users SET totp_rec=? WHERE id=?")->execute([totpRecJson($rc), $uid]); out(['ok' => 1, 'codes' => $rc]);
 case 'me/totp/enable': // code = erster Code aus der App, höchstens TOTP_SETUP_S nach setup
  $pk = ['p:' . $uid => LOGIN_MAX_U]; loginGuard($pk);
  $s = $db->prepare("SELECT totp_secret,totp_new FROM users WHERE id=?"); $s->execute([$uid]); $u = $s->fetch(); $s->closeCursor();
  if ((string)($u['totp_secret'] ?? '') !== '') fail('Die Zwei-Faktor-Anmeldung ist schon eingeschaltet', 409);
  [$sec, $t0] = array_pad(explode('|', (string)($u['totp_new'] ?? '')), 2, 0);
  if ($sec === '' || (int)$t0 < $now - TOTP_SETUP_S) fail('Die Einrichtung ist abgelaufen, bitte neu beginnen', 409);
  if (!($st = totpMatch($sec, $in['code'] ?? ''))) { loginFail($pk); fail('Der Code ist falsch. Stimmt die Uhrzeit des Geräts?', 403); }
  loginClear('p:' . $uid); $rc = totpRecNew();
  $db->prepare("UPDATE users SET totp_secret=?, totp_new=NULL, totp_at=?, totp_step=?, totp_rec=? WHERE id=?")->execute([$sec, $now, $st, totpRecJson($rc), $uid]);
  out(['ok' => 1, 'codes' => $rc]);
 case 'me/testalarm': // persönlicher Testalarm (Issue #218): lvl crit|high|normal|low, nach 30 Sekunden an die Person selbst; '' = abbrechen
  $l = (string)($in['lvl'] ?? '');
  if ($l === '') { $db->prepare("UPDATE users SET test_alarm=NULL WHERE id=?")->execute([$uid]); out(['ok' => 1]); }
  if (!in_array($l, TEST_ALARM_LVL, true)) fail('Unbekannte Alarmstufe');
  $t = ['id' => random_int(1, 2000000000), 'lvl' => $l, 'at' => $now + 30];
  $db->prepare("UPDATE users SET test_alarm=? WHERE id=?")->execute([json_encode($t), $uid]);
  // Push nach der Antwort: warten, bis er fällig ist, und nur senden, wenn er inzwischen nicht abgebrochen oder ersetzt wurde
  after(function () use ($uid, $t) { set_time_limit(90); while (time() < $t['at']) sleep(1);
    $c = testAlarmOf($uid); if (!$c || $c['id'] !== $t['id']) return;
    pushTo([$uid], testAlarmMsg($t) + pushLvl($t['lvl'])); pushFlush(); });
  out(['ok' => 1, 'id' => $t['id'], 'at' => $t['at'], 'push' => pushOk() || fcmOk() ? 1 : 0]);
 case 'me/settings': // nur übergebene Werte ändern. exercise_mode: Übungen wie scharfe Einsätze kritisch alarmieren; coord_sys: '' = Standard der Verwaltung, none = ausblenden
  if (isset($in['exercise_mode'])) $db->prepare("UPDATE users SET exercise_mode=? WHERE id=?")->execute([empty($in['exercise_mode']) ? 0 : 1, $uid]);
  if (array_key_exists('phone', $in)) { if (!phoneCfg()['self']) fail('Die Telefonnummer pflegt die Verwaltung', 403); $db->prepare("UPDATE users SET phone=? WHERE id=?")->execute([phoneNorm($in['phone'] ?? ''), $uid]); } // Direktanruf (Issue #44), '' = entfernen
  if (isset($in['lang'])) { $l = (string)$in['lang']; if ($l !== '' && !langOk($l)) fail('Unbekannte Sprache'); $db->prepare("UPDATE users SET lang=?, lang_ui=COALESCE(?, lang_ui) WHERE id=?")->execute([$l === '' ? null : $l, $l === '' ? null : $l, $uid]); } // Mehrsprachigkeit (Issue #66): '' = automatisch
  if (isset($in['beacon'])) $db->prepare("UPDATE users SET beacon=? WHERE id=?")->execute([empty($in['beacon']) ? 0 : 1, $uid]); // Fahrzeuge ausserhalb von Einsätzen melden (Issue #177, freiwillig)
  if (isset($in['coord_sys'])) {
    $c = (string)$in['coord_sys']; if ($c !== '' && $c !== 'none' && !in_array($c, COORDS, true)) fail('Unbekanntes Koordinatensystem'); // none = Koordinaten ausblenden (nur persönlich)
    $db->prepare("UPDATE users SET coord_sys=? WHERE id=?")->execute([$c === '' ? null : $c, $uid]);
  }
  if (isset($in['speed_unit'])) { // Issue #259: '' = Standard der Verwaltung
    $c = (string)$in['speed_unit']; if ($c !== '' && !in_array($c, SPEEDS, true)) fail('Unbekannte Einheit');
    $db->prepare("UPDATE users SET speed_unit=? WHERE id=?")->execute([$c === '' ? null : $c, $uid]);
  }
  if (isset($in['ai_modes'])) { // AI-Assistent (Issue #111): {Funktion: Modus oder '' = höchster erlaubter}; nur bekannte Funktionen und Modi
    $v = []; foreach ((array)$in['ai_modes'] as $f => $m) if (isset(AI_FN[$f]) && is_string($m) && isset(AI_RANK[$m])) $v[$f] = $m;
    $db->prepare("UPDATE users SET ai_modes=? WHERE id=?")->execute([$v ? json_encode($v) : null, $uid]);
  }
  if (isset($in['place_view'])) { // Kategorien fester Standorte: Objekt {Kategorie-ID: 0|1} (ersetzt alles), leer = Standard der Verwaltung
    $v = placeView($in['place_view']); $db->prepare("UPDATE users SET place_view=? WHERE id=?")->execute([$v ? json_encode($v) : null, $uid]);
  }
  if (isset($in['hydro'])) { // persönliche Messstationen (Issue #125): Liste der Stations-IDs in der gewünschten Reihenfolge, höchstens HYDRO_MAX
    $l = hydroLocs(); $v = [];
    foreach ((array)$in['hydro'] as $x) { $x = (string)$x; if (!preg_match(HYDRO_ID, $x) || ($l && !isset($l[$x]))) fail('Unbekannte Messstation'); if (!in_array($x, $v, true)) $v[] = $x; }
    if (count($v) > HYDRO_MAX) fail('Höchstens ' . HYDRO_MAX . ' Messstationen');
    $db->prepare("UPDATE users SET hydro=? WHERE id=?")->execute([$v ? json_encode($v) : null, $uid]);
  }
  if (isset($in['wt_suit'])) $db->prepare("UPDATE users SET wt_suit=? WHERE id=?")->execute([wtSuitIn($in['wt_suit']), $uid]); // Wasserzeit (Feedback zu #241): persönlicher Kälteschutz, '' = Vorgabe der Organisation
  if (isset($in['nav_app'])) { // '' = Standard der Verwaltung
    $c = (string)$in['nav_app']; if ($c !== '' && !in_array($c, navApps(), true)) fail('Diese Navigations-App ist nicht verfügbar');
    $db->prepare("UPDATE users SET nav_app=? WHERE id=?")->execute([$c === '' ? null : $c, $uid]);
  }
  out(['ok' => true]);

 /* ---------- Verwaltung (je nach Recht der Benutzerrollen, Issue #63) ---------- */
 case 'users': need('users', 'ex_plan', 'groups', 'avail'); // Übungsleiter (nur ex_plan) nur Name und Benutzername (Auswahl von Übungsleitung und Aufgebotenen)
  if (!can('users')) { $an = can('groups') || can('avail') ? absNow() : []; out(array_map(fn($r) => ints($r, ['id', 'active']) + ['absent' => $an[(int)$r['id']] ?? null], $db->query("SELECT id,username,name,active FROM users WHERE COALESCE(purged,0)=0 ORDER BY active DESC, name")->fetchAll())); } // absent: laufende Abwesenheit (Issue #91), für die Zuteilung der Einsatzgruppen
  $ur = []; foreach ($db->query("SELECT user_id,urole_id FROM user_uroles")->fetchAll() as $x) $ur[(int)$x['user_id']][] = (int)$x['urole_id'];
  $ug = []; foreach ($db->query("SELECT m.user_id,m.group_id FROM inc_group_members m JOIN inc_groups g ON g.id=m.group_id WHERE g.active=1 ORDER BY g.pos, g.name")->fetchAll() as $x) $ug[(int)$x['user_id']][] = (int)$x['group_id']; // Einsatzgruppen (Issue #90)
  $an = absNow(); // laufende Abwesenheit (Issue #91)
  $used = usersUsed(); // deletable = nie angemeldet, in keinen Daten, nicht man selbst (Issue #63)
  out(array_map(fn($r) => ints($r, ['id', 'active', 'exercise_mode', 'must_change', 'last_login']) + ['uroles' => $ur[(int)$r['id']] ?? [], 'groups' => $ug[(int)$r['id']] ?? [], 'absent' => $an[(int)$r['id']] ?? null, 'totp' => (int)$r['totp'], 'editable' => ($e = userEditable((int)$r['id'])) ? 1 : 0, 'deletable' => $e && $r['last_login'] === null && !isset($used[(int)$r['id']]) && (int)$r['id'] !== $uid ? 1 : 0], $db->query("SELECT id,username,name,photo,phone,wt_suit,active,exercise_mode,must_change,last_login,CASE WHEN totp_secret IS NULL THEN 0 ELSE 1 END totp FROM users WHERE COALESCE(purged,0)=0 ORDER BY active DESC, name")->fetchAll())); // photo: Profilbild für die Benutzerliste (kleine Data-URL)
 case 'user/save': need('users'); // anlegen oder Name/Benutzerrollen ändern: uroles = Liste der Rollen-IDs (nicht übergeben = unverändert)
  $nm = trim($in['name'] ?? ''); $id = (int)($in['id'] ?? 0);
  if ($id) needUserEditable($id);
  $old = $id ? array_column(userRoles($id), 'id') : [];
  $new = isset($in['uroles']) ? array_values(array_unique(array_map('intval', (array)$in['uroles']))) : $old;
  foreach (array_merge(array_diff($new, $old), array_diff($old, $new)) as $rid) { // geänderte Rollen: nur mit eigenen Rechten
    $r = uroleRow($rid); if (!$r) fail('Unbekannte Benutzerrolle');
    if (!permsMine(rolePerms($r))) fail('Die Rolle «' . $r['name'] . '» hat Rechte, die du selbst nicht hast', 403);
    if ($id === $uid && $r['sys'] === 'admin' && !in_array($rid, $new, true)) fail('Die eigene Rolle Systemadministrator kann nicht entfernt werden');
  }
  if ($id) {
    if ($nm === '') fail('Name fehlt');
    $db->prepare("UPDATE users SET name=? WHERE id=?")->execute([$nm, $id]);
  } else {
    $un = trim($in['username'] ?? ''); if ($un === '') fail('Benutzername ist Pflicht');
    pwCheck($in['password'] ?? '', $un);
    try { $db->prepare("INSERT INTO users(username,name,pass_hash,must_change) VALUES(?,?,?,1)")->execute([$un, $nm ?: $un, password_hash($in['password'], PASSWORD_DEFAULT)]); }
    catch (PDOException $e) { fail('Benutzername existiert bereits'); }
    $id = (int)$db->lastInsertId();
  }
  if (array_key_exists('phone', $in)) $db->prepare("UPDATE users SET phone=? WHERE id=?")->execute([phoneNorm($in['phone'] ?? ''), $id]); // Direktanruf (Issue #44), fehlt = unverändert
  if (array_key_exists('wt_suit', $in)) $db->prepare("UPDATE users SET wt_suit=? WHERE id=?")->execute([wtSuitIn($in['wt_suit'] ?? ''), $id]); // Wasserzeit: Kälteschutz der Person, '' = Vorgabe, fehlt = unverändert
  if ($new !== $old || !isset($in['id'])) {
    $db->beginTransaction();
    $db->prepare("DELETE FROM user_uroles WHERE user_id=?")->execute([$id]);
    $s = $db->prepare("INSERT INTO user_uroles(user_id,urole_id) VALUES(?,?)"); foreach ($new as $rid) $s->execute([$id, $rid]);
    if (!adminCount()) { $db->rollBack(); fail('Mindestens eine aktive Person muss die Rolle Systemadministrator behalten'); }
    $db->commit();
  }
  out(['ok' => true, 'id' => $id]);
 case 'pw/cfg': need('users'); out(['pw' => pwCfg(), 'def' => PW_DEFAULT, 'num' => PW_NUM, 'words_max' => PW_WORDS_MAX, 'totp' => totpCfg(), 'totp_n' => (int)$db->query("SELECT COUNT(*) FROM users WHERE active=1 AND totp_secret IS NOT NULL AND COALESCE(purged,0)=0")->fetchColumn()]); // totp: Zwei-Faktor-Anmeldung (Issue #284), totp_n = aktive Personen mit 2FA // Passwortregeln (Issue #268), gespeichert über settings/save mit pw_rules
 case 'user/password': need('users'); // zurücksetzen: Person wird abgemeldet und muss bei der nächsten Anmeldung ein eigenes Passwort setzen
  $id = (int)($in['id'] ?? 0);
  if ($id === $uid) fail('Das eigene Passwort bitte über «Passwort ändern» setzen');
  needUserEditable($id);
  $s = $db->prepare("SELECT username FROM users WHERE id=?"); $s->execute([$id]); pwCheck($in['password'] ?? '', (string)$s->fetchColumn());
  $s = $db->prepare("UPDATE users SET pass_hash=?, must_change=1, pw_weak=0, token=NULL WHERE id=?"); $s->execute([password_hash($in['password'], PASSWORD_DEFAULT), $id]);
  $db->prepare("DELETE FROM push_subs WHERE user_id=?")->execute([$id]); // abgemeldet: Geräte erhalten keine Push-Nachrichten mehr
  foreach (['sessions', 'push_native'] as $t) $db->prepare("DELETE FROM $t WHERE user_id=?")->execute([$id]); // auch die Apps abmelden (Issue #108)
  if (!$s->rowCount()) fail('Benutzer nicht gefunden', 404);
  out(['ok' => true]);
 case 'user/totp/reset': need('users'); // id; schaltet die Zwei-Faktor-Anmeldung einer Person aus (z. B. Telefon verloren), die Person meldet sich danach nur mit dem Passwort an
  $id = (int)($in['id'] ?? 0); if ($id === $uid) fail('Die eigene Zwei-Faktor-Anmeldung bitte im Profil ausschalten');
  needUserEditable($id);
  $s = $db->prepare("UPDATE users SET totp_secret=NULL, totp_new=NULL, totp_at=NULL, totp_step=NULL, totp_rec=NULL WHERE id=? AND totp_secret IS NOT NULL"); $s->execute([$id]);
  if (!$s->rowCount()) fail('Diese Person hat keine Zwei-Faktor-Anmeldung eingeschaltet', 409);
  out(['ok' => 1]);
 case 'user/delete': need('users'); // nur Personen, die sich nie angemeldet haben und in keinen Daten vorkommen; sonst deaktivieren
  $id = (int)($in['id'] ?? 0);
  if ($id === $uid) fail('Das eigene Konto kann nicht gelöscht werden');
  needUserEditable($id);
  $s = $db->prepare("SELECT last_login FROM users WHERE id=?"); $s->execute([$id]); $u = $s->fetch(); $s->closeCursor();
  if (!$u) fail('Benutzer nicht gefunden', 404);
  if ($u['last_login'] !== null || isset(usersUsed()[$id])) fail('Diese Person hat sich schon angemeldet oder kommt in Einsatzdaten vor; bitte deaktivieren');
  $db->beginTransaction();
  foreach (['user_uroles', 'push_subs', 'inc_group_members', 'absences', 'avail_rules', 'sessions', 'push_native', 'user_skills', 'ex_signups', 'fb_ans', 'doc_user', 'doc_ack_due', 'doc_view'] as $t) $db->prepare("DELETE FROM $t WHERE user_id=?")->execute([$id]); docSugUser($id);
  $db->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
  foreach ($db->query("SELECT id,leads,invite FROM ex_plans")->fetchAll() as $p) { // aus Übungsleitung und Aufgebot vorbereiteter Übungen entfernen
    $fx = fn($j) => $j === null ? null : json_encode(array_values(array_filter((array)json_decode($j, true), fn($x) => (int)$x !== $id)));
    if ($fx($p['leads']) !== $p['leads'] || $fx($p['invite']) !== $p['invite']) $db->prepare("UPDATE ex_plans SET leads=?, invite=? WHERE id=?")->execute([$fx($p['leads']), $fx($p['invite']), $p['id']]);
  }
  if (!adminCount()) { $db->rollBack(); fail('Mindestens eine aktive Person muss die Rolle Systemadministrator behalten'); }
  $db->commit();
  out(['ok' => true]);
 case 'user/active': need('users'); // Benutzer entfernen (deaktivieren) oder reaktivieren, Einsatzdaten bleiben erhalten
  $id = (int)($in['id'] ?? 0); $a = empty($in['active']) ? 0 : 1;
  if ($id === $uid) fail('Das eigene Konto kann nicht deaktiviert werden');
  needUserEditable($id);
  $s = $db->prepare("SELECT name FROM users WHERE id=?"); $s->execute([$id]); $u = $s->fetch();
  if (!$u) fail('Benutzer nicht gefunden', 404);
  $db->prepare("UPDATE users SET active=?" . ($a ? '' : ', token=NULL') . " WHERE id=?")->execute([$a, $id]);
  if (!$a) foreach (['push_subs', 'sessions', 'push_native'] as $t) $db->prepare("DELETE FROM $t WHERE user_id=?")->execute([$id]); // keine Push-Nachrichten mehr an deaktivierte Personen, Apps abgemeldet (Issue #108)
  if (!$a) foreach (runningIncidents() as $inc) { // aus laufenden Einsätzen austragen (Issue #167: alle)
    $p = part($inc['id'], $id);
    if ($p && $p['left_at'] === null && $p['mode'] !== 'declined') {
      $db->prepare("UPDATE participants SET left_at=?, role_id=NULL WHERE incident_id=? AND user_id=?")->execute([$now, $inc['id'], $id]);
      logev($inc['id'], $uid, 'kick', 'hat ' . $u['name'] . ' aus dem Einsatz entfernt (Konto deaktiviert)');
      wtClose($inc['id'], $p['id']); // Wasserzeit (Issue #241)
    }
    voiceKick($inc['id'], 'u' . $id); // Live-Konferenz (Issue #113)
  }
  out(['ok' => true]);
 case 'purge/info': // Issue #211: Folgen des endgültigen Löschens (Rückfrage); what = Art aus PURGE_KINDS, id
  [$nm, $why] = purgeInfo((string)($in['what'] ?? ''), (int)($in['id'] ?? 0)); out(['name' => $nm, 'label' => PURGE_KINDS[$in['what']][0], 'why' => $why]);
 case 'purge': // Issue #211: endgültig löschen (Recht purge plus Recht des Bereichs), nicht umkehrbar
  $k = (string)($in['what'] ?? ''); $id = (int)($in['id'] ?? 0); [$nm] = purgeInfo($k, $id); purgeDo($k, $id, $nm); out(['ok' => true]);
 case 'me/photo': // kleines Bild als Data-URL (Client verkleinert auf ca. 96px)
  $ph = $in['photo'] ?? null; if ($ph === '') $ph = null; // leer = entfernen
  if ($ph !== null && (!is_string($ph) || strlen($ph) > 200000)) fail('Bild zu gross');
  if ($ph !== null && !photoOk($ph)) fail('Ungültiges Bild'); // nur Data-URL eines Bildes (Issue #267: sonst XSS in der Einsatz-App)
  $db->prepare("UPDATE users SET photo=? WHERE id=?")->execute([$ph, $uid]);
  out(['ok' => true]);
 /* ---------- Benutzerrollen (Issue #63) ---------- */
 case 'uroles': need('users', 'uroles'); // alle Rollen mit Rechten und Anzahl Personen, dazu die Liste der Rechte (PERMS)
  $n = []; foreach ($db->query("SELECT x.urole_id,COUNT(*) c FROM user_uroles x JOIN users u ON u.id=x.user_id WHERE u.active=1 GROUP BY x.urole_id")->fetchAll() as $x) $n[(int)$x['urole_id']] = (int)$x['c'];
  out(['roles' => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'sys' => $r['sys'], 'def' => (int)$r['def'], 'perms' => rolePerms($r), 'users' => $n[(int)$r['id']] ?? 0, 'grp_ids' => $r['grp_ids'] === null ? null : idsIn(json_decode($r['grp_ids'], true))],
    $db->query("SELECT * FROM uroles ORDER BY sys IS NULL, name")->fetchAll()), 'perms' => array_map(fn($k, $v) => ['k' => $k, 'group' => $v[0], 'name' => $v[1], 'hint' => $v[2]], array_keys(permsAll()), permsAll())]);
 case 'urole/save': need('uroles'); // anlegen oder ändern: id, name, perms (Liste), def (bei neuen Benutzern vorausgewählt); nur eigene Rechte
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $ps = array_values(array_unique(array_filter((array)($in['perms'] ?? []), 'is_string'))); foreach ($ps as $p) if (!isset(permsAll()[$p])) fail('Unbekanntes Recht');
  $id = (int)($in['id'] ?? 0); $old = $id ? uroleRow($id) : null; if ($id && !$old) fail('Benutzerrolle nicht gefunden', 404);
  if ($old && $old['sys'] === 'admin') fail('Die Rolle Systemadministrator hat immer alle Rechte und kann nicht geändert werden');
  if (!permsMine(array_merge($ps, $old ? rolePerms($old) : []))) fail('Du kannst nur Rechte vergeben oder entziehen, die du selbst hast', 403);
  $s = $db->prepare("SELECT COUNT(*) c FROM uroles WHERE name=? AND id<>?"); $s->execute([$nm, $id]); if ($s->fetch()['c']) fail('Eine Benutzerrolle mit diesem Namen gibt es schon');
  $df = empty($in['def']) ? 0 : 1;
  // grp_ids (Issue #90): Einsatzgruppen, die die Rolle beim Starten aufbieten darf (null = alle); erweitern nur, wer selbst alle aufbieten darf
  $gi = array_key_exists('grp_ids', $in) ? ($in['grp_ids'] === null ? null : json_encode(idsIn($in['grp_ids']))) : ($old['grp_ids'] ?? null);
  if ($gi !== ($old['grp_ids'] ?? null) && (startGroups(0) !== null || startGroups(1) !== null)) fail('Die Einschränkung der Einsatzgruppen darf nur ändern, wer selbst alle Gruppen aufbieten darf', 403);
  if ($id) $db->prepare("UPDATE uroles SET name=?,perms=?,def=?,grp_ids=? WHERE id=?")->execute([$nm, json_encode($ps), $df, $gi, $id]);
  else { $db->prepare("INSERT INTO uroles(name,perms,def,grp_ids) VALUES(?,?,?,?)")->execute([$nm, json_encode($ps), $df, $gi]); $id = (int)$db->lastInsertId(); }
  out(['ok' => true, 'id' => $id]);
 case 'urole/remove': need('uroles'); // entfernen, die Personen verlieren die Rechte dieser Rolle
  $r = uroleRow($in['id'] ?? 0); if (!$r) fail('Benutzerrolle nicht gefunden', 404);
  if ($r['sys'] === 'admin') fail('Die Rolle Systemadministrator kann nicht entfernt werden');
  if (!permsMine(rolePerms($r))) fail('Die Rolle hat Rechte, die du selbst nicht hast', 403);
  $db->prepare("DELETE FROM user_uroles WHERE urole_id=?")->execute([(int)$r['id']]); $db->prepare("DELETE FROM uroles WHERE id=?")->execute([(int)$r['id']]);
  out(['ok' => true]);
 /* ---------- Einsatzgruppen und Einsatztypen (Issue #90) ---------- */
 case 'groups': need('groups', 'ex_plan', 'users', 'uroles'); // alle Gruppen (auch deaktivierte) mit Mitgliedern
  $m = []; foreach ($db->query("SELECT group_id,user_id FROM inc_group_members")->fetchAll() as $x) $m[(int)$x['group_id']][] = (int)$x['user_id'];
  out(array_map(fn($g) => $g + ['members' => $m[$g['id']] ?? []], grpRows()));
 case 'groups/names': // alle Angemeldeten: aktive Gruppen mit «Farbe beim Namen» und ihre Mitglieder, für die Farbpunkte bei Namen in der Verwaltung (Issue #105)
  $g = array_values(array_filter(grpRows(true), fn($g) => $g['show_name'])); $m = [];
  if ($g) { $ids = array_column($g, 'id'); $s = $db->prepare("SELECT user_id,group_id FROM inc_group_members WHERE group_id IN (" . qm($ids) . ")"); $s->execute($ids); foreach ($s->fetchAll() as $x) $m[(int)$x['user_id']][] = (int)$x['group_id']; }
  out(['groups' => array_map(fn($x) => ['id' => $x['id'], 'name' => $x['name'], 'color' => $x['color']], $g), 'members' => (object)$m]);
 case 'group/save': need('groups'); // anlegen oder ändern: id, name, color, active, members (Liste der User-IDs, nicht übergeben = unverändert)
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $col = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['color'] ?? '')) ? $in['color'] : '#2563eb';
  $id = (int)($in['id'] ?? 0); $ac = array_key_exists('active', $in) ? (empty($in['active']) ? 0 : 1) : 1; $sn = array_key_exists('show_name', $in) ? (empty($in['show_name']) ? 0 : 1) : null; // show_name: Farbe beim Namen in der Verwaltung (Issue #105), fehlt = unverändert bzw. an
  $s = $db->prepare("SELECT COUNT(*) c FROM inc_groups WHERE name=? AND id<>?"); $s->execute([$nm, $id]); if ($s->fetch()['c']) fail('Eine Einsatzgruppe mit diesem Namen gibt es schon');
  $db->beginTransaction();
  if ($id) { $s = $db->prepare("SELECT id FROM inc_groups WHERE id=?"); $s->execute([$id]); if (!$s->fetch()) { $db->rollBack(); fail('Einsatzgruppe nicht gefunden', 404); }
    $db->prepare("UPDATE inc_groups SET name=?,color=?,active=?,show_name=COALESCE(?,show_name) WHERE id=?")->execute([$nm, $col, $ac, $sn, $id]); }
  else { $db->prepare("INSERT INTO inc_groups(name,color,active,show_name,pos) VALUES(?,?,?,?,?)")->execute([$nm, $col, $ac, $sn ?? 1, (int)$db->query("SELECT COALESCE(MAX(pos),0)+1 m FROM inc_groups")->fetch()['m']]); $id = (int)$db->lastInsertId(); }
  if (array_key_exists('members', $in)) { $mb = idsIn($in['members']);
    if ($mb) { $s = $db->prepare("SELECT COUNT(*) c FROM users WHERE id IN (" . qm($mb) . ")"); $s->execute($mb); if ((int)$s->fetch()['c'] !== count($mb)) { $db->rollBack(); fail('Unbekannte Person'); } }
    $db->prepare("DELETE FROM inc_group_members WHERE group_id=?")->execute([$id]);
    $st = $db->prepare("INSERT INTO inc_group_members(group_id,user_id) VALUES(?,?)"); foreach ($mb as $u) $st->execute([$id, $u]); }
  $db->commit();
  out(['ok' => true, 'id' => $id]);
 case 'group/delete': need('groups'); // endgültig löschen (Issue #90): Mitglieder, Vorauswahl der Einsatztypen, Aufgebot vorbereiteter Übungen und Einschränkungen der Benutzerrollen verlieren die Gruppe;
  // Einsätze behalten den Namen (inv_groups.gn), ihr Aufgebot ist ohnehin beim Start aufgelöst
  $id = (int)($in['id'] ?? 0); $s = $db->prepare("SELECT name FROM inc_groups WHERE id=?"); $s->execute([$id]); $g = $s->fetch(); if (!$g) fail('Einsatzgruppe nicht gefunden', 404);
  $db->beginTransaction();
  $drop = function ($tbl, $col, $null) use ($db, $id) { foreach ($db->query("SELECT id,$col FROM $tbl WHERE $col IS NOT NULL")->fetchAll() as $x) { $v = json_decode($x[$col], true); if (!is_array($v) || !in_array($id, array_map('intval', $v), true)) continue;
    $db->prepare("UPDATE $tbl SET $col=? WHERE id=?")->execute([json_encode(array_values(array_diff(idsIn($v), [$id]))), $x['id']]); } };
  $drop('inc_kinds', 'grp_off', 0); $drop('inc_kinds', 'grp_def', 0); $drop('ex_plans', 'grp_ids', 0); $drop('ex_plans', 'su_grp', 1); $drop('uroles', 'grp_ids', 1); $drop('skills', 'grp', 1); $drop('skills', 'req_grp', 1);
  foreach ($db->query("SELECT id,inv_groups FROM incidents WHERE inv_groups IS NOT NULL")->fetchAll() as $x) { $v = json_decode($x['inv_groups'], true); if (!in_array($id, idsIn($v['g'] ?? []), true)) continue;
    $v['gn'] = (array)($v['gn'] ?? []); $v['gn'][$id] = $g['name']; $db->prepare("UPDATE incidents SET inv_groups=? WHERE id=?")->execute([json_encode($v), $x['id']]); }
  $db->prepare("DELETE FROM inc_group_members WHERE group_id=?")->execute([$id]); $db->prepare("DELETE FROM inc_groups WHERE id=?")->execute([$id]);
  $db->commit(); out(['ok' => true]);
 case 'group/order': need('groups'); // ids = Reihenfolge
  $st = $db->prepare("UPDATE inc_groups SET pos=? WHERE id=?"); foreach (idsIn($in['ids'] ?? []) as $i => $g) $st->execute([$i + 1, $g]); out(['ok' => true]);
 case 'kinds': need('cfg_inc'); // Einsatztypen (Issue #90), auch deaktivierte, ohne gelöschte; dazu Alarmstufen und Einsatzgruppen fürs Formular
  $uc = []; foreach ($db->query("SELECT kind_id,COUNT(*) c FROM incidents GROUP BY kind_id")->fetchAll() as $x) $uc[(int)$x['kind_id']] = (int)$x['c'];
  out(['kinds' => array_values(array_map(fn($k) => array_merge($k, ['used' => $uc[$k['id']] ?? 0, 'msg_lvl' => kindLvl($k, 'msg'), 'end_lvl' => kindLvl($k, 'end')]), array_filter(kinds(), fn($k) => !$k['deleted']))), 'levels' => array_map(fn($k, $v) => ['k' => $k, 'name' => $v[0], 'hint' => $v[1]], array_keys(ALARM_LEVELS), ALARM_LEVELS), 'groups' => grpRows(),
   'sounds' => array_map(fn($k, $v) => ['k' => $k, 'name' => $v[0], 'group' => $v[1]], array_keys(ALARM_SOUNDS), ALARM_SOUNDS), 'snd_groups' => SND_GROUPS, 'snd_default' => sndDefault()]);
 case 'kind/save': need('cfg_inc'); // anlegen oder ändern: id, name, color, alarm, mode_up, msg_lvl, end_lvl (Issue #168), persons, open_all, plans, rec (Vorauswahl «Aufzeichnen», Issue #136), snd (Ton kritischer Alarme, Issue #171, '' = Vorgabe der Organisation snd_default (Issue #223), system = Ton des Systems, fehlt = unverändert bzw. von der Vorlage), grp_off, grp_def, active, sec (Sekundäreinsatz ohne Alarm, Issue #164, fehlt = unverändert bzw. von der Vorlage); neu zusätzlich copy_from (Funktionen, Vorauswahl, Fristen und Startrecht der Rollen übernehmen)
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $col = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['color'] ?? '')) ? $in['color'] : '#2563eb'; if (!isset(ALARM_LEVELS[$in['alarm'] ?? ''])) fail('Unbekannte Alarmstufe');
  $lvIn = fn($t) => array_key_exists($t, $in) ? (isset(ALARM_LEVELS[$in[$t] ?? '']) ? $in[$t] : fail('Unbekannte Stufe')) : null; $ml = $lvIn('msg_lvl'); $el = $lvIn('end_lvl'); // Issue #168, fehlt = unverändert bzw. von der Vorlage
  $goff = idsIn($in['grp_off'] ?? []); $gdef = array_values(array_diff(idsIn($in['grp_def'] ?? []), $goff));
  foreach (array_merge($goff, $gdef) as $g) { $s = $db->prepare("SELECT id FROM inc_groups WHERE id=?"); $s->execute([$g]); if (!$s->fetch()) fail('Unbekannte Einsatzgruppe'); }
  $id = (int)($in['id'] ?? 0); $ac = array_key_exists('active', $in) ? (empty($in['active']) ? 0 : 1) : 1;
  if ($id && !isset(kinds()[$id])) fail('Einsatztyp nicht gefunden', 404);
  if (!$ac && !array_filter(kindsActive(), fn($k) => $k['id'] !== $id)) fail('Mindestens ein Einsatztyp muss aktiv bleiben');
  if ($id && !$ac && array_filter(runningIncidents(), fn($r) => (int)$r['kind_id'] === $id)) fail('Es läuft gerade ein Einsatz dieses Typs');
  $s = $db->prepare("SELECT COUNT(*) c FROM inc_kinds WHERE name=? AND id<>? AND deleted=0"); $s->execute([$nm, $id]); if ($s->fetch()['c']) fail('Einen Einsatztyp mit diesem Namen gibt es schon');
  $vals = [$nm, $col, $in['alarm'], empty($in['mode_up']) ? 0 : 1, empty($in['persons']) ? 0 : 1, empty($in['open_all']) ? 0 : 1, empty($in['plans']) ? 0 : 1, json_encode($goff), json_encode($gdef), $ac];
  $rec = array_key_exists('rec', $in) ? (empty($in['rec']) ? 0 : 1) : null; // fehlt = unverändert bzw. von der Vorlage
  // Sekundäreinsatz (Issue #164): fehlt = unverändert bzw. von der Vorlage; ein Sekundäreinsatz startet immer ohne Alarm
  $sec = array_key_exists('sec', $in) ? secIn($in['sec']) : null; $sec0 = $sec ?? ($id ? (kinds()[$id]['sec'] ?? 0) : (kinds()[(int)($in['copy_from'] ?? 0)]['sec'] ?? 0));
  $ref = array_key_exists('ref', $in) ? max(0, min(2, (int)$in['ref'])) : null; // Bezug auf einen früheren Einsatz (0 kein, 1 optional, 2 Pflicht), fehlt = unverändert
  if ($sec0 === 1) { $vals[2] = 'none'; $vals[3] = 0; }
  $snd = array_key_exists('snd', $in) ? (string)$in['snd'] : false; if ($snd !== false && $snd !== '' && $snd !== 'system' && !isset(ALARM_SOUNDS[$snd])) fail('Unbekannter Ton'); // '' = Vorgabe der Organisation (Issue #223), system = Ton des Systems
  if ($id) { $db->prepare("UPDATE inc_kinds SET name=?,color=?,alarm=?,mode_up=?,persons=?,open_all=?,plans=?,grp_off=?,grp_def=?,active=? WHERE id=?")->execute(array_merge($vals, [$id]));
    if ($rec !== null) $db->prepare("UPDATE inc_kinds SET rec=? WHERE id=?")->execute([$rec, $id]);
    if ($sec !== null) $db->prepare("UPDATE inc_kinds SET sec=? WHERE id=?")->execute([$sec, $id]);
    if ($ref !== null) $db->prepare("UPDATE inc_kinds SET ref=? WHERE id=?")->execute([$ref, $id]);
    if ($snd !== false) $db->prepare("UPDATE inc_kinds SET snd=? WHERE id=?")->execute([$snd === '' ? null : $snd, $id]);
    foreach (['msg_lvl' => $ml, 'end_lvl' => $el] as $c => $v) if ($v !== null) $db->prepare("UPDATE inc_kinds SET $c=? WHERE id=?")->execute([$v, $id]); }
  else { $from = kinds()[(int)($in['copy_from'] ?? 0)] ?? null; if (!$from || $from['deleted']) fail('Bitte wählen, von welchem Einsatztyp die Einstellungen übernommen werden');
    $db->beginTransaction();
    $db->prepare("INSERT INTO inc_kinds(name,color,alarm,mode_up,persons,open_all,plans,grp_off,grp_def,active,pos,perm,rec,air,feat_off,msg_lvl,end_lvl) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute(array_merge($vals, [(int)$db->query("SELECT COALESCE(MAX(pos),0)+1 m FROM inc_kinds")->fetch()['m'], '', $rec ?? $from['rec'], $from['air'], json_encode($from['feat_off']), $ml ?? $from['msg_lvl'], $el ?? $from['end_lvl']])); $id = (int)$db->lastInsertId();
    $db->prepare("UPDATE inc_kinds SET perm=?, snd=?, map_off=?, map_def=?, sec=?, ref=? WHERE id=?")->execute(['start_' . $id, $snd === false ? ($from['snd_own'] ?? null) : ($snd === '' ? null : $snd), json_encode($from['map_off']), $from['map_def'], $sec0, $ref ?? ($from['sec'] ? $from['ref'] : 1), $id]);
 // Kartenanbieter (Issue #106) mit übernehmen
    // Fristen der Anonymisierung übernehmen, damit Personendaten eines neuen Typs nicht unbemerkt nie anonymisiert werden
    $ac0 = anonCfg(); foreach ($ac0 as $st0 => &$x0) $x0['days'][$id] = $x0['days'][$from['id']] ?? null; unset($x0); setSetting('anon_cfg', json_encode($ac0));
    $vc0 = json_decode((string)setting('voice', ''), true); if (is_array($vc0) && is_array($vc0['kinds'][$from['id']] ?? null)) { $vc0['kinds'][$id] = $vc0['kinds'][$from['id']]; setSetting('voice', json_encode($vc0, JSON_UNESCAPED_UNICODE)); } // Funk (Issue #113): Kanäle, Konferenz, Aufbewahrung wie die Vorlage
    // Startrecht: Rollen, die den Vorlagen-Typ starten dürfen, dürfen auch den neuen; nur wenn man das Recht selbst hat (Schutz vor Ausweitung wie permsMine)
    if (can($from['perm'])) foreach ($db->query("SELECT id,perms FROM uroles WHERE sys IS NULL OR sys<>'admin'")->fetchAll() as $r) { $ps = json_decode($r['perms'] ?? '[]', true) ?: []; if (in_array($from['perm'], $ps, true)) { $ps[] = 'start_' . $id; $db->prepare("UPDATE uroles SET perms=? WHERE id=?")->execute([json_encode($ps), $r['id']]); } }
    $db->commit(); }
  out(['ok' => true, 'id' => $id]);
 case 'kind/delete': need('cfg_inc'); // löschen (Issue #90): die Zeile bleibt als gelöscht, bisherige Einsätze behalten Name, Farbe, Funktionen und Fristen; vorbereitete Übungen wechseln beim Start auf einen anderen Typ
  $id = (int)($in['id'] ?? 0); $k = kinds()[$id] ?? null; if (!$k || $k['deleted']) fail('Einsatztyp nicht gefunden', 404);
  if (!array_filter(kindsActive(), fn($x) => $x['id'] !== $id)) fail('Mindestens ein Einsatztyp muss aktiv bleiben');
  if (array_filter(runningIncidents(), fn($r) => (int)$r['kind_id'] === $id)) fail('Es läuft gerade ein Einsatz dieses Typs');
  $db->prepare("UPDATE inc_kinds SET deleted=1, active=0 WHERE id=?")->execute([$id]);
  out(['ok' => true]);
 case 'kind/order': need('cfg_inc');
  $st = $db->prepare("UPDATE inc_kinds SET pos=? WHERE id=?"); foreach (idsIn($in['ids'] ?? []) as $i => $t) $st->execute([$i + 1, $t]); out(['ok' => true]);
 case 'role/save': need('cfg_inc');
  $in['color'] = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['color'] ?? '')) ? strtolower($in['color']) : '#888888'; // nur #rrggbb (Issue #267: Farbe steht im Marker als style)
  if (!empty($in['id'])) { $db->prepare("UPDATE roles SET name=?,color=?,is_lead=?,is_post=?,active=?,can_message=? WHERE id=?")->execute([$in['name'], $in['color'], (int)$in['is_lead'], (int)($in['is_post'] ?? 0), (int)($in['active'] ?? 1), (int)($in['can_message'] ?? 1), $in['id']]);
    if (isset($in['can_voice'])) $db->prepare("UPDATE roles SET can_voice=? WHERE id=?")->execute([(int)$in['can_voice'] ? 1 : 0, $in['id']]); // Sprechrecht im Funk (Issue #113), fehlt = unverändert
    if (isset($in['sec'])) $db->prepare("UPDATE roles SET sec=? WHERE id=?")->execute([secIn($in['sec']), $in['id']]); } // Kategorie (Issue #164), fehlt = unverändert
  else $db->prepare("INSERT INTO roles(name,color,is_lead,can_message,can_voice,is_post,sec) VALUES(?,?,?,?,?,?,?)")->execute([$in['name'], $in['color'] ?: '#888888', (int)($in['is_lead'] ?? 0), (int)($in['can_message'] ?? 1), (int)($in['can_voice'] ?? 1), (int)($in['is_post'] ?? 0), secIn($in['sec'] ?? 0)]);
  out(['ok' => true]);
 case 'settings': need('cfg_inc', 'cfg_func', 'cfg_map', 'cfg_my'); out(['lang' => langDefault(), 'langs' => LANGS, 'my_runs' => myRuns(), 'my_runs_opts' => MY_RUNS, 'my_btns' => myBtns(), 'my_btns_opts' => MY_BTNS, 'msg_no_role' => (int)setting('msg_no_role', '1'), 'msg_read_all' => (int)setting('msg_read_all', '0'), 'coord_sys' => setting('coord_sys', 'lv95'), 'speed_unit' => speedDefault(), 'rd_speeds' => rdSpeeds(), 'place_near_km' => placeNearKm(), 'kinds' => array_values(array_map(fn($k) => ['id' => $k['id'], 'name' => $k['name'], 'color' => $k['color'], 'rec' => $k['rec'], 'air' => $k['air'], 'plans' => $k['plans'], 'map_off' => $k['map_off'], 'map_def' => $k['map_def']], kindsActive())), 'nav_apps' => array_map(fn($k) => ['k' => $k, 'name' => NAV_APPS[$k], 'on' => in_array($k, navApps(), true)], array_keys(NAV_APPS)), 'nav_default' => navDefault(), 'phone' => phoneCfg(), 'phone_who' => PHONE_WHO, 'sos' => sosCfg(), 'sos_to' => SOS_TO, 'features' => array_map(fn($k) => ['k' => $k, 'name' => FEATURES[$k]], array_keys(FEATURES)), 'feat_on' => (object)featuresAll(), 'overpass_ttl' => (int)setting('overpass_ttl', '120'), 'overpass_urls' => overpassUrls(), 'overpass_default' => OVERPASS, 'overpass_on' => (int)setting('overpass_on', '1'), 'overpass_off' => overpassOff(),
   'maps' => mapsCfg(), 'map_default' => MAP_DEFAULT, 'map_own' => mapOwn(), 'map_sources' => array_map(fn($k) => mapPub($k) + array_intersect_key(MAP_SOURCES[$k], array_flip(['site', 'terms', 'lic', 'area', 'note', 'def'])), array_keys(MAP_SOURCES)), // Kartenanbieter (Issue #106)
   'air' => airCfg(), 'air_default' => AIR_DEFAULT + array_map(fn($x) => $x[0], AIR_NUM), 'air_num' => AIR_NUM, 'air_filters' => AIR_FILTERS, 'air_app' => AIR_APP, 'air_sources' => array_map(fn($s) => ['name' => $s['name'], 'site' => $s['site'], 'note' => $s['note']], AIR_SOURCES),
   'air_status' => json_decode((string)@file_get_contents(__DIR__ . '/data/air/status.json'), true) ?: (object)[], // Helikopter (Issue #73)
   'hydro' => hydroCfg(), 'hydro_num' => HYDRO_NUM, 'hydro_sources' => HYDRO_SOURCES, 'flow' => flowCfg(), 'flow_num' => FLOW_NUM, // Pegel & Abfluss (Issue #125)
   'sym' => symCfg(), 'sym_sets' => array_map(fn($x) => ['name' => $x[0], 'note' => $x[1]], SYM_SETS), 'sym_all' => array_map('symPub', array_keys(SYMBOLS))] // Einsatzsymbole (Issue #146)
   + (can('cfg_map') ? ['postgis' => pgCfg() + ['pass_set' => setting('postgis_pass', '') !== '' ? 1 : 0, 'ext' => extension_loaded('pdo_pgsql') ? 1 : 0, 'ready' => pgReady() ? 1 : 0], 'postgis_ssl' => PG_SSL, 'postgis_default' => PG_DEFAULT,
     'pgapi' => pgaCfg() + ['key_set' => setting('pgapi_key', '') !== '' ? 1 : 0, 'curl' => function_exists('curl_init') ? 1 : 0, 'ready' => pgaReady() ? 1 : 0], 'pgapi_default' => PGA_DEFAULT, // PostGIS-API, ohne Key
     'water_order' => waterOrder(), 'water_src' => WATER_SRC, 'water_ready' => waterReady()] : [])); // Reihenfolge der Quellen fürs Gewässernetz // PostGIS (Issue #131), ohne Passwort
 /* ---------- Technisches Applikationslog (Issue #139) ---------- */
 /* Datenschutzauszug (Issue #199): Daten liefert der Server, PDF und ZIP entstehen im Browser; jeder Abruf eines Auszugs steht im Verlauf */
 case 'dsar/cfg': need('dsar', 'dsar_org'); $h = json_decode((string)setting('dsar_hist', ''), true);
  out(['people' => can('dsar') ? array_map(fn($r) => ints($r, ['id', 'active']), $db->query("SELECT id,name,username,active FROM users WHERE COALESCE(purged,0)=0 ORDER BY active DESC, name")->fetchAll()) : [],
    'hist' => is_array($h) ? $h : [], 'user' => can('dsar') ? 1 : 0, 'org' => can('dsar_org') ? 1 : 0]);
 case 'dsar/user': need('dsar'); $id = (int)($in['id'] ?? 0); $d = dsarUser($id);
  $f = in_array($in['fmt'] ?? '', ['pdf', 'zip'], true) ? $in['fmt'] : 'pdf'; dsarHist('user', $id, $f);
  out(['meta' => dsarMeta(), 'name' => $d['user']['name'], 'data' => $d]);
 case 'dsar/org': need('dsar_org'); $tb = [];
  foreach (DSAR_TABLES as $t => [$l]) { try { $n = (int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn(); } catch (Throwable $e) { $n = null; } $tb[] = ['t' => $t, 'label' => $l, 'n' => $n]; }
  $f = in_array($in['fmt'] ?? '', ['pdf', 'zip'], true) ? $in['fmt'] : 'pdf'; dsarHist('org', null, $f . (!empty($in['voice']) ? '+voice' : '') . (!empty($in['arch']) ? '+arch' : ''));
  out(['meta' => dsarMeta(), 'tables' => $tb, 'hidden' => DSAR_HIDE, 'secret' => DSAR_SECRET, 'skipped' => ['ai_cache' => 'Zwischenspeicher der AI-Antworten', 'veh_cand' => 'Zwischenstand des automatischen Fahrzeugverbunds', 'aar_arch_part' => 'gesicherte PDFs, als eigene Dateien', 'fed_nonce' => 'Einmalwerte signierter Anfragen der Partner (nur Minuten gültig)'],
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
 case 'applog': need('applog'); // neueste zuerst; lvl = mindestens diese Stufe (warn = Warnungen und Fehler), cat, q (Text, Route, Angaben), before = ältere als diese ID, after = neuere (Aktualisieren)
  $w = []; $p = [];
  $lv = (string)($in['lvl'] ?? ''); if ($lv === 'warn') $w[] = "l.lvl IN ('warn','err')"; elseif ($lv === 'err') $w[] = "l.lvl='err'"; elseif ($lv === 'info') $w[] = "l.lvl='info'";
  $ca = (string)($in['cat'] ?? ''); if ($ca !== '' && isset(APPLOG_CATS[$ca])) { $w[] = 'l.cat=?'; $p[] = $ca; }
  $q = trim(mb_substr((string)($in['q'] ?? ''), 0, 100));
  if ($q !== '') { $w[] = '(l.msg LIKE ? OR l.ctx LIKE ? OR l.route LIKE ? OR u.name LIKE ? OR u.username LIKE ?)'; array_push($p, ...array_fill(0, 5, '%' . $q . '%')); }
  if (!empty($in['before'])) { $w[] = 'l.id<?'; $p[] = (int)$in['before']; }
  if (!empty($in['after'])) { $w[] = 'l.id>?'; $p[] = (int)$in['after']; }
  $n = max(20, min(500, (int)($in['limit'] ?? 200)));
  $s = $db->prepare("SELECT l.*, u.name uname FROM app_log l LEFT JOIN users u ON u.id=l.user_id" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY l.id DESC LIMIT " . ($n + 1)); $s->execute($p);
  $rs = $s->fetchAll(); $more = count($rs) > $n; $rs = array_slice($rs, 0, $n);
  $rows = array_map(fn($r) => ['ctx' => $r['ctx'] === null ? null : json_decode($r['ctx'], true)] + ints($r, ['id', 'at', 'user_id']), $rs);
  $c = $db->prepare("SELECT lvl, COUNT(*) n FROM app_log WHERE at>=? GROUP BY lvl"); $c->execute([$now - 86400]);
  $day = ['info' => 0, 'warn' => 0, 'err' => 0]; foreach ($c->fetchAll() as $x) $day[$x['lvl']] = (int)$x['n'];
  out(['rows' => $rows, 'more' => $more ? 1 : 0, 'day' => $day, 'cats' => APPLOG_CATS, 'lvls' => APPLOG_LVL, 'days' => applogDays()]);
 case 'applog/client': // Fehler aus Browser und App (common.js), alle Angemeldeten; höchstens 10 je Person in 10 Minuten
  $c = $db->prepare("SELECT COUNT(*) n FROM app_log WHERE cat='client' AND user_id=? AND at>=?"); $c->execute([$uid, $now - 600]);
  if ((int)$c->fetch()['n'] >= 10) out(['ok' => false]);
  $t = fn($k, $n) => isset($in[$k]) && is_scalar($in[$k]) ? mb_substr(preg_replace('/[\x00-\x08\x0b-\x1f]/u', ' ', (string)$in[$k]), 0, $n) : null;
  $m = $t('msg', 500); if ($m === null || trim($m) === '') fail('Meldung fehlt');
  alog(($in['lvl'] ?? '') === 'warn' ? 'warn' : 'err', 'client', $m, array_filter(['page' => $t('page', 200), 'src' => $t('src', 200), 'line' => isset($in['line']) ? (int)$in['line'] : null,
    'col' => isset($in['col']) ? (int)$in['col'] : null, 'stack' => $t('stack', 1500), 'ver' => $t('ver', 40), 'ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)], fn($v) => $v !== null && $v !== ''));
  out(['ok' => true]);
 case 'settings/save': // jede übergebene Einstellung braucht ihr Recht (SETTING_PERMS)
  foreach (SETTING_PERMS as $k => $p) if (isset($in[$k])) need($p);
  if (isset($in['ai'])) fail('Den AI-Assistenten über ai/cfg/save einstellen');
  if (isset($in['lang'])) { if (!langOk($in['lang'])) fail('Unbekannte Sprache'); setSetting('lang', $in['lang']); } // Vorgabe der Organisation (Issue #66)
  if (isset($in['legal'])) { // Impressum & Datenschutz (Issue #102): nur bekannte Felder, gekürzt
    if (!is_array($in['legal'])) fail('Ungültige Einstellung'); $v = legalCfg();
    foreach (LEGAL_FIELDS as $k => [$n]) if (array_key_exists($k, $in['legal'])) $v[$k] = mb_substr(trim((string)$in['legal'][$k]), 0, $n);
    setSetting('legal', json_encode($v, JSON_UNESCAPED_UNICODE)); setSetting('legal_at', (string)time()); }
  if (isset($in['air'])) setSetting('air', json_encode(airIn($in['air']), JSON_UNESCAPED_UNICODE)); // Helikopter (Issue #73)
  if (isset($in['beacon'])) setSetting('beacon', json_encode(beaconIn($in['beacon']))); // Fahrzeuge (Issue #177)
  if (isset($in['sos'])) setSetting('sos', json_encode(sosIn(array_merge(sosCfg(), (array)$in['sos'])))); // Notruf (Issue #240)
  if (isset($in['phone'])) setSetting('phone', json_encode(phoneIn(array_merge(phoneCfg(), (array)$in['phone'])))); // Direktanruf (Issue #44)
  if (isset($in['flow'])) setSetting('flow', json_encode(flowIn($in['flow']))); // Fliessgeschwindigkeit (Issue #254)
  if (isset($in['hydro'])) { setSetting('hydro', json_encode(hydroIn($in['hydro']))); @unlink(__DIR__ . '/data/hydro/bafu.json'); } // Quellen geändert: neu abrufen // Pegel & Abfluss (Issue #125)
  if (isset($in['postgis'])) { // Gewässernetz aus PostGIS (Issue #131): Passwort nur, wenn angegeben (leer = behalten), pass_clear = entfernen
    $v = pgIn($in['postgis']); $pw = $in['postgis']['pass'] ?? '';
    if (is_string($pw) && $pw !== '') setSetting('postgis_pass', mb_substr($pw, 0, 200)); elseif (!empty($in['postgis']['pass_clear'])) setSetting('postgis_pass', '');
    setSetting('postgis', json_encode($v)); }
  if (isset($in['pgapi'])) { // Gewässernetz über die PostGIS-API: API-Key nur, wenn angegeben (leer = behalten), key_clear = entfernen
    $v = pgaIn($in['pgapi']); $k = $in['pgapi']['key'] ?? '';
    if (is_string($k) && trim($k) !== '') { if (!preg_match('/^[!-~]{1,300}$/', trim($k))) fail('Ungültiger API-Key'); setSetting('pgapi_key', trim($k)); } elseif (!empty($in['pgapi']['key_clear'])) setSetting('pgapi_key', '');
    setSetting('pgapi', json_encode($v, JSON_UNESCAPED_SLASHES)); }
  if (isset($in['water_order'])) { $v = $in['water_order']; // Reihenfolge der Quellen fürs Gewässernetz
    if (!is_array($v) || count($v) !== count(WATER_SRC) || count(array_unique($v)) !== count(WATER_SRC) || array_diff($v, array_keys(WATER_SRC))) fail('Ungültige Reihenfolge');
    setSetting('water_order', json_encode(array_values($v))); }
  if (isset($in['my_runs'])) { if (!is_string($in['my_runs']) || !isset(MY_RUNS[$in['my_runs']])) fail('Ungültige Einstellung'); setSetting('my_runs', (string)$in['my_runs']); } // Meine Einsätze (Issue #61)
  if (isset($in['my_btns'])) { if (!is_array($in['my_btns'])) fail('Ungültige Einstellung'); $b = myBtns(); foreach (MY_BTNS as $k => $_) if (array_key_exists($k, $in['my_btns'])) $b[$k] = (int)!empty($in['my_btns'][$k]); setSetting('my_btns', json_encode($b)); }
  if (isset($in['place_near_km'])) { // Distanz «im Einsatzgebiet» (Fenster «Markierungen») in km
    if (!is_numeric($in['place_near_km']) || (float)$in['place_near_km'] < 0 || (float)$in['place_near_km'] > 200) fail('Distanz: 0 bis 200 km');
    setSetting('place_near_km', (string)round((float)$in['place_near_km'], 2)); }
  if (isset($in['overpass_ttl'])) { // Haltedauer des Overpass-Caches in Minuten, 0 = kein Cache, höchstens 7 Tage
    if (!is_numeric($in['overpass_ttl']) || (int)$in['overpass_ttl'] < 0 || (int)$in['overpass_ttl'] > 10080) fail('Haltedauer: 0 bis 10080 Minuten');
    setSetting('overpass_ttl', (string)(int)$in['overpass_ttl']);
  }
  if (isset($in['pw_rules'])) { $v = (array)$in['pw_rules']; // Passwortregeln (Issue #268)
    foreach (PW_NUM as $k => [$lo, $hi]) if (isset($v[$k]) && (!is_numeric($v[$k]) || (int)$v[$k] < $lo || (int)$v[$k] > $hi)) fail($k === 'min' ? "Mindestlänge: $lo bis $hi Zeichen" : "Zeichenarten: $lo bis $hi");
    setSetting('pw_rules', json_encode(pwIn(array_merge(pwCfg(), $v)), JSON_UNESCAPED_UNICODE)); }
  if (isset($in['totp'])) setSetting('totp', json_encode(['on' => empty(((array)$in['totp'])['on']) ? 0 : 1])); // Zwei-Faktor-Anmeldung (Issue #284): on = Personen können sie einrichten
  if (isset($in['app_min'])) { $v = trim((string)$in['app_min']); if ($v !== '' && !preg_match(VER_RX, $v)) fail('Mindestversion: z. B. 0.4.0, leer = kein Hinweis'); setSetting('app_min', $v); } // Mindestversion der App (Issue #175)
  if (isset($in['applog_days'])) { // Aufbewahrung des Applikationslogs in Tagen (Issue #139)
    if (!is_numeric($in['applog_days']) || (int)$in['applog_days'] < 1 || (int)$in['applog_days'] > 365) fail('Aufbewahrung: 1 bis 365 Tage');
    setSetting('applog_days', (string)(int)$in['applog_days']); setSetting('applog_purge_at', '0'); }
  if (isset($in['overpass_urls'])) { // Overpass-Server in der Reihenfolge der Abfrage, 1–8 https-Adressen; leere Liste = Standard (OVERPASS)
    $v = [];
    foreach ((array)$in['overpass_urls'] as $u) {
      $u = trim((string)$u);
      if (strlen($u) > 300 || !filter_var($u, FILTER_VALIDATE_URL) || !preg_match('#^https://[^/?\#@]+/#i', $u)) fail('Ungültige Adresse: ' . mb_substr($u, 0, 80) . ' (nur https://…)');
      if (!in_array($u, $v, true)) $v[] = $u;
    }
    if (count($v) > 8) fail('Höchstens 8 Overpass-Server');
    setSetting('overpass_urls', $v ? json_encode($v, JSON_UNESCAPED_SLASHES) : '');
  }
  if (isset($in['overpass_off'])) // ausgeschaltete Server, nur hinterlegte (Issue #75)
    setSetting('overpass_off', json_encode(array_values(array_intersect(overpassUrls(), array_filter((array)$in['overpass_off'], 'is_string'))), JSON_UNESCAPED_SLASHES));
  if (isset($in['rd_speeds'])) { // 1–6 Geschwindigkeiten zwischen 1 und 200 km/h, sortiert und ohne Duplikate
    foreach ((array)$in['rd_speeds'] as $x) if (!is_numeric($x)) fail('Nur Zahlen sind erlaubt (km/h)');
    $v = array_values(array_unique(array_map(fn($x) => round((float)$x, 1), (array)$in['rd_speeds'])));
    if (!$v || count($v) > 6) fail('Bitte 1 bis 6 Geschwindigkeiten angeben');
    foreach ($v as $x) if ($x < 1 || $x > 200) fail('Geschwindigkeiten müssen zwischen 1 und 200 km/h liegen');
    sort($v); setSetting('rd_speeds', implode(',', $v));
  }
  foreach (['air_kinds' => 'air'] as $k => $col) if (isset($in[$k]) && is_array($in[$k])) { foreach ($in[$k] as $id => $v) $db->prepare("UPDATE inc_kinds SET $col=? WHERE id=?")->execute([empty($v) ? 0 : 1, (int)$id]); $KINDS = null; } // Vorauswahl je Einsatztyp
  foreach (['msg_no_role', 'msg_read_all', 'overpass_on'] as $k) if (isset($in[$k])) setSetting($k, empty($in[$k]) ? '0' : '1');
  if (isset($in['snd_default'])) { $v = (string)$in['snd_default']; if ($v !== 'system' && !isset(ALARM_SOUNDS[$v])) fail('Unbekannter Ton'); setSetting('snd_default', $v); $KINDS = null; } // Ton kritischer Alarme der Organisation (Issue #223)
  if (isset($in['nav_off'])) { // ausgeschaltete Navigations-Apps, mindestens eine bleibt
    $v = array_values(array_intersect(array_keys(NAV_APPS), array_filter((array)$in['nav_off'], 'is_string')));
    if (count($v) >= count(NAV_APPS)) fail('Mindestens eine Navigations-App muss eingeschaltet bleiben');
    setSetting('nav_off', json_encode($v));
  }
  if (isset($in['sym'])) { // Einsatzsymbole (Issue #146): Sets, ausgeschaltete Symbole, Markierungen ohne Symbol
    if (!is_array($in['sym'])) fail('Ungültige Einstellung');
    $c = symNorm($in['sym'] + ['sets' => []]);
    if (!$c['free'] && !symActive($c)) fail('Ohne eingeschaltetes Symbol müssen Markierungen ohne Symbol erlaubt bleiben');
    setSetting('sym', json_encode($c));
  }
  if (isset($in['maps'])) setSetting('maps', json_encode(mapsIn($in['maps']))); // Kartenanbieter (Issue #106)
  if (isset($in['map_kinds'])) { // je Einsatztyp {id: {off: [Schlüssel], def: Schlüssel|null}}; gilt sofort, auch im laufenden Einsatz
    if (!is_array($in['map_kinds'])) fail('Ungültige Einstellung'); $mc = mapsCfg();
    foreach (kindsActive() as $id => $k) { $x = $in['map_kinds'][$id] ?? null; if (!is_array($x)) continue;
      $o = array_values(array_unique(array_filter((array)($x['off'] ?? []), 'is_string'))); if (array_diff($o, array_keys(MAP_SOURCES))) fail('Unbekannter Kartenanbieter');
      if (!array_diff($mc['on'], $o)) fail('Für «' . $k['name'] . '» muss mindestens ein Kartenanbieter eingeschaltet bleiben');
      $d = $x['def'] ?? null; if ($d !== null && (!isset(MAP_SOURCES[$d]) || in_array($d, $o, true))) fail('Die Standardkarte von «' . $k['name'] . '» muss eingeschaltet sein');
      $db->prepare("UPDATE inc_kinds SET map_off=?, map_def=? WHERE id=?")->execute([json_encode($o), $d, $id]); }
    $KINDS = null; }
  if (isset($in['nav_default'])) { if (!in_array($in['nav_default'], navApps(), true)) fail('Der Standard muss eine eingeschaltete App sein'); setSetting('nav_default', $in['nav_default']); }
  if (isset($in['coord_sys'])) { if (!in_array($in['coord_sys'], COORDS, true)) fail('Unbekanntes Koordinatensystem'); setSetting('coord_sys', $in['coord_sys']); }
  if (isset($in['speed_unit'])) { if (!in_array($in['speed_unit'], SPEEDS, true)) fail('Unbekannte Einheit'); setSetting('speed_unit', $in['speed_unit']); }
  if (isset($in['features'])) { // {Einsatztyp: [ausgeschaltete Schlüssel]}; gilt sofort, auch im laufenden Einsatz
    foreach (kindsActive() as $id => $_) { if (!isset($in['features'][$id])) continue; $o = array_values(array_unique(array_filter((array)$in['features'][$id], 'is_string'))); foreach ($o as $k) if (!array_key_exists($k, FEATURES)) fail('Unbekannte Funktion');
      $db->prepare("UPDATE inc_kinds SET feat_off=? WHERE id=?")->execute([json_encode($o), $id]); }
    $KINDS = null;
    // laufender Einsatz: Aufzeichnung beenden bzw. öffentlichen Link ungültig machen, wenn die Funktion für seinen Typ jetzt aus ist
    foreach (runningIncidents() as $inc) {
      if ((int)$inc['record'] && !feature($inc, 'rec')) { setRec((int)$inc['id'], 0); logev($inc['id'], $uid, 'rec', 'beendet die Aufzeichnung (Funktion in der Verwaltung ausgeschaltet)'); }
      if ($inc['public_token'] !== null && !feature($inc, 'pub')) { $db->prepare("UPDATE incidents SET public_token=NULL WHERE id=?")->execute([$inc['id']]); logev($inc['id'], $uid, 'pub', 'schaltet die öffentliche Ansicht aus (Funktion in der Verwaltung ausgeschaltet)'); }
    }
  }
  out(['ok' => true]);
 /* ---------- Fahrzeuge mit BLE-Beacons (Issue #177) ---------- */
 case 'beacon/report': // Sichtungen ausserhalb von Einsätzen (native App, reduziert): nur mit home und eigener Zustimmung bzw. von Hand («Fahrzeuge jetzt scannen», manual); gespeichert ohne Person, nur der letzte Stand
  if (!beaconCfg()['home'] || (!(int)($me['beacon'] ?? 0) && empty($in['manual']))) fail('Fahrzeuge ausserhalb von Einsätzen melden ist ausgeschaltet', 403);
  if (!array_filter(featuresAll(), fn($f) => $f['veh'])) fail('Die Funktion «' . FEATURES['veh'] . '» ist ausgeschaltet', 403);
  $by = array_filter(vehById(), fn($v) => $v['active']); $n = 0;
  foreach (array_slice(is_array($in['seen'] ?? null) ? $in['seen'] : [], 0, 50) as $b) { $id = (int)($b['id'] ?? 0); $at = (int)($b['at'] ?? $now); $la = (float)($b['lat'] ?? 0); $lo = (float)($b['lon'] ?? 0);
    if (!isset($by[$id]) || $at > $now + 60 || $at < $now - 3600 || abs($la) > 90 || abs($lo) > 180 || ($la == 0 && $lo == 0)) continue;
    if ($by[$id]['seen_at'] !== null && $by[$id]['seen_at'] >= $at) continue; // es gibt schon eine neuere Sichtung
    vehMove($id, $la, $lo, isset($b['acc']) ? min(10000, max(0, (float)$b['acc'])) : null, isset($b['rssi']) ? (int)$b['rssi'] : null, null, $by, null, min($at, $now)); $n++; }
  vehBatt($in['batt'] ?? null); // Batteriestand (Issue #224)
  out(['ok' => true, 'n' => $n]);
 case 'incident/vehicle/link': // verladen/anhängen bzw. abladen/abhängen von Hand (alle Teilnehmenden und die Einsatzleitung); carrier null = lösen
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!isActivePart((int)$inc['id']) && !canManage($inc)) fail('Nur Personen, die am Einsatz teilnehmen', 403);
  vehLinkSet((int)($in['id'] ?? 0), isset($in['carrier']) && $in['carrier'] !== null ? (int)$in['carrier'] : null, true, $uid, $inc);
  out(['ok' => true]);
 case 'veh/kinds': need('cfg_map'); out(['kinds' => vehKinds(), 'icons' => VEH_ICONS]);
 case 'veh/kind/save': need('cfg_map'); // Fahrzeugart: name, icon, persons, water, carries {Art-ID: Anzahl|null}, carry_max (insgesamt, leer = nur je Art), active
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60); if ($nm === '') fail('Name fehlt');
  $ic = isset(VEH_ICONS[$in['icon'] ?? '']) ? $in['icon'] : 'car'; $ids = array_column(vehKinds(), 'id');
  $ca = array_filter(vehCarries($in['carries'] ?? []), fn($k) => in_array((int)$k, $ids, true), ARRAY_FILTER_USE_KEY);
  $row = [$nm, $ic, empty($in['persons']) ? 0 : 1, empty($in['water']) ? 0 : 1, json_encode((object)$ca), array_key_exists('active', $in) && empty($in['active']) ? 0 : 1, $ca ? vehMaxIn($in['carry_max'] ?? null) : null];
  if (!empty($in['id'])) { if (!in_array((int)$in['id'], $ids, true)) fail('Fahrzeugart nicht gefunden', 404);
    $db->prepare("UPDATE veh_kinds SET name=?, icon=?, persons=?, water=?, carries=?, active=?, carry_max=? WHERE id=?")->execute([...$row, (int)$in['id']]); }
  else $db->prepare("INSERT INTO veh_kinds(name,icon,persons,water,carries,active,carry_max) VALUES(?,?,?,?,?,?,?)")->execute($row);
  out(['ok' => true]);
 case 'veh/kind/move': need('cfg_map'); sortMove('veh_kinds', "SELECT id FROM veh_kinds ORDER BY " . SORT_ORDER, [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'veh/kind/remove': need('cfg_map'); // nur ohne Fahrzeuge dieser Art; aus den carries der übrigen entfernt
  $kid = (int)($in['id'] ?? 0); $s = $db->prepare("SELECT COUNT(*) FROM vehicles WHERE kind_id=? AND COALESCE(deleted,0)=0"); $s->execute([$kid]);
  if ($s->fetchColumn()) fail('Es gibt Fahrzeuge dieser Art. Deaktiviere die Art stattdessen oder ordne die Fahrzeuge zuerst einer anderen Art zu.');
  $db->prepare("DELETE FROM veh_kinds WHERE id=?")->execute([$kid]);
  foreach (vehKinds() as $k) { $ca = (array)$k['carries']; if (array_key_exists((string)$kid, $ca)) { unset($ca[(string)$kid]); $db->prepare("UPDATE veh_kinds SET carries=? WHERE id=?")->execute([json_encode((object)$ca), $k['id']]); } }
  out(['ok' => true]);
 case 'vehicles': need('cfg_map'); // Verwaltung: alle Fahrzeuge (auch deaktivierte), Arten, Einstellung
  $used = vehUsed();
  out(['vehicles' => array_map(fn($v) => array_diff_key($v, array_flip(['seen_uid', 'own_lat', 'own_lon', 'lone_n', 'trip_lat', 'trip_lon', 'trip_at', 'fast_at'])) + ['used' => in_array($v['id'], $used, true) ? 1 : 0], vehAll()),
    'kinds' => vehKinds(), 'icons' => VEH_ICONS, 'cfg' => beaconCfg(), 'num' => BEACON_NUM, 'app' => VEH_APP, 'home_vis' => VEH_HOME, 'feat' => (object)array_map(fn($f) => ['veh' => $f['veh'], 'vehp' => $f['vehp']], featuresAll())]);
 case 'vehicle/save': need('cfg_map'); // Fahrzeug: name, descr, kind_id, abbr, color, uuid ('' = Standard-UUID), major, minor (0–65535), cap (null = wie die Art), cap_max (nur mit cap: insgesamt, leer = nur je Art), active, mac (Batteriestand unter iOS, '' = entfernen, fehlt = unverändert)
  $old = null; if (!empty($in['id'])) { $old = vehById()[(int)$in['id']] ?? fail('Fahrzeug nicht gefunden', 404); }
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $kid = (int)($in['kind_id'] ?? 0); if (!in_array($kid, array_column(vehKinds(), 'id'), true)) fail('Fahrzeugart wählen');
  $u = trim((string)($in['uuid'] ?? '')); $u = $u === '' ? null : (beaconUuid($u) ?? fail('Die UUID hat nicht die Form XXXXXXXX-XXXX-XXXX-XXXX-XXXXXXXXXXXX')); if ($u === beaconCfg()['uuid']) $u = null;
  if ($u !== null && !in_array($u, beaconCfg()['uuids'], true)) fail('Diese UUID ist nicht eingetragen. Trage sie oben bei «Weitere UUIDs» ein (iOS kann nur bekannte UUIDs überwachen).');
  $ma = (int)($in['major'] ?? -1); $mi = (int)($in['minor'] ?? -1); if ($ma < 0 || $ma > 65535 || $mi < 0 || $mi > 65535) fail('Major und Minor zwischen 0 und 65535');
  foreach (vehAll() as $x) if ($x['id'] !== ($old['id'] ?? 0) && ($x['uuid'] ?? null) === $u && $x['major'] === $ma && $x['minor'] === $mi) fail('Dieses Beacon (UUID, Major, Minor) gehört schon zu «' . $x['name'] . '»');
  [$ab, $co] = extStyle($in); $cap = array_key_exists('cap', $in) && $in['cap'] !== null ? json_encode((object)vehCarries($in['cap'])) : null;
  $row = [$nm, mb_substr(trim((string)($in['descr'] ?? '')), 0, 500), $kid, $ab, $co, $u, $ma, $mi, $cap, array_key_exists('active', $in) && empty($in['active']) ? 0 : 1, $cap === null ? null : vehMaxIn($in['cap_max'] ?? null)];
  $mac = array_key_exists('mac', $in) ? (trim((string)$in['mac']) === '' ? null : (macIn($in['mac']) ?? fail('Die MAC-Adresse hat nicht die Form AA:BB:CC:DD:EE:FF'))) : ($old['mac'] ?? null);
  if ($mac !== null) foreach (vehAll() as $x) if ($x['id'] !== ($old['id'] ?? 0) && ($x['mac'] ?? null) === $mac) fail('Diese MAC-Adresse gehört schon zu «' . $x['name'] . '»');
  $row[] = $mac;
  if ($old) { $db->prepare("UPDATE vehicles SET name=?, descr=?, kind_id=?, abbr=?, color=?, uuid=?, major=?, minor=?, cap=?, active=?, cap_max=?, mac=?" . ($old['kind_id'] !== $kid ? ', sort=NULL' : '') . " WHERE id=?")->execute([...$row, $old['id']]);
    if ($old['kind_id'] !== $kid || !$row[9]) { // andere Art bzw. deaktiviert: Verbund prüfen
      $by = vehById(); $kb = array_column(vehKinds(), null, 'id'); $v = $by[$old['id']];
      if ($v['carrier_id'] !== null && (!$row[9] || !isset($by[$v['carrier_id']]) || vehRoom($by[$v['carrier_id']], $kid, $by, $kb, $v['id']) < 0)) vehLinkSet($v['id'], null, true, $uid, null, false);
      if (!$row[9]) foreach ($by as $x) if ($x['carrier_id'] === $v['id']) { $db->prepare("UPDATE veh_links SET to_at=? WHERE vehicle_id=? AND to_at IS NULL")->execute([$now, $x['id']]); $db->prepare("UPDATE vehicles SET carrier_id=NULL, carrier_at=NULL, carrier_manual=0 WHERE id=?")->execute([$x['id']]); } } }
  else $db->prepare("INSERT INTO vehicles(name,descr,kind_id,abbr,color,uuid,major,minor,cap,active,cap_max,mac) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)")->execute($row);
  out(['ok' => true]);
 case 'vehicle/move': need('cfg_map'); $v = vehById()[(int)($in['id'] ?? 0)] ?? fail('Fahrzeug nicht gefunden', 404); // innerhalb seiner Art
  sortMove('vehicles', "SELECT id FROM vehicles WHERE COALESCE(deleted,0)=0 AND kind_id=" . (int)$v['kind_id'] . " ORDER BY " . SORT_ORDER, [], $v['id'], (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'vehicle/remove': need('cfg_map'); // löschen; kommt es in Einsätzen vor (Sichtungen, Verbund im Einsatz), nur als gelöscht markiert, damit Replay und Log stimmen
  $v = vehById()[(int)($in['id'] ?? 0)] ?? fail('Fahrzeug nicht gefunden', 404); $db->beginTransaction();
  // laufenden Verbund lösen: als Fahrzeug und als Träger
  $db->prepare("UPDATE veh_links SET to_at=? WHERE (vehicle_id=? OR carrier_id=?) AND to_at IS NULL")->execute([$now, $v['id'], $v['id']]); $db->prepare("DELETE FROM veh_cand WHERE a=? OR b=?")->execute([$v['id'], $v['id']]);
  $db->prepare("UPDATE vehicles SET carrier_id=NULL, carrier_at=NULL, carrier_manual=0 WHERE carrier_id=?")->execute([$v['id']]);
  $db->prepare("UPDATE participants SET veh_id=NULL WHERE veh_id=?")->execute([$v['id']]); $db->prepare("UPDATE participants SET veh_cand=NULL WHERE veh_cand=?")->execute([$v['id']]);
  if (in_array($v['id'], vehUsed(), true)) $db->prepare("UPDATE vehicles SET deleted=1, active=0, carrier_id=NULL, carrier_at=NULL, carrier_manual=0 WHERE id=?")->execute([$v['id']]);
  else { $db->prepare("DELETE FROM veh_links WHERE vehicle_id=? OR carrier_id=?")->execute([$v['id'], $v['id']]); $db->prepare("DELETE FROM vehicles WHERE id=?")->execute([$v['id']]); }
  $db->commit(); out(['ok' => true]);
 case 'vehicle/link': need('cfg_map'); // Verbund in der Verwaltung von Hand setzen; im laufenden Einsatz mit Log
  $inc = activeIncident(); vehLinkSet((int)($in['id'] ?? 0), isset($in['carrier']) && $in['carrier'] !== null ? (int)$in['carrier'] : null, true, $uid, $inc && feature($inc, 'veh') ? $inc : null); out(['ok' => true]);
 case 'vehicle/pos': need('cfg_map'); // Standort von Hand setzen (z. B. Magazin, Test ohne Beacon)
  $by = array_filter(vehById(), fn($v) => $v['active']); $id = (int)($in['id'] ?? 0); if (!isset($by[$id])) fail('Fahrzeug nicht gefunden', 404);
  $la = (float)($in['lat'] ?? 0); $lo = (float)($in['lon'] ?? 0); if (abs($la) > 90 || abs($lo) > 180 || ($la == 0 && $lo == 0)) fail('Ungültiger Standort');
  $inc = activeIncident(); $inc = $inc && feature($inc, 'veh') ? $inc : null;
  vehMove($id, $la, $lo, null, null, $inc, $by); if ($inc) logev((int)$inc['id'], $uid, 'veh', 'setzt den Standort von «' . $by[$id]['name'] . '» von Hand');
  out(['ok' => true]);
 case 'places': need('cfg_map', 'ex_plan', 'geo'); // permanente feste Standorte, auch deaktivierte (Issue #96; Übungsleiter: Auswahl je Übung), mit Stand des Abgleichs (Issue #182)
  out(placesOf(null, true));
 case 'demo/places': // Demo-Modus «ohne Daten» (Issue #74): alle aktiven permanenten festen Standorte der Organisation mit Kategorien und Eigenschaften, für alle Angemeldeten, unabhängig von laufendem Einsatz und Funktion (dieselben Daten wie incident/state ohne Einsatz)
  out(['places' => array_values(array_map(fn($r) => array_diff_key($r, ['active' => 1]), array_filter(placesOf(null), fn($r) => $r['active']))), 'place_cats' => placeCats(), 'place_props' => placeProps(), 'place_near_km' => placeNearKm()]);
 case 'place/cats': need('cfg_map', 'ex_plan'); out(placeCats()); // Kategorien fester Standorte
 case 'place/cat/save': need('cfg_map'); // anlegen oder ändern: id, name, def_on (Standard eingeblendet), prio (priorisiert, fehlt = unverändert bzw. 0)
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60); if ($nm === '') fail('Name fehlt'); $on = !array_key_exists('def_on', $in) || !empty($in['def_on']) ? 1 : 0;
  if (!empty($in['id'])) { $s = $db->prepare("SELECT id FROM place_cats WHERE id=?"); $s->execute([(int)$in['id']]); if (!$s->fetchColumn()) fail('Kategorie nicht gefunden', 404);
    $db->prepare("UPDATE place_cats SET name=?, def_on=? WHERE id=?")->execute([$nm, $on, (int)$in['id']]);
    if (array_key_exists('prio', $in)) $db->prepare("UPDATE place_cats SET prio=? WHERE id=?")->execute([empty($in['prio']) ? 0 : 1, (int)$in['id']]); }
  else $db->prepare("INSERT INTO place_cats(name,def_on,prio) VALUES(?,?,?)")->execute([$nm, $on, empty($in['prio']) ? 0 : 1]);
  out(['ok' => true]);
 case 'place/cat/move': need('cfg_map'); // Kategorie um eine Stelle nach oben (dir -1) oder unten (dir 1)
  sortMove('place_cats', "SELECT id FROM place_cats ORDER BY " . SORT_ORDER, [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'place/move': // Standort innerhalb seiner Kategorie (und seiner Übung bzw. der permanenten) verschieben, Rechte wie place/save
  $s = $db->prepare("SELECT * FROM places WHERE id=?"); $s->execute([(int)($in['id'] ?? 0)]); $f = $s->fetch() ?: fail('Standort nicht gefunden', 404);
  if ($f['plan_id'] === null) need('cfg_map'); else { plannerOnly(); $s = $db->prepare("SELECT incident_id FROM ex_plans WHERE id=?"); $s->execute([(int)$f['plan_id']]); if ($s->fetchColumn() !== null) fail('Die Übung wurde bereits gestartet'); }
  sortMove('places', "SELECT id FROM places WHERE plan_id" . ($f['plan_id'] === null ? ' IS NULL' : '=' . (int)$f['plan_id']) . " AND cat_id" . ($f['cat_id'] === null ? ' IS NULL' : '=' . (int)$f['cat_id']) . " ORDER BY " . SORT_ORDER, [], (int)$f['id'], (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'place/cat/remove': need('cfg_map'); // Standorte der Kategorie gelten danach als «ohne Kategorie»
  $db->prepare("UPDATE places SET cat_id=NULL WHERE cat_id=?")->execute([(int)($in['id'] ?? 0)]); $db->prepare("DELETE FROM place_cats WHERE id=?")->execute([(int)($in['id'] ?? 0)]); out(['ok' => true]);
 case 'place/save': case 'place/remove': // fester Standort anlegen, ändern oder entfernen: permanent mit cfg_map, einer vorbereiteten Übung (plan_id) mit ex_plan, nur vor deren Start
  // neu aus Geodaten (src, Issue #182): mit Recht geo statt cfg_map
  $old = null; if (!empty($in['id'])) { $s = $db->prepare("SELECT * FROM places WHERE id=?"); $s->execute([(int)$in['id']]); $old = $s->fetch() ?: fail('Standort nicht gefunden', 404); }
  $pid = $old ? ($old['plan_id'] === null ? null : (int)$old['plan_id']) : (empty($in['plan_id']) ? null : (int)$in['plan_id']);
  if (!$old && !empty($in['src'])) need('geo');
  placeAllowed($pid, !$old && !empty($in['src']));
  if ($route === 'place/remove') { if (!$old) fail('Standort nicht gefunden', 404); $db->prepare("DELETE FROM places WHERE id=?")->execute([(int)$old['id']]); $db->prepare("DELETE FROM place_nav WHERE place_id=?")->execute([(int)$old['id']]); out(['ok' => true]); }
  out(['ok' => true, 'id' => placeSave($in, $old, $pid)]);
 case 'place/props': need('cfg_map', 'ex_plan', 'geo'); out(['props' => placeProps(true), 'effects' => PLACE_EFFECTS]); // Eigenschaften fester Standorte (Issue #182), auch deaktivierte
 case 'place/prop/save': need('cfg_map'); // anlegen oder ändern: id, name, icon (kurz, z. B. Emoji), color, effect (PLACE_EFFECTS), active
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 60); if ($nm === '') fail('Name fehlt'); $ef = (string)($in['effect'] ?? 'none'); if (!isset(PLACE_EFFECTS[$ef])) fail('Ungültige Wirkung');
  $ic = mb_substr(trim((string)($in['icon'] ?? '')), 0, 4) ?: null; $co = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($in['color'] ?? '')) ? $in['color'] : '#6c757d'; $ac = !array_key_exists('active', $in) || !empty($in['active']) ? 1 : 0;
  if (!empty($in['id'])) { $s = $db->prepare("SELECT id FROM place_props WHERE id=?"); $s->execute([(int)$in['id']]); if (!$s->fetchColumn()) fail('Eigenschaft nicht gefunden', 404);
    $db->prepare("UPDATE place_props SET name=?, icon=?, color=?, effect=?, active=? WHERE id=?")->execute([$nm, $ic, $co, $ef, $ac, (int)$in['id']]); }
  else $db->prepare("INSERT INTO place_props(name,icon,color,effect,active) VALUES(?,?,?,?,?)")->execute([$nm, $ic, $co, $ef, $ac]);
  out(['ok' => true]);
 case 'place/prop/move': need('cfg_map'); sortMove('place_props', "SELECT id FROM place_props ORDER BY " . SORT_ORDER, [], (int)($in['id'] ?? 0), (int)($in['dir'] ?? 1)); out(['ok' => true]);
 case 'place/prop/remove': need('cfg_map'); // entfernt die Eigenschaft auch bei allen Standorten
  $pid = (int)($in['id'] ?? 0); $u = $db->prepare("UPDATE places SET props=? WHERE id=?");
  foreach ($db->query("SELECT id,props FROM places WHERE props IS NOT NULL")->fetchAll() as $r) { $v = array_map('intval', (array)json_decode($r['props'], true)); if (in_array($pid, $v, true)) $u->execute([json_encode(array_values(array_diff($v, [$pid]))), (int)$r['id']]); }
  $db->prepare("DELETE FROM place_props WHERE id=?")->execute([$pid]); out(['ok' => true]);
 case 'geo/cfg': need('geo'); // Vorbereitungsansicht «Geodaten übernehmen» (Issue #182): Objektarten, Einstellung, Kategorien, Eigenschaften, Quellen, übernommene Standorte
  $rd = geoReady(); $pl = []; foreach ($db->query("SELECT p.id,p.plan_id,p.name,p.src_ref,p.src_state,p.active,e.title FROM places p LEFT JOIN ex_plans e ON e.id=p.plan_id WHERE p.src_ref IS NOT NULL ORDER BY p.id")->fetchAll() as $r) $pl[] = ints($r, ['id', 'plan_id', 'active']);
  out(['kinds' => geoKindsPub(), 'cfg' => geoCfg(), 'cats' => placeCats(), 'props' => placeProps(), 'tile' => GEO_TILE, 'sources' => array_values(array_map(fn($k) => ['k' => $k, 'name' => WATER_SRC[$k]], array_filter(waterOrder(), fn($k) => $rd[$k]))),
    'linked' => $pl, 'check_at' => (int)setting('geo_chk_at', '0'), 'can_map' => can('cfg_map') ? 1 : 0]);
 case 'geo/cfg/save': need('geo'); // je Objektart: cat_id, props, color, abbr, live, shape (src|point)
  if (!is_array($in['cfg'] ?? null)) fail('Ungültige Einstellung'); $cats = array_column(placeCats(), 'id'); $o = [];
  foreach (GEO_KINDS as $k => $_) { $c = is_array($in['cfg'][$k] ?? null) ? $in['cfg'][$k] : []; [$ab, $co] = extStyle(['abbr' => $c['abbr'] ?? '', 'color' => $c['color'] ?? '']);
    $o[$k] = ['cat_id' => !empty($c['cat_id']) && in_array((int)$c['cat_id'], $cats, true) ? (int)$c['cat_id'] : null, 'props' => placePropsIn($c['props'] ?? []), 'color' => $co ?? '#5c677d', 'abbr' => (string)($ab ?? ''), 'live' => empty($c['live']) ? 0 : 1, 'shape' => in_array($c['shape'] ?? '', GEO_SHAPES, true) ? $c['shape'] : 'src']; }
  setSetting('geo', json_encode($o, JSON_UNESCAPED_UNICODE)); out(['ok' => true]);
 case 'geo/tile': // Objekte einer Kachel (x, y = Index zu GEO_TILE Grad); pick = Vorbereitungsansicht (Recht geo, alle Arten), sonst Geodaten-Ebene (Funktion geo, nur angebotene Arten)
  $x = (int)($in['x'] ?? $_GET['x'] ?? 0); $y = (int)($in['y'] ?? $_GET['y'] ?? 0); if (abs($x * GEO_TILE) > 180 || abs($y * GEO_TILE) > 90) fail('Ungültige Kachel');
  $pick = !empty($in['pick']) || !empty($_GET['pick']);
  if ($pick) need('geo'); else { $inc = activeIncident(); if ($inc && incAllowed($inc) ? !feature($inc, 'geo') : !geoLiveOn()) fail('Die Geodaten-Ebene ist ausgeschaltet', 403); }
  try { $t = geoTile($x, $y); } catch (Throwable $e) { fail('Geodaten nicht verfügbar: ' . $e->getMessage(), 503); }
  $items = $t['items']; if (!$pick) { $c = geoCfg(); $items = array_values(array_filter($items, fn($i) => $c[$i['kind']]['live'] ?? 0)); }
  out(['x' => $x, 'y' => $y, 'items' => $items, 'src' => $t['src'], 'at' => (int)$t['at'], 'stale' => (int)$t['stale']]);
 case 'geo/import': need('geo'); // Objekte als feste Standorte übernehmen (items: Objekt aus geo/tile plus Angaben name, descr, cat_id, props, color, abbr, nav), plan_id = in eine vorbereitete Übung
  $pid = empty($in['plan_id']) ? null : (int)$in['plan_id']; placeAllowed($pid, true); $its = (array)($in['items'] ?? []); if (!$its || count($its) > 500) fail('Keine bzw. zu viele Objekte (höchstens 500)');
  $gc = geoCfg(); $db->beginTransaction(); $ids = [];
  foreach ($its as $it) { if (!is_array($it)) fail('Ungültiges Objekt'); $c = $gc[(string)($it['kind'] ?? '')] ?? null; // fehlende Angaben aus den Vorgaben je Objektart (z. B. Übernahme aus der Einsatz-App)
    $src = is_array($it['src'] ?? null) ? $it['src'] : ['name' => (string)($it['tags']['name'] ?? $it['tags']['bridge:name'] ?? '')] + $it; unset($it['src']); // Stand der Quelle mit dem Namen aus OpenStreetMap, nicht dem eingegebenen
    if ($c && ($it['shape'] ?? $c['shape']) === 'point' && !empty($it['pts'])) { unset($it['pts']); $it['line'] = 0; } // Vorgabe «als Punkt»: Mitte bzw. Punkt auf halber Länge (lat/lon des Objekts)
    if ($c) $it += ['cat_id' => $c['cat_id'], 'props' => $c['props'], 'color' => $c['color'], 'abbr' => empty($it['pts']) ? $c['abbr'] : ''];
    if (empty($it['pts'])) { $it['lat'] = $it['lat'] ?? null; $it['lon'] = $it['lon'] ?? null; }
    $ids[] = placeSave($it + ['src' => $src], null, $pid); }
  $db->commit();
  alog('info', 'geo', 'Geodaten als feste Standorte übernommen', ['n' => count($ids), 'plan' => $pid, 'kinds' => array_count_values(array_map(fn($i) => (string)($i['kind'] ?? ''), $its))]);
  out(['ok' => true, 'ids' => $ids]);
 case 'geo/check': need('geo'); // Abgleich mit der Quelle jetzt (ids = bestimmte Standorte, sonst alle der Reihe nach): liefert Anzahl geprüfte/geänderte/fehlende und left = noch nicht geprüfte dieses Laufs
  set_time_limit(300); $since = (int)($in['since'] ?? 0) ?: $now; $ids = isset($in['ids']) ? array_map('intval', (array)$in['ids']) : null;
  if ($ids === null) { $s = $db->prepare("SELECT id FROM places WHERE src_ref IS NOT NULL AND (src_chk IS NULL OR src_chk<?) ORDER BY src_chk IS NOT NULL, src_chk LIMIT 15"); $s->execute([$since]); $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)); }
  $r = geoCheck(15, $ids ?: [0]); $s = $db->prepare("SELECT COUNT(*) FROM places WHERE src_ref IS NOT NULL AND (src_chk IS NULL OR src_chk<?)"); $s->execute([$since]);
  out($r + ['since' => $since, 'left' => isset($in['ids']) ? 0 : (int)$s->fetchColumn()]);
 case 'geo/resolve': need('geo'); // Abweichung zur Quelle: take = Lage (und mit name auch den Namen) aus der Quelle übernehmen, keep = behalten (neuer Stand gilt als gesehen), unlink = Verknüpfung lösen
  $s = $db->prepare("SELECT * FROM places WHERE id=? AND src_ref IS NOT NULL"); $s->execute([(int)($in['id'] ?? 0)]); $f = $s->fetch() ?: fail('Standort nicht gefunden', 404);
  $a = (string)($in['action'] ?? ''); $nw = json_decode((string)$f['src_new'], true);
  if ($a === 'unlink') $db->prepare("UPDATE places SET src_ref=NULL, src_kind=NULL, src_data=NULL, src_new=NULL, src_state=NULL, src_diff=NULL, src_chk=NULL WHERE id=?")->execute([(int)$f['id']]);
  elseif ($a === 'keep' && is_array($nw) && isset($nw['multi'])) { $o = json_decode((string)$f['src_data'], true)['multi'] ?? []; $refs = explode(',', (string)$f['src_ref']); $kr = []; $ks = []; // zusammengefasst: verschwundene Objekte lösen, übrige mit neuem Stand
    foreach ($nw['multi'] as $i => $n1) if ($n1 !== null) { $kr[] = $refs[$i]; $ks[] = $n1; }
    if (count($ks) > 1) $db->prepare("UPDATE places SET src_ref=?, src_data=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([implode(',', $kr), json_encode(['multi' => $ks], JSON_UNESCAPED_UNICODE), (int)$f['id']]);
    else $db->prepare("UPDATE places SET src_ref=?, src_kind=?, src_data=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([$kr[0], $ks[0]['kind'], json_encode($ks[0], JSON_UNESCAPED_UNICODE), (int)$f['id']]); }
  elseif ($a === 'keep') { if ($f['src_state'] === 'gone') $db->prepare("UPDATE places SET src_ref=NULL, src_kind=NULL, src_data=NULL, src_new=NULL, src_state=NULL, src_diff=NULL, src_chk=NULL WHERE id=?")->execute([(int)$f['id']]); // nicht mehr in der Quelle: behalten = Verknüpfung lösen
    else { if (!is_array($nw)) fail('Keine Abweichung'); $db->prepare("UPDATE places SET src_data=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([json_encode($nw, JSON_UNESCAPED_UNICODE), (int)$f['id']]); } }
  elseif ($a === 'take') { if (!is_array($nw)) fail('Keine Abweichung'); if (isset($nw['multi'])) fail('Zusammengefasster Standort: Lage bitte von Hand anpassen und «Behalten» wählen');
    $pts = $f['pts'] === null ? null : ($nw['pts'] ?? null); // als Punkt übernommene bleiben Punkt $ln = $pts ? (int)($nw['line'] ?? 0) : 0; $nm = !empty($in['name']) && trim((string)$nw['name']) !== '' ? mb_substr(trim((string)$nw['name']), 0, 80) : $f['name'];
    $db->prepare("UPDATE places SET name=?, lat=?, lon=?, pts=?, line=?, abbr=?, src_data=?, src_kind=?, src_new=NULL, src_state=NULL, src_diff=NULL WHERE id=?")->execute([$nm, (float)$nw['lat'], (float)$nw['lon'], $pts ? json_encode($pts) : null, $ln, $pts ? null : $f['abbr'], json_encode($nw, JSON_UNESCAPED_UNICODE), $nw['kind'] ?? $f['src_kind'], (int)$f['id']]); }
  else fail('Ungültige Aktion');
  alog('info', 'geo', 'Abweichung zur Quelle bearbeitet', ['id' => (int)$f['id'], 'action' => $a]); out(['ok' => true]);
 case 'ext_templates': need('cfg_inc', 'ex_plan'); // Vorlagen für externe Einsatzkräfte, auch deaktivierte (Übungsleiter: Übernahme ins Element «Neue externe Einsatzkraft»)
  out(array_map(fn($r) => floats(ints($r, ['id', 'role_id', 'active']), ['lat', 'lon']), $db->query("SELECT id,name,descr,role_id,abbr,color,lat,lon,active FROM ext_templates ORDER BY active DESC, name")->fetchAll()));
 case 'ext_template/save': need('cfg_inc'); // anlegen oder ändern: name, descr, role_id, abbr, color, lat/lon (beide leer = Standort beim Erfassen wählen), active
  $nm = mb_substr(trim((string)($in['name'] ?? '')), 0, 80); if ($nm === '') fail('Name fehlt');
  $de = mb_substr(trim((string)($in['descr'] ?? '')), 0, 500); $rid = roleIn($in['role_id'] ?? null); [$ab, $co] = extStyle($in);
  $ll = isset($in['lat'], $in['lon']) && $in['lat'] !== '' && $in['lon'] !== '' ? llIn($in['lat'], $in['lon']) : [null, null];
  $ac = array_key_exists('active', $in) && empty($in['active']) ? 0 : 1;
  if (!empty($in['id'])) $db->prepare("UPDATE ext_templates SET name=?,descr=?,role_id=?,abbr=?,color=?,lat=?,lon=?,active=? WHERE id=?")->execute([$nm, $de, $rid, $ab, $co, $ll[0], $ll[1], $ac, (int)$in['id']]);
  else $db->prepare("INSERT INTO ext_templates(name,descr,role_id,abbr,color,lat,lon,active) VALUES(?,?,?,?,?,?,?,?)")->execute([$nm, $de, $rid, $ab, $co, $ll[0], $ll[1], $ac]);
  out(['ok' => true]);
 case 'mode/save': need('cfg_inc'); // Einrückoption anlegen oder ändern
  $nm = trim($in['name'] ?? ''); if ($nm === '') fail('Name fehlt');
  $s = $db->prepare("SELECT * FROM modes WHERE id=?"); $s->execute([(int)($in['id'] ?? 0)]); $old = $s->fetch() ?: ['share_location' => 1, 'active' => 1, 'lead_rights' => 0, 'counts' => 1, 'sec' => 0];
  $flag = fn($k) => isset($in[$k]) ? (empty($in[$k]) ? 0 : 1) : (int)$old[$k]; // nicht übergeben = bisheriger Wert
  $sh = $flag('share_location'); $ac = $flag('active'); $lr = $flag('lead_rights'); $co = $flag('counts'); $sc = isset($in['sec']) ? secIn($in['sec']) : (int)$old['sec']; // sec: Kategorie (Issue #164)
  if (!empty($in['id'])) {
    $id = (int)$in['id']; if (empty($old['id'])) fail('Einrückoption nicht gefunden', 404);
    // je Kategorie (Primär-/Sekundäreinsätze) bleibt mindestens eine aktiv
    if ((!$ac || $sc !== (int)$old['sec']) && (int)$old['active']) { $s = $db->prepare("SELECT COUNT(*) c FROM modes WHERE active=1 AND sec=? AND id<>?"); $s->execute([(int)$old['sec'], $id]);
      if (!$s->fetch()['c']) fail('Mindestens eine Einrückoption für ' . SEC_CATS[(int)$old['sec']][1] . ' muss aktiv bleiben'); }
    $db->prepare("UPDATE modes SET name=?,share_location=?,active=?,lead_rights=?,counts=?,sec=? WHERE id=?")->execute([$nm, $sh, $ac, $lr, $co, $sc, $id]);
  } else {
    $db->prepare("INSERT INTO modes(code,name,share_location,active,lead_rights,counts,sec) VALUES(?,?,?,1,?,?,?)")->execute(['neu-' . bin2hex(random_bytes(6)), $nm, $sh, $lr, $co, $sc]);
    $id = (int)$db->lastInsertId(); $db->prepare("UPDATE modes SET code=? WHERE id=?")->execute(['m' . $id, $id]);
  }
  out(['ok' => true]);
}
fail('Unbekannte Route', 404);
