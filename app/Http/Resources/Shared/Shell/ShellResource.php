<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared\Shell;

use App\Core\Spa\SpaShellBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/{admin|physio|patient}/shell: the SpaShellBuilder payload (lib/shell/types.ts ShellData) as it is.
 *
 * @see SpaShellBuilder::build()
 */
final class ShellResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> */
        return $this->resource;
    }
}
