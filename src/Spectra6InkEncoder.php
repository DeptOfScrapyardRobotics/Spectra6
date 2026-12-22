<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6;

use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6Ink;
use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6Orientation;

/**
 * Makes the panel's ink codes of a picture in blue, green, red bytes: every pixel becomes the ink whose color is
 * nearest, in the order the controller scans them. Dithered, what a pixel's ink misses of its color is passed on to
 * the pixels after it (Floyd-Steinberg), so a photograph keeps its shades. A pixel that is exactly an ink's color
 * always becomes that ink where nothing around it was missed.
 */
final class Spectra6InkEncoder
{
    /** @var list<array{0: int, 1: int, 2: int, 3: string}> each ink's blue, green and red, and its code as a digit */
    private readonly array $inks;

    /**
     * @param  int  $columns  pixels in a row of the glass, as the controller scans it
     * @param  int  $rows  rows of the glass
     */
    public function __construct(
        private readonly int $columns,
        private readonly int $rows,
        private readonly Spectra6Orientation $orientation,
        private readonly bool $dither,
    ) {
        $this->inks = array_map(
            static fn (Spectra6Ink $ink): array => [...array_reverse($ink->color()), (string) $ink->value],
            Spectra6Ink::cases(),
        );
    }

    /**
     * @param  string  $picture  three bytes a pixel, row by row, the picture as the orientation shows it
     * @return string the frame as the panel's memory holds it
     */
    public function encode(string $picture): string
    {
        [$width, $height] = $this->orientation->exchangesAxes() ? [$this->rows, $this->columns] : [$this->columns, $this->rows];
        [$first, $along, $down] = array_map(static fn (int $pixels): int => $pixels * 3, $this->orientation->walk($width, $height));

        return $this->dither ? $this->dithered($picture, $first, $along, $down) : $this->nearest($picture, $first, $along, $down);
    }

    private function nearest(string $picture, int $first, int $along, int $down): string
    {
        $frame = '';
        $known = [];

        for ($row = 0; $row < $this->rows; $row++) {
            $at = $first + $row * $down;
            $codes = '';

            for ($column = 0; $column < $this->columns; $column++) {
                $pixel = substr($picture, $at, 3);
                $codes .= $known[$pixel] ??= $this->inks[$this->inkFor(ord($pixel[0]), ord($pixel[1]), ord($pixel[2]))][3];
                $at += $along;
            }

            $frame .= $this->pack($codes);

            // A photograph has more colors than are worth remembering at once.
            if (count($known) > 0x8000) {
                $known = [];
            }
        }

        return $frame;
    }

    private function dithered(string $picture, int $first, int $along, int $down): string
    {
        $frame = '';
        $clean = array_fill(0, ($this->columns + 2) * 3, 0.0);
        $here = $clean;

        for ($row = 0; $row < $this->rows; $row++) {
            $below = $clean;
            $at = $first + $row * $down;
            $codes = '';
            $blue = $green = $red = 0.0;

            for ($column = 0; $column < $this->columns; $column++) {
                // Both rows of what was missed start one pixel left of the glass, so its edges need no test.
                $slot = ($column + 1) * 3;
                $wanted_blue = max(0.0, min(255.0, ord($picture[$at]) + $blue * 0.4375 + $here[$slot]));
                $wanted_green = max(0.0, min(255.0, ord($picture[$at + 1]) + $green * 0.4375 + $here[$slot + 1]));
                $wanted_red = max(0.0, min(255.0, ord($picture[$at + 2]) + $red * 0.4375 + $here[$slot + 2]));

                $ink = $this->inks[$this->inkFor($wanted_blue, $wanted_green, $wanted_red)];
                $codes .= $ink[3];
                $at += $along;

                $blue = $wanted_blue - $ink[0];
                $green = $wanted_green - $ink[1];
                $red = $wanted_red - $ink[2];

                $below[$slot - 3] += $blue * 0.1875;
                $below[$slot - 2] += $green * 0.1875;
                $below[$slot - 1] += $red * 0.1875;
                $below[$slot] += $blue * 0.3125;
                $below[$slot + 1] += $green * 0.3125;
                $below[$slot + 2] += $red * 0.3125;
                $below[$slot + 3] += $blue * 0.0625;
                $below[$slot + 4] += $green * 0.0625;
                $below[$slot + 5] += $red * 0.0625;
            }

            $frame .= $this->pack($codes);
            $here = $below;
        }

        return $frame;
    }

    /** The place in $inks of the ink nearest a color; the first of two as near. */
    private function inkFor(int|float $blue, int|float $green, int|float $red): int
    {
        $nearest = 0;
        $least = PHP_INT_MAX;

        foreach ($this->inks as $place => [$ink_blue, $ink_green, $ink_red]) {
            $off = ($blue - $ink_blue) ** 2 + ($green - $ink_green) ** 2 + ($red - $ink_red) ** 2;

            if ($off < $least) {
                $least = $off;
                $nearest = $place;
            }
        }

        return $nearest;
    }

    /** Two pixels to a byte, the left one in the high four bits, an odd row filled up with white. */
    private function pack(string $codes): string
    {
        return hex2bin(strlen($codes) % 2 === 0 ? $codes : $codes.Spectra6Ink::WHITE->value);
    }
}
