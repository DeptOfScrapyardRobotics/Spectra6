# spectra6

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dept-of-scrapyard-robotics/spectra6.svg)](https://packagist.org/packages/dept-of-scrapyard-robotics/spectra6)
[![License](https://img.shields.io/packagist/l/dept-of-scrapyard-robotics/spectra6.svg)](LICENSE)

Drive E Ink Spectra 6 ePaper panels (black, white, yellow, red, blue, green) from PHP over SPI, using the ScrapyardIO GPIO framework.

`dept-of-scrapyard-robotics/spectra6` powers and boots the controller with the panel vendor's sequence, takes whole pictures in ordinary blue, green, red bytes, makes the panel's ink codes of them, and refreshes the panel. Topside draws on it as a wired panel.

```
ext-posi / ext-ftdi            1:1 system and libftdi calls
  → microscrap/*               libgpiod, spidev, libmpsse in PHP
    → microscrap/scrapyard-*   adapters: the `native` and `ftdi` drivers
      → scrapyard-io/framework protocol managers, transports, the circuit catalog
        → dept-of-scrapyard-robotics/spectra6   ← this package
```

## Requirements

- PHP 8.4.27 or newer, or 8.5.12 or newer
- A Venusian 0.12 application with the ScrapyardIO 0.12 components `gpio/spi`, `gpio/digital` and `gpio/integrated-circuits`, and `gpio/contracts` 0.12.2 or newer
- An adapter: `microscrap/scrapyard-linux` (driver `native`) or `microscrap/scrapyard-ftdi` (driver `ftdi`, FTDI MPSSE boards such as the FT232H)
- `ext-posi` 0.12 for `transmitFrom()`, which Topside uses
- `venusian-voyager/io-pools` 0.12 to put the panel on an event loop

## Installation

```bash
composer require dept-of-scrapyard-robotics/spectra6
```

The service provider is discovered automatically. It merges the wiring config under `circuits.spectra6` and registers the panel with the circuit catalog. To publish the config, run:

```bash
php computer vendor:publish --tag=spectra6-config
```

## Quick start

```php
// config/circuits/spectra6.php
use DeptOfScrapyardRobotics\Displays\Spectra6\Enums\Spectra6Orientation;

return [
    'default_config' => 'spi',
    'configs' => [
        'spi' => [
            'driver' => 'native',
            'device' => 0,
            'chip_select' => 0,
            'dc' => ['driver' => 'native', 'device' => 0, 'pin' => 25],
            'rst' => ['driver' => 'native', 'device' => 0, 'pin' => 17],
            'busy' => ['driver' => 'native', 'device' => 0, 'pin' => 24],
            'pwr' => ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 18],
            'panel' => ['orientation' => Spectra6Orientation::ROTATED_90],
        ],
    ],
];
```

```php
$panel = app('circuit')->conjure('spectra6');   // reset and booted

$red = [0x00, 0x00, 0xFF];   // blue, green, red
$panel->transmit(0, 0, array_merge(...array_fill(0, $panel->width() * $panel->height(), $red)));
$panel->refresh();   // about 20 seconds
```

Pin numbers are the GPIO numbers your board is wired to.

## Connecting

`conjure('spectra6')` reads `circuits.spectra6`, picks `default_config`, and calls `Spectra6::spi()` with that entry's keys. You can call it directly:

```php
use DeptOfScrapyardRobotics\Displays\Spectra6\Spectra6;

$panel = Spectra6::spi(
    'native', 0,
    dc: ['driver' => 'native', 'device' => 0, 'pin' => 25],
    rst: ['driver' => 'native', 'device' => 0, 'pin' => 17],
    busy: ['driver' => 'native', 'device' => 0, 'pin' => 24],
    pwr: ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 18],
);
```

A bus or pin device that isn't connected yet is connected by the factory; one your app already connected is shared. The factory opens an unconnected bus in `mode` (0 by default), refuses a bus already open in a different mode, and clocks this chip select at `speed` (10 MHz by default). DC, RST, BUSY and PWR are opened after the bus. Leave `pwr` disabled when the panel has no power switch. `panel` takes the configuration object's arguments by name; pass `boot_now: false` to build without booting.

### Building the transport yourself

```php
use DeptOfScrapyardRobotics\Displays\Spectra6\Transports\Spectra6SPITransport;

$spi = app('gpio.spi')->driver('native')->connectTo(0)->mode(0)->speed(10_000_000)->register()->device(0, 0);
$pins = app('gpio.digital')->driver('native')->connectTo(0)->register();

$panel = new Spectra6(new Spectra6SPITransport($spi, $pins->output(0, 25), $pins->output(0, 17), $pins->input(0, 24), $pins->output(0, 18)), boot_now: true);
```

## Drawing

`transmit()` takes a whole picture, row by row, three bytes a pixel: blue, green, red (`PanelLayout::BGR888`). `transmitFrom()` takes the same bytes as `[address, length]` spans of this process's memory. Each pixel becomes the nearest of the panel's inks: black, white, yellow, red, blue and green. With `dither` on, inks are mixed to keep the shades of a photograph; leave it off for text and lines.

The controller scans 400 pixels by 600 rows. `orientation` turns the picture on the glass, and `width()` and `height()` answer the turned size. The panel doesn't change until a refresh.

`transmitInks()` takes a frame already in `Spectra6Ink` codes, packed and ordered as the controller scans it, whatever the orientation.

## Refreshing and sleep

```php
$panel->transmit(0, 0, $picture);
$panel->refresh();             // waits until the picture has changed, about 20 seconds

$panel->setDisplay(false);     // deep sleep; the picture stays
$panel->setDisplay(true);      // wakes it with a hardware reset
```

A refresh powers the panel on, changes the picture and powers it off again. While one runs, frames and register writes throw. There is no partial refresh: `refresh(RefreshMode::PARTIAL)` throws.

BUSY reads low while the panel works, and staying low past `busy_timeout_ms` throws. Every wait lets the panel settle for `settle_ms` after BUSY rises, as the vendor does. A refresh that is over sooner than `shortest_refresh_ms` also throws, because a panel with its reset and data lines exchanged looks finished at once.

The panel rests between refreshes. `refresh_cooldown_ms` is the least time from the start of one refresh to the start of the next: 180 000 by default, the 180 seconds ePaper makers recommend, and 0 for no rest. A refresh that comes sooner is refused, not thrown: `refresh()` does nothing.

To follow a refresh yourself, `startRefresh()` starts one and answers `false` when the panel refuses, `refreshing()` carries it on and answers `false` once the paper is done, and `readyToRefresh()` says whether one would start.

## On an event loop

```php
$panel->attach(app('event-loop'));   // or 'on_loop' => true in the wiring config

$panel->transmit(0, 0, $picture);    // returns at once; the panel shows it by itself
```

On a loop the panel changes the paper for every picture it is sent. `refresh()` is not needed, and no call waits for the paper.

- A picture sent while the paper is changing, or while the panel rests, is held and shown when the panel takes it. Only the newest is held.
- Each picture that reached the paper is mailed as `spectra6.shown`. One that did not is mailed as `spectra6.failed`, a `Spectra6Event` whose `reason` says why. Nothing is thrown for it.
- `setDisplay(false)` waits for a running refresh and shows a held picture if the panel takes it. If the panel is still resting, the picture is given up and mailed as failed, since the rest can be minutes.
- `detach()` takes the panel off the loop. `attach()` takes a name for the mail and the timer, `spectra6` by default.

The timer is on the loop only while a refresh is running or a picture is held. It needs `venusian-voyager/io-pools`.

## Drawing with Topside

Topside sends a wired panel its frames and expects them to show. With `'on_loop' => true` in `config/circuits/spectra6.php` this panel does that itself, so Topside needs nothing for ePaper.

Set `WIRED_PANEL_CIRCUIT=spectra6` and the application's presentation mode to `panel`. A painter of `ARGB8888`, such as Blend2D, needs a muxer to 24-bit color: `jovian/topside-yuv`, with `PIXEL_MUXERS=yuv`.

Present as often as you like: the panel holds the newest frame while it is changing or resting.

## Configuration object

`Spectra6Configuration` holds the geometry and the values boot and refresh write; the defaults are Waveshare's.

| Argument | Default |
|---|---|
| `width`, `height` | `400`, `600` |
| `panel_setting` | `0x5F 0x69` |
| `power_setting` | `0x3F` |
| `booster_soft_start` | `0x6F 0x1F 0x17 0x17` (boot) |
| `refresh_booster` | `0x6F 0x1F 0x17 0x27` (each refresh) |
| `power_off_sequence` | `0x00 0x54 0x00 0x44` |
| `tcon` | `0x02 0x00` |
| `pll_control` | `0x08` |
| `vcom_data_interval` | `0x3F` |
| `max_packet_size` | `4096` |
| `busy_timeout_ms` | `60000` |
| `glass` | `WAVESHARE_4_INCH`; `WAVESHARE_7_3_INCH` sets the size, boosters and PLL of the 7.3 inch (E) |
| `orientation` | `NORMAL` |
| `dither` | `false` |
| `shortest_refresh_ms` | `1000` |
| `refresh_cooldown_ms` | `180000` |
| `settle_ms` | `200` |

Each register is a breakout in `Breakouts\` that checks every byte. Any configuration key reads as a property, and the register keys can be written, reaching the chip straight away (`refresh_booster` is written at the next refresh). The vendor registers the bring-up also writes (`0xAA`, `0x05`, `0x08`, `0xE3`, `0x84`) have fixed values in `Spectra6VendorRegister`.

## Errors

Everything throws `Spectra6Exception`, which descends from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`: BUSY timeouts, failed writes, `transmit()` with anything but a whole frame or the wrong byte count, a partial refresh, register values out of range, a size the resolution register can't hold, unknown properties, and SPI or pin settings it can't use. SPI has no acknowledge, so a missing panel shows up as a refresh that never begins, or as a BUSY timeout.

## Closing

`close()` releases DC, RST, BUSY and PWR. The SPI connection stays with its driver, and the panel keeps its image.

## Configuration file

`config/circuits/spectra6.php`: `default_config` (`'spi'`); `configs.spi.driver`, `device`, `chip_select` (0), `mode` (0), `speed` (10 MHz), `panel` (the configuration object's arguments by name), `dc` / `rst` / `busy` (`driver`, `device`, `pin`; pins 25 / 17 / 24), `pwr` (`enabled` false, pin 18), `boot_now` (true), and `on_loop` (false).

## Testing

```bash
composer install
vendor/bin/pest
```

The suite runs against recording fakes of the SPI bus, the pins and a scripted BUSY line, so it needs no hardware.

## Security

The driver writes commands and image data to hardware the PHP process can open. See [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
