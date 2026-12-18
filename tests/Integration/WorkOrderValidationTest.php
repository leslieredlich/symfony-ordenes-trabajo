<?php

namespace App\Tests\Integration;

use App\Entity\WorkOrder;
use App\Enum\WorkOrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Prueba las constraints de la entidad con el validador real de Symfony.
 * KernelTestCase arranca el kernel para sacar servicios del contenedor, pero no
 * hace requests HTTP ni necesita BD.
 */
final class WorkOrderValidationTest extends KernelTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->validator = static::getContainer()->get(ValidatorInterface::class);
    }

    private function validOrder(): WorkOrder
    {
        return (new WorkOrder())
            ->setCustomerName('María Soto')
            ->setVehiclePlate('BCDF12')
            ->setDescription('Cambio de pastillas de freno.')
            ->setStatus(WorkOrderStatus::Pending)
            ->setLaborCost(0);
    }

    /** @return list<string> rutas de los campos con error */
    private function errorPaths(WorkOrder $order): array
    {
        $paths = [];
        foreach ($this->validator->validate($order) as $violation) {
            $paths[] = $violation->getPropertyPath();
        }

        return $paths;
    }

    public function testValidOrderHasNoErrors(): void
    {
        self::assertSame([], $this->errorPaths($this->validOrder()));
    }

    /** @return iterable<string, array{string}> */
    public static function validPlates(): iterable
    {
        yield 'formato antiguo' => ['AB1234'];
        yield 'formato nuevo' => ['BCDF12'];
        yield 'minúsculas con guion y espacio' => ['ab-12 34'];
        yield 'con puntos' => ['bc.df.12'];
    }

    #[DataProvider('validPlates')]
    public function testAcceptsChileanPlates(string $plate): void
    {
        self::assertSame([], $this->errorPaths($this->validOrder()->setVehiclePlate($plate)));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPlates(): iterable
    {
        yield 'muy corta' => ['AB123'];
        yield 'solo números' => ['123456'];
        yield 'letras y números invertidos' => ['1234AB'];
        yield 'demasiado larga' => ['ABCD123'];
    }

    #[DataProvider('invalidPlates')]
    public function testRejectsInvalidPlates(string $plate): void
    {
        self::assertSame(['vehiclePlate'], $this->errorPaths($this->validOrder()->setVehiclePlate($plate)));
    }

    public function testRequiredFields(): void
    {
        $order = $this->validOrder()->setCustomerName('  ')->setDescription(null)->setStatus(null);

        self::assertEqualsCanonicalizing(['customerName', 'description', 'status'], $this->errorPaths($order));
    }

    public function testDescriptionTooShort(): void
    {
        self::assertSame(['description'], $this->errorPaths($this->validOrder()->setDescription('Frenos')));
    }

    public function testLaborCostCannotBeNegative(): void
    {
        self::assertSame(['laborCost'], $this->errorPaths($this->validOrder()->setLaborCost(-1)));
    }

    public function testDoneOrderRequiresLaborCost(): void
    {
        $order = $this->validOrder()->setStatus(WorkOrderStatus::Done)->setLaborCost(0);

        self::assertSame(['laborCost'], $this->errorPaths($order));
        self::assertSame([], $this->errorPaths($order->setLaborCost(35000)));
    }
}
