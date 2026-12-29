<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\System;

use App\Core\Support\EncryptedId;
use App\Http\Data\Shared\OptionData;
use Spatie\LaravelData\Data;

/** The filter pickers of the activity log. Actor values that are user ids are encrypted. */
final class ActivityOptionsData extends Data
{
    /**
     * @param  list<OptionData>  $panels
     * @param  list<OptionData>  $actions
     * @param  list<OptionData>  $actors
     * @param  list<OptionData>  $entities
     */
    public function __construct(
        public array $panels,
        public array $actions,
        public array $actors,
        public array $entities,
    ) {}

    /**
     * @param  array<string|int, string>  $panels
     * @param  array<string|int, string>  $actions
     * @param  array<string|int, string>  $actors
     * @param  array<string|int, string>  $entities
     */
    public static function forOptions(array $panels, array $actions, array $actors, array $entities): self
    {
        $actorList = [];

        foreach ($actors as $value => $label) {
            $key = (string) $value;
            $actorList[] = new OptionData(ctype_digit($key) ? EncryptedId::encode((int) $key) : $key, (string) $label);
        }

        return new self(self::list($panels), self::list($actions), $actorList, self::list($entities));
    }

    /**
     * @param  array<string|int, string>  $options
     * @return list<OptionData>
     */
    private static function list(array $options): array
    {
        $list = [];

        foreach ($options as $value => $label) {
            $list[] = new OptionData((string) $value, (string) $label);
        }

        return $list;
    }
}
