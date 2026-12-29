<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Models;

use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseAgentBriefRequest extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'case_agent_brief_id',
        'injury_id',
        'patient_id',
        'therapist_id',
        'label',
        'model',
        'status',
        'duration_ms',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'request_messages',
        'response_body',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CaseAgentBriefRequestStatus::class,
            'duration_ms' => 'integer',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'request_messages' => 'encrypted:array',
            'response_body' => 'encrypted:array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CaseAgentBrief, $this> */
    public function brief(): BelongsTo
    {
        return $this->belongsTo(CaseAgentBrief::class, 'case_agent_brief_id');
    }

    /** @return BelongsTo<Injury, $this> */
    public function injury(): BelongsTo
    {
        return $this->belongsTo(Injury::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }
}
