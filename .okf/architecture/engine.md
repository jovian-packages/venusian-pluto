---
type: Module
title: Engine
description: The plutovg engine - what it makes of a request, what it keeps, the frames it makes on a surface, what PlutoVG lacks with the evidence, and what drawing measured.
resource: src/Engine/
tags: [plutovg, engines]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-03T06:46:18Z }
sources:
  - id: engine
    resource: src/Engine/
    title: PlutoVGEngine, PlutoVGFrame, PlutoVGWalker, PlutoVGCompiler, PlutoVGPicture, Step
  - id: header
    resource: ../../../php-io-extensions/plutovg/lib/plutovg/include/plutovg.h
    title: plutovg.h, PlutoVG 1.3.3's API and its documentation
  - id: source
    resource: ../../../php-io-extensions/plutovg/lib/plutovg/source/
    title: The PlutoVG 1.3.3 that ext-plutovg builds
---

# Pieces

| Class | What it is |
|---|---|
| `PlutoVGEngine` | extends topside's `RenderingEngineAdapter` and implements `GlyphEngine`; registered as `plutovg` on topside's `EngineManager`, and `name()` answers that; checks for `plutovg_path_append_segments()` and `plutovg_buffer_create()` when it is made; gives and takes `PixelMemory`; makes frames on a surface and keeps none of them, so a frame lives as long as whoever holds it; executes requests, keeps each compiled picture; a missed capability goes to the adapter's `missed()`, which sends `CapabilityMissing` once for each[^engine] |
| `PlutoVGFrame` | one PlutoVG surface, drawn by a new canvas each request, of PlutoVG's own memory or of lent memory; gives `PixelMemory` (`FormatSpec::bgra8Premultiplied()`) at one address for its life |
| `PlutoVGWalker` | topside's `SceneReader`: groups, and the steps of each picture, including glyph masks |
| `PlutoVGCompiler` | topside's `PictureReader` and `GlyphReader`: one picture into `PlutoVGPicture` |
| `PlutoVGPicture`, `Step` | a picture's steps and the capabilities it missed |

# A frame

`frame(DrawingSurface)` takes the surface's size and scale. A surface that lends no `PixelMemory`, whether it lends nothing or only other forms, gets a surface PlutoVG allocates (`plutovg_surface_create`), cleared. A frame of its own is in the first of the surface's `formats()` that `makes()` names, else in the first of `makes()`, so no surface is refused for a format; on lent memory `formats()` is not read. A frame of its own in `FormatSpec::rgba8Straight()` keeps beside the surface a buffer ext-plutovg allocates (`plutovg_buffer_create`, the surface's stride times its height; the stride is width × 4, plutovg-surface.c:24), and after each draw, a throw included, PlutoVG's converter fills it from the surface (`plutovg_convert_argb_to_rgba`, one stride for both sides, plutovg-surface.c:240): it unpremultiplies and writes R, G, B, A. The frame gives that buffer as a `PixelMemory` whose owner is the buffer object, so after `release()` nothing of it hangs on the frame; it is unwritten from the end of one draw to the next. A surface that lends `PixelMemory` gets a PlutoVG surface over that memory at its stride (`plutovg_surface_create_for_address`, with the `PixelMemory` as the owner its handle keeps), and the frame gives that same `PixelMemory`. It is refused in `frame()`, before PlutoVG is handed it, when it is of another size than the surface (both sizes are named), in a format not equal to `FormatSpec::bgra8Premultiplied()`, naming both with `describe()` (PlutoVG draws premultiplied native-endian ARGB32 only, plutovg.h:1135, which is B, G, R, A bytes on a little-endian host), or in rows PlutoVG cannot address: PlutoVG casts each row start to `uint32_t *` (plutovg-blend.c:658, 689, 720, 783) and stores a stride unchecked (plutovg-surface.c:37-46), so a stride shorter than the width, not whole pixels, or an address not 4-byte aligned is refused, naming the stride.

`execute(FrameRequest)` first refuses a frame that is not a `PlutoVGFrame`, naming its class; a frame of another plutovg engine is drawn. It clears the frame to transparent black (`plutovg_surface_clear`) unless the request's `$holds` is `BACKDROP`, in which case it draws over what the frame holds; `LAST_DRAW` is drawn as `NOTHING`, since the driver keeps nothing between requests, and the whole frame is answered changed. It then makes a new canvas on the surface (`plutovg_canvas_create`), puts the scale under the whole request (`plutovg_canvas_scale`) and walks the lists in order. A canvas is never kept from one request to the next, so a request a throw ended part way leaves no scale, transform or clip under the next. The driver never reads the request's `$formats`. `draws()` answers `FormatSpec::bgra8Premultiplied()`; `makes()` answers it and then `FormatSpec::rgba8Straight()`. The response is the frame, `DRAWN`, the whole frame as changed, and what was missed. A released frame refuses. `release()` drops the surface; a `PixelMemory` already given, or the lender, still holds the memory.

# What is kept

A picture never changes once recorded. The first time one is met, `PlutoVGCompiler` replays it into steps, and the engine keeps them in a `WeakMap` for as long as the picture lives: a `plutovg_path` for each outline, filled from `Outline::memory()` in one `plutovg_path_append_segments()` call; a `plutovg_paint` for each paint (`plutovg_paint_create_rgba`, `_linear_gradient`, `_radial_gradient`, in the shape's own units); a `plutovg_matrix` for each transform. Each step the walker runs is one canvas call or a short run of them: fill rule, paint and `plutovg_canvas_fill_path`; paint, width, cap, join, miter limit, dashes and `plutovg_canvas_stroke_path`; `plutovg_canvas_save`, `_restore`, `_transform`; and the non-zero rule then `plutovg_canvas_clip_path`. A picture that transforms or clips outside any save is wrapped in a save and restore, so neither outlives it. A group saves, transforms (`plutovg_canvas_transform` applies a matrix to what is drawn first), clips by the non-zero rule, and restores on leaving.

PlutoVG keeps path numbers as 32-bit floats (`plutovg_point_t`); a recorded path's numbers are 64-bit. ext-plutovg's helper narrows each as PlutoVG's own path calls do, so a path is the one `plutovg_path_move_to`, `_line_to`, `_quad_to`, `_cubic_to` and `_close` would build.

# Capabilities

| Capability | Case | Evidence |
|---|---|---|
| `QUADRATIC_SEGMENTS` | has the call | `plutovg_path_quad_to` (plutovg.h:462), stored as the exact cubic (plutovg-path.c:104-113)[^header][^source] |
| `CLIP_TO_PATH` | has the call | `plutovg_canvas_clip_path` (plutovg.h:2442): rasterized into the state's clip spans (plutovg-canvas.c:605-615) and intersected with every fill and stroke before blending (plutovg-canvas.c:585-599); kept by save and restore |
| `GRADIENT_SPREAD` | has the call | `PLUTOVG_SPREAD_METHOD_PAD`, `_REFLECT`, `_REPEAT` (plutovg.h:1327-1333), read by `gradient_clamp` (plutovg-blend.c:166-175) |
| `STROKE_DASHES` | has the call | `plutovg_canvas_set_dash` (plutovg.h:1906) stores the dashes (plutovg-canvas.c:346-366); the stroke reads them: `ft_outline_convert_stroke` strokes `plutovg_path_clone_dashed` of the path when there are dashes (plutovg-rasterize.c:290-297, 341) |
| `STROKE_MITER_LIMIT` | has the call | `plutovg_canvas_set_miter_limit` (plutovg.h:1884), handed to the stroker (plutovg-rasterize.c:309, 340) and used in miter joins (plutovg-ft-stroker.c:678-681, 876, 915, 960) |
| `GROUP_OPACITY` | lacks it | no layer or group call in plutovg.h; `plutovg_canvas_set_opacity` (plutovg.h:1797-1804) is state applied to each draw (plutovg-blend.c:1006, 1032-1068, 1101); the documentation gives no way to draw a group as a whole. A texture's opacity is not used in its place. |
| `GRADIENT_HARD_STOPS` | lacks it | two stops at one offset draw a ramp, not a hard edge: the color-table loop passes over the pair without taking the later color as its start, so the next span blends from the earlier one (plutovg-blend.c:1049-1063); the documentation gives no other way. The check is PlutoVG's own: neighbor offsets compared with == on the 32-bit floats PlutoVG holds (plutovg-blend.c:1051), so -0.0 and 0.0 are one offset. Each offset is narrowed in PHP by the same cast ext-plutovg makes, because neither PlutoVG nor ext-plutovg has a call that answers a stop's offset as it was stored; PlutoVG's clamp and max (plutovg-paint.c:422-430) change none of topside's offsets, which lie in 0..1 and never fall. No stop is moved in PHP to imitate the edge. |
| `GRADIENT_UNLIMITED_STOPS` | has it | `plutovg_gradient_create` allocates the stops by the count it is given (plutovg-paint.c:413-423), and `plutovg_blend_gradient` walks every one into its color table (plutovg-blend.c:1027-1070). The table holds 1024 colors (`COLOR_TABLE_SIZE`, plutovg-blend.c:7): a table of colors, not a limit on stops. |

Left out: a group with an opacity below 1, with all that is inside it; a fill, stroke or glyph run painted with a gradient that has two stops at one offset, found when its picture is compiled, so once for a picture. What is inside a part left out is not read, so `execute()` does not name capabilities only that part used.

# Glyphs

`PlutoVGEngine` implements `GlyphEngine` (`RUNS` and `MASKS` true) and `PlutoVGCompiler` implements `GlyphReader`. Outline runs compile once to `plutovg_path` via `plutovg_path_append_segments()` per fill rule (`NON_ZERO` and `EVEN_ODD`). Runs without outlines (bitmap faces) draw via `Step::GLYPH_MASK` using `MaskDepth::FOUR_BYTES` wrapped with `plutovg_surface_create_for_address()` and composited onto a scratch surface with `PLUTOVG_OPERATOR_DST_IN`, then painted into the frame canvas (preserving clip and transform, snapping upright translations to whole device pixels).

# Measured

Measured on commit 0889955, with topside 9600653. PHP 8.4.27 ZTS with `pcov.enabled=0`, macOS arm64, a 1024 × 768 frame, one 8 × 6 fill of five segments in each picture, best of seven. A redraw has one picture of the list changed.

| Fills | First draw | Redraw |
|---|---|---|
| 500 | 1.07 ms | 0.42 ms |
| 10,000 | 26.02 ms | 8.10 ms |

[^engine]: src/Engine
[^header]: plutovg.h
[^source]: The bundled PlutoVG
