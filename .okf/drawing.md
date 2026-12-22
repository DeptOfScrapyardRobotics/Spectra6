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

# Live reference

Raspberry Pi, 10 MHz, through Topside with Blend2D and libyuv: two refreshes, with a frame presented and replaced in between, end 41 s after the first; the loop kept a 50 ms beat throughout.

[^panel]: Spectra6
[^ink]: Spectra6Ink
