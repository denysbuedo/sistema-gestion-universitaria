<?php

namespace App\Repository\Evaluacion;

use App\Entity\Evaluacion\Solicitud;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Solicitud>
 *
 * @method Solicitud|null find($id, $lockMode = null, $lockVersion = null)
 * @method Solicitud|null findOneBy(array $criteria, array $orderBy = null)
 * @method Solicitud[]    findAll()
 * @method Solicitud[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class SolicitudRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Solicitud::class);
    }

    public function add(Solicitud $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function edit(Solicitud $entity, bool $flush = true): Solicitud
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }

        return $entity;
    }

    public function remove(Solicitud $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function getInformeAutoevaluacion()
    {
        $qb = $this->createQueryBuilder('qb')
            ->where("qb.informeAutoevaluacion IS NOT NULL");
        $qb->orderBy('qb.id', 'desc');
        return $qb->getQuery()->getResult();
    }
    public function getPlanTrabajo()
    {
        $qb = $this->createQueryBuilder('qb')
            ->where("qb.planTrabajo IS NOT NULL");
        $qb->orderBy('qb.id', 'desc');
        return $qb->getQuery()->getResult();
    }

    /** Los agregados no hidratan programas ni cargan sus documentos. */
    public function getDashboardSummary(?int $entidadId = null): array
    {
        $base = $this->createQueryBuilder('s')
            ->leftJoin('s.estadoSolicitud', 'estadoEval')
            ->leftJoin('s.institucion', 'institucion')
            ->leftJoin('s.programaPregrado', 'pregrado')
            ->leftJoin('s.programaPosgrado', 'posgrado');
        if ($entidadId !== null) {
            $base->leftJoin('pregrado.centroRector', 'rector')
                ->andWhere('(s.tipoSolicitud = :tipoInstitucion AND IDENTITY(institucion.estructura) = :entidad) OR (s.tipoSolicitud = :tipoPregrado AND IDENTITY(rector.estructura) = :entidad) OR (s.tipoSolicitud = :tipoPosgrado AND IDENTITY(posgrado.universidad) = :entidad)')
                ->setParameter('tipoInstitucion', 'institucion')->setParameter('tipoPregrado', 'programa_pregrado')->setParameter('tipoPosgrado', 'programa_posgrado')->setParameter('entidad', $entidadId);
        }
        $states = (clone $base)->select('estadoEval.id AS id, estadoEval.nombre AS label, COUNT(s.id) AS value, SUM(CASE WHEN s.informeAutoevaluacion IS NOT NULL THEN 1 ELSE 0 END) AS informes, SUM(CASE WHEN s.planTrabajo IS NOT NULL THEN 1 ELSE 0 END) AS planes')
            ->groupBy('estadoEval.id', 'estadoEval.nombre')->orderBy('estadoEval.id', \SortDirection::Ascending)->getQuery()->getArrayResult();
        $kpis = ['total' => 0, 'pendientes' => 0, 'informes' => 0, 'planes' => 0];
        foreach ($states as $state) {
            $kpis['total'] += (int) $state['value'];
            if (in_array((int) $state['id'], [1, 2], true)) { $kpis['pendientes'] += (int) $state['value']; }
            $kpis['informes'] += (int) $state['informes']; $kpis['planes'] += (int) $state['planes'];
        }
        $types = (clone $base)->select('s.tipoSolicitud AS label, COUNT(s.id) AS value')->groupBy('s.tipoSolicitud')->getQuery()->getArrayResult();
        $recent = (clone $base)->select("s.id, s.tipoSolicitud AS tipo, s.fechaPropuesta AS fecha, estadoEval.nombre AS estado, COALESCE(institucion.nombre, pregrado.nombre, posgrado.nombre) AS nombre")
            ->orderBy('s.id', \SortDirection::Descending)->setMaxResults(5)->getQuery()->getArrayResult();
        return ['kpis' => $kpis, 'states' => $states, 'types' => $types, 'recent' => $recent];
    }
}
