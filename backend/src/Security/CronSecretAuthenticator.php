<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final class CronSecretAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly string $cronSecret,
    ) {
    }

    public function supports(Request $request): bool
    {
        return str_starts_with($request->getPathInfo(), '/api/v1/cron');
    }

    public function authenticate(Request $request): Passport
    {
        if ($this->cronSecret === '') {
            throw new CustomUserMessageAuthenticationException('Cron no configurado.');
        }

        $header = (string) $request->headers->get('Authorization', '');
        $expected = 'Bearer '.$this->cronSecret;
        if (!hash_equals($expected, $header)) {
            throw new CustomUserMessageAuthenticationException('Secreto de tarea programada inválido.');
        }

        return new SelfValidatingPassport(new UserBadge(
            'system:cron',
            static fn (): AuthenticatedUser => new AuthenticatedUser(
                id: 'system:cron',
                email: '',
                name: 'Cron',
                isAdmin: false,
                plan: 'Free',
                revision: 0,
                suspended: false,
            ),
        ));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => 'Forbidden',
            'status' => Response::HTTP_FORBIDDEN,
            'detail' => 'Acceso denegado.',
        ], Response::HTTP_FORBIDDEN, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => 'Forbidden',
            'status' => Response::HTTP_FORBIDDEN,
            'detail' => 'Acceso denegado.',
        ], Response::HTTP_FORBIDDEN, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']);
    }
}
