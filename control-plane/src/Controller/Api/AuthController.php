<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AuditLog;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\JwtService;
use App\Security\LoginAttemptService;
use App\Security\PermissionService;
use App\Security\RecoveryCodeService;
use App\Security\TotpService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class AuthController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly JwtService $jwt,
        private readonly LoginAttemptService $attempts,
        private readonly TotpService $totp,
        private readonly RecoveryCodeService $recovery,
        private readonly PermissionService $permissions,
        private readonly EntityManagerInterface $em,
        private readonly CacheItemPoolInterface $revocation,
    ) {
    }

    #[Route('/api/v1/auth/login', name: 'api_login', methods: ['POST'])]
    public function login(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['email']) || empty($data['password'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Email and password are required.');
        }

        $email = (string) $data['email'];
        $ip = $request->getClientIp();
        if ($this->attempts->blocked($email, $ip)) {
            $this->audit($request, null, Response::HTTP_TOO_MANY_REQUESTS, $email);
            $response = $this->problem(Response::HTTP_TOO_MANY_REQUESTS, 'Too many failed attempts. Try again later.');
            $response->headers->set('Retry-After', (string) LoginAttemptService::WINDOW_SECONDS);

            return $response;
        }

        $user = $this->users->loadUserByIdentifier($email);
        if ($user === null || !$user->isEnabled() || !$this->hasher->isPasswordValid($user, (string) $data['password'])) {
            $this->attempts->record($email, $ip);
            $this->audit($request, $user, Response::HTTP_UNAUTHORIZED, $email);

            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Invalid credentials.');
        }

        if ($user->totpEnabled()) {
            $code = isset($data['code']) ? (string) $data['code'] : '';
            $validTotp = $user->totpSecret() !== null && $this->totp->verify($user->totpSecret(), $code);
            $validRecovery = !$validTotp && $this->recovery->consume($user, $code);
            if (!$validTotp && !$validRecovery) {
                $this->attempts->record($email, $ip);
                $this->audit($request, $user, Response::HTTP_UNAUTHORIZED, $email, '2fa_failed');
                return $this->problem(Response::HTTP_UNAUTHORIZED, 'Invalid two-factor code.');
            }
        }

        $this->attempts->clear($email, $ip);
        $this->audit($request, $user, Response::HTTP_OK, $email, 'login');

        return new JsonResponse([
            'access_token' => $this->jwt->issue($user),
            'expires_in' => $this->jwt->ttl(),
            'token_type' => 'Bearer',
        ]);
    }

    #[Route('/api/v1/auth/logout', name: 'api_logout', methods: ['POST'])]
    public function logout(Request $request): JsonResponse
    {
        $header = (string) $request->headers->get('Authorization', '');
        $token = str_starts_with($header, 'Bearer ') ? trim(substr($header, 7)) : '';
        if ($token === '') {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        try {
            $claims = $this->jwt->verify($token);
        } catch (\InvalidArgumentException) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Invalid or expired token.');
        }

        $jti = (string) ($claims['jti'] ?? '');
        if ($jti !== '') {
            $item = $this->revocation->getItem('jwt_revoked_' . $jti);
            $item->set(true);
            $item->expiresAt((new \DateTimeImmutable())->setTimestamp((int) $claims['exp']));
            $this->revocation->save($item);
        }

        return new JsonResponse(['status' => 'logged_out']);
    }

    #[Route('/api/v1/auth/2fa', name: 'api_2fa_status', methods: ['GET'])]
    public function twoFactorStatus(Security $security): JsonResponse
    {
        $user = $security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        return new JsonResponse(['enabled' => $user->totpEnabled()]);
    }

    #[Route('/api/v1/auth/2fa/setup', name: 'api_2fa_setup', methods: ['POST'])]
    public function twoFactorSetup(Request $request, Security $security): JsonResponse
    {
        $denied = $this->requirePassword($request, $security);
        if ($denied !== null) {
            return $denied;
        }

        $user = $security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }
        if ($user->totpEnabled()) {
            return $this->problem(Response::HTTP_CONFLICT, 'Two-factor authentication is already enabled.');
        }

        $secret = $this->totp->generateSecret();
        $user->setTotpSecret($secret);
        $this->em->flush();

        return new JsonResponse([
            'secret' => $secret,
            'otpauth_uri' => $this->totp->provisioningUri($user->email(), $secret),
        ]);
    }

    #[Route('/api/v1/auth/2fa/confirm', name: 'api_2fa_confirm', methods: ['POST'])]
    public function twoFactorConfirm(Request $request, Security $security): JsonResponse
    {
        $denied = $this->requirePassword($request, $security);
        if ($denied !== null) {
            return $denied;
        }

        $user = $security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }
        $data = json_decode($request->getContent(), true);
        $code = is_array($data) && isset($data['code']) ? (string) $data['code'] : '';
        if ($user->totpSecret() === null || !$this->totp->verify($user->totpSecret(), $code)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid two-factor code.');
        }

        $user->setTotpEnabled(true);
        $this->em->flush();
        $codes = $this->recovery->regenerate($user);

        return new JsonResponse(['enabled' => true, 'recovery_codes' => $codes]);
    }

    #[Route('/api/v1/auth/2fa/disable', name: 'api_2fa_disable', methods: ['POST'])]
    public function twoFactorDisable(Request $request, Security $security): JsonResponse
    {
        $denied = $this->requirePassword($request, $security);
        if ($denied !== null) {
            return $denied;
        }

        $user = $security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }
        $data = json_decode($request->getContent(), true);
        $code = is_array($data) && isset($data['code']) ? (string) $data['code'] : '';
        if ($user->totpSecret() === null || !$this->totp->verify($user->totpSecret(), $code)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid two-factor code.');
        }

        $user->setTotpEnabled(false);
        $user->setTotpSecret(null);
        $this->recovery->clear($user);
        $this->em->flush();

        return new JsonResponse(['enabled' => false]);
    }

    #[Route('/api/v1/auth/permissions', name: 'api_permissions', methods: ['GET'])]
    public function permissions(Security $security): JsonResponse
    {
        $user = $security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        return new JsonResponse([
            'role' => $this->permissions->primaryRole($user),
            'permissions' => $this->permissions->permissions($user),
        ]);
    }

    #[Route('/api/v1/auth/me', name: 'api_me', methods: ['GET'])]
    public function me(Security $security): JsonResponse
    {
        $user = $security->getUser();
        if (!$user instanceof \App\Entity\User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        return new JsonResponse([
            'id' => $user->id()->toRfc4122(),
            'email' => $user->email(),
            'role' => $this->primaryRole($user->getRoles()),
            'tenant' => $user->tenant()->id()->toRfc4122(),
        ]);
    }

    /**
     * @param list<string> $roles
     */
    private function primaryRole(array $roles): string
    {
        foreach (['ROLE_OWNER', 'ROLE_ADMIN', 'ROLE_RESELLER', 'ROLE_SUPPORT'] as $role) {
            if (in_array($role, $roles, true)) {
                return strtolower(substr($role, 5));
            }
        }

        return 'user';
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => Response::HTTP_UNAUTHORIZED === $status ? 'Unauthorized' : ($status === Response::HTTP_TOO_MANY_REQUESTS ? 'Too Many Requests' : ($status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Validation failed')),
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }

    private function requirePassword(Request $request, Security $security): ?JsonResponse
    {
        $user = $security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $data = json_decode($request->getContent(), true);
        $password = is_array($data) && isset($data['password']) ? (string) $data['password'] : '';
        if ($password === '' || !$this->hasher->isPasswordValid($user, $password)) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Current password is required to change two-factor authentication.');
        }

        return null;
    }

    private function audit(Request $request, ?User $user, int $status, string $email, string $outcome = 'failed'): void
    {
        try {
            $this->em->persist(new AuditLog(
                $user?->tenant(),
                $user,
                'POST',
                '/api/v1/auth/login',
                $status,
                $request->getClientIp(),
                $outcome . ':' . mb_substr($email, 0, 100)
            ));
            $this->em->flush();
        } catch (\Throwable) {
            // Authentication must not fail because auditing failed.
        }
    }
}
