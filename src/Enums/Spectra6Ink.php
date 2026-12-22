<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6\Enums;

/** The panel's 4-bit pixel codes. Codes 4 and 7 to 15 are not inks. */
enum Spectra6Ink: int
{
    case BLACK = 0x0;
    case WHITE = 0x1;
    case YELLOW = 0x2;
    case RED = 0x3;
    case BLUE = 0x5;
    case GREEN = 0x6;

    /**
     * The color a picture asks for this ink with: red, green, blue. It is the ink's name, not a measurement of it on
     * the paper, which is duller.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public function color(): array
    {
        return match ($this) {
            self::BLACK => [0x00, 0x00, 0x00],
            self::WHITE => [0xFF, 0xFF, 0xFF],
            self::YELLOW => [0xFF, 0xFF, 0x00],
            self::RED => [0xFF, 0x00, 0x00],
            self::BLUE => [0x00, 0x00, 0xFF],
            self::GREEN => [0x00, 0xFF, 0x00],
        };
    }
}
