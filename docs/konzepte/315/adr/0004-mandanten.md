# ADR 0004: Mandantenfähigkeit mit wahlweiser Trennung der Datenbank

Status: angenommen (05.12.2026, Auftraggeber); Umsetzung vorgeschlagen

## Kontext
Bisher galt «keine Mandantenfähigkeit»: Jede Organisation hat eine eigene Installation, verbunden über die Föderation. Der Neubau wird eine mandantenfähige Plattform auf Azure, On-Premise-Instanzen bleiben möglich. Die Anforderungen zwischen Mandanten sollen dieselben sein wie bisher zwischen getrennten Systemen. Die Trennung der Daten soll wahlweise gemeinsam oder je Mandant in eigener Datenbank sein.

## Entscheid
- **Katalog-Datenbank** mit Mandanten (Kennung, Name, Status, Speicherort: gemeinsam oder Verbindung zu eigener Datenbank) und den Konten (ADR 0005).
- **Jede Tabelle eines Mandanten hat `TenantId`**, auch in einer eigenen Datenbank. Ein Mandant lässt sich so ohne Schemaänderung zwischen gemeinsamer und eigener Datenbank verschieben (Werkzeug im Betrieb).
- Der **Mandant einer Anfrage** kommt aus der Route `/api/t/{mandant}/…`. Eine Pipeline löst ihn auf, prüft die Mitgliedschaft und stellt `IMandantKontext` bereit. Hintergrunddienste setzen den Mandanten ausdrücklich je Durchlauf.
- Die `DbContext`-Fabrik wählt die Verbindung je Mandant; EF Core setzt einen **globalen Filter** auf `TenantId` und füllt sie beim Speichern.
- **Keine Daten über Mandanten hinweg**, ausser über die Föderation (ADR 0006). Einstellungen, Einsatztypen, Symbole usw. gelten je Mandant.
- **Tests**: Architekturtest «jede Entität hat `TenantId` oder ist ausdrücklich global»; Integrationstest je Endpunkt «fremder Mandant ergibt 404».
- Optional zusätzlich **Row-Level Security** in SQL Server mit `SESSION_CONTEXT` als zweite Sicherung in der gemeinsamen Datenbank.

## Folgen
- Ein Fehler im Filter könnte Daten offenlegen; deshalb doppelte Absicherung über Tests und optional RLS.
- Migrationen müssen auf alle Datenbanken (gemeinsame und eigene) angewendet werden; ein Dienst beim Start bzw. im Deployment erledigt das.
- On-Premise-Instanz = dieselbe Software mit einem oder wenigen Mandanten.

## Verworfene Alternativen
- **Nur gemeinsame Datenbank**: keine Wahl für Organisationen mit erhöhtem Schutzbedarf.
- **Nur eigene Datenbank**: höhere Kosten und mehr Betrieb für kleine Organisationen.
- **Schema je Mandant**: schlecht unterstützt von EF-Migrationen, kein Vorteil gegenüber `TenantId`.
