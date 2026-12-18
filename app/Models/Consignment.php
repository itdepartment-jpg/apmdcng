<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One customer's cargo inside a shipment file (house bill of lading).
 */
class Consignment extends Model
{
    public const DEFAULT_STATUS = 'IN CONTAINER';

    protected $fillable = [
        'shipment_id',
        'house_bl_number',
        'consignee_name',
        'consignee_phone',
        'consignee_email',
        'description',
        'packages',
        'package_type',
        'weight_kg',
        'cbm',
        'status',
        'delivered_at',
    ];

    protected $casts = [
        'packages' => 'integer',
        'weight_kg' => 'decimal:2',
        'cbm' => 'decimal:3',
        'delivered_at' => 'datetime',
    ];

    protected $attributes = [
        'status' => self::DEFAULT_STATUS,
    ];

    protected $appends = [
        'status_label',
    ];

    protected static function booted(): void
    {
        static::saving(function (Consignment $consignment) {
            $consignment->house_bl_number = strtoupper(trim((string) $consignment->house_bl_number));
        });
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentTrackingEvent::class);
    }

    /**
     * @return array<string, array{label: string, public: ?string, notify?: bool}>
     */
    public static function statuses(): array
    {
        return config('shipments.consignment_statuses', []);
    }

    public function getStatusLabelAttribute(): string
    {
        return static::statuses()[$this->status]['label'] ?? (string) $this->status;
    }

    public function isDelivered(): bool
    {
        return $this->status === 'DELIVERED';
    }
}
