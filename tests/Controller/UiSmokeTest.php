<?php

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Every UI page renders without errors, also on an (almost) empty database.
 */
class UiSmokeTest extends WebTestCase
{
    public function testLoginPageIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    public function testDashboardRequiresLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        $this->assertResponseRedirects('/login');
    }

    public function testLoginWithFixtureUser(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/login');

        $form = $crawler->filter('form')->form();
        $form['_username'] = 'Testuser';
        $form['_password'] = 'Testpassword';
        $client->submit($form);

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    #[DataProvider('pages')]
    public function testPageRenders(string $uri): void
    {
        $client = $this->loggedInClient();
        $client->request('GET', $uri);

        $this->assertResponseIsSuccessful();
    }

    public static function pages(): iterable
    {
        yield ['/'];
        yield ['/power'];
        yield ['/photovoltaics'];
        yield ['/anker'];
        yield ['/gas'];
        yield ['/solar'];
        yield ['/sensors'];
    }

    /**
     * Exactly the navigation item of the current page is highlighted.
     */
    /**
     * feat/alex: the navigation only contains dashboard, power and anker.
     */
    public static function navigationPages(): iterable
    {
        yield ['/'];
        yield ['/power'];
        yield ['/anker'];
    }

    #[DataProvider('navigationPages')]
    public function testNavigationHighlightsCurrentPage(string $uri): void
    {
        $client = $this->loggedInClient();
        $crawler = $client->request('GET', $uri);

        $active = $crawler->filter('nav li.nav-item.active a.nav-link');
        $this->assertCount(1, $active);
        $this->assertSame($uri, parse_url($active->attr('href'), PHP_URL_PATH));
    }

    #[DataProvider('liveDataEndpoints')]
    public function testLiveDataEndpointReturnsJson(string $uri): void
    {
        $client = $this->loggedInClient();
        $client->request('GET', $uri);

        $this->assertResponseIsSuccessful();
        $this->assertJson($client->getResponse()->getContent());
    }

    public static function liveDataEndpoints(): iterable
    {
        yield ['/power/current'];
        yield ['/photovoltaics/current'];
        yield ['/anker/current'];
        yield ['/gas/current'];
        yield ['/solar/current'];
    }

    public function testAnkerPageShowsLatestReadingAndToday(): void
    {
        $client = $this->loggedInClient();
        $db = static::getContainer()->get('doctrine')->getConnection();
        $db->executeStatement('DELETE FROM anker_hourly');
        $db->executeStatement('DELETE FROM anker_daily WHERE date = CURDATE()');
        $db->executeStatement('INSERT INTO anker_hourly (ts, solar_power, home_load, battery_charge_power, battery_discharge_power, grid_to_home, solar_to_grid, battery_soc, battery_energy) VALUES (NOW() - INTERVAL 5 MINUTE, 1234, 456, 0, 0, 0, 778, 64, 4300)');
        $db->executeStatement('INSERT INTO anker_daily (date, battery_discharge, home_usage, grid_to_home, solar_production, battery_charge, solar_to_grid, battery_percentage, solar_percentage, solar_to_home, battery_to_home, grid_to_battery) VALUES (CURDATE(), 300, 600, 60, 800, 400, 160, 0, 0, 240, 300, 0)');

        try {
            $crawler = $client->request('GET', '/anker');

            $this->assertResponseIsSuccessful();
            $tiles = $crawler->filter('.dashboard-item')->each(fn ($tile) => preg_replace('/\s+/', ' ', trim($tile->text())));
            $this->assertSame(['1234 W Solar', '456 W House', '64 % Battery', '778 W To grid'], $tiles);
            $this->assertSelectorTextContains('.anker-as-of', '4,3 kWh stored · as of');
            $this->assertSelectorTextContains('.anker-autarky', '90 % self-sufficient');

            $client->request('GET', '/anker/current');
            $series = json_decode($client->getResponse()->getContent(), true)['series'];
            $this->assertCount(1, $series);
            $this->assertEquals(1234, $series[0]['solar_power']);
        } finally {
            $db->executeStatement('DELETE FROM anker_hourly');
            $db->executeStatement('DELETE FROM anker_daily WHERE date = CURDATE()');
        }
    }

    public function testDashboardShowsBatteryTiles(): void
    {
        $client = $this->loggedInClient();
        $db = static::getContainer()->get('doctrine')->getConnection();
        $db->executeStatement('DELETE FROM anker_hourly');
        $db->executeStatement('DELETE FROM anker_daily WHERE date = CURDATE()');

        try {
            // feat/alex: tiles are shown with 0 before the first reading
            $crawler = $client->request('GET', '/');
            $tiles = $crawler->filter('.dashboard-item')->each(fn ($tile) => preg_replace('/\s+/', ' ', trim($tile->text())));
            $this->assertContains('0 W Solar', $tiles);
            $this->assertContains('0 % Charged', $tiles);
            $this->assertContains('0 % Self-sufficient', $tiles);

            $db->executeStatement('INSERT INTO anker_hourly (ts, solar_power, home_load, battery_charge_power, battery_discharge_power, grid_to_home, solar_to_grid, battery_soc, battery_energy) VALUES (NOW(), 321, 0, 0, 0, 0, 0, 57, 0)');
            $db->executeStatement('INSERT INTO anker_daily (date, battery_discharge, home_usage, grid_to_home, solar_production, battery_charge, solar_to_grid, battery_percentage, solar_percentage) VALUES (CURDATE(), 0, 400, 100, 0, 0, 0, 0, 0)');
            $crawler = $client->request('GET', '/');

            $tiles = $crawler->filter('.dashboard-item')->each(fn ($tile) => preg_replace('/\s+/', ' ', trim($tile->text())));
            $this->assertContains('321 W Solar', $tiles);
            $this->assertContains('57 % Charged', $tiles);
            $this->assertContains('75 % Self-sufficient', $tiles);
        } finally {
            $db->executeStatement('DELETE FROM anker_hourly');
            $db->executeStatement('DELETE FROM anker_daily WHERE date = CURDATE()');
        }
    }

    public function testManifest(): void
    {
        $client = static::createClient();
        $client->request('GET', '/manifest.json');

        $this->assertResponseIsSuccessful();
        $manifest = json_decode($client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('name', $manifest);
        $this->assertNotEmpty($manifest['icons'] ?? []);
    }

    private function loggedInClient(): KernelBrowser
    {
        $client = static::createClient();
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'Testuser']);
        $client->loginUser($user);

        return $client;
    }
}
