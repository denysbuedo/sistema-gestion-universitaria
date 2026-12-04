<?php

namespace App\Repository\Convenio;

use App\Entity\Convenio\Convenio;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Convenio>
 *
 * @method Convenio|null find($id, $lockMode = null, $lockVersion = null)
 * @method Convenio|null findOneBy(array $criteria, array $orderBy = null)
 * @method Convenio[]    findAll()
 * @method Convenio[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class ConvenioRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Convenio::class);
    }

    public function add(Convenio $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function edit(Convenio $entity, bool $flush = true): Convenio
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }

        return $entity;
    }

    public function remove(Convenio $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function getByIdEntidad(int $idEntidad)
    {
        $response = $this->createQueryBuilder('c')
            ->select('DISTINCT c')
            ->leftJoin('c.creadoPor', 'p')
            ->leftJoin('p.entidad', 'e')
            ->leftJoin('c.institucionesCubanas', 'participante')
            ->where('e.id = :idEntidad OR participante.id = :idEntidad')
            ->setParameter('idEntidad', $idEntidad)
            ->orderBy('c.id', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
        return $response;
    }

    /** @return Convenio[] */
    public function findWithParticipants(): array
    {
        return $this->createQueryBuilder('c')
            ->addSelect('cubana', 'extranjera', 'paisParticipante', 'paisReferencia')
            ->leftJoin('c.institucionesCubanas', 'cubana')
            ->leftJoin('c.institucionesExtranjeras', 'extranjera')
            ->leftJoin('extranjera.pais', 'paisParticipante')
            ->leftJoin('c.pais', 'paisReferencia')
            ->orderBy('c.id', \SortDirection::Descending)
            ->getQuery()->getResult();
    }

    public function getConveniosVigentes()
    {
        $fechaActual = new \DateTime();
        return $this->createQueryBuilder('c')
            ->where('c.fechaCaducidad >= :fechaActual')
            ->setParameter('fechaActual', $fechaActual->format('Y-m-d'))
            ->getQuery()
            ->getResult();
    }

    public function getConveniosVencidos()
    {
        $fechaActual = new \DateTime();
        return $this->createQueryBuilder('c')
            ->where('c.fechaCaducidad < :fechaActual')
            ->setParameter('fechaActual', $fechaActual->format('Y-m-d'))
            ->getQuery()
            ->getResult();
    }

    public function getConveniosProximosVencer(int $dias = 90)
    {
        $fechaActual = new \DateTime();
        $fechaLimite = (new \DateTime())->add(new \DateInterval("P{$dias}D"));
        
        return $this->createQueryBuilder('c')
            ->where('c.fechaCaducidad >= :fechaActual')
            ->andWhere('c.fechaCaducidad <= :fechaLimite')
            ->setParameter('fechaActual', $fechaActual->format('Y-m-d'))
            ->setParameter('fechaLimite', $fechaLimite->format('Y-m-d'))
            ->getQuery()
            ->getResult();
    }

    public function getConveniosPorTipo()
    {
        $data = $this->createQueryBuilder('c')
            ->innerJoin('c.tipo', 't')
            ->select('t.nombre as name', 'COUNT(c.id) as y')
            ->groupBy('t.id', 't.nombre')
            ->orderBy('y', \SortDirection::Descending)
            ->getQuery()
            ->getResult();
        
        $formattedData = [];
        foreach ($data as $item) {
            $formattedData[] = [
                'name' => (string)$item['name'],
                'y' => (int)$item['y']
            ];
        }
        
        return $formattedData;
    }

    public function getConveniosPorPais()
    {
        $data = $this->getEntityManager()->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT p.nombre AS name, COUNT(DISTINCT participantes.convenio_id) AS y
            FROM (
                SELECT c.id AS convenio_id, c.pais_id FROM convenio.tbd_convenio c
                WHERE c.pais_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM convenio.tbr_convenio_institucion_extranjera r
                    JOIN tramite.tbd_institucion_extranjera i ON i.id = r.institucion_id
                    WHERE r.convenio_id = c.id AND i.pais_id IS NOT NULL
                )
                UNION
                SELECT r.convenio_id, i.pais_id
                FROM convenio.tbr_convenio_institucion_extranjera r
                JOIN tramite.tbd_institucion_extranjera i ON i.id = r.institucion_id
                WHERE i.pais_id IS NOT NULL
            ) participantes
            JOIN estructura.tbn_pais p ON p.id = participantes.pais_id
            GROUP BY p.id, p.nombre
            ORDER BY y DESC, p.nombre
            LIMIT 10
            SQL);
        
        $formattedData = [];
        foreach ($data as $item) {
            $formattedData[] = [
                'name' => (string)$item['name'],
                'y' => (int)$item['y']
            ];
        }
        
        return $formattedData;
    }

    public function getConveniosPorAnio()
    {
        $sql = "SELECT EXTRACT(YEAR FROM c.fecha_suscribe) as anio, COUNT(c.id) as y 
                FROM convenio.tbd_convenio c 
                WHERE c.fecha_suscribe IS NOT NULL 
                GROUP BY anio 
                ORDER BY anio DESC 
                LIMIT 10";
        
        $stmt = $this->getEntityManager()->getConnection()->prepare($sql);
        $result = $stmt->executeQuery();
        $data = $result->fetchAllAssociative();
        
        // Convertir a formato compatible con Highcharts
        $formattedData = [];
        foreach ($data as $item) {
            $formattedData[] = [
                'name' => (string)$item['anio'],
                'y' => (int)$item['y']
            ];
        }
        
        return $formattedData;
    }

    public function getConveniosPorInstitucionCubana()
    {
        $data = $this->createQueryBuilder('c')
            ->innerJoin('c.institucionesCubanas', 'i')
            ->select('i.nombre as name', 'COUNT(DISTINCT c.id) as y')
            ->groupBy('i.id', 'i.nombre')
            ->orderBy('y', \SortDirection::Descending)
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();
        
        // Convertir a formato compatible con JSON
        $formattedData = [];
        foreach ($data as $item) {
            $formattedData[] = [
                'name' => (string)$item['name'],
                'y' => (int)$item['y']
            ];
        }
        
        return $formattedData;
    }

    public function getConveniosPorInstitucionExtranjera()
    {
        $data = $this->createQueryBuilder('c')
            ->innerJoin('c.institucionesExtranjeras', 'i')
            ->select('i.nombre as name', 'COUNT(DISTINCT c.id) as y')
            ->groupBy('i.id', 'i.nombre')
            ->orderBy('y', \SortDirection::Descending)
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();
        
        // Convertir a formato compatible con JSON
        $formattedData = [];
        foreach ($data as $item) {
            $formattedData[] = [
                'name' => (string)$item['name'],
                'y' => (int)$item['y']
            ];
        }
        
        return $formattedData;
    }

}
