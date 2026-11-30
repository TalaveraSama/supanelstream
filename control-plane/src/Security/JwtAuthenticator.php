<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\UserRepository;
use Psr\Cache\CacheItemPoolInterface;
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
use Symfony\Component\Uid\Uuid;

final class JwtAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly UserRepository $users,
        private readonly CacheItemPoolInterface $revocation,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return str_starts_with((string) $request->headers->get('Authorization'), 'Bearer ');
    }

    public function authenticate(Request $request): Passport
    {
        $header = (string) $request->headers->get('Authorization');
        $token = trim(substr($header, 7));

        try {
            $claims = $this->jwt->verify($token);
        } catch (\InvalidArgumentException $exception) {
            throw new CustomUserMessageAuthenticationException('Invalid or expired token.');
        }

        $jti = (string) ($claims['jti'] ?? '');
        if ($jti !== '') {
            $item = $this->revocation->getItem('jwt_revoked_' . $jti);
            if ($item->isHit() && $item->get() === true) {
                throw new CustomUserMessageAuthenticationException('Token has been revoked.');
            }
        }

        $user = $this->users->find(Uuid::fromString((string) $claims['sub']));
        if ($user === null || !$user->isEnabled()) {
            throw new CustomUserMessageAuthenticationException('User is disabled.');
        }

        return new SelfValidatingPassport(
            new UserBadge($user->getUserIdentifier(), static fn (): \App\Entity\User => $user)
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return $this->unauthorized($exception->getMessageKey());
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->unauthorized('Authentication required.');
    }

    private function unauthorized(string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => 'Unauthorized',
            'status' => Response::HTTP_UNAUTHORIZED,
            'detail' => $detail,
        ], Response::HTTP_UNAUTHORIZED);
    }
}
