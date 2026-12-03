<?php

namespace App\Tests\Unit\Entity;

use App\Entity\BaseNomenclator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Validation;

final class InstitutionalTextValidationTest extends TestCase
{
    /** @dataProvider institutionalNames */
    public function testCommonPunctuationIsAccepted(string $text): void
    {
        $property = new \ReflectionProperty(BaseNomenclator::class, 'nombre');
        $constraint = $property->getAttributes(Regex::class)[0]->newInstance();
        self::assertCount(0, Validation::createValidator()->validate($text, $constraint));
    }

    public function institutionalNames(): iterable
    {
        yield ['Cooperación MES-Universidad'];
        yield ['Reunión MES – Universidad'];
        yield ['Plan 2026 — seguimiento'];
        yield ['Convenio “Educación e Innovación”: revisión'];
        yield ["Université d’Été & Investigación (50%)"];
    }
}
