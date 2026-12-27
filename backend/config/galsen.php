<?php

return [
    // Délai (secondes) avant qu'un joueur déconnecté perde la partie.
    'reconnect_seconds' => (int) env('GALSEN_RECONNECT_SECONDS', 60),
    // Un joueur est "en ligne" s'il a donné signe de vie depuis moins de N secondes.
    'online_window_seconds' => 20,

    'chat' => [
        'max_length' => 200,
        'banned' => ['connard', 'connasse', 'salope', 'pute', 'encule', 'fdp', 'ntm', 'batard', 'nique'],
    ],

    'push' => [
        'public' => env('VAPID_PUBLIC_KEY'),
        'private' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:contact@galsen.local'),
    ],

    'clerk' => [
        'publishable_key' => env('CLERK_PUBLISHABLE_KEY'),
        'secret_key' => env('CLERK_SECRET_KEY'),
        // Origines autorisées à émettre des jetons (séparées par des virgules). Vide = origine de la requête.
        'authorized_parties' => array_values(array_filter(array_map('trim', explode(',', (string) env('CLERK_AUTHORIZED_PARTIES', ''))))),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'sender_email' => env('BREVO_SENDER_EMAIL'),
        'sender_name' => env('BREVO_SENDER_NAME', 'GALSEN 25'),
    ],

    'contact_email' => env('GALSEN_CONTACT_EMAIL', 'contact@galsen.local'),

    // Notifications natives (applications Android et iOS) : Firebase Cloud Messaging, API HTTP v1.
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials' => env('FCM_CREDENTIALS_PATH', storage_path('app/firebase-service-account.json')),
    ],

    // Lien profond de l'application (retour de la connexion Google faite dans le navigateur du téléphone).
    'app_scheme' => 'galsen25',

    'two_factor' => [
        'ttl_minutes' => 10,
        'max_attempts' => 5,
        'max_sends' => 3,
        'resend_after_seconds' => 60,
    ],
];
