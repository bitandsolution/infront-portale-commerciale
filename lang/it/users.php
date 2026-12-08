<?php

/*
| Users (M01): texts of the commands, of the e-mails with the access links and of the messages of
| the user management. The texts of the pages are in ui.php (users, profile, access).
*/

return [
    'fields' => [
        'first_name' => 'Nome',
        'last_name' => 'Cognome',
        'email' => 'E-mail',
        'password' => 'Password (almeno 12 caratteri)',
        'password_confirmation' => 'Ripeti la password',
    ],

    'create_admin' => [
        'intro' => "Creazione del primo admin del portale. L'e-mail è il nome utente.",
        'interactive_only' => 'Il comando è solo interattivo: avvialo da un terminale senza --no-interaction.',
        'already_exists' => 'Esiste già un admin: gli altri utenti si creano dal portale, nella pagina Utenti.',
        'invalid' => 'Dati non validi, nessun utente creato:',
        'created' => 'Admin creato: :email',
        'next_steps' => "Al primo accesso il portale chiederà di configurare l'autenticazione a due fattori.",
    ],

    'reset_two_factor' => [
        'not_found' => 'Nessun utente con e-mail :email.',
        'none' => "L'utente :email non ha la verifica in due passaggi configurata: nessuna modifica.",
        'summary' => 'Utente: :name (:email), :role.',
        'confirm' => "Azzerare la verifica in due passaggi? L'utente la riconfigurerà al prossimo accesso e le sue sessioni aperte verranno chiuse.",
        'cancelled' => 'Operazione annullata: nessuna modifica.',
        'done' => 'Verifica in due passaggi azzerata per :email. Al prossimo accesso con la password il portale chiederà di configurarla di nuovo.',
    ],

    // Users of the old system before the go-live (D-229, D-529): users:import and users:send-activations.
    'import' => [
        'file_unreadable' => 'Il file :path non si legge',
        'file_columns' => 'Il file deve avere la riga di intestazione con le colonne: :columns (facoltativa: telefono)',
        'row_invalid' => 'Riga :line non importata: :errors',
        'role_invalid' => 'Riga :line non importata: ruolo «:role» non valido (admin, gestore o agente)',
        'duplicate' => 'Riga :line non importata: l\'e-mail :email è già in una riga precedente del file',
        'created_line' => ':name <:email>, :role',
        'dry_run' => 'Prova senza salvare: nessuna modifica scritta.',
        'created' => 'Utenti creati: :count',
        'existing' => 'E-mail già presenti nel portale, utenti non modificati: :count',
        'anomalies' => 'Righe non importate: :count',
        'no_mail' => 'Nessuna e-mail inviata: i link di attivazione partono con users:send-activations il giorno dell\'avvio.',
    ],

    'activations' => [
        'pending' => 'Utenti in attesa del link di attivazione: :count',
        'dry_run' => 'Prova: nessuna e-mail inviata.',
        'confirm' => 'Inviare il link di attivazione (valido 48 ore) a :count utenti? I link inviati prima smettono di funzionare.',
        'cancelled' => 'Operazione annullata: nessuna e-mail inviata.',
        'sent' => 'Link di attivazione inviati: :count',
    ],

    'access' => [
        'invalid' => "Il link non è più valido: chiedi all'amministratore di inviarne uno nuovo.",
    ],

    'attributes' => [
        'clients_owner_id' => 'agente che riceve i clienti',
    ],

    'errors' => [
        'last_active_admin' => 'Operazione non consentita: deve restare almeno un admin attivo. Nomina prima un altro admin',
        'own_account' => 'Non puoi eseguire questa operazione sul tuo account: per i tuoi dati usa il profilo',
        'inactive' => "L'utente è disattivato: riattivalo prima di procedere",
        'invalid_clients_owner' => 'I clienti si riassegnano solo a un altro agente attivo',
        'two_factor_not_configured' => "L'utente non ha ancora configurato la verifica in due passaggi: invia di nuovo il link di accesso",
        'already_configured' => "L'utente ha già configurato l'accesso: usa il reset della password o della verifica in due passaggi",
    ],

    'toasts' => [
        'created' => 'Utente creato: il link di attivazione è stato inviato a :email',
        'updated' => 'Dati dell\'utente salvati',
        'deactivated' => ':name è stato disattivato',
        'deactivated_with_clients' => ':name è stato disattivato; clienti assegnati a :owner: :count',
        'reactivated' => ':name è stato riattivato',
        'two_factor_reset' => 'Verifica in due passaggi azzerata: il link per configurare di nuovo l\'accesso è stato inviato a :email',
        'password_reset' => 'Password azzerata: il link per sceglierne una nuova è stato inviato a :email',
        'link_sent' => 'Nuovo link di accesso inviato a :email',
        'profile_updated' => 'Dati personali salvati',
        'password_changed' => 'Password aggiornata: le altre sessioni aperte sono state chiuse',
        'password_set' => 'Nuova password impostata: bentornato nel portale',
    ],

    // The e-mails with the access links are in lang/it/mail.php (PR-08).
];
