<?php

declare(strict_types=1);

// Free-form reply to someone who writes to the TheraLink WhatsApp sender. Sent once per sender per
// 24 hours, English and Arabic in one message (HandleInboundWhatsAppMessageAction); French is kept for parity.
return [
    'auto_reply' => 'Bonjour, ce numéro envoie uniquement des notifications TheraLink et ne peut pas lire les réponses. Veuillez contacter directement votre thérapeute.',
    'auto_reply_with_therapist' => 'Bonjour, ce numéro envoie uniquement des notifications TheraLink et ne peut pas lire les réponses. Veuillez contacter directement votre thérapeute au :phone.',
];
