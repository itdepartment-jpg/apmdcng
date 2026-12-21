<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Consignment;
use App\Models\Partner;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\ConsignmentUpdate;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ShipmentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $frontDesk;

    private User $it;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->frontDesk = User::factory()->create(['name' => 'Ada FrontDesk']);
        $this->frontDesk->assignRole('front-desk');

        $this->it = User::factory()->create(['name' => 'Tunde IT']);
        $this->it->assignRole('it-desk');

        Notification::fake();
    }

    private function registerPreAlert(array $overrides = []): Shipment
    {
        $this->actingAs($this->frontDesk)->post(route('admin.shipments.store'), [
            'pre_alert_received_at' => now()->toDateString(),
            'partner_id' => Partner::create(['name' => 'Antwerp Agent '.uniqid()])->id,
            'carrier_id' => Carrier::create(['name' => 'Maersk '.uniqid()])->id,
            'vessel_name' => 'MV Atlantic',
            'voyage_number' => 'v123',
            'container_number' => 'mscu1234567',
            'container_size' => '40FT',
            'port_of_loading' => 'Antwerp',
            'port_of_discharge' => 'Apapa, Lagos',
            ...$overrides,
        ])->assertSessionHasNoErrors();

        return Shipment::latest('id')->firstOrFail();
    }

    private function addConsignee(Shipment $shipment, array $overrides = []): Consignment
    {
        $this->actingAs($this->frontDesk)->post(route('admin.shipments.consignments.store', $shipment), [
            'house_bl_number' => 'hbl-001',
            'consignee_name' => 'Chidi Okafor',
            'consignee_phone' => '08031234567',
            'consignee_email' => 'chidi@example.com',
            'description' => 'Household goods',
            'packages' => 12,
            'package_type' => 'Cartons',
            'weight_kg' => 540.5,
            'cbm' => 3.2,
            ...$overrides,
        ])->assertSessionHasNoErrors();

        return Consignment::latest('id')->firstOrFail();
    }

    private function advance(User $user, Shipment $shipment, array $data = [])
    {
        return $this->actingAs($user)->post(route('admin.shipments.advance', $shipment), $data);
    }

    /**
     * Walk a file from pre-alert to open self-service.
     */
    private function openFile(): array
    {
        $shipment = $this->registerPreAlert();
        $mine = $this->addConsignee($shipment);
        $theirs = $this->addConsignee($shipment, [
            'house_bl_number' => 'HBL-002',
            'consignee_name' => 'Ngozi Bello',
            'consignee_phone' => '08099999999',
            'consignee_email' => 'ngozi@example.com',
        ]);

        $this->advance($this->frontDesk, $shipment);                       // FILED
        $this->advance($this->frontDesk, $shipment);                       // REGISTERED
        $this->advance($this->frontDesk, $shipment);                       // SENT TO IT
        $this->advance($this->it, $shipment);                              // CARGO UPLOADED
        $this->advance($this->it, $shipment, ['rotation_number' => 'r2026/00123']); // ROTATION ISSUED
        $this->advance($this->it, $shipment);                              // RETURNED TO FRONT DESK
        $this->advance($this->frontDesk, $shipment);                       // SELF SERVICE OPEN

        return [$shipment->fresh(), $mine, $theirs];
    }

    public function test_the_full_process_from_pre_alert_to_customer_self_service(): void
    {
        [$shipment, $mine] = $this->openFile();

        $this->assertSame('SELF SERVICE OPEN', $shipment->status);
        $this->assertSame('front_desk', $shipment->holder);
        $this->assertSame('R2026/00123', $shipment->rotation_number);
        $this->assertNotNull($shipment->self_service_at);
        $this->assertMatchesRegularExpression('/^APM-\d{4}-\d{6}$/', $shipment->file_number);

        // Every step is in the audit trail with who and which department.
        $trail = $shipment->trackingEvents()->with('user')->reorder('id')->get();
        $this->assertSame(
            ['PRE ALERT RECEIVED', 'FILED', 'REGISTERED', 'SENT TO IT', 'CARGO UPLOADED', 'ROTATION ISSUED', 'RETURNED TO FRONT DESK', 'SELF SERVICE OPEN'],
            $trail->pluck('stage')->all()
        );
        $this->assertSame('Tunde IT', $trail->firstWhere('stage', 'ROTATION ISSUED')->user->name);
        $this->assertSame('it', $trail->firstWhere('stage', 'ROTATION ISSUED')->department);

        auth()->logout();

        $this->post(route('tracking.track'), ['tracking_number' => strtolower($mine->house_bl_number)])
            ->assertOk()
            ->assertSee('Chidi Okafor')
            ->assertSee('R2026/00123')
            ->assertSee('Household goods')
            ->assertSee('In transit');
    }

    public function test_the_file_moves_between_desks_and_each_desk_sees_its_own_queue(): void
    {
        $shipment = $this->registerPreAlert();
        $this->addConsignee($shipment);

        foreach (range(1, 3) as $step) {
            $this->advance($this->frontDesk, $shipment);
        }

        $this->assertSame('it', $shipment->fresh()->holder);

        $itQueue = $this->actingAs($this->it)->get(route('admin.shipments.index'))->viewData('page')['props']['shipments']['data'];
        $fdQueue = $this->actingAs($this->frontDesk)->get(route('admin.shipments.index'))->viewData('page')['props']['shipments']['data'];

        $this->assertSame([$shipment->id], array_column($itQueue, 'id'));
        $this->assertSame([], array_column($fdQueue, 'id'));
    }

    public function test_departments_cannot_do_each_others_steps_or_skip_ahead(): void
    {
        $shipment = $this->registerPreAlert();
        $this->addConsignee($shipment);

        // IT cannot do Front Desk's filing step.
        $this->advance($this->it, $shipment)->assertSessionHasErrors('workflow');
        $this->assertSame('PRE ALERT RECEIVED', $shipment->fresh()->status);

        $this->advance($this->frontDesk, $shipment); // FILED
        $this->advance($this->frontDesk, $shipment); // REGISTERED
        $this->advance($this->frontDesk, $shipment); // SENT TO IT

        // Front Desk cannot do IT's step, even though the file exists.
        $this->advance($this->frontDesk, $shipment)->assertSessionHasErrors('workflow');
        $this->assertSame('SENT TO IT', $shipment->fresh()->status);

        // Only one step at a time: there is no way to jump to self-service.
        $this->advance($this->it, $shipment); // CARGO UPLOADED
        $this->assertSame('CARGO UPLOADED', $shipment->fresh()->status);
    }

    public function test_registering_needs_consignees_and_the_rotation_number_is_required_and_unique(): void
    {
        $shipment = $this->registerPreAlert();
        $this->advance($this->frontDesk, $shipment); // FILED

        $this->advance($this->frontDesk, $shipment)
            ->assertSessionHasErrors(['workflow' => 'Add at least one consignee (house bill of lading) before registering.']);

        $this->addConsignee($shipment);
        $this->advance($this->frontDesk, $shipment); // REGISTERED
        $this->advance($this->frontDesk, $shipment); // SENT TO IT
        $this->advance($this->it, $shipment);        // CARGO UPLOADED

        $this->advance($this->it, $shipment)->assertSessionHasErrors('workflow');

        $other = $this->registerPreAlert(['container_number' => 'TGHU7654321']);
        $other->forceFill(['rotation_number' => 'ROT-1'])->save();

        $this->advance($this->it, $shipment, ['rotation_number' => 'rot-1'])
            ->assertSessionHasErrors(['workflow' => "Rotation number ROT-1 is already used on file {$other->file_number}."]);

        $this->assertSame('CARGO UPLOADED', $shipment->fresh()->status);
    }

    public function test_consignees_are_locked_once_the_file_goes_to_it(): void
    {
        $shipment = $this->registerPreAlert();
        $consignment = $this->addConsignee($shipment);
        foreach (range(1, 3) as $step) {
            $this->advance($this->frontDesk, $shipment);
        }

        $this->actingAs($this->frontDesk)
            ->post(route('admin.shipments.consignments.store', $shipment), [
                'house_bl_number' => 'LATE-1', 'consignee_name' => 'Late Customer',
            ])
            ->assertSessionHasErrors('workflow');

        $this->actingAs($this->frontDesk)
            ->delete(route('admin.shipments.consignments.destroy', [$shipment, $consignment]))
            ->assertSessionHasErrors('workflow');

        // Details can still be corrected.
        $this->actingAs($this->frontDesk)
            ->put(route('admin.shipments.consignments.update', [$shipment, $consignment]), [
                'house_bl_number' => 'HBL-001', 'consignee_name' => 'Chidi Okafor Jnr',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $shipment->consignments()->count());
        $this->assertSame('Chidi Okafor Jnr', $consignment->fresh()->consignee_name);
    }

    public function test_it_staff_cannot_register_pre_alerts_or_edit_consignees(): void
    {
        $this->actingAs($this->it)->get(route('admin.shipments.create'))->assertForbidden();

        $shipment = $this->registerPreAlert();

        $this->actingAs($this->it)
            ->post(route('admin.shipments.consignments.store', $shipment), [
                'house_bl_number' => 'X', 'consignee_name' => 'X',
            ])
            ->assertForbidden();

        $this->actingAs($this->it)->get(route('admin.shipments.show', $shipment))->assertOk();
    }

    public function test_customers_see_nothing_before_front_desk_opens_self_service(): void
    {
        $shipment = $this->registerPreAlert();
        $this->addConsignee($shipment);
        foreach (range(1, 3) as $step) {
            $this->advance($this->frontDesk, $shipment);
        }
        auth()->logout();

        $this->post(route('tracking.track'), ['tracking_number' => 'HBL-001'])
            ->assertOk()
            ->assertSee('Your cargo is registered')
            ->assertDontSee('Chidi Okafor')
            ->assertDontSee('MSCU1234567')
            ->assertDontSee('MV Atlantic');
    }

    public function test_customers_only_ever_see_their_own_cargo_and_public_steps(): void
    {
        [$shipment, $mine] = $this->openFile();
        auth()->logout();

        $this->post(route('tracking.track'), ['tracking_number' => 'HBL-001'])
            ->assertOk()
            ->assertDontSee('Ngozi Bello')
            ->assertDontSee('HBL-002')
            ->assertDontSee('08031234567')
            ->assertDontSee('chidi@example.com')
            ->assertDontSee($shipment->partner->name)
            ->assertDontSee('Sent to IT')
            ->assertDontSee('Returned to Front Desk')
            ->assertDontSee('Tunde IT');
    }

    public function test_the_container_number_no_longer_finds_cargo(): void
    {
        $this->openFile();
        auth()->logout();

        $this->post(route('tracking.track'), ['tracking_number' => 'MSCU1234567'])
            ->assertSessionHasErrors('tracking_number');
    }

    public function test_consignees_are_emailed_at_key_stages_and_only_about_their_own_cargo(): void
    {
        [$shipment, $mine, $theirs] = $this->openFile();

        // Opening self-service emails everyone in the file.
        Notification::assertSentOnDemandTimes(ConsignmentUpdate::class, 2);

        $this->advance($this->frontDesk, $shipment); // ARRIVED AT PORT: emails everyone
        $this->advance($this->frontDesk, $shipment); // DISCHARGED: no email
        $this->advance($this->frontDesk, $shipment); // UNSTUFFED: no email
        Notification::assertSentOnDemandTimes(ConsignmentUpdate::class, 4);

        $this->actingAs($this->frontDesk)->patch(
            route('admin.shipments.consignments.status', [$shipment, $mine]),
            ['status' => 'READY FOR COLLECTION']
        )->assertSessionHasNoErrors();

        Notification::assertSentOnDemand(
            ConsignmentUpdate::class,
            fn (ConsignmentUpdate $n, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'chidi@example.com'
                && $n->headline === 'Your cargo is ready for collection'
        );
        Notification::assertSentOnDemandTimes(ConsignmentUpdate::class, 5);

        $this->assertNotNull($shipment->trackingEvents()->where('stage', 'SELF SERVICE OPEN')->value('notified_at'));
    }

    public function test_the_file_completes_when_every_consignee_has_their_cargo(): void
    {
        [$shipment, $mine, $theirs] = $this->openFile();
        foreach (range(1, 3) as $step) {
            $this->advance($this->frontDesk, $shipment); // ARRIVED, DISCHARGED, UNSTUFFED
        }

        // Delivery needs "ready for collection" first.
        $this->actingAs($this->frontDesk)
            ->patch(route('admin.shipments.consignments.status', [$shipment, $mine]), ['status' => 'DELIVERED'])
            ->assertSessionHasErrors('workflow');

        foreach ([$mine, $theirs] as $consignment) {
            foreach (['READY FOR COLLECTION', 'DELIVERED'] as $status) {
                $this->actingAs($this->frontDesk)
                    ->patch(route('admin.shipments.consignments.status', [$shipment, $consignment]), ['status' => $status])
                    ->assertSessionHasNoErrors();
            }

            if ($consignment->is($mine)) {
                $this->assertSame('UNSTUFFED', $shipment->fresh()->status);
            }
        }

        $this->assertSame('COMPLETED', $shipment->fresh()->status);

        // A completed file frees its container for the next voyage.
        $this->registerPreAlert();
        $this->assertSame(2, Shipment::where('container_number', 'MSCU1234567')->count());
    }

    public function test_cancelling_needs_a_reason_and_is_shown_to_customers(): void
    {
        [$shipment, $mine] = $this->openFile();

        $this->actingAs($this->it)
            ->post(route('admin.shipments.cancel', $shipment), ['reason' => 'x'])
            ->assertForbidden();

        $this->actingAs($this->frontDesk)
            ->post(route('admin.shipments.cancel', $shipment), ['reason' => 'Shipper withdrew the cargo.'])
            ->assertSessionHasNoErrors();

        $this->assertSame('CANCELLED', $shipment->fresh()->status);

        auth()->logout();
        $this->post(route('tracking.track'), ['tracking_number' => 'HBL-001'])
            ->assertSee('Cancelled')
            ->assertSee('Shipper withdrew the cargo.');
    }

    public function test_internal_updates_stay_internal(): void
    {
        [$shipment] = $this->openFile();

        $this->actingAs($this->it)->post(route('admin.shipments.updates.store', $shipment), [
            'note' => 'Re-lodged manifest after customs query',
            'is_public' => false,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->frontDesk)->post(route('admin.shipments.updates.store', $shipment), [
            'note' => 'Vessel delayed by weather',
            'is_public' => true,
        ]);

        auth()->logout();
        $this->post(route('tracking.track'), ['tracking_number' => 'HBL-001'])
            ->assertSee('Vessel delayed by weather')
            ->assertDontSee('Re-lodged manifest');
    }

    public function test_the_workspace_shows_each_user_only_their_next_action(): void
    {
        $shipment = $this->registerPreAlert();

        $asFrontDesk = $this->actingAs($this->frontDesk)->get(route('admin.shipments.show', $shipment))->viewData('page')['props'];
        $asIt = $this->actingAs($this->it)->get(route('admin.shipments.show', $shipment))->viewData('page')['props'];

        $this->assertSame('FILED', $asFrontDesk['next']['key']);
        $this->assertNull($asFrontDesk['blocker']);
        $this->assertTrue($asFrontDesk['can']['addConsignees']);

        $this->assertSame('The next step (Printed & filed) is for Front Desk.', $asIt['blocker']);
        $this->assertFalse($asIt['can']['addConsignees']);
    }

    public function test_front_desk_can_find_returning_consignees_by_name(): void
    {
        $first = $this->registerPreAlert();
        $this->addConsignee($first, ['consignee_phone' => '08000000000', 'consignee_email' => 'old@example.com']);
        $this->addConsignee($first, [
            'house_bl_number' => 'HBL-002', 'consignee_name' => 'Ngozi Bello',
            'consignee_phone' => '08099999999', 'consignee_email' => 'ngozi@example.com',
        ]);

        $second = $this->registerPreAlert(['container_number' => 'TGHU7654321']);
        $this->addConsignee($second, ['house_bl_number' => 'HBL-003', 'consignee_name' => 'chidi  okafor ']);

        $search = fn (string $q) => $this->actingAs($this->frontDesk)
            ->getJson(route('admin.shipments.consignees.search', ['q' => $q]));

        // One row per person, with their latest contact details.
        $search('okaf')->assertOk()->assertExactJson([
            ['name' => 'chidi  okafor', 'phone' => '08031234567', 'email' => 'chidi@example.com'],
        ]);

        $search('bel')->assertExactJson([
            ['name' => 'Ngozi Bello', 'phone' => '08099999999', 'email' => 'ngozi@example.com'],
        ]);

        $search('c')->assertExactJson([]);
        $search('%%')->assertExactJson([]);
        $search('zz%')->assertExactJson([]);

        // Customer contact details are for Front Desk only.
        $this->actingAs($this->it)
            ->getJson(route('admin.shipments.consignees.search', ['q' => 'chidi']))
            ->assertForbidden();
    }

    public function test_front_desk_and_it_can_manage_partners_and_carriers(): void
    {
        foreach ([$this->frontDesk, $this->it] as $user) {
            $this->actingAs($user)->get(route('admin.partners.index'))->assertOk();
            $this->actingAs($user)->get(route('admin.carriers.create'))->assertOk();

            $this->actingAs($user)->post(route('admin.partners.store'), ['name' => "Partner by {$user->name}", 'is_active' => true])
                ->assertSessionHasNoErrors();
            $this->actingAs($user)->post(route('admin.carriers.store'), ['name' => "Carrier by {$user->name}", 'is_active' => true])
                ->assertSessionHasNoErrors();

            $this->assertTrue(Partner::where('name', "Partner by {$user->name}")->exists());
            $this->assertTrue(Carrier::where('name', "Carrier by {$user->name}")->exists());

            $this->actingAs($user)->get(route('admin.shipments.index'))
                ->assertInertia(fn ($page) => $page->where('auth.user.can.managePartnersAndCarriers', true));
        }

        $this->actingAs(User::factory()->create())->get(route('admin.partners.index'))->assertForbidden();
    }

    public function test_the_data_migration_maps_existing_shipments(): void
    {
        $partner = Partner::create(['name' => 'P']);
        $carrier = Carrier::create(['name' => 'C']);
        $base = [
            'container_size' => '40', 'vessel_name' => 'V', 'partner_id' => $partner->id, 'carrier_id' => $carrier->id,
            'created_at' => '2026-07-10 09:00:00', 'updated_at' => '2026-07-10 09:00:00',
        ];

        $migration = require database_path('migrations/2026_12_19_000000_add_shipment_workflow.php');
        $migration->down();

        \DB::table('shipments')->insert([
            [...$base, 'shipment_reference' => 'S1', 'tracking_number' => 'APMDC-2026-000001', 'container_number' => 'C1', 'status' => 'UNSTUFFED'],
            [...$base, 'shipment_reference' => 'S2', 'tracking_number' => 'APMDC-2026-000002', 'container_number' => 'C2', 'status' => 'DELIVERED'],
            [...$base, 'shipment_reference' => 'S3', 'tracking_number' => 'APMDC-2026-000003', 'container_number' => 'C3', 'status' => 'ON TRANSIT'],
        ]);

        $migration->up();

        $shipments = Shipment::orderBy('id')->get();
        $this->assertSame(['UNSTUFFED', 'COMPLETED', 'SELF SERVICE OPEN'], $shipments->pluck('status')->all());
        $this->assertSame('APM-2026-'.sprintf('%06d', $shipments[0]->id), $shipments[0]->file_number);
        $this->assertTrue($shipments->every->isSelfServiceOpen());

        // Old tracking numbers keep working for customers.
        auth()->logout();
        $this->post(route('tracking.track'), ['tracking_number' => 'apmdc-2026-000001'])
            ->assertOk()
            ->assertSee('Container unstuffed at our warehouse');
    }
}
