# Auswertung

## Meine Einsätze {#meine}

Der Knopf 📋 in der Kopfzeile des Menüs öffnet **Meine Einsätze**: alle beendeten Einsätze und Übungen, an denen du teilgenommen hast. Oben steht deine persönliche Statistik (Einsätze, Einsatzzeit, Reaktionszeit, Fahrten) mit Filter nach Art und Zeitraum.

![Meine Einsätze](img/meine.jpg)

Je Einsatz gibt es, soweit die Verwaltung es erlaubt:

- **Log**: das Einsatzlog,
- **Replay**: die Aufzeichnung auf der Karte,
- **AAR**: das freigegebene After Action Review, als Ansicht, Word oder PDF.

Sind deine Apps nicht oder nur eingeschränkt erreichbar (zum Beispiel Benachrichtigungen aus, Akku-Optimierung, stiller Test nicht angekommen), steht oben ein **Hinweis** mit den Gründen und dem Verweis auf den [persönlichen Testalarm](#profil/alarmierung). Gibt es einen regelmässigen Probealarm, steht dort auch der nächste Termin. Ist keine App angemeldet, steht ein gelber Hinweis «Keine App angemeldet»: Installiere die App auf dem Gerät, mit dem du alarmiert werden willst, und melde dich an. Browser werden nicht verfolgt.

Andere Personen erscheinen je nach Einstellung anonym («Einsatzkraft 3»), du selbst immer mit Namen. Nach einer Anonymisierung sind Log und Replay ganz anonym.

## Offene Checklisten {#checklisten}

Listen «nach Einsatzende» und fällige periodische Kontrollen der Fahrzeuge stehen zuoberst in «Meine Einsätze» und als Hinweis im Menü, bis sie erledigt sind. **Ausfüllen** öffnet die Liste; jede Änderung wird sofort gespeichert. Periodische Kontrollen sehen die zuständigen Einsatzgruppen; erledigt, beginnt die nächste mit der nächsten Fälligkeit (im Kalender unter «Fahrzeugkontrollen»).

Im Einsatzlog und im After Action Review (Abschnitt «Checklisten und Mängel») stehen die ausgefüllten Listen und die gemeldeten Mängel.

## Einsatzlog {#log}

Das Log zeigt den Ablauf mit Zeit und Person. **Gross-Modus** zeigt es bildschirmfüllend und nach Zeit sortiert. In der Verwaltung blendet der Knopf **Anonym** die Namen aus. Mit dem AI-Assistenten gibt es eine Zusammenfassung des Logs.

## Replay {#replay}

Das Replay spielt einen aufgezeichneten Einsatz auf der Karte ab:

- **Zeitregler** und **Abspielen** mit 1- bis 120-facher Geschwindigkeit; Leertaste startet und stoppt, Escape schliesst.
- Der Balken unter dem Regler zeigt die aufgezeichneten Zeiträume; in Pausen sind keine Personen sichtbar.
- **Spurlänge**: ganzer Verlauf, die letzten Minuten oder keine.
- Daneben Lage, Einsatzkräfte (mit Zentrieren und Folgen, bei Statusmeldungen mit dem Status der Person zum gewählten Zeitpunkt) und das Log bis zum gewählten Zeitpunkt; ein Klick auf einen Log-Eintrag springt dorthin.
- Das Fenster **Ansicht** blendet Kategorien aus und ändert die Grösse der Positionen; **Auto-Übersicht** hält alle Positionen im Bild.

## After Action Review {#aar}

Ein After Action Review (AAR) hält die Erkenntnisse aus einem beendeten Einsatz fest. Mit dem Recht «After Action Reviews erstellen» öffnest du es in der Verwaltung unter **Einsatzstatistik und Einsatzlog** mit **Erfassen**:

- Links das Formular mit den Feldern der Organisation (Text, Datum, Auswahl, Bilder …), rechts Einsatzdaten, Feedback und Log zum Nachschlagen.
- **Speichern** lässt den Arbeitsplatz offen; ✨ schlägt mit dem AI-Assistenten Texte für leere Felder vor.
- **Speichern und freigeben** (Recht «freigeben») schliesst das Review ab. Freigegebene Reviews sehen die Teilnehmenden unter «Meine Einsätze».
- **Nicht relevant** markiert Einsätze ohne Review.
- **+ Aus den Fotos des Einsatzes** (bei einem Feld mit Bildern, wenn es [Fotos](#einsatz/fotos) gibt): übernimmt die gewählten Fotos als Kopie ins Review, mit einer Legende aus Zeit, Bemerkung und Blickrichtung. Der Knopf erscheint nur mit dem Recht für das After Action Review.

Bei eingeschalteten Statusmeldungen enthält das Review den Abschnitt **Statusverlauf** (Zeit, Name, Status, Ziel), der sich in den mitgelieferten Abschnitten abwählen lässt.

Word und PDF entstehen im Browser. Vor einer Anonymisierung sichert die App freigegebene Reviews als PDF.

## Einsatzfeedback {#feedback}

Nach dem Einsatzende kann die Leitung die Teilnehmenden um ein kurzes **Feedback** bitten (auf Wunsch automatisch). Offene Anfragen erscheinen als Hinweis im Menü und zuoberst in «Meine Einsätze». Die Antworten fliessen ins After Action Review ein; auf Wunsch anonym.

## Statistik {#statistik}

In der Verwaltung unter **Auswertung** gibt es mit dem Recht «Statistik»:

- **Einsatzstatistik und Einsatzlog**: Kennzahlen je Einsatztyp, Liste aller Einsätze mit Log, Replay und AAR.
- **Statistik pro Person**: Einsätze, Einsatzzeit, Reaktionszeit, Eintreffzeit, Zeit vor Ort, Fahrten und Weg je Person, mit Diagrammen und Export als CSV.

![Einsatzstatistik und Einsatzlog](img/admin-einsatzlog.jpg)

## Einsatzarchiv {#archiv}

Mit dem Recht «Einsatzarchiv exportieren» steht bei jedem beendeten Einsatz in der Einsatzstatistik der Knopf **Archiv**. Er erstellt den ganzen Einsatz als ZIP, das sich ohne die App lesen lässt (Aufbewahrung, Rechtsfälle, Übergabe an Behörden). Im Dialog wählst du:

- **Quelle**: «Sicherung vor dem Anonymisieren vom …» (mit allen Namen, wenn vorhanden die Vorgabe) oder «Aktueller Stand». Bei einem anonymisierten Einsatz ist der aktuelle Stand immer anonym.
- **Anonym**: Bezeichnungen statt Namen («Einsatzkraft 3»), ohne Beschreibungen von Rettlingen, Antworten des Feedbacks und Sprachaufnahmen.
- **Sprachaufnahmen**: Aufnahmen der Durchsagen mitliefern.

Das ZIP entsteht im Browser und enthält:

- `log.pdf`, `log.csv` und `nachrichten.csv`: Einsatz, Teilnahmen, Rettlinge, Externe, Einsatzlog und Nachrichten.
- `einsatz.json` und `tabellen/`: alle Daten des Einsatzes, mit Personen, Einrückoptionen, Spezialrollen, Kanälen, Fahrzeugen und Einsatztyp zum Lesen der Verweise.
- `aar_gesichert.pdf` (gesichertes After Action Review) bzw. `aar.pdf` (aktuelles Review, nur mit dem Recht für After Action Reviews).
- `spuren/`: Standortverläufe von Personen, Rettlingen, Fahrzeugen und Luftfahrzeugen als GeoJSON und GPX.
- `durchsagen/`: Aufnahmen und Liste mit Transkript.
- `LIESMICH.txt`: Stand, Quelle, Version der App und SHA-256-Prüfsummen aller Dateien.

Zugangstoken sind nie enthalten, Dokumente der Dokumentenablage ebenfalls nicht. Jeder Export steht im Applikationslog, ohne Inhalt.
