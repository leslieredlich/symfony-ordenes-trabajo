<?php

namespace App\Entity;

use App\Enum\WorkOrderStatus;
use App\Repository\WorkOrderRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Orden de trabajo (OT) de un taller mecánico.
 *
 * En Doctrine la entidad es una clase PHP normal: no hereda de nada (a diferencia
 * de un modelo Eloquent). Los atributos #[ORM\...] describen cómo se guarda y los
 * #[Assert\...] qué datos son válidos. Las reglas de validación viven junto al
 * dato, no en un FormRequest aparte.
 */
#[ORM\Entity(repositoryClass: WorkOrderRepository::class)]
class WorkOrder
{
    /** Patente chilena: formato antiguo AB1234 o nuevo BCDF12. */
    public const PLATE_PATTERN = '/^([A-Z]{2}\d{4}|[A-Z]{4}\d{2})$/';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Ingresa el nombre del cliente.')]
    #[Assert\Length(max: 120, maxMessage: 'El nombre no puede superar {{ limit }} caracteres.')]
    private ?string $customerName = null;

    #[ORM\Column(length: 6)]
    #[Assert\NotBlank(message: 'Ingresa la patente.')]
    #[Assert\Regex(pattern: self::PLATE_PATTERN, message: 'La patente debe tener el formato AB1234 o BCDF12.')]
    private ?string $vehiclePlate = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Describe el trabajo a realizar.')]
    #[Assert\Length(
        min: 10,
        max: 2000,
        minMessage: 'La descripción debe tener al menos {{ limit }} caracteres.',
        maxMessage: 'La descripción no puede superar {{ limit }} caracteres.',
    )]
    private ?string $description = null;

    #[ORM\Column(enumType: WorkOrderStatus::class)]
    #[Assert\NotNull(message: 'Elige un estado.')]
    private ?WorkOrderStatus $status = WorkOrderStatus::Pending;

    /** Mano de obra en pesos chilenos (sin decimales). */
    #[ORM\Column]
    #[Assert\NotNull(message: 'Ingresa el costo de mano de obra (puede ser 0).')]
    #[Assert\PositiveOrZero(message: 'El costo no puede ser negativo.')]
    private ?int $laborCost = 0;

    /** Mecánico a cargo. Si se borra el usuario, la OT queda sin asignar. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $assignedTo = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    /**
     * Regla que depende de VARIOS campos: no cabe en una constraint de propiedad.
     * Assert\Callback se ejecuta junto con las demás validaciones.
     */
    #[Assert\Callback]
    public function validateClosing(ExecutionContextInterface $context): void
    {
        if (WorkOrderStatus::Done === $this->status && (int) $this->laborCost <= 0) {
            $context->buildViolation('Para terminar la OT registra el costo de mano de obra.')
                ->atPath('laborCost')
                ->addViolation();
        }
    }

    public function isDone(): bool
    {
        return WorkOrderStatus::Done === $this->status;
    }

    /**
     * Compara por instancia y, si ya están guardados, por id. Solo por id fallaría
     * con usuarios sin guardar: null === null daría true.
     */
    public function isAssignedTo(User $user): bool
    {
        if (null === $this->assignedTo) {
            return false;
        }

        return $this->assignedTo === $user
            || (null !== $user->getId() && $this->assignedTo->getId() === $user->getId());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomerName(): ?string
    {
        return $this->customerName;
    }

    public function setCustomerName(?string $customerName): static
    {
        $this->customerName = null === $customerName ? null : trim($customerName);

        return $this;
    }

    public function getVehiclePlate(): ?string
    {
        return $this->vehiclePlate;
    }

    /** Normaliza "ab-12 34" a "AB1234" antes de validar. */
    public function setVehiclePlate(?string $vehiclePlate): static
    {
        $this->vehiclePlate = null === $vehiclePlate
            ? null
            : strtoupper((string) preg_replace('/[\s.\-]/', '', $vehiclePlate));

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getStatus(): ?WorkOrderStatus
    {
        return $this->status;
    }

    public function setStatus(?WorkOrderStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getLaborCost(): ?int
    {
        return $this->laborCost;
    }

    public function setLaborCost(?int $laborCost): static
    {
        $this->laborCost = $laborCost;

        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): static
    {
        $this->assignedTo = $assignedTo;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
