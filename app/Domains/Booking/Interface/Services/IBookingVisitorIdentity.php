<?php

declare(strict_types=1);

namespace App\Domains\Booking\Interface\Services;

use Illuminate\Http\Request;

/**
 * Who a visitor of the booking link is, as hashes only (never the IP, user agent or cookie value).
 */
interface IBookingVisitorIdentity
{
    /**
     * The hashes of this visit. Never sets a cookie: when the request has none, new_visitor_id is the fresh
     * id the visitor hash was made from, to be passed to issueCookie() only if a row was created. Null
     * when the stats salt is not set.
     *
     * @return array{visitor_hash: string, fallback_hash: string|null, new_visitor_id: string|null}|null
     */
    public function forVisit(Request $request, int $therapistId): ?array;

    /**
     * Queues the visitor cookie for an id from forVisit(). Called only when that visit created a row, so a
     * visitor matched through the fallback hash keeps getting no cookie and is not counted twice.
     */
    public function issueCookie(string $visitorId): void;

    /**
     * The hash a request submitted now is stored under: the cookie hash, else the fallback hash. Never
     * sets a cookie. Null when the stats salt is not set.
     */
    public function forSubmit(Request $request, int $therapistId): ?string;
}
