<?php

namespace App\Controller;

use App\Entity\Car;
use App\Entity\User;
use App\Entity\UserType;
use App\Service\ActiveCarService;

trait ActiveCarScopeTrait
{
    private function getCurrentUserOrDeny(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function getActiveCarOrDeny(ActiveCarService $activeCarService): Car
    {
        $car = $activeCarService->getActiveCar();
        if (!$car instanceof Car) {
            throw $this->createAccessDeniedException();
        }

        return $car;
    }

    private function denyUnlessActiveCarScope(ActiveCarService $activeCarService, Car $resourceCar): Car
    {
        $activeCar = $this->getActiveCarOrDeny($activeCarService);
        $currentUser = $this->getCurrentUserOrDeny();

        if ($activeCar->getId() !== $resourceCar->getId() || !$resourceCar->hasUser($currentUser)) {
            throw $this->createAccessDeniedException();
        }

        return $activeCar;
    }

    private function requireCarAdmin(ActiveCarService $activeCarService, ?UserType $group = null): Car
    {
        $car = $this->getActiveCarOrDeny($activeCarService);
        if (!$car->isAdminUser($this->getCurrentUserOrDeny())
            || ($group !== null && (!$group->isActive() || $group->getCar() !== $car))) {
            throw $this->createAccessDeniedException();
        }

        return $car;
    }
}
