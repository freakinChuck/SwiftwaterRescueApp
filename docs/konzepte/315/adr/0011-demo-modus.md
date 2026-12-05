# ADR 0011: Demo-Modus als Demo-Mandant auf dem Server

Status: angenommen (05.12.2026, Auftraggeber: Server-Demo und zusätzlich Demo ohne Netz)

## Kontext
Heute bildet `demo.js` (Web) bzw. `demo.dart` (App) die Antworten der API im Gerät nach. Jede neue Route muss an drei Orten umgesetzt werden, sonst erscheint «Im Demo-Modus nicht verfügbar».

## Entscheid
- Der Demo-Modus wird ein **Demo-Mandant** auf dem Server mit Beispieldaten.
- Jede Besucherin und jeder Besucher bekommt eine **eigene, kurzlebige Demo-Sitzung** (eigener Demo-Einsatz bzw. eigener Mandant aus einer Vorlage), die nach Ablauf gelöscht wird. So stören sich Besuchende nicht.
- Simulierte Bewegungen und Meldungen (heute in `demo.js`) laufen als Hintergrunddienst nur im Demo-Mandanten.
- Externe Dienste mit Kosten oder Wirkung nach aussen (Push, E-Mail, KI, LiveKit) sind im Demo-Mandanten abgeschaltet bzw. simuliert.
- **Demo ohne Netz** (Entscheid des Auftraggebers): ein fester Datensatz in Web und App für Schulungen ohne Netz. Er wird über eine Ersatz-Umsetzung des generierten API-Clients gelesen; Änderungen bleiben im Gerät. Sie zeigt nur ausgewählte Abläufe (Umfang offen, Vorschlag: Karte mit Lage, Nachrichten, Suchgebiet ansehen) und keine volle Logik. Den Datensatz erzeugt ein Werkzeug aus dem Demo-Mandanten, damit er nicht von Hand gepflegt wird.

## Folgen
- Die volle Demo braucht eine Verbindung zum Server; ohne Netz gibt es die eingeschränkte Demo.
- Neue Funktionen sind automatisch im Demo-Modus verfügbar.
