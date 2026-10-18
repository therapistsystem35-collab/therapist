<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Template fill visibility guard
|--------------------------------------------------------------------------
|
| activeFields() is the editable set for a new or still-open question.
| A viewer of an existing fill (case fill, session fill, responses, export)
| must use visibleFields() / visibleAnswerableFields() so a deactivated
| question that still has an answer on that entry is not dropped.
|
*/

$projectRoot = dirname(__DIR__, 3);

test('viewers do not call activeFields to render a fill', function () use ($projectRoot): void {
    $roots = [
        $projectRoot.'/app',
        $projectRoot.'/resources/views',
    ];

    $violations = [];

    foreach ($roots as $root) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }

            $extension = $fileInfo->getExtension();

            if (! in_array($extension, ['php', 'blade.php'], true) && ! str_ends_with($fileInfo->getFilename(), '.blade.php')) {
                continue;
            }

            $path = $fileInfo->getPathname();
            $relative = str_replace($projectRoot.'/', '', $path);
            $contents = (string) file_get_contents($path);

            if (str_contains($contents, 'activeFieldsForEntry')) {
                $violations[] = $relative.' calls activeFieldsForEntry';
            }

            $activeCalls = substr_count($contents, '->activeFields(');
            $answerableCalls = substr_count($contents, '->answerableFields(');

            if ($relative === 'app/Domains/Templates/Services/FormEntryService.php') {
                if ($activeCalls !== 1 || $answerableCalls !== 0) {
                    $violations[] = $relative.' must call activeFields only from answerableFields';
                }

                if (! str_contains($contents, 'visibleAnswerableFields')) {
                    $violations[] = $relative.' must keep visibleAnswerableFields for viewers';
                }

                continue;
            }

            if ($relative === 'app/Filament/Physio/Patients/Concerns/ManagesTemplateFillModal.php') {
                if ($answerableCalls !== 1 || $activeCalls !== 0) {
                    $violations[] = $relative.' may call answerableFields only while saving still-open questions';
                }

                if (! str_contains($contents, '->visibleFields(')) {
                    $violations[] = $relative.' must show a fill through visibleFields';
                }

                continue;
            }

            if ($activeCalls > 0 || $answerableCalls > 0) {
                $violations[] = $relative.' reads a fill through activeFields or answerableFields';
            }
        }
    }

    expect($violations)->toBeEmpty(implode("\n", $violations));
});
