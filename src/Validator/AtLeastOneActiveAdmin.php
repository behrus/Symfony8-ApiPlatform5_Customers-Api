<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * An active admin must not stop being one (role removed or deactivated) when he is the last active admin.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AtLeastOneActiveAdmin extends Constraint
{
    public string $message = 'At least one active admin must remain.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
