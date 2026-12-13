# Verwaltung

Die Verwaltung öffnest du mit ⚙ in der Kopfzeile des Menüs. Sie läuft am besten am Computer. Links stehen die Bereiche nach Kategorien (am Handy als Auswahlliste); du siehst nur die Bereiche, für die du ein Recht hast. Ab neun Bereichen hilft das Suchfeld «Bereich suchen». Der Knopf **?** oben öffnet die Anleitung zum gewählten Bereich.

![Verwaltung, Bereich «Benutzer»](img/admin-benutzer.jpg)

Oben rechts: **Zur Einsatz-App**, **Meine Einsätze** und das Konto-Menü (Sprache, Farbschema 🌓 «Automatisch», «Dunkel» oder «Hell» je Gerät; der Knopf ☀️/🌙 in der Kopfzeile wechselt direkt zwischen hell und dunkel, Passwort ändern, Abmelden, Impressum, Version).

Alle Bereiche sind gleich aufgebaut:

- Einträge stehen als Karten untereinander, die Knöpfe immer in derselben Reihenfolge: eigene Aktionen, **Bearbeiten**, ↑/↓ für die Reihenfolge und zuletzt **Entfernen** bzw. **Deaktivieren**.
- Oben steht **+ Neu …**, bei längeren Listen daneben eine Suche.
- Deaktivierte Einträge stehen zugeklappt unter **Deaktiviert (N)**.
- In Einstellungen speichert **Speichern** die ganze Karte. Nach einer Änderung steht daneben «Ungespeicherte Änderungen»; wechselst du den Bereich, fragt die Verwaltung nach. Was mit «wird sofort gespeichert» bezeichnet ist (z. B. die Funktionen je Einsatztyp), gilt ohne Speichern.

> Rechte gelten immer auch auf dem Server. Was die Verwaltung ausblendet, kann man auch auf anderem Weg nicht ändern.

## Personen {#personen}

### Benutzer {#benutzer}

Personen anlegen, Name und Benutzerrollen ändern, Passwort zurücksetzen und deaktivieren. Mit einem neuen Konto oder einem zurückgesetzten Passwort muss die Person bei der nächsten Anmeldung ein eigenes Passwort setzen.

- **Deaktivieren** meldet die Person ab und trägt sie aus einem laufenden Einsatz aus. Ihre Daten bleiben, sie lässt sich wieder aktivieren.
- **Löschen** gibt es nur für Konten, die sich noch nie angemeldet haben und in keinem Einsatz vorkommen.
- **Endgültig löschen** gibt es für alle übrigen Konten mit dem Spezialrecht «Endgültig löschen» (siehe [Endgültig löschen](#endgueltig)).
- Du kannst nur Personen bearbeiten, deren Rechte du selbst alle hast.
- **2FA ausschalten** erscheint bei Personen mit [Zwei-Faktor-Anmeldung](#profil/zwei-faktor), etwa wenn jemand das Telefon und die Wiederherstellungscodes verloren hat. Die Person meldet sich danach nur mit dem Passwort an. Prüfe vorher, dass die Anfrage wirklich von ihr kommt. Die Spalte **2FA** zeigt den Stand.

### Benutzerrollen {#benutzerrollen}

Rollen bündeln Rechte, zum Beispiel «Einsatzkraft», «Übungsleiter» oder «Systemadministrator». Eine Person kann mehrere Rollen haben und erhält alle Rechte davon. Die Rolle Systemadministrator hat immer alle Rechte und lässt sich nicht ändern. Je Rolle legst du auch fest, welche Einsatzgruppen sie aufbieten darf.

![Benutzerrollen](img/admin-benutzerrollen.jpg)

### Einsatzgruppen {#einsatzgruppen}

Gruppen wie «Bootsgruppe» oder «Ufergruppe» mit Farbe und Mitgliedern. Beim Start eines Einsatzes bietet man Gruppen auf. Je Einsatztyp legt die Verwaltung fest, welche Gruppen aufbietbar und vorausgewählt sind. «Farbe beim Namen anzeigen» zeigt die Gruppe als Punkt bei den Namen in der Verwaltung.

![Einsatzgruppen](img/admin-einsatzgruppen.jpg)

### Abwesenheiten {#abwesenheiten}

Laufende und geplante Abwesenheiten aller Personen (Recht «Abwesenheiten verwalten»). Abwesende werden nicht alarmiert.

Darunter stehen die Personen, die nach ihren [regelmässigen Einsatzzeiten](#profil/einsatzzeiten) gerade nicht einsatzfähig sind, und alle Regeln. **+ Regel** erfasst eine Regel für eine Person, **Ändern** und **Entfernen** wirken wie im Profil. Alles zusammen im Kalender: **📅 Kalender** in der Kopfzeile ([Kalender](#profil/kalender)).

### Ausbildung {#ausbildung}

Katalog der Fähigkeiten (zum Beispiel «Rettungsschwimmer», «Bootsführer») mit Gültigkeit, Vorwarnung, Pflicht je Einsatzgruppe und ob die Person den Abschluss selbst erfasst. Die Übersicht zeigt alle Personen mit dem Stand je Fähigkeit, filterbar nach Einsatzgruppe und «nur mit Handlungsbedarf», mit Export als CSV.

### Erreichbarkeit {#erreichbarkeit}

Zeigt vor dem Ernstfall, wer einen Alarm erhalten würde (Recht «Erreichbarkeit der Geräte prüfen»). Oben steht die Zählung der Personen nach Zustand: **erreichbar**, **eingeschränkt**, **nicht erreichbar**. Mit der Suche und den Filtern nach Einsatzgruppe und Zustand findest du einzelne Personen. Jede Person hat eine Karte mit ihren Apps (Android, iOS) und den Gründen, etwa «Benachrichtigungen aus» oder «Akku-Optimierung». Die Person gilt als so erreichbar wie ihre beste App; ohne App gilt sie als nicht erreichbar («Keine App gemeldet»). Nur die Apps werden verfolgt, Browser nicht. Der Zustand der App (Push, Benachrichtigungen, kritische Hinweise, Akku, Standort) wird beim Öffnen gemeldet.

Karte **Stiller Test der Apps**: Der Server sendet in einstellbarem Abstand (Standard alle 7 Tage) einen Push ohne Anzeige an die Apps. Die App quittiert ihn selbst, auch wenn sie geschlossen ist. Unter Android weckt der Push die App; iOS stellt ihn nicht immer zu und nach dem Beenden der App durch den Benutzer gar nicht, darum gilt dort eine fehlende Quittung nur als eingeschränkt. Fehlt die Quittung nach 24 Stunden, gilt eine Android-App als nicht erreichbar, eine iOS-App nur als eingeschränkt, weil iOS stille Tests nicht immer zustellt. **Stillen Test jetzt senden** löst ihn sofort aus.

Karte **Partnerorganisationen** (nur mit aktiven Partnern, [Föderation](#partner)): Einmal am Tag prüft der Server still die Verbindung zu jeder aktiven Partnerorganisation mit Schlüssel (Option «Partnerorganisationen täglich still prüfen», Standard ein). **Grün**: erreichbar. **Gelb**: «Beim Partner ist kein Einsatztyp von uns zugeordnet» (ein Aufgebot käme nicht an) oder «Noch nicht geprüft». **Rot**: keine Verbindung, Schlüssel abgelehnt oder Uhrzeit weicht ab, oder kein Schlüssel. **Partner jetzt prüfen** löst die Prüfung sofort aus.

Karte **Probealarm**: Auf Wunsch löst der Server regelmässig einen sichtbaren Testalarm aus, wie der [persönliche Testalarm](#profil/alarmierung). Du wählst Wochentag, Uhrzeit, den Rhythmus (jede, jede zweite oder jede vierte Woche oder jeden Monat; monatlich zusätzlich, ob am ersten bis vierten oder am letzten Wochentag des Monats, zum Beispiel am ersten Samstag), die Alarmstufe und die Einsatzgruppen (keine gewählt = alle aktiven Personen). Abwesende erhalten ihn nicht. Läuft ein scharfer Einsatz oder liegt die Zeit mehr als zwei Stunden zurück, fällt er aus. **Probealarm jetzt auslösen** sendet ihn sofort; speichere vorher geänderte Einstellungen. Die Zeiten gelten in Schweizer Ortszeit.

### Passwortregeln {#passwortregeln}

Regeln für neue Passwörter: **Mindestlänge** (Standard 10 Zeichen), wie viele der vier **Zeichenarten** (Kleinbuchstaben, Grossbuchstaben, Ziffern, Sonderzeichen) vorkommen müssen, ob der **Benutzername** und **häufige Passwörter** verboten sind, und **eigene verbotene Begriffe** (zum Beispiel der Name der Organisation), die nirgends im Passwort vorkommen dürfen. Sie gelten beim Ändern des eigenen Passworts, beim Zurücksetzen und für neue Benutzer; ein neues Passwort muss sich immer vom bisherigen unterscheiden. Mit **Bei der Anmeldung prüfen** muss eine Person, deren Passwort die Regeln nicht erfüllt, bei der nächsten Anmeldung zuerst ein neues setzen. Der Dialog «Passwort ändern» zeigt die geltenden Regeln.

Darunter: ob Personen die [Zwei-Faktor-Anmeldung](#profil/zwei-faktor) mit einer Authenticator-App **einrichten dürfen** (Standard ja) und wie viele sie eingeschaltet haben. Ausgeschaltet kann niemand sie neu einrichten; bestehende bleiben gültig.

## Einsatz {#einsatz}

### Einsatztypen {#einsatztypen}

Die Arten von Einsätzen, zum Beispiel «Einsatz», «Übung» oder «Pikettprobe». Für jeden aktiven Typ gibt es in der Einsatz-App einen eigenen Startknopf. Je Typ:

- Name, Farbe, Kategorie (Primär, Sekundär, freies Ereignis),
- **Alarmstufe** (kritisch bis keine), Stufe für Nachrichten und Einsatzende, Ton bei kritischem Alarm,
- aufbietbare und vorausgewählte Einsatzgruppen, Einzelpersonen erlaubt, für Nicht-Aufgebotene sichtbar,
- vorbereitete Übungen erlaubt, Vorauswahl «Aufzeichnen».

**Ton bei kritischem Alarm** (oben in der Liste): Vorgabe der Organisation für alle Typen ohne eigenen Ton, standardmässig das Martinshorn (Zweiklanghorn). Im Dialog eines Typs gilt «Vorgabe der Organisation», bis du einen anderen Ton oder «Ton des Systems» wählst. Jede Person kann in der nativen App im Profil einen eigenen Ton wählen; die Web-App spielt immer ihren eigenen Ton.

Ein neuer Typ übernimmt die Einstellungen eines bestehenden. Gelöschte Typen bleiben bei ihren Einsätzen erhalten.

![Einsatztypen](img/admin-einsatztypen.jpg)

### Einrückoptionen {#einrueckoptionen}

Die Auswahl beim Annehmen eines Einsatzes. Je Option: teilt den Standort, Rechte der Einsatzleitung, zählt bei den Einsatzkräften. Optionen werden deaktiviert statt gelöscht; mindestens eine bleibt aktiv.

![Einrückoptionen](img/admin-einrueckoptionen.jpg)

Für die [Statusmeldungen](#status) hat jede Option ein **Ziel** (PLS, Posten gemäss Einsatzkonzept, fester Standort oder kein Ziel; bei einem festen Standort wählst du ihn), optional ein **Folgeziel** (zum Beispiel erst Stützpunkt, dann PLS) und einen **Anfangsstatus**. «Automatisch» setzt «Unterwegs», ohne Ziel «Vor Ort» und ohne Standortfreigabe «Kein Standort». Eine Person ohne Zuteilung zu einem Posten fährt zum PLS.

### Status {#status}

Verwaltet die Statusmeldungen der Einsatzkräfte (Recht für Einsatzeinstellungen; die Funktion schaltest du je Einsatztyp unter [Funktionen](#funktionen) ein).

![Status](img/admin-status.jpg)

- **Statusliste**: Name, Farbe, Reihenfolge, ob der Status als **verfügbar** zählt, und aktiv oder deaktiviert. Vorgaben sind Unterwegs, Am Stützpunkt, Vor Ort, Im Auftrag, Im Wasser, Pause, Abgelöst, **Kein Standort** und **Unterwegs / Ziel unbekannt**. Systemstatus (mit Kennzeichnung) lassen sich umbenennen und färben, aber nicht löschen; «Kein Standort» und «Ziel unbekannt» setzt nur die App.
- **Eintreffzeit**: **Umwegfaktor** (Vorgabe 1.4) und **Rückfallgeschwindigkeit** (Vorgabe 50 km/h, gilt, wenn jemand steht). Die App schätzt die Ankunft aus der Luftlinie zum Ziel.
- **Eigener Routingdienst** (optional): Art (OSRM oder Valhalla) und Adresse. Der Dienst erhält die Standorte der Einsatzkräfte und ihr Ziel; ohne Antwort oder bei leerer Adresse gilt die Luftlinie. Mit «Verbindung testen» fragen Sie eine Beispielfahrt Bern → Thun ab und sehen Antwortzeit, Fahrzeit und Strecke oder den Fehler; getestet werden auch noch nicht gespeicherte Angaben.
- **Je Einsatztyp**: **Radius** in Metern, ab dem ein Ziel als erreicht gilt (Vorgabe PLS 300 m, Posten, feste Standorte und Markierungen 100 m), die **Warnung «Unterwegs / Ziel unbekannt»** (wenn sich jemand vor Ort mehr als den doppelten Radius entfernt) und die **angebotenen Status**, die man von Hand wählen kann.

Das Ziel jeder Einsatzgruppe stellst du bei den [Einrückoptionen](#einrueckoptionen) ein.

### Spezialrollen {#spezialrollen}

Rollen im Einsatz, zum Beispiel Einsatzleitung, Rettungsschwimmer oder Sicherungsposten. Je Rolle: Reihenfolge, Farbe, **Sicherungsposten** (begrenzt das Suchgebiet), darf Nachrichten senden, darf im Funk sprechen.

![Spezialrollen](img/admin-spezialrollen.jpg)

### Externe Einsatzkräfte {#externe}

Vorlagen für externe Einsatzkräfte (Name, Beschreibung, Spezialrolle, Kürzel, Farbe, optional fester Standort). Die Einsatzleitung wählt sie beim Erfassen im Einsatz.

### Einsatzsymbole {#symbole}

Welche taktischen Symbole für Markierungen zur Wahl stehen und ob Markierungen ohne Symbol erlaubt sind.

### Einsatzkonzepte {#konzepte}

Vorbereitete Lagen für Gewässerabschnitte (Recht «Einsatzkonzepte verwalten»). Oben das **Verhalten je Einsatztyp**: was geschieht, wenn ein PLS im Geltungsbereich liegt (Aus, Nur von Hand, Vorschlagen, Automatisch laden) und ob Anschlusskonzepte vorgeschlagen werden. Ein Konzept kann das Verhalten übersteuern.

**Bearbeiten** öffnet einen Dialog mit Karte:

- **Geltungsbereich**: «Bereich auf der Karte» (Eckpunkte setzen) oder «Entlang Gewässer von A bis B» (A und B setzen, «Abschnitt berechnen» lädt das Gewässernetz; «Puffer» = wie weit ein PLS vom Gewässer entfernt sein darf).
- **Einsatztypen**, für die das Konzept gilt.
- **Elemente**: Posten (Symbol, Spezialrolle als Auftrag, Zuteilung an Personen und Einsatzgruppen, optional Spezialrolle setzen und Fahrzeug), Markierung, Bereich, Linie, Externe Einsatzkraft (auch aus einer Vorlage), Nachricht an alle, Dokumente, Flusssperre ausnehmen bzw. berücksichtigen, Funkkanäle, Nachbieten von Einsatzgruppen, Helikopter einschalten, Aufzeichnung starten. «Beim Laden vorausgewählt» bestimmt die Häkchen der Vorschau. Punkte lassen sich auf der Karte verschieben.

**Aus Einsatz übernehmen …** macht aus Markierungen, Bereichen, Linien und Externen eines Einsatzes oder einer Übung einen Entwurf. Ein Konzept, das schon geladen wurde, lässt sich nur deaktivieren.

![Einsatzkonzepte](img/admin-konzepte.jpg)
![Einsatzkonzept bearbeiten](img/admin-konzept-dialog.jpg)

### Checklisten {#checklisten}

Vorlagen für Material und Fahrzeuge (Recht «Checklisten und Mängel verwalten», Funktion «Checklisten» je Einsatztyp). Je Vorlage:

- **Zeitpunkt**: beim Annehmen (z. B. persönliche Ausrüstung), vor der Abfahrt, nach Einsatzende (Retablieren, Reinigung; bleibt danach unter «Meine Einsätze», bis sie erledigt ist) oder **periodisch** alle n Tage je Fahrzeug, ohne Einsatz (Fälligkeit im Kalender).
- **Gilt für**: alle Einsatzkräfte (je Person), bestimmte Spezialrollen (je Person) oder Fahrzeugarten (je Fahrzeug, eine gemeinsame Liste für die Besatzung). Bei Spezialrollen sind sie nach Kategorie (Primäreinsätze, Sekundäreinsätze, Freie Ereignisse) gruppiert und zeigen nur die Kategorien der gewählten Einsatztypen.
- **Einsatztypen** (stehen oben im Dialog, vor «Gilt für»; keine gewählt = alle) und bei periodischen Kontrollen die **zuständigen Einsatzgruppen** (keine gewählt = alle mit dem Recht).
- **Punkte**: Häkchen, Zahl oder Text, höchstens 100, Reihenfolge mit den Pfeilen.

Eine Vorlage, die schon ausgefüllt wurde, lässt sich nur deaktivieren; Log, After Action Review und Mängel behalten sie.

### Mängel {#maengel}

Offene Mängel je Fahrzeug (und «Material ohne Fahrzeug»), gemeldet in den Checklisten oder hier erfasst. Ein Mangel hat eine Beschreibung und kann **einsatzrelevant** sein: dann erscheint er im Einsatz beim Fahrzeug (⚠), alle übrigen nur hier und in der Detailansicht. **Behoben** schliesst ihn mit einer Bemerkung ab, behobene der letzten 90 Tage stehen darunter und lassen sich wieder öffnen.

**Nicht einsatzbereit** kennzeichnet ein Fahrzeug mit Grund; im Einsatz steht es mit ⛔ in der Liste und im Popup, bis es wieder als einsatzbereit markiert wird. Unter jedem Fahrzeug stehen seine periodischen Kontrollen mit Fälligkeit; **Ausfüllen** öffnet die Kontrolle.

## Planungen {#planungen}

Vorbereitete Übungen, geplante Sekundäreinsätze und freie Ereignisse mit ihren Elementen, Übungsplan und Anmeldungen, Durchführungen mit Log und Replay. Siehe [Übungen und Planungen](#planung/vorbereiten).

## Funktionen {#funktionen-kat}

### Funktionen {#funktionen}

Je Einsatztyp ein- und ausschaltbar: Suchgebiet, Rettlinge, Nachrichten, Markierungen, Externe, Flussdistanz, öffentliche Ansicht, Aufzeichnung, Navigation, feste Standorte, Pegel & Abfluss, Unwetterwarnungen, Personeninfo, Geodaten-Ebene, Funk, Fahrzeuge, Fotos mit Standort. Ausgeschaltete Funktionen verschwinden sofort aus der Einsatz-App, auch im laufenden Einsatz; die bisherigen Daten bleiben erhalten.

![Funktionen je Einsatztyp](img/admin-funktionen.jpg)

### Flussdistanz {#flussdistanz}

Die Vergleichsgeschwindigkeiten, mit denen das Werkzeug Flussdistanz Fahrzeiten berechnet (1 bis 6 Werte).

### Navigation {#navigation}

Welche Navigations-Apps zur Wahl stehen und welche der Standard ist.

### Wasserzeit {#wasserzeit}

Richtwerte der Wasserzeit in Minuten je **Kälteschutz** (ohne, Neoprenanzug, Trockenanzug) und **Wassertemperatur** (Stufen frei wählbar). Die Vorgaben sind ein Vorschlag für aktive Arbeit in der Strömung; gleiche sie mit den Ausbildungsunterlagen der Organisation ab (**Vorgaben einsetzen** stellt sie wieder her). Dazu die Vorwarnung in Prozent, die Stufe der Meldungen und die automatische Erkennung (Abstand zur Gewässerachse, Dauer bis «im Wasser» bzw. «an Land») sowie der Umkreis für die Messstation mit Wassertemperatur. Je Einsatztyp schaltest du die Funktion unter [Funktionen](#funktionen) ein und aus.

### Notruf (SOS) {#sos}

Wer bei einem Notruf alarmiert wird: **Einsatzleitung und Teilnehmende im Umkreis** (Umkreis in km), **nur die Einsatzleitung** oder **alle Teilnehmenden**. Dazu, wie lange der Knopf gedrückt werden muss (1–5 s), die Dauer des Countdowns zum Abbrechen (0–10 s, 0 = ohne) und ob in der Live-Konferenz ein Signalton ertönt. Die Funktion ist anfangs bei allen Einsatztypen ausgeschaltet; du schaltest sie je Einsatztyp unter **Funktionen** ein.

### Totmann {#totmann}

Die Funktion überwacht Einsatzkräfte bei fehlender Bewegung oder Meldung (Bedienung: Kapitel «Einsatz», «Totmann»). Die Funktion selbst schaltest du je Einsatztyp unter **Funktionen** ein und aus. Einstellungen in drei Karten:

- **Wer wird überwacht?** Die Spezialrollen und Einrückoptionen (nur solche mit Standortfreigabe), die überwacht werden, sowie ob auch gilt, wer gerade im Wasser ist (Wasserzeit läuft). Wähle nur Rollen, die sich im Einsatz bewegen; stillstehende Posten würden sonst Fehlalarme auslösen.
- **Stillstand und Rückfrage:** nach wie vielen Minuten mit weniger als wie vielen Metern Bewegung die Rückfrage «Alles in Ordnung?» erscheint, wie lange die Person Zeit zum Antworten hat und wie lange danach bis zum automatischen Notruf; ob der Bewegungssensor der App mitzählt.
- **Kein Kontakt:** ob und nach wie vielen Minuten ohne Standortmeldung die Einsatzleitung den Hinweis «Kein Kontakt» erhält und mit welcher Dringlichkeit. Es gibt dabei keine Rückfrage und keinen Notruf.

Recht: «Funktionen einstellen».

### Abgesuchte Strecken {#abgesucht}

Die Funktion zeigt auf der Karte, welche Strecken des Suchgebiets abgesucht wurden (Bedienung: Kapitel «Karte» und «Einsatzleitung»). Die Funktion selbst schaltest du je Einsatztyp unter **Funktionen** ein und aus; sie braucht das Suchgebiet. Einstellungen:

- **Sichtweite**: wie weit über das Ufergebiet (30 m je Seite) hinaus eine Einsatzkraft Abschnitte als abgesucht erfasst (0–200 m, Standard 30 m).
- **Zeit bis zum Verblassen**: über wie viele Stunden das Grün einer abgesuchten Strecke blasser wird (1–48 h, Standard 2 h); sie zählt danach weiterhin als abgesucht.

Gespeichert wird ein grobes Standortraster mit Zeitpunkt und Person; es wird mit der Aufzeichnung gelöscht (siehe Datenschutz).

Recht: «Funktionen einstellen».

### Fotos {#fotos}

Einsatzkräfte halten Beobachtungen vor Ort als Foto mit Standort fest (Bedienung: Kapitel «Einsatz», «Fotos»). Die Funktion selbst schaltest du je Einsatztyp unter **Funktionen** ein und aus («Fotos mit Standort»). Einstellungen:

- **Speicher je Einsatz** (MB, Standard 200): ist er voll, nimmt der Server keine weiteren Fotos an, bis die Einsatzleitung welche löscht. Der Webspace des Servers muss für alle Einsätze reichen.
- **Längste Seite der Fotos** (Pixel, Standard 1600) und **JPEG-Qualität** (Standard 75 %): Das Gerät verkleinert jedes Foto vor dem Senden entsprechend (etwa 0.3 bis 0.6 MB je Foto).

Die Fotos liegen nur auf dem Server und sind nur mit Anmeldung abrufbar. Sie sind Personendaten (Standort, mögliche Personen im Bild): Sie werden mit dem Einsatz gelöscht oder mit der Stufe «Fotos löschen» der [Anonymisierung](#anonymisierung).

Recht: «Funktionen einstellen».

### Sprache {#sprache}

Die App gibt es auf Deutsch, Englisch, Französisch und Italienisch. Hier stellst du die **Vorgabe der Organisation** ein. Sie gilt für Personen, die selbst keine Sprache gewählt haben und deren Gerät keine dieser Sprachen nutzt, sowie für Push-Meldungen an Personen, die die App noch nie geöffnet haben.

> Übersetzt werden die Texte der App. Was die Organisation selbst erfasst (Einsatztypen, Rollen, Einrückoptionen, Meldungen, Dokumente) und das Einsatzlog bleiben in der Sprache, in der sie geschrieben wurden.

### AI-Assistent {#ai}

Anbieter (OpenAI-kompatibel oder Anthropic), Modell, Schlüssel, Limits und Datenschutz je Einsatztyp (Namen ersetzen, Koordinaten runden). In der Matrix gibst du je Funktion, Rolle und Einsatztyp frei, ob der Assistent aus, auf Abruf oder begleitend arbeitet.

## Karte & Daten {#karte-daten}

### Kartenanbieter {#karten}

Welche Grundkarten (Luftbilder, Karten) zur Wahl stehen, ihre Reihenfolge und der Standard, global und je Einsatztyp. «Testen» lädt eine Beispielkachel.

![Kartenanbieter](img/admin-karten.jpg)

### Koordinaten & Einheiten {#koordinaten}

Das Standard-Koordinatensystem und die Standard-Einheit der Geschwindigkeiten (m/s, km/h oder beides) für Fliessgeschwindigkeit, Flussdistanz und Helikopter. Jede Person kann beides im Profil übersteuern. Die öffentliche Ansicht zeigt immer den Standard.

### Geodaten-Quellen {#geoquellen}

Woher das Gewässernetz für Suchgebiet und Flussdistanz kommt: eigene PostGIS-Datenbank, PostGIS-API und Overpass-Server, in einstellbarer Reihenfolge, mit Zwischenspeicher und Statistik je Server.

### Helikopter {#helikopter}

Quellen der ADS-B-Daten, Filter (Rettungshelikopter, Helikopter, alle), wer die Helikopter sieht, Umkreis mit und ohne Einsatz, Liste der Rettungshelikopter.

### Pegel & Abfluss {#pegel}

Umkreis und Anzahl der Messstationen beim PLS, Seen ja oder nein, Datenquellen mit Test.

**Suchgebiet**: «Faktoren der Abschnitte anwenden» (Vorgabe für jeden Einsatz, dort umschaltbar) und **Zuschlag auf die Driftdistanz** in % (Vorgabe, im Einsatz übersteuerbar).

**Warnung bei steigendem Pegel oder Abfluss**: schaltet die Überwachung im Einsatz ein oder aus (Standard ein). Einstellbar sind der **Anstieg des Abflusses** in % (Standard 20), der **Anstieg des Pegels** in cm für Stationen ohne Abfluss (Standard 10), das **Zeitfenster** in Minuten (Standard 30), der **Umkreis flussaufwärts** in km (Standard 30; 0 = keine Stationen flussaufwärts, Schwallbetriebe dann im Umkreis um jeden PLS wie oben) und **Warnung bei höherer Gefahrenstufe** des BAFU. Schwallbetriebe stellst du bei den [festen Standorten](#standorte) ein (Eigenschaft mit der Wirkung «Schwallbetrieb»).

**Fliessgeschwindigkeit**: Faktoren der Driftgeschwindigkeit (Unter- und Obergrenze), **Zusatzmarge Hauptströmung** (Zuschlag in % auf die Obergrenze, Standard 20 %: in der Flussmitte fliesst das Wasser schneller als der Durchschnitt, den die Kennlinie liefert), Schwellen der Meldungen (Abweichung in %, Horizont = so viele Stunden voraus wird geprüft, Standard 2 h, Anstieg des Abflusses, Gefahrenstufe, neue Vorhersage) und je Einsatztyp Anzeige und Meldungen ein oder aus.

**Kennlinien**: je Station aus den Querprofilen der BAFU-Flussvermessung bzw. aus den Messreihen berechnen («+ Station», «Berechnen» bzw. «Neu berechnen»; das dauert bis eine Minute, der Knopf zählt die Sekunden, danach meldet ein Hinweis das Ergebnis oder den Grund, weshalb es keine Kennlinie gibt), prüfen (Querschnitt des Flussbetts mit dem Wasserspiegel bei tiefem Abfluss (grün, nur in 5 % der Stunden des letzten Jahres tiefer), jetzt (blau) und hoch (rot, höchster Stundenwert des letzten Jahres); umschaltbar auf **Gefahrenstufen**: farbige Bänder je Stufe zwischen den Grenzwerten des BAFU, die Wasserspiegel dazu aus der Kennlinie; darunter das Diagramm v(Q) mit den Stundenwerten als Punkten und der Kennlinie als Linie) oder von Hand übersteuern.

**Abschnitte**: «Vorschlag erzeugen» legt je Gewässer eine lückenlose Strecke über alle Stationen mit Flussvermessung an (wählbar ein Gewässer oder alle; km oberhalb der obersten und unterhalb der untersten Station). Grundlage sind die Bauwerke der BAFU-Flussvermessung: Oberhalb eines **Wehrs** entsteht eine Staustrecke bis dort, wo die Flusssohle höher liegt als 2.5 m unter der Wehrkrone (ohne Längenprofil 1 km, höchstens 15 km), unterhalb ein kurzer Abschnitt «Schwellen» (Tosbecken). **Schwellen und Blockrampen** im Abstand von höchstens 1.5 km bilden zusammen eine Schwellenstrecke; der Name nennt die Bauwerke (z. B. «km 51.1 – km 44.6 (16 Schwellen, 12 Blockrampen)»). Dazwischen bestimmen Gefälle und mittlere Sohlenbreite je Kilometer die Art (flach unter 0.6 ‰ = Stau, deutlich schmaler = Engstelle, sonst frei; ohne Bauwerke nie Schwellen). Jede Station erhält einen eigenen Abschnitt, die übrigen gehören zur nächsten Station. Bestehende Vorschläge ändern sich erst mit einem neuen «Vorschlag erzeugen».

**Weitere Flussläufe**: Die Flussvermessung des BAFU kennt je Gewässer nur einen Lauf. Fliesst das Wasser zusätzlich in einem Kanal neben dem alten Lauf (z. B. Aare bei Brugg) oder in einer Restwasserstrecke, «+ Weiterer Flusslauf» wählen, die Linie entlang des Laufs Punkt für Punkt antippen (Anfang und Ende nahe am Hauptlauf, «Rückgängig» nimmt den letzten Punkt zurück) und «Fertig». Danach Bezeichnung des Laufs (z. B. «Kanal»), Art und Faktor angeben. «Vorschlag erzeugen» legt weitere Flussläufe auch selbst an: wo im Gewässernetz (OpenStreetMap, dieselben Quellen wie das Suchgebiet) ein Fluss oder Kanal vom Hauptlauf abzweigt und wieder einmündet, mindestens 300 m lang und irgendwo mindestens 100 m daneben. Sie heissen wie das Gewässer in OpenStreetMap, sonst «Kanal» bzw. «Seitenarm», sind «frei» mit dem Standardfaktor und werden beim nächsten Vorschlag ersetzt; von Hand gezeichnete an derselben Stelle gehen vor. Ist das Gewässernetz nicht erreichbar, bleiben die bisher vorgeschlagenen. Abschnitte eines weiteren Laufs stehen in der Liste unter dessen Bezeichnung, lassen sich teilen, neu zeichnen und umbenennen. Sie gelten für das Suchgebiet entlang dieses Laufs und erscheinen auf der Karte; die Vorhersage und die Flussdistanz rechnen weiter mit dem Hauptlauf.

**Standardfaktoren je Art** (unter den Abschnitten): der Faktor, den neue Vorschläge und neue Abschnitte je Art erhalten (Vorgabe Staustrecke 0.33, Schwellenstrecke 0.75, Engstelle 1, frei 0.8). Ändert man einen Wert, fragt die App beim Speichern, was mit den bestehenden Abschnitten geschieht: nur die mit dem bisherigen Standardwert anpassen (von Hand gesetzte Faktoren bleiben), alle Abschnitte der Art anpassen oder keine. Die eigenen Abschnitte der Stationen behalten immer den Faktor 1, weil die Station dort selbst misst. In der Liste steht bei jedem Abschnitt die **Bezugsstation**: Ihr Abfluss und der Faktor des Abschnitts ergeben die Fliessgeschwindigkeit dort. Ändern unter «Bearbeiten» bzw. rechts auf der grossen Karte; zur Wahl stehen die Stationen mit Flussvermessung am selben Gewässer. Von Hand gesetzte oder geteilte Abschnitte bleiben bei einem neuen Vorschlag erhalten, der Vorschlag füllt die Strecke zwischen ihnen.

«Auf der Karte bearbeiten» (oder «Gross bearbeiten» auf der kleinen Karte) öffnet die Abschnitte im Vollbild:

- Abschnitt auf der Karte oder in der Liste antippen = auswählen; er klappt in der Liste rechts an seiner Stelle auf (✕ schliesst ihn). Dort Bezeichnung, Bezugsstation, Art (Stau, Schwellen, Engstelle, frei), Faktor und Zusatzmarge (leer = Standard) ändern und «Speichern».
- «Teilen»: den Punkt im Abschnitt antippen, an dem er geteilt wird.
- «Neu zeichnen»: oberes und unteres Ende am Gewässer antippen. Die Punkte werden auf die Flussvermessung gesetzt (höchstens 1.5 km daneben); angrenzende Abschnitte werden gekürzt bzw. verlängert, die Strecke bleibt lückenlos.
- «+ Abschnitt»: Anfang und Ende antippen; überdeckte Abschnitte werden gekürzt oder geteilt.
- Escape bricht das Antippen ab bzw. schliesst die Karte. Alles gilt sofort.

### Unwetterwarnungen {#unwetter}

Amtliche Unwetterwarnungen von MeteoSchweiz (über MeteoAlarm), Recht «Karte und Daten». Einstellbar sind:

- **Gefahrentypen**: Gewitter, Regen, Hochwasser, Regen und Hochwasser und Wind sind vorgewählt; Schnee und Glätte, Nebel, Hitze, Kälte, Waldbrand und Lawinen sind aus.
- **Ab Gefahrenstufe**: 2 (mässig) bis 5 (sehr gross).
- **Auch ohne Einsatz**: Die Warnungen erscheinen auch dann auf der Karte, wenn kein Einsatz läuft.
- **Meldungen**: Eine neue oder höhere Warnung für einen Einsatz erscheint im Einsatzlog und als Hinweis; bei eingeschaltetem Häkchen erhalten die aktiven Teilnehmenden zusätzlich einen Push.
- **Umkreis** (0 bis 30 km): Warngebiete in diesem Abstand um den PLS und die Einsatzkräfte zählen ebenfalls als betroffen (zum Beispiel für das Einzugsgebiet oberhalb).
- **Datenquelle** mit Lizenz, Link «Bedingungen für die Weitergabe» und **Testen**; darunter Stand des letzten Abrufs und **Jetzt abrufen**. Die Warnungen werden höchstens alle 10 Minuten abgerufen.

Ob die Funktion für einen Einsatztyp gilt, steht unter «Funktionen».

### Feste Standorte {#standorte}

Orte, Bereiche und Linien, die in jedem Einsatz auf der Karte stehen, zum Beispiel Bootseinwasserungen, Magazine oder Fahrrinnen. Mit Kategorien (Standard ein- oder ausgeblendet, priorisiert), Eigenschaften (zum Beispiel «Flusssperre», die das Suchgebiet begrenzt, oder eine Warnung, oder «Schwallbetrieb» für Kraftwerke: Hinweis bei Pegel & Abfluss, Zeichen 🌊 auf der Karte) und Navigationspunkten (Zufahrten).

![Feste Standorte](img/admin-standorte.jpg)

**Codes:** Mit dem Recht «Codes der festen Standorte verwalten» legst du an permanenten Standorten Codes ab (Bezeichnung, Code, Bemerkung). Je Standort steht der Knopf «🔑 n Codes»; darunter je Code **Anzeigen**, **Bearbeiten** und **Entfernen**, und **+ Code** fügt einen neuen hinzu. Beim Bearbeiten bleibt der Code unverändert, wenn du das Feld leer lässt. Codes werden verschlüsselt gespeichert und erscheinen nie in Listen oder Exporten (auch nicht im Stammdaten-Export). Abrufen dürfen sie Personen mit dem Recht «Codes der festen Standorte abrufen» im Popup des Standorts. Die Gruppe **🔑 Codes und Zugriffe** zeigt das Zugriffsprotokoll (die neusten 200 Einträge: Zeit, Person, Standort, Code, Vorgang). Das Protokoll wird nach 730 Tagen gelöscht.

> Der Schlüssel der Verschlüsselung liegt ausserhalb der Datenbank (Einstellung `code_key` in `api/config.php` oder Datei `api/data/codes.key`). Ohne ihn sind die Codes verloren: Sichere ihn getrennt von der Datenbank.

### Geodaten übernehmen {#geodaten}

Objekte am Gewässer aus OpenStreetMap (Wehre, Kraftwerke, Brücken, Slipanlagen …) auf einer Karte suchen und als feste Standorte übernehmen. Die App vergleicht übernommene Standorte regelmässig mit der Quelle und meldet Abweichungen.

### Fahrzeuge {#fahrzeuge}

Fahrzeugarten (Boot, Anhänger, Zugfahrzeug) mit Platz und Ladung, Fahrzeuge mit ihrem Beacon (UUID, Major, Minor, optional die MAC-Adresse für den Batteriestand unter iOS; Android-Geräte lernen sie selbst) und dem zuletzt gemeldeten Batteriestand, Standort von Hand setzen und Verbund (welches Fahrzeug was trägt).

## Auswertung {#auswertung-kat}

### Einsatzstatistik und Einsatzlog {#einsatzlog}

Kennzahlen und alle Einsätze mit Log, Replay, After Action Review, Archiv, Anonymisieren und «Aufzeichnung löschen». Siehe [Auswertung](#auswertung/statistik).

### After Action Review einrichten {#aarcfg}

Titel, Logo, Felder des Reviews, mitgelieferte Abschnitte, erlaubte Dokumente je Zustand und das Einsatzfeedback mit seinen Fragen.

### Statistik pro Person {#personenstatistik}

Auswertung je Person mit Filter, Diagrammen und CSV, auch mit der Wasserzeit (Summe der Zeiten im Wasser) sowie der Ø Eintreffzeit und der Zeit vor Ort (Statusmeldungen).

### Einsicht für Einsatzkräfte {#einsicht}

Was Teilnehmende unter «Meine Einsätze» sehen: aus, anonym (Standard) oder vollständig, und welche Knöpfe (Log, Replay, AAR, Word, PDF).

### Anonymisierung {#anonymisierung}

Personendaten beendeter Einsätze in Stufen entfernen: Anzeige anonymisieren, Sprachaufnahmen löschen, Replay, Protokoll, Freitexte, Teilnahmen vom Konto lösen, Fotos löschen, Aufzeichnung löschen. Je Stufe und Einsatztyp eine Frist für die automatische Ausführung. Ausser der Anzeige sind die Stufen nicht umkehrbar.

Die Stufe **Fotos löschen** entfernt die Fotos des Einsatzes samt Standort und Bemerkung (Standard: 365 Tage nach dem Einsatzende, bei Übungen 180 Tage). Die Stufen Protokoll und Teilnahmen lösen zusätzlich die Person von den Fotos, die Stufe Freitexte entfernt die Bemerkungen. Fotos, die du ins Lagebild-PDF oder ins After Action Review übernommen hast, bleiben dort als Kopie bestehen.

![Anonymisierung](img/admin-anonymisierung.jpg)

Die Karte **Einsatzarchiv vor dem Anonymisieren** legt je Einsatztyp fest (Standard: ein), ob der Einsatz vor der ersten endgültigen Stufe vollständig gesichert wird, auch bei automatischer Anonymisierung. Die Sicherung enthält alle Daten mit Namen, Standortverläufe und Sprachaufnahmen und bleibt bis zum endgültigen Löschen des Einsatzes. Zugriff hat nur, wer das Recht «Einsatzarchiv exportieren» hat, über den Knopf **Archiv** in der Einsatzstatistik ([Einsatzarchiv](#auswertung/archiv)). Schlägt die Sicherung fehl, wird nicht anonymisiert.

## Rechtliches {#rechtliches}

Angaben der Organisation für Impressum und Datenschutzerklärung. Die Seite «Impressum, Lizenzen & Datenschutz» ergänzt sie mit dem aktuellen Stand der Einstellungen.

### Datenschutzauszug {#datenschutzauszug}

Für Auskunftsbegehren nach dem Datenschutzgesetz. Zwei getrennte Rechte, beide in der Gruppe «Datenschutz» der Benutzerrollen; der Systemadministrator hat sie immer.

- **Auszug je Person** (Recht «Datenschutzauszug je Person erstellen»): Person wählen (auch deaktivierte), dann «PDF erstellen» oder «ZIP erstellen». Das PDF enthält Konto und Einstellungen, Rollen und Gruppen, angemeldete Geräte, Abwesenheiten, Einsatzzeiten, Ausbildung, Planungen, Teilnahmen mit letztem Standort, Einträge im Einsatzlog, gesendete und empfangene Nachrichten, Durchsagen, Einsatzfeedback, Erfasstes, Nutzung des AI-Assistenten und das Applikationslog. Das ZIP enthält zusätzlich alle Daten als JSON und CSV, den Standortverlauf als GeoJSON, das Profilbild und die eigenen Sprachaufnahmen.
- **Datenexport der Organisation** (Recht «Datenexport der Organisation erstellen»): «Übersicht als PDF» listet alle Tabellen mit Anzahl Zeilen und alle Personen; «ZIP erstellen» enthält je Tabelle eine JSON- und eine CSV-Datei, auf Wunsch auch die Sprachaufnahmen und die gesicherten After Action Reviews.

> Passwörter, Schlüssel und Zugangstoken sind nie enthalten. Der Auszug entsteht im Browser und wird nirgends gespeichert; jeder erstellte Auszug steht im **Verlauf** (wer, wann, welche Person, welches Format).

> ! Ein Auszug enthält Namen, Standorte und Inhalte. Nur sicher an die berechtigte Person weitergeben.

Einsätze, deren Teilnahmen anonymisiert und vom Konto gelöst wurden, sind der Person nicht mehr zugeordnet und fehlen deshalb im Auszug.

## Dokumente {#dokumente-kat}

Die Dokumentenablage hält Unterlagen bereit, die man im Einsatz, in der Übung und in der Ausbildung braucht: Einsatzpläne, Checklisten, Merkblätter, Reglemente. Alles Nötige sehen Personen mit dem Recht «Dokumentenablage verwalten». Wer zur **Redaktion** eines Ordners gehört, sieht die Ablage und den Eingang nur für seine Ordner. Die Funktion «Dokumente» lässt sich je Einsatztyp unter [Funktionen](#funktionen) ausschalten.

### Ablage {#dokumente}

Links steht der **Ordnerbaum** mit der Zahl der Einträge je Ordner (samt Unterordnern), dazu «Alle Dokumente» und «Überprüfung fällig». 🔒 kennzeichnet Ordner, die nicht alle sehen. Rechts steht oben die Karte des gewählten Ordners mit seinen **Zugriffen** in einer Zeile (wer ihn sieht, Redaktion, Vorschläge, für wie viele Personen er sichtbar ist), darunter seine Einträge als Karten: Art (PDF, TEXT, LINK …), Version, Offline, Bilder, Lesebestätigung, «Überprüfung fällig», Datei bzw. Adresse, wo er im Einsatz erscheint und der Stand.

- **+ Eintrag** öffnet den Dialog mit den Registern Datei, Seite und Link; **Hochladen …** legt mehrere Dateien auf einmal im gewählten Ordner an (Titel = Dateiname); **+ Ordner** legt einen Unterordner des gewählten an.
- **Ziehen**: Einträge in einen anderen Ordner ziehen verschiebt sie; Ordner (mit dem Recht «Dokumentenablage verwalten») lassen sich in einen anderen Ordner oder auf «Alle Dokumente» (oberste Ebene) ziehen. Aufgeklappte Ordner merkt sich das Gerät.
- **Suche** «In allen Ordnern suchen …» findet Titel, Schlagwörter, Beschreibung und den Text der Seiten und PDFs, mit Fundstelle.

Ein Eintrag ist eine **Datei** (mit Versionen), eine **Seite** (Text direkt in der App, Markdown wie in dieser Anleitung, mit Bildern) oder ein **Link**. Je Eintrag: Titel, Beschreibung, Schlagwörter, Einsatztypen («Für diesen Einsatz»), feste Standorte (das Dokument erscheint im Popup des Standorts), «Überprüfen bis», Offline und Lesebestätigung.

- **Ordner** («Ordner bearbeiten»): links Name, übergeordneter Ordner, Beschreibung und wer ihn sieht (alle Angemeldeten oder nur bestimmte Einsatzgruppen bzw. Benutzerrollen, mit der Zahl der Personen); ein Unterordner kann nur weiter einschränken. Rechts die **Redaktion** (darf Einträge anlegen und ändern), wer **vorschlagen** darf und ob der Ordner **mit Externen teilbar** ist.
- **Eintrag** («Bearbeiten»): links Art, Titel, Ordner, Schlagwörter, Beschreibung und der Inhalt (Datei mit Versionen, Text der Seite oder Adresse), rechts «Im Einsatz anbieten» (Einsatztypen und feste Standorte über «+ Standort»), «Überprüfen bis», Lesebestätigung («Einstellen …», «Stand ansehen») und Offline («darf offline gespeichert werden», «für alle Lesenden automatisch offline speichern»). Deaktivieren und Aktivieren direkt an der Karte.
- **Versionen**: Eine neue Datei ersetzt die bisherige. Frühere Fassungen bleiben gemäss [Einstellungen](#dokumente-einstellungen) erhalten und lassen sich wiederherstellen. Der Text von PDFs wird beim Hochladen für die Suche ausgelesen.
- **Lesebestätigung**: von allen, die den Eintrag sehen, nur von bestimmten Einsatzgruppen oder Benutzerrollen oder wie die Pflicht einer Fähigkeit der [Ausbildung](#ausbildung). Später Hinzukommende müssen wahlweise auch bestätigen (mit eigener Frist ab Eintritt) oder nicht. Frist in Tagen mit Erinnerung per Push. Eine neue Version verlangt die Bestätigung erneut, wahlweise nur bei wesentlichen Änderungen. Mit einer Fähigkeit trägt die Bestätigung die Ausbildung bei der Person ein. Die Übersicht zeigt Offene, Bestätigte und Freiwillige, mit «Erinnern» und CSV.

> Wer einen Eintrag sehen darf, regelt der Ordner. Wer ihn bestätigen muss, regelt der Eintrag. Alle übrigen Lesenden können freiwillig bestätigen.

### Eingang {#dokumente-eingang}

Vorschläge von Einsatzkräften: ein neuer Eintrag, eine neue Version oder ein Hinweis («Funkgerät fehlt auf der Checkliste»). Sie sieht nur die Redaktion des Ordners. **Übernehmen** legt den Eintrag bzw. die Version an, **Ablehnen** mit Begründung, Hinweise markiert man als **erledigt**. Die vorschlagende Person wird benachrichtigt (Push) und sieht den Stand im Profil.

### Anzeige {#dokumente-anzeige}

Welche Abschnitte im Fenster «Dokumente» der Einsatz-App erscheinen und in welcher Reihenfolge: Lesebestätigung offen, Favoriten, An Standorten im Einsatzgebiet, Für diesen Einsatz, Zuletzt geöffnet, Neu und geändert, Ordner. Es gibt eine Vorgabe (auch ohne Einsatz) und auf Wunsch eine eigene je Einsatztyp. Dazu die Zahl der Einträge je Abschnitt, die Zahl in der Menükarte «Unterlagen» und ob Personen die Abschnitte für sich anordnen dürfen.

### Einstellungen {#dokumente-einstellungen}

- **Dateitypen**: Katalog fester Typen, je ein- und ausschaltbar, dazu freie Endungen. Freie Endungen zeigt die App nie an, sie werden nur heruntergeladen. Ausführbare und aktive Dateien (z. B. `.exe`, `.js`, `.html`, `.svg`) sind nie erlaubt. Der Server prüft den Inhalt, nicht nur die Endung.
- **Speicher**: Höchstgrösse je Datei, Speicher insgesamt, Anzahl früherer Versionen, offline je Gerät.
- **Externe**: ob die Einsatzleitung Dokumente an Externe freigeben darf, auf der Gastseite des Funks und bzw. oder über einen eigenen Link, ob Externe herunterladen dürfen und wie viele Abrufe je Stunde erlaubt sind.

## Konnektivität {#konnektivitaet}

### E-Mail-Alarm {#emailalarm}

Eine eingehende E-Mail startet einen Einsatz: Postfach (IMAP), Abruf, erlaubte Absender und Schlüsselwörter je Einsatztyp, Aufgebot und PLS aus Koordinaten in der E-Mail. «Beispiel prüfen» testet eine E-Mail, ohne einen Einsatz zu starten.

### Funk & Konferenz {#funk}

Durchsagen und Live-Konferenz (LiveKit-Server), Kanäle mit Hör- und Sprechrechten, Transkription, Aufbewahrung und Links für Externe je Einsatztyp.

### Partnerorganisationen {#partner}

Vereinbarungen mit anderen Organisationen, die eine **eigene Installation** mit eigener Adresse betreiben (Recht «Konnektivität einstellen»). Es gibt keine gemeinsame Datenbank: Jede Organisation behält ihre Personen, Einstellungen und Einsätze auf ihrem Server und entscheidet selbst, was ein Partner darf.

1. Eine Seite trägt den Partner mit **+ Partnerorganisation** ein: Name, Adresse der Installation (z. B. `https://partner.example.ch/swiftwater/`, steht beim Partner oben unter «Diese Installation») und **Neuen Schlüssel erzeugen**. Der Schlüssel erscheint einmal zum Kopieren.
2. Die andere Seite trägt diese Installation ebenso ein und gibt unter «Schlüssel» den **erhaltenen Schlüssel** ein. Den Schlüssel auf einem sicheren Weg weitergeben (nicht per gewöhnlicher E-Mail), er berechtigt zum Aufbieten.
3. **Verbindung testen** auf beiden Seiten; danach kennt jede Seite die Einsatztypen des Partners.
4. Im Dialog des Partners festlegen, **welche Einsatzgruppen** er aufbieten darf (alle oder ausgewählte) und **welcher eigene Einsatztyp** auf einen Einsatztyp des Partners folgt. Einsatztypen ohne Zuordnung lösen bei uns nichts aus.

Die Server sprechen direkt miteinander; jede Anfrage ist mit dem Schlüssel signiert und gilt nur kurz (die Uhren beider Server müssen stimmen). **Deaktivieren** sperrt den Partner sofort, ohne die Vereinbarung zu löschen; **Entfernen** geht nur, solange kein gemeinsamer Einsatz läuft. Ein neuer Schlüssel ersetzt den alten, der Partner muss ihn dann ebenfalls eintragen. Ablauf im Einsatz: siehe [Aufgebot und Nachbieten](#leitung/aufgebot).

> Partner sehen von uns nur, was ein gemeinsamer Einsatz braucht: Name und Spezialrolle der Teilnehmenden mit Standort, die Lage, feste Standorte und Fahrzeuge dieses Einsatzes, gemeinsame Rettlinge und den gemeinsamen Kanal. Telefonnummern nur, wenn der Direktanruf bei uns allen Teilnehmenden offen steht.

## System {#system}

### Applikationslog {#applog}

Technisches Protokoll von Server und Geräten: Ereignisse, Warnungen und Fehler, mit Filter, Suche und Export. Hilft bei der Fehlersuche; es enthält keine Passwörter, Standorte oder Einsatzinhalte.

![Applikationslog](img/admin-applog.jpg)

### Versionen {#versionen}

Version des Servers, Mindestversion der Apps und alle angemeldeten Apps je Plattform und Version.

### Stammdaten {#stammdaten}

![Stammdaten exportieren und importieren](img/admin-stammdaten.jpg)

Überträgt die Grundeinrichtung in ein anderes System, etwa von der Test- in die Produktivinstallation. Das Recht **«Stammdaten exportieren und importieren»** genügt für den Bereich; zusätzlich braucht der Import das Recht der jeweiligen Kategorie bzw. Einstellung. Benutzerrollen übertragen nur Administratoren.

**Exportieren:** Die Karte «Exportieren» listet die Kategorien mit der Anzahl Einträge: Einsatzgruppen (ohne Mitglieder), Spezialrollen, Einrückoptionen, Status, Einsatztypen, Benutzerrollen (ohne Zuweisung an Personen), Ausbildung (ohne Einträge der Personen), Vorlagen externer Einsatzkräfte, Feste Standorte, Fahrzeuge, Funkkanäle, Einsatzkonzepte, Checklisten (Vorlagen) und Fliessgeschwindigkeit. Darunter lassen sich einzelne Einstellungen aufklappen und wählen. Passwörter, Schlüssel und andere Geheimnisse werden nie exportiert. **«Datei herunterladen»** speichert `stammdaten-JJJJ-MM-TT.json`.

**Importieren:** Mit «Datei wählen …» die Datei laden und wählen, welche Kategorien und Einstellungen aus der Datei übernommen werden. Der **Modus** bestimmt das Vorgehen:

- **Vorhandene aktualisieren und neue hinzufügen:** Einträge gleicher Bezeichnung (Gross-/Kleinschreibung egal) werden überschrieben, fehlende angelegt.
- **Nur neue hinzufügen, vorhandene unverändert lassen.**

Es wird nie etwas gelöscht; Systemrollen bleiben unverändert. **«Vorschau»** zeigt je Kategorie, wie viele Einträge neu, aktualisiert oder unverändert wären, ohne etwas zu speichern. **«Importieren»** fragt nochmals nach und führt den Import aus. Verweise (zum Beispiel die aufbietbaren Einsatzgruppen eines Einsatztyps) zeigen danach auf die Einträge gleicher Bezeichnung in diesem System; gibt es im Zielsystem kein Gegenstück, entfällt der Verweis, und ein Hinweis nennt die Anzahl. Neue Einsatztypen erhalten ein eigenes Recht zum Starten. Werden die Benutzerrollen mit übernommen, erhalten sie es wie im Quellsystem; sonst unter «Benutzerrollen» zuteilen.

> Vor einem grossen Import zuerst die Vorschau ansehen. Der Import wird im Applikationslog vermerkt (nur Kategorien, Anzahl und Modus).

### Endgültig löschen {#endgueltig}

Manches lässt sich normalerweise nur deaktivieren oder gar nicht löschen, damit Einsatzdaten vollständig bleiben. Wer zusätzlich zum Recht des Bereichs das Spezialrecht **«Endgültig löschen»** hat (Benutzerrollen, Gruppe System), sieht dort den Knopf **«Endgültig löschen»**:

| Was | Wo | Folgen |
|---|---|---|
| Beendeter Einsatz | Einsatzstatistik (Recht «Alle Einsätze auswerten») | Einsatz mit Log, Nachrichten, Aufzeichnung, Rettlingen, Markierungen, Durchsagen, After Action Review (auch gesichertes PDF) und Feedback; eine vorbereitete Übung wird zurückgesetzt |
| Benutzer | Benutzer | Konto und alle persönlichen Angaben; in bisherigen Einsätzen erscheint die Person als «Gelöschte Person», auch in Log und Nachrichten |
| Einrückoption | Einrückoptionen | bisherige Teilnahmen zeigen nur noch das Kürzel; je Kategorie bleibt mindestens eine aktiv |
| Spezialrolle | Spezialrollen | bisherige Einsatzkräfte, Vorlagen, Elemente von Übungen und Funkkanäle verlieren die Rolle |
| Vorlage | Externe Einsatzkräfte | bereits erfasste Externe bleiben |
| Fähigkeit mit Einträgen | Ausbildung | die erfassten Ausbildungen aller Personen |
| Fahrzeugart mit Fahrzeugen, Fahrzeug aus Einsätzen | Fahrzeuge | die Fahrzeuge mit Sichtungen und Verbund, auch im Replay |
| Einsatzkonzept | Einsatzkonzepte | Konzept mit Elementen; in Einsätzen bleiben die geladenen Markierungen und das Log |

Vor dem Löschen zählt eine Rückfrage die Folgen auf. **Das lässt sich nicht rückgängig machen.** Laufende Einsätze und das eigene Konto lassen sich nicht löschen. Jedes endgültige Löschen steht im Applikationslog (ohne Namen).

> ! Für Personendaten in Einsätzen ist meist die [Anonymisierung](#anonymisierung) der bessere Weg: Sie behält Statistik und Einsatzlog.
