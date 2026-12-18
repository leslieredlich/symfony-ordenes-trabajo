<?php

namespace App\Tests\Functional;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Login y logout: lo que hace el firewall antes de llegar a los controladores.
 */
final class SecurityTest extends WebTestCase
{
    private KernelBrowser $client;
    private User $mechanic;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        // El límite de intentos guarda sus contadores en el caché (en disco).
        // Se vacía para que cada test parta sin intentos acumulados.
        static::getContainer()->get('cache.rate_limiter')->clear();

        $this->mechanic = $this->createUser('m1@test.cl', 'Pedro');
    }

    public function testUserLogsInWithTheForm(): void
    {
        $this->login('m1@test.cl', 'secreto123');

        self::assertResponseRedirects('/ordenes');
        $this->client->followRedirect();
        self::assertSelectorTextContains('nav', 'Pedro');
    }

    public function testWrongPasswordShowsError(): void
    {
        $this->login('m1@test.cl', 'otra');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Correo o contraseña incorrectos');
    }

    public function testLoginIsBlockedAfterFiveFailedAttempts(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->login('m1@test.cl', 'incorrecta');
        }

        // Al sexto intento ni la contraseña correcta sirve: hay que esperar.
        $this->login('m1@test.cl', 'secreto123');

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Demasiados intentos fallidos');

        $this->client->request('GET', '/ordenes');
        self::assertResponseRedirects('/login'); // sigue sin sesión
    }

    public function testLogoutWithTheButtonEndsTheSession(): void
    {
        $this->client->loginUser($this->mechanic);
        $this->client->request('GET', '/ordenes');

        $this->client->submitForm('Salir');

        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/ordenes');
        self::assertResponseRedirects('/login');
    }

    public function testLogoutFromAnotherSiteIsRejected(): void
    {
        $this->client->loginUser($this->mechanic);

        // Un formulario en otra página que apunta a nuestro /logout.
        $this->client->request('POST', '/logout', ['_csrf_token' => 'csrf-token'], [], [
            'HTTP_ORIGIN' => 'https://sitio-malicioso.example',
        ]);

        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/ordenes');
        self::assertResponseIsSuccessful(); // la sesión sigue viva
    }

    public function testLogoutByGetIsNotAllowed(): void
    {
        $this->client->loginUser($this->mechanic);

        $this->client->request('GET', '/logout');

        self::assertResponseStatusCodeSame(405);
        $this->client->request('GET', '/ordenes');
        self::assertResponseIsSuccessful();
    }

    private function login(string $email, string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Ingresar', ['_username' => $email, '_password' => $password]);
    }

    private function createUser(string $email, string $name): User
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user = (new User())->setEmail($email)->setName($name)->setRoles(['ROLE_MECHANIC']);
        $user->setPassword($hasher->hashPassword($user, 'secreto123'));

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }
}
