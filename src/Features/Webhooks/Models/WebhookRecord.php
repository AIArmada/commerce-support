<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Features\Webhooks\Models;

use Illuminate\Database\Eloquent\Model;

final class WebhookRecord extends Model
{
    protected $table = 'webhook_calls';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'exception' => 'array',
            'retry_count' => 'integer',
            'last_retry_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
