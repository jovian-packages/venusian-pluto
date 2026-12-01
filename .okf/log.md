# Log

## 2026-11-30

* A test that a group's clip lies under the group's transform: a group moved by 50 with a 20 × 20 clip draws inside the moved clip and nothing where the clip would be unmoved. 81 tests. [testing](runbooks/testing.md)
* The engine keeps no frames: its list of frames made and not yet released, read nowhere, is gone with `forget()`. A frame dropped without `release()` is let go at once; a test holds it by a `WeakReference`, drops it and finds it gone, with no cycle collection. [engine](architecture/engine.md)
* `FrameHolds` in place of `$clear`: `NOTHING` clears, `BACKDROP` draws over what the frame holds, and `LAST_DRAW` is drawn as `NOTHING` with the whole frame changed, since the engine keeps nothing between requests. A test for each. [engine](architecture/engine.md)
* Timings retaken on commit 0889955: 500 fills 1.07 ms first, 0.42 ms redraw; 10,000 fills 26.02 ms, 8.10 ms. [engine](architecture/engine.md)
* The refusal of lent memory names each layout by its value (`bgra-premultiplied`), as topside's kernel does. [engine](architecture/engine.md)
* `GRADIENT_HARD_STOPS` compares neighbor offsets with == on the narrowed floats, as PlutoVG's color table does; compared as bytes, -0.0 and 0.0 were two offsets and drew a ramp without a report. Tests: -0.0 and 0.0, an offset that narrows to 0 or to 1 (left out), two distinct 32-bit denormals (drawn). [engine](architecture/engine.md)
* `PixelLayout`: the memory the engine makes is `BGRA_PREMULTIPLIED`, and lent memory is judged by its layout, the refusal naming both; `ChannelOrder` and the order and premultiplied fields are gone. The engine never reads a request's `$layouts`. [engine](architecture/engine.md)
* The compiler says why a stop offset is narrowed in PHP: PlutoVG holds it as a 32-bit float and neither PlutoVG nor ext-plutovg answers it as stored. Timings retaken on commit 772cb8c: 500 fills 1.05 ms first, 0.42 ms redraw; 10,000 fills 25.79 ms, 7.82 ms. [engine](architecture/engine.md)
* Timings retaken on commit 36b71c7: 500 fills 1.06 ms first, 0.42 ms redraw; 10,000 fills 26.62 ms, 7.89 ms. [engine](architecture/engine.md)
* `GRADIENT_HARD_STOPS`: the narrowed offsets are compared as bytes; compared as numbers, two whose bytes spell "01.0" and "1.00" counted as one and a drawable gradient was left out. [engine](architecture/engine.md)
* Timings retaken on commit 626332f: 500 fills 1.06 ms first, 0.42 ms redraw; 10,000 fills 26.28 ms, 7.76 ms. [engine](architecture/engine.md)
* `GRADIENT_HARD_STOPS`: two offsets are one offset when they are the same 32-bit float, as PlutoVG stores them; 0.5 and 0.500000001 were drawn as a ramp without a report. [engine](architecture/engine.md)
* Timings retaken on commit 8e21d0e, with a canvas for each request and the hard-stop check: 500 fills 1.07 ms first, 0.42 ms redraw; 10,000 fills 26.57 ms, 7.85 ms. [engine](architecture/engine.md)
* `GRADIENT_HARD_STOPS`: the engine answers no, and a fill or stroke whose gradient has two stops at one offset is left out and missed, found when its picture is compiled. The README and engine page note on PlutoVG's ramp is now the capability's evidence row. [engine](architecture/engine.md)
* A frame on lent memory gives the very `PixelMemory` the surface lent, not a new one over the same address. [engine](architecture/engine.md)
* Each request is drawn by a new canvas on the frame's surface (`plutovg_canvas_create`): a throw part way through a walk left the saves of its groups and pictures open on the kept canvas, and their scale, transforms and clips stayed under every later draw. A test draws after such a throw, in one group and under a translated group; a test draws through `Gfx::pipeline('plutovg')`. 67 tests. [engine](architecture/engine.md)
* Rewritten as the `plutovg` drawing engine for topside's engines contracts: `PlutoVGEngine` (extends `RenderingEngineAdapter`), `PlutoVGFrame`, `PlutoVGCompiler`, `PlutoVGWalker`, `PlutoVGPicture`, `Step`; frames of PlutoVG's own memory or of lent `PixelMemory`; paths from their memory in one `plutovg_path_append_segments()` call; a clip by the non-zero rule; `GROUP_OPACITY` left out and reported. The old drawer, frame provider, config and tests, written for contracts that are gone, are removed; `deprecated/` is kept as it is. 64 tests; 500 fills 1.00 ms first, 0.41 ms redraw; 10,000 fills 24.91 ms, 7.43 ms. [engine](architecture/engine.md) [testing](runbooks/testing.md)

## 2026-11-17

* The image decoder's tests decode into PlutoVG's own surfaces. They used ext-fb, a Lustrous extension, for target memory; the suite now runs with only ext-plutovg and gd. [testing](runbooks/testing.md)
* The tests stand alone. They held PlutoVG to Lustrous (its PHP painter, scanner, stroker and frames) and called a helper from venusian-velvet's tests, so they ran only inside that package. They now hold each part to its contract and to geometry with every expected value in the test: shape areas, covered interiors and empty outsides, even-odd against non-zero, stroke areas by cap and join, blends by the contract's source-over, gradients by ramp entry, moves by bytes. 66 tests. [testing](runbooks/testing.md)
* Created the bundle; SECURITY.md, AGENTS.md, `phpunit.xml`, `tests/Pest.php`, `.github/workflows/tests.yml`. [parts](architecture/parts.md)
