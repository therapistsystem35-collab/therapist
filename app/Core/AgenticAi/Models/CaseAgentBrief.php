<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Models;

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CaseAgentBrief extends Model
{
    protected $fillable = [
        'injury_id',
        'patient_id',
        'therapist_id',
        'status',
        'step_index',
        'attached_document_names',
        'request1_tool_calls',
        'brief_markdown',
        'brief_sections',
        'request_context',
        'has_request_context',
        'preview',
        'failed_message',
    ];

    protected function casts(): array
    {
        return [
            'status' => CaseAgentBriefStatus::class,
            'step_index' => 'integer',
            'attached_document_names' => 'array',
            'request1_tool_calls' => 'array',
            'brief_markdown' => 'encrypted',
            'brief_sections' => 'encrypted:array',
            'request_context' => 'encrypted:array',
            'has_request_context' => 'boolean',
        ];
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

    /** @return HasMany<CaseAgentBriefRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(CaseAgentBriefRequest::class);
    }
}
