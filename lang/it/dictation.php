<?php

/*
 * Dictation of a new proposal (demo prototype, branch demo/dettatura-ai).
 */
return [
    'ui' => [
        'title' => 'Detta la proposta',
        'badge' => 'AI · anteprima',
        'intro' => 'Parla o scrivi la proposta: cliente, club, pacchetto, LED, hospitality e periodo. Il portale compila il configuratore e tu controlli prima di salvare.',
        'field' => 'Proposta dettata',
        'placeholder' => 'Es. «Birra Aurora, Udinese e Lazio, pacchetto Premium, LED Jumbo un minuto, 2 posti hospitality Premium, da ottobre a fine stagione»',
        'listen' => 'Detta',
        'stop' => 'Ferma',
        'listening' => 'Ti ascolto…',
        'no_speech' => 'Questo browser non supporta la dettatura: scrivi la proposta nel campo (in Chrome o Edge puoi usare il microfono).',
        'mic_denied' => 'Il microfono non è disponibile: controlla il permesso del browser oppure scrivi la proposta.',
        'interpret' => 'Interpreta',
        'interpreting' => 'Sto interpretando…',
        'result_title' => 'Ho capito così',
        'client' => 'Cliente',
        'season' => 'Stagione',
        'period' => 'Periodo',
        'clubs' => 'Club',
        'none' => 'non riconosciuto',
        'nothing' => 'nessun elemento',
        'notes' => 'Da controllare',
        'create' => 'Crea la bozza',
        'creating' => 'Creo la bozza…',
        'retry' => 'Ridetta',
        'check' => 'La bozza si apre al passo «Configurazione per club»: prezzi, residui e partite li calcola il portale come sempre.',
        'mode_ai' => 'Interpretata con Claude (AI)',
        'mode_simulated' => 'Interpretazione simulata, senza AI',
        'needs_client' => 'Per creare la bozza serve un cliente tra i tuoi: ridetta indicandolo oppure sceglilo qui sotto.',
    ],
    'sources' => [
        'claude' => 'Interpretata con Claude (AI)',
        'simulated' => 'Interpretazione simulata, senza AI',
    ],
    'lines' => [
        'tier' => 'Pacchetto :name',
        'led' => 'LED :format, :duration a partita',
        'seats' => ':count posti hospitality :variant',
        'period' => 'dal :from al :to',
    ],
    'notes' => [
        'no_client' => 'Nessun cliente riconosciuto tra i tuoi clienti.',
        'club_not_sellable' => ':club non è tra i club vendibili della stagione.',
        'no_clubs' => 'Nessun club vendibile riconosciuto.',
        'period_reset' => 'Il periodo detto non è valido: uso quello predefinito della stagione.',
        'tier_unavailable' => ':club: il pacchetto richiesto non è in vendita.',
        'format_unavailable' => ':club: il format LED richiesto non è in vendita.',
        'led_capped' => ':club: LED ridotto a :duration per il residuo disponibile.',
        'seats_unavailable' => ':club: la variante hospitality richiesta non è in vendita.',
        'seats_capped' => ':club: posti hospitality ridotti a :count per il massimo o il residuo.',
        'club_empty' => ':club: nessun elemento riconosciuto, da configurare.',
    ],
    'toasts' => [
        'created' => 'Bozza n. :number creata dalla dettatura: controlla la configurazione',
        'clubs_not_saved' => 'Bozza n. :number creata con cliente e periodo; i club dettati non sono più disponibili, scegli i club',
        'expired' => 'La dettatura non è più disponibile: ripetila',
    ],
];
