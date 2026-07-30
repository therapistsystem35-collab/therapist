Hello {{ $therapistName }},

Attached is your TheraLink neglected cases report for {{ $reportMonth->format('F Y') }}.
It contains {{ $caseCount }} {{ \Illuminate\Support\Str::plural('case', $caseCount) }} with no session activity for more than 30 days, including open cases that have never had a session.

Please handle the attachment as confidential patient information.
