<?php

declare(strict_types=1);

namespace App\Domains\Booking\Support;

use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Stringable;
use UnitEnum;

/**
 * Turns the data a booking Blade view already has into a JSON document for the React flow.
 * Models are reduced to the fields the header and cards show. Internal /book URLs become paths.
 */
final class BookingViewSerializer
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function from(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (! is_string($key) || str_starts_with($key, '__') || $key === 'app') {
                continue;
            }

            $clean[$key] = self::value($value, $data);
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $siblings
     */
    private static function value(mixed $value, array $siblings = []): mixed
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value)) {
            return self::bookPath($value);
        }

        if ($value instanceof ViewErrorBag || $value instanceof MessageBag) {
            return $value->getMessages();
        }

        if ($value instanceof User) {
            $name = $siblings['therapistName'] ?? null;

            return [
                'id' => (int) $value->id,
                'name' => is_string($name) && $name !== '' ? $name : $value->fullName(),
                'initials' => $value->initials(),
            ];
        }

        if ($value instanceof TherapistLocation) {
            return [
                'id' => (int) $value->id,
                'name' => (string) $value->name,
                'address' => (string) $value->address,
            ];
        }

        if ($value instanceof SlotData) {
            return $value->toArray() + [
                'label' => BookingPatientDate::time($value->startTime),
            ];
        }

        if ($value instanceof CarbonInterface) {
            return [
                'date' => $value->toDateString(),
                'day' => BookingPatientDate::day($value),
                'day_with_year' => BookingPatientDate::dayWithYear($value),
            ];
        }

        if ($value instanceof UnitEnum) {
            return $value instanceof \BackedEnum ? $value->value : $value->name;
        }

        if ($value instanceof ManageLinkView || $value instanceof ManageLinkScreen) {
            $out = [];

            foreach (get_object_vars($value) as $key => $item) {
                if (in_array($key, ['request', 'appointment'], true)) {
                    continue;
                }

                $out[$key] = self::value($item);
            }

            return $out;
        }

        if ($value instanceof Model) {
            return ['id' => $value->getKey()];
        }

        if (is_array($value)) {
            $out = [];

            foreach ($value as $key => $item) {
                $out[$key] = self::value($item);
            }

            return $out;
        }

        if ($value instanceof \Traversable) {
            return self::value(iterator_to_array($value));
        }

        if ($value instanceof Stringable) {
            return self::bookPath((string) $value);
        }

        return null;
    }

    private static function bookPath(string $value): string
    {
        $path = parse_url($value, PHP_URL_PATH);

        if (! is_string($path) || ! str_starts_with($path, '/book/')) {
            return $value;
        }

        $query = parse_url($value, PHP_URL_QUERY);

        return $path.(is_string($query) && $query !== '' ? '?'.$query : '');
    }
}
