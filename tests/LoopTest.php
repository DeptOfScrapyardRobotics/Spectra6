<?php

use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Configuration;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Exception;
use DeptOfScrapyardRobotics\Displays\Spectra6\Tests\Support\FakeSPITransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshMode;

/*
| The panel on a real loop of IOPools', against the recording fakes. A frame is a 4 x 2 panel's four bytes of one ink.
*/

/**
 * A booted 4 x 2 panel on a loop under the name paper, looked at every millisecond.
 *
 * @param  list<object>  $mail  where the loop's mail lands
 * @return array{0: \DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6, 1: FakeSPITransport, 2: \Voyager\IOPools\EventLoop}
 */
function paperOnLoop(array &$mail, int $cooldown_ms = 0): array
{
    [$panel, $spi] = s6(new Spectra6Configuration(settle_ms: 0, shortest_refresh_ms: 0, refresh_cooldown_ms: $cooldown_ms, width: 4, height: 2));
    $loop = testLoop($mail);
    $panel->attach($loop, 'paper', 0.001);

    return [$panel, $spi, $loop];
}

/** A whole frame of one ink code. */
function inkFrame(int $code): string
{
    return str_repeat(chr($code * 0x11), 4);
}

/**
 * The ink code of every frame the panel was sent, in order.
 *
 * @return list<int>
 */
function framesSent(FakeSPITransport $spi): array
{
    return array_values(array_map(
        static fn (array $command): int => $command[1][0] & 0x0F,
        array_filter($spi->commands(), static fn (array $command): bool => $command[0] === 0x10),
    ));
}

/**
 * @param  list<object>  $mail
 * @return list<string>
 */
function mailed(array $mail): array
{
    return array_map(static fn (object $event): string => $event->name(), $mail);
}

it('shows a picture as soon as it is sent, without refresh() and without waiting for the paper', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail);
    $spi->refresh_reads = 200;

    $panel->transmitInks(inkFrame(3));

    expect(framesSent($spi))->toBe([3])
        ->and(array_column($spi->commands(), 0))->toContain(0x12)
        ->and($panel->readyToRefresh())->toBeFalse()
        ->and($mail)->toBe([]);

    turnUntil($loop, function () use (&$mail): bool {
        return mailed($mail) === ['paper.shown'];
    });

    expect(mailed($mail))->toBe(['paper.shown'])
        ->and(array_column($spi->commands(), 0))->toContain(0x02)
        ->and($panel->readyToRefresh())->toBeTrue();
});

it('takes a picture from a list the same way', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail);

    $panel->transmit(0, 0, inkPicture('KWYRRRKW'));
    turnUntil($loop, function () use (&$mail): bool {
        return mailed($mail) === ['paper.shown'];
    });

    expect($spi->commands())->toContain([0x10, [0x01, 0x23, 0x33, 0x01]]);
});

it('holds the newest picture sent while the paper changes, and shows it next', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail);
    $spi->refresh_reads = 50;

    $panel->transmitInks(inkFrame(1));
    $panel->transmitInks(inkFrame(2));
    $panel->transmitInks(inkFrame(3));

    expect(framesSent($spi))->toBe([1])
        ->and($panel->holding())->toBeTrue();

    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 2;
    });

    expect(framesSent($spi))->toBe([1, 3])
        ->and(mailed($mail))->toBe(['paper.shown', 'paper.shown'])
        ->and($panel->holding())->toBeFalse();
});

it('holds a picture while the panel rests, and shows it when the rest is over', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail, cooldown_ms: 80);

    $panel->transmitInks(inkFrame(1));
    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 1;
    });
    $panel->transmitInks(inkFrame(2));

    expect(framesSent($spi))->toBe([1])
        ->and($panel->holding())->toBeTrue();

    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 2;
    });

    expect(framesSent($spi))->toBe([1, 2])
        ->and(mailed($mail))->toBe(['paper.shown', 'paper.shown']);
});

it('leaves nothing on the loop once the paper is done', function (): void {
    $mail = [];
    [$panel, , $loop] = paperOnLoop($mail);
    $watch = $panel->attach($loop, 'paper', 0.001);

    expect($watch->resting())->toBeTrue();

    $panel->transmitInks(inkFrame(1));

    expect($watch->resting())->toBeFalse();

    turnUntil($loop, function () use (&$mail, &$watch): bool {
        return $watch->resting();
    });

    expect($watch->resting())->toBeTrue();
});

it('mails why a picture was not shown instead of throwing, and takes the next one', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail);
    $spi->answer = 0;

    $panel->transmitInks(inkFrame(1));
    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 1;
    });

    expect(mailed($mail))->toBe(['paper.failed'])
        ->and($mail[0]->reason)->toContain('refused')
        ->and($panel->holding())->toBeFalse();

    $spi->answer = null;
    $panel->transmitInks(inkFrame(2));
    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 2;
    });

    expect(mailed($mail))->toBe(['paper.failed', 'paper.shown']);
});

it('returns from refresh() at once, and shows what the panel was sent before it was put on the loop', function (): void {
    [$panel, $spi] = s6(new Spectra6Configuration(settle_ms: 0, shortest_refresh_ms: 0, refresh_cooldown_ms: 0, width: 4, height: 2));
    $panel->transmitInks(inkFrame(5));
    $mail = [];
    $loop = testLoop($mail);
    $panel->attach($loop, 'paper', 0.001);
    $spi->refresh_reads = 200;

    $panel->refresh();

    expect($panel->readyToRefresh())->toBeFalse()
        ->and(fn () => $panel->refresh(RefreshMode::PARTIAL))->toThrow(Spectra6Exception::class, 'has no partial refresh');

    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 1;
    });

    expect(mailed($mail))->toBe(['paper.shown'])
        ->and(framesSent($spi))->toBe([5]);
});

it('shows a held picture before it sleeps, where the panel takes it', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail);
    $spi->refresh_reads = 50;

    $panel->transmitInks(inkFrame(1));
    $panel->transmitInks(inkFrame(2));
    $panel->setDisplay(false);

    $commands = $spi->commands();

    expect(framesSent($spi))->toBe([1, 2])
        ->and(end($commands))->toBe([0x07, [0xA5]])
        ->and($panel->holding())->toBeFalse();

    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 1;
    });

    expect(mailed($mail))->toBe(['paper.shown']);
});

it('gives a held picture up when switched off while it rests, and says so', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail, cooldown_ms: 60_000);

    $panel->transmitInks(inkFrame(1));
    $panel->transmitInks(inkFrame(2));
    $panel->setDisplay(false);

    turnUntil($loop, function () use (&$mail): bool {
        return count($mail) === 2;
    });

    expect(framesSent($spi))->toBe([1])
        ->and(mailed($mail))->toBe(['paper.shown', 'paper.failed'])
        ->and($mail[1]->reason)->toContain('resting between refreshes');
});

it('refuses a picture while it sleeps, on a loop as off it', function (): void {
    $mail = [];
    [$panel] = paperOnLoop($mail);
    $panel->setDisplay(false);

    expect(fn () => $panel->transmitInks(inkFrame(1)))->toThrow(Spectra6Exception::class, 'asleep');
});

it('waits for the paper again once it is taken off the loop', function (): void {
    $mail = [];
    [$panel, $spi, $loop] = paperOnLoop($mail);
    $panel->detach();

    $panel->transmitInks(inkFrame(4));

    expect(array_column($spi->commands(), 0))->not->toContain(0x12);

    $panel->refresh();

    expect(array_column($spi->commands(), 0))->toContain(0x12)
        ->and($panel->readyToRefresh())->toBeTrue()
        ->and($panel->attached())->toBeFalse();
});
