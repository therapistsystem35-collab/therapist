{{ __('booking_mail.greeting', ['name' => $therapistName]) }}

{{ __('booking_mail.'.$kind.'.line', ['patient' => $patientName, 'date' => $dateLabel, 'time' => $timeLabel, 'location' => $locationName]) }}

{{ __('booking_mail.detail_when') }}: {{ $dateLabel }}, {{ $timeLabel }}
{{ __('booking_mail.detail_duration') }}: {{ __('booking_mail.minutes', ['count' => $durationMin]) }}
{{ __('booking_mail.detail_location') }}: {{ $locationName }}
{{ __('booking_mail.detail_patient') }}: {{ $returning ? __('booking_mail.returning') : __('booking_mail.new') }}

{{ __('booking_mail.'.$kind.'.button') }}: {{ $buttonUrl }}
