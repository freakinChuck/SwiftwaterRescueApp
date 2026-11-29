# Swiftwater Rescue – Projektkontext für Claude Code

Sprache: Oberfläche, Code-Kommentare, Commits und Kommunikation auf Deutsch (Schweizer Rechtschreibung, «ss» statt «ß»). Die Oberfläche gibt es zusätzlich auf Englisch, Französisch und Italienisch (siehe «Mehrsprachigkeit»); Quelltexte bleiben deutsch.

**Details zu jeder Funktion (Routen, Tabellen, Einstellungen, Namen im Code, Issue-Nummern) stehen in `docs/TECHNIK.md`.** Vor Arbeiten an einer Funktion dort den Abschnitt suchen (`grep` nach Funktions-, Routen- oder Issue-Namen) und nach der Änderung nachführen. Anforderungen mit ID stehen in `docs/REQUIREMENTS.md`.

## Zweck
Web-App/PWA und native Apps für Einsatzgruppen der Wasserrettung: Alarmierung, Koordination und Lageübersicht bei Einsätzen (vermisste Person im Fliessgewässer). Grundlage ist die Anforderungsspezifikation «SwiftwaterRescue App Specs V0.1» vom 01.11.2026 (PDF, im Claude-Projekt «Swiftwater Rescue App»).

## Hosting und Technik
- Hosting-Vorgabe: cyon «Webhosting Single» (PHP, MySQL, LiteSpeed, keine WebSockets, kein Node-Dauerprozess). Alles muss dort laufen. Daneben lokales DEV auf IIS.
- Web: Vanilla JS ohne Build-Schritt, Bibliotheken nur von cdnjs bzw. jsDelivr (Leaflet, leaflet-rotate, protomaps-leaflet, JSZip, jsPDF, pdf.js, livekit-client, qrcodejs). Aktualisierung per Polling (4 s, `incident/state`).
- API: `api/index.php` (PHP, PDO), Routen über `?r=<route>`, Token im Header `X-Token`. Themen in eigenen Dateien (Liste und Muster in `docs/TECHNIK.md`, Abschnitt «Architektur»): zuerst dort suchen, `index.php` nur für Grundlagen, Anmeldung und übrige Routen lesen.
- Datenbank: Standard SQLite (`api/data/`, WAL-Modus), MySQL über DSN in `api/config.php` (nur Platzhalter-Passwort einchecken). Das Schema wird beim ersten Aufruf angelegt und per `ALTER TABLE` migriert (Migrationen schlagen bei vorhandenen Spalten still fehl; einmalige Migrationen mit Sperrzeile in `settings`).
- Lokal: `php -S localhost:8000 -t web`.

## Ordner und Dateien
- `web/` = Webroot (alle Pfade ohne `web/` liegen darin). **Neue Web-Dateien in `web/` und in `$files` von `scripts/deploy.ps1` aufnehmen**, nie in den Hauptordner.
  - `index.html` Einsatz-App mit Karte (Handy und Browser; Skripte nach Themen in `einsatz/<thema>.js`), `admin.html` Verwaltung (Skripte je Bereich in `admin/<bereich>.js`, Liste der Bereiche `NAV` in `admin/bereiche.js`) und «Meine Einsätze» (`#meine`), Kalender (`#kalender`), `public.html` öffentliche Ansicht, `funk.html` Gastseite Funk, `dok.html` Dokumente für Externe, `legal.html` Impressum/Lizenzen/Datenschutz, `hilfe.html` mit `hilfe/<Kapitel>.md` Bedienungsanleitung, `kennlinie.html`.
  - `common.js`/`common.css` gemeinsamer Code, `i18n.js` Übersetzung, `demo.js` Demo-Modus, `voice.js` Funk, `sos.js` Notruf, `cc.js` Einsatzkonzepte, `docs.js` Dokumente, `sw.js` Service Worker, `img/` (Symbole je System in `img/test/`, `img/prod/`; nie `icons/` nennen, cyon leitet `/icons/` um), `img/sym/` Einsatzsymbole, `i18n/` Wörterbücher.
- `mobile/app` native App (Flutter, Android und iOS, Paket `ch.swiftwaterrescue.app`, Details in `mobile/README.md`); Einsatz-App ganz nativ in `lib/inc/`, Verwaltung und «Meine Einsätze» in einer WebView (`openWeb`).
- `scripts/`: Deployment (`deploy.ps1`, `deploy-dev.ps1`, Vorlage `deploy.example.json`, lokale `deploy.*.json`), `postgis/` Gewässernetz und Objekte am Gewässer, `tiles/` eigene OSM-Karte (`web/tiles/osm.pmtiles` nie im Git), `hilfe/shots.mjs` Bildschirmfotos der Anleitung, `i18n/` Übersetzungswerkzeuge, `sounds/` Alarmtöne, `tests/`.
- `docs/`: `REQUIREMENTS.md`, `TECHNIK.md`, Konzepte in `docs/konzepte/<Issue>/`.
- `.github/workflows/`: `release.yml`, `mobile.yml` (Android und Aufruf von `ios.yml`), `ios.yml`, `testflight.yml`.

## Entscheide des Auftraggebers (Grundsätze)
- Karte im Vollbild, alle Bedienelemente im versteckten Menü (☰) bzw. als Kartenknöpfe und Seitenfenster. Standardkarte swisstopo **Luftbild**; Kartenanbieter bleiben leicht austauschbar (Katalog `MAP_SOURCES`, nur gratis und ohne Schlüssel).
- Funktionen sind je Einsatztyp ein- und ausschaltbar (`FEATURES`); Einsatztypen sind frei konfigurierbar. **Neue Unterscheidungen als Einstellung am Typ, nie als fester Fall.**
- Suchgebiet folgt dem Flusslauf (OSM-Gewässernetz, alle Arme), endet an Posten und Flusssperren; Rückfall Kreis um den PLS. Gewässernetz zuerst über den Server (PostGIS, PostGIS-API, Overpass, Cache), zuletzt direkt vom Gerät.
- Rechte der Einsatzleitung nur mit Teilnahme (Ausnahme Übungsleitung). Nachrichten nur an Teilnehmende; alle Teilnehmenden sehen alle Nachrichten, benachrichtigt werden die markierten Empfänger.
- Einen Einsatz ablehnen gibt es nicht mehr; der frühere BAFU-Vorschlag für die Fliessgeschwindigkeit wurde entfernt.
- Partnerorganisationen sind ein Verbund eigenständiger Server, **keine Mandantenfähigkeit**.

## Bei jeder Änderung nachführen
- Anforderungen in `docs/REQUIREMENTS.md` (neue mit nächster ID, geänderte anpassen, entfallene als «entfallen» stehen lassen) und Details in `docs/TECHNIK.md`.
- Bedienungsanleitung `hilfe/*.md` (neuer Bereich in `NAV` = neuer Abschnitt `{#schlüssel}` in `hilfe/verwaltung.md`); Bildschirmfotos bei sichtbaren Änderungen neu erzeugen (`node scripts/hilfe/shots.mjs`).
- Änderungen an der Einsatz-App auch in der nativen App (`mobile/app/lib/inc/`) nachführen.
- Neue Routen oder Felder der Einsatz-App in `demo.js` **und** `demo.dart` nachführen (sonst «Im Demo-Modus nicht verfügbar»); neue Symbole in `img/sym/`, in `SYMBOLS` und nach `mobile/app/assets/sym`.
- Neue oder geänderte Texte übersetzen: `python3 scripts/i18n/extract.py --missing -v`, Übersetzungen nach `scripts/i18n/manual.json` bzw. `scripts/i18n/work/`, dann `python3 scripts/i18n/merge.py …` (schreibt `web/i18n` und `mobile/app/assets/i18n`). Neue Dart-Dateien mit Texten: material `hide Text` und `import 'i18n.dart'` (`scripts/i18n/dart_wrap.py`). Neue Web-Seiten binden `i18n.js` als erstes Skript ein. Benutzerinhalte mit `translate="no"`.
- Neue Funktion in `FEATURES` und ihre Routen in `FEATURE_ROUTES`; neues Recht in `PERMS` (Verwaltungsrechte auch in `ADMIN_PERMS` und `_adminPerms` in `inc/menu.dart`).
- Neue Einstellung als Unterpunkt in `NAV` mit Recht in `NAV_PERM` und `SETTING_PERMS` im Server; neue Listen mit `ent()`, neue Einstellungen mit einer Speicherleiste `sbar`.
- Neue Bibliotheken, Datenquellen, externe Dienste oder gespeicherte Personendaten in `legal.html` (Route `legal`) nachführen.
- Neue Tabellen in `DSAR_TABLES`, neue Personendaten in `dsarUser`, geheime Einstellungen in `DSAR_SECRET`/`DSAR_HIDE`; Tabellen mit `incident_id` in `PURGE_INC_TABLES`.
- Neue externe Dienste und wichtige Abläufe mit `alog` protokollieren, nie Passwörter, Schlüssel, Standorte oder Einsatzinhalte.
- Neue Abrufe zu einstellbaren Adressen über `netCheck`; neue curl-Aufrufe mit `CURL_CA` (Windows/IIS hat sonst keine Zertifikatsliste), ohne `curl_close` (veraltet ab PHP 8.5, Ausgabe zerstört das JSON).
- Neue Kartenanbieter in `MAP_SOURCES` und mit Host in `TILE` in `sw.js`; neue Kartenelemente in `VIEW` (`common.js`).
- Neue Alarmtöne: Funktion in `scripts/sounds/gen.py`, Eintrag in `alarmSounds` und `ALARM_SOUNDS`, `_ver` erhöhen.
- Neue Anzeigen von Geschwindigkeiten über `fmtSpd`/`fmtKmh` (Web) bzw. `IncStore.spd` (nativ); gespeichert wird in m/s.
- Neue terminliche Angaben im Kalender (Route `calendar`); neue Personenlisten der Verwaltung mit `nmG`.

## Arbeitsteilung mit Subagenten
Routinearbeit läuft über die Projekt-Agenten in `.claude/agents/` auf einem günstigeren Modell. Diese Regel ist ein ausdrücklicher Auftrag des Benutzers: Die Agenten werden ohne Rückfrage eingesetzt, sobald der Fall eintritt.
- `uebersetzung` (Sonnet): **immer**, sobald eine Änderung neue oder geänderte sichtbare Texte enthält, vor dem Commit. Auftrag: welche Dateien betroffen sind.
- `doku` (Sonnet): **immer** nach einer Änderung an Funktionen oder Bedienung, vor dem Commit, für `docs/REQUIREMENTS.md`, `docs/TECHNIK.md`, `hilfe/*.md` und `legal.html`. Auftrag: was geändert wurde (Dateien, Routen, Einstellungen, Issue). Ergebnis prüfen, Bildschirmfotos danach selbst erzeugen.
- `deploy-dev` (Haiku): **immer** nach jedem Push auf einen PR-Branch (`-Pr <Nummer>`) und nach jedem Merge in `main` (`testbase`).
- `suche` (Haiku): für breitere Such- und Verständnisfragen über mehrere Dateien, wenn nur das Ergebnis gebraucht wird. Eine einzelne bekannte Stelle direkt mit Grep lesen, das ist billiger.
- Nicht delegieren: Entwurf und Umsetzung von Code, Sicherheitsfragen, Entscheide, Deployments aufs Test- oder Produktivsystem. Ergebnisse der Agenten vor dem Commit kurz prüfen (`git diff`).

## Grosse Dateien
- Die Hauptdateien sind sehr gross (`api/index.php`, `common.js`, `docs/TECHNIK.md`; `mobile/app/lib/inc/map_page*.dart` und `store*.dart` sind in `part`-Dateien aufgeteilt, siehe `mobile/README.md`). Nie ganz lesen: zuerst mit `grep` (Funktions-, Routen- oder Variablenname) die Stelle suchen, dann nur den Bereich mit `offset`/`limit` lesen. Ebenso Wörterbücher (`web/i18n/*.json`), `web/changes.json` und `docs/REQUIREMENTS.md` nur gezielt durchsuchen.

## Konventionen im Code
- Hinweise und Fehler mit `toast(text, kind)`, Rückfragen mit `if(!await ask('Frage?\n\nErklärung'))return;`, Formulare mit `dlg`, Text zum Kopieren `showCopy`. **Nie `alert()`, `confirm()` oder `prompt()`.**
- Benutzerwerte in HTML-Templates immer über `esc()` (maskiert auch `'`; Kopien in `hilfe.html`, `demo.js` `H`, `admin/aar.js` `X`). In `style`- und URL-Attributen zusätzlich prüfen: Farben über `hexCol` bzw. `/^#[0-9a-f]{3,8}$/i`, Bilder nur `data:image/` (`imgOk`), Links nur `https?:`.
- Berechtigungen immer serverseitig prüfen (`can()`/`need()`), das Frontend blendet nur aus.
- Server liefert Zahlen als Zahlen (`ints()`, Float-Casts); MySQL liefert sonst Strings, was im JS zu falschen Wahrheitswerten führt.
- Keine Neuzeichnung des Menüs, solange ein Eingabefeld Fokus hat oder das Formular «Einsatz starten» offen ist (`draw()`-Guards); bei Änderungen am Polling darauf achten.
- Keine globalen Variablen mit dem Namen einer Element-ID über `window.<name>` ansprechen (der Browser liefert sonst das Element, z. B. `window.msgs` = `#msgs`).
- Zwischenspeicher: `.htaccess` setzt `no-cache` für HTML/JS/CSS, Skripte mit `?v=…` (im Repo `?v=0`, `deploy.ps1` setzt die Build-Kennung ein, auch in `sw.js`). Sonst laden Handys ein altes `common.js` zu einem neuen `index.html`. Die API läuft nie über den Service Worker.
- Einsatz-App scrollt und zoomt als Seite nie (`html,body{overflow:hidden}`); Eingabefelder am Handy mind. 16 px.
- Native App: Inhalte nahe am Rand in `SafeArea`; Dialoge nach einer Punktwahl über `MapCtl.ctx`; `pubspec.yaml`-Version nicht von Hand ändern.
- Statements, deren Ergebnis bis zum Ende des Requests liegen bleibt, mit `closeCursor()` schliessen (SQLite sperrt sonst andere Anfragen).
- IIS ersetzt Antworten ab Status 400 durch eigene Fehlerseiten; `api/web.config` gibt sie mit `existingResponse="PassThrough"` weiter.
- Begriffe: «Geodaten» = Daten aus OpenStreetMap (Gewässernetz und Objekte am Gewässer); «Gewässernetz» nur für die Wasserläufe (Suchgebiet, Flussdistanz). «Markierungen» heissen intern `pois`.

## Release und Deployment
- Neue Version nur über den Workflow «Release» auf `main` (setzt `VERSION`, `web/changes.json`, Tag `vX.Y.Z`, startet die App-Pipeline). App-Builds: `main` → TestFlight / Google Play «interner Test», Tag `v*` → App Store / Google Play «Alpha». Build-Nummer `BUILD_BASE` nie verkleinern.
- Jeder offene PR kommt nach jeder Änderung ins lokale DEV (`scripts/deploy-dev.ps1 -Pr <Nummer>`, Ordner `C:\inetpub\swiftwaterdev\<PR>`). Der Ordner `testbase` zeigt `origin/main` (`-Testbase`, nach jedem Merge nachführen) und ist die Datenbankbasis neuer PR-Ordner.
- Aufs Testsystem (`scripts/deploy.ps1`) kommt nur `origin/main` nach dem Merge, keine PR-Branches. Das Produktivsystem nur auf ausdrücklichen Auftrag ab dem Tag (`deploy.ps1 -Ref vX.Y.Z`).
- Geheimnisse nie committen (`api/config.php` mit echten Zugangsdaten, Firebase-Dienstkonto, `deploy.*.json`).

## Stand und bekannte Lücken
- Kritischer Alarm in der Web-App: rote Benachrichtigung mit Ton, solange die App offen ist, sonst Web-Push; «Nicht stören» und Lautlos umgeht nur die native App. iPhone/iPad: Web-Push nur als installierte App (ab iOS 16.4).
- Parallele Einsätze: Der Demo-Modus bleibt bei einem Einsatz; die Überwachung der nativen App meldet Nachrichten und Durchsagen nur für den eigenen (sonst den neusten) Einsatz.
- Nativ fehlen: Vektorkarten (`vector_map_tiles` braucht flutter_map 7), Gross-Modus des Logs, AI-Chat, AI-Modus «Begleitend», PushToTalk-Framework und CallKit.
- Gewässerwahl am PLS: nächstgelegener Wasserlauf, nicht korrigierbar. Auswahlschritt wäre sinnvoll.
- Offen/Ideen: PLS auf Markierung verschieben, Einsatzarchiv-Export, Sperre für entfernte Personen.
