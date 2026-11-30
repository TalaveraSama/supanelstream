<?php

declare(strict_types=1);

namespace App\Tests\Streaming;

use App\Entity\Line;
use App\Entity\Stream;
use App\Entity\Tenant;
use App\Streaming\LineSessionService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class LineSessionServiceTest extends KernelTestCase
{
    public function testSecondGrantIsRejectedWhenLineIsFull(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $tool->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $tenant = new Tenant('Demo', 'demo');
        $line = new Line($tenant, 'limited', password_hash('secret-123', PASSWORD_ARGON2ID), 1);
        $stream = new Stream($tenant, 'Live', 'live', 'https://origin.example.com/live.m3u8');
        $em->persist($tenant);
        $em->persist($line);
        $em->persist($stream);
        $em->flush();

        $service = static::getContainer()->get(LineSessionService::class);

        $first = $service->admit($line, $stream, '198.51.100.7');
        self::assertNotNull($first);

        $second = $service->admit($line, $stream, '198.51.100.8');
        self::assertNull($second);

        $service->release($line, $first['id']);
        $third = $service->admit($line, $stream, '198.51.100.9');
        self::assertNotNull($third);
    }

    public function testHeartbeatExtendsAndCloseFreesSlot(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $tool->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $tenant = new Tenant('Demo', 'demo');
        $line = new Line($tenant, 'heartbeat', password_hash('secret-123', PASSWORD_ARGON2ID), 1);
        $stream = new Stream($tenant, 'Live', 'live', 'https://origin.example.com/live.m3u8');
        $em->persist($tenant);
        $em->persist($line);
        $em->persist($stream);
        $em->flush();

        $service = static::getContainer()->get(LineSessionService::class);
        $admission = $service->admit($line, $stream, '198.51.100.7');
        self::assertNotNull($admission);
        $sessionId = $admission['id'];
        self::assertNull($service->admit($line, $stream, '198.51.100.8'));

        $heartbeat = $service->heartbeat($sessionId);
        self::assertNotNull($heartbeat);
        self::assertArrayHasKey('expires_at', $heartbeat);

        self::assertTrue($service->releaseBySession($sessionId));
        self::assertFalse($service->releaseBySession($sessionId));
        self::assertNotNull($service->admit($line, $stream, '198.51.100.9'));
    }

    public function testRotatePolicyEvictsOldestSession(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $tool->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $tenant = new Tenant('Demo', 'demo');
        $line = new Line($tenant, 'rotate', password_hash('secret-123', PASSWORD_ARGON2ID), 1);
        $stream = new Stream($tenant, 'Live', 'live', 'https://origin.example.com/live.m3u8');
        $line->setConnectionPolicy('rotate');
        $em->persist($tenant);
        $em->persist($line);
        $em->persist($stream);
        $em->flush();

        $service = static::getContainer()->get(LineSessionService::class);
        $first = $service->admit($line, $stream, '198.51.100.7');
        self::assertNotNull($first);
        self::assertFalse($first['rotated']);

        $second = $service->admit($line, $stream, '198.51.100.8');
        self::assertNotNull($second);
        self::assertTrue($second['rotated']);
        self::assertNotSame($first['id'], $second['id']);
        self::assertSame(1, (int) $em->createQuery('SELECT COUNT(s.id) FROM App\Entity\LineSession s WHERE s.lineId = :line')->setParameter('line', $line->id()->toRfc4122())->getSingleScalarResult());
    }

}
