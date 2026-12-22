<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6\Concerns;

use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6OpCode;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Exception;
use Generator;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshMode;
use Throwable;

/**
 * The refresh as steps that hand control back wherever the panel is waited for. startRefresh() takes the first,
 * each refreshing() goes on as far as the panel is ready to, and refresh() takes them all. The panel rests
 * refresh_cooldown_ms between refreshes, and refuses one that comes sooner. They are this package's own: no contract
 * of the framework names them.
 */
trait Spectra6RefreshSteps
{
    /** The refresh under way: every value it yields is one more thing waited for. */
    private ?Generator $steps = null;

    /** When the last refresh began, by hrtime(true); null before the first. */
    private int|float|null $refreshed_at = null;

    /**
     * Shows what was last sent, and waits for it: about 20 seconds. Where startRefresh() would refuse, this does
     * nothing; readyToRefresh() says beforehand. On a loop it returns at once, and the loop follows the refresh.
     *
     * @throws Spectra6Exception as startRefresh() and refreshing()
     */
    public function refresh(RefreshMode $mode = RefreshMode::FULL): void
    {
        if ($this->attached()) {
            $this->refreshOnLoop($mode);

            return;
        }

        if ($this->startRefresh($mode)) {
            $this->finishRefresh();
        }
    }

    /**
     * @return bool false, with nothing sent, while a refresh is running or the panel rests after its last one
     *
     * @throws Spectra6Exception for a partial refresh, which this panel does not have; when the panel is asleep; or when
     *                       the bus refuses
     */
    public function startRefresh(RefreshMode $mode = RefreshMode::FULL): bool
    {
        $this->ensureCanRefresh($mode);

        if (! $this->readyToRefresh()) {
            return false;
        }

        $this->steps = $this->refreshSteps();
        $this->advance(static fn (Generator $steps): mixed => $steps->current());
        $this->refreshed_at = hrtime(true);

        return true;
    }

    /** Whether startRefresh() would start one now: none is running, and refresh_cooldown_ms have passed since the last began. */
    public function readyToRefresh(): bool
    {
        if (! is_null($this->steps) || ! $this->hasBooted()) {
            return false;
        }

        return is_null($this->refreshed_at)
            || hrtime(true) - $this->refreshed_at >= $this->config()->get('refresh_cooldown_ms') * 1_000_000;
    }

    /** @throws Spectra6Exception when BUSY stays low past busy_timeout_ms, or the bus refuses; the refresh is over then */
    public function refreshing(): bool
    {
        if (! is_null($this->steps)) {
            $this->advance(static fn (Generator $steps): mixed => $steps->next());
        }

        return ! is_null($this->steps);
    }

    protected function finishRefresh(): void
    {
        while ($this->refreshing()) {
            usleep(1_000);
        }
    }

    /** @throws Spectra6Exception when BUSY stays low past busy_timeout_ms */
    public function waitUntilIdle(): void
    {
        foreach ($this->idle() as $waited) {
            usleep(1_000);
        }
    }

    protected function ensureNotRefreshing(): void
    {
        if (! is_null($this->steps)) {
            throw Spectra6Exception::stillRefreshing();
        }
    }

    /** @throws Spectra6Exception for a partial refresh, which this panel does not have, or when the panel is asleep */
    protected function ensureCanRefresh(RefreshMode $mode): void
    {
        if ($mode !== RefreshMode::FULL) {
            throw Spectra6Exception::unsupportedRefreshMode($mode);
        }

        if (! $this->hasBooted()) {
            throw Spectra6Exception::notBooted();
        }
    }

    /**
     * Whether a picture can be taken now. On a loop one sent during a refresh is held, so only sleep refuses it.
     *
     * @throws Spectra6Exception off a loop while a refresh is running, or when the panel is not booted
     */
    protected function ensureReady(): void
    {
        if (! $this->attached()) {
            $this->ensureNotRefreshing();
        }

        if (! $this->hasBooted()) {
            throw Spectra6Exception::notBooted();
        }
    }

    /** Power on, the refresh booster setting, display refresh, power off. */
    private function refreshSteps(): Generator
    {
        $this->transport()->command(Spectra6OpCode::POWER_ON->value);
        yield from $this->idle();

        $this->transport()->command(Spectra6OpCode::BOOSTER_SOFT_START->value, $this->config()->get('refresh_booster')->toBytes());
        yield from $this->settle();

        $this->transport()->command(Spectra6OpCode::DISPLAY_REFRESH->value, [0x00]);
        $began = hrtime(true);
        $this->ensureRefreshBegan();
        yield from $this->idle();
        $this->ensureRefreshTookTime(intdiv(hrtime(true) - $began, 1_000_000));

        $this->transport()->command(Spectra6OpCode::POWER_OFF->value, [0x00]);
        yield from $this->idle();
    }

    /**
     * BUSY falls as the refresh starts. Until it has, the panel looks idle, and ending the refresh then would cut the
     * power while the picture changes.
     */
    private function ensureRefreshBegan(): void
    {
        for ($waited_ms = 0; ! $this->transport()->busy(); $waited_ms++) {
            if ($waited_ms >= 100) {
                throw Spectra6Exception::refreshDidNotBegin();
            }

            usleep(1_000);
        }
    }

    /**
     * Ink takes seconds to move. BUSY also falls for some milliseconds after a reset, so a panel wired with its reset
     * and data lines exchanged looks as though it refreshed.
     */
    private function ensureRefreshTookTime(int $took_ms): void
    {
        if ($took_ms < $this->config()->get('shortest_refresh_ms')) {
            throw Spectra6Exception::refreshTooShort($took_ms);
        }
    }

    /** Yields until the controller releases BUSY, then for the time the panel is left to settle. */
    private function idle(): Generator
    {
        $timeout_ms = $this->config()->get('busy_timeout_ms');
        $deadline = hrtime(true) + $timeout_ms * 1_000_000;

        while ($this->transport()->busy()) {
            if (hrtime(true) >= $deadline) {
                throw Spectra6Exception::busyTimeout($timeout_ms);
            }

            yield;
        }

        yield from $this->settle();
    }

    private function settle(): Generator
    {
        $until = hrtime(true) + $this->config()->get('settle_ms') * 1_000_000;

        while (hrtime(true) < $until) {
            yield;
        }
    }

    private function advance(callable $step): void
    {
        try {
            $step($this->steps);
        } catch (Throwable $failure) {
            $this->steps = null;

            throw $failure;
        }

        if (! $this->steps->valid()) {
            $this->steps = null;
        }
    }
}
