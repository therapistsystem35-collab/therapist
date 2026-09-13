<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Filament caught-exception reporting guard
|--------------------------------------------------------------------------
|
| Unexpected `catch (Throwable …)` blocks in Filament that notify the user
| or Log::error must also call report() / SystemErrorReporter /
| notifyAndReportError() so failures land in system_errors.
|
| Expected domain / validation catches are out of scope.
|
*/

test('filament Throwable catch blocks that notify or log must also report', function (): void {
    $filamentDir = dirname(__DIR__, 3).'/app/Filament';
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($filamentDir, FilesystemIterator::SKIP_DOTS),
    );

    $violations = [];

    foreach ($iterator as $fileInfo) {
        if (! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
            continue;
        }

        $path = $fileInfo->getPathname();
        $shortPath = str_replace(dirname(__DIR__, 3).'/', '', $path);
        $content = (string) file_get_contents($path);
        $len = strlen($content);
        $offset = 0;

        while (preg_match(
            '/catch\s*\(\s*\\\\?Throwable\s+(\$\w+)\s*\)\s*\{/m',
            $content,
            $match,
            PREG_OFFSET_CAPTURE,
            $offset,
        )) {
            $start = (int) $match[0][1];
            $openLen = strlen($match[0][0]);
            $bracePos = $start + $openLen - 1;

            $depth = 0;
            $end = null;
            for ($i = $bracePos; $i < $len; $i++) {
                $ch = $content[$i];
                if ($ch === '{') {
                    $depth++;
                } elseif ($ch === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $end = $i;
                        break;
                    }
                }
            }

            if ($end === null) {
                $violations[] = "{$shortPath}: unbalanced catch brace while scanning.";
                break;
            }

            $body = substr($content, $bracePos + 1, $end - $bracePos - 1);
            $offset = $end + 1;

            $surfacesFailure = preg_match(
                '/\b(?:notifyError|notifyAndReportError|notifyProfileSaveFailed|Log::(?:error|critical|alert|emergency)|Notification::make)\b/',
                $body,
            ) === 1;

            if (! $surfacesFailure) {
                continue;
            }

            $reports = preg_match(
                '/\b(?:report\s*\(|SystemErrorReporter::|notifyAndReportError\s*\()/',
                $body,
            ) === 1;
            $rethrows = preg_match('/\bthrow\b/', $body) === 1;

            // Helpers that already report internally.
            $delegates = preg_match('/\bnotifyProfileSaveFailed\s*\(/', $body) === 1
                && str_contains($content, 'function notifyProfileSaveFailed')
                && preg_match(
                    '/function\s+notifyProfileSaveFailed\s*\([^)]*\)\s*(?::\s*[^{]+)?\{[\s\S]*?\breport\s*\(/',
                    $content,
                ) === 1;

            if ($reports || $rethrows || $delegates) {
                continue;
            }

            $violations[] = "{$shortPath}: catch (Throwable) notifies/logs without report()/SystemErrorReporter.";
        }
    }

    expect($violations)->toBeEmpty(
        "Filament Throwable catch blocks missing system_errors reporting:\n".implode("\n", $violations),
    );
});
