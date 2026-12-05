# ADR 0012: Einmalige Migration je Organisation mit eigenem Werkzeug

Status: angenommen (05.12.2026, Auftraggeber); Umsetzung vorgeschlagen

## Kontext
Bestehende Installationen (SQLite oder MySQL, Dateien in `api/data/`) werden einmal in die neue Plattform übernommen. Ein Parallelbetrieb ist nicht nötig.

## Entscheid
- Konsolenwerkzeug **`Swiftwater.Migration`** im neuen Repository: liest eine PHP-Datenbank und deren Dateien und schreibt sie als **neuen Mandanten** in den Katalog und die gewählte Datenbank; Dateien in die Ablage.
- Je Modul ein **Übersetzer** von alten Tabellen auf neue Entitäten, mit Prüfbericht (Anzahl Datensätze, verworfene Werte mit Grund).
- **Konten**: Personen mit derselben E-Mail in mehreren Installationen werden als Zusammenführung vorgeschlagen und erst nach Bestätigung zusammengeführt. Passwort-Hashes (bcrypt aus `password_hash`) werden übernommen; ein eigener Passwort-Hasher prüft sie und stellt beim nächsten Anmelden auf das Verfahren von Identity um.
- Anonymisierte Daten bleiben anonymisiert; gesicherte After Action Reviews und Archive werden mitgenommen.
- Das Werkzeug entsteht **ab Etappe 3** und wird bei jeder Etappe mit **Kopien echter Daten** getestet.
- **Umschaltung je Organisation**: Migration, Prüfbericht, Föderationen neu vereinbaren, App mit neuer Adresse, alte Installation schreibgeschützt, Abschaltung nach Frist.

## Folgen
- Geheime Einstellungen (API-Schlüssel, Postfach) werden verschlüsselt neu abgelegt; Föderationsschlüssel werden nicht übernommen, sondern erneuert.
- Die alte App kann nicht mit dem neuen Server sprechen: Es braucht eine App-Version, die beide kennt, oder einen Stichtag (offener Punkt im Konzept).
