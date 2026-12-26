<?php

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\User;
use App\Form\BookingFormType;
use App\Repository\BookingRepository;
use App\Security\SecurityAuditLogger;
use App\Service\ActiveCarService;
use App\Message\Event\BookingUpdatedEvent;
use App\Service\BookingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class BookingAdminController extends AbstractController
{
    use ActiveCarScopeTrait;

    #[Route('/admin/booking', name: 'app_booking_show')]
    public function index(ActiveCarService $activeCarService, BookingRepository $bookingRepo): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $car = $activeCarService->getActiveCar();

        // Owner approval: admins see every open request of the car, members their own requests and declines.
        $requests = [];
        if ($car->isBookingApproval() || [] !== $bookingRepo->findBy(['car' => $car, 'status' => 'requested'])) {
            $requests = $car->isAdminUser($user)
                ? $bookingRepo->findBy(['car' => $car, 'status' => 'requested'], ['startDate' => 'ASC'])
                : array_values(array_filter(
                    $bookingRepo->findBy(['car' => $car, 'user' => $user, 'status' => ['requested', 'declined']], ['startDate' => 'ASC']),
                    static fn (Booking $b) => $b->getEndDate() >= new \DateTimeImmutable('today'),
                ));
        }

        return $this->render(
            'admin/booking/calendar.html.twig',
            [
                'controller_name' => 'BookingAdminController',
                'car' => $car,
                'user' => $user,
                'requests' => $requests,
            ]
        );
    }

    #[Route('/admin/booking/new', name: 'app_booking_new')]
    public function new(
        Request $request,
        BookingService $bookingService,
        ActiveCarService $activeCarService,
        BookingRepository $bookingRepository,
        TranslatorInterface $translator
    ): Response
    {
        /** @var User $user */
        $user = $this->getUser();
        $car = $activeCarService->getActiveCar();

        $booking = new Booking();
        $booking->setCar($car);
        $booking->setEditor($user);
        $booking->setUser($user);

        $form = $this->createForm(
            BookingFormType::class,
            $booking,
            [
                'car' => $car,
                'user' => $user,
                'validation_groups' => ['Default', 'booking:create'],
            ]
        );

        $form->handleRequest($request);
        $overlappingBookings = $this->findOverlappingBookings($booking, $bookingRepository);
        if ($form->isSubmitted() && $form->isValid()) {
            $bookingService->createBooking($form->getData());
            if ($overlappingBookings !== []) {
                $this->addFlash('warning', $translator->trans('booking.overlap.flash', [
                    '%count%' => count($overlappingBookings),
                ]));
            }
            $this->addFlash('success', $translator->trans('booking.created'));

            return $this->redirectToRoute('app_booking_show');
        }

        return $this->render(
            'admin/booking/new.html.twig',
            [
                'controller_name' => 'BookingAdminController',
                'bookingForm' => $form->createView(),
                'car' => $car,
                'user' => $user,
                'overlappingBookings' => $overlappingBookings,
            ]
        );
    }

    #[Route('/admin/booking/edit/{booking}', name: 'app_booking_edit')]
    public function edit(Request $request, BookingRepository $bookingRepo, BookingService $bookingService, TranslatorInterface $translator, ActiveCarService $activeCarService, $booking): Response
    {
        $booking = $bookingRepo->find($booking) ?? throw $this->createNotFoundException();
        $this->denyUnlessActiveCarScope($activeCarService, $booking->getCar());
        $car = $booking->getCar();
        $currentUser = $this->getCurrentUserOrDeny();
        if ($request->isMethod('POST') && !$booking->canModify($currentUser)) {
            throw $this->createAccessDeniedException();
        }
        $readOnly = !$booking->canEdit($currentUser);

        if ($readOnly && $request->isMethod('POST')) {
            return $this->redirectToRoute('app_booking_edit', ['booking' => $booking->getId()]);
        }

        $form = $this->createForm(
            BookingFormType::class,
            $booking,
            [
                'car' => $car,
                'read_only' => $readOnly,
                'validation_groups' => ['Default', 'booking:update'],
            ]
        );

        $form->handleRequest($request);
        $overlappingBookings = $this->findOverlappingBookings($booking, $bookingRepo);
        if ($form->isSubmitted() && $form->isValid()) {
            $booking = $form->getData();
            $booking->setEditor($this->getUser());
            $bookingService->updateBooking($booking);
            if ($overlappingBookings !== []) {
                $this->addFlash('warning', $translator->trans('booking.overlap.flash', [
                    '%count%' => count($overlappingBookings),
                ]));
            }
            $this->addFlash('success', $translator->trans('booking.updated'));

            return $this->redirectToRoute('app_booking_show');
        }

        return $this->render(
            'admin/booking/edit.html.twig',
            [
                'controller_name' => 'BookingAdminController',
                'bookingForm' => $form->createView(),
                'booking' => $booking,
                'car' => $car,
                'overlappingBookings' => $overlappingBookings,
                'readOnly' => $readOnly,
            ]
        );
    }

    #[Route('/admin/booking/delete/{booking}', name: 'app_booking_delete', methods: ['POST'])]
    public function delete(Request $request, BookingRepository $bookingRepo, BookingService $bookingService, TranslatorInterface $translator, ActiveCarService $activeCarService, SecurityAuditLogger $securityAuditLogger, $booking): Response
    {
        $booking = $bookingRepo->find($booking) ?? throw $this->createNotFoundException();
        $this->denyUnlessActiveCarScope($activeCarService, $booking->getCar());

        if (!$this->isCsrfTokenValid('booking_delete_' . $booking->getId(), $request->request->get('_token'))) {
            $securityAuditLogger->csrfFailure('app_booking_delete', [
                'target_booking_id' => $booking->getId(),
            ]);
            $this->addFlash('error', $translator->trans('error.csrf_invalid'));

            return $this->redirectToRoute('app_booking_edit', ['booking' => $booking->getId()]);
        }

        if (!$booking->canModify($this->getCurrentUserOrDeny())) {
            $securityAuditLogger->authorizationDenied('app_booking_delete', [
                'target_booking_id' => $booking->getId(),
                'reason' => 'booking_owner_mismatch',
            ]);
            $this->addFlash('error', $translator->trans('booking.delete_not_allowed'));

            return $this->redirectToRoute('app_booking_show');
        }

        $bookingService->deleteBooking($booking);
        $this->addFlash('success', $translator->trans('booking.deleted'));

        return $this->redirectToRoute('app_booking_show');
    }

    /** Owner approval: an admin of the booking's car approves a request. */
    #[Route('/admin/booking/{booking}/approve', name: 'app_booking_approve', methods: ['POST'], requirements: ['booking' => '\d+'])]
    public function approve(Request $request, BookingRepository $bookingRepo, EntityManagerInterface $em, MessageBusInterface $bus, TranslatorInterface $translator, ActiveCarService $activeCarService, int $booking): Response
    {
        return $this->decide($request, $bookingRepo, $em, $bus, $translator, $activeCarService, $booking, 'fixed');
    }

    /** Owner approval: an admin declines a request, with an optional note for the requester. */
    #[Route('/admin/booking/{booking}/decline', name: 'app_booking_decline', methods: ['POST'], requirements: ['booking' => '\d+'])]
    public function decline(Request $request, BookingRepository $bookingRepo, EntityManagerInterface $em, MessageBusInterface $bus, TranslatorInterface $translator, ActiveCarService $activeCarService, int $booking): Response
    {
        return $this->decide($request, $bookingRepo, $em, $bus, $translator, $activeCarService, $booking, 'declined');
    }

    private function decide(Request $request, BookingRepository $bookingRepo, EntityManagerInterface $em, MessageBusInterface $bus, TranslatorInterface $translator, ActiveCarService $activeCarService, int $id, string $decision): Response
    {
        $booking = $bookingRepo->find($id) ?? throw $this->createNotFoundException();
        $this->denyUnlessActiveCarScope($activeCarService, $booking->getCar());
        $user = $this->getCurrentUserOrDeny();
        $car = $booking->getCar();
        if (!$car->hasUser($user) || !$car->isAdminUser($user)) {
            throw $this->createAccessDeniedException();
        }
        if (!$this->isCsrfTokenValid('booking_decision_' . $booking->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        // only an open request can be decided; a second click or a stale page changes nothing
        if ('requested' === $booking->getStatus()) {
            $booking->setStatus($decision);
            $note = trim((string) $request->request->get('note', ''));
            $booking->setDecisionNote('declined' === $decision && '' !== $note ? mb_substr($note, 0, 255) : null);
            $booking->setEditor($user);
            $em->flush();
            $bus->dispatch(new BookingUpdatedEvent($booking->getId()));
            $this->addFlash('success', $translator->trans('declined' === $decision ? 'booking.request.declined' : 'booking.request.approved'));
        }

        return $this->redirectToRoute('app_booking_show');
    }

    /**
     * @return Booking[]
     */
    private function findOverlappingBookings(Booking $booking, BookingRepository $bookingRepository): array
    {
        if ($booking->getCar() === null || $booking->getStartDate() === null || $booking->getEndDate() === null) {
            return [];
        }

        return $bookingRepository->findOverlappingBookings(
            $booking->getCar(),
            $booking->getStartDate(),
            $booking->getEndDate(),
            $booking
        );
    }
}
