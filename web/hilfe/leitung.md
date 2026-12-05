# Einsatzleitung

## Wer leitet? {#rechte}

Die Rechte der Einsatzleitung haben alle, die den Einsatz angenommen haben und

- die Spezialrolle **Einsatzleitung** tragen,
- mit einer Einrückoption mit Leitungsrechten teilnehmen (zum Beispiel «Koordinator KP Rück»),
- das Recht «Jeden Einsatz leiten» haben oder
- den Einsatz gestartet haben.

Ohne Teilnahme gibt es keine Rechte der Einsatzleitung (Ausnahme: die Übungsleitung). Welche Rechte du gerade hast, zeigt das Register **Info** im Menü. Die Einsatzleitung sieht im Menü zusätzlich das Register **Leitung**.

![Register «Leitung»](img/menu-leitung.jpg)

## Einsatz starten {#starten}

Ohne laufenden Einsatz zeigt das Menü je Einsatztyp, den du starten darfst, einen Knopf, zum Beispiel **Einsatz starten** oder **Übung starten**.

![Menü ohne Einsatz](img/start.jpg)
![Formular «Einsatz starten»](img/start-formular.jpg)

Im Formular:

- **Meldung** (Pflicht): was passiert ist. Sie erscheint im Alarm.
- **PLS** (optional): Koordinaten eingeben oder auf der Karte wählen. Ohne PLS gibt es erst ein Suchgebiet, wenn ein Rettling einen PLS hat.
- **Alarmeingang**: leer = jetzt; sonst der tatsächliche Zeitpunkt (höchstens 7 Tage zurück).
- **Aufgebot**: Einsatzgruppen, bei manchen Typen auch Einzelpersonen, oder alle aufbietbaren Personen.
- **Aufzeichnen** (für das Replay) und **Helikopter auf der Karte**, vorausgewählt je Einsatztyp.

Bei einem Folgeeinsatz (Sekundäreinsatz) wählst du den Einsatz, auf den er sich bezieht, und übernimmst auf Wunsch PLS, Fliessgeschwindigkeit und vermisste Rettlinge.

Nach **Alarm auslösen** bzw. **Starten** zählt der Knopf die Sekunden, bis der Einsatz läuft (zum Beispiel «Alarm wird ausgelöst … 3 s»). Das kann einige Sekunden dauern, vor allem wenn auch Partnerorganisationen aufgeboten werden. Nicht nochmals tippen; danach öffnet sich der neue Einsatz.

Läuft schon ein Einsatz, findest du im Register «Einsatz» die Karte **Weiteren Einsatz starten**.

## PLS setzen {#pls}

Im Register «Leitung» setzt, verschiebst oder entfernst du den **PLS des Einsatzes** samt Zeitpunkt (Beginn der Drift). Er gilt für alle Rettlinge ohne eigenen PLS. Einen eigenen PLS je Rettling setzen alle Teilnehmenden im Fenster [Rettlinge](#einsatz/rettlinge).

## Aufgebot und Nachbieten {#aufgebot}

Die Karte **Aufgebot** zeigt, wer aufgeboten ist. **Nachbieten** alarmiert weitere Einsatzgruppen, Einzelpersonen oder alle; alarmiert werden nur die neu Aufgebotenen. **Allen den Beitritt erlauben** lässt auch Nicht-Aufgebotene teilnehmen, ohne sie zu alarmieren.

Hat deine Organisation eine **Vereinbarung** mit einer Partnerorganisation (Verwaltung → Konnektivität → [Partnerorganisationen](#verwaltung/partner)) und darfst du alle Einsatzgruppen aufbieten, ist das Aufgebot beim Start und beim Nachbieten in zwei Bereiche geteilt: **Eigene Organisation** und **Partnerorganisationen** mit den Einsatzgruppen, die dir der Partner freigegeben hat. Jede Organisation hat ihren eigenen Server mit eigener Adresse; die Vereinbarung gilt je Einsatztyp, so wie ihn der Partner zugeordnet hat. Wählst du nur Gruppen von Partnern, wird in der eigenen Organisation niemand alarmiert. Der Partner erhält auf seinem Server einen eigenen, **verknüpften Einsatz** mit seinen eigenen Einstellungen, Rollen und Einrückoptionen; seine Leute werden dort alarmiert und nehmen in ihrer App teil. Im Menü erscheint die Karte **Gemeinsamer Einsatz** mit den beteiligten Organisationen, dem gemeinsamen Kanal und, falls bei allen eingerichtet, der gemeinsamen Konferenz. Die Lage der Partner (Einsatzkräfte, Markierungen, feste Standorte, Fahrzeuge) steht blass auf der Karte und lässt sich im Fenster «Ansicht» unter «Weitere Einsätze» je Organisation ausblenden. In den Fenstern «Einsatzkräfte» und «Markierungen» hat jede Partnerorganisation eine eigene Gruppe mit ihren Einsatzkräften (auch ohne Standort) und Externen bzw. ihren PLS, Markierungen, Bereichen, Linien und festen Standorten; dort kannst du sie zentrieren und hinnavigieren, aber nicht bearbeiten. Einsatzkräften der Partner kannst du wie den eigenen **folgen**, die **Info** öffnen (auch durch Antippen auf der Karte) und, wenn der Partner den Direktanruf für alle freigegeben hat, sie **anrufen**. **Rettlinge sind gemeinsam:** Wer in einer der Organisationen einen Rettling erfasst, bearbeitet, den Fundort setzt, ihn als gerettet meldet oder entfernt, ändert ihn für alle; im Einsatzlog steht die Person mit ihrer Organisation. Beendet die auslösende Organisation den Einsatz, enden auch die verknüpften. Ist ein Partner nicht erreichbar, steht das bei ihm; sein Einsatz läuft auf seinem Server weiter.

## Externe Einsatzkräfte {#externe}

Externe Einsatzkräfte haben kein App-Konto, zum Beispiel Sicherungsposten der Feuerwehr. Im Fenster «Einsatzkräfte» erfasst du sie mit **+ Externe Einsatzkraft**:

1. Vorlage wählen (sie bringt Name, Spezialrolle, Kürzel und Farbe mit) oder «Neu ohne Vorlage».
2. Standort auf der Karte antippen. Vorlagen mit Standort werden direkt dort gesetzt.

Externe erscheinen eckig und gestrichelt auf der Karte. Mit der Spezialrolle eines Postens begrenzen sie das Suchgebiet wie eine Person. Bearbeiten (✎) und Entfernen (✕) in der Liste.

## Lage zeichnen {#lage}

Im Fenster «Markierungen» setzt die Einsatzleitung:

- **+ Markierung**: ein Punkt mit Bezeichnung, Farbe und optional einem taktischen Symbol.
- **+ Bereich**: eine Fläche. Eckpunkte antippen, dann «Fertig» (Rückgängig und Abbrechen in der Leiste oben).
- **+ Linie**: zum Beispiel eine Sperrlinie oder Rettungsachse, Punkte in Zeichenreihenfolge.

Alle sehen die Lage sofort. Entfernen über ✕ in der Liste. Ein Objekt der Geodaten-Ebene (Wehr, Brücke) lässt sich über sein Popup direkt als Markierung übernehmen.

## Einsatzkonzepte {#konzepte}

Ein Einsatzkonzept ist eine vorbereitete Lage für einen Gewässerabschnitt: Posten mit Auftrag, Markierungen, Bereiche, Linien, Externe, eine Nachricht an alle, Dokumente, Flusssperren, Funkkanäle, Nachbieten, Helikopter und Aufzeichnung. Die Verwaltung legt die Konzepte an ([Einsatzkonzepte](#verwaltung/konzepte)).

- **Vorschlag beim PLS**: Liegt ein PLS (des Einsatzes oder eines Rettlings) im Geltungsbereich eines Konzepts, erscheint auf der Karte der Hinweis «Einsatzkonzept verfügbar» mit «Vorschau …», «Laden» und «Später». Je nach Einsatztyp lädt die App das Konzept auch automatisch; Nachrichten, Zuteilungen und Nachbieten bleiben dann offen, bis die Einsatzleitung sie im Register «Leitung» mit «Jetzt auslösen» schickt.
- **Vorschau**: Die Elemente erscheinen gestrichelt auf der Karte. Häkchen wählen, was geladen wird; bereits geladene und Elemente ausgeschalteter Funktionen sind ausgegraut. «N von M Elementen laden» übernimmt sie.
- **Geladen**: Die Elemente sind gewöhnliche Markierungen, Bereiche, Linien und Externe. Im Fenster «Markierungen» stehen sie in der Lage als eigene Gruppe «Einsatzkonzept «Name»». Posten zeigen «noch nicht besetzt» bzw. «besetzt durch …», sobald eine Einsatzkraft mit der Spezialrolle des Auftrags in der Nähe ist. Zugeteilte Personen erhalten ihren Auftrag als Nachricht, auch wenn sie erst später annehmen.
- **Register «Leitung», Karte «Einsatzkonzepte»**: geladene Konzepte mit «Zeigen», «Elemente …» (fehlende nachladen) und «Entfernen» (die Markierungen und Externen des Konzepts verschwinden, Nachrichten, Funkkanäle, Flusssperren und Nachbieten bleiben), Vorschläge mit «Nicht laden», **Anschlusskonzepte** (das Suchgebiet erreicht den Geltungsbereich eines weiteren Konzepts flussabwärts) und «Anderes Konzept laden …».

![Vorschlag beim PLS](img/konzept-vorschlag.jpg)
![Vorschau eines Einsatzkonzepts](img/konzept-vorschau.jpg)
![Karte «Einsatzkonzepte» im Register «Leitung»](img/konzept-leitung.jpg)

## Einsatzkräfte führen {#einsatzkraefte}

Im Fenster «Einsatzkräfte» ändert die Einsatzleitung die **Spezialrolle** einer Person und **entfernt** Personen aus dem Einsatz (ein Wiedereinstieg bleibt möglich). Im Register «Leitung» gibt es dafür zusätzlich die Karte «Einsatzkräfte».

## Abgesuchte Strecken markieren {#abgesucht}

Die Einsatzleitung kann auf der Karte abgesuchte Strecken von Hand nachführen (Bedeutung der Farben: Kapitel «Karte», «Abgesuchte Strecken»). Tippe auf einen Abschnitt des Suchgebiets, dann stehen im Fenster folgende Knöpfe zur Wahl:

- **Abgesucht** (bei einem nicht abgesuchten Abschnitt): markiert ihn als abgesucht, mit dem Zeitpunkt der Markierung (er verblasst danach wie sonst auch).
- **Nicht abgesucht** (bei einem abgesuchten Abschnitt): setzt ihn zurück; Standortmeldungen davor zählen für ihn nicht mehr.
- **Jetzt abgesucht** (bei einem über Standortmeldungen abgesuchten Abschnitt): setzt den Zeitpunkt auf jetzt, z. B. nach einer erneuten Kontrolle ohne App.
- **Ganze Strecke: abgesucht / nicht abgesucht**: wirkt auf alle zusammenhängenden Abschnitte. Ab 500 m fragt die App zuerst nach.

Jede Markierung steht im Einsatzlog, z. B. «markiert 1.2 km im Suchgebiet als abgesucht». Die Einstellungen (Sichtweite, Zeit bis zum Verblassen) stehen in der Verwaltung unter [Abgesuchte Strecken](#verwaltung/abgesucht).

## Aufzeichnung {#aufzeichnung}

Die Karte **Aufzeichnung** startet, pausiert, setzt fort und beendet die Aufzeichnung der Standorte für das [Replay](#auswertung/replay). Alle sehen im Menü, ob aufgezeichnet wird («● wird aufgezeichnet»). Ohne Aufzeichnung gibt es Log, aber kein Replay.

## Lagebild (PDF) {#lagebild}

Die Karte **Lagebild (PDF)** erstellt einen festen Stand des Einsatzes zur Übergabe an Polizei, Feuerwehr oder Einsatzzentrale, zum Beispiel per E-Mail. Das PDF enthält:

- Einsatz, Typ, Alarm, Stand und Organisation mit Logo
- eine Karte mit PLS, Suchgebiet, Einsatzkräften, Externen, Markierungen und Rettlingen, mit Massstab und Legende
- PLS in LV95 und WGS84, Fliessgeschwindigkeit und Driftdistanz
- Rettlinge mit Status, Einsatzkräfte je Spezialrolle mit Anzahl, Aufträge, Markierungen und die letzten 20 Log-Einträge

Optionen:

- **Namen anonym**: statt Namen die Spezialrolle bzw. Einrückoption, Rettlinge als «Rettling N».
- **Karte: nur die aktuelle Ansicht**: die Karte zeigt den Ausschnitt, den du gerade siehst. Sonst zeigt sie das ganze Einsatzgebiet.
- **Fotos anhängen** (nur wenn es [Fotos](#einsatz/fotos) gibt): beim Erstellen wählst du die Fotos aus. Das PDF enthält dann den Abschnitt «Fotos (n)» mit den Bildern und je einer Legende aus Zeit, Person (nicht bei «Namen anonym»), Standort, Blickrichtung und Bemerkung.

Ist die [öffentliche Ansicht](#oeffentlich) eingeschaltet, steht ihr Link als «Live-Ansicht» im PDF. Das Erstellen steht im Log. In der App öffnet der Knopf eine Seite im Browser der App; dort wird das PDF erstellt und geteilt. Die Funktion lässt sich je Einsatztyp ausschalten.

## Öffentliche Ansicht {#oeffentlich}

Die Karte **Öffentliche Ansicht (ohne Login)** erzeugt einen Link, über den andere ohne Konto zuschauen können, zum Beispiel die Polizei oder eine Partnerorganisation. Sie sehen Karte, PLS, Suchgebiet, Einsatzkräfte, Markierungen und Rettlinge, auf Wunsch auch das Log.

- **Anonym** (Standard): statt Namen die Spezialrolle, Rettlinge als «Rettling N» ohne Beschreibung.
- **Ausschalten** macht den Link sofort ungültig; beim nächsten Einschalten gibt es einen neuen.
- Nach dem Einsatzende zeigt der Link nur noch «beendet».

## Flusssperren {#flusssperren}

Feste Standorte mit der Eigenschaft «begrenzt Suchgebiet» (zum Beispiel ein Wehr oder eine Treibgutfalle) beenden das Suchgebiet. In der Karte **Flusssperren** schaltest du sie für diesen Einsatz ganz oder einzeln aus, etwa wenn ein Wehr offen ist. Standorte mit einer Warnung (Lebensgefahr, Walze) sind im Suchgebiet hervorgehoben.

## Helikopter {#helikopter}

Ist die Anzeige eingerichtet, zeigt die Karte Helikopter und andere Luftfahrzeuge aus offenen ADS-B-Daten: rot = Rettungshelikopter (zum Beispiel Rega), gelb = übrige Helikopter. In der Karte **Helikopter** schaltest du die Anzeige für den Einsatz ein und aus. Tief fliegende Helikopter in Tälern fehlen oft, weil kein Empfänger sie sieht.

## Funk für Externe {#funk-extern}

Mit der Karte **Funk für Externe (Link)** erstellst du einen Link, über den eine externe Person ohne Konto einen Funkkanal hört und, falls erlaubt, spricht. In **Funk & Konferenz** wählst du die Kanäle des Einsatzes.

## Einsatz beenden {#beenden}

**Einsatz beenden** im Register «Leitung» schliesst den Einsatz für alle. Die Messwerte der Stationen beim PLS kommen ins Log, eine laufende Aufzeichnung endet, und, falls eingerichtet, erhalten die Teilnehmenden eine Anfrage für ein [Einsatzfeedback](#auswertung/feedback).
