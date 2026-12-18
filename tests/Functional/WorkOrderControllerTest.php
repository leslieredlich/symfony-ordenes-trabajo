<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\WorkOrder;
use App\Enum\WorkOrderStatus;
use App\Repository\WorkOrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Test funcional: simula un navegador contra la app completa (rutas, firewall,
 * Voter, formularios, Twig y BD). Equivale a los Feature tests de Laravel.
 *
 * Cada test parte con la BD vacía: el esquema se recrea en setUp() sobre el
 * SQLite de test (var/data_test.db), así los tests no dependen entre sí.
 */
final class WorkOrderControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $boss;
    private User $mechanic;
    private User $otherMechanic;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $em = $this->em();

        $schemaTool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $this->boss = $this->createUser('jefe@test.cl', 'Jefa', ['ROLE_ADMIN']);
        $this->mechanic = $this->createUser('m1@test.cl', 'Pedro', ['ROLE_MECHANIC']);
        $this->otherMechanic = $this->createUser('m2@test.cl', 'Ana', ['ROLE_MECHANIC']);
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/ordenes');

        self::assertResponseRedirects('/login');
    }

    public function testUserLogsInWithTheForm(): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Ingresar', [
            '_username' => 'm1@test.cl',
            '_password' => 'secreto123',
        ]);

        self::assertResponseRedirects('/ordenes');
        $this->client->followRedirect();
        self::assertSelectorTextContains('nav', 'Pedro');
    }

    public function testWrongPasswordShowsError(): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Ingresar', ['_username' => 'm1@test.cl', '_password' => 'otra']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Correo o contraseña incorrectos');
    }

    public function testBossCreatesAWorkOrder(): void
    {
        $this->client->loginUser($this->boss);
        $this->client->request('GET', '/ordenes/nueva');

        $this->client->submitForm('Crear OT', [
            'work_order[customerName]' => 'María Soto',
            'work_order[vehiclePlate]' => 'bcdf-12',
            'work_order[description]' => 'Cambio de pastillas de freno.',
            'work_order[status]' => 'pending',
            'work_order[laborCost]' => '0',
            'work_order[assignedTo]' => (string) $this->mechanic->getId(),
        ]);

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'BCDF12'); // la patente se normalizó

        $saved = $this->repository()->findOneBy(['vehiclePlate' => 'BCDF12']);
        self::assertNotNull($saved);
        self::assertSame($this->mechanic->getId(), $saved->getAssignedTo()?->getId());
    }

    public function testInvalidFormIsShownAgainWith422(): void
    {
        $this->client->loginUser($this->boss);
        $this->client->request('GET', '/ordenes/nueva');

        $this->client->submitForm('Crear OT', [
            'work_order[customerName]' => 'María Soto',
            'work_order[vehiclePlate]' => '123',
            'work_order[description]' => 'Cambio de pastillas de freno.',
            'work_order[status]' => 'pending',
            'work_order[laborCost]' => '0',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'La patente debe tener el formato');
        self::assertSame(0, $this->repository()->count([]));
    }

    public function testMechanicOnlyListsOrdersAssignedToThem(): void
    {
        $this->createOrder('AB1234', $this->mechanic);
        $this->createOrder('CD5678', $this->otherMechanic);

        $this->client->loginUser($this->mechanic);
        $this->client->request('GET', '/ordenes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.list-group', 'AB1234');
        self::assertSelectorTextNotContains('.list-group', 'CD5678');
        self::assertSelectorNotExists('a[href="/ordenes/nueva"]'); // sin botón "Nueva OT"
    }

    public function testMechanicCannotOpenAnotherMechanicsOrder(): void
    {
        $order = $this->createOrder('CD5678', $this->otherMechanic);

        $this->client->loginUser($this->mechanic);
        $this->client->request('GET', '/ordenes/'.$order->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testMechanicEditsTheirOrderButCannotReassignIt(): void
    {
        $order = $this->createOrder('AB1234', $this->mechanic);

        $this->client->loginUser($this->mechanic);
        $crawler = $this->client->request('GET', '/ordenes/'.$order->getId().'/editar');

        self::assertCount(0, $crawler->filter('select[name="work_order[assignedTo]"]'));

        $this->client->submitForm('Guardar cambios', [
            'work_order[status]' => 'done',
            'work_order[laborCost]' => '35000',
        ]);

        self::assertResponseRedirects('/ordenes/'.$order->getId());
        $updated = $this->repository()->find($order->getId());
        self::assertSame(WorkOrderStatus::Done, $updated?->getStatus());
        self::assertSame($this->mechanic->getId(), $updated->getAssignedTo()?->getId());
    }

    public function testMechanicCannotCreateOrDelete(): void
    {
        $order = $this->createOrder('AB1234', $this->mechanic);
        $this->client->loginUser($this->mechanic);

        $this->client->request('GET', '/ordenes/nueva');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/ordenes/'.$order->getId());
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->repository()->find($order->getId()));
    }

    public function testDoneOrderCannotBeEditedEvenByTheBoss(): void
    {
        $order = $this->createOrder('AB1234', $this->mechanic, WorkOrderStatus::Done, 35000);

        $this->client->loginUser($this->boss);
        $this->client->request('GET', '/ordenes/'.$order->getId());
        self::assertSelectorTextContains('.card-footer', 'OT terminada');

        $this->client->request('GET', '/ordenes/'.$order->getId().'/editar');
        self::assertResponseStatusCodeSame(403);
    }

    public function testBossDeletesAnOrder(): void
    {
        $order = $this->createOrder('AB1234', $this->mechanic);
        $id = $order->getId();

        $this->client->loginUser($this->boss);
        $this->client->request('GET', '/ordenes/'.$id);
        $this->client->submitForm('Eliminar');

        self::assertResponseRedirects('/ordenes');
        self::assertNull($this->repository()->find($id));
    }

    public function testDeleteWithoutCsrfTokenDoesNothing(): void
    {
        $order = $this->createOrder('AB1234', $this->mechanic);

        $this->client->loginUser($this->boss);
        $this->client->request('POST', '/ordenes/'.$order->getId(), ['_token' => 'falso']);

        self::assertResponseRedirects('/ordenes/'.$order->getId());
        self::assertNotNull($this->repository()->find($order->getId()));
    }

    // ---------------------------------------------------------------- helpers

    /*
     * El cliente reinicia el kernel entre requests, así que el EntityManager se
     * pide de nuevo cada vez y se limpia para leer lo que hay en la BD de verdad.
     */
    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function repository(): WorkOrderRepository
    {
        $this->em()->clear();

        return static::getContainer()->get(WorkOrderRepository::class);
    }

    /** @param list<string> $roles */
    private function createUser(string $email, string $name, array $roles): User
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user = (new User())->setEmail($email)->setName($name)->setRoles($roles);
        $user->setPassword($hasher->hashPassword($user, 'secreto123'));

        $this->em()->persist($user);
        $this->em()->flush();

        return $user;
    }

    private function createOrder(
        string $plate,
        ?User $assignee,
        WorkOrderStatus $status = WorkOrderStatus::Pending,
        int $laborCost = 0,
    ): WorkOrder {
        $order = (new WorkOrder())
            ->setCustomerName('Cliente de prueba')
            ->setVehiclePlate($plate)
            ->setDescription('Trabajo de prueba para el test.')
            ->setStatus($status)
            ->setLaborCost($laborCost)
            ->setAssignedTo($assignee);

        $this->em()->persist($order);
        $this->em()->flush();

        return $order;
    }
}
