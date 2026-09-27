<?php

declare(strict_types=1);

namespace App\Domains\Storage\DTO;

use Illuminate\Http\UploadedFile;

final readonly class HashedUploadBytes
{
    public function __construct(
        public string $contents,
        public int $size,
        public string $hash,
        public string $originalName,
        public string $extension,
    ) {}

    /**
     * @param  (callable(UploadedFile): string)|null  $extensionResolver
     */
    public static function fromUploadedFile(UploadedFile $file, ?callable $extensionResolver = null): self
    {
        $contents = (string) file_get_contents($file->getRealPath());
        $size = (int) $file->getSize();
        if ($size <= 0) {
            $size = strlen($contents);
        }

        $extension = $extensionResolver !== null
            ? $extensionResolver($file)
            : strtolower((string) $file->getClientOriginalExtension());

        return new self(
            contents: $contents,
            size: $size,
            hash: hash('sha256', $contents),
            originalName: $file->getClientOriginalName(),
            extension: $extension,
        );
    }
}
