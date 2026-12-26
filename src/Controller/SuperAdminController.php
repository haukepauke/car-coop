<?php

namespace App\Controller;

use App\Entity\Car;
use App\Entity\User;
use App\Message\Event\SuperAdminBroadcastEvent;
use App\Repository\CarRepository;
use App\Repository\ResetPasswordRequestRepository;
use App\Repository\UserRepository;
use App\Service\ActivityOverview;
use App\Service\ServerConfiguration;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('SERVER_ADMIN')]
class SuperAdminController extends AbstractController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly HtmlSanitizerInterface $htmlSanitizer,
    ) {}

    #[Route('/superadmin', name: 'app_superadmin')]
    public function index(
        Request $request,
        ActivityOverview $overview,
        CarRepository $carRepo,
        UserRepository $userRepo,
        ServerConfiguration $configuration,
    ): Response
    {
        $view = $request->query->get('view', 'cars');
        $filter = $request->query->get('period', 'all');
        $sort = $request->query->get('sort', 'newest');
        if (!in_array($view, ['cars', 'users'], true)
            || !in_array($filter, ['all', ...ActivityOverview::PERIODS], true)
            || !in_array($sort, ['newest', 'oldest', 'name'], true)) {
            throw $this->createNotFoundException();
        }

        $manage = $request->query->getBoolean('manage');
        $response = $this->render('superadmin/index.html.twig', [
            'view' => $view,
            'period' => $filter,
            'periods' => ActivityOverview::PERIODS,
            'sort' => $sort,
            'rows' => $overview->rows($view === 'users', $filter, $sort),
            'boardChoices' => $carRepo->boardChoices(),
            'manage' => $manage,
            'cars' => $manage ? $carRepo->findBy([], ['name' => 'ASC']) : [],
            'users' => $manage ? $userRepo->findBy([], ['name' => 'ASC']) : [],
            'configuration' => $configuration->details(),
        ]);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/superadmin/user/{id}/delete', name: 'app_superadmin_user_delete', methods: ['POST'])]
    public function deleteUser(User $user, Request $request, EntityManagerInterface $em, ResetPasswordRequestRepository $resetPasswordRepo): Response
    {
        if (!$this->isCsrfTokenValid('superadmin_user_delete_' . $user->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        /** @var User $currentUser */
        $currentUser = $this->getUser();
        if ($user->getId() === $currentUser->getId()) {
            $this->addFlash('error', $this->translator->trans('superadmin.cannot_delete_self'));
            return $this->redirectToRoute('app_superadmin');
        }

        if ($user->hasEntries()) {
            $user->deactivate();
            $user->anonymize();
            $em->persist($user);
            $em->flush();
            $this->addFlash('success', $this->translator->trans('superadmin.user_deactivated'));
        } else {
            $resetPasswordRepo->removeRequests($user);
            $em->remove($user);
            $em->flush();
            $this->addFlash('success', $this->translator->trans('superadmin.user_deleted'));
        }

        return $this->redirectToRoute('app_superadmin');
    }

    #[Route('/superadmin/broadcast', name: 'app_superadmin_broadcast', methods: ['POST'])]
    public function broadcast(Request $request, MessageBusInterface $bus, CarRepository $carRepo): Response
    {
        if (!$this->isCsrfTokenValid('superadmin_broadcast', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $subject = trim(strip_tags($request->request->get('subject', '')));
        $content = trim($this->htmlSanitizer->sanitize($request->request->get('content', '')));

        if ($subject === '' || trim(strip_tags($content)) === '') {
            $this->addFlash('error', $this->translator->trans('superadmin.broadcast.error_empty'));
            return $this->redirectToRoute('app_superadmin');
        }

        $audience = $request->request->get('audience');
        $ids = $request->request->all('cars');
        $carIds = [];
        foreach ($ids as $id) {
            if (!is_string($id) || !ctype_digit($id) || (string) (int) $id !== $id || (int) $id < 1) {
                throw new BadRequestHttpException();
            }
            $carIds[(int) $id] = (int) $id;
        }

        if ($audience === 'all' && !$carIds) {
            $carIds = null;
        } elseif ($audience !== 'selected' || !$carIds || $carRepo->count(['id' => array_values($carIds)]) !== count($carIds)) {
            $this->addFlash('error', $this->translator->trans('superadmin.broadcast.error_selection'));
            return $this->redirectToRoute('app_superadmin');
        } else {
            $carIds = array_values($carIds);
        }

        /** @var User $currentUser */
        $currentUser = $this->getUser();
        $sendEmail = $request->request->getBoolean('send_email');
        $bus->dispatch(new SuperAdminBroadcastEvent($subject, $content, $currentUser->getId(), $carIds, $sendEmail));

        $status = match (true) {
            $carIds === null => $sendEmail ? 'superadmin.broadcast.sent' : 'superadmin.broadcast.posted_all',
            $sendEmail => 'superadmin.broadcast.posted_email',
            default => 'superadmin.broadcast.posted',
        };
        $this->addFlash('success', $this->translator->trans($status));
        return $this->redirectToRoute('app_superadmin');
    }

    #[Route('/superadmin/car/{id}/delete', name: 'app_superadmin_car_delete', methods: ['POST'])]
    public function deleteCar(Car $car, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('superadmin_car_delete_' . $car->getId(), $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $em->remove($car);
        $em->flush();
        $this->addFlash('success', $this->translator->trans('superadmin.car_deleted'));

        return $this->redirectToRoute('app_superadmin');
    }
}
