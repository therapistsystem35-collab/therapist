<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New contact enquiry</title>
</head>
<body style="margin:0;padding:24px;background:#EBF5EE;font-family:Arial,Helvetica,sans-serif;color:#1F2A37;">
    <div style="max-width:560px;margin:0 auto;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #D1D5DB;">
        <div style="background:#207FBF;padding:20px 24px;">
            <h1 style="margin:0;color:#FFFFFF;font-size:18px;">New contact enquiry</h1>
        </div>
        <div style="padding:24px;">
            <p style="margin:0 0 16px;color:#6B7280;font-size:14px;">A visitor submitted the contact form on TheraLink.</p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                <tr>
                    <td style="padding:8px 0;color:#6B7280;width:120px;">Name</td>
                    <td style="padding:8px 0;color:#1F2A37;font-weight:bold;">{{ $submission->name }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 0;color:#6B7280;">Email</td>
                    <td style="padding:8px 0;color:#1F2A37;">{{ $submission->email }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 0;color:#6B7280;">Phone</td>
                    <td style="padding:8px 0;color:#1F2A37;">{{ $submission->phone ?: '—' }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 0;color:#6B7280;">Subject</td>
                    <td style="padding:8px 0;color:#1F2A37;">{{ $submission->subject }}</td>
                </tr>
            </table>

            <div style="margin-top:16px;padding:16px;background:#EAF5FA;border-radius:12px;">
                <p style="margin:0 0 8px;color:#6B7280;font-size:13px;">Message</p>
                <p style="margin:0;color:#1F2A37;font-size:14px;line-height:1.6;white-space:pre-line;">{{ $submission->message }}</p>
            </div>
        </div>
    </div>
</body>
</html>
