<?php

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

    public function formEntry(): BelongsTo
    {
        return $this->belongsTo(FormEntry::class);
    }

    public function templateField(): BelongsTo
    {
        return $this->belongsTo(TemplateField::class);
    }
}
