<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * In the member area, a member may only act on their own loans and reservations.
 * Whether the action is allowed by the rules (quota, overdue, queue…) is decided by the services, not here.
 *
 * @extends Voter<string, Loan|Reservation>
 */
final class MemberCirculationVoter extends Voter
{
    public const RENEW = 'MEMBER_RENEW';
    public const CANCEL = 'MEMBER_CANCEL';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (self::RENEW === $attribute && $subject instanceof Loan)
            || (self::CANCEL === $attribute && $subject instanceof Reservation);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !\in_array(User::ROLE_MEMBER, $user->getRoles(), true)) {
            return false;
        }

        $member = $user->getMember();

        return null !== $member && $subject->getMember()?->getId() === $member->getId();
    }
}
