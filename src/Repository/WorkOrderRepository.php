<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\WorkOrder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * En Doctrine las consultas viven en el repositorio, no en la entidad
 * (en Eloquent serían scopes del modelo: WorkOrder::assignedTo($user)->get()).
 *
 * @extends ServiceEntityRepository<WorkOrder>
 */
class WorkOrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WorkOrder::class);
    }

    /**
     * OT que un usuario puede ver en el listado.
     * El jefe de taller ve todas; un mecánico, solo las asignadas a él.
     *
     * @return list<WorkOrder>
     */
    public function findVisibleTo(User $user, bool $isAdmin): array
    {
        $qb = $this->createQueryBuilder('o')
            ->leftJoin('o.assignedTo', 'm')
            ->addSelect('m') // trae el mecánico en la misma consulta: evita el problema N+1
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC');

        if (!$isAdmin) {
            $qb->andWhere('o.assignedTo = :user')
                ->setParameter('user', $user);
        }

        return $qb->getQuery()->getResult();
    }
}
