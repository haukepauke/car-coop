<?php

namespace App\CalDAV;

use App\Entity\Booking;
use App\Message\Event\BookingAddedEvent;
use App\Message\Event\BookingDeletedEvent;
use App\Message\Event\BookingUpdatedEvent;
use App\Repository\BookingRepository;
use App\Service\BookingAvailability;
use App\Service\BookingService;
use App\Repository\CarRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Sabre\CalDAV\Backend\AbstractBackend;
use Symfony\Component\Messenger\MessageBusInterface;
use Sabre\CalDAV\Backend\SyncSupport;
use Sabre\CalDAV\Xml\Property\ScheduleCalendarTransp;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;

class CalendarBackend extends AbstractBackend implements SyncSupport
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BookingRepository $bookingRepository,
        private readonly BookingAvailability $availability,
        private readonly BookingService $bookingService,
        private readonly CarRepository $carRepository,
        private readonly UserRepository $userRepository,
        private readonly AuthBackend $authBackend,
        private readonly MessageBusInterface $messageBus,
    ) {}

    // -------------------------------------------------------------------------
    // Calendar collection methods
    // -------------------------------------------------------------------------

    public function getCalendarsForUser($principalUri): array
    {
        $user = $this->getUserFromPrincipal($principalUri);
        if (!$user) {
            return [];
        }

        $calendars = [];
        foreach ($user->getUserTypes() as $userType) {
            if (!$userType->isActive()) {
                continue;
            }

            $car = $userType->getCar();
            $ctag = $this->computeCtag($car->getId());

            $calendars[] = [
                'id'                                                               => $car->getId(),
                'uri'                                                              => 'car-' . $car->getId(),
                'principaluri'                                                     => $principalUri,
                '{DAV:}displayname'                                                => $car->getName(),
                '{urn:ietf:params:xml:ns:caldav}calendar-description'             => $car->getName(),
                '{urn:ietf:params:xml:ns:caldav}calendar-timezone'                => '',
                '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => new SupportedCalendarComponentSet(['VEVENT']),
                '{urn:ietf:params:xml:ns:caldav}schedule-calendar-transp'         => new ScheduleCalendarTransp('transparent'),
                '{http://apple.com/ns/ical/}calendar-color'                       => '#1baff4',
                'ctag'                                                             => $ctag,
                '{DAV:}sync-token'                                                 => $ctag,
            ];
        }

        return $calendars;
    }

    public function createCalendar($principalUri, $calendarUri, array $properties): never
    {
        throw new Forbidden('Creating calendars is not supported.');
    }

    public function deleteCalendar($calendarId)
    {
        throw new Forbidden('Deleting calendars is not supported.');
    }

    // -------------------------------------------------------------------------
    // Calendar object methods
    // -------------------------------------------------------------------------

    public function getCalendarObjects($calendarId): array
    {
        $bookings = $this->bookingRepository->findBy(['car' => $calendarId, 'status' => ['fixed', 'maybe', 'requested']], ['startDate' => 'ASC']);

        return array_values(array_filter(
            array_map(fn(Booking $b) => $this->bookingToObjectInfo($b), $bookings)
        ));
    }

    public function getCalendarObject($calendarId, $objectUri): ?array
    {
        $id = $this->parseBookingId($objectUri);
        if (!$id) {
            return null;
        }

        $booking = $this->bookingRepository->find($id);
        if (!$booking || $booking->getCar()->getId() !== (int) $calendarId || 'declined' === $booking->getStatus()) {
            return null;
        }

        return $this->bookingToObjectInfo($booking);
    }

    public function getMultipleCalendarObjects($calendarId, array $uris): array
    {
        $objects = [];
        foreach ($uris as $uri) {
            $obj = $this->getCalendarObject($calendarId, $uri);
            if ($obj !== null) {
                $objects[] = $obj;
            }
        }

        return $objects;
    }

    public function createCalendarObject($calendarId, $objectUri, $calendarData): ?string
    {
        $car = $this->carRepository->find($calendarId);
        if (!$car) {
            throw new NotFound('Car not found.');
        }

        $currentUser = $this->authBackend->getCurrentUser();
        if (!$currentUser || !$car->hasUser($currentUser)) {
            throw new Forbidden('You are not a member of this car.');
        }

        $vcalendar = Reader::read($calendarData);
        $vevent = $vcalendar->VEVENT;

        $booking = new Booking();
        $booking->setCar($car);
        $booking->setUser($currentUser);
        $booking->setEditor($currentUser);
        $booking->setStatus('fixed');

        $this->applyVEventToBooking($booking, $vevent);
        $this->bookingService->applyApprovalRule($booking);
        $this->assertNotInBlackout($booking, $currentUser);
        $this->assertSlotFree($booking, $currentUser);

        $this->em->persist($booking);
        $this->em->flush();

        $this->messageBus->dispatch(new BookingAddedEvent($booking->getId()));

        return null;
    }

    /** The shared availability decision (see BookingAvailability): the same rule as the web form and the API. */
    private function assertNotInBlackout(Booking $booking, \App\Entity\User $actor, ?array $previous = null): void
    {
        if (null !== $this->availability->blockingBlackout($actor, $booking->getCar(), $booking->getStartDate(), $booking->getEndDate(), $previous)) {
            throw new Forbidden('The car is not available then.');
        }
    }

    /** Owner approval: a requested or approved booking occupies its slot (same rule as the web form and the API). */
    private function assertSlotFree(Booking $booking, \App\Entity\User $actor): void
    {
        if (null !== $this->availability->blockingBooking($actor, $booking->getCar(), $booking->getStartDate(), $booking->getEndDate(), $booking)) {
            throw new Forbidden('That time is already requested or booked.');
        }
    }

    public function updateCalendarObject($calendarId, $objectUri, $calendarData): ?string
    {
        $id = $this->parseBookingId($objectUri);
        $booking = $id ? $this->bookingRepository->find($id) : null;

        if (!$booking || $booking->getCar()->getId() !== (int) $calendarId) {
            throw new NotFound('Booking not found.');
        }

        $currentUser = $this->authBackend->getCurrentUser();
        if (!$currentUser || !$booking->canEdit($currentUser)) {
            throw new Forbidden('This booking cannot be edited.');
        }

        $oldStart = $booking->getStartDate();
        $oldEnd = $booking->getEndDate();
        $vcalendar = Reader::read($calendarData);
        $booking->setEditor($currentUser);
        $this->applyVEventToBooking($booking, $vcalendar->VEVENT);
        $this->bookingService->applyApprovalRule($booking);
        $this->assertNotInBlackout($booking, $currentUser, [$oldStart, $oldEnd]);
        $this->assertSlotFree($booking, $currentUser);

        $this->em->flush();

        $this->messageBus->dispatch(new BookingUpdatedEvent($booking->getId()));

        return null;
    }

    public function deleteCalendarObject($calendarId, $objectUri)
    {
        $id = $this->parseBookingId($objectUri);
        $booking = $id ? $this->bookingRepository->find($id) : null;

        if (!$booking || $booking->getCar()->getId() !== (int) $calendarId) {
            throw new NotFound('Booking not found.');
        }

        $currentUser = $this->authBackend->getCurrentUser();
        if (!$currentUser || !$booking->canModify($currentUser)) {
            throw new Forbidden('This booking cannot be deleted.');
        }

        $event = BookingDeletedEvent::fromBooking($booking);
        $this->em->remove($booking);
        $this->em->flush();

        $this->messageBus->dispatch($event);
    }

    // -------------------------------------------------------------------------
    // Sync support (RFC 6578)
    // -------------------------------------------------------------------------

    public function getChangesForCalendar($calendarId, $syncToken, $syncLevel, $limit = null): ?array
    {
        $currentToken = $this->computeCtag((int) $calendarId);

        // Initial sync: return all objects as added
        if (empty($syncToken)) {
            $uris = array_map(
                fn(array $o) => $o['uri'],
                $this->getCalendarObjects($calendarId)
            );

            return [
                'syncToken' => $currentToken,
                'added'     => $uris,
                'modified'  => [],
                'deleted'   => [],
            ];
        }

        // Token unchanged: nothing to do
        if ($syncToken === $currentToken) {
            return [
                'syncToken' => $currentToken,
                'added'     => [],
                'modified'  => [],
                'deleted'   => [],
            ];
        }

        // Unknown token: signal that client must do a full resync
        return null;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function bookingToObjectInfo(Booking $booking): ?array
    {
        $ical = $this->bookingToIcal($booking);
        if ($ical === '') {
            return null;
        }

        return [
            'id'           => $booking->getId(),
            'uri'          => 'booking-' . $booking->getId() . '.ics',
            'lastmodified' => null,
            'etag'         => '"' . md5($ical) . '"',
            'calendarid'   => $booking->getCar()->getId(),
            'size'         => strlen($ical),
            'calendardata' => $ical,
            'component'    => 'vevent',
        ];
    }

    private function bookingToIcal(Booking $booking): string
    {
        $vcalendar = new VCalendar();
        $vevent = $vcalendar->add('VEVENT');

        $vevent->add('UID', 'booking-' . $booking->getId() . '@car-coop');
        $vevent->add('SUMMARY', $booking->getTitle() ?? '(' . $booking->getUser()?->getName() . ')');
        $vevent->add('STATUS', in_array($booking->getStatus(), ['maybe', 'requested'], true) ? 'TENTATIVE' : 'CONFIRMED');

        if (!$booking->getStartDate() || !$booking->getEndDate()) {
            return '';
        }

        $start = \DateTime::createFromInterface($booking->getStartDate());
        $end   = \DateTime::createFromInterface($booking->getEndDate());

        $zone = $booking->getCaldavTimeZone();
        // Older all-day bookings stored midnight on the inclusive last day.
        if (null === $zone && '00:00:00' === $start->format('H:i:s')
            && in_array($end->format('H:i:s'), ['00:00:00', '23:59:59'], true)) {
            $vevent->add('DTSTART', $start, ['VALUE' => 'DATE']);
            $vevent->add('DTEND', $end->modify('+1 day'), ['VALUE' => 'DATE']);
        } else {
            // Preserve stored wall times without converting through the server's timezone.
            $params = null === $zone || in_array($zone, ['floating', 'UTC'], true) ? [] : ['TZID' => $zone];
            $format = 'UTC' === $zone ? 'Ymd\THis\Z' : 'Ymd\THis';
            $vevent->add('DTSTART', $start->format($format), $params);
            $vevent->add('DTEND', $end->format($format), $params);
        }

        if ($booking->getUser()) {
            $vevent->add('ORGANIZER', 'mailto:' . $booking->getUser()->getEmail());
        }

        return $vcalendar->serialize();
    }

    private function applyVEventToBooking(Booking $booking, \Sabre\VObject\Component\VEvent $vevent): void
    {
        if (isset($vevent->SUMMARY)) {
            $booking->setTitle((string) $vevent->SUMMARY);
        }

        if (isset($vevent->DTSTART)) {
            $dtstart = $vevent->DTSTART;
            $dateOnly = !$dtstart->hasTime();
            $start = \DateTime::createFromInterface($dtstart->getDateTime());

            if ($dateOnly) {
                // A date-only (all-day) event covers whole days and its DTEND is exclusive (RFC 5545), absent = one day.
                // Stored like a blackout: 00:00:00 of the first day to 23:59:59 of the last.
                $booking->setCaldavTimeZone(null);
                $start->setTime(0, 0, 0);
                $end = isset($vevent->DTEND)
                    ? \DateTime::createFromInterface($vevent->DTEND->getDateTime())->modify('-1 day')
                    : clone $start;
                $end->setTime(23, 59, 59);
                if ($end < $start) {
                    $end = (clone $start)->setTime(23, 59, 59);
                }
            } else {
                $zone = $dtstart->isFloating() ? 'floating' : $start->getTimezone()->getName();
                $booking->setCaldavTimeZone($zone);
                $end = isset($vevent->DTEND)
                    ? \DateTime::createFromInterface($vevent->DTEND->getDateTime())
                    : (clone $start)->modify('+1 hour');
                // Both stored wall times use the start zone, even when DTEND specifies another.
                $end->setTimezone($start->getTimezone());
            }

            $booking->setStartDate($start);
            $booking->setEndDate($end);
        } elseif (isset($vevent->DTEND)) {
            $booking->setEndDate(\DateTime::createFromInterface($vevent->DTEND->getDateTime()));
        }

        if (isset($vevent->STATUS)) {
            $icalStatus = strtolower((string) $vevent->STATUS);
            $booking->setStatus($icalStatus === 'tentative' ? 'maybe' : 'fixed');
        }
    }

    private function computeCtag(int $carId): string
    {
        $bookings = $this->bookingRepository->findBy(['car' => $carId]);
        $ids = array_map(fn(Booking $b) => $b->getId(), $bookings);
        sort($ids);

        return md5($carId . '-' . implode(',', $ids) . '-' . count($ids));
    }

    private function parseBookingId(string $objectUri): ?int
    {
        if (preg_match('/^booking-(\d+)\.ics$/', $objectUri, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function getUserFromPrincipal(string $principalUri): ?\App\Entity\User
    {
        if (!str_starts_with($principalUri, 'principals/')) {
            return null;
        }

        $email = substr($principalUri, strlen('principals/'));

        return $this->userRepository->findOneBy(['email' => $email]);
    }
}
