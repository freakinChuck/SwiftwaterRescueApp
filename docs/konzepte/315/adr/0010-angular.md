# ADR 0010: Ein Angular-Workspace mit nachgeladenen Bereichen

Status: vorgeschlagen

## Kontext
Heute gibt es getrennte Seiten (`index.html`, `admin.html`, `public.html`, `funk.html`, `dok.html`, `hilfe.html` …) ohne Build-Schritt. Der Neubau nutzt Angular.

## Entscheid
- **Eine Angular-Anwendung** mit nachgeladenen Bereichen: `einsatz`, `verwaltung`, `kalender`, `meine-einsaetze`, `oeffentlich`, `gast` (Funk, Dokumente), `hilfe`, `rechtliches`.
- Aufbau: `core/` (Anmeldung, Mandant, HTTP, SignalR, Übersetzung, Fehler), `shared/` (UI-Bausteine, Pipes für Geschwindigkeit und Datum, Kartenbausteine), `features/<bereich>/<fachgebiet>/`.
- **Standalone Components**, **Signals** für Zustand; Zustand je Fachgebiet in einem Service. NgRx erst, wenn es nötig wird.
- **Karte** mit Leaflet (plus leaflet-rotate, protomaps-leaflet) hinter einem `KartenService`; jede Ebene eine Komponente. Kartenanbieter bleiben ein Katalog (heute `MAP_SOURCES`).
- **Übersetzung** mit Transloco zur Laufzeit (Sprachwechsel ohne Neubau), Wörterbücher aus `web/i18n` übernommen.
- **PWA** mit Angular Service Worker; die API läuft nie über den Service Worker.
- **Bedienungsanleitung** bleibt Markdown (`hilfe/*.md`) und wird in der Anwendung angezeigt.
- UI-Bausteine: eigene schlanke Komponenten nach dem heutigen Aussehen; Angular CDK für Dialoge, Overlays und Listen. Kein schweres UI-Framework für die Einsatz-App (Leistung am Handy).

## Folgen
- Build-Schritt und Node im CI; die Auslieferung ist statisch (App Service bzw. IIS).
- Die Grundsätze der Einsatz-App (Vollbildkarte, Menü ☰, Seite scrollt nicht, Eingabefelder 16 px) gelten weiter und werden mit Playwright geprüft.
