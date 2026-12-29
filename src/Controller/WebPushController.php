<?php

namespace App\Controller;

use App\Entity\PushPreference;
use App\Entity\PushSubscription;
use App\Entity\User;
use App\Notification\BrowserInstallation;
use App\Notification\NotificationType;
use App\Notification\WebPushKeys;
use App\Notification\WebPushTransport;
use App\Service\ActiveCarService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/admin/push')]
final class WebPushController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BrowserInstallation $browser,
        private readonly WebPushKeys $keys,
    ) {}

    #[Route('', name: 'app_push_settings', methods: ['GET'])]
    public function settings(Request $request, #[CurrentUser] User $user): Response
    {
        $preferences = [];
        foreach ($this->em->getRepository(PushPreference::class)->findBy(['user' => $user]) as $pref) {
            $preferences[$pref->type->value] = $pref;
        }
        $devices = $this->em->getRepository(PushSubscription::class)->findBy([
            'user' => $user, 'platform' => 'web', 'enabled' => true,
        ]);
        return $this->render('admin/user/push.html.twig', [
            'devices' => $devices,
            'current' => $this->browser->id($request),
            'types' => NotificationType::cases(),
            'preferences' => $preferences,
            'publicKey' => $this->keys->publicKey(),
        ]);
    }

    #[Route('/preferences', name: 'app_push_preferences', methods: ['POST'])]
    public function preferences(Request $request, #[CurrentUser] User $user, TranslatorInterface $translator): Response
    {
        $this->checkToken($request, $user);
        $enabled = $request->request->all('enabled');
        $own = $request->request->all('own');
        foreach (NotificationType::cases() as $type) {
            $pref = $this->em->getRepository(PushPreference::class)->findOneBy(['user' => $user, 'type' => $type])
                ?? new PushPreference($user, $type);
            $pref->enabled = in_array($type->value, $enabled, true);
            $pref->includeOwn = in_array($type->value, $own, true);
            $this->em->persist($pref);
        }
        $this->em->flush();
        $this->addFlash('success', $translator->trans('settings.saved', [], 'push'));

        return $this->redirectToRoute('app_push_settings');
    }

    #[Route('/subscribe', name: 'app_push_subscribe', methods: ['POST'])]
    public function subscribe(Request $request, #[CurrentUser] User $user): Response
    {
        $this->checkToken($request, $user);
        if (!$this->keys->publicKey()) {
            return new Response('', 503);
        }
        $data = $request->request;
        $endpoint = $data->getString('endpoint');
        $key = $data->getString('p256dh');
        $auth = $data->getString('auth');
        $name = trim($data->getString('name'));
        if (!WebPushTransport::acceptsEndpoint($endpoint) || mb_strlen($name) > 64 || $name === ''
            || !preg_match('/^[\w-]{87}$/D', $key) || !preg_match('/^[\w-]{22}$/D', $auth)
            || !str_starts_with(base64_decode(strtr($key, '-_', '+/'), true), "\x04")) {
            return new Response('', 422);
        }

        [$id, $cookie] = $this->browser->registration($request);
        $device = new PushSubscription(
            $id, $user, 'web', $this->keys->seal($endpoint), $key, $this->keys->seal($auth),
            hash('sha256', $endpoint), $name,
        );
        try {
            $this->em->wrapInTransaction(function () use ($device, $user, $id) {
                $this->em->getConnection()->delete('push_subscription', [
                    'installation_id' => $id, 'user_id' => $user->getId(), 'platform' => 'web',
                ]);
                $this->em->persist($device);
            });
        } catch (UniqueConstraintViolationException) {
            return new Response('', 409);
        }
        $response = new Response('', 204);
        $response->headers->setCookie($cookie);

        return $response;
    }

    #[Route('/remove/{id}', name: 'app_push_remove', methods: ['POST'])]
    public function remove(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $this->checkToken($request, $user);
        $this->em->getConnection()->delete('push_subscription', [
            'installation_id' => $id, 'user_id' => $user->getId(), 'platform' => 'web',
        ]);

        return $this->redirectToRoute('app_push_settings');
    }

    #[Route('/open/{carId}/{screen}', name: 'app_push_open', methods: ['GET'])]
    public function open(int $carId, string $screen, #[CurrentUser] User $user, ActiveCarService $active): Response
    {
        foreach ($user->getCars() as $car) {
            if ($car->getId() === $carId) {
                $active->setActiveCar($car);

                return $this->redirectToRoute(match ($screen) {
                    'booking', 'calendar' => 'app_booking_show',
                    'board' => 'app_message_board',
                    'members', 'pricing' => 'app_user_list',
                    default => 'app_car_show',
                });
            }
        }

        return $this->redirectToRoute('app_car_show');
    }

    private function checkToken(Request $request, User $user): void
    {
        if (!$this->isCsrfTokenValid('push-'.$user->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }
}
