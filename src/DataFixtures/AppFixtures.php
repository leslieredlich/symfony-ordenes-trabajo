<?php

namespace App\DataFixtures;

use App\Entity\User;
use App\Entity\WorkOrder;
use App\Enum\WorkOrderStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Datos de demo (equivale a un Seeder de Laravel).
 * Se cargan con: php bin/console doctrine:fixtures:load
 */
final class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $boss = $this->user('jefe@taller.cl', 'Carolina Jefa', ['ROLE_ADMIN'], 'jefe1234');
        $mechanic1 = $this->user('mecanico1@taller.cl', 'Pedro Mecánico', ['ROLE_MECHANIC'], 'mecanico1234');
        $mechanic2 = $this->user('mecanico2@taller.cl', 'Ana Mecánica', ['ROLE_MECHANIC'], 'mecanico1234');

        foreach ([$boss, $mechanic1, $mechanic2] as $user) {
            $manager->persist($user);
        }

        $orders = [
            ['María Soto', 'BCDF12', 'Cambio de pastillas de freno delanteras.', WorkOrderStatus::Pending, 0, $mechanic1],
            ['Juan Pérez', 'AB1234', 'Mantención de 30.000 km: aceite, filtros y revisión general.', WorkOrderStatus::InProgress, 45000, $mechanic1],
            ['Luis Rojas', 'KLMN34', 'Ruido en la suspensión trasera al pasar lomos de toro.', WorkOrderStatus::Pending, 0, $mechanic2],
            ['Paula Díaz', 'CD5678', 'Cambio de batería y revisión del alternador.', WorkOrderStatus::Done, 25000, $mechanic2],
            ['Andrés Muñoz', 'PQRS56', 'Diagnóstico de luz de check engine encendida.', WorkOrderStatus::Pending, 0, null],
        ];

        foreach ($orders as [$customer, $plate, $description, $status, $cost, $assignee]) {
            $manager->persist(
                (new WorkOrder())
                    ->setCustomerName($customer)
                    ->setVehiclePlate($plate)
                    ->setDescription($description)
                    ->setStatus($status)
                    ->setLaborCost($cost)
                    ->setAssignedTo($assignee)
            );
        }

        // Un solo flush al final: Doctrine agrupa todos los INSERT.
        $manager->flush();
    }

    /** @param list<string> $roles */
    private function user(string $email, string $name, array $roles, string $plainPassword): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setName($name)
            ->setRoles($roles);

        return $user->setPassword($this->hasher->hashPassword($user, $plainPassword));
    }
}
