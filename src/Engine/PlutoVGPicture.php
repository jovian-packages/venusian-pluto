<?php

namespace Jovian\Rendering\PlutoVG\Engine;

use Surface\Contracts\Engines\EngineCapability;

/** A picture made ready for PlutoVG: its steps in order, and what it used that PlutoVG lacks. */
readonly class PlutoVGPicture
{
    /**
     * @param list<array{0: Step}> $steps
     * @param array<string, EngineCapability> $missed by the capability's value
     */
    public function __construct(
        public array $steps,
        public array $missed,
    ) {}
}
