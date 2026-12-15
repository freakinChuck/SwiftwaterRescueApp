# ADR 0002: Modularer Monolith mit Clean Architecture und Vertical Slices

Status: vorgeschlagen; Sprache im Code angenommen (05.12.2026, Auftraggeber)

## Kontext
Ziel ist eine gut lesbare Aufteilung mit Separation of Concerns. Die Plattform hat rund 19 Fachgebiete, wird von einer Person geprüft und läuft auf Azure und auf einem einzelnen IIS. Heute liegt viel Logik in wenigen sehr grossen Dateien.

## Entscheid
- **Ein Dienst** (ASP.NET Core), intern in **Module nach Fachgebiet** geteilt (Liste in [FACHGEBIETE.md](../FACHGEBIETE.md)).
- Jedes Modul hat die Projekte `Domain`, `Application`, `Infrastructure` und `Contracts`. Abhängigkeiten zeigen nach innen; die Domain kennt weder EF Core noch HTTP.
- In `Application` ist jeder **Anwendungsfall ein Ordner** (Vertical Slice) mit Befehl bzw. Abfrage, Handler, Validierung (FluentValidation) und Antwort.
- Module sprechen miteinander nur über `Contracts` (Schnittstellen und DTOs) oder **Ereignisse im Prozess**. Kein Modul liest Tabellen eines anderen.
- Querschnitt (Mandant, Rechte, Validierung, Transaktion, Protokoll, Fehler) läuft in einer **Pipeline** vor den Handlern. Ein eigener, schlanker Mediator bzw. direkte Handler-Aufrufe; keine Abhängigkeit von einer kostenpflichtigen Bibliothek.
- **Architekturtests** (NetArchTest) erzwingen die Regeln.
- **Sprache**: Fachbegriffe deutsch (`Einsatz`, `Markierung`, `Mandant`), technische Begriffe englisch (`Handler`, `Repository`, `Endpoint`). Glossar in [FACHGEBIETE.md](../FACHGEBIETE.md#glossar).
- **Plattform**: .NET 10 LTS; Wechsel auf die nächste LTS nach der Umschaltung.

## Folgen
- Ein Deployment, eine Datenbankverbindung je Mandant, einfacher Betrieb auf IIS.
- Ein Modul lässt sich später herauslösen, falls nötig, weil die Grenzen schon stehen.
- Mehr Projekte in der Lösung; dafür findet man jede Funktion an genau einer Stelle.

## Verworfene Alternativen
- **Microservices**: Betrieb und Verteilung zu aufwendig für Grösse und Team, On-Premise auf IIS kaum tragbar.
- **Klassische Schichten ohne Module** (Controllers/Services/Repositories): Fachgebiete verteilen sich über alle Schichten, die heutige Unübersichtlichkeit kehrt zurück.
