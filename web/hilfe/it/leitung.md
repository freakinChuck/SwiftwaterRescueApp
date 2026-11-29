# Direzione dell'intervento

## Chi dirige? {#rechte}

I diritti della direzione dell'intervento li hanno tutti coloro che hanno accettato l'intervento e

- hanno il ruolo speciale **Direzione dell'intervento**,
- partecipano con un'opzione d'intervento con diritti di direzione (per esempio «Coordinatore PC retrovia»),
- hanno il diritto «Dirigere qualsiasi intervento» oppure
- hanno avviato l'intervento.

Senza partecipazione non ci sono diritti della direzione dell'intervento (eccezione: la direzione dell'esercitazione). Quali diritti hai al momento lo mostra la scheda **Info** nel menu. La direzione dell'intervento vede nel menu anche la scheda **Direzione**.

![Scheda «Direzione»](img/menu-leitung.jpg)

## Avviare un intervento {#starten}

Senza intervento in corso il menu mostra un pulsante per ogni tipo d'intervento che puoi avviare, per esempio **Avvia intervento** o **Avvia esercitazione**.

![Menu senza intervento](img/start.jpg)
![Modulo «Avvia intervento»](img/start-formular.jpg)

Nel modulo:

- **Messaggio** (obbligatorio): cosa è successo. Compare nell'allarme.
- **PLS** (facoltativo): inserisci coordinate o scegli sulla mappa. Senza PLS c'è un'area di ricerca solo quando una vittima ha un PLS.
- **Ricezione dell'allarme**: vuoto = adesso; altrimenti il momento effettivo (al massimo 7 giorni indietro).
- **Convocazione**: gruppi d'intervento, per alcuni tipi anche singole persone, oppure tutte le persone convocabili.
- **Registra** (per il replay) ed **Elicotteri sulla mappa**, preselezionati per tipo d'intervento.

Per un intervento successivo (intervento secondario) scegli l'intervento a cui si riferisce e, se vuoi, riprendi PLS, velocità della corrente e vittime disperse.

Dopo **Attiva l'allarme** o **Avvia**, il pulsante conta i secondi fino all'avvio dell'intervento (per esempio «Allarme in corso di attivazione … 3 s»). Può richiedere alcuni secondi, soprattutto se vengono convocate anche organizzazioni partner. Non toccare di nuovo; poi si apre il nuovo intervento.

Se un intervento è già in corso, nella scheda «Intervento» trovi la scheda **Avvia un altro intervento**.

## Impostare il PLS {#pls}

Nella scheda «Direzione» imposti, sposti o rimuovi il **PLS dell'intervento** con il suo momento (inizio della deriva). Vale per tutte le vittime senza PLS proprio. Un PLS proprio per ogni vittima lo impostano tutti i partecipanti nella finestra [Vittime](#einsatz/rettlinge).

## Convocazione e convocazione supplementare {#aufgebot}

La scheda **Convocazione** mostra chi è convocato. **Convoca altri** allarma altri gruppi d'intervento, singole persone o tutti; vengono allarmati solo i nuovi convocati. **Consenti a tutti di partecipare** permette anche ai non convocati di partecipare, senza allarmarli.

Se la tua organizzazione ha un **accordo** con un'organizzazione partner (Amministrazione → Connettività → [Organizzazioni partner](#verwaltung/partner)) e puoi convocare tutti i gruppi d'intervento, la convocazione all'avvio e quella supplementare sono divise in due parti: **Propria organizzazione** e **Organizzazioni partner** con i gruppi d'intervento che il partner ti ha concesso. Ogni organizzazione ha il proprio server con il proprio indirizzo; l'accordo vale per tipo d'intervento, così come il partner lo ha associato. Se scegli solo gruppi di partner, nella tua organizzazione non viene allarmato nessuno. Il partner riceve sul suo server un proprio **intervento collegato** con le proprie impostazioni, ruoli e opzioni d'intervento; le sue persone vengono allarmate lì e partecipano nella loro app. Nel menu compare la scheda **Intervento comune** con le organizzazioni coinvolte, il canale comune e, se configurata ovunque, la conferenza comune. La situazione dei partner (soccorritori, marcatori, luoghi fissi, veicoli) compare sbiadita sulla mappa e può essere nascosta per organizzazione nella finestra «Vista» sotto «Altri interventi». Nelle finestre «Soccorritori» e «Marcatori» ogni organizzazione partner ha un proprio gruppo con i suoi soccorritori (anche senza posizione) ed esterni, rispettivamente i suoi PLS, marcatori, aree, linee e luoghi fissi; lì puoi centrarli e navigare fino a loro, ma non modificarli. I soccorritori dei partner puoi **seguirli** come i tuoi, aprirne l'**Info** (anche toccandoli sulla mappa) e, se il partner ha abilitato la chiamata diretta per tutti, **chiamarli**. **Le vittime sono comuni:** chi in una delle organizzazioni registra, modifica, imposta il luogo di ritrovamento, segnala come salvata o rimuove una vittima la modifica per tutti; nel registro dell'intervento compare la persona con la sua organizzazione. Quando l'organizzazione che ha dato l'allarme termina l'intervento, terminano anche quelli collegati. Se un partner non è raggiungibile, è indicato accanto a lui; il suo intervento continua sul suo server.

## Soccorritori esterni {#externe}

I soccorritori esterni non hanno un account nell'app, per esempio posti di sicurezza dei pompieri. Nella finestra «Soccorritori» li registri con **+ Soccorritore esterno**:

1. Scegli un modello (porta con sé nome, ruolo speciale, sigla e colore) oppure «Nuovo senza modello».
2. Tocca la posizione sulla mappa. I modelli con posizione vengono posati direttamente lì.

Gli esterni compaiono quadrati e tratteggiati sulla mappa. Con il ruolo speciale di un posto limitano l'area di ricerca come una persona. Modifica (✎) e rimuovi (✕) nell'elenco.

## Disegnare la situazione {#lage}

Nella finestra «Marcatori» la direzione dell'intervento imposta:

- **+ Marcatore**: un punto con denominazione, colore e facoltativamente un simbolo tattico.
- **+ Area**: una superficie. Tocca i vertici, poi «Fatto» (Annulla e Interrompi nella barra in alto).
- **+ Linea**: per esempio una linea di sbarramento o un asse di soccorso, punti nell'ordine di disegno.

Tutti vedono subito la situazione. Rimuovi con ✕ nell'elenco. Un oggetto del livello di geodati (traversa, ponte) può essere ripreso direttamente come marcatore dal suo popup.

## Concetti d'intervento {#konzepte}

Un concetto d'intervento è una situazione preparata per un tratto di corso d'acqua: postazioni con incarico, marcatori, aree, linee, soccorritori esterni, un messaggio a tutti, documenti, sbarramenti, canali radio, rinforzi, elicotteri e registrazione. L'amministrazione crea i concetti ([Concetti d'intervento](#verwaltung/konzepte)).

- **Proposta al PLS**: se un PLS (dell'intervento o di un disperso) si trova nell'ambito di un concetto, la carta mostra l'avviso «Concetto d'intervento disponibile» con «Anteprima …», «Carica» e «Più tardi». A seconda del tipo d'intervento l'app carica il concetto anche automaticamente; messaggi, assegnazioni e rinforzi restano allora in sospeso finché la direzione li invia con «Esegui ora» nella scheda «Direzione».
- **Anteprima**: gli elementi appaiono tratteggiati sulla carta. Spuntare cosa caricare; gli elementi già caricati e quelli di funzioni disattivate sono in grigio. «Carica N di M elementi» li riprende.
- **Caricato**: gli elementi sono marcatori, aree, linee e soccorritori esterni ordinari. Nella finestra «Marcatori» compaiono nella situazione come gruppo «Concetto d'intervento «Nome»». Le postazioni mostrano «non ancora occupata» o «occupata da …» appena un soccorritore con il ruolo speciale dell'incarico è vicino. Le persone assegnate ricevono l'incarico come messaggio, anche se accettano più tardi.
- **Scheda «Direzione», scheda «Concetti d'intervento»**: concetti caricati con «Mostra», «Elementi …» (caricare quelli mancanti) e «Rimuovi» (marcatori ed esterni del concetto scompaiono; messaggi, canali radio, sbarramenti e rinforzi restano), proposte con «Non caricare», **concetti successivi** (l'area di ricerca raggiunge l'ambito di un altro concetto a valle) e «Carica un altro concetto …».

![Proposta al PLS](img/konzept-vorschlag.jpg)
![Anteprima di un concetto d'intervento](img/konzept-vorschau.jpg)
![Scheda «Concetti d'intervento» nella scheda «Direzione»](img/konzept-leitung.jpg)

## Gestire i soccorritori {#einsatzkraefte}

Nella finestra «Soccorritori» la direzione dell'intervento modifica il **ruolo speciale** di una persona e **rimuove** persone dall'intervento (resta possibile rientrare). Nella scheda «Direzione» c'è inoltre la scheda «Soccorritori».

## Registrazione {#aufzeichnung}

La scheda **Registrazione** avvia, mette in pausa, riprende e termina la registrazione delle posizioni per il [replay](#auswertung/replay). Tutti vedono nel menu se si sta registrando («● registrazione in corso»). Senza registrazione c'è il registro, ma non il replay.

## Rapporto sulla situazione (PDF) {#lagebild}

La scheda **Rapporto sulla situazione (PDF)** crea uno stato fisso dell'intervento da consegnare a polizia, pompieri o centrale operativa, ad esempio via e-mail. Il PDF contiene:

- intervento, tipo, allarme, stato e organizzazione con logo
- una mappa con PLS, area di ricerca, soccorritori, esterni, marcatori e vittime, con scala e legenda
- PLS in MN95 e WGS84, velocità della corrente e distanza di deriva
- vittime con stato, soccorritori per ruolo speciale con numero, compiti, marcatori e le ultime 20 voci del log

Opzioni:

- **Nomi anonimi**: il ruolo speciale o l'opzione d'intervento al posto dei nomi, vittime come «Vittima N».
- **Mappa: solo la vista attuale**: la mappa mostra l'inquadratura che stai guardando. Altrimenti mostra l'intera area d'intervento.

Se la [vista pubblica](#oeffentlich) è attivata, il suo link figura nel PDF come «Vista in diretta». La creazione viene registrata nel log. Nell'app il pulsante apre una pagina nel browser dell'app, dove il PDF viene creato e condiviso. La funzione può essere disattivata per tipo d'intervento.

## Vista pubblica {#oeffentlich}

La scheda **Vista pubblica (senza login)** crea un link con cui altri possono guardare senza account, per esempio la polizia o un'organizzazione partner. Vedono mappa, PLS, area di ricerca, soccorritori, marcatori e vittime, su richiesta anche il registro.

- **Anonima** (predefinito): al posto dei nomi il ruolo speciale, le vittime come «Vittima N» senza descrizione.
- **Disattiva** rende il link subito non valido; alla prossima attivazione ce n'è uno nuovo.
- Dopo la fine dell'intervento il link mostra solo «terminato».

## Sbarramenti fluviali {#flusssperren}

I luoghi fissi con la proprietà «limita l'area di ricerca» (per esempio una traversa o una trappola per detriti) terminano l'area di ricerca. Nella scheda **Sbarramenti fluviali** li disattivi per questo intervento del tutto o singolarmente, per esempio quando una traversa è aperta. I luoghi con un avvertimento (pericolo di morte, rullo) sono evidenziati nell'area di ricerca.

## Elicotteri {#helikopter}

Se la visualizzazione è configurata, la mappa mostra elicotteri e altri aeromobili da dati ADS-B aperti: rosso = elicotteri di soccorso (per esempio Rega), giallo = altri elicotteri. Nella scheda **Elicotteri** attivi e disattivi la visualizzazione per l'intervento. Gli elicotteri che volano bassi nelle valli spesso mancano, perché nessun ricevitore li vede.

## Radio per esterni {#funk-extern}

Con la scheda **Radio per esterni (link)** crei un link con cui una persona esterna senza account ascolta un canale radio e, se permesso, parla. In **Radio & conferenza** scegli i canali dell'intervento.

## Terminare l'intervento {#beenden}

**Termina intervento** nella scheda «Direzione» chiude l'intervento per tutti. I valori delle stazioni al PLS finiscono nel registro, una registrazione in corso termina e, se configurato, i partecipanti ricevono una richiesta di [feedback sull'intervento](#auswertung/feedback).
