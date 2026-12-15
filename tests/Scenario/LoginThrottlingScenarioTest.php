<?php

namespace App\Tests\Scenario;

final class LoginThrottlingScenarioTest extends ScenarioTestCase
{
    public function testRepeatedWrongPasswordsAreThrottled(): void
    {
        // a unique address: the limiter state lives in the app cache, which outlives a test
        $email = 'throttle-' . bin2hex(random_bytes(4)) . '@example.test';
        $this->createUser($email, 'RightPass123!');

        for ($i = 0; $i < 5; ++$i) {
            $this->loginThroughForm($email, 'wrong-' . $i);
        }

        // the sixth attempt is refused even with the right password
        $this->loginThroughForm($email, 'RightPass123!');
        $this->client->followRedirect();
        self::assertStringContainsString('login', $this->client->getRequest()->getUri());
    }
}
