<?php

declare(strict_types=1);

namespace App\Controller\Compat;

use App\Entity\Line;
use App\Entity\Stream;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Enigma2 bouquet export. Devices import the URL returned by the panel; the
 * service entries point at the existing /live/{token}/{id}.ts redirect.
 */
final class Enigma2Controller
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route('/enigma2.php', name: 'enigma2_bouquet', methods: ['GET'])]
    public function bouquet(Request $request): Response
    {
        $line = $this->line($request);
        if ($line === null) {
            return new Response("#NAME Invalid credentials\n", 401, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        $streams = $this->em->createQuery(
            'SELECT s FROM App\\Entity\\Stream s WHERE s.tenant = :tenant AND s.kind = :kind AND s.enabled = true ORDER BY s.name ASC'
        )->setParameter('tenant', $line->tenant())->setParameter('kind', 'live')->getResult();

        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $lines = ['#NAME Su Stream Panel', '#SERVICE 1:7:1:0:0:0:0:0:0:0:FROM BOUQUET "userbouquet.fpc.tv" ORDER BY bouquet'];

        foreach ($streams as $stream) {
            if (!$stream instanceof Stream) {
                continue;
            }
            $url = $base . '/live/' . $line->accessToken() . '/' . $stream->xtreamId() . '.ts';
            $encoded = rawurlencode($url);
            $name = str_replace(["\r", "\n"], ' ', $stream->name());
            $lines[] = sprintf('#SERVICE 4097:0:1:0:0:0:0:0:0:0:%s:%s', $encoded, $name);
            $lines[] = '#DESCRIPTION ' . $name;
        }

        return new Response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="userbouquet.fpc.tv"',
        ]);
    }

    private function line(Request $request): ?Line
    {
        $token = (string) $request->query->get('token', '');
        if ($token !== '') {
            $line = $this->em->getRepository(Line::class)->findOneBy(['accessToken' => $token]);

            return $line instanceof Line && $line->status() === 'active' ? $line : null;
        }

        $username = (string) $request->query->get('username', '');
        $password = (string) $request->query->get('password', '');
        if ($username === '' || $password === '') {
            return null;
        }
        $line = $this->em->getRepository(Line::class)->findOneBy(['username' => $username]);
        if (!$line instanceof Line || $line->status() !== 'active' || !$this->hasher->isPasswordValid($line, $password)) {
            return null;
        }

        return $line;
    }
}
