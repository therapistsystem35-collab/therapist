<?php

declare(strict_types=1);

namespace App\Core\Render\Services;

use App\Core\Render\DTO\RenderedMail;
use App\Core\Render\DTO\RenderedPage;
use App\Core\Render\DTO\RendererHealth;
use App\Core\Render\Exceptions\RendererException;
use App\Core\Render\Exceptions\RendererUnavailableException;
use App\Core\Render\Exceptions\RendererValidationException;
use App\Core\Render\Interface\IRenderer;
use App\Core\Render\Support\LocaleDirection;
use App\Core\Support\CircuitBreaker;
use App\Core\Support\HttpTimeout;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use stdClass;
use Throwable;

final class HttpRenderer implements IRenderer
{
    private readonly CircuitBreaker $circuitBreaker;

    public function __construct()
    {
        // Only an unavailable renderer counts: a 422 or 404 is the caller's bug.
        $this->circuitBreaker = new CircuitBreaker(
            name: 'renderer',
            failureThreshold: (int) config('renderer.circuit.failure_threshold', 5),
            openSeconds: (int) config('renderer.circuit.open_seconds', 30),
            maxInflight: (int) config('renderer.max_inflight', 8),
            refusal: static fn (bool $open): RendererUnavailableException => new RendererUnavailableException($open
                ? 'The renderer circuit is open after repeated failures. Try again shortly.'
                : 'The renderer is busy. Try again shortly.'),
            countedFailure: RendererUnavailableException::class,
        );
    }

    public function page(string $template, array $props, string $locale): RenderedPage
    {
        $json = $this->post('page', $template, $props, $locale)->json();
        $html = (string) ($json['html'] ?? '');

        return new RenderedPage(
            html: $html,
            locale: $locale,
            dir: LocaleDirection::for($locale),
            head: (string) ($json['head'] ?? ''),
            body: (string) ($json['body'] ?? $html),
            assets: is_array($json['assets'] ?? null) ? array_values(array_filter($json['assets'], is_string(...))) : [],
            htmlDir: ($json['document']['htmlDir'] ?? true) !== false,
            bodyClass: is_string($json['document']['bodyClass'] ?? null) ? $json['document']['bodyClass'] : null,
        );
    }

    public function mail(string $template, array $props, string $locale): RenderedMail
    {
        $json = $this->post('mail', $template, $props, $locale)->json();

        return new RenderedMail(
            html: (string) ($json['html'] ?? ''),
            text: (string) ($json['text'] ?? ''),
            subject: (string) ($json['subject'] ?? ''),
        );
    }

    public function pdf(string $template, array $props, string $locale): string
    {
        return $this->post('pdf', $template, $props, $locale)->body();
    }

    public function fixture(string $kind, string $template): array
    {
        $token = (string) config('renderer.token');

        if ($token === '') {
            throw new RendererUnavailableException('The renderer is not configured here (RENDERER_TOKEN is empty).');
        }

        try {
            $response = $this->client((int) config('renderer.timeouts.health', 2))
                ->withHeaders(['X-Renderer-Token' => $token])
                ->get('/fixture/'.rawurlencode($kind).'/'.rawurlencode($template));
        } catch (ConnectionException $e) {
            throw new RendererUnavailableException("The renderer could not be reached for the {$kind} fixture \"{$template}\".", previous: $e);
        }

        $props = $this->checked($response, $kind, $template)->json('props');

        return is_array($props) ? $props : [];
    }

    public function health(): RendererHealth
    {
        try {
            $response = $this->client((int) config('renderer.timeouts.health', 2))->get('/health');
        } catch (Throwable $e) {
            return new RendererHealth(reachable: false, error: $e->getMessage());
        }

        if (! $response->successful()) {
            return new RendererHealth(reachable: false, error: "GET /health answered {$response->status()}.");
        }

        return new RendererHealth(
            reachable: true,
            browser: is_string($response->json('browser')) ? $response->json('browser') : null,
            build: is_string($response->json('build')) ? $response->json('build') : null,
        );
    }

    /**
     * @param  'page'|'mail'|'pdf'  $kind
     * @param  array<string, mixed>  $props
     */
    private function post(string $kind, string $template, array $props, string $locale): Response
    {
        $token = (string) config('renderer.token');

        if ($token === '') {
            throw new RendererUnavailableException('The renderer is not configured here (RENDERER_TOKEN is empty).');
        }

        return $this->circuitBreaker->run(function () use ($kind, $template, $props, $locale, $token): Response {
            try {
                $response = $this->client((int) config("renderer.timeouts.{$kind}"))
                    ->withHeaders(['X-Renderer-Token' => $token])
                    ->retry(
                        (int) config("renderer.retries.{$kind}_times", config('renderer.retries.times', 2)) + 1,
                        (int) config('renderer.retries.sleep_ms', 200),
                        fn (Throwable $e): bool => $this->isRetryable($e),
                        throw: false,
                    )
                    ->post('/'.$kind, [
                        'template' => $template,
                        // An empty PHP array would encode as a JSON list; the renderer expects an object.
                        'props' => $props === [] ? new stdClass : $props,
                        'locale' => $locale,
                        'dir' => LocaleDirection::for($locale),
                    ]);
            } catch (ConnectionException $e) {
                throw new RendererUnavailableException(
                    "The renderer could not be reached for {$kind} \"{$template}\": {$e->getMessage()}",
                    previous: $e,
                );
            }

            return $this->checked($response, $kind, $template);
        });
    }

    private function checked(Response $response, string $kind, string $template): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $message = is_string($response->json('message'))
            ? $response->json('message')
            : "The renderer answered {$response->status()}.";

        if ($response->status() === 422) {
            $issues = $response->json('issues');

            throw new RendererValidationException($message, is_array($issues) ? array_values($issues) : []);
        }

        if ($response->serverError()) {
            throw new RendererUnavailableException("Renderer {$kind} \"{$template}\" failed ({$response->status()}): {$message}");
        }

        throw new RendererException("Renderer {$kind} \"{$template}\" refused ({$response->status()}): {$message}");
    }

    private function isRetryable(Throwable $e): bool
    {
        if ($e instanceof ConnectionException) {
            // A timeout after the renderer took the request means it is overloaded or the job is too heavy:
            // a retry would hold the caller another full timeout (35 s for a PDF) and add load. A refused
            // connection or a connect timeout is still retried.
            return ! HttpTimeout::afterConnect($e);
        }

        return $e instanceof RequestException && $e->response->serverError();
    }

    private function client(int $timeoutSeconds): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('renderer.url'), '/'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout((int) config('renderer.timeouts.connect', 2))
            ->timeout($timeoutSeconds);
    }
}
