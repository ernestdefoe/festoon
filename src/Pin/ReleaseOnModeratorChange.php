<?php

namespace Ernestdefoe\Festoon\Pin;

use Flarum\Sticky\Event\DiscussionWasStickied;
use Flarum\Sticky\Event\DiscussionWasUnstickied;

/**
 * Sticky's events come only from a person (Festoon pins without them), so a
 * moderator who unpins or re-pins a discussion Festoon pinned takes it over:
 * Festoon won't unpin it at the end, or pin it again this time.
 */
class ReleaseOnModeratorChange
{
    public function __invoke(DiscussionWasStickied|DiscussionWasUnstickied $event): void
    {
        Pin::query()->whereKey($event->discussion->id)->where('released', false)->update(['released' => true]);
    }
}
