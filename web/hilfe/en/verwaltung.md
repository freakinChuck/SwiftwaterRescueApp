# Administration

You open the administration with ⚙ in the header of the menu. It works best on a computer. On the left are the sections by category (on a phone as a selection list); you only see the sections for which you have a right. From nine sections on, the search field “Search section” helps. The **?** button at the top opens the guide for the selected section.

![Administration, section “Users”](img/admin-benutzer.jpg)

Top right: **To the operations app**, **My operations** and the account menu (language, colour scheme 🌓 “Automatic”, “Dark” or “Light” per device; the ☀️/🌙 button in the header switches directly between light and dark, change password, log out, legal notice, version).

All sections have the same structure:

- Entries appear as cards one below the other, the buttons always in the same order: own actions, **Edit**, ↑/↓ for the order and finally **Remove** or **Deactivate**.
- At the top is **+ New …**, for longer lists with a search next to it.
- Deactivated entries are collapsed under **Deactivated (N)**.
- In settings, **Save** saves the whole card. After a change “Unsaved changes” appears next to it; if you switch section, the administration asks. What is labelled “saved immediately” (e.g. the functions per operation type) applies without saving.

> Rights always apply on the server as well. What the administration hides cannot be changed by other means either.

## People {#personen}

### Users {#benutzer}

Create persons, change name and user roles, reset passwords and deactivate. With a new account or a reset password, the person must set their own password at the next login.

- **Deactivate** logs the person out and removes them from a running operation. Their data remain; they can be reactivated.
- **Delete** only exists for accounts that have never logged in and do not appear in any operation.
- **Delete permanently** exists for all other accounts with the special right “Delete permanently” (see [Delete permanently](#endgueltig)).
- You can only edit persons whose rights you all have yourself.
- **Turn off 2FA** appears for people with [two-factor authentication](#profil/zwei-faktor), for example when someone has lost their phone and recovery codes. The person then logs in with the password only. Check first that the request really comes from them. The **2FA** column shows the status.

### User roles {#benutzerrollen}

Roles bundle rights, for example “Responder”, “Exercise leader” or “System administrator”. A person can have several roles and receives all of their rights. The System administrator role always has all rights and cannot be changed. Per role you also define which response groups it may call out.

![User roles](img/admin-benutzerrollen.jpg)

### Response groups {#einsatzgruppen}

Groups such as “Boat group” or “Bank group” with colour and members. When starting an operation, groups are called out. Per operation type the administration defines which groups can be called out and which are preselected. “Show colour next to the name” shows the group as a dot next to names in the administration.

![Response groups](img/admin-einsatzgruppen.jpg)

### Absences {#abwesenheiten}

Current and planned absences of all persons (right “Manage absences”). Absent persons are not alarmed.

Below are the persons who are currently not available according to their [regular availability times](#profil/einsatzzeiten), and all rules. **+ Rule** records a rule for a person, **Change** and **Remove** work as in the profile. Everything together in the calendar: **📅 Calendar** in the header ([Calendar](#profil/kalender)).

### Training {#ausbildung}

Catalogue of skills (for example “Rescue swimmer”, “Boat operator”) with validity, advance warning, requirement per response group and whether the person records the completion themselves. The overview shows all persons with the status per skill, filterable by response group and “only with action required”, with CSV export.

### Reachability {#erreichbarkeit}

Shows before a real emergency who would receive an alarm (right “Check device reachability”). At the top is the count of persons by status: **reachable**, **limited**, **not reachable**. With the search and the filters by response group and status you find individual persons. Each person has a card with their apps (Android, iOS) and the reasons, such as “Notifications not allowed” or “Battery optimisation”. A person is as reachable as their best app; without an app they count as not reachable (“No app reported”). Only the apps are tracked, not browsers. The state of the app (push, notifications, critical alerts, battery, location) is reported when it is opened.

**Silent test of the apps** card: at a configurable interval (default every 7 days) the server sends a push without display to the apps. The app acknowledges it by itself, even when it is closed. On Android the push wakes the app; iOS does not always deliver it, and not at all once the user has force-quit the app, so a missing acknowledgement there only counts as limited. If the acknowledgement is missing after 24 hours, an Android app counts as not reachable and an iOS app only as limited, because iOS does not always deliver silent tests. **Send silent test now** triggers it immediately.

**Partner organisations** card (only with active partners, [federation](#partner)): once a day the server silently checks the connection to every active partner organisation with a key (option “Check partner organisations silently every day”, default on). **Green**: reachable. **Yellow**: “No incident type of ours is assigned at the partner” (a call-out would not arrive) or “Not checked yet”. **Red**: no connection, key rejected or time differs, or no key. **Check partners now** triggers the check immediately.

**Drill alarm** card: on request the server regularly triggers a visible test alarm, like the [personal test alarm](#profil/alarmierung). You choose weekday, time, the interval (every, every second or every fourth week, or every month; for monthly additionally whether on the first to fourth or on the last weekday of the month, for example the first Saturday), the alarm level and the response groups (none selected = all active persons). Absent persons do not receive it. If a live operation is running or the time is more than two hours past, it is skipped. **Trigger drill alarm now** sends it immediately; save changed settings first. Times apply in Swiss local time.

### Password rules {#passwortregeln}

Rules for new passwords: **minimum length** (default 10 characters), how many of the four **character types** (lowercase letters, uppercase letters, digits, special characters) must occur, whether the **user name** and **common passwords** are forbidden, and **own forbidden terms** (for example the name of the organisation) that must not appear anywhere in the password. They apply when changing your own password, when resetting and for new users; a new password must always differ from the current one. With **Check at sign-in**, a person whose password does not meet the rules must first set a new one at the next sign-in. The “Change password” dialog shows the rules in force.

Below: whether people **may set up** [two-factor authentication](#profil/zwei-faktor) with an authenticator app (default yes) and how many have turned it on. When turned off, nobody can set it up anew; existing ones remain valid.

## Operation {#einsatz}

### Operation types {#einsatztypen}

The kinds of operations, for example “Operation”, “Exercise” or “On-call test”. Each active type has its own start button in the operations app. Per type:

- name, colour, category (primary, secondary, free event),
- **alarm level** (critical to none), level for messages and end of operation, tone for critical alarms,
- response groups that can be called out and are preselected, individual persons allowed, visible to those not called out,
- prepared exercises allowed, preselection “Record”.

**Tone for critical alarms** (at the top of the list): the organisation's default for all types without their own tone, by default the two-tone horn. In a type's dialog “Organisation default” applies until you choose another tone or “System tone”. Each person can choose their own tone in the profile of the native app; the web app always plays its own tone.

A new type takes over the settings of an existing one. Deleted types are kept with their operations.

![Operation types](img/admin-einsatztypen.jpg)

### Response options {#einrueckoptionen}

The choice when accepting an operation. Per option: shares the location, rights of the operation lead, counts among the responders. Options are deactivated instead of deleted; at least one remains active.

![Response options](img/admin-einrueckoptionen.jpg)

### Special roles {#spezialrollen}

Roles in the operation, for example operation lead, rescue swimmer or safety post. Per role: order, colour, **safety post** (limits the search area), may send messages, may speak on the radio.

![Special roles](img/admin-spezialrollen.jpg)

### External responders {#externe}

Templates for external responders (name, description, special role, abbreviation, colour, optionally a fixed location). The operation lead chooses them when recording during the operation.

### Operation symbols {#symbole}

Which tactical symbols are available for markers and whether markers without a symbol are allowed.

### Operation concepts {#konzepte}

Prepared situations for stretches of water (permission «Manage operation concepts»). At the top, the **behaviour per operation type**: what happens when a PLS lies within the scope (Off, Manual only, Suggest, Load automatically) and whether follow-on concepts are suggested. A concept can override the behaviour.

**Edit** opens a dialog with a map:

- **Scope**: «Area on the map» (set corner points) or «Along the water from A to B» (set A and B, «Calculate section» loads the river network; «Buffer» = how far a PLS may be from the water).
- **Operation types** the concept applies to.
- **Elements**: post (symbol, special role as assignment, assignment to persons and response groups, optionally set the special role and a vehicle), marker, area, line, external responder (also from a template), message to all, documents, exclude or include a river barrier, radio channels, additional call-out of response groups, switch on helicopters, start recording. «Preselected when loading» sets the ticks of the preview. Points can be moved on the map.

**Take over from operation …** turns the markers, areas, lines and external responders of an operation or exercise into a draft. A concept that has already been loaded can only be deactivated.

![Operation concepts](img/admin-konzepte.jpg)
![Edit operation concept](img/admin-konzept-dialog.jpg)

### Checklists {#checklisten}

Templates for equipment and vehicles (permission «Manage checklists and defects», function «Checklists» per operation type). Per template:

- **When**: on accepting (e.g. personal equipment), before departure, after the end of the operation (restocking, cleaning; then remains under «My operations» until it is done) or **periodic** every n days per vehicle, without an operation (due date in the calendar).
- **Applies to**: all responders (per person), certain special roles (per person) or vehicle types (per vehicle, one shared list for the crew). Special roles are grouped by category (primary operations, secondary operations, free events) and only the categories of the selected operation types are shown.
- **Operation types** (at the top of the dialog, before «Applies to»; none selected = all) and, for periodic inspections, the **responsible groups** (none selected = everyone with the permission).
- **Items**: checkbox, number or text, at most 100, order with the arrows.

A template that has already been filled in can only be deactivated; the log, After Action Review and defects keep it.

### Defects {#maengel}

Open defects per vehicle (and «Equipment without vehicle»), reported in the checklists or recorded here. A defect has a description and can be **relevant to operations**: it then appears with the vehicle during an operation (⚠), all others only here and in the detail view. **Fixed** closes it with a note; defects fixed in the last 90 days are listed below and can be reopened.

**Not ready for deployment** marks a vehicle with a reason; during an operation it shows ⛔ in the list and the popup until it is marked as ready again. Below each vehicle are its periodic inspections with due date; **Fill in** opens the inspection.

## Plans {#planungen}

Prepared exercises, planned secondary operations and free events with their elements, exercise schedule and registrations, runs with log and replay. See [Exercises and planning](#planung/vorbereiten).

## Functions {#funktionen-kat}

### Functions {#funktionen}

Can be switched on and off per operation type: search area, casualties, messages, markers, external responders, river distance, public view, recording, navigation, fixed locations, water level & discharge, person info, geodata layer, radio, vehicles. Functions switched off disappear immediately from the operations app, even during a running operation; existing data are kept.

![Functions per operation type](img/admin-funktionen.jpg)

### River distance {#flussdistanz}

The comparison speeds with which the river distance tool calculates travel times (1 to 6 values).

### Navigation {#navigation}

Which navigation apps are available and which one is the default.

### Water time {#wasserzeit}

Guidelines for the water time in minutes per **thermal protection** (none, wetsuit, drysuit) and **water temperature** (bands freely selectable). The defaults are a suggestion for active work in the current; compare them with your organisation's training documents (**Insert defaults** restores them). Also the early warning in percent, the level of the notifications and the automatic detection (distance to the river axis, time until "in the water" or "ashore") as well as the radius for the gauging station with water temperature. Per incident type you switch the function on and off under [Functions](#funktionen).

### Emergency call (SOS) {#sos}

Who is alerted by an emergency call: **incident command and participants within the radius** (radius in km), **incident command only** or **all participants**. Also how long the button must be held (1–5 s), the length of the cancel countdown (0–10 s, 0 = none) and whether a signal tone sounds in the live conference. The function itself is switched on and off per incident type under **Functions**.

### Man-down {#totmann}

The function monitors responders when movement or reports are missing (operation: chapter "Incident", "Man-down"). The function is initially switched off for all incident types; you switch it on per incident type under **Functions**. Settings in three cards:

- **Who is monitored?** The special roles and check-in options (only those with location sharing) that are monitored, and whether it also applies to whoever is currently in the water (water time running). Only select roles that move during the incident; stationary posts would otherwise cause false alarms.
- **Standstill and check-in:** after how many minutes with less than how many metres of movement the check-in "Are you OK?" appears, how long the person has to answer and how long after that until the automatic emergency call; whether the app's motion sensor counts.
- **No contact:** whether and after how many minutes without a location report the incident command receives the notice "No contact", and with which urgency. There is no check-in and no emergency call.

Permission: "Configure functions".

### Language {#sprache}

The app is available in German, English, French and Italian. Here you set the **organisation default**. It applies to persons who have not chosen a language themselves and whose device uses none of these languages, as well as to push notifications to persons who have never opened the app.

> The texts of the app are translated. What the organisation records itself (operation types, roles, response options, messages, documents) and the operation log remain in the language in which they were written.

### AI assistant {#ai}

Provider (OpenAI-compatible or Anthropic), model, key, limits and data protection per operation type (replace names, round coordinates). In the matrix you enable per function, role and operation type whether the assistant is off, on demand or alongside.

## Map & data {#karte-daten}

### Map providers {#karten}

Which base maps (aerial images, maps) are available, their order and the default, globally and per operation type. “Test” loads a sample tile.

![Map providers](img/admin-karten.jpg)

### Coordinates & units {#koordinaten}

The default coordinate system and the default unit for speeds (m/s, km/h or both) for flow speed, river distance and helicopters. Each person can override both in the profile. The public view always shows the default.

### Geodata sources {#geoquellen}

Where the river network for the search area and river distance comes from: own PostGIS database, PostGIS API and Overpass servers, in an adjustable order, with cache and statistics per server.

### Helicopters {#helikopter}

Sources of the ADS-B data, filter (rescue helicopters, helicopters, all), who sees the helicopters, radius with and without an operation, list of rescue helicopters.

### Water level & discharge {#pegel}

Radius and number of gauging stations at the PLS, lakes yes or no, data sources with test.

**Warning for rising water level or discharge**: switches the monitoring during an operation on or off (default on). You can set the **rise in discharge** in % (default 20), the **rise in water level** in cm for stations without discharge (default 10), the **time window** in minutes (default 30), the **radius upstream** in km (default 30; 0 = no stations upstream, surge operations then within the radius around each PLS as above) and **warning at a higher danger level** of the FOEN. You set surge operations at the [fixed locations](#standorte) (property with the effect «Surge operation»).

### Fixed locations {#standorte}

Places, areas and lines that appear on the map in every operation, for example boat launches, depots or navigation channels. With categories (shown or hidden by default, prioritised), properties (for example “river barrier”, which limits the search area, or a warning, or “surge operation” for power plants: hint on water level & discharge, sign 🌊 on the map) and navigation points (access roads).

![Fixed locations](img/admin-standorte.jpg)

**Codes:** With the permission «Manage codes of fixed locations» you store codes at permanent locations (name, code, comment). Each location has the button «🔑 n codes»; below it each code has **Show**, **Edit** and **Remove**, and **+ Code** adds a new one. When editing, the code stays unchanged if you leave the field empty. Codes are stored encrypted and never appear in lists or exports (not even in the master data export). People with the permission «Retrieve codes of fixed locations» can retrieve them in the popup of the location. The group **🔑 Codes and access** shows the access log (the latest 200 entries: time, person, location, code, action). The log is deleted after 730 days.

> The encryption key is stored outside the database (setting `code_key` in `api/config.php` or file `api/data/codes.key`). Without it the codes are lost: back it up separately from the database.

### Take over geodata {#geodaten}

Search for objects at the water from OpenStreetMap (weirs, power plants, bridges, slipways …) on a map and take them over as fixed locations. The app regularly compares taken-over locations with the source and reports differences.

### Vehicles {#fahrzeuge}

Vehicle types (boat, trailer, towing vehicle) with space and load, vehicles with their beacon (UUID, major, minor, optionally the MAC address for the battery level on iOS; Android devices learn it themselves) and the most recently reported battery level, setting the location by hand and the combination (which vehicle carries what).

## Evaluation {#auswertung-kat}

### Operation statistics and operation log {#einsatzlog}

Key figures and all operations with log, replay, after action review, anonymisation and “Delete recording”. See [Evaluation](#auswertung/statistik).

### Set up after action review {#aarcfg}

Title, logo, fields of the review, included sections, permitted documents per status and the operation feedback with its questions.

### Statistics per person {#personenstatistik}

Evaluation per person with filter, charts and CSV, including the water time (total time in the water).

### View for responders {#einsicht}

What participants see under “My operations”: off, anonymous (default) or complete, and which buttons (log, replay, AAR, Word, PDF).

### Anonymisation {#anonymisierung}

Remove personal data of ended operations in stages: anonymise display, delete voice recordings, replay, log, free texts, detach participations from the account, delete recording. Per stage and operation type a deadline for automatic execution. Except for the display, the stages cannot be reversed.

![Anonymisation](img/admin-anonymisierung.jpg)

## Legal {#rechtliches}

Information of the organisation for the legal notice and privacy policy. The page “Legal notice, licences & privacy” supplements it with the current state of the settings.

### Data protection extract {#datenschutzauszug}

For access requests under data protection law. Two separate rights, both in the “Data protection” group of the user roles; the system administrator always has them.

- **Extract per person** (right “Create data protection extract per person”): choose the person (also deactivated ones), then “Create PDF” or “Create ZIP”. The PDF contains account and settings, roles and groups, logged-in devices, absences, availability times, training, plans, participations with last location, entries in the operation log, sent and received messages, announcements, operation feedback, recorded items, use of the AI assistant and the application log. The ZIP additionally contains all data as JSON and CSV, the location history as GeoJSON, the profile picture and the person's own voice recordings.
- **Organisation data export** (right “Create organisation data export”): “Overview as PDF” lists all tables with the number of rows and all persons; “Create ZIP” contains a JSON and a CSV file per table, optionally also the voice recordings and the secured after action reviews.

> Passwords, keys and access tokens are never included. The extract is created in the browser and stored nowhere; every extract created appears in the **history** (who, when, which person, which format).

> ! An extract contains names, locations and content. Only pass it on securely to the entitled person.

Operations whose participations have been anonymised and detached from the account are no longer assigned to the person and are therefore missing from the extract.

## Documents {#dokumente-kat}

The document repository holds the documents needed in operations, exercises and training: operation plans, checklists, fact sheets, regulations. Persons with the right “Manage document repository” see everything needed. Whoever belongs to the **editors** of a folder sees the repository and the inbox only for their folders. The “Documents” function can be switched off per operation type under [Functions](#funktionen).

### Repository {#dokumente}

On the left is the **folder tree** with the number of entries per folder (including subfolders), plus “All documents” and “Review due”. 🔒 marks folders that not everyone sees. On the right at the top is the card of the selected folder with its **access** in one line (who sees it, editors, suggestions, for how many persons it is visible), below it its entries as cards: type (PDF, TEXT, LINK …), version, offline, images, read confirmation, “Review due”, file or address, where it appears in operations, and the date.

- **+ Entry** opens the dialog with the tabs File, Page and Link; **Upload …** creates several files at once in the selected folder (title = file name); **+ Folder** creates a subfolder of the selected one.
- **Drag**: dragging entries into another folder moves them; folders (with the right “Manage document repository”) can be dragged into another folder or onto “All documents” (top level). The device remembers expanded folders.
- **Search** “Search in all folders …” finds titles, keywords, descriptions and the text of pages and PDFs, with the match.

An entry is a **file** (with versions), a **page** (text directly in the app, Markdown as in this guide, with images) or a **link**. Per entry: title, description, keywords, operation types (“For this operation”), fixed locations (the document appears in the location's popup), “Review by”, offline and read confirmation.

- **Folder** (“Edit folder”): on the left name, parent folder, description and who sees it (all logged-in users or only certain response groups or user roles, with the number of persons); a subfolder can only restrict further. On the right the **editors** (may create and change entries), who may **suggest**, and whether the folder can be **shared with external parties**.
- **Entry** (“Edit”): on the left type, title, folder, keywords, description and the content (file with versions, text of the page or address), on the right “Offer in operations” (operation types and fixed locations via “+ Location”), “Review by”, read confirmation (“Configure …”, “View status”) and offline (“may be saved offline”, “save offline automatically for all readers”). Deactivate and activate directly on the card.
- **Versions**: a new file replaces the previous one. Earlier versions are kept according to the [settings](#dokumente-einstellungen) and can be restored. The text of PDFs is extracted for the search when uploading.
- **Read confirmation**: by everyone who sees the entry, only by certain response groups or user roles, or like the requirement of a skill in [Training](#ausbildung). Persons joining later must optionally also confirm (with their own deadline from joining) or not. Deadline in days with a push reminder. A new version requires confirmation again, optionally only for significant changes. With a skill, the confirmation records the training for the person. The overview shows open, confirmed and voluntary confirmations, with “Remind” and CSV.

> Who may see an entry is governed by the folder. Who must confirm it is governed by the entry. All other readers can confirm voluntarily.

### Inbox {#dokumente-eingang}

Suggestions from responders: a new entry, a new version or a note (“Radio missing from the checklist”). Only the folder's editors see them. **Apply** creates the entry or version, **Reject** with a reason, notes are marked as **done**. The suggesting person is notified (push) and sees the status in the profile.

### Display {#dokumente-anzeige}

Which sections appear in the “Documents” window of the operations app and in which order: read confirmation open, favourites, at locations in the operation area, for this operation, recently opened, new and changed, folders. There is a default (also without an operation) and, if desired, a separate one per operation type. Plus the number of entries per section, the number in the menu card “Documents” and whether persons may arrange the sections for themselves.

### Settings {#dokumente-einstellungen}

- **File types**: catalogue of fixed types, each switchable, plus free extensions. The app never displays free extensions; they are only downloaded. Executable and active files (e.g. `.exe`, `.js`, `.html`, `.svg`) are never allowed. The server checks the content, not just the extension.
- **Storage**: maximum size per file, total storage, number of earlier versions, offline per device.
- **External parties**: whether the operation lead may share documents with external parties, on the radio guest page and/or via a separate link, whether external parties may download and how many requests per hour are allowed.

## Connectivity {#konnektivitaet}

### E-mail alarm {#emailalarm}

An incoming e-mail starts an operation: mailbox (IMAP), polling, allowed senders and keywords per operation type, call-out and PLS from coordinates in the e-mail. “Check example” tests an e-mail without starting an operation.

### Radio & conference {#funk}

Announcements and live conference (LiveKit server), channels with listening and speaking rights, transcription, retention and links for external parties per operation type.

### Partner organisations {#partner}

Agreements with other organisations that operate their **own installation** with their own address (right “Configure connectivity”). There is no shared database: each organisation keeps its persons, settings and operations on its server and decides itself what a partner may do.

1. One side enters the partner with **+ Partner organisation**: name, address of the installation (e.g. `https://partner.example.ch/swiftwater/`, shown at the partner at the top under “This installation”) and **Generate new key**. The key appears once for copying.
2. The other side enters this installation likewise and enters the **key received** under “Key”. Pass the key on via a secure channel (not by ordinary e-mail); it authorises call-outs.
3. **Test connection** on both sides; afterwards each side knows the partner's operation types.
4. In the partner's dialog define **which response groups** it may call out (all or selected) and **which of your own operation types** follows an operation type of the partner. Operation types without a mapping trigger nothing on our side.

The servers talk directly to each other; each request is signed with the key and is only valid for a short time (the clocks of both servers must be correct). **Deactivate** blocks the partner immediately without deleting the agreement; **Remove** is only possible while no joint operation is running. A new key replaces the old one; the partner must then enter it as well. Process during an operation: see [Call-out and additional call-out](#leitung/aufgebot).

> Partners only see from us what a joint operation needs: name and special role of the participants with location, the situation, fixed locations and vehicles of this operation, shared casualties and the joint channel. Phone numbers only if direct calling is open to all participants on our side.

## System {#system}

### Application log {#applog}

Technical log of server and devices: events, warnings and errors, with filter, search and export. Helps with troubleshooting; it contains no passwords, locations or operation content.

![Application log](img/admin-applog.jpg)

### Versions {#versionen}

Version of the server, minimum version of the apps and all logged-in apps per platform and version.

### Delete permanently {#endgueltig}

Some things can normally only be deactivated or not deleted at all, so that operation data remain complete. Whoever has the special right **“Delete permanently”** (user roles, group System) in addition to the right of the section sees the button **“Delete permanently”** there:

| What | Where | Consequences |
|---|---|---|
| Ended operation | Operation statistics (right “Evaluate all operations”) | Operation with log, messages, recording, casualties, markers, announcements, after action review (also secured PDF) and feedback; a prepared exercise is reset |
| User | Users | Account and all personal details; in past operations the person appears as “Deleted person”, also in log and messages |
| Response option | Response options | past participations only show the abbreviation; at least one remains active per category |
| Special role | Special roles | past responders, templates, exercise elements and radio channels lose the role |
| Template | External responders | external responders already recorded remain |
| Skill with entries | Training | the recorded training of all persons |
| Vehicle type with vehicles, vehicle from operations | Vehicles | the vehicles with sightings and combinations, also in the replay |
| Operation concept | Operation concepts | concept with its elements; loaded markers and the log remain in operations |

Before deleting, a confirmation lists the consequences. **This cannot be undone.** Running operations and your own account cannot be deleted. Every permanent deletion is recorded in the application log (without names).

> ! For personal data in operations, [anonymisation](#anonymisierung) is usually the better way: it keeps statistics and the operation log.
