<?php

// React Email templates (resources/js/mail). The booking emails read booking_mail.php.
return [
    'case_report' => [
        'subject' => 'Your TheraLink case report',
        'title' => 'Your TheraLink case report',
        'greeting' => 'Hello :name,',
        'attached' => 'The case report for :patient is attached as a PDF.',
        'private' => 'Please keep this medical document private and store it securely.',
        'sign_off' => 'TheraLink',
    ],
    'neglected_report' => [
        'subject' => 'TheraLink neglected cases report — :month',
        'title' => 'Monthly neglected cases report',
        'greeting' => 'Hello :name,',
        'attached' => 'Attached is your TheraLink neglected cases report for :month.',
        'contains' => 'It contains :count case with no session activity for more than 30 days, including open cases that have never had a session.|It contains :count cases with no session activity for more than 30 days, including open cases that have never had a session.',
        'confidential' => 'Please handle the attachment as confidential patient information.',
    ],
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
