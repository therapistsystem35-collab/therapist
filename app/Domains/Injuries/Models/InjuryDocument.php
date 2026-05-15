<?php

namespace App\Domains\Injuries\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InjuryDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'injury_id',
        'file_url',
        'file_name',
        'file_type',
        'category',
        'uploaded_by',
    ];

    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
