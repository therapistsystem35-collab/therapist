<?php

declare(strict_types=1);

namespace App\Domains\Patients\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Patient extends Model
{
    /** @use HasFactory<\Database\Factories\PatientFactory> */
    use HasFactory, SoftDeletes;

    protected static function newFactory(): \Database\Factories\PatientFactory
    {
        return \Database\Factories\PatientFactory::new();
    }

    protected $fillable = [
        'user_id',
        'file_no',
        'first_name',
        'middle_name',
        'last_name',
        'mother_name',
        'father_name',
        'nationality',
        'gender',
        'dob',
        'family_tel',
        'email',
        'address',
        'profession',
        'educational_level',
        'marital_status',
        'nb_children',
        'reffered_by',
        'referred_date',
        'diagnosis',
        'first_visit_date',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'referred_date' => 'date',
            'first_visit_date' => 'date',
            'nb_children' => 'integer',
            'family_tel' => 'encrypted',
            'address' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class, 'user_id', 'user_id');
    }

    public function medicalHistory(): HasMany
    {
        return $this->hasMany(MedicalHistory::class, 'user_id', 'user_id');
    }

    public function medicationHistory(): HasMany
    {
        return $this->hasMany(MedicationHistory::class, 'user_id', 'user_id');
    }

    public function surgicalHistory(): HasMany
    {
        return $this->hasMany(SurgicalHistory::class, 'user_id', 'user_id');
    }

    public function previousRehabilation(): HasMany
    {
        return $this->hasMany(PreviousRehabilation::class, 'user_id', 'user_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'user_id', 'user_id');
    }

    public function injuries(): HasMany
    {
        return $this->hasMany(Injury::class, 'user_id', 'user_id');
    }

    public function fullName(): string
    {
        return collect([$this->first_name, $this->middle_name, $this->last_name])
            ->filter()
            ->implode(' ');
    }

    public function initials(): string
    {
        return collect([$this->first_name, $this->last_name])
            ->filter()
            ->map(static fn (string $word): string => Str::substr($word, 0, 1))
            ->implode('');
    }

    public function getAgeAttribute(): int
    {
        if ($this->dob === null) {
            return 0;
        }

        return Carbon::parse($this->dob)->age;
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->user?->phone;
    }
}
