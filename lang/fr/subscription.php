<?php

declare(strict_types=1);

return [
    'renewal_locked' => 'Le renouvellement ouvre 7 jours avant la fin de votre abonnement actuel.',
    'renewal_locked_until' => 'Le renouvellement ouvre le :date à :time, 7 jours avant la fin de votre abonnement actuel.',
    'no_active_subscription' => 'Aucun abonnement actif n’a été trouvé.',
    'nothing_to_cancel' => 'Aucun abonnement actif à annuler.',
    'already_cancelled' => 'Cet abonnement a déjà été annulé.',

    // Checkout
    'checkout_contact_us' => 'Le paiement en ligne n’est pas disponible pour le moment. Veuillez nous contacter pour renouveler ou changer d’offre.',
    'checkout_busy' => 'Un paiement est déjà en préparation. Veuillez patienter un instant et réessayer.',
    'payment_in_progress' => 'Vous avez un paiement en cours. Poursuivez ce paiement ou réessayez dans une heure.',
    'payment_just_confirmed' => 'Votre paiement précédent vient d’être confirmé et votre abonnement est à jour. Aucun nouveau paiement n’a été lancé.',
    'payment_received_not_applied' => 'Nous avons reçu votre paiement précédent, mais votre abonnement n’a pas été mis à jour. Aucun nouveau paiement n’a été lancé. Veuillez nous contacter.',

    // Message after returning from Whish
    'whish_return' => [
        'awaiting' => 'Merci. Votre abonnement sera activé dès que Whish aura confirmé le paiement (en général quelques secondes). Actualisez la page s’il n’est pas encore actif.',
        'confirmed' => 'Paiement confirmé. Votre abonnement est actif.',
        'not_applied' => 'Nous avons reçu votre paiement, mais votre abonnement n’a pas été mis à jour. Veuillez nous contacter.',
        'not_completed' => 'Le paiement n’a pas abouti. Vous pouvez réessayer depuis la page d’abonnement.',
    ],

    // Therapist notifications
    'notice' => [
        'confirmed' => [
            'title' => 'Paiement confirmé',
            'message' => 'Nous avons reçu :amount pour l’offre :plan. Votre abonnement court désormais jusqu’au :date. Référence : :reference. Le reçu se trouve dans l’historique de votre abonnement.',
        ],
        'admin_review' => [
            'title' => 'Paiement à rembourser ou à vérifier manuellement',
            'message' => ':name a payé :amount mais l’abonnement n’a pas été modifié. Référence : :reference. Ouvrez Whish Pay pour actualiser ou rembourser.',
        ],
        'payment_amount_unverified' => [
            'title' => 'Le montant d’un paiement Whish doit être vérifié',
            'message' => 'Whish a signalé le paiement :reference de :amount, mais sa réponse ne précisait ni le montant ni la devise. Aucun jour d’abonnement n’a été ajouté. Vérifiez le paiement et utilisez Appliquer maintenant une fois que Whish renvoie un montant et une devise concordants.',
        ],
        'payment_not_applied' => [
            'title' => 'Paiement reçu mais non appliqué',
            'message' => 'Nous avons reçu votre paiement (référence :reference), mais votre abonnement avait déjà été mis à jour par un autre paiement ; celui-ci n’a donc pas été appliqué. Veuillez nous contacter.',
        ],
        'activation_failed' => [
            'title' => 'Paiement reçu, abonnement non activé',
            'message' => 'Nous avons reçu votre paiement (référence :reference), mais votre abonnement n’a pas pu être activé. Veuillez nous contacter.',
        ],
        'payment_plan_changed' => [
            'title' => 'Paiement reçu mais non appliqué',
            'message' => 'Nous avons reçu votre paiement (référence :reference), mais un administrateur a modifié votre abonnement après le début de ce paiement ; il n’a donc pas été appliqué. Veuillez nous contacter.',
        ],
        'admin_unknown' => [
            'title' => 'Un paiement n’a pas pu être confirmé',
            'message' => 'Nous n’avons pas pu confirmer si :name a payé :amount. Référence : :reference. Vérifiez dans Whish Pay.',
        ],
        'expiring' => [
            'title' => 'Votre abonnement expire dans :days jours',
            'message' => 'Votre abonnement expire dans :days jours, le :date.',
        ],
        'expiring_tomorrow' => [
            'title' => 'Votre abonnement expire demain',
            'message' => 'Votre abonnement expire demain (:date). Renouvelez-le maintenant pour garder votre accès.',
        ],
        'expired' => [
            'title' => 'Abonnement expiré',
            'message' => 'Votre abonnement a expiré le :date. Renouvelez-le maintenant.',
        ],
    ],
    'months' => '{1} 1 mois|[2,*] :count mois',
    'apply_not_possible' => 'Il ne reste rien à appliquer pour ce paiement.',
    'apply_not_paid' => 'Whish n’indique pas ce paiement comme réussi.',
    'receipt_subject' => 'Paiement reçu : votre reçu TheraLink',
    'read_only' => 'Votre abonnement est terminé. Renouvelez-le pour ajouter ou modifier des dossiers.',
];
