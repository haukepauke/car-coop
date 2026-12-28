<?php

namespace App\EventSubscriber;

use App\Entity\User;
use App\Repository\BookingRepository;
use App\Repository\CarBlackoutRepository;
use App\Service\ActiveCarService;
use CalendarBundle\CalendarEvents;
use CalendarBundle\Entity\Event;
use CalendarBundle\Event\CalendarEvent;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class CalendarSubscriber implements EventSubscriberInterface
{
    private BookingRepository $bookingRepository;
    private CarBlackoutRepository $blackouts;
    private UrlGeneratorInterface $router;
    private Security $security;
    private ActiveCarService $activeCarService;

    public function __construct(
        BookingRepository $bookingRepository,
        CarBlackoutRepository $blackouts,
        UrlGeneratorInterface $router,
        Security $security,
        ActiveCarService $activeCarService
    ) {
        $this->bookingRepository = $bookingRepository;
        $this->blackouts = $blackouts;
        $this->router = $router;
        $this->security = $security;
        $this->activeCarService = $activeCarService;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CalendarEvents::SET_DATA => 'onCalendarSetData',
        ];
    }

    public function onCalendarSetData(CalendarEvent $calendar)
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return;
        }

        $car = $this->activeCarService->getActiveCar();
        if (null === $car) {
            return;
        }

        $start = $calendar->getStart();
        $end = $calendar->getEnd();
        $filters = $calendar->getFilters();

        $bookings = $this->bookingRepository
            ->createQueryBuilder('booking')
            ->where('booking.startDate BETWEEN :start and :end OR booking.endDate BETWEEN :start and :end')
            ->andWhere('booking.car = :car')
            ->setParameter('start', $start->format('Y-m-d H:i:s'))
            ->setParameter('end', $end->format('Y-m-d H:i:s'))
            ->setParameter('car', $car)
            ->getQuery()
            ->getResult()
        ;

        foreach ($bookings as $booking) {
            if ('declined' === $booking->getStatus()) {
                continue; // a declined request is not on the calendar (the requester sees it in their list)
            }
            $title = $booking->getUser()->getName();
            if ($booking->getTitle()) {
                $title .= ' - '.$booking->getTitle();
            }

            // this create the events with your data (here booking data) to fill calendar
            $bookingEvent = new Event(
                $title,
                $booking->getStartDate(),
                $booking->getEndDate() // If the end date is null or not defined, a all day event is created.
            );

            /*
             * Add custom options to events
             *
             * For more information see: https://fullcalendar.io/docs/event-object
             * and: https://github.com/fullcalendar/fullcalendar/blob/master/src/core/options.ts
             */

            $bookingEvent->setOptions([
                'backgroundColor' => $booking->getUser()->getColor(),
                'borderColor' => $booking->getUser()->getColor(),
            ] + (in_array($booking->getStatus(), ['maybe', 'requested'], true) ? ['classNames' => ['booking-tentative']] : []));
            $bookingEvent->addOption(
                'url',
                $this->router->generate('app_booking_edit', [
                    'booking' => $booking->getId(),
                ])
            );

            // finally, add the event to the CalendarEvent to fill the calendar
            $calendar->addEvent($bookingEvent);
        }

        // "Not available" periods as grey background bands
        foreach ($this->blackouts->findOverlapping($car, $start, $end) as $blackout) {
            // An all-day event with an EXCLUSIVE end (the following midnight): FullCalendar's month grid hides timed
            // background events, so a whole-day blackout must be all-day to shade exactly its days.
            $first = \DateTime::createFromInterface($blackout->getStartDate())->setTime(0, 0, 0);
            $afterLast = \DateTime::createFromInterface($blackout->getEndDate())->setTime(0, 0, 0)->modify('+1 day');
            $band = new Event($blackout->getReason() ?? '', $first, $afterLast);
            $band->setAllDay(true);
            $band->setOptions([
                'display' => 'background',
                'backgroundColor' => '#6c757d',
                'classNames' => ['car-blackout'],
            ]);
            $calendar->addEvent($band);
        }
    }
}
