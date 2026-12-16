<?php

/*
| Occupancy & Forecasting (docs/occupancy-forecasting.md). The alert
| thresholds are the defaults: an administrator with settings.edit can change
| them on the dashboard (stored in app_settings).
*/
return [
    'thresholds' => [
        'high' => 80,       // % occupancy: high demand
        'near_full' => 90,  // % occupancy: near full capacity
        'full' => 100,      // % occupancy: fully booked
        'low' => 30,        // % occupancy at or below: low demand
    ],

    // A forecast is only made from booking history when there is at least
    // this much of it; otherwise the forecast shows confirmed bookings only.
    'forecast' => [
        'min_history_days' => 90,      // days between the first and the last past stay night with rooms booked
        'min_bookings' => 20,          // confirmed room bookings whose stay has started
        'min_samples' => 60,           // past room-type nights behind each lead-time estimate
        'snapshot_days' => 90,         // nights ahead stored each day for accuracy tracking
        'min_accuracy_samples' => 30,  // past nights needed before accuracy is shown
    ],
];
