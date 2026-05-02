<?php

namespace App\Domains\Patients\Models;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Patient extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'file_no',
        'physio_code',
        'first_name',
        'middle_name',
        'last_name',
        'mother_name',
        'nationality',
        'gender',
        'dob',
        'phone',
        'email',
        'address',
        'profession',
        'educational_level',
        'marital_status',
        'nb_children',
        'reffered_by',
        'first_visit_date',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'dob' => 'date',
            'first_visit_date' => 'date',
            'nb_children' => 'integer',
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
}
