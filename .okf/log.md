# Log

## 2026-12-05

* Stage 5 typography: `PlutoVGEngine` implements `GlyphEngine` (`RUNS` and `MASKS` true) and `PlutoVGCompiler` implements `GlyphReader`. Outline runs compile once via `plutovg_path_append_segments()` for non-zero and even-odd fill rules; outline-less runs draw via `MaskDepth::FOUR_BYTES` + `PLUTOVG_OPERATOR_DST_IN` on a scratch surface, respecting clips, transforms, gradients and whole-pixel upright snapping; hard-stop gradients on glyph runs are left out and reported as `GRADIENT_HARD_STOPS`. 100 passed on PHP 8.4 ZTS; breaking `DST_IN` fails `GlyphsTest`. [engine](architecture/engine.md)

## 2026-12-03

* `frame()` draws into lent memory when the surface lends `PixelMemory`, and otherwise makes a frame of its own from `formats()`, a surface that lends only other forms included; it no longer refuses one. The refusals of lent memory stay. FrameTest 38 passed on PHP 8.4 ZTS with topside 93f3ab1; taking every lending surface's memory fails the new test. [engine](architecture/engine.md)

## 2026-12-02

* A frame of its own in straight RGBA: `makes()` names `FormatSpec::rgba8Straight()` after premultiplied BGRA. Such a frame keeps a `plutovg_buffer` beside the surface, with the surface's stride, filled by `plutovg_convert_argb_to_rgba()` after each draw, and gives it as a `PixelMemory` owned by the buffer. `validateInstallation()` also checks `plutovg_buffer_create()` (ext-plutovg 66bd99a). The suite's pixel reader reads the format the memory states, and `bytesAt()` gives a pixel's bytes in memory order. 92 passed on PHP 8.4.27 NTS and ZTS with topside 42c36fe; skipping the conversion fails 4. [engine](architecture/engine.md)

## 2026-12-01

* `frame()` on a surface that lends nothing makes its frame in the first of the surface's `formats()` that `makes()` names, else the first of `makes()`, by one private `made()` compared with `equals()`; the frame's `PixelMemory` carries it; PlutoVG takes no format (`plutovg_surface_create` has no format argument), so only the `PixelMemory` carries it. On lent memory `formats()` is not read: the suite's lending surface throws if it is. 87 passed on PHP 8.4.27 NTS and ZTS with topside d688641. [engine](architecture/engine.md)
* The 64-stop test holds every stop: the first 63 red and the 64th blue, a pixel past the gradient's end shows the last stop, so any cap below 64 reads red there; a pixel inside the ramp reads red. 84 passed on PHP 8.4.27 NTS and ZTS with topside 527d943.
* `supports(GRADIENT_UNLIMITED_STOPS)` answers true: PlutoVG allocates a gradient's stops by the count it is given and builds its color table from every one; the evidence is on the [engine](architecture/engine.md) page. A test draws a gradient of 64 stops and reads a color that comes from a stop far past the first; 84 passed on PHP 8.4.27 NTS and ZTS with topside 527d943.
* A format is a `FormatSpec`: the frame's memory is `FormatSpec::bgra8Premultiplied()`, lent memory is judged with `equals()` and refused naming both with `describe()`, and `draws()` and `makes()` both answer `FormatSpec::bgra8Premultiplied()`, with a test of each that draws. 83 tests. [engine](architecture/engine.md)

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
