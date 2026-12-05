<?php

namespace Jovian\Rendering\PlutoVG\Engine;

use ValueError;
use plutovg_color;
use plutovg_surface;
use Surface\Graphics\DrawList;
use Surface\Engines\PixelMemory;
use Surface\NutsAndBolts\FormatSpec;
use Surface\Contracts\Engines\Frame;
use Surface\Contracts\Engines\EngineCapability;
use Surface\Contracts\Engines\EngineException;

/**
 * One PlutoVG surface: rows of premultiplied B, G, R, A bytes, in memory PlutoVG allocates or memory a surface lent.
 * The memory and its address stay the same for the frame's life. Each request is drawn by a new canvas on it, so no
 * state of an earlier request, one a throw ended part way included, reaches the next.
 *
 * A frame of its own in straight R, G, B, A keeps a second buffer beside the surface, allocated by the extension, and
 * PlutoVG's converter fills it from the surface after each draw. That buffer is what the frame gives, and the buffer
 * is the given memory's owner.
 *
 * The width and height are pixels, and the scale is how many pixels one drawing unit covers: it is the canvas's
 * transform under every list.
 */
class PlutoVGFrame implements Frame
{
    protected ?plutovg_surface $surface;

    protected ?PixelMemory $memory;

    protected readonly int $width;

    protected readonly int $height;

    /** Whether the memory given is a converted copy of the surface, filled after each draw. */
    protected readonly bool $converts;

    /** @param FormatSpec|PixelMemory $into the format of memory PlutoVG allocated, or the memory a surface lent, which the frame gives as it was lent */
    public function __construct(
        protected readonly PlutoVGEngine $engine,
        plutovg_surface $surface,
        protected readonly float $scale,
        FormatSpec|PixelMemory $into,
    ) {
        $this->surface = $surface;
        $this->width = plutovg_surface_get_width($surface);
        $this->height = plutovg_surface_get_height($surface);
        $stride = plutovg_surface_get_stride($surface);
        $this->converts = $into instanceof FormatSpec && ! $into->equals(FormatSpec::bgra8Premultiplied());
        if($into instanceof PixelMemory)
        {
            $this->memory = $into;
        }
        elseif($this->converts)
        {
            $buffer = plutovg_buffer_create($stride * $this->height);
            $this->memory = new PixelMemory(plutovg_buffer_get_data($buffer), $this->width, $this->height, $stride, $into, $buffer);
        }
        else
        {
            $this->memory = new PixelMemory(plutovg_surface_get_data($surface), $this->width, $this->height, $stride, $into, $surface);
        }
    }

    /**
     * A frame in memory PlutoVG allocates, cleared to transparent black. A PlutoVG surface is premultiplied B, G, R, A
     * rows, and plutovg_surface_create() takes no format; straight R, G, B, A is the converted buffer beside it.
     *
     * @throws EngineException When $format is not one the engine makes, or the frame cannot be made.
     */
    public static function own(PlutoVGEngine $engine, int $width, int $height, float $scale, FormatSpec $format): static
    {
        if(! $format->equals(FormatSpec::bgra8Premultiplied()) && ! $format->equals(FormatSpec::rgba8Straight()))
        {
            throw new EngineException("PlutoVG makes no frame in {$format->describe()}.");
        }
        try {
            $surface = plutovg_surface_create($width, $height);
        } catch (ValueError) {
            $surface = null;
        }
        if(is_null($surface))
        {
            throw new EngineException("PlutoVG cannot make a {$width}x{$height} frame: each side is 1 to 32767, in memory there is room for.");
        }

        return new static($engine, $surface, $scale, $format);
    }

    /** A frame in the memory a surface lent; the PixelMemory is kept with it, and so is its owner. */
    public static function lent(PlutoVGEngine $engine, PixelMemory $memory, float $scale): static
    {
        try {
            $surface = plutovg_surface_create_for_address($memory->address, $memory->width, $memory->height, $memory->stride, $memory);
        } catch (ValueError $refused) {
            throw new EngineException("PlutoVG cannot draw into {$memory->width}x{$memory->height} memory with a stride of {$memory->stride}: {$refused->getMessage()}", 0, $refused);
        }

        return new static($engine, $surface, $scale, $memory);
    }

    public function size(): array
    {
        return [$this->width, $this->height];
    }

    public function scale(): float
    {
        return $this->scale;
    }

    public function gives(): array
    {
        return [PixelMemory::class];
    }

    public function give(string $form): PixelMemory
    {
        $this->kept();
        $form === PixelMemory::class || throw EngineException::formNotGiven($form, $this->gives());

        return $this->memory;
    }

    /**
     * Draws $lists in order, the first under the rest, over a cleared frame unless $clear is false.
     *
     * @param list<DrawList> $lists
     * @return list<EngineCapability> what the lists used that PlutoVG lacks
     */
    public function draw(array $lists, bool $clear): array
    {
        $surface = $this->kept();
        if($clear)
        {
            plutovg_surface_clear($surface, new plutovg_color(0.0, 0.0, 0.0, 0.0));
        }
        $canvas = plutovg_canvas_create($surface);
        plutovg_canvas_scale($canvas, $this->scale, $this->scale);
        $walker = new PlutoVGWalker($canvas, $this->engine->kept, $this->scale);
        try
        {
            foreach($lists as $list)
            {
                $list->read($walker);
            }
        }
        finally
        {
            if($this->converts)
            {
                $address = $this->memory->address;
                plutovg_convert_argb_to_rgba($address, plutovg_surface_get_data($surface), $this->width, $this->height, $this->memory->stride);
            }
        }

        return $walker->missed();
    }

    /** Lets the surface go. Its memory, or the converted buffer, lives on only while a PixelMemory that was given holds it. */
    public function release(): void
    {
        if(! is_null($this->surface))
        {
            $this->surface = null;
            $this->memory = null;
        }
    }

    protected function kept(): plutovg_surface
    {
        return $this->surface ?? throw new EngineException('This frame was released.');
    }
}
