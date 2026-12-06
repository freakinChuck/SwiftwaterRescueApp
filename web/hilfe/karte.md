# Die Karte

Die Karte zeigt standardmässig das Luftbild von swisstopo. Verschieben und zoomen wie gewohnt: ziehen, zwei Finger oder Mausrad.

## Kartenknöpfe {#knoepfe}

Rechts unten liegen die Kartenknöpfe. Rote Zahlen zeigen Ungelesenes oder Offenes (nicht gerettete Rettlinge, ungelesene Nachrichten), die neutrale Zahl bei «Einsatzkräfte» die Zahl der Teilnehmenden.

| Knopf | Öffnet |
|---|---|
| Kamerafokus | Auswahl, was die Karte zeigen soll (siehe unten) |
| Einsatzkräfte | Liste aller Einsatzkräfte, nach Spezialrolle gruppiert ([mehr](#einsatz/einsatzkraefte)) |
| Rettlinge | Vermisste und gefundene Personen ([mehr](#einsatz/rettlinge)) |
| Nachrichten | Nachrichten des Einsatzes ([mehr](#einsatz/nachrichten)) |
| Funk | Durchsagen und Live-Konferenz ([mehr](#einsatz/funk)) |
| Markierungen | PLS, Markierungen, Bereiche, Linien und feste Standorte ([mehr](#einsatz/markierungen)) |
| Messstationen | Pegel und Abfluss ([mehr](#einsatz/messstationen)) |
| Flussdistanz | Distanz zwischen zwei Punkten entlang des Gewässers ([mehr](#einsatz/flussdistanz)) |

Der Knopf **»** über den Kartenknöpfen klappt sie ein, damit am Handy mehr Karte sichtbar ist. Eingeklappt zeigt er die Summe der roten Zahlen. Am Handy decken die Seitenfenster die Kartenknöpfe ab; sie schliessen über ✕.

## Ansicht {#ansicht}

Der Knopf oben rechts (Ebenen-Symbol) öffnet das Fenster **Ansicht**:

- **Grundkarte**: Luftbilder und Karten, die deine Organisation eingeschaltet hat. Die Wahl gilt bis zum Ende des Einsatzes.
- **Auf der Karte**: je ein Häkchen pro Kategorie, zum Beispiel Einsatzkräfte, Externe, Rettlinge, PLS, Suchgebiet, Markierungen, Bereiche, Linien, Helikopter, Messstationen, Unwetterwarnungen, Abgesuchte Strecken, Fotos (siehe [Fotos](#einsatz/fotos)), Fahrzeuge, die Geodaten-Ebene und der **Richtungskegel (eigener Standort)**. «Alle einblenden» und «Alle ausblenden» schalten alle auf einmal.
  - Unter **Unwetterwarnungen** stehen die Gefahrentypen, die deine Organisation eingeschaltet hat, mit der Zahl aktueller Warnungen. Jeden Typ schaltest du einzeln ein oder aus, auch wenn gerade keine Warnung besteht; ein Häkchen blendet die Kategorie wieder ein. Die Wahl gilt nur für die Karte und nur auf diesem Gerät.
- **Feste Standorte** mit ihren Kategorien und «Namen auf der Karte».

Gruppen mit Unterpunkten (**Feste Standorte**, **Geodaten**, **Unwetterwarnungen**, **Fliessgeschwindigkeit je Abschnitt**) sind zugeklappt. Der Pfeil ▸ rechts an der Zeile klappt die Unterpunkte auf (▾); das Häkchen der Gruppe bleibt dabei unverändert. Welche Gruppen aufgeklappt sind, merkt sich das Gerät.

![Fenster «Ansicht»](img/ansicht.jpg)

Neben ✕ wechselt der Knopf ☀️/🌙 zwischen hellem und dunklem Farbschema (siehe «Profil und Einstellungen»). Links daneben schaltet der Knopf 🧤 den Handschuhmodus ein und aus (blau = eingeschaltet). In der App stehen oben im Fenster stattdessen die Schalter «🧤 Handschuhmodus» und «🌙 Nachtmodus» (Immer/Aus; «nachts automatisch» gibt es in den Einstellungen). Die Auswahl gilt nur für die Karte auf diesem Gerät; die Listen in den Seitenfenstern bleiben vollständig. Ausgeblendete Sicherungsposten begrenzen das Suchgebiet weiterhin.

## Kamerafokus {#kamerafokus}

**Kamerafokus** richtet die Karte aus:

- **Suchgebiet**: das ganze Suchgebiet, bei mehreren PLS zusätzlich je Teilgebiet.
- **Einsatzkräfte**: alle Einsatzkräfte mit Standort.
- **Auto-Übersicht**: Die Karte hält bei jeder Aktualisierung alle sichtbaren Positionen im Bild. Sie endet, sobald du die Karte von Hand verschiebst oder zoomst.

![Kamerafokus](img/kamerafokus.jpg)

In der Liste der Einsatzkräfte kannst du einer Person **folgen**: Die Karte bleibt dann auf ihr. Folgen endet über ✕ im Hinweis oben, beim Verschieben der Karte oder wenn die Person den Einsatz verlässt.

## Karte drehen {#drehen}

Am Handy drehst du die Karte mit zwei Fingern, am Computer mit Shift + Mausrad oder durch Ziehen am Kompass über den Zoomknöpfen. Die Kompassnadel zeigt immer nach Norden; ein Klick auf den Kompass richtet die Karte wieder nach Norden aus.

## Eigener Standort {#eigener-standort}

Der blaue Punkt mit dem Genauigkeitskreis ist dein eigener Standort, auch ohne Einsatz. Er dient nur der Anzeige. Gesendet wird dein Standort nur, wenn du an einem Einsatz [teilnimmst](#alarm/standort). Nimmst du mit einer Einrückoption ohne Standort teil, ist der Punkt ausgeblendet.

Ein blauer, nach aussen verblassender **Richtungskegel** am Punkt zeigt, in welche Richtung du das Gerät hältst. Er nutzt den Kompass des Geräts; ohne Kompass gilt deine Bewegungsrichtung (ab etwa 1 m/s). Am iPhone fragt der Browser einmal nach der Erlaubnis für den Kompass, sie wird bei der nächsten Berührung des Bildschirms abgefragt. Die Richtung bleibt auf deinem Gerät und wird nicht gesendet. Den Kegel schaltest du im Fenster [Ansicht](#karte/ansicht) unter «Richtungskegel (eigener Standort)» aus; der Schalter erscheint auf Geräten mit Touchbedienung oder sobald ein Kompasswert vorliegt.

Ohne Einsatz zeigt die Karte beim Öffnen deinen Standort und die festen Standorte deiner Organisation.

## Suchgebiet {#suchgebiet}

Das Suchgebiet folgt dem Flusslauf ab dem **PLS** (Point last seen, letzter bekannter Ort der vermissten Person). Seine Länge ergibt sich aus der Fliessgeschwindigkeit und der Zeit seit dem PLS. Es umfasst das Gewässer und einen Uferstreifen von 30 m auf jeder Seite und folgt bei Verzweigungen allen Armen.

- Ein **Sicherungs- oder Beobachtungsposten** auf dem Gewässer beendet das Suchgebiet auf seinem Arm, ebenso **Flusssperren** wie Wehre (siehe [Flusssperren](#leitung/flusssperren)).
- Hat jeder Rettling einen eigenen PLS, ist das Suchgebiet die Vereinigung der Teilgebiete.
- Der Hinweis unten links fasst das Suchgebiet zusammen; ein Klick klappt die Angaben je PLS auf.
- Ist das Gewässernetz nicht verfügbar, zeichnet die App einen Kreis um den PLS.
- **Ankunft des Suchgebiets (ETA)**: Bei Einsatzkräften, externen Einsatzkräften (z. B. Posten), Markierungen und festen Standorten flussabwärts des Suchgebiets steht in den Fenstern «Einsatzkräfte» und «Markierungen», in der Personeninfo und beim Antippen einer Markierung oder eines festen Standorts auf der Karte, wann das Suchgebiet die Stelle erreicht, mit Uhrzeit und relativ (z. B. «Suchgebiet hier ca. 14:35 (in 23 min)»). Gerechnet wird entlang des Gewässers mit der Fliessgeschwindigkeit ab dem PLS; die Stelle muss höchstens 150 m neben dem Wasserlauf liegen. Liegt ein Posten oder eine Flusssperre dazwischen, oder liegt die Stelle schon im Suchgebiet oder ausserhalb des geladenen Gewässernetzes, fehlt die Angabe. Das Gewässernetz wird dafür bis zu den Markierungen und Externen (höchstens 30 km vom PLS) geladen; kurz nach dem Setzen einer weit entfernten Markierung kann die Angabe deshalb noch fehlen.

Die Fliessgeschwindigkeit setzen alle Teilnehmenden im Menü (Karte «Fliessgeschwindigkeit & Suchgebiet»).

## Abgesuchte Strecken {#abgesucht}

Ist die Funktion für den Einsatztyp eingeschaltet (sie braucht das Suchgebiet), zeigt die Karte, welche Strecken des Suchgebiets schon abgesucht wurden. Ein Abschnitt (50 m entlang des Gewässers) gilt als abgesucht, sobald eine Einsatzkraft mit geteiltem Standort ihn erreicht hat: im Ufergebiet oder höchstens die in der Verwaltung eingestellte Sichtweite daneben (Standard 30 m), zu Fuss, im Boot oder im Fahrzeug. Das gilt auch ohne laufende Aufzeichnung. Von Hand gesetzte oder ungenaue Standorte (über 50 m) zählen nicht.

- **Grün**: abgesucht. Die Farbe verblasst über die eingestellte Zeit (Standard 2 Stunden), weil sich eine abgesuchte Strecke wieder verändern kann.
- **Grau gestrichelt**: noch nie abgesucht oder zurückgesetzt.
- Die Ebene schaltest du im Fenster [Ansicht](#karte/ansicht) unter «Abgesuchte Strecken» ein und aus.
- Ein Tipp auf einen Abschnitt zeigt, wann und von wem er abgesucht wurde, ob die Einsatzleitung ihn markiert hat, seine Länge und die zusammenhängende Strecke.
- Der Hinweis zum Suchgebiet nennt den Anteil des Abgesuchten, z. B. «Abgesucht: 62 % von 3.4 km, grösste Lücke 1.2 km bei …».

Wie die Einsatzleitung Strecken von Hand markiert, steht im Kapitel [Einsatzleitung](#leitung/abgesucht).

