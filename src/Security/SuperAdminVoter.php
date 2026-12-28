<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class SuperAdminVoter extends Voter
{
    private readonly array $emails;

    public function __construct(?string $superAdminEmails)
    {
        $this->emails = preg_split('/[,\s]+/', $superAdminEmails ?? '', -1, PREG_SPLIT_NO_EMPTY);
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === 'SERVER_ADMIN';
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $user->isActive() && $user->isVerified()
            && in_array($user->getEmail(), $this->emails, true);
    }
}
