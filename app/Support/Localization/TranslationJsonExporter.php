<?php

declare(strict_types=1);

namespace App\Support\Localization;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Translation\FileLoader;
use RuntimeException;
use stdClass;

/**
 * Writes lang/{locale}/{group}.php as {output}/{locale}/{group}.json for React (lib/i18n).
 * lang/*.php stays the only source; the JSON is a git-ignored build artifact.
 */
final class TranslationJsonExporter
{
    public function __construct(private readonly Filesystem $files) {}

    /**
     * @return list<string> written files, relative to $outputPath
     */
    public function export(string $langPath, string $outputPath): array
    {
        $groups = $this->groupsByLocale($langPath);
        $this->assertSameGroups($groups);

        $this->clear($outputPath);

        $loader = new FileLoader($this->files, $langPath);

        $written = [];
        foreach ($groups as $locale => $names) {
            foreach ($names as $group) {
                $messages = $loader->load($locale, $group);
                $this->sortRecursive($messages);

                $relative = $locale.'/'.$group.'.json';
                $this->write($outputPath.'/'.$relative, $messages);
                $written[] = $relative;
            }
        }

        sort($written);

        return $written;
    }

    /**
     * @return array<string, list<string>>
     */
    private function groupsByLocale(string $langPath): array
    {
        $groups = [];

        foreach (glob($langPath.'/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $locale = basename($directory);

            foreach (glob($directory.'/*', GLOB_ONLYDIR) ?: [] as $nested) {
                throw new RuntimeException("Nested lang group folder [{$locale}/".basename($nested).'] is not exported. Move its keys into a top-level lang file.');
            }

            $names = array_map(
                static fn (string $file): string => basename($file, '.php'),
                glob($directory.'/*.php') ?: [],
            );
            sort($names);
            $groups[$locale] = $names;
        }

        ksort($groups);

        if ($groups === []) {
            throw new RuntimeException("No locales found under [{$langPath}].");
        }

        return $groups;
    }

    /**
     * @param  array<string, list<string>>  $groups
     */
    private function assertSameGroups(array $groups): void
    {
        $reference = null;
        $referenceLocale = null;

        foreach ($groups as $locale => $names) {
            if ($reference === null) {
                $reference = $names;
                $referenceLocale = $locale;

                continue;
            }

            $missing = array_values(array_diff($reference, $names));
            $extra = array_values(array_diff($names, $reference));

            if ($missing !== [] || $extra !== []) {
                throw new RuntimeException(sprintf(
                    'Lang groups differ between [%s] and [%s]: missing in %s [%s], only in %s [%s].',
                    $referenceLocale,
                    $locale,
                    $locale,
                    implode(', ', $missing),
                    $locale,
                    implode(', ', $extra),
                ));
            }
        }
    }

    private function clear(string $outputPath): void
    {
        foreach (glob($outputPath.'/*/*.json') ?: [] as $file) {
            unlink($file);
        }

        foreach (glob($outputPath.'/*', GLOB_ONLYDIR) ?: [] as $directory) {
            @rmdir($directory);
        }
    }

    /**
     * @param  array<mixed>  $messages
     */
    private function write(string $path, array $messages): void
    {
        $directory = dirname($path);
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException("Could not create [{$directory}].");
        }

        $json = json_encode(
            $messages === [] ? new stdClass : $messages,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        file_put_contents($path, $json."\n");
    }

    /**
     * @param  array<mixed>  $messages
     */
    private function sortRecursive(array &$messages): void
    {
        ksort($messages, SORT_STRING);

        foreach ($messages as &$value) {
            if (is_array($value)) {
                $this->sortRecursive($value);
            }
        }
    }
}
