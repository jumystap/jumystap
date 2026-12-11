<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Запись журнала действий в админке (App\Services\Monitoring\AdminMonitor).
 */
class AdminAction extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'action',
        'method',
        'path',
        'ip',
        'user_agent',
        'input',
        'status',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'status' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * Старые записи удаляет `model:prune` (расписание — routes/console.php).
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config('monitoring.admin.audit_retention_days')));
    }
}
