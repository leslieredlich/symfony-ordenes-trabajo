<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Entity\WorkOrder;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Decide qué puede hacer un usuario con UNA orden de trabajo concreta.
 *
 * Es el equivalente a una Policy de Laravel. Symfony le pregunta a cada Voter
 * registrado "¿soportas este permiso sobre este objeto?" (supports) y, si dice
 * que sí, "¿lo concedes?" (voteOnAttribute).
 *
 * Reglas:
 * - El jefe de taller (ROLE_ADMIN) ve, edita y elimina cualquier OT.
 * - Un mecánico ve y edita solo las OT asignadas a él, y nunca elimina.
 * - Una OT terminada queda cerrada: nadie la edita.
 *
 * @extends Voter<string, WorkOrder>
 */
final class WorkOrderVoter extends Voter
{
    public const VIEW = 'WORK_ORDER_VIEW';
    public const EDIT = 'WORK_ORDER_EDIT';
    public const DELETE = 'WORK_ORDER_DELETE';

    /*
     * Symfony inyecta el servicio por el constructor (autowiring): no hay que
     * registrar nada en un ServiceProvider. Se usa el AccessDecisionManager en vez
     * de mirar $user->getRoles() para respetar la jerarquía de roles de security.yaml.
     */
    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::EDIT, self::DELETE], true)
            && $subject instanceof WorkOrder;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false; // usuario anónimo
        }

        /** @var WorkOrder $workOrder */
        $workOrder = $subject;
        $isAdmin = $this->accessDecisionManager->decide($token, ['ROLE_ADMIN']);

        return match ($attribute) {
            self::VIEW => $isAdmin || $workOrder->isAssignedTo($user),
            self::EDIT => $this->canEdit($workOrder, $user, $isAdmin, $vote),
            self::DELETE => $isAdmin,
            default => false,
        };
    }

    private function canEdit(WorkOrder $workOrder, User $user, bool $isAdmin, ?Vote $vote): bool
    {
        if ($workOrder->isDone()) {
            // El motivo aparece en el profiler y en los logs: ayuda a depurar un 403.
            $vote?->addReason('La OT está terminada y ya no se puede editar.');

            return false;
        }

        return $isAdmin || $workOrder->isAssignedTo($user);
    }
}
