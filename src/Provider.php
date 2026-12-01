<?php

namespace ErnestDefoe\Festoon;

use ErnestDefoe\Festoon\Look\Schedule;
use Flarum\Foundation\AbstractServiceProvider;

class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        // One of each per request: the looks are read and cleaned once, and the
        // date code remembers what it has already worked out.
        $this->container->singleton(Config::class);
        $this->container->singleton(Schedule::class);

        // The namespace was Ernestdefoe\Festoon\ (lower-case d) until this release: an extension that still
        // resolves these by that spelling gets the same shared instance (container keys are case-sensitive).
        foreach ([Config::class, Schedule::class] as $abstract) {
            $this->container->alias($abstract, 'Ernestdefoe'.substr($abstract, 11)); // standards-ok: compat spelling
        }
    }
}
