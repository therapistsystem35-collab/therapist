THERALINK CONTACT ENQUIRY

This email originated from the public TheraLink contact form. Treat links and contact details as unverified visitor-provided information.

Submitted: {{ $submission->submittedAt->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s T') }}
Name: {{ $submission->name }}
Email: {{ $submission->email }}
Phone: @phoneDisplay($submission->phone, 'Not provided')
Enquiry type: {{ $submission->enquiryType->label() }}
Subject: {{ $submission->subject }}

Message:
{{ $submission->message }}
