# Utenti per l'avvio (F9-01)

Stato: approvato (D-229, D-529). Due comandi per caricare gli utenti prima del go-live e mandare i link di attivazione il giorno dell'avvio (progettazione-tecnica §5.6.1 A8, §5.6.4 punto 7).

## 1. Il file CSV (sul computer di Antonio)

Il file si prepara dal dump del vecchio sistema (`idoc__user_account`, solo gli utenti abilitati) o a mano. Il dump resta fuori dal repository e fuori dal server.

Le colonne si riconoscono dall'intestazione, in qualsiasi ordine:

| Colonna | Obbligatoria | Valori |
|---|---|---|
| `nome` | sì | |
| `cognome` | sì | |
| `email` | sì | è il nome utente; maiuscole e minuscole non contano |
| `ruolo` | sì | `admin`, `gestore` oppure `agente` (vanno bene anche `manager` e `agent`) |
| `telefono` | no | |

- Riga di intestazione obbligatoria, separatore `,` oppure `;`, codifica UTF-8.
- Le entità HTML del vecchio sistema (`Nicol&ograve;`) le converte il comando.
- Le password non si leggono mai: ogni utente sceglie la sua con il link di attivazione e configura la verifica in due passaggi.

Esempio:

```csv
nome;cognome;email;ruolo
Mario;Rossi;mario.rossi@example.test;agente
Giulia;Neri;giulia.neri@example.test;gestore
```

## 2. Import (nella finestra di preparazione o prima)

1. Copia il file in `storage/app/private/` del portale, per esempio `storage/app/private/utenti.csv`. La cartella è esclusa da git: il file non va mai committato.
2. Fai prima una prova senza salvare:

   ```bash
   php artisan users:import storage/app/private/utenti.csv --dry-run
   ```
3. Leggi il report:
   - utenti creati, con nome, e-mail e ruolo;
   - e-mail già presenti nel portale, che restano come sono;
   - righe non importate, con il motivo: e-mail non valida, ruolo sconosciuto, nome mancante, e-mail ripetuta nel file.
4. Correggi il file e ripeti la prova. Poi esegui senza `--dry-run`.
5. Cancella il file dal server.

Il comando **non invia e-mail**. Gli utenti restano "In attesa di attivazione" nella pagina Utenti. Ogni creazione registra l'evento di audit `user.created` con autore "sistema". Il comando si può rieseguire: le e-mail già presenti non vengono toccate.

## 3. Invio dei link (il giorno dell'avvio)

```bash
php artisan users:send-activations --dry-run   # elenco di chi lo riceverebbe
php artisan users:send-activations             # invio, dopo la conferma
php artisan users:send-activations --email=mario.rossi@example.test   # solo alcuni utenti
```

- Ricevono il link gli utenti attivi che non hanno ancora attivato l'account e non hanno la verifica in due passaggi.
- Il link vale 48 ore. Un link inviato prima smette di funzionare.
- Ogni invio registra l'evento `user.access_link_sent` con autore "sistema".
- A chi non fa in tempo l'admin rimanda il link dalla pagina Utenti, come sempre.

Serve il servizio e-mail di produzione (D-180). Le e-mail passano dalla coda `mail`, quindi Horizon deve essere attivo.
