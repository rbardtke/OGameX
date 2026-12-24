<?php

namespace Tests\Feature;

use OGame\Models\Alliance;
use OGame\Models\AllianceMember;
use OGame\Models\AllianceRank;
use OGame\Models\Message;
use OGame\Models\User;
use OGame\Services\AllianceService;
use Tests\IsolatedAccountTestCase;

/**
 * Texts written by players (applications, broadcasts, union and alliance names, alliance texts) are printed as text,
 * while the game's own links and BBCode keep working.
 */
class PlayerWrittenTextTest extends IsolatedAccountTestCase
{
    private const string MARKUP = '<img src=x onerror=alert(1)>';

    private const string ESCAPED = '&lt;img src=x onerror=alert(1)&gt;';

    /**
     * @param array<string, mixed> $params
     */
    private function giveMessage(string $key, array $params): void
    {
        $message = new Message();
        $message->user_id = $this->currentUserId;
        $message->key = $key;
        $message->params = $params;
        $message->save();
    }

    private function messages(string $tab, string $subtab): string
    {
        return (string)$this->get('/ajax/messages?tab=' . $tab . '&subtab=' . $subtab)->assertOk()->getContent();
    }

    private function createAlliance(string $name = 'A & B <u>x</u>'): Alliance
    {
        return resolve(AllianceService::class)->createAlliance($this->currentUserId, 'T' . substr(md5(uniqid('', true)), 0, 6), $name);
    }

    public function testApplicationMessage(): void
    {
        $founder = $this->currentUserId;
        $alliance = $this->createAlliance();
        $applicant = User::factory()->create();
        resolve(AllianceService::class)->applyToAlliance($applicant->id, $alliance->id, self::MARKUP . "\nTom & Ann [b]bold[/b]\n[coordinates]1:2:3[/coordinates]");
        $this->assertSame(1, Message::where('user_id', $founder)->where('key', 'alliance_application_received')->count());

        $html = $this->messages('communication', 'information');
        $this->assertStringNotContainsString(self::MARKUP, $html);
        $this->assertStringContainsString(self::ESCAPED . '<br />Tom &amp; Ann <strong style="font-weight:bold">bold</strong><br /><a href=', $html);
        $this->assertStringContainsString($applicant->username, $html);
    }

    public function testBroadcast(): void
    {
        $alliance = $this->createAlliance();
        $member = User::factory()->create(['alliance_id' => $alliance->id]);
        AllianceMember::create(['alliance_id' => $alliance->id, 'user_id' => $member->id, 'rank_id' => null, 'joined_at' => now()]);
        resolve(AllianceService::class)->sendBroadcastMessage(
            $alliance->id,
            $this->currentUserId,
            self::MARKUP . '[color=#ff0000]red[/color] [url=https://example.com/?a=1&b=2]site[/url] [url=javascript:alert(1)]no[/url]',
            ['-1'],
        );

        $message = Message::where('user_id', $member->id)->where('key', 'alliance_broadcast')->firstOrFail();
        $this->giveMessage('alliance_broadcast', $message->params ?? []);
        $html = $this->messages('communication', 'messages');
        $this->assertStringNotContainsString(self::MARKUP, $html);
        $this->assertStringContainsString(self::ESCAPED . '<span style="color:#ff0000">red</span>', $html);
        $this->assertStringContainsString('<a href="https://example.com/?a=1&amp;b=2" target="_blank"', $html);
        $this->assertStringNotContainsString('href="javascript:alert', $html);
    }

    /**
     * The sender's name of an admin is stored with the game's span: HTML in a body, only the name in plain texts.
     */
    public function testAdminNameInMessages(): void
    {
        $admin = '<span class="status_abbr_admin">Boss</span>';
        $this->giveMessage('alliance_broadcast', ['sender_name' => $admin, 'alliance_tag' => 'A&B', 'message' => 'hello']);
        $html = $this->messages('communication', 'messages');
        $this->assertStringContainsString('<span class="msg_sender">Boss</span>', $html);
        $this->assertStringContainsString('[A&amp;B] Alliance broadcast from Boss', $html);

        $this->giveMessage('moon_destroyed', ['moon_name' => 'Moon', 'moon_coords' => '[coordinates]1:2:3[/coordinates]', 'attacker_name' => $admin]);
        $this->giveMessage('missile_defense_report', ['attacker_name' => $admin, 'planet_name' => self::MARKUP, 'planet_coords' => '1:2:3']);
        $this->giveMessage('moon_destroyed', ['moon_name' => self::MARKUP, 'moon_coords' => '', 'attacker_name' => '<span class="status_abbr_admin">' . self::MARKUP . '</span>']);
        $html = $this->messages('fleets', 'other') . $this->messages('fleets', 'combat_reports');
        $this->assertStringContainsString('belonging to ' . $admin . '!', $html);
        $this->assertStringContainsString('interplanetary missiles from <b>' . $admin . '</b>', $html);
        $this->assertStringContainsString('[1:2:3]</a>', $html);
        $this->assertStringNotContainsString(self::MARKUP, $html);
    }

    public function testUnionName(): void
    {
        $this->giveMessage('fleet_union_invite', ['sender_name' => 'Tom', 'union_name' => 'A & B' . self::MARKUP, 'target_player' => 'Ann', 'target_coords' => '1:2:3', 'arrival_time' => '01.01.2030']);

        $html = $this->messages('fleets', 'transport');
        $this->assertStringNotContainsString(self::MARKUP, $html);
        $this->assertStringContainsString('invited you to mission A &amp; B' . self::ESCAPED . ' against Ann', $html);
    }

    public function testAllianceTextsAndHomepage(): void
    {
        $alliance = $this->createAlliance();
        $text = '[b]Hi[/b] A & B ' . self::MARKUP . '[url=https://example.com/"onclick="x]link[/url] [url=javascript:alert(1)]no[/url]';
        $alliance->update(['external_text' => $text, 'internal_text' => $text, 'homepage_url' => "javascript:alert(1)//'\\"]);

        $info = (string)$this->get('/alliance/info/' . $alliance->id)->assertOk()->getContent();
        $overview = (string)$this->get('/ajax/alliance/overview')->assertOk()->json('content')['alliance/alliance_overview'];
        foreach ([$info, $overview] as $html) {
            $this->assertStringContainsString('<strong style="font-weight:bold">Hi</strong> A &amp; B ' . self::ESCAPED, $html);
            $this->assertStringContainsString('<a href="https://example.com/&quot;onclick=&quot;x" target="_blank"', $html);
            $this->assertStringContainsString('[url=javascript:alert(1)]no[/url]', $html);
            $this->assertStringNotContainsString(self::MARKUP, $html);
            $this->assertStringNotContainsString('href="javascript:alert', $html);
            // The page must not turn the escaped text back into HTML.
            $this->assertStringNotContainsString('buddyBBCodeParser', $html);
            $this->assertStringContainsString('A &amp; B &lt;u&gt;x&lt;/u&gt;', $html);
        }
        $this->assertStringContainsString('var allyHome = "javascript:alert(1)\/\/\u0027\\\\";', $info);

        $alliance->update(['homepage_url' => 'https://example.com/?a=1&b=2']);
        $overview = (string)$this->get('/ajax/alliance/overview')->assertOk()->json('content')['alliance/alliance_overview'];
        $this->assertStringContainsString('<a href="https://example.com/?a=1&amp;b=2" target="_blank"', $overview);
    }

    /**
     * The page shows the answer to assigning a rank as HTML.
     */
    public function testRankNameInAnswer(): void
    {
        $alliance = $this->createAlliance();
        $rank = AllianceRank::create(['alliance_id' => $alliance->id, 'rank_name' => '<b>A & B</b>', 'permissions' => [], 'sort_order' => 1]);
        $member = User::factory()->create(['alliance_id' => $alliance->id]);
        AllianceMember::create(['alliance_id' => $alliance->id, 'user_id' => $member->id, 'rank_id' => null, 'joined_at' => now()]);

        $this->post('/alliance/members/assign-rank', ['user_id' => $member->id, 'rank_id' => $rank->id])
            ->assertOk()
            ->assertJsonPath('message', __('t_ingame.alliance.msg_rank_assigned_to', ['name' => '&lt;b&gt;A &amp; B&lt;/b&gt;']));
    }
}
