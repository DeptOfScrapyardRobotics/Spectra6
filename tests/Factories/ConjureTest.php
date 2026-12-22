<?php

use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Exception;
use DeptOfScrapyardRobotics\Displays\Spectra6\Providers\Spectra6ServiceProvider;
use GeneralPurposeIO\Contracts\SPI\SPIMode;

/** The Waveshare HAT's wiring, with overrides. */
function quadWiring(array $overrides = []): array
{
    return array_replace_recursive([
        'default_config' => 'spi',
        'configs' => ['spi' => [
            'driver' => 'fake',
            'device' => 'ft232h',
            'chip_select' => 0,
            'dc' => ['driver' => 'fake', 'device' => 'ft232h', 'pin' => 1],
            'rst' => ['driver' => 'fake', 'device' => 'ft232h', 'pin' => 2],
            'busy' => ['driver' => 'fake', 'device' => 'ft232h', 'pin' => 3],
            'pwr' => ['enabled' => true, 'driver' => 'fake', 'device' => 'ft232h', 'pin' => 4],
        ]],
    ], $overrides);
}

function quadBench(array $wiring): array
{
    $bench = fakeBench(['circuits' => ['spectra6' => $wiring]]);
    $provider = new Spectra6ServiceProvider($bench['app']);
    $provider->register();
    $provider->boot();

    return $bench;
}

it('conjures a booted panel: bus in mode 0 at 10 MHz, then DC, RST, BUSY and PWR on the same device', function (): void {
    $bench = quadBench(quadWiring());

    $panel = $bench['app']->make('circuit')->conjure('spectra6');

    expect($panel)->toBeInstanceOf(Spectra6::class)
        ->and($panel->hasBooted())->toBeTrue()
        ->and($bench['spi']->settingsOf('ft232h')->mode)->toBe(SPIMode::MODE_0)
        ->and($bench['spi']->slaves['ft232h:0']->clock())->toBe(10_000_000)
        ->and($bench['digital']->opened)->toBe(['ft232h'])
        ->and($bench['digital']->outputs['ft232h:4']->levels)->toBe([true])
        ->and($bench['digital']->outputs['ft232h:2']->levels)->toBe([true, false, true])
        ->and($bench['digital']->inputs)->toHaveKey('ft232h:3');
});

it('leaves PWR alone when it is not enabled', function (): void {
    $bench = quadBench(quadWiring(['configs' => ['spi' => ['pwr' => ['enabled' => false]]]]));

    $bench['app']->make('circuit')->conjure('spectra6');

    expect($bench['digital']->outputs)->not->toHaveKey('ft232h:4');
});

it('takes the panel size and clock from config', function (): void {
    $bench = quadBench(quadWiring(['configs' => ['spi' => ['panel' => ['width' => 480, 'height' => 800], 'speed' => 4_000_000]]]));

    $panel = $bench['app']->make('circuit')->conjure('spectra6');

    expect([$panel->width(), $panel->height()])->toBe([480, 800])
        ->and($bench['spi']->slaves['ft232h:0']->clock())->toBe(4_000_000);
});

it('sends data in packets of the configured size', function (): void {
    $bench = quadBench(quadWiring(['configs' => ['spi' => ['panel' => ['max_packet_size' => 2]]]]));

    $bench['app']->make('circuit')->conjure('spectra6');

    expect(max(array_map(fn (array $write): int => count($write[1]), $bench['spi']->slaves['ft232h:0']->writes)))->toBe(2);
});

it('refuses a clock below 1 Hz or a mode that does not exist before touching the bus', function (array $spi, string $message): void {
    $bench = quadBench(quadWiring(['configs' => ['spi' => $spi]]));

    expect(fn () => $bench['app']->make('circuit')->conjure('spectra6'))->toThrow(Spectra6Exception::class, $message)
        ->and($bench['spi']->opened)->toBe([]);
})->with([
    'clock' => [['speed' => 0], 'SPI clock 0 Hz'],
    'mode' => [['mode' => 4], 'SPI mode 4 does not exist'],
]);

it('shares a bus in the configured mode and refuses one in another', function (int $bus_mode, bool $shared): void {
    $bench = quadBench(quadWiring());
    $bench['app']->make('gpio.spi')->driver('fake')->connectTo('ft232h')->mode($bus_mode)->register();

    $conjure = fn () => $bench['app']->make('circuit')->conjure('spectra6');

    $shared
        ? expect($conjure())->toBeInstanceOf(Spectra6::class)
        : expect($conjure)->toThrow(Spectra6Exception::class, 'runs in mode 3; this panel is configured for mode 0');
})->with([
    'mode 0' => [0, true],
    'mode 3' => [3, false],
]);

it('names a DC, RST or BUSY pin config missing its driver, device or pin', function (string $line): void {
    $wiring = quadWiring();
    unset($wiring['configs']['spi'][$line]['device']);
    $bench = quadBench($wiring);

    expect(fn () => $bench['app']->make('circuit')->conjure('spectra6'))->toThrow(Spectra6Exception::class, "needs its {$line} pin");
})->with(['dc', 'rst', 'busy']);

it('puts the panel on the app\'s event loop when on_loop says so, where it shows what it is sent and mails as spectra6', function (): void {
    $bench = quadBench(quadWiring(['configs' => ['spi' => ['on_loop' => true, 'panel' => ['width' => 4, 'height' => 2, 'settle_ms' => 0, 'shortest_refresh_ms' => 0]]]]));
    $mail = [];
    $bench['app']->registerInstance('event-loop', $loop = testLoop($mail));

    $panel = $bench['app']->make('circuit')->conjure('spectra6');
    $panel->transmitInks(str_repeat("\x33", 4));

    // Sent and told to refresh with no refresh() call. This bench's BUSY line is not wired to its bus, so the
    // refresh is given up, and on a loop that is mailed, not thrown.
    expect($panel->attached())->toBeTrue()
        ->and(array_column($bench['spi']->slaves['ft232h:0']->writes, 1))->toContain([0x10], [0x12]);

    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 1;
    });

    expect([$mail[0]->source, $mail[0]->name()])->toBe(['spectra6', 'spectra6.failed'])
        ->and($mail[0]->reason)->toContain('BUSY did not fall');
});

it('says so when on_loop is set and the app has no event loop', function (): void {
    $bench = quadBench(quadWiring(['configs' => ['spi' => ['on_loop' => true]]]));

    expect(fn () => $bench['app']->make('circuit')->conjure('spectra6'))->toThrow(Spectra6Exception::class, 'has no event loop');
});

it('stays off the loop unless told', function (): void {
    $bench = quadBench(quadWiring());
    $mail = [];
    $bench['app']->registerInstance('event-loop', testLoop($mail));

    expect($bench['app']->make('circuit')->conjure('spectra6')->attached())->toBeFalse();
});

it('builds without booting when boot_now is false', function (): void {
    $bench = quadBench(quadWiring(['configs' => ['spi' => ['boot_now' => false]]]));

    $panel = $bench['app']->make('circuit')->conjure('spectra6');

    expect($panel->hasBooted())->toBeFalse()
        ->and($bench['spi']->slaves['ft232h:0']->writes)->toBe([]);
});
