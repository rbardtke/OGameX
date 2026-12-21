<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use OGame\Models\Resources;
use Tests\IsolatedAccountTestCase;

/**
 * The planet bar's construction icon follows each listed planet's own building queue (looked up for all planets at
 * once).
 */
class SidebarConstructionIconTest extends IsolatedAccountTestCase
{
    public function test_construction_icon_shows_only_on_the_planet_that_is_building(): void
    {
        $secondPlanet = $this->secondPlanetService;
        if ($secondPlanet === null) {
            $this->fail('Second planet not found.');
        }

        $this->planetAddResources(new Resources(10000, 10000, 0, 0));
        $this->addResourceBuildRequest('metal_mine');

        $response = $this->get('/overview');
        $response->assertStatus(200);
        $html = (string)$response->getContent();

        $this->assertTrue($this->sidebarPlanetHasConstructionIcon($html, $this->planetService->getPlanetId()));
        $this->assertFalse($this->sidebarPlanetHasConstructionIcon($html, $secondPlanet->getPlanetId()));
    }

    public function test_no_construction_icon_without_a_building_queue(): void
    {
        $response = $this->get('/overview');
        $response->assertStatus(200);

        $this->assertFalse($this->sidebarPlanetHasConstructionIcon((string)$response->getContent(), $this->planetService->getPlanetId()));
    }

    private function sidebarPlanetHasConstructionIcon(string $html, int $planetId): bool
    {
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query(
            "//div[contains(concat(' ', normalize-space(@class), ' '), ' smallplanet ') and @data-planet-id='{$planetId}']//a[contains(concat(' ', normalize-space(@class), ' '), ' constructionIcon ')]"
        );

        return $nodes !== false && $nodes->length > 0;
    }
}
