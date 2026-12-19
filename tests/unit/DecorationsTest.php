<?php

namespace ErnestDefoe\Festoon\Tests\unit;

use ErnestDefoe\Festoon\Config;
use ErnestDefoe\Festoon\Content\InjectFestoon;
use ErnestDefoe\Festoon\Style\Decorations;
use PHPUnit\Framework\TestCase;

class DecorationsTest extends TestCase
{
    public function test_every_look_builds_and_every_piece_has_a_still_version(): void
    {
        $config = new Config(new ArraySettings([]));

        foreach ($config->looks() as $id => $look) {
            $css = Decorations::css($look, $config->parts());

            if ($look->get('effect') !== 'none' || $look->get('garland') !== 'none') {
                $this->assertStringContainsString('prefers-reduced-motion:reduce', $css, $id);
            }
            // Every selector that decorates something is behind the member's own switch.
            preg_match_all('/(?:^|[{}])([^{}@]+)\{/', $css, $m);
            foreach ($m[1] as $list) {
                foreach (explode(',', $list) as $selector) {
                    if (preg_match('/(App-header|App-navigation|App-content|WelcomeHero|Post-side|PostUser-name|Post-header|Bespoke-widget|FofWidgets|PostStream-item|Header-title|newDiscussion|SplitDropdown)/', $selector)) {
                        $this->assertStringContainsString(':not(.Festoon-off)', $selector, "$id: $selector");
                    }
                }
            }
            $this->assertLessThan(4096, strlen(gzencode($css, 6)), "$id stylesheet, gzipped");
        }
    }

    public function test_the_ornament_stays_beside_an_image_logo(): void
    {
        // Core draws an uploaded logo as a block; without a flex row the
        // ornament wrapped onto a line of its own under it.
        $config = new Config(new ArraySettings([]));
        $css = Decorations::css($config->look('education'), $config->parts());

        $this->assertStringContainsString(':not(.Festoon-off) .Header-title{display:flex;align-items:center}', $css);
        $this->assertStringNotContainsString('Header-title{display:flex', Decorations::css($config->look('christmas'), $config->parts()));
    }

    public function test_falling_things_stay_under_the_header_modals_and_composer(): void
    {
        // They drew over core's and Bespoke's modals at 1100. Core's lowest
        // layer is the header at 1000; everything above it must cover them.
        $config = new Config(new ArraySettings([]));
        $css = Decorations::css($config->look('thanksgiving'), $config->parts());

        $this->assertMatchesRegularExpression('/\.Festoon-fall\{[^}]*pointer-events:none;z-index:(\d+);/', $css);
        preg_match('/\.Festoon-fall\{[^}]*z-index:(\d+);/', $css, $m);
        $this->assertLessThan(1000, (int) $m[1]);
    }

    public function test_on_phones_the_garland_never_lies_over_the_page(): void
    {
        // dutchbavarian, Discuss p271334: on a phone the garland hung from the
        // fixed top bar across the first notifications; then (p271525) the band
        // behind it hid the page's first rows. It is now the first thing on the
        // page, with no background of its own, and scrolls away with it.
        $config = new Config(new ArraySettings([]));
        $css = Decorations::css($config->look('christmas'), $config->parts());
        $phone = substr($css, (int) strpos($css, '@media (max-width:767.98px){html:not(.Festoon-off) .App-content::before'));

        $this->assertStringContainsString('.App-content::before{content:"";display:block;height:28px;margin-top:var(--festoon-under-bar,0px);pointer-events:none}', $phone);
        // dutchbavarian, Discuss #36: on a page that opens with a hero the lights
        // lie over it, so the page is not pushed down by them.
        $this->assertStringContainsString('html:not(.Festoon-off) .App-content:has(.Hero:not([style*="display: none"]))::before{position:relative;z-index:3;margin-bottom:calc(-28px - var(--festoon-under-bar,0px))}html:not(.Festoon-off) .App-content::before{background:url(', $phone);
        $this->assertStringContainsString('0 0/611px 28px repeat-x}}', $phone);
        $this->assertStringNotContainsString('App-navigation', $css);
        $this->assertStringNotContainsString('background-color', substr($phone, 0, (int) strpos($phone, '}}')));
        // No garland, nothing added to the page.
        $this->assertStringNotContainsString('App-content', Decorations::css($config->look('spring'), $config->parts()));
    }

    public function test_the_post_hat_follows_the_avatar_wherever_it_sits(): void
    {
        // MissGamerz, edonline d/339: Nameplate centres the avatar in a wider
        // side panel, and the hat stayed at the panel's top left. It is
        // anchored to the avatar now; the fixed offsets come first, for a
        // browser that drops the anchor() declarations, and are logical so a
        // right-to-left page puts them on the avatar's side.
        $config = new Config(new ArraySettings([]));
        $css = Decorations::css($config->look('christmas'), $config->parts());

        $side = 'html:not(.Festoon-off) .CommentPost .Post-side';
        $head = 'html:not(.Festoon-off) .CommentPost .Post-header';

        $this->assertStringContainsString("$side .Post-avatar,$head .Post-avatar{anchor-name:--festoon-hat}", $css);
        $this->assertStringContainsString("$side::before{inset-inline-start:2px;top:-21px;width:60px;height:36px;inset-inline-start:calc(anchor(start,0px) + 2px);top:calc(anchor(top,0px) - 21px)}", $css);
        $this->assertStringContainsString("$head::before{inset-inline-start:1px;top:-12px;width:30px;height:18px;inset-inline-start:calc(anchor(start,0px) + 1px);top:calc(anchor(top,0px) - 11px)}", $css);
        // Right to left: on a phone the avatar is at the link's right, and the drawing is mirrored.
        $this->assertStringContainsString("$side:dir(rtl)::before,$head:dir(rtl)::before{transform:scaleX(-1)}", $css);
        $this->assertStringNotContainsString('PostUser-name a::before', $css);
    }

    public function test_switched_off_parts_are_left_out(): void
    {
        $config = new Config(new ArraySettings([]));
        $css = Decorations::css($config->look('christmas'), ['colors' => true, 'header' => false, 'effects' => false, 'hats' => false, 'ornaments' => false, 'trims' => false]);

        $this->assertStringNotContainsString('App-header', $css);
        $this->assertStringNotContainsString('Post-side', $css);
        $this->assertStringNotContainsString('Festoon-fall', $css);
    }

    public function test_an_emoji_cannot_break_out_of_the_stylesheet(): void
    {
        $config = new Config(new ArraySettings([
            Config::CUSTOM => json_encode([['id' => 'x', 'name' => 'Camera day', 'ornament' => 'emoji', 'corner' => 'emoji', 'emoji' => "📷\"}</style><b>\n".str_repeat('x', 20)]]),
        ]));
        $look = $config->look('custom-x');
        $css = Decorations::css($look, $config->parts());

        $this->assertSame('📷"}</style><b>xx', $look->get('emoji'));
        $this->assertStringContainsString('.Header-title::after{content:"\\1f4f7 \\22 \\7d \\3c ', $css);
        $this->assertStringNotContainsString('</style>', $css);
        $this->assertSame(1, substr_count($css, 'WelcomeHero::after{transform:none}'));
    }

    public function test_an_empty_emoji_draws_nothing(): void
    {
        $config = new Config(new ArraySettings([
            Config::CUSTOM => json_encode([['id' => 'x', 'name' => 'Day', 'ornament' => 'emoji', 'corner' => 'emoji', 'emoji' => " \t"]]),
        ]));
        $css = Decorations::css($config->look('custom-x'), $config->parts());

        $this->assertStringNotContainsString('Header-title', $css);
        $this->assertStringNotContainsString('WelcomeHero', $css);
    }

    public function test_falling_layer_only_for_falling_effects(): void
    {
        $this->assertStringContainsString('Festoon-fall--snow', InjectFestoon::falling('snow'));
        $this->assertSame('', InjectFestoon::falling('fireworks'));
        $this->assertSame('', InjectFestoon::falling('none'));
    }
}
