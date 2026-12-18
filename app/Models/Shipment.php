<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A shipment file: one container from one pre-alert, holding the cargo of
 * one or more consignees. Its `status` is the file stage; only
 * App\Services\ShipmentWorkflow changes it.
 */
class Shipment extends Model
{
    /**
     * Characters for tracking codes: no 0/O or 1/I/L, so customers can read
     * them back over the phone without mistakes.
     */
    private const TRACKING_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const TRACKING_LENGTH = 10;

    protected $fillable = [
        'file_number',
        'shipment_reference',
        'tracking_number',
        'pre_alert_received_at',
        'master_bl_number',
        'voyage_number',
        'port_of_loading',
        'port_of_discharge',
        'container_number',
        'container_size',
        'vessel_name',
        'partner_id',
        'carrier_id',
        'eta',
    ];

    protected $casts = [
        'eta' => 'date:Y-m-d',
        'pre_alert_received_at' => 'datetime',
        'self_service_at' => 'datetime',
    ];

    protected $appends = [
        'status_label',
        'holder_label',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class);
    }

    public function consignments(): HasMany
    {
        return $this->hasMany(Consignment::class)->orderBy('house_bl_number');
    }

    /**
     * Every event for the file, newest first: the staff audit trail.
     */
    public function trackingEvents(): HasMany
    {
        return $this->hasMany(ShipmentTrackingEvent::class)
            ->orderByDesc('event_date')
            ->orderByDesc('id');
    }

    /**
     * @return array<string, array<string, mixed>> stage key => definition
     */
    public static function stages(): array
    {
        return config('shipments.stages', []);
    }

    public static function stageLabel(?string $stage): string
    {
        if ($stage === config('shipments.cancelled.key')) {
            return config('shipments.cancelled.label');
        }

        return static::stages()[$stage]['label'] ?? (string) $stage;
    }

    public function getStatusLabelAttribute(): string
    {
        return static::stageLabel($this->status);
    }

    public function getHolderLabelAttribute(): string
    {
        return config("shipments.departments.{$this->holder}") ?? (string) $this->holder;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, config('shipments.final_stages', []), true);
    }

    public function isCancelled(): bool
    {
        return $this->status === config('shipments.cancelled.key');
    }

    public function isSelfServiceOpen(): bool
    {
        return $this->self_service_at !== null;
    }

    /**
     * Files still under way (not completed or cancelled).
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', config('shipments.final_stages', []));
    }

    /**
     * A random, unguessable tracking number such as APMDC-7KQ2M9XHRT.
     */
    public static function generateTrackingNumber(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < self::TRACKING_LENGTH; $i++) {
                $code .= self::TRACKING_ALPHABET[random_int(0, strlen(self::TRACKING_ALPHABET) - 1)];
            }

            $number = 'APMDC-'.$code;
        } while (static::where('tracking_number', $number)->exists());

        return $number;
    }
}
