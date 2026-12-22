---
type: Guide
title: Drawing and refreshing
description: BGR888 pictures made into ink codes, orientation, dithering, background refresh, sleep, timings.
tags: [drawing, orientation, dither, transmit, refresh, epaper]
status: draft
generated: { by: claude-code/claude-opus-5-6, at: 2026-12-22T02:50:00Z }
sources:
  - id: panel
    resource: src/Spectra6.php
    title: Spectra6
  - id: ink
    resource: src/Enums/Spectra6Ink.php
    title: Spectra6Ink
---

# Pictures

`layout()` is `BGR888`: `transmit()` and `transmitFrom()` take whole pictures of three bytes a pixel.[^panel] `Spectra6InkEncoder` maps each pixel to its nearest ink, or dithers (Floyd-Steinberg), walking the picture in the controller's scan order. Frame: four bits a pixel, left one in the high nibble.[^ink] `transmitInks()` takes that frame as it is.

# Orientation

The controller cannot turn a picture, so the encoder does. The resolution register keeps the scanned size (400 × 600). Written with the turned size, the controller reads rows of the wrong length: the picture comes out in interleaved copies on part of the glass, and the refresh time changes with the number of rows.

# Refresh

Power on, refresh, power off, each followed by BUSY. The refresh is watched from the fall of BUSY. Over in under `shortest_refresh_ms` → `refreshTooShort`; BUSY never falling → `refreshDidNotBegin`. PARTIAL → `unsupportedRefreshMode`. `refresh_cooldown_ms` (180 000) is the least time from one refresh's start to the next's: sooner, or while one runs, `startRefresh()` answers false with nothing sent, `refresh()` does nothing, and `readyToRefresh()` is false. Nothing throws for it. `sleep()` finishes a running refresh, then `07 A5`; the next `boot()` resets.

# On a loop

`attach(LoopInterface $loop, string $name = 'spectra6', float $interval_s = 0.05): Spectra6Watch`, or `on_loop` in the wiring config, which attaches to the app's `event-loop`. Then sent means shown: `transmit()`, `transmitFrom()`, `transmitInks()` and `refresh()` return at once. A picture sent while the paper changes or the panel rests is held as ink codes, the newest only, and sent with its refresh when `readyToRefresh()`. A timer `<name>.refresh` looks at the panel, on the loop only while a refresh runs or a picture is held. Mail: `Spectra6Event`, `<name>.shown` or `<name>.failed` with `reason`; a failure on the loop is never thrown. `sleep()` finishes a running refresh, shows a held picture if the panel takes it, and gives it up (mailed failed) if the panel is resting. `detach()` gives a held picture up. Asleep, a picture throws `notBooted` on a loop as off it.

Topside 0.12.0 sends a wired panel `transmitFrom()` and never a refresh, so `on_loop` is what makes this panel work under it unchanged.

# Live reference

Raspberry Pi 5, 10 MHz, `ROTATED_270`, `on_loop`, `refresh_cooldown_ms` 25 000, under Topside 0.12.0 and `gpio/contracts` 0.12.2 from Packagist with Blend2D and libyuv: frames presented at 0.2, 5 and 8 s; the first showed at once, the last was held and its refresh began when the rest ended; the app closed at 45.8 s; the loop kept a 50 ms beat, longest gap 140 ms.

[^panel]: Spectra6
[^ink]: Spectra6Ink
