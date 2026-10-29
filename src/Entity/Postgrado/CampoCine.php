<?php

namespace App\Entity\Postgrado;

use App\Entity\BaseNomenclator;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Table(name: 'postgrado.tbn_campo_cine')]
#[ORM\Entity]
class CampoCine extends BaseNomenclator
{
    #[ORM\Column(type: 'string', length: 4, unique: true)]
    private ?string $codigo = null;

    public function getCodigo(): ?string
    {
        return $this->codigo;
    }

    public function setCodigo(?string $codigo): self
    {
        $this->codigo = $codigo;
        return $this;
    }

    public function getEtiqueta(): string
    {
        return sprintf('%s — %s', $this->codigo, $this->getNombre());
    }
}
