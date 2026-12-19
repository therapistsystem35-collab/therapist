<?php

return [
    'greeting' => 'Hello :name,',
    'minutes' => ':count min',
    'detail_when' => 'When',
    'detail_duration' => 'Length',
    'detail_location' => 'Location',
    'detail_patient' => 'Patient',
    'new' => 'New patient',
    'returning' => 'Returning patient',
    'confirmed' => [
        'subject' => ':patient booked an appointment on :date at :time',
        'line' => ':patient booked an appointment on :date at :time at :location. Check your calendar.',
        'button' => 'Open calendar',
    ],
    'request' => [
        'subject' => ':patient wants to book an appointment on :date at :time',
        'line' => ':patient wants to book an appointment on :date at :time at :location. Contact them to confirm, then accept or reject the request.',
        'button' => 'Review the request',
    ],
    'changed' => [
        'subject' => ':patient moved the appointment to :date at :time',
        'line' => ':patient moved the appointment to :date at :time at :location.',
        'button' => 'Open your calendar',
    ],
    'cancelled' => [
        'subject' => ':patient cancelled the appointment on :date at :time',
        'line' => ':patient cancelled the appointment on :date at :time at :location.',
        'button' => 'Open your calendar',
    ],
    // In-app only (spec 15.2, edge 33). :count is booking.link_pause_at.
    'link_paused' => [
        'title' => 'Your booking link is paused',
        'line' => ':count or more booking requests are waiting, so new patient requests are paused. Returning patients can still book. Answer some in Booking requests on your Appointments page and the link opens again.',
    ],
    // In-app only (spec 12.1). A request the patient cancelled while it was still waiting.
    'request_cancelled' => [
        'subject' => ':patient cancelled their booking request for :date at :time',
        'line' => ':patient cancelled their booking request for :date at :time.',
    ],
    // In-app only. booking_confirmed did not reach a new patient (Meta refused it or reported it failed).
    // :name is the patient's first name.
    'confirmation_failed' => [
        'subject' => 'A booking confirmation was not delivered',
        'line' => 'We could not deliver the confirmation to :name. Please contact them.',
    ],
    // In-app only, once per request, when less than booking.expiry_nudge_minutes are left. :expires is a time.
    'expiring' => [
        'subject' => 'A booking request expires soon',
        'line' => ':patient\'s booking request for :date at :time expires at :expires. Accept or reject it before then in Booking requests on your Appointments page.',
    ],
    // In-app only, when a request closes unanswered.
    'expired' => [
        'subject' => 'A booking request expired',
        'line' => ':patient\'s booking request for :date at :time expired before it was answered. The patient sees that the clinic could not confirm it.',
    ],
    // Fallbacks when a request has no name to show.
    'proposal_accepted' => [
        'subject' => ':patient confirmed your proposed time: :date at :time',
        'line' => ':patient confirmed the time you proposed: :date at :time at :location. It is in your calendar.',
        'button' => 'Open calendar',
    ],
    'proposal_declined' => [
        'subject' => ':patient declined your proposed time',
        'line' => ':patient declined the time you proposed for their request on :date at :time. The request is closed and the time is free again.',
    ],
    'proposal_expired' => [
        'subject' => 'A proposed time expired',
        'line' => ':patient did not answer the time you proposed for their request on :date at :time. The request is closed and the time is free again.',
    ],
    'proposal_not_sent' => [
        'subject' => 'The time you proposed to :patient is no longer free',
        'line' => 'The time you proposed to :patient (:date at :time) was taken before the message went out, so nothing was sent. The request is waiting for you again: accept it, reject it or propose another time.',
        'button' => 'Review the request',
    ],
    'a_patient' => 'A patient',
    'the_patient' => 'the patient',
    'message_failed' => [
        'subject' => 'A booking message was not delivered',
        'line' => 'We could not deliver a WhatsApp message to :name about their booking. Please contact them.',
    ],
    'message_not_sent' => [
        'subject' => 'A message to :patient was not sent: please call',
        'line' => 'The WhatsApp message to :patient (:date at :time) could not be sent in time, so nothing was sent. Please call the patient.',
        'button' => 'Open the request',
    ],
];
