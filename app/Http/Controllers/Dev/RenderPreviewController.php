<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dev;

use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Interface\IRenderer;
use App\Support\Localization\PublicLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Local-only previews of the React mail and print templates with their registry fixture props.
 * Registered by routes/dev.php only when app()->isLocal().
 * `?locale=ar` renders the Arabic version.
 */
final class RenderPreviewController
{
    public function __construct(
        private readonly IRenderer $renderer,
    ) {}

    /** `?part=text` returns the plain-text part, `?part=subject` the subject. */
    public function mail(Request $request, string $template): Response
    {
        return $this->guarded(function () use ($request, $template): Response {
            $mail = $this->renderer->mail($template, $this->renderer->fixture('mail', $template), self::locale($request));

            return match ($request->query('part')) {
                'text' => new Response($mail->text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']),
                'subject' => new Response($mail->subject, 200, ['Content-Type' => 'text/plain; charset=UTF-8']),
                default => new Response($mail->html, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            };
        });
    }

    public function print(Request $request, string $template): Response
    {
        return $this->guarded(function () use ($request, $template): Response {
            $pdf = $this->renderer->pdf($template, $this->renderer->fixture('pdf', $template), self::locale($request));

            return new Response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$template.'.pdf"',
            ]);
        });
    }

    /**
     * @param  Closure(): Response  $render
     */
    private function guarded(Closure $render): Response
    {
        try {
            return $render();
        } catch (RendererUnavailableException $e) {
            abort(503, $e->getMessage());
        } catch (RendererException $e) {
            abort(404, $e->getMessage());
        }
    }

    private static function locale(Request $request): string
    {
        $locale = $request->query('locale');

        return PublicLocale::normalize(is_string($locale) ? $locale : null);
    }
}
