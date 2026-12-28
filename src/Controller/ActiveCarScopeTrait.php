<?php

namespace App\Controller;

use App\Entity\Car;
use App\Entity\User;
use App\Entity\UserType;
use App\Service\ActiveCarService;
use Symfony\Component\HttpFoundation\Request;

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

    /** An explicit selection must never silently fall back to another car. */
    private function getRequestedCarOrDeny(Request $request, ActiveCarService $activeCarService): Car
    {
        if (!$request->query->has('car')) {
            return $this->getActiveCarOrDeny($activeCarService);
        }

        return $this->getMemberCarOrDeny($request->query->getInt('car'));
    }

    private function getMemberCarOrDeny(int $id): Car
    {
        foreach ($this->getCurrentUserOrDeny()->getCars() as $car) {
            if ($car->getId() === $id) {
                return $car;
            }
        }

        throw $this->createAccessDeniedException();
    }

    private function denyUnlessCarAdmin(Car $car): void
    {
        if (!$car->isAdminUser($this->getCurrentUserOrDeny())) {
            throw $this->createAccessDeniedException();
        }
    }

    private function requireRequestedCarAdmin(Request $request, ActiveCarService $activeCarService): Car
    {
        $car = $this->getRequestedCarOrDeny($request, $activeCarService);
        $this->denyUnlessCarAdmin($car);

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
        $this->denyUnlessCarAdmin($car);
        if ($group !== null && (!$group->isActive() || $group->getCar() !== $car)) {
            throw $this->createAccessDeniedException();
        }

        return $car;
    }
}
