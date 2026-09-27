<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New TheraLink website contact submission</title>
</head>
<body style="margin: 0; background: #f4f7fa; color: #16202a; font-family: Arial, sans-serif;">
    <div style="margin: 0 auto; max-width: 640px; padding: 32px 20px;">
        <div style="border: 1px solid #dbe4ec; border-radius: 12px; background: #ffffff; padding: 28px;">
            <h1 style="margin: 0 0 20px; font-size: 22px; line-height: 1.3;">
                New website contact submission
            </h1>

            <p style="margin: 0 0 8px;"><strong>Name:</strong> {{ $submission->name }}</p>
            <p style="margin: 0 0 24px;">
                <strong>Email:</strong>
                <a href="mailto:{{ $submission->email }}">{{ $submission->email }}</a>
            </p>

            <h2 style="margin: 0 0 8px; font-size: 16px; line-height: 1.4;">Message</h2>
            <div style="white-space: pre-wrap; line-height: 1.6;">{{ $submission->message }}</div>
        </div>
    </div>
</body>
</html>
