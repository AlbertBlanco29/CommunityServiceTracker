<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Support\SensitiveData;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutomationLog extends Model
{
    protected $fillable = [
        'user_id',
        'event',
        'attempt',
        'status',
        'message',
        'context',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'context' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Safe logging: strip credentials and tokens before any
        // automation log row is written.
        static::saving(function (AutomationLog $log): void {
            $log->message = SensitiveData::scrubString((string) $log->message);

            if (is_array($log->context)) {
                $log->context = SensitiveData::scrub($log->context);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
