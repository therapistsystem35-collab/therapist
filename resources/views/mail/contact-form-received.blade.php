<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TheraLink contact enquiry</title>
</head>
<body style="margin:0;padding:24px;background:#EBF5EE;font-family:Arial,Helvetica,sans-serif;color:#1F2A37;">
    <div style="max-width:640px;margin:0 auto;overflow:hidden;border:1px solid #E5E7EB;border-radius:12px;background:#FFFFFF;">
        <div style="padding:20px 24px;border-bottom:4px solid #4CAF93;background:#207FBF;">
            <h1 style="margin:0;color:#FFFFFF;font-size:20px;line-height:1.35;">TheraLink contact enquiry</h1>
        </div>
        <div style="padding:24px;">
            <p style="margin:0 0 20px;padding:12px 14px;border-left:4px solid #207FBF;background:#EAF5FA;color:#1F2A37;font-size:14px;line-height:1.55;">
                This email originated from the public TheraLink contact form. Treat links and contact details as unverified visitor-provided information.
            </p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;line-height:1.5;">
                <tr>
                    <td style="width:145px;padding:8px 12px 8px 0;color:#6B7280;vertical-align:top;">Submitted</td>
                    <td style="padding:8px 0;color:#1F2A37;">{{ $submission->submittedAt->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s T') }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px 8px 0;color:#6B7280;vertical-align:top;">Name</td>
                    <td style="padding:8px 0;color:#1F2A37;">{{ $submission->name }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px 8px 0;color:#6B7280;vertical-align:top;">Email</td>
                    <td style="padding:8px 0;color:#1F2A37;overflow-wrap:anywhere;">{{ $submission->email }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px 8px 0;color:#6B7280;vertical-align:top;">Phone</td>
                    <td style="padding:8px 0;color:#1F2A37;">@phoneDisplay($submission->phone, 'Not provided')</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px 8px 0;color:#6B7280;vertical-align:top;">Enquiry type</td>
                    <td style="padding:8px 0;color:#1F2A37;">{{ $submission->enquiryType->label() }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px 8px 0;color:#6B7280;vertical-align:top;">Subject</td>
                    <td style="padding:8px 0;color:#1F2A37;">{{ $submission->subject }}</td>
                </tr>
            </table>

            <div style="margin-top:20px;padding:16px;border:1px solid #E5E7EB;border-radius:12px;background:#F9FAFB;">
                <p style="margin:0 0 8px;color:#6B7280;font-size:13px;font-weight:bold;text-transform:uppercase;letter-spacing:.06em;">Message</p>
                <p style="margin:0;color:#1F2A37;font-size:14px;line-height:1.65;white-space:pre-wrap;overflow-wrap:anywhere;">{{ $submission->message }}</p>
            </div>
        </div>
    </div>
</body>
</html>
