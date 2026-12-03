<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\CustomerFixtures;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\Address;
use App\Entity\City;
use App\Entity\Customer;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;

/**
 * Checks GET /api/customers for N+1 queries: the number of SQL queries must not grow with the number of customers.
 *
 * The queries are counted by MySQL itself (session counter Com_select), so no profiler or logger is needed.
 * The kernel is not rebooted between the requests, so the test and the request share one connection.
 */
class CustomerListQueryCountTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    private Client $client;
    private EntityManagerInterface $entityManager;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->client = $this->createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->connection = $this->entityManager->getConnection();
        static::getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
            CustomerFixtures::class,
        ]);
    }

    public function testQueryCountDoesNotGrowWithTheNumberOfCustomers(): void
    {
        $few = $this->selectsForCustomerList(4);

        $this->addCustomersWithAddress(6);
        $many = $this->selectsForCustomerList(10);

        $this->assertSame($few, $many, \sprintf('4 customers: %d SELECT queries, 10 customers: %d.', $few, $many));
    }

    private function selectsForCustomerList(int $expectedCustomers): int
    {
        $this->entityManager->clear();
        $before = $this->selectCounter();

        $response = $this->client->request('GET', '/api/customers', [
            'headers' => [
                'x-api-key' => EmployeeFixtures::tokenFor('test@example.com'),
                'Accept' => 'application/ld+json',
            ],
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertCount($expectedCustomers, $response->toArray()['hydra:member']);

        return $this->selectCounter() - $before;
    }

    private function selectCounter(): int
    {
        $row = $this->connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Com_select'");

        return (int) ($row['Value'] ?? 0);
    }

    private function addCustomersWithAddress(int $count): void
    {
        $city = $this->entityManager->getRepository(City::class)->findOneBy(['name' => 'Berlin']);
        for ($i = 1; $i <= $count; ++$i) {
            $customer = new Customer();
            $customer->setName('Extra '.$i);
            $customer->setEmail('extra'.$i.'@example.com');
            $customer->setPhone('0301234567');
            $address = new Address();
            $address->setStreet('Teststraße');
            $address->setStreetnumber('1');
            $address->setZipcode('12345');
            $address->setCity($city);
            $customer->addAddress($address);
            $this->entityManager->persist($customer);
        }
        $this->entityManager->flush();
    }
}
