<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Support;

use App\Domains\Therapists\DTO\ParsedMapsUrlData;
use Throwable;

/**
 * Best-effort coordinate extraction from a pasted Google Maps link.
 *
 * Short links (maps.app.goo.gl, goo.gl) are resolved server side first.
 * Never throws: an unrecognised, malformed or unreachable link returns
 * ParsedMapsUrlData::failed() and the caller keeps the raw link as is.
 */
final class GoogleMapsUrlParser
{
    private const NUMBER = '-?\d{1,3}(?:\.\d+)?';

    /** Query keys that carry a "lat,lng" pair, most specific first. */
    private const COORDINATE_QUERY_KEYS = ['query', 'q', 'll', 'destination'];

    public function __construct(
        private readonly MapsShortLinkResolver $shortLinkResolver,
    ) {}

    public function parse(string $url): ParsedMapsUrlData
    {
        try {
            $url = trim($url);

            if ($url === '') {
                return ParsedMapsUrlData::failed();
            }

            if (MapsShortLinkResolver::isShortLink($url)) {
                $url = $this->shortLinkResolver->resolve($url) ?? '';

                if ($url === '') {
                    return ParsedMapsUrlData::failed();
                }
            }

            return $this->extract($url);
        } catch (Throwable) {
            return ParsedMapsUrlData::failed();
        }
    }

    private function extract(string $url): ParsedMapsUrlData
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || ! MapsShortLinkResolver::isGoogleHost(strtolower($host))) {
            return ParsedMapsUrlData::failed();
        }

        $decoded = rawurldecode($url);

        // A place link carries the pin in its data segment and the viewport
        // centre after "@". The pin is the clinic; the viewport is only where
        // the map happened to be scrolled, so the pin is read first.
        if (preg_match('/!3d('.self::NUMBER.')!4d('.self::NUMBER.')/', $decoded, $m) === 1) {
            return $this->bounded($m[1], $m[2]);
        }

        $query = parse_url($url, PHP_URL_QUERY);

        if (is_string($query) && $query !== '') {
            parse_str($query, $params);

            foreach (self::COORDINATE_QUERY_KEYS as $key) {
                $value = $params[$key] ?? null;

                if (is_string($value)
                    && preg_match('/^\s*(?:loc:)?\s*('.self::NUMBER.')\s*,\s*('.self::NUMBER.')\s*$/', $value, $m) === 1) {
                    return $this->bounded($m[1], $m[2]);
                }
            }
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        if (preg_match('/@('.self::NUMBER.'),('.self::NUMBER.')/', rawurldecode($path), $m) === 1) {
            return $this->bounded($m[1], $m[2]);
        }

        return ParsedMapsUrlData::failed();
    }

    private function bounded(string $latitude, string $longitude): ParsedMapsUrlData
    {
        $lat = (float) $latitude;
        $lng = (float) $longitude;

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return ParsedMapsUrlData::failed();
        }

        return ParsedMapsUrlData::found(
            number_format($lat, 7, '.', ''),
            number_format($lng, 7, '.', ''),
        );
    }
}
