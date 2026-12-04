<?php
namespace App\Form\Convenio;

use App\Entity\Convenio\Convenio;
use App\Entity\Convenio\ConvenioAccion;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\NotBlank;

class ConvenioAccionesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $convenio = $options['convenio'];
        $choices = ['Instituciones cubanas' => [], 'Instituciones extranjeras' => []];
        $labels = [];
        if ($convenio) {
            foreach ($convenio->getInstitucionesCubanas() as $i) {
                $value = 'cubana:'.$i->getId();
                $choices['Instituciones cubanas'][] = $value;
                $labels[$value] = $i->getNombre();
            }
            foreach ($convenio->getInstitucionesExtranjeras() as $i) {
                $value = 'extranjera:'.$i->getId();
                $choices['Instituciones extranjeras'][] = $value;
                $labels[$value] = $i->getNombre();
            }
        }
        $builder
            ->add('nombre', TextType::class, ['constraints' => [new NotBlank(message: 'Describa la acción a realizar.')]])
            ->add('responsablesSeleccionados', ChoiceType::class, [
                'label' => 'Instituciones responsables',
                'choices' => $choices,
                'choice_label' => static fn ($value) => $labels[$value] ?? '',
                'multiple' => true,
                'by_reference' => false,
                'attr' => ['data-placeholder' => 'Seleccione una o varias instituciones'],
                'constraints' => [new Count(min: 1, minMessage: 'Seleccione al menos una institución responsable.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ConvenioAccion::class, 'convenio' => null]);
        $resolver->setAllowedTypes('convenio', ['null', Convenio::class]);
    }
}
