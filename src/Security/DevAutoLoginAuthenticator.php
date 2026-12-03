<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Local development only: logs in DEV_AUTO_LOGIN_USER without a password.
 *
 * Active only when the kernel runs in the "dev" environment AND DEV_AUTO_LOGIN_USER
 * is set (e.g. in .env.local). In every other environment supports() returns false.
 */
class DevAutoLoginAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%env(default::DEV_AUTO_LOGIN_USER)%')]
        private readonly ?string $username,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return 'dev' === $this->environment
            && '' !== (string) $this->username
            // requests with an API token are handled by ApiTokenAuthenticator
            && !$request->headers->has('Authorization')
            && null === $this->tokenStorage->getToken();
    }

    public function authenticate(Request $request): Passport
    {
        return new SelfValidatingPassport(new UserBadge($this->username));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        // continue with the requested page
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // unknown user: fall back to the normal login
        return null;
    }
}
