<?php
declare(strict_types=1);
namespace App\Form\Personal;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\IsTrue;

final class IncorporationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('requiresAccount', CheckboxType::class, ['required' => false, 'label' => 'Solicitar también acceso institucional', 'help' => 'Identidad resolverá la cuenta. Los permisos de SGU se asignan por separado.'])
            ->add('confirmEvidence', CheckboxType::class, ['required' => true, 'label' => 'Confirmo que los datos de esta persona están respaldados por el registro institucional de SGU.', 'constraints' => [new IsTrue(message: 'Debe confirmar la procedencia de la información.')]]);
    }
}
