<?php

declare(strict_types=1);

// Free-form reply to someone who writes to the TheraLink WhatsApp sender. Sent once per sender per
// 24 hours, English and Arabic in one message.
return [
    'auto_reply' => 'Hello, this number only sends TheraLink notifications and cannot read replies. Please contact your therapist directly.',
    'auto_reply_with_therapist' => 'Hello, this number only sends TheraLink notifications and cannot read replies. Please contact your therapist directly on :phone.',
];
