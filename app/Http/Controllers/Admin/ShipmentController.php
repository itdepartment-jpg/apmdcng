<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\Partner;
use App\Models\Carrier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Illuminate\Validation\Rule;

class ShipmentController extends Controller
{
    /**
     * Display a listing of shipments.
     */
   public function index(Request $request)
{
    /*
    |--------------------------------------------------------------------------
    | Base Query
    |--------------------------------------------------------------------------
    */

    $query = Shipment::with([
        'partner',
        'carrier',
    ]);


    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    */

    $query->when($request->filled('search'), function ($query) use ($request) {

        $search = $request->input('search');

        $query->where(function ($query) use ($search) {

            $query->where('shipment_reference', 'like', "%{$search}%")
                ->orWhere('container_number', 'like', "%{$search}%")
                ->orWhere('vessel_name', 'like', "%{$search}%");

        });

    });


    /*
    |--------------------------------------------------------------------------
    | Status Filter
    |--------------------------------------------------------------------------
    */

    $query->when($request->filled('status'), function ($query) use ($request) {

        $query->where('status', $request->input('status'));

    });


    /*
    |--------------------------------------------------------------------------
    | Partner Filter
    |--------------------------------------------------------------------------
    */

    $query->when($request->filled('partner_id'), function ($query) use ($request) {

        $query->where('partner_id', $request->input('partner_id'));

    });


    /*
    |--------------------------------------------------------------------------
    | Carrier Filter
    |--------------------------------------------------------------------------
    */

    $query->when($request->filled('carrier_id'), function ($query) use ($request) {

        $query->where('carrier_id', $request->input('carrier_id'));

    });


    /*
    |--------------------------------------------------------------------------
    | ETA Date Range
    |--------------------------------------------------------------------------
    */

    $query->when($request->filled('eta_from'), function ($query) use ($request) {

        $query->whereDate('eta', '>=', $request->input('eta_from'));

    });

    $query->when($request->filled('eta_to'), function ($query) use ($request) {

        $query->whereDate('eta', '<=', $request->input('eta_to'));

    });


    /*
    |--------------------------------------------------------------------------
    | Paginated Shipments
    |--------------------------------------------------------------------------
    */

    $shipments = $query
        ->latest()
        ->paginate(10)
        ->withQueryString();


    /*
    |--------------------------------------------------------------------------
    | Summary Cards
    |--------------------------------------------------------------------------
    */

    $totalShipments = Shipment::count();

    $onTransit = Shipment::where('status', 'ON TRANSIT')->count();

    $awaitingLoading = Shipment::where('status', 'AWAITING LOADING')->count();

    $delivered = Shipment::where('status', 'DELIVERED')->count();


    /*
    |--------------------------------------------------------------------------
    | Filter Options
    |--------------------------------------------------------------------------
    */

    $statuses = $this->statusOptions();

    $partners = Partner::query()
        ->orderBy('name')
        ->get([
            'id',
            'name',
        ]);

    $carriers = Carrier::query()
        ->orderBy('name')
        ->get([
            'id',
            'name',
        ]);


    /*
    |--------------------------------------------------------------------------
    | Response
    |--------------------------------------------------------------------------
    */

    return Inertia::render('Admin/Shipment/Index', [

        'shipments' => $shipments,

        'filters' => $request->only([
            'search',
            'status',
            'partner_id',
            'carrier_id',
            'eta_from',
            'eta_to',
        ]),

        'statuses' => $statuses,

        'partners' => $partners,

        'carriers' => $carriers,

        'stats' => [
            'total' => $totalShipments,
            'on_transit' => $onTransit,
            'awaiting_loading' => $awaitingLoading,
            'delivered' => $delivered,
        ],
    ]);
}

    /**
     * Show the form for creating a new shipment.
     */
    public function create()
    {
        return Inertia::render('Admin/Shipment/Create', [
            'partners' => Partner::orderBy('name')->get(['id', 'name']),
            'carriers' => Carrier::orderBy('name')->get(['id', 'name']),
            'statuses' => $this->statusOptions(),
        ]);
    }

    /**
     * Store a newly created shipment.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->rules());
        $event = $this->pullEventFields($validated);

        DB::transaction(function () use ($validated, $event) {
            $shipment = Shipment::create([
                ...$validated,
                // Placeholder until the row has an id; ids are never reused,
                // so references stay unique even after deletions.
                'shipment_reference' => 'PENDING-'.Str::uuid(),
                'tracking_number' => Shipment::generateTrackingNumber(),
            ]);

            $shipment->update([
                'shipment_reference' => sprintf('SHP-%s-%06d', now()->year, $shipment->id),
            ]);

            $shipment->recordEvent($event['location'], $event['note'] ?? 'Shipment booked.');
        });

        return redirect()
            ->route('admin.shipments.index')
            ->with('success', 'Shipment created successfully.');
    }

    /**
     * Show the form for editing the specified shipment.
     */
    public function edit(Shipment $shipment)
    {
        return Inertia::render('Admin/Shipment/Edit', [
            'shipment' => $shipment->load(['partner', 'carrier', 'trackingEvents']),
            'partners' => Partner::orderBy('name')->get(['id', 'name']),
            'carriers' => Carrier::orderBy('name')->get(['id', 'name']),
            'statuses' => $this->statusOptions($shipment->status),
        ]);
    }

    /**
     * Update the specified shipment.
     */
    public function update(Request $request, Shipment $shipment)
    {
        $validated = $request->validate($this->rules($shipment));
        $event = $this->pullEventFields($validated);

        DB::transaction(function () use ($shipment, $validated, $event) {
            $shipment->fill($validated);
            $statusChanged = $shipment->isDirty('status');
            $shipment->save();

            // Every status change, or any note staff add, goes on the
            // customer-facing tracking timeline.
            if ($statusChanged || $event['location'] || $event['note']) {
                $shipment->recordEvent($event['location'], $event['note']);
            }
        });

        return redirect()
            ->route('admin.shipments.index')
            ->with('success', 'Shipment updated successfully.');
    }

    /**
     * Remove the specified shipment.
     */
    public function destroy(Shipment $shipment)
    {
        $shipment->delete();

        return redirect()
            ->route('admin.shipments.index')
            ->with('success', 'Shipment deleted successfully.');
    }

    /**
     * Validation rules shared by create and update.
     */
    private function rules(?Shipment $shipment = null): array
    {
        $allowedStatuses = array_keys(Shipment::statuses());

        // Let an old free-text status stay unchanged on edit.
        if ($shipment && ! in_array($shipment->status, $allowedStatuses, true)) {
            $allowedStatuses[] = $shipment->status;
        }

        return [
            'container_number' => [
                'required',
                'string',
                'max:255',
                // A container can be reused once its previous shipment is
                // delivered or cancelled, but not while one is still active.
                function (string $attribute, mixed $value, \Closure $fail) use ($shipment) {
                    $clash = Shipment::active()
                        ->where('container_number', trim((string) $value))
                        ->when($shipment, fn ($q) => $q->whereKeyNot($shipment->id))
                        ->value('shipment_reference');

                    if ($clash) {
                        $fail("Container {$value} is already on active shipment {$clash}. Mark that shipment Delivered or Cancelled first.");
                    }
                },
            ],
            'container_size' => ['required', 'string', 'max:50'],
            'vessel_name' => ['required', 'string', 'max:255'],
            'partner_id' => ['required', 'exists:partners,id'],
            'carrier_id' => ['required', 'exists:carriers,id'],
            'status' => ['required', 'string', Rule::in($allowedStatuses)],
            'eta' => ['nullable', 'date'],
            'event_location' => ['nullable', 'string', 'max:255'],
            'event_note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Split the timeline fields off the validated shipment data.
     *
     * @return array{location: ?string, note: ?string}
     */
    private function pullEventFields(array &$validated): array
    {
        $validated['container_number'] = strtoupper(trim($validated['container_number']));

        $event = [
            'location' => $validated['event_location'] ?? null,
            'note' => $validated['event_note'] ?? null,
        ];

        unset($validated['event_location'], $validated['event_note']);

        return $event;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function statusOptions(?string $current = null): array
    {
        $options = collect(Shipment::statuses())
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values();

        if ($current !== null && ! array_key_exists($current, Shipment::statuses())) {
            $options->prepend(['value' => $current, 'label' => $current.' (old status)']);
        }

        return $options->all();
    }
}
