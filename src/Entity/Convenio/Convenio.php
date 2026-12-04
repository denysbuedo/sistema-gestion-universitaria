<?php

namespace App\Entity\Convenio;

use App\Entity\BaseNomenclator;
use App\Entity\Institucion\Institucion;
use App\Entity\Tramite\InstitucionExtranjera;
use App\Entity\Estructura\Pais;
use App\Entity\Estructura\Estructura;
use Doctrine\ORM\Mapping as ORM;
use App\Doctrine\Attribute\Timestampable;
use App\Entity\Personal\Persona;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

#[ORM\Table(name: 'convenio.tbd_convenio')]
#[ORM\Entity]
class Convenio
{
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $documentoNombreOriginal = null;

    #[ORM\Column(type: 'string', length: 180, nullable: true)]
    private ?string $creadoPorCuenta = null;

    public function getDocumentoNombreOriginal(): ?string { return $this->documentoNombreOriginal; }
    public function setDocumentoNombreOriginal(?string $name): void { $this->documentoNombreOriginal = $name; }
    public function getCreadoPorCuenta(): ?string { return $this->creadoPorCuenta; }
    public function setCreadoPorCuenta(?string $account): void { $this->creadoPorCuenta = $account; }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    protected ?int $id;

    #[Timestampable(on: 'create')]
    #[ORM\Column(type: 'datetime')]
    protected $creado;

    #[Timestampable(on: 'update')]
    #[ORM\Column(type: 'datetime')]
    protected $actualizado;

    #[ORM\Column(type: 'string', nullable: false)]
    private ?string $nombre = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $descripcion = null;

    #[ORM\Column(type: 'boolean', nullable: false)]
    private ?bool $activo = false;

    #[ORM\JoinColumn(nullable: true)]
    #[ORM\ManyToOne(targetEntity: \App\Entity\Convenio\Modalidad::class)]
    private ?Modalidad $modalidad;

    #[ORM\JoinColumn(nullable: true)]
    #[ORM\ManyToOne(targetEntity: \App\Entity\Convenio\Region::class)]
    private ?Region $region;

    #[ORM\JoinColumn(nullable: true)]
    #[ORM\ManyToOne(targetEntity: \App\Entity\Convenio\Tipo::class)]
    private ?Tipo $tipo;

    #[ORM\JoinColumn(nullable: true)]
    #[ORM\ManyToOne(targetEntity: \App\Entity\Estructura\Estructura::class)]
    private ?Estructura $institucionCubana = null;


    #[ORM\JoinColumn(nullable: true)]
    #[ORM\ManyToOne(targetEntity: \App\Entity\Tramite\InstitucionExtranjera::class)]
    private ?InstitucionExtranjera $institucionExtranjera = null;

    /** @var Collection<int, Estructura> */
    #[ORM\ManyToMany(targetEntity: Estructura::class)]
    #[ORM\JoinTable(name: 'convenio.tbr_convenio_institucion_cubana')]
    #[ORM\JoinColumn(name: 'convenio_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'institucion_id', referencedColumnName: 'id')]
    #[ORM\OrderBy(['nombre' => 'ASC'])]
    private Collection $institucionesCubanas;

    /** @var Collection<int, InstitucionExtranjera> */
    #[ORM\ManyToMany(targetEntity: InstitucionExtranjera::class)]
    #[ORM\JoinTable(name: 'convenio.tbr_convenio_institucion_extranjera')]
    #[ORM\JoinColumn(name: 'convenio_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'institucion_id', referencedColumnName: 'id')]
    #[ORM\OrderBy(['nombre' => 'ASC'])]
    private Collection $institucionesExtranjeras;

    public function __construct()
    {
        $this->institucionesCubanas = new ArrayCollection();
        $this->institucionesExtranjeras = new ArrayCollection();
    }

    public function getInstitucionesCubanas(): Collection { return $this->institucionesCubanas; }
    public function getInstitucionesExtranjeras(): Collection { return $this->institucionesExtranjeras; }

    public function setInstitucionesCubanas(iterable $instituciones): void
    {
        $selected = is_array($instituciones) ? $instituciones : iterator_to_array($instituciones);
        $this->institucionesCubanas->clear();
        foreach ($selected as $institucion) {
            if (!$this->institucionesCubanas->contains($institucion)) {
                $this->institucionesCubanas->add($institucion);
            }
        }
        // Conserva una referencia para consumidores antiguos y reversión de código.
        $this->institucionCubana = $this->institucionesCubanas->first() ?: null;
    }

    public function setInstitucionesExtranjeras(iterable $instituciones): void
    {
        $selected = is_array($instituciones) ? $instituciones : iterator_to_array($instituciones);
        $this->institucionesExtranjeras->clear();
        foreach ($selected as $institucion) {
            if (!$this->institucionesExtranjeras->contains($institucion)) {
                $this->institucionesExtranjeras->add($institucion);
            }
        }
        $this->institucionExtranjera = $this->institucionesExtranjeras->first() ?: null;
    }

    public function getInstitucionesCubanasNombres(): string
    {
        return implode('; ', $this->institucionesCubanas->map(static fn (Estructura $i) => $i->getNombre())->toArray());
    }

    public function getInstitucionesExtranjerasNombres(): string
    {
        return implode('; ', $this->institucionesExtranjeras->map(static fn (InstitucionExtranjera $i) => $i->getNombre())->toArray());
    }

    /** @return Pais[] */
    public function getPaisesParticipantes(): array
    {
        $paises = [];
        foreach ($this->institucionesExtranjeras as $institucion) {
            if ($pais = $institucion->getPais()) { $paises[$pais->getId()] = $pais; }
        }
        if (!$paises && $this->pais) { $paises[$this->pais->getId()] = $this->pais; }
        return array_values($paises);
    }

    #[ORM\JoinColumn(nullable: true)]
    #[ORM\ManyToOne(targetEntity: \App\Entity\Estructura\Pais::class)]
    private ?Pais $pais = null;


    #[Timestampable(on: 'create')]
    #[ORM\Column(type: 'datetime', nullable: true)]
    private $fechaSuscribe;

    #[Timestampable(on: 'create')]
    #[ORM\Column(type: 'datetime', nullable: true)]
    private $fechaCaducidad;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $cantidadAcciones;

    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: Persona::class, cascade: ['persist'])]
    private $creadoPor;

    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: Persona::class, cascade: ['persist'])]
    private $modificadoPor;

    #[ORM\Column(type: 'string', nullable: true, length: 255)]
    private ?string $documento = null;


    public function getInstitucionCubana()
    {
        return $this->institucionCubana;
    }

    /**
     * @param Estructura|null $institucionCubana
     */
    public function setInstitucionCubana(?Estructura $institucionCubana): void
    {
        $this->institucionCubana = $institucionCubana;
        $this->setInstitucionesCubanas($institucionCubana ? [$institucionCubana] : []);
    }


    /**
     * @return InstitucionExtranjera|null
     */
    public function getInstitucionExtranjera(): ?InstitucionExtranjera
    {
        return $this->institucionExtranjera;
    }

    /**
     * @param InstitucionExtranjera|null $institucionExtranjera
     */
    public function setInstitucionExtranjera(?InstitucionExtranjera $institucionExtranjera): void
    {
        $this->institucionExtranjera = $institucionExtranjera;
        $this->setInstitucionesExtranjeras($institucionExtranjera ? [$institucionExtranjera] : []);
    }

    /**
     * @return Pais|null
     */
    public function getPais(): ?Pais
    {
        return $this->pais;
    }

    /**
     * @param Pais|null $pais
     */
    public function setPais(?Pais $pais): void
    {
        $this->pais = $pais;
    }

    /**
     * @return mixed
     */
    public function getFechaSuscribe()
    {
        return $this->fechaSuscribe;
    }

    /**
     * @param mixed $fechaSuscribe
     */
    public function setFechaSuscribe($fechaSuscribe): void
    {
        $this->fechaSuscribe = $fechaSuscribe;
    }

    /**
     * @return mixed
     */
    public function getFechaCaducidad()
    {
        return $this->fechaCaducidad;
    }

    /**
     * @param mixed $fechaCaducidad
     */
    public function setFechaCaducidad($fechaCaducidad): void
    {
        $this->fechaCaducidad = $fechaCaducidad;
    }

    /**
     * @return int|null
     */
    public function getCantidadAcciones(): ?int
    {
        return $this->cantidadAcciones;
    }

    /**
     * @param int|null $cantidadAcciones
     */
    public function setCantidadAcciones(?int $cantidadAcciones): void
    {
        $this->cantidadAcciones = $cantidadAcciones;
    }

    /**
     * @return Modalidad|null
     */
    public function getModalidad(): ?Modalidad
    {
        return $this->modalidad;
    }

    /**
     * @param Modalidad|null $modalidad
     */
    public function setModalidad(?Modalidad $modalidad): void
    {
        $this->modalidad = $modalidad;
    }

    /**
     * @return Tipo|null
     */
    public function getTipo(): ?Tipo
    {
        return $this->tipo;
    }

    /**
     * @param Tipo|null $tipo
     */
    public function setTipo(?Tipo $tipo): void
    {
        $this->tipo = $tipo;
    }

    /**
     * @return mixed
     */
    public function getCreadoPor()
    {
        return $this->creadoPor;
    }

    /**
     * @param mixed $creadoPor
     */
    public function setCreadoPor($creadoPor): void
    {
        $this->creadoPor = $creadoPor;
    }

    /**
     * @return mixed
     */
    public function getModificadoPor()
    {
        return $this->modificadoPor;
    }

    /**
     * @param mixed $modificadoPor
     */
    public function setModificadoPor($modificadoPor): void
    {
        $this->modificadoPor = $modificadoPor;
    }

    /**
     * @return string|null
     */
    public function getDocumento(): ?string
    {
        return $this->documento;
    }

    /**
     * @param string|null $documento
     */
    public function setDocumento(?string $documento): void
    {
        $this->documento = $documento;
    }

    /**
     * @return int|null
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @param int|null $id
     */
    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    /**
     * @return mixed
     */
    public function getCreado()
    {
        return $this->creado;
    }

    /**
     * @param mixed $creado
     */
    public function setCreado($creado): void
    {
        $this->creado = $creado;
    }

    /**
     * @return mixed
     */
    public function getActualizado()
    {
        return $this->actualizado;
    }

    /**
     * @param mixed $actualizado
     */
    public function setActualizado($actualizado): void
    {
        $this->actualizado = $actualizado;
    }

    /**
     * @return string|null
     */
    public function getNombre(): ?string
    {
        return $this->nombre;
    }

    /**
     * @param string|null $nombre
     */
    public function setNombre(?string $nombre): void
    {
        $this->nombre = $nombre;
    }

    /**
     * @return string|null
     */
    public function getDescripcion(): ?string
    {
        return $this->descripcion;
    }

    /**
     * @param string|null $descripcion
     */
    public function setDescripcion(?string $descripcion): void
    {
        $this->descripcion = $descripcion;
    }

    /**
     * @return bool|null
     */
    public function getActivo(): ?bool
    {
        return $this->activo;
    }

    /**
     * @param bool|null $activo
     */
    public function setActivo(?bool $activo): void
    {
        $this->activo = $activo;
    }

    /**
     * @return Region|null
     */
    public function getRegion(): ?Region
    {
        return $this->region;
    }

    /**
     * @param Region|null $region
     */
    public function setRegion(?Region $region): void
    {
        $this->region = $region;
    }


}
