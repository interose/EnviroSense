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
        yield ['/gas'];
        yield ['/solar'];
        yield ['/sensors'];
    }

    /**
     * Exactly the navigation item of the current page is highlighted.
     */
    #[DataProvider('pages')]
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
        yield ['/gas/current'];
        yield ['/solar/current'];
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
