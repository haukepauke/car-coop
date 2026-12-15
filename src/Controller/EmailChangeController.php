<?php

namespace App\Controller;

use App\Security\EmailChangeService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

final class EmailChangeController extends AbstractController
{
    #[Route('/verify/email-change', name: 'app_confirm_email_change', methods: ['GET', 'POST'])]
    public function confirm(Request $request, EmailChangeService $changes, Security $security): Response
    {
        try {
            $user = $changes->validate($request);
            if ($request->isMethod('GET')) {
                return $this->render('registration/email_change.html.twig', ['account' => $user]);
            }
            if (!$this->isCsrfTokenValid('email_change_'.$user->getId(), $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $previous = $user->getEmail();
            $changes->confirm($user, $request);
        } catch (VerifyEmailExceptionInterface|UniqueConstraintViolationException) {
            return $this->render('registration/email_change.html.twig', ['invalid' => true], new Response(status: 400));
        }

        $response = $this->render('registration/email_change.html.twig', ['complete' => true]);
        if ($this->getUser() === $user) {
            foreach ($security->logout(false)?->headers->getCookies() ?? [] as $cookie) {
                $response->headers->setCookie($cookie);
            }
        }
        $changes->notifyPreviousAddress($user, $previous);

        return $response;
    }
}
