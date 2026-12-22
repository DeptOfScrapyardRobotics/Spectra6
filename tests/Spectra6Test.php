<?php

use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6PLLControl;
use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6Glass;
use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6Orientation;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Configuration;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Exception;
use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshesInBackground;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshMode;
use GeneralPurposeIO\Contracts\IntegratedCircuits\StatesLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Switchable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;
use GeneralPurposeIO\Contracts\IntegratedCircuits\WindowAddressable;

/**
 * A picture of black (K), white (W), yellow (Y) and red (R) pixels, in the bytes the panel is sent.
 *
 * @return list<int>
 */
function inkPicture(string $pixels): array
{
    return array_merge(...array_map(static fn (string $pixel): array => match ($pixel) {
        'K' => [0x00, 0x00, 0x00],
        'W' => [0xFF, 0xFF, 0xFF],
        'Y' => [0x00, 0xFF, 0xFF],
        'R' => [0x00, 0x00, 0xFF],
    }, str_split($pixels)));
}

it('refreshes on command and in the background, takes whole pictures from a list or from memory, and switches', function (): void {
    [$panel] = s6();

    expect($panel)->toBeInstanceOf(RefreshesInBackground::class)
        ->toBeInstanceOf(StatesLayout::class)
        ->toBeInstanceOf(TransmitsFromMemory::class)
        ->toBeInstanceOf(Switchable::class)
        ->not->toBeInstanceOf(WindowAddressable::class)
        ->and($panel->layout())->toBe(PanelLayout::BGR888);
});

it('boots with the reference bring-up', function (): void {
    [$panel, $spi, $pins] = s6();

    expect($panel->hasBooted())->toBeTrue()
        ->and($pins['rst']->levels)->toBe([true, false, true])
        ->and($spi->commands())->toBe(s6BootCommands())
        ->and([$panel->width(), $panel->height()])->toBe([400, 600]);
});

it('throws when BUSY never rises', function (): void {
    [$panel, , $pins] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, busy_timeout_ms: 15), boot: false);
    $pins['busy']->level = false;

    expect(fn () => $panel->boot())->toThrow(Spectra6Exception::class, 'BUSY stayed low for 15 ms')
        ->and($panel->hasBooted())->toBeFalse();
});

it('makes ink codes of a picture, turned as the orientation says', function (Spectra6Orientation $orientation, array $glass, array $frame): void {
    [$panel, $spi] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: $glass[0], height: $glass[1], orientation: $orientation));
    $before = count($spi->writes);

    $panel->transmit(0, 0, inkPicture('KWYRRRKW'));

    expect([$panel->width(), $panel->height()])->toBe([4, 2])
        ->and($spi->commands($before))->toBe([[0x10, $frame]]);
})->with([
    'as scanned' => [Spectra6Orientation::NORMAL, [4, 2], [0x01, 0x23, 0x33, 0x01]],
    'a quarter clockwise' => [Spectra6Orientation::ROTATED_90, [2, 4], [0x30, 0x31, 0x02, 0x13]],
    'half' => [Spectra6Orientation::ROTATED_180, [4, 2], [0x10, 0x33, 0x32, 0x10]],
    'a quarter back' => [Spectra6Orientation::ROTATED_270, [2, 4], [0x31, 0x20, 0x13, 0x03]],
]);

it('takes the nearest ink for a color between inks', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 8, height: 1));
    $before = count($spi->writes);

    // Dark gray, light gray, a dull red, and an orange nearer yellow; then white.
    $panel->transmit(0, 0, [40, 40, 40, 200, 200, 200, 30, 30, 200, 0, 160, 255, ...inkPicture('WWWW')]);

    expect($spi->commands($before))->toBe([[0x10, [0x01, 0x32, 0x11, 0x11]]]);
});

it('dithers a gray into as much white as it is light, and leaves pure inks alone', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 64, height: 64, dither: true));
    $before = count($spi->writes);

    $panel->transmit(0, 0, array_fill(0, 64 * 64 * 3, 64));
    $panel->transmit(0, 0, inkPicture(str_repeat('R', 64 * 64)));
    [[, $gray], [, $red]] = $spi->commands($before);

    $light = array_sum(array_map(static fn (int $byte): int => array_sum(str_split(sprintf('%08b', $byte))), $gray));

    // A quarter white: one lit bit for each white pixel.
    expect($light / (64 * 64))->toBeGreaterThan(0.2)->toBeLessThan(0.35)
        ->and(array_unique($red))->toBe([0x33]);
});

it('has an ink for blue and one for green', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 2, height: 1));
    $before = count($spi->writes);

    $panel->transmit(0, 0, [0xFF, 0x00, 0x00, 0x00, 0xFF, 0x00]);

    expect($spi->commands($before))->toBe([[0x10, [0x56]]]);
});

it('fills an odd row up with white', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 1, height: 1));
    $before = count($spi->writes);

    $panel->transmit(0, 0, [0x00, 0x00, 0xFF]);

    expect($spi->commands($before))->toBe([[0x10, [0x31]]]);
});

it('takes the size and the settings of the glass it is told of', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, glass: Spectra6Glass::WAVESHARE_7_3_INCH));
    $written = array_column($spi->commands(), 1, 0);

    expect([$panel->width(), $panel->height()])->toBe([800, 480])
        ->and($written[0x61])->toBe([0x03, 0x20, 0x01, 0xE0])
        ->and($written[0x06])->toBe([0x6F, 0x1F, 0x17, 0x49])
        ->and($written[0x30])->toBe([0x03]);

    $before = count($spi->writes);
    $panel->refresh();

    expect($spi->commands($before)[1])->toBe([0x06, [0x6F, 0x1F, 0x17, 0x49]]);
});

it('takes a picture from spans of memory', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 4, height: 2));
    $before = count($spi->writes);
    $picture = pack('C*', ...inkPicture('KWYRRRKW'));
    $memory = posi_mem_alloc(32);
    posi_mem_write($memory, substr($picture, 0, 12).'gap!'.substr($picture, 12));

    $panel->transmitFrom(0, 0, [[$memory, 12], [$memory + 16, 12]]);
    posi_mem_free($memory);

    expect($spi->commands($before))->toBe([[0x10, [0x01, 0x23, 0x33, 0x01]]])
        ->and(fn () => $panel->transmitFrom(0, 0, [[$memory, 0]]))->toThrow(Spectra6Exception::class, 'span of 0 bytes');
})->skip(! extension_loaded('posi'), 'ext-posi is not loaded');

it('says so when there is no ext-posi to read memory with', function (): void {
    [$panel] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 4, height: 2));

    expect(fn () => $panel->transmitFrom(0, 0, [[1, 24]]))->toThrow(Spectra6Exception::class, 'ext-posi');
})->skip(extension_loaded('posi'), 'ext-posi is loaded');

it('takes whole pictures only, with the right byte count', function (array $args, string $message): void {
    [$panel, $spi] = s6();
    $before = count($spi->writes);

    expect(fn () => $panel->transmit(...$args))->toThrow(Spectra6Exception::class, $message)
        ->and(count($spi->writes))->toBe($before);
})->with([
    'window' => [[8, 0, [0, 0, 0], 1, 1], 'takes whole frames'],
    'size' => [[0, 0, [0, 0, 0], 400, 1], 'takes whole frames'],
    'byte count' => [[0, 0, [0, 0, 0]], 'needs 720000 bytes; got 3'],
]);

it('sends a frame of ink codes as it is', function (): void {
    [$panel, $spi] = s6();
    $before = count($spi->writes);

    $panel->transmitInks(str_repeat("\x11", 200 * 600));

    expect($spi->commands($before))->toBe([[0x10, array_fill(0, 200 * 600, 0x11)]])
        ->and(fn () => $panel->transmitInks('x'))->toThrow(Spectra6Exception::class, 'needs 120000 bytes; got 1');
});

it('refreshes powered on, and powers off once the picture is done', function (): void {
    [$panel, $spi] = s6();
    $before = count($spi->writes);

    $panel->refresh();

    expect($spi->commands($before))->toBe([[0x04, []], [0x06, [0x6F, 0x1F, 0x17, 0x27]], [0x12, [0x00]], [0x02, [0x00]]])
        ->and($panel->refreshing())->toBeFalse()
        ->and(fn () => $panel->refresh(RefreshMode::PARTIAL))->toThrow(Spectra6Exception::class, 'has no partial refresh');
});

it('leaves a started refresh to run, and takes nothing until it has finished', function (): void {
    [$panel, $spi, $pins] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 4, height: 2));
    $spi->refresh_reads = 1_000_000;
    $before = count($spi->writes);

    $panel->startRefresh();

    while (! in_array([0x12, [0x00]], $spi->commands($before), true)) {
        $panel->refreshing();
    }

    expect($panel->refreshing())->toBeTrue()
        ->and(fn () => $panel->transmit(0, 0, inkPicture('KWYRRRKW')))->toThrow(Spectra6Exception::class, 'is refreshing')
        ->and($panel->readyToRefresh())->toBeFalse()
        ->and($panel->startRefresh())->toBeFalse()
        ->and(fn () => $panel->pll_control = new Spectra6PLLControl)->toThrow(Spectra6Exception::class, 'is refreshing');

    $pins['busy']->script = [];

    while ($panel->refreshing()) {
        usleep(1_000);
    }

    expect($spi->commands($before))->toBe([[0x04, []], [0x06, [0x6F, 0x1F, 0x17, 0x27]], [0x12, [0x00]], [0x02, [0x00]]]);
    $panel->transmit(0, 0, inkPicture('KWYRRRKW'));
});

it('gives a refresh up when BUSY stays low too long, and can start another', function (): void {
    [$panel, $spi, $pins] = s6(new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, busy_timeout_ms: 15));
    $spi->refresh_reads = 1_000_000;

    expect(fn () => $panel->refresh())->toThrow(Spectra6Exception::class, 'BUSY stayed low for 15 ms')
        ->and($panel->refreshing())->toBeFalse();

    $pins['busy']->script = [];
    $spi->refresh_reads = 3;
    $panel->refresh();
});

it('does not cut the power on a panel that shows no sign of refreshing', function (): void {
    [$panel, $spi] = s6();
    $spi->busy = null;
    $before = count($spi->writes);

    expect(fn () => $panel->refresh())->toThrow(Spectra6Exception::class, 'BUSY did not fall')
        ->and(array_column($spi->commands($before), 0))->not->toContain(0x02);
});

it('tells the controller the size it scans, whichever way the picture is turned', function (Spectra6Orientation $orientation): void {
    [, $spi] = s6(new Spectra6Configuration(settle_ms: 0, orientation: $orientation));

    expect(array_column($spi->commands(), 1, 0)[0x61])->toBe([0x01, 0x90, 0x02, 0x58]);
})->with(Spectra6Orientation::cases());

it('does not take the blink of a reset for a refresh', function (): void {
    [$panel] = s6(new Spectra6Configuration(settle_ms: 0));

    expect(fn () => $panel->refresh())->toThrow(Spectra6Exception::class, 'Check the DC, RST and chip select wiring')
        ->and($panel->refreshing())->toBeFalse();
});

it('rests between refreshes, and refuses one that comes sooner without sending anything', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(settle_ms: 0, shortest_refresh_ms: 0, refresh_cooldown_ms: 60_000));

    expect($panel->readyToRefresh())->toBeTrue()
        ->and($panel->startRefresh())->toBeTrue();

    while ($panel->refreshing()) {
        usleep(100);
    }

    $sent = count($spi->writes);
    $panel->refresh();

    expect($panel->readyToRefresh())->toBeFalse()
        ->and($panel->startRefresh())->toBeFalse()
        ->and($panel->refreshing())->toBeFalse()
        ->and(count($spi->writes))->toBe($sent);
});

it('refreshes again once it has rested', function (): void {
    [$panel] = s6(new Spectra6Configuration(settle_ms: 0, shortest_refresh_ms: 0, refresh_cooldown_ms: 20));
    $panel->refresh();
    $deadline = hrtime(true) + 2_000_000_000;

    while (! $panel->readyToRefresh() && hrtime(true) < $deadline) {
        usleep(1_000);
    }

    expect($panel->startRefresh())->toBeTrue();
});

it('refuses a rest shorter than none', function (): void {
    expect(fn () => new Spectra6Configuration(refresh_cooldown_ms: -1))->toThrow(Spectra6Exception::class, 'refresh_cooldown_ms');
});

it('sleeps when switched off, once a refresh has finished, and boots from a hardware reset when switched on', function (): void {
    [$panel, $spi, $pins] = s6();
    $before = count($spi->writes);

    $panel->startRefresh();
    $panel->setDisplay(false);
    $panel->setDisplay(false);

    expect($spi->commands($before))->toBe([...[[0x04, []], [0x06, [0x6F, 0x1F, 0x17, 0x27]], [0x12, [0x00]], [0x02, [0x00]]], [0x07, [0xA5]]])
        ->and($panel->hasBooted())->toBeFalse()
        ->and(fn () => $panel->refresh())->toThrow(Spectra6Exception::class, 'asleep');

    $panel->setDisplay(true);
    $panel->setDisplay(true);

    expect($pins['rst']->levels)->toBe([true, false, true, true, false, true]);
});

it('reads any configuration key and writes the register settings', function (): void {
    [$panel, $spi] = s6();
    $before = count($spi->writes);

    $panel->pll_control = new Spectra6PLLControl(0x0A);

    expect($spi->commands($before))->toBe([[0x30, [0x0A]]])
        ->and($panel->pll_control->frame_rate)->toBe(0x0A)
        ->and($panel->busy_timeout_ms)->toBe(60_000)
        ->and(fn () => $panel->width = 10)->toThrow(Spectra6Exception::class, "Invalid property 'width'");
});

it('throws when the bus refuses a write', function (): void {
    [$panel, $spi] = s6();
    $spi->answer = -1;

    expect(fn () => $panel->refresh())->toThrow(Spectra6Exception::class, 'command 0x04 was refused')
        ->and($panel->refreshing())->toBeFalse();
});

it('refuses a size the resolution register cannot hold, a BUSY timeout under 1 ms and a setting it does not have', function (): void {
    expect(fn () => new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, width: 0))->toThrow(Spectra6Exception::class, 'does not fit the resolution register')
        ->and(fn () => new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, height: 65536))->toThrow(Spectra6Exception::class, 'does not fit the resolution register')
        ->and(fn () => new Spectra6Configuration(shortest_refresh_ms: 0, refresh_cooldown_ms: 0, settle_ms: 0, busy_timeout_ms: 0))->toThrow(Spectra6Exception::class, 'busy_timeout_ms takes 1')
        ->and(fn () => Spectra6Configuration::fromArray(['color' => 1]))->toThrow(Spectra6Exception::class, "Invalid property 'color'");
});

it('releases its pins on close, leaving the bus to its driver', function (): void {
    [$panel, $spi, $pins] = s6();

    $panel->close();

    expect(array_map(static fn ($pin): bool => $pin->closed(), array_values($pins)))->each->toBeTrue()
        ->and($spi->closed())->toBeFalse()
        ->and(Spectra6Exception::notBooted())->toBeInstanceOf(CircuitException::class);
});
