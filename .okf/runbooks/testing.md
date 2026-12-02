---
type: Runbook
title: Testing
description: Pixels read at points well inside and outside each shape, each capability both ways, lists from the recorder the application gives; a workbench with path repositories to topside and the framework; zhp and CI.
resource: tests/
tags: [plutovg, pest]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-02T17:49:45Z }
sources:
  - id: pest
    resource: tests/Pest.php
    title: tests/Pest.php
  - id: support
    resource: tests/Support/
    title: tests/Support
  - id: ci
    resource: .github/workflows/tests.yml
    title: tests.yml
---

# Steps

* The suite needs ext-plutovg and stops loudly without it. Each test gets a framework core with topside's providers and this package's, reaches the engine through topside's engine manager, and reads lists from the recorder the application gives.[^pest]
* A pixel is checked at a point well inside or well outside a shape, where the answer is the paint or the background, read from the address the frame's `PixelMemory` hands over, one pixel a call, by a 1 × 1 PlutoVG surface over it: `bytesAt()` gives its bytes in memory order, and `pixelAt()` reads them as the format the memory states, premultiplied BGRA or straight RGBA, refusing any other (both in `tests/Support`). Every expected value is written in the test; no engine's output is one. A gradient is read at a quarter or three quarters of its way, where one stop's color plainly outweighs the other.[^support]
* A frame on a surface that lends its memory is checked in memory of another PlutoVG surface (`lentMemory()` and `lending()` in `tests/Support`).
* Workbench, never the repo root: copy the package without `vendor/`, `.git` and lock files to `<scratch>/jovian/venusian-pluto` beside `<scratch>/venusian/topside` (a `git archive` of a committed topside) and a link `<scratch>/venusian/framework`; there add each as a path repository (`composer config repositories.topside '{"type": "path", "url": "../../venusian/topside"}'`, and the same for the framework) and run `composer update`.
* Mac: `php84 -d memory_limit=128M vendor/bin/pest`, then `zhp -d memory_limit=128M -d pcov.enabled=0 vendor/bin/pest`.
* After: delete the workbench. The repo keeps no `vendor/` and no lock file.
* CI: `tests.yml` builds ext-plutovg from `php-io-extensions` (branch `0.11.x`), clones `VenusianPHP/topside` beside the checkout as a path repository, and runs the suite on PHP 8.4 and 8.5, Ubuntu 24.04.[^ci]
* A test names the behavior it protects. Break that logic once before trusting the test.

[^pest]: tests/Pest.php
[^support]: tests/Support
[^ci]: tests.yml
