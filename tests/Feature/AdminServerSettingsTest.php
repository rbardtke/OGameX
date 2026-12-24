<?php

namespace Tests\Feature;

use DOMDocument;
use OGame\Models\Setting;
use OGame\Models\User;
use OGame\Services\ItemService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedAccountTestCase;

/**
 * Saving the admin server settings page: all fields or none, and what the form cannot show is kept.
 */
class AdminServerSettingsTest extends IsolatedAccountTestCase
{
    /**
     * @var array<string, string>
     */
    private array $before = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->before = Setting::query()->pluck('value', 'key')->all();
        User::findOrFail($this->currentUserId)->assignRole('admin');
    }

    protected function tearDown(): void
    {
        Setting::query()->whereNotIn('key', array_keys($this->before))->delete();
        foreach ($this->before as $key => $value) {
            Setting::query()->where('key', $key)->update(['value' => $value]);
        }
        parent::tearDown();
    }

    /**
     * The page's own form as a browser sends it.
     *
     * @return array<string, mixed>
     */
    private function form(): array
    {
        $document = new DOMDocument();
        @$document->loadHTML((string)$this->get(route('admin.serversettings.index'))->assertOk()->getContent());
        $form = [];
        foreach ($document->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            if ($name === '' || str_contains($name, '[') || ($input->getAttribute('type') === 'checkbox' && !$input->hasAttribute('checked'))) {
                continue;
            }
            $form[$name] = $input->getAttribute('value');
        }
        foreach ($document->getElementsByTagName('select') as $select) {
            $form[$select->getAttribute('name')] = $select->getAttribute('data-value');
        }

        return $form;
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function badValues(): array
    {
        return [
            'empty speed' => ['economy_speed', '', 'Economy speed'],
            'no fleet speed' => ['fleet_speed_peaceful', '0', 'Peaceful fleet speed'],
            'no planet for new players' => ['registration_planet_amount', '0', 'Amount of planets'],
            'Dark Matter all the time' => ['dark_matter_regen_period', '0', 'Dark Matter regeneration period'],
            'text' => ['basic_income_metal', 'many', 'Basic metal income'],
            'a comma' => ['combat_debris_field_limit', '0,25', 'Reaper debris harvest limit'],
            'the last number of the form' => ['number_of_galaxies', '', 'Number of galaxies'],
        ];
    }

    #[DataProvider('badValues')]
    public function testABadFieldIsNamedAndNothingIsSaved(string $field, string $value, string $label): void
    {
        $form = [...$this->form(), 'universe_name' => 'Half saved', 'research_speed' => '77', $field => $value];
        $stored = Setting::query()->orderBy('key')->pluck('value', 'key')->all();

        $this->from(route('admin.serversettings.index'))->post(route('admin.serversettings.update'), $form)
            ->assertRedirect(route('admin.serversettings.index'));

        $this->assertSame($stored, Setting::query()->orderBy('key')->pluck('value', 'key')->all());
        $this->get(route('admin.serversettings.index'))->assertOk()->assertSeeInOrder(['class="alert"', $label, 'field'], false);
    }

    /**
     * 0 is a real choice for these.
     */
    public function testZeroIsSavedWhereItMeansSomething(): void
    {
        $zero = ['basic_income_metal', 'dark_matter_bonus', 'debris_field_from_ships', 'maximum_moon_chance', 'planet_relocation_cost',
            'planet_relocation_duration', 'alliance_cooldown_days', 'wreck_field_min_resources_loss', 'expedition_weight_pirates'];

        $this->post(route('admin.serversettings.update'), [...$this->form(), ...array_fill_keys($zero, '0')])->assertSessionHasNoErrors();

        foreach ($zero as $field) {
            $this->assertSame('0', Setting::query()->where('key', $field)->value('value'), $field);
        }
    }

    /**
     * An item of a disabled module is not on the form, so unticking cannot be meant.
     */
    public function testAuctionItemsOfADisabledModuleStayInThePool(): void
    {
        $known = array_slice(array_keys(ItemService::items()), 0, 2);
        $disabled = str_repeat('ab', 20);
        resolve(SettingsService::class)->set('auction_items', (string)json_encode([...$known, $disabled]));

        $this->post(route('admin.serversettings.update'), [...$this->form(), 'auction_items_present' => '1', 'auction_items' => [$known[0]]])
            ->assertSessionHasNoErrors();

        $this->assertSame([$known[0], $disabled], json_decode((string)Setting::query()->where('key', 'auction_items')->value('value'), true));
    }
}
