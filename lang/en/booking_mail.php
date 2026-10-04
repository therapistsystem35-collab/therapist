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
        'line' => ':patient booked an appointment on :date at :time at :location. It\'s in your calendar.',
        'button' => 'Open your calendar',
    ],
    'request' => [
        'subject' => ':patient wants to book an appointment on :date at :time',
        'line' => ':patient wants to book an appointment on :date at :time at :location. Contact them to confirm, then accept or reject the request.',
        'button' => 'Review the request',
    ],
    'cancelled' => [
        'subject' => ':patient cancelled the appointment on :date at :time',
        'line' => ':patient cancelled the appointment on :date at :time at :location.',
        'button' => 'Open your calendar',
    ],
];
