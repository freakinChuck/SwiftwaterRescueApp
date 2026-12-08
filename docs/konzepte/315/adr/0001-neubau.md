# ADR 0001: Neubau in neuem Repository statt Umbau

Status: angenommen (05.12.2026, Auftraggeber)

## Kontext
Die heutige Plattform ist in PHP und Vanilla JS gebaut, weil sie auf cyon Webhosting laufen musste. Der Auftraggeber versteht .NET und Angular und will den Code selbst prüfen und warten. Die bestehenden Installationen dürfen einmal migriert werden; ein Parallelbetrieb ist nicht nötig.

## Entscheid
- Die Plattform wird **neu gebaut** (ASP.NET Core, Angular) in einem **neuen Repository** `ELSSwift/SwiftwaterRescue`. ADRs und Paritätsliste ziehen ab Etappe 0 dorthin; dieses Konzept bleibt als Stand der Planung.
- Kein schrittweiser Umbau hinter derselben API (Strangler): Die alte API (`?r=<route>`) wird nicht nachgebaut, die neue API wird sauber entworfen.
- `docs/REQUIREMENTS.md` und `docs/TECHNIK.md` sind die fachliche Spezifikation. Der PHP-Code dient als Referenz für Sonderfälle.
- Umschaltung erst bei **vollständiger Parität** (Paritätsliste über alle Anforderungs-IDs).
- Die PHP-Version bekommt weiter Fehlerbehebungen und kleine Funktionen; jede wird in `docs/REQUIREMENTS.md` nachgeführt und kommt in die Paritätsliste.

## Folgen
- Lange Bauzeit ohne Nutzen im Betrieb; Fortschritt wird über die Paritätsliste und die Etappen sichtbar.
- Änderungen an der PHP-Version erzeugen Nacharbeit im Neubau. Deshalb nur kleine Funktionen.
- Die Flutter-App muss auf die neue API umgestellt werden (ADR 0009).

## Verworfene Alternativen
- **Strangler hinter derselben API**: hält die alte Struktur der API fest, die gerade abgelöst werden soll.
- **Umbau im heutigen Repository**: vermischt zwei Technologien und zwei Zeitpläne in einem Verlauf.
