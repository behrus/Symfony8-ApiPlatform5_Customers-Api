<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Repository\EmployeeRepository;
use App\State\CreateEmployeeProcessor;
use App\State\DeleteEmployeeProcessor;
use App\Validator\AtLeastOneActiveAdmin;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EmployeeRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[AtLeastOneActiveAdmin]
#[UniqueEntity(fields: ['email'], message: 'There is already an employee with this email')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(processor: CreateEmployeeProcessor::class),
        new Patch(),
        new Delete(processor: DeleteEmployeeProcessor::class),
    ],
    normalizationContext: ['groups' => ['employee:read']],
    denormalizationContext: ['groups' => ['employee:write']],
    security: "is_granted('ROLE_ADMIN')",
)]
class Employee implements UserInterface, PasswordAuthenticatedUserInterface
{
    use TimestampableTrait;

    /** Every employee has ROLE_EMPLOYEE anyway. A new role has to be added here, or the API refuses it. */
    private const ROLES = ['ROLE_EMPLOYEE', 'ROLE_ADMIN'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['employee:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 180)]
    #[Assert\Email]
    #[Groups(['employee:read', 'employee:write'])]
    private string $email;

    /**
     * @var list<string> The employee roles
     */
    #[ORM\Column]
    #[Assert\Type('list')]
    #[Assert\Unique]
    #[Assert\All([new Assert\Choice(choices: self::ROLES)])]
    #[Groups(['employee:read', 'employee:write'])]
    private array $roles = [];

    /**
     * Unused: authentication is token-only. The default is not a valid hash,
     * so no password can ever match it. Not writable through the API.
     *
     * @var string The hashed password
     */
    #[ORM\Column]
    private string $password = '!';

    /** Set when the employee is deactivated; the API shows it as the boolean "active". */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deactivatedAt = null;

    /** The admin who created this employee. Set by the server; NULL when he is deleted or for employees from the console or fixtures. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['employee:read'])]
    #[ApiProperty(readableLink: false)]
    private ?self $createdBy = null;

    /** @var Collection<int, ApiToken> */
    #[ORM\OneToMany(
        targetEntity: ApiToken::class,
        mappedBy: 'employee',
        orphanRemoval: true
    )]
    private Collection $apiTokens;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->apiTokens = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this employee.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every employee at least has ROLE_EMPLOYEE
        $roles[] = 'ROLE_EMPLOYEE';

        return array_unique($roles);
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Strict check of the stored roles. Unlike getRoles() it is safe for invalid input (an array as a role),
     * which the validation of the roles refuses with its own violation.
     */
    public function hasAdminRole(): bool
    {
        return \in_array('ROLE_ADMIN', $this->roles, true);
    }

    #[Groups(['employee:read', 'employee:write'])]
    public function isActive(): bool
    {
        return null === $this->deactivatedAt;
    }

    public function setActive(bool $active): void
    {
        $this->deactivatedAt = $active ? null : ($this->deactivatedAt ?? new \DateTimeImmutable());
    }

    public function getDeactivatedAt(): ?\DateTimeImmutable
    {
        return $this->deactivatedAt;
    }

    public function getCreatedBy(): ?self
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?self $createdBy): void
    {
        $this->createdBy = $createdBy;
    }

    /**
     * @return Collection<int, ApiToken>
     */
    public function getApiTokens(): Collection
    {
        return $this->apiTokens;
    }

    public function addApiToken(ApiToken $apiToken): static
    {
        if (!$this->apiTokens->contains($apiToken)) {
            $this->apiTokens->add($apiToken);
            $apiToken->setEmployee($this);
        }

        return $this;
    }

    public function removeApiToken(ApiToken $apiToken): static
    {
        $this->apiTokens->removeElement($apiToken);

        return $this;
    }
}
