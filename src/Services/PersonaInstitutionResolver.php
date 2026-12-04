<?php

namespace App\Services;

use App\Entity\Estructura\Estructura;
use App\Entity\Personal\Persona;

final class PersonaInstitutionResolver
{
    public function resolve(Persona $persona): ?Estructura
    {
        if ($persona->getEntidad() instanceof Estructura) {
            return $persona->getEntidad();
        }
        $seen = new \SplObjectStorage();
        for ($structure = $persona->getEstructura(); $structure !== null; $structure = $structure->getEstructura()) {
            if ($seen->contains($structure)) {
                return null;
            }
            $seen->attach($structure);
            if ($structure->getEsEntidad()) {
                return $structure;
            }
        }
        return null;
    }
}
