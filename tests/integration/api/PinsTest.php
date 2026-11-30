<?php

namespace Ernestdefoe\Festoon\Tests\integration\api;

use DateTimeImmutable;
use Ernestdefoe\Festoon\Pin\Pin;
use Ernestdefoe\Festoon\Pin\Pinner;
use Ernestdefoe\Festoon\Pin\UnpinOnDisable;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;

/**
 * Christmas is up December 1 to 26 by default (24 days before, 1 after);
 * Winter runs December 21 to March 19.
 */
class PinsTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-sticky', 'ernestdefoe-festoon');
        $this->setting('ernestdefoe-festoon.timezone', 'UTC');

        $discussion = fn (int $id, bool $sticky = false, ?string $hidden = null) => [
            'id' => $id, 'title' => "Discussion $id", 'slug' => "discussion-$id", 'created_at' => '2026-01-01 00:00:00', 'user_id' => 1,
            'first_post_id' => $id, 'comment_count' => 1, 'is_sticky' => $sticky, 'hidden_at' => $hidden,
        ];

        $this->prepareDatabase([
            'users' => [$this->normalUser()],
            'discussions' => [$discussion(1), $discussion(2, true), $discussion(3), $discussion(4, false, '2026-01-02 00:00:00')],
            'posts' => array_map(fn ($id) => ['id' => $id, 'discussion_id' => $id, 'created_at' => '2026-01-01 00:00:00', 'user_id' => 1, 'type' => 'comment', 'content' => '<t><p>Hi</p></t>', 'number' => 1], [1, 2, 3, 4]),
        ]);
    }

    /** @param array<string, array<string, mixed>> $looks */
    private function looks(array $looks): void
    {
        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('ernestdefoe-festoon.looks', json_encode($looks));
    }

    private function sync(string $day): array
    {
        return $this->app()->getContainer()->make(Pinner::class)->sync(new DateTimeImmutable($day));
    }

    private function sticky(int $id): bool
    {
        return (bool) Discussion::query()->whereKey($id)->value('is_sticky');
    }

    private function moderate(int $id, bool $sticky): void
    {
        $response = $this->send($this->request('PATCH', "/api/discussions/$id", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'discussions', 'id' => (string) $id, 'attributes' => ['isSticky' => $sticky]]],
        ]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    public function test_pins_while_the_occasion_is_up_and_unpins_after_without_an_event_post(): void
    {
        $this->looks(['christmas' => ['pin' => 1]]);

        $this->assertSame(['pinned' => [], 'unpinned' => []], $this->sync('2026-11-30'));
        $this->assertFalse($this->sticky(1));

        $this->assertSame(['pinned' => [1], 'unpinned' => []], $this->sync('2026-12-01'));
        $this->assertTrue($this->sticky(1));
        $this->assertSame(['pinned' => [], 'unpinned' => []], $this->sync('2026-12-10'), 'running again changes nothing');

        $this->assertSame(['pinned' => [], 'unpinned' => [1]], $this->sync('2026-12-27'));
        $this->assertFalse($this->sticky(1));
        $this->assertSame(0, Pin::query()->count());

        // No "stickied" post naming a person who never did it.
        $this->assertSame(0, $this->database()->table('posts')->where('type', 'discussionStickied')->count());
    }

    public function test_recurs_next_year(): void
    {
        $this->looks(['christmas' => ['pin' => 1]]);

        $this->sync('2026-12-05');
        $this->sync('2027-01-05');
        $this->assertFalse($this->sticky(1));
        $this->assertSame(['pinned' => [1], 'unpinned' => []], $this->sync('2027-12-05'));
    }

    public function test_a_discussion_already_pinned_by_hand_is_never_touched(): void
    {
        $this->looks(['christmas' => ['pin' => 2]]);

        $this->assertSame([], $this->sync('2026-12-05')['pinned']);
        $this->assertTrue(Pin::query()->findOrFail(2)->released);

        $this->assertSame([], $this->sync('2026-12-27')['unpinned']);
        $this->assertTrue($this->sticky(2), 'still pinned, as the moderator left it');
    }

    public function test_a_moderator_who_unpins_or_repins_during_the_occasion_takes_it_over(): void
    {
        $this->looks(['christmas' => ['pin' => 1]]);
        $this->sync('2026-12-05');

        $this->moderate(1, false);
        // The moderator's own action keeps its event post.
        $this->assertSame(1, $this->database()->table('posts')->where('type', 'discussionStickied')->count());
        $this->sync('2026-12-06');
        $this->assertFalse($this->sticky(1), 'not pinned again after a moderator unpinned it');

        $this->moderate(1, true);
        $this->sync('2026-12-27');
        $this->assertTrue($this->sticky(1), 'a moderator pinned it, so the end of the occasion leaves it');

    }

    public function test_changing_the_discussion_or_removing_the_occasion_mid_run(): void
    {
        $this->looks(['christmas' => ['pin' => 1]]);
        $this->sync('2026-12-05');

        $this->looks(['christmas' => ['pin' => 3]]);
        $this->assertSame(['pinned' => [3], 'unpinned' => [1]], $this->sync('2026-12-06'));

        $this->looks(['christmas' => ['pin' => 3, 'enabled' => false]]);
        $this->assertSame(['pinned' => [], 'unpinned' => [3]], $this->sync('2026-12-07'));

        // An occasion of the admin's own that is deleted.
        $settings = $this->app()->getContainer()->make(SettingsRepositoryInterface::class);
        $settings->set('ernestdefoe-festoon.custom', json_encode([['id' => 'club', 'name' => 'Club day', 'from' => '12-01', 'to' => '12-31', 'pin' => 1]]));
        $this->assertSame([1], $this->sync('2026-12-08')['pinned']);
        $settings->set('ernestdefoe-festoon.custom', '[]');
        $this->assertSame([1], $this->sync('2026-12-09')['unpinned']);

        // Festoon switched off forum-wide lets go too.
        $this->looks(['christmas' => ['pin' => 3]]);
        $this->sync('2026-12-10');
        $settings->set('ernestdefoe-festoon.enabled', '0');
        $this->assertSame([3], $this->sync('2026-12-11')['unpinned']);
    }

    public function test_a_deleted_or_hidden_discussion(): void
    {
        $this->looks(['christmas' => ['pin' => 1], 'winter' => ['pin' => 4]]);
        $this->sync('2026-12-22');
        $this->assertFalse($this->sticky(4), 'a hidden discussion is not pinned');

        Discussion::query()->whereKey(1)->delete();
        $this->assertSame(['pinned' => [], 'unpinned' => []], $this->sync('2026-12-23'));
        $this->assertSame(0, Pin::query()->whereKey(1)->count(), 'its claim goes with it');
    }

    public function test_two_occasions_sharing_a_discussion_keep_it_until_the_last_ends(): void
    {
        $this->looks(['christmas' => ['pin' => 1], 'winter' => ['pin' => 1]]);

        $this->assertSame([1], $this->sync('2026-12-05')['pinned']);
        $this->assertSame([], $this->sync('2026-12-27')['unpinned'], 'Christmas is over, Winter still wants it');
        $this->assertSame('winter', Pin::query()->findOrFail(1)->look_id);
        $this->assertTrue($this->sticky(1));
        $this->assertSame([1], $this->sync('2027-03-20')['unpinned']);
    }

    public function test_the_day_is_the_forums_day(): void
    {
        $this->looks(['christmas' => ['pin' => 1]]);
        $this->sync('2026-12-20');
        $instant = '2026-12-26T12:00:00+00:00';

        // December 26 in Pago Pago (UTC-11): Christmas is still up.
        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('ernestdefoe-festoon.timezone', 'Pacific/Pago_Pago');
        $this->assertSame([], $this->sync($instant)['unpinned']);

        // Already December 27 in Kiritimati (UTC+14): it is over.
        $this->app()->getContainer()->make(SettingsRepositoryInterface::class)->set('ernestdefoe-festoon.timezone', 'Pacific/Kiritimati');
        $this->assertSame([1], $this->sync($instant)['unpinned']);
    }

    public function test_turning_festoon_off_unpins_only_what_it_pinned(): void
    {
        $this->looks(['christmas' => ['pin' => 1], 'winter' => ['pin' => 2]]);
        $this->sync('2026-12-22');

        $container = $this->app()->getContainer();
        (new UnpinOnDisable())->onDisable($container, $container->make(ExtensionManager::class)->getExtension('ernestdefoe-festoon'));

        $this->assertFalse($this->sticky(1));
        $this->assertTrue($this->sticky(2), 'pinned by hand, left alone');
        $this->assertSame(0, Pin::query()->count());
    }

    public function test_the_scheduler_runs_it_every_five_minutes(): void
    {
        $scheduled = $this->app()->getContainer()->make('flarum.console.scheduled');

        $this->assertContains(\Ernestdefoe\Festoon\Pin\SyncPins::class, array_column($scheduled, 'command'));
    }
}
