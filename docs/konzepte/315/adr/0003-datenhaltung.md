# ADR 0003: MSSQL für das System, PostGIS getrennt für Geodaten

Status: angenommen (05.12.2026, Auftraggeber; Zugriff auf PostGIS über die PostGIS-API ergänzt)

## Kontext
Heute: SQLite bzw. MySQL für das System, Schema per `ALTER TABLE` beim Aufruf; eine getrennte PostGIS-Datenbank für Gewässernetz und Objekte am Gewässer. Der Auftraggeber will MSSQL als Backend-Datenbank und die Geodaten weiterhin getrennt.

## Entscheid
- **MSSQL** (Azure SQL auf Azure, SQL Server On-Premise) für alle Systemdaten, Zugriff über **EF Core**, Schema über **EF-Migrationen**.
- Ein `DbContext` je Modul mit **eigenem Schema** (`einsatz`, `identitaet` …). Migrationen je Modul.
- Standorte und Formen im System (Einsatzkräfte, Markierungen, Bereiche, Suchgebiet, Spuren) als **`geography`** von SQL Server über NetTopologySuite.
- **PostgreSQL/PostGIS getrennt** nur für **Geodaten**, betrieben **ausserhalb von Azure** auf dem bestehenden PostGIS-Server. Zugriff ausschliesslich im Modul `Geodaten`, standardmässig **über die PostGIS-API** (HTTPS, mit Schlüssel); Rückfall Overpass. Ein Adapter mit direktem Zugriff über Npgsql (lesend) bleibt optional für On-Premise-Instanzen mit eigenem PostGIS. Befüllung mit den Skripten aus `scripts/postgis/`.
- **Zwischenspeicher** der Abfragen zum Gewässernetz in MSSQL bzw. in der Ablage, weil die Abfragen über das Internet gehen; er entlastet auch den PostGIS-Server.
- **Dateien** in einer Ablage (ADR 0008), nicht in der Datenbank.
- Zeiten als `DateTimeOffset` (UTC), Masse in SI-Einheiten.

## Folgen
- Das Suchgebiet entsteht aus Geodaten (PostGIS) und wird als `geography` im Einsatz gespeichert; die Berechnung liegt im Modul `Geodaten`, das Ergebnis im Modul `Lage`.
- Zwei Datenbanksysteme in Tests (Testcontainer für beide); in Azure nur MSSQL, PostGIS verursacht dort keine Kosten (ADR 0013).
- Die PostGIS-API muss von Azure aus über HTTPS erreichbar sein. Eine Sperre nach IP-Adresse ist unzuverlässig, weil die ausgehenden Adressen von App Service wechseln; der Schutz läuft über den Schlüssel.
- Fällt der PostGIS-Server aus, greift der Rückfall auf Overpass.
- MySQL und SQLite werden nicht mehr unterstützt; die Migration liest sie einmal (ADR 0012).

## Verworfene Alternativen
- **Alles in PostgreSQL**: vom Auftraggeber nicht gewünscht.
- **Geodaten in MSSQL**: Die Werkzeuge zum Import von OpenStreetMap (osm2pgsql, Abfragen der Skripte) sind auf PostGIS ausgerichtet.
