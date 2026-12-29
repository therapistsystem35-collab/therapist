<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Exercises\Actions\GetSharedExerciseFileAction;
use App\Domains\Exercises\Actions\ShowSharedExerciseAction;
use App\Domains\Exercises\DTO\SharedExerciseFile;
use App\Http\Controllers\Spa\SpaController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public "Play animation" page of an exercise from a patient's program PDF.
 * No login: the 64 character token is the only key. Media is streamed from
 * the private bucket through here; no bucket URL ever reaches the browser.
 */
final class ExerciseShareController extends Controller
{
    public function show(string $token, ShowSharedExerciseAction $action): Response|JsonResponse
    {
        $page = $action->execute($token);

        if (request()->wantsJson()) {
            if ($page === null) {
                return response()->json(['found' => false], 404)
                    ->header('Cache-Control', 'no-store, private');
            }

            return response()->json([
                'found' => true,
                'name' => $page->name,
                'steps' => $page->steps,
                'has_media' => $page->hasMedia,
            ])->header('Cache-Control', 'no-store, private');
        }

        // An unknown, malformed or revoked token gets the site's 404 page (ErrorPageResponder).
        abort_if($page === null, 404);

        return app(SpaController::class)
            ->exerciseShare()
            ->header('Cache-Control', 'no-store, private');
    }

    public function media(string $token, GetSharedExerciseFileAction $action): StreamedResponse
    {
        return $this->stream($action->execute($token, false), HeaderUtils::DISPOSITION_INLINE);
    }

    public function download(string $token, GetSharedExerciseFileAction $action): StreamedResponse
    {
        return $this->stream($action->execute($token, true), HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    /**
     * @param  array{file: SharedExerciseFile, fileName: string}|null  $result
     */
    private function stream(?array $result, string $disposition): StreamedResponse
    {
        abort_if($result === null, 404);

        $file = $result['file'];
        $headers = [
            'Content-Type' => $file->mimeType,
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $result['fileName']),
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($file->size !== null) {
            $headers['Content-Length'] = (string) $file->size;
        }

        return response()->stream(static function () use ($file): void {
            fpassthru($file->stream);
            fclose($file->stream);
        }, 200, $headers);
    }
}
