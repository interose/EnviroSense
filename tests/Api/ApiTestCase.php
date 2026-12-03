<?php

namespace App\Tests\Api;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base class for API tests. Uses the API token created by App\DataFixtures\AppFixtures.
 */
abstract class ApiTestCase extends WebTestCase
{
    protected const TOKEN = 'b8d50f223c311b744603c5c0a71a51af4f8df68a352ed83066dfe731a58869ac1d757e8e5b7c2c82fbe4a049ad569e55831037587dbefb40aa88f1b2';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function post(string $uri, string $body, ?string $token = self::TOKEN): void
    {
        $server = null === $token ? [] : ['HTTP_Authorization' => 'Bearer '.$token];
        $this->client->request('POST', $uri, [], [], $server, $body);
    }

    protected function postJson(string $uri, array $payload): void
    {
        $this->post($uri, json_encode($payload, JSON_THROW_ON_ERROR));
    }

    protected function db(): Connection
    {
        return static::getContainer()->get('doctrine')->getConnection();
    }
}
