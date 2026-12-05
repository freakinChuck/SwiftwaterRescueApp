# ADR 0007: Echtzeit mit SignalR und Rückfall

Status: angenommen (05.12.2026, Auftraggeber)

## Kontext
Heute fragen Web und App den Zustand alle 4 s ab (`incident/state`), weil das Hosting keine WebSockets erlaubte. Das erzeugt Last und bis zu 4 s Verzögerung.

## Entscheid
- **SignalR**-Hubs je Bereich (`EinsatzHub`, `AlarmHub`, `FunkHub`), Gruppen je Mandant und Einsatz.
- Der Server sendet **Änderungsmeldungen mit Daten** (z. B. `MarkierungGeaendert`). Beim Verbinden und nach einem Unterbruch lädt der Client den Zustand einmal über REST.
- **Rückfall** automatisch: WebSocket → Server-Sent Events → Long-Polling.
- Azure: **Azure SignalR Service**. On-Premise: selbst gehostet auf IIS (WebSockets einschalten). Gleicher Code.
- Ereignisse aus den Modulen gehen über eine Schnittstelle `IEchtzeit` an die Hubs; Module kennen SignalR nicht.
- Standortmeldungen der Geräte bleiben **REST**, auch im Hintergrund der App.

## Folgen
- Zustand im Client wird nachgeführt statt neu geladen; Tests müssen Reihenfolge und Wiederverbindung abdecken.
- Flutter nutzt einen SignalR-Client für Dart.
- Die heutigen Guards gegen Neuzeichnen bei offenen Eingabefeldern werden in Angular durch getrennten Zustand und Formulare gelöst.

## Verworfene Alternative
- **Polling beibehalten**: einfacher, aber Last und Verzögerung bleiben.
