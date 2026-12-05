# ADR 0011: Demo-Modus als Demo-Mandant auf dem Server

Status: vorgeschlagen

## Kontext
Heute bildet `demo.js` (Web) bzw. `demo.dart` (App) die Antworten der API im Gerät nach. Jede neue Route muss an drei Orten umgesetzt werden, sonst erscheint «Im Demo-Modus nicht verfügbar».

## Entscheid
- Der Demo-Modus wird ein **Demo-Mandant** auf dem Server mit Beispieldaten.
- Jede Besucherin und jeder Besucher bekommt eine **eigene, kurzlebige Demo-Sitzung** (eigener Demo-Einsatz bzw. eigener Mandant aus einer Vorlage), die nach Ablauf gelöscht wird. So stören sich Besuchende nicht.
- Simulierte Bewegungen und Meldungen (heute in `demo.js`) laufen als Hintergrunddienst nur im Demo-Mandanten.
- Externe Dienste mit Kosten oder Wirkung nach aussen (Push, E-Mail, KI, LiveKit) sind im Demo-Mandanten abgeschaltet bzw. simuliert.

## Folgen
- Der Demo-Modus braucht eine Verbindung zum Server; ohne Netz gibt es keine Demo mehr.
- Neue Funktionen sind automatisch im Demo-Modus verfügbar.
- Zu klären: ob eine Demo ohne Netz (z. B. für Schulungen) nötig ist; dann zusätzlich ein Offline-Datensatz.
