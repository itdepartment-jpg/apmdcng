<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Shipment statuses
    |--------------------------------------------------------------------------
    |
    | The fixed list staff choose from, in the order a shipment moves through
    | them. The key is what is stored; the label is what people see. Edit the
    | labels freely; renaming a key needs a data migration.
    |
    | "final" statuses mean the shipment is finished, so its container can be
    | booked on a new shipment.
    |
    */

    'statuses' => [
        'BOOKED' => 'Booked',
        'AWAITING LOADING' => 'Awaiting Loading',
        'LOADED' => 'Loaded on Vessel',
        'ON TRANSIT' => 'On Transit',
        'ARRIVED AT PORT' => 'Arrived at Port',
        'DISCHARGED' => 'Discharged',
        'UNSTUFFED' => 'Unstuffed',
        'READY FOR COLLECTION' => 'Ready for Collection',
        'DELIVERED' => 'Delivered',
        'CANCELLED' => 'Cancelled',
    ],

    'final_statuses' => [
        'DELIVERED',
        'CANCELLED',
    ],

    /*
    | Older free-text statuses mapped onto the list above by the data migration.
    */

    'legacy_aliases' => [
        'IN TRANSIT' => 'ON TRANSIT',
        'ON-TRANSIT' => 'ON TRANSIT',
        'TRANSIT' => 'ON TRANSIT',
        'SAILED' => 'ON TRANSIT',
        'CARGO RECEIVED' => 'BOOKED',
        'AWAITING SHIPMENT' => 'AWAITING LOADING',
        'ARRIVED' => 'ARRIVED AT PORT',
        'ARRIVED AT DESTINATION' => 'ARRIVED AT PORT',
        'UNSTUFFING' => 'UNSTUFFED',
        'COMPLETED' => 'DELIVERED',
        'DELIVERED TO CUSTOMER' => 'DELIVERED',
    ],

];
