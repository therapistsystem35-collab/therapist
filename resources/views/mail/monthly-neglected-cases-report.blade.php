<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Monthly neglected cases report</title>
</head>
<body>
    <p>Hello {{ $therapistName }},</p>
    <p>
        Attached is your TheraLink neglected cases report for {{ $reportMonth->format('F Y') }}.
        It contains {{ $caseCount }} {{ \Illuminate\Support\Str::plural('case', $caseCount) }}
        with no session activity for more than 30 days, including open cases that have never had a session.
    </p>
    <p>Please handle the attachment as confidential patient information.</p>
</body>
</html>
