<?php

namespace App\Security;

use App\Entity\User;
use App\Repository\RefreshTokenRepository;
use App\Repository\ResetPasswordRequestRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\VerifyEmail\Exception\InvalidSignatureException;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

final class EmailChangeService
{
    public function __construct(
        private readonly VerifyEmailHelperInterface $signer,
        private readonly UserRepository $users,
        private readonly RefreshTokenRepository $refreshTokens,
        private readonly ResetPasswordRequestRepository $resetRequests,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly string $mailerFromEmail,
        private readonly string $mailerFromName,
    ) {}

    public function sendConfirmation(User $user): void
    {
        $link = $this->signer->generateSignature(
            'app_confirm_email_change',
            $user->getEmailChangeNonce(),
            $user->getPendingEmail(),
            ['id' => $user->getId()]
        );
        $this->send($user, $user->getPendingEmail(), 'confirm', "\n\n".$link->getSignedUrl());
    }

    public function validate(Request $request): User
    {
        $user = $this->users->find($request->query->getInt('id'));
        if (!$user || !$user->isActive() || !$user->isVerified()
            || !$user->getPendingEmail() || !$user->getEmailChangeNonce()) {
            throw new InvalidSignatureException();
        }

        $this->signer->validateEmailConfirmationFromRequest(
            $request, $user->getEmailChangeNonce(), $user->getPendingEmail()
        );

        return $user;
    }

    public function confirm(User $user, Request $request): void
    {
        $this->em->wrapInTransaction(function () use ($user, $request): void {
            // Revalidate after locking, so a newer request or password reset wins.
            $this->em->refresh($user, LockMode::PESSIMISTIC_WRITE);
            $this->validate($request);
            if ($this->users->findOneBy(['email' => $user->getPendingEmail()])) {
                throw new InvalidSignatureException();
            }

            $this->resetRequests->removeRequests($user);
            $this->refreshTokens->revokeAllActiveForUser($user, new \DateTimeImmutable());
            $user->setEmail($user->getPendingEmail());
        });
    }

    public function notifyPreviousAddress(User $user, string $address): void
    {
        $this->send($user, $address, 'changed');
    }

    private function send(User $user, string $address, string $key, string $suffix = ''): void
    {
        $text = $this->translator->trans('email_change.'.$key, [], 'messages', $user->getLocale());
        $this->mailer->send((new Email())
            ->from(new Address($this->mailerFromEmail, $this->mailerFromName))
            ->to($address)
            ->subject('Car Coop — '.$this->translator->trans('email', [], 'messages', $user->getLocale()))
            ->text($text.$suffix));
    }
}
