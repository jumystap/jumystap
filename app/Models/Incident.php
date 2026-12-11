<?php

namespace App\Models;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Проблема, найденная ботом обнаружения ошибок (App\Services\Monitoring\IncidentService).
 */
class Incident extends Model
{
    protected $fillable = [
        'type',
        'severity',
        'status',
        'fingerprint',
        'title',
        'description',
        'section',
        'user_id',
        'ip',
        'context',
        'occurrences',
        'first_seen_at',
        'last_seen_at',
        'last_notified_at',
        'status_changed_by',
        'status_changed_at',
        'resolved_at',
    ];

    protected $casts = [
        'severity' => IncidentSeverity::class,
        'status' => IncidentStatus::class,
        'context' => 'array',
        'occurrences' => 'integer',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'last_notified_at' => 'datetime',
        'status_changed_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('status'), '!=', IncidentStatus::RESOLVED->value);
    }
}
