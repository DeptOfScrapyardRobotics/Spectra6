<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6;

use Voyager\Contracts\Signals\NamedSignal;

/**
 * What became of a picture sent to a panel on a loop, mailed as <source>.shown when it reached the paper and as
 * <source>.failed, with $reason, when it did not.
 */
final readonly class Spectra6Event implements NamedSignal
{
    public function __construct(
        public string $source,
        public bool $shown,
        public ?string $reason,
        public int|float $timestamp_ns,
    ) {}

    public function name(): string
    {
        return "{$this->source}.".($this->shown ? 'shown' : 'failed');
    }

    public function uuid(): string
    {
        $timestamp = is_float($this->timestamp_ns) ? sprintf('%.0f', $this->timestamp_ns) : $this->timestamp_ns;

        return "{$this->name()}.{$timestamp}";
    }

    public function toData(): array
    {
        return get_object_vars($this);
    }

    public static function fromData(array $data): static
    {
        return new static(...$data);
    }
}
