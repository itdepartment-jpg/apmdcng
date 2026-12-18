<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends Model
{
    /**
     * Characters for tracking codes: no 0/O or 1/I/L, so customers can read
     * them back over the phone without mistakes.
     */
    private const TRACKING_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private const TRACKING_LENGTH = 10;

    protected $fillable = [
        'shipment_reference',
        'tracking_number',
        'container_number',
        'container_size',
        'vessel_name',
        'partner_id',
        'carrier_id',
        'status',
        'eta',
    ];

    protected $casts = [
        'eta' => 'date:Y-m-d',
    ];

    protected $appends = [
        'status_label',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Carrier::class);
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(ShipmentTrackingEvent::class)
            ->orderByDesc('event_date')
            ->orderByDesc('id');
    }

    /**
     * @return array<string, string> status key => label
     */
    public static function statuses(): array
    {
        return config('shipments.statuses', []);
    }

    public static function labelFor(?string $status): string
    {
        return static::statuses()[$status] ?? (string) $status;
    }

    public function getStatusLabelAttribute(): string
    {
        return static::labelFor($this->status);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, config('shipments.final_statuses', []), true);
    }

    /**
     * Shipments still under way (not delivered or cancelled).
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', config('shipments.final_statuses', []));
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

    /**
     * Add an entry to the shipment's public tracking timeline.
     */
    public function recordEvent(?string $location = null, ?string $description = null): ShipmentTrackingEvent
    {
        return $this->trackingEvents()->create([
            'status' => $this->status_label,
            'location' => $location ?: null,
            'description' => $description ?: null,
            'event_date' => now(),
        ]);
    }
}
