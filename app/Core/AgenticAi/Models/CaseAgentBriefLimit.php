<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Models;

use App\Core\AgenticAi\Enums\CaseAgentBriefLimitStatus;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CaseAgentBriefLimit extends Model
{
    public const int MAX_LIMIT = 500;

    protected $fillable = [
        'therapist_id',
        'request_limit',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'request_limit' => 'integer',
            'status' => CaseAgentBriefLimitStatus::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function therapist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }
}
