<?php

namespace App\Tests\Scenario;

use App\CalDAV\CalendarBackend;

final class CalendarScenarioTest extends ScenarioTestCase
{
    public function testMissingCalendarObjectsAreOmittedFromMultiGet(): void
    {
        $backend = static::getContainer()->get(CalendarBackend::class);

        self::assertNull($backend->getCalendarObject(1, 'invalid.ics'));
        self::assertNull($backend->getCalendarObject(1, 'booking-999999.ics'));
        self::assertSame([], $backend->getMultipleCalendarObjects(1, ['invalid.ics', 'booking-999999.ics']));
    }

    public function testCalendarEventsRequireLogin(): void
    {
        $this->client->request('GET', '/fc-load-events', [
            'start' => '2026-01-01',
            'end' => '2026-01-31',
        ]);

        self::assertResponseRedirects('/en/login');
    }

    public function testCalendarEventsAreEmptyForUserWithoutCar(): void
    {
        $user = $this->createUser('calendar-without-car@test.local');
        $this->client->loginUser($user);

        $this->client->request('GET', '/fc-load-events', [
            'start' => '2026-01-01',
            'end' => '2026-01-31',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('[]', $this->client->getResponse()->getContent());
    }
}
