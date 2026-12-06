// Verwaltung: Liste der Bereiche (NAV). Eigene Datei, nach allen Bereichen eingebunden, weil die Liste beim Laden auf deren Ladefunktionen verweist.
/* ---------- Navigation (Issue #32) ---------- */
// Kategorien mit Unterpunkten: [Kategorie, [[Hash, Abschnitt-ID, Bezeichnung, Laden]]]. Neue Einstellungen hier als Unterpunkt aufnehmen.
// Es ist immer nur ein Abschnitt sichtbar (Hash in der Adresse, Neuladen und Zurück funktionieren); er wird bei jedem Öffnen frisch geladen.
const NAV=[
  ['Personen',[['benutzer','sU','Benutzer',loadUsers],['benutzerrollen','sUR','Benutzerrollen',loadURoles],['einsatzgruppen','sG','Einsatzgruppen',loadGroups],['abwesenheiten','sAb','Abwesenheiten',loadAbs],['ausbildung','sSk','Ausbildung',loadSkills],['erreichbarkeit','sRe','Erreichbarkeit',loadReach],['passwortregeln','sPw','Passwortregeln',loadPw]]],
  ['Einsatz',[['einsatztypen','sT','Einsatztypen',loadTypes],['einrueckoptionen','sM','Einrückoptionen',loadModes],['status','sSt','Status',loadSt],['spezialrollen','sR','Spezialrollen',loadRoles],['externe','sX','Externe Einsatzkräfte',loadExt],['symbole','sSy','Einsatzsymbole',loadSym],['konzepte','sCc','Einsatzkonzepte',loadCc],['checklisten','sChk','Checklisten',loadChk],['maengel','sMg','Mängel',loadDefects]]],
  ['Planungen',[['planungen','sEx','Planungen',loadEx]]],
  ['Funktionen',[['funktionen','sFn','Funktionen',loadFeat],['flussdistanz','sF','Flussdistanz',loadRd],['navigation','sNv','Navigation',loadNav],['direktanruf','sTel','Direktanruf',loadTel],['wasserzeit','sWt','Wasserzeit',loadWt],['sos','sSos','Notruf (SOS)',loadSos],['totmann','sDm','Totmann',loadDm],['abgesucht','sSw','Abgesuchte Strecken',loadSw],['fotos','sPh','Fotos',loadPh],['sprache','sLng','Sprache',loadLng],['ai','sAi','AI-Assistent',loadAi]]],
  ['Karte & Daten',[['karten','sMp','Kartenanbieter',loadMaps],['koordinaten','sC','Koordinaten & Einheiten',loadCoords],['geoquellen','sO','Geodaten-Quellen',loadOp],['helikopter','sH','Helikopter',loadAir],['pegel','sHy','Pegel & Abfluss',loadHydro],['unwetter','sMt','Unwetterwarnungen',loadMeteo],['standorte','sPl','Feste Standorte',loadPlaces],['geodaten','sGeo','Geodaten übernehmen',loadGeo],['fahrzeuge','sVeh','Fahrzeuge',loadVeh]]],
  ['Auswertung',[['einsatzlog','stats','Einsatzstatistik und Einsatzlog',loadStats],['aarcfg','sAarC','After Action Review einrichten',loadAarCfg],['personenstatistik','sPS','Statistik pro Person',loadPS],['einsicht','sMyS','Einsicht für Einsatzkräfte',loadMyS],['anonymisierung','sAnon','Anonymisierung',loadAnon]]],
  ['Rechtliches',[['rechtliches','sLg','Impressum & Datenschutz',loadLegal],['datenschutzauszug','sDs','Datenschutzauszug',loadDsar]]],
  ['Dokumente',[['dokumente','sDk','Ablage',loadDocs],['dokumente-eingang','sDkI','Eingang',loadDocIn],['dokumente-anzeige','sDkV','Anzeige',loadDocView],['dokumente-einstellungen','sDkC','Einstellungen',loadDocCfg]]],
  ['Konnektivität',[['emailalarm','sMail','E-Mail-Alarm',loadMail],['funk','sVx','Funk & Konferenz',loadVoice],['partner','sFed','Partnerorganisationen',loadFed]]],
  ['System',[['applog','sAL','Applikationslog',loadAppLog],['versionen','sVer','Versionen',loadVer]]],
];
