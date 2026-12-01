<?php

namespace Jovian\Rendering\PlutoVG\Engine;

use WeakMap;
use plutovg_path;
use plutovg_canvas;
use Surface\Contracts\Graphics\Group;
use Surface\Contracts\Graphics\Picture;
use Surface\Contracts\Engines\Capability;
use Surface\Contracts\Graphics\SceneReader;

/**
 * One walk of a draw list onto a canvas. A picture never changes once recorded, so it is compiled the first time it is
 * met and its steps are run from then on, without replaying it: each step is PlutoVG's own canvas call on the objects
 * the compiler made.
 *
 * A clip, in a picture or a group's, is the inside of its path by the non-zero rule, set before each one whatever the
 * canvas held. A group with an opacity below 1 is left out with all that is inside it; what a picture left out is
 * named by the picture.
 */
class PlutoVGWalker implements SceneReader
{
    /** @var array<string, Capability> */
    protected array $missed = [];

    /** How many groups deep the walk is inside a group that is left out; 0 while drawing. */
    protected int $leftOut = 0;

    /** @param WeakMap<Picture, PlutoVGPicture> $kept the pictures compiled by earlier walks */
    public function __construct(
        protected readonly plutovg_canvas $canvas,
        protected readonly WeakMap $kept,
    ) {}

    /** @return list<Capability> */
    public function missed(): array
    {
        return array_values($this->missed);
    }

    public function enter(Group $group): void
    {
        if($this->leftOut > 0)
        {
            $this->leftOut++;

            return;
        }
        if($group->opacity() < 1.0)
        {
            $this->missed[Capability::GROUP_OPACITY->value] = Capability::GROUP_OPACITY;
            $this->leftOut = 1;

            return;
        }
        plutovg_canvas_save($this->canvas);
        $matrix = $group->transform();
        if(! is_null($matrix))
        {
            plutovg_canvas_transform($this->canvas, PlutoVGCompiler::matrix($matrix));
        }
        $clip = $group->clip();
        if(! is_null($clip))
        {
            $this->clip(PlutoVGCompiler::path($clip));
        }
    }

    public function leave(Group $group): void
    {
        if($this->leftOut > 0)
        {
            $this->leftOut--;

            return;
        }
        plutovg_canvas_restore($this->canvas);
    }

    public function picture(Picture $picture): void
    {
        if($this->leftOut > 0)
        {
            return;
        }
        $compiled = $this->kept[$picture] ??= PlutoVGCompiler::compile($picture);
        $this->missed += $compiled->missed;
        $canvas = $this->canvas;
        foreach($compiled->steps as $step)
        {
            switch($step[0])
            {
                case Step::FILL:
                    plutovg_canvas_set_fill_rule($canvas, $step[1]);
                    plutovg_canvas_set_paint($canvas, $step[3]);
                    plutovg_canvas_fill_path($canvas, $step[2]);
                    break;
                case Step::STROKE:
                    plutovg_canvas_set_paint($canvas, $step[2]);
                    plutovg_canvas_set_line_width($canvas, $step[3]);
                    plutovg_canvas_set_line_cap($canvas, $step[4]);
                    plutovg_canvas_set_line_join($canvas, $step[5]);
                    plutovg_canvas_set_miter_limit($canvas, $step[6]);
                    plutovg_canvas_set_dash($canvas, $step[7], $step[8], count($step[8]));
                    plutovg_canvas_stroke_path($canvas, $step[1]);
                    break;
                case Step::SAVE:
                    plutovg_canvas_save($canvas);
                    break;
                case Step::RESTORE:
                    plutovg_canvas_restore($canvas);
                    break;
                case Step::TRANSFORM:
                    plutovg_canvas_transform($canvas, $step[1]);
                    break;
                case Step::CLIP:
                    $this->clip($step[1]);
                    break;
            }
        }
    }

    protected function clip(plutovg_path $path): void
    {
        plutovg_canvas_set_fill_rule($this->canvas, PLUTOVG_FILL_RULE_NON_ZERO);
        plutovg_canvas_clip_path($this->canvas, $path);
    }
}
