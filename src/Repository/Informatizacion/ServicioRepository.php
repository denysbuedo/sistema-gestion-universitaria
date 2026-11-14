<?php

namespace App\Repository\Informatizacion;

use App\Entity\Informatizacion\Servicio;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Servicio>
 *
 * @method Servicio|null find($id, $lockMode = null, $lockVersion = null)
 * @method Servicio|null findOneBy(array $criteria, array $orderBy = null)
 * @method Servicio[]    findAll()
 * @method Servicio[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ServicioRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Servicio::class);
    }

    public function add(Servicio $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function edit(Servicio $entity, bool $flush = true): Servicio
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }

        return $entity;
    }

    public function remove(Servicio $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function getCountByPublicoObjetivo(): array
    {
        $result = $this->createQueryBuilder('s')
            ->select('po.nombre AS name, COUNT(s.id) AS y')
            ->innerJoin('s.publicoObjetivo', 'po')
            ->groupBy('po.id, po.nombre')
            ->orderBy('y', \SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return array_map(function ($r) { return ['name' => $r['name'], 'y' => (int)$r['y']]; }, $result);
    }
}
