<?php

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Entity\WorkOrder;
use App\Enum\WorkOrderStatus;
use App\Security\Voter\WorkOrderVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Test unitario puro: no arranca Symfony ni toca la BD. El Voter es una clase
 * PHP normal, así que se instancia a mano con un doble del AccessDecisionManager.
 */
final class WorkOrderVoterTest extends TestCase
{
    private WorkOrderVoter $voter;
    private User $admin;
    private User $mechanic;
    private User $otherMechanic;

    protected function setUp(): void
    {
        // El doble responde "sí" a ROLE_ADMIN solo si el token tiene ese rol.
        $decisionManager = $this->createStub(AccessDecisionManagerInterface::class);
        $decisionManager->method('decide')->willReturnCallback(
            static fn ($token, array $attributes): bool => \in_array($attributes[0], $token->getRoleNames(), true),
        );

        $this->voter = new WorkOrderVoter($decisionManager);
        $this->admin = (new User())->setEmail('jefe@test.cl')->setRoles(['ROLE_ADMIN']);
        $this->mechanic = (new User())->setEmail('m1@test.cl')->setRoles(['ROLE_MECHANIC']);
        $this->otherMechanic = (new User())->setEmail('m2@test.cl')->setRoles(['ROLE_MECHANIC']);
    }

    /** @return iterable<string, array{string, string, WorkOrderStatus, int}> */
    public static function permissionMatrix(): iterable
    {
        // [quién, permiso, estado de la OT, resultado esperado]
        yield 'jefe ve' => ['admin', WorkOrderVoter::VIEW, WorkOrderStatus::Pending, VoterInterface::ACCESS_GRANTED];
        yield 'jefe edita' => ['admin', WorkOrderVoter::EDIT, WorkOrderStatus::InProgress, VoterInterface::ACCESS_GRANTED];
        yield 'jefe elimina' => ['admin', WorkOrderVoter::DELETE, WorkOrderStatus::Pending, VoterInterface::ACCESS_GRANTED];
        yield 'jefe no edita terminada' => ['admin', WorkOrderVoter::EDIT, WorkOrderStatus::Done, VoterInterface::ACCESS_DENIED];

        yield 'mecánico asignado ve' => ['mechanic', WorkOrderVoter::VIEW, WorkOrderStatus::Pending, VoterInterface::ACCESS_GRANTED];
        yield 'mecánico asignado edita' => ['mechanic', WorkOrderVoter::EDIT, WorkOrderStatus::Pending, VoterInterface::ACCESS_GRANTED];
        yield 'mecánico asignado no elimina' => ['mechanic', WorkOrderVoter::DELETE, WorkOrderStatus::Pending, VoterInterface::ACCESS_DENIED];
        yield 'mecánico asignado no edita terminada' => ['mechanic', WorkOrderVoter::EDIT, WorkOrderStatus::Done, VoterInterface::ACCESS_DENIED];

        yield 'otro mecánico no ve' => ['otherMechanic', WorkOrderVoter::VIEW, WorkOrderStatus::Pending, VoterInterface::ACCESS_DENIED];
        yield 'otro mecánico no edita' => ['otherMechanic', WorkOrderVoter::EDIT, WorkOrderStatus::Pending, VoterInterface::ACCESS_DENIED];
    }

    #[DataProvider('permissionMatrix')]
    public function testPermissionMatrix(string $who, string $attribute, WorkOrderStatus $status, int $expected): void
    {
        $order = (new WorkOrder())->setStatus($status)->setAssignedTo($this->mechanic);
        $user = $this->{$who};
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        self::assertSame($expected, $this->voter->vote($token, $order, [$attribute]));
    }

    public function testAnonymousUserIsDenied(): void
    {
        $order = (new WorkOrder())->setAssignedTo($this->mechanic);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), $order, [WorkOrderVoter::VIEW]));
    }

    public function testAbstainsOnUnknownAttributeOrSubject(): void
    {
        $token = new UsernamePasswordToken($this->admin, 'main', $this->admin->getRoles());

        // "Abstenerse" = "no me corresponde opinar": decide otro Voter.
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new WorkOrder(), ['OTRO_PERMISO']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [WorkOrderVoter::VIEW]));
    }
}
