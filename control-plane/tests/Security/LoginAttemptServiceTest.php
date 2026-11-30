<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\LoginAttemptService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class LoginAttemptServiceTest extends KernelTestCase
{
    public function testBlocksAfterFiveFailuresAndClearsOnSuccess(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $tool->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $service = static::getContainer()->get(LoginAttemptService::class);
        self::assertFalse($service->blocked('owner@example.com', '203.0.113.9'));

        for ($i = 0; $i < 5; $i++) {
            $service->record('owner@example.com', '203.0.113.9');
        }
        self::assertTrue($service->blocked('owner@example.com', '203.0.113.9'));

        $service->clear('owner@example.com', '203.0.113.9');
        self::assertFalse($service->blocked('owner@example.com', '203.0.113.9'));
    }
}
