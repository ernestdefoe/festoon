<?php

namespace ErnestDefoe\Festoon\Content;

use ErnestDefoe\Festoon\Config;
use ErnestDefoe\Festoon\Look\Catalogue;
use ErnestDefoe\Festoon\Look\Schedule;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Frontend\Document;

/**
 * What the admin page needs that settings alone cannot give it: every look
 * with its defaults filled in, when each one next runs (worked out here, with
 * the same date code the forum uses), which one is up today, and the titles
 * of the discussions chosen to pin (one query, only when Sticky is on).
 */
class AdminPayload
{
    public function __construct(protected Config $config, protected Schedule $schedule, protected ExtensionManager $extensions)
    {
    }

    public function __invoke(Document $document): void
    {
        $document->payload['festoon'] = [
            'looks' => array_map(fn ($look) => $look->toArray(), array_values($this->config->looks())),
            'next' => $this->schedule->nextWindows(),
            'today' => $this->schedule->active()?->id,
            'timezone' => $this->config->timezone(),
            'timezones' => timezone_identifiers_list(),
            'options' => [
                'garland' => Catalogue::GARLANDS,
                'ornament' => Catalogue::ORNAMENTS,
                'corner' => Catalogue::CORNERS,
                'hat' => Catalogue::HATS,
                'effect' => Catalogue::EFFECTS,
                'motion' => Catalogue::MOTIONS,
                'speed' => Catalogue::SPEEDS,
            ],
            'intl' => extension_loaded('intl'),
            'sticky' => $sticky = $this->extensions->isEnabled('flarum-sticky'),
            'pins' => $sticky ? $this->pinTitles() : [],
        ];
    }

    /** @return array<int, string> discussion id => title */
    protected function pinTitles(): array
    {
        $ids = array_filter(array_map(fn ($look) => $look->pin(), array_values($this->config->looks())));

        return $ids ? Discussion::query()->whereKey(array_unique($ids))->pluck('title', 'id')->all() : [];
    }
}
