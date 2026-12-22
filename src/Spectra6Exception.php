<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6;

use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshMode;
use Throwable;

class Spectra6Exception extends CircuitException
{
    public static function invalidRegisterValue(string $field, int $value, int $min, int $max): static
    {
        return new static("Spectra6 {$field} takes {$min} to {$max}; got {$value}.");
    }

    public static function invalidProperty(string $name, string $class): static
    {
        return new static("Invalid property '{$name}' on {$class}.");
    }

    public static function invalidGeometry(int $width, int $height): static
    {
        return new static("Spectra6 panel size {$width} × {$height} does not fit the resolution register: 1 to 65535 each.");
    }

    public static function notConnected(string $protocol, string $driver, string|int $device): static
    {
        return new static("Spectra6 could not get a {$protocol} connection from driver [{$driver}] on device [{$device}].");
    }

    public static function incompletePin(string $name): static
    {
        return new static("Spectra6 needs its {$name} pin as driver, device and pin.");
    }

    public static function invalidSpiMode(int $mode): static
    {
        return new static("SPI mode {$mode} does not exist; use 0 to 3.");
    }

    public static function invalidSpiClock(int $hz): static
    {
        return new static("Spectra6 SPI clock {$hz} Hz must be at least 1 Hz.");
    }

    public static function wrongSpiMode(string|int $device, int $bus_mode, int $mode): static
    {
        return new static("SPI bus [{$device}] runs in mode {$bus_mode}; this panel is configured for mode {$mode}.");
    }

    public static function writeFailed(string $what): static
    {
        return new static("Spectra6 {$what} was refused by the SPI bus. Check wiring, SPI bus permissions, and that the panel is powered.");
    }

    public static function busCannotSend(string $transport, Throwable $refusal): static
    {
        return new static("Spectra6 cannot be driven over {$transport}: {$refusal->getMessage()}", previous: $refusal);
    }

    public static function invalidPacketSize(int $size): static
    {
        return new static("Spectra6 max_packet_size {$size} must be at least 1.");
    }

    public static function busyTimeout(int $timeout_ms): static
    {
        return new static("Spectra6 BUSY stayed low for {$timeout_ms} ms. Check the BUSY pin and the panel's power.");
    }

    public static function wholeFrameOnly(int $x, int $y, int $width, int $height, int $panel_width, int $panel_height): static
    {
        return new static("Spectra6 takes whole frames: transmit() needs (0, 0) and {$panel_width} × {$panel_height}; got {$width} × {$height} at ({$x}, {$y}).");
    }

    public static function wrongByteCount(int $expected, int $got): static
    {
        return new static("Spectra6 frame needs {$expected} bytes; got {$got}.");
    }

    public static function unsupportedRefreshMode(RefreshMode $mode): static
    {
        return new static("Spectra6 has no {$mode->value} refresh.");
    }

    public static function stillRefreshing(): static
    {
        return new static('Spectra6 is refreshing and takes nothing until refreshing() has answered false.');
    }

    public static function notBooted(): static
    {
        return new static('Spectra6 is not booted, or is asleep: call boot() first.');
    }

    public static function refreshDidNotBegin(): static
    {
        return new static("Spectra6 was told to refresh and BUSY did not fall. Check the BUSY pin and the panel's power.");
    }

    public static function refreshTooShort(int $took_ms): static
    {
        return new static("Spectra6 was done refreshing after {$took_ms} ms, too soon for its picture to have changed. Check the DC, RST and chip select wiring.");
    }

    public static function noEventLoop(): static
    {
        return new static("Spectra6 is configured with on_loop, and the app has no event loop: install venusian-voyager/io-pools, or set on_loop to false and call refresh().");
    }

    public static function emptySpan(int $length): static
    {
        return new static("Spectra6 was given a span of {$length} bytes; a span holds at least 1.");
    }

    public static function cannotReadMemory(): static
    {
        return new static('Spectra6 reads a picture in memory through ext-posi, which is not loaded; transmit() takes the bytes as a list.');
    }
}
