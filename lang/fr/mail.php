<?php

// React Email templates (resources/js/mail). The booking emails read booking_mail.php.
return [
    // The account emails (password reset code, account locked).
    'auth' => [
        'brand' => 'TheraLink',
        'greeting' => 'Bonjour,',
        'sign_off' => 'L’équipe TheraLink',
        'copyright' => '© :year TheraLink. Tous droits réservés.',
    ],
    'reset_code' => [
        'subject' => 'Votre code de vérification TheraLink',
        'code' => 'Votre code de réinitialisation du mot de passe TheraLink est :',
        'expires' => 'Ce code expire dans 10 minutes. Ne le partagez avec personne.',
        'ignore' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.',
    ],
    'account_locked' => [
        'subject' => 'Votre compte TheraLink a été temporairement verrouillé',
        'attempts' => 'Nous avons constaté des tentatives de connexion échouées répétées sur votre compte TheraLink.',
        'locked' => 'Pour votre protection, la connexion a été temporairement verrouillée.',
        'advice' => 'Si c’était vous, attendez quelques minutes et réessayez. Sinon, contactez votre administrateur.',
    ],
    'subscription_receipt' => [
        'title' => 'Paiement reçu',
        'greeting' => 'Bonjour :name,',
        'line' => 'Nous avons bien reçu votre paiement. Votre abonnement court désormais jusqu’au :date.',
        'attached' => 'Votre reçu est joint en PDF.',
    ],
    'case_report' => [
        'subject' => 'Votre rapport de cas TheraLink',
        'title' => 'Votre rapport de cas TheraLink',
        'greeting' => 'Bonjour :name,',
        'attached' => 'Le rapport de cas de :patient est joint en PDF.',
        'private' => 'Veuillez garder ce document médical confidentiel et le conserver en lieu sûr.',
        'sign_off' => 'TheraLink',
    ],
    'neglected_report' => [
        'subject' => 'Rapport TheraLink des cas délaissés de :month',
        'title' => 'Rapport mensuel des cas délaissés',
        'greeting' => 'Bonjour :name,',
        'attached' => 'Vous trouverez ci-joint votre rapport TheraLink des cas délaissés pour :month.',
        'contains' => 'Il contient :count cas sans séance depuis plus de 30 jours, y compris les cas ouverts qui n’ont jamais eu de séance.|Il contient :count cas sans séance depuis plus de 30 jours, y compris les cas ouverts qui n’ont jamais eu de séance.',
        'confidential' => 'Veuillez traiter la pièce jointe comme une information patient confidentielle.',
    ],
    'contact_received' => [
        'subject' => '[Contact TheraLink] :type : :subject',
        'title' => 'Demande de contact TheraLink',
        'warning' => 'Cet e-mail provient du formulaire de contact public de TheraLink. Considérez les liens et coordonnées comme des informations non vérifiées fournies par un visiteur.',
        'submitted' => 'Envoyé le',
        'name' => 'Nom',
        'email' => 'E-mail',
        'phone' => 'Téléphone',
        'phone_missing' => 'Non renseigné',
        'enquiry_type' => 'Type de demande',
        'subject_label' => 'Objet',
        'message' => 'Message',
    ],
];
