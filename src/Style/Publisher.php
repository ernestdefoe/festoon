<?php

namespace ErnestDefoe\Festoon\Style;

use ErnestDefoe\Festoon\Config;
use Flarum\Foundation\Event\ClearingCache;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\Filesystem as Files;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the fireworks script to assets/ when Festoon is enabled (see
 * PublishOnEnable) and when the cache is cleared, the same moments core
 * rebuilds its own assets. A page request only links to what is there.
 *
 * The name carries a hash of the installed version, so an update is a new
 * file and no browser keeps a stale one. Files from before are removed (the
 * per-look stylesheets of versions before the decorations went inline among
 * them), and the list of what is published is kept in the cache so a page
 * never asks the disk (a remote one is an HTTP call).
 */
class Publisher
{
    public const DIR = 'extensions/ernestdefoe-festoon';

    protected const PUBLISHED = 'ernestdefoe-festoon.published';

    protected Filesystem $assets;

    public function __construct(
        Factory $filesystems,
        protected Files $files,
        protected Cache $cache,
        protected LoggerInterface $log
    ) {
        $this->assets = $filesystems->disk('flarum-assets');
    }

    public function subscribe(Dispatcher $events): void
    {
        // A cleared cache also rewrites a file of the same name, in case it was changed by hand.
        $events->listen(ClearingCache::class, fn () => $this->publishAll(true));
    }

    public function fireworks(): string
    {
        return self::DIR.'/fireworks-'.substr(md5(Config::version()), 0, 10).'.js';
    }

    /** Whether a file is published, from the cached list; the disk only if that is gone. */
    public function has(string $path): bool
    {
        $published = $this->cache->get(self::PUBLISHED);

        return is_array($published) ? in_array($path, $published, true) : $this->assets->exists($path);
    }

    /** The built fireworks script, or '' (logged) when the build is missing. */
    public function fireworksSource(): string
    {
        $source = __DIR__.'/../../js/dist/fireworks.js';
        if ($this->files->exists($source)) {
            return $this->files->get($source);
        }
        $this->log->error("[ernestdefoe/festoon] Cannot read $source; fireworks will not play until it is rebuilt.");

        return '';
    }

    public function url(string $path): string
    {
        // Flarum's assets disk is a Cloud disk, which knows its public URL.
        return $this->assets instanceof Cloud ? $this->assets->url($path) : '/assets/'.$path;
    }

    /**
     * A file whose name is already there has the same contents, so it is only
     * written again when $force is set. Nothing here may stop core's cache
     * clear or a settings save: a failure is logged, and pages carry the
     * fireworks script inline until the next publish.
     */
    public function publishAll(bool $force = false): void
    {
        try {
            $files = [];

            if ($script = $this->fireworksSource()) {
                $files[$this->fireworks()] = fn () => $script;
            }

            foreach ($files as $path => $contents) {
                if ($force || ! $this->assets->exists($path)) {
                    $this->assets->put($path, $contents());
                }
            }

            foreach (array_diff($this->assets->files(self::DIR), array_keys($files)) as $old) {
                $this->assets->delete($old);
            }

            $this->cache->forever(self::PUBLISHED, array_keys($files));
        } catch (Throwable $e) {
            $this->cache->forget(self::PUBLISHED);
            $this->log->error('[ernestdefoe/festoon] Publishing the decoration files failed: '.$e->getMessage(), ['exception' => $e]);
        }
    }
}
