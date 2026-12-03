<?php

declare(strict_types=1);

use Surface\Graphics\DrawList;
use Surface\NutsAndBolts\Color;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Engines\OffscreenSurface;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Painter;
use Surface\Contracts\Graphics\Recorder;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\NutsAndBolts\PathBuilder;
use Jovian\Rendering\PlutoVG\Engine\PlutoVGEngine;

/*
| What the tests share: the engine and the recorder as an application reaches them, and small scenes on a 100 x 100
| frame. Pixels are checked at points well inside and well outside a shape.
*/

function engine(): PlutoVGEngine
{
    return app('engines')->driver('plutovg');
}

function recorder(): Recorder
{
    return app('graphics.recorders')->driver();
}

/** A group holding one picture for each closure, in order. */
function scene(Closure ...$pictures): Group
{
    $root = recorder()->group();
    foreach ($pictures as $draw) {
        $root->add(recorder()->record($draw));
    }

    return $root;
}

function list_of(Group $root): DrawList
{
    return recorder()->list($root);
}

/** A new frame on a 100 x 100 surface that lends nothing. */
function frame(float $scale = 1.0): Frame
{
    return engine()->frame(new OffscreenSurface(100, 100, $scale));
}

function execute(Frame $frame, Group ...$roots): FrameResponse
{
    return engine()->execute(new FrameRequest($frame, array_map(list_of(...), $roots)));
}

/** A new 100 x 100 frame with $root drawn into it. */
function drawn(Group $root, float $scale = 1.0): Frame
{
    $frame = frame($scale);
    execute($frame, $root);

    return $frame;
}

/** The closed rectangle from ($x0, $y0) to ($x1, $y1), as a new path or added to $into. */
function box(Painter|Recorder $from, float $x0, float $y0, float $x1, float $y1, ?PathBuilder $into = null): PathBuilder
{
    return ($into ?? $from->path())->moveTo($x0, $y0)->lineTo($x1, $y0)->lineTo($x1, $y1)->lineTo($x0, $y1)->close();
}

/** @return array{int, int, int, int} the pixel at ($x, $y) as red, green, blue, alpha */
function rgba(Frame $frame, int $x, int $y): array
{
    return pixelAt($frame->give(PixelMemory::class), $x, $y);
}

/**
 * One pixel of the memory a frame hands over, read in the format the memory states: premultiplied B, G, R, A bytes or
 * straight R, G, B, A bytes. Any other format is refused.
 *
 * @return array{int, int, int, int} red, green, blue, alpha, as the format holds them
 */
function pixelAt(PixelMemory $memory, int $x, int $y): array
{
    [$first, $second, $third, $fourth] = bytesAt($memory, $x, $y);

    return match (true) {
        $memory->format->equals(FormatSpec::bgra8Premultiplied()) => [$third, $second, $first, $fourth],
        $memory->format->equals(FormatSpec::rgba8Straight()) => [$first, $second, $third, $fourth],
        default => throw new UnexpectedValueException("The suite reads no pixel in {$memory->format->describe()}."),
    };
}

/**
 * The four bytes of one pixel as they lie in memory, read by PlutoVG: a 1 x 1 surface over that pixel's address,
 * copied out as it is.
 *
 * @return array{int, int, int, int} the bytes in memory order
 */
function bytesAt(PixelMemory $memory, int $x, int $y): array
{
    if ($x < 0 || $y < 0 || $x >= $memory->width || $y >= $memory->height) {
        throw new OutOfRangeException("The point {$x}, {$y} is outside a frame of {$memory->width} by {$memory->height}.");
    }
    $pixel = plutovg_surface_create_for_address($memory->address + $y * $memory->stride + $x * 4, 1, 1, $memory->stride, $memory);
    $bytes = plutovg_surface_get_data($pixel, true);

    return [ord($bytes[0]), ord($bytes[1]), ord($bytes[2]), ord($bytes[3])];
}

/** $width x $height premultiplied BGRA memory that PlutoVG allocates, described as a surface would lend it. */
function lentMemory(int $width, int $height): PixelMemory
{
    $owner = plutovg_surface_create($width, $height);

    return new PixelMemory(plutovg_surface_get_data($owner), $width, $height, plutovg_surface_get_stride($owner), FormatSpec::bgra8Premultiplied(), $owner);
}

/** A surface of $width x $height at $scale that lends $lent in each of $forms. */
function lending(int $width, int $height, float $scale, object $lent, array $forms = [PixelMemory::class], array $formats = []): DrawingSurface
{
    return new class($width, $height, $scale, $lent, $forms, $formats) implements DrawingSurface
    {
        public function __construct(
            private readonly int $width,
            private readonly int $height,
            private readonly float $scale,
            private readonly object $lent,
            private readonly array $forms,
            private readonly array $wanted,
        ) {}

        public function size(): array
        {
            return [$this->width, $this->height];
        }

        public function scale(): float
        {
            return $this->scale;
        }

        public function lends(): array
        {
            return $this->forms;
        }

        /** A surface that lends memory is not asked which formats a frame of the engine's own is wanted in. */
        public function formats(): array
        {
            if(in_array(PixelMemory::class, $this->forms, true))
            {
                throw new LogicException('formats() is not read on a surface that lends memory.');
            }

            return $this->wanted;
        }

        public function lend(string $form): object
        {
            in_array($form, $this->forms, true) || throw EngineException::notLent($form, $this->forms);

            return $this->lent;
        }
    };
}

function red(): Color
{
    return new Color(1.0, 0.0, 0.0);
}

function blue(): Color
{
    return new Color(0.0, 0.0, 1.0);
}
