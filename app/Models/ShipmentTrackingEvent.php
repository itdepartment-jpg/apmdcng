<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A step in a shipment file's history. Doubles as the staff audit trail
 * (who, which department, when) and, where is_public is true, the
 * customer's tracking timeline.
 */
class ShipmentTrackingEvent extends Model
{
    protected $fillable = [
        'shipment_id',
        'consignment_id',
        'stage',
        'status',
        'location',
        'description',
        'event_date',
        'user_id',
        'department',
        'is_public',
        'notified_at',
    ];

    protected $casts = [
        'event_date' => 'datetime',
        'notified_at' => 'datetime',
        'is_public' => 'boolean',
    ];

    protected $appends = [
        'department_label',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function consignment(): BelongsTo
    {
        return $this->belongsTo(Consignment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function getDepartmentLabelAttribute(): ?string
    {
        return $this->department
            ? (config("shipments.departments.{$this->department}") ?? $this->department)
            : null;
    }
}
