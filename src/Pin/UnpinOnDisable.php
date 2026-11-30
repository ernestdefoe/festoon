<?php

namespace Ernestdefoe\Festoon\Pin;

use Flarum\Extend\ExtenderInterface;
use Flarum\Extend\LifecycleInterface;
use Flarum\Extension\Extension;
use Flarum\Extension\ExtensionManager;
use Illuminate\Contracts\Container\Container;

/**
 * Turning Festoon off unpins what it pinned, so no occasion's discussion stays
 * at the top for good. Skipped when Sticky is off: nothing of Festoon's shows
 * pinned then, and the next enable's first run sorts it out.
 */
class UnpinOnDisable implements ExtenderInterface, LifecycleInterface
{
    public function extend(Container $container, ?Extension $extension = null): void
    {
        // Nothing to register; this extender only acts on disable.
    }

    public function onEnable(Container $container, Extension $extension): void
    {
        // The next scheduled run pins whatever is due.
    }

    public function onDisable(Container $container, Extension $extension): void
    {
        if ($container->make(ExtensionManager::class)->isEnabled('flarum-sticky')) {
            $container->make(Pinner::class)->releaseAll();
        }
    }
}
