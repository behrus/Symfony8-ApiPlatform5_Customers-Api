<?php

namespace App\Tests\Entity;

use App\Entity\Address;
use App\Entity\City;
use App\Entity\Country;
use App\Entity\Customer;
use App\Entity\Employee;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Country, City, Customer, Address and Employee set createdAt and updatedAt themselves (TimestampableTrait).
 */
class TimestampsTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    /** @var array<string, object> table name => entity */
    private array $entities;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        // Empty tables: the test creates all rows itself.
        $container->get(DatabaseToolCollection::class)->get()->loadFixtures([]);
        $this->entityManager = $container->get('doctrine.orm.entity_manager');

        $country = new Country();
        $country->setName('France');
        $city = new City();
        $city->setName('Lyon');
        $city->setCountry($country);
        $customer = new Customer();
        $customer->setName('Time Customer');
        $customer->setEmail('time@example.com');
        $customer->setPhone('123');
        $address = new Address();
        $address->setStreet('Rue');
        $address->setStreetnumber('1');
        $address->setZipcode('10115');
        $address->setCity($city);
        $address->setCustomer($customer);
        $employee = new Employee();
        $employee->setEmail('time-employee@example.com');
        $this->entities = ['country' => $country, 'city' => $city, 'customer' => $customer, 'address' => $address, 'employee' => $employee];
        foreach ($this->entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }

    public function testCreateSetsBothTimestampsToTheSameInstant(): void
    {
        foreach ($this->entities as $table => $entity) {
            $this->assertNotNull($entity->getCreatedAt(), $table);
            $this->assertEquals($entity->getCreatedAt(), $entity->getUpdatedAt(), $table.': created and updated are one instant');
        }
    }

    public function testUpdateKeepsCreatedAtAndMovesUpdatedAt(): void
    {
        $before = $this->timestamps();
        // The database stores whole seconds.
        sleep(1);
        $this->entities['country']->setName('Spain');
        $this->entities['city']->setName('Madrid');
        $this->entities['customer']->setName('Changed Customer');
        $this->entities['address']->setStreet('Calle');
        $this->entities['employee']->setEmail('changed-employee@example.com');
        $this->entityManager->flush();

        $after = $this->timestamps();
        foreach ($before as $table => $row) {
            $this->assertSame($row['created_at'], $after[$table]['created_at'], $table.': createdAt stays');
            $this->assertGreaterThan($row['updated_at'], $after[$table]['updated_at'], $table.': updatedAt moves');
        }
    }

    /**
     * @return array<string, array{created_at: string, updated_at: string}>
     */
    private function timestamps(): array
    {
        $rows = [];
        foreach (array_keys($this->entities) as $table) {
            $rows[$table] = $this->entityManager->getConnection()->fetchAssociative('SELECT created_at, updated_at FROM '.$table.' ORDER BY id LIMIT 1');
        }

        return $rows;
    }
}
