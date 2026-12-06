# Apple App Review – Antwort auf Guideline 2.1 (Information Needed)

Stand: 28.11.2026. Prüfkonto auf dem Testsystem `https://swiftwater-tst.swrescue.ch/`.

## Was auf dem Testsystem eingerichtet ist

- Einsatzgruppe **App Review** (nur das Prüfkonto als Mitglied)
- Einsatztyp **App Review** (Alarmstufe kritisch, Aufzeichnung vorausgewählt, Funktionen wie «Übung»; bietet nur die Gruppe App Review auf)
- Die Typen «Einsatz» und «Übung» bieten die Gruppe App Review nicht auf, das Prüfkonto erhält also keine echten Alarme
- Benutzerrolle **App Review**: darf nur «App Review» starten und nur die Gruppe App Review aufbieten
- Benutzer **appreview** («Apple App Review»), nur mit der Rolle App Review

## Was du noch machen musst

1. **Startpasswort notieren** und im Dialog «Neuer Benutzer» auf «Benutzer anlegen» klicken (falls noch nicht geschehen).
2. **Endgültiges Passwort setzen:** In der Web-App (`https://swiftwater-tst.swrescue.ch/`, privates Fenster) mit `appreview` und dem Startpasswort anmelden. Die App verlangt ein eigenes Passwort. Setz ein neues, gut lesbares Passwort ohne verwechselbare Zeichen. Dieses Passwort bekommt Apple.
3. **Prüfkonto in der iPhone-App testen:** «Backend hinzufügen», Server-Adresse `https://swiftwater-tst.swrescue.ch/`, Anmeldung mit appreview. Dann im Menü (☰) «App Review starten», annehmen, auf der Karte einen PLS setzen, Nachricht senden, Einsatz beenden. Im Profil «Testalarm in 30 s» mit Stufe kritisch auslösen und den Bildschirm sperren.
4. **Bildschirmaufnahme** auf einem iPhone mit dem neusten iOS (Kontrollzentrum → Bildschirmaufnahme, Mikrofon aus). Ablauf, ca. 3–5 min:
   1. Home-Bildschirm, App antippen (die Aufnahme muss mit dem Start beginnen)
   2. Kontenliste: «Demo-Modus» → «Mit Beispieldaten»; Alarm erscheint, Einrückoption wählen, Karte mit Suchgebiet, Kartenknöpfe «Einsatzkräfte», «Rettlinge», «Nachrichten», kurz ☰-Menü; Demo beenden
   3. «Backend hinzufügen» mit Server-Adresse und Anmeldung appreview
   4. ☰ → «App Review starten», Einsatz annehmen, Nachricht senden, Einsatz beenden
   5. Profil (👤): Testalarm (kritisch) auslösen, App schliessen, Alarm erscheint auf dem Sperrbildschirm
   6. Profil → «Abmelden»
   7. Kontenliste: Konto entfernen (zeigt, dass nichts auf dem Gerät bleibt)
5. **Video hochladen** (YouTube «Nicht gelistet», iCloud- oder OneDrive-Link, ohne Anmeldung abrufbar) und den Link unten in den Notes einsetzen.
6. **App Store Connect** → App → Version → **App Review Information**:
   - «Sign-In required» einschalten, Benutzername `appreview`, Passwort aus Schritt 2
   - Feld **Notes**: Text unten einfügen, `<VIDEO-LINK>`, `<PASSWORT>` und `<GERÄT / iOS>` ersetzen
   - Kontaktangaben prüfen
7. **Screenshots prüfen** (Guideline 2.3.3): Sie müssen die App im Einsatz zeigen (Karte mit Suchgebiet, Einsatzkräfte, Nachrichten), nicht nur Anmeldung oder Startbild.
8. Unter dem Hinweis von Apple auf **«Auf App-Prüfung antworten»** klicken, kurze Antwort (unten) senden und die App **erneut zur Prüfung einreichen**.
9. **Während der Prüfung** keine Änderungen am Testsystem, die das Konto, den Typ oder die Gruppe «App Review» betreffen; das Testsystem muss erreichbar bleiben (Deployments nach einem Merge sind in Ordnung).
10. **Nach der Freigabe** das Konto deaktivieren (Verwaltung → Benutzer → «Deaktivieren») oder für spätere Updates behalten.

Entscheid vorher (Guideline 3.2): Soll die App öffentlich im App Store stehen? Ja, wenn jede Rettungsorganisation sie mit eigenem Server nutzen kann; dann den Abschnitt «Distribution» so stehen lassen. Wenn nur eure eigenen Organisationen sie nutzen, ist «Unlisted App» (Antrag bei Apple) einfacher, und den Abschnitt «Distribution» ersetzt du durch einen Hinweis auf diesen Antrag.

---

## Text für das Feld «Notes» (App Review Information)

```
1. SCREEN RECORDING
<VIDEO-LINK>
Recorded on <GERÄT / iOS>. Shows app launch, demo mode (alarm, joining an incident, map with search area, team, rescuees, messages), adding a server account and login, starting and joining an incident, sending a message, ending it, a test alarm (critical alert), logout and removing the account.
Accounts: The app has no registration. Accounts are created, deactivated and deleted by the administrator of the user's rescue organization on its own server. In the app the user can log out and remove the account from the device.
User content: Nothing is public. Messages and map markers are only visible to members of the same organization taking part in the same incident; all users are known members managed by its administrator.

2. PURPOSE AND AUDIENCE
Coordination app for water rescue teams searching for a missing person in a river. Team members are alerted (critical alert), accept the incident and share their position. The app shows the search area along the river (from the point last seen and flow speed), team members, rescuees, markers, messages and water levels: one shared picture instead of calls and group chats, for a faster and safer search.
Audience: members of volunteer and professional water rescue organizations. Each organization runs its own server; the app can connect to several.

3. HOW TO TEST
A) Without account: on the first screen tap "Mit Beispieldaten" (card "Demo-Modus"). A simulated incident runs on the device. Tap the "DEMO" badge to restart or end it.
B) Test server:
1. Tap "Backend hinzufügen"
2. Server-Adresse: https://swiftwater-tst.swrescue.ch/
3. Username: appreview / Password: <PASSWORT>
4. Menu (☰) → "App Review starten", then accept. This type only alerts the review account.
5. Critical alert: Profile (👤) → "Alarmierung" → "Testalarm in 30 s", then lock the screen.
Location is shared with the team during an incident. Bluetooth is only used for optional vehicle beacons. The interface is available in German, English, French and Italian; labels above are German and may appear translated on your device.

4. EXTERNAL SERVICES
- Organization's own server (backend): accounts, incidents, messages
- Maps: swisstopo, OpenStreetMap-based tiles
- River network: OpenStreetMap (Overpass API or the organization's database)
- Water levels: Swiss Federal Office for the Environment (hydrodaten.admin.ch, api.existenz.ch)
- Helicopters: public ADS-B data (adsb.fi, adsb.lol), via the server
- Place names: swisstopo, OpenStreetMap Nominatim
- Push: APNs via Firebase Cloud Messaging
- Optional: voice radio on the organization's LiveKit server; AI assistant from a provider chosen by the organization, called only by its server
- Navigation hand-off: Apple Maps, Google Maps, Waze
No payments, in-app purchases, ads, tracking or third-party login.

5. REGIONS
Works the same everywhere. Swiss maps and water levels only cover Switzerland; elsewhere OpenStreetMap maps are used without water levels.

6. REGULATION
A coordination tool for organized rescue teams, not a medical device; it does not replace emergency numbers. Critical Alerts entitlement granted by Apple. Map and water data are open government or OpenStreetMap data under their licenses (Profile → "Rechtliches").

DISTRIBUTION
Not limited to one company: any water rescue organization can run its own server and use the app. The demo mode works without an account.
```

## Kurze Antwort an App Review (Feld «Auf App-Prüfung antworten»)

```
Hello,
thank you for the review. We have added all requested information to the Notes field of the App Review Information section: a screen recording on a physical device, the purpose and target audience, test instructions with a demo account (plus a demo mode that works without an account), the list of external services, regional differences and regulatory information. The app has been resubmitted.
Kind regards
```
