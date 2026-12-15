# Fetta F10 — Richiesta speciale e dettatura: elenco delle PR

Stato: 🔄 **in corso dal 15/12/2026** (D-530…D-535), fuori dal calendario approvato (D-243): nasce dalle richieste di Infront dopo la demo del 14/12/2026.
Riferimenti: `docs/specs/spec-M06-configuratore.md`, `docs/specs/spec-M07-ciclo-vita-approvazione.md`, D-399 (slide personalizzata), D-445 (modalità revisione), D-478 (e-mail delle proposte), D-180 (GDPR), D-530…D-535.

## Cosa c'è già

| Elemento | Stato |
|---|---|
| Dettatura "Detta la proposta" | 🟡 Solo sul branch `demo/dettatura-ai` (prototipo della demo, flag `DEMO_AI_DICTATION`): pannello su "Nuova proposta", Claude o interpretazione simulata, "Crea la bozza" con `CreateDraft` + `SaveDraft` |
| Slide personalizzata a blocchi | ✅ Su `main` dalla DM-07 (al massimo 3 per gruppo, testo fino a 1.000 caratteri per blocco) |
| Richiesta speciale | ❌ |

## PR

| PR | Contenuto | Decisioni | Dipende da |
|---|---|---|---|
| **F10-00** Piano e decisioni | Registro D-530…D-535, questo file, `docs/pianificazione.md` | — | — |
| **F10-01** Dettatura su `main` | Il prototipo diventa codice del portale: flag `AI_DICTATION` (ripiego `DEMO_AI_DICTATION`), pacchetto `anthropic-ai/sdk` motivato, rotte nel test di matrice, glossario | D-531 | F10-00 |
| **F10-02** Richiesta speciale | Colonne `has_special_request` e `special_request` su `proposal_groups`; spunta e testo nel pannello della dettatura e nel configuratore (passi 1 e 5); controllo all'invio; etichetta in "Da approvare", "Tutte" (filtro) e dashboard; riquadro nel dettaglio; "Crea una slide personalizzata dal testo"; dicitura nell'e-mail di invio | D-532, D-533, D-534 | F10-01 |
| **F10-03** Dettatura più chiara | Pannello in tre passi, "Interpreta" in evidenza, "Crea la bozza" bloccata se il testo è cambiato, riquadro fisso "Bozza salvata" nel configuratore | D-535 | F10-01 |

Ordine (D-530): F10-01 → F10-02 → F10-03. La fetta del riepilogo e-mail giornaliero (decisioni da D-540) userà le colonne della richiesta speciale dopo l'unione di F10-02.

## Domande aperte

- ⚠️ Invio del testo dettato ad Anthropic: da verificare con Infront prima di accendere `AI_DICTATION` in produzione (D-180, D-531).
