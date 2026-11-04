<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Automation\Enums\WhatsAppTemplate;
use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Interface\Clients\IMetaWhatsAppClient;
use App\Domains\Automation\Support\WhatsAppTemplateCopy;
use Illuminate\Console\Command;

/**
 * Read only, safe on any environment: fetches the WhatsApp Business Account's templates from Meta
 * and checks each template the app sends. It must exist in the app's language, be APPROVED, and
 * every URL button must start with https://theralink.cloud/, hold no %7B (a "{" typed into the URL
 * field instead of a variable), and be the URL the app fills (WhatsAppTemplate::buttonUrls()). The
 * reminder templates must also match WhatsAppTemplateCopy word for word (header, body, footer,
 * button labels), the copy the WhatsApp Messages page renders reminders from.
 * Sends nothing and writes nothing. Exits non zero when any template fails.
 *
 * Graph lists an authentication template's copy code button as a URL button on whatsapp.com/otp.
 * Meta owns that URL and it opens no page, so it is shown as copy code and not checked.
 */
final class WhatsAppCheckTemplatesCommand extends Command
{
    protected $signature = 'whatsapp:check-templates';

    protected $description = 'Check the approved Meta WhatsApp templates the app uses (read only)';

    /** Where Graph points a copy code button. */
    private const string COPY_CODE_URL = 'https://www.whatsapp.com/otp/';

    public function handle(IMetaWhatsAppClient $client): int
    {
        try {
            $templates = $client->messageTemplates();
        } catch (MetaWhatsAppApiException $e) {
            $this->error('Could not read the templates from Meta: '.$e->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        $failed = 0;

        foreach (WhatsAppTemplate::cases() as $template) {
            $found = self::find($templates, $template);
            $problems = $found === null
                ? ['not found in language "'.WhatsAppTemplate::LANGUAGE.'"']
                : self::problems($found, $template);

            $failed += $problems === [] ? 0 : 1;
            $rows[] = [
                $template->metaName(),
                $found === null ? '-' : (string) ($found['status'] ?? '?'),
                $found === null ? '-' : self::buttonsCell($found),
                $problems === [] ? 'PASS' : "FAIL\n".implode("\n", $problems),
            ];
        }

        $this->table(['Template', 'Status', 'URL buttons', 'Result'], $rows);

        if ($failed > 0) {
            $this->error("{$failed} of ".count($rows).' templates failed.');

            return self::FAILURE;
        }

        $this->info('All '.count($rows).' templates pass.');

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $templates
     * @return array<string, mixed>|null
     */
    private static function find(array $templates, WhatsAppTemplate $template): ?array
    {
        foreach ($templates as $candidate) {
            if (($candidate['name'] ?? null) === $template->metaName()
                && ($candidate['language'] ?? null) === WhatsAppTemplate::LANGUAGE) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $found
     * @return list<string>
     */
    private static function problems(array $found, WhatsAppTemplate $template): array
    {
        $problems = [];
        $status = (string) ($found['status'] ?? '');

        if ($status !== 'APPROVED') {
            $problems[] = 'status is '.($status !== '' ? $status : 'missing').', not APPROVED';
        }

        $urls = self::urlButtons($found);

        foreach ($urls as $index => $url) {
            if (! str_starts_with($url, WhatsAppTemplate::BUTTON_HOST.'/')) {
                $problems[] = "button {$index} does not start with ".WhatsAppTemplate::BUTTON_HOST.'/';
            }

            if (stripos($url, '%7B') !== false) {
                $problems[] = "button {$index} holds %7B";
            }
        }

        foreach ($template->buttonUrls() as $index => $expected) {
            if (! isset($urls[$index])) {
                $problems[] = "button {$index} missing, the app fills {$expected}";
            } elseif ($urls[$index] !== $expected) {
                $problems[] = "button {$index} is not {$expected}";
            }
        }

        foreach (array_diff_key($urls, $template->buttonUrls()) as $index => $url) {
            $problems[] = "button {$index} is a URL the app does not fill";
        }

        return [...$problems, ...self::copyProblems($found, $template)];
    }

    /**
     * The reminder log stores each message rendered from WhatsAppTemplateCopy, so that copy must be
     * the approved text word for word.
     *
     * @param  array<string, mixed>  $found
     * @return list<string>
     */
    private static function copyProblems(array $found, WhatsAppTemplate $template): array
    {
        $copy = WhatsAppTemplateCopy::for($template);

        if ($copy === null) {
            return [];
        }

        $texts = ['HEADER' => null, 'BODY' => null, 'FOOTER' => null];
        $buttons = [];

        foreach ((array) ($found['components'] ?? []) as $component) {
            $type = is_array($component) ? strtoupper((string) ($component['type'] ?? '')) : '';

            if (array_key_exists($type, $texts)) {
                $texts[$type] = (string) ($component['text'] ?? '');
            } elseif ($type === 'BUTTONS') {
                $buttons = array_map(static fn (mixed $button): string => is_array($button) ? (string) ($button['text'] ?? '') : '', array_values((array) ($component['buttons'] ?? [])));
            }
        }

        $problems = [];

        foreach (['HEADER' => 'header', 'BODY' => 'body', 'FOOTER' => 'footer'] as $type => $key) {
            if ($texts[$type] !== $copy[$key]) {
                $problems[] = strtolower($type).' text differs from WhatsAppTemplateCopy';
            }
        }

        if ($buttons !== $copy['buttons']) {
            $problems[] = 'button labels differ from WhatsAppTemplateCopy';
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $found
     */
    private static function buttonsCell(array $found): string
    {
        $lines = array_values(self::urlButtons($found));

        if (self::urlButtons($found, copyCode: true) !== []) {
            $lines[] = '(copy code button, opens no page)';
        }

        return $lines !== [] ? implode("\n", $lines) : '(no URL button)';
    }

    /**
     * URL buttons keyed by their index among all the template's buttons, the index a send uses.
     * Without $copyCode the copy code buttons are left out; with it, only they are returned.
     *
     * @param  array<string, mixed>  $found
     * @return array<int, string>
     */
    private static function urlButtons(array $found, bool $copyCode = false): array
    {
        $urls = [];

        foreach ((array) ($found['components'] ?? []) as $component) {
            if (! is_array($component) || strtoupper((string) ($component['type'] ?? '')) !== 'BUTTONS') {
                continue;
            }

            foreach (array_values((array) ($component['buttons'] ?? [])) as $index => $button) {
                if (! is_array($button) || strtoupper((string) ($button['type'] ?? '')) !== 'URL') {
                    continue;
                }

                $url = (string) ($button['url'] ?? '');

                if (str_starts_with($url, self::COPY_CODE_URL) === $copyCode) {
                    $urls[$index] = $url;
                }
            }
        }

        return $urls;
    }
}
