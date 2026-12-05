# ADR 0003: MSSQL für das System, PostGIS getrennt für Geodaten

Status: angenommen (05.12.2026, Auftraggeber)

## Kontext
Heute: SQLite bzw. MySQL für das System, Schema per `ALTER TABLE` beim Aufruf; eine getrennte PostGIS-Datenbank für Gewässernetz und Objekte am Gewässer. Der Auftraggeber will MSSQL als Backend-Datenbank und die Geodaten weiterhin getrennt.

## Entscheid
- **MSSQL** (Azure SQL auf Azure, SQL Server On-Premise) für alle Systemdaten, Zugriff über **EF Core**, Schema über **EF-Migrationen**.
- Ein `DbContext` je Modul mit **eigenem Schema** (`einsatz`, `identitaet` …). Migrationen je Modul.
- Standorte und Formen im System (Einsatzkräfte, Markierungen, Bereiche, Suchgebiet, Spuren) als **`geography`** von SQL Server über NetTopologySuite.
- **PostgreSQL/PostGIS getrennt** nur für **Geodaten**. Zugriff ausschliesslich im Modul `Geodaten` über Npgsql (lesend); Rückfälle PostGIS-API, Overpass und Cache bleiben. Befüllung mit den Skripten aus `scripts/postgis/`.
- **Dateien** in einer Ablage (ADR 0008), nicht in der Datenbank.
- Zeiten als `DateTimeOffset` (UTC), Masse in SI-Einheiten.

## Folgen
- Das Suchgebiet entsteht aus Geodaten (PostGIS) und wird als `geography` im Einsatz gespeichert; die Berechnung liegt im Modul `Geodaten`, das Ergebnis im Modul `Lage`.
- Zwei Datenbanksysteme in Tests und Betrieb (Testcontainer für beide).
- MySQL und SQLite werden nicht mehr unterstützt; die Migration liest sie einmal (ADR 0012).

## Verworfene Alternativen
- **Alles in PostgreSQL**: vom Auftraggeber nicht gewünscht.
- **Geodaten in MSSQL**: Die Werkzeuge zum Import von OpenStreetMap (osm2pgsql, Abfragen der Skripte) sind auf PostGIS ausgerichtet.
