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
                    if (preg_match('/(App-header|App-navigation|WelcomeHero|Post-side|PostUser-name|Bespoke-widget|FofWidgets|PostStream-item|Header-title|newDiscussion|SplitDropdown)/', $selector)) {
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
        // fixed top bar across the first notifications. There the page starts
        // below a band of the page's own background that holds the garland.
        $config = new Config(new ArraySettings([]));
        $css = Decorations::css($config->look('christmas'), $config->parts());
        $phone = substr($css, (int) strpos($css, '@media (max-width:767.98px){html:not(.Festoon-off) .App-navigation::after{height:28px'));

        $this->assertStringContainsString('.App-navigation::after{height:28px;background-size:611px 28px;background-color:var(--body-bg)}', $phone);
        $this->assertStringContainsString('html:not(.Festoon-off) .App-content{padding-top:28px}}', $phone);
        // The phone rule comes after the shorthand that would reset its size.
        $this->assertGreaterThan(strpos($css, '.App-navigation::after{background:url('), strpos($css, 'background-size:611px 28px'));
        // No garland, no band and no room made for one.
        $this->assertStringNotContainsString('App-content', Decorations::css($config->look('spring'), $config->parts()));
    }

    public function test_falling_things_can_be_fainter_and_kept_to_the_sides(): void
    {
        // dutchbavarian, Discuss p271314: snow about half as strong, and only beside the discussions.
        $css = fn (array $changes, string $id = 'christmas') => Decorations::css(
            (new Config(new ArraySettings([Config::LOOKS => json_encode([$id => $changes])])))->look($id),
            (new Config(new ArraySettings([])))->parts()
        );

        $plain = $css([]);
        $this->assertStringNotContainsString('mask-image', $plain);
        $this->assertDoesNotMatchRegularExpression('/\.Festoon-fall\{opacity:/', $plain);

        $this->assertStringContainsString('html:not(.Festoon-off) .Festoon-fall{opacity:0.5}', $css(['strength' => 's50']));
        $this->assertStringContainsString('html:not(.Festoon-off) .Festoon-fall{opacity:0.25}', $css(['strength' => 's25']));
        $this->assertStringNotContainsString('.Festoon-fall{opacity', $css(['strength' => '0}body{x']));

        $sides = $css(['area' => 'sides']);
        $this->assertStringContainsString('.Festoon-fall{--festoon-column:100vw;-webkit-mask-image:linear-gradient(90deg,#000 calc(50% - var(--festoon-column)/2 - 24px),transparent calc(50% - var(--festoon-column)/2)', $sides);
        $this->assertStringContainsString('@media (min-width:1100px){html:not(.Festoon-off) .Festoon-fall{--festoon-column:min(var(--container-hd,1200px),100vw)}}', $sides);
        $this->assertStringContainsString('--container-xxl,1500px', $sides);

        // Nothing falls on a fireworks day or with no effect, so no rules for it.
        $this->assertStringNotContainsString('mask-image', $css(['area' => 'sides', 'strength' => 's50'], 'july4'));
        $this->assertStringNotContainsString('mask-image', $css(['area' => 'sides', 'effect' => 'none']));
        // Effects switched off: none of it.
        $off = Decorations::css((new Config(new ArraySettings([Config::LOOKS => json_encode(['christmas' => ['area' => 'sides']])])))->look('christmas'), ['effects' => false] + (new Config(new ArraySettings([])))->parts());
        $this->assertStringNotContainsString('Festoon-fall', $off);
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
