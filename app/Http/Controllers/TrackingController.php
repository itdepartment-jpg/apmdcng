<?php

namespace App\Http\Controllers;

use App\Models\Shipment;
use Illuminate\Http\Request;

class TrackingController extends Controller
{
    /**
     * Display the shipment tracking page.
     */
    public function index()
    {
        return view('tracking.index');
    }

    /**
     * Search for a shipment.
     */
    public function track(Request $request)
    {
        $validated = $request->validate([
            'tracking_number' => [
                'required',
                'string',
                'max:255',
            ],
        ]);

        $trackingNumber = strtoupper(trim($validated['tracking_number']));

        // Containers are reused across voyages, so a container number finds
        // its most recent shipment. The partner (customer) is deliberately not
        // loaded: this page is public.
        $shipment = Shipment::with([
            'carrier',
            'trackingEvents',
        ])
        ->where(function ($query) use ($trackingNumber) {
            $query->where('tracking_number', $trackingNumber)
                ->orWhere('container_number', $trackingNumber);
        })
        ->latest('id')
        ->first();

        if (!$shipment) {
            return back()
                ->withInput()
                ->withErrors([
                    'tracking_number' =>
                        'We could not find a shipment with that tracking or container number.',
                ]);
        }

        return view('tracking.result', compact('shipment'));
    }
}