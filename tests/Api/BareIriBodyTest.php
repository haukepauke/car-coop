<?php

namespace App\Tests\Api;

use App\Entity\Car;
use App\Entity\Expense;
use App\Entity\User;

/**
 * GHSA-f4fw-x2vr-6r6w (api-platform/core < 4.4.13): on a create operation the request body may be a bare JSON
 * string holding the IRI of an existing item. That item is loaded without its Get security and handed to the create
 * processor as if it were new, so the processor rewrites the existing row and the 201 response serializes it.
 * The root of a request body must be an object: a bare string is refused with 400 and nothing is written.
 */
class BareIriBodyTest extends ApiTestCase
{
    private static int $ownExpenseId;
    private static int $otherCarExpenseId;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $em        = static::em();
        $car       = $em->find(Car::class, static::$carId);
        $otherCar  = $em->find(Car::class, static::$otherCarId);
        $user      = $em->find(User::class, static::$userId);
        $otherUser = $em->find(User::class, static::$otherUserId);

        // A row of the test user's car whose editor is someone else: the create processor would set it to the caller.
        $own = (new Expense())->setType('fuel')->setName('Recorded by someone else')->setAmount(12.0)
            ->setDate(new \DateTime('2024-03-01'))->setCar($car)->setUser($user)->setEditor($otherUser);
        $em->persist($own);

        // A row of a car the test user is not a member of.
        $foreign = (new Expense())->setType('fuel')->setName('Another car')->setAmount(34.0)
            ->setDate(new \DateTime('2024-03-02'))->setCar($otherCar)->setUser($otherUser)->setEditor($otherUser);
        $em->persist($foreign);

        $em->flush();
        static::$ownExpenseId = $own->getId();
        static::$otherCarExpenseId = $foreign->getId();
    }

    public function testABareIriBodyCannotRewriteAnExistingRow(): void
    {
        $before = static::expenseCount();

        static::postBareIri('/api/expenses/'.static::$ownExpenseId);

        $this->assertResponseStatusCodeSame(400);
        static::em()->clear();
        $row = static::em()->find(Expense::class, static::$ownExpenseId);
        self::assertSame(static::$otherUserId, $row->getEditor()?->getId(), 'the existing row was rewritten');
        self::assertSame($before, static::expenseCount());
    }

    public function testABareIriBodyCannotReadAnotherCarsRow(): void
    {
        $response = static::postBareIri('/api/expenses/'.static::$otherCarExpenseId);

        $this->assertResponseStatusCodeSame(400);
        self::assertStringNotContainsString('Another car', $response->getContent(false));
    }

    /**
     * The router and the firewall match the decoded path, so a percent-encoded path reaches the same operation.
     * The HTTP test client normalizes %61 before sending, so these go straight to the kernel with the raw URI.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('encodedPaths')]
    public function testAnEncodedPathIsRefusedToo(string $path): void
    {
        $before = static::expenseCount();
        static::authClient(); // boots the kernel

        $request = \Symfony\Component\HttpFoundation\Request::create($path, 'POST', [], [], [], [
            'CONTENT_TYPE'       => 'application/ld+json',
            'HTTP_ACCEPT'        => 'application/ld+json',
            'HTTP_AUTHORIZATION' => 'Bearer '.static::$token,
        ], json_encode('/api/expenses/'.static::$ownExpenseId));
        $response = static::$kernel->handle($request);

        self::assertSame(400, $response->getStatusCode(), $path.' answered '.$response->getStatusCode());
        static::em()->clear();
        $row = static::em()->find(Expense::class, static::$ownExpenseId);
        self::assertSame(static::$otherUserId, $row->getEditor()?->getId(), 'the existing row was rewritten via '.$path);
        self::assertSame($before, static::expenseCount());
    }

    public static function encodedPaths(): iterable
    {
        yield 'encoded letter' => ['/%61pi/expenses'];
        yield 'encoded slash'  => ['/api%2Fexpenses'];
        yield 'both'           => ['/%61pi%2Fexpenses'];
    }

    /** The control: an object body still creates a new expense. */
    public function testAnObjectBodyStillCreates(): void
    {
        $before = static::expenseCount();

        static::authClient()->request('POST', '/api/expenses', ['json' => [
            'type' => 'service', 'name' => 'New row', 'amount' => 5.5, 'date' => '2024-04-15',
            'car' => static::carIri(), 'user' => static::userIri(),
        ]]);

        $this->assertResponseStatusCodeSame(201);
        self::assertSame($before + 1, static::expenseCount());
    }

    private static function postBareIri(string $iri): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return static::authClient()->request('POST', '/api/expenses', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body'    => json_encode($iri),
        ]);
    }

    private static function expenseCount(): int
    {
        static::em()->clear();

        return static::em()->getRepository(Expense::class)->count([]);
    }
}
