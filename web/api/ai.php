<?php
// AI-Assistent (Issue #111)
// Ausgelagert aus index.php und dort ganz am Anfang eingebunden: nur Konstanten und Funktionen, die Routen stehen in aiRoute() (vor dem switch aufgerufen).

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
      if ($t && $t['ll']) { $o['at'] = $t['label']; $sd = is_numeric($e['side_m'] ?? null) ? max(-300, min(300, (float)$e['side_m'])) : 0.0; $rv = $e['river_m'] ?? null;
        // am Gewässer: Fliessdistanz ab dem Bezugspunkt entlang des Gewässernetzes, dazu Abstand von der Flussmitte
        if (is_numeric($rv)) { $rv = max(-30000, min(30000, (float)$rv)); $G = aiRivNet($t['ll'][0], $t['ll'][1], abs($rv) + 500); $sn = $G ? aiRivSnap($G, $t['ll'][0], $t['ll'][1]) : null;
          if ($sn) { [$wi, $s, $dn] = aiRivWalk($G, $sn[0], $sn[1], $rv); $o['ll'] = aiRivSide($G, $wi, $s, $sd); $o['riv'] = (int)round($rv < 0 ? -$dn : $dn); $o['side'] = (int)round($sd);
            $o['short'] = $dn < abs($rv) - 50 ? 1 : 0; $o['water'] = $G['w'][$wi]['name']; }
          else $o['nonet'] = $G ? 'far' : 'net'; }
        if (!$o['ll']) { $ea = max(-30000, min(30000, (float)($e['east_m'] ?? 0))); $no = max(-30000, min(30000, (float)($e['north_m'] ?? 0)));
          $la = $t['ll'][0] + $no / 111320; $o['ll'] = [round($la, 6), round($t['ll'][1] + $ea / (111320 * cos(deg2rad($la))), 6)];
          // PLS und Rettlinge liegen im oder am Wasser: nahe am Gewässer auf die Flussmitte (bzw. side_m daneben) ziehen
          if (in_array($k, ['pls', 'res', 'seen'], true) && ($G = aiRivNet($o['ll'][0], $o['ll'][1], AI_RIV_SNAP)) && ($sn = aiRivSnap($G, $o['ll'][0], $o['ll'][1]))) {
            $o['ll'] = aiRivSide($G, $sn[0], $sn[1], $sd); $o['snap'] = 1; $o['side'] = (int)round($sd); $o['water'] = $G['w'][$sn[0]]['name']; } }
        $k0 = cos(deg2rad($t['ll'][0])) * 111320; $o['east_m'] = (int)round(($o['ll'][1] - $t['ll'][1]) * $k0); $o['north_m'] = (int)round(($o['ll'][0] - $t['ll'][0]) * 111320); } }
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
// Lage am Gewässer für die Übungsvorbereitung: Gewässernetz wie beim Suchgebiet (waterNet), Wege in Zeichenrichtung = flussabwärts (Konvention in OpenStreetMap).
// Die AI kennt das Gelände nicht; statt Versatz nach Himmelsrichtung gibt sie Fliessdistanz und Seite an, der Server folgt dem Gewässer (Test scripts/tests/ai_river.php).
const AI_RIV_SNAP = 300; // m: so weit darf ein Punkt höchstens vom Gewässer entfernt sein
const AI_RIV_RANK = ['river' => 0, 'canal' => 1, 'stream' => 2];
// Wege als Linien mit aufsummierter Länge, Knotenverzeichnis für Zusammenflüsse und Gabelungen: ['w' => [{ww, name, p, c, n, bb}], 'at' => {Knoten: [[Weg, Index]]}] oder null
function aiRivGraph($els) { $W = []; $at = [];
  foreach (is_array($els) ? $els : [] as $x) { $g = $x['geometry'] ?? null; $nd = $x['nodes'] ?? null; $ww = (string)($x['tags']['waterway'] ?? '');
    if (!is_array($g) || !is_array($nd) || count($g) < 2 || count($g) !== count($nd) || !isset(AI_RIV_RANK[$ww])) continue;
    $p = []; $c = []; foreach (array_values($g) as $i => $q) { $p[] = [(float)$q['lat'], (float)$q['lon']]; $c[] = $i ? $c[$i - 1] + hav($p[$i - 1][0], $p[$i - 1][1], $p[$i][0], $p[$i][1]) : 0.0; }
    $la = array_column($p, 0); $lo = array_column($p, 1); $wi = count($W); $nd = array_values($nd);
    $W[] = ['ww' => $ww, 'name' => trim((string)($x['tags']['name'] ?? '')), 'p' => $p, 'c' => $c, 'n' => $nd, 'bb' => [min($la), max($la), min($lo), max($lo)]];
    foreach ($nd as $i => $id) $at[(string)$id][] = [$wi, $i]; }
  return $W ? ['w' => $W, 'at' => $at] : null; }
// Gewässernetz um einen Punkt (Umkreis mindestens $need m), je Request zwischengespeichert; null = nicht erreichbar oder leer
function aiRivNet($la, $lo, $need) { static $N = []; $need = min(30000, max(1000, $need));
  foreach ($N as [$a, $b, $r, $G]) if (hav($a, $b, $la, $lo) + $need <= $r) return $G;
  $r = 30000; foreach ([3000, 6000, 12000, 20000] as $x) if ($need <= $x) { $r = $x; break; }
  try { $G = aiRivGraph(waterNet(['around' => [$r, $la, $lo]])); } catch (Throwable $e) { $G = null; }
  $N[] = [$la, $lo, $r, $G]; return $G; }
// nächster Punkt auf dem Gewässer (Bäche erst, wenn sie mehr als 40 m näher sind als ein Fluss oder Kanal): [Weg, Distanz entlang des Wegs, Abstand] oder null
function aiRivSnap($G, $la, $lo, $max = AI_RIV_SNAP) { $k = cos(deg2rad($la)) * 111320; $dla = $max / 111320; $dlo = $max / $k; $best = null; $bs = INF;
  foreach ($G['w'] as $wi => $w) { [$a, $b, $c, $d] = $w['bb']; if ($la < $a - $dla || $la > $b + $dla || $lo < $c - $dlo || $lo > $d + $dlo) continue;
    $pen = $w['ww'] === 'stream' ? 40 : 0; $p = $w['p'];
    for ($i = 0, $n = count($p) - 1; $i < $n; $i++) { $ax = ($p[$i][1] - $lo) * $k; $ay = ($p[$i][0] - $la) * 111320; $dx = ($p[$i + 1][1] - $p[$i][1]) * $k; $dy = ($p[$i + 1][0] - $p[$i][0]) * 111320;
      $q = $dx * $dx + $dy * $dy; $t = $q > 0 ? max(0, min(1, -($ax * $dx + $ay * $dy) / $q)) : 0; $dd = hypot($ax + $t * $dx, $ay + $t * $dy);
      if ($dd <= $max && $dd + $pen < $bs) { $bs = $dd + $pen; $best = [$wi, $w['c'][$i] + $t * ($w['c'][$i + 1] - $w['c'][$i]), $dd]; } } }
  return $best; }
// Punkt und Fliessrichtung (Einheitsvektor [Ost, Nord]) an der Stelle $s des Wegs
function aiRivAt($G, $wi, $s) { $w = $G['w'][$wi]; $c = $w['c']; $p = $w['p']; $n = count($p) - 1; $i = 0; while ($i < $n - 1 && $c[$i + 1] < $s) $i++;
  $L = $c[$i + 1] - $c[$i]; $t = $L > 0 ? max(0, min(1, ($s - $c[$i]) / $L)) : 0;
  $la = $p[$i][0] + $t * ($p[$i + 1][0] - $p[$i][0]); $lo = $p[$i][1] + $t * ($p[$i + 1][1] - $p[$i][1]);
  $e = ($p[$i + 1][1] - $p[$i][1]) * cos(deg2rad($la)); $no = $p[$i + 1][0] - $p[$i][0]; $h = hypot($e, $no) ?: 1.0; return [[$la, $lo], [$e / $h, $no / $h]]; }
// Punkt $sd m neben der Flussmitte (positiv = rechts in Fliessrichtung), gerundet [lat, lon]
function aiRivSide($G, $wi, $s, $sd) { [[$la, $lo], [$e, $no]] = aiRivAt($G, $wi, $s); $la2 = $la - $e * $sd / 111320;
  return [round($la2, 6), round($lo + $no * $sd / (111320 * cos(deg2rad($la))), 6)]; }
// Fliessdistanz $d ab [Weg, s] gehen (positiv = flussabwärts); an Zusammenflüssen und Gabelungen weiter auf dem Gewässer mit gleichem Namen, sonst dem grössten.
// Rückgabe [Weg, s, gegangene Meter, Abschnitte [[Weg, von, bis, Distanz bei von]]]; endet das Netz früher, bleibt es dort stehen
function aiRivWalk($G, $wi, $s, $d) { $down = $d >= 0; $rem = abs($d); $done = 0.0; $seen = [$wi => 1]; $path = [];
  for ($guard = 0; $guard < 1000; $guard++) { $w = $G['w'][$wi]; $to = $down ? min(end($w['c']), $s + $rem) : max(0.0, $s - $rem);
    $path[] = [$wi, min($s, $to), max($s, $to), $down ? $done : $done + abs($to - $s)]; $st = abs($to - $s); $done += $st; $rem -= $st; $s = $to; if ($rem <= 0.01) break;
    $node = (string)($down ? end($w['n']) : $w['n'][0]); $best = null; $bk = null;
    foreach ($G['at'][$node] ?? [] as [$wj, $ix]) { if (isset($seen[$wj]) || ($down ? $ix >= count($G['w'][$wj]['n']) - 1 : $ix <= 0)) continue;
      $x = $G['w'][$wj]; $key = [$w['name'] !== '' && $x['name'] === $w['name'] ? 0 : 1, AI_RIV_RANK[$x['ww']]];
      if ($bk === null || $key < $bk) { $bk = $key; $best = [$wj, $x['c'][$ix]]; } }
    if (!$best) break; [$wi, $s] = $best; $seen[$wi] = 1; }
  return [$wi, $s, $done, $path]; }
function aiKm($m) { return $m >= 1000 ? number_format($m / 1000, 1, '.', '') . ' km' : (int)(round($m / 10) * 10) . ' m'; }
// Lage der Bezugspunkte am Gewässer für den Prompt (höchstens 60, im Umkreis von 20 km um die Elemente der Übung bzw. alle Bezugspunkte):
// [{Schlüssel: Text}, [Zeilen mit Fliessdistanzen flussabwärts]] oder null (kein Gewässernetz)
function aiRivRefs($refs) { $R = array_filter($refs, fn($r) => !empty($r['ll'])); if (!$R) return null;
  $B = array_filter($R, fn($k) => $k[0] === 'E', ARRAY_FILTER_USE_KEY) ?: $R;
  $cl = array_sum(array_map(fn($r) => $r['ll'][0], $B)) / count($B); $co = array_sum(array_map(fn($r) => $r['ll'][1], $B)) / count($B);
  $D = []; foreach ($R as $k => $r) { $d = hav($cl, $co, $r['ll'][0], $r['ll'][1]); if ($d <= 20000) $D[$k] = $d; } asort($D); $D = array_slice($D, 0, 60, true); if (!$D) return null;
  $G = aiRivNet($cl, $co, max($D) + 3000); if (!$G) return null;
  $T = []; $S = []; $dirs = ['N', 'NO', 'O', 'SO', 'S', 'SW', 'W', 'NW'];
  foreach ($D as $k => $_) { [$la, $lo] = $R[$k]['ll']; $sn = aiRivSnap($G, $la, $lo); if (!$sn) { $T[$k] = 'kein Gewässer im Umkreis von ' . AI_RIV_SNAP . ' m'; continue; }
    [$wi, $s, $dd] = $sn; $w = $G['w'][$wi]; [$pt, $dir] = aiRivAt($G, $wi, $s);
    $a = aiRivWalk($G, $wi, $s, -150); $b = aiRivWalk($G, $wi, $s, 150); [$pa] = aiRivAt($G, $a[0], $a[1]); [$pb] = aiRivAt($G, $b[0], $b[1]);
    $bear = fmod(atan2(($pb[1] - $pa[1]) * cos(deg2rad($la)), $pb[0] - $pa[0]) * 180 / M_PI + 360, 360);
    $kx = cos(deg2rad($la)) * 111320; $side = ($lo - $pt[1]) * $kx * $dir[1] - ($la - $pt[0]) * 111320 * $dir[0]; // Skalarprodukt mit «rechts» = [Nord, -Ost]
    $T[$k] = ['river' => 'am Fluss', 'canal' => 'am Kanal', 'stream' => 'am Bach'][$w['ww']] . ($w['name'] !== '' ? ' «' . $w['name'] . '»' : '')
      . ($dd < 10 ? ', auf der Flussmitte' : sprintf(', %d m %s der Flussmitte', round($dd), $side > 0 ? 'rechts' : 'links')) . ', fliesst nach ' . $dirs[(int)round($bear / 45) % 8];
    $S[$k] = [$wi, $s]; }
  $down = []; $up = [];
  foreach ($S as $k => [$wi, $s]) { $path = aiRivWalk($G, $wi, $s, 15000)[3]; $L = [];
    foreach ($S as $k2 => [$wj, $sj]) { if ($k2 === $k) continue;
      foreach ($path as [$pw, $f, $t, $cum]) if ($pw === $wj && $sj >= $f - 1 && $sj <= $t + 1) { $x = $cum + max(0, $sj - $f); if ($x > 20) $L[$k2] = $x; break; } }
    asort($L); $down[$k] = $L; foreach ($L as $k2 => $_) $up[$k2] = 1; }
  $lines = []; foreach ($down as $k => $L) if ($L && !isset($up[$k])) $lines[] = "- ab [$k]: " . implode(', ', array_map(fn($k2, $x) => "[$k2] " . aiKm($x), array_keys(array_slice($L, 0, 15, true)), array_slice($L, 0, 15, true)));
  return [$T, array_slice($lines, 0, 20)]; }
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
    // Lage am Gewässer je Bezugspunkt und Fliessdistanzen dazwischen (aiRivRefs); ohne Gewässernetz wie bisher nur Koordinaten
    $RV = aiRivRefs($refs); $ri = fn($key) => isset($RV[0][$key]) ? ' (' . $RV[0][$key] . ')' : '';
    $pt = implode("\n", array_map(fn($r) => '- [P' . $r['id'] . '] ' . $r['name'] . ($r['descr'] ? ', ' . $r['descr'] : '') . sprintf(', Standort %.5F, %.5F', $r['lat'], $r['lon']) . $ri('P' . $r['id'])
      . (($q = array_values(array_intersect_key($pn, array_flip($r['props'])))) ? ', Eigenschaften: ' . implode(', ', $q) : '')
      . implode('', array_map(fn($v, $n) => sprintf('; [P%dN%d] Navigationspunkt %s %.5F, %.5F', $r['id'], $n + 1, $v['note'] ? '«' . $v['note'] . '»' : '', $v['lat'], $v['lon']) . $ri('P' . $r['id'] . 'N' . ($n + 1)), $r['nav'], array_keys($r['nav']))), $fp));
    $el = array_map(fn($j) => '- [E' . $j['id'] . '] ' . (EX_KINDS[$j['kind']] ?? $j['kind']) . ': ' . $j['label'] . ($j['name'] ? ', Name ' . $j['name'] : '') . ($j['descr'] ? ', ' . $j['descr'] : '') . ($j['lat'] !== null ? sprintf(', Standort %.5F, %.5F', $j['lat'], $j['lon']) . $ri('E' . $j['id']) : '') . ($j['auto'] !== null ? ', automatisch ' . (int)$j['auto'] . ' min nach dem Start' : ', Freigabe von Hand') . ((int)$j['ago'] ? ', PLS ' . (int)$j['ago'] . ' min vor der Freigabe' : '') . ($j['msg'] ? ', Meldung: ' . $j['msg'] : '') . ($j['released'] !== null ? ' (bereits freigegeben)' : ''), $J);
    $dt = "Übung (Einsatztyp «{$k['name']}»): {$pl['title']}\nAufgebotsmeldung: " . ($pl['message'] ?: '–') . "\nSpezialrollen: " . (implode(', ', $roles) ?: '–') . "\n\nBisherige Elemente (Arten: " . implode(', ', EX_KINDS) . "):\n" . ($el ? implode("\n", $el) : '– (noch keine)') . "\n\nFeste Standorte:\n" . ($pt ?: '–')
      . ($RV ? "\n\nFliessdistanzen flussabwärts zwischen den Bezugspunkten (entlang des Gewässernetzes):\n" . ($RV[1] ? implode("\n", $RV[1]) : '– (keine Bezugspunkte am selben Gewässer)') : "\n\nGewässernetz nicht verfügbar: Lage am Gewässer und Fliessrichtung unbekannt.");
    if (!empty($in['chat'])) return ['p' => '', 'data' => $dt, 'ctx' => (string)$k['id'], 'inc' => null, 'c' => null, 'cv' => null, 'role' => null, 'x' => []];
    $p = "Hilf bei der Vorbereitung einer Übung mit Vorschlägen für weitere Elemente. Antworte nur mit einem JSON-Objekt, ohne Text davor oder danach:\n"
      . "{\"text\": \"Hinweise zum Ablauf und zu Lernzielen, höchstens 200 Wörter\", \"elements\": [höchstens 8 neue Elemente in der Reihenfolge des Ablaufs]}\n"
      . "Jedes Element: {\"key\": \"N1\" (eigene Kennung N1, N2 …), \"kind\": \"pls|res|seen|ext|extdel\", \"label\": \"Bezeichnung\", \"name\": \"Name (bei res, ext und seen mit of new)\", \"descr\": \"Beschreibung (res, seen, ext)\", "
      . "\"at\": \"Bezugspunkt: E… (bestehendes Element), P… (fester Standort) oder N… (früheres neues Element)\", \"river_m\": Fliessdistanz in Metern entlang des Gewässers ab dem Bezugspunkt (positiv = flussabwärts, negativ = flussaufwärts), \"side_m\": Abstand von der Flussmitte in Metern (positiv = rechts, negativ = links in Fliessrichtung; 0 = im Wasser), "
      . "\"east_m\"/\"north_m\": nur abseits des Gewässers statt river_m: Meter nach Osten bzw. Norden (negativ = Westen bzw. Süden), "
      . "\"of\": \"bei seen: gesichteter Rettling (E…/N… eines Elements res oder seen) oder new (neuer Rettling) oder unk (unbekannter Rettling); bei extdel: die externe Einsatzkraft (E…/N… eines Elements ext), dann ohne at\", "
      . "\"role\": \"Spezialrolle aus der Liste (nur ext)\", \"abbr\": \"Kürzel bis 4 Zeichen (nur ext)\", \"auto\": Minuten nach dem Start für die automatische Freigabe oder null (von Hand), \"ago\": PLS-Zeitpunkt in Minuten vor der Freigabe oder null (nur pls, res, seen), \"msg\": \"Meldung an die Teilnehmenden bei der Freigabe\"}\n"
      . "Arten: pls = PLS des Einsatzes setzen oder verschieben, res = neuer vermisster Rettling mit eigenem PLS, seen = Rettling gesichtet (neuer PLS), ext = externe Einsatzkraft (z. B. Posten einer anderen Organisation), extdel = externe Einsatzkraft abziehen. "
      . "Standorte immer relativ zu einem Bezugspunkt, keine Koordinaten und keine erfundenen Ortsnamen; ohne Bezugspunkt at weglassen. "
      . ($RV ? "Am Gewässer immer mit river_m und side_m (der Server folgt dem Gewässernetz, auch über Zusammenflüsse): PLS und Rettlinge (pls, res, seen) liegen im Wasser (side_m 0) oder am Ufer (je nach Breite des Gewässers ca. 10–40 m), "
          . "Posten (ext) am Ufer oder auf einer Brücke (Bezugspunkt der Brücke, river_m 0). Eine Sichtung liegt flussabwärts vom PLS ihres Rettlings, die Fliessdistanz ist etwa Treibgeschwindigkeit (je nach Gewässer 0.5–2 m/s) mal Zeit seit dem PLS. "
          . "Nutze die Lage der Bezugspunkte und die Fliessdistanzen oben (z. B. Sichtung zwischen zwei Posten, Posten flussaufwärts vor einer Flusssperre); Bezugspunkte ohne Gewässer nur mit east_m/north_m."
        : "Die Fliessrichtung ist nicht bekannt: leite sie aus den bestehenden Elementen ab, sonst kleine Abstände (bis ca. 1 km) mit east_m/north_m.") . "\n\n$dt$wish";
    return ['p' => $p, 'data' => $dt, 'ctx' => (string)$k['id'], 'inc' => null, 'c' => null, 'cv' => null, 'role' => null, 'x' => ['key' => 'p' . (int)$pl['id'], 'refs' => $refs]]; }
  if ($fn === 'stats') { need('stats'); $rows = $db->query("SELECT i.id,i.kind_id,i.alarm_at,i.ended_at,(SELECT COUNT(*) FROM participants p WHERE p.incident_id=i.id AND p.mode<>'declined') acc,(SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='accept') fa,(SELECT MIN(ts) FROM incident_log l WHERE l.incident_id=i.id AND l.kind='area') far,(SELECT COUNT(*) FROM rescuees r WHERE r.incident_id=i.id AND r.removed IS NULL) res,(SELECT COUNT(*) FROM rescuees r WHERE r.incident_id=i.id AND r.removed IS NULL AND r.rescued_at IS NOT NULL) rsd FROM incidents i WHERE i.ended_at IS NOT NULL ORDER BY i.id DESC LIMIT 200")->fetchAll();
    if (!$rows) fail('Es gibt noch keine beendeten Einsätze');
    $L = array_map(fn($r) => '- ' . kindOf($r)['name'] . ' ' . aiT($r['alarm_at']) . ', Dauer ' . aiDur($r['ended_at'] - $r['alarm_at']) . ', ' . (int)$r['acc'] . ' Einsatzkräfte' . ($r['fa'] ? ', erste Annahme nach ' . aiDur($r['fa'] - $r['alarm_at']) : '') . ($r['far'] ? ', Suchgebiet nach ' . aiDur($r['far'] - $r['alarm_at']) : '') . ((int)$r['res'] ? ', Rettlinge ' . (int)$r['res'] . ' (gerettet ' . (int)$r['rsd'] . ')' : ''), $rows);
    $dt = "Beendete Einsätze (neueste zuerst, heute ist " . aiT($now) . ", Einsatztyp am Anfang jeder Zeile):\n" . implode("\n", $L);
    $p = "Werte diese Einsatzstatistik in Worten aus (ohne Personen): Anzahl und Entwicklung je Einsatztyp, Reaktionszeiten (Alarm bis erste Annahme, bis Suchgebiet), Anzahl Einsatzkräfte, Auffälligkeiten und Anregungen. Die Einsatztypen getrennt betrachten (Übungen nicht mit scharfen Einsätzen vermischen). Höchstens 300 Wörter.\n\n$dt$wish";
    return ['p' => $p, 'data' => $dt, 'ctx' => 'adm', 'inc' => null, 'c' => null, 'cv' => null, 'role' => null, 'x' => ['key' => 's']]; }
  fail('Unbekannte Funktion'); }

// Routen: ai/cfg, ai/cfg/save, ai/test, ai/ask
// Die Fälle stehen unverändert wie im switch von index.php; global = dieselben Variablen wie dort, ohne passenden Fall zurück zum switch.
function aiRoute($route) { global $AI_CFG, $a, $ab, $an, $auto, $b, $c, $cached, $cfg, $ck, $ctx, $cv, $db, $deliver, $e, $f, $fn, $fu, $hash, $in, $incId, $j, $k, $last, $m, $mode, $model, $msgs, $now, $o, $prompt, $q, $r, $s, $sys, $t, $t0, $tok, $ts, $txt, $u, $v, $w, $x;
 switch ($route) {
 default: return;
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

 }
 fail('Unbekannte Route', 404);
}
