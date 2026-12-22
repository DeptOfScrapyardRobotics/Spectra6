<?php

namespace DeptOfScrapyardRobotics\Displays\Spectra6;

use DeptOfScrapyardRobotics\Displays\Spectra6\Concerns\ConjuresSpectra6;
use DeptOfScrapyardRobotics\Displays\Spectra6\Concerns\Spectra6Bootstrap;
use DeptOfScrapyardRobotics\Displays\Spectra6\Concerns\Spectra6OnLoop;
use DeptOfScrapyardRobotics\Displays\Spectra6\Concerns\Spectra6RefreshSteps;
use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6OpCode;
use DeptOfScrapyardRobotics\Displays\Spectra6\Transports\Spectra6DataTransport;
use GeneralPurposeIO\Contracts\IntegratedCircuits\PanelLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\RefreshesOnCommand;
use GeneralPurposeIO\Contracts\IntegratedCircuits\StatesLayout;
use GeneralPurposeIO\Contracts\IntegratedCircuits\Switchable;
use GeneralPurposeIO\Contracts\IntegratedCircuits\TransmitsFromMemory;
use GeneralPurposeIO\IntegratedCircuits\Bootable;

/**
 * An E Ink Spectra 6 panel: black, white, yellow, red, blue and green. It is sent whole pictures in the bytes layout()
 * names and makes its own ink codes of them; refresh() is what changes the paper. Put on an event loop with attach(),
 * the panel changes the paper itself for every picture it is sent, and nothing waits for it. conjure('spectra6') or the spi() factory builds a wired, booted panel from config.
 */
class Spectra6 extends Bootable implements RefreshesOnCommand, StatesLayout, Switchable, TransmitsFromMemory
{
    use ConjuresSpectra6;
    use Spectra6Bootstrap;
    use Spectra6OnLoop;
    use Spectra6RefreshSteps;

    private readonly Spectra6InkEncoder $encoder;

    /** The ext-posi buffer a picture in memory is gathered into, made at the first transmitFrom() and freed with the panel. */
    private ?int $gathered = null;

    public function __construct(
        protected readonly Spectra6DataTransport $transport,
        protected Spectra6Configuration $props = new Spectra6Configuration,
        bool $boot_now = false,
    ) {
        $this->encoder = new Spectra6InkEncoder($props->get('width'), $props->get('height'), $props->get('orientation'), $props->get('dither'));

        parent::__construct($boot_now);
    }

    /** The picture's width, as the configured orientation shows it. */
    public function width(): int
    {
        return $this->props->get($this->props->get('orientation')->exchangesAxes() ? 'height' : 'width');
    }

    /** The picture's height, as the configured orientation shows it. */
    public function height(): int
    {
        return $this->props->get($this->props->get('orientation')->exchangesAxes() ? 'width' : 'height');
    }

    public function layout(): PanelLayout
    {
        return PanelLayout::BGR888;
    }

    public function transport(): Spectra6DataTransport
    {
        return $this->transport;
    }

    public function config(): Spectra6Configuration
    {
        return $this->props;
    }

    /**
     * A whole picture, row by row, three bytes a pixel as layout() says: blue, green, red. Each pixel becomes the
     * nearest ink, or a dithered mix when the configuration says so. The paper changes on refresh().
     *
     * @param  list<int>  $raw_data
     *
     * @throws Spectra6Exception for a part of the picture or a wrong byte count, while a refresh is running or the panel is
     *                      asleep, all before anything is sent; or when the bus refuses
     */
    public function transmit(int $origin_x, int $origin_y, array $raw_data, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $this->ensureWholePicture($origin_x, $origin_y, $frame_width, $frame_height, count($raw_data));
        $this->ensureReady();
        // In pieces, since every byte is an argument of its own and a picture has hundreds of thousands.
        $this->sendPicture(implode('', array_map(static fn (array $bytes): string => pack('C*', ...$bytes), array_chunk($raw_data, 4096))));
    }

    /**
     * transmit(), with the picture's bytes at [address, length] spans in this process, in order. They are copied into a
     * buffer of the panel's own with ext-posi's memcpy() and read back from it, so the memory must stay valid until
     * this returns.
     *
     * @param  list<array{0: int, 1: int}>  $spans
     *
     * @throws Spectra6Exception as transmit(); when ext-posi is not loaded; or for a span with no length
     */
    public function transmitFrom(int $origin_x, int $origin_y, array $spans, ?int $frame_width = null, ?int $frame_height = null): void
    {
        $total = 0;

        foreach ($spans as [, $length]) {
            if ($length < 1) {
                throw Spectra6Exception::emptySpan($length);
            }

            $total += $length;
        }

        $this->ensureWholePicture($origin_x, $origin_y, $frame_width, $frame_height, $total);
        $this->ensureReady();

        if (! function_exists('posi_mem_alloc') || ! function_exists('memcpy') || ! function_exists('posi_mem_read')) {
            throw Spectra6Exception::cannotReadMemory();
        }

        $this->gathered ??= posi_mem_alloc($total);
        $at = 0;

        foreach ($spans as [$address, $length]) {
            memcpy($this->gathered + $at, $address, $length);
            $at += $length;
        }

        $this->sendPicture(posi_mem_read($this->gathered, $total));
    }

    /**
     * A whole frame already in Spectra6Ink codes, as the panel's memory holds it and the controller scans it, whatever the
     * orientation: four bits a pixel, two pixels to a byte with the left one in the high bits, rows filled up to a byte.
     *
     * @throws Spectra6Exception for a wrong byte count, while a refresh is running or the panel is asleep; or when the bus
     *                      refuses
     */
    public function transmitInks(string $frame): void
    {
        $expected = intdiv($this->props->get('width') + 1, 2) * $this->props->get('height');

        if (strlen($frame) !== $expected) {
            throw Spectra6Exception::wrongByteCount($expected, strlen($frame));
        }

        $this->ensureReady();
        $this->take($frame);
    }

    /**
     * On boots the panel if it is asleep. Off waits for a refresh that is running, then puts the panel to sleep; paper
     * keeps its picture without power, so the last one stays to be seen.
     */
    public function setDisplay(bool $on): void
    {
        $on ? $this->boot() : $this->sleep();
    }

    /** Release DC, RST, BUSY and PWR. The bus belongs to its driver and stays open; the panel keeps its picture. */
    public function close(): void
    {
        $this->detach();
        $this->transport->close();
    }

    /** Frees the buffer a picture in memory was gathered into. */
    public function __destruct()
    {
        if (! is_null($this->gathered)) {
            posi_mem_free($this->gathered);
            $this->gathered = null;
        }
    }

    private function sendPicture(string $picture): void
    {
        $this->take($this->encoder->encode($picture));
    }

    /** @throws Spectra6Exception for a part of the picture, or a byte count other than the whole picture's */
    private function ensureWholePicture(int $x, int $y, ?int $width, ?int $height, int $given): void
    {
        $width ??= $this->width();
        $height ??= $this->height();

        if ($x !== 0 || $y !== 0 || $width !== $this->width() || $height !== $this->height()) {
            throw Spectra6Exception::wholeFrameOnly($x, $y, $width, $height, $this->width(), $this->height());
        }

        $expected = $width * $height * 3;

        if ($given !== $expected) {
            throw Spectra6Exception::wrongByteCount($expected, $given);
        }
    }
}
