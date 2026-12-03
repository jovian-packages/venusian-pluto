# jovian/venusian-pluto

[PlutoVG](https://github.com/sammycage/plutovg) for Venusian Topside, through [ext-plutovg](https://github.com/php-io-extensions/plutovg): the `plutovg` drawing engine. It reads a draw list and draws it on the CPU, with PlutoVG's own calls, into memory PlutoVG allocates or memory a surface lends it.

## Requirements

- Linux or macOS, PHP 8.4+.
- [ext-plutovg](https://github.com/php-io-extensions/plutovg) 0.11, which builds the PlutoVG it ships with, with its `plutovg_path_append_segments()` and `plutovg_buffer_create()`.
- venusian/topside 0.11.

## Install

```bash
composer require jovian/venusian-pluto
```

The provider registers `plutovg` on topside's engine manager. Name it in config to make it the default:

```php
// config/engines.php
return ['default' => 'plutovg'];
```

PlutoVG has no setting of its own to give, so the package has no config file.

## Usage

```php
use Surface\NutsAndBolts\Color;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Graphics\Painter;

$recorder = app('graphics.recorders')->driver();
$root = $recorder->group()->add($recorder->record(
    fn (Painter $painter) => $painter->fill(
        $painter->path()->moveTo(10, 10)->lineTo(90, 10)->lineTo(50, 90)->close(),
        new Color(1.0, 0.0, 0.0),
    ),
));

$engine = app('engines')->driver('plutovg');
$frame = $engine->frame(new OffscreenSurface(100, 100));
$response = $engine->execute(new FrameRequest($frame, [$recorder->list($root)]));
$response->missed;                               // [] when all of it was drawn
$memory = $frame->give(PixelMemory::class);      // address, width, height, stride, FormatSpec::bgra8Premultiplied()
```

## Behavior

- **Frames.** One PlutoVG surface a frame: rows of pixels in `FormatSpec::bgra8Premultiplied()` at one address for the frame's life. On a surface that lends no `PixelMemory` (nothing, or only forms the engine does not take), PlutoVG allocates the memory at the surface's size, each side 1 to 32767. A frame of its own is in the first of the surface's `formats()` that `makes()` names, else in the first of `makes()`, so no surface is refused for a format; on lent memory `formats()` is not read. On one that lends `PixelMemory` in `FormatSpec::bgra8Premultiplied()` at the surface's size, PlutoVG draws into that memory at its stride (`plutovg_surface_create_for_address()`), and the frame gives that same `PixelMemory` back. Memory of another size, in another format (the refusal names both, with `describe()`), or with rows PlutoVG cannot address (a stride shorter than a row, not whole pixels, or an address not 4-byte aligned) is refused when the frame is made. A frame of its own in `FormatSpec::rgba8Straight()` keeps a second buffer beside the premultiplied surface, allocated by ext-plutovg (`plutovg_buffer_create()`) with the surface's stride, width × 4, and filled by PlutoVG's converter (`plutovg_convert_argb_to_rgba()`) after each draw; that buffer is the `PixelMemory` the frame gives, its owner the buffer object, so it is valid and unwritten from the end of one draw to the next, and outlives `release()` while the `PixelMemory` is held. A frame's width and height are pixels; the surface's scale is how many pixels one drawing unit covers and applies to the whole request. A frame gives `PixelMemory`; no pixel is ever a PHP value.
- **Requests.** `execute()` draws a request's lists in order with a new PlutoVG canvas on the frame, over what the frame holds when the request says it holds a backdrop (`FrameHolds::BACKDROP`) and on a cleared frame otherwise; it keeps nothing between requests, so a request whose frame holds its last draw (`LAST_DRAW`) is drawn as one whose frame holds nothing. It answers with the frame, the whole of it changed, and what was missed. It never reads the request's `$formats`: the memory is in the format PlutoVG draws, and converting it is a middleware's work. `draws()` answers `FormatSpec::bgra8Premultiplied()`; `makes()` answers it and then `FormatSpec::rgba8Straight()`. It draws only into a frame of its own class, and refuses any other before PlutoVG is touched.
- **Drawing.** Paths, quadratic and cubic segments, fill rules, solid colors, linear and radial gradients with every spread, caps, joins, miter limits, dashes, clips, save, restore and transforms are PlutoVG's own. A clip, in a picture or a group's, is the inside of its path by the non-zero rule. PlutoVG keeps its path numbers as 32-bit floats; a recorded path's 64-bit numbers are narrowed as PlutoVG's own path calls narrow them. Gradient stops are interpolated by PlutoVG, and a gradient holds any number of them.
- **Redraws.** A picture never changes, so the engine reads it once and keeps the `plutovg_path`s, paints and matrices it made, for as long as the picture lives. A new picture's paths go from their own memory into `plutovg_path`s in one call each, whatever their length.
- **What PlutoVG lacks** is left out with all that is inside it, and the rest is drawn:

| Capability | Left out |
|---|---|
| `GROUP_OPACITY` | a group with an opacity below 1 |
| `GRADIENT_HARD_STOPS` | a fill or stroke whose gradient has two stops at one offset: PlutoVG 1.3.3 draws a ramp there, not a hard edge |

The response's `missed` names the capabilities it missed, `supports()` answers beforehand, and one `CapabilityMissing` mail (`engine.capability.missing.plutovg`) goes out the first time each is missed, through topside's `RenderingEngineAdapter`.

## Testing

See [.okf/runbooks/testing.md](.okf/runbooks/testing.md). The tests need ext-plutovg.

## License

MIT. See [LICENSE](LICENSE).
