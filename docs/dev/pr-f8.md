# Fetta F8 — M10 Audit e report + dashboard: elenco delle PR

Stato: ✅ **completata il 7/12/2026** (D-521…D-528), in anticipo sul calendario (F8 era prevista dal 14/4/2027).
Riferimenti: `docs/specs/spec-M10-audit-reportistica.md`, `docs/ux-architettura.md` (navigazione per ruolo, §4.5), progettazione-tecnica §5.3.6 (audit, report), D-127…D-134, D-161, D-210, D-283…D-286, D-296, D-521…D-528.

## Cosa c'è già su `main`

| Spec M10 | Stato nel codice |
|---|---|
| §4.1 Eventi tracciati | ✅ Dalla F0 in poi: `AuditLog::record()` nelle Action, `AuditLog::access()` per gli accessi (D-284, D-285). ❌ Download dei documenti non tracciato |
| §4.2 Dati dell'evento | ✅ `audit_events` (utente, ruolo, area, oggetto, prima e dopo, motivo, IP) |
| RB-A1 Non modificabile | ✅ Trigger e utenti MariaDB distinti (D-210, D-283) — **M10-CA3** |
| RB-A2 Conservazione | ✅ `audit:prune` notturno, IP da `settings` (D-286, D-296) — **M10-CA7** |
| RB-A3 Consultazione admin | 🟡 Solo il comando `audit:list` (D-286); la voce "Audit" del menu mostra "Funzione in arrivo" |
| RB-A4 Cronologia completa | 🟡 Il dettaglio del gruppo mostra la cronologia della proposta (`proposal_events`), non gli eventi di audit |
| R-01…R-07, dashboard | ❌ Voci del menu con "Funzione in arrivo" (D-269) |

## PR

| PR | Contenuto | Criteri e decisioni | Dipende da |
|---|---|---|---|
| **F8-00** Piano e decisioni | Registro D-521…D-526, questo file, `docs/pianificazione.md`, `docs/README.md` | — | — |
| **F8-01** Pagina Audit | Pagina "Audit" solo admin: filtri per periodo, utente, area, azione e oggetto; 50 eventi per pagina dal più recente; dettaglio con prima e dopo, motivazione e IP. Evento `document.downloaded` a ogni download di un documento. Link "Audit di questa proposta" nel dettaglio del gruppo (solo admin), filtrato sulle varianti | M10-CA1, CA2, CA3, CA4; RB-A3, RB-A4; FL-01; D-524 | F8-00 |
| **F8-02** R-01 e R-02 | Servizio dei report delle proposte in `App\Domain\Reports` (filtri comuni: stagione della barra, periodo per data di creazione o di approvazione, club, agente, stato; annullate con un filtro dedicato); R-01 conteggio per stato, listino e finale delle approvate, sconto medio; R-02 per agente: numero, valore, tasso di approvazione per gruppo, in attesa | R-01, R-02; RB-R1, RB-R2, RB-R3; D-522 | F8-00 |
| **F8-03** R-03 e R-05 | R-03 per club: valore approvato, partnership per livello, minuti LED, posti hospitality; R-05 per settore merceologico: proposte e valore | R-03, R-05; FL-03; D-522 | F8-02 |
| **F8-04** R-04 | Occupazione del magazzino di tutti i club della stagione: capacità, impegnato e residuo per bacino, partnership e hospitality, residui negativi in rosso, numero delle forzature con il link | **M10-CA5**, R-04; FL-03; D-523 | F8-00 |
| **F8-05** R-07 | Accessi (solo admin): login per utente e periodo, tentativi falliti per e-mail tentata, utenti inattivi da 30 giorni (modificabile) | R-07; FL-02; D-525 | F8-00 |
| **F8-06** Dashboard | Agente: cruscotto R-06 (proprie proposte per stato e valore, ultime 5, "Nuova proposta"). Admin e gestore: riquadri R-01, primi 5 gruppi "Da approvare", avvisi (residui negativi, KPI mancanti o non aggiornati, slide obbligatorie mancanti, documenti non riusciti) | **M10-CA6**, R-06; D-161, D-526 | F8-02 |

Ordine (D-521): F8-01 → F8-02 → F8-03 → F8-06; F8-04 e F8-05 in parallelo. Ogni pagina sostituisce il segnaposto mantenendo URL, Gate e riga del test di matrice (D-269); visibilità di M10 §3 (gestore R-01…R-05, admin anche R-07 e Audit, agente solo la dashboard).

## Regole comuni dei report (D-522)

- Stagione: quella della barra superiore (`CurrentSeason`), anche chiusa.
- Venduto: solo varianti approvate, al totale finale della versione congelata corrente; mai le "non scelte"; annullate fuori, visibili con il filtro.
- Sconto medio: (listino − finale) / listino sulle somme delle approvate.
- Gruppi in attesa della scelta del cliente fuori dal venduto, mostrati a parte; la colonna "Proposte" di R-02 conta anche le bozze (D-527).
- R-03: valore del club al prezzo di listino, LED in secondi per partita (D-528).
- Tasso di approvazione: gruppi approvati / (approvati + rifiutati).
- Filtri di periodo: data di fine ≥ data di inizio (M10 §7).
- Nessun importo calcolato nel frontend; importi con `Amounts` e `brick/math`.

## Fuori da F8

- Export Excel (D-131) e obiettivi o budget (D-132, D-212): evolutive.
- Informativa privacy sugli accessi (RB-A5): a cura di Infront con il DPO (D-180).

## Avanzamento

| PR | Esito |
|---|---|
| F8-00 | ✅ #156, con la chiusura della fetta (D-527, D-528) |
| F8-01 | ✅ #157 unita il 7/12/2026 |
| F8-02 | ✅ #158 unita il 7/12/2026; domande confermate in D-527 |
| F8-03 | ✅ #160 unita il 7/12/2026; domande confermate in D-528 |
| F8-04 | ✅ #161 unita il 7/12/2026 |
| F8-05 | ✅ #162 unita il 7/12/2026 |
| F8-06 | ✅ #163 unita il 7/12/2026 |
| Correzioni | #159 aggiornamenti di sicurezza delle dipendenze; #164 test della copertina indipendente dall'ora |
