<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Support;

use App\Domains\Therapists\DTO\ParsedMapsUrlData;

/**
 * Best-effort coordinate extraction from a pasted Google Maps link.
 *
 * Short links (maps.app.goo.gl, goo.gl) are resolved server side first.
 * Never throws: an unrecognised, malformed or unreachable link returns
 * ParsedMapsUrlData::failed() and the caller keeps the raw link as is.
 */
interface IGoogleMapsUrlParser
{
    public function parse(string $url): ParsedMapsUrlData;
}
