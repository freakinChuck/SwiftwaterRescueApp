# Fachgebiete und Module des Neubaus (Issue #315)

Gehört zu [KONZEPT.md](KONZEPT.md). Die Tabelle ordnet jedem Modul die heutigen Tabellen, PHP-Dateien und Kapitel aus `docs/REQUIREMENTS.md` zu. Sie ist der Ausgangspunkt für die Paritätsliste und für die Reihenfolge der Umsetzung.

## Module

| Nr. | Modul | Inhalt | Tabellen heute | PHP heute | Anforderungen |
|---|---|---|---|---|---|
| 1 | **Plattform** | Mandanten-Katalog, Einstellungen, Applikationslog, Versionen, Rechtliches, Sprache | `settings`, `app_log` | `index.php` (Grundlagen, `legal`, Versionen) | RB, RC, VS |
| 2 | **Identitaet** | Konten, Anmeldung, Sitzungen/Geräte, Passwortregeln, Benutzerrollen, Rechte | `users` (Konto), `sessions`, `login_fail`, `uroles`, `user_uroles` | `index.php` (Anmeldung, Benutzer) | KO, BE |
| 3 | **Organisation** | Mitgliedschaften, Einsatzgruppen, Abwesenheiten, Verfügbarkeit, Ausbildung, Kalender | `users` (Mitgliedschaft), `inc_groups`, `inc_group_members`, `absences`, `avail_rules`, `skills`, `user_skills` | `index.php` | BE, VW |
| 4 | **Einsatzkonfiguration** | Einsatztypen mit Funktionen (`FEATURES`), Alarmstufen und Töne, Einrückoptionen, Spezialrollen, Vorlagen Externe, Symbole | `inc_kinds`, `modes`, `roles`, `ext_templates` | `index.php` | FU, VW |
| 5 | **Einsatz** | Alarmierung, Einsatz starten/beenden, Teilnahme, Einsatzleitung, Nachrichten, Rettlinge, Externe, Log, Aufzeichnung | `incidents`, `participants`, `incident_log`, `messages`, `rescuees`, `rescuee_marks`, `externals`, `rec_periods`, `track` | `index.php` (Kern) | EI, EK, EX, RE, NA, AR |
| 6 | **Lage** | Markierungen und Bereiche, PLS, Suchgebiet, Flussdistanz, abgesuchte Strecken, Navigation, Direktanruf | `pois`, `swept` | `index.php`, `swept.php` | KA, SG, MB, WZ |
| 7 | **Geodaten** | Gewässernetz (PostGIS, PostGIS-API, Overpass, Cache), Objekte am Gewässer, Fliessgeschwindigkeit | `overpass_stats` (Gewässernetz selbst in PostGIS) | `geo.php`, `water.php` | SG, KA |
| 8 | **Standorte** | Feste Standorte, Kategorien, Navigation dorthin | `places`, `place_cats`, `place_docs`, `place_nav`, `place_props` | `places.php` | KA, VW |
| 9 | **Umwelt** | Pegel und Abfluss (BAFU), Kennlinien, Unwetterwarnungen (MeteoSchweiz) | `hydro_reach`, `hydro_curve`, `hydro_note`, `inc_hydro` | `hydro.php`, `flow.php`, `meteo.php` | PA |
| 10 | **Mittel** | Fahrzeuge mit BLE-Beacons, Personen im Fahrzeug, Helikopter | `vehicles`, `veh_kinds`, `veh_cand`, `veh_links`, `vehicle_seen`, `air_track` | `veh.php`, `air.php` | FZ, HE |
| 11 | **Sicherheit** | Notruf (SOS), Totmann, Wasserzeit | `sos`, `dman`, `water_time` | `sos.php`, `dman.php`, `wtime.php` | EK |
| 12 | **Kommunikation** | Push (FCM, APNs, Web-Push), E-Mail-Alarm, Funk und Konferenz (LiveKit), Gäste | `push_subs`, `push_native`, `voice`, `voice_channels`, `voice_conf`, `voice_guests`, `voice_mute` | `push.php`, `mail.php`, `voice.php` | PW, EM, FK |
| 13 | **Vorbereitung** | Einsatzkonzepte, Checklisten und Mängel, Übungen (Planung, Einlagen, Anmeldungen) | `concepts`, `concept_items`, `inc_concepts`, `checklists`, `check_runs`, `chk_defects`, `ex_plans`, `ex_injects`, `ex_signups` | `concepts.php`, `check.php`, `ex.php` | UE |
| 14 | **Dokumente** | Ablage, Ordner, Freigaben, Lesebestätigungen, Vorschläge, Weitergabe an Externe; Fotos mit Standort | `docs`, `doc_folders`, `doc_files`, `doc_imgs`, `doc_user`, `doc_view`, `doc_ack_due`, `doc_sug`, `doc_ext`, `photos` | `docs.php`, `photos.php` | (Issue #229, #305) |
| 15 | **Auswertung** | Einsatzstatistik, Personenstatistik, Meine Einsätze, Replay, After Action Review, Einsatzfeedback, Lagebild, Archiv, Anonymisierung | `aar`, `aar_img`, `aar_arch`, `aar_arch_img`, `aar_arch_part`, `fb_req`, `fb_ans` | `aar.php`, `archive.php`, `anon.php` | LO, AR |
| 16 | **Datenschutz** | Datenschutzauszug je Person, Datenexport der Organisation, endgültig löschen | (alle, lesend) | `dsar.php` | RC |
| 17 | **Foederation** | Partnervereinbarungen, gemeinsame Einsätze, Nachrichten an Partner | `fed_partners`, `fed_nonce`, `fed_joint`, `fed_joint_m`, `fed_jmsg` | `fed.php` | (Issue #273) |
| 18 | **Assistent** | KI-Assistent, Anbieter, Limits, Nutzung | `ai_cache`, `ai_usage` | `ai.php` | AI |
| 19 | **Oeffentlich** | Öffentliche Ansicht, Gastseiten (Funk, Dokumente), Demo-Mandant | – | `index.php` (Teil) | OE, DM |

Hinweise:
- Die Zuordnung ist ein Vorschlag aus den Tabellennamen und der heutigen Aufteilung. Einzelne Tabellen werden bei der Umsetzung des Moduls genauer geprüft und können umziehen; dann wird diese Tabelle nachgeführt.
- Die **Native App** (NT) ist kein eigenes Modul im Backend. Ihre Anforderungen verteilen sich auf die Module 2, 5, 10, 11 und 12.

## Abhängigkeiten zwischen Modulen

Ein Modul darf nur Module verwenden, die in der Reihenfolge vor ihm stehen, und nur über deren `Contracts`. Rückwärts läuft die Verbindung über Ereignisse im Prozess (z. B. `EinsatzBeendet` → Auswertung, Anonymisierung, Feedback).

```
Plattform ← Identitaet ← Organisation ← Einsatzkonfiguration ← Einsatz ← Lage ← …
                                                              ↖ Kommunikation (Push von überall)
Foederation: verwendet Einsatz, Lage, Kommunikation über deren Contracts
Datenschutz: fragt jedes Modul über eine gemeinsame Schnittstelle IPersonendaten ab
```

`IPersonendaten` ersetzt die heutigen Listen `DSAR_TABLES`, `dsarUser` und `PURGE_INC_TABLES`: Jedes Modul meldet selbst, welche Personendaten es hat, und kann sie liefern, anonymisieren und löschen. Ein Architekturtest prüft, dass jedes Modul mit Personendaten die Schnittstelle umsetzt.

## Reihenfolge

Jede Etappe endet mit lauffähigen, getesteten Teilen von der Datenbank bis zur Oberfläche und mit einem Lauf des Migrationswerkzeugs gegen echte Daten (ab Etappe 3).

| Etappe | Inhalt | Ergebnis |
|---|---|---|
| 0 | **Grundgerüst**: Repository, Lösungsstruktur, CI/CD, Azure-Umgebung (Bicep) und IIS-Paket, SharedKernel, Architekturtests, Angular-Hülle mit Übersetzung | leere Anwendung läuft auf Azure und IIS |
| 1 | **Plattform und Identitaet**: Mandanten-Katalog, Anmeldung, Sitzungen, Rechte als Policies, Mandantenwahl | Anmeldung und Wechsel zwischen Organisationen |
| 2 | **Organisation**: Mitgliedschaften, Benutzerrollen, Einsatzgruppen, Abwesenheiten, Ausbildung, Kalender | Verwaltung der Personen |
| 3 | **Einsatzkonfiguration** und Beginn **Migrationswerkzeug** | Einsatztypen einstellbar, erste Migration einer echten Organisation |
| 4 | **Einsatz-Kern**: Alarm, Teilnahme, Einsatzleitung, Nachrichten, Log, Echtzeit über SignalR, Push | Einsatz von Alarm bis Ende im Web |
| 5 | **Lage und Geodaten**: Karte, Markierungen, PLS, Suchgebiet, Flussdistanz, abgesuchte Strecken; Start **Flutter-Umstellung** | Einsatz mit Karte im Web und in der App |
| 6 | **Sicherheit**, **Mittel**, **Standorte**, **Umwelt** | SOS, Totmann, Wasserzeit, Fahrzeuge, Helikopter, Pegel |
| 7 | **Kommunikation** komplett: E-Mail-Alarm, Funk und Konferenz, Gäste | Alarmierung per E-Mail, Funk |
| 8 | **Vorbereitung** und **Dokumente** | Konzepte, Checklisten, Übungen, Ablage, Fotos |
| 9 | **Auswertung** und **Datenschutz** | Statistik, Replay, AAR, Archiv, Anonymisierung, Auszüge |
| 10 | **Foederation**, **Assistent**, **Oeffentlich** (inkl. Demo-Mandant) | Partner, KI, öffentliche Ansicht |
| 11 | **Parität und Umschaltung**: Paritätsliste schliessen, Lasttest, Migration aller Organisationen, App-Version mit neuer Server-Adresse | Umschaltung |

## Glossar

Fachbegriffe im Code bleiben deutsch, damit Code, Anforderungen und Anleitung dieselbe Sprache sprechen.

| Begriff im Code | Bedeutung | heute |
|---|---|---|
| `Mandant` | eine Organisation auf der Plattform | eine Installation |
| `Konto` | Person mit Anmeldung, über Mandanten hinweg | Teil von `users` |
| `Mitgliedschaft` | Konto in einem Mandanten mit Rollen und Gruppen | Teil von `users` |
| `Einsatz` | Einsatz oder Übung | `incidents` |
| `Einsatztyp` | frei konfigurierbare Art eines Einsatzes mit Funktionen | `inc_kinds` |
| `Einsatzkraft` / `Teilnahme` | teilnehmende Person im Einsatz | `participants` |
| `Einrueckoption` | Art der Teilnahme (z. B. direkt, ins Depot) | `modes` |
| `Spezialrolle` | Rolle im Einsatz (z. B. Einsatzleitung, Posten) | `roles` |
| `Markierung` | Markierung, Bereich oder Linie auf der Karte | `pois` |
| `Rettling` | gesuchte bzw. gerettete Person | `rescuees` |
| `Suchgebiet`, `Pls` | Suchgebiet entlang dem Gewässer, Point Last Seen | `incidents.*` |
| `Geodaten` | Daten aus OpenStreetMap (Gewässernetz, Objekte am Gewässer) | wie heute |
| `Gewaessernetz` | nur die Wasserläufe | wie heute |
| `Funktion` | ein- und ausschaltbarer Teil je Einsatztyp | `FEATURES` |
