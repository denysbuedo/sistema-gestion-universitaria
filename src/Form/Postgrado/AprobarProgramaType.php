<?php

namespace App\Form\Postgrado;

use App\Entity\Institucion\CategoriaAcreditacion;
use App\Entity\Postgrado\CategoriaCategorizacion;
use App\Entity\Postgrado\EstadoPrograma;
use App\Entity\Institucion\NivelAcreditacion;
use App\Entity\Postgrado\SolicitudPrograma;
use App\Entity\Postgrado\CampoCine;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\File;

class AprobarProgramaType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
//            ->add('annoAcreditacion', \Symfony\Component\Form\Extension\Core\Type\IntegerType::class, [
//                'label' => 'Año de acreditación',
//                'attr' => [
//                    'maxlength' => 4,
//                    'minlength' => 4
//                ],
//                'required' => false,
//                'constraints' => [new Length(["min" => 4, 'minMessage' => 'El número mínimo de caracteres es {{ limit }}', "max" => 4, 'maxMessage' => 'El número máximo de caracteres es {{ limit }}']), new NotBlank()]
//            ])
            ->add('campoCine', EntityType::class, [
                'label' => 'Campo detallado CINE-F 2013',
                'class' => CampoCine::class,
                'choice_label' => 'etiqueta',
                'query_builder' => static fn (EntityRepository $er) => $er->createQueryBuilder('c')->where('c.activo = true')->orderBy('c.codigo', 'ASC'),
                'placeholder' => 'Seleccione el campo internacional',
                'constraints' => [new NotBlank()],
            ])
            ->add('descripcion', TextareaType::class, [
                'label' => 'Descripción',
                'required' => false,
            ]);
        if (!$options['completion_mode']) {
            $builder->add('resolucionPrograma', FileType::class, [
                'label' => 'Resolución ministerial firmada (PDF)',
                'mapped' => false,
                'required' => $options['resolucionPrograma'] == 'registrar',
                'constraints' => [new File(maxSize: '10M', mimeTypes: ['application/pdf'], mimeTypesMessage: 'Solo se permiten documentos PDF.')],
            ])
            ->add('dictamenFinal', FileType::class, [
                'label' => 'Dictamen',
                'mapped' => false,
                'required' => $options['dictamenFinal'] == 'registrar',
                'constraints' => [new File(maxSize: '10M', mimeTypes: ['application/pdf'], mimeTypesMessage: 'Solo se permiten documentos PDF.')],
            ])
            ->add('numeroResolucionMinisterial', TextType::class, [
                'label' => 'Número de la resolución ministerial',
                'constraints' => [new NotBlank()],
            ])
            ->add('fechaResolucionMinisterial', DateType::class, [
                'label' => 'Fecha de la resolución ministerial',
                'widget' => 'single_text',
                'constraints' => [new NotBlank()],
            ])
//            ->add('categoriaAcreditacion', EntityType::class, [
//                'label' => 'Categoría de acreditación',
//                'class' => CategoriaAcreditacion::class,
//                'choice_label' => 'nombre',
//                'query_builder' => function (EntityRepository $er) {
//                    return $er->createQueryBuilder('u')->where('u.activo = true')->orderBy('u.nombre', 'ASC');
//                },
//                'placeholder' => 'Seleccione',
//                'empty_data' => null,
//                'required' => false
//            ])
            ->add('fechaAprobacion', TextType::class, [
                'label' => 'Fecha de aprobación del programa',
                'required' => false,
                'mapped' => false,
                'attr' => [
                    'class' => 'date-time-picker'
                ]
            ]);
        }

    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SolicitudPrograma::class,
            'resolucionPrograma' => null,
            'dictamenFinal' => null,
            'completion_mode' => false,
        ]);
        $resolver->setAllowedTypes('completion_mode', 'bool');


    }
}
