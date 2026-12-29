<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\UserType;
use App\Form\UserTypeFormType;
use App\Message\Event\PricePerUnitChangedEvent;
use App\Security\SecurityAuditLogger;
use App\Service\ActiveCarService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class UserGroupAdminController extends AbstractController
{
    use ActiveCarScopeTrait;

    #[Route('/admin/usergroup/new', name: 'app_usergroup_new')]
    public function new(EntityManagerInterface $em, Request $request, TranslatorInterface $translator, ActiveCarService $activeCarService): Response
    {
        $car = $this->requireCarAdmin($activeCarService);

        $usergroup = new UserType();
        $usergroup->setCar($car);

        $form = $this->createForm(UserTypeFormType::class, $usergroup);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($form->getData());
            $em->flush();

            $this->addFlash('success', $translator->trans('user.group.created'));

            return $this->redirectToRoute('app_user_list', ['car' => $car->getId()]);
        }

        return $this->render(
            'admin/usergroup/new.html.twig',
            [
                'usergroupForm' => $form->createView(),
                'car' => $car,
            ]
        );
    }

    #[Route('/admin/usergroup/edit/{usergroup}', name: 'app_usergroup_edit')]
    public function edit(EntityManagerInterface $em, Request $request, UserType $usergroup, MessageBusInterface $bus, TranslatorInterface $translator, ActiveCarService $activeCarService): Response
    {
        $car = $this->requireCarAdmin($activeCarService, $usergroup);
        $wasAdmin = $usergroup->isAdmin();
        $oldPrice = $usergroup->getPricePerUnit();

        $form = $this->createForm(UserTypeFormType::class, $usergroup);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$car->hasActiveAdmin()) {
                throw $this->createAccessDeniedException('The car must retain an administrator.');
            }
            if ($wasAdmin !== $usergroup->isAdmin()) {
                foreach ($usergroup->getInvitations() as $invite) {
                    $invite->setStatus('expired');
                }
            }
            $em->wrapInTransaction(function () use ($bus, $usergroup, $oldPrice) {
                if ($usergroup->getPricePerUnit() !== $oldPrice) {
                    $bus->dispatch(new PricePerUnitChangedEvent($usergroup, $oldPrice, $usergroup->getPricePerUnit(), $this->getUser()->getId()));
                }
            });

            $this->addFlash('success', $translator->trans('user.group.updated'));

            return $this->redirectToRoute('app_user_list', ['car' => $car->getId()]);
        }

        $otherGroups = $car->getUserTypes()->filter(
            fn(UserType $g) => $g->getId() !== $usergroup->getId() && $g->isActive()
        );

        return $this->render(
            'admin/usergroup/edit.html.twig',
            [
                'usergroupForm' => $form->createView(),
                'car'           => $car,
                'usergroup'     => $usergroup,
                'otherGroups'   => $otherGroups,
            ]
        );
    }

    #[Route('/admin/usergroup/{usergroup}/move-user', name: 'app_usergroup_move_user', methods: ['POST'])]
    public function moveUser(
        Request $request,
        UserType $usergroup,
        EntityManagerInterface $em,
        TranslatorInterface $translator,
        ActiveCarService $activeCarService,
        SecurityAuditLogger $securityAuditLogger,
    ): Response {
        $car = $this->requireCarAdmin($activeCarService, $usergroup);

        if (!$this->isCsrfTokenValid('move_user_' . $usergroup->getId(), $request->request->get('_token'))) {
            $securityAuditLogger->csrfFailure('app_usergroup_move_user', [
                'target_usergroup_id' => $usergroup->getId(),
            ]);
            $this->addFlash('error', $translator->trans('error.csrf_invalid'));

            return $this->redirectToRoute('app_usergroup_edit', ['usergroup' => $usergroup->getId()]);
        }

        $userId = $request->request->getInt('user_id');
        $targetId = $request->request->getInt('target_group_id');
        $user = $usergroup->getUsers()->findFirst(
            static fn(int $key, User $member) => $member->getId() === $userId
        );
        $targetGroup = $car->getUserTypes()->findFirst(
            static fn(int $key, UserType $group) => $group->getId() === $targetId && $group->isActive()
        );

        if ($user === null || $targetGroup === null || $targetGroup === $usergroup) {
            $this->addFlash('error', $translator->trans('error.invalid_request'));

            return $this->redirectToRoute('app_usergroup_edit', ['usergroup' => $usergroup->getId()]);
        }

        $user->removeUserType($usergroup);
        $user->addUserType($targetGroup);
        if (!$car->hasActiveAdmin()) {
            throw $this->createAccessDeniedException('The car must retain an administrator.');
        }

        $em->flush();

        $this->addFlash('success', $translator->trans('user.group.user_moved'));

        return $this->redirectToRoute('app_usergroup_edit', ['usergroup' => $usergroup->getId()]);
    }

    #[Route('/admin/usergroup/delete/{usergroup}', name: 'app_usergroup_delete', methods: ['POST'])]
    public function delete(Request $request, EntityManagerInterface $em, UserType $usergroup, TranslatorInterface $translator, ActiveCarService $activeCarService, SecurityAuditLogger $securityAuditLogger): Response
    {
        $car = $this->requireCarAdmin($activeCarService, $usergroup);

        if (!$this->isCsrfTokenValid('usergroup_delete_' . $usergroup->getId(), $request->request->get('_token'))) {
            $securityAuditLogger->csrfFailure('app_usergroup_delete', [
                'target_usergroup_id' => $usergroup->getId(),
            ]);
            $this->addFlash('error', $translator->trans('error.csrf_invalid'));

            return $this->redirectToRoute('app_usergroup_edit', ['usergroup' => $usergroup->getId()]);
        }

        // only allow to delete groups without users
        if (0 === count($usergroup->getUsers()) && !$usergroup->isFixed()) {
            $em->remove($usergroup);
            $em->flush();

            $this->addFlash('success', $translator->trans('user.group.deleted'));
        } else {
            $this->addFlash('error', $translator->trans('user.group.delete_blocked'));
        }

        return $this->redirectToRoute('app_user_list', ['car' => $car->getId()]);
    }
}
