<?php
/**
 * Copia di esempio. In produzione config.php viene generato dal workflow
 * GitHub Actions (deploy-web.yml) a partire dai secrets del repository.
 * config.php NON va mai committato.
 */
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'arrivo',
        'user' => 'arrivo',
        'pass' => '',
    ],
    // URL pubblico del sito, senza slash finale
    'app_url' => 'https://arrivoapp.it',
    // Email che diventa automaticamente super_admin e riceve le notifiche
    'admin_email' => '',
    // Mittente delle email (deve essere una casella del dominio su Aruba)
    'mail_from' => 'noreply@arrivoapp.it',
    'mail_from_name' => 'Arrivo',
    // 'mail' = funzione mail() di PHP; 'log' = scrive le email in api/mail.log (solo test)
    'mail_mode' => 'mail',
    'google' => [
        'client_id' => '',
        'client_secret' => '',
    ],
    'debug' => false,
];
