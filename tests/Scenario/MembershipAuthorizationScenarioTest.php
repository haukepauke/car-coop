<?php

namespace App\Tests\Scenario;

use App\Entity\Car;
use App\Entity\Expense;
use App\Entity\Invitation;
use App\Entity\User;
use App\Entity\UserType;

final class MembershipAuthorizationScenarioTest extends ScenarioTestCase
{
    /** @return array{User, Car, UserType, User, UserType} */
    private function createMembers(): array
    {
        $admin = $this->createUser('admin@test.local');
        [$car, $crew] = $this->createCarMembership($admin);
        $member = $this->createUser('member@test.local');
        $guests = (new UserType())->setName('Guests')->setPricePerUnit(0.3);
        $car->addUserType($guests);
        $guests->addUser($member);
        $this->em()->persist($guests);
        $this->em()->flush();

        return [$admin, $car, $crew, $member, $guests];
    }

    public function testMemberCannotManageGroupsOrRemoveAnotherMember(): void
    {
        [$admin, , $crew, $member, $guests] = $this->createMembers();
        $this->client->loginUser($member);
        $page = $this->client->request('GET', '/admin/user/list');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filterXPath('//form[starts-with(@action,"/admin/user/delete/")]'));
        foreach ([
            '/admin/usergroup/new',
            '/admin/usergroup/edit/'.$guests->getId(),
            '/admin/usergroup/delete/'.$guests->getId(),
            '/admin/usergroup/'.$guests->getId().'/move-user',
            '/admin/user/delete/'.$admin->getId(),
        ] as $route) {
            $this->client->request('POST', $route, [
                'user_id' => $member->getId(),
                'target_group_id' => $crew->getId(),
                'user_type_form' => ['admin' => '1'],
            ]);
            self::assertResponseStatusCodeSame(403);
        }
        $user = $this->reloadUser($member->getEmail());
        self::assertFalse($user->getCar()->isAdminUser($user));
        self::assertTrue($user->getCar()->isAdminUser($this->reloadUser($admin->getEmail())));
    }

    public function testMoveRequiresExactSourceAndActiveDestinationOnSameCar(): void
    {
        [$admin, $car, $crew, $member, $guests] = $this->createMembers();
        $otherGroup = (new UserType())->setName('Other')->setPricePerUnit(0.25);
        $car->addUserType($otherGroup);
        $this->em()->persist($otherGroup);
        $outsider = $this->createUser('outside@test.local');
        [, $foreign] = $this->createCarMembership($outsider, 'Other car');
        $retired = $car->getUserTypes()->filter(fn($g) => !$g->isActive())->first();
        $this->client->loginUser($admin);
        $page = $this->client->request('GET', '/admin/usergroup/edit/'.$guests->getId());
        $form = $page->filterXPath('//form[contains(@action,"/move-user")]')->form();

        foreach ([[$outsider, $crew], [$admin, $otherGroup], [$member, $foreign], [$member, $retired]] as [$subject, $target]) {
            $this->client->request('POST', $form->getUri(), [
                '_token' => $form['_token']->getValue(),
                'user_id' => $subject->getId(),
                'target_group_id' => $target->getId(),
            ]);
            self::assertResponseRedirects();
            $this->em()->clear();
            self::assertSame(['Guests'], $this->groupNames($member));
            self::assertSame(['Crew'], $this->groupNames($outsider));
            self::assertSame(['Crew'], $this->groupNames($admin));
        }
        $this->client->submit($form, ['target_group_id' => $crew->getId()]);
        self::assertResponseRedirects();
        $this->em()->clear();
        self::assertSame(['Crew'], $this->groupNames($member));
    }

    private function groupNames(User $user): array
    {
        return $this->reloadUser($user->getEmail())->getUserTypes()->map(fn($group) => $group->getName())->getValues();
    }

    public function testLastAdministratorCannotBeMovedOrDemoted(): void
    {
        [$admin, , $crew, , $guests] = $this->createMembers();
        $this->client->loginUser($admin);
        $page = $this->client->request('GET', '/admin/usergroup/edit/'.$crew->getId());
        $this->client->submit($page->filterXPath('//form[contains(@action,"/move-user")]')->form(), ['target_group_id' => $guests->getId()]);
        self::assertResponseStatusCodeSame(403);
        $page = $this->client->request('GET', '/admin/usergroup/edit/'.$crew->getId());
        $form = $page->filterXPath('//form[@id="user_type_form"]')->form();
        $form['user_type_form[admin]']->untick();
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(403);
        $this->em()->clear();
        $user = $this->reloadUser($admin->getEmail());
        self::assertTrue($user->getCar()->isAdminUser($user));
    }

    public function testRemovalPreservesHistoryAndOtherCarAccess(): void
    {
        [$admin, $car, $crew, $member] = $this->createMembers();
        [$other] = $this->createCarMembership($member, 'Other car');
        $expense = (new Expense())->setCar($car)->setUser($member)->setEditor($member)
            ->setType('other')->setName('Parking')->setAmount(42.5)->setDate(new \DateTime());
        $this->em()->persist($expense);
        $this->createInvitation($admin, $crew, $member->getEmail(), 'old-link');
        $this->client->loginUser($admin);
        $page = $this->client->request('GET', '/admin/user/list');
        $this->client->submit($page->filterXPath('//form[@action="/admin/user/delete/'.$member->getId().'"]')->form());
        self::assertResponseRedirects('/admin/user/list');
        $this->em()->clear();
        $user = $this->reloadUser($member->getEmail());
        $former = $this->em()->find(Car::class, $car->getId());
        self::assertSame($member->getName(), $user->getName());
        self::assertTrue($user->isActive());
        self::assertSame(42.5, $user->getBalance($former));
        self::assertTrue($former->getUsers()->contains($user));
        self::assertFalse($former->hasUser($user));
        self::assertFalse($former->isAdminUser($user));
        self::assertFalse($former->getActiveUsers()->contains($user));
        self::assertNull($this->em()->getRepository(Invitation::class)->findOneByHash('old-link'));
        self::assertCount(1, $user->getCars());
        self::assertSame($other->getId(), $user->getCar()->getId());
        self::assertTrue($user->getCar()->isAdminUser($user));
        $this->client->loginUser($user);
        $this->client->request('POST', '/admin/car/activate/'.$car->getId());
        self::assertResponseStatusCodeSame(403);
    }

    public function testRemovalFromOnlyCarPreservesLoginAndAllowsRejoining(): void
    {
        [$admin, , , $member, $guests] = $this->createMembers();
        $this->client->loginUser($admin);
        $page = $this->client->request('GET', '/admin/user/list');
        $this->client->submit($page->filterXPath('//form[@action="/admin/user/delete/'.$member->getId().'"]')->form());
        self::assertResponseRedirects();
        $this->em()->clear();
        $user = $this->reloadUser($member->getEmail());
        self::assertSame([], $user->getCars());
        self::assertTrue($user->isActive());
        $this->createInvitation($this->reloadUser($admin->getEmail()), $this->em()->find(UserType::class, $guests->getId()), $member->getEmail(), 'rejoin');
        $this->client->restart();
        $this->loginThroughForm($member->getEmail(), 'ScenarioPass123!');
        $this->followRedirectChain();
        self::assertSame('/admin/car/new', $this->client->getRequest()->getPathInfo());
        $this->client->request('GET', '/invite/accept/rejoin');
        self::assertResponseRedirects('/admin/car/show');
        $this->em()->clear();
        self::assertSame(['Guests'], $this->groupNames($member));
    }

    public function testMemberCanOnlyInviteToOrdinaryGroups(): void
    {
        [, , $crew, $member, $guests] = $this->createMembers();
        $this->client->loginUser($member);
        foreach (['/admin/user/invite', '/admin/user/invite/onboarding'] as $path) {
            $page = $this->client->request('GET', $path);
            self::assertResponseIsSuccessful();
            $select = $page->filterXPath('//select[@name="form[entries][0][userType]"]');
            self::assertSame([(string) $guests->getId()], $select->filterXPath('//option')->extract(['value']));
            $form = $page->filterXPath('//form[.//select]')->form();
            $data = $form->getPhpValues();
            $data['form']['entries'][0]['email'] = 'invitee@test.local';
            $data['form']['entries'][0]['userType'] = $crew->getId();
            $this->client->request('POST', $path, $data);
            self::assertSame(0, $this->em()->getRepository(Invitation::class)->count([]));
        }
        $this->client->submit($form, ['form[entries][0][email]' => 'invitee@test.local']);
        self::assertResponseRedirects();
        self::assertSame(1, $this->em()->getRepository(Invitation::class)->count([]));
    }

    public function testPromotingAGroupExpiresPendingInvitations(): void
    {
        [$admin, , , , $guests] = $this->createMembers();
        $this->createInvitation($admin, $guests, 'pending@test.local', 'ordinary-invite');
        $this->client->loginUser($admin);
        $page = $this->client->request('GET', '/admin/usergroup/edit/'.$guests->getId());
        $form = $page->filterXPath('//form[@id="user_type_form"]')->form();
        $form['user_type_form[admin]']->tick();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->em()->clear();
        self::assertTrue($this->em()->find(UserType::class, $guests->getId())->isAdmin());
        self::assertNull($this->em()->getRepository(Invitation::class)->findOneByHash('ordinary-invite'));
    }

    public function testAdminInviteCannotBeResentOrAcceptedAfterInviterLosesPrivileges(): void
    {
        [, , $crew, $member, $guests] = $this->createMembers();
        $guests->setAdmin(true);
        $invitee = $this->createUser('invitee@test.local');
        $invite = $this->createInvitation($member, $crew, $invitee->getEmail(), 'stale');
        $this->client->loginUser($member);
        $page = $this->client->request('GET', '/admin/user/list');
        $form = $page->filterXPath('//form[@action="/admin/invite/resend/'.$invite->getId().'"]')->form();
        $this->em()->find(UserType::class, $guests->getId())->setAdmin(false);
        $this->em()->flush();
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/register/invited/stale');
        self::assertResponseRedirects('/');
        $this->client->loginUser($invitee);
        $this->client->request('GET', '/invite/accept/stale');
        self::assertResponseRedirects('/en/login');
        self::assertSame([], $this->groupNames($invitee));
    }
}
