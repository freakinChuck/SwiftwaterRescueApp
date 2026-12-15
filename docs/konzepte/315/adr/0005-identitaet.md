# ADR 0005: Eigene Konten mit ASP.NET Core Identity, ein Konto für mehrere Organisationen

Status: angenommen (05.12.2026, Auftraggeber); Umsetzung vorgeschlagen

## Kontext
Heute hat jede Installation eigene Benutzer mit Token in `sessions`. Mitglieder mehrerer Rettungsgruppen brauchen mehrere Konten. Freiwillige haben kein Firmenkonto, eine Anmeldung über Entra ID scheidet als einziger Weg aus.

## Entscheid
- **Konto** (ASP.NET Core Identity) im Katalog: Anmeldename, E-Mail, Passwort, Name, Sprache, Sperre nach Fehlversuchen.
- **Mitgliedschaft** im Mandanten: Benutzerrollen, Rechte, Einsatzgruppen, Fähigkeiten, Telefonnummer, Navigations-App, Aktivstatus.
- **Token**: Zugriffstoken (JWT, kurzlebig, ohne Rechte, nur Konto) und **Erneuerungstoken je Gerät**. Ein Gerät ist eine Sitzung mit Plattform, App-Version und Push-Kennung. Rechte werden je Anfrage aus der Mitgliedschaft geladen (mit Cache), damit Änderungen sofort gelten.
- **Rechte** (`PERMS`) als Konstanten je Modul und **Policies**; Rechte im Einsatz als ressourcenbasierte Policies (Einsatzleitung nur mit Teilnahme, Ausnahme Übungsleitung).
- **Passwortregeln** je Mandant; für ein Konto gilt die strengste Regel seiner Mitgliedschaften.
- **Gastzugänge** (Funk, Dokumente, öffentliche Ansicht) mit eigenen, begrenzten Link-Token, getrennt von Konten.
- Später möglich: zusätzliche Anmeldung über OIDC (z. B. Entra ID einer Partnerorganisation), ohne das Modell zu ändern.

## Folgen
- Migration muss Konten zusammenführen (ADR 0012).
- Die App zeigt eine Mandantenwahl und Alarme aller Organisationen.

## Verworfene Alternativen
- **Microsoft Entra External ID**: Kosten je Benutzer, Abhängigkeit von Azure, On-Premise schwieriger.
- **Getrennte Konten je Mandant**: widerspricht dem Entscheid «ein Konto für alle».
