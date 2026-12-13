# Im Einsatz

## Das Menü {#menu}

Das Menü ☰ zeigt oben den Einsatz: Meldung, Alarmzeit, Alarmstufe, PLS, Fliessgeschwindigkeit und ob der Einsatz aufgezeichnet wird oder öffentlich sichtbar ist. Darunter liegen Register:

| Register | Inhalt |
|---|---|
| Einsatz | Teilnahme, Mein Einsatz, Fliessgeschwindigkeit, Unwetterwarnungen, Pegel & Abfluss, Werkzeuge, AI-Assistent |
| Leitung | nur für die Einsatzleitung, siehe [Einsatzleitung](#leitung) |
| Übung | nur für die Übungsleitung, siehe [Übungen](#planung/freigabe) |
| Log | Einsatzlog live |
| Info | deine Rechte in diesem Einsatz, Person, Server, Version |

![Register «Einsatz»](img/menu-einsatz.jpg)
![Register «Info» mit den eigenen Rechten](img/menu-info.jpg)

Beim Öffnen steht das Menü immer auf «Einsatz» (für die Übungsleitung auf «Übung»).

## Einsatzkräfte {#einsatzkraefte}

Der Kartenknopf **Einsatzkräfte** öffnet die Liste aller Teilnehmenden, gruppiert nach Spezialrolle, darunter die externen Einsatzkräfte und die Fahrzeuge. Je Person siehst du Einrückoption, Alter des Standorts und Koordinaten.

![Liste der Einsatzkräfte](img/einsatzkraefte.jpg)

- **Zentrieren** schiebt die Karte zur Person, **Folgen** hält sie im Bild.
- **ℹ Info** zeigt Profilbild, Spezialrolle, Einrückoption und Einsatzgruppen. Dasselbe Fenster öffnet sich beim Antippen einer Einsatzkraft auf der Karte.
- 🧭 übergibt den Standort an deine [Navigations-App](#einsatz/navigation).
- Die Gruppen lassen sich auf- und zuklappen; das Gerät merkt es sich.

Die Einsatzleitung kann hier Spezialrollen ändern, Personen aus dem Einsatz entfernen und [externe Einsatzkräfte](#leitung/externe) erfassen.

## Status und Eintreffzeit {#status}

Ist die Funktion **Statusmeldungen** für den Einsatztyp eingeschaltet, hat jede Einsatzkraft einen Status (zum Beispiel Unterwegs, Vor Ort, Pause). Er ist unabhängig von der Einrückoption; diese bestimmt nur das **Ziel**, zu dem du fährst (meist der PLS, ein Stützpunkt oder dein Posten gemäss Einsatzkonzept).

**Mein Status** (Register «Einsatz»):

- Mit den **Statusknöpfen** meldest du, was du gerade tust. Die Farben entsprechen der Liste der Einsatzkräfte.
- Bis du am Ziel bist, gilt **Unterwegs** mit der voraussichtlichen Eintreffzeit («~12 min»). Sobald du im Umkreis des Ziels bist, wechselt der Status selbst auf **Vor Ort**; bei einem Stützpunkt zuerst auf **Am Stützpunkt** und beim Weiterfahren wieder auf «Unterwegs» zum nächsten Ziel. Von Hand gewählte Status (zum Beispiel Pause) ändert die App nicht.
- **Zum Ziel** übergibt das Ziel an deine [Navigations-App](#einsatz/navigation), **Ziel entfernen** löscht es.
- Teilst du keinen Standort, steht **Kein Standort**. Du kannst dann **Eintreffen in (Minuten)** angeben.
- Navigierst du mit 🧭 zu einem Ort, wird er automatisch dein neues Ziel.
- **Im Wasser** ist mit der [Wasserzeit](#einsatz/wasserzeit) gekoppelt: Wer ins Wasser geht, hat den Status, und wer an Land geht, kehrt zum früheren Status zurück.
- Bei **Abgelöst** fragt die App, ob du den Einsatz auch verlassen willst.

Im Fenster **Einsatzkräfte** schaltest du mit dem Knopf oben zwischen **Nach Rolle** und **Nach Status** um (das Gerät merkt es sich). Nach Status siehst du mit Zähler, wer vor Ort und wer unterwegs ist, samt Ziel und Eintreffzeit. Der Statuspunkt erscheint auch am Marker, die Zahlen im Einsatz-Chip.

**Einsatzleitung:** Der Knopf **Status** bei einer Person (Liste und Personeninfo) öffnet einen Dialog, in dem du ihren Status änderst und ihr ein **neues Ziel** gibst: PLS, Posten gemäss Einsatzkonzept, eine Markierung, einen festen Standort oder einen Punkt auf der Karte. Die Person erhält eine Nachricht mit dem Ziel. Ist die Warnung am Einsatztyp eingeschaltet, kennzeichnet die App Personen orange, die sich vom Ziel entfernt haben («Unterwegs / Ziel unbekannt»); nur die Einsatzleitung sieht das. Ein neues Ziel beendet die Warnung.

Die [öffentliche Ansicht](#leitung/oeffentlich) zeigt nur anonyme Zähler.

## Nachrichten {#nachrichten}

Der Kartenknopf **Nachrichten** öffnet den Verlauf. Alle, die den Einsatz angenommen haben, sehen alle Nachrichten. Die Empfänger bestimmen nur, wer benachrichtigt wird; an dich gerichtete Nachrichten sind markiert. Die rote Zahl am Knopf zeigt Ungelesenes.

![Nachrichten](img/nachrichten.jpg)

1. Text eingeben.
2. Optional Empfänger wählen (nach Spezialrolle gruppiert). Ohne Auswahl werden alle benachrichtigt.
3. Optional **Als Markierung auf der Karte**: am eigenen Standort oder an einem Punkt, den du danach auf der Karte antippst.
4. **Senden**.

Nachrichten speichern deinen Standort, sofern du ihn teilst. Markierungen von Nachrichten erscheinen als eigene Kategorie auf der Karte; entfernen kann sie die sendende Person oder die Einsatzleitung. Wer senden darf, legt die Verwaltung je Spezialrolle fest.

## Rettlinge {#rettlinge}

Der Kartenknopf **Rettlinge** zeigt die gesuchten Personen in drei Gruppen: **Vermisst** (ohne Standort), **Standort bekannt** und **Gerettet**. Die rote Zahl zählt die nicht geretteten.

![Rettlinge](img/rettlinge.jpg)

- **+ Rettling erfassen**: Name und Beschreibung. Ohne Namen heisst er «Unbekannter Rettling».
- **📍 Fundort**: am eigenen Standort oder auf der Karte gewählt. Es gilt der zuletzt gemeldete Fundort.
- **Gerettet** bzw. **Zurücknehmen**.
- **Suchgebiet** (bei vermissten): Kamerafokus auf sein Teilgebiet.
- **⋯** klappt weitere Knöpfe auf: Fundort zurücksetzen, **PLS setzen** (eigener PLS für diesen Rettling), Bearbeiten und, für die Einsatzleitung, Entfernen.

Erfassen, Fundort melden und «gerettet» melden dürfen alle, die den Einsatz angenommen haben.

## Markierungen {#markierungen}

Der Kartenknopf **Markierungen** zeigt drei Gruppen:

- **Point last seen (PLS)**: der PLS des Einsatzes und die PLS der Rettlinge. Blasse PLS zählen nicht mehr fürs Suchgebiet (Rettling gefunden).
- **Lage**: Markierungen, Bereiche und Linien der Einsatzleitung.
- **Feste Standorte**: Orte der Organisation wie Bootseinwasserungen oder Magazine, mit Suchgebiet aufgeteilt in «Im Einsatzgebiet» und «Ausserhalb».

![Markierungen](img/markierungen.jpg)

Mit den Häkchen blendest du einzelne Einträge oder ganze Gruppen auf der Karte aus; **Zeigen** schiebt die Karte hin. Neue Markierungen, Bereiche und Linien setzt die Einsatzleitung (siehe [Lage zeichnen](#leitung/lage)).

### Codes an festen Standorten {#codes}

Hat ein fester Standort Codes (zum Beispiel für den Schlüsseltresor, das Tor oder die Alarmanlage), steht im Popup des Standorts (in der App im Info-Blatt) der Abschnitt **🔑 Codes (Abruf wird protokolliert)**. Er erscheint nur, wenn dein Konto das Recht «Codes der festen Standorte abrufen» hat. Antippen zeigt den Code gross an; **Kopieren** übernimmt ihn in die Zwischenablage. Das Fenster schliesst sich nach 60 Sekunden von selbst. Jeder Abruf wird mit deinem Namen, der Zeit und dem Einsatz protokolliert. Gib Codes nie weiter, die Verwaltung der Organisation kann die Abrufe einsehen.

## Fliessgeschwindigkeit {#fliessgeschwindigkeit}

Im Register «Einsatz» setzen alle Teilnehmenden die **Fliessgeschwindigkeit** (in der Einheit aus dem Profil, m/s oder km/h). Daraus berechnet die App die Länge des Suchgebiets. Die Messstationen beim PLS (siehe unten) helfen bei der Einschätzung.

### Geschwindigkeit je Abschnitt {#abschnitte}

**Aus den Messstationen:** Gibt es beim PLS eine Messstation mit Kennlinie, musst du nichts eingeben. Die App zeigt die **Grundgeschwindigkeit** aus dieser Station beim aktuellen Abfluss. Jeder Abschnitt erhält seine Geschwindigkeit aus seiner eigenen Station und seinem Faktor. Die Werte stehen so im richtigen Verhältnis zueinander und folgen dem Abfluss. Hast du im Wasser gemessen, gleicht **An einem Punkt gemessen …** alle Werte im selben Verhältnis an. **Von Hand setzen …** ersetzt den Wert aus den Messstationen, **Aus den Messstationen übernehmen** stellt ihn wieder her.

Ohne Messstation mit Kennlinie (oder von Hand gesetzt) gibst du die Geschwindigkeit ein. Sind für das Gewässer Abschnitte eingerichtet (Verwaltung → «Pegel & Abfluss»), ist der eingegebene Wert die **Grundgeschwindigkeit**: Er gilt ausserhalb der Abschnitte, in den Abschnitten gilt Grundgeschwindigkeit × Faktor des Abschnitts (z. B. langsamer im Stau, schneller in einer Engstelle). Ohne Abschnitte gilt der Wert für den ganzen Flusslauf.

- **Geschwindigkeit je Abschnitt** (aufklappen): «Faktoren der Abschnitte anwenden» schaltet die Faktoren für diesen Einsatz aus und ein (Vorgabe aus der Verwaltung). ✎ setzt die Geschwindigkeit eines Abschnitts von Hand, ↺ nimmt sie zurück. Wer die Grundgeschwindigkeit ändert, passt alle übrigen Abschnitte im gleichen Verhältnis an.
- **An einem Punkt gemessen …**: Punkt auf der Karte antippen und die dort gemessene Geschwindigkeit eingeben (z. B. mit einem Treibkörper). Mit Werten aus den Messstationen gleicht die App alle Geschwindigkeiten im Verhältnis «gemessen ÷ Wert der Station an diesem Punkt» an. Sonst rechnet sie mit dem Faktor des Abschnitts an diesem Punkt die Grundgeschwindigkeit zurück.
- **Zuschlag Suchgebiet**: verlängert die Driftdistanz des Suchgebiets um einen Prozentsatz, z. B. +20 % als Reserve. Leer = Vorgabe der Verwaltung.

Das Suchgebiet rechnet in jedem Abschnitt mit dessen Geschwindigkeit; der Hinweis unten auf der Karte nennt Zuschlag und «mit Geschwindigkeit je Abschnitt».

### Vorhersage {#vorhersage}

Hat die massgebende Messstation beim PLS eine Kennlinie (Verwaltung), zeigt die Karte eine **Vorhersage der Fliessgeschwindigkeit**:

- **Vorschlag jetzt**: Driftgeschwindigkeit mit Unter- und Obergrenze aus dem aktuellen Abfluss. Die Obergrenze enthält eine Zusatzmarge für die schnellere Hauptströmung in der Flussmitte (Angabe unter dem Diagramm). **Übernehmen** setzt den Wert; die App ändert ihn nie selbst.
- **Diagramm**: die letzten 12 Stunden (weiss), die Vorhersage (blau) mit Band und der eingestellte Wert (gelb gestrichelt).
- **In 3 / 12 / 24 / 48 h**: die erwartete Geschwindigkeit. Quelle ist die Abflussvorhersage des BAFU; ohne sie bleibt der Abfluss wie jetzt.
- **Abschnitte bis Ende Suchgebiet**: Stau, Schwellen, Engstellen und freie Strecken mit eigener Geschwindigkeit. Auf der Karte erscheinen sie als farbige Linien (Fenster «Ansicht», Kategorie «Fliessgeschwindigkeit je Abschnitt»). Darunter blendet «Ganzer Flusslauf» alle Abschnitte der Gewässer beim Einsatz bzw. bei den eigenen Messstationen ein, in den Farben der Verwaltung (Stau, Schwellen, Engstelle, frei), auch ausserhalb des Suchgebiets und ohne Einsatz.

Weicht die Vorhersage deutlich vom eingestellten Wert ab, steigt der Abfluss stark, gilt eine neue Gefahrenstufe oder kommt eine neue Vorhersage, erhält die Einsatzleitung eine Meldung (auf Wunsch der Verwaltung alle Teilnehmenden); sie steht auch im Einsatzlog. Die Vorhersage ändert die eingestellte Geschwindigkeit nie selbst.

## Wasserzeit {#wasserzeit}

Die **Wasserzeit** überwacht, wie lange jemand im Wasser ist (Swimmer, Bootsbesatzung im Wasser), ähnlich der Atemschutzüberwachung. So bleibt niemand unbemerkt zu lange im kalten Wasser.

1. Im Register «Einsatz», Karte **Wasserzeit**, deinen **Kälteschutz** prüfen (ohne, Neoprenanzug, Trockenanzug). Vorgewählt ist deine Vorgabe aus dem Profil (Karte «Wasserzeit»), sonst die zuletzt verwendete, sonst die der Organisation. Ändern kannst du ihn jederzeit, auch an Land.
2. **🌊 Ich gehe ins Wasser** antippen. Die Zeit läuft, oben auf der Karte steht sie mit dem Knopf **An Land**.
3. Zurück an Land: **Zurück an Land** antippen.

Der **Richtwert** hängt vom Kälteschutz und von der Wassertemperatur ab. Die Temperatur kommt von der nächsten Messstation des BAFU; die Einsatzleitung kann sie von Hand setzen. Ohne Temperatur gilt der Richtwert der kältesten Stufe.

Die Zeit steht bei der Person im Fenster «Einsatzkräfte», in der Personeninfo und als Chip unter ihrem Marker auf der Karte: **blau** läuft, **gelb** ab der Vorwarnung (Standard 75 %), **rot** ab dem Richtwert. Bei der Vorwarnung und beim Erreichen des Richtwerts erhalten du und die Einsatzleitung eine Meldung; beides steht im Einsatzlog.

> Je nach Einstellung erkennt die App den Aufenthalt im Wasser auch selbst: Ist dein Standort eine Weile sehr nahe an der Gewässerachse (nicht in einem Fahrzeug und nicht in Fahrt), beginnt die Wasserzeit, und du erhältst einen Hinweis. Stimmt das nicht, tippst du **Zurück an Land**. Das braucht das Gewässernetz (Funktion «Suchgebiet»).

Die Einsatzleitung startet und beendet die Wasserzeit auch für andere (Knöpfe **🌊 Ins Wasser** und **An Land** im Fenster «Einsatzkräfte» und in der Personeninfo) und setzt die Wassertemperatur in der Karte «Wasserzeit». Dort stellt sie unter **Kälteschutz der Einsatzkräfte** auch den Kälteschutz jeder Person ein, bevor sie ins Wasser geht; läuft die Wasserzeit schon, gilt der neue Richtwert sofort.

> Liegt keine BAFU-Station mit Wassertemperatur in der Nähe des PLS oder der Einsatzkräfte, steht die Temperatur auf «unbekannt». Die App sucht dann jede Minute erneut, sobald Standorte gemeldet werden.

## Flussdistanz {#flussdistanz}

Das Werkzeug **Flussdistanz** misst die Distanz zwischen zwei Punkten entlang des Gewässers. Du findest es als Kartenknopf und im Menü unter «Werkzeuge», auch ohne Einsatz.

1. Kartenknopf **Flussdistanz** antippen.
2. Startpunkt A auf der Karte antippen.
3. Zielpunkt B antippen.

Die App setzt beide Punkte aufs nächste Gewässer und zeigt die Distanz entlang des Gewässers und in Luftlinie, die Fliessrichtung, die Treibzeit mit der Fliessgeschwindigkeit des Einsatzes (ohne Einsatz gibst du sie ein) und die Dauer für einige Vergleichsgeschwindigkeiten. Passiert der Weg ein Wehr oder eine andere Gefahrenstelle, steht das ebenfalls dabei. Gibt es für das Gewässer Abschnitte, steht zusätzlich die Treibzeit **nach Abschnitten** mit der aktuellen Vorhersage. Höchstens 50 km Luftlinie.

## Navigation {#navigation}

Der Knopf 🧭 bei Einsatzkräften, Rettlingen, PLS, Markierungen, festen Standorten und Messstationen übergibt das Ziel an deine Navigations-App (Google Maps, Apple Karten, Waze oder eine andere App). Welche App, wählst du im [Profil](#profil/anzeige). Hat ein fester Standort mehrere Navigationspunkte (zum Beispiel Zufahrten), wählst du einen aus.

Marker ohne Popup (Einsatzkräfte, PLS) fragen beim Antippen kurz nach, damit sich die Navigations-App nicht aus Versehen öffnet.

## Messstationen {#messstationen}

Der Kartenknopf **Messstationen** zeigt Pegel, Abfluss und Wassertemperatur der BAFU-Messstationen:

- **Beim PLS**: die nächsten Stationen, mit den Werten bei Einsatzbeginn und den aktuellen.
- **Meine Messstationen**: deine eigene Auswahl, auch ohne Einsatz (im [Profil](#profil/messstationen)).

Bei Stationen mit Kennlinie steht zusätzlich die aktuelle **Fliessgeschwindigkeit** (Bereich in m/s). **Kennlinie** (in der Liste und im Popup des Markers) zeigt den Querschnitt des Flussbetts mit dem Wasserspiegel und die Geschwindigkeit je Abfluss. Über dem Querschnitt schaltest du zwischen **Tief / Hoch** (Niedrig- und Hochwasser des letzten Jahres) und **Gefahrenstufen** um: Dann zeigen farbige Bänder, ab welchem Wasserspiegel welche Gefahrenstufe des BAFU gilt, und die gestrichelte Linie den Wasserspiegel jetzt (nur bei Stationen mit Grenzwerten für den Abfluss).

![Messstationen](img/messstationen.jpg)

**Warnung bei steigendem Pegel oder Abfluss:** Während des Einsatzes beobachtet die App die Stationen beim PLS und bis zu zwei Stationen flussaufwärts. Steigt der Abfluss (bei Stationen ohne Abfluss der Pegel) innerhalb kurzer Zeit stark an oder meldet das BAFU eine höhere Gefahrenstufe, erscheint eine Warnung:

- Im **Kopf des Menüs** steht ein blauer Chip 🌊 mit der neusten Warnung (und «+n» für weitere).
- Oben in der Karte **Pegel & Abfluss** und im Fenster **Messstationen** stehen die Warnungen der letzten Stunde, die **Schwallbetriebe** im Umkreis und die überwachten Stationen.
- Die Warnung erscheint im Einsatzlog und als Hinweis; die aktiven Teilnehmenden erhalten zudem einen Push mit hoher Stufe (kritisch, wenn der Einsatztyp Nachrichten kritisch meldet; keiner bei der Stufe «Keine»).
- Eine weitere Warnung zur selben Station folgt erst, wenn der Wert nochmals um die Schwelle steigt.

**Schwallbetriebe** sind Kraftwerke, die das Wasser plötzlich einleiten können. Liegt einer im Umkreis des PLS, steht das im Einsatzlog und in jeder Warnung, und er trägt auf der Karte das Zeichen 🌊. Die App gibt dazu keine Empfehlung zur Fliessgeschwindigkeit; die Lage beurteilt die Einsatzleitung.

Die Marker auf der Karte sind nach der Gefahrenstufe eingefärbt. Die Werte zu Beginn und am Ende eines Einsatzes stehen im Einsatzlog.

## Unwetterwarnungen {#unwetter}

Die App zeigt die amtlichen Unwetterwarnungen von MeteoSchweiz, sofern deine Organisation die Funktion eingeschaltet hat:

- **Im Kopf des Menüs** steht ein Chip mit der höchsten Warnung, die den Einsatz betrifft (Gebiet berührt den PLS, das Suchgebiet oder den Standort von Einsatzkräften), und der Zahl weiterer Warnungen.
- **Karte «Unwetterwarnungen»** im Register «Einsatz»: die betroffenen Warnungen mit Gebiet, Zeitraum und Text; die Details klappst du auf. Mit **Alle Warnungen auf der Karte zeigen** blendest du auch die übrigen ein.
- **Auf der Karte** sind die Warngebiete nach Gefahrenstufe eingefärbt (2 mässig bis 5 sehr gross), künftige Warnungen gestrichelt. Das ⚠ in der Mitte eines Gebiets öffnet die Details. Die Kategorie schaltest du im Fenster [Ansicht](#karte/ansicht) ein und aus. Dort wählst du auch die Gefahrentypen einzeln; das betrifft nur die Karte, der Chip und die Karte im Register «Einsatz» zeigen weiterhin alle betroffenen Warnungen.
- Eine **neue oder höhere Warnung** erscheint im Einsatzlog und als Hinweis; je nach Einstellung erhalten die aktiven Teilnehmenden auch einen Push.

Die Texte stammen unverändert von MeteoSchweiz (in der Sprache der Oberfläche, sonst Deutsch). Ohne Einsatz erscheinen die Warnungen auf der Karte, wenn deine Organisation das erlaubt.

## Funk {#funk}

Ist der Funk eingerichtet, öffnet der Kartenknopf **Funk** zwei Register:

- **Live-Konferenz**: Sprechfunk in Echtzeit in einem Kanal. **Beitreten** und **Verlassen** gibt es auch direkt auf der Karte links unten. Mit der Live-Taste sprichst du, solange du sie hältst; «Mikro offen» lässt das Mikrofon offen.
- **Durchsagen**: Sprachnachrichten. Taste gedrückt halten, sprechen, loslassen. Andere hören die Durchsage sofort oder später; sie steht mit ▶ im Log und, falls eingerichtet, auch als Text.

Welche Kanäle du hörst und wo du sprechen darfst, hängt von deiner Spezialrolle und der Einsatzleitung ab. Die Einsatzleitung kann Personen stummschalten. Im Profil stellst du ein, ob Durchsagen automatisch abgespielt werden («Mithören»).

## Fahrzeuge {#fahrzeuge}

Fahrzeuge mit einem Bluetooth-Beacon erscheinen auf der Karte, sobald die native App eines Teilnehmenden sie sieht. Die Liste steht im Fenster «Einsatzkräfte» unter «Fahrzeuge»: wer darin sitzt, was verladen ist (Boot auf dem Anhänger) und wo es zuletzt gesehen wurde. Verladen und abladen geht über das Popup des Fahrzeugs. Ein Fahrzeug, das nicht einsatzbereit ist (⛔) oder einen einsatzrelevanten Mangel hat (⚠), ist im Symbol, in der Liste und im Popup markiert.

## Checklisten {#checklisten}

Ist die Funktion eingeschaltet, zeigt das Register **Einsatz** die Karte **Checklisten**: die Listen für dich (alle Einsatzkräfte, deine Spezialrolle) und für dein Fahrzeug. Fahrzeuglisten sind gemeinsam für die ganze Besatzung; **Weiteres Fahrzeug** öffnet die Liste eines anderen Fahrzeugs passender Art.

Jede Änderung wird sofort gespeichert: Häkchen setzen, Zahl oder Text eingeben. Mit ⚠ meldest du beim Punkt einen **Mangel** mit Beschreibung; «einsatzrelevant» zeigt ihn allen im Einsatz beim Fahrzeug. Eigene Meldungen lassen sich zurückziehen, solange die Liste offen ist. **Erledigt** schliesst die Liste ab (bei offenen Punkten mit Rückfrage), **Wieder öffnen** macht sie wieder änderbar. Listen «nach Einsatzende» füllst du danach unter [Meine Einsätze](#auswertung/checklisten) aus.

## Notruf (SOS) {#sos}

Gerätst du selbst in Not, halte den roten Knopf **SOS** oben links auf der Karte **2 Sekunden** gedrückt. Danach läuft ein kurzer Countdown: **Abbrechen** stoppt einen versehentlichen Notruf, **Sofort senden** schickt ihn ohne Warten. Den Knopf gibt es nur, solange du am Einsatz teilnimmst.

Der Notruf alarmiert – je nach Einstellung der Organisation – die Einsatzleitung und die Einsatzkräfte in deiner Nähe **kritisch**, mit deinem Namen und Standort. Bei ihnen erscheinen ein Vollbild mit Distanz, 🧭 und **Quittieren**, eine rote Leiste oben und ein blinkender Marker an deinem Standort; die Karte springt zu dir. Bist du in einer Live-Konferenz, ertönt dort ein Signalton.

Sobald jemand quittiert, siehst du in deiner Leiste «gesehen von …». Ist die Gefahr vorbei, tippe auf **ENDE** (bzw. **Beenden** in der Leiste); beenden kann auch die Einsatzleitung. Notruf, Quittung und Ende stehen im Einsatzlog und im Replay.

> ! Der Notruf ersetzt keinen Anruf bei 112/144/117, wenn Hilfe von aussen nötig ist.

## Totmann: «Alles in Ordnung?» {#totmann}

Ist die Totmann-Funktion für den Einsatztyp eingeschaltet, überwacht die App Einsatzkräfte, die die Organisation dafür gewählt hat (bestimmte Rollen oder Einrückoptionen mit Standortfreigabe, oder wer gerade im Wasser ist). Bewegst du dich dann einige Minuten kaum (Standard: 5 Minuten, weniger als 20 m), erscheint ein Vollbild **«Alles in Ordnung?»** mit Countdown und Ton. Tippe auf **OK – alles in Ordnung**, sobald du antworten kannst; auch eine erkannte Bewegung beendet die Rückfrage. Die native App nutzt dafür zusätzlich den Bewegungssensor deines Geräts.

Antwortest du nicht (Standard: 60 Sekunden), erhält die Einsatzleitung eine Meldung mit deinem letzten Standort. Bleibt auch dann jede Reaktion aus (weitere 60 Sekunden), löst die App automatisch einen [Notruf](#sos) aus.

**Einsatzleitung:** Die Meldung erscheint als orange Leiste mit dem Namen und einem orangen Ring an der letzten Position auf der Karte. Mit **Zeigen** springt die Karte zur Person, mit **Navigieren** startest du die Route. Hast du die Person erreicht (z. B. per Funk oder Telefon), tippe auf **Kontakt hergestellt**; die Meldung endet damit. Meldet ein Gerät längere Zeit keinen Standort mehr (Standard: 5 Minuten), erhält die Einsatzleitung nur den milderen Hinweis **«Kein Kontakt»**, ohne Rückfrage und ohne Notruf, denn meist ist es nur ein Funkloch.

Meldungen enden auch, wenn sich die Person abmeldet oder entfernt wird und wenn der Einsatz endet. Sie stehen im Einsatzlog.

## Fotos {#fotos}

Ist die Funktion «Fotos mit Standort» für den Einsatztyp eingeschaltet, hältst du Beobachtungen vor Ort als Foto fest, zum Beispiel ein Kleidungsstück am Ufer, Treibgut, eine Gefahrenstelle oder einen Zugang. Der Knopf **Fotos** auf der Karte öffnet das Fenster mit der Galerie; ein Zähler zeigt neue Fotos anderer Personen.

**Foto aufnehmen:** Tippe auf **📷 Foto aufnehmen**. Am Handy öffnet sich die Kamera, am Computer die Dateiwahl. Im Dialog **Foto senden** siehst du eine Vorschau und kannst:

- eine **Bemerkung** schreiben (optional, z. B. «Jacke am Ufer»),
- **Standort mitsenden** (mit Genauigkeit) an- oder abwählen,
- **Blickrichtung mitsenden** an- oder abwählen. Sie stammt aus dem Kompass des Geräts, sonst aus der Bewegungsrichtung des GPS; ohne beides fehlt die Zeile.

Die App verkleinert das Foto vor dem Senden (Standard: längste Seite 1600 Pixel). Ohne Verbindung wartet es im Fenster («Ein Foto wartet auf die Verbindung») und wird nachgesendet, sobald die Verbindung zurück ist. Wurde der Einsatz inzwischen beendet, wird es abgelehnt. Ist der Speicher des Einsatzes voll (Anzeige unter der Galerie), nimmt der Server keine weiteren Fotos an.

**Auf der Karte:** Fotos mit Standort erscheinen als Vorschaubild mit einem Kegel in Blickrichtung. Ein Tipp öffnet ein Popup mit Zeit, Person und Bemerkung. Die Ebene schaltest du im Fenster [Ansicht](#karte/ansicht) unter «Fotos» ein und aus.

**Grossansicht:** Ein Tipp auf ein Foto in der Galerie oder im Popup zeigt es gross. Mit ‹ und › blätterst du, **Auf der Karte** springt zum Aufnahmeort, **Navigieren** startet die Route dorthin, **Speichern** legt das Foto auf dem Gerät ab. Bemerkung ändern und Löschen dürfen die Person, die das Foto aufgenommen hat, und die Einsatzleitung; gelöscht wird für alle. Aufnehmen und Löschen stehen im [Einsatzlog](#einsatz/log).

Sehen können die Fotos alle Teilnehmenden und die Einsatzleitung, nie die [öffentliche Ansicht](#leitung/oeffentlich) und nicht die Partnerorganisationen. Nach dem Einsatz sind sie für Personen mit Zugriff auf das Einsatzlog sichtbar und können ins [Lagebild](#leitung/lagebild) und ins [After Action Review](#auswertung/aar) übernommen werden. Fotos können Personen zeigen und enthalten den Standort; sie werden mit dem Einsatz bzw. nach der eingestellten Frist der Anonymisierung gelöscht.

## Dokumente {#dokumente}

Der Kartenknopf **📚 Dokumente** öffnet die Unterlagen deiner Organisation, auch ohne Einsatz. Zuoberst steht die Suche: Sie findet Titel, Beschreibung, Schlagwörter, den Text von Seiten und den Text von PDFs, mit Seitenzahl. Darunter stehen die Abschnitte, die die Verwaltung eingerichtet hat, zum Beispiel offene Lesebestätigungen, ★ Favoriten, Dokumente an Standorten im Einsatzgebiet, Dokumente für diesen Einsatztyp und die Ordner. Ist es erlaubt, ordnest du die Abschnitte mit **Abschnitte anordnen** für dich.

Jede Zeile zeigt links die Art (PDF, TEXT, LINK …), daneben Titel, Art, Grösse und Stand sowie Chips wie «⬇ offline» oder den Standort (📍). Rechts stehen **Öffnen** und der Stern für Favoriten. Bei Suchtreffern steht statt dessen der Ordner und darunter die Fundstelle, zum Beispiel «S. 3: «… Walze …»» oder «Schlagwort: Walze»; die gesuchten Wörter sind hervorgehoben.

- **Ansehen**: Seiten, Bilder und PDFs zeigt die App direkt an, andere Dateien lädst du herunter bzw. öffnest sie in einer passenden App. Links öffnen im Browser.
- **★** (bzw. ☆) heftet einen Eintrag an. Favoriten und von der Redaktion bestimmte Einträge speichert das Gerät auch **offline**.
- **Lesebestätigung**: Verlangt die Organisation, dass du ein Dokument liest, steht es mit Frist im Menü (Karte «📚 Unterlagen») und mit einem Zähler am Kartenknopf. Unten bzw. oben im Dokument bestätigst du mit **Gelesen und verstanden**.
- **Vorschlagen**: Fehlt etwas oder ist etwas falsch, schickst du der Redaktion einen Vorschlag, bei einem Eintrag oder in einem Ordner. Im Browser kannst du auch eine Datei mitschicken.
- **Feste Standorte**: Hängt ein Dokument an einem Standort (z. B. dem Einsatzplan eines Wehrs), steht es im Popup des Standorts (in der App im Info-Blatt) unter «Dokumente zu diesem Standort»: je Dokument die Art (PDF, TEXT …), der Titel, «offline», wenn es auf dem Gerät gespeichert ist, und der Stand. Antippen öffnet es.

Die Einsatzleitung kann im Register «Leitung» unter **Dokumente für Externe** einzelne Dokumente an Externe ohne App weitergeben: auf der Gastseite des Funks oder über einen eigenen Link. Die Freigabe endet mit dem Einsatz.

## Einsatzlog {#log}

Das Register **Log** zeigt den Ablauf des Einsatzes: Beitritte, Spezialrollen, Fahrten («fährt von A nach B»), Nachrichten im Volltext, Markierungen, Rettlinge, Messwerte und mehr. **Gross-Modus** zeigt das Log bildschirmfüllend, zum Beispiel auf einem Bildschirm im Kommandoposten.

![Register «Log»](img/menu-log.jpg)

## AI-Assistent {#ai}

Hat deine Organisation den AI-Assistenten eingerichtet, findest du im Register «Einsatz» **✨ Lagezusammenfassung** und **✨ Frage stellen**. Der Assistent macht nur Vorschläge; übernommen wird nichts automatisch. Ob er auf Abruf oder begleitend arbeitet, stellst du im [Profil](#profil/ai) ein.

## Werkzeuge {#werkzeuge}

Unter «Werkzeuge» im Menü stehen die [Flussdistanz](#einsatz/flussdistanz) und, je nach Rechten, weitere Hilfsmittel. Sie funktionieren auch ohne laufenden Einsatz.
