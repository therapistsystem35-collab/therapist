<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Models;

use Illuminate\Database\Eloquent\Model;

class AiAssistantTurnLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'chat_session_id',
        'therapist_id',
        'prompt',
        'response',
        'prompt_tokens',
        'response_tokens',
        'total_tokens',
        'duration_ms',
        'tool_domain',
        'tools_loaded',
        'llm_calls',
        'tool_profile',
        'tool_schema_tokens',
        'tool_result_tokens',
        'response_strategy',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'therapist_id' => 'integer',
            'prompt' => 'encrypted',
            'response' => 'encrypted',
            'prompt_tokens' => 'integer',
            'response_tokens' => 'integer',
            'total_tokens' => 'integer',
            'duration_ms' => 'integer',
            'tools_loaded' => 'integer',
            'llm_calls' => 'integer',
            'tool_schema_tokens' => 'integer',
            'tool_result_tokens' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
