---
type: Runbook
title: Hardware smoke
description: One picture through Topside on a turned panel, with someone watching.
tags: [hardware, smoke, raspberry-pi, epaper]
status: draft
generated: { by: claude-code/claude-opus-5-6, at: 2026-12-22T02:50:00Z }
---

# Rule

The suite stays hardware-free. A panel is proven only when someone has seen the picture: BUSY timing alone passes with a wrong resolution.

# App

A Venusian app outside the repo with Topside, `jovian/topside-blend2d` and `jovian/topside-yuv`, Topside and the framework from Packagist, unchanged, this package the only local one, `'on_loop' => true` in its wiring config, `WIRED_PANEL_CIRCUIT=spectra6`, `PIXEL_MUXERS=yuv`, presentation mode `panel`, and a turned `orientation`.

# Check

Draw a border, a red square in the top left corner only, text, and a bar of every ink. One whole picture, the right way up, border on all four edges; a refresh takes about 20 s.
