<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\Consignment;
use App\Models\Shipment;
use App\Models\ShipmentTrackingEvent;
use App\Models\User;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\ConsignmentUpdate;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

use function Illuminate\Support\defer;

/**
 * The only place a shipment file's stage, holder or consignment status
 * changes. Enforces the stage order, which department may act, that the
 * physical file is with that department, and each stage's requirements;
 * records who did what; and emails consignees at key stages.
 */
class ShipmentWorkflow
{
    private const PERMISSIONS = [
        'front_desk' => 'shipments.front-desk',
        'it' => 'shipments.it',
    ];

    /**
     * The stage that comes next for this file, or null when it is finished
     * or the next step is automatic.
     */
    public function nextStage(Shipment $shipment): ?string
    {
        if ($shipment->isFinished()) {
            return null;
        }

        $keys = array_keys(Shipment::stages());
        $index = array_search($shipment->status, $keys, true);
        $next = $index === false ? null : ($keys[$index + 1] ?? null);

        if ($next === null || $this->stage($next)['department'] === 'system') {
            return null;
        }

        return $next;
    }

    /**
     * @return array<string, mixed>
     */
    public function stage(string $key): array
    {
        return Shipment::stages()[$key] ?? throw new WorkflowException("Unknown stage {$key}.");
    }

    public function userCanActFor(User $user, string $department): bool
    {
        $permission = self::PERMISSIONS[$department] ?? null;

        return $permission !== null && $user->can($permission);
    }

    /**
     * Why the user cannot take the next step, or null if they can.
     */
    public function blockerFor(Shipment $shipment, User $user): ?string
    {
        $next = $this->nextStage($shipment);

        if ($next === null) {
            return $shipment->isFinished()
                ? 'This file is '.strtolower($shipment->status_label).'.'
                : 'This file moves on automatically once every consignment is delivered.';
        }

        $department = $this->stage($next)['department'];

        if (! $this->userCanActFor($user, $department)) {
            return 'The next step ('.$this->stage($next)['label'].') is for '
                .config("shipments.departments.{$department}").'.';
        }

        if ($shipment->holder !== $department) {
            return 'The file is with '.$shipment->holder_label.'. It must be handed to '
                .config("shipments.departments.{$department}").' first.';
        }

        return null;
    }

    /**
     * Move the file to its next stage.
     *
     * @param  array{rotation_number?: ?string, note?: ?string, location?: ?string}  $data
     */
    public function advance(Shipment $shipment, User $user, array $data = []): ShipmentTrackingEvent
    {
        if ($blocker = $this->blockerFor($shipment, $user)) {
            throw new WorkflowException($blocker);
        }

        $next = $this->nextStage($shipment);
        $stage = $this->stage($next);

        $this->checkRequirement($shipment, $stage, $data);

        $event = DB::transaction(function () use ($shipment, $user, $data, $next, $stage) {
            $shipment->forceFill(['status' => $next]);

            if (isset($stage['holder'])) {
                $shipment->holder = $stage['holder'];
            }

            if (($stage['requires'] ?? null) === 'rotation_number') {
                $shipment->rotation_number = strtoupper(trim($data['rotation_number']));
            }

            if ($next === config('shipments.self_service_stage')) {
                $shipment->self_service_at = now();
            }

            $shipment->save();

            return $this->record($shipment, $user, $next, $stage['department'], [
                'status' => $stage['public'] ?? $stage['label'],
                'is_public' => $stage['public'] !== null,
                'description' => $data['note'] ?? null,
                'location' => $data['location'] ?? null,
            ]);
        });

        if (! empty($stage['notify'])) {
            $this->notify($shipment->consignments, $event, $stage['public'] ?? $stage['label'], $data['note'] ?? null);
        }

        return $event;
    }

    /**
     * A free update on the timeline without changing stage, e.g. a delay.
     */
    public function addUpdate(Shipment $shipment, User $user, string $note, ?string $location, bool $public): ShipmentTrackingEvent
    {
        $department = $this->actingDepartment($user, $shipment);

        return $this->record($shipment, $user, null, $department, [
            'status' => 'Update',
            'is_public' => $public,
            'description' => $note,
            'location' => $location,
        ]);
    }

    public function cancel(Shipment $shipment, User $user, string $reason): ShipmentTrackingEvent
    {
        if ($shipment->isFinished()) {
            throw new WorkflowException('This file is already '.strtolower($shipment->status_label).'.');
        }

        if (! $user->can('shipments.front-desk') && ! $user->can('manage shipments')) {
            throw new WorkflowException('Only Front Desk or an administrator can cancel a file.');
        }

        return DB::transaction(function () use ($shipment, $user, $reason) {
            $shipment->forceFill([
                'status' => config('shipments.cancelled.key'),
                'cancel_reason' => $reason,
            ])->save();

            return $this->record($shipment, $user, config('shipments.cancelled.key'), 'front_desk', [
                'status' => config('shipments.cancelled.public'),
                'is_public' => true,
                'description' => $reason,
            ]);
        });
    }

    /**
     * Mark one customer's cargo ready for collection or delivered.
     */
    public function setConsignmentStatus(Consignment $consignment, User $user, string $status): ShipmentTrackingEvent
    {
        $shipment = $consignment->shipment;
        $definition = Consignment::statuses()[$status] ?? throw new WorkflowException("Unknown status {$status}.");

        if (! $this->userCanActFor($user, 'front_desk')) {
            throw new WorkflowException('Only Front Desk can update a consignment.');
        }

        if ($shipment->isCancelled()) {
            throw new WorkflowException('This file is cancelled.');
        }

        $required = [
            'READY FOR COLLECTION' => ['consignment' => 'IN CONTAINER', 'stage' => 'UNSTUFFED'],
            'DELIVERED' => ['consignment' => 'READY FOR COLLECTION', 'stage' => 'UNSTUFFED'],
        ][$status] ?? throw new WorkflowException("{$definition['label']} cannot be set by hand.");

        if ($consignment->status !== $required['consignment']) {
            throw new WorkflowException('This cargo must be '.strtolower(Consignment::statuses()[$required['consignment']]['label']).' first.');
        }

        if ($shipment->status !== $required['stage']) {
            throw new WorkflowException('The container must be unstuffed first.');
        }

        $event = DB::transaction(function () use ($consignment, $shipment, $user, $status, $definition) {
            $consignment->forceFill([
                'status' => $status,
                'delivered_at' => $status === 'DELIVERED' ? now() : $consignment->delivered_at,
            ])->save();

            $event = $this->record($shipment, $user, $status, 'front_desk', [
                'consignment_id' => $consignment->id,
                'status' => $definition['public'] ?? $definition['label'],
                'is_public' => $definition['public'] !== null,
            ]);

            $this->completeIfAllDelivered($shipment, $user);

            return $event;
        });

        if (! empty($definition['notify'])) {
            $this->notify(collect([$consignment]), $event, $definition['public'] ?? $definition['label']);
        }

        return $event;
    }

    private function completeIfAllDelivered(Shipment $shipment, User $user): void
    {
        $consignments = $shipment->consignments()->get();

        if ($consignments->isEmpty() || $consignments->contains(fn (Consignment $c) => ! $c->isDelivered())) {
            return;
        }

        $stage = $this->stage('COMPLETED');

        $shipment->forceFill(['status' => 'COMPLETED'])->save();

        $this->record($shipment, $user, 'COMPLETED', 'system', [
            'status' => $stage['public'] ?? $stage['label'],
            'is_public' => $stage['public'] !== null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $stage
     */
    private function checkRequirement(Shipment $shipment, array $stage, array $data): void
    {
        match ($stage['requires'] ?? null) {
            'consignments' => $shipment->consignments()->exists()
                ?: throw new WorkflowException('Add at least one consignee (house bill of lading) before registering.'),
            'rotation_number' => $this->checkRotationNumber($shipment, $data['rotation_number'] ?? null),
            default => null,
        };
    }

    private function checkRotationNumber(Shipment $shipment, ?string $number): void
    {
        $number = strtoupper(trim((string) $number));

        if ($number === '') {
            throw new WorkflowException('Enter the rotation number.');
        }

        $taken = Shipment::where('rotation_number', $number)->whereKeyNot($shipment->id)->value('file_number');

        if ($taken) {
            throw new WorkflowException("Rotation number {$number} is already used on file {$taken}.");
        }
    }

    /**
     * Which department a general action (like a note) is recorded under.
     */
    private function actingDepartment(User $user, Shipment $shipment): string
    {
        if ($this->userCanActFor($user, $shipment->holder)) {
            return $shipment->holder;
        }

        foreach (array_keys(self::PERMISSIONS) as $department) {
            if ($this->userCanActFor($user, $department)) {
                return $department;
            }
        }

        throw new WorkflowException('You are not on Front Desk or IT.');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function record(Shipment $shipment, User $user, ?string $stage, string $department, array $attributes): ShipmentTrackingEvent
    {
        return $shipment->trackingEvents()->create([
            'stage' => $stage,
            'user_id' => $user->id,
            'department' => $department,
            'event_date' => now(),
            ...$attributes,
        ]);
    }

    /**
     * Email consignees once the response has been sent, so staff do not wait
     * on the mail server and no queue worker is needed.
     *
     * @param  Collection<int, Consignment>  $consignments
     */
    private function notify(Collection $consignments, ShipmentTrackingEvent $event, string $headline, ?string $note = null): void
    {
        $sms = SmsChannel::enabled();

        $recipients = $consignments->filter(
            fn (Consignment $c) => filled($c->consignee_email) || ($sms && filled($c->consignee_phone))
        );

        if ($recipients->isEmpty()) {
            return;
        }

        // defer(): runs once, after this response is sent. A mail failure is
        // logged and never undoes the workflow step that already happened.
        defer(function () use ($recipients, $event, $headline, $note) {
            foreach ($recipients as $consignment) {
                $notifiable = new AnonymousNotifiable;

                if (filled($consignment->consignee_email)) {
                    $notifiable->route('mail', $consignment->consignee_email);
                }

                if (filled($consignment->consignee_phone)) {
                    $notifiable->route(SmsChannel::class, $consignment->consignee_phone);
                }

                try {
                    $notifiable->notify(new ConsignmentUpdate($consignment, $headline, $note));
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            $event->forceFill(['notified_at' => now()])->save();
        });
    }
}
