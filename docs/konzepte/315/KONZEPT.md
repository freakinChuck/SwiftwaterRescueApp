# Konzept: Neubau auf .NET und Angular (Issue #315)

Version 2 vom 05.12.2026, Entwurf. Grundlage: Issue #315 («Die Architektur der Software soll auf .NET Core und Angular-Frontend umgestellt werden. Dabei soll der Code nach einer professionellen Struktur erstellt werden.») und das Interview mit dem Auftraggeber vom 05.12.2026 (Zusammenfassung im [Kommentar im Issue](https://github.com/freakinChuck/SwiftwaterRescueApp/issues/315#issuecomment-7444176843)). Version 2 nimmt die Antworten auf die offenen Punkte aus einem zweiten Interview vom selben Tag auf (Entscheide 12 bis 20).

Weitere Dokumente:
- [FACHGEBIETE.md](FACHGEBIETE.md): Aufteilung in Module, Zuordnung der heutigen Tabellen, Dateien und Anforderungen, Reihenfolge der Umsetzung
- [adr/](adr/): Architekturentscheide (ADR 0001 bis 0013)

## 1. Ziel und Rahmen

**Ziel.** Die Plattform wird als Neubau mit **ASP.NET Core** (Backend) und **Angular** (Web) umgesetzt. Der Auftraggeber soll den Code selbst lesen, prüfen und warten können. Der Code soll gut lesbar aufgeteilt sein, Separation of Concerns einhalten und nach Clean Code aufgebaut sein.

**Entscheide des Auftraggebers**
1. Betrieb auf **Azure** als **mandantenfähige Plattform**; daneben **On-Premise auf Windows/IIS**. Die Vorgabe «läuft auf cyon Webhosting» gilt für den Neubau nicht.
2. Bestehende Installationen werden **einmal migriert**, ein Parallelbetrieb ist nicht nötig.
3. **MSSQL** (Azure SQL bzw. SQL Server) für die Systemdaten, **PostgreSQL/PostGIS getrennt** für die Geodaten, weiterhin **extern** betrieben und über die **PostGIS-API** angesprochen.
4. Trennung der Mandanten **wahlweise**: gemeinsame Datenbank oder eigene Datenbank je Mandant.
5. **Föderation bleibt**, auch zu On-Premise-Instanzen. Zwischen Mandanten derselben Plattform gelten **dieselben Regeln** wie heute zwischen getrennten Servern.
6. **Eigene Benutzerkonten** (ASP.NET Core Identity), **ein Konto für mehrere Organisationen**.
7. Die **Flutter-App bleibt**; nur ihre Datenschicht wird auf die neue API umgestellt.
8. **Neues Repository.** Die PHP-Version bekommt weiter Fehlerbehebungen und kleine Funktionen; jede wird in `docs/REQUIREMENTS.md` nachgeführt und im Neubau nachgezogen.
9. Umschaltung erst bei **vollständiger Parität**.
10. Echtzeit über **SignalR** mit Rückfall auf Long-Polling.
11. Arbeitsweise: **Claude setzt um, der Auftraggeber prüft.** Kleine PRs je Funktion, Architekturentscheide als ADRs.
12. Neues Repository **`ELSSwift/SwiftwaterRescue`** (GitHub-Organisation ELSSwift).
13. Adressen der Mandanten: **Pfad** in der API (`/api/t/{mandant}/…`), Weboberfläche mit Mandantenwahl, **eigene Subdomain je Organisation optional**.
14. **Eigenes Azure-Abonnement** in **Switzerland North**, Betrieb durch den Auftraggeber.
15. Umschaltung der App über eine **Übergangs-App**, die beide Server kennt und je Organisation wechselt, sobald diese migriert ist.
16. Demo-Modus als **Demo-Mandant** auf dem Server, **zusätzlich eine Demo ohne Netz** (fester Datensatz im Gerät).
17. **Fachbegriffe im Code deutsch**, technische Begriffe englisch.
18. **.NET 10 LTS**, Wechsel auf die nächste LTS nach der Umschaltung.
19. Das Konzept bleibt hier als Stand der Planung; **ADRs und Paritätsliste ziehen ab Etappe 0 ins neue Repository** (`docs/`).
20. Kostenrahmen des Testsystems in zwei Stufen (etwa 0 bis 2 CHF bzw. 17 bis 21 CHF pro Monat), [ADR 0013](adr/0013-kostenrahmen-testsystem.md).

**Nicht-Ziele**
- Keine Microservices, kein Event-Sourcing, keine neue Fachlichkeit während des Neubaus. Neue Wünsche kommen nach der Umschaltung, ausser sie werden in der PHP-Version umgesetzt (Entscheid 8).
- Keine neue native App. Die Flutter-App wird angepasst, nicht ersetzt.

## 2. Ausgangslage

| Teil | Heute | Umfang |
|---|---|---|
| API | PHP, 28 Dateien in `web/api/`, Routen `?r=<route>` | rund 1,2 MB, rund 600 Routen, 98 Tabellen |
| Web | Vanilla JS ohne Build, 9 HTML-Seiten, Skripte je Thema | rund 1,3 MB JavaScript |
| Native App | Flutter, `mobile/app/lib/inc/` | rund 22 000 Zeilen Dart |
| Anforderungen | `docs/REQUIREMENTS.md`, 29 Kapitel | 473 IDs |
| Geodaten | PostGIS-Datenbank, PostGIS-API, Overpass, Cache | eigene Skripte in `scripts/postgis/` |

Die Anforderungen in `docs/REQUIREMENTS.md` und die technische Referenz in `docs/TECHNIK.md` sind die **fachliche Spezifikation** des Neubaus. Der PHP-Code dient als Referenz für Sonderfälle, nicht als Vorlage für die Struktur.

## 3. Zielarchitektur im Überblick

```
          ┌──────────────┐   ┌──────────────┐   ┌──────────────────┐
          │ Angular-Web  │   │ Flutter-App  │   │ Partner-Instanz  │
          │ (Einsatz,    │   │ (Android,    │   │ (On-Premise oder │
          │  Verwaltung) │   │  iOS)        │   │  andere Plattf.) │
          └──────┬───────┘   └──────┬───────┘   └────────┬─────────┘
       REST + SignalR      REST + SignalR       Föderations-API (signiert)
                 └──────────┬───────┴────────────────────┘
                    ┌───────▼────────────────────────────────┐
                    │ Swiftwater.Api (ASP.NET Core)          │
                    │  Endpunkte · Hubs · Mandant · Policies │
                    ├────────────────────────────────────────┤
                    │ Module (Application + Domain je Modul) │
                    │  Identität · Organisation · Einsatz ·  │
                    │  Lage · Geodaten · … · Föderation      │
                    ├────────────────────────────────────────┤
                    │ Infrastructure                         │
                    │  EF Core · Npgsql · Ablage · Push ·    │
                    │  Mail · LiveKit · KI · Wetter · Pegel  │
                    └───┬──────────────┬──────────────┬──────┘
                        │              │              │
                ┌───────▼─────┐ ┌──────▼──────┐ ┌─────▼──────────────┐
                │ MSSQL       │ │ PostGIS     │ │ Ablage, SignalR,   │
                │ Katalog +   │ │ Geodaten    │ │ Push, externe      │
                │ Mandanten   │ │ (nur Lesen) │ │ Dienste            │
                └─────────────┘ └─────────────┘ └────────────────────┘
```

- **Modularer Monolith** ([ADR 0002](adr/0002-modularer-monolith.md)): ein Dienst, intern in Module nach Fachgebiet geteilt. Jedes Modul hat eine eigene `Application`- und `Domain`-Schicht. Module sprechen nur über ihre öffentliche Schnittstelle (`*.Contracts`) oder Ereignisse miteinander, nie über fremde Tabellen.
- **Clean Architecture in jedem Modul**: Die Abhängigkeiten zeigen nach innen (`Api` → `Application` → `Domain`, `Infrastructure` → `Application`). Die Domain kennt weder EF Core noch HTTP.
- **Vertical Slices in `Application`**: Ein Anwendungsfall ist ein Ordner mit Befehl bzw. Abfrage, Handler, Validierung und Antwort, z. B. `Einsatz/Starten/`. So findet man eine Funktion an einer Stelle.
- **Querschnitt zentral** in Pipeline-Schritten: Mandant auflösen, Rechte (Policies), Validierung, Protokollierung, Transaktion, Fehler als `ProblemDetails`.

## 4. Lösungsstruktur (neues Repository)

```
SwiftwaterRescue/
├─ src/
│  ├─ Swiftwater.Api/                  Host: Endpunkte, SignalR-Hubs, Auth, OpenAPI, Konfiguration
│  ├─ Swiftwater.SharedKernel/         Basistypen: Entity, Result, Fehler, Mandant, Uhr, IDs
│  ├─ Swiftwater.Infrastructure/       Gemeinsame Technik: EF-Basis, Mandanten-Katalog, Ablage,
│  │                                   Push, Mail, Hintergrundaufgaben, HTTP-Clients, Protokoll
│  ├─ Modules/
│  │  ├─ Identitaet/
│  │  │  ├─ Swiftwater.Identitaet.Domain/
│  │  │  ├─ Swiftwater.Identitaet.Application/   Anwendungsfälle als Slices
│  │  │  ├─ Swiftwater.Identitaet.Infrastructure/ DbContext, Repositories, Adapter
│  │  │  └─ Swiftwater.Identitaet.Contracts/      öffentliche Schnittstelle für andere Module
│  │  ├─ Organisation/  Einsatzkonfiguration/  Einsatz/  Lage/  Geodaten/  …
│  │  └─ (je Modul dieselbe Aufteilung, Liste in FACHGEBIETE.md)
│  └─ Swiftwater.Migration/            Einmaliges Werkzeug PHP-Datenbank → neue Datenbank
├─ web/                                Angular-Workspace
│  └─ src/app/
│     ├─ core/          Anmeldung, Mandant, HTTP, SignalR, i18n, Fehler
│     ├─ shared/        UI-Bausteine, Pipes (Geschwindigkeit, Datum), Karte
│     └─ features/      einsatz/ verwaltung/ kalender/ meine-einsaetze/ oeffentlich/ gast/
├─ tests/
│  ├─ Swiftwater.<Modul>.Tests/         Unit-Tests Domain und Application
│  ├─ Swiftwater.Api.IntegrationTests/  API gegen echte MSSQL und PostGIS (Testcontainer)
│  ├─ Swiftwater.Architecture.Tests/    Regeln: Abhängigkeiten, Mandantenfilter, Benennung
│  └─ web-e2e/                          Playwright gegen Angular
├─ docs/  (adr/, Anforderungen, Paritätsliste, Betrieb)
└─ deploy/ (Azure Bicep, IIS-Paket, Skripte)
```

Repository: `ELSSwift/SwiftwaterRescue` (Entscheid 12), Zielplattform .NET 10 LTS (Entscheid 18).

Die Namen der Module und der Fachbegriffe bleiben **deutsch** (Entscheid 17) wie im heutigen Projekt (z. B. `Einsatz`, `Markierung`, `Suchgebiet`, `Einsatzkraft`). Technische Begriffe (Handler, Repository, Endpoint) bleiben englisch, wie in .NET üblich. Glossar in [FACHGEBIETE.md](FACHGEBIETE.md#glossar).

## 5. Datenhaltung

Details: [ADR 0003](adr/0003-datenhaltung.md), [ADR 0004](adr/0004-mandanten.md).

- **MSSQL** für alle Systemdaten, Zugriff über **EF Core**, Schema über **EF-Migrationen** statt `ALTER TABLE` beim Aufruf. Ein `DbContext` je Modul mit eigenem Schema (`einsatz.*`, `identitaet.*` …), damit die Grenzen der Module auch in der Datenbank sichtbar sind.
- **Standorte** (Einsatzkräfte, Markierungen, Bereiche, Suchgebiet, Spuren) im System als `geography` von SQL Server (NetTopologySuite). Damit sind Abfragen wie «Markierungen im Bereich» ohne PostGIS möglich.
- **PostGIS** bleibt eine getrennte Datenbank, nur für die **Geodaten** (Gewässernetz, Objekte am Gewässer). Sie bleibt extern auf dem bestehenden PostGIS-Server; das Modul `Geodaten` liest sie über die **PostGIS-API**, mit Rückfall Overpass und einem Zwischenspeicher in MSSQL bzw. der Ablage. Direkter Zugriff über Npgsql bleibt optional für On-Premise-Instanzen. Die Befüllung mit den Skripten in `scripts/postgis/` bleibt; sie ziehen ins neue Repository um.
- **Dateien** (Fotos, Dokumente, Sprachaufnahmen, gesicherte After Action Reviews, Kartenkacheln `osm.pmtiles`) liegen nicht in der Datenbank, sondern in einer Ablage hinter `IDateiAblage`: Azure Blob Storage oder Dateisystem.
- **Zahlen und Einheiten**: gespeichert wird wie heute in SI-Einheiten (m/s, m), Umrechnung nur in der Anzeige.
- **Zeiten** als `DateTimeOffset` in UTC; die Zeitzone der Organisation ist eine Einstellung des Mandanten.

## 6. Mandanten

Details: [ADR 0004](adr/0004-mandanten.md).

- Ein **Mandant** entspricht einer heutigen Installation (eine Organisation). Alles, was heute in einer Installation liegt, gehört einem Mandanten: Benutzer-Mitgliedschaften, Einsatztypen, Einstellungen, Einsätze usw.
- **Katalog-Datenbank** mit Mandanten, Kennung (Subdomain bzw. Pfad), Speicherort (gemeinsam oder eigene Verbindung), Status. Konten (Identität) liegen ebenfalls im Katalog, weil sie über Mandanten hinweg gelten.
- **Jede Tabelle eines Mandanten hat `TenantId`**, auch in einer eigenen Datenbank. Damit lässt sich ein Mandant zwischen gemeinsamer und eigener Datenbank verschieben, ohne das Schema zu ändern.
- EF Core filtert jede Abfrage über einen **globalen Filter** auf den aktuellen Mandanten und setzt `TenantId` beim Speichern. Ein Architekturtest stellt sicher, dass keine Entität ohne `TenantId` und Filter existiert (Ausnahmen ausdrücklich markiert, z. B. Katalog).
- Der **Mandant einer Anfrage** kommt aus der Route (`/api/t/{mandant}/…`) und wird gegen die Mitgliedschaften des Kontos geprüft. Bei Push und SignalR trägt jede Meldung ihren Mandanten.
- **Grenzen zwischen Mandanten**: Kein Modul liest Daten eines anderen Mandanten. Was heute zwischen Installationen geteilt wird (gemeinsame Einsätze, Nachrichten an Partner), läuft über das Modul **Föderation** mit denselben Vereinbarungen, auch wenn beide Mandanten auf derselben Plattform liegen (Abschnitt 8).
- **Einstellungen** heute in `settings` werden je Mandant gespeichert, aber als **typisierte Optionen** je Modul (`EinsatzOptionen`, `KarteOptionen` …) statt Schlüssel-Wert-Paare. Geheime Werte (API-Schlüssel, Postfach-Passwort) werden verschlüsselt (Data Protection, auf Azure mit Key Vault).

## 7. Identität und Rechte

Details: [ADR 0005](adr/0005-identitaet.md).

- **Konto** = Person mit Anmeldung (ASP.NET Core Identity, im Katalog). **Mitgliedschaft** = Konto in einem Mandanten mit Benutzerrollen, Einsatzgruppen, Fähigkeiten, Telefonnummer usw. Die heutigen Angaben in `users` teilen sich so in Konto (Name, Anmeldung, Sprache) und Mitgliedschaft (alles Organisationsbezogene).
- **Anmeldung** mit Benutzername oder E-Mail und Passwort; Passwortregeln je Mandant bleiben möglich, gelten aber für ein Konto mit mehreren Mitgliedschaften als die strengste Regel der Mitgliedschaften. Sperre nach Fehlversuchen über Identity.
- **Token**: kurzlebiges Zugriffstoken (JWT) und Erneuerungstoken je Gerät. Jedes Gerät ist eine **Sitzung** mit Push-Kennung, App-Version und Plattform (heute `sessions`, `push_native`, `push_subs`). Abmelden bzw. Sitzung entfernen widerruft das Erneuerungstoken.
- **Rechte** (`PERMS` heute) werden zu **Policies**. Jede Policy prüft das Recht in der Mitgliedschaft des aktuellen Mandanten. Rechte im Einsatz (Einsatzleitung nur mit Teilnahme, Ausnahme Übungsleitung) sind **ressourcenbasierte Policies** mit dem Einsatz als Ressource.
- **Gastzugänge** (Funk-Gastseite, Dokumente für Externe, öffentliche Ansicht) bleiben Links mit eigenem, eng begrenztem Token, getrennt von den Konten.

## 8. Föderation

Details: [ADR 0006](adr/0006-foederation.md).

- Das Modul **Föderation** bietet eine Schnittstelle `IPartnerKanal` mit zwei Umsetzungen:
  - **intern**: Partner ist ein anderer Mandant auf derselben Plattform, Aufruf im Prozess
  - **extern**: Partner ist eine andere Instanz, Aufruf über HTTP mit Signatur
- Vereinbarungen, Freigaben und Regeln (heute `fed_partners`, `fed_joint`, `fed_joint_m`, `fed_jmsg`) gelten für beide Umsetzungen gleich. Die Fachmodule kennen nur die Schnittstelle, nie den Weg.
- Das **Protokoll** übernimmt das heutige Verfahren (HMAC-SHA256 über Zeit, Einmalwert, Route und Inhalt; Einmalwert nur einmal gültig), erhält aber eine **Versionsnummer** und ein OpenAPI. Zu PHP-Installationen gibt es keine Kompatibilität; nach der Migration sprechen alle Instanzen das neue Protokoll.
- Ein Mandantenwechsel einer Person (ein Konto, mehrere Organisationen) ist **keine** Föderation: Sie sieht je Mandant die eigenen Daten. Föderation betrifft nur Daten, die eine Organisation einer anderen freigibt.

## 9. API und Echtzeit

Details: [ADR 0007](adr/0007-echtzeit-signalr.md), [ADR 0009](adr/0009-api-vertrag.md).

- **REST** mit Minimal APIs, gruppiert je Modul (`/api/t/{mandant}/einsaetze/{id}/markierungen`). Fehler als `ProblemDetails`. Die Texte der Fehler werden wie heute übersetzt.
- **OpenAPI** ist der Vertrag. Aus ihm werden der TypeScript-Client für Angular und der Dart-Client für Flutter **generiert**. Änderungen am Vertrag sind im PR sichtbar (OpenAPI-Datei eingecheckt, Prüfung im CI).
- **Echtzeit**: Ein SignalR-Hub je Bereich (Einsatz, Funk, Alarm). Der Hub sendet **Änderungsmeldungen** («Markierung 17 geändert», mit Daten), der Client führt seinen Zustand nach. Beim Verbinden und nach einem Unterbruch lädt der Client den **Zustand** einmal über REST (heute `incident/state`). Fällt WebSocket aus, nutzt SignalR Server-Sent Events oder Long-Polling.
- Auf Azure trägt der **Azure SignalR Service** die Verbindungen; On-Premise hostet IIS sie selbst (WebSockets in IIS einschalten). Der Code ist in beiden Fällen gleich.
- **Standorte** der Einsatzkräfte kommen wie heute als regelmässige Meldungen der Geräte. Die native App sendet sie im Hintergrund weiter über REST, weil SignalR im Hintergrund unter iOS nicht zuverlässig ist.

## 10. Hintergrundaufgaben und externe Dienste

Details: [ADR 0008](adr/0008-azure-und-iis.md).

| Aufgabe heute | Neubau |
|---|---|
| E-Mail-Alarm (Cron oder Webhook) | Hintergrunddienst ruft Postfach ab; Webhook bleibt |
| Totmann, Wasserzeit, Erinnerungen | Hintergrunddienst mit Zeitplan je Mandant |
| Anonymisieren nach Tagen, Aufbewahrung | Hintergrunddienst täglich |
| Pegel/Abfluss (BAFU), Unwetter (MeteoSchweiz) | Adapter mit Cache, Abruf nach Bedarf |
| Push FCM/APNs, Web-Push | `IPushVersand`, direkt an FCM, APNs und Web-Push (VAPID) |
| Funk (LiveKit) | Adapter `IMedienServer`, Token-Ausgabe wie heute |
| KI-Assistent | Adapter je Anbieter hinter `IKiAnbieter` |
| Overpass, PostGIS-API | Adapter im Modul Geodaten, Abrufe über `NetzPruefung` (heute `netCheck`) |

- Hintergrunddienste sind `BackgroundService` im selben Prozess. Auf IIS braucht der App-Pool «AlwaysRunning» und «Preload». Mehrere Instanzen auf Azure stimmen sich über eine **Sperre in der Datenbank** ab, damit eine Aufgabe nur einmal läuft.
- Hintergrunddienste greifen **nur bei einem Ereignis** auf die Datenbank zu: Zeitpläne (Totmann, Wasserzeit) und Einstellungen (E-Mail-Alarm) liegen im Speicher. So kann eine Serverless-Datenbank pausieren ([ADR 0013](adr/0013-kostenrahmen-testsystem.md)).
- Jeder externe Dienst liegt hinter einer Schnittstelle in `Application` und einem Adapter in `Infrastructure`. Zeitlimits, Wiederholung und Protokoll laufen über `Microsoft.Extensions.Http.Resilience`.
- Protokoll wie heute `alog`: Ereignisse der externen Dienste und wichtige Abläufe, **nie** Passwörter, Schlüssel, Standorte oder Einsatzinhalte. Umgesetzt mit strukturiertem Logging (Serilog bzw. `ILogger`), auf Azure nach Application Insights, im Programm einsehbar wie das heutige Applikationslog.

## 11. Angular

Details: [ADR 0010](adr/0010-angular.md).

- **Ein Workspace, eine Anwendung** mit nachgeladenen Bereichen (`einsatz`, `verwaltung`, `kalender`, `meine-einsaetze`, `oeffentlich`, `gast`, `hilfe`). Standalone Components, Signals für den Zustand, kein NgRx am Anfang.
- **Einsatz-App**: Vollbildkarte mit Leaflet, gekapselt in einem `KartenService` und Komponenten je Ebene (Einsatzkräfte, Markierungen, Suchgebiet …). Die Grundsätze bleiben: Bedienung über Menü und Seitenfenster, die Seite scrollt und zoomt nie, Eingabefelder am Handy mindestens 16 px.
- **Verwaltung**: Bereiche wie heute `NAV`, je Bereich eine Route mit eigenem Recht. Listen und Formulare mit einheitlichen Bausteinen (Liste mit Filter, Speicherleiste).
- **Übersetzung** mit Transloco, Wörterbücher DE/EN/FR/IT werden aus den heutigen übernommen. Benutzerinhalte mit `translate="no"`.
- **PWA**: Service Worker von Angular, Web-Push, Offline-Verhalten wie heute (Kacheln, App-Hülle). Die API läuft nie über den Service Worker.
- **Demo-Modus**: statt `demo.js` ein **Demo-Mandant** auf dem Server, der beim Start mit Beispieldaten gefüllt und regelmässig zurückgesetzt wird. Damit braucht der Demo-Modus keine zweite Umsetzung der Logik in Web und App. Zusätzlich gibt es eine **Demo ohne Netz** für Schulungen: ein fester Datensatz im Gerät, der über eine Ersatz-Umsetzung des generierten Clients gelesen wird (nur ansehen und einfache Abläufe, keine volle Logik). ([ADR 0011](adr/0011-demo-modus.md))

## 12. Flutter-App

- Die App behält Oberfläche und Abläufe. Ersetzt werden der Zugriff auf die API (`Api`, Teile von `IncStore`) durch den **generierten Dart-Client** und das Polling durch den SignalR-Client (`signalr_netcore`) mit Rückfall.
- Neu ist die **Wahl des Mandanten** nach der Anmeldung, wenn das Konto mehreren Organisationen angehört, und Alarme aller Organisationen.
- `demo.dart` wird durch den Demo-Mandanten und den Datensatz für die Demo ohne Netz ersetzt (Entscheid 16).
- **Übergangs-App** (Entscheid 15): Vor der ersten Umschaltung erscheint eine App-Version, die alte und neue Server kennt. Der alte Server meldet nach der Migration einer Organisation deren neue Adresse; die App meldet sich dort neu an. Erst wenn alle Organisationen umgestellt sind, entfällt der alte Zugriff in der App.
- Die Umstellung beginnt, sobald der Kern des Einsatzes im Neubau steht (Etappe 5 in [FACHGEBIETE.md](FACHGEBIETE.md#reihenfolge)), und läuft auf einem eigenen Branch im heutigen Repository, bis sie ins neue Repository umzieht.

## 13. Qualität und Arbeitsweise

- **Kleine PRs** je Anwendungsfall bzw. Teil eines Moduls, jeder mit Tests. Claude setzt um, der Auftraggeber prüft.
- **ADRs** in `docs/adr/` des neuen Repositories für jeden Architekturentscheid; die ersten zwölf liegen in diesem Konzept.
- **Tests**: Unit-Tests für Domain und Handler; Integrationstests der API gegen echte MSSQL und PostGIS (Testcontainer); Tests der Mandantentrennung (jeder Endpunkt mit fremdem Mandanten muss 404 liefern); Architekturtests (NetArchTest) für Abhängigkeiten; Playwright für die wichtigsten Abläufe im Web.
- **Codequalität**: Nullable eingeschaltet, Warnungen als Fehler, `.editorconfig`, Analyzer, einheitliche Formatierung (`dotnet format`, Prettier/ESLint). Kommentare erklären das Warum, nicht das Was.
- **CI/CD** mit GitHub Actions: Build, Tests, OpenAPI-Prüfung, Pakete für Azure und IIS. Bereitstellung nach Azure über Bicep; je PR eine Vorschau-Umgebung bzw. das lokale DEV wie heute.
- **Paritätsliste**: Jede der 473 Anforderungs-IDs bekommt im neuen Repository einen Status (offen, umgesetzt, geprüft, entfällt mit Begründung). Die Umschaltung setzt voraus, dass keine ID mehr offen ist. Änderungen in der PHP-Version ergänzen die Liste (Entscheid 8).

## 14. Migration und Umschaltung

Details: [ADR 0012](adr/0012-migration.md).

1. Das Werkzeug `Swiftwater.Migration` liest eine PHP-Datenbank (SQLite oder MySQL) und schreibt sie als **neuen Mandanten** in die Zieldatenbank. Dateien (Fotos, Dokumente, Aufnahmen) werden in die Ablage kopiert.
2. **Konten zusammenführen**: Personen, die in mehreren Installationen ein Konto haben, werden über die E-Mail-Adresse vorgeschlagen und nach Bestätigung zu einem Konto zusammengeführt. Passwörter: Die heutigen Hashes (`password_hash`, bcrypt) werden übernommen und beim nächsten Anmelden auf das Verfahren von Identity umgestellt.
3. Das Werkzeug entsteht **früh** (ab Etappe 3) und wird bei jeder Etappe mit Kopien echter Daten getestet. So fallen Lücken im Modell früh auf.
4. **Umschaltung je Organisation**: Daten migrieren, Föderationen neu vereinbaren (neue Schlüssel), Übergangs-App wechselt auf die neue Adresse (Abschnitt 12), alte Installation schreibgeschützt lassen und nach einer Frist abschalten.

## 15. Offene Punkte

Geklärt im zweiten Interview (Entscheide 12 bis 20): Repository, Adressen der Mandanten, Azure-Abonnement und Region, .NET-Version, Umschaltung der App, Demo ohne Netz, Sprache im Code, Ort des Konzepts.

Noch offen:
1. **Kostenrahmen des Produktivbetriebs** (der des Testsystems steht in [ADR 0013](adr/0013-kostenrahmen-testsystem.md)); als ADR vor der Umschaltung, mit einer Schätzung für die heutigen Organisationen.
2. **Vektorkarte** (`osm.pmtiles`): Vorschlag Ablage mit Auslieferung über Azure Front Door bzw. CDN; Entscheid in Etappe 5.
3. **Umfang der Demo ohne Netz**: welche Abläufe sie zeigen muss (Vorschlag: Karte mit Lage, Nachrichten, Suchgebiet ansehen; keine Verwaltung).
