# Fetta F9 — Avvio e sicurezza: elenco delle PR

Stato: 🔄 **in corso dall'8/12/2026**. Approvato solo il punto 1 del piano (D-529). Backup, prova di ripristino, revisione di sicurezza e controllo di avvio sono **sospesi** finché Antonio non ha sentito il sistemista sulla configurazione attuale del server.
Riferimenti: progettazione-tecnica §5.2.4 (sicurezza), §5.2.5 (backup), §5.6 (piano di avvio); D-176, D-177, D-180, D-229, D-245, D-529.

## PR

| PR | Contenuto | Decisioni | Stato |
|---|---|---|---|
| **F9-01** Utenti per l'avvio | `users:import` da CSV, senza e-mail, con `--dry-run` e report; `users:send-activations` il giorno dell'avvio; guida `docs/dev/utenti-avvio.md` | D-229, D-529 | In revisione |
| F9-02 Backup e ripristino | Script di backup del database e dei file fuori dall'host, controllo dell'ultimo backup in `/health`, prova di ripristino | D-177 | ⏸ In attesa del sistemista |
| F9-03 Revisione di sicurezza | Checklist e correzioni (`docs/dev/revisione-sicurezza.md`) | D-176 | ⏸ In attesa del sistemista |
| F9-04 Controllo e manuale di avvio | Comando `launch:check`, `docs/dev/avvio.md`, aggiornamento di §5.6.4 | §5.6.4 | ⏸ In attesa del sistemista |

Settori e club dal vecchio sistema sono già sul `main`: i 24 settori nel seeder (D-357), i club con `sports:import-legacy-clubs` (F1-06).
