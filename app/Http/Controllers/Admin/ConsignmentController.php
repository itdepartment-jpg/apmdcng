<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\WorkflowException;
use App\Http\Controllers\Controller;
use App\Models\Consignment;
use App\Models\Shipment;
use App\Services\ShipmentWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Consignees (house bills of lading) inside a shipment file. Front Desk
 * only. Consignees can be added or removed until the file goes to IT,
 * because IT lodges the cargo list from them; details can be corrected
 * until the file is closed.
 */
class ConsignmentController extends Controller
{
    public function __construct(private ShipmentWorkflow $workflow)
    {
    }

    public function store(Request $request, Shipment $shipment): RedirectResponse
    {
        if ($error = $this->listLockedReason($shipment)) {
            return back()->withErrors(['workflow' => $error]);
        }

        $shipment->consignments()->create($request->validate($this->rules()));

        return back()->with('success', 'Consignee added.');
    }

    /**
     * Consignees from earlier files whose name matches, so Front Desk can
     * pick a returning customer instead of retyping their details. One row
     * per name, carrying the most recently entered phone and email.
     */
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $like = '%'.addcslashes($term, '\\%_').'%';

        $matches = Consignment::query()
            ->where('consignee_name', 'like', $like)
            ->latest('id')
            ->limit(200)
            ->get(['consignee_name', 'consignee_phone', 'consignee_email'])
            ->unique(fn (Consignment $c) => mb_strtolower(preg_replace('/\s+/', ' ', trim($c->consignee_name))))
            ->take(8)
            ->map(fn (Consignment $c) => [
                'name' => $c->consignee_name,
                'phone' => $c->consignee_phone,
                'email' => $c->consignee_email,
            ])
            ->values();

        return response()->json($matches);
    }

    public function update(Request $request, Shipment $shipment, Consignment $consignment): RedirectResponse
    {
        abort_unless($consignment->shipment_id === $shipment->id, 404);

        if ($shipment->isFinished()) {
            return back()->withErrors(['workflow' => 'This file is closed.']);
        }

        $consignment->update($request->validate($this->rules($consignment)));

        return back()->with('success', 'Consignee updated.');
    }

    public function destroy(Shipment $shipment, Consignment $consignment): RedirectResponse
    {
        abort_unless($consignment->shipment_id === $shipment->id, 404);

        if ($error = $this->listLockedReason($shipment)) {
            return back()->withErrors(['workflow' => $error]);
        }

        $consignment->delete();

        return back()->with('success', 'Consignee removed.');
    }

    /**
     * Ready for collection / delivered.
     */
    public function setStatus(Request $request, Shipment $shipment, Consignment $consignment): RedirectResponse
    {
        abort_unless($consignment->shipment_id === $shipment->id, 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Consignment::statuses()))],
        ]);

        try {
            $this->workflow->setConsignmentStatus($consignment, $request->user(), $data['status']);
        } catch (WorkflowException $e) {
            return back()->withErrors(['workflow' => $e->getMessage()]);
        }

        return back()->with('success', "{$consignment->house_bl_number}: {$consignment->fresh()->status_label}.");
    }

    private function listLockedReason(Shipment $shipment): ?string
    {
        $keys = array_keys(Shipment::stages());
        $sentToIt = array_search('SENT TO IT', $keys, true);
        $current = array_search($shipment->status, $keys, true);

        if ($shipment->isFinished() || $current === false || $current >= $sentToIt) {
            return 'Consignees can only be added or removed before the file goes to IT.';
        }

        return null;
    }

    private function rules(?Consignment $consignment = null): array
    {
        return [
            'house_bl_number' => [
                'required', 'string', 'max:100',
                // Stored uppercase, so compare uppercase.
                function (string $attribute, mixed $value, \Closure $fail) use ($consignment) {
                    $exists = Consignment::where('house_bl_number', strtoupper(trim((string) $value)))
                        ->when($consignment, fn ($q) => $q->whereKeyNot($consignment->id))
                        ->exists();

                    if ($exists) {
                        $fail("House BL {$value} is already registered.");
                    }
                },
            ],
            'consignee_name' => ['required', 'string', 'max:255'],
            'consignee_phone' => ['nullable', 'string', 'max:50'],
            'consignee_email' => ['nullable', 'email', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'packages' => ['nullable', 'integer', 'min:0'],
            'package_type' => ['nullable', 'string', 'max:50'],
            'weight_kg' => ['nullable', 'numeric', 'min:0'],
            'cbm' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
