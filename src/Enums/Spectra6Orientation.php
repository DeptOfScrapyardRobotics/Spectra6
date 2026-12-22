<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6\Enums;

/**
 * Which way the picture sits on the glass, in degrees clockwise from the way the controller scans it. The controller
 * cannot turn a picture itself: the driver turns it as it makes ink codes of it.
 */
enum Spectra6Orientation: int
{
    case NORMAL = 0;
    case ROTATED_90 = 90;
    case ROTATED_180 = 180;
    case ROTATED_270 = 270;

    /** Whether the picture's width runs along the controller's gates. */
    public function exchangesAxes(): bool
    {
        return $this === self::ROTATED_90 || $this === self::ROTATED_270;
    }

    /**
     * How to walk a picture of this size in the order the controller scans it.
     *
     * @return array{0: int, 1: int, 2: int} the pixel scanned first, the step to the next one in a scanned row, and
     *                                       the step from a scanned row to the next
     */
    public function walk(int $width, int $height): array
    {
        return match ($this) {
            self::NORMAL => [0, 1, $width],
            self::ROTATED_90 => [($height - 1) * $width, -$width, 1],
            self::ROTATED_180 => [$width * $height - 1, -1, -$width],
            self::ROTATED_270 => [$width - 1, $width, -1],
        };
    }
}
