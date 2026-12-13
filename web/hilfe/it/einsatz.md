# In intervento

## Il menu {#menu}

Il menu ☰ mostra in alto l'intervento: messaggio, ora dell'allarme, livello d'allarme, PLS, velocità della corrente e se l'intervento viene registrato o è visibile pubblicamente. Sotto ci sono le schede:

| Scheda | Contenuto |
|---|---|
| Intervento | Partecipazione, Il mio intervento, velocità della corrente, livello & portata, strumenti, assistente AI |
| Direzione | solo per la direzione dell'intervento, vedi [Direzione dell'intervento](#leitung) |
| Esercitazione | solo per la direzione dell'esercitazione, vedi [Esercitazioni](#planung/freigabe) |
| Registro | Registro dell'intervento in diretta |
| Info | i tuoi diritti in questo intervento, persona, server, versione |

![Scheda «Intervento»](img/menu-einsatz.jpg)
![Scheda «Info» con i propri diritti](img/menu-info.jpg)

All'apertura il menu è sempre su «Intervento» (per la direzione dell'esercitazione su «Esercitazione»).

## Soccorritori {#einsatzkraefte}

Il pulsante della mappa **Soccorritori** apre l'elenco di tutti i partecipanti, raggruppati per ruolo speciale, seguiti dai soccorritori esterni e dai veicoli. Per ogni persona vedi opzione d'intervento, età della posizione e coordinate.

![Elenco dei soccorritori](img/einsatzkraefte.jpg)

- **Centra** sposta la mappa sulla persona, **Segui** la tiene nell'immagine.
- **ℹ Info** mostra immagine del profilo, ruolo speciale, opzione d'intervento e gruppi d'intervento. La stessa finestra si apre toccando un soccorritore sulla mappa.
- 🧭 passa la posizione alla tua [app di navigazione](#einsatz/navigation).
- I gruppi si aprono e chiudono; il dispositivo se lo ricorda.

Qui la direzione dell'intervento può modificare i ruoli speciali, rimuovere persone dall'intervento e registrare [soccorritori esterni](#leitung/externe).

## Messaggi {#nachrichten}

Il pulsante della mappa **Messaggi** apre la cronologia. Tutti coloro che hanno accettato l'intervento vedono tutti i messaggi. I destinatari stabiliscono solo chi viene notificato; i messaggi indirizzati a te sono contrassegnati. Il numero rosso sul pulsante indica i non letti.

![Messaggi](img/nachrichten.jpg)

1. Inserisci il testo.
2. Facoltativamente scegli i destinatari (raggruppati per ruolo speciale). Senza selezione vengono notificati tutti.
3. Facoltativamente **Come marcatore sulla mappa**: alla tua posizione o in un punto che poi tocchi sulla mappa.
4. **Invia**.

I messaggi salvano la tua posizione, se la condividi. I marcatori dei messaggi compaiono come categoria propria sulla mappa; può rimuoverli chi li ha inviati o la direzione dell'intervento. Chi può inviare lo stabilisce l'amministrazione per ogni ruolo speciale.

## Vittime {#rettlinge}

Il pulsante della mappa **Vittime** mostra le persone cercate in tre gruppi: **Dispersa** (senza posizione), **Posizione nota** e **Salvata**. Il numero rosso conta quelle non ancora salvate.

![Vittime](img/rettlinge.jpg)

- **+ Registra vittima**: nome e descrizione. Senza nome si chiama «Vittima sconosciuta».
- **📍 Luogo di ritrovamento**: alla tua posizione o scelto sulla mappa. Vale l'ultimo luogo segnalato.
- **Salvata** o **Annulla**.
- **Area di ricerca** (per le disperse): inquadratura sulla sua sottoarea.
- **⋯** apre altri pulsanti: reimposta il luogo di ritrovamento, **Imposta PLS** (PLS proprio per questa vittima), modifica e, per la direzione dell'intervento, rimuovi.

Registrare, segnalare il luogo di ritrovamento e segnalare «salvata» possono tutti coloro che hanno accettato l'intervento.

## Marcatori {#markierungen}

Il pulsante della mappa **Marcatori** mostra tre gruppi:

- **Point last seen (PLS)**: il PLS dell'intervento e i PLS delle vittime. I PLS sbiaditi non contano più per l'area di ricerca (vittima trovata).
- **Situazione**: marcatori, aree e linee della direzione dell'intervento.
- **Luoghi fissi**: luoghi dell'organizzazione come punti di varo o magazzini; con un'area di ricerca suddivisi in «Nell'area d'intervento» e «Fuori».

![Marcatori](img/markierungen.jpg)

Con le spunte nascondi singole voci o interi gruppi sulla mappa; **Mostra** sposta lì la mappa. Nuovi marcatori, aree e linee li imposta la direzione dell'intervento (vedi [Disegnare la situazione](#leitung/lage)).

### Codici presso luoghi fissi {#codes}

Se un luogo fisso ha codici (per esempio per la cassetta portachiavi, il cancello o l'impianto d'allarme), nel popup del luogo (nell'app: la scheda info) compare la sezione **🔑 Codici (la consultazione viene registrata)**. Compare solo se il tuo account ha il diritto «Consultare i codici dei luoghi fissi». Toccando, il codice viene mostrato in grande; **Copia** lo porta negli appunti. La finestra si chiude da sola dopo 60 secondi. Ogni consultazione è registrata con il tuo nome, l'ora e l'intervento. Non trasmettere mai i codici: l'amministrazione dell'organizzazione può vedere le consultazioni.

## Velocità della corrente {#fliessgeschwindigkeit}

Nella scheda «Intervento» tutti i partecipanti impostano la **velocità della corrente** in m/s. Da essa l'app calcola la lunghezza dell'area di ricerca. Le stazioni di misura al PLS (vedi sotto) aiutano nella stima.

## Tempo in acqua {#wasserzeit}

Il **tempo in acqua** sorveglia quanto a lungo una persona resta in acqua (soccorritori a nuoto, equipaggio di battello in acqua), come la sorveglianza dei portatori di apparecchi respiratori. Così nessuno resta troppo a lungo nell'acqua fredda senza che se ne accorga qualcuno.

1. Nella scheda «Intervento», carta **Tempo in acqua**, verifica la tua **protezione termica** (nessuna, muta in neoprene, muta stagna). È preselezionata la tua impostazione predefinita del profilo (carta «Tempo in acqua»), altrimenti l'ultima usata, altrimenti quella dell'organizzazione. Puoi modificarla in qualsiasi momento, anche a terra.
2. Tocca **🌊 Vado in acqua**. Il tempo scorre ed è indicato in alto sulla carta con il pulsante **A terra**.
3. Di nuovo a terra: tocca **Ritorno a terra**.

Il **valore indicativo** dipende dalla protezione termica e dalla temperatura dell'acqua. La temperatura proviene dalla stazione di misura dell'UFAM più vicina; la direzione dell'intervento può impostarla a mano. Senza temperatura vale il valore indicativo del livello più freddo.

Il tempo è indicato presso la persona nella finestra «Soccorritori», nelle info persona e come etichetta sotto il suo marcatore sulla carta: **blu** in corso, **giallo** dal preavviso (predefinito 75 %), **rosso** dal valore indicativo. Al preavviso e al raggiungimento del valore indicativo tu e la direzione dell'intervento ricevete una notifica; entrambi figurano nel registro dell'intervento.

> A seconda delle impostazioni, l'app riconosce anche da sola la permanenza in acqua: se la tua posizione è per un po' molto vicina all'asse del corso d'acqua (non in un veicolo e non in movimento veloce), il tempo in acqua inizia e ricevi un avviso. Se non è corretto, tocca **Ritorno a terra**. Serve la rete idrografica (funzione «Area di ricerca»).

La direzione dell'intervento avvia e termina il tempo in acqua anche per altri (pulsanti **🌊 In acqua** e **A terra** nella finestra «Soccorritori» e nelle info persona) e imposta la temperatura dell'acqua nella carta «Tempo in acqua». Lì, sotto **Protezione termica dei soccorritori**, imposta anche la protezione termica di ogni persona prima che entri in acqua; se il tempo in acqua è già in corso, il nuovo valore indicativo vale subito.

> Se vicino al PLS o ai soccorritori non c'è una stazione UFAM con temperatura dell'acqua, la temperatura risulta «sconosciuta». L'app cerca di nuovo ogni minuto, appena vengono trasmesse posizioni.

## Distanza fluviale {#flussdistanz}

Lo strumento **Distanza fluviale** misura la distanza tra due punti lungo il corso d'acqua. Lo trovi come pulsante della mappa e nel menu sotto «Strumenti», anche senza intervento.

1. Tocca il pulsante della mappa **Distanza fluviale**.
2. Tocca il punto di partenza A sulla mappa.
3. Tocca il punto d'arrivo B.

L'app porta entrambi i punti sul corso d'acqua più vicino e mostra la distanza lungo il corso d'acqua e in linea d'aria, la direzione della corrente, il tempo di deriva con la velocità della corrente dell'intervento (senza intervento la inserisci tu) e la durata per alcune velocità di confronto. Se il percorso passa una traversa o un altro pericolo, viene indicato anche questo. Al massimo 50 km in linea d'aria.

## Navigazione {#navigation}

Il pulsante 🧭 di soccorritori, vittime, PLS, marcatori, luoghi fissi e stazioni di misura passa la destinazione alla tua app di navigazione (Google Maps, Mappe di Apple, Waze o un'altra app). Quale app, lo scegli nel [profilo](#profil/anzeige). Se un luogo fisso ha più punti di navigazione (per esempio accessi), ne scegli uno.

I marcatori senza popup (soccorritori, PLS) chiedono brevemente conferma quando li tocchi, perché l'app di navigazione non si apra per sbaglio.

## Stazioni di misura {#messstationen}

Il pulsante della mappa **Stazioni di misura** mostra livello, portata e temperatura dell'acqua delle stazioni di misura dell'UFAM:

- **Al PLS**: le stazioni più vicine, con i valori all'inizio dell'intervento e quelli attuali.
- **Le mie stazioni di misura**: la tua selezione, anche senza intervento (nel [profilo](#profil/messstationen)).

![Stazioni di misura](img/messstationen.jpg)

**Avviso in caso di aumento del livello o della portata:** Durante l'intervento l'app sorveglia le stazioni al PLS e fino a due stazioni a monte. Se la portata (il livello per le stazioni senza portata) aumenta fortemente in breve tempo o l'UFAM segnala un grado di pericolo superiore, compare un avviso:

- L'**intestazione del menu** mostra un chip blu 🌊 con l'ultimo avviso (e «+n» per gli altri).
- In alto nella scheda **Livello & portata** e nella finestra **Stazioni di misura** compaiono gli avvisi dell'ultima ora, i **deflussi discontinui** nei dintorni e le stazioni sorvegliate.
- L'avviso compare nel log dell'intervento e come indicazione; i partecipanti attivi ricevono inoltre un push di livello alto (critico se il tipo d'intervento segnala i messaggi come critici; nessuno al livello «Nessuno»).
- Un ulteriore avviso per la stessa stazione segue solo quando il valore aumenta ancora della soglia.

I **deflussi discontinui** sono centrali che possono immettere l'acqua improvvisamente. Se uno si trova nel raggio del PLS, è indicato nel log dell'intervento e in ogni avviso e porta il segno 🌊 sulla mappa. L'app qui non dà alcuna raccomandazione sulla velocità della corrente; la situazione la valuta la direzione dell'intervento.

I marcatori sulla mappa sono colorati secondo il grado di pericolo. I valori all'inizio e alla fine di un intervento si trovano nel registro dell'intervento.

## Radio {#funk}

Se la radio è configurata, il pulsante della mappa **Radio** apre due schede:

- **Conferenza in diretta**: radio vocale in tempo reale in un canale. **Partecipa** ed **Esci** ci sono anche direttamente sulla mappa in basso a sinistra. Con il tasto in diretta parli finché lo tieni premuto; «Microfono aperto» lascia aperto il microfono.
- **Annunci**: messaggi vocali. Tieni premuto il tasto, parla, rilascia. Gli altri sentono l'annuncio subito o più tardi; compare con ▶ nel registro e, se configurato, anche come testo.

Quali canali senti e dove puoi parlare dipende dal tuo ruolo speciale e dalla direzione dell'intervento. La direzione dell'intervento può silenziare le persone. Nel profilo imposti se gli annunci vengono riprodotti automaticamente («Ascolto»).

## Veicoli {#fahrzeuge}

I veicoli con un beacon Bluetooth compaiono sulla mappa non appena l'app nativa di un partecipante li vede. L'elenco si trova nella finestra «Soccorritori» sotto «Veicoli»: chi è a bordo, cosa è caricato (barca sul rimorchio) e dove è stato visto l'ultima volta. Caricare e scaricare si fa dal popup del veicolo. Un veicolo non pronto all'impiego (⛔) o con un difetto rilevante per l'intervento (⚠) è contrassegnato nel simbolo, nella lista e nel popup.

## Liste di controllo {#checklisten}

Se la funzione è attivata, la scheda **Intervento** mostra la scheda **Liste di controllo**: le liste per te (tutti i soccorritori, il tuo ruolo speciale) e per il tuo veicolo. Le liste dei veicoli sono comuni a tutto l'equipaggio; **Altro veicolo** apre la lista di un altro veicolo del tipo corrispondente.

Ogni modifica viene salvata subito: spuntare una casella, inserire un numero o un testo. Con ⚠ segnali un **difetto** con una descrizione per un punto; «rilevante per l'intervento» lo mostra a tutti durante l'intervento presso il veicolo. Puoi ritirare le tue segnalazioni finché la lista è aperta. **Fatto** chiude la lista (con richiesta di conferma se ci sono punti aperti), **Riapri** la rende di nuovo modificabile. Le liste «dopo la fine dell'intervento» si compilano poi sotto [I miei interventi](#auswertung/checklisten).

## Chiamata d'emergenza (SOS) {#sos}

Se ti trovi tu stesso in pericolo, tieni premuto il pulsante rosso **SOS** in alto a sinistra sulla mappa per **2 secondi**. Segue un breve conto alla rovescia: **Annulla** ferma una chiamata involontaria, **Invia subito** la invia senza attendere. Il pulsante appare solo mentre partecipi all'intervento.

A seconda dell'impostazione dell'organizzazione, la chiamata d'emergenza allerta la direzione d'intervento e i soccorritori vicini a te con un allarme **critico**, con il tuo nome e la tua posizione. Vedono uno schermo intero con la distanza, 🧭 e **Conferma**, una barra rossa in alto e un indicatore lampeggiante nella tua posizione; la mappa si sposta su di te. Se sei in una conferenza dal vivo, vi risuona un segnale acustico.

Appena qualcuno conferma, la tua barra mostra «visto da …». Passato il pericolo, tocca **FINE** (o **Termina** nella barra); può terminarla anche la direzione d'intervento. Chiamata, conferma e fine figurano nel log e nel replay.

> ! La chiamata d'emergenza non sostituisce una chiamata al 112/144/117 se serve aiuto esterno.

## Uomo a terra: «Tutto bene?» {#totmann}

Se la funzione uomo a terra è attivata per il tipo d'intervento, l'app sorveglia i soccorritori scelti dall'organizzazione (determinati ruoli od opzioni d'ingaggio con condivisione della posizione, oppure chi si trova in acqua). Se per alcuni minuti ti muovi appena (predefinito: 5 minuti, meno di 20 m), compare a schermo intero **«Tutto bene?»** con conto alla rovescia e segnale acustico. Tocca **OK – tutto a posto** appena puoi rispondere; anche un movimento rilevato chiude la richiesta. L'app nativa usa inoltre il sensore di movimento del tuo dispositivo.

Se non rispondi (predefinito: 60 secondi), la direzione d'intervento riceve un avviso con la tua ultima posizione. Se non segue alcuna reazione (altri 60 secondi), l'app attiva automaticamente una [chiamata d'emergenza](#sos).

**Direzione d'intervento:** l'avviso compare come barra arancione con il nome e come anello arancione nell'ultima posizione sulla mappa. **Mostra** porta la mappa sulla persona, **Naviga** avvia il percorso. Raggiunta la persona (p. es. via radio o telefono), tocca **Contatto stabilito**; l'avviso termina. Se un dispositivo non trasmette più la posizione per un certo tempo (predefinito: 5 minuti), la direzione d'intervento riceve solo l'avviso più lieve **«Nessun contatto»**, senza richiesta né chiamata d'emergenza, perché di solito si tratta solo di una zona senza copertura.

Gli avvisi terminano anche quando la persona si disiscrive o viene rimossa e quando l'intervento finisce. Sono registrati nel giornale d'intervento.

## Documenti {#dokumente}

Il pulsante della mappa **📚 Documenti** apre la documentazione della tua organizzazione, anche senza intervento. In cima c'è la ricerca: trova titoli, descrizioni, parole chiave, il testo delle pagine e il testo dei PDF, con il numero di pagina. Sotto ci sono le sezioni che l'amministrazione ha configurato, per esempio conferme di lettura aperte, ★ preferiti, documenti nei luoghi dell'area d'intervento, documenti per questo tipo d'intervento e le cartelle. Se è permesso, disponi le sezioni per te con **Disponi le sezioni**.

Ogni riga mostra a sinistra il tipo (PDF, TESTO, LINK …), accanto titolo, tipo, dimensione e data, e chip come «⬇ offline» o il luogo (📍). A destra ci sono **Apri** e la stella dei preferiti. Per i risultati della ricerca compare invece la cartella e sotto il passaggio trovato, per esempio «p. 3: «… rullo …»» o «Parola chiave: rullo»; le parole cercate sono evidenziate.

- **Visualizza**: l'app mostra direttamente pagine, immagini e PDF; gli altri file li scarichi o li apri in un'app adatta. I link si aprono nel browser.
- **★** (o ☆) fissa una voce. I preferiti e le voci scelte dalla redazione vengono salvati anche **offline** sul dispositivo.
- **Conferma di lettura**: se l'organizzazione richiede che tu legga un documento, compare con una scadenza nel menu (scheda «📚 Documentazione») e con un contatore sul pulsante della mappa. In fondo o in cima al documento confermi con **Letto e compreso**.
- **Proponi**: se manca qualcosa o qualcosa è sbagliato, invii una proposta alla redazione, su una voce o in una cartella. Nel browser puoi anche allegare un file.
- **Luoghi fissi**: se un documento è associato a un luogo (p. es. il piano d'intervento di una traversa), compare nel popup del luogo (nell'app nella scheda informativa) sotto «Documenti per questo luogo»: per ogni documento il tipo (PDF, TESTO …), il titolo, «offline» se è salvato sul dispositivo, e la data. Toccandolo si apre.

Nella scheda «Direzione», sotto **Documenti per esterni**, la direzione dell'intervento può condividere singoli documenti con esterni senza app: sulla pagina ospite della radio o con un link proprio. La condivisione termina con l'intervento.

## Registro dell'intervento {#log}

La scheda **Registro** mostra lo svolgimento dell'intervento: arrivi, ruoli speciali, tragitti («va da A a B»), messaggi per esteso, marcatori, vittime, misure e altro. La **Modalità grande** mostra il registro a schermo intero, per esempio su uno schermo nel posto di comando.

![Scheda «Registro»](img/menu-log.jpg)

## Assistente AI {#ai}

Se la tua organizzazione ha configurato l'assistente AI, nella scheda «Intervento» trovi **✨ Riepilogo della situazione** e **✨ Fai una domanda**. L'assistente fa solo proposte; non viene ripreso nulla automaticamente. Se lavora su richiesta o in accompagnamento, lo imposti nel [profilo](#profil/ai).

## Strumenti {#werkzeuge}

Sotto «Strumenti» nel menu trovi la [distanza fluviale](#einsatz/flussdistanz) e, secondo i tuoi diritti, altri ausili. Funzionano anche senza un intervento in corso.
