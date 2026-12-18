<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\WorkflowException;
use App\Http\Controllers\Controller;
use App\Models\Carrier;
use App\Models\Consignment;
use App\Models\Partner;
use App\Models\Shipment;
use App\Services\ShipmentWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ShipmentController extends Controller
{
    public function __construct(private ShipmentWorkflow $workflow)
    {
    }

    /**
     * All shipment files. Front Desk and IT staff see the files currently
     * with their desk first; the "desk" filter switches between views.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $myDesks = $this->desksFor($user);

        // Desk staff land on "with my desk"; everyone can switch to all files.
        $desk = $request->input('desk', $myDesks && ! $user->can('manage shipments') ? 'mine' : 'all');

        $query = Shipment::with(['partner:id,name', 'carrier:id,name'])
            ->withCount('consignments');

        $query->when($desk === 'mine' && $myDesks, fn ($q) => $q->whereIn('holder', $myDesks)->active());

        $query->when($request->filled('search'), function ($query) use ($request) {
            $search = trim($request->input('search'));

            $query->where(function ($query) use ($search) {
                foreach (['file_number', 'shipment_reference', 'tracking_number', 'container_number',
                    'vessel_name', 'master_bl_number', 'rotation_number'] as $column) {
                    $query->orWhere($column, 'like', "%{$search}%");
                }

                $query->orWhereHas('consignments', fn ($q) => $q
                    ->where('house_bl_number', 'like', "%{$search}%")
                    ->orWhere('consignee_name', 'like', "%{$search}%"));
            });
        });

        $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')));
        $query->when($request->filled('partner_id'), fn ($q) => $q->where('partner_id', $request->input('partner_id')));
        $query->when($request->filled('carrier_id'), fn ($q) => $q->where('carrier_id', $request->input('carrier_id')));
        $query->when($request->filled('eta_from'), fn ($q) => $q->whereDate('eta', '>=', $request->input('eta_from')));
        $query->when($request->filled('eta_to'), fn ($q) => $q->whereDate('eta', '<=', $request->input('eta_to')));

        return Inertia::render('Admin/Shipment/Index', [
            'shipments' => $query->latest('id')->paginate(15)->withQueryString(),
            'filters' => [
                ...$request->only(['search', 'status', 'partner_id', 'carrier_id', 'eta_from', 'eta_to']),
                'desk' => $desk,
            ],
            'statuses' => $this->stageOptions(),
            'partners' => Partner::orderBy('name')->get(['id', 'name']),
            'carriers' => Carrier::orderBy('name')->get(['id', 'name']),
            'myDesks' => $myDesks,
            'stats' => [
                'total' => Shipment::count(),
                'with_front_desk' => Shipment::active()->where('holder', 'front_desk')->count(),
                'with_it' => Shipment::active()->where('holder', 'it')->count(),
                'self_service' => Shipment::active()->whereNotNull('self_service_at')->count(),
            ],
            'can' => [
                'register' => $user->can('shipments.front-desk'),
                'delete' => $user->can('manage shipments'),
            ],
        ]);
    }

    /**
     * Register a new pre-alert.
     */
    public function create()
    {
        return Inertia::render('Admin/Shipment/Create', [
            'partners' => Partner::orderBy('name')->get(['id', 'name']),
            'carriers' => Carrier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->normalise($request->validate($this->fileRules()));

        $shipment = DB::transaction(function () use ($validated, $request) {
            $shipment = new Shipment([
                ...$validated,
                // Placeholders until the row has an id; ids are never reused,
                // so numbers stay unique even after deletions.
                'file_number' => 'PENDING-'.Str::uuid(),
                'shipment_reference' => 'PENDING-'.Str::uuid(),
                'tracking_number' => Shipment::generateTrackingNumber(),
            ]);
            $shipment->forceFill(['status' => 'PRE ALERT RECEIVED', 'holder' => 'front_desk'])->save();

            $shipment->update([
                'file_number' => sprintf('APM-%s-%06d', now()->year, $shipment->id),
                'shipment_reference' => sprintf('SHP-%s-%06d', now()->year, $shipment->id),
            ]);

            $shipment->trackingEvents()->create([
                'stage' => 'PRE ALERT RECEIVED',
                'status' => Shipment::stageLabel('PRE ALERT RECEIVED'),
                'is_public' => false,
                'user_id' => $request->user()->id,
                'department' => 'front_desk',
                'description' => 'Pre-alert dated '.$shipment->pre_alert_received_at?->format('d M Y').'.',
                'event_date' => now(),
            ]);

            return $shipment;
        });

        return redirect()
            ->route('admin.shipments.show', $shipment)
            ->with('success', "Pre-alert registered as file {$shipment->file_number}. Add the consignees next.");
    }

    /**
     * The file workspace: progress, the next action, consignees and history.
     */
    public function show(Request $request, Shipment $shipment)
    {
        $user = $request->user();
        $shipment->load([
            'partner:id,name',
            'carrier:id,name',
            'consignments',
            'trackingEvents.user:id,name',
            'trackingEvents.consignment:id,house_bl_number',
        ]);

        $next = $this->workflow->nextStage($shipment);
        $isFrontDesk = $user->can('shipments.front-desk');
        $beforeIt = $this->isBeforeIt($shipment);

        return Inertia::render('Admin/Shipment/Show', [
            'shipment' => $shipment,
            'stages' => collect(Shipment::stages())
                ->map(fn ($stage, $key) => [
                    'key' => $key,
                    'label' => $stage['label'],
                    'department' => config("shipments.departments.{$stage['department']}"),
                ])->values(),
            'next' => $next ? [
                'key' => $next,
                'label' => $this->workflow->stage($next)['label'],
                'department' => config('shipments.departments.'.$this->workflow->stage($next)['department']),
                'requires' => $this->workflow->stage($next)['requires'] ?? null,
                'notifies' => ! empty($this->workflow->stage($next)['notify']),
            ] : null,
            'blocker' => $this->workflow->blockerFor($shipment, $user),
            'consignmentStatuses' => collect(Consignment::statuses())
                ->map(fn ($s, $key) => ['value' => $key, 'label' => $s['label']])->values(),
            'can' => [
                'editFile' => ($isFrontDesk || $user->can('manage shipments')) && ! $shipment->isFinished(),
                'addConsignees' => $isFrontDesk && $beforeIt && ! $shipment->isFinished(),
                'editConsignees' => $isFrontDesk && ! $shipment->isFinished(),
                'removeConsignees' => $isFrontDesk && $beforeIt && ! $shipment->isFinished(),
                'updateConsignments' => $isFrontDesk && $shipment->status === 'UNSTUFFED',
                'addUpdate' => ($isFrontDesk || $user->can('shipments.it')) && ! $shipment->isFinished(),
                'cancel' => ($isFrontDesk || $user->can('manage shipments')) && ! $shipment->isFinished(),
            ],
        ]);
    }

    public function edit(Shipment $shipment)
    {
        return Inertia::render('Admin/Shipment/Edit', [
            'shipment' => $shipment->load(['partner:id,name', 'carrier:id,name']),
            'partners' => Partner::orderBy('name')->get(['id', 'name']),
            'carriers' => Carrier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Correct file details. Stage changes only go through the workflow.
     */
    public function update(Request $request, Shipment $shipment): RedirectResponse
    {
        abort_if($shipment->isFinished(), 403, 'This file is closed.');

        $shipment->update($this->normalise($request->validate($this->fileRules($shipment))));

        return redirect()
            ->route('admin.shipments.show', $shipment)
            ->with('success', 'File details updated.');
    }

    public function destroy(Shipment $shipment): RedirectResponse
    {
        $shipment->delete();

        return redirect()
            ->route('admin.shipments.index')
            ->with('success', "File {$shipment->file_number} deleted.");
    }

    /**
     * Move the file to its next stage.
     */
    public function advance(Request $request, Shipment $shipment): RedirectResponse
    {
        $data = $request->validate([
            'rotation_number' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:1000'],
            'location' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(fn () => $this->workflow->advance($shipment, $request->user(), $data),
            fn () => 'File moved to: '.$shipment->fresh()->status_label.'.');
    }

    /**
     * A timeline note that does not change the stage, e.g. a delay.
     */
    public function addUpdate(Request $request, Shipment $shipment): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
            'location' => ['nullable', 'string', 'max:255'],
            'is_public' => ['boolean'],
        ]);

        return $this->attempt(fn () => $this->workflow->addUpdate(
            $shipment, $request->user(), $data['note'], $data['location'] ?? null, $request->boolean('is_public')
        ), fn () => 'Update added.');
    }

    public function cancel(Request $request, Shipment $shipment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $this->attempt(fn () => $this->workflow->cancel($shipment, $request->user(), $data['reason']),
            fn () => 'File cancelled.');
    }

    /**
     * Run a workflow step and turn a refusal into a form error.
     */
    private function attempt(callable $step, callable $message): RedirectResponse
    {
        try {
            $step();
        } catch (WorkflowException $e) {
            return back()->withErrors(['workflow' => $e->getMessage()]);
        }

        return back()->with('success', $message());
    }

    private function isBeforeIt(Shipment $shipment): bool
    {
        $keys = array_keys(Shipment::stages());

        return array_search($shipment->status, $keys, true) < array_search('SENT TO IT', $keys, true);
    }

    /**
     * @return array<int, string> departments whose files the user works on
     */
    private function desksFor($user): array
    {
        return array_values(array_filter([
            $user->can('shipments.front-desk') ? 'front_desk' : null,
            $user->can('shipments.it') ? 'it' : null,
        ]));
    }

    private function fileRules(?Shipment $shipment = null): array
    {
        return [
            'pre_alert_received_at' => ['required', 'date', 'before_or_equal:now'],
            'partner_id' => ['required', 'exists:partners,id'],
            'carrier_id' => ['required', 'exists:carriers,id'],
            'vessel_name' => ['required', 'string', 'max:255'],
            'voyage_number' => ['nullable', 'string', 'max:50'],
            'master_bl_number' => ['nullable', 'string', 'max:100'],
            'port_of_loading' => ['nullable', 'string', 'max:255'],
            'port_of_discharge' => ['nullable', 'string', 'max:255'],
            'container_size' => ['required', 'string', 'max:50'],
            'eta' => ['nullable', 'date'],
            'container_number' => [
                'required',
                'string',
                'max:255',
                // A container can be reused once its previous file is
                // completed or cancelled, but not while one is still active.
                function (string $attribute, mixed $value, \Closure $fail) use ($shipment) {
                    $clash = Shipment::active()
                        ->where('container_number', strtoupper(trim((string) $value)))
                        ->when($shipment, fn ($q) => $q->whereKeyNot($shipment->id))
                        ->value('file_number');

                    if ($clash) {
                        $fail("Container {$value} is already on active file {$clash}. Complete or cancel that file first.");
                    }
                },
            ],
        ];
    }

    private function normalise(array $validated): array
    {
        foreach (['container_number', 'master_bl_number', 'voyage_number'] as $field) {
            if (isset($validated[$field])) {
                $validated[$field] = strtoupper(trim($validated[$field]));
            }
        }

        return $validated;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function stageOptions(): array
    {
        return collect(Shipment::stages())
            ->map(fn ($stage, $key) => ['value' => $key, 'label' => $stage['label']])
            ->push(['value' => config('shipments.cancelled.key'), 'label' => config('shipments.cancelled.label')])
            ->values()
            ->all();
    }
}
