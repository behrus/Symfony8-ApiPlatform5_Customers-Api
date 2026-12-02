<?php

namespace App\Tests;

use ApiPlatform\Test\ApiTestCase;
use App\DataFixtures\CityFixtures;
use App\DataFixtures\CountryFixtures;
use App\DataFixtures\CustomerFixtures;
use App\DataFixtures\EmployeeFixtures;
use App\Entity\Address;
use App\Entity\Customer;
use App\Entity\Employee;
use App\Message\CustomerCreated;
use App\Tests\Support\FindsFixtureIds;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Liip\TestFixturesBundle\Services\DatabaseToolCollection;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class CustomerTest extends ApiTestCase
{
    use FindsFixtureIds;

    protected static ?bool $alwaysBootKernel = true;

    private HttpClientInterface $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = $this->createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine.orm.entity_manager');
        $this->client->getContainer()->get(DatabaseToolCollection::class)->get()->loadFixtures([
            EmployeeFixtures::class,
            CountryFixtures::class,
            CityFixtures::class,
            CustomerFixtures::class,
        ]);
    }

    public function testDeleteIsForbiddenForNormalEmployee(): void
    {
        $id = $this->firstCustomerId();

        $this->client->request('DELETE', '/api/customers/'.$id, [
            'headers' => $this->headers('test@example.com'),
        ]);

        $this->assertResponseStatusCodeSame(403);
        // The row always stays (soft delete), so the test must look at "deletedAt".
        $this->entityManager->clear();
        $this->assertNull($this->entityManager->getRepository(Customer::class)->find($id)->getDeletedAt());
    }

    public function testAdminDeleteMarksCustomerAsDeleted(): void
    {
        $id = $this->firstCustomerId();

        $this->client->request('DELETE', '/api/customers/'.$id, [
            'headers' => $this->headers('admin@example.com'),
        ]);

        $this->assertResponseStatusCodeSame(204);
        $this->entityManager->clear();
        $customer = $this->entityManager->getRepository(Customer::class)->find($id);
        $this->assertNotNull($customer, 'A customer is never deleted from the database.');
        $this->assertNotNull($customer->getDeletedAt());
    }

    public function testCreateDispatchesCustomerCreated(): void
    {
        $response = $this->client->request('POST', '/api/customers', [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/ld+json'],
            'json' => [
                'name' => 'Messenger Customer',
                'email' => 'messenger@example.com',
                'phone' => '123456',
            ],
        ]);

        $this->assertResponseStatusCodeSame(201);

        /** @var InMemoryTransport $transport */
        $transport = static::getContainer()->get('messenger.transport.async');
        $sent = $transport->getSent();
        $this->assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        $this->assertInstanceOf(CustomerCreated::class, $message);
        $this->assertSame((int) basename($response->toArray()['@id']), $message->customerId);
    }

    public function testCreateReturnsTimestamps(): void
    {
        $response = $this->client->request('POST', '/api/customers', [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/ld+json'],
            'json' => [
                'name' => 'Timestamp Customer',
                'email' => 'timestamps@example.com',
                'phone' => '123456',
            ],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $data = $response->toArray();
        $this->assertArrayHasKey('createdAt', $data);
        $this->assertArrayHasKey('updatedAt', $data);
    }

    public function testCreateWithDuplicateEmailIsRejected(): void
    {
        $this->client->request('POST', '/api/customers', [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/ld+json'],
            'json' => [
                'name' => 'Duplicate Customer',
                'email' => 'duplicate@example.com',
                'phone' => '123456',
            ],
        ]);
        $this->assertResponseStatusCodeSame(201);

        $this->client->request('POST', '/api/customers', [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/ld+json'],
            'json' => [
                'name' => 'Duplicate Customer Two',
                'email' => 'duplicate@example.com',
                'phone' => '654321',
            ],
        ]);
        $this->assertResponseStatusCodeSame(422);
    }

    public function testRejectedCreateSendsNoMessage(): void
    {
        $body = ['name' => 'Sent Once', 'email' => 'sent-once@example.com', 'phone' => '123456'];
        $options = ['headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/ld+json'], 'json' => $body];
        /** @var InMemoryTransport $transport */
        $transport = static::getContainer()->get('messenger.transport.async');

        $this->client->request('POST', '/api/customers', $options);
        $this->assertResponseStatusCodeSame(201);
        // The control: after a request that sends, the transport holds the message.
        $this->assertCount(1, $transport->getSent());

        $this->client->request('POST', '/api/customers', $options);
        $this->assertResponseStatusCodeSame(422);
        // The transport is reset when the next request starts, so it holds only the messages of this request.
        $this->assertCount(0, $transport->getSent(), 'A rejected request must not send a message.');
    }

    public function testDatabaseRejectsDuplicateEmail(): void
    {
        foreach (['First', 'Second'] as $name) {
            $customer = new Customer();
            $customer->setName($name);
            $customer->setEmail('unique-index@example.com');
            $customer->setPhone('123456');
            $this->entityManager->persist($customer);
        }

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testDeletedCustomerIsNotListed(): void
    {
        $id = $this->firstCustomerId();
        $total = $this->listCustomers()['hydra:totalItems'];

        $this->deleteAsAdmin($id);

        $list = $this->listCustomers();
        $this->assertSame($total - 1, $list['hydra:totalItems']);
        $this->assertNotContains('/api/customers/'.$id, array_column($list['hydra:member'], '@id'));
    }

    public function testDeletedCustomerAnswersNotFound(): void
    {
        $id = $this->firstCustomerId();
        $this->deleteAsAdmin($id);

        $this->client->request('GET', '/api/customers/'.$id, ['headers' => $this->headers('test@example.com')]);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('PATCH', '/api/customers/'.$id, [
            'headers' => ['Content-Type' => 'application/merge-patch+json'] + $this->headers('test@example.com'),
            'json' => ['name' => 'Changed after delete'],
        ]);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('DELETE', '/api/customers/'.$id, ['headers' => $this->headers('admin@example.com')]);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testDeleteKeepsTheAddresses(): void
    {
        $addresses = $this->entityManager->getRepository(Address::class)->count([]);
        // "Bernd Schmitt" has two addresses, so the test can fail.
        $this->assertSame(4, $addresses);

        $this->deleteAsAdmin($this->idOf(Customer::class, 'Bernd Schmitt'));

        $this->entityManager->clear();
        $this->assertSame($addresses, $this->entityManager->getRepository(Address::class)->count([]));
    }

    public function testEmailOfDeletedCustomerStaysTaken(): void
    {
        $id = $this->firstCustomerId();
        $email = $this->entityManager->getRepository(Customer::class)->find($id)->getEmail();
        $this->deleteAsAdmin($id);

        $this->client->request('POST', '/api/customers', [
            'headers' => $this->headers('test@example.com') + ['Content-Type' => 'application/ld+json'],
            'json' => ['name' => 'Same Email', 'email' => $email, 'phone' => '123456'],
        ]);

        $this->assertResponseStatusCodeSame(422);
    }

    public function testAddressesOfDeletedCustomerAreHidden(): void
    {
        $id = $this->idOf(Customer::class, 'Anna Schmidt');
        $addressId = $this->entityManager->getRepository(Customer::class)->find($id)->getAddress()->first()->getId();
        $this->client->request('GET', '/api/addresses/'.$addressId, ['headers' => $this->headers('test@example.com')]);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(4, $this->listAddresses()['hydra:totalItems']);

        $this->deleteAsAdmin($id);

        $this->client->request('GET', '/api/addresses/'.$addressId, ['headers' => $this->headers('test@example.com')]);
        $this->assertResponseStatusCodeSame(404);
        $list = $this->listAddresses();
        // The addresses of the other customers stay visible: 4 fixture addresses minus the one of "Anna Schmidt".
        $this->assertSame(3, $list['hydra:totalItems']);
        $this->assertCount(3, $list['hydra:member']);
        $this->assertNotContains('/api/addresses/'.$addressId, array_column($list['hydra:member'], '@id'));
        $this->assertNotContains('/api/customers/'.$id, array_column($list['hydra:member'], 'customer'));

        // An address of a customer who is not deleted still answers as an item.
        $otherAddressId = $this->entityManager->getRepository(Customer::class)
            ->find($this->idOf(Customer::class, 'Bernd Schmitt'))->getAddress()->first()->getId();
        $this->assertContains('/api/addresses/'.$otherAddressId, array_column($list['hydra:member'], '@id'));
        $this->client->request('GET', '/api/addresses/'.$otherAddressId, ['headers' => $this->headers('test@example.com')]);
        $this->assertResponseStatusCodeSame(200);
    }

    private function deleteAsAdmin(int $id): void
    {
        $this->client->request('DELETE', '/api/customers/'.$id, ['headers' => $this->headers('admin@example.com')]);
        $this->assertResponseStatusCodeSame(204);
    }

    /**
     * @return array<string, mixed>
     */
    private function listCustomers(): array
    {
        return $this->client->request('GET', '/api/customers', ['headers' => $this->headers('test@example.com')])->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function listAddresses(): array
    {
        return $this->client->request('GET', '/api/addresses', ['headers' => $this->headers('test@example.com')])->toArray();
    }

    private function firstCustomerId(): int
    {
        return $this->entityManager->getRepository(Customer::class)->findOneBy([])->getId();
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $email): array
    {
        $employee = $this->entityManager->getRepository(Employee::class)->findOneBy(['email' => $email]);

        return [
            'x-api-key' => EmployeeFixtures::tokenFor($employee->getEmail()),
            'Accept' => 'application/ld+json',
        ];
    }
}
