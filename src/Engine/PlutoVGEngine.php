<?php

namespace Jovian\Rendering\PlutoVG\Engine;

use WeakMap;
use Surface\Engines\PixelMemory;
use Surface\Engines\FrameRequest;
use Surface\Engines\FrameResponse;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Engines\FrameHolds;
use Surface\Contracts\Engines\GlyphEngine;
use Surface\Contracts\Engines\FrameOutcome;
use Surface\Engines\RenderingEngineAdapter;
use Surface\Contracts\Engines\DrawingSurface;
use Surface\Contracts\Engines\EngineException;
use Surface\Contracts\Engines\GlyphCapability;

/**
 * PlutoVG as an engine: it draws on the CPU, each instruction as it reads it, into premultiplied B, G, R, A memory,
 * its own or memory a surface lends it. A frame of its own can also be given in straight R, G, B, A, converted by
 * PlutoVG after each draw.
 */
class PlutoVGEngine extends RenderingEngineAdapter implements GlyphEngine
{
    /** @var WeakMap<Picture, PlutoVGPicture> each picture compiled, for as long as the picture lives */
    public readonly WeakMap $kept;

    public function __construct()
    {
        $this->validateInstallation();
        $this->kept = new WeakMap();
    }

    public function name(): string
    {
        return 'plutovg';
    }

    /**
     * PlutoVG has no layer to draw a group into: its opacity is state applied to each draw. Where two gradient stops
     * share an offset it draws a ramp, not a hard edge: its color table passes over the pair without taking the later
     * color. Its documentation gives no other way to either.
     *
     * @see https://github.com/sammycage/plutovg/blob/v1.3.3/include/plutovg.h
     */
    public function supports(Capability $capability): bool
    {
        return match ($capability) {
            Capability::QUADRATIC_SEGMENTS, Capability::CLIP_TO_PATH, Capability::GRADIENT_SPREAD,
            Capability::STROKE_DASHES, Capability::STROKE_MITER_LIMIT, Capability::GRADIENT_UNLIMITED_STOPS => true,
            Capability::GROUP_OPACITY, Capability::GRADIENT_HARD_STOPS => false,
        };
    }

    public function supportsGlyphs(GlyphCapability $capability): bool
    {
        return match ($capability) {
            GlyphCapability::RUNS, GlyphCapability::MASKS => true,
        };
    }

    public function gives(): array
    {
        return [PixelMemory::class];
    }

    public function takes(): array
    {
        return [PixelMemory::class];
    }

    public function draws(): array
    {
        return [FormatSpec::bgra8Premultiplied()];
    }

    public function makes(): array
    {
        return [FormatSpec::bgra8Premultiplied(), FormatSpec::rgba8Straight()];
    }

    /**
     * A frame in the PixelMemory the surface lends, or, on a surface that lends no PixelMemory (nothing, or only forms
     * the engine does not take), in memory of its own at the surface's size. Lent memory is taken only as PlutoVG draws:
     * premultiplied BGRA, at the surface's size, in rows it can address.
     */
    public function frame(DrawingSurface $surface): PlutoVGFrame
    {
        [$width, $height] = $surface->size();
        if(in_array(PixelMemory::class, $surface->lends(), true))
        {
            $frame = PlutoVGFrame::lent($this, $this->lent($surface->lend(PixelMemory::class), $width, $height), $surface->scale());
        }
        else
        {
            $frame = PlutoVGFrame::own($this, $width, $height, $surface->scale(), $this->made($surface));
        }

        return $frame;
    }

    /**
     * Draws over what the frame holds under BACKDROP and clears it otherwise. PlutoVG keeps nothing between requests,
     * so LAST_DRAW is drawn as NOTHING and the whole frame is answered changed.
     */
    public function execute(FrameRequest $request): FrameResponse
    {
        $frame = $request->frame;
        if(! $frame instanceof PlutoVGFrame)
        {
            throw new EngineException("The plutovg engine draws only into its own frames; it was handed a ".$frame::class.'.');
        }

        $missed = $frame->draw($request->lists, $request->holds !== FrameHolds::BACKDROP);
        foreach($missed as $capability)
        {
            $this->missed($capability);
        }
        [$width, $height] = $frame->size();

        return new FrameResponse($frame, FrameOutcome::DRAWN, [[0, 0, $width, $height]], $missed);
    }

    protected function validateInstallation(): void
    {
        if(! function_exists('plutovg_path_append_segments') || ! function_exists('plutovg_buffer_create'))
        {
            throw new EngineException("Missing ext-plutovg with plutovg_path_append_segments() and plutovg_buffer_create(): install it using 'pie install php-io-extensions/plutovg'");
        }
    }

    /** The lent memory, refused unless PlutoVG can draw into it as it is. */
    private function lent(object $memory, int $width, int $height): PixelMemory
    {
        if(! $memory instanceof PixelMemory)
        {
            throw new EngineException('The surface lent a '.$memory::class.' as '.PixelMemory::class.'.');
        }
        if($memory->width !== $width || $memory->height !== $height)
        {
            throw new EngineException("The surface is {$width}x{$height} and lends memory of {$memory->width}x{$memory->height}.");
        }
        if(! $memory->format->equals(FormatSpec::bgra8Premultiplied()))
        {
            throw new EngineException('PlutoVG draws into '.FormatSpec::bgra8Premultiplied()->describe()." memory; the surface lends {$memory->format->describe()}.");
        }
        if($memory->stride < $width * 4 || $memory->stride % 4 !== 0 || $memory->address % 4 !== 0)
        {
            throw new EngineException("PlutoVG draws into rows of 4-byte pixels at a 4-byte aligned address, each row at least {$width} pixels; the surface lends a stride of {$memory->stride} at address {$memory->address}.");
        }

        return $memory;
    }

    /** The format of a frame of its own on $surface: the first of the surface's formats() it makes, else the first it makes. */
    private function made(DrawingSurface $surface): FormatSpec
    {
        $makes = $this->makes();
        foreach($surface->formats() as $wanted)
        {
            foreach($makes as $format)
            {
                if($format->equals($wanted))
                {
                    return $format;
                }
            }
        }

        return $makes[0];
    }
}
