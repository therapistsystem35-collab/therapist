<?php

return [
    'greeting' => 'Bonjour :name,',
    'minutes' => ':count min',
    'detail_when' => 'Quand',
    'detail_duration' => 'Durée',
    'detail_location' => 'Lieu',
    'detail_patient' => 'Patient',
    'new' => 'Nouveau patient',
    'returning' => 'Patient connu',
    'confirmed' => [
        'subject' => ':patient a réservé un rendez-vous le :date à :time',
        'line' => ':patient a réservé un rendez-vous le :date à :time à :location. Consultez votre agenda.',
        'button' => 'Ouvrir l’agenda',
    ],
    'request' => [
        'subject' => ':patient souhaite réserver un rendez-vous le :date à :time',
        'line' => ':patient souhaite réserver un rendez-vous le :date à :time à :location. Contactez cette personne pour confirmer, puis acceptez ou refusez la demande.',
        'button' => 'Voir la demande',
    ],
    'changed' => [
        'subject' => ':patient a déplacé le rendez-vous au :date à :time',
        'line' => ':patient a déplacé le rendez-vous au :date à :time à :location.',
        'button' => 'Ouvrir votre agenda',
    ],
    'cancelled' => [
        'subject' => ':patient a annulé le rendez-vous du :date à :time',
        'line' => ':patient a annulé le rendez-vous du :date à :time à :location.',
        'button' => 'Ouvrir votre agenda',
    ],
    // In-app only (spec 15.2, edge 33). :count is booking.link_pause_at.
    'link_paused' => [
        'title' => 'Votre lien de réservation est en pause',
        'line' => 'Au moins :count demandes de réservation sont en attente ; les demandes de nouveaux patients sont donc suspendues. Les patients connus peuvent toujours réserver. Répondez à certaines demandes dans Demandes de réservation sur votre page Rendez-vous et le lien se rouvrira.',
    ],
    // In-app only (spec 12.1). A request the patient cancelled while it was still waiting.
    'request_cancelled' => [
        'subject' => ':patient a annulé sa demande de réservation du :date à :time',
        'line' => ':patient a annulé sa demande de réservation du :date à :time.',
    ],
    // In-app only. booking_confirmed did not reach a new patient (Meta refused it or reported it failed).
    // :name is the patient's first name.
    'confirmation_failed' => [
        'subject' => 'Une confirmation de réservation n’a pas été remise',
        'line' => 'Nous n’avons pas pu remettre la confirmation à :name. Veuillez contacter cette personne.',
    ],
    // In-app only, once per request, when less than booking.expiry_nudge_minutes are left. :expires is a time.
    'expiring' => [
        'subject' => 'Une demande de réservation expire bientôt',
        'line' => 'La demande de réservation de :patient pour le :date à :time expire à :expires. Acceptez-la ou refusez-la avant dans Demandes de réservation sur votre page Rendez-vous.',
    ],
    // In-app only, when a request closes unanswered.
    'expired' => [
        'subject' => 'Une demande de réservation a expiré',
        'line' => 'La demande de réservation de :patient pour le :date à :time a expiré sans réponse. Le patient voit que la clinique n’a pas pu la confirmer.',
    ],
    // Fallbacks when a request has no name to show.
    'proposal_accepted' => [
        'subject' => ':patient a confirmé le créneau proposé : le :date à :time',
        'line' => ':patient a confirmé le créneau que vous avez proposé : le :date à :time à :location. Il figure dans votre agenda.',
        'button' => 'Ouvrir l’agenda',
    ],
    'proposal_declined' => [
        'subject' => ':patient a refusé le créneau proposé',
        'line' => ':patient a refusé le créneau que vous avez proposé pour sa demande du :date à :time. La demande est close et le créneau est de nouveau libre.',
    ],
    'proposal_expired' => [
        'subject' => 'Un créneau proposé a expiré',
        'line' => ':patient n’a pas répondu au créneau que vous avez proposé pour sa demande du :date à :time. La demande est close et le créneau est de nouveau libre.',
    ],
    'proposal_not_sent' => [
        'subject' => 'Le créneau proposé à :patient n’est plus libre',
        'line' => 'Le créneau proposé à :patient (le :date à :time) a été pris avant l’envoi du message ; rien n’a donc été envoyé. La demande vous attend à nouveau : acceptez-la, refusez-la ou proposez un autre créneau.',
        'button' => 'Voir la demande',
    ],
    'a_patient' => 'Un patient',
    'the_patient' => 'le patient',
    'message_failed' => [
        'subject' => 'Un message de réservation n’a pas été remis',
        'line' => 'Nous n’avons pas pu remettre un message WhatsApp à :name au sujet de sa réservation. Veuillez contacter cette personne.',
    ],
    'message_not_sent' => [
        'subject' => 'Un message à :patient n’a pas été envoyé : veuillez appeler',
        'line' => 'Le message WhatsApp à :patient (le :date à :time) n’a pas pu être envoyé à temps ; rien n’a donc été envoyé. Veuillez appeler le patient.',
        'button' => 'Ouvrir la demande',
    ],
];
