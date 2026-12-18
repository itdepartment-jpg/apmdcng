<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * How statuses from the earlier free-text/fixed list map onto the new
     * file stages. Hard-coded so later config changes cannot alter it.
     */
    private const STAGE_MAP = [
        'ARRIVED AT PORT' => 'ARRIVED AT PORT',
        'DISCHARGED' => 'DISCHARGED',
        'UNSTUFFED' => 'UNSTUFFED',
        'READY FOR COLLECTION' => 'UNSTUFFED',
        'DELIVERED' => 'COMPLETED',
        'CANCELLED' => 'CANCELLED',
    ];

    private const DEFAULT_STAGE = 'SELF SERVICE OPEN';

    private const PERMISSIONS = [
        'shipments.front-desk' => ['admin', 'front-desk'],
        'shipments.it' => ['admin', 'it-desk'],
    ];

    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->string('file_number')->nullable()->unique()->after('id');
            $table->timestamp('pre_alert_received_at')->nullable();
            $table->string('master_bl_number')->nullable()->index();
            $table->string('voyage_number')->nullable();
            $table->string('port_of_loading')->nullable();
            $table->string('port_of_discharge')->nullable();
            $table->string('rotation_number')->nullable()->unique();
            $table->string('holder')->default('front_desk')->index();
            $table->timestamp('self_service_at')->nullable();
            $table->text('cancel_reason')->nullable();
        });

        Schema::create('consignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('house_bl_number')->unique();
            $table->string('consignee_name');
            $table->string('consignee_phone')->nullable();
            $table->string('consignee_email')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('packages')->nullable();
            $table->string('package_type')->nullable();
            $table->decimal('weight_kg', 12, 2)->nullable();
            $table->decimal('cbm', 10, 3)->nullable();
            $table->string('status')->default('IN CONTAINER');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::table('shipment_tracking_events', function (Blueprint $table) {
            $table->foreignId('consignment_id')->nullable()->after('shipment_id')
                ->constrained()->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('stage')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamp('notified_at')->nullable();
        });

        // Existing shipments: give each a file number and a stage. They were
        // already visible to customers, so self-service stays open for them.
        foreach (DB::table('shipments')->get(['id', 'status', 'created_at']) as $shipment) {
            $year = $shipment->created_at ? substr((string) $shipment->created_at, 0, 4) : date('Y');

            DB::table('shipments')->where('id', $shipment->id)->update([
                'file_number' => sprintf('APM-%s-%06d', $year, $shipment->id),
                'status' => self::STAGE_MAP[$shipment->status] ?? self::DEFAULT_STAGE,
                'holder' => 'front_desk',
                'self_service_at' => $shipment->created_at ?? now(),
            ]);
        }

        $this->grantPermissions();
    }

    public function down(): void
    {
        Schema::table('shipment_tracking_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consignment_id');
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['stage', 'department', 'is_public', 'notified_at']);
        });

        Schema::dropIfExists('consignments');

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropUnique(['file_number']);
            $table->dropUnique(['rotation_number']);
            $table->dropIndex(['master_bl_number']);
            $table->dropIndex(['holder']);
            $table->dropColumn([
                'file_number', 'pre_alert_received_at', 'master_bl_number', 'voyage_number',
                'port_of_loading', 'port_of_discharge', 'rotation_number', 'holder',
                'self_service_at', 'cancel_reason',
            ]);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->where('guard_name', 'web')->delete();
        Role::whereIn('name', ['front-desk', 'it-desk'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Additive, like 2026_12_18_000000: roles edited in the UI keep their
     * other permissions.
     */
    private function grantPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission => $roles) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);

            foreach ($roles as $roleName) {
                // front-desk and it-desk are new; admin only gains the grant if it exists.
                $role = $roleName === 'admin'
                    ? Role::where('name', 'admin')->where('guard_name', 'web')->first()
                    : Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);

                $role?->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
