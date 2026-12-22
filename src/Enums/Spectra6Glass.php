<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6\Enums;

use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6BoosterSoftStart;
use DeptOfScrapyardRobotics\Displays\Spectra6\Breakouts\Spectra6PLLControl;

/** The panels one Spectra 6 bring-up drives, and what their vendor writes differently for each. */
enum Spectra6Glass: string
{
    /** Waveshare's 4 inch (E): 400 sources by 600 gates, so a landscape picture is a turned one. */
    case WAVESHARE_4_INCH = 'waveshare-4-inch';

    /** Waveshare's 7.3 inch (E): 800 sources by 480 gates, landscape as it is scanned. */
    case WAVESHARE_7_3_INCH = 'waveshare-7.3-inch';

    /** @return array{0: int, 1: int} sources and gates */
    public function size(): array
    {
        return match ($this) {
            self::WAVESHARE_4_INCH => [400, 600],
            self::WAVESHARE_7_3_INCH => [800, 480],
        };
    }

    public function booster(): Spectra6BoosterSoftStart
    {
        return match ($this) {
            self::WAVESHARE_4_INCH => new Spectra6BoosterSoftStart,
            self::WAVESHARE_7_3_INCH => new Spectra6BoosterSoftStart(byte3: 0x49),
        };
    }

    /** The booster setting written before each refresh; the vendor's C driver writes the 7.3 inch its boot setting again. */
    public function refreshBooster(): Spectra6BoosterSoftStart
    {
        return match ($this) {
            self::WAVESHARE_4_INCH => new Spectra6BoosterSoftStart(byte3: 0x27),
            self::WAVESHARE_7_3_INCH => new Spectra6BoosterSoftStart(byte3: 0x49),
        };
    }

    public function pll(): Spectra6PLLControl
    {
        return match ($this) {
            self::WAVESHARE_4_INCH => new Spectra6PLLControl,
            self::WAVESHARE_7_3_INCH => new Spectra6PLLControl(0x03),
        };
    }
}
