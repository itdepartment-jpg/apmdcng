<?php

namespace App\Http\Controllers;

use App\Models\Consignment;
use App\Models\Shipment;
use App\Models\ShipmentTrackingEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Public self-service tracking. Customers look up their house bill of
 * lading; older shipments can still be found by their APMDC tracking
 * number. The view only ever receives the fields built here, so nothing
 * private (other consignees, contact details, the partner, internal steps)
 * can reach the page by accident.
 */
class TrackingController extends Controller
{
    public function index()
    {
        return view('tracking.index');
    }

    public function track(Request $request)
    {
        $validated = $request->validate([
            'tracking_number' => ['required', 'string', 'max:255'],
        ]);

        $reference = strtoupper(trim($validated['tracking_number']));

        $consignment = Consignment::with('shipment.carrier')
            ->where('house_bl_number', $reference)
            ->first();

        if ($consignment) {
            return view('tracking.result', [
                'result' => $consignment->shipment->isSelfServiceOpen()
                    ? $this->consignmentResult($consignment)
                    : $this->pendingResult($reference),
            ]);
        }

        $shipment = Shipment::with('carrier')
            ->where('tracking_number', $reference)
            ->whereNotNull('self_service_at')
            ->first();

        if ($shipment) {
            return view('tracking.result', ['result' => $this->shipmentResult($shipment)]);
        }

        return back()
            ->withInput()
            ->withErrors([
                'tracking_number' => 'We could not find cargo with that bill of lading or tracking number.',
            ]);
    }

    private function consignmentResult(Consignment $consignment): array
    {
        $shipment = $consignment->shipment;

        $status = match (true) {
            $shipment->isCancelled() => config('shipments.cancelled.label'),
            $consignment->status !== Consignment::DEFAULT_STATUS => $consignment->status_label,
            default => Shipment::stages()[$shipment->status]['public'] ?? $shipment->status_label,
        };

        $packages = trim(($consignment->packages ?? '').' '.($consignment->package_type ?? ''));

        return [
            'pending' => false,
            'reference_label' => 'Bill of Lading',
            'reference' => $consignment->house_bl_number,
            'status' => $status,
            'eta' => $shipment->eta,
            'cargo' => array_filter([
                'Consignee' => $consignment->consignee_name,
                'Cargo' => $consignment->description,
                'Packages' => $packages ?: null,
                'Weight' => $consignment->weight_kg !== null ? number_format((float) $consignment->weight_kg, 2).' kg' : null,
                'Volume' => $consignment->cbm !== null ? number_format((float) $consignment->cbm, 3).' cbm' : null,
            ]),
            'transport' => $this->transportDetails($shipment),
            'events' => $this->publicEvents($shipment, $consignment),
        ];
    }

    private function shipmentResult(Shipment $shipment): array
    {
        return [
            'pending' => false,
            'reference_label' => 'Tracking Number',
            'reference' => $shipment->tracking_number,
            'status' => $shipment->isCancelled()
                ? config('shipments.cancelled.label')
                : (Shipment::stages()[$shipment->status]['public'] ?? $shipment->status_label),
            'eta' => $shipment->eta,
            'cargo' => [],
            'transport' => $this->transportDetails($shipment),
            'events' => $this->publicEvents($shipment),
        ];
    }

    /**
     * Registered but not yet released by Front Desk: confirm it exists,
     * show nothing else.
     */
    private function pendingResult(string $reference): array
    {
        return [
            'pending' => true,
            'reference_label' => 'Bill of Lading',
            'reference' => $reference,
            'status' => 'Registered',
            'eta' => null,
            'cargo' => [],
            'transport' => [],
            'events' => collect(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function transportDetails(Shipment $shipment): array
    {
        $route = implode(' → ', array_filter([$shipment->port_of_loading, $shipment->port_of_discharge]));

        return array_filter([
            'Rotation Number' => $shipment->rotation_number,
            'Container' => trim($shipment->container_number.' '.($shipment->container_size ? "({$shipment->container_size})" : '')),
            'Vessel' => trim($shipment->vessel_name.($shipment->voyage_number ? " · Voy. {$shipment->voyage_number}" : '')),
            'Carrier' => $shipment->carrier?->name,
            'Route' => $route ?: null,
            'Estimated Arrival' => $shipment->eta?->format('d F Y'),
        ]);
    }

    /**
     * Container-level public events plus this consignee's own, newest first.
     *
     * @return Collection<int, ShipmentTrackingEvent>
     */
    private function publicEvents(Shipment $shipment, ?Consignment $consignment = null): Collection
    {
        return $shipment->trackingEvents()
            ->public()
            ->where(function ($query) use ($consignment) {
                $query->whereNull('consignment_id');

                if ($consignment) {
                    $query->orWhere('consignment_id', $consignment->id);
                }
            })
            ->get(['status', 'location', 'description', 'event_date']);
    }
}
