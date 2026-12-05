<?php

namespace Jovian\Rendering\PlutoVG\Engine;

/** One thing a prepared picture asks of the canvas; what each carries follows it in the step's array. */
enum Step
{
    /** fill rule, plutovg_path, plutovg_paint */
    case FILL;

    /** plutovg_path, plutovg_paint, width, cap, join, miter limit, dash offset, dashes */
    case STROKE;

    /** nothing */
    case SAVE;

    /** nothing */
    case RESTORE;

    /** plutovg_matrix */
    case TRANSFORM;

    /** plutovg_path, cut by the non-zero rule */
    case CLIP;

    /** GlyphRun, plutovg_paint */
    case GLYPH_MASK;
}
