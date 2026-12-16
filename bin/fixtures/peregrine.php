<?php

// Catalog keys keep the route independent of WordPress post and navigation node IDs.
return [
    'pilot' => 'Mira Vale',
    'ship' => 'Peregrine',
    'fit' => ['nav_tier_4', 'dsc_mk1', 'epoch_r', 'dr_705'],
    'spares' => ['acu_mk1', 'aegis_eta', 'epoch_e'],
    // Start relative to now => action, destination, missed checks before a discovery.
    'itinerary' => [
        '-11 days' => ['scan', 'HIP_70890', 2], // Proxima Centauri
        '-10 days' => ['scan', 'HIP_87937', 6], // Barnard's Star
        '-230 hours' => ['scan', 'HYG_118720', 12], // Wolf 359
        '-220 hours' => ['scan', 'HIP_32349', 7], // Sirius
        '-210 hours' => ['scan', 'HIP_16537', 8], // Ran
        '-200 hours' => ['jump', 'HIP_70890'],
        '-190 hours' => ['survey'],
        '-7 days' => ['scan', 'HIP_87937', 8],
        '-158 hours' => ['scan', 'HIP_32349', 15],
        '-147 hours' => ['scan', 'HIP_108870', 10], // Epsilon Indi
        '-137 hours' => ['scan', 'HIP_24186', 21], // Kapteyn's Star
        '-126 hours' => ['jump', 'HIP_87937'],
        '-116 hours' => ['scan', 'HYG_118720', 13],
        '-106 hours' => ['scan', 'HIP_92403', 10], // Ross 154
        '-4 days' => ['jump', 'HYG_118720'],
        '-84 hours' => ['scan', 'HIP_32349', 23],
        '-73 hours' => ['survey'],
        '-13 hours' => ['jump', 'SOL'],
        '-9 hours' => ['survey'],
        '-97 minutes' => ['scan', 'HIP_8102'], // Tau Ceti is still in progress.
    ],
];
