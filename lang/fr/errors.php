<?php

/**
 * HTTP error and maintenance pages (resources/js/site/pages/ErrorPage.tsx).
 */
return [
    'page_title' => ':code - :heading | :app',

    'pages' => [
        'bad_request' => [
            'heading' => 'Requête invalide',
            'message' => 'La requête n’a pas pu être comprise. Vérifiez l’adresse ou le formulaire et réessayez.',
        ],
        'method_not_allowed' => [
            'heading' => 'Méthode non autorisée',
            'message' => 'Cette page ne peut pas être ouverte de cette façon. Revenez en arrière et utilisez les liens et boutons de l’application.',
        ],
        'gone' => [
            'heading' => 'Page supprimée',
            'message' => 'Cette page a été supprimée et n’est plus disponible.',
        ],
        'payload_too_large' => [
            'heading' => 'Envoi trop volumineux',
            'message' => 'Le fichier ou le formulaire envoyé est trop volumineux. Les fichiers peuvent faire jusqu’à 20 Mo.',
        ],
        'unauthorized' => [
            'heading' => 'Non authentifié',
            'message' => 'Vous devez être connecté pour accéder à cette ressource.',
        ],
        'payment_required' => [
            'heading' => 'Paiement requis',
            'message' => 'L’accès à cette ressource nécessite un paiement ou un abonnement.',
        ],
        'forbidden' => [
            'heading' => 'Accès refusé',
            'message' => 'Vous n’avez pas l’autorisation d’accéder à cette ressource.',
        ],
        'page_expired' => [
            'heading' => 'Page expirée',
            'message' => 'Le jeton de sécurité de cette page a expiré. Actualisez pour continuer. Vous êtes généralement toujours connecté.',
        ],
        'too_many_requests' => [
            'heading' => 'Trop de requêtes',
            'message' => 'Vous avez effectué trop de requêtes. Veuillez patienter un instant avant de réessayer.',
        ],
        'server_error' => [
            'heading' => 'Erreur du serveur',
            'message' => 'Un problème est survenu de notre côté. Nous travaillons à le résoudre. Veuillez réessayer plus tard.',
        ],
        'bad_gateway' => [
            'heading' => 'Le serveur ne répond pas',
            'message' => 'Notre serveur ne répond pas pour le moment. Veuillez réessayer dans un instant.',
        ],
        'service_unavailable' => [
            'heading' => 'Service indisponible',
            'message' => 'Nous sommes temporairement en maintenance. Nous revenons très vite.',
        ],
    ],

    'actions' => [
        'go_to_login' => 'Aller à la connexion',
        'back_to_login' => 'Retour à la connexion',
        'return_to_login' => 'Revenir à la connexion',
        'go_to_dashboard' => 'Aller à votre tableau de bord',
        'sign_out' => 'Se déconnecter',
        'refresh' => 'Actualiser la page',
        'wait_and_retry' => 'Patienter et réessayer',
        'try_again' => 'Réessayer',
    ],

    /*
    | The 404 page (resources/js/site/errors/notFound). Production's 404 is English even on /ar/ URLs, so lang/ar and lang/fr hold
    | the same text on purpose and the rendered page is identical in both languages.
    */
    'not_found' => [
        'title' => '404 - Page Not Found | :app',
        'logo_alt' => 'TheraLink',
        'code' => 'Error 404',
        'heading' => 'This page pulled a muscle.',
        'message' => "The page you are looking for does not exist or has moved. Let's get you back on track.",
        'back_to_home' => 'Back to home',
        'back_to_dashboard' => 'Back to dashboard',
        'go_back' => 'Go back',
        'spine_title' => 'Side view of a human spine with its natural S curve: neck, upper back, lower back, sacrum and tailbone',
        'game_help' => 'Rotate and drag the :count loose :noun back into place.',
        'game_bone' => 'bone',
        'game_bones' => 'bones',
        'game_tip' => 'Tap a bone to turn it. It only fits upright, in its own gap.',
        'game_keys' => 'Keys: R or Space turns, arrows move (Shift for bigger steps), Enter drops, Esc returns it to the tray.',
        'shuffle' => 'Shuffle again',
        'stretch_toggle' => 'Try a :seconds second neck stretch',
        'stretch_title' => 'Neck stretch',
        'seconds' => 'seconds',
        'done' => 'All done. Your neck thanks you.',
        'restart' => 'Start again',
        'steps' => [
            'tilt_right' => ['name' => 'Tilt right', 'text' => 'Slowly tilt your right ear toward your right shoulder.'],
            'tilt_left' => ['name' => 'Tilt left', 'text' => 'Come back to center, then tilt your left ear toward your left shoulder.'],
            'chin' => ['name' => 'Chin to chest', 'text' => 'Gently lower your chin toward your chest and breathe out.'],
            'roll' => ['name' => 'Neck roll', 'text' => 'Lift your head and roll it in a slow, gentle circle.'],
        ],
    ],
];
