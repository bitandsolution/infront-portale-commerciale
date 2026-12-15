# Documentazione — Portale Commerciale Infront

Indice dei documenti di progetto copiati nel repository al blocco 6.3 (2026-10-21). L'originale di progettazione resta nel Project "PORTALE COMMERCIALE INFRONT" su claude.ai; da questo momento **lo sviluppo fa riferimento alla copia nel repository**.

| File | Contenuto |
|---|---|
| `registro-decisioni.md` | Decisioni D-001…D-529. Valgono solo le APPROVATE |
| `pianificazione.md` | Fase 6: perimetro MVP, fette F0…F9, milestone, calendario |
| `progettazione-tecnica.md` | Stack, hosting (R1–R7), modello dati, sicurezza e API, documenti e code, piano di avvio |
| `ux-architettura.md` | Principi UX, navigazione per ruolo, stati ed errori, breakpoint |
| `layout-dinamici.md` | Verifica sui PDF di esempio e specifica dei 9 layout dinamici |
| `features-evolutive.md` | Funzioni fuori perimetro (EV-01…EV-28) |
| `specs/spec-M01…M10-*.md` | Specifiche funzionali approvate, con le note di allineamento in testa |
| `specs/spec-M11-migrazione.md` | Non applicata (D-227); resta solo il perimetro degli script di dati iniziali |
| `dev/ci.md` | Pipeline di integrazione e deploy |
| `dev/ambiente-locale.md` | Guida della VM VirtualBox per il collaudo delle PR (D-261) |
| `dev/pr-f0.md` | Elenco delle PR della fetta F0 |
| `dev/pr-f1.md` | Elenco delle PR della fetta F1 (D-315) |
| `dev/pr-f2.md` | Elenco delle PR della fetta F2 (D-330) |
| `dev/pr-f3.md` | Elenco delle PR della fetta F3 (D-356) |
| `dev/pr-f4.md` | Elenco delle PR della fetta F4 (D-370) |
| `dev/pr-demo.md` | Elenco delle PR della fetta DM, demo del 4/12/2026 (D-394) |
| `dev/pr-f5.md` | Elenco delle PR della fetta F5, M07 Ciclo di vita e notifiche (D-443) |
| `dev/pr-f6.md` | Elenco delle PR della fetta F6, M08 Contenuti e KPI (D-485) |
| `dev/pr-f7.md` | Elenco delle PR della fetta F7, M09 Documenti (D-514) |
| `dev/pr-f8.md` | Elenco delle PR della fetta F8, M10 Audit e report + dashboard (D-521) |
| `dev/pr-rn.md` | Elenco delle PR della fetta RN, riepilogo giornaliero delle notifiche (D-540) |
| `dev/prova-generale-demo.md` | Dati della demo (`demo:prepare`), materiale sulla VM, prova generale e istantanea (DM-08, D-400) |
| `dev/collaudo-milestone-a.md` | Checklist del collaudo della milestone A e traccia del caricamento di R0 (D-353) |

**Mockup UX**: canvas "Portale Infront – Configuratore", 13 tavole → https://claude.ai/artifact/WnoZA4zUgQMJBHLJvF4B3c (privato).

## Come si aggiornano
- Una decisione nuova entra nel registro **solo con la conferma di Antonio**, con il numero progressivo successivo.
- Se una decisione cambia una specifica, la specifica si aggiorna nella stessa PR, con una riga nelle "Note di allineamento" in testa al file.
- Le PR di sola documentazione usano un branch `docs/…`.
