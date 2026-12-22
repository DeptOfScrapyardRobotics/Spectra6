# dept-of-scrapyard-robotics/spectra6 Update Log

## 2026-12-21
* **Update**: 0.12.0, on `gpio/contracts` 0.12.3. The panel takes `BGR888` pictures and makes ink codes of them, turns and dithers them, reads them from memory, and refreshes in the background — [overview](/overview.md), [drawing](/drawing.md), [configuration](/configuration.md).
* **Fix**: boot writes the size the controller scans, not the turned picture's. The factory's packet size reaches the transport. [Drawing](/drawing.md)
* **Update**: the panel paces itself. `refresh_cooldown_ms`, 180 000 by default, and a refresh that comes sooner is refused with false. [Drawing](/drawing.md)
* **Verified**: seen on the glass through Topside. Waveshare's 4 inch (E) HAT on a Raspberry Pi 5, `ROTATED_270`: six inks, text and all four borders, one whole picture.

## 2026-10-04
* **Creation**: bundle for the 0.10 driver, a new integration drawn from the 0.1.0 package and Waveshare's 4 inch (E) driver — [overview](/overview.md), [connecting](/connecting.md), [drawing](/drawing.md), [configuration](/configuration.md), [hardware smoke](/runbooks/hardware-smoke.md).
