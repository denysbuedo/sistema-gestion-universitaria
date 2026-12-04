<?php

namespace App\Tests\Unit\Services;

use App\Entity\Estructura\Estructura;
use App\Entity\Personal\Persona;
use App\Entity\Tramite\DocumentoSalida;
use App\Entity\Tramite\FichaSalida;
use App\Services\PersonaInstitutionResolver;
use PHPUnit\Framework\TestCase;

final class PersonaInstitutionResolverTest extends TestCase
{
    public function testUsesTheSelectedPersonsInstitution(): void
    {
        $institution = new Estructura();
        $person = new Persona();
        $person->setEntidad($institution);
        self::assertSame($institution, (new PersonaInstitutionResolver())->resolve($person));
    }

    public function testFindsTheInstitutionInTheHierarchy(): void
    {
        $institution = new Estructura();
        $institution->setEsEntidad(true);
        $unit = new Estructura();
        $unit->setEsEntidad(false);
        $unit->setEstructura($institution);
        $person = new Persona();
        $person->setEntidad(null);
        $person->setEstructura($unit);
        self::assertSame($institution, (new PersonaInstitutionResolver())->resolve($person));
    }

    public function testDoesNotLoopOnBrokenHierarchy(): void
    {
        $unit = new Estructura();
        $unit->setEsEntidad(false);
        $unit->setEstructura($unit);
        $person = new Persona();
        $person->setEntidad(null);
        $person->setEstructura($unit);
        self::assertNull((new PersonaInstitutionResolver())->resolve($person));
    }

    public function testAnAdministrativeEntityCanPassFromTheFileToTheTravelDocument(): void
    {
        $institution = new Estructura();
        $institution->setNombre('Órgano Central');
        $file = new FichaSalida();
        $file->setInstitucionCubana($institution);
        $document = new DocumentoSalida();
        $document->setInstitucionCubana($file->getInstitucionCubana());
        self::assertSame($institution, $document->getInstitucionCubana());
    }

    public function testLegacyUniversityReferenceRemainsReadable(): void
    {
        $institution = new Estructura();
        $legacy = new \App\Entity\Institucion\Institucion();
        $legacy->setEstructura($institution);
        foreach ([new FichaSalida(), new DocumentoSalida()] as $record) {
            $property = new \ReflectionProperty($record, 'institucionCubanaLegado');
            $property->setAccessible(true);
            $property->setValue($record, $legacy);
            self::assertSame($institution, $record->getInstitucionCubana());
        }
    }
}
