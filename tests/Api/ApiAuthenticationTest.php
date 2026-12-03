<?php

namespace App\Tests\Api;

use App\Entity\ApiToken;
use App\Entity\User;

class ApiAuthenticationTest extends ApiTestCase
{
    public function testRequestWithoutTokenIsNotAccepted(): void
    {
        $this->post('/api/gas/add', '', null);

        $this->assertResponseRedirects('/login');
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->post('/api/gas/add', '', 'not-a-valid-token');

        $this->assertResponseStatusCodeSame(401);
    }

    public function testEmptyTokenIsRejected(): void
    {
        $this->client->request('POST', '/api/gas/add', [], [], ['HTTP_Authorization' => 'Bearer ']);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $user = $em->getRepository(User::class)->findOneBy(['username' => 'Testuser']);

        $token = (new ApiToken($user))
            ->setToken('expired-test-token')
            ->setExpiresAt(new \DateTimeImmutable('-1 day'));
        $em->persist($token);
        $em->flush();

        try {
            $this->post('/api/gas/add', '', 'expired-test-token');
            $this->assertResponseStatusCodeSame(401);
        } finally {
            $em->remove($em->getRepository(ApiToken::class)->findOneBy(['token' => 'expired-test-token']));
            $em->flush();
        }
    }

    public function testOnlyPostIsAllowed(): void
    {
        $this->client->request('GET', '/api/gas/add', [], [], ['HTTP_Authorization' => 'Bearer '.self::TOKEN]);

        $this->assertResponseStatusCodeSame(405);
    }
}
