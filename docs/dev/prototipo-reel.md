# Prototipo: reel della proposta approvata

Prototipo per la demo a Infront del 14/12/2026, **fuori dal perimetro della 1.0**: nessuna decisione nel registro, nessuna voce in pianificazione. Vive sul branch `proto/reel-proposta` e resta spento se `REEL_ENABLED` non è `true`.

## Cosa fa

Dal dettaglio di un gruppo approvato, il pannello "Reel della proposta" genera in coda (`documents`) un video MP4 16:9 di circa 45 secondi, sulla variante approvata (quella scelta dal cliente, oppure l'unica):

1. intro con la clip emozionale, logo e nome del cliente, numero di proposta e stagione;
2. club della proposta con loghi e livello di partnership;
3. KPI del network (tifosi, spettatori allo stadio, audience live) dai KPI della stagione;
4. una scena per ogni format LED venduto, sulla clip del format, con minuti, spot e partite per club;
5. KPI di campagna (mesi, partite, spot, top match);
6. recap su fondo bianco con il totale finale (IVA esclusa);
7. chiusura sul logo Infront della clip emozionale, con il suo audio come colonna sonora.

I dati vengono dalla versione congelata, mai ricalcolati. Le scritte sono pagine HTML disegnate dal Chromium dei documenti (font Interstate di `DOCUMENT_FONTS_PATH`) e montate con ffmpeg.

## Codice

- `config/reel.php`, `lang/it/reel.php`, vista `resources/views/reels/scene.blade.php`
- `App\Domain\Reels`: `ReelScript`, `ReelClub`, `ReelScriptBuilder`, `ReelRenderer`, `ReelStore`, `ReelGenerator`
- job `GenerateReel`, controller `Reels\ProposalReelController` (rotte `proposals.groups.reel.store` e `.show`, solo con `REEL_ENABLED`), `Support\Reels\ReelPresenter`, componente `proposals/ReelPanel`
- comando `demo:reel {numero}` (solo sviluppo)
- i video stanno in `storage/app/private/reels`, fuori da `stored_files`

## Sulla VM

ffmpeg è già nell'immagine Sail. Le clip sono quelle della cartella `docs/video` di Antonio; vanno copiate in `storage/app/reel-clips` con i nomi originali (vedi `config/reel.php`).

```bash
grep -q '^REEL_ENABLED=' .env || echo 'REEL_ENABLED=' >> .env
grep -q '^REEL_CLIPS_PATH=' .env || echo 'REEL_CLIPS_PATH=' >> .env
sed -i 's#^REEL_ENABLED=.*#REEL_ENABLED=true#; s#^REEL_CLIPS_PATH=.*#REEL_CLIPS_PATH=/var/www/html/storage/app/reel-clips#' .env
./vendor/bin/sail artisan config:clear
./vendor/bin/sail artisan demo:reel 209
```
