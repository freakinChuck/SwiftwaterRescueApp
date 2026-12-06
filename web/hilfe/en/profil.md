# Profile and settings

The 👤 button in the header of the menu opens your **profile** with all personal settings. “← Back” or the device's back button closes it.

![Profile](img/profil.jpg)

## Account {#konto}

Name, username and your response groups. Here you change your **profile picture** and your **password** and **log out**. Which rules a password must meet (default: at least 10 characters, neither your user name nor a common password) is set by your organisation; the dialog shows them; if your current one does not meet this, the app asks for a new one when you log in. Logging out deletes the state stored on the device. Under **Logged-in apps** you see the devices on which the native app is logged in with your account and can log them out. When you change your password, all other browsers and apps are logged out as long as **Log out other devices and apps** is ticked. After five wrong passwords, logging in is blocked for 15 minutes. A login you do not use for 90 days (app: 180 days, except with push) expires.

### Two-factor authentication {#zwei-faktor}

With **two-factor authentication** (2FA), logging in needs a 6-digit code from an authenticator app on your phone in addition to your password (for example Google Authenticator, Microsoft Authenticator, 2FAS, Aegis or 1Password). Anyone who knows your password still cannot get into your account.

1. Tap **Set up 2FA** and enter your password.
2. Scan the QR code with the authenticator app. On the phone itself, **Open in app** opens the app directly; otherwise enter the **key** by hand.
3. Enter the code shown by the app and tap **Turn on**.
4. Keep the **recovery codes** in a safe place (print them or store them in a password manager). They are shown only now. Each one works once and replaces the code when you do not have your phone at hand.

From then on every login (browser and app) asks for the code. A wrong code counts like a wrong password. **New recovery codes** gives you new ones (the old ones become invalid), **Turn off 2FA** goes back to password only; both need your password and a code. In the administration you find the same in the account menu under **Two-factor authentication**.

> ! Lost your phone and have no recovery codes left? The administration can turn off your two-factor authentication.

## Alerting {#alarmierung}

- **Availability**: whether you are currently alarmed (see below).
- **Exercise mode**: for operation types that provide for it (for example exercises), you are alarmed as for a critical alarm.
- Switch **push notifications** on or off and send a test.
- **Install app**, if the browser offers it.
- **Test alarm**: choose the level (Critical, High, Normal, Silent) and tap “Test alarm in 30 s”. After 30 seconds an alarm of this level arrives for you only, without an operation. Meanwhile close the app or lock the screen to see whether sound, “Do not disturb” and push work as desired. “Cancel” stops the test beforehand.

> Without push on the device, the test alarm only arrives while the app is open. That is exactly what the test shows.

The administration can additionally trigger a regular **drill alarm** for everyone; it appears like a test alarm with the title “Drill alarm”. Whether your apps are reachable is shown under “My operations”.

## Absence {#abwesenheit}

With **+ Record absence** you sign off for a period (holidays, illness) or suspend your availability. An empty “Until” means until further notice. During an absence:

- you are not alarmed (no push),
- you still see operations and can take part voluntarily,
- the menu shows the notice ⏸.

You end current absences with **End**, planned ones you remove. The administration can also record absences for you.

## Regular availability times {#einsatzzeiten}

Under **Alerting → Regular availability times** you define per weekday and time when you want to be alarmed. **+ Add rule** offers two kinds:

- **Regularly suspended**: during these times you are not alarmed, for example Mon–Fri 07:00–17:00 while at work.
- **On-call time**: as soon as you have at least one on-call time, you are only alarmed during your on-call times, for example on call Sat, Sun 00:00–00:00 (same time = whole day).

If “Until” is before “From”, the rule spans midnight; the hours after midnight count towards the chosen day (Fri 20:00–02:00 = Friday evening until Saturday 02:00). The rules work like an absence: no call-out alarm, running operations remain visible and you can join voluntarily. At the top, next to availability, you see whether you are currently “regularly suspended” or “outside on-call time” and from when you will be alarmed again. At most 20 rules per person; the administration can also record them for you.

## Calendar {#kalender}

The calendar (card **Calendar** in the menu without an operation, above the exercise schedule, in the profile next to the availability times, or in the header of the administration) shows everything with a date in one place:

- your absences and regular availability times,
- operations you took part in (with the right “Statistics” all of them),
- planned exercises and operations from the exercise schedule; if registration is open, you register or deregister directly there (**I will take part**, **I will not take part**, **Withdraw**). Exercise leaders see all plans with a date and open them in the administration with **Open**,
- training that expires.

At the top you change the month (‹ Today ›), switch between **Month** and **List** and show or hide categories. Tapping a day shows its entries. With the right “Manage absences” you choose “All persons” and see everyone's absences and availability times. The device remembers your choice.

## Display {#anzeige}

- **Language**: German, English, French or Italian. “Automatic” uses the device language, otherwise the organisation's default. The choice applies to your account (also in the administration and for push notifications); the page then reloads. In the administration you choose it in the account menu at the top right, at login below the “Log in” button.
- **Colour scheme**: “Automatic (like device)” (default), “Dark” or “Light”. The choice applies only to this device and browser and takes effect immediately on all pages of the app (operations app, administration, help). The ☀️/🌙 button (e.g. in the header of this page) switches directly between light and dark; you can only return to “Automatic” via this selection. Map symbols and their labels stay dark so that they remain legible on the aerial image.
- **Night mode**: In addition to “Dark” and “Light” there are “Night (red)” and “Automatically red at night (from sunset)”. In night mode everything, including the map, symbols and photos, appears only in shades of red so that your eyes keep their night vision. The automatic variant follows the device during the day and switches to red after sunset at the incident location (without an incident: at your location). In the app the choice is under “Night mode (red)” (Off / Always / Automatically at night).
- **Glove mode**: larger buttons, list rows, map buttons and push-to-talk button for use with gloves. You can switch it on and off directly with the 🧤 button in the “View” window. If you want radio without holding the button, also enable “Tap the push-to-talk button instead of holding it”.
- **Keep the screen on during an incident**: The screen does not dim while an incident is displayed. In the browser only if it supports the function (otherwise a notice appears). These settings apply only to this device.
- **Coordinate system**: LV95 (default), LV03, WGS84 decimal or in degrees/minutes/seconds, or hide coordinates.
- **Speeds**: in m/s, in km/h or both (e.g. “1.8 m/s (6.5 km/h)”), for flow speed, river distance and helicopters. With km/h you also enter the flow speed in km/h. “Default” uses the organisation's setting.
- **Navigation app** for the 🧭 button: Google Maps, Apple Maps, Waze or another app.

## Water time {#wasserzeit}

If the "Water time" function is switched on, choose your usual **thermal protection** here (none, wetsuit, drysuit). It is preselected in every operation; during the operation you can change it, and so can the operation lead. "Organisation default" uses the setting of the administration. The administration can also set it in the "Edit user" dialog.

## Gauging stations {#messstationen}

In the **Water level & discharge** card you put together your own gauging stations (up to 20). Search by water body or place, ↑ moves, ✕ removes. They appear in the [Gauging stations](#einsatz/messstationen) window, also without an operation.

## Radio {#funk}

- **Listen in**: play new announcements immediately while the app is open.
- Operating the push-to-talk button: hold, or tap to start and stop.

## AI assistant {#ai}

For each function of the AI assistant you choose how far it supports you: off, **on demand** (button ✨) or **alongside** (the suggestion is ready when you open it). More than the administration allows is not possible.

## Vehicles {#fahrzeuge}

If vehicles are also tracked outside operations, you give your consent here that the native app reports beacons near you. **Scan vehicles now** immediately searches for vehicles near you and reports them (see [Vehicles and beacons](#app/beacons)). With the necessary right you register a new beacon here.

## Documents {#dokumente}

The **Documents** card shows how many entries are stored offline on the device and how many read confirmations are open. **Save offline now** updates the offline copy immediately, **My suggestions** shows your suggestions to the editors with their status. You can withdraw open suggestions. More under [Documents](#einsatz/dokumente).

## Training {#ausbildung}

The **Training** card shows your training and skills with validity: valid, expires soon, expired or missing (required). If allowed, you record a completion yourself. Outstanding items are also flagged by a notice in the menu.

## Version {#version}

The **Version** card shows the version of the app and of the server. **What's new** lists the changes of the latest versions. After an update this list appears once by itself.

## Legal {#rechtliches}

Links to the user guide, the legal notice, the licences and the organisation's privacy policy.
