<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Exercises;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Spatie\LaravelData\Data;

/**
 * A usage filter choice. The id is the token the page filtered by when it decodes to this id: EncryptedId is not
 * deterministic, and the select compares strings.
 */
final class ExerciseUsageOptionData extends Data
{
    public function __construct(
        public string $id,
        public string $label,
    ) {}

    public static function forId(Request $request, string $param, int $id, string $label): self
    {
        $sent = $request->query($param);

        return new self(is_string($sent) && EncryptedId::tryDecode($sent) === $id ? $sent : EncryptedId::encode($id), $label);
    }
}
