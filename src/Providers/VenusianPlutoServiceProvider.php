<?php

namespace Jovian\Rendering\PlutoVG\Providers;

use Surface\Engines\EngineManager;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\Rendering\PlutoVG\Engine\PlutoVGEngine;

class VenusianPlutoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving('engines', function (EngineManager $engines): void {
            $engines->extend('plutovg', fn () => new PlutoVGEngine());
        });
    }
}
