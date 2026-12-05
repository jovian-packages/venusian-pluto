<?php

declare(strict_types=1);

use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\GlyphCapability;
use Surface\Contracts\Engines\GlyphEngine;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\NutsAndBolts\Affine;
use Surface\NutsAndBolts\LinearGradient;

it('implements GlyphEngine and supports runs and masks', function (): void {
    $engine = engine();

    expect($engine)->toBeInstanceOf(GlyphEngine::class)
        ->and($engine->supportsGlyphs(GlyphCapability::RUNS))->toBeTrue()
        ->and($engine->supportsGlyphs(GlyphCapability::MASKS))->toBeTrue();
});

it('draws TrueType box and quadratic-arch runs with solid and gradient paints', function (): void {
    $path = writeTempFont(testTrueTypeFont('PlutoTTF'), 'ttf');
    try {
        configurePhpTypography([$path]);
        $runA = typesetRun('A', 'PlutoTTF', 100.0);
        $runO = typesetRun('O', 'PlutoTTF', 100.0);
        $gradient = new LinearGradient(0.0, 0.0, 40.0, 0.0, [[0.0, red()], [0.4, red()], [0.6, blue()], [1.0, blue()]]);

        $frame = frame();
        $response = execute($frame, scene(
            fn (Painter $p) => $p->glyphs($runA, $gradient),
            fn (Painter $p) => $p->transform(Affine::translation(40.0, 0.0))->glyphs($runO, red()),
        ));

        expect($response->missed)->toBe([])
            ->and(rgba($frame, 8, 50))->toBe([255, 0, 0, 255])
            ->and(rgba($frame, 32, 50))->toBe([0, 0, 255, 255])
            ->and(rgba($frame, 70, 60))->toBe([255, 0, 0, 255])
            ->and(rgba($frame, 70, 10))->toBe([0, 0, 0, 0]);
    } finally {
        @unlink($path);
    }
});

it('draws a CFF cubic outline run cleanly', function (): void {
    $path = writeTempFont(testCffFont('PlutoCFF'), 'otf');
    try {
        configurePhpTypography([$path]);
        $run = typesetRun('B', 'PlutoCFF', 100.0);
        $frame = frame();

        expect(execute($frame, scene(fn (Painter $p) => $p->glyphs($run, blue())))->missed)->toBe([])
            ->and(rgba($frame, 30, 55))->toBe([0, 0, 255, 255])
            ->and(rgba($frame, 30, 5))->toBe([0, 0, 0, 0]);
    } finally {
        @unlink($path);
    }
});

it('honors both non-zero and even-odd outline fill rules on glyph runs', function (): void {
    $nz = nestedSquaresRun(FillRule::NON_ZERO, 100.0);
    $eo = nestedSquaresRun(FillRule::EVEN_ODD, 100.0);
    $frame = frame();
    $response = execute($frame, scene(
        fn (Painter $p) => $p->glyphs($nz, red()),
        fn (Painter $p) => $p->transform(Affine::translation(50.0, 0.0))->glyphs($eo, blue()),
    ));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 5, 30))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 20, 30))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 55, 30))->toBe([0, 0, 255, 255])
        ->and(rgba($frame, 70, 30))->toBe([0, 0, 0, 0]);
});

it('draws bitmap-face runs through masks with solid, partial coverage, gradient and clip', function (): void {
    $solid = bitmapRun(8, 8, left: 0, top: 0);
    $partial = bitmapRun(6, 6, left: 0, top: 0, coverage: 128);
    $gradient = new LinearGradient(0.0, 0.0, 8.0, 0.0, [[0.0, red()], [0.4, red()], [0.6, blue()], [1.0, blue()]]);

    $frame = frame();
    $response = execute($frame, scene(
        fn (Painter $p) => $p->transform(Affine::translation(10.0, 10.0))->glyphs($solid, red()),
        fn (Painter $p) => $p->transform(Affine::translation(30.0, 10.0))->glyphs($solid, $gradient),
        fn (Painter $p) => $p->transform(Affine::translation(50.0, 10.0))->glyphs($partial, red()),
        // Clipped to x: 70..74 -> left half of the 8x8 at x=70..78 draws, right half is clipped out.
        fn (Painter $p) => $p->save()->clip(box($p, 70.0, 0.0, 74.0, 100.0))->transform(Affine::translation(70.0, 10.0))->glyphs($solid, blue())->restore(),
    ));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 14, 14))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 18, 14))->toBe([0, 0, 0, 0])
        ->and(rgba($frame, 31, 14))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 37, 14))->toBe([0, 0, 255, 255])
        ->and(rgba($frame, 53, 13))->toBe([128, 0, 0, 128])
        ->and(rgba($frame, 72, 14))->toBe([0, 0, 255, 255])
        ->and(rgba($frame, 76, 14))->toBe([0, 0, 0, 0]);
});

it('snaps upright bitmap masks to whole device pixels under fractional translation and respects frame scale', function (): void {
    $run = bitmapRun(4, 4, left: 0, top: 0);
    $root = scene(fn (Painter $p) => $p->transform(Affine::translation(10.3, 20.7))->glyphs($run, red()));

    // Scale 1.0: floor(10.3 + 0.5) = 10, floor(20.7 + 0.5) = 21 -> crisp 4x4 at (10..13, 21..24).
    $f1 = frame(1.0);
    expect(execute($f1, $root)->missed)->toBe([])
        ->and(rgba($f1, 10, 21))->toBe([255, 0, 0, 255])
        ->and(rgba($f1, 13, 24))->toBe([255, 0, 0, 255])
        ->and(rgba($f1, 9, 21))->toBe([0, 0, 0, 0])
        ->and(rgba($f1, 14, 21))->toBe([0, 0, 0, 0]);

    // Same scene at scale 2.0: floor(20.6 + 0.5) = 21, floor(41.4 + 0.5) = 41 -> crisp 8x8 at (21..28, 41..48).
    $f2 = frame(2.0);
    expect(execute($f2, $root)->missed)->toBe([])
        ->and(rgba($f2, 21, 41))->toBe([255, 0, 0, 255])
        ->and(rgba($f2, 28, 48))->toBe([255, 0, 0, 255])
        ->and(rgba($f2, 20, 41))->toBe([0, 0, 0, 0])
        ->and(rgba($f2, 29, 41))->toBe([0, 0, 0, 0]);
});

it('transforms bitmap masks under rotation with solid and gradient paints', function (): void {
    $run = bitmapRun(8, 4, left: 0, top: 0);
    $grad = new LinearGradient(0.0, 0.0, 8.0, 0.0, [[0.0, red()], [0.4, red()], [0.6, blue()], [1.0, blue()]]);
    // 90 deg CW around origin then translated to (50, 20) -> (46..50, 20..28).
    $rotated = Affine::translation(50.0, 20.0)->multiply(Affine::rotation(M_PI / 2.0));
    $frame = frame();
    $response = execute($frame, scene(fn (Painter $p) => $p->transform($rotated)->glyphs($run, $grad)));

    expect($response->missed)->toBe([])
        ->and(rgba($frame, 48, 22))->toBe([255, 0, 0, 255])
        ->and(rgba($frame, 48, 26))->toBe([0, 0, 255, 255])
        ->and(rgba($frame, 55, 22))->toBe([0, 0, 0, 0]);
});

it('leaves out glyph runs painted with hard-stop gradients and reports GRADIENT_HARD_STOPS, while drawing empty runs cleanly', function (): void {
    $path = writeTempFont(testTrueTypeFont('HardTTF'), 'ttf');
    try {
        configurePhpTypography([$path]);
        $letter = typesetRun('A', 'HardTTF', 100.0);
        $space = typesetRun(' ', 'HardTTF', 100.0);
        $bitmap = bitmapRun(8, 8);
        $hard = new LinearGradient(0.0, 0.0, 40.0, 0.0, [[0.0, red()], [0.5, red()], [0.5, blue()], [1.0, blue()]]);

        $frame = frame();
        $response = execute($frame, scene(
            fn (Painter $p) => $p->glyphs($letter, $hard),
            fn (Painter $p) => $p->transform(Affine::translation(50.0, 10.0))->glyphs($bitmap, $hard),
            fn (Painter $p) => $p->glyphs($space, red()),
            fn (Painter $p) => $p->transform(Affine::translation(50.0, 0.0))->glyphs($letter, blue()),
        ));

        expect($response->missed)->toBe([Capability::GRADIENT_HARD_STOPS])
            ->and(rgba($frame, 20, 50))->toBe([0, 0, 0, 0])
            ->and(rgba($frame, 54, 14))->toBe([0, 0, 0, 0])
            ->and(rgba($frame, 70, 50))->toBe([0, 0, 255, 255]);
    } finally {
        @unlink($path);
    }
});
