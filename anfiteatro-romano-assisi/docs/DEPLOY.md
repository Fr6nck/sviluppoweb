# Mettere online il sito — Anfiteatro Romano Assisi

Guida passo per passo per l’agenzia e per il gestore. Vale per un hosting condiviso con PHP e caricamento via FTP
(Hostinger, Aruba, SiteGround, Register e simili: Apache o LiteSpeed).

**Ancora da confermare dal cliente**: quale hosting, il dominio definitivo, l’indirizzo del sito di prova, la casella
di posta del dominio, il conto SumUp. Dove servono, in questa guida trovi `[da confermare]`.

Questa procedura **non è ancora stata eseguita su un hosting reale**: è stata provata solo sulla macchina di
sviluppo. Il primo caricamento va fatto sul sito di prova, seguendo i passi nell’ordine.

---

## 0. Cosa serve

- Hosting con **PHP 8.2 o più recente** (il sito è provato con 8.3: se il pannello lo offre, scegli quello),
  estensioni GD (con WebP), OpenSSL, cURL, mbstring, EXIF. Nessun database.
- **https** attivo sul dominio (certificato gratuito del pannello). Senza https non funzionano l’app sul telefono,
  le notifiche e i pagamenti.
- Accesso **FTP** (o il file manager del pannello).
- Una **casella di posta del dominio** (per esempio `info@…`) con i suoi dati SMTP.
- Lo zip della release: `dist/anfiteatro-romano-assisi-<data>.zip`.

## 1. Costruire la release (agenzia, sul computer di sviluppo)

```bash
php tools/build-release.php --prova=https://prova.example.it --produzione=https://www.example.it
```

Lo script copia solo ciò che serve al server, prova ogni pagina della copia in ogni lingua (alla radice del dominio e
in una sotto-cartella) e si ferma al primo avviso di PHP, stato sbagliato o file mancante. Lo zip contiene:

| Nello zip | Che cos’è |
| --- | --- |
| `sito/` | i file da caricare |
| `env/prova.env`, `env/produzione.env` | i due modelli del file `.env`, con codici di attivazione già generati |
| `varianti/` | `.htaccess` con https forzato; `index.php` per gli hosting con `public_html` fisso |
| `DEPLOY.md`, `LEGGIMI.txt` | questa guida e il promemoria breve |

I modelli in `env/` contengono codici segreti: lo zip non va inoltrato a chi non deve gestire il sito.

## 2. Caricare i file

Il sito ha una cartella per i visitatori (`public/`) e tutto il resto, che da fuori non si deve poter leggere.

### Caso A — il dominio può puntare a una cartella a scelta (consigliato)

1. Carica il contenuto di `sito/` in una cartella del server, per esempio `anfiteatro/`.
2. Nel pannello dell’hosting imposta la cartella del dominio (document root) su `anfiteatro/public`.

### Caso B — il dominio punta sempre a `public_html`

1. Carica il contenuto di `sito/` in una cartella **accanto** a `public_html`, chiamata `anfiteatro/`.
2. Sposta **il contenuto** di `anfiteatro/public/` dentro `public_html/` (compresi i file che iniziano con un punto:
   `.htaccess` e `.user.ini`).
3. Sostituisci `public_html/index.php` con `varianti/index-per-public_html.php`, rinominato `index.php`.
   Se la cartella non si chiama `anfiteatro`, correggi il nome nella riga indicata in quel file.

In questo caso le foto caricate dalla gestione finiscono in `public_html/assets/media/`.

### Sito di prova in una sotto-cartella

Funziona senza modifiche: per esempio `https://www.example.it/prova/`, con `APP_URL` uguale a quell’indirizzo.

### Mai dentro la cartella dei visitatori

`src/`, `storage/`, `views/`, `content/` e il file `.env` non devono stare dentro la cartella a cui punta il
dominio. La release mette comunque due protezioni (`.htaccess` nella cartella del sito e in `storage/`), e la
Verifica (passo 10) prova da fuori che quei file non si leggano.

## 3. Il file `.env`

1. Prendi `env/prova.env` (sito di prova) oppure `env/produzione.env` (sito definitivo).
2. Rinominalo `.env` e caricalo nella cartella del sito, **accanto** a `src/` e `public/` (caso B: dentro
   `anfiteatro/`, non in `public_html/`).
3. Completa le righe dei passi seguenti. Se il pannello lo permette, dai al file i permessi `600`.

Le righe principali:

| Riga | Prova | Produzione |
| --- | --- | --- |
| `APP_ENV` | `staging` | `production` |
| `APP_URL` | indirizzo del sito di prova, con `https://`, senza barra finale | dominio definitivo `[da confermare]` |
| `APP_NOINDEX` | `1` (nascosto a Google) | `0` quando il sito deve comparire nelle ricerche |
| `SITE_ACCESS_CODE` | vuoto: si decide dalla gestione | vuoto |
| `PAYMENT_MODE` | `test` | `test`, poi `live` (passo 7) |
| `MAIL_TRANSPORT` | `smtp` | `smtp` |

Il file `.env` contiene password: non va spedito per e-mail o chat e non va mai messo nello zip o in git.

Dopo aver creato l’account dell’agenzia (passo 5) le stesse righe si cambiano dalla gestione, pagina
**Configurazione**, senza riaprire il file: ogni salvataggio chiede la password dell’agenzia, tiene una copia del
file di prima (le ultime 10, in `storage/config/`) e non mostra mai password e chiavi già scritte. Se la pagina
dice «Sola lettura», il sito non ha il permesso di scrivere il file: si continua a modificarlo sul server.

## 4. Permessi e impostazioni di PHP

- Cartelle scrivibili dal sito (permessi `755`, oppure `775` se l’hosting lo richiede): `storage/` con tutte le sue
  sotto-cartelle e `public/assets/media/` (caso B: `public_html/assets/media/`).
- Versione di PHP: dal pannello, 8.3 se c’è.
- Caricamento delle foto: il file `.user.ini` chiede a PHP 16 MB. Se la pagina Immagini mostra un limite più basso,
  alza `upload_max_filesize` e `post_max_size` dal pannello.

## 5. Creare i due account

I modelli `.env` contengono due codici da usare una volta sola.

1. Agenzia: apri `<indirizzo del sito>/admin/super?token=<SUPERADMIN_SETUP_TOKEN>` e scegli nome utente e password.
2. Gestore: apri `<indirizzo del sito>/admin/setup?token=<ADMIN_SETUP_TOKEN>`.
3. **Svuota i due codici**: dalla gestione, pagina Configurazione, gruppo Codici, «Svuota questo valore»; oppure cancella le due righe dal file `.env`. Finché restano, la Verifica blocca la pubblicazione.

Password: almeno 10 caratteri. Se il gestore la dimentica, l’agenzia la reimposta da Account.

## 6. Posta

1. Crea (o scegli) la casella del dominio e recupera dal pannello: server SMTP, porta, utente, password.
2. Nel file `.env`:
   - `MAIL_FROM_ADDRESS` = l’indirizzo della casella (il mittente deve essere la casella con cui si accede);
   - `MAIL_SMTP_HOST`, `MAIL_SMTP_PORT` (`465` = TLS da subito, `587` = STARTTLS), `MAIL_SMTP_USER`,
     `MAIL_SMTP_PASSWORD`.
3. Gestione → **E-mail**: scrivi chi riceve le richieste (fino a 5 indirizzi) e premi **Invia un messaggio di
   prova**. Se non parte, la pagina mostra il passo in cui si è fermato e la risposta esatta del server.
4. Controlla che il messaggio arrivi, anche nella posta indesiderata. Se finisce lì, nel pannello del dominio vanno
   attivati SPF e DKIM per la casella.

## 7. Pagamento online (SumUp) — facoltativo

Con `PAYMENT_PROVIDER` vuoto il sito raccoglie richieste senza pagamento. Per attivarlo:

1. Nel conto SumUp crea le chiavi di prova e mettile in `SUMUP_TEST_API_KEY` e `SUMUP_TEST_MERCHANT_CODE`;
   imposta `PAYMENT_PROVIDER=sumup` e lascia `PAYMENT_MODE=test`.
2. In gestione → Alloggio e tariffe inserisci le tariffe per numero di ospiti: senza tariffa per quel numero di
   ospiti il sito resta in modalità richiesta.
3. Fai una prenotazione di prova fino alla pagina di SumUp e ritorno. In prova l’ospite vede l’avviso «prova», non
   viene incassato nulla e gli oggetti delle e-mail iniziano con `[TEST]`.
4. Quando la prova è riuscita: chiavi reali in `SUMUP_API_KEY` e `SUMUP_MERCHANT_CODE`, poi `PAYMENT_MODE=live`.
5. Il gestore fa **un pagamento reale di piccolo importo** e lo rimborsa dal conto SumUp (i rimborsi non si fanno
   dal sito).

Da sapere, o sembra che le notifiche non funzionino: **con il pagamento attivo, e-mail e notifiche partono quando
il pagamento è confermato**, non quando l’ospite apre la pagina di pagamento. Un pagamento lasciato a metà resta
in gestione tra i pagamenti non conclusi e non avvisa nessuno.

Il collegamento con SumUp è stato provato solo con un servizio finto: il primo passaggio con le chiavi di prova del
cliente è la vera verifica.

## 8. Calendario, Booking.com e Airbnb, nei due sensi

Gestione → **Calendario**: un riquadro per Booking.com e uno per Airbnb, ognuno con i suoi due link.

1. **Dal canale al sito**: copia il link di esportazione del calendario (iCal) del canale e incollalo nel suo
   riquadro («Calendario di Booking.com (link iCal)», «Calendario di Airbnb (link iCal)»).
   - Booking.com: Tariffe e disponibilità → Sincronizza calendari → Esporta calendario.
   - Airbnb: Calendario → l’annuncio → Disponibilità → Collega calendari → Esporta il calendario.
   Il sito li rilegge al massimo ogni 20 minuti e con «Aggiorna ora».
2. **Dal sito al canale**: ogni riquadro mostra il link segreto da incollare in quel canale (Booking.com: Importa
   calendario; Airbnb: Importa il calendario, con un nome come «Sito»). Ogni link contiene le prenotazioni dirette,
   i blocchi e le prenotazioni dell’altro canale: così una prenotazione su Airbnb chiude Booking.com e viceversa.
   Solo date, mai nomi. Il link di Booking.com è quello di prima: se era già incollato, non va cambiato.

I canali rileggono i link del sito con i loro tempi (anche ore): in quell’intervallo una doppia prenotazione
resta possibile. I link del sito contengono `APP_URL`: se il dominio cambia, vanno incollati di nuovo in entrambi i canali.

## 9. L’app sul telefono del gestore

1. Sul telefono apri `<indirizzo del sito>/admin` ed entra.
2. **Android (Chrome)**: tocca «Installa» nel riquadro che compare. **iPhone (Safari, iOS 16.4 o più recente)**:
   Condividi → «Aggiungi alla schermata Home», poi apri la gestione dalla nuova icona ed entra di nuovo (l’app ha un
   accesso separato).
3. Nell’app: Account → **Notifiche sul telefono** → «Attiva le notifiche», poi «Invia una notifica di prova».

Su iPhone le notifiche arrivano solo nell’app installata, non in Safari.

## 10. Verifica prima di aprire

Gestione → **Verifica** → «Verifica completa adesso». In produzione ogni riga «Blocca» va risolta; le righe «Da
valutare» vanno lette e decise una per una.

La stessa verifica si apre anche:

- dalla riga di comando, dove c’è: `php tools/preflight.php` (esce con errore se qualcosa blocca);
- da `<indirizzo del sito>/preflight/<PREFLIGHT_TOKEN>`, se nel file `.env` c’è `PREFLIGHT_TOKEN` (almeno 24
  caratteri). Svuota la riga quando non serve più.

## 11. Dall’anteprima al sito aperto

Finché il sito è in preparazione: gestione → **Accesso al sito** → «Chiuso», con un codice da dare al cliente.
Per aprire:

1. Verifica senza blocchi (passo 10); «Da completare» in bacheca a zero, oppure accettato dal cliente.
2. `APP_ENV=production`, `APP_NOINDEX=0`, `APP_URL` con il dominio definitivo.
3. Accesso al sito → «Aperto a tutti».
4. Quando il certificato https funziona, sostituisci `public/.htaccess` con `varianti/htaccess-con-https.txt`
   (rinominato `.htaccess`): ogni visita passa a https.
5. Rifai la Verifica.

## 12. Aggiornare un sito già in funzione

1. Costruisci la nuova release (passo 1).
2. Carica il contenuto di `sito/` **sopra** quello esistente, sovrascrivendo. Caso B: ricorda di portare il nuovo
   contenuto di `public/` in `public_html/`, senza sostituire `index.php` e `.htaccess` se li avevi adattati.
3. Gestione → Verifica. In fondo a ogni pagina della gestione compare la versione caricata.

**Non cancellare mai, e non sostituire con copie vuote:**

| Cosa | Perché |
| --- | --- |
| il file `.env` | password e chiavi |
| `storage/` | richieste, prenotazioni, pagamenti, impostazioni, testi modificati, account, telefoni delle notifiche |
| `public/assets/media/` (caso B: `public_html/assets/media/`) | le foto caricate dalla gestione |

La release non contiene nessuno dei tre, quindi caricarla non li tocca. Li perde invece chi cancella la cartella
del sito «per ripartire puliti».

**Copie di sicurezza**: scarica periodicamente via FTP proprio queste tre cose. Insieme alla release bastano a
ricostruire il sito su un altro server.

## 13. Se qualcosa non va

| Sintomo | Dove guardare |
| --- | --- |
| Pagina bianca o errore 500 | versione di PHP nel pannello; permessi di `storage/`; registro degli errori dell’hosting |
| Tutte le pagine tranne la home danno 404 | manca `.htaccess` nella cartella dei visitatori, oppure `mod_rewrite` è spento |
| Stili e foto mancanti | caso B: il contenuto di `public/` non è stato spostato tutto in `public_html/` |
| «Sessione scaduta» a ogni invio | `storage/sessions/` non scrivibile, oppure una cache dell’hosting sta salvando le pagine: escludi il sito dalla cache |
| Le e-mail non partono | gestione → E-mail: mostra il passo e la risposta del server |
| Le foto non si caricano | gestione → Verifica: GD, limite di caricamento, permessi della cartella delle foto |
| Niente notifiche sul telefono | Account → Notifiche: stato del dispositivo e risposta del servizio; su iPhone, solo dall’app installata |
| Le notti di Booking.com o Airbnb non bloccano il sito | Calendario: ultimo errore di lettura; pagina Canali: i canali devono essere «collegati» |
