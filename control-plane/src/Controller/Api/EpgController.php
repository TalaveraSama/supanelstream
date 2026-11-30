<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\EpgChannel;
use App\Entity\EpgProgramme;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class EpgController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/epg/channels', name: 'api_epg_channels', methods: ['GET'])]
    public function channels(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $channels = $this->em->getRepository(EpgChannel::class)->findBy(
            ['tenant' => $tenant],
            ['name' => 'ASC']
        );

        return new JsonResponse(['data' => array_map(static fn (EpgChannel $channel): array => [
            'id' => $channel->id()->toRfc4122(),
            'epg_id' => $channel->epgId(),
            'name' => $channel->name(),
            'icon' => $channel->icon(),
            'stream_id' => $channel->stream()?->id()->toRfc4122(),
        ], $channels)]);
    }

    #[Route('/api/v1/epg/programmes', name: 'api_epg_programmes', methods: ['GET'])]
    public function programmes(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $criteria = ['tenant' => $tenant];
        $channelId = (string) $request->query->get('channel_id', '');
        if ($channelId !== '') {
            try {
                $channel = $this->em->find(EpgChannel::class, \Symfony\Component\Uid\Uuid::fromString($channelId));
            } catch (\InvalidArgumentException) {
                $channel = null;
            }
            if (!$channel instanceof EpgChannel || !$channel->tenant()->id()->equals($tenant->id())) {
                return new JsonResponse(['data' => []]);
            }
            $criteria['channel'] = $channel;
        }

        $programmes = $this->em->getRepository(EpgProgramme::class)->findBy(
            $criteria,
            ['startAt' => 'ASC'],
            500
        );

        return new JsonResponse(['data' => array_map(static fn (EpgProgramme $programme): array => [
            'id' => $programme->id()->toRfc4122(),
            'channel_id' => $programme->channel()->id()->toRfc4122(),
            'channel_epg_id' => $programme->channel()->epgId(),
            'title' => $programme->title(),
            'description' => $programme->description(),
            'start_at' => $programme->startAt()->format(\DATE_ATOM),
            'end_at' => $programme->endAt()->format(\DATE_ATOM),
        ], $programmes)]);
    }

    #[Route('/api/v1/epg/import', name: 'api_epg_import', methods: ['POST'])]
    public function import(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $xml = (string) $request->getContent();
        if ($xml === '' || strlen($xml) > 16 * 1024 * 1024) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'XMLTV body is required (max 16 MB).');
        }

        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false || $document->getName() !== 'tv') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid XMLTV document.');
        }

        $channels = [];
        $createdChannels = 0;
        $updatedChannels = 0;
        $createdProgrammes = 0;
        $updatedProgrammes = 0;

        foreach ($document->channel as $node) {
            $epgId = trim((string) $node['id']);
            if ($epgId === '') {
                continue;
            }
            $name = trim((string) $node->{'display-name'});
            $icon = isset($node->icon['src']) ? trim((string) $node->icon['src']) : null;
            $channel = $this->em->getRepository(EpgChannel::class)->findOneBy(['tenant' => $tenant, 'epgId' => $epgId]);
            if ($channel === null) {
                $channel = new EpgChannel($tenant, $epgId, $name !== '' ? $name : $epgId, $icon);
                $this->em->persist($channel);
                $createdChannels++;
            } else {
                $channel->updateMeta($name, $icon);
                $updatedChannels++;
            }
            $channels[$epgId] = $channel;
        }

        foreach ($document->programme as $node) {
            if ($createdProgrammes >= 5000) {
                break;
            }
            $channelId = trim((string) $node['channel']);
            if (!isset($channels[$channelId])) {
                continue;
            }
            $start = $this->date((string) $node['start']);
            $end = $this->date((string) $node['stop']);
            if ($start === null || $end === null || $end <= $start) {
                continue;
            }
            $title = trim((string) $node->title);
            if ($title === '') {
                continue;
            }
            $existing = $this->em->getRepository(EpgProgramme::class)->findOneBy([
                'channel' => $channels[$channelId],
                'startAt' => $start,
            ]);
            if ($existing !== null) {
                $existing->update($title, $end, trim((string) $node->desc) ?: null);
                $updatedProgrammes++;
                continue;
            }
            $programme = new EpgProgramme($tenant, $channels[$channelId], $title, $start, $end);
            $programme->setDescription(trim((string) $node->desc) ?: null);
            $this->em->persist($programme);
            $createdProgrammes++;
        }

        $this->em->flush();

        return new JsonResponse([
            'data' => [
                'channels' => $createdChannels + $updatedChannels,
                'programmes' => $createdProgrammes + $updatedProgrammes,
                'channels_created' => $createdChannels,
                'channels_updated' => $updatedChannels,
                'programmes_created' => $createdProgrammes,
                'programmes_updated' => $updatedProgrammes,
            ],
        ]);
    }

    private function date(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);
        foreach (['YmdHis O', 'YmdHis'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            if ($date !== false) {
                return $date;
            }
        }

        return null;
    }

    private function tenant(): ?Tenant
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->tenant() : null;
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_UNAUTHORIZED ? 'Unauthorized' : 'Validation failed',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
