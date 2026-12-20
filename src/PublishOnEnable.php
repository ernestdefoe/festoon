<?php

namespace ErnestDefoe\Festoon;

use ErnestDefoe\Festoon\Style\Publisher;
use Flarum\Extend\ExtenderInterface;
use Flarum\Extend\LifecycleInterface;
use Flarum\Extension\Extension;
use Flarum\Foundation\Application;
use Illuminate\Contracts\Container\Container;

/**
 * Publishes the decoration files the moment Festoon is enabled. An event
 * listener can't do it: listeners are only registered for extensions that
 * were already enabled when the request began.
 */
class PublishOnEnable implements ExtenderInterface, LifecycleInterface
{
    public function extend(Container $container, ?Extension $extension = null): void
    {
        // Nothing to register; this extender only acts on enable.
    }

    public function onEnable(Container $container, Extension $extension): void
    {
        // Publishing opens the assets disk, which builds the URL generator and,
        // with it, the route tables. Inside enable() that happens before any
        // extension's routes are registered, so that boot would answer every
        // extension route with a 404. Once the app has booted the tables are
        // whole; booted() runs at once when it already has (a real enable).
        $publish = fn () => $container->make(Publisher::class)->publishAll(true);

        if ($container instanceof Application) {
            $container->booted($publish);
        } else {
            $publish();
        }
    }

    public function onDisable(Container $container, Extension $extension): void
    {
        // The files stay: unlinked, harmless, and replaced on the next enable.
    }
}
