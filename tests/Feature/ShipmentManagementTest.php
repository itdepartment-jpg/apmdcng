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
            'container_number' => 'MSCU1234567',
            'container_size' => '40FT',
            'vessel_name' => 'MV Atlantic',
            'partner_id' => $this->partner->id,
            'carrier_id' => $this->carrier->id,
            'status' => 'BOOKED',
            ...$overrides,
        ]);
    }

    public function test_tracking_numbers_are_random_and_references_are_never_reused(): void
    {
        $this->createShipment(['container_number' => 'AAAU1111111']);
        $this->createShipment(['container_number' => 'BBBU2222222']);

        [$first, $second] = Shipment::orderBy('id')->get()->all();

        $this->assertMatchesRegularExpression('/^APMDC-[2-9A-HJKMNP-Z]{10}$/', $first->tracking_number);
        $this->assertNotSame($first->tracking_number, $second->tracking_number);

        $this->actingAs($this->admin)->delete(route('admin.shipments.destroy', $second));
        $this->createShipment(['container_number' => 'CCCU3333333']);

        $third = Shipment::latest('id')->first();

        $this->assertNotSame($second->shipment_reference, $third->shipment_reference);
        $this->assertNotSame($second->tracking_number, $third->tracking_number);
        $this->assertSame(sprintf('SHP-%s-%06d', now()->year, $third->id), $third->shipment_reference);
    }

    public function test_status_must_come_from_the_fixed_list(): void
    {
        $this->createShipment(['status' => 'Somewhere at sea'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseCount('shipments', 0);
    }

    public function test_a_container_can_be_reused_once_its_shipment_is_finished(): void
    {
        $this->createShipment()->assertSessionHasNoErrors();

        $this->createShipment()->assertSessionHasErrors('container_number');

        $first = Shipment::firstOrFail();
        $this->actingAs($this->admin)->put(route('admin.shipments.update', $first), [
            ...$first->only(['container_number', 'container_size', 'vessel_name', 'partner_id', 'carrier_id']),
            'status' => 'DELIVERED',
        ])->assertSessionHasNoErrors();

        $this->createShipment()->assertSessionHasNoErrors();

        $this->assertSame(2, Shipment::where('container_number', 'MSCU1234567')->count());
    }

    public function test_status_changes_and_notes_build_the_tracking_timeline(): void
    {
        $this->createShipment(['event_location' => 'Antwerp warehouse']);
        $shipment = Shipment::firstOrFail();

        $this->assertSame(1, $shipment->trackingEvents()->count());

        $payload = [
            ...$shipment->only(['container_number', 'container_size', 'vessel_name', 'partner_id', 'carrier_id']),
            'status' => 'ON TRANSIT',
            'event_location' => 'Port of Antwerp',
            'event_note' => 'Vessel departed.',
        ];

        $this->actingAs($this->admin)->put(route('admin.shipments.update', $shipment), $payload);

        // Saving again with no status change and no note adds nothing.
        $this->actingAs($this->admin)->put(route('admin.shipments.update', $shipment), [
            ...$payload,
            'event_location' => null,
            'event_note' => null,
        ]);

        $events = $shipment->fresh()->trackingEvents;

        $this->assertCount(2, $events);
        $this->assertSame('On Transit', $events->first()->status);
        $this->assertSame('Port of Antwerp', $events->first()->location);
        $this->assertSame('Vessel departed.', $events->first()->description);
    }

    public function test_dashboard_counts_match_the_fixed_statuses(): void
    {
        $this->createShipment(['container_number' => 'AAAU1111111', 'status' => 'ON TRANSIT']);
        $this->createShipment(['container_number' => 'BBBU2222222', 'status' => 'AWAITING LOADING']);
        $this->createShipment(['container_number' => 'CCCU3333333', 'status' => 'DELIVERED']);

        $stats = $this->actingAs($this->admin)
            ->get(route('admin.shipments.index'))
            ->viewData('page')['props']['stats'];

        $this->assertSame(
            ['total' => 3, 'on_transit' => 1, 'awaiting_loading' => 1, 'delivered' => 1],
            $stats
        );
    }

    public function test_public_tracking_hides_the_customer_and_shows_the_timeline(): void
    {
        $this->createShipment(['event_note' => 'Cargo received at our warehouse']);
        $shipment = Shipment::firstOrFail();
        auth()->logout();

        $this->post(route('tracking.track'), ['tracking_number' => strtolower($shipment->tracking_number)])
            ->assertOk()
            ->assertSee('MV Atlantic')
            ->assertSee('Cargo received at our warehouse')
            ->assertDontSee('Acme Importers Ltd');
    }

    public function test_container_lookup_finds_the_latest_voyage(): void
    {
        $this->createShipment(['vessel_name' => 'MV Old Voyage', 'status' => 'DELIVERED']);
        $this->createShipment(['vessel_name' => 'MV New Voyage']);
        auth()->logout();

        $this->post(route('tracking.track'), ['tracking_number' => 'mscu1234567'])
            ->assertOk()
            ->assertSee('MV New Voyage')
            ->assertDontSee('MV Old Voyage');
    }

    public function test_public_tracking_is_rate_limited(): void
    {
        $statuses = collect(range(1, 11))->map(
            fn ($i) => $this->post(route('tracking.track'), ['tracking_number' => "GUESS{$i}"])->status()
        );

        $this->assertNotContains(429, $statuses->take(10)->all());
        $this->assertSame(429, $statuses->last());
    }

    public function test_admin_show_route_no_longer_exists(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.shipments.show'));
    }

    public function test_data_migration_maps_old_statuses_and_backfills_the_timeline(): void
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
