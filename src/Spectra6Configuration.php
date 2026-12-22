<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6;

use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6BoosterSoftStart;
use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6PanelSetting;
use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6PLLControl;
use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6PowerOffSequence;
use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6PowerSetting;
use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6TCON;
use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6VcomDataInterval;
use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6Glass;
use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6Orientation;
use ReflectionMethod;
use ReflectionParameter;

/**
 * The panel's geometry and the values boot and refresh write. $glass names a panel, and everything left null is that
 * panel's own.
 */
class Spectra6Configuration
{
    protected int $width;

    protected int $height;

    protected Spectra6PanelSetting $panel_setting;

    protected Spectra6PowerSetting $power_setting;

    protected Spectra6BoosterSoftStart $booster_soft_start;

    protected Spectra6BoosterSoftStart $refresh_booster;

    protected Spectra6PowerOffSequence $power_off_sequence;

    protected Spectra6TCON $tcon;

    protected Spectra6PLLControl $pll_control;

    protected Spectra6VcomDataInterval $vcom_data_interval;

    /**
     * @param  ?int  $width  pixels in a row as the controller scans the glass, before the orientation turns the picture
     * @param  ?int  $height  rows, likewise
     * @param  int  $busy_timeout_ms  longest BUSY may stay low before a wait fails; a refresh takes about 20 s
     * @param  int  $shortest_refresh_ms  a refresh over sooner than this changed nothing, and is refused
     * @param  int  $refresh_cooldown_ms  least time from the start of one refresh to the start of the next; one that
     *                                    comes sooner is refused, not thrown. ePaper makers recommend 180 s. 0 is no rest
     * @param  int  $settle_ms  how long the panel is left alone each time BUSY rises, and between the refresh booster
     *                          setting and the refresh
     * @param  bool  $dither  mix inks to keep the shades of a photograph; without it every pixel is its nearest ink,
     *                        which keeps text and lines clean
     */
    public function __construct(
        protected Spectra6Glass $glass = Spectra6Glass::WAVESHARE_4_INCH,
        ?int $width = null,
        ?int $height = null,
        ?Spectra6PanelSetting $panel_setting = null,
        ?Spectra6PowerSetting $power_setting = null,
        ?Spectra6BoosterSoftStart $booster_soft_start = null,
        ?Spectra6BoosterSoftStart $refresh_booster = null,
        ?Spectra6PowerOffSequence $power_off_sequence = null,
        ?Spectra6TCON $tcon = null,
        ?Spectra6PLLControl $pll_control = null,
        ?Spectra6VcomDataInterval $vcom_data_interval = null,
        protected int $max_packet_size = 4096,
        protected int $busy_timeout_ms = 60_000,
        protected int $shortest_refresh_ms = 1_000,
        protected int $refresh_cooldown_ms = 180_000,
        protected int $settle_ms = 200,
        protected Spectra6Orientation $orientation = Spectra6Orientation::NORMAL,
        protected bool $dither = false,
    ) {
        [$sources, $gates] = $glass->size();
        $width ??= $sources;
        $height ??= $gates;

        if ($width < 1 || $width > 65535 || $height < 1 || $height > 65535) {
            throw Spectra6Exception::invalidGeometry($width, $height);
        }

        if ($refresh_cooldown_ms < 0) {
            throw Spectra6Exception::invalidRegisterValue('refresh_cooldown_ms', $refresh_cooldown_ms, 0, PHP_INT_MAX);
        }

        if ($busy_timeout_ms < 1) {
            throw Spectra6Exception::invalidRegisterValue('busy_timeout_ms', $busy_timeout_ms, 1, PHP_INT_MAX);
        }

        if ($settle_ms < 0) {
            throw Spectra6Exception::invalidRegisterValue('settle_ms', $settle_ms, 0, PHP_INT_MAX);
        }

        $this->width = $width;
        $this->height = $height;
        $this->panel_setting = $panel_setting ?? new Spectra6PanelSetting;
        $this->power_setting = $power_setting ?? new Spectra6PowerSetting;
        $this->booster_soft_start = $booster_soft_start ?? $glass->booster();
        $this->refresh_booster = $refresh_booster ?? $glass->refreshBooster();
        $this->power_off_sequence = $power_off_sequence ?? new Spectra6PowerOffSequence;
        $this->tcon = $tcon ?? new Spectra6TCON;
        $this->pll_control = $pll_control ?? $glass->pll();
        $this->vcom_data_interval = $vcom_data_interval ?? new Spectra6VcomDataInterval;
    }

    /**
     * Built from a config entry's `panel` array: constructor arguments by name.
     *
     * @param  array<string, mixed>  $panel
     *
     * @throws Spectra6Exception for a key the constructor does not take
     */
    public static function fromArray(array $panel): static
    {
        $known = array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            (new ReflectionMethod(static::class, '__construct'))->getParameters(),
        );

        foreach (array_keys($panel) as $key) {
            if (! in_array($key, $known, true)) {
                throw Spectra6Exception::invalidProperty((string) $key, static::class);
            }
        }

        return new static(...$panel);
    }

    public function get(string $var): mixed
    {
        if (property_exists($this, $var)) {
            return $this->$var;
        }

        throw Spectra6Exception::invalidProperty($var, static::class);
    }

    public function set(string $var, mixed $value): void
    {
        if (property_exists($this, $var)) {
            $this->$var = $value;

            return;
        }

        throw Spectra6Exception::invalidProperty($var, static::class);
    }
}
