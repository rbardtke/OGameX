<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use OGame\Models\User;
use OGame\Services\BannerService;
use OGame\Services\EventRegistry;
use Tests\IsolatedAccountTestCase;

/**
 * The banner beside the planet list: which banners show when events overlap, and the admin page that sets them.
 */
class EventBannersTest extends IsolatedAccountTestCase
{
    private const string IMAGE = '/img/banners/de0dadddb0285ba78b026ce18fc898.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        // Two events: "early" runs from 100 to 300, "late" from 200 to 400.
        foreach (['early' => [100, 300], 'late' => [200, 400]] as $key => [$start, $end]) {
            resolve(EventRegistry::class)->add(
                $key,
                static fn (): string => ucfirst($key),
                static fn (int $time): bool => $time >= $start && $time < $end,
                static fn (): string => '/' . $key,
            );
        }
    }

    protected function tearDown(): void
    {
        $this->service()->reset();
        parent::tearDown();
    }

    private function service(): BannerService
    {
        return resolve(BannerService::class);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function banner(int $id, string $when, array $values = []): array
    {
        return $values + ['id' => $id, 'image' => self::IMAGE, 'when' => $when, 'enabled' => true];
    }

    /**
     * @param array<int, array<string, mixed>> $banners
     */
    private function save(array $banners, string $display = 'rotate'): void
    {
        $this->service()->saveConfig(['display' => $display, 'seconds' => 20, 'banners' => $banners]);
    }

    /**
     * @return array<int, int>
     */
    private function shown(int $time): array
    {
        return array_column($this->service()->current($time), 'id');
    }

    private function makeAdmin(): void
    {
        $this->artisan('ogamex:admin:assign-role', ['username' => $this->currentUsername]);
        $this->be(User::findOrFail($this->currentUserId));
    }

    public function testDefaultIsTheShopBanner(): void
    {
        $this->assertSame([['id' => 1, 'image' => self::IMAGE, 'title' => '', 'url' => '/shop']], $this->service()->current());
        $this->get('/overview')->assertOk()->assertSee('src="' . self::IMAGE . '"', false)->assertDontSee('#TODO=shop');
    }

    public function testOverlappingEventsTakeTurnsInTheSetOrder(): void
    {
        $this->save([$this->banner(1, 'event:late'), $this->banner(2, 'event:early'), $this->banner(3, 'fallback')]);

        $this->assertSame([3], $this->shown(50));
        $this->assertSame([2], $this->shown(150));
        $this->assertSame([1, 2], $this->shown(250));
        $this->assertSame([1], $this->shown(350));
        $this->assertSame([3], $this->shown(400));
    }

    public function testOnlyTheTopmostRunningBannerShows(): void
    {
        $this->save([$this->banner(1, 'event:late'), $this->banner(2, 'event:early'), $this->banner(3, 'fallback')], 'first');

        $this->assertSame([2], $this->shown(150));
        $this->assertSame([1], $this->shown(250));
        $this->assertSame([3], $this->shown(450));
    }

    public function testPickedBannerShowsWhileItRuns(): void
    {
        $this->save([$this->banner(1, 'event:late'), $this->banner(2, 'event:early'), $this->banner(3, 'period')], '2');

        $this->assertSame([2], $this->shown(250));
        $this->assertSame([1, 3], $this->shown(350));
    }

    public function testPeriodOffAndUnknownEventBanners(): void
    {
        $this->save([
            $this->banner(1, 'period', ['start' => 100, 'end' => 200]),
            $this->banner(2, 'event:early', ['enabled' => false]),
            $this->banner(3, 'event:module_is_off'),
        ]);

        $this->assertSame([], $this->shown(99));
        $this->assertSame([1], $this->shown(100));
        $this->assertSame([], $this->shown(200));
        // Kept for when the module is enabled again.
        $this->assertCount(3, $this->service()->config()['banners']);
    }

    public function testLinkDefaultsToTheEventsPage(): void
    {
        $this->save([$this->banner(1, 'event:early'), $this->banner(2, 'event:early', ['link' => 'https://example.com/news']), $this->banner(3, 'event:early', ['link' => 'javascript:alert(1)'])]);

        $this->assertSame(['/early', 'https://example.com/news', '/early'], array_column($this->service()->current(150), 'url'));
        foreach (['//example.com', '/\\example.com', 'example.com', '/a"b'] as $link) {
            $this->assertFalse(BannerService::isLink($link), $link);
        }
    }

    public function testPageShowsEveryRunningBannerOnce(): void
    {
        $this->save([$this->banner(1, 'period', ['title' => 'First <one>', 'link' => '/shop']), $this->banner(2, 'period', ['title' => 'Second'])]);

        $html = (string)$this->get('/overview')->assertOk()->assertSee('First <one>')->assertDontSee('First <one>', false)->getContent();
        $this->assertSame(2, substr_count($html, '<a class="js_eventBanner'));
        $this->assertStringContainsString('var seconds = 20;', $html);
    }

    public function testUniverseRewardsIsRegistered(): void
    {
        $this->assertContains('universe_rewards', resolve(EventRegistry::class)->keys());
        $this->assertStringEndsWith('/universe-rewards', (string)resolve(EventRegistry::class)->url('universe_rewards'));
    }

    public function testOnlyAdminsSetBanners(): void
    {
        $this->post('/admin/banners', ['display' => 'first', 'banners' => []]);

        $this->assertSame('rotate', $this->service()->config()['display']);
        $this->assertNotSame(200, $this->get('/admin/banners')->getStatusCode());
    }

    public function testAdminAddsOrdersAndDeletesBanners(): void
    {
        $this->makeAdmin();
        $this->get('/admin/banners')->assertOk()->assertSee('During the event: Early')->assertSee('Showing now')
            // A double quote inside the onclick attribute would cut the reset question off.
            ->assertDontSee('confirm("', false);

        $this->post('/admin/banners', ['display' => 'rotate', 'seconds' => '30', 'banners' => [
            ['id' => '1', 'image' => self::IMAGE, 'link' => '/shop', 'when' => 'fallback', 'enabled' => '1', 'order' => '20'],
            ['title' => 'New', 'link' => '', 'when' => 'period', 'start' => '2026-01-01T10:00', 'end' => '', 'enabled' => '1', 'order' => '10',
                'upload' => UploadedFile::fake()->image('banner.png', 120, 600)],
        ]])->assertRedirect('/admin/banners')->assertSessionHas('success');

        $config = $this->service()->config();
        $this->assertSame(30, $config['seconds']);
        $this->assertSame([2, 1], array_column($config['banners'], 'id'));
        $this->assertSame(Date::parse('2026-01-01 10:00', (string)config('app.timezone'))->timestamp, $config['banners'][0]['start']);
        $image = $config['banners'][0]['image'];
        $this->assertStringStartsWith('/banner-image/', $image);
        $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/banner-image/missing.png')->assertNotFound();
        $this->get('/admin/banners')->assertOk()->assertSee($image);

        $this->post('/admin/banners', ['display' => 'rotate', 'seconds' => '30', 'banners' => [
            ['id' => '2', 'image' => $image, 'when' => 'period', 'delete' => '1'],
            ['id' => '1', 'image' => self::IMAGE, 'when' => 'fallback', 'enabled' => '1'],
        ]]);
        $this->assertSame([1], array_column($this->service()->config()['banners'], 'id'));
    }

    public function testBadUploadsLinksAndMissingPicturesAreRefused(): void
    {
        $this->makeAdmin();
        $rows = [
            ['title' => 'Script', 'upload' => UploadedFile::fake()->createWithContent('banner.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
            ['title' => 'Large', 'upload' => UploadedFile::fake()->image('banner.jpg')->size(901)],
        ];
        foreach ($rows as $row) {
            $this->post('/admin/banners', ['banners' => [$row]])->assertSessionHasErrors();
        }
        $this->post('/admin/banners', ['banners' => [['image' => self::IMAGE, 'link' => 'javascript:alert(1)']]])->assertSessionHas('error');
        $this->post('/admin/banners', ['banners' => [['title' => 'No picture']]])->assertSessionHas('error');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame('/shop', $this->service()->config()['banners'][0]['link']);
    }

    /**
     * Only the row for a new banner may be empty; an existing banner goes with its Delete box, not with its picture.
     */
    public function testAnExistingBannerWithoutAPictureIsNotDeleted(): void
    {
        $this->makeAdmin();
        $this->save([$this->banner(1, 'fallback'), $this->banner(2, 'event:early')]);

        $this->post('/admin/banners', ['banners' => [
            ['id' => '1', 'image' => self::IMAGE, 'when' => 'fallback', 'enabled' => '1'],
            ['id' => '2', 'image' => '', 'title' => '', 'link' => '', 'when' => 'event:early', 'enabled' => '1'],
        ]])->assertRedirect('/admin/banners')->assertSessionHas('error', __('t_banners.no_image'));
        $this->assertSame([1, 2], array_column($this->service()->config()['banners'], 'id'));

        // The empty row for a new banner is skipped.
        $this->post('/admin/banners', ['banners' => [
            ['id' => '1', 'image' => self::IMAGE, 'when' => 'fallback', 'enabled' => '1'],
            ['image' => '', 'title' => '', 'link' => '', 'when' => 'fallback', 'enabled' => '1'],
        ]])->assertSessionHas('success');
        $this->assertSame([1], array_column($this->service()->config()['banners'], 'id'));
    }
}
