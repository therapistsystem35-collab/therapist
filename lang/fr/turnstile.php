<?php

// The Cloudflare Turnstile bot check (React: lib/auth/useTurnstile.ts).
return [
    // On the submit button until the check is done (booking pages).
    'checking' => 'Vérification…',
    // Said once when the button is pressed before the check is done: nothing to do, it sends by itself.
    'held' => 'Un instant. Vos informations seront envoyées dès la fin de la vérification.',
    'interactive' => 'Veuillez effectuer la vérification ci-dessus pour continuer.',
    'expired' => 'La vérification a expiré. Nouvelle vérification…',
    'failed' => 'Nous n’avons pas pu vérifier que vous êtes une personne. Appuyez sur Réessayer. Si le problème persiste, vérifiez votre connexion et rechargez la page.',
    'try_again' => 'Réessayer',
];
