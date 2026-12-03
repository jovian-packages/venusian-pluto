<?php

declare(strict_types=1);

use Surface\Engines\Gfx;
use Surface\NutsAndBolts\Color;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Stroke;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Contracts\Engines\EngineException;
use Jovian\Rendering\PlutoVG\Engine\PlutoVGFrame;
use Jovian\Rendering\PlutoVG\Engine\PlutoVGEngine;

it('is the engine registered as plutovg', function (): void {
    expect(engine()->name())->toBe('plutovg')
        ->and(engine()->gives())->toBe([PixelMemory::class])
        ->and(engine()->takes())->toBe([PixelMemory::class]);
});

it('makes a frame of its own at the surface size and scale, cleared, in premultiplied BGRA memory', function (): void {
    $frame = frame(2.0);
    $memory = $frame->give(PixelMemory::class);

    expect($frame->size())->toBe([100, 100])
        ->and($frame->scale())->toBe(2.0)
        ->and($frame->gives())->toBe([PixelMemory::class])
        ->and([$memory->width, $memory->height, $memory->stride])->toBe([100, 100, 400])
        ->and($memory->format->equals(FormatSpec::bgra8Premultiplied()))->toBeTrue()
        ->and(rgba($frame, 50, 50))->toBe([0, 0, 0, 0]);
});

it('draws into the same memory each time and answers with the whole frame changed', function (): void {
    $frame = frame();
    $address = $frame->give(PixelMemory::class)->address;
    $response = execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));

    expect($response->frame)->toBe($frame)
        ->and($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->changed)->toBe([[0, 0, 100, 100]])
        ->and($response->missed)->toBe([])
        ->and($frame->give(PixelMemory::class)->address)->toBe($address)
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255]);
});

it('clears the frame before drawing a request whose frame holds nothing', function (): void {
    $frame = frame();
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    $response = engine()->execute(new FrameRequest($frame, [list_of(scene(fn (Painter $p) => $p->fill(box($p, 40, 0, 50, 10), blue())))], holds: FrameHolds::NOTHING));

    expect($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, 5, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 45, 5))->toBe([0, 0, 255, 255]);
});

it('draws over what the frame holds when the request says it holds a backdrop', function (): void {
    $frame = frame();
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    $response = engine()->execute(new FrameRequest($frame, [list_of(scene(fn (Painter $p) => $p->fill(box($p, 20, 0, 30, 10), blue())))], holds: FrameHolds::BACKDROP));

    expect($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 25, 5))->toBe([0, 0, 255, 255]);
});

it('draws a request whose frame holds its last draw as one whose frame holds nothing, the whole frame changed', function (): void {
    $frame = frame();
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    $response = engine()->execute(new FrameRequest($frame, [list_of(scene(fn (Painter $p) => $p->fill(box($p, 40, 0, 50, 10), blue())))], holds: FrameHolds::LAST_DRAW));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->changed)->toBe([[0, 0, 100, 100]])
        ->and(rgba($frame, 5, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 45, 5))->toBe([0, 0, 255, 255]);
});

it('draws the lists in order, the first under the rest', function (): void {
    $frame = frame();
    engine()->execute(new FrameRequest($frame, [
        list_of(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 20, 20), red()))),
        list_of(scene(fn (Painter $p) => $p->fill(box($p, 10, 10, 30, 30), blue()))),
    ]));

    expect(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 15, 15))->toBe([0, 0, 255, 255]);
});

it('refuses a form it does not give', function (): void {
    expect(fn () => frame()->give(stdClass::class))->toThrow(EngineException::class);
});

it('refuses every use once released', function (): void {
    $frame = frame();
    $frame->release();

    expect(fn () => $frame->give(PixelMemory::class))->toThrow(EngineException::class, 'released')
        ->and(fn () => execute($frame, scene()))->toThrow(EngineException::class, 'released')
        ->and($frame->size())->toBe([100, 100]);
});

it('keeps the memory alive while a PixelMemory it gave is held, after release', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    $memory = $frame->give(PixelMemory::class);
    $frame->release();
    unset($frame);

    expect(pixelAt($memory, 5, 5))->toBe([255, 0, 0, 255]);
});

it('refuses a frame that is not its own class, before drawing anything', function (): void {
    $foreign = new class implements Frame
    {
        public function size(): array
        {
            return [100, 100];
        }

        public function scale(): float
        {
            return 1.0;
        }

        public function gives(): array
        {
            return [];
        }

        public function give(string $form): object
        {
            throw EngineException::formNotGiven($form, []);
        }

        public function release(): void {}
    };

    expect(fn () => engine()->execute(new FrameRequest($foreign, [])))->toThrow(EngineException::class, $foreign::class);
});

it('draws a frame of its own class made by another instance of the engine', function (): void {
    $frame = (new PlutoVGEngine())->frame(new OffscreenSurface(100, 100));
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));

    expect($frame)->toBeInstanceOf(PlutoVGFrame::class)
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255]);
});

it('draws straight into the memory a surface lends, at its size and the surface scale', function (): void {
    $lent = lentMemory(100, 100);
    $frame = engine()->frame(lending(100, 100, 2.0, $lent));
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));

    expect($frame->size())->toBe([100, 100])
        ->and($frame->scale())->toBe(2.0)
        ->and($frame->give(PixelMemory::class))->toBe($lent)
        ->and(pixelAt($lent, 15, 15))->toBe([255, 0, 0, 255])
        ->and(pixelAt($lent, 25, 25))->toBe([0, 0, 0, 0]);
});

it('takes lent memory whose rows are longer than the width', function (): void {
    $wide = lentMemory(160, 100);
    $lent = new PixelMemory($wide->address, 100, 100, $wide->stride, FormatSpec::bgra8Premultiplied(), $wide);
    $frame = engine()->frame(lending(100, 100, 1.0, $lent));
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 90, 100, 100), red())));

    expect($frame->give(PixelMemory::class)->stride)->toBe(640)
        ->and(pixelAt($wide, 95, 95))->toBe([255, 0, 0, 255])
        ->and(pixelAt($wide, 120, 95))->toBe([0, 0, 0, 0]);
});

it('refuses lent memory of another size, naming both', function (): void {
    expect(fn () => engine()->frame(lending(100, 100, 1.0, lentMemory(80, 100))))
        ->toThrow(EngineException::class, 'The surface is 100x100 and lends memory of 80x100.');
});

it('refuses lent memory whose rows PlutoVG cannot address', function (int $stride, int $offset): void {
    $owner = lentMemory(100, 100);
    $lent = new PixelMemory($owner->address + $offset, 50, 50, $stride, FormatSpec::bgra8Premultiplied(), $owner);

    expect(fn () => engine()->frame(lending(50, 50, 1.0, $lent)))->toThrow(EngineException::class, "a stride of {$stride}");
})->with([
    'shorter than a row' => [196, 0],
    'not whole pixels' => [202, 0],
    'not 4-byte aligned' => [200, 2],
]);

it('refuses lent memory in a format PlutoVG cannot draw into, naming both formats', function (string $name, string $words): void {
    $owner = lentMemory(100, 100);
    $lent = new PixelMemory($owner->address, 100, 100, $owner->stride, FormatSpec::named($name), $owner);

    expect(fn () => engine()->frame(lending(100, 100, 1.0, $lent)))
        ->toThrow(EngineException::class, "PlutoVG draws into 32-bit rows, BGRA, premultiplied alpha memory; the surface lends {$words}.");
})->with([
    ['rgba-premultiplied', '32-bit rows, RGBA, premultiplied alpha'],
    ['bgra-straight', '32-bit rows, BGRA, straight alpha'],
    ['rgba-straight', '32-bit rows, RGBA, straight alpha'],
]);

it('makes its own frames in the format makes() names', function (): void {
    $memory = frame()->give(PixelMemory::class);

    expect(engine()->makes())->toEqual([FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Straight()])
        ->and($memory->format->equals(engine()->makes()[0]))->toBeTrue();
});

it('draws into lent memory in each format draws() names, at the lent address', function (): void {
    expect(engine()->draws())->toEqual([FormatSpec::bgra8Premultiplied()]);

    foreach (engine()->draws() as $format) {
        $owner = lentMemory(100, 100);
        $lent = new PixelMemory($owner->address, 100, 100, $owner->stride, $format, $owner);
        $frame = engine()->frame(lending(100, 100, 1.0, $lent));
        execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 10, 10, 30, 30), red())));

        expect($frame->give(PixelMemory::class)->address)->toBe($owner->address)
            ->and(pixelAt($owner, 20, 20))->toBe([255, 0, 0, 255])
            ->and(pixelAt($owner, 60, 60))->toBe([0, 0, 0, 0]);
    }
});

it('makes a frame of its own in the first format wanted on a surface that lends only a form it does not take', function (): void {
    $surface = lending(10, 12, 1.0, new stdClass(), [stdClass::class], [FormatSpec::rgba8Straight(), FormatSpec::bgra8Premultiplied()]);
    $frame = engine()->frame($surface);
    $memory = $frame->give(PixelMemory::class);

    expect($frame->size())->toBe([10, 12])
        ->and($memory->format)->toEqual(FormatSpec::rgba8Straight())
        ->and($memory->stride)->toBe(40);
});

it('refuses a size PlutoVG cannot make', function (int $width): void {
    expect(fn () => engine()->frame(new OffscreenSurface($width, 10)))->toThrow(EngineException::class, "a {$width}x10 frame");
})->with([0, 32768]);

it('draws the next request as a new frame would after a throw part way through a walk', function (float $scale, Closure $nest, array $red, array $clear): void {
    $dashed = recorder()->record(fn (Painter $p) => $p->stroke($p->path()->moveTo(0, 0)->lineTo(1.0e9, 0), red(), new Stroke(1.0, dashes: [0.001, 0.001])));
    $frame = frame($scale);

    expect(fn () => execute($frame, recorder()->group()->add($nest($dashed))))->toThrow(ValueError::class);

    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));

    expect(rgba($frame, ...$red))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, ...$clear))->toBe([0, 0, 0, 0]);
})->with([
    'inside one group, at scale 2' => [2.0, fn ($picture) => recorder()->group()->add($picture), [15, 15], [30, 30]],
    'inside a group under a translated group' => [1.0, fn ($picture) => recorder()->group()->add(recorder()->group()->add($picture))->setTransform(Affine::translation(50, 50)), [5, 5], [55, 55]],
]);

it('draws through the kernel a request that accepts PixelMemory', function (): void {
    $frame = frame();
    $response = Gfx::pipeline('plutovg')->draw(new FrameRequest($frame, [list_of(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())))], [PixelMemory::class]));

    expect($response->outcome)->toBe(FrameOutcome::DRAWN)
        ->and($response->frame)->toBe($frame)
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 50, 50))->toBe([0, 0, 0, 0]);
});

it('lets a drawn frame go when it is dropped without release', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    $gone = WeakReference::create($frame);
    unset($frame);

    expect($gone->get())->toBeNull();
});

it('makes a frame of its own in the format the surface asks for, when it makes that format', function (): void {
    $frame = engine()->frame(new OffscreenSurface(10, 10, 1.0, [FormatSpec::bgra8Premultiplied()]));

    expect($frame->give(PixelMemory::class)->format->equals(FormatSpec::bgra8Premultiplied()))->toBeTrue();
});

it('makes a frame of its own in the first format it makes when the surface asks only for one it does not make', function (): void {
    $frame = engine()->frame(new OffscreenSurface(10, 10, 1.0, [FormatSpec::rgba8Premultiplied()]));

    expect($frame->give(PixelMemory::class)->format->equals(engine()->makes()[0]))->toBeTrue();
});

it('makes a frame of its own in the first format it makes when the surface asks for none', function (): void {
    $frame = engine()->frame(new OffscreenSurface(10, 10, 1.0, []));

    expect($frame->give(PixelMemory::class)->format->equals(engine()->makes()[0]))->toBeTrue();
});

/** A 100 x 100 frame of its own on a surface that asks for straight R, G, B, A. */
function straightFrame(): Frame
{
    return engine()->frame(new OffscreenSurface(100, 100, 1.0, [FormatSpec::rgba8Straight()]));
}

it('makes a frame of its own in straight RGBA when the surface asks for it, rows of width * 4 bytes', function (): void {
    $memory = straightFrame()->give(PixelMemory::class);

    expect($memory->format->equals(FormatSpec::rgba8Straight()))->toBeTrue()
        ->and($memory->stride)->toBe(400)
        ->and(bytesAt($memory, 50, 50))->toBe([0, 0, 0, 0]);
});

it('gives straight R, G, B, A bytes for opaque, translucent and transparent pixels', function (): void {
    $frame = straightFrame();
    execute($frame, scene(
        fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red()),
        fn (Painter $p) => $p->fill(box($p, 20, 0, 30, 10), new Color(1.0, 0.0, 0.0, 0.5)),
    ));
    $memory = $frame->give(PixelMemory::class);

    expect(bytesAt($memory, 5, 5))->toBe([255, 0, 0, 255])
        ->and(bytesAt($memory, 25, 5))->toBe([255, 0, 0, 128])
        ->and(bytesAt($memory, 50, 50))->toBe([0, 0, 0, 0]);
});

it('converts again after a request whose frame holds its last draw', function (): void {
    $frame = straightFrame();
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    engine()->execute(new FrameRequest($frame, [list_of(scene(fn (Painter $p) => $p->fill(box($p, 40, 0, 50, 10), blue())))], holds: FrameHolds::LAST_DRAW));
    $memory = $frame->give(PixelMemory::class);

    expect(bytesAt($memory, 5, 5))->toBe([0, 0, 0, 0])
        ->and(bytesAt($memory, 45, 5))->toBe([0, 0, 255, 255]);
});

it('converts the backdrop drawn over on the premultiplied frame', function (): void {
    $frame = straightFrame();
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    engine()->execute(new FrameRequest($frame, [list_of(scene(fn (Painter $p) => $p->fill(box($p, 5, 0, 15, 10), new Color(0.0, 0.0, 1.0, 0.5))))], holds: FrameHolds::BACKDROP));
    $memory = $frame->give(PixelMemory::class);

    expect(bytesAt($memory, 2, 5))->toBe([255, 0, 0, 255])
        ->and(bytesAt($memory, 7, 5))->toBe([127, 0, 128, 255])
        ->and(bytesAt($memory, 12, 5))->toBe([0, 0, 255, 128]);
});

it('keeps the straight buffer alive while its PixelMemory is held, after release', function (): void {
    $frame = straightFrame();
    execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())));
    $memory = $frame->give(PixelMemory::class);
    $frame->release();
    unset($frame);

    expect(bytesAt($memory, 5, 5))->toBe([255, 0, 0, 255])
        ->and($memory->owner)->toBeInstanceOf(plutovg_buffer::class);
});
