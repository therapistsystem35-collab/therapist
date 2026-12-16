<?php

declare(strict_types=1);

return [
    'renewal_locked' => 'Renewal opens 7 days before your current plan ends.',
    'renewal_locked_until' => 'Renewal opens on :date at :time, 7 days before your current plan ends.',
    'no_active_subscription' => 'No active plan subscription was found.',
    'nothing_to_cancel' => 'No active plan subscription to cancel.',
    'already_cancelled' => 'This subscription has already been cancelled.',

    // Checkout
    'checkout_contact_us' => 'Online payment is not available right now. Please contact us to renew or change your plan.',
    'checkout_busy' => 'A checkout is already being prepared. Please wait a moment and try again.',
    'payment_in_progress' => 'You have a payment in progress. Continue that payment, or try again in an hour.',
    'payment_just_confirmed' => 'Your previous payment was just confirmed and your plan is updated. No new payment was started.',
    'payment_received_not_applied' => 'We received your previous payment but your plan was not updated. No new payment was started. Please contact us.',

    // Message after returning from Whish
    'whish_return' => [
        'awaiting' => 'Thank you. Your plan will activate once Whish confirms the payment (usually a few seconds). Refresh if it is not active yet.',
        'confirmed' => 'Payment confirmed. Your plan is active.',
        'not_applied' => 'We received your payment but your plan was not updated. Please contact us.',
        'not_completed' => 'Payment was not completed. You can try again from the subscription page.',
    ],

    // Therapist notifications
    'notice' => [
        'confirmed' => [
            'title' => 'Payment confirmed',
            'message' => 'We received :amount for the :plan plan. Your plan now runs until :date. Reference: :reference. The receipt is in your subscription history.',
        ],
        'admin_review' => [
            'title' => 'Payment needs a refund or a manual check',
            'message' => ':name paid :amount but the plan was not changed. Reference: :reference. Open Whish Pay to refresh or refund.',
        ],
        'payment_amount_unverified' => [
            'title' => 'Whish payment needs amount verification',
            'message' => 'Whish reported payment :reference for :amount, but its response omitted the amount or currency. No subscription days were added. Review the payment and use Apply now after Whish returns matching amount and currency.',
        ],
        'payment_not_applied' => [
            'title' => 'Payment received but not applied',
            'message' => 'We received your payment (reference :reference), but your plan was already updated by another payment, so this one was not applied. Please contact us.',
        ],
        'activation_failed' => [
            'title' => 'Payment received, plan not activated',
            'message' => 'We received your payment (reference :reference), but your plan could not be activated. Please contact us.',
        ],
        'payment_plan_changed' => [
            'title' => 'Payment received but not applied',
            'message' => 'We received your payment (reference :reference), but an administrator changed your plan after this payment was started, so it was not applied. Please contact us.',
        ],
        'admin_unknown' => [
            'title' => 'A payment could not be confirmed',
            'message' => 'We could not confirm whether :name paid :amount. Reference: :reference. Check it in Whish Pay.',
        ],
        'expiring' => [
            'title' => 'Subscription Expiring in :days Days',
            'message' => 'Your subscription expires in :days days on :date.',
        ],
        'expiring_tomorrow' => [
            'title' => 'Subscription Expiring Tomorrow',
            'message' => 'Your subscription expires tomorrow (:date). Renew now to avoid losing access.',
        ],
        'expired' => [
            'title' => 'Subscription Expired',
            'message' => 'Your subscription expired on :date. Renew now.',
        ],
    ],
    'months' => '{1} 1 month|[2,*] :count months',
    'apply_not_possible' => 'This payment has nothing left to apply.',
    'apply_not_paid' => 'Whish does not report this payment as successful.',
    'receipt_subject' => 'Payment received: your TheraLink receipt',
    'read_only' => 'Your plan has ended. Renew to add or change records.',
];
