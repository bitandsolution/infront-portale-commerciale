# Fetta F7 — M09 Documenti: elenco delle PR

Stato: ✅ **completata il 6/12/2026** (D-514…D-520; PR #148…#154). Sviluppo dal 6/12/2026, in anticipo sul calendario (F7 era prevista dall'11/3/2027). Demo spostata alla settimana del 14/12/2026 con un'etichetta nuova da `main` (D-515).
Riferimenti: `docs/specs/spec-M09-generazione-documentale.md`, `docs/specs/spec-M08-contenuti-kpi.md`, `docs/layout-dinamici.md` (§3, §4.2–§4.7, §4.10, §6), progettazione-tecnica §5.3.5 e §5.5, `docs/dev/pr-f6.md`, D-108, D-111, D-120, D-124, D-202…D-205, D-250, D-251, D-258, D-310, D-486, D-490…D-513.

## Cosa c'è già su `main`

| Spec M09 | Stato nel codice |
|---|---|
| F-01 Generazione all'approvazione e a ogni nuova versione | ✅ DM-04, F5-04: `RequestDocument`, job `GenerateDocument`, `DocumentGenerator` |
| F-02 Composizione | ✅ DM-02: `DocumentComposer` (M08-CA1…CA4) |
| F-03 Layout dinamici | ✅ Copertina, recap network e club, simulazione LED, slide composta; dalla F7-02…F7-04 i sei layout KPI (D-486) |
| F-04 Ottimizzazione per il web | ✅ S1: JPEG q85, qpdf, linearizzazione, sottoinsieme dei font (**M09-CA4**). Dalla F7-05b il JPEG q85 è un derivato fatto una volta e riusato (D-310): rigenerazione della demo da 1,64 a 1,10 s. Controlli lasciati come sono: il tempo è di `qpdf --check`, che verifica le immagini |
| F-05 Archivio | ✅ Un documento corrente per gruppo; dalla F7-05a quelli di una versione superata scaricabili da chi vede il gruppo, quelli sostituiti da una rigenerazione solo dall'admin (D-519) |
| F-06 Download | ✅ `DocumentPolicy::download` (agente solo dei propri gruppi) |
| F-07 Rigenerazione | ✅ Admin, documento precedente "sostituito" (D-205) |
| RB-09 Nome del file | ✅ `DocumentBuilder::fileName()` |
| RB-10 "n.d." | ✅ Nei sei layout KPI, testo da `layout_texts` (D-520) |
| Snapshot e `page_model` | ✅ F6-03, F6-04 (`kpi_snapshot` `version` 2, `kpi_warnings`, `coverage_warnings`) |
| E-mail dopo il documento (D-221) | ✅ F5-06 |
| Testi fissi (`layout_texts`, D-202) | ❌ I testi del recap stanno in `lang/it/documents.php` |

## PR

| PR | Contenuto | Criteri e decisioni | Dipende da |
|---|---|---|---|
| **F7-00** Piano e decisioni | Registro D-514…D-520, questo file, `docs/pianificazione.md`, `docs/README.md` | — | — |
| **F7-01** Testi dei layout e "n.d." | Tabella `layout_texts` (`layout_code`, `key`, `language`, `body`, UQ sui primi tre) e `LayoutTexts` (lettura con il predefinito se la riga manca); testi predefiniti dal `ContentSystemDataSeeder`: nota IVA dei recap, nota sulle squadre retrocesse del recap network, frase dei top match del KPI campagna (con i segnaposto), "n.d.", prefisso delle fonti dei KPI club; Action `UpdateLayoutText` con audit `layout_text.updated`; pagina **Contenuti › Testi dei layout** (admin e gestore, solo italiano, testo vuoto rifiutato); i recap leggono nota IVA e nota sulle retrocesse da qui; test di matrice | D-124, D-202, D-518, D-520; layout-dinamici §4.8, §4.10 | — |
| **F7-02** Club coinvolti e KPI network | Layout `involved_clubs` (§4.2: griglia 2×2, 3×3, 4×4 con logo e nome breve, avviso oltre 16 club nel simulatore e nel `page_model`) e `network_kpis` (§4.3: elenco club su 2 colonne fino a 12, somme di tifosi, audience live e spettatori stadio da `ClubKpis::network(tier)`; con la condizione sulla competizione solo i club di quella competizione, D-251; "n.d." se nessun club ha il valore); `text_color` tra le opzioni; anteprima; regressione visiva (2 club, 12 club, valori mancanti, nomi lunghi); `demo:prepare` con le due slide e sfondi di prova | M09 F-03, CA1, CA2; M08 RB-05; D-251, D-486, D-501, D-520 | F7-01 |
| **F7-03** KPI campagna e digital key figures | Layout `campaign_kpis` (§4.4: mesi, periodo, squadre, partite, spot, frase dei top match da `layout_texts`; per competizione con D-251; top match solo dove il KPI esiste, D-036) dai KPI di campagna congelati della versione; layout `digital_figures` (§4.5: tabella club × 5 social, 12 righe per slide, continuazione con lo stesso sfondo, totali solo sull'ultima); conteggio delle pagine di continuazione nel composer, nel simulatore e nei controlli del PDF (M09 §13); `text_color`; regressione visiva | M09 F-03, §9; D-036, D-251, D-486, D-520 | F7-01 |
| **F7-04** KPI club e digital club | Layout `club_kpis` (§4.6: griglia 3×2, valori in `accent_color`, nota delle fonti e dei periodi a piè di pagina) e `digital_club` (§4.7: 5 social, utenti digitali, contatti DEM, totale fanbase digitale, D-517); sfondi di prova disegnati sulla griglia (D-516) anche in `demo:prepare`; opzioni `accent_color` e `text_color`; regressione visiva | M09 F-03, CA7; M08 CA7; D-250, D-516, D-517, D-520 | F7-01 |
| **F7-05** Archivio per versione e pipeline | Documenti delle versioni precedenti scaricabili da chi vede il gruppo con "Versione n · superata", sostituiti da rigenerazione solo admin (D-519); test con il nome di M09-CA5, CA6 e M06-CA9; derivato JPEG q85 delle slide (`FileDerivativeKind` nuovo in `stored_file_derivatives`, fatto una volta e riusato, D-310); controlli del PDF più rapidi senza togliere nessuna verifica (M09 §9) | M09 F-05, RB-03, CA5, CA6; M06-CA9; D-205, D-310, D-519 | — |

Ordine (D-514): F7-01 → F7-02 → F7-03 → F7-04; F7-05 in parallelo. I layout entrano nel menu della libreria come le slide dinamiche esistenti (DM-02) e nel simulatore senza codice in più (stesso `DocumentComposer`).

## Calendario (D-515)

| Date | Lavoro |
|---|---|
| 6/12 | F7-00, avvio di F7-01 |
| 7–10/12 | Sviluppo di F7-01…F7-05 (PR aperte, CI verde), collaudi man mano che sono pronte |
| 2 giorni lavorativi prima della demo | Blocco del codice: etichetta nuova da `main`, `demo:prepare`, prova generale (`docs/dev/prova-generale-demo.md`), nuova istantanea della VM |
| Settimana del 14/12 | Demo. Ciò che non è collaudato entro il blocco resta fuori dall'etichetta |
| Dopo la demo | Dependabot #74 e #104; A2 con il calendario reale (D-355), R0 entro il 15/1/2027 |

## Fuori da F7

- **Prova sullo staging** (S1, D-261): quando lo staging sarà pronto (26/2/2027).
- **Sfondi definitivi** di KPI club e digital club e slide PNG definitive: da Infront entro il 10/3/2027 (D-250, D-258), adattati con le opzioni.
- ❓ **Da chiedere a Infront**: corrispondenza dei KPI aggregati (D-490) e formula del totale fanbase digitale (D-517).
- **F8**: report e dashboard sui documenti (M10).
- Predisposizioni PPTX, web e inglese (M09 F-09…F-11): restano non attive (D-122…D-124).

## Avanzamento

| PR | Esito |
|---|---|
| F7-00 | ✅ Unita (#148) |
| F7-01 | ✅ Unita (#149) |
| F7-02 | ✅ Unita (#150) |
| F7-03 | ✅ Unita (#151) |
| F7-04 | ✅ Unita (#152) |
| F7-05a | ✅ Unita (#153) |
| F7-05b | ✅ Unita (#154) |

Collaudo: #151 e #152 collaudate da Claude il 6/12/2026 in un ambiente cloud con MariaDB 11.8, PHP 8.4, Chromium e qpdf (`demo:prepare`, PDF network e club della demo, anteprime delle 4 slide nuove); trovati e corretti il codice della stagione nei KPI campagna e tre difetti della grafica disegnata della demo. #154 collaudata allo stesso modo (tempi prima e dopo). Da verificare con Antonio: la resa con i font Interstate e con gli sfondi veri di Infront.
