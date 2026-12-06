# Profilo e impostazioni

Il pulsante 👤 nell'intestazione del menu apre il tuo **profilo** con tutte le impostazioni personali. «← Indietro» o il tasto indietro del dispositivo lo chiude.

![Profilo](img/profil.jpg)

## Account {#konto}

Nome, nome utente e i tuoi gruppi d'intervento. Qui cambi la tua **immagine del profilo** e la tua **password** ed **esci**. Le regole che una password deve soddisfare (predefinite: almeno 10 caratteri, né il tuo nome utente né una password comune) sono stabilite dalla tua organizzazione; il dialogo le mostra; se quella attuale non lo soddisfa, l'app ne chiede una nuova all'accesso. L'uscita cancella lo stato salvato sul dispositivo. Sotto **App connesse** vedi i dispositivi su cui l'app nativa è connessa con il tuo account e puoi disconnetterli. Quando cambi la password, tutti gli altri browser e app vengono disconnessi finché la casella **Disconnetti altri dispositivi e app** è spuntata. Dopo cinque password errate l'accesso è bloccato per 15 minuti. Un accesso non utilizzato per 90 giorni (app: 180 giorni, tranne con push) scade.

### Autenticazione a due fattori {#zwei-faktor}

Con l'**autenticazione a due fattori** (2FA), l'accesso richiede oltre alla password un codice di 6 cifre da un'app di autenticazione sul tuo telefono (per esempio Google Authenticator, Microsoft Authenticator, 2FAS, Aegis o 1Password). Chi conosce la tua password non può così entrare nel tuo account.

1. Tocca **Configura 2FA** e inserisci la tua password.
2. Scansiona il codice QR con l'app di autenticazione. Sul telefono stesso, **Apri nell'app** apre direttamente l'app; altrimenti inserisci la **chiave** a mano.
3. Inserisci il codice mostrato dall'app e tocca **Attiva**.
4. Conserva i **codici di recupero** in un luogo sicuro (stampati o in un gestore di password). Vengono mostrati solo ora. Ognuno vale una volta e sostituisce il codice quando non hai il telefono a portata di mano.

Da quel momento ogni accesso (browser e app) chiede il codice. Un codice errato conta come una password errata. **Nuovi codici di recupero** ne crea di nuovi (i vecchi non valgono più), **Disattiva 2FA** torna alla sola password; entrambi richiedono la password e un codice. Nell'amministrazione trovi lo stesso nel menu dell'account sotto **Autenticazione a due fattori**.

> ! Telefono perso e nessun codice di recupero? L'amministrazione può disattivare la tua autenticazione a due fattori.

## Allarme {#alarmierung}

- **Disponibilità**: se al momento vieni allarmato (vedi sotto).
- **Modalità esercitazione**: per i tipi d'intervento che lo prevedono (per esempio esercitazioni) vieni allarmato come per un allarme critico.
- Attiva o disattiva le **notifiche push** e invia una prova.
- **Installa l'app**, se il browser lo offre.
- **Allarme di prova**: scegli il livello (Critico, Alto, Normale, Silenzioso) e tocca «Allarme di prova tra 30 s». Dopo 30 secondi arriva un allarme di questo livello solo a te, senza intervento. Nel frattempo chiudi l'app o blocca lo schermo, così vedi se suono, «Non disturbare» e push funzionano come desiderato. «Annulla» interrompe prima la prova.

> Senza push sul dispositivo l'allarme di prova arriva solo finché l'app è aperta. È proprio ciò che mostra la prova.

L'amministrazione può inoltre avviare regolarmente un **allarme di prova** per tutti; compare come un allarme di prova personale con il titolo «Allarme di prova». Se le tue app sono raggiungibili lo vedi in «I miei interventi».

## Assenza {#abwesenheit}

Con **+ Registra assenza** ti assenti per un periodo (vacanze, malattia) o sospendi la tua disponibilità. «Fino al» vuoto significa fino a nuovo avviso. Durante un'assenza:

- non vieni allarmato (nessun push),
- vedi comunque gli interventi e puoi partecipare volontariamente,
- il menu mostra l'avviso ⏸.

Le assenze in corso le termini con **Termina**, quelle pianificate le rimuovi. L'amministrazione può anche registrare assenze per te.

## Orari di disponibilità regolari {#einsatzzeiten}

Sotto **Allarme → Orari di disponibilità regolari** stabilisci per giorno della settimana e ora quando vuoi essere allarmato. **+ Registra regola** offre due tipi:

- **Sospeso regolarmente**: in questi orari non vieni allarmato, per esempio lu–ve 07:00–17:00 durante il lavoro.
- **Orario di disponibilità**: non appena hai almeno un orario di disponibilità, vieni allarmato solo nei tuoi orari di disponibilità, per esempio picchetto sa, do 00:00–00:00 (stessa ora = tutto il giorno).

Se «A» è prima di «Da», la regola vale oltre la mezzanotte; le ore dopo mezzanotte contano per il giorno scelto (ve 20:00–02:00 = venerdì sera fino a sabato 02:00). Le regole agiscono come un'assenza: nessun allarme di convocazione, gli interventi in corso restano visibili e puoi partecipare volontariamente. In alto, alla disponibilità, vedi se sei al momento «sospeso regolarmente» o «fuori orario di disponibilità» e da quando verrai di nuovo allarmato. Al massimo 20 regole per persona; l'amministrazione può anche registrarle per te.

## Calendario {#kalender}

Il calendario (scheda **Calendario** nel menu senza intervento, sopra il piano delle esercitazioni, nel profilo presso gli orari di disponibilità o nell'intestazione dell'amministrazione) mostra in un unico posto tutto ciò che ha una data:

- le tue assenze e i tuoi orari di disponibilità regolari,
- gli interventi a cui hai partecipato (con il diritto «Statistica» tutti),
- esercitazioni e interventi pianificati dal piano delle esercitazioni; se l'iscrizione è aperta, ti iscrivi o cancelli direttamente lì (**Partecipo**, **Non partecipo**, **Ritira**). I responsabili delle esercitazioni vedono tutte le pianificazioni con data e le aprono nell'amministrazione con **Apri**,
- le formazioni in scadenza.

In alto cambi mese (‹ Oggi ›), passi tra **Mese** ed **Elenco** e mostri o nascondi categorie. Toccando un giorno se ne vedono le voci. Con il diritto «Gestire le assenze» scegli «Tutte le persone» e vedi assenze e orari di tutti. Il dispositivo ricorda la tua scelta.

## Visualizzazione {#anzeige}

- **Lingua**: tedesco, inglese, francese o italiano. «Automatica» prende la lingua del dispositivo, altrimenti quella predefinita dell'organizzazione. La scelta vale per il tuo account (anche nell'amministrazione e per le notifiche push); la pagina si ricarica poi. Nell'amministrazione la scegli nel menu dell'account in alto a destra, al login sotto il pulsante «Accedi».
- **Schema di colori**: «Automatico (come il dispositivo)» (predefinito), «Scuro» o «Chiaro». La scelta vale solo per questo dispositivo e questo browser e ha effetto subito su tutte le pagine dell'app (app d'intervento, amministrazione, guida). Il pulsante ☀️/🌙 (p. es. nell'intestazione di questa pagina) passa direttamente tra chiaro e scuro; si torna ad «Automatico» solo tramite questa selezione. I simboli della mappa e le loro etichette restano scuri per rimanere leggibili sulla foto aerea.
- **Modalità notte**: oltre a «Scuro» e «Chiaro» ci sono «Notte (rosso)» e «Rosso automatico di notte (dal tramonto)». In modalità notte tutto, anche mappa, simboli e foto, appare solo in tonalità di rosso per preservare la visione notturna. La variante automatica segue il dispositivo di giorno e passa al rosso dopo il tramonto nel luogo dell'intervento (senza intervento: nella tua posizione). Nell'app la scelta si trova sotto «Modalità notte (rosso)» (Disattivata / Sempre / Automatica di notte).
- **Modalità guanti**: pulsanti, righe di elenco, pulsanti della mappa e tasto di trasmissione più grandi per l'uso con i guanti. Puoi attivarla e disattivarla direttamente con il pulsante 🧤 nella finestra «Vista». Per usare la radio senza tenere premuto, attiva anche «Toccare il tasto di trasmissione invece di tenerlo premuto».
- **Mantenere lo schermo acceso durante un intervento**: lo schermo non si oscura finché è visualizzato un intervento. Nel browser solo se supporta la funzione (altrimenti compare un avviso). Queste impostazioni valgono solo per questo dispositivo.
- **Sistema di coordinate**: LV95 (predefinito), LV03, WGS84 decimale o in gradi/minuti/secondi, oppure nascondi le coordinate.
- **Velocità**: in m/s, in km/h o entrambe (p. es. «1.8 m/s (6.5 km/h)»), per la velocità della corrente, la distanza fluviale e gli elicotteri. Con km/h inserisci anche la velocità della corrente in km/h. «Predefinito» usa l'impostazione dell'organizzazione.
- **App di navigazione** per il pulsante 🧭: Google Maps, Mappe di Apple, Waze o un'altra app.

## Tempo in acqua {#wasserzeit}

Se la funzione «Tempo in acqua» è attivata, scegli qui la tua **protezione termica** abituale (nessuna, muta in neoprene, muta stagna). È preselezionata in ogni intervento; durante l'intervento puoi modificarla, così come la direzione dell'intervento. «Predefinito dell'organizzazione» usa l'impostazione dell'amministrazione. L'amministrazione può impostarla anche nella finestra «Modifica utente».

## Stazioni di misura {#messstationen}

Nella scheda **Livello & portata** componi le tue stazioni di misura (fino a 20). Cerca per corso d'acqua o luogo, ↑ sposta, ✕ rimuove. Compaiono nella finestra [Stazioni di misura](#einsatz/messstationen), anche senza intervento.

## Radio {#funk}

- **Ascolto**: riprodurre subito i nuovi annunci finché l'app è aperta.
- Uso del tasto per parlare: tenere premuto, oppure toccare per avviare e fermare.

## Assistente AI {#ai}

Per ogni funzione dell'assistente AI scegli quanto ti supporta: spento, **su richiesta** (pulsante ✨) o **in accompagnamento** (la proposta è pronta all'apertura). Più di quanto permette l'amministrazione non è possibile.

## Veicoli {#fahrzeuge}

Se i veicoli vengono seguiti anche al di fuori degli interventi, qui dai il tuo consenso affinché l'app nativa segnali i beacon nelle tue vicinanze. **Scansiona veicoli ora** cerca subito veicoli vicino a te e li segnala (vedi [Veicoli e beacon](#app/beacons)). Con il diritto necessario registri qui un nuovo beacon.

## Documenti {#dokumente}

La scheda **Documenti** mostra quante voci sono salvate offline sul dispositivo e quante conferme di lettura sono aperte. **Salva offline ora** aggiorna subito la copia offline, **Le mie proposte** mostra le tue proposte alla redazione con il loro stato. Puoi ritirare le proposte aperte. Altro sotto [Documenti](#einsatz/dokumente).

## Formazione {#ausbildung}

La scheda **Formazione** mostra le tue formazioni e competenze con la validità: valida, scade presto, scaduta o mancante (obbligatoria). Se è permesso, registri tu stesso un completamento. Ciò che è in sospeso è segnalato anche da un avviso nel menu.

## Versione {#version}

La scheda **Versione** mostra la versione dell'app e del server. **Novità** elenca le modifiche delle ultime versioni. Dopo un aggiornamento questo elenco compare una volta da solo.

## Note legali {#rechtliches}

Link alle istruzioni per l'uso, alle note legali, alle licenze e all'informativa sulla privacy dell'organizzazione.
