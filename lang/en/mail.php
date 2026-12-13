<?php

// React Email templates (resources/js/mail). The booking emails read booking_mail.php.
return [
    // The account emails (password reset code, account locked).
    'auth' => [
        'brand' => 'TheraLink',
        'greeting' => 'Hello,',
        'sign_off' => '— The TheraLink Team',
        'copyright' => '© :year TheraLink. All rights reserved.',
    ],
    'reset_code' => [
        'subject' => 'Your TheraLink Verification Code',
        'code' => 'Your TheraLink password reset code is:',
        'expires' => 'This code expires in 10 minutes. Do not share it with anyone.',
        'ignore' => 'If you did not request this, ignore this message.',
    ],
    'account_locked' => [
        'subject' => 'Your TheraLink account was temporarily locked',
        'attempts' => 'We noticed repeated failed login attempts on your TheraLink account.',
        'locked' => 'For your protection, sign-in has been temporarily locked.',
        'advice' => 'If this was you, wait a few minutes and try again. If not, contact your administrator.',
    ],
    'subscription_receipt' => [
        'title' => 'Payment received',
        'greeting' => 'Hello :name,',
        'line' => 'We received your payment. Your plan now runs until :date.',
        'attached' => 'Your receipt is attached as a PDF.',
    ],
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
