<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Containers are reused across voyages: replace the unique index with
        // a plain one. Clashes between active shipments are checked in the app.
        Schema::table('shipments', function (Blueprint $table) {
            $table->dropUnique(['container_number']);
            $table->index('container_number');
        });

        $statuses = config('shipments.statuses', []);
        $aliases = config('shipments.legacy_aliases', []);

        // Map free-text statuses onto the fixed list where they clearly match.
        // Anything unrecognised is left as it is and shown as an "old status"
        // until staff pick a new one.
        foreach (DB::table('shipments')->select('id', 'status')->get() as $shipment) {
            $normalised = strtoupper(preg_replace('/\s+/', ' ', trim((string) $shipment->status)));
            $mapped = $aliases[$normalised] ?? $normalised;

            if (array_key_exists($mapped, $statuses) && $mapped !== $shipment->status) {
                DB::table('shipments')->where('id', $shipment->id)->update(['status' => $mapped]);
            }
        }

        // Give every shipment without a timeline its current status as the
        // first entry, so the public tracking page is not empty.
        $withoutEvents = DB::table('shipments')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('shipment_tracking_events')
                    ->whereColumn('shipment_tracking_events.shipment_id', 'shipments.id');
            })
            ->get(['id', 'status', 'updated_at', 'created_at']);

        foreach ($withoutEvents as $shipment) {
            $when = $shipment->updated_at ?? $shipment->created_at ?? now();

            DB::table('shipment_tracking_events')->insert([
                'shipment_id' => $shipment->id,
                'status' => $statuses[$shipment->status] ?? $shipment->status,
                'location' => null,
                'description' => null,
                'event_date' => $when,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Status changes and backfilled timeline entries are kept: they are
        // valid data either way. Restoring the unique index would fail once a
        // container has been reused, so only do it when it is still safe.
        $duplicates = DB::table('shipments')
            ->select('container_number')
            ->groupBy('container_number')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $duplicates) {
            Schema::table('shipments', function (Blueprint $table) {
                $table->dropIndex(['container_number']);
                $table->unique('container_number');
            });
        }
    }
};
