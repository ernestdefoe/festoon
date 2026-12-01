<?php

namespace ErnestDefoe\Festoon\Pin;

use Carbon\Carbon;
use DateTimeImmutable;
use ErnestDefoe\Festoon\Config;
use ErnestDefoe\Festoon\Look\Schedule;
use Flarum\Discussion\Discussion;

/**
 * Pins each occasion's chosen discussion while the occasion is up, and unpins
 * it when it ends — but only a discussion Festoon itself pinned.
 *
 * Every run works out from scratch which discussions should be pinned today,
 * in the forum's time zone, so running it twice changes nothing and a missed
 * run is caught up by the next. A discussion that was already pinned when the
 * occasion began, or whose pin a moderator changed during it, is "released":
 * Festoon leaves it exactly as the moderator wants it.
 *
 * The pin is saved on the discussion without Sticky's event (Sticky raises it
 * only from its API field): no person pinned it, so there is no "pinned the
 * discussion" post naming one, and the only events Festoon hears are a
 * moderator's (see ReleaseOnModeratorChange).
 */
class Pinner
{
    public function __construct(protected Config $config, protected Schedule $schedule)
    {
    }

    /** @return array{pinned: list<int>, unpinned: list<int>} */
    public function sync(?DateTimeImmutable $day = null): array
    {
        // Config's cached looks are read again, in case a save changed them.
        $config = $this->config->refresh();
        $schedule = $this->schedule->refresh();
        // The day in the forum's time zone, as the decorations use it.
        $today = $schedule->today();
        $day = $day ? $day->setTimezone($today->getTimezone())->setTime(0, 0) : $today;
        $wanted = $config->enabled() ? $this->wanted($config, $schedule, $day) : [];

        return Pin::query()->getConnection()->transaction(function () use ($wanted) {
            // Claims on deleted discussions (the foreign key removes them where
            // the database enforces it; SQLite may not).
            Pin::query()->whereNotExists(fn ($q) => $q->from('discussions')->whereColumn('discussions.id', 'festoon_pins.discussion_id'))->delete();

            /** @var array<int, Pin> $claims */
            $claims = Pin::query()->get()->keyBy('discussion_id')->all();
            $unpinned = $this->end(array_diff_key($claims, $wanted));
            $pinned = $this->start(array_diff_key($wanted, $claims));

            // Two occasions can share a discussion; the claim follows whichever is up.
            foreach (array_intersect_key($claims, $wanted) as $id => $claim) {
                if ($claim->look_id !== $wanted[$id]) {
                    $claim->look_id = $wanted[$id];
                    $claim->save();
                }
            }

            return ['pinned' => $pinned, 'unpinned' => $unpinned];
        });
    }

    /** Unpin everything Festoon pinned, as when it is turned off. @return list<int> */
    public function releaseAll(): array
    {
        return $this->end(Pin::query()->get()->all());
    }

    /**
     * Discussion id => look id, for every enabled look with a discussion whose
     * window contains $day. Where two share one, the later look id wins; it
     * makes no difference to the pin.
     *
     * @return array<int, string>
     */
    protected function wanted(Config $config, Schedule $schedule, DateTimeImmutable $day): array
    {
        $wanted = [];

        foreach ($config->looks() as $look) {
            if ($look->enabled() && $look->pin() && $schedule->windowContaining($look, $day) !== null) {
                $wanted[$look->pin()] = $look->id;
            }
        }

        return $wanted;
    }

    /**
     * @param array<int, string> $wanted
     * @return list<int>
     */
    protected function start(array $wanted): array
    {
        $pinned = [];

        foreach (Discussion::query()->whereKey(array_keys($wanted))->whereNull('hidden_at')->get() as $discussion) {
            // Already pinned means pinned by hand: Festoon records it as
            // released and never touches it. The claim goes in first, so a
            // moderator's change in between finds it and releases it.
            $took = ! $discussion->getAttribute('is_sticky');

            Pin::query()->insertOrIgnore([
                'discussion_id' => $discussion->id, 'look_id' => $wanted[$discussion->id], 'released' => ! $took, 'created_at' => Carbon::now(),
            ]);

            if ($took) {
                // Saved as a model, so search indexes see it; Sticky only
                // posts its event from its API field, so none is made here.
                $discussion->setAttribute('is_sticky', true);
                $discussion->save();
                $pinned[] = (int) $discussion->id;
            }
        }

        return $pinned;
    }

    /**
     * @param array<int|string, Pin> $claims
     * @return list<int>
     */
    protected function end(array $claims): array
    {
        $ours = array_values(array_map(fn (Pin $p) => $p->discussion_id, array_filter($claims, fn (Pin $p) => ! $p->released)));
        $unpinned = [];

        if ($ours) {
            foreach (Discussion::query()->whereKey($ours)->where('is_sticky', true)->get() as $discussion) {
                $discussion->setAttribute('is_sticky', false);
                $discussion->save();
                $unpinned[] = (int) $discussion->id;
            }
        }
        if ($claims) {
            Pin::query()->whereKey(array_map(fn (Pin $p) => $p->discussion_id, array_values($claims)))->delete();
        }

        return $unpinned;
    }
}
