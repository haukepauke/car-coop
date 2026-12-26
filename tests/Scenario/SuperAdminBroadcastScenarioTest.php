<?php

namespace App\Tests\Scenario;

use App\Entity\Message;
use App\Entity\UserType;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;

#[WithEnvironmentVariable('SUPERADMIN', 'root@test.local')]
final class SuperAdminBroadcastScenarioTest extends ScenarioTestCase
{
    private function prepareBoards(): array
    {
        $admin = $this->createUser('root@test.local');
        $member = $this->createUser('driver@test.local');
        $ids = [];
        foreach (['Blue', 'Blue', 'Green'] as $name) {
            [$car] = $this->createCarMembership($member, $name);
            $ids[] = (string) $car->getId();
        }

        $this->client->loginUser($admin);
        $page = $this->client->request('GET', '/superadmin?view=users&period=dormant');
        self::assertResponseIsSuccessful();
        $form = $page->filterXPath('//form[@id="message-form"]');
        self::assertSame($ids, $form->filterXPath('descendant::input[@name="cars[]"]')->extract(['value']));
        self::assertSame('selected', $form->filterXPath('descendant::input[@name="audience" and @checked]')->attr('value'));
        self::assertSame('1', $form->filterXPath('descendant::div[@id="quill-editor"]/following-sibling::label/input[@name="send_email" and @checked]')->attr('value'));

        return [$ids, [
            '_token' => $form->filterXPath('descendant::input[@name="_token"]')->attr('value'),
            'subject' => 'Scheduled maintenance',
            'content' => '<p>On Friday</p>',
        ]];
    }

    public function testDefaultEmailsEachActiveMemberOfTheSelectedBoardsOnce(): void
    {
        [[$one, $two, $three], $form] = $this->prepareBoards();
        $groups = $this->em()->getRepository(UserType::class);
        $groups->findOneBy(['car' => $three, 'active' => true])->addUser($this->createUser('second@test.local'));
        $groups->findOneBy(['car' => $two, 'active' => true])->addUser($this->createUser('other@test.local'));
        $groups->findOneBy(['car' => $one, 'active' => false])->addUser($this->createUser('retired@test.local'));
        $this->em()->flush();

        $this->client->request('POST', '/superadmin/broadcast', $form + [
            'audience' => 'selected', 'cars' => [$one, $three, $one], 'send_email' => '1',
        ]);
        self::assertResponseRedirects('/superadmin');
        self::assertEmailCount(2);
        $recipients = [];
        foreach (self::getMailerMessages() as $email) {
            self::assertCount(1, $email->getTo());
            $recipients[] = $email->getTo()[0]->getAddress();
            self::assertStringContainsString('Scheduled maintenance', $email->getSubject());
            self::assertEmailHtmlBodyContains($email, 'On Friday');
        }
        self::assertEqualsCanonicalizing(['driver@test.local', 'second@test.local'], $recipients);
        $messages = $this->em()->getRepository(Message::class)->findAll();
        self::assertEqualsCanonicalizing([$one, $three], array_map(fn(Message $m) => (string) $m->getCar()->getId(), $messages));
    }

    public function testMemberOfThreeVehiclesReceivesOneEmailPerAnnouncement(): void
    {
        [$ids, $form] = $this->prepareBoards();
        foreach (['First announcement', 'Second announcement'] as $subject) {
            $this->client->request('POST', '/superadmin/broadcast', [
                'subject' => $subject,
                'audience' => 'selected',
                'cars' => $ids,
                'send_email' => '1',
            ] + $form);

            self::assertResponseRedirects('/superadmin');
            self::assertEmailCount(1);
            $email = self::getMailerMessage();
            self::assertEmailAddressContains($email, 'To', 'driver@test.local');
            self::assertStringContainsString($subject, $email->getSubject());
        }

        foreach ($ids as $id) {
            self::assertSame(2, $this->em()->getRepository(Message::class)->count(['car' => (int) $id]));
        }
    }

    public function testSelectedBoardsReceiveOnePostEachWithoutMailOrActivity(): void
    {
        [[$one, $two, $three], $form] = $this->prepareBoards();
        $this->client->request('POST', '/superadmin/broadcast', $form + [
            'audience' => 'selected', 'cars' => [$one, $three, $one],
        ]);
        self::assertResponseRedirects('/superadmin');
        self::assertEmailCount(0);
        $messages = $this->em()->getRepository(Message::class)->findAll();
        self::assertCount(2, $messages);
        self::assertEqualsCanonicalizing([$one, $three], array_map(fn(Message $m) => (string) $m->getCar()->getId(), $messages));
        foreach ($messages as $message) {
            self::assertTrue($message->isBroadcast());
            self::assertStringContainsString('Scheduled maintenance', $message->getContent());
            self::assertStringContainsString('On Friday', $message->getContent());
        }
        self::assertSame(0, $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM car WHERE last_activity_date IS NOT NULL'));

        $this->client->request('POST', '/superadmin/broadcast', $form + ['audience' => 'selected', 'cars' => [$two]]);
        self::assertResponseRedirects('/superadmin');
        self::assertEmailCount(0);
        self::assertSame(1, $this->em()->getRepository(Message::class)->count(['car' => (int) $two]));
    }

    public function testEmptyMissingStaleAndConflictingSelectionsNeverBroadcast(): void
    {
        [[$one], $form] = $this->prepareBoards();
        foreach ([
            [],
            ['audience' => 'selected'],
            ['audience' => 'selected', 'cars' => [$one, '999999']],
            ['audience' => 'all', 'cars' => [$one]],
            ['audience' => 'invalid'],
        ] as $selection) {
            $this->client->request('POST', '/superadmin/broadcast', $form + $selection + ['send_email' => '1']);
            self::assertResponseRedirects('/superadmin');
            self::assertEmailCount(0);
            self::assertSame(0, $this->em()->getRepository(Message::class)->count([]));
        }
    }

    public function testServerWideBroadcastCanPostToEveryBoardWithoutEmail(): void
    {
        [$ids, $form] = $this->prepareBoards();
        $this->client->request('POST', '/superadmin/broadcast', $form + ['audience' => 'all']);
        self::assertResponseRedirects('/superadmin');
        self::assertEmailCount(0);
        $messages = $this->em()->getRepository(Message::class)->findBy(['isBroadcast' => true]);
        self::assertEqualsCanonicalizing($ids, array_map(fn(Message $m) => (string) $m->getCar()->getId(), $messages));
        $page = $this->client->followRedirect();
        self::assertSame('Announcement posted to all boards without sending email.', $page->filterXPath('//*[contains(@class, "alert-success")]')->text());
    }

    public function testServerWideBroadcastWithEmailPostsAndSendsOneEmailPerUser(): void
    {
        [, $form] = $this->prepareBoards();
        $this->client->request('POST', '/superadmin/broadcast', $form + ['audience' => 'all', 'send_email' => '1']);
        self::assertResponseRedirects('/superadmin');
        self::assertEmailCount(2);
        self::assertSame(3, $this->em()->getRepository(Message::class)->count(['isBroadcast' => true]));
    }

    public function testRequiresServerAdminAndCsrfToken(): void
    {
        [[$one], $form] = $this->prepareBoards();
        $payload = $form + ['audience' => 'selected', 'cars' => [$one]];
        $this->client->request('POST', '/superadmin/broadcast', ['_token' => 'invalid'] + $payload);
        self::assertResponseStatusCodeSame(403);
        $this->client->loginUser($this->reloadUser('driver@test.local'));
        $this->client->request('POST', '/superadmin/broadcast', $payload);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em()->getRepository(Message::class)->count([]));
    }
}
