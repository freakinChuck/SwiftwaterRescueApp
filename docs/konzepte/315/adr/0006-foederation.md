# ADR 0006: Föderation als Modul, gleiche Regeln intern und extern

Status: angenommen (05.12.2026, Auftraggeber); Umsetzung vorgeschlagen

## Kontext
Heute verbinden sich eigenständige Installationen über Vereinbarungen (Issue #273): signierte Aufrufe (HMAC-SHA256 über Zeit, Einmalwert, Route und Inhalt), gemeinsame Einsätze und Nachrichten. Künftig liegen viele Organisationen als Mandanten auf einer Plattform, andere betreiben eigene Instanzen On-Premise. Zwischen Mandanten sollen dieselben Anforderungen gelten wie bisher zwischen Systemen.

## Entscheid
- Modul **Foederation** mit Vereinbarungen, Freigaben und gemeinsamen Einsätzen.
- Schnittstelle **`IPartnerKanal`** mit zwei Umsetzungen: **intern** (anderer Mandant derselben Plattform, Aufruf im Prozess mit Wechsel des Mandantenkontexts) und **extern** (andere Instanz, HTTP).
- Beide Umsetzungen laufen durch **dieselbe Prüfung** der Vereinbarung und Freigaben. Fachmodule sehen nur die Schnittstelle.
- Externes **Protokoll**: heutiges Verfahren (HMAC-SHA256, Zeitfenster, Einmalwert einmalig), neu mit **Version** im Pfad (`/fed/v1/…`) und eigenem OpenAPI.
- Keine Kompatibilität zu PHP-Installationen; nach der Migration werden Vereinbarungen mit neuen Schlüsseln erneuert.

## Folgen
- Eine Organisation kann von On-Premise auf die Plattform wechseln (oder umgekehrt), ohne dass ihre Partner etwas anderes tun müssen als die Adresse zu ändern.
- Auch intern bleibt ein Austausch nachvollziehbar und an eine Vereinbarung gebunden.

## Verworfene Alternativen
- **Interne Abkürzung mit direktem Datenzugriff** zwischen Mandanten: schneller, aber andere Regeln als extern und eine Lücke in der Mandantentrennung.
- **Intern ebenfalls über HTTP**: gleiche Regeln, aber unnötige Last und Schlüsselverwaltung innerhalb einer Plattform.
