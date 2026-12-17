# ChiMangia — sito, pannello dei contenuti e piattaforma di prenotazione

Un solo progetto con due parti:

- **il sito pubblico** di ChiMangia (prenotazione pasti per ristoranti, trattorie e mense), con un pannello da cui si modificano tutti i contenuti senza toccare il codice;
- **la piattaforma**: i locali si registrano, i loro clienti prenotano notti e pasti dal telefono, la cucina trova i conteggi pronti, il fornitore gestisce clienti, funzioni, manutenzione e backup.

- PHP 8.1+ senza framework, MySQL/MariaDB (PDO, query preparate, utf8mb4).
- Nessuna dipendenza esterna: font in locale, nessun Google Fonts, nessun cookie sul sito pubblico (quindi nessun banner).
- Funziona su hosting condiviso (cPanel, Hostinger hPanel) anche in una sottocartella.

---

## 1. Installazione su hosting condiviso

### Requisiti
- PHP 8.1 o successivo con le estensioni `pdo_mysql`, `mbstring`, `openssl`, `fileinfo` (e `gd` con WebP per il ridimensionamento delle immagini, consigliata).
- Un database MySQL o MariaDB.
- Apache o LiteSpeed con `.htaccess` attivo (è così su cPanel e Hostinger).

### Passo 1 — Crea il database
**cPanel:** *Database MySQL* → crea un database, poi un utente con password, poi *Aggiungi utente al database* con **tutti i privilegi**.
**Hostinger (hPanel):** *Database* → *Gestione MySQL* → crea database e utente insieme.

Annota nome del database, utente e password (su questi pannelli hanno un prefisso, es. `u123456789_chimangia`). Il server è quasi sempre `localhost`.

### Passo 2 — Carica i file
1. Apri il *File Manager* (o collegati via FTP) e vai in `public_html` (oppure nella sottocartella dove vuoi il sito).
2. Carica lo zip e usa **Estrai**: i file sono alla radice dello zip, quindi finiscono direttamente nella cartella giusta.
3. Cancella lo zip dal server.
4. Controlla che la versione PHP sia 8.1 o superiore (cPanel: *Seleziona versione PHP*; Hostinger: *Avanzate → Configurazione PHP*).
5. Attiva il certificato SSL (HTTPS) prima di installare.

### Passo 3 — Procedura guidata
1. Apri `https://tuodominio.it/install/`.
2. Controlla che i requisiti siano tutti verdi.
3. Compila:
   - **Database:** server (`localhost`), porta (`3306`), nome, utente, password, prefisso tabelle (lascia `cm_`).
   - **Indirizzo del sito:** completo, con `https://` e senza barra finale.
   - **Cartella dati privata:** lascia quella proposta. Se possibile è fuori da `public_html` e ospita cache HTML e log.
   - **Primo amministratore:** nome, email, password (almeno 10 caratteri, lettere e numeri).
4. Premi **Installa**. La procedura crea le tabelle, carica i contenuti iniziali, scrive `config.php` e si blocca da sola.
5. **Cancella la cartella `install/`** dal server.

Il pannello è su `https://tuodominio.it/admin/`.

---

## 2. Il pannello del sito in breve

| Voce | Cosa si fa |
| --- | --- |
| **Cruscotto** | Richieste nuove, ultime 5 richieste, data dell'ultima pubblicazione, bozze in sospeso con *Pubblica tutto*. |
| **Fotografie** | In *Apertura* scegli la disposizione (slider a tutta larghezza oppure foto a lato del testo) e fino a 6 fotografie: con più di una l'apertura diventa uno slider (con pausa e puntini). In *Il problema* e *Una giornata* scegli tra le fotografie e le illustrazioni del progetto, oppure un'immagine caricata da *Media*. In *Per chi è* ogni scheda ha una fotografia che compare sotto un velo blu al passaggio del mouse (sul telefono le schede restano gialle). |
| **Aspetto** | Colori in proporzione 60 / 30 / 10: bianco e crema, blu notte, zafferano. *Il problema* e *Contatti* hanno una fotografia di sfondo a tutta larghezza (si sceglie nelle rispettive pagine; senza foto il fondo è blu). In *Come funziona* una dimostrazione animata mostra il telefono del cliente e la scheda della cucina: i testi sono in *Apertura*. Le animazioni si spengono da sole per chi ha chiesto "meno movimento" al proprio dispositivo. |
| **Titoli** | Il testo tra `*asterischi*` esce in corsivo, es. `Come *funziona*`. |
| **Contenuti** | Una pagina per ogni sezione: testi, pulsanti (testo e destinazione), Mostra/Nascondi. Le schede si aggiungono, eliminano e riordinano trascinando la maniglia ⠿ o con le frecce. Le icone si scelgono dalla libreria del progetto. |
| **Prezzi** | Pacchetti (mensile, annuale e attivazione, pieni e di lancio), offerta di lancio (attiva, percentuale, data di fine), pulsante *Calcola prezzi di lancio*, modulo Hotel, testi di esempio, prova gratuita e nota IVA. Con l'offerta spenta o scaduta il sito mostra solo i prezzi pieni. |
| **Domande frequenti** | Aggiunta, modifica, riordino, Mostra/Nascondi per ogni domanda. |
| **Dati aziendali** | Ragione sociale, indirizzo, P. IVA, email, telefono, social. |
| **SEO** | Title, description, immagine di condivisione, dati strutturati. `sitemap.xml` e `robots.txt` si rigenerano da soli. |
| **Privacy / Cookie** | Testi delle pagine `/privacy/` e `/cookie/`. |
| **Richieste** | Ricerca, filtri per stato e data, scheda con note interne e cronologia, esportazione CSV per Excel, eliminazione. |
| **Media** | Caricamento JPG/PNG/WebP fino a 5 MB (ridimensionate a 1600 px, con versione WebP). Il testo alternativo è obbligatorio. |
| **Storico** | Ogni pubblicazione salva una versione completa. *Confronta* mostra le differenze; *Ripristina* crea una bozza (non cambia subito il sito). |
| **Registro azioni** | Accessi, pubblicazioni, modifiche a prezzi, utenti e impostazioni. |
| **Utenti / Impostazioni / Backup** | Solo Amministratore. |

### Bozza, anteprima, pubblicazione
- **Salva bozza:** le modifiche restano nel pannello, il sito non cambia.
- **Anteprima:** salva la bozza e la apre in una nuova scheda.
- **Pubblica:** la modifica va online. Viene salvata una versione nello storico e rigenerata la copia HTML del sito.

Il pubblico riceve sempre la copia HTML in cache, quindi a ogni visita il database non viene interrogato. Chi non ha accesso al pannello può vedere la bozza con il **link riservato** che trovi in *Impostazioni*.

Nei testi brevi si possono usare due segnaposto:
- `{sconto}`: la percentuale dell'offerta di lancio, es. "30%";
- `{prezzo_da}`: il canone mensile più basso, es. "29 €".

### Ruoli della console
Dalla 5.3 il pannello del sito e il super admin sono una console sola, con un solo menu e tre ruoli.
- **Fornitore:** tutto. È l'unico che vede i clienti della piattaforma, i loro dati, il sistema e i backup del database.
- **Amministratore del sito:** contenuti, redattori, conservazione delle richieste e manutenzione del sito, backup dei contenuti e registro delle azioni sul sito. Non entra nei locali e non cambia il server di posta né i destinatari delle notifiche: da lì passano i collegamenti per reimpostare le password di tutti, fornitore compreso.
- **Redattore:** contenuti, prezzi, domande frequenti, richieste, immagini e storico.

Con l'aggiornamento alla 5.3 chi era «Amministratore» diventa Fornitore (prima quel ruolo apriva già il super admin: non perde nulla). Se vuoi dare a qualcuno solo il sito, portalo ad «Amministratore del sito» da *Utenti*. Deve restare sempre almeno un Fornitore attivo.

---

## 3. La piattaforma

Tre aree, ognuna con il suo accesso e la sua sessione.

| Area | Indirizzo | Chi la usa |
| --- | --- | --- |
| **Registrazione del locale** | `/registrati/` | Il titolare: crea il locale e parte la prova gratuita. |
| **Pannello del locale** | `/accedi/` → `/gestione/` | Titolare, reception, cucina (con l'email). |
| **Area ospiti** | `/ospiti/?l=codice-del-locale` | I clienti del locale, dal telefono. Per registrarsi serve il collegamento (o il codice) del locale; per entrare basta cellulare e password, anche da `/accedi/` o da `/ospiti/` senza codice. |
| **Console del fornitore** | `/superadmin/` e `/admin/` (stesso accesso, stesso menu) | Il fornitore: clienti, sito e sistema. Le pagine dei clienti chiedono il ruolo Fornitore. |

Sul sito, *Accedi* e *Prova gratis* nell'intestazione portano a queste pagine; i testi e le destinazioni si cambiano in *Intestazione*.

### Come funziona, in ordine
1. **Il titolare si registra** su `/registrati/`. Il modulo è protetto da un CAPTCHA fatto in casa (cinque cifre disegnate, nessun servizio esterno, nessun cookie), da un campo esca, da un tempo minimo e da un limite per connessione. Nasce il locale, in prova per 7 giorni.
2. **Condivide il collegamento** dell'area ospiti (lo trova nel cruscotto, con il pulsante per WhatsApp).
3. **Gli ospiti si registrano** con cellulare e password (anche qui CAPTCHA), indicano società, diete e intolleranze, e segnano notti, pranzi e cene. Finché la reception non li conferma, non contano in cucina.
4. **Il locale pubblica il menù** del pasto: piatti a scelta (con formule a prezzo fisso o prezzo per piatto) oppure una foto. Chi ha prenotato viene avvisato nell'area ospiti e, se attivo, per email.
5. **L'ospite risponde** entro l'orario limite (lo stesso giorno, il giorno prima o due giorni prima, a scelta del locale): sceglie i piatti, chiede una variante o disdice. Prima dell'orario limite chi non ha ancora scelto riceve un promemoria. All'orario limite il menù si chiude da solo e chi non ha risposto viene disdetto (si può spegnere). I pasti segnati dalla reception per conto dell'ospite non vengono disdetti: all'orario limite passano tra i confermati.
6. **Dopo l'orario** l'ospite non cambia più da solo: disdette e aggiunte diventano *Richieste* che lo staff approva o rifiuta.
7. **La cucina** vede i totali per piatto e i presenti divisi per società, con diete, note e varianti; il foglio si stampa.
8. **A fine mese** il riepilogo per società dà pasti, notti e importi, esportabile per Excel. Ogni pasto e ogni notte restano alla società che l'ospite aveva quel giorno.

### Pannello del locale (`/gestione/`)
| Voce | Cosa si fa | Permesso |
| --- | --- | --- |
| **Oggi** | Numeri del giorno, registrazioni e richieste in attesa, collegamento per gli ospiti, messaggio WhatsApp pronto per chi non ha risposto. Si aggiorna da sola ogni due minuti. | tutti |
| **Cucina** | Piatti da preparare con, sotto ogni piatto, le note di chi l'ha scelto (diete, esigenze scritte dall'ospite, nota della reception, variante); presenti per pranzo e cena; coperti senza registrazione (visitatori, esterni); posti rimasti o superati; foto rapida del menù; varianti da approvare. Si aggiorna da sola ogni minuto. | presenti |
| **Registrazioni** | Conferma dei nuovi ospiti, anche tutti insieme; camera; doppioni di società da unire. | conferma |
| **Richieste** | Disdette e aggiunte dopo l'orario, varianti, notti: approva o rifiuta con nota interna. | richieste |
| **Ospiti** | Elenco a pagine, ricerca, scheda, pasti e notti inseriti per conto dell'ospite, scelta dei piatti al suo posto, correzione dei pasti del mese, nuova password, esportazione CSV completa. | conferma |
| **Prenota in blocco** (da *Ospiti*) | Pranzi e cene per più ospiti insieme, per un periodo e per i giorni della settimana scelti; oppure toglierli. | conferma |
| **Importa ospiti** (da *Ospiti*) | Da un file CSV salvato da Excel: anteprima con le righe saltate e il motivo, poi gli ospiti nascono già confermati con una password provvisoria da consegnare. | conferma |
| **Società** | Nota per la cucina, contatto, unione dei doppioni. | società |
| **Camere** | Occupazione della settimana, notti da assegnare, elenco camere (modulo Hotel). Una camera piena non viene assegnata. | camere |
| **Menù e pasti** | Composizione del menù con allergeni e suggerimenti dei piatti già usati, orario limite, bozza, pubblicazione, copia da un menù qualsiasi. *La settimana*: i quattordici pasti in una griglia, un menù copiato su più giorni, tutte le bozze pubblicate insieme. | menù |
| **Prospetti e stampe** | Foglio cucina e camere della settimana, pronti per la stampa o il PDF. | stampe |
| **Riepilogo mensile** | Pasti, notti e importi per società, compresi i coperti senza registrazione; CSV per Excel. | prezzi |
| **Impostazioni** | Dati del locale, pasti serviti, orari limite (anche del giorno prima), posti massimi, chiusure straordinarie per data, promemoria, giorni di chiusura, prezzi e formule, piatti per categoria, diete, messaggi. | impostazioni |
| **Registro attività** | Chi ha fatto cosa nel locale, a pagine, con ricerca. | staff |
| **Staff e permessi** | Accessi di reception e cucina, ruoli, collegamento per la password. Il titolare regola da qui cosa può fare ogni ruolo. | staff |
| **Abbonamento** | Stato della prova o del piano, scadenza, clienti del mese, richiesta di attivazione o di rinnovo (resta salvata e se ne vede lo stato). | titolare |

Nel *Profilo* ognuno dello staff può chiedere un'email quando arrivano registrazioni o richieste nuove: al massimo una ogni 15 minuti, con tutto insieme, e solo per ciò che il suo ruolo può gestire.

#### Strumenti della 5.4
- **Orario limite del giorno prima:** per ogni pasto si sceglie l'ora e il giorno (stesso giorno, giorno prima, due giorni prima). Ospiti e cucina leggono la regola per intero, per esempio «entro le 18:00 del giorno prima».
- **Posti massimi:** per pranzo e cena. Quando sono finiti l'ospite vede «esaurito» e non può prenotare; la reception può andare oltre, e la cucina vede di quanto.
- **Chiusure straordinarie:** ferie, festività, lavori, per date. I pasti già prenotati in quei giorni vengono disdetti e ogni ospite riceve un solo avviso, con la nota del locale. Togliere la chiusura riapre le prenotazioni; i pasti disdetti non tornano da soli.
- **Coperti senza registrazione:** visitatori ed esterni si aggiungono dalla Cucina con il numero, una descrizione, la società a cui addebitarli e l'importo. Contano in cucina, nel foglio stampato e nel riepilogo del mese (una riga a parte per società), non nel numero degli ospiti.
- **Correzione dei pasti passati:** dalla scheda dell'ospite, parte *Storico*, chi vede prezzi e riepiloghi aggiunge un pasto consumato senza prenotare o toglie quello di chi non è venuto, nel mese in corso e in quello prima. Ogni correzione resta nel registro.
- **Promemoria:** un'ora prima dell'orario limite (o mezz'ora, due, tre ore; si può spegnere) chi ha prenotato e non ha scelto riceve un avviso. Una volta sola per menù, e niente promemoria se il menù è uscito da poco.

#### Messaggio WhatsApp ai clienti (dalla 5.4.4)
Quando il menù è pubblicato, in *Menù e pasti* compare **Avvisa i clienti su WhatsApp**: un messaggio già pronto con il pasto, l'orario limite, i piatti e il **collegamento al menù di quel pasto**.
- **Apri WhatsApp Desktop** apre l'app di WhatsApp (sul computer o sul telefono) con il messaggio già scritto: scegli tu a chi mandarlo, un gruppo, una lista broadcast o le singole chat. **WhatsApp Web** fa lo stesso nel browser.
- **Copia il messaggio** lo mette negli appunti, per incollarlo dove vuoi.
- Il testo si può cambiare prima di mandarlo; parte da *Avviso menù su WhatsApp* nelle impostazioni, che ora ha anche `{piatti}` (se manca, i piatti vanno in fondo al messaggio).
- Il collegamento apre il menù: chi è già dentro lo vede subito, chi non lo è passa dall'accesso del locale (o dalla registrazione, se è nuovo) e poi ci arriva, sceglie i piatti e prenota. Anche il messaggio WhatsApp al singolo ospite, in *Oggi*, ora porta dritto al menù.
- Il riquadro c'è se il fornitore ha lasciato attiva la funzione *Messaggi WhatsApp pronti*. ChiMangia non manda niente da solo: il messaggio parte da WhatsApp, dal tuo numero.

#### Piatti per categoria e note in cucina (dalla 5.4.2)
- **Piatti per categoria** (*Impostazioni → Prezzi*, con *Prezzo per piatto* e con *Nessun prezzo*): oltre a *Da bere* e *Per finire* ci sono **Antipasti, Primi, Secondi e Contorni**, ognuna con il tasto *Aggiungi* per i piatti (nome, allergeni e, con il prezzo per piatto, il prezzo). Con *Aggiungi una categoria* se ne crea una del locale, che non rientra in quelle già pronte (Pizze, Panini, Insalatone, Piatti unici…); si rinomina e si toglie.
  - Ogni categoria diventa una portata del menù, nell'ordine dell'elenco: l'ospite ne sceglie un piatto (o nessuno) e, con il prezzo per piatto, il prezzo entra nel conto del pasto. In cucina, sul foglio stampato e nella settimana ogni categoria ha il suo nome.
  - **In ogni menù nuovo** (acceso di serie): i piatti della categoria entrano già quando componi un menù, come le bevande, e togli quelli che quel giorno mancano. Spento: i suoi piatti compaiono tra i suggerimenti mentre scrivi.
  - Con *Nessun prezzo* i campi del prezzo (anche di bevande e voci finali) non si vedono, ma i valori già scritti restano salvati per quando si torna al prezzo per piatto.
  - Una categoria tolta non sparisce dai menù che la usavano già. Con le *formule* le portate restano primo, secondo e contorno, perché le formule contano quelle.
- **Note degli ospiti in cucina:** nel riquadro *Piatti da preparare*, sotto ogni piatto, chi l'ha scelto con le sue diete, le esigenze scritte dall'ospite, la nota della reception e la variante. Chi non ha ancora scelto finisce in *Altre note*; se il menù non è ancora pubblicato le note compaiono in *Note per la cucina*. Carattere piccolo, vanno a capo anche sul telefono. Diete e note le vede chi ha il permesso *note* (come sul foglio stampato), le varianti tutti.

#### Area ospiti (`/ospiti/`)
Oltre a notti, pasti e menù, l'ospite ha lo **storico del mese** (pasti e notti, con il totale se il locale lo mostra: si spegne in *Impostazioni*), vede gli **allergeni** sotto ogni piatto e dal profilo può **cambiare cellulare** (con la password), **scaricare i suoi dati** (un file con dati, pasti, notti, richieste e avvisi) ed **eliminare l'account**. L'eliminazione cancella nome, contatti, diete e note e disdice i pasti da domani; i pasti già consumati restano al locale senza nome, perché vanno contati nel riepilogo. Senza connessione l'area ospiti mostra una pagina che lo dice, invece dell'errore del browser.

#### Regole che tengono giusti i numeri (dalla 5.2)
- **Chi conta:** in cucina, nel cruscotto e nel riepilogo contano tutti gli ospiti confermati dalla reception, anche se poi sospesi. Resta fuori solo chi aspetta ancora la conferma.
- **Sospendere un ospite** blocca l'accesso e disdice pasti e notti da domani in poi; quelli di oggi e lo storico restano. **Eliminarlo** cancella anche lo storico: la finestra di conferma dice quanti pasti spariscono dai riepiloghi.
- **Società:** l'ospite confermato non la cambia da solo. Quando la cambia la reception, vale da oggi in poi; i pasti passati restano alla società di prima. Una società con pasti nello storico non si elimina: si unisce a un'altra, e lo storico la segue.
- **Pasti senza piatti:** un pasto segnato dalla reception o un'aggiunta approvata non hanno piatti né importo. La cucina dice quanti coperti non sono nei totali per piatto, il riepilogo conta a parte i pasti senza importo, e dalla scheda dell'ospite (*Scegli i piatti*) la reception li completa, anche dopo l'orario limite o nei giorni passati.
- **Menù in foto:** ha un *Prezzo del pasto*, che diventa l'importo di ogni presenza confermata.
- **Menù già pubblicato:** una modifica non valida (nessun piatto, orario limite nel passato) viene rifiutata e il menù in linea resta com'era. Se un piatto cambia nome o prezzo, le scelte già fatte si aggiornano; se viene tolto, chi l'aveva scelto torna «prenotato» e riceve l'avviso di scegliere di nuovo. Riaprire un menù chiuso riporta a «prenotato» i pasti disdetti per mancata risposta.
- **Griglie dei pasti:** sia l'ospite sia la reception salvano solo le caselle che hanno cambiato; una pagina rimasta aperta non tocca il resto.
- **Varianti:** la variante chiesta o approvata resta quando l'ospite cambia i piatti; si toglie con la sua casella. *Disdico* chiede conferma.
- **Diete:** se il locale rinomina o toglie una voce, quella di chi l'aveva resta finché non viene tolta a mano.

Il menu è diviso in quattro gruppi: **Giornata** (Oggi, Cucina, Menù e pasti, Richieste), **Persone** (Registrazioni, Ospiti, Società, Camere), **Conti** (Riepilogo mensile, Prospetti e stampe) e **Il locale**. Chi ha solo i permessi della cucina parte dalla pagina Cucina e non vede «Oggi». Su telefono il numero delle registrazioni e delle richieste in attesa compare sulla scheda «Oggi», dove sono elencate. La scheda di un ospite è divisa in quattro parti (Pasti, Dati e accesso, Notti, Storico); l'elenco degli ospiti su telefono è una riga per persona; in cucina, oltre i 40 coperti, ogni società si apre con un tocco.

I ruoli sono **Amministrazione**, **Reception** e **Cucina**. Il titolare ha sempre tutti i permessi; per gli altri ruoli i permessi li regola il titolare da *Staff e permessi* (oppure il fornitore dalla scheda del cliente). Ogni controllo è fatto lato server. Se il locale è sospeso o la prova è finita, il titolare arriva alla pagina dell'abbonamento; gli altri leggono che il servizio è sospeso e che devono avvisare il titolare.

### Console del fornitore (`/superadmin/` e `/admin/`)
Un solo menu: **Piattaforma** (Clienti, Funzioni e permessi), **Sito** (cruscotto, richieste, i contenuti in un gruppo che si apre, immagini, storico), **Sistema** (Sistema, Backup, Registro, Email e impostazioni, Utenti).
- **Clienti:** elenco dei locali con stato, piano, scadenza della prova o del piano e clienti del mese; in alto i numeri di attivi, in prova, richieste di attivazione e piani da rinnovare, che portano all'elenco filtrato; esportazione in CSV (il locale demo resta fuori); nuovo cliente. La ricerca trova anche le persone, in tutti i locali: email o nome di chi lavora in un locale, nome o cellulare di un ospite.
- **Scheda del cliente**, in cinque parti: *Dati e stato* (dati, note interne, *Pagato fino al*, attivazione, rinnovo, sospensione, proroga della prova, utilizzo), *Funzioni e permessi*, *Staff* (cambio dell'email di accesso, passaggio della titolarità, collegamento per la password), *Attività* (ultimi eventi ed email del locale, con l'esito di ogni invio), *Dati e privacy* (esportazione ed eliminazione).
- **Abbonamenti:** la richiesta del titolare (piano, pagamento, messaggio) resta nella scheda finché non la gestisci: *Attiva con questo piano* imposta piano e pagamento chiesti e la scadenza (un mese o un anno), *Rinnova* sposta la scadenza in avanti; in entrambi i casi il titolare riceve un'email. Il titolare riceve un promemoria dieci giorni e un giorno prima della scadenza del piano, tre giorni e un giorno prima della fine della prova; alla scadenza ChiMangia scrive anche a te. Dopo la scadenza il locale lavora ancora per i giorni di **tolleranza** (7, si cambiano in *Funzioni e permessi*), con l'avviso di rinnovare; poi il servizio si sospende finché non rinnovi.
- **Comunicazioni:** un'email ai titolari (tutti, solo gli attivi, solo in prova, i sospesi), per lavori programmati o novità; il locale demo resta fuori. Le ultime dieci restano in elenco.
- **Riepilogo del mattino:** dalle 7, un'email ai destinatari delle notifiche solo se c'è qualcosa da guardare (backup non riusciti, email non partite, errori nuovi del server, aggiornamento del database, prove in scadenza, richieste di attivazione, rinnovi). Si spegne da *Sistema*.
- **Locale demo:** in *Clienti*, un pulsante crea «Locanda Demo», un albergo con ristorante già pieno di dati di prova: 12 ospiti di 4 società, 6 camere, tre settimane di pasti con importi, i menù di oggi e di domani, due registrazioni da confermare (una con una società doppione da unire) e alcune richieste in attesa. La scheda mostra gli accessi da titolare, reception, cucina e ospite e una password casuale unica per tutti, nuova a ogni generazione. Le email degli accessi finiscono in `@demo.invalid`, quindi non parte nessun messaggio; i cellulari degli ospiti sono `300 000 0001`–`0012`. *Ricrea con le date di oggi* riparte da capo, *Elimina* toglie tutto. La demo resta fuori dai numeri d'insieme.
- **Funzioni attive:** undici interruttori per locale (modulo Hotel, menù a scelta, menù in foto, varianti, società, formule, prezzi per piatto, riepilogo mensile, avvisi nell'area ospiti, email, WhatsApp).
- **Permessi dei ruoli:** la tabella permesso × ruolo di ogni locale.
- **Entra nel pannello:** accesso di assistenza al pannello di un locale, con un collegamento monouso valido un minuto; resta scritto nel registro come «fornitore».
- **Funzioni e permessi predefiniti** per i locali nuovi, durata della prova, registrazioni aperte o chiuse, avviso a tutti i locali.
- **Sistema e manutenzione:** controlli (PHP, estensioni, cartelle, email, lavori periodici), modalità manutenzione della piattaforma, coda delle email, registro degli errori.
- **Backup:** una pagina sola per il database, le immagini e i contenuti del sito (questi ultimi si ricaricano da lì). Copia completa del database (`.sql.gz`) a richiesta e ogni giorno in automatico, con il numero di copie da tenere. Un backup compare nell'elenco solo quando è completo (viene scritto con un nome provvisorio e rinominato alla fine); se quello automatico non riesce, il motivo compare in *Clienti*, in *Backup* e in *Sistema*, e si riprova dopo tre ore. Le immagini caricate si scaricano a parte, in uno zip. Per ripristinare si importa il file da phpMyAdmin.
- **Registro:** uno solo, con due fonti: ciò che accade nei locali e ciò che accade nella console (accessi, utenti, sito, azioni del fornitore). A pagine, con ricerca.
- **Sistema:** oltre ai controlli, i due interruttori di manutenzione uno accanto all'altro (piattaforma e sito pubblico) e l'esito dell'aggiornamento del database.
- **Esportazione ed eliminazione** dei dati di un locale (JSON), per le richieste sulla privacy. L'esportazione non contiene le note interne del fornitore; l'eliminazione avviene in un'unica operazione (o tutta o niente).

### Sul telefono, come un'app
Pannello del locale, super admin, pannello del sito e area ospiti condividono la stessa struttura:
- **computer:** menu laterale blu e barra in alto in cui compare il titolo della pagina quando si scorre;
- **telefono e tablet:** barra in alto con logo o freccia indietro, barra delle sezioni in basso (quattro sezioni più *Altro*, che apre tutto il menu e l'uscita) e pulsanti di salvataggio che restano in vista sopra la barra;
- **avvisi** a comparsa che spariscono da soli (gli errori e i messaggi con password o collegamenti restano finché non si chiudono), **conferme** in una finestra dell'app invece di quella del browser, pulsanti che mostrano l'attesa dopo il tocco, passaggio morbido tra le pagine nei browser che lo supportano.

Il pannello del locale e l'area ospiti si possono aggiungere alla schermata Home del telefono (*Condividi → Aggiungi a Home* su iPhone, *Installa app* su Android): si aprono a tutto schermo, con il nome del locale.

### Lavori periodici
Chiusura dei menù all'orario limite, promemoria agli ospiti, email allo staff, invio delle email in coda, promemoria di abbonamento e riepilogo del mattino, pulizie e backup giornaliero partono da soli a fine richiesta, quando qualcuno usa la piattaforma. Per farli girare anche senza visite si può aggiungere un cron ogni 5 minuti sull'indirizzo indicato in *Super admin → Sistema* (`cron.php?k=…`).

### Cosa non c'è (ancora)
- **Pagamenti online e fatture:** l'attivazione e il rinnovo sono una richiesta al fornitore, che li conferma a mano dalla scheda del cliente.
- **Notifiche push:** gli avvisi arrivano nell'area ospiti e per email; su WhatsApp lo staff invia a mano il messaggio già pronto. Le notifiche push passerebbero dai server dei produttori dei browser (Google, Apple, Mozilla): è una scelta da fare prima.
- **Ripristino del database dal pannello:** si fa da phpMyAdmin con il file scaricato.
- **Altre lingue** e **pasti oltre pranzo e cena** (colazione, merenda).

---

## 4. Configurazione delle email

Le email servono per le notifiche delle richieste e per il recupero password. Si configurano in *Impostazioni → Email e generali*.

- **mail() del server:** funziona senza configurazione su molti hosting, ma i messaggi finiscono più facilmente nello spam.
- **SMTP (consigliato):** crea una casella email del tuo dominio, poi compila così:

| | Hostinger | cPanel |
| --- | --- | --- |
| Server | `smtp.hostinger.com` | `mail.tuodominio.it` |
| Porta | `465` | `465` |
| Cifratura | SSL | SSL |
| Utente | indirizzo completo della casella | indirizzo completo della casella |
| Password | quella della casella | quella della casella |

Imposta come **indirizzo mittente** la stessa casella. Poi premi **Invia email di prova**.

La password SMTP viene salvata cifrata e non viene più mostrata. I destinatari delle notifiche si indicano uno per riga.

---

## 5. Aggiornare senza perdere i contenuti

1. Da *Backup* scarica un backup JSON. Da *Super admin → Backup* crea un backup del database e scarica lo zip delle immagini.
2. Carica i file della nuova versione **sovrascrivendo** quelli esistenti, ma senza toccare:
   - `config.php`;
   - la cartella `uploads/`;
   - la cartella dati privata.
3. Apri il sito o un pannello: se la versione è cambiata, il database viene aggiornato da solo. Le tabelle mancanti vengono create e i contenuti esistenti non vengono toccati.
4. Controlla *Sistema*: versione e database devono avere lo stesso numero. Se un passo dell'aggiornamento non riesce, il sito resta aperto (alcune pagine possono non funzionare), *Sistema* mostra l'errore e il pulsante *Riprova adesso*, e l'errore finisce anche nel registro degli errori. Un solo aggiornamento alla volta: se due visite arrivano insieme, la seconda aspetta.

Dalla versione 5 conviene fare prima anche un backup completo del database da *Super admin → Backup*.

La 5.4.4 non cambia il database: aggiunge il messaggio WhatsApp ai clienti dopo la pubblicazione del menù.

La 5.4.2 e la 5.4.3 non cambiano il database: i piatti per categoria stanno nelle impostazioni di ogni locale e partono vuoti. I menù già composti restano come sono. Dalla 5.4.3 le categorie valgono anche senza prezzi: un locale con *Nessun prezzo* trova Antipasti e le sue categorie nel menù da comporre.

La 5.4.1 è un aggiornamento di sicurezza, senza tabelle nuove (vedi *Sicurezza*). Chi è collegato resta dentro; da quel momento cambiare una password chiude le altre sessioni. L'amministratore del sito non vede più le impostazioni della posta: le cambia il Fornitore. Le password provvisorie degli ospiti diventano di 8 caratteri e il download delle password importate parte da un pulsante.

La 5.4 aggiunge colonne a locali, staff, menù e una tabella per i coperti senza registrazione. I menù già pubblicati risultano già ricordati, così dopo l'aggiornamento non parte una raffica di promemoria. I locali attivi non hanno una data di scadenza finché non la imposti tu (*Pagato fino al* nella scheda del cliente): fino ad allora non ricevono promemoria e non vengono sospesi.

La 5.3 cambia i ruoli della console: chi era «Amministratore» diventa «Fornitore» (vedi *Ruoli della console*).

La 5.2 aggiunge una colonna alle tabelle dei pasti e delle notti (la società di quel giorno). Ai pasti e alle notti già presenti viene assegnata la società che l'ospite ha al momento dell'aggiornamento: prima non era registrata.

Lo zip prodotto da `build-zip.php` non contiene mai `config.php`, `uploads/`, cache, log, sessioni e backup, quindi si può estrarre sopra un'installazione esistente.

---

## 6. Prova in locale

```bash
# database MySQL/MariaDB locale
mysql -u root -e "CREATE DATABASE chimangia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -e "CREATE USER 'cm'@'localhost' IDENTIFIED BY 'cmpass'; GRANT ALL ON chimangia.* TO 'cm'@'localhost';"

# server di sviluppo, dalla cartella del progetto
php -S localhost:8000
```

Apri `http://localhost:8000/install/` e indica:
- **Indirizzo del sito:** `http://localhost:8000`;
- **Cartella dati:** ad esempio quella proposta o `storage`.

Il server integrato di PHP ignora i `.htaccess`: le protezioni valgono solo su Apache/LiteSpeed.

Per creare lo zip da caricare:

```bash
php build-zip.php
```

Lo zip finisce in `dist/`. Sono esclusi `config.php`, i file caricati, cache, log, la cartella `design/` e i file di sviluppo.

---

## 7. Da compilare prima della messa online

- [ ] **Email del sito:** ora è il segnaposto `[EMAIL DEL SITO]` (*Dati aziendali*).
- [ ] **Dati aziendali** (City Up Srl, indirizzo, P. IVA, telefono): verificarli.
- [ ] **Pagine Privacy e Cookie:** il testo iniziale è un segnaposto evidenziato, da far completare o verificare dal consulente.
- [ ] **Configurazione email:** SMTP e destinatari delle notifiche, poi l'email di prova.
- [ ] **Immagine di condivisione** (facoltativa): caricarla da *Media* e sceglierla in *SEO*. Senza, si usa quella predefinita con il logo.
- [ ] **Cartella `install/`:** cancellarla dopo l'installazione.

---

## 8. Sicurezza

### Come è protetta
- **Database e output:** query preparate ovunque (nessun valore scritto dentro le query) ed escape di tutto l'output. L'editor dei contenuti accetta solo grassetto, corsivo, elenchi e link sicuri.
- **CSRF:** token su ogni modulo e azione dei pannelli e dell'area ospiti. I moduli di accesso usano un token firmato e rifiutano gli invii che arrivano da un altro sito.
- **Registrazioni:** CAPTCHA senza servizi esterni (la sfida viaggia cifrata nel modulo, vale 15 minuti e un solo tentativo; le cifre sono disegnate a pezzi con tratti di disturbo simili), campo esca, tempo minimo, limite per connessione. Il modulo non rivela se un'email è già registrata prima del CAPTCHA.
- **Locali separati:** ogni dato porta l'identificativo del locale e ogni lettura o modifica lo controlla; staff e ospiti hanno sessioni distinte da quella della console.
- **Ruoli e permessi:** controllati lato server su ogni pagina e azione.
  - Nel pannello del locale chi non è titolare dà e modifica solo ruoli che non hanno più permessi del suo, e non cambia il proprio.
  - Nella console l'amministratore del sito gestisce i redattori; amministratori e fornitori li gestisce il Fornitore. Server di posta, destinatari delle notifiche, dati dei clienti e loro registro sono solo del Fornitore.
- **Accesso:**
  - password con `password_hash`; per un account che non esiste si verifica comunque un hash, così dai tempi non si capisce quali account ci sono;
  - blocco di 15 minuti dopo 5 tentativi errati per account (per gli ospiti un solo conteggio per cellulare) e limiti per connessione (gli indirizzi IPv6 contano per rete /64);
  - cookie di sessione `HttpOnly`, `Secure` (su HTTPS) e `SameSite=Lax`, ID rigenerato al login;
  - quando una password cambia (dal profilo, dal recupero o dalla reception) le altre sessioni di quella persona si chiudono;
  - console: 30 minuti di inattività, una settimana al massimo; pannello del locale: 8 ore di inattività, due settimane al massimo; ingresso di assistenza del fornitore: due ore, e si chiude se il fornitore viene disattivato;
  - collegamenti di recupero monouso e a scadenza; vale solo l'ultimo mandato, e cambiare password o email annulla quelli vecchi;
  - password provvisorie degli ospiti di 8 caratteri; cambiare l'email dell'ospite chiede la password.
- **Header:**
  - Content-Security-Policy senza script né stili inline, su sito, console, pannelli e area ospiti;
  - `X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy`; `Strict-Transport-Security` quando il sito è in HTTPS;
  - console e pannelli sono sempre `noindex`.
- **`.htaccess`:**
  - bloccano `app/`, `storage/`, `design/`, `config.php`, log e backup;
  - chiudono `install/` dopo l'installazione;
  - in `uploads/` impediscono l'esecuzione di PHP e servono solo immagini.
- **Modulo contatti:** honeypot e token firmato, tempo minimo di compilazione, limite di invii per IP (gli IP sono salvati solo come hash).
- **Immagini caricate:** tipo reale controllato, al massimo 40 megapixel, nome casuale, ricodificate (vengono eliminati i metadati); un file che non si apre come immagine viene rifiutato; SVG non ammessi.
- **Esportazioni CSV:** le celle che inizierebbero una formula di Excel vengono neutralizzate.
- **Backup del database:** nome con 32 cifre casuali, impossibile da indovinare.
- **Errori:** finiscono nel log della cartella dati e non vengono mai mostrati al pubblico.

### Cosa conviene fare sull'hosting
- **HTTPS sempre**, con il reindirizzamento da http attivo nel pannello dell'hosting.
- **Cartella dati fuori dalla cartella del sito** (la procedura guidata la propone): backup, registro e sessioni non devono dipendere solo da `.htaccess`. *Sistema* avvisa se è ancora dentro.
- **Server Apache o LiteSpeed** (cPanel, Hostinger): le protezioni delle cartelle sono nei file `.htaccess`. Su nginx vanno riscritte nella configurazione del server.
- **Dietro un CDN o un proxy** (per esempio Cloudflare) i limiti per connessione vedono l'indirizzo del proxy: va configurato perché il server riceva l'IP reale del visitatore.

### Limiti noti
- Il CAPTCHA ferma i programmi semplici; chi scrive un programma apposta per leggere le cifre lo supera. Per questo restano i limiti per connessione e, per i locali, la conferma dell'email.
- Chiunque conosca un'email o un cellulare può bloccarne l'accesso per 15 minuti sbagliando la password cinque volte: è il prezzo del blocco contro chi prova le password.
- Il collegamento dei lavori periodici (`cron.php?k=…`) e quello dell'anteprima contengono una chiave: non vanno condivisi. Si rigenerano da *Sistema* e da *Email e impostazioni*.

## Struttura

```
index.php          sito pubblico (dalla cache HTML)
contatti.php       riceve il modulo e risponde in JSON
anteprima.php      anteprima della bozza (pannello o link riservato)
privacy/ cookie/   pagine legali
admin/             pannello del sito (contenuti, richieste, media)
registrati/        registrazione di un nuovo locale (con CAPTCHA)
accedi/            accesso dello staff, recupero password
gestione/          pannello del locale (titolare, reception, cucina)
ospiti/            area degli ospiti
superadmin/        pannello del fornitore
captcha.php        immagine del CAPTCHA
cron.php           lavori periodici (facoltativo, con chiave)
app/               codice condiviso (protetto da .htaccess)
app/platform/      piattaforma: avvio, regole, interfaccia, manutenzione
assets/            CSS, JS, font, immagini, illustrazioni
uploads/           immagini caricate (nessun PHP eseguibile)
install/           procedura guidata
storage/           cartella dati di riserva (cache, log), se non è fuori dalla web root
config.example.php modello di configurazione
build-zip.php      crea lo zip per il caricamento
```
