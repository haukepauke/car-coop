<?php

namespace App\Controller;

use App\Entity\CarBlackout;
use App\Form\CarBlackoutFormType;
use App\Repository\BookingRepository;
use App\Repository\CarBlackoutRepository;
use App\Service\ActiveCarService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Not available": periods in which members cannot book the active car. Car admins only.
 */
class CarBlackoutAdminController extends AbstractController
{
    use ActiveCarScopeTrait;

    #[Route('/admin/car/blackout', name: 'app_car_blackout')]
    public function index(
        Request $request,
        EntityManagerInterface $em,
        ActiveCarService $activeCarService,
        CarBlackoutRepository $blackouts,
        BookingRepository $bookings,
        TranslatorInterface $translator,
    ): Response {
        $user = $this->getCurrentUserOrDeny();
        $car = $this->getActiveCarOrDeny($activeCarService);
        if (!$car->hasUser($user) || !$car->isAdminUser($user)) {
            throw $this->createAccessDeniedException();
        }

        $blackout = new CarBlackout();
        $blackout->setCar($car);
        $form = $this->createForm(CarBlackoutFormType::class, $blackout);
        $form->get('carId')->setData($car->getId());
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            // Bind the submission to the car the form was opened for, not to whichever car is active now.
            $formCarId = (int) $form->get('carId')->getData();
            if ($formCarId !== $car->getId()) {
                $formCar = null;
                foreach ($user->getCars() as $candidate) {
                    if ($candidate->getId() === $formCarId) {
                        $formCar = $candidate;
                    }
                }
                if (null === $formCar || !$formCar->hasUser($user) || !$formCar->isAdminUser($user)) {
                    throw $this->createAccessDeniedException();
                }
                $car = $formCar;
                $blackout->setCar($car);
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            // Bookings made before the blackout stay; tell the admin how many fall inside it.
            $clashes = $bookings->findOverlappingBookings($car, $blackout->getStartDate(), $blackout->getEndDate());
            $em->persist($blackout);
            $em->flush();

            $this->addFlash('success', $translator->trans('car.blackout.added'));
            if ([] !== $clashes) {
                $this->addFlash('warning', $translator->trans('car.blackout.clashes', ['%count%' => count($clashes)]));
            }

            return $this->redirectToRoute('app_car_blackout');
        }

        return $this->render('admin/car/blackout.html.twig', [
            'car' => $car,
            'blackouts' => $blackouts->findCurrentAndUpcoming($car),
            'blackoutForm' => $form->createView(),
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/admin/car/blackout/delete/{blackout}', name: 'app_car_blackout_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        CarBlackout $blackout,
        EntityManagerInterface $em,
        ActiveCarService $activeCarService,
        TranslatorInterface $translator,
    ): Response {
        $user = $this->getCurrentUserOrDeny();
        $car = $this->getActiveCarOrDeny($activeCarService);
        // the blackout must belong to the active car and the user must administer it
        if ($blackout->getCar()?->getId() !== $car->getId() || !$car->hasUser($user) || !$car->isAdminUser($user)) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isCsrfTokenValid('delete_blackout_'.$blackout->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $em->remove($blackout);
        $em->flush();
        $this->addFlash('success', $translator->trans('car.blackout.removed'));

        return $this->redirectToRoute('app_car_blackout');
    }
}
