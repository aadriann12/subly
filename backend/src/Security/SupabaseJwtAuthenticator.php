<?php

declare(strict_types=1);

namespace App\Security;

use App\Infrastructure\Auth\SupabaseTokenVerifierInterface;
use Doctrine\DBAL\Connection;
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

final class SupabaseJwtAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly SupabaseTokenVerifierInterface $tokenVerifier,
        private readonly Connection $connection,
    ) {
    }

    public function supports(Request $request): bool
    {
        return str_starts_with($request->getPathInfo(), '/api/v1')
            && $request->getPathInfo() !== '/api/v1/health'
            && !str_starts_with($request->getPathInfo(), '/api/v1/cron');
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (!str_starts_with($header, 'Bearer ')) {
            throw new CustomUserMessageAuthenticationException('Autenticación requerida.');
        }

        $token = trim(substr($header, 7));
        if ($token === '') {
            throw new CustomUserMessageAuthenticationException('Token vacío.');
        }

        $identity = $this->tokenVerifier->verify($token);
        if ($identity === null || $identity->provider !== 'google' || !$identity->emailConfirmed) {
            throw new CustomUserMessageAuthenticationException('Solo se permite acceso con Google verificado.');
        }

        $userBadge = new UserBadge($identity->id, function () use ($identity): AuthenticatedUser {
            $row = $this->connection->fetchAssociative(
                <<<'SQL'
                INSERT INTO sc.profiles(id, name, email)
                VALUES (:id, :name, :email)
                ON CONFLICT (id) DO UPDATE SET seen = now(), email = excluded.email
                RETURNING
                    suspended,
                    plan,
                    revision,
                    EXISTS (SELECT 1 FROM sc.user_roles WHERE uid = :roleUid AND role = 'admin') AS is_admin
                SQL,
                [
                    'id' => $identity->id,
                    'roleUid' => $identity->id,
                    'name' => mb_substr($identity->name, 0, 100),
                    'email' => $identity->email,
                ],
            );

            if ($row === false) {
                throw new CustomUserMessageAuthenticationException('No se pudo cargar el perfil.');
            }

            $suspended = (bool) $row['suspended'];
            if ($suspended) {
                throw new CustomUserMessageAuthenticationException('Cuenta suspendida.', ['status' => Response::HTTP_FORBIDDEN]);
            }

            return new AuthenticatedUser(
                id: $identity->id,
                email: $identity->email,
                name: $identity->name,
                isAdmin: (bool) $row['is_admin'],
                plan: (string) $row['plan'],
                revision: (int) $row['revision'],
                suspended: false,
            );
        });

        return new SelfValidatingPassport($userBadge);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $status = Response::HTTP_UNAUTHORIZED;
        if ($exception instanceof CustomUserMessageAuthenticationException) {
            $data = $exception->getMessageData();
            if (($data['status'] ?? null) === Response::HTTP_FORBIDDEN) {
                $status = Response::HTTP_FORBIDDEN;
            }
        }

        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Unauthorized',
            'status' => $status,
            'detail' => $status === Response::HTTP_FORBIDDEN
                ? 'Cuenta suspendida o sin permiso.'
                : 'Autenticación Google requerida.',
        ], $status, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => 'Unauthorized',
            'status' => Response::HTTP_UNAUTHORIZED,
            'detail' => 'Autenticación Google requerida.',
        ], Response::HTTP_UNAUTHORIZED, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'private, no-store']);
    }
}
