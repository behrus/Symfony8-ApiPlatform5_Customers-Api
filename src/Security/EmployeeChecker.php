<?php

namespace App\Security;

use App\Entity\Employee;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Symfony calls the user checker after the token has found the employee (firewall option user_checker).
 * A deactivated employee is refused with 401, although his token is still stored.
 */
final class EmployeeChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof Employee && !$user->isActive()) {
            throw new CustomUserMessageAccountStatusException('The employee is deactivated.');
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
