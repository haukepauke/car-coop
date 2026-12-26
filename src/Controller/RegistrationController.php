<?php

namespace App\Controller;

use App\Entity\User;
use App\Enum\CarActivity;
use App\Form\RegistrationFormType;
use App\Message\Event\InvitationAcceptedEvent;
use App\Repository\InvitationRepository;
use App\Repository\RefreshTokenRepository;
use App\Repository\ResetPasswordRequestRepository;
use App\Repository\UserRepository;
use App\Security\EmailVerifier;
use App\Security\MailRouteLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\UserAuthenticatorInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

class RegistrationController extends AbstractController
{
    use TargetPathTrait;

    private const SUPPORTED_LOCALES = ['en', 'de', 'nl', 'fr', 'es', 'pl'];

    private EmailVerifier $emailVerifier;

    public function __construct(
        EmailVerifier $emailVerifier,
        private readonly LoggerInterface $logger,
        private readonly string $mailerFromEmail,
        private readonly string $mailerFromName,
        private readonly bool $registrationOpen,
        private readonly ?string $superAdminEmails,
        private readonly MailRouteLimiter $mailLimiter,
    ) {
        $this->emailVerifier = $emailVerifier;
    }

    private function isSuperAdminEmail(string $email): bool
    {
        $emails = array_map('strtolower', preg_split('/[,\s]+/', $this->superAdminEmails ?? '', -1, PREG_SPLIT_NO_EMPTY));

        return in_array(strtolower($email), $emails, true);
    }

    private function isBotSubmission(Request $request, \Symfony\Component\Form\FormInterface $form): bool
    {
        // Honeypot: the website field must be empty
        if ('' !== (string) $form->get('website')->getData()) {
            $this->logger->info('Bot registration blocked (honeypot)', ['ip' => $request->getClientIp()]);
            return true;
        }

        // Timing: form rendered time stored in session; reject if submitted under 3 seconds
        $session = $request->getSession();
        $renderedAt = $session->get('registration_form_at');
        if ($renderedAt !== null && (time() - $renderedAt) < 3) {
            $this->logger->info('Bot registration blocked (too fast)', ['ip' => $request->getClientIp()]);
            return true;
        }

        return false;
    }

    private function applyRegistrationLocale(Request $request, TranslatorInterface $translator, ?string $locale = null): string
    {
        $requestedLocale = $locale;

        if (null === $requestedLocale) {
            $queryLocale = $request->query->get('ui_locale');
            if (\is_string($queryLocale)) {
                $requestedLocale = $queryLocale;
            }
        }

        if (!\is_string($requestedLocale) || !\in_array($requestedLocale, self::SUPPORTED_LOCALES, true)) {
            $requestedLocale = $request->getLocale();
        }

        $request->setLocale($requestedLocale);
        $translator->setLocale($requestedLocale);

        return $requestedLocale;
    }

    #[Route(
        path: '/{_locale}/register',
        name: 'app_register',
        requirements: [
            '_locale' => 'en|de|nl|fr|es|pl',
        ],
    )]
    public function register(Request $request, UserPasswordHasherInterface $userPasswordHasher, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        $uiLocale = $this->applyRegistrationLocale($request, $translator);

        if ($this->isGranted('IS_AUTHENTICATED_FULLY')) {
            // user is already authenticated: redirect them to their target page instead
            $this->addFlash('error', $translator->trans('registration.already_logged_in'));
            return $this->redirectToRoute('app_car_show');
        }
        $user = new User();
        $user->setLocale($uiLocale);
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $selectedLocale = $form->get('locale')->getData();
            if (\is_string($selectedLocale)) {
                $this->applyRegistrationLocale($request, $translator, $selectedLocale);
            }
        }

        if ($form->isSubmitted() && $form->isValid() && !$this->registrationOpen && !$this->isSuperAdminEmail((string) $user->getEmail())) {
            $form->get('email')->addError(new \Symfony\Component\Form\FormError($translator->trans('registration.closed')));
        }

        // Bot checks first: a submission the honeypot or the timing check rejects must not spend the target address's
        // quota (three rejected attempts would otherwise lock the real owner out of signing up).
        if ($form->isSubmitted() && $form->isValid() && $this->isBotSubmission($request, $form)) {
            return $this->redirectToRoute('app_login');
        }

        // Sign-up sends a mail to an address a stranger typed: cap it per IP and per address.
        $rateLimited = false;
        if ($form->isSubmitted() && $form->isValid() && !$this->mailLimiter->accept($request, (string) $user->getEmail(), MailRouteLimiter::SIGNUP)) {
            $form->get('email')->addError(new \Symfony\Component\Form\FormError($translator->trans('registration.rate_limited')));
            $rateLimited = true;
        }

        if ($form->isSubmitted() && $form->isValid()) {

            // encode the plain password
            $user->setPassword(
                $userPasswordHasher->hashPassword(
                    $user,
                    $form->get('plainPassword')->getData()
                )
            );

            // set random color to start with
            $user->setColor('#'.str_pad(dechex(mt_rand(0, 0xFFFFFF)), 6, '0', STR_PAD_LEFT));
            $user->setNotifiedOnEvents(false);
            $user->setNotifiedOnOwnEvents(false);

            $entityManager->persist($user);
            $entityManager->flush();

            // generate a signed url and email it to the user
            $this->emailVerifier->sendEmailConfirmation(
                'app_verify_email',
                $user,
                (new TemplatedEmail())
                    ->from(new Address($this->mailerFromEmail, $this->mailerFromName))
                    ->to($user->getEmail())
                    ->subject('Please Confirm your Email')
                    ->htmlTemplate('registration/confirmation_email.html.twig')
            );

            $request->getSession()->set('check_email_address', $user->getEmail());

            return $this->redirectToRoute('app_register_check_email');
        }

        $request->getSession()->set('registration_form_at', time());

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form->createView(),
        ], $rateLimited ? new Response('', Response::HTTP_TOO_MANY_REQUESTS) : null);
    }

    // Invitations are deliberately NOT closed by APP_REGISTRATION_OPEN=0: invite-only means exactly this route.
    #[Route('/register/invited/{hash}', name: 'app_register_invited')]
    public function registerInvited(
        Request $request,
        UserPasswordHasherInterface $userPasswordHasher,
        EntityManagerInterface $entityManager,
        InvitationRepository $inviteRepo,
        RefreshTokenRepository $refreshTokens,
        ResetPasswordRequestRepository $resetRequests,
        UserRepository $userRepository,
        MessageBusInterface $messageBus,
        UserAuthenticatorInterface $userAuthenticator,
        \App\Security\LoginFormAuthenticator $authenticator,
        TranslatorInterface $translator,
        $hash
    ): Response {
        $uiLocale = $this->applyRegistrationLocale($request, $translator);

        $invite = $inviteRepo->findOneByHash($hash);
        if (null === $invite || !$invite->isAuthorized()) {
            $this->addFlash('error', $translator->trans('registration.invitation_not_found'));

            return $this->redirectToRoute('app_homepage');
        }

        $existing = $userRepository->findOneBy(['email' => $invite->getEmail()]);
        if ($existing?->isVerified()) {
            return $this->redirectToRoute('app_invite_accept', ['hash' => $hash]);
        }

        $userType = $invite->getUserType();

        $car = $userType->getCar();
        // Only unfinished registrations can be completed using mailbox proof.
        if ($existing && (!$existing->isActive() || !$existing->getUserTypes()->isEmpty() || $existing->hasEntries())) {
            throw $this->createAccessDeniedException();
        }

        $user = $existing ?? new User();
        $user->setEmail($invite->getEmail());
        $user->setLocale($uiLocale);
        $form = $this->createForm(RegistrationFormType::class, $user, ['email_locked' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $selectedLocale = $form->get('locale')->getData();
            if (\is_string($selectedLocale)) {
                $this->applyRegistrationLocale($request, $translator, $selectedLocale);
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            if ($this->isBotSubmission($request, $form)) {
                return $this->redirectToRoute('app_login');
            }

            // encode the plain password
            $user->setPassword(
                $userPasswordHasher->hashPassword(
                    $user,
                    $form->get('plainPassword')->getData()
                )
            );

            // set random color to start with
            $user->setColor('#'.str_pad(dechex(mt_rand(0, 0xFFFFFF)), 6, '0', STR_PAD_LEFT));
            $user->setNotifiedOnEvents(false);
            $user->setNotifiedOnOwnEvents(false);
            if ($existing) {
                $user->setRoles([]);
                $resetRequests->removeRequests($user);
                $refreshTokens->revokeAllActiveForUser($user, new \DateTimeImmutable());
            }
            $user->addUserType($userType);
            $car->recordActivity(CarActivity::MemberJoined);
            // The email-locked form replaces any previously chosen password.
            $user->setIsVerified(true);

            $carId = $car->getId();

            $entityManager->persist($user);
            $entityManager->remove($invite);
            $entityManager->flush();

            $messageBus->dispatch(new InvitationAcceptedEvent($user->getId(), $carId));

            // log the user in directly
            return $userAuthenticator->authenticateUser($user, $authenticator, $request)
                ?? $this->redirectToRoute('app_car_show');
        }

        $request->getSession()->set('registration_form_at', time());

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form->createView(),
            'car' => $car,
        ]);
    }

    #[Route('/invite/accept/{hash}', name: 'app_invite_accept')]
    public function acceptInvite(
        string $hash,
        Request $request,
        InvitationRepository $inviteRepo,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager,
        MessageBusInterface $messageBus,
        TranslatorInterface $translator,
    ): Response {
        $invite = $inviteRepo->findOneByHash($hash);
        if (null === $invite || !$invite->isAuthorized()) {
            $this->addFlash('error', $translator->trans('registration.invitation_not_found'));
            return $this->redirectToRoute('app_login');
        }

        if (!$userRepository->findOneBy(['email' => $invite->getEmail()])?->isVerified()) {
            return $this->redirectToRoute('app_register_invited', ['hash' => $hash]);
        }

        if (!$this->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            $this->saveTargetPath($request->getSession(), 'main', $this->generateUrl('app_invite_accept', ['hash' => $hash]));
            return $this->redirectToRoute('app_login');
        }

        /** @var User $user */
        $user = $this->getUser();

        if ($user->getEmail() !== $invite->getEmail()) {
            $this->addFlash('error', $translator->trans('invitation.wrong_user'));
            return $this->redirectToRoute('app_car_show');
        }

        $userType = $invite->getUserType();
        $car = $userType->getCar();
        $carId = $car->getId();
        if ($car->hasUser($user)) {
            throw $this->createAccessDeniedException();
        }
        foreach ($user->getUserTypes()->toArray() as $previous) {
            if ($previous->getCar() === $car) {
                $user->removeUserType($previous);
            }
        }
        $user->addUserType($userType);
        $car->recordActivity(CarActivity::MemberJoined);
        $entityManager->remove($invite);
        $entityManager->flush();

        $messageBus->dispatch(new InvitationAcceptedEvent($user->getId(), $carId));

        $this->addFlash('success', $translator->trans('invitation.accepted', ['%car%' => $userType->getCar()->getName()]));

        return $this->redirectToRoute('app_car_show');
    }

    #[Route('/register/check-email', name: 'app_register_check_email')]
    public function checkEmail(Request $request): Response
    {
        $email = $request->getSession()->get('check_email_address');

        return $this->render('registration/check_email.html.twig', [
            'email' => $email,
        ]);
    }

    #[Route('/register/resend-verification', name: 'app_resend_verification', methods: ['POST'])]
    public function resendVerification(Request $request, UserRepository $userRepository): Response
    {
        if (!$this->isCsrfTokenValid('resend_verification', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $email = $request->request->get('email', '');
        $user = $userRepository->findOneBy(['email' => $email]);

        // Over the cap: send nothing but answer exactly as for any other address (no oracle).
        // Count the address the mail would go to (the stored one), not the spelling typed: the database collation
        // matches spellings that differ in case or padding. Unknown addresses still consume quota under what was typed.
        $allowed = $this->mailLimiter->accept($request, (string) ($user?->getEmail() ?? $email), MailRouteLimiter::VERIFY);

        if ($allowed && $user && !$user->isVerified()) {
            $this->emailVerifier->sendEmailConfirmation(
                'app_verify_email',
                $user,
                (new TemplatedEmail())
                    ->from(new Address($this->mailerFromEmail, $this->mailerFromName))
                    ->to($user->getEmail())
                    ->subject('Please Confirm your Email')
                    ->htmlTemplate('registration/confirmation_email.html.twig')
            );
        }

        // Always store email and redirect (don't reveal whether account exists)
        $request->getSession()->set('check_email_address', $email);

        return $this->redirectToRoute('app_register_check_email');
    }

    #[Route('/verify/email', name: 'app_verify_email')]
    public function verifyUserEmail(Request $request, TranslatorInterface $translator, UserRepository $userRepository): Response
    {
        /** @var App\Entity\User */
        $user = null;

        // validate email confirmation link, sets User::isVerified=true and persists
        try {
            $user = $this->emailVerifier->handleEmailConfirmation($request, $userRepository);
        } catch (VerifyEmailExceptionInterface $exception) {
            $this->addFlash('verify_email_error', $translator->trans($exception->getReason(), [], 'VerifyEmailBundle'));
            return $this->redirectToRoute('app_homepage');
        }

        // @TODO Change the redirect on success and handle or remove the flash message in your templates
        $this->addFlash('success', $translator->trans('registration.email_verified'));

        if ($user->getUserTypes()->isEmpty()) {
            // A user without user types is new without car, redirect to the car creation page
            return $this->redirectToRoute('app_car_new');
        }

        // All other users are redirected to the Car page
        return $this->redirectToRoute('app_car_show');
    }
}
