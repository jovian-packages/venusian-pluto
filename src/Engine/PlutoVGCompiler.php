<?php

namespace Jovian\Rendering\PlutoVG\Engine;

use plutovg_path;
use plutovg_color;
use plutovg_paint;
use plutovg_matrix;
use plutovg_gradient_stop;
use Surface\NutsAndBolts\PathMemory;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\NutsAndBolts\Paint;
use Surface\Contracts\NutsAndBolts\Matrix;
use Surface\Contracts\NutsAndBolts\Outline;
use Surface\Contracts\NutsAndBolts\FillRule;
use Surface\Contracts\NutsAndBolts\GlyphRun;
use Surface\Contracts\Graphics\GlyphReader;
use Surface\Contracts\NutsAndBolts\StrokeCap;
use Surface\Contracts\Graphics\PictureReader;
use Surface\Contracts\NutsAndBolts\SolidPaint;
use Surface\Contracts\NutsAndBolts\StrokeJoin;
use Surface\Contracts\NutsAndBolts\StrokeStyle;
use Surface\Contracts\NutsAndBolts\GradientPaint;
use Surface\Contracts\Engines\EngineCapability;
use Surface\Contracts\NutsAndBolts\GradientSpread;

/**
 * Reads one picture into what PlutoVG is handed to draw it: an outline is a plutovg_path filled from the outline's
 * memory in one call, a glyph run with outlines becomes one plutovg_path per fill rule, a glyph run without outlines
 * stays as a mask step painted at the frame's scale, a paint is a plutovg_paint in the shape's own units, and a matrix
 * is a plutovg_matrix.
 *
 * What PlutoVG lacks is left out: a fill, stroke or glyph run whose gradient has two stops at one offset.
 */
class PlutoVGCompiler implements PictureReader, GlyphReader
{
    /** @var list<array{0: Step}> */
    protected array $steps = [];

    /** @var array<string, EngineCapability> */
    protected array $missed = [];

    /** The saves open. */
    protected int $depth = 0;

    /** Whether a transform or a clip was made outside any save(), which must not outlive the picture. */
    protected bool $leaks = false;

    public static function compile(Picture $picture): PlutoVGPicture
    {
        $compiler = new static();
        $picture->replay($compiler);

        $steps = $compiler->leaks ? [[Step::SAVE], ...$compiler->steps, [Step::RESTORE]] : $compiler->steps;

        return new PlutoVGPicture($steps, $compiler->missed);
    }

    public function fill(Outline $outline, Paint $paint, FillRule $rule): void
    {
        if($this->hardStops($paint))
        {
            return;
        }
        $this->steps[] = [
            Step::FILL,
            $rule === FillRule::EVEN_ODD ? PLUTOVG_FILL_RULE_EVEN_ODD : PLUTOVG_FILL_RULE_NON_ZERO,
            self::path($outline),
            self::paint($paint),
        ];
    }

    public function stroke(Outline $outline, Paint $paint, StrokeStyle $stroke): void
    {
        if($this->hardStops($paint))
        {
            return;
        }
        $this->steps[] = [
            Step::STROKE,
            self::path($outline),
            self::paint($paint),
            $stroke->width(),
            match ($stroke->cap()) {
                StrokeCap::BUTT => PLUTOVG_LINE_CAP_BUTT,
                StrokeCap::ROUND => PLUTOVG_LINE_CAP_ROUND,
                StrokeCap::SQUARE => PLUTOVG_LINE_CAP_SQUARE,
            },
            // PlutoVG's miter is cut to a bevel past the limit, which is topside's MITER
            match ($stroke->join()) {
                StrokeJoin::MITER => PLUTOVG_LINE_JOIN_MITER,
                StrokeJoin::ROUND => PLUTOVG_LINE_JOIN_ROUND,
                StrokeJoin::BEVEL => PLUTOVG_LINE_JOIN_BEVEL,
            },
            $stroke->miterLimit(),
            $stroke->dashOffset(),
            $stroke->dashes(),
        ];
    }

    public function save(): void
    {
        $this->depth++;
        $this->steps[] = [Step::SAVE];
    }

    public function restore(): void
    {
        $this->depth--;
        $this->steps[] = [Step::RESTORE];
    }

    public function transform(Matrix $matrix): void
    {
        $this->leaks = $this->leaks || $this->depth === 0;
        $this->steps[] = [Step::TRANSFORM, self::matrix($matrix)];
    }

    public function clip(Outline $outline): void
    {
        $this->leaks = $this->leaks || $this->depth === 0;
        $this->steps[] = [Step::CLIP, self::path($outline)];
    }

    public function glyphs(GlyphRun $run, Paint $paint): void
    {
        if($this->hardStops($paint) || is_null($run->box()))
        {
            return;
        }
        $nonZero = $run->outline(FillRule::NON_ZERO);
        $evenOdd = $run->outline(FillRule::EVEN_ODD);
        $compiledPaint = self::paint($paint);
        if(! is_null($nonZero) || ! is_null($evenOdd))
        {
            if(! is_null($nonZero))
            {
                $this->steps[] = [Step::FILL, PLUTOVG_FILL_RULE_NON_ZERO, self::pathMemory($nonZero), $compiledPaint];
            }
            if(! is_null($evenOdd))
            {
                $this->steps[] = [Step::FILL, PLUTOVG_FILL_RULE_EVEN_ODD, self::pathMemory($evenOdd), $compiledPaint];
            }

            return;
        }
        $this->steps[] = [Step::GLYPH_MASK, $run, $compiledPaint];
    }

    /**
     * Whether $paint is a gradient with two stops at one offset, missed if so. PlutoVG 1.3.3 draws a ramp where they
     * make a hard edge: its color table passes over the pair without taking the later color.
     *
     * The check is PlutoVG's own: each neighbor pair is compared with == on the offsets as PlutoVG holds them, as
     * plutovg-blend.c:1051 does (`if(curr->offset == next->offset) continue;`), so -0.0 and 0.0 are one offset there
     * as here. An offset is held as a 32-bit float, narrowed by the C cast ext-plutovg makes; PHP narrows it the same
     * way here, because neither PlutoVG nor ext-plutovg has a call that answers a stop's offset as it was stored. The
     * narrowed value widens back to a double exactly, so == on the doubles is == on the floats. PlutoVG's clamp to
     * 0..1 and its max with the previous offset (plutovg-paint.c:422-430) change none of topside's offsets, which lie
     * in 0..1 and never fall, so the values compared here are the ones PlutoVG stores; and since they never fall, two
     * equal offsets are always neighbors.
     */
    protected function hardStops(Paint $paint): bool
    {
        if(! $paint instanceof GradientPaint)
        {
            return false;
        }
        $previous = null;
        foreach($paint->stops() as [$offset])
        {
            $stored = unpack('g', pack('g', $offset))[1];
            if(! is_null($previous) && $stored == $previous)
            {
                $this->missed[Capability::GRADIENT_HARD_STOPS->value] = Capability::GRADIENT_HARD_STOPS;

                return true;
            }
            $previous = $stored;
        }

        return false;
    }

    public static function matrix(Matrix $matrix): plutovg_matrix
    {
        return new plutovg_matrix(...$matrix->toArray());
    }

    /**
     * The outline as a plutovg_path, in one call: ext-plutovg's helper reads the segments where the outline keeps
     * them, and narrows each 64-bit number to PlutoVG's float as its path calls do. The PathMemory is held until the
     * call returns, and its owner keeps the memory.
     */
    public static function path(Outline $outline): plutovg_path
    {
        return self::pathMemory($outline->memory());
    }

    public static function pathMemory(PathMemory $memory): plutovg_path
    {
        $path = plutovg_path_create();
        plutovg_path_append_segments($path, $memory->kinds, $memory->segments, $memory->numbers, $memory->count);

        return $path;
    }

    /** A color is PlutoVG's red, green, blue and alpha, not multiplied by its alpha. */
    protected static function paint(Paint $paint): plutovg_paint
    {
        if($paint instanceof SolidPaint)
        {
            return plutovg_paint_create_rgba(...$paint->components());
        }

        return self::gradient($paint);
    }

    /**
     * A gradient paint of the paint's geometry, stops and spread. A radial gradient's two circles share the center: the
     * outer one has the paint's radius, the focal one none.
     */
    protected static function gradient(GradientPaint $paint): plutovg_paint
    {
        $g = $paint->geometry();
        $spread = match ($paint->spread()) {
            GradientSpread::PAD => PLUTOVG_SPREAD_METHOD_PAD,
            GradientSpread::REPEAT => PLUTOVG_SPREAD_METHOD_REPEAT,
            GradientSpread::REFLECT => PLUTOVG_SPREAD_METHOD_REFLECT,
        };
        $stops = array_map(
            fn (array $stop) => new plutovg_gradient_stop($stop[0], new plutovg_color($stop[1], $stop[2], $stop[3], $stop[4])),
            $paint->stops(),
        );

        return match ($paint->kind()) {
            'linear' => plutovg_paint_create_linear_gradient($g[0], $g[1], $g[2], $g[3], $spread, $stops, count($stops), null),
            'radial' => plutovg_paint_create_radial_gradient($g[0], $g[1], $g[2], $g[0], $g[1], 0.0, $spread, $stops, count($stops), null),
        };
    }
}
