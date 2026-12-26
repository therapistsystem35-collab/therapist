<?php

declare(strict_types=1);

namespace App\Domains\Templates\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormAnswer extends Model
{
    use HasFactory;

    protected $fillable = [
        'form_entry_id',
        'template_field_id',
        'value',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'encrypted',
        ];
    }

    /** @return BelongsTo<FormEntry, $this> */
    public function formEntry(): BelongsTo
    {
        return $this->belongsTo(FormEntry::class);
    }

    /** @return BelongsTo<TemplateField, $this> */
    public function templateField(): BelongsTo
    {
        return $this->belongsTo(TemplateField::class);
    }
}
