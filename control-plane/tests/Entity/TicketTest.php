<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Tenant;
use App\Entity\Ticket;
use App\Entity\TicketMessage;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class TicketTest extends TestCase
{
    private function ticket(): Ticket
    {
        $tenant = new Tenant('Demo', 'demo');
        $user = new User($tenant, 'owner@example.com', password_hash('secret', PASSWORD_ARGON2ID), ['ROLE_OWNER']);

        return new Ticket($tenant, $user, 'Help');
    }

    public function testTicketLifecycle(): void
    {
        $ticket = $this->ticket();
        self::assertSame('open', $ticket->status());
        $ticket->setStatus('pending');
        self::assertSame('pending', $ticket->status());
        $ticket->setPriority('high');
        self::assertSame('high', $ticket->priority());
        $ticket->setStatus('closed');
        self::assertSame('closed', $ticket->status());
    }

    public function testRejectsInvalidStatus(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->ticket()->setStatus('deleted');
    }

    public function testMessageBodyIsRequired(): void
    {
        $ticket = $this->ticket();
        $this->expectException(\InvalidArgumentException::class);
        new TicketMessage($ticket, $ticket->author(), '   ');
    }
}
