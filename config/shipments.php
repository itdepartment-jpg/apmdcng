<?php

return [

    // Times are stored in UTC; customer pages and emails show them in this zone.
    'display_timezone' => env('SHIPMENT_DISPLAY_TIMEZONE', 'Africa/Lagos'),

    /*
    |--------------------------------------------------------------------------
    | File stages
    |--------------------------------------------------------------------------
    |
    | One shipment file (container) moves through these stages in this order.
    | App\Services\ShipmentWorkflow enforces the order and who may act.
    |
    |   label       What staff see.
    |   department  Who performs the step: front_desk, it, or system.
    |   public      What customers see on the tracking page, or null to keep
    |               the step internal.
    |   holder      Set when the step hands the physical file to a department.
    |   requires    A check that must pass first: consignments | rotation_number.
    |   notify      Email every consignee in the file when this step happens.
    |
    | Labels and public texts can be edited freely. Renaming a key needs a
    | data migration.
    |
    */

    'stages' => [
        'PRE ALERT RECEIVED' => [
            'label' => 'Pre-alert received',
            'department' => 'front_desk',
            'public' => null,
        ],
        'FILED' => [
            'label' => 'Printed & filed',
            'department' => 'front_desk',
            'public' => null,
        ],
        'REGISTERED' => [
            'label' => 'Shipment registered',
            'department' => 'front_desk',
            'public' => null,
            'requires' => 'consignments',
        ],
        'SENT TO IT' => [
            'label' => 'Sent to IT',
            'department' => 'front_desk',
            'public' => null,
            'holder' => 'it',
        ],
        'CARGO UPLOADED' => [
            'label' => 'Cargo information uploaded',
            'department' => 'it',
            'public' => 'Cargo information lodged',
        ],
        'ROTATION ISSUED' => [
            'label' => 'Rotation number issued',
            'department' => 'it',
            'public' => 'Rotation number issued',
            'requires' => 'rotation_number',
        ],
        'RETURNED TO FRONT DESK' => [
            'label' => 'Returned to Front Desk',
            'department' => 'it',
            'public' => null,
            'holder' => 'front_desk',
        ],
        'SELF SERVICE OPEN' => [
            'label' => 'Documentation complete',
            'department' => 'front_desk',
            'public' => 'Documentation complete',
            'notify' => true,
        ],
        'ARRIVED AT PORT' => [
            'label' => 'Arrived at port',
            'department' => 'front_desk',
            'public' => 'Arrived at port',
            'notify' => true,
        ],
        'DISCHARGED' => [
            'label' => 'Discharged',
            'department' => 'front_desk',
            'public' => 'Container discharged',
        ],
        'UNSTUFFED' => [
            'label' => 'Unstuffed',
            'department' => 'front_desk',
            'public' => 'Container unstuffed at our warehouse',
        ],
        'COMPLETED' => [
            'label' => 'Completed',
            'department' => 'system',
            'public' => 'All cargo delivered',
        ],
    ],

    /*
    | Cancelling is allowed at any stage before COMPLETED, with a reason.
    */

    'cancelled' => [
        'key' => 'CANCELLED',
        'label' => 'Cancelled',
        'public' => 'Shipment cancelled',
    ],

    /*
    | Stages after which a file is finished: its container can be reused.
    */

    'final_stages' => ['COMPLETED', 'CANCELLED'],

    /*
    | The stage from which customers can see their cargo on the website.
    */

    'self_service_stage' => 'SELF SERVICE OPEN',

    /*
    |--------------------------------------------------------------------------
    | Consignment (per customer) statuses
    |--------------------------------------------------------------------------
    */

    'consignment_statuses' => [
        'IN CONTAINER' => [
            'label' => 'In container',
            'public' => null,
        ],
        'READY FOR COLLECTION' => [
            'label' => 'Ready for collection',
            'public' => 'Your cargo is ready for collection',
            'notify' => true,
        ],
        'DELIVERED' => [
            'label' => 'Delivered',
            'public' => 'Your cargo has been delivered',
            'notify' => true,
        ],
    ],

    'departments' => [
        'front_desk' => 'Front Desk',
        'it' => 'IT',
        'system' => 'System',
    ],

];
