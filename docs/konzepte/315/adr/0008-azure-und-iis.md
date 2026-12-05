# ADR 0008: Gleicher Code auf Azure und Windows/IIS

Status: angenommen (05.12.2026, Auftraggeber); Umsetzung vorgeschlagen

## Kontext
Die Plattform läuft auf Azure; Organisationen sollen sie auch On-Premise auf Windows/IIS betreiben können.

## Entscheid
- Jeder Dienst, der auf Azure anders ist, liegt hinter einer **Schnittstelle in `Application`** mit Adaptern in `Infrastructure`; die Wahl erfolgt über Konfiguration:

| Schnittstelle | Azure | On-Premise |
|---|---|---|
| `IDateiAblage` | Blob Storage | Dateisystem |
| `IEchtzeit` (SignalR) | Azure SignalR Service | selbst gehostet |
| Geheimnisse | Key Vault | Data Protection mit Zertifikat |
| Protokoll | Application Insights | Datei bzw. Ereignisanzeige |
| Datenbank | Azure SQL, Azure Database for PostgreSQL | SQL Server, PostgreSQL |

- **Push** direkt an FCM, APNs und Web-Push (VAPID), auf beiden Plattformen gleich; keine Notification Hubs.
- **Hintergrunddienste** im Prozess (`BackgroundService`); auf IIS App-Pool «AlwaysRunning» und «Preload». Bei mehreren Instanzen eine **Sperre in der Datenbank** je Aufgabe.
- Betrieb auf Azure in einem **eigenen Abonnement** des Auftraggebers, Region **Switzerland North**, als **App Service (Windows oder Linux)**, beschrieben mit **Bicep**.
- **Adressen**: Mandant im Pfad (`/api/t/{mandant}/…`); eine gemeinsame Adresse der Weboberfläche mit Mandantenwahl, eigene Subdomain je Organisation optional (benutzerdefinierte Domäne bzw. Wildcard-Zertifikat).
- Für IIS ein Paket mit Installationsanleitung (`web.config`, App-Pool, WebSockets).
- Abrufe zu einstellbaren Adressen über eine **Netzprüfung** (heute `netCheck`) gegen interne Adressen.

## Folgen
- Kein Einsatz von Diensten ohne On-Premise-Gegenstück (z. B. Azure Functions, Service Bus) im Kern.
- Tests laufen gegen die On-Premise-Adapter bzw. Testcontainer.
