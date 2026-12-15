<?php

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\SuperAdminVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class SuperAdminVoterTest extends TestCase
{
    public function testCurrentConfigurationAndVerifiedActiveAddressAreRequiredEvenWithStaleRoles(): void
    {
        $user = (new User())->setEmail('admin@test.local');
        $token = new UsernamePasswordToken($user, 'main', ['ROLE_ADMIN']);
        $voter = new SuperAdminVoter('first@test.local, admin@test.local');
        $permissions = ['SERVER_ADMIN'];
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, $permissions));
        $user->setIsVerified(true);
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($token, null, $permissions));
        self::assertSame(VoterInterface::ACCESS_DENIED, (new SuperAdminVoter(null))->vote($token, null, $permissions));
        $user->setEmail('other@test.local');
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, $permissions));
        $user->setEmail('admin@test.local')->deactivate();
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, null, $permissions));
    }
}
