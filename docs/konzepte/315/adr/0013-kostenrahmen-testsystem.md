# ADR 0013: Kostenrahmen des Testsystems auf Azure

Status: angenommen (05.12.2026, Auftraggeber)

## Kontext
Das Testsystem des Neubaus läuft im eigenen Azure-Abonnement in Switzerland North (Entscheid 14). Es soll so günstig wie möglich sein. PostgreSQL/PostGIS für die Geodaten bleibt extern und wird über die PostGIS-API angesprochen (ADR 0003), verursacht also in Azure keine Kosten.

Die Beträge sind Richtwerte vom Dezember 2026 und vor dem Einrichten im Azure-Preisrechner zu prüfen.

## Entscheid

Das Testsystem läuft in **zwei Stufen**. Gewechselt wird nur über die Konfiguration (Bicep-Parameter), ohne Änderung am Code.

| Teil | Stufe 1 | Stufe 2 |
|---|---|---|
| Wann | Etappen 0 bis 4, solange keine Hintergrunddienste getestet werden | sobald Hintergrunddienste getestet werden |
| API (ASP.NET Core) | App Service **F1** (Free, Linux) | App Service **B1 Linux** |
| MSSQL | Azure SQL Database **Gratisangebot** (Serverless, 100 000 vCore-Sekunden und 32 GB pro Monat) | Azure SQL Database **Basic** (5 DTU, 2 GB); bei Bedarf vorübergehend **Standard S0** |
| Weboberfläche (Angular) | Static Web Apps **Free** | Static Web Apps **Free** |
| Echtzeit | SignalR in der App selbst | SignalR in der App selbst |
| Dateien | Blob Storage, Standard LRS | Blob Storage, Standard LRS |
| Protokoll | Application Insights (5 GB pro Monat gratis) | Application Insights |
| Geheimnisse | App-Einstellungen | App-Einstellungen |
| Geodaten | externer PostGIS-Server über die PostGIS-API, Rückfall Overpass | gleich |
| CI/CD | GitHub Actions, Bicep | gleich |
| **Kosten pro Monat** | **etwa 0 bis 2 CHF** | **etwa 17 bis 21 CHF** (mit S0 etwa 27 bis 31 CHF) |

Begleitende Massnahmen:
- **Budget-Warnung** im Abonnement bei 10 CHF (Stufe 1) bzw. 30 CHF (Stufe 2).
- Ist ein Visual-Studio-Abonnement mit Azure-Guthaben vorhanden, läuft das Testsystem darüber.
- Das Gratisangebot von Azure SQL wird auf «Pausieren bis Monatsende» gestellt, nie auf «kostenpflichtig weiterlaufen».

## Begründung
- **F1** reicht für die Entwicklung, hat aber kein «Always On» (die App wird nach etwa 20 Minuten ohne Anfragen entladen), nur 60 CPU-Minuten pro Tag, wenige gleichzeitige WebSockets und keine eigene Domain. Hintergrunddienste (E-Mail-Alarm, Totmann, Wasserzeit, Erinnerungen, Anonymisierung) laufen darauf nicht zuverlässig. **B1** ist die kleinste Stufe ohne diese Grenzen. **Linux**, weil B1 unter Windows etwa viermal so teuer ist; das Verhalten unter Windows/IIS wird im lokalen DEV geprüft.
- Das **Gratisangebot von Azure SQL** ist nur gratis, solange die Datenbank oft pausiert. Greifen Hintergrunddienste regelmässig auf sie zu, pausiert sie nie: Das Kontingent ist nach 2 bis 3 Tagen aufgebraucht, danach kostet Serverless etwa 150 bis 180 CHF pro Monat. Eine Stufe mit festem Preis (**Basic**, etwa 5 CHF) ist dann deutlich günstiger.
- **Azure SignalR Service**, **Key Vault** und **Azure Database for PostgreSQL** sind für das Testsystem nicht nötig. Die Schnittstellen aus ADR 0008 erlauben sie später ohne Änderung am Code.

## Folgen
- **Hintergrunddienste greifen nur bei einem Ereignis auf die Datenbank zu** (ADR 0008): Zeitpläne von Totmann und Wasserzeit liegen während eines laufenden Einsatzes im Speicher, der E-Mail-Alarm hält seine Einstellungen im Speicher und schreibt erst, wenn eine E-Mail eintrifft. Das entlastet auch den Produktivbetrieb und lässt die Datenbank im Testsystem ohne laufenden Einsatz pausieren.
- Die Angular-Dateien liegen bei Static Web Apps weltweit verteilt, nicht nur in Switzerland North. Sie enthalten keine Personendaten.
- Der Kostenrahmen des **Produktivbetriebs** ist damit nicht festgelegt und folgt in einem eigenen ADR vor der Umschaltung.
