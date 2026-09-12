<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Models;

use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SessionDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'file_url',
        'file_name',
        'file_type',
        'uploaded_by',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'session_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
