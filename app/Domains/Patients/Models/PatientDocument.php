<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Core\Support\ByteFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientDocument extends Model
{
    use HasFactory;

    protected $table = 'patient_document';

    protected $fillable = [
        'user_id',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'formatted_file_size',
        'file_hash',
        'category',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    public function displayFileSize(): string
    {
        if ($this->formatted_file_size !== null && $this->formatted_file_size !== '') {
            return $this->formatted_file_size;
        }

        if ($this->file_size !== null) {
            return ByteFormatter::format($this->file_size);
        }

        return '—';
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'user_id', 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
