# The map

By default the map shows the swisstopo aerial image. Pan and zoom as usual: drag, two fingers or mouse wheel.

## Map buttons {#knoepfe}

The map buttons are at the bottom right. Red numbers show unread or open items (casualties not rescued, unread messages), the neutral number on “Responders” the number of participants.

| Button | Opens |
|---|---|
| Camera focus | Choice of what the map should show (see below) |
| Responders | List of all responders, grouped by special role ([more](#einsatz/einsatzkraefte)) |
| Casualties | Missing and found persons ([more](#einsatz/rettlinge)) |
| Messages | Messages of the operation ([more](#einsatz/nachrichten)) |
| Radio | Announcements and live conference ([more](#einsatz/funk)) |
| Markers | PLS, markers, areas, lines and fixed locations ([more](#einsatz/markierungen)) |
| Gauging stations | Water level and discharge ([more](#einsatz/messstationen)) |
| River distance | Distance between two points along the water ([more](#einsatz/flussdistanz)) |

The **»** button above the map buttons folds them away so that more map is visible on a phone. Folded, it shows the sum of the red numbers. On a phone the side windows cover the map buttons; they close via ✕.

## View {#ansicht}

The button at the top right (layers icon) opens the **View** window:

- **Base map**: aerial images and maps that your organisation has switched on. The choice applies until the end of the operation.
- **On the map**: one tick per category, for example responders, external parties, casualties, PLS, search area, markers, areas, lines, helicopters, gauging stations, vehicles, the geodata layer and the **direction cone (own location)**. “Show all” and “Hide all” switch all at once.
- **Fixed locations** with their categories and “Names on the map”.

![“View” window](img/ansicht.jpg)

Next to ✕, the ☀️/🌙 button switches between the light and dark colour scheme (see “Profile and settings”). To its left, the 🧤 button switches glove mode on and off (blue = on). In the app, the window instead shows the switches “🧤 Glove mode” and “🌙 Night mode” (Always/Off; “automatic at night” is in the settings). The selection only applies to the map on this device; the lists in the side windows remain complete. Hidden safety posts still limit the search area.

## Camera focus {#kamerafokus}

**Camera focus** aligns the map:

- **Search area**: the whole search area, with several PLS additionally per sub-area.
- **Responders**: all responders with location.
- **Auto overview**: at every update the map keeps all visible positions in view. It ends as soon as you pan or zoom the map by hand.

![Camera focus](img/kamerafokus.jpg)

In the list of responders you can **follow** a person: the map then stays on them. Following ends via ✕ in the notice at the top, when panning the map or when the person leaves the operation.

## Rotating the map {#drehen}

On a phone you rotate the map with two fingers, on a computer with Shift + mouse wheel or by dragging the compass above the zoom buttons. The compass needle always points north; a click on the compass aligns the map north again.

## Own location {#eigener-standort}

The blue dot with the accuracy circle is your own location, also without an operation. It is for display only. Your location is only sent when you [take part](#alarm/standort) in an operation. If you take part with a response option without location, the dot is hidden.

A blue **direction cone** that fades outwards at the dot shows the direction in which you hold the device. It uses the device compass; without a compass, your direction of movement applies (from about 1 m/s). On the iPhone the browser asks once for permission to use the compass; the request appears on the next touch of the screen. The direction stays on your device and is not sent. You switch the cone off in the [View](#karte/ansicht) window under “Direction cone (own location)”; the switch appears on touch devices or as soon as a compass value is available.

Without an operation the map shows your location and your organisation's fixed locations when opened.

## Search area {#suchgebiet}

The search area follows the river from the **PLS** (point last seen, the last known place of the missing person). Its length results from the flow speed and the time since the PLS. It covers the water and a bank strip of 30 m on each side and follows all branches at forks.

- A **safety or observation post** on the water ends the search area on its branch, as do **river barriers** such as weirs (see [River barriers](#leitung/flusssperren)).
- If each casualty has its own PLS, the search area is the union of the sub-areas.
- The notice at the bottom left summarises the search area; a click expands the details per PLS.
- If the river network is not available, the app draws a circle around the PLS.
- **Arrival of the search area (ETA)**: For responders, external responders (e.g. posts), markers and fixed locations downstream of the search area, the “Responders” and “Markers” windows, the person info and the popup when tapping a marker or fixed location on the map show when the search area will reach the spot, as a time and relative (e.g. “Search area here approx. 14:35 (in 23 min)”). It is calculated along the watercourse with the flow speed from the PLS; the spot must be at most 150 m from the watercourse. If a post or a river barrier lies in between, or the spot is already in the search area or outside the loaded river network, it is not shown. The river network is loaded up to the markers and external responders (at most 30 km from the PLS); right after setting a distant marker, the information may therefore still be missing.

All participants set the flow speed in the menu (card “Flow speed & search area”).
