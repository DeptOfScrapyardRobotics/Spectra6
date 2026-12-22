<?php

/*
| conjure('spectra6') builds the panel from default_config, or the config named.
| 'panel' holds Spectra6Configuration's constructor arguments by name:
| glass (Spectra6Glass), orientation (Spectra6Orientation), dither, width, height, and
| the chip's own registers. 'on_loop' puts the panel on the app's event loop,
| where it shows every picture it is sent by itself: set it for Topside.
*/
return [
    'default_config' => 'spi',
    'configs' => [
        'spi' => [
            'driver' => 'none',
            'device' => '',
            'chip_select' => 0,
            'mode' => 0,
            'speed' => 10_000_000,  // Hz, this chip select's clock
            'dc' => [
                'driver' => 'none',
                'device' => '',
                'pin' => 25,
            ],
            'rst' => [
                'driver' => 'none',
                'device' => '',
                'pin' => 17,
            ],
            'busy' => [
                'driver' => 'none',
                'device' => '',
                'pin' => 24,
            ],
            'pwr' => [              // the HAT's supply switch; leave disabled when the panel is always powered
                'enabled' => false,
                'driver' => 'none',
                'device' => '',
                'pin' => 18,
            ],
            'on_loop' => false,     // true: on the app's event loop the panel shows each picture it is sent, as Topside needs
            'panel' => [
                'refresh_cooldown_ms' => 180_000,   // least time between refreshes; sooner is refused. 0 is no rest
            ],
        ],
    ],
];
