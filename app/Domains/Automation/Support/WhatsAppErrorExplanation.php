<?php

declare(strict_types=1);

namespace App\Domains\Automation\Support;

use App\Domains\Automation\DTO\WhatsAppErrorExplanationData;
use App\Domains\Automation\DTO\WhatsAppFailedSend;

/**
 * Meta WhatsApp Cloud API error codes in plain language, for the admin WhatsApp Messages page,
 * plus the app's own codes for a message that never reached Meta (WhatsAppFailedSend). Copy, not
 * settings. Meta's own reference: META_REFERENCE_URL. An unknown code gets a generic explanation
 * that still shows the code.
 */
final class WhatsAppErrorExplanation
{
    public const string META_REFERENCE_URL = 'https://developers.facebook.com/docs/whatsapp/cloud-api/support/error-codes';

    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> code => reason, label, explanation, what to do */
    private const array CODES = [
        '131026' => ['not_on_whatsapp', 'Number cannot receive WhatsApp', 'WhatsApp could not deliver the message to this number. The number may not have WhatsApp, may be switched off for a long time, or may be on an old WhatsApp version.', 'Check the phone number with the patient, or contact them another way.'],
        '131049' => ['meta_limited', 'Held back by WhatsApp', 'WhatsApp chose not to deliver this message, to keep the number from receiving too many business messages.', 'No action is needed. Do not resend right away; the next reminder can go through.'],
        '131050' => ['patient_stopped', 'Patient stopped these messages', 'The patient asked WhatsApp to stop messages of this kind from TheraLink.', 'Respect the choice. Remind the patient another way if needed.'],
        '131047' => ['window_closed', 'Message window closed', 'More than 24 hours passed since the patient last wrote, so only approved templates can be sent.', 'Reminders are templates, so this should not happen. Report it if it does.'],
        '131051' => ['unsupported_message', 'Message type not supported', 'WhatsApp does not support this kind of message.', 'Report it: the reminder template may need checking.'],
        '131052' => ['media_failed', 'Media could not be downloaded', 'WhatsApp could not download a file in the message.', 'Report it: reminders carry no files.'],
        '131053' => ['media_failed', 'Media could not be uploaded', 'WhatsApp could not upload a file in the message.', 'Report it: reminders carry no files.'],
        '131056' => ['too_many_to_number', 'Too many messages to this number', 'Too many messages went to the same number in a short time.', 'No action is needed. The app waits and sends later.'],
        '131048' => ['spam_limit', 'Sending limited for spam', 'WhatsApp limited sending because too many recipients reported or blocked messages.', 'Check the quality rating in WhatsApp Manager and slow down sending.'],
        '130429' => ['rate_limit', 'Sending too fast', 'Messages were sent faster than WhatsApp allows.', 'No action is needed. The app waits and sends later.'],
        '80007' => ['rate_limit', 'Account rate limit reached', 'The WhatsApp Business Account reached its rate limit.', 'No action is needed. The app waits and sends later.'],
        '131000' => ['meta_error', 'WhatsApp had a problem', 'Something went wrong on WhatsApp’s side.', 'Try again later. If it keeps happening, check WhatsApp’s status page.'],
        '131005' => ['permission', 'Permission missing', 'The access token is missing a permission WhatsApp needs.', 'Check the system user token in Meta Business settings.'],
        '131008' => ['template_values', 'A message value was missing', 'The message was missing a value the template needs.', 'Report it: the reminder sent fewer values than the template expects.'],
        '131009' => ['template_values', 'A message value was not accepted', 'One of the values in the message was not accepted by WhatsApp.', 'Report it with the details below.'],
        '131016' => ['meta_error', 'WhatsApp is overloaded', 'WhatsApp is temporarily overloaded.', 'Try again later.'],
        '131021' => ['same_number', 'Sent to our own number', 'The message was addressed to the sending number itself.', 'Check the patient’s phone number.'],
        '131030' => ['not_allowed_test', 'Number not on the test list', 'The WhatsApp number is still in test mode and this phone is not on its allowed list.', 'Add the number in WhatsApp Manager, or finish the number’s setup.'],
        '131031' => ['account_locked', 'WhatsApp account locked', 'The WhatsApp Business Account is locked, usually for a policy issue.', 'Open WhatsApp Manager and follow Meta’s instructions.'],
        '131042' => ['payment', 'Payment problem', 'There is a problem with the payment method of the WhatsApp Business Account.', 'Fix the payment method in Meta Business settings.'],
        '131045' => ['number_not_registered', 'Sending number not registered', 'The sending phone number is not registered with WhatsApp.', 'Finish the phone number registration in WhatsApp Manager.'],
        '131057' => ['account_maintenance', 'Account in maintenance', 'The WhatsApp Business Account is in maintenance mode.', 'Wait and try again later.'],
        '132000' => ['template_values', 'Wrong number of values', 'The number of values sent does not match the template.', 'Report it: the template and the app are out of step.'],
        '132001' => ['template_missing', 'Template not found', 'The template does not exist in this language, or is not approved yet.', 'Check the template in WhatsApp Manager.'],
        '132005' => ['template_values', 'Message too long', 'The message became too long once the values were filled in.', 'Report it: a name or address may be unusually long.'],
        '132007' => ['template_policy', 'Template breaks a policy', 'The template content breaks a WhatsApp policy.', 'Check the template in WhatsApp Manager.'],
        '132012' => ['template_values', 'A value has the wrong format', 'A value in the message is not in the format the template expects.', 'Report it with the details below.'],
        '132015' => ['template_paused', 'Template paused', 'WhatsApp paused the template because of low quality.', 'Check the template in WhatsApp Manager.'],
        '132016' => ['template_disabled', 'Template disabled', 'WhatsApp disabled the template.', 'Check the template in WhatsApp Manager and create a new one if needed.'],
        '133010' => ['number_not_registered', 'Sending number not registered', 'The sending phone number is not registered on the WhatsApp Cloud API.', 'Register the number in WhatsApp Manager.'],
        '135000' => ['meta_error', 'Unknown WhatsApp error', 'WhatsApp reported an error without saying more.', 'Try again later. If it keeps happening, report it with the details below.'],
        '190' => ['access_token', 'Access token expired', 'The token TheraLink uses to send WhatsApp messages has expired or is not valid.', 'A developer must create a new system user token and update the server settings.'],
        '368' => ['policy_block', 'Blocked for a policy issue', 'Meta temporarily blocked sending for a policy issue.', 'Open Meta Business settings and follow the instructions there.'],
        '100' => ['bad_request', 'Request not accepted', 'WhatsApp did not accept the request as sent.', 'Report it with the details below.'],
        WhatsAppFailedSend::DEFERRAL_EXPIRED => ['deferral_expired', 'Held back too long', 'The message waited for the send limits and was dropped at its deadline: the code expired, the appointment started, or the notice was no longer useful.', 'No action is needed. If this happens often, check the send limits and Meta quality rating.'],
        WhatsAppFailedSend::INVALID_NUMBER => ['invalid_number', 'Phone number not valid', 'The number on file can\'t receive WhatsApp (invalid format or landline), so nothing was sent.', 'Correct the phone number on the profile.'],
        'held_phone_cap' => ['held_by_app', 'Held: too many to this number', 'This number already got the most booking messages allowed in one hour, so this one waits and is sent when the hour allows.', 'No action is needed.'],
        'held_therapist_cap' => ['held_by_app', 'Held: daily limit for this therapist', 'The therapist reached the daily limit of booking messages, so this one waits for the next day.', 'No action is needed. The admin was alerted.'],
        'suppressed_duplicate' => ['suppressed_by_app', 'Not sent: already sent', 'The same booking message had already gone out, so it was not sent twice.', 'No action is needed.'],
        'suppressed_permanent_failure' => ['suppressed_by_app', 'Not sent: number refused earlier', 'WhatsApp refused this number for good earlier in the same booking request, so no more messages were tried.', 'Call the patient and correct the phone number.'],
        'suppressed_changed_back' => ['suppressed_by_app', 'Not sent: time changed back', 'The time was changed back to what the patient already knew, so nothing was sent.', 'No action is needed.'],
        'suppressed_hold_expired' => ['suppressed_by_app', 'Not sent: waited too long', 'The message would have gone out after the proposal expired or the appointment started, so it was not sent. The therapist was told to call the patient.', 'The therapist calls the patient.'],
        WhatsAppFailedSend::NO_TEMPLATE => ['no_template', 'No template for this message', 'The app had no approved WhatsApp template for this message, so nothing was sent.', 'Report it: this is a bug in the app.'],
    ];

    public static function for(?string $code): WhatsAppErrorExplanationData
    {
        $code = $code !== null ? trim($code) : null;

        if ($code === null || $code === '') {
            return new WhatsAppErrorExplanationData(
                'not_sent_by_app',
                'Could not be sent',
                'The message could not be handed to WhatsApp, and no reason was recorded.',
                'Check the phone number on the profile. The details below say more.',
            );
        }

        if (isset(self::CODES[$code])) {
            [$reason, $label, $explanation, $whatToDo] = self::CODES[$code];

            return new WhatsAppErrorExplanationData($reason, $label, $explanation, $whatToDo);
        }

        return new WhatsAppErrorExplanationData(
            'other_'.$code,
            'WhatsApp error '.$code,
            'WhatsApp reported error '.$code.'.',
            'Check Meta’s error reference for this code. The details below say more.',
        );
    }

    /**
     * Every known code with this reason, so a filter on a reason finds them all.
     *
     * @return list<string>
     */
    public static function codesFor(string $reason): array
    {
        return array_map('strval', array_keys(array_filter(self::CODES, static fn (array $entry): bool => $entry[0] === $reason)));
    }
}
