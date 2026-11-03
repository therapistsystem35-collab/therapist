<?php

// React Email templates (resources/js/mail). The booking emails read booking_mail.php.
return [
    'contact_submission' => [
        'subject' => 'New TheraLink website contact submission',
        'title' => 'New website contact submission',
        'name' => 'Name',
        'email' => 'Email',
        'message' => 'Message',
    ],
    'contact_received' => [
        'subject' => '[TheraLink Contact] :type — :subject',
        'title' => 'TheraLink contact enquiry',
        'warning' => 'This email originated from the public TheraLink contact form. Treat links and contact details as unverified visitor-provided information.',
        'submitted' => 'Submitted',
        'name' => 'Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'phone_missing' => 'Not provided',
        'enquiry_type' => 'Enquiry type',
        'subject_label' => 'Subject',
        'message' => 'Message',
    ],
];
