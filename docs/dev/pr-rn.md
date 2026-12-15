# Fetta RN — Riepilogo notifiche: elenco delle PR

Stato: 🔄 **in corso dal 15/12/2026** (D-540…D-543).
Origine: richiesta di Infront alla demo del 14/12/2026: "per evitare una valanga di e-mail, un'unica e-mail di riepilogo all'admin a un orario impostabile da interfaccia".
Riferimenti: M01 §7, D-105, D-209, D-475, D-478, D-540…D-543.

## Cosa succede oggi

| E-mail | Destinatari | Quando |
|---|---|---|
| Proposta inviata in approvazione (`proposal_submitted`) | Ogni admin e gestore attivo, tranne l'autore | Subito, una per gruppo inviato |
| Esiti, nuova versione, annullamento, documento pronto | Agente del gruppo | Subito |
| Documento non riuscito, blocco dell'account, code | Admin | Subito |
| Bozze | — | Nessuna e-mail |

## PR

| PR | Contenuto | Decisioni | Stato |
|---|---|---|---|
| **RN-00** Piano e decisioni | Registro D-540…D-543, questo file, `docs/pianificazione.md` | D-540 | In revisione |
| **RN-01** Riepilogo giornaliero | Impostazioni "Riepilogo giornaliero" (sì/no), "Ora del riepilogo" (a passi di 15′, 08:30), "Anche sabato e domenica" (sì/no) in una nuova sezione della pagina Impostazioni; servizio del riepilogo con le sezioni di D-543; e-mail `DailyDigestMail` (tipo `daily_digest`); comando `notifications:daily-digest` (con `--dry-run` e `--force`) pianificato ogni 15 minuti; con il riepilogo acceso `ProposalNotifications::submitted()` non invia | D-541, D-542, D-543 | Da fare |
| RN-02 Richieste speciali nel riepilogo | Sezione in cima con i gruppi in approvazione con la richiesta speciale | D-540 | Dopo l'unione della richiesta speciale (F10) |

## Regole del riepilogo

- Destinatari: admin e gestori attivi e attivati (`activated_at`), come l'e-mail di invio che sostituisce (D-541).
- Giorni: lunedì–venerdì, sabato e domenica solo con l'impostazione; ora e giorno in Europe/Rome (D-542).
- Una sola volta al giorno per destinatario; nulla da segnalare = nessuna e-mail, e il giorno resta libero (D-542).
- Bozze "dall'ultimo riepilogo": dall'ultimo riepilogo registrato per quel destinatario, altrimenti dalle ultime 24 ore (D-543).
- Nessun importo, solo link; il PDF e i totali si vedono dopo il login (D-478, D-543).
