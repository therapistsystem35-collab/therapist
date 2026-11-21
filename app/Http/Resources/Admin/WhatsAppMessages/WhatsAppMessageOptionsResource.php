<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\WhatsAppMessages;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The filter choices the WhatsApp Messages list offers beyond its fixed ones: therapists that have messages
 * (value = EncryptedId of the user), the error reasons present in the log, and the page sizes.
 */
final class WhatsAppMessageOptionsResource extends JsonResource
{
    /**
     * @return array{therapists: list<array{value: string, label: string}>, reasons: list<array{value: string, label: string}>, per_page: list<int>}
     */
    public function toArray(Request $request): array
    {
        /** @var array{therapists: array<int, string>, reasons: array<string, string>, per_page: list<int>} $options */
        $options = $this->resource;

        $therapists = [];
        foreach ($options['therapists'] as $id => $name) {
            $therapists[] = ['value' => EncryptedId::encode((int) $id), 'label' => $name];
        }

        $reasons = [];
        foreach ($options['reasons'] as $reason => $label) {
            $reasons[] = ['value' => (string) $reason, 'label' => $label];
        }

        return ['therapists' => $therapists, 'reasons' => $reasons, 'per_page' => $options['per_page']];
    }
}
