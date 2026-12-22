# dept-of-scrapyard-robotics/spectra6 Update Log

## 2026-12-21
* **Update**: 0.12.0, on `gpio/contracts` 0.12.2. The panel takes `BGR888` pictures and makes ink codes of them, turns and dithers them, reads them from memory, and refreshes in the background — [overview](/overview.md), [drawing](/drawing.md), [configuration](/configuration.md).
* **Fix**: boot writes the size the controller scans, not the turned picture's. The factory's packet size reaches the transport. [Drawing](/drawing.md)
* **Fix**: the package is built on `gpio/contracts` 0.12.2 as published and names no contract the framework lacks; it had implemented one that was never released. [Overview](/overview.md)
* **Addition**: the panel on an event loop: `attach()`, `on_loop`, `Spectra6Watch`, `Spectra6Event`. Sent means shown, the newest picture is held while the paper changes or rests, and Topside 0.12.0 drives it unchanged. [Drawing](/drawing.md)
* **Update**: the panel paces itself. `refresh_cooldown_ms`, 180 000 by default, and a refresh that comes sooner is refused with false. [Drawing](/drawing.md)
* **Update**: CI runs PHP 8.4, 8.5 and 8.6 on Ubuntu 24.04 only, as the Jovian packages do. The macOS and thread-safe cells are gone.
* **Verified**: the suite in fresh copies installed from Packagist only: PHP 8.4, 8.5 and 8.6, NTS and ZTS, on macOS; 8.4 NTS and ZTS on Linux.
* **Verified**: seen on the glass through Topside. Waveshare's 4 inch (E) HAT on a Raspberry Pi 5, `ROTATED_270`: six inks, text and all four borders, one whole picture.

## 2026-10-04
* **Creation**: bundle for the 0.10 driver, a new integration drawn from the 0.1.0 package and Waveshare's 4 inch (E) driver — [overview](/overview.md), [connecting](/connecting.md), [drawing](/drawing.md), [configuration](/configuration.md), [hardware smoke](/runbooks/hardware-smoke.md).
