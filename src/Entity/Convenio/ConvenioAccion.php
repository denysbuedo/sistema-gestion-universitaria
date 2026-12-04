<?php

namespace App\Entity\Convenio;

use App\Entity\BaseNomenclator;
use App\Entity\Institucion\Institucion;
use App\Entity\Tramite\InstitucionExtranjera;
use App\Entity\Estructura\Pais;
use Doctrine\ORM\Mapping as ORM;
use App\Entity\Estructura\Estructura;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

#[ORM\Table(name: 'convenio.tbr_convenio_accion')]
#[ORM\Entity]
class ConvenioAccion extends BaseNomenclator
{
    #[ORM\ManyToMany(targetEntity: Estructura::class)]
    #[ORM\JoinTable(name: 'convenio.tbr_accion_responsable_cubana')]
    #[ORM\JoinColumn(name: 'accion_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'institucion_id', referencedColumnName: 'id')]
    #[ORM\OrderBy(['nombre' => 'ASC'])]
    private Collection $responsablesCubanas;

    #[ORM\ManyToMany(targetEntity: InstitucionExtranjera::class)]
    #[ORM\JoinTable(name: 'convenio.tbr_accion_responsable_extranjera')]
    #[ORM\JoinColumn(name: 'accion_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'institucion_id', referencedColumnName: 'id')]
    #[ORM\OrderBy(['nombre' => 'ASC'])]
    private Collection $responsablesExtranjeras;

    public function __construct()
    {
        $this->responsablesCubanas = new ArrayCollection();
        $this->responsablesExtranjeras = new ArrayCollection();
    }

    public function getResponsablesSeleccionados(): array
    {
        return array_merge(
            array_values($this->responsablesCubanas->map(static fn ($i) => 'cubana:'.$i->getId())->toArray()),
            array_values($this->responsablesExtranjeras->map(static fn ($i) => 'extranjera:'.$i->getId())->toArray())
        );
    }

    public function setResponsablesSeleccionados(array $seleccion): void
    {
        $disponibles = [];
        if ($this->convenio) {
            foreach ($this->convenio->getInstitucionesCubanas() as $i) { $disponibles['cubana:'.$i->getId()] = $i; }
            foreach ($this->convenio->getInstitucionesExtranjeras() as $i) { $disponibles['extranjera:'.$i->getId()] = $i; }
        }
        foreach ($seleccion as $key) {
            if (!isset($disponibles[$key])) { throw new \InvalidArgumentException('La institución no participa en este convenio.'); }
        }
        $this->responsablesCubanas->clear();
        $this->responsablesExtranjeras->clear();
        foreach (array_unique($seleccion) as $key) {
            if (str_starts_with($key, 'cubana:')) { $this->responsablesCubanas->add($disponibles[$key]); }
            else { $this->responsablesExtranjeras->add($disponibles[$key]); }
        }
        $this->responsable = $this->responsablesCubanas->isEmpty() ? ($this->responsablesExtranjeras->isEmpty() ? null : 'extranjera') : ($this->responsablesExtranjeras->isEmpty() ? 'cubana' : 'ambas');
    }

    public function getResponsablesNombres(): string
    {
        $nombres = array_merge($this->responsablesCubanas->map(static fn ($i) => $i->getNombre())->toArray(), $this->responsablesExtranjeras->map(static fn ($i) => $i->getNombre())->toArray());
        return $nombres ? implode('; ', $nombres) : match ($this->responsable) {
            'cubana' => 'Parte cubana (registro anterior sin institución identificada)',
            'extranjera' => 'Parte extranjera (registro anterior sin institución identificada)',
            'ambas' => 'Ambas partes (registro anterior sin instituciones identificadas)',
            default => 'Sin asignar',
        };
    }
    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $responsable = null;

    public function getResponsable(): ?string { return $this->responsable; }
    public function setResponsable(?string $responsable): void { $this->responsable = $responsable; }


    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: Convenio::class)]
    private ?Convenio $convenio = null;

    /**
     * @return Convenio|null
     */
    public function getConvenio(): ?Convenio
    {
        return $this->convenio;
    }

    /**
     * @param Convenio|null $convenio
     */
    public function setConvenio(?Convenio $convenio): void
    {
        $this->convenio = $convenio;
    }

}
