<?php

namespace App\ApiResource;

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Entity\Address;
use App\Entity\City;
use Symfony\Component\ObjectMapper\Attribute\Map;
use Symfony\Component\ObjectMapper\Condition\IsNotNull;
use Symfony\Component\ObjectMapper\Condition\SourceClass;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The API representation of an address. The Doctrine entity {@see Address} is only used for storage.
 */
#[ApiResource(
    shortName: 'Address',
    description: 'Customer address.',
    operations: [
        new Get(
            normalizationContext: [
                'groups' => ['address:read', 'address:item:get'],
            ],
        ),
        new GetCollection(),
        new Post(),
        new Put(),
        new Patch(),
        new Delete(),
    ],
    normalizationContext: [
        'groups' => ['address:read'],
    ],
    denormalizationContext: [
        'groups' => ['address:write', 'customer:write'],
    ],
    validationContext: ['groups' => ['Default', 'address:standalone']],
    security: 'is_granted("ROLE_EMPLOYEE")',
    stateOptions: new Options(entityClass: Address::class),
)]
#[Map(source: Address::class)]
#[Map(target: Address::class)]
final class AddressResource
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    #[Groups(['address:read', 'address:write', 'customer:read', 'customer:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public string $street = '';

    #[Groups(['address:read', 'address:write', 'customer:read', 'customer:write'])]
    #[Assert\NotBlank]
    #[Assert\Length(max: 5)]
    public string $streetnumber = '';

    #[Groups(['address:read', 'address:write', 'customer:read', 'customer:write'])]
    #[Assert\NotBlank]
    #[Assert\Regex('/^\d{5}\z/', message: 'Postal code must have exactly 5 digits')]
    public string $zipcode = '';

    #[Groups(['address:read'])]
    #[Map(if: new SourceClass(Address::class))]
    public ?\DateTimeImmutable $createdAt = null;

    #[Groups(['address:read'])]
    #[Map(if: new SourceClass(Address::class))]
    public ?\DateTimeImmutable $updatedAt = null;

    // Only checked on /api/addresses: inside POST /api/customers the customer is the one being created.
    #[Groups(['address:read', 'address:write', 'customer:read'])]
    #[Assert\NotNull(message: 'An address without a customer cannot be created', groups: ['address:standalone'])]
    // A link only: without this, the shared group "customer:write" also allows an embedded customer object.
    #[ApiProperty(description: 'IRI of a customer, as shown in "@id" by GET /api/customers.', writableLink: false, example: '/api/customers/1')]
    #[Map(if: new IsNotNull())]
    public ?CustomerResource $customer = null;

    #[Groups(['address:read', 'address:write', 'customer:read', 'customer:write'])]
    #[Assert\NotNull(message: 'An address without a city cannot be created')]
    #[ApiProperty(description: 'IRI of a city, as shown in "@id" by GET /api/cities.', example: '/api/cities/1')]
    #[Map(if: new IsNotNull())]
    public ?City $city = null;
}
