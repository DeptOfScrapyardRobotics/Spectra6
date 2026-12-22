<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6;

use Closure;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;

/**
 * A panel on a loop. A refresh raises no interrupt worth waking for, so a timer named <name>.refresh looks at the
 * panel, and only while a refresh is running or a picture is held: an idle panel leaves nothing on the loop.
 */
final class Spectra6Watch
{
    private ?Timer $timer = null;

    /**
     * @param  Closure(): void  $look  the panel's look at itself
     */
    public function __construct(
        public readonly string $name,
        private readonly LoopInterface $loop,
        private readonly float $interval_s,
        private readonly Closure $look,
    ) {}

    /** Looks at the panel now, and again every interval until rest(). */
    public function wake(): void
    {
        $this->timer ??= $this->loop->every($this->interval_s, $this->look, "{$this->name}.refresh");
        ($this->look)();
    }

    /** Stops looking, until the next wake(). */
    public function rest(): void
    {
        if (! is_null($this->timer)) {
            $this->timer->cancel();
            $this->loop->forget("{$this->name}.refresh");
            $this->timer = null;
        }
    }

    public function stop(): void
    {
        $this->rest();
    }

    public function resting(): bool
    {
        return is_null($this->timer);
    }

    /** Mails what became of a picture: <name>.shown, or <name>.failed with the reason. */
    public function post(bool $shown, ?string $reason = null): void
    {
        $this->loop->post(new Spectra6Event($this->name, $shown, $reason, hrtime(true)));
    }
}
