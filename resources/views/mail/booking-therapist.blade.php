<!DOCTYPE html>
<html lang="{{ $message->locale ?? app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px;background:#f6f8fa;font-family:Arial,Helvetica,sans-serif;color:#0f2230;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #d9e1e7;border-radius:12px;padding:24px;">
        <p style="margin:0 0 12px;">{{ __('booking_mail.greeting', ['name' => $therapistName]) }}</p>
        <p style="margin:0 0 16px;font-size:16px;"><strong>{{ __('booking_mail.'.$kind.'.line', ['patient' => $patientName, 'date' => $dateLabel, 'time' => $timeLabel, 'location' => $locationName]) }}</strong></p>
        <table role="presentation" style="margin:0 0 20px;font-size:14px;color:#3b4b57;">
            <tr><td style="padding:2px 12px 2px 0;">{{ __('booking_mail.detail_when') }}</td><td>{{ $dateLabel }}, {{ $timeLabel }}</td></tr>
            <tr><td style="padding:2px 12px 2px 0;">{{ __('booking_mail.detail_duration') }}</td><td>{{ __('booking_mail.minutes', ['count' => $durationMin]) }}</td></tr>
            <tr><td style="padding:2px 12px 2px 0;">{{ __('booking_mail.detail_location') }}</td><td>{{ $locationName }}</td></tr>
            <tr><td style="padding:2px 12px 2px 0;">{{ __('booking_mail.detail_patient') }}</td><td>{{ $returning ? __('booking_mail.returning') : __('booking_mail.new') }}</td></tr>
        </table>
        <p style="margin:0 0 8px;"><a href="{{ $buttonUrl }}" style="display:inline-block;background:#0a6c74;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;">{{ __('booking_mail.'.$kind.'.button') }}</a></p>
    </div>
</body>
</html>
