<?php

namespace Modules\MobileLayout\Tests\Feature;

use Modules\MobileLayout\Services\MobileAssets;
use OGame\Services\ModuleSlotService;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * With the module on, the game and login pages get the viewport tag, the joined stylesheet and the script.
 */
class MobileLayoutTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    protected function moduleStatuses(): array
    {
        return ['MobileLayout' => true];
    }

    protected function setUp(): void
    {
        ModuleSlotService::resetSlots();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        ModuleSlotService::resetSlots();
        parent::tearDown();
    }

    public function testGamePageGetsViewportStylesheetAndScript(): void
    {
        $response = $this->get('/overview');

        $response->assertStatus(200);
        $response->assertSee('name="viewport" id="ogx-viewport"', false);
        $response->assertSee(MobileAssets::url('ingame', 'css'), false);
        $response->assertSee(MobileAssets::url('ingame', 'js'), false);
        $response->assertSee('window.OGXMobileText', false);
    }

    public function testAssetsAreServedWithoutLoginAndJoinedInOrder(): void
    {
        auth()->logout();

        $css = $this->get('/mobile-layout/ingame.css');
        $css->assertStatus(200);
        $css->assertHeader('Content-Type', 'text/css; charset=utf-8');
        $body = (string) $css->getContent();
        $this->assertStringContainsString('/* 00-base.css */', $body);
        $this->assertLessThan(strpos($body, '/* 10-frame.css */'), strpos($body, '/* 00-base.css */'));

        $js = $this->get('/mobile-layout/ingame.js');
        $js->assertStatus(200);
        $this->assertStringContainsString('window.OGXMobile = OGXMobile', (string) $js->getContent());

        $this->get('/mobile-layout/outgame.css')->assertStatus(200);
        $this->get('/mobile-layout/other.css')->assertStatus(404);
    }

    public function testUnchangedAssetsAnswerNotModified(): void
    {
        $etag = '"' . MobileAssets::version('ingame', 'css') . '"';

        $this->get('/mobile-layout/ingame.css', ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function testEveryStyleRuleIsLimitedToPhoneWidths(): void
    {
        foreach (['ingame', 'outgame'] as $area) {
            foreach (MobileAssets::files($area, 'css') as $file) {
                $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file));
                $depth = 0;
                $offset = 0;
                // Walk top-level blocks: each must be an @media rule whose every query caps max-width at 899 px
                // (or the >= 900 px hide rule), so desktop browsers never match it.
                while (preg_match('~\S~', $css, $m, PREG_OFFSET_CAPTURE, $offset)) {
                    $start = $m[0][1];
                    $brace = strpos($css, '{', $start);
                    $this->assertNotFalse($brace, basename($file) . ': unterminated rule');
                    $prelude = trim(substr($css, $start, $brace - $start));
                    // Every comma-separated query must itself cap the width at 899 px or less.
                    $phoneOnly = str_starts_with($prelude, '@media');
                    foreach (explode(',', substr($prelude, 6)) as $query) {
                        $phoneOnly = $phoneOnly
                            && preg_match('~max-width:\s*(\d+)px~', $query, $width) === 1
                            && (int) $width[1] <= 899;
                    }
                    $desktopHide = preg_match('~^@media\s*\(min-width:\s*900px\)~', $prelude) === 1;
                    $this->assertTrue(
                        $phoneOnly || $desktopHide,
                        basename($file) . ': top-level rule outside a phone media query: ' . $prelude
                    );
                    $depth = 0;
                    for ($i = $brace, $n = strlen($css); $i < $n; $i++) {
                        if ($css[$i] === '{') {
                            $depth++;
                        } elseif ($css[$i] === '}') {
                            $depth--;
                            if ($depth === 0) {
                                break;
                            }
                        }
                    }
                    $offset = $i + 1;
                }
            }
        }
    }
}
