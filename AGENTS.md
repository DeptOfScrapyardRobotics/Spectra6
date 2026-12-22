# Agent guidelines — dept-of-scrapyard-robotics/spectra6

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`). Before changing code or advising on this package: read [`.okf/index.md`](.okf/index.md) first, open only the concepts the task needs, prefer `status: stable` over `draft`. When you learn something durable, update the affected concept(s), bump `generated.at`, and append [`.okf/log.md`](.okf/log.md); new or changed concepts stay `status: draft` until a human verifies them. The bundle documents the package, never a session.

Do **not** create `.okf` folders under `src/*`. Catalog, transport and adapter semantics belong to `scrapyard-io/framework`'s bundle.

## Package rules (quick) — 0.12.x

- Composer: `dept-of-scrapyard-robotics/spectra6` **0.12.0**. PHP `~8.4.27||^8.5.12`. Namespace `DeptOfScrapyardRobotics\Displays\Spectra6\` → `src/`.
- **Requires split components only**: `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel`. Never `scrapyard-io/framework`, `venusian/surface` or `venusian/framework`.
- **Panel = `Bootable` + `RefreshesInBackground` + `StatesLayout` (`BGR888`) + `Switchable` + `TransmitsFromMemory`.** Whole pictures only, full refresh only. No graphics package: Topside maps the layout.
- **Two sizes.** `width()` / `height()` are the picture's, turned by `orientation`. The resolution register and `transmitInks()` use the configuration's `width` / `height`, the size the controller scans.
- **The panel paces itself.** `refresh_cooldown_ms` is this package's setting and this package enforces it. A refresh that comes too soon is refused with `false`, never thrown: the caller is likely on an event loop.
- **Boot** is the reference bring-up in its order, CMDH (`0xAA`) first; vendor registers carry fixed payloads in `Spectra6VendorRegister`. BUSY is active low.
- **Frames** are four-bit palette codes (`Spectra6Ink`), ceil(w/2) bytes a row. **Refresh** = power on, refresh booster, `12 00`, power off; every BUSY wait settles 200 ms.
- **The factory is the config shape.** `ConjuresSpectra6::spi()` parameters are exactly a `circuits.spectra6.configs.*` entry's keys. Bus first, then DC, RST, BUSY, PWR (when enabled).
- **Every write is checked; every BUSY wait has a timeout.** Breakouts range-check, never mask.
- Enums int-backed, FULLY UPPERCASE cases. No class constants. `is_null($x)` over `$x === null`.

## Verification

```bash
vendor/bin/pest            # recording fake bus, pins and scripted BUSY; no hardware
```

Run it under NTS and ZTS PHP before every commit. Suites stay hardware-free. Hardware truth: Waveshare's 4 inch (E) HAT (400 × 600 scan) on a Raspberry Pi 5 — spidev0.0, DC 25, RST 17, BUSY 24, PWR 18 — proven by watching six colour bands.
