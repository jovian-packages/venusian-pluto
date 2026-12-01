<?php

declare(strict_types=1);

use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\Stroke;
use Surface\Contracts\Graphics\Painter;
use Surface\NutsAndBolts\LinearGradient;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GradientSpread;
use Surface\Contracts\Engines\Mail\CapabilityMissing;

/** Every CapabilityMissing the engine sends from now on. */
function sent(): ArrayObject
{
    $mail = new ArrayObject();
    app('signals')->listen('engine.capability.missing.plutovg', function (CapabilityMissing $missing) use ($mail): void {
        $mail->append([$missing->engine, $missing->capability]);
    });

    return $mail;
}

it('answers for each capability as PlutoVG has it', function (): void {
    expect(array_combine(array_column(Capability::cases(), 'value'), array_map(engine()->supports(...), Capability::cases())))->toBe([
        'quadratic-segments' => true,
        'clip-to-path' => true,
        'group-opacity' => false,
        'gradient-spread' => true,
        'stroke-dashes' => true,
        'stroke-miter-limit' => true,
        'gradient-hard-stops' => false,
        'gradient-unlimited-stops' => true,
    ]);
});

it('draws each capability it has and says nothing', function (Closure $draw, int $x, int $y): void {
    $mail = sent();
    $frame = frame();
    $response = execute($frame, scene($draw));

    expect($response->missed)->toBe([])
        ->and($mail->count())->toBe(0)
        ->and(rgba($frame, $x, $y))->toBe([255, 0, 0, 255]);
})->with([
    'a quadratic segment' => [fn (Painter $p) => $p->fill($p->path()->moveTo(0, 0)->lineTo(40, 0)->quadTo(40, 40, 0, 40)->close(), red()), 10, 10],
    'a repeating gradient' => [fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 20, 0, [[0.0, red()], [0.5, red()], [1.0, blue()]], GradientSpread::REPEAT)), 25, 5],
    'dashes' => [fn (Painter $p) => $p->stroke($p->path()->moveTo(0, 50)->lineTo(100, 50), red(), new Stroke(4.0, dashes: [10.0, 10.0])), 5, 50],
    'a miter limit' => [fn (Painter $p) => $p->stroke($p->path()->moveTo(20, 50)->lineTo(50, 50)->lineTo(50, 80), red(), new Stroke(10.0, miterLimit: 10.0)), 53, 46],
]);

it('leaves out a group with an opacity below 1, with all that is inside it, and draws the rest', function (): void {
    $square = fn (float $x) => recorder()->record(fn (Painter $p) => $p->fill(box($p, $x, 0, $x + 10, 10), red()));
    $faded = recorder()->group()->add($square(20))->add(recorder()->group()->add($square(40)))->setOpacity(0.5);
    $root = recorder()->group()->add($square(0))->add($faded)->add($square(60));
    $frame = frame();
    $response = execute($frame, $root);

    expect($response->missed)->toBe([Capability::GROUP_OPACITY])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 25, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 45, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 65, 5))->toBe([255, 0, 0, 255]);
});

it('draws a group whose opacity is 1', function (): void {
    $group = recorder()->group()->add(recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, 0, 10, 10), red())))->setOpacity(1.0);
    $frame = frame();

    expect(execute($frame, recorder()->group()->add($group))->missed)->toBe([])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255]);
});

it('sends CapabilityMissing once for each capability, naming the engine', function (): void {
    $mail = sent();
    $faded = fn () => recorder()->group()->add(recorder()->group()->setOpacity(0.5));
    $frame = frame();
    execute($frame, $faded());
    execute($frame, $faded());

    expect($mail->getArrayCopy())->toBe([['plutovg', Capability::GROUP_OPACITY]]);
});

it('draws only inside a clip, until its restore', function (): void {
    $frame = drawn(scene(fn (Painter $p) => $p
        ->save()
        ->clip(box($p, 0, 0, 50, 100))
        ->fill(box($p, 0, 0, 100, 10), red())
        ->restore()
        ->fill(box($p, 0, 20, 100, 30), blue())));

    expect(rgba($frame, 25, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 75, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 75, 25))->toBe([0, 0, 255, 255]);
});

it('ends a clip made outside any save with its picture', function (): void {
    $frame = drawn(scene(
        fn (Painter $p) => $p->clip(box($p, 0, 0, 50, 100))->fill(box($p, 0, 0, 100, 10), red()),
        fn (Painter $p) => $p->fill(box($p, 0, 20, 100, 30), blue()),
    ));

    expect(rgba($frame, 75, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 75, 25))->toBe([0, 0, 255, 255]);
});

it('cuts a clip by the non-zero rule whatever rule the fill before it used', function (FillRule $before): void {
    $frame = drawn(scene(fn (Painter $p) => $p
        ->fill(box($p, 0, 0, 2, 2), blue(), $before)
        ->clip(box($p, 30, 30, 70, 70, box($p, 10, 10, 90, 90)))
        ->fill(box($p, 0, 0, 100, 100), red())));

    expect(rgba($frame, 50, 50))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 20, 20))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 5, 95))->toBe([0, 0, 0, 0]);
})->with([
    'after a non-zero fill' => [FillRule::NON_ZERO],
    'after an even-odd fill' => [FillRule::EVEN_ODD],
]);

it('clips what is inside a group to the group clip, by the non-zero rule, and not what follows it', function (): void {
    $wide = fn (float $y) => recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, $y, 100, $y + 10), red(), FillRule::EVEN_ODD));
    $clipped = recorder()->group()->add($wide(0))->setClip(box(recorder(), 30, 0, 70, 100, box(recorder(), 10, 0, 90, 100)));
    $frame = drawn(recorder()->group()->add($clipped)->add($wide(20)));

    expect(rgba($frame, 50, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 5, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 5, 25))->toBe([255, 0, 0, 255]);
});

it('leaves out a fill or stroke whose gradient has two stops at one offset, and draws the rest', function (): void {
    $hard = new LinearGradient(0, 0, 100, 0, [[0.0, red()], [0.5, red()], [0.5, blue()], [1.0, blue()]]);
    $mail = sent();
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p
        ->fill(box($p, 0, 0, 10, 10), red())
        ->fill(box($p, 0, 20, 100, 30), $hard)
        ->stroke($p->path()->moveTo(0, 50)->lineTo(100, 50), $hard, new Stroke(10.0))
        ->fill(box($p, 0, 70, 10, 80), blue())));

    expect($response->missed)->toBe([Capability::GRADIENT_HARD_STOPS])
        ->and($mail->getArrayCopy())->toBe([['plutovg', Capability::GRADIENT_HARD_STOPS]])
        ->and(rgba($frame, 5, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 25, 25))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 75, 25))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 25, 50))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 5, 75))->toBe([0, 0, 255, 255]);
});

it('draws a gradient whose stops are each at an offset of their own', function (): void {
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, [[0.0, red()], [0.4, red()], [0.6, blue()], [1.0, blue()]]))));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 20, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 80, 5))->toBe([0, 0, 255, 255]);
});

it('takes two offsets that are one 32-bit float as one offset', function (): void {
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p
        ->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, [[0.0, red()], [0.5, red()], [0.500000001, blue()], [1.0, blue()]]))));

    expect($response->missed)->toBe([Capability::GRADIENT_HARD_STOPS])
        ->and(rgba($frame, 25, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 75, 5))->toBe([0, 0, 0, 0]);
});

it('draws two offsets that are close but stay two 32-bit floats', function (): void {
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p
        ->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, [[0.0, red()], [0.5, red()], [0.5000001, blue()], [1.0, blue()]]))));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 25, 5))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 75, 5))->toBe([0, 0, 255, 255]);
});

it('compares two offsets by their 32-bit bytes, not as numbers those bytes may spell', function (): void {
    // as 32-bit floats in machine order, the bytes of these two read "01.0" and "1.00"
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p
        ->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, [[0.0, red()], [6.337073088502621E-10, red()], [6.409406894114511E-10, blue()], [1.0, blue()]]))));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 50, 5))->toBe([0, 0, 255, 255]);
});

it('takes offsets PlutoVG compares as equal as one offset', function (array $stops): void {
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, $stops))));

    expect($response->missed)->toBe([Capability::GRADIENT_HARD_STOPS])
        ->and(rgba($frame, 25, 5))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 75, 5))->toBe([0, 0, 0, 0]);
})->with([
    'minus zero and zero' => [[[-0.0, red()], [0.0, blue()], [1.0, blue()]]],
    'an offset that narrows to 0' => [[[0, red()], [1.0e-46, blue()], [1.0, blue()]]],
    'an offset that narrows to 1' => [[[0.0, red()], [0.99999999, red()], [1, blue()]]],
]);

it('draws two offsets that are distinct 32-bit denormals, as PlutoVG compares them', function (): void {
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p
        ->fill(box($p, 0, 0, 100, 10), new LinearGradient(0, 0, 100, 0, [[0.0, red()], [1.0e-40, red()], [2.0e-40, blue()], [1.0, blue()]]))));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 75, 5))->toBe([0, 0, 255, 255]);
});

it('clips a group under its own transform', function (): void {
    $clipped = recorder()->group()
        ->add(recorder()->record(fn (Painter $p) => $p->fill(box($p, 0, 0, 100, 100), red())))
        ->setTransform(Affine::translation(50, 0))
        ->setClip(box(recorder(), 0, 0, 20, 20));
    $frame = drawn(recorder()->group()->add($clipped));

    expect(rgba($frame, 60, 10))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 10, 10))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 80, 10))->toBe([0, 0, 0, 0]);
});
