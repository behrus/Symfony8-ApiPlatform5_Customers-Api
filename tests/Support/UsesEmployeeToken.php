<?php

namespace App\Tests\Support;

use App\DataFixtures\EmployeeFixtures;

/**
 * The API token of the demo employee `test@example.com`, straight from the fixtures (no database access).
 */
trait UsesEmployeeToken
{
    private function getEmployeeApiToken(): string
    {
        return EmployeeFixtures::tokenFor('test@example.com');
    }
}
