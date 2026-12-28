<?php

namespace App\Tests\Api;

use App\Entity\Car;
use App\Entity\Message;
use App\Entity\User;
use App\Entity\UserType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * A person who has left a car keeps no write access to that car's messages through the API, their own old ones
 * included (the web route already checks the active car).
 */
class FormerMemberMessageTest extends ApiTestCase
{
    /** @var int[] */
    private static array $extraUserIds = [];

    private static function makeMember(string $email, Car $car): User
    {
        $em     = static::em();
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail($email);
        $user->setName('Former member');
        $user->setLocale('en');
        $user->setIsVerified(true);
        $user->setNotifiedOnEvents(false);
        $user->setNotifiedOnOwnEvents(false);
        $user->setPassword($hasher->hashPassword($user, static::testPassword()));
        $em->persist($user);

        $group = new UserType();
        $group->setName('Leavers');
        $group->setPricePerUnit(0.2);
        $group->setCar($car);
        $group->addUser($user);
        $em->persist($group);

        $em->flush();
        static::$extraUserIds[] = $user->getId();

        return $user;
    }

    public static function tearDownAfterClass(): void
    {
        $em = static::em();
        $em->clear();
        foreach (static::$extraUserIds as $id) {
            $user = $em->find(User::class, $id);
            if (!$user) {
                continue;
            }
            foreach ($user->getUserTypes() as $ut) {
                $ut->removeUser($user);
            }
            $em->flush();
            foreach ($em->getRepository(Message::class)->findBy(['author' => $user]) as $message) {
                $em->remove($message);
            }
            $em->remove($user);
            $em->flush();
        }
        static::$extraUserIds = [];

        parent::tearDownAfterClass();
    }

    public function testFormerMemberCannotDeleteOwnOldMessageOfCarTheyLeft(): void
    {
        $em     = static::em();
        $car    = $em->find(Car::class, static::$carId);
        $leaver = static::makeMember('former-' . uniqid() . '@test.local', $car);

        $message = new Message();
        $message->setCar($car);
        $message->setAuthor($leaver);
        $message->setContent('Message written before leaving');
        $em->persist($message);
        $em->flush();
        $id = $message->getId();

        $auth = static::login($leaver->getEmail(), static::testPassword());

        // the person leaves the car
        $em->clear();
        $leaver = $em->find(User::class, $leaver->getId());
        foreach ($leaver->getUserTypes()->toArray() as $ut) {
            $ut->removeUser($leaver);
        }
        $em->flush();

        static::authClient($auth['token'])->request('DELETE', '/api/messages/' . $id);

        $this->assertResponseStatusCodeSame(403);
        $em->clear();
        $this->assertNotNull($em->find(Message::class, $id), 'the message must still exist');
    }

    public function testCurrentMemberCanStillDeleteOwnMessage(): void
    {
        $em     = static::em();
        $car    = $em->find(Car::class, static::$carId);
        $member = static::makeMember('current-' . uniqid() . '@test.local', $car);

        $message = new Message();
        $message->setCar($car);
        $message->setAuthor($member);
        $message->setContent('Still a member');
        $em->persist($message);
        $em->flush();
        $id = $message->getId();

        $auth = static::login($member->getEmail(), static::testPassword());
        static::authClient($auth['token'])->request('DELETE', '/api/messages/' . $id);

        $this->assertResponseStatusCodeSame(204);
    }
}
