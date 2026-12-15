<?php

namespace App\Tests\Scenario;

use App\Entity\Message;
use App\Entity\UserType;
use App\Enum\CarActivity;
use App\Service\ActivityOverview;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;

#[WithEnvironmentVariable('SUPERADMIN', 'root@test.local')]
final class ActivityOverviewScenarioTest extends ScenarioTestCase
{
    public function testServerRendersOnlyPermittedActivityAndLoadsManagementOnDemand(): void
    {
        $admin = $this->createUser('root@test.local', name: 'Root');
        $owner = $this->createUser('owner@test.local', name: 'Private Driver');
        $member = $this->createUser('member@test.local');
        $third = $this->createUser('third@test.local');
        [$large, $crew] = $this->createCarMembership($owner, 'Large group');
        $crew->addUser($member)->addUser($third);
        [$small, $pair] = $this->createCarMembership($owner, 'Small group');
        $pair->addUser($member)->addUser($this->createUser('unverified@test.local', verified: false));
        $this->createCarMembership($owner, 'Unknown group');
        $large->recordActivity(CarActivity::TripCreated);
        $small->recordActivity(CarActivity::ExpenseCreated);
        $owner->setLastLogin(new \DateTime('2005-04-04'));
        $this->em()->flush();
        $this->em()->getConnection()->update('car', [
            'last_activity_date' => (new \DateTimeImmutable('-60 days'))->format('Y-m-d'),
        ], ['id' => $small->getId()]);
        $this->client->loginUser($admin);

        $page = $this->client->request('GET', '/superadmin');
        self::assertResponseIsSuccessful();
        $rows = $page->filterXPath('//section[@aria-labelledby="activity-title"]//tbody/tr');
        self::assertCount(3, $rows);
        self::assertStringContainsString('Trip created', $rows->eq(0)->text());
        self::assertStringContainsString(date('Y'), $rows->eq(0)->text());
        self::assertSame('Small group Hidden for privacy 31–90 days ago', $rows->eq(1)->text());
        self::assertStringNotContainsString('Hidden for privacy', $rows->eq(0)->text());
        self::assertStringNotContainsString('Hidden for privacy', $rows->eq(2)->text());
        self::assertStringContainsString('No record yet', $rows->eq(2)->text());
        $html = $this->client->getResponse()->getContent();
        foreach (['Expense created', 'expense_created', 'Private Driver', 'owner@test.local'] as $hidden) {
            self::assertStringNotContainsString($hidden, $html);
        }

        $page = $this->client->request('GET', '/superadmin?period=quiet');
        self::assertSame(['Small group'], $page->filterXPath('//tbody/tr/td[1]')->extract(['_text']));
        $page = $this->client->request('GET', '/superadmin?sort=oldest');
        self::assertSame(['Small group', 'Large group', 'Unknown group'], $page->filterXPath('//tbody/tr/td[1]')->extract(['_text']));

        $page = $this->client->request('GET', '/superadmin?view=users');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Private Driver', $page->text());
        self::assertStringNotContainsString('owner@test.local', $page->text());
        self::assertStringNotContainsString('Trip created', $page->text());
        self::assertStringNotContainsString('2005', $page->text());
        $page = $this->client->request('GET', '/superadmin?manage=1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('owner@test.local', $page->text());
        self::assertStringNotContainsString('2005', $page->text());
    }

    public function testWebVisitAndBackgroundMessagesDoNotCountAsCarChanges(): void
    {
        $user = $this->createUser('visitor@test.local');
        [$car] = $this->createCarMembership($user);
        $this->em()->persist((new Message())->setCar($car)->setContent('System'));
        $this->em()->persist((new Message())->setCar($car)->setAuthor($user)->setIsBroadcast(true)->setContent('Broadcast'));
        $this->em()->flush();
        $this->client->loginUser($user);
        $this->client->request('GET', '/admin/car/show');
        self::assertResponseIsSuccessful();
        $db = $this->em()->getConnection();
        self::assertNull($db->fetchOne('SELECT last_activity_date FROM car'));
        self::assertSame(date('Y-m-d'), $db->fetchOne('SELECT last_active_date FROM user'));
    }

    public function testRejectedPostsDoNotReplaceLastChangeAndMemberPostsDo(): void
    {
        $user = $this->createUser('poster@test.local');
        [$car] = $this->createCarMembership($user);
        $car->recordActivity(CarActivity::PaymentCreated);
        $this->em()->flush();
        $this->client->loginUser($user);
        $this->client->request('POST', '/admin/messages/new', ['content' => 'Rejected']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame('payment_created', $this->em()->getConnection()->fetchOne('SELECT last_activity_type FROM car'));
        self::assertNull($this->em()->getConnection()->fetchOne('SELECT last_active_date FROM user'));

        $page = $this->client->request('GET', '/admin/messages');
        $token = $page->filterXPath('//form[@id="message-form"]/input[@name="_token"]')->attr('value');
        $this->client->request('POST', '/admin/messages/new', ['content' => 'Private note', '_token' => $token]);
        self::assertResponseRedirects('/admin/messages');
        self::assertSame('message_posted', $this->em()->getConnection()->fetchOne('SELECT last_activity_type FROM car'));
    }

    public function testBackgroundApiReadsDoNotMarkAccountActiveAndDeactivationClearsDay(): void
    {
        $user = $this->createUser('app@test.local');
        $this->client->jsonRequest('POST', '/api/login', ['email' => $user->getEmail(), 'password' => 'ScenarioPass123!']);
        self::assertResponseIsSuccessful();
        $token = json_decode($this->client->getResponse()->getContent(), true)['token'];
        $db = $this->em()->getConnection();
        self::assertSame(date('Y-m-d'), $db->fetchOne('SELECT last_active_date FROM user'));
        $db->update('user', ['last_active_date' => '2020-05-04'], ['id' => $user->getId()]);
        $this->client->request('GET', '/api/me', [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        self::assertSame('2020-05-04', $this->em()->getConnection()->fetchOne('SELECT last_active_date FROM user'));
        $this->reloadUser('app@test.local')->deactivate();
        $this->em()->flush();
        self::assertNull($this->em()->getConnection()->fetchOne('SELECT last_active_date FROM user'));
    }

    public function testExcludingRetiredMembersAndDuplicateMembershipsProtectsSmallGroups(): void
    {
        $first = $this->createUser('first@test.local');
        $second = $this->createUser('second@test.local');
        $former = $this->createUser('former@test.local');
        [$car, $group] = $this->createCarMembership($first);
        $group->addUser($second);
        $car->getUserTypes()->last()->addUser($former);
        $other = (new UserType())->setCar($car)->setName('Other')->setPricePerUnit(1);
        $other->addUser($first);
        $this->em()->persist($other);
        $car->recordActivity(CarActivity::BookingUpdated);
        $this->em()->flush();
        $row = static::getContainer()->get(ActivityOverview::class)->rows(false, 'all', 'name')[0];
        self::assertSame('recent', $row['period']);
        self::assertNull($row['date']);
        self::assertNull($row['type']);
    }

    public function testCalendarDayBoundaries(): void
    {
        $today = new \DateTimeImmutable('2026-04-05', new \DateTimeZone('Europe/Berlin'));
        foreach ([0 => 'recent', 30 => 'recent', 31 => 'quiet', 90 => 'quiet', 91 => 'dormant'] as $days => $period) {
            self::assertSame($period, ActivityOverview::period($today->modify("-$days days"), $today));
        }
        self::assertSame('unknown', ActivityOverview::period(null, $today));
    }
}
