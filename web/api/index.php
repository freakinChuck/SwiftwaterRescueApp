<?php
// Swiftwater Rescue API – Aufruf: api/index.php?r=<route>
$cfg = require __DIR__ . '/config.php';
// Themen in eigenen Dateien (nur Konstanten und Funktionen, deshalb hier zuoberst):
require __DIR__ . '/air.php'; // Helikopter aus ADS-B-Daten (Issue #73, #107, #130)
require __DIR__ . '/hydro.php'; // Pegel & Abfluss, Messstationen des BAFU (Issue #125)
require __DIR__ . '/meteo.php'; // Unwetterwarnungen von MeteoSchweiz über MeteoAlarm (Issue #247)
require __DIR__ . '/water.php'; // Gewässernetz: Overpass, PostGIS, PostGIS-API, Zwischenspeicher (Issue #28, #45, #75, #131)
require __DIR__ . '/geo.php'; // Geodaten: Objekte am Gewässer, Kacheln, Abgleich (Issue #182)
require __DIR__ . '/places.php'; // Feste Standorte: Kategorien, Eigenschaften, Navigationspunkte (Issue #96, #134, #182)
require __DIR__ . '/veh.php'; // Fahrzeuge mit BLE-Beacons (Issue #177, #224)
require __DIR__ . '/voice.php'; // Funk & Konferenz: Durchsagen, LiveKit, Kanäle (Issue #113)
require __DIR__ . '/mail.php'; // E-Mail-Alarm über IMAP (Issue #65, #170)
require __DIR__ . '/push.php'; // Web-Push (RFC 8291, VAPID) und App-Push über FCM (Issue #67, #108)
require __DIR__ . '/sos.php'; // Notruf SOS (Issue #240)
require __DIR__ . '/ex.php'; // Vorbereitete Übungen, Übungsplan und Anmeldungen (Issue #29, #169)
require __DIR__ . '/anon.php'; // Anonymisierung in Stufen (Issue #54, #87)
require __DIR__ . '/aar.php'; // After Action Review und Einsatzfeedback (Issue #55, #103)
require __DIR__ . '/ai.php'; // AI-Assistent (Issue #111)
require __DIR__ . '/dsar.php'; // Datenschutzauszug und endgültiges Löschen (Issue #199, #211)
require __DIR__ . '/archive.php'; // Einsatzarchiv-Export (Issue #250)
require __DIR__ . '/master.php'; // Stammdaten exportieren und importieren (Issue #329)
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// Sicherheits-Header (Issue #271): auch dort, wo .htaccess nicht greift (IIS, Server ohne mod_headers); HSTS nur über HTTPS
(function () { header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: SAMEORIGIN'); header('Referrer-Policy: strict-origin-when-cross-origin');
  header("Content-Security-Policy: frame-ancestors 'self'; object-src 'none'; base-uri 'self'");
  $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off' || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
  if ($https) header('Strict-Transport-Security: max-age=31536000'); })();
ini_set('serialize_precision', '-1'); // Zahlen im JSON kurz ausgeben (47.481 statt 47.48100000000000164…), Hosting-Einstellung übersteuern
// IIS (FastCGI) macht aus jeder Ausgabe auf stderr eine Antwort 500 mit diesem Text. Ohne eigene Logdatei landen PHP-Meldungen
// und alog-Warnungen dort auf stderr: dann nur ins Applikationslog (Error-Handler unten), nicht ins Server-Log
if (ini_get('error_log') === '' && stripos($_SERVER['SERVER_SOFTWARE'] ?? '', 'IIS') !== false) ini_set('log_errors', '0');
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
    ignore_user_abort(true); if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) litespeed_finish_request(); // cyon läuft mit LiteSpeed
    else { try { if (!empty($GLOBALS['pushQ'])) pushBg(); } catch (Throwable $e) {} flush(); } // IIS (php-cgi): Pushes an eine Hintergrundanfrage übergeben (pushBg in push.php)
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
  'push' => 'Push', 'overpass' => 'Geodaten-Quellen', 'air' => 'Helikopter', 'hydro' => 'Pegel & Abfluss', 'meteo' => 'Unwetterwarnungen', 'ai' => 'AI-Assistent', 'mail' => 'E-Mail-Alarm', 'voice' => 'Funk & Konferenz', 'geo' => 'Geodaten übernehmen', 'veh' => 'Fahrzeuge', 'dsar' => 'Datenschutz', 'archive' => 'Einsatzarchiv', 'fed' => 'Partnerorganisationen', 'docs' => 'Dokumente', 'codes' => 'Codes an festen Standorten', 'client' => 'Browser & App'];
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
  'kind/save' => ['cfg', 'Einsatztyp gespeichert'], 'kind/delete' => ['cfg', 'Einsatztyp gelöscht'], 'mode/save' => ['cfg', 'Einrückoption gespeichert'], 'status/save' => ['cfg', 'Status gespeichert'], 'status/cfg/save' => ['cfg', 'Statusmeldungen eingestellt'], 'role/save' => ['cfg', 'Spezialrolle gespeichert'],
  'incident/start' => ['inc', 'Einsatz gestartet'], 'ex/start' => ['inc', 'Vorbereitete Übung gestartet'], 'ex/signup' => ['inc', 'Anmeldung zu einer Übung'], 'incident/end' => ['inc', 'Einsatz beendet'],
  'incident/replay/delete' => ['anon', 'Aufzeichnung gelöscht'], 'anon/apply' => ['anon', 'Anonymisierung angewendet'], 'anon/undo' => ['anon', 'Anonymisierung zurückgenommen'],
  'overpass/stats/reset' => ['overpass', 'Statistik der Geodaten-Quellen zurückgesetzt'], 'voice/cfg/save' => ['voice', 'Funk & Konferenz eingestellt'], 'incident/voice/guest/save' => ['voice', 'Link für Externe erstellt'], 'incident/voice/guest/remove' => ['voice', 'Link für Externe entfernt'], 'mail/cfg/save' => ['mail', 'E-Mail-Alarm eingestellt'], 'mail/key/new' => ['mail', 'Neuer Schlüssel für Cron-Job und Webhook']];
$ALOG_N = 0;
function alog($lvl, $cat, $msg, $ctx = null) { global $db, $ALOG_N;
  $msg = mb_substr(trim((string)$msg), 0, 1000);
  if ($lvl !== 'info' && ini_get('log_errors')) error_log("[$lvl] $cat: $msg"); // nicht auf IIS ohne Logdatei (siehe oben)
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
foreach (['inc_kinds' => ["snd $tx NULL", "msg_lvl $tx NULL", "end_lvl $tx NULL", 'map_off TEXT NULL', 'map_def TEXT NULL', 'sec INT DEFAULT 0', 'ref INT DEFAULT 1'], 'modes' => ['sec INT DEFAULT 0'], 'push_native' => ['snd TEXT NULL'], 'aar' => ['status INT DEFAULT 0', 'rel_at BIGINT NULL', 'rel_by INT NULL'], 'roles' => ['can_message INT DEFAULT 1', 'can_voice INT DEFAULT 1', 'sec INT DEFAULT 0'], 'messages' => ['lat DOUBLE NULL', 'lon DOUBLE NULL', 'mark INT DEFAULT 0', 'mark_lat DOUBLE NULL', 'mark_lon DOUBLE NULL', 'unmarked BIGINT NULL', "from_label $tx NULL", 'to_label TEXT NULL'],'participants' => ["label $tx NULL", 'log_lat DOUBLE NULL', 'log_lon DOUBLE NULL', 'log_at BIGINT NULL', 'fast_at BIGINT NULL'], 'users' => ['is_planner INT DEFAULT 0', 'exercise_mode INT DEFAULT 0', 'must_change INT DEFAULT 0', "coord_sys $tx NULL", "nav_app $tx NULL", 'place_view TEXT NULL', 'ai_modes TEXT NULL', 'hydro TEXT NULL'], 'pois' => ["sym $tx NULL"], 'places' => ['cat_id INT NULL', 'pts TEXT NULL', 'sort INT NULL', 'line INT DEFAULT 0', 'props TEXT NULL', "src_ref $tx NULL", "src_kind $tx NULL", 'src_data TEXT NULL', 'src_new TEXT NULL', "src_state $tx NULL", 'src_diff TEXT NULL', 'src_at BIGINT NULL', 'src_chk BIGINT NULL'], 'place_cats' => ['sort INT NULL', 'prio INT DEFAULT 0'], 'externals' => ['manual INT DEFAULT 0', "abbr $tx NULL", "color $tx NULL"], 'ext_templates' => ["abbr $tx NULL", "color $tx NULL"], 'incidents' => ['is_exercise INT DEFAULT 0', 'record INT DEFAULT 0', 'recorded INT DEFAULT 0', "public_token $tx NULL", 'public_anon INT DEFAULT 1', 'pls_at BIGINT NULL', 'plan_id INT NULL', 'public_log INT DEFAULT 1', 'rp_anon TEXT NULL', 'log_anon INT DEFAULT 0', 'air INT NULL', 'view_anon INT DEFAULT 0', 'txt_anon INT DEFAULT 0', 'part_anon INT DEFAULT 0', 'kind_id INT NULL', 'invite TEXT NULL', 'inv_groups TEXT NULL', 'open_join INT DEFAULT 0', 'inv_absent TEXT NULL', 'hydro_s BIGINT NULL', 'meteo_seen TEXT NULL', 'meteo_chk BIGINT NULL', 'hydro_w TEXT NULL', 'hydro_wchk BIGINT NULL', 'stop_on INT DEFAULT 1', 'stop_off TEXT NULL', 'voice_ch TEXT NULL', 'voice_anon INT DEFAULT 0', 'photo_anon INT DEFAULT 0', 'parent_id INT NULL'], 'incident_log' => ["actor $tx NULL"], 'rescuees' => ['pls_lat DOUBLE NULL', 'pls_lon DOUBLE NULL', 'pls_at BIGINT NULL', "jkey $tx NULL"], 'ex_plans' => ['invite TEXT NULL', 'grp_ids TEXT NULL', 'kind_id INT NULL', 'places TEXT NULL', 'doc TEXT NULL', 'parent_id INT NULL', 'plan_at BIGINT NULL', 'plan_end BIGINT NULL', 'plan_loc TEXT NULL', 'plan_info TEXT NULL', 'sched INT DEFAULT 0', 'su_on INT DEFAULT 0', 'su_grp TEXT NULL', 'su_until BIGINT NULL', 'su_inv INT DEFAULT 0', 'ext TEXT NULL', 'jleads TEXT NULL'], 'uroles' => ['grp_ids TEXT NULL'], 'inc_groups' => ['show_name INT DEFAULT 1'], 'inc_hydro' => ['danger INT NULL'], 'ex_injects' => ['auto INT NULL', 'role_id INT NULL', "abbr $tx NULL", "color $tx NULL", 'ext_id INT NULL']] as $t => $cs)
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
// Schwallbetrieb (Issue #246): einmal die Eigenschaft anlegen, damit bekannte Kraftwerke mit Schwall als feste Standorte markiert werden können; danach frei änderbar
if (setting('place_props_surge', '') === '') { if (!$db->query("SELECT COUNT(*) FROM place_props WHERE effect='surge'")->fetchColumn()) $db->prepare("INSERT INTO place_props(name,icon,color,effect,sort,active) VALUES(?,?,?,?,?,1)")->execute(['Schwallbetrieb (Kraftwerk)', '🌊', '#0077b6', 'surge', (int)$db->query("SELECT COALESCE(MAX(sort),0) FROM place_props")->fetchColumn() + 1]);
  setSetting('place_props_surge', '1'); }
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
  'archive' => ['Auswertung', 'Einsatzarchiv exportieren', 'Einen beendeten Einsatz vollständig als ZIP exportieren (Daten, Log, After Action Review, Standortverläufe, Durchsagen), auch aus der Sicherung vor dem Anonymisieren mit allen Namen (Issue #250)'],
  'cfg_conn' => ['Verwaltung', 'Konnektivität einstellen', 'E-Mail-Alarm: Postfach, Schlüsselwörter und erlaubte Absender je Einsatztyp, Abruf über Cron-Job oder Webhook; Verlauf der eingegangenen E-Mails einsehen. Funk & Konferenz: Medienserver (LiveKit), Kanäle, Transkription, Aufbewahrung und Links für Externe je Einsatztyp. Partnerorganisationen: Vereinbarungen mit anderen Installationen (Adresse, Schlüssel, freigegebene Einsatzgruppen, Zuordnung der Einsatztypen)'],
  'docs' => ['Verwaltung', 'Dokumentenablage verwalten', 'Ordner mit Freigaben und Redaktion anlegen, alle Einträge bearbeiten, Lesebestätigungen und Vorschläge aller Ordner, Dateitypen, Speicher, Anzeige und Weitergabe an Externe einstellen (Issue #229)'],
  'checks' => ['Verwaltung', 'Checklisten und Mängel verwalten', 'Vorlagen der Checklisten für Material und Fahrzeuge anlegen und ändern, Mängel erfassen und als behoben markieren, Fahrzeuge als nicht einsatzbereit kennzeichnen; periodische Kontrollen ohne eigene Einsatzgruppen ausfüllen'],
  'concepts' => ['Verwaltung', 'Einsatzkonzepte verwalten', 'Vorbereitete Lagen für Gewässerabschnitte anlegen und ändern (Posten mit Zuteilung, Markierungen, Bereiche, Linien, Externe, Nachricht, Dokumente, Flusssperren, Funkkanäle, Nachbieten), Geltungsbereich und Verhalten je Einsatztyp einstellen (Issue #260)'],
  'codes' => ['Einsatz-App', 'Codes der festen Standorte abrufen', 'Hinterlegte Codes (z. B. Schlüsseltresor, Tor, Alarmanlage) im Popup fester Standorte der Einsatz-App anzeigen, auch ohne laufenden Einsatz; jeder Abruf wird mit Person und Zeit protokolliert (Issue #331)'],
  'codes_admin' => ['Verwaltung', 'Codes der festen Standorte verwalten', 'Codes an festen Standorten erfassen, ändern und entfernen und das Zugriffsprotokoll einsehen; in der Verwaltung zusammen mit «Karte & Daten einstellen» (Bereich «Feste Standorte»)'],
  'geo' => ['Verwaltung', 'Geodaten übernehmen und abgleichen', 'Objekte am Gewässer (Wehre, Kraftwerke, Brücken …) aus OpenStreetMap als feste Standorte übernehmen, auch in vorbereitete Übungen, und Abweichungen zur Quelle prüfen und übernehmen'],
  'versions' => ['System', 'Versionen einsehen und einstellen', 'Ausgelieferte Version des Servers, Versionen der angemeldeten Apps und Mindestversion der App (Hinweis «Bitte App aktualisieren»)'],
  'applog' => ['System', 'Applikationslog einsehen', 'Technisches Applikationslog mit Ereignissen, Warnungen und Fehlern des Servers und der Geräte; Aufbewahrung einstellen'],
  'dsar' => ['Datenschutz', 'Datenschutzauszug je Person erstellen', 'Auskunft über alle gespeicherten Daten einer Person (Auskunftsbegehren nach Datenschutzgesetz) als PDF und als ZIP mit den Daten in maschinenlesbarer Form, mit Namen und Standorten'],
  'purge' => ['System', 'Endgültig löschen', 'Auch löschen, was sonst nur deaktiviert wird oder nicht löschbar ist: beendete Einsätze, Benutzer mit Einsatzdaten, Einrückoptionen, Spezialrollen, Vorlagen externer Einsatzkräfte, Fähigkeiten mit Einträgen, Fahrzeugarten und Fahrzeuge; nur zusammen mit dem Recht des jeweiligen Bereichs, nicht umkehrbar'],
  'reach' => ['Verwaltung', 'Erreichbarkeit der Geräte prüfen', 'Ampel je Person und Gerät (Push, Berechtigungen, stiller Test, zuletzt geöffnet), stillen Test und Probealarm einstellen und auslösen (Issue #308)'],
  'masterdata' => ['System', 'Stammdaten exportieren und importieren', 'Einsatztypen, Gruppen, Rollen, feste Standorte, Fahrzeuge, Konzepte, Checklisten und Einstellungen wahlweise als Datei exportieren und in ein anderes System übernehmen; übernehmen nur zusammen mit dem Recht des jeweiligen Bereichs (Issue #329)'],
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
const SETTING_PERMS = ['reach' => 'reach', 'lang' => 'cfg_func', 'msg_no_role' => 'cfg_inc', 'msg_read_all' => 'cfg_inc', 'features' => 'cfg_func', 'air_kinds' => 'cfg_map', 'rd_speeds' => 'cfg_func', 'nav_off' => 'cfg_func', 'nav_default' => 'cfg_func', 'sym' => 'cfg_inc',
  'coord_sys' => 'cfg_map', 'speed_unit' => 'cfg_map', 'place_near_km' => 'cfg_map', 'overpass_ttl' => 'cfg_map', 'overpass_urls' => 'cfg_map', 'overpass_off' => 'cfg_map', 'overpass_on' => 'cfg_map', 'air' => 'cfg_map', 'my_runs' => 'cfg_my', 'my_btns' => 'cfg_my', 'legal' => 'legal', 'ai' => 'cfg_ai', 'hydro' => 'cfg_map', 'meteo' => 'cfg_map', 'flow' => 'cfg_map', 'postgis' => 'cfg_map', 'pgapi' => 'cfg_map', 'water_order' => 'cfg_map', 'maps' => 'cfg_map', 'map_kinds' => 'cfg_map', 'applog_days' => 'applog', 'app_min' => 'versions', 'beacon' => 'cfg_map', 'phone' => 'cfg_func', 'sos' => 'cfg_func', 'snd_default' => 'cfg_inc', 'pw_rules' => 'users', 'totp' => 'users']; // ai: eigene Route ai/cfg/save (Prüfung aiIn), settings/save lehnt es ab
/* ---------- After Action Review (Issue #55) ---------- */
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
  $stp = stPs(); // Statusverlauf (Issue #306): Eintreffzeit und Zeit vor Ort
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
    'trips' => $trips, 'km' => round($km, 1), 'track_km' => isset($tr[$k]) ? round($tr[$k] / 1000, 1) : null, 'wt' => $wt[$k][0] ?? 0, 'wt_n' => $wt[$k][1] ?? 0, 'arr' => $stp[$k]['arr'] ?? null, 'site' => $stp[$k]['site'] ?? null, 'mode_name' => $dec ? null : $p['mode_name']];
   $row += ['user_id' => (int)$p['user_id'], 'name' => $p['name'], 'username' => $p['username'], 'active' => (int)$p['active']];
   $rows[] = $row; }

  return $rows; }
const FEATURES = ['area' => 'Suchgebiet', 'res' => 'Rettlinge', 'msg' => 'Nachrichten (mit Kartenmarkierungen)', 'poi' => 'Markierungen & Bereiche', 'ext' => 'Externe Einsatzkräfte',
                  'rd' => 'Werkzeug «Flussdistanz»', 'pub' => 'Öffentliche Ansicht', 'rec' => 'Aufzeichnung (Replay)', 'nav' => 'Navigation (Ziele an eine Navigations-App übergeben)', 'place' => 'Feste Standorte', 'hydro' => 'Pegel & Abfluss (BAFU)', 'pinfo' => 'Personeninfo (Infofenster beim Antippen einer Einsatzkraft)', 'geo' => 'Geodaten-Ebene (Objekte am Gewässer aus OpenStreetMap, zuschaltbar)', 'voice' => 'Funk (Durchsagen und Live-Konferenz)', 'veh' => 'Fahrzeuge (BLE-Beacons)', 'vehp' => 'Personen im Fahrzeug (Zuordnung über die Beacons)', 'call' => 'Direktanruf (Telefonnummer der Einsatzkräfte)', 'docs' => 'Dokumente (Unterlagen im Einsatz, an festen Standorten, für Externe)', 'wtime' => 'Wasserzeit (Überwachung der Zeit im Wasser)', 'sos' => 'Notruf (SOS-Knopf für Einsatzkräfte)', 'dman' => 'Totmann (Rückfrage bei fehlender Bewegung oder Meldung)', 'cc' => 'Einsatzkonzepte (vorbereitete Lagen laden, Vorschlag beim PLS)', 'check' => 'Checklisten (Material und Fahrzeuge, Mängel)', 'sitrep' => 'Lagebild (PDF für die Übergabe an Partner)', 'meteo' => 'Unwetterwarnungen (MeteoSchweiz)', 'swept' => 'Abgesuchte Strecken im Suchgebiet (nur mit Suchgebiet)', 'photos' => 'Fotos mit Standort (auf der Karte, im Fenster «Fotos»)', 'status' => 'Statusmeldungen und Eintreffzeit der Einsatzkräfte']; // Helikopter: eigener Hauptschalter und Schalter je Einsatz (airInc), nicht hier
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
                        'incident/voice' => 'voice', 'incident/voice/join' => 'voice', 'incident/voice/conf' => 'voice', 'incident/voice/mute' => 'voice', 'incident/voice/channels' => 'voice', 'incident/voice/guest/save' => 'voice', 'incident/voice/guest/remove' => 'voice', 'incident/vehicle/link' => 'veh', 'incident/wtime/start' => 'wtime', 'incident/dman/ok' => 'dman', 'incident/swept' => 'swept', 'incident/swept/mark' => 'swept', 'incident/photo' => 'photos', 'incident/photo/save' => 'photos', 'incident/photo/remove' => 'photos', 'incident/dman/end' => 'dman', 'incident/wtime/stop' => 'wtime', 'incident/wtime/temp' => 'wtime', 'incident/wtime/suit' => 'wtime', 'incident/sos' => 'sos', 'incident/sos/ack' => 'sos',
                        'incident/concepts' => 'cc', 'incident/concept/load' => 'cc', 'incident/concept/run' => 'cc', 'incident/concept/drop' => 'cc', 'incident/concept/remove' => 'cc', 'incident/concept/dismiss' => 'cc', 'incident/check' => 'check', 'incident/sitrep' => 'sitrep', 'incident/status' => 'status', 'incident/status/target' => 'status', 'incident/status/nav' => 'status', 'incident/status/nopos' => 'status'];
/* ---------- Fahrzeuge mit BLE-Beacons (Issue #177) ---------- */
/* ---------- Anonymisierung in Stufen, einstellbar und automatisch (Issue #87) ---------- */
/* ---------- Helikopter / Luftlage (Issue #73) ---------- */

/* ---------- Pegel und Abfluss (Issue #125) ---------- */
// LV95 → WGS84 (Näherungsformeln von swisstopo, ca. 1 m)
function lv95ll($e, $n) { $y = ($e - 2600000) / 1e6; $x = ($n - 1200000) / 1e6;
  $lo = 2.6779094 + 4.728982 * $y + 0.791484 * $y * $x + 0.1306 * $y * $x * $x - 0.0436 * $y ** 3;
  $la = 16.9023892 + 3.238272 * $x - 0.270978 * $y * $y - 0.002528 * $x * $x - 0.0447 * $y * $y * $x - 0.0140 * $x ** 3;
  return [$la * 100 / 36, $lo * 100 / 36]; }

/* ---------- Gewässernetz aus PostGIS (Issue #131) ---------- */

/* ---------- Gewässernetz über die PostGIS-API (github.com/ELSSwift/PostGISApi) ---------- */


/* ---------- Geodaten: Objekte am Gewässer (Issue #182) ---------- */
const SORT_ORDER = 'sort IS NULL, sort, name';

/* ---------- E-Mail-Alarm (Issue #65, Verwaltung → Konnektivität → «E-Mail-Alarm», Recht cfg_conn) ---------- */

/* IMAP über Sockets: nur LOGIN, SELECT, UID SEARCH, UID FETCH, UID STORE, LOGOUT */

/* E-Mail zerlegen: Absender, Betreff, Datum, Message-ID, Authentication-Results und Text (text/plain bevorzugt, sonst HTML ohne Tags) */

/* Regeln: erster aktiver Einsatztyp (Reihenfolge der Verwaltung), dessen Schlüsselwort vorkommt und dessen Absenderliste passt */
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
    'st_route' => (function () { $s = json_decode((string)setting('status', ''), true); $u = trim((string)($s['route']['url'] ?? '')); return $u === '' ? null : ['kind' => ($s['route']['kind'] ?? '') === 'valhalla' ? 'Valhalla' : 'OSRM', 'host' => (string)(parse_url($u, PHP_URL_HOST) ?: '')]; })(), // eigener Routingdienst der Statusmeldungen (Issue #306)
    'geo_linked' => (int)$db->query("SELECT COUNT(*) FROM places WHERE src_ref IS NOT NULL AND active=1")->fetchColumn(), // aus OpenStreetMap übernommene feste Standorte (Issue #182)
    'hydro' => (object)array_map(fn($f) => $f['hydro'], $fk), // Pegel & Abfluss (Issue #125) je Einsatztyp
    'meteo_src' => array_values(array_map(fn($k) => ['k' => $k] + METEO_SOURCES[$k], array_keys(array_filter(meteoCfg()['src'])))), // Unwetterwarnungen (Issue #247), eingeschaltete Quellen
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
// Öffentliche Ansicht (Issue #306): nur Zähler «vor Ort» und «unterwegs» (hier statt in status.php, weil public/state vor dem Einbinden läuft)
function stPubCnt($inc) { global $db; if (!feature($inc, 'status')) return null; $n = ['site' => 0, 'travel' => 0];
  try { $q = $db->prepare("SELECT s.sys FROM participants p JOIN pstatus s ON s.code=p.st WHERE p.incident_id=? AND p.left_at IS NULL AND p.mode<>'declined'"); $q->execute([(int)$inc['id']]); } catch (Throwable $e) { return null; }
  foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $y) { if (in_array($y, ['travel', 'base', 'lost'], true)) $n['travel']++; elseif (!in_array($y, ['nopos', 'relieved'], true)) $n['site']++; }
  return $n; }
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
  out(['incident' => $pi, 'sources' => plsSources($inc, $res), 'stops' => $stops, 'anon' => $anon ? 1 : 0, 'roles' => $roles, 'participants' => $parts, 'pois' => $pois, 'rescuees' => $res, 'coord_sys' => setting('coord_sys', 'lv95'), 'speed_unit' => speedDefault(), 'features' => features($inc['kind_id']), 'flow_area' => flowAreaPub($inc, features($inc['kind_id'])), 'air' => airInc($inc) && airCfg()['public'] ? 1 : 0, 'st_cnt' => stPubCnt($inc)] + mapsFor($inc['kind_id']) + ['veh' => beaconCfg()['public'] && feature($inc, 'veh') ? vehState($inc, true) : null, 'log' => (int)$inc['public_log'] ? array_slice(logRows($id, false, $anon), 0, 300) : null, 'now' => $now]); // features: Fenster «Ansicht» (Issue #48); log: Einsatzprotokoll live, neueste zuerst, anonym wie die Ansicht (Issue #54, public_log)
}

require __DIR__ . '/flow.php'; // Fliessgeschwindigkeit an den Messstationen (Issue #254): Kennlinien, Vorhersage, Abschnitte, Meldungen, flowRoute()
require __DIR__ . '/docs.php'; // Dokumentenablage (Issue #229): Tabellen, Routen ohne Anmeldung (ext/doc, guest/docs), docRoute()
require __DIR__ . '/wtime.php'; // Wasserzeit-Überwachung (Issue #241): Tabelle water_time, wtState, wtLoc, wtRoute()
require __DIR__ . '/status.php'; // Statusmeldungen und Eintreffzeit (Issue #306): Tabellen pstatus, st_log, stJoin, stLoc, stState, statusRoute()
require __DIR__ . '/codes.php'; // Codes an festen Standorten (Issue #331): Tabellen place_codes, place_code_log, codeList, codeRoute()
require __DIR__ . '/dman.php'; // Totmann-Funktion (Issue #242): Tabelle dman, dmState, dmLoc, dmRoute()
require __DIR__ . '/swept.php'; // Abgesuchte Strecken (Issue #243): Tabelle swept, swLoc, swState, swRoute()
require __DIR__ . '/reach.php'; // Erreichbarkeit der Geräte und Probealarm (Issue #308): Tabelle reach_dev, reachDue, reachRoute()
require __DIR__ . '/photos.php'; // Fotos mit Standort (Issue #305): Tabelle photos, Dateien in data/photos, phState, phAnon, phRoute()
require __DIR__ . '/check.php'; // Checklisten für Material und Fahrzeuge (Issue #248): Tabellen, chkState, chkMine, chkRoute()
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
// Pushes einer anderen Anfrage senden (IIS ohne fastcgi_finish_request, pushBg in push.php): ohne Konto, mit Signatur; erst hier, weil pushFlush Konstanten von oben braucht (LANGS)
if (!$me && $route === 'push/bg') pushBgRun($in);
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
// wirksame Flusssperren eines Einsatzes: feste Standorte des Einsatzes mit einer Eigenschaft der Wirkung stop, solange die Einsatzleitung sie berücksichtigt (stop_on) und nicht einzeln ausgenommen (stop_off)
function stopOff($inc) { $v = $inc['stop_off'] ?? null; return array_values(array_map('intval', array_filter(is_array($v) ? $v : (array)json_decode((string)$v, true), 'is_numeric'))); } // auch schon umgewandelt (incident/state)
function incStops($inc, $pl = null) { if (!feature($inc, 'area') || !(int)($inc['stop_on'] ?? 1)) return [];
  $eff = array_column(array_filter(placeProps(), fn($p) => $p['effect'] === 'stop'), 'name', 'id'); if (!$eff) return []; $off = stopOff($inc); $r = [];
  foreach ($pl ?? incPlaces($inc) as $f) { $why = array_values(array_intersect_key($eff, array_flip($f['props']))); if (!$why || in_array($f['id'], $off, true)) continue;
    $r[] = ['id' => $f['id'], 'name' => $f['name'], 'why' => $why[0], 'lat' => $f['lat'], 'lon' => $f['lon'], 'pts' => $f['pts'], 'line' => $f['line']]; }
  return $r; }
// Punkt auf halber Länge einer Linie (Navigation, Liste)
function lineMid($pts) { $d = [0]; for ($i = 1; $i < count($pts); $i++) $d[] = $d[$i - 1] + hav($pts[$i - 1][0], $pts[$i - 1][1], $pts[$i][0], $pts[$i][1]);
  $h = end($d) / 2; for ($i = 1; $i < count($pts); $i++) if ($d[$i] >= $h) { $f = $d[$i] > $d[$i - 1] ? ($h - $d[$i - 1]) / ($d[$i] - $d[$i - 1]) : 0;
    return [round($pts[$i - 1][0] + ($pts[$i][0] - $pts[$i - 1][0]) * $f, 7), round($pts[$i - 1][1] + ($pts[$i][1] - $pts[$i - 1][1]) * $f, 7)]; }
  return [$pts[0][0], $pts[0][1]]; }
// Eintrag $id in der Liste (Abfrage $sql mit $args, liefert id in der geltenden Reihenfolge) um eine Stelle verschieben ($dir -1/1) und die ganze Liste neu nummerieren
function sortMove($tbl, $sql, $args, $id, $dir) { global $db; $s = $db->prepare($sql); $s->execute($args); $ids = array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
  $i = array_search($id, $ids, true); if ($i === false) fail('Nicht gefunden', 404); $j = $i + ($dir < 0 ? -1 : 1);
  if ($j >= 0 && $j < count($ids)) { [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
  $u = $db->prepare("UPDATE $tbl SET sort=? WHERE id=?"); $db->beginTransaction(); foreach ($ids as $n => $x) $u->execute([$n + 1, $x]); $db->commit(); }
function incPlaces($inc) { if (!feature($inc, 'place')) return [];
  $pl = array_values(array_filter(placesOf(null), fn($r) => $r['active']));
  if (!empty($inc['plan_id']) && ($p = exPlan($inc))) { $sel = placeSel($p); if ($sel !== null) $pl = array_values(array_filter($pl, fn($r) => in_array($r['id'], $sel, true)));
    $pl = array_merge($pl, placesOf((int)$p['id'])); }
  return array_map(fn($r) => array_diff_key($r, ['active' => 1]), $pl); }
/* ---------- Fahrzeuge mit BLE-Beacons (Issue #177) ---------- */
// MAC-Adresse «AA:BB:CC:DD:EE:FF» (Trennzeichen frei), sonst null
function macIn($v) { $h = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string)$v)); return strlen($h) === 12 ? implode(':', str_split($h, 2)) : null; }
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
function ecRaw($k) { $d = openssl_pkey_get_details($k)['ec']; return "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT); } // unkomprimierter Punkt, 65 Byte
function ecNew() { return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]); }
function ecPub($raw) { // öffentlicher P-256-Schlüssel (65 Byte) als PEM für openssl
  return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n"; }
/* ---------- Nativer Push über Firebase Cloud Messaging, HTTP v1 (Issue #108) ---------- */
// Basis der Web-App ohne api/ (Host und Pfad, z. B. example.ch/swiftwater/), damit die App weiss, von welchem Backend die Nachricht kommt
function appBase() { $d = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/api/index.php'))); return ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim($d === '.' ? '' : $d, '/') . '/'; }
// alle aktiven Benutzer ausser $skip (IDs), bei Aufgebot nur die aufgebotenen ($only, NULL = alle); Stufe wie alarmLvl je Person, «Keine» sendet nichts
// Persönlicher Testalarm (Issue #218): fällig ab at, danach TEST_ALARM_S lang im Polling (incident/state), damit ihn auch Geräte ohne Push zeigen.
// Tag t:<id> (eigener Quittierschlüssel, kein Einsatz), Stufe wie ein Alarm (crit/high Vollbild in der App).
const TEST_ALARM_LVL = ['crit', 'high', 'normal', 'low'];
const TEST_ALARM_S = 300;
function testAlarmMsg($t) { if (!empty($t['drill'])) return ['t' => 'Probealarm', 'up' => 1, 'b' => 'Regelmässiger Probealarm, Stufe «' . ALARM_LEVELS[$t['lvl']][0] . '». Kein Einsatz, einfach quittieren.', 'tag' => 't:' . $t['id']]; // Probealarm (Issue #308)
  return ['t' => 'Testalarm', 'up' => 1, 'b' => 'Persönlicher Testalarm, Stufe «' . ALARM_LEVELS[$t['lvl']][0] . '». Kein Einsatz, einfach quittieren.', 'tag' => 't:' . $t['id']]; }
function testAlarmOf($uid) { global $db; $s = $db->prepare("SELECT test_alarm FROM users WHERE id=?"); $s->execute([$uid]); $v = $s->fetchColumn(); $s->closeCursor();
  $t = $v ? json_decode($v, true) : null; return is_array($t) && isset($t['id'], $t['lvl'], $t['at']) && in_array($t['lvl'], TEST_ALARM_LVL, true) ? $t : null; }
function testAlarmDue($uid) { global $now; $t = testAlarmOf($uid); if (!$t || $t['at'] > $now || $now - $t['at'] > TEST_ALARM_S) return null;
  return ['id' => (int)$t['id'], 'lvl' => $t['lvl'], 'at' => (int)$t['at']] + testAlarmMsg($t); }
function logev($incId, $userId, $kind, $text) { global $db, $now; $db->prepare("INSERT INTO incident_log(incident_id,ts,user_id,kind,text) VALUES(?,?,?,?,?)")->execute([$incId, $now, $userId, $kind, $text]); }
function hav($a, $b, $c, $d) { $p1 = deg2rad($a); $p2 = deg2rad($c); $dp = $p2 - $p1; $dl = deg2rad($d - $b); $x = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2; return 12742000 * asin(min(1, sqrt($x))); }
function avg($a) { $a = array_values(array_filter($a, fn($x) => $x !== null)); return $a ? round(array_sum($a) / count($a), 1) : null; }
function http_get($url) {
  if (function_exists('curl_init')) { $c = curl_init($url); curl_setopt_array($c, CURL_CA + [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'SwiftwaterRescue/0.1']); $r = curl_exec($c); return $r; }
  return @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10, 'header' => "User-Agent: SwiftwaterRescue/0.1\r\n"]]));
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
// Einsatzkräfte fürs Replay: Spezialrolle mit Stand am Ende (Rollenwechsel stehen im Log); joined = erste Annahme (nach dem Anonymisieren des Protokolls: erste Standortmeldung)
function replayParts($id) { global $db;
  $s = $db->prepare("SELECT p.user_id,p.mode,p.role_id,p.left_at,COALESCE(u.name,p.label,'Einsatzkraft') name,r.name role,r.color,m.name mode_name,COALESCE((SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=p.incident_id AND l.user_id=p.user_id AND l.kind='accept'),(SELECT MIN(ts) FROM track t WHERE t.incident_id=p.incident_id AND t.user_id=p.user_id)) joined
     FROM participants p LEFT JOIN users u ON u.id=p.user_id LEFT JOIN roles r ON r.id=p.role_id LEFT JOIN modes m ON m.code=p.mode WHERE p.incident_id=? AND p.mode<>'declined' ORDER BY p.id"); // label: vom Konto gelöste Teilnahme
  $s->execute([$id]); return array_map(fn($r) => ints($r, ['user_id', 'role_id', 'left_at', 'joined']), $s->fetchAll()); }
function incById($id) { global $db; $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)$id]); return $s->fetch() ?: fail('Einsatz nicht gefunden', 404); }

/* ---------- AI-Assistent (Issue #111) ---------- */
class AiErr extends Exception {}
// Aufgebot (Issue #90): Wer nicht aufgeboten ist, sieht einen Einsatz ohne open_all des Typs nicht und kann nichts daran tun (ausser die Einsatzleitung erlaubt allen den Beitritt, open_join)
if (strncmp($route, 'incident/', 9) === 0 && !in_array($route, ['incident/start', 'incident/state', 'incident/log', 'incident/replay', 'incident/anon/replay', 'incident/anon/log', 'incident/replay/delete'], true) && ($inc = activeIncident()) && !incAllowed($inc))
  fail('Du bist für diesen Einsatz nicht aufgeboten', 403);

// Einrückoption ohne Standortfreigabe: Standortmeldungen werden nicht gespeichert (serverseitig erzwungen)
if ($route === 'incident/location' && ($inc = activeIncident()) && ($p = part($inc['id'])) && !modeShares($p['mode'])) out(['ok' => true, 'shared' => false]);

/* ---------- Datenschutzauszug (Issue #199) ---------- */
/* ---------- Endgültig löschen (Issue #211) ---------- */

// ausgeschaltete Funktionen serverseitig sperren (FEATURE_ROUTES)
if (array_key_exists($route, FEATURE_ROUTES) && ($inc = activeIncident()) && !feature($inc, FEATURE_ROUTES[$route]))
  fail('Die Funktion «' . FEATURES[FEATURE_ROUTES[$route]] . '» ist für «' . kindOf($inc)['name'] . '» ausgeschaltet', 403);

try { anonAuto(); } catch (Throwable $e) { alog('err', 'anon', 'Automatische Anonymisierung fehlgeschlagen: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } // fällige automatische Anonymisierung (Issue #87)
// Applikationslog (Issue #139): Einträge älter als applog_days löschen, höchstens einmal pro Stunde
try { if ((int)setting('applog_purge_at', 0) < $now - 3600) { setSetting('applog_purge_at', (string)$now); $db->prepare("DELETE FROM app_log WHERE at<?")->execute([$now - applogDays() * 86400]); } } catch (Throwable $e) {}
try { if (!$me['must_change']) geoAuto(); } catch (Throwable $e) { alog('err', 'geo', 'Abgleich der Geodaten: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } // Abgleich übernommener Standorte mit der Quelle (Issue #182), täglich im Nachlauf
if (strncmp($route, 'fed/', 4) === 0) $FED ? fedServe($route) : fedAdmin($route); // Verbund (Issue #60)
try { if (!$me['must_change']) mailAuto(); } catch (Throwable $e) { alog('err', 'mail', 'E-Mail-Alarm: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } // E-Mail-Alarm (Issue #65): Postfach im Nachlauf abrufen, höchstens alle every Sekunden
try { if (!$me['must_change']) reachDue(); } catch (Throwable $e) { alog('err', 'reach', 'Erreichbarkeit: ' . $e->getMessage(), ['file' => basename($e->getFile()), 'line' => $e->getLine()]); } // stiller Test und Probealarm ohne Cron (Issue #308)
flowRoute($route); // Fliessgeschwindigkeit (Issue #254), Routen hydro/flow, hydro/along, hydro/curve*, hydro/reach*
docRoute($route); // Dokumentenablage (Issue #229), beendet die Anfrage bei eigenen Routen
wtRoute($route); // Wasserzeit (Issue #241), ebenso
statusRoute($route); // Statusmeldungen und Eintreffzeit (Issue #306), ebenso
codeRoute($route); // Codes an festen Standorten (Issue #331), ebenso
dmRoute($route); // Totmann (Issue #242), ebenso
swRoute($route); // Abgesuchte Strecken (Issue #243), ebenso
phRoute($route); // Fotos (Issue #305), ebenso
reachRoute($route); // Erreichbarkeit und Probealarm (Issue #308), ebenso
ccRoute($route); // Einsatzkonzepte (Issue #260)
chkRoute($route); // Checklisten (Issue #248)
airRoute($route); // Helikopter aus ADS-B-Daten (Issue #73, #107, #130)
hydroRoute($route); // Pegel & Abfluss, Messstationen des BAFU (Issue #125)
meteoRoute($route); // Unwetterwarnungen (Issue #247)
waterRoute($route); // Gewässernetz: Overpass, PostGIS, PostGIS-API, Zwischenspeicher (Issue #28, #45, #75, #131)
geoRoute($route); // Geodaten: Objekte am Gewässer, Kacheln, Abgleich (Issue #182)
placeRoute($route); // Feste Standorte: Kategorien, Eigenschaften, Navigationspunkte (Issue #96, #134, #182)
vehRoute($route); // Fahrzeuge mit BLE-Beacons (Issue #177, #224)
voiceRoute($route); // Funk & Konferenz: Durchsagen, LiveKit, Kanäle (Issue #113)
mailRoute($route); // E-Mail-Alarm über IMAP (Issue #65, #170)
pushRoute($route); // Web-Push (RFC 8291, VAPID) und App-Push über FCM (Issue #67, #108)
sosRoute($route); // Notruf SOS (Issue #240)
exRoute($route); // Vorbereitete Übungen, Übungsplan und Anmeldungen (Issue #29, #169)
anonRoute($route); // Anonymisierung in Stufen (Issue #54, #87)
aarRoute($route); // After Action Review und Einsatzfeedback (Issue #55, #103)
aiRoute($route); // AI-Assistent (Issue #111)
dsarRoute($route); // Datenschutzauszug und endgültiges Löschen (Issue #199, #211)
archRoute($route); // Einsatzarchiv-Export (Issue #250)
mdRoute($route); // Stammdaten exportieren und importieren (Issue #329)
switch ($route) {
 case 'me': out(['me' => $me + mapsFor(null) + ['lang_default' => langDefault(), 'langs' => LANGS, 'phone_cfg' => phoneCfg(), 'coord_default' => setting('coord_sys', 'lv95'), 'speed_default' => speedDefault(), 'rd_speeds' => rdSpeeds(), 'kinds' => kindsPub(), 'nav_apps' => navApps(), 'nav_default' => navDefault(), 'symbols' => symActive(), 'sym_free' => symCfg()['free'], 'sym_sets' => array_map(fn($x) => $x[0], SYM_SETS), 'features' => featuresAll(), 'my_runs' => myRuns(), 'groups' => myGroups(), 'absent' => absNow($uid)[$uid] ?? null, 'ai' => aiMe(), 'org' => legalCfg()['org'], 'org_info' => orgInfo(), 'session' => $sid ? 1 : 0, 'version' => verPub(), 'app_min' => appMin(), 'beacon_cfg' => beaconMe(), 'skills' => skillSum($uid), 'docs' => docMe(), 'docs_cfg' => docCfgPub(), 'wt' => wtMe($uid), 'sos_cfg' => sosCfgPub(), 'pw_rules' => pwPub(), 'totp' => totpMe($uid)]]); // skills: Ausbildung (Issue #117), Anzahl abgelaufen/bald/fehlende Pflicht // org: Name der Organisation, damit die native App das Backend benennen kann (Issue #108); session 1 = Gerätesitzung // ai: AI-Assistent je Funktion (Issue #111) // my_runs: Meine Einsätze (Issue #61); coord_sys null = Standard der Verwaltung; rd_speeds für das Werkzeug Flussdistanz; kinds: Einsatztypen für «… starten»; features je Einsatztyp für die Flussdistanz ohne Einsatz
 case 'roles': out(array_map(fn($r) => ints($r, ['id', 'is_lead', 'is_post', 'can_message', 'can_voice', 'sec']), $db->query("SELECT id,name,color,is_lead,is_post,can_message,can_voice,sec FROM roles WHERE active=1 ORDER BY id")->fetchAll())); // sec: Spezialrolle für Sekundäreinsätze (Issue #164)
 case 'modes': // alle, auch deaktivierte (für die Anzeige bestehender Teilnahmen); sec: Einrückoption für Sekundäreinsätze (Issue #164)
  out(array_map(fn($r) => ints($r, ['id', 'share_location', 'active', 'lead_rights', 'counts', 'sec', 'tgt_id', 'tgt2_id']), $db->query("SELECT id,code,name,share_location,active,lead_rights,counts,sec,tgt,tgt_id,tgt2,tgt2_id,st0 FROM modes ORDER BY id")->fetchAll())); // tgt*/st0: Ziel, Folgeziel, Anfangsstatus (Issue #306)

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
    out(['test_alarm' => testAlarmDue($uid), 'incident' => null, 'incidents' => [], 'my_inc' => null, 'fb_open' => count(array_filter(fbMine($uid), fn($x) => !$x['answered'])), 'chk_open' => count(chkMine()), 'air_home' => airHomeOn() ? 1 : 0, 'meteo_home' => ($mh = meteoCfg()['home'] && meteoOn()) ? 1 : 0, 'meteo_types' => $mh ? meteoTypesOn() : [], 'flow_map' => hydroOn() ? flowMapInfo() : null, 'my_abs' => absNow($uid)[$uid] ?? null, 'blocked' => $blocked ? 1 : 0, 'last_ended' => $last ?: null, 'places' => $fpl, 'docs' => docState(null, $fpl), 'place_cats' => placeCats(), 'place_codes' => $fpl ? codeList() : null, 'veh' => !$blocked && vehVisible(null) ? vehState(null) : null, 'place_props' => placeProps(), 'geo_kinds' => geoLiveOn() ? geoKindsPub() : [], 'kinds' => kindsPub(), 'features' => featuresAll()] + mapsFor(null) + ['ex_sched' => exSched(), 'ex_plans' => array_map(fn($p) => ['id' => (int)$p['id'], 'title' => $p['title'], 'invited' => $p['invite'] !== null ? 1 : 0, 'sec' => ($k = planKind($p)) ? $k['sec'] : 0, 'at' => (json_decode((string)$p['doc'], true) ?: [])['at'] ?? null], $xp)]); // sec: geplanter Sekundäreinsatz (Issue #164), at = geplanter Beginn // features: Flussdistanz ohne Einsatz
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
  unset($inc['hydro_s'], $inc['cc_key'], $inc['cc_fit']); if ($F['hydro']) { flowSync($inc); flowPoll($inc); } unset($inc['flow_chk']);
  $hw = $F['hydro'] ? hydroWatchState($inc) : null; if ($F['hydro']) hydroWatchPoll($inc); unset($inc['hydro_w'], $inc['hydro_wchk']); // Warnung bei steigendem Pegel oder Abfluss (Issue #246): Prüfung im Nachlauf, Meldungen in alerts
  if ($F['meteo']) meteoPoll($inc); $mal = $F['meteo'] && meteoCfg()['note'] ? meteoAlerts($inc) : []; unset($inc['meteo_seen'], $inc['meteo_chk']); // Unwetterwarnungen (Issue #247): Prüfung im Nachlauf, Meldungen in alerts // flowSync: Grundgeschwindigkeit aus den Messstationen (Feedback zu PR #257) // Meldungen zur Fliessgeschwindigkeit (Issue #254)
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
  unset($inc['voice_ch'], $inc['voice_anon'], $inc['photo_anon']);
  $il = incList(); $oth = isset($_GET['oth']) && count($il) > 1 ? array_values(array_map('incOther', array_filter(runningIncidents(), fn($r) => (int)$r['id'] !== $id && in_array((int)$r['id'], array_column($il, 'id'), true)))) : [];
  [$dm, $dal] = $F['dman'] ? dmState($inc) : [null, []]; unset($inc['dm_chk']); // Totmann (Issue #242)
  [$sto, $sal] = $F['status'] ? stState($inc) : [null, []]; // Statusmeldungen (Issue #306)
  [$wt, $wal] = $F['wtime'] ? wtState($inc) : [null, []]; foreach (['wt_temp', 'wt_temp_at', 'wt_temp_by', 'wt_bafu', 'wt_bafu_txt', 'wt_bafu_at'] as $k) unset($inc[$k]); // Wasserzeit (Issue #241)
  $joint = fedJointState($inc, $F, $canRead, $oth); // gemeinsamer Einsatz mit Partnerorganisationen (Issue #60): Lage auf der Karte, gemeinsamer Kanal und Konferenz
  out(['photos' => $F['photos'] ? phState($inc) : null, 'swept' => $F['swept'] && $F['area'] ? swState($inc) : null, 'cc' => $F['cc'] ? ccState($inc) : null, 'sos' => sosPub($inc), 'sos_cfg' => feature($inc, 'sos') ? sosCfgPub() : null, 'test_alarm' => testAlarmDue($uid), 'joint' => $joint, 'incident' => $inc, 'incidents' => $il, 'others' => $oth, 'my_inc' => myIncPub(), 'start_plans' => exStartable(), 'kinds' => kindsPub(), 'voice' => $vo, 'pois' => $pois, 'rescuees' => $rescuees, 'externals' => $ext, 'places' => $ipl, 'docs' => docState($inc, $ipl), 'place_cats' => placeCats(), 'place_codes' => $ipl ? codeList() : null, 'place_props' => placeProps(), 'place_near_km' => placeNearKm(), 'stops' => incStops($inc, $ipl), 'geo_kinds' => $F['geo'] ? geoKindsPub() : [], 'ext_templates' => $tpl, 'ext_inc_templates' => $itpl, 'sources' => plsSources($inc, $rescuees),
       'phone_cfg' => $phSee ? ['show' => phoneCfg()['show'], 'call' => phoneCfg()['call']] : null, // Direktanruf (Issue #44): null = keine Nummern
       'participants' => array_map(function ($p) use ($pg, $F, $phSee) { if (!$phSee || $p['phone'] === null || $p['left_at'] !== null || $p['mode'] === 'declined') unset($p['phone']); /* nur aktive Teilnahmen */ foreach (['lat', 'lon'] as $k) if ($p[$k] !== null) $p[$k] = (float)$p[$k]; if ($pg) $p['groups'] = $pg['m'][(int)$p['user_id']] ?? []; if (!$F['vehp'] || !$F['veh']) unset($p['veh_id']); return ints($p, ['user_id', 'role_id', 'left_at', 'loc_at', 'veh_id']); }, $ps->fetchAll()),
       'groups' => $pg ? $pg['g'] : [], 'marks' => $marks, 'messages' => $msgs, 'msg_marks' => $msgMarks,'me' => part($id) ?: null, 'is_lead' => isLead($id), 'can_manage' => canManage($inc), 'ai' => aiInc($inc), 'can_flow' => $cf, 'can_message' => $F['msg'] && canMessage($inc), 'can_read_messages' => $canRead, 'critical' => critical($inc), 'level' => alarmLvl($inc, $me['exercise_mode']), 'msg_level' => noteLvl($inc, 'msg'), 'end_level' => noteLvl($inc, 'end'), 'alarm' => $alarm, 'absent' => $absent, 'my_abs' => absNow($uid)[$uid] ?? null, 'features' => $F,
       'air' => airAllowed($inc) ? 1 : 0, 'air_inc' => airCfg()['on'] ? (airInc($inc) ? 1 : 0) : null, 'ex_lead' => $xl, 'ex_title' => $inc['plan_id'] && ($xl || planner()) ? (exPlan($inc)['title'] ?? null) : null, 'plan' => $inc['plan_id'] && $inc['kind']['sec'] && ($xp0 = exPlan($inc)) ? ['title' => $xp0['title'], 'doc' => json_decode((string)$xp0['doc'], true) ?: null] : null, // Einsatzplan eines geplanten Sekundäreinsatzes (Issue #164), für alle
 'ex_injects' => $inc['plan_id'] && ($xl || planner()) ? exInjects((int)$inc['plan_id']) : [],
       'log' => $cf ? array_values(array_filter(logRows($id), fn($l) => $l['kind'] !== 'voice' || $vcm || in_array($l['ch'], $vmids, true))) : null, 'veh' => vehVisible($inc) ? vehState($inc) : null, 'hydro' => $F['hydro'] ? hydroInc($id) : [], 'flow_pred' => $F['hydro'] ? flowIncPred($inc, $F) : null, 'flow_map' => $F['hydro'] ? flowMapInfo() : null, 'flow_area' => flowAreaPub($inc, $F), 'wtime' => $wt, 'checks' => $F['check'] ? chkState($inc) : null, 'dman' => $dm, 'alerts' => array_merge($dal, $wal, $sal, $mal, $hw['alerts'] ?? []), 'status' => $sto, 'hydro_rise' => $hw ? array_diff_key($hw, ['alerts' => 1]) : null, 'meteo' => $F['meteo'] ? meteoState($inc) : null, 'meteo_types' => $F['meteo'] ? meteoTypesOn() : [], 'now' => $now] + mapsFor($inc['kind_id'])); // maps/map_def: Kartenanbieter des Einsatztyps (Issue #106)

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
 case 'incident/sitrep': // Lagebild als PDF erstellt (Issue #249): das PDF entsteht im Browser, der Server hält es nur im Einsatzlog fest; anon = Namen anonym
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz'); if (!canManage($inc)) fail('Nur die Einsatzleitung kann ein Lagebild erstellen', 403);
  logev($inc['id'], $uid, 'sitrep', empty($in['anon']) ? 'erstellt ein Lagebild (PDF)' : 'erstellt ein Lagebild (PDF, Namen anonym)');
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
  if ($mode !== 'declined' && (!$prev || $prev['mode'] !== $mode || $prev['left_at'] !== null || $prev['st'] === null)) stJoin($inc, $uid); // Ziel und Anfangsstatus aus der Einrückoption (Issue #306)
  out(['ok' => true]);

 case 'incident/leave':
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  $p = part($inc['id']);
  $db->prepare("UPDATE participants SET left_at=?, role_id=NULL WHERE incident_id=? AND user_id=?")->execute([$now, $inc['id'], $uid]);
  if ($p && $p['left_at'] === null && $p['mode'] !== 'declined') logev($inc['id'], $uid, 'leave', 'hat den Einsatz verlassen');
  if ($p) wtClose($inc['id'], $p['id']); // laufende Wasserzeit endet (Issue #241)
  dmEndAll($inc, $uid); // Totmann (Issue #242)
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
  if (($p2 = part($inc['id'])) && $p2['st'] !== null) stLoc($inc, array_merge($p2, ['lat' => $p['lat'], 'lon' => $p['lon'], 'loc_at' => $p['loc_at']]), $la, $lo); // Status und Eintreffzeit (Issue #306): aktueller Status (nach der Wasserzeit-Automatik), vorheriger Standort für die Geschwindigkeit
  dmLoc($inc, $p, $la, $lo, $in); // Totmann (Issue #242): Anker der Bewegung, mv = Bewegungssensor der nativen App
  swLoc($inc, $la, $lo, $in); // Abgesuchte Strecken (Issue #243): Raster der Standortmeldungen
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
  dmEndAll($inc, (int)$p['user_id']); // Totmann (Issue #242)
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
 case 'incident/jmsg': // gemeinsamer Nachrichtenkanal (Issue #60): text; ohne Benachrichtigung, steht im Log aller verknüpften Einsätze
  $inc = activeIncident(); if (!$inc) fail('Kein aktiver Einsatz');
  if (!feature($inc, 'msg') || !((isActivePart($inc['id']) && canMessage($inc)) || canManage($inc))) fail('Du darfst im gemeinsamen Kanal nicht schreiben', 403);
  $t = trim((string)($in['text'] ?? '')); if ($t === '') fail('Bitte einen Text eingeben');
  out(['ok' => true, 'id' => fedJmsg($inc, mb_substr($t, 0, 2000))]);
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
 case 'incident/end':
  $inc = activeIncident(); if (!$inc || !canManage($inc)) fail('Nur Einsatzleitung, Administratoren oder die Person, die den Einsatz gestartet hat, können den Einsatz beenden', 403);
  if ((int)$inc['record']) setRec((int)$inc['id'], 0); // laufende Aufzeichnung endet mit dem Einsatz
  $db->prepare("UPDATE incidents SET ended_at=? WHERE id=?")->execute([$now, $inc['id']]);
  logev($inc['id'], $uid, 'end', 'hat den Einsatz beendet');
  wtClose($inc['id']); // laufende Wasserzeiten enden mit dem Einsatz (Issue #241)
  dmEndAll($inc); // Totmann (Issue #242)
  sosEndAll($inc, null, $uid, ' (Einsatzende)'); // Notruf (Issue #240)
  voiceCloseAll($inc['id']); voiceEnd($inc); // Funk (Issue #113): Konferenzräume schliessen, Aufbewahrung der Durchsagen gemäss Einsatztyp
  fedJointEnd($inc); // gemeinsamer Einsatz (Issue #60): beendet die auslösende Organisation, enden die verknüpften Einsätze der Partner mit
  if (feature($inc, 'hydro')) { $hid = (int)$inc['id']; after(fn() => hydroLog($hid, 'end')); } // Pegel und Abfluss am Einsatzende (Issue #125), nach der Antwort
  $fc = aarCfg()['fb']; if ($fc['on'] && in_array((int)kindOf($inc)['id'], $fc['kinds'], true) && fbPeople($inc['id'])) { $fn = fbRequest($inc, $fc['days'], null, null); alog('info', 'inc', 'Einsatzfeedback automatisch angefordert', ['id' => (int)$inc['id'], 'n' => $fn]); } // Issue #103
  $s = $db->prepare("SELECT user_id FROM participants WHERE incident_id=? AND mode<>'declined' AND left_at IS NULL AND user_id<>?"); $s->execute([$inc['id'], $uid]);
  pushEnd($inc, array_column($s->fetchAll(), 'user_id')); // Issue #174: Meldungen des Einsatzes auf den Geräten zurücknehmen, Teilnehmende erhalten «beendet» anstelle des Alarms
  out(['ok' => true]);

 /* ---------- Vorbereitete Übungen (Issue #29) ---------- */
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
  out(['incident' => $inc, 'anon' => $anon ? 1 : 0, 'forced' => $v === 2 || $va || $fa ? 1 : 0, 'view_anon' => $va, 'periods' => $per, 'participants' => $parts, 'track' => $tr['u'], 'rtrack' => $tr['r'], 'pois' => $pois, 'rescuees' => $res, 'externals' => $ext, 'marks' => $marks, 'flow' => $flow, 'status' => $rpa ? null : stReplay($id, $uidMap), 'sos' => array_map(fn($r) => [$uidMap[(int)$r['user_id']] ?? (int)$r['user_id'], (int)$r['at'], $r['ended_at'] === null ? null : (int)$r['ended_at'], $r['ack_at'] === null ? null : (int)$r['ack_at']], $q("SELECT user_id,at,ended_at,ack_at FROM sos WHERE incident_id=? ORDER BY id")), 'air' => airReplay($id), 'veh' => feature($inc, 'veh') || $db->query("SELECT 1 FROM vehicle_seen WHERE incident_id=" . (int)$id . " LIMIT 1")->fetch() ? vehReplay($id) : null, 'log' => $v && !myBtns()['log'] ? array_values(array_filter(logRows($id, true, $anon, $self), fn($l) => ($l['kind'] ?? '') === 'pls')) : logRows($id, true, $anon, $self), 'now' => $now] + mapsFor($inc['kind_id'])); // air: Helikopter (Issue #73); maps: Kartenanbieter des Einsatztyps (Issue #106)

 // Endgültig anonymisieren (Issue #54, nur Verwaltung, nur beendete Einsätze, nicht umkehrbar). Zwei getrennte Funktionen:
 // Replay: Einsatzkräfte im Replay ohne Verbindung zu den Konten (Bezeichnung, Einrückoption, Spezialrolle in rp_anon), Standortverläufe mit negativer ID,
 //   letzte Standorte der Teilnahmen gelöscht; das Replay zeigt danach auch Rettlinge, Externe und Log nur noch anonym. Einsatzprotokoll und Statistik bleiben (Statistik pro Person weiter personenbezogen, psRows).
 // Einsatzprotokoll: Log-Einträge und Nachrichten ohne Konto (Bezeichnung in actor, from_label, to_label), Namen im Text ersetzt, ebenso in der Alarmmeldung.
 case 'incident/replay/delete': need('anon'); // Aufzeichnung eines Einsatzes löschen (Standortverläufe und Zeiträume); Log, Nachrichten usw. bleiben
  $s = $db->prepare("SELECT * FROM incidents WHERE id=?"); $s->execute([(int)($in['id'] ?? 0)]); $inc = $s->fetch();
  if (!$inc) fail('Einsatz nicht gefunden', 404);
  if (!(int)$inc['recorded']) fail('Für diesen Einsatz gibt es keine Aufzeichnung');
  foreach (['track', 'rec_periods', 'air_track', 'vehicle_seen'] as $t) $db->prepare("DELETE FROM $t WHERE incident_id=?")->execute([$inc['id']]);
  if ($inc['ended_at'] !== null) { $db->prepare("UPDATE sos SET lat=NULL, lon=NULL WHERE incident_id=?")->execute([$inc['id']]); $db->prepare("UPDATE dman SET lat=NULL, lon=NULL WHERE incident_id=?")->execute([$inc['id']]); swAnon($inc['id'], true); } // Totmann (Issue #242) wie der Notruf, abgesuchte Strecken (Issue #243): Raster der Standorte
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
 case 'stats': need('stats', 'aar', 'aar_rel', 'aar_arch', 'archive'); // mit nur aar (After Action Review, Issue #55) ohne Log und Replay, die prüfen incView
  $rows = array_map(fn($r) => kindAdd(ints($r, ['id', 'alarm_at', 'ended_at', 'created_by', 'is_exercise', 'record', 'recorded', 'accepted', 'declined', 'first_accept', 'first_area', 'rp_anon', 'log_anon', 'view_anon', 'txt_anon', 'part_anon', 'aar_at', 'aar_st', 'aar_arch', 'aar_lock'])), $db->query(
   "SELECT i.id,i.message,i.alarm_at,i.ended_at,i.created_by,i.is_exercise,i.kind_id,i.invite,i.inv_groups,i.record,i.recorded,CASE WHEN i.rp_anon IS NULL THEN 0 ELSE 1 END rp_anon,i.log_anon,i.view_anon,i.txt_anon,i.part_anon,u.name creator,(SELECT a.updated FROM aar a WHERE a.incident_id=i.id) aar_at,(SELECT a.status FROM aar a WHERE a.incident_id=i.id) aar_st,(SELECT COUNT(*) FROM aar_arch r WHERE r.incident_id=i.id) aar_arch,CASE WHEN " . AAR_LOCK . " THEN 1 ELSE 0 END aar_lock,
     (SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode<>'declined') accepted,
     (SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode='declined') declined,
     (SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='accept') first_accept,
     (SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='area') first_area
    FROM incidents i LEFT JOIN users u ON u.id=i.created_by ORDER BY i.id DESC")->fetchAll());
  foreach ($rows as &$r) { $r['aufgebot'] = invInfo($r); unset($r['invite'], $r['inv_groups']); } unset($r); // Issue #90
  foreach ($rows as &$r) { $r['aar_seal'] = $r['aar_arch']; if (!can('aar_arch')) unset($r['aar_arch']); if (can('archive') && $r['ended_at']) $r['arch_snap'] = (int)(archInfo($r['id'])['created'] ?? 0) ?: null; } unset($r); // aar_seal: Review nur noch als PDF, sehen alle; das PDF selbst nur mit dem Recht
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
  out(['abs' => $abs, 'rules' => availRules($all ? null : $uid), 'incs' => $incs, 'plans' => $pl, 'skills' => $sk, 'checks' => chkCal($f, $t), 'all' => $all ? 1 : 0]);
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
  foreach (['user_uroles', 'push_subs', 'reach_dev', 'inc_group_members', 'absences', 'avail_rules', 'sessions', 'push_native', 'user_skills', 'ex_signups', 'fb_ans', 'doc_user', 'doc_ack_due', 'doc_view'] as $t) $db->prepare("DELETE FROM $t WHERE user_id=?")->execute([$id]); docSugUser($id);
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
      dmEndAll($inc, $id); // Totmann (Issue #242)
    }
    voiceKick($inc['id'], 'u' . $id); // Live-Konferenz (Issue #113)
  }
  out(['ok' => true]);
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
   'hydro' => hydroCfg(), 'hydro_num' => HYDRO_NUM, 'hydro_sources' => HYDRO_SOURCES, 'meteo' => meteoCfg(), 'meteo_num' => METEO_NUM, 'meteo_types' => array_map(fn($t) => $t[1], METEO_TYPES), 'meteo_lvl' => METEO_LVL, 'meteo_sources' => METEO_SOURCES, // Unwetterwarnungen (Issue #247)
   'flow' => flowCfg(), 'flow_num' => FLOW_NUM, // Pegel & Abfluss (Issue #125)
   'sym' => symCfg(), 'sym_sets' => array_map(fn($x) => ['name' => $x[0], 'note' => $x[1]], SYM_SETS), 'sym_all' => array_map('symPub', array_keys(SYMBOLS))] // Einsatzsymbole (Issue #146)
   + (can('cfg_map') ? ['postgis' => pgCfg() + ['pass_set' => setting('postgis_pass', '') !== '' ? 1 : 0, 'ext' => extension_loaded('pdo_pgsql') ? 1 : 0, 'ready' => pgReady() ? 1 : 0], 'postgis_ssl' => PG_SSL, 'postgis_default' => PG_DEFAULT,
     'pgapi' => pgaCfg() + ['key_set' => setting('pgapi_key', '') !== '' ? 1 : 0, 'curl' => function_exists('curl_init') ? 1 : 0, 'ready' => pgaReady() ? 1 : 0], 'pgapi_default' => PGA_DEFAULT, // PostGIS-API, ohne Key
     'water_order' => waterOrder(), 'water_src' => WATER_SRC, 'water_ready' => waterReady()] : [])); // Reihenfolge der Quellen fürs Gewässernetz // PostGIS (Issue #131), ohne Passwort
 /* ---------- Technisches Applikationslog (Issue #139) ---------- */
 /* Datenschutzauszug (Issue #199): Daten liefert der Server, PDF und ZIP entstehen im Browser; jeder Abruf eines Auszugs steht im Verlauf */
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
  if (isset($in['meteo'])) { setSetting('meteo', json_encode(meteoIn($in['meteo']))); @unlink(__DIR__ . '/data/meteo/warn.json'); } // Unwetterwarnungen (Issue #247)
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
  if (isset($in['reach'])) { if (!is_array($in['reach'])) fail('Ungültige Einstellung'); reachSave($in['reach']); } // Erreichbarkeit und Probealarm (Issue #308)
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
 case 'demo/places': // Demo-Modus «ohne Daten» (Issue #74): alle aktiven permanenten festen Standorte der Organisation mit Kategorien und Eigenschaften, für alle Angemeldeten, unabhängig von laufendem Einsatz und Funktion (dieselben Daten wie incident/state ohne Einsatz)
  out(['places' => array_values(array_map(fn($r) => array_diff_key($r, ['active' => 1]), array_filter(placesOf(null), fn($r) => $r['active']))), 'place_cats' => placeCats(), 'place_codes' => codeList(), 'place_props' => placeProps(), 'place_near_km' => placeNearKm()]);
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
    $db->prepare("INSERT INTO modes(code,name,share_location,active,lead_rights,counts,sec,tgt) VALUES(?,?,?,1,?,?,?,'pls')")->execute(['neu-' . bin2hex(random_bytes(6)), $nm, $sh, $lr, $co, $sc]);
    $id = (int)$db->lastInsertId(); $db->prepare("UPDATE modes SET code=? WHERE id=?")->execute(['m' . $id, $id]);
  }
  $tg = stModeIn($in, $old); if ($tg) $db->prepare("UPDATE modes SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($tg))) . " WHERE id=?")->execute([...array_values($tg), $id]); // Ziel und Anfangsstatus (Issue #306)
  out(['ok' => true]);
}
fail('Unbekannte Route', 404);
