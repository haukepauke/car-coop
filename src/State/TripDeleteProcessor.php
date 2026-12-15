<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Trip;
use App\Service\TripService;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class TripDeleteProcessor implements ProcessorInterface
{
    public function __construct(private readonly TripService $tripService) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        if (!$data instanceof Trip || !$this->tripService->deleteLatestTrip($data)) {
            throw new AccessDeniedHttpException('Only the latest trip can be deleted.');
        }

        return null;
    }
}
