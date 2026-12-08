# ADR 0009: REST-API mit OpenAPI als Vertrag, generierte Clients

Status: vorgeschlagen

## Kontext
Web (Angular) und App (Flutter) sprechen mit derselben API. Heute sind die Aufrufe in JS und Dart von Hand geschrieben und laufen auseinander; neue Felder müssen an mehreren Orten nachgeführt werden.

## Entscheid
- **REST** mit Minimal APIs, gruppiert je Modul, unter `/api/t/{mandant}/…`; Konto-Endpunkte unter `/api/konto/…`.
- Fehler als **`ProblemDetails`** mit Fehlercode und übersetzbarem Text.
- **OpenAPI** (Microsoft.AspNetCore.OpenApi) wird beim Build erzeugt und **eingecheckt**. Das CI prüft, dass die Datei aktuell ist; Änderungen am Vertrag sind so im PR sichtbar.
- **Generierte Clients**: TypeScript für Angular, Dart für Flutter (z. B. `openapi-generator`). Kein handgeschriebener Zugriff auf die API.
- Zahlen als Zahlen, Wahrheitswerte als `bool`, Zeiten als ISO 8601.
- **Versionierung**: Version im Pfad nur bei brechenden Änderungen; die Mindestversion der App wird wie heute vom Server gemeldet.

## Folgen
- Ein Feld wird an einer Stelle definiert und erscheint in beiden Clients.
- Die Flutter-App braucht einen Umbau ihrer Datenschicht, behält aber Oberfläche und Abläufe.
