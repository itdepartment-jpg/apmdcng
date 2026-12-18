<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Partner;
use App\Models\Shipment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShipmentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Partner $partner;

    private Carrier $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->partner = Partner::create(['name' => 'Acme Importers Ltd']);
        $this->carrier = Carrier::create(['name' => 'Maersk']);
    }

    private function createShipment(array $overrides = [])
    {
        return $this->actingAs($this->admin)->post(route('admin.shipments.store'), [
            'pre_alert_received_at' => now()->toDateString(),
            'container_number' => 'MSCU1234567',
            'container_size' => '40FT',
            'vessel_name' => 'MV Atlantic',
            'partner_id' => $this->partner->id,
            'carrier_id' => $this->carrier->id,
            ...$overrides,
        ]);
    }

    public function test_tracking_numbers_are_random_and_numbers_are_never_reused(): void
    {
        $this->createShipment(['container_number' => 'AAAU1111111']);
        $this->createShipment(['container_number' => 'BBBU2222222']);

        [$first, $second] = Shipment::orderBy('id')->get()->all();

        $this->assertMatchesRegularExpression('/^APMDC-[2-9A-HJKMNP-Z]{10}$/', $first->tracking_number);
        $this->assertNotSame($first->tracking_number, $second->tracking_number);

        $this->actingAs($this->admin)->delete(route('admin.shipments.destroy', $second));
        $this->createShipment(['container_number' => 'CCCU3333333']);

        $third = Shipment::latest('id')->first();

        $this->assertNotSame($second->file_number, $third->file_number);
        $this->assertNotSame($second->shipment_reference, $third->shipment_reference);
        $this->assertSame(sprintf('APM-%s-%06d', now()->year, $third->id), $third->file_number);
    }

    public function test_a_container_cannot_be_on_two_active_files(): void
    {
        $this->createShipment()->assertSessionHasNoErrors();
        $this->createShipment(['container_number' => 'mscu1234567'])->assertSessionHasErrors('container_number');

        $this->assertSame(1, Shipment::count());
    }

    public function test_file_details_can_be_corrected_without_touching_the_stage(): void
    {
        $this->createShipment();
        $shipment = Shipment::firstOrFail();

        $this->actingAs($this->admin)->put(route('admin.shipments.update', $shipment), [
            'pre_alert_received_at' => now()->toDateString(),
            'container_number' => 'MSCU1234567',
            'container_size' => '20FT',
            'vessel_name' => 'MV Pacific',
            'partner_id' => $this->partner->id,
            'carrier_id' => $this->carrier->id,
            'status' => 'COMPLETED', // ignored: not a file detail
        ])->assertSessionHasNoErrors();

        $shipment->refresh();
        $this->assertSame('MV Pacific', $shipment->vessel_name);
        $this->assertSame('PRE ALERT RECEIVED', $shipment->status);
    }

    public function test_public_tracking_is_rate_limited(): void
    {
        $statuses = collect(range(1, 11))->map(
            fn ($i) => $this->post(route('tracking.track'), ['tracking_number' => "GUESS{$i}"])->status()
        );

        $this->assertNotContains(429, $statuses->take(10)->all());
        $this->assertSame(429, $statuses->last());
    }

    public function test_earlier_data_migration_maps_old_statuses_and_backfills_the_timeline(): void
    {
        $base = [
            'container_size' => '40FT', 'vessel_name' => 'MV X',
            'partner_id' => $this->partner->id, 'carrier_id' => $this->carrier->id,
            'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('shipments')->insert([
            [...$base, 'shipment_reference' => 'SHP-1', 'tracking_number' => 'T1', 'container_number' => 'C1', 'status' => ' in transit '],
            [...$base, 'shipment_reference' => 'SHP-2', 'tracking_number' => 'T2', 'container_number' => 'C2', 'status' => 'UNSTUFFED'],
            [...$base, 'shipment_reference' => 'SHP-3', 'tracking_number' => 'T3', 'container_number' => 'C3', 'status' => 'Held by customs'],
        ]);

        $migration = require database_path('migrations/2026_12_18_000002_tidy_shipment_statuses_and_containers.php');

        // RefreshDatabase already ran it on an empty table: roll back the
        // schema change, then run it again over the old-style rows.
        DB::table('shipment_tracking_events')->delete();
        $migration->down();
        $migration->up();

        $this->assertSame(
            ['ON TRANSIT', 'UNSTUFFED', 'Held by customs'],
            Shipment::orderBy('id')->pluck('status')->all()
        );
        $this->assertSame(3, DB::table('shipment_tracking_events')->count());
        $this->assertSame('On Transit', DB::table('shipment_tracking_events')->orderBy('id')->value('status'));
    }
}
