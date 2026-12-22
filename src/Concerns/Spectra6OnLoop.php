<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6\Concerns;

use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6OpCode;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Exception;
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6Watch;
use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshMode;
use Voyager\Contracts\IOPools\Loop as LoopInterface;

/**
 * The panel on an event loop. There it changes the paper itself for every picture it is sent, and no call waits for
 * it: a picture that comes while the paper is changing, or while the panel rests between refreshes, is held, and only
 * the newest is. What happened is mailed, since nobody is waiting to be told.
 */
trait Spectra6OnLoop
{
    private ?Spectra6Watch $watch = null;

    /** The newest picture sent that the paper does not show yet, in ink codes as the controller scans them. */
    private ?string $held = null;

    /** Whether a refresh was running the last time the loop looked. */
    private bool $following = false;

    /**
     * Puts the panel on $loop under $name. From here a picture sent is shown without refresh() being called, and
     * transmit(), transmitFrom(), transmitInks() and refresh() return at once. A timer named <name>.refresh looks at
     * the panel every $interval_s while there is something to follow. Each picture that reached the paper is mailed as
     * <name>.shown, and one that did not as <name>.failed, with the reason.
     */
    public function attach(LoopInterface $loop, string $name = 'spectra6', float $interval_s = 0.05): Spectra6Watch
    {
        $this->detach();

        return $this->watch = new Spectra6Watch($name, $loop, $interval_s, fn () => $this->look());
    }

    /** Takes the panel off its loop. A refresh that is running is left to refreshing(); a held picture is given up. */
    public function detach(): void
    {
        $this->watch?->stop();
        [$this->watch, $this->held, $this->following] = [null, null, false];
    }

    public function attached(): bool
    {
        return ! is_null($this->watch);
    }

    /** Whether a picture is held, waiting for the panel to take it. */
    public function holding(): bool
    {
        return ! is_null($this->held);
    }

    /**
     * A frame of ink codes on its way to the panel: sent now, or on a loop held until the panel takes it.
     *
     * @throws Spectra6Exception off a loop, while a refresh is running or when the bus refuses
     */
    private function take(string $frame): void
    {
        if (is_null($this->watch)) {
            $this->sendCommand(Spectra6OpCode::DATA_START_TRANSMISSION, $frame);

            return;
        }

        $this->held = $frame;
        $this->watch->wake();
    }

    /** refresh() on a loop: the held picture, or what the panel's memory holds already, is shown when the panel takes it. */
    private function refreshOnLoop(RefreshMode $mode): void
    {
        $this->ensureCanRefresh($mode);

        if (is_null($this->held)) {
            $this->startRefresh($mode);
        }

        $this->watch->wake();
    }

    /**
     * Sends the held picture and starts its refresh, where the panel will start one now.
     *
     * @throws Spectra6Exception when the bus refuses; the picture is given up then, not sent again
     */
    private function showHeld(): bool
    {
        if (is_null($this->held) || ! $this->readyToRefresh()) {
            return false;
        }

        [$frame, $this->held] = [$this->held, null];
        $this->sendCommand(Spectra6OpCode::DATA_START_TRANSMISSION, $frame);

        return $this->startRefresh();
    }

    /** One look from the loop: whether the paper is done, and whether the panel takes the held picture now. */
    private function look(): void
    {
        try {
            $was = $this->following;
            $this->following = $this->refreshing();

            if ($was && ! $this->following) {
                $this->watch->post(true);
            }

            if (! $this->following && $this->showHeld()) {
                $this->following = true;
            }
        } catch (CircuitException $failure) {
            $this->following = false;
            $this->watch->post(false, $failure->getMessage());
        }

        if (! $this->following && is_null($this->held)) {
            $this->watch->rest();
        }
    }

    /**
     * Before the panel sleeps: the held picture is shown if the panel takes it, so the last one sent is what stays on
     * the paper. A panel still resting is not waited for, since its rest can be minutes; the picture is given up.
     *
     * @throws Spectra6Exception when the bus refuses, or BUSY stays low too long
     */
    protected function showLastHeld(): void
    {
        if (is_null($this->watch)) {
            return;
        }

        $finished = $this->following;

        if ($this->showHeld()) {
            $this->finishRefresh();
            $finished = true;
        }

        if ($finished) {
            $this->watch->post(true);
        }

        if (! is_null($this->held)) {
            $this->held = null;
            $this->watch->post(false, 'Spectra6 was switched off while resting between refreshes, so the last picture sent was not shown.');
        }

        $this->following = false;
        $this->watch->rest();
    }
}
