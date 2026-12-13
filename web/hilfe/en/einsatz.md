# During an operation

## The menu {#menu}

The menu ☰ shows the operation at the top: message, alarm time, alarm level, PLS, flow speed and whether the operation is being recorded or is publicly visible. Below are tabs:

| Tab | Content |
|---|---|
| Operation | Participation, My operation, flow speed, water level & discharge, tools, AI assistant |
| Lead | only for the operation lead, see [Operation lead](#leitung) |
| Exercise | only for the exercise lead, see [Exercises](#planung/freigabe) |
| Log | Live operation log |
| Info | your rights in this operation, person, server, version |

![“Operation” tab](img/menu-einsatz.jpg)
![“Info” tab with your own rights](img/menu-info.jpg)

When opened, the menu always shows “Operation” (for the exercise lead “Exercise”).

## Responders {#einsatzkraefte}

The **Responders** map button opens the list of all participants, grouped by special role, followed by the external responders and the vehicles. For each person you see the response option, the age of the location and the coordinates.

![List of responders](img/einsatzkraefte.jpg)

- **Centre** moves the map to the person, **Follow** keeps them in view.
- **ℹ Info** shows profile picture, special role, response option and response groups. The same window opens when you tap a responder on the map.
- 🧭 passes the location to your [navigation app](#einsatz/navigation).
- The groups can be expanded and collapsed; the device remembers it.

Here the operation lead can change special roles, remove persons from the operation and record [external responders](#leitung/externe).

## Messages {#nachrichten}

The **Messages** map button opens the history. Everyone who has accepted the operation sees all messages. The recipients only determine who is notified; messages addressed to you are marked. The red number on the button shows unread messages.

![Messages](img/nachrichten.jpg)

1. Enter the text.
2. Optionally choose recipients (grouped by special role). Without a selection everyone is notified.
3. Optionally **As marker on the map**: at your own location or at a point you then tap on the map.
4. **Send**.

Messages store your location if you share it. Message markers appear as a separate category on the map; they can be removed by the sender or the operation lead. Who may send is set by the administration per special role.

## Casualties {#rettlinge}

The **Casualties** map button shows the persons being searched for in three groups: **Missing** (without location), **Location known** and **Rescued**. The red number counts those not yet rescued.

![Casualties](img/rettlinge.jpg)

- **+ Record casualty**: name and description. Without a name it is called “Unknown casualty”.
- **📍 Place found**: at your own location or chosen on the map. The most recently reported place applies.
- **Rescued** or **Undo**.
- **Search area** (for missing ones): camera focus on their sub-area.
- **⋯** expands further buttons: reset place found, **Set PLS** (own PLS for this casualty), edit and, for the operation lead, remove.

Everyone who has accepted the operation may record casualties, report where they were found and report them as rescued.

## Markers {#markierungen}

The **Markers** map button shows three groups:

- **Point last seen (PLS)**: the PLS of the operation and the PLS of the casualties. Faded PLS no longer count for the search area (casualty found).
- **Situation**: markers, areas and lines of the operation lead.
- **Fixed locations**: places of the organisation such as boat launches or depots; with a search area split into “In the operation area” and “Outside”.

![Markers](img/markierungen.jpg)

With the ticks you hide individual entries or whole groups on the map; **Show** moves the map there. New markers, areas and lines are set by the operation lead (see [Drawing the situation](#leitung/lage)).

### Codes at fixed locations {#codes}

If a fixed location has codes (for example for the key safe, the gate or the alarm system), the popup of the location (in the app: the info sheet) shows the section **🔑 Codes (retrieval is logged)**. It appears only if your account has the permission «Retrieve codes of fixed locations». Tapping shows the code in large type; **Copy** puts it on the clipboard. The window closes by itself after 60 seconds. Every retrieval is logged with your name, the time and the operation. Never pass codes on; the organisation's administration can see the retrievals.

## Flow speed {#fliessgeschwindigkeit}

In the “Operation” tab all participants set the **flow speed** in m/s. From it the app calculates the length of the search area. The gauging stations at the PLS (see below) help with the estimate.

## Water time {#wasserzeit}

**Water time** monitors how long someone is in the water (swimmers, boat crew in the water), similar to breathing apparatus monitoring. Nobody stays in cold water too long without being noticed.

1. In the "Operation" tab, card **Water time**, check your **thermal protection** (none, wetsuit, drysuit). Preselected is your default from the profile ("Water time" card), otherwise the one you used last, otherwise the organisation's. You can change it at any time, also ashore.
2. Tap **🌊 I am going into the water**. The time runs and is shown at the top of the map with the button **Ashore**.
3. Back on land: tap **Back ashore**.

The **guideline** depends on the thermal protection and the water temperature. The temperature comes from the nearest FOEN gauging station; the operation lead can set it manually. Without a temperature, the guideline of the coldest band applies.

The time is shown with the person in the "Responders" panel, in the person info and as a chip below their marker on the map: **blue** running, **yellow** from the early warning (default 75 %), **red** from the guideline. At the early warning and when the guideline is reached, you and the operation lead receive a notification; both are recorded in the operation log.

> Depending on the settings, the app also detects the stay in the water by itself: if your location is very close to the river axis for a while (not in a vehicle and not moving fast), the water time starts and you get a notice. If that is wrong, tap **Back ashore**. This needs the river network (function "Search area").

The operation lead also starts and ends the water time for others (buttons **🌊 Into the water** and **Ashore** in the "Responders" panel and in the person info) and sets the water temperature in the "Water time" card. There, under **Thermal protection of responders**, it also sets each person's thermal protection before they go into the water; if the water time is already running, the new guide value applies immediately.

> If there is no BAFU station with water temperature near the PLS or the responders, the temperature shows "unknown". The app then searches again every minute as soon as locations are reported.

## River distance {#flussdistanz}

The **River distance** tool measures the distance between two points along the water. You find it as a map button and in the menu under “Tools”, also without an operation.

1. Tap the **River distance** map button.
2. Tap start point A on the map.
3. Tap end point B.

The app snaps both points to the nearest water and shows the distance along the water and as the crow flies, the flow direction, the drift time with the flow speed of the operation (without an operation you enter it) and the duration for some comparison speeds. If the route passes a weir or another hazard, this is shown as well. At most 50 km as the crow flies.

## Navigation {#navigation}

The 🧭 button for responders, casualties, PLS, markers, fixed locations and gauging stations passes the destination to your navigation app (Google Maps, Apple Maps, Waze or another app). You choose which app in your [profile](#profil/anzeige). If a fixed location has several navigation points (for example access roads), you pick one.

Markers without a popup (responders, PLS) ask briefly when tapped, so that the navigation app does not open by mistake.

## Gauging stations {#messstationen}

The **Gauging stations** map button shows water level, discharge and water temperature of the FOEN gauging stations:

- **At the PLS**: the nearest stations, with the values at the start of the operation and the current ones.
- **My gauging stations**: your own selection, also without an operation (in the [profile](#profil/messstationen)).

![Gauging stations](img/messstationen.jpg)

**Warning for rising water level or discharge:** During an operation the app watches the stations at the PLS and up to two stations upstream. If the discharge (for stations without discharge, the water level) rises sharply within a short time, or the FOEN reports a higher danger level, a warning appears:

- The **menu header** shows a blue chip 🌊 with the latest warning (and «+n» for further ones).
- At the top of the **Water level & discharge** card and in the **Gauging stations** window you see the warnings of the last hour, the **surge operations** nearby and the monitored stations.
- The warning appears in the operation log and as a hint; active participants also receive a push with high level (critical if the operation type sends messages as critical; none at level «None»).
- A further warning for the same station only follows when the value rises by the threshold once more.

**Surge operations** are power plants that can release water suddenly. If one lies within the radius of the PLS, this is stated in the operation log and in every warning, and it carries the sign 🌊 on the map. The app gives no recommendation on flow speed here; the operation lead assesses the situation.

The markers on the map are coloured according to the danger level. The values at the start and end of an operation are in the operation log.

## Radio {#funk}

If radio is set up, the **Radio** map button opens two tabs:

- **Live conference**: real-time voice radio in a channel. **Join** and **Leave** are also available directly on the map at the bottom left. With the live button you talk as long as you hold it; “Mic open” keeps the microphone open.
- **Announcements**: voice messages. Hold the button, speak, release. Others hear the announcement immediately or later; it appears with ▶ in the log and, if set up, also as text.

Which channels you hear and where you may speak depends on your special role and the operation lead. The operation lead can mute persons. In the profile you set whether announcements are played automatically (“Listen in”).

## Vehicles {#fahrzeuge}

Vehicles with a Bluetooth beacon appear on the map as soon as the native app of a participant sees them. The list is in the “Responders” window under “Vehicles”: who is in it, what is loaded (boat on the trailer) and where it was last seen. Loading and unloading is done via the vehicle's popup. A vehicle that is not ready for deployment (⛔) or has a defect relevant to operations (⚠) is marked in its symbol, in the list and in the popup.

## Checklists {#checklisten}

When the function is switched on, the **Operation** tab shows the **Checklists** card: the lists for you (all responders, your special role) and for your vehicle. Vehicle lists are shared by the whole crew; **Another vehicle** opens the list of another vehicle of a matching type.

Every change is saved immediately: tick a box, enter a number or text. With ⚠ you report a **defect** with a description for an item; «relevant to operations» shows it to everyone in the operation with the vehicle. You can withdraw your own reports while the list is open. **Done** closes the list (asking if items are still open), **Reopen** makes it editable again. You fill in lists «after the end of the operation» afterwards under [My operations](#auswertung/checklisten).

## Emergency call (SOS) {#sos}

If you get into trouble yourself, press and hold the red **SOS** button at the top left of the map for **2 seconds**. A short countdown follows: **Cancel** stops an accidental call, **Send now** sends it without waiting. The button is only shown while you take part in the incident.

Depending on your organisation's settings, the emergency call alerts the incident command and the responders near you with a **critical** alarm showing your name and location. They see a full-screen alert with distance, 🧭 and **Acknowledge**, a red bar at the top and a flashing marker at your location; the map jumps to you. If you are in a live conference, a signal tone sounds there.

As soon as someone acknowledges, your bar shows "seen by …". When the danger is over, tap **END** (or **End** in the bar); the incident command can end it too. Call, acknowledgement and end are recorded in the incident log and in the replay.

> ! The emergency call does not replace calling 112/144/117 when outside help is needed.

## Man-down: "Are you OK?" {#totmann}

If the man-down function is switched on for the incident type, the app monitors the responders your organisation has selected for it (certain roles or check-in options with location sharing, or whoever is currently in the water). If you then barely move for a few minutes (default: 5 minutes, less than 20 m), a full screen **"Are you OK?"** appears with a countdown and a tone. Tap **OK – all is well** as soon as you can answer; a detected movement also ends the check-in. The native app additionally uses your device's motion sensor.

If you do not answer (default: 60 seconds), the incident command receives a report with your last location. If there is still no reaction (another 60 seconds), the app automatically triggers an [emergency call](#sos).

**Incident command:** The report appears as an orange bar with the name and an orange ring at the last position on the map. **Show** moves the map to the person, **Navigate** starts the route. Once you have reached the person (e.g. by radio or phone), tap **Contact established**; this ends the report. If a device has not reported a location for some time (default: 5 minutes), the incident command only receives the milder notice **"No contact"**, without a check-in and without an emergency call, as it is usually just a dead spot.

Reports also end when the person leaves or is removed and when the incident ends. They are recorded in the incident log.

## Documents {#dokumente}

The **📚 Documents** map button opens your organisation's documents, also without an operation. At the top is the search: it finds titles, descriptions, keywords, the text of pages and the text of PDFs, with page number. Below are the sections the administration has set up, for example open read confirmations, ★ favourites, documents at locations in the operation area, documents for this operation type and the folders. If allowed, you arrange the sections for yourself with **Arrange sections**.

Each line shows the type on the left (PDF, TEXT, LINK …), next to it title, type, size and date, plus chips such as “⬇ offline” or the location (📍). On the right are **Open** and the star for favourites. For search hits, the folder is shown instead, and below it the match, for example “p. 3: “… hydraulic …”” or “Keyword: hydraulic”; the search words are highlighted.

- **View**: the app shows pages, images and PDFs directly; other files you download or open in a suitable app. Links open in the browser.
- **★** (or ☆) pins an entry. Favourites and entries chosen by the editors are also stored **offline** on the device.
- **Read confirmation**: if the organisation requires you to read a document, it appears with a deadline in the menu (card “📚 Documents”) and with a counter on the map button. At the bottom or top of the document you confirm with **Read and understood**.
- **Suggest**: if something is missing or wrong, you send the editors a suggestion, on an entry or in a folder. In the browser you can also attach a file.
- **Fixed locations**: if a document is attached to a location (e.g. the operation plan of a weir), it appears in the location's popup (in the app in the info sheet) under “Documents for this location”: for each document the type (PDF, TEXT …), the title, “offline” if it is stored on the device, and the date. Tapping opens it.

In the “Lead” tab, under **Documents for external parties**, the operation lead can share individual documents with external parties without the app: on the radio guest page or via a separate link. The sharing ends with the operation.

## Operation log {#log}

The **Log** tab shows the course of the operation: joins, special roles, trips (“drives from A to B”), messages in full text, markers, casualties, measurements and more. **Large mode** shows the log full-screen, for example on a screen in the command post.

![“Log” tab](img/menu-log.jpg)

## AI assistant {#ai}

If your organisation has set up the AI assistant, you find **✨ Situation summary** and **✨ Ask a question** in the “Operation” tab. The assistant only makes suggestions; nothing is taken over automatically. Whether it works on demand or alongside, you set in the [profile](#profil/ai).

## Tools {#werkzeuge}

Under “Tools” in the menu you find the [river distance](#einsatz/flussdistanz) and, depending on your rights, further aids. They also work without a running operation.
