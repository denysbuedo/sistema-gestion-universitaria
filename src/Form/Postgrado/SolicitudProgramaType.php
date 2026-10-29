<?php

namespace App\Form\Postgrado;

use App\Entity\Estructura\Estructura;
use App\Entity\Institucion\Institucion;
use App\Entity\Postgrado\ModalidadPrograma;
use App\Entity\Postgrado\PresencialidadPrograma;
use App\Entity\Postgrado\RamaCiencia;
use App\Entity\Postgrado\SolicitudPrograma;
use App\Entity\Postgrado\TipoPrograma;
use App\Entity\Postgrado\TipoSolicitud;
use App\Entity\Postgrado\TipoSolicitudClasificacion;
use App\Entity\Postgrado\Universidad;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\File;

class SolicitudProgramaType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('naturalezaSolicitud', ChoiceType::class, [
                'label' => 'Tipo de solicitud',
                'choices' => [
                    'Programa nuevo' => 'NUEVO',
                    'Impartir un programa aprobado de otra institución' => 'IMPARTIR_EXISTENTE',
                    'Programa en red' => 'RED',
                    'Programa nacional' => 'NACIONAL',
                    'Nueva versión de un programa existente' => 'NUEVA_VERSION',
                ],
                'placeholder' => 'Seleccione',
            ])
            ->add('justificacionSolicitud', TextareaType::class, [
                'label' => 'Justificación y necesidad del programa',
                'attr' => ['rows' => 4],
                'constraints' => [new NotBlank([], 'Debe fundamentar la necesidad del programa.')],
            ])
            ->add('programaReferencia', EntityType::class, [
                'label' => 'Programa aprobado de referencia',
                'class' => SolicitudPrograma::class,
                'choice_label' => 'nombre',
                'required' => false,
                'placeholder' => 'Seleccione',
                'query_builder' => function (EntityRepository $er) use ($options) {
                    $qb = $er->createQueryBuilder('p')->join('p.tipoPrograma', 'tp')
                        ->where('p.estadoPrograma = 7')->andWhere('p.activo = true');
                    $condition = 'LOWER(tp.nombre) LIKE :doctorado';
                    $qb->andWhere($options['academic_domain'] === 'grado_cientifico' ? $condition : 'NOT (' . $condition . ')')
                        ->setParameter('doctorado', '%doctor%');
                    return $qb->orderBy('p.nombre', 'ASC');
                },
            ])
            ->add('organismoDemandante', TextType::class, [
                'label' => 'Organismo o entidad demandante',
                'required' => false,
            ])
            ->add('porcentajeModificacion', IntegerType::class, [
                'label' => 'Porcentaje de modificación de créditos',
                'required' => false,
                'attr' => ['min' => 0, 'max' => 100],
            ])
            ->add('cambiaDenominacion', CheckboxType::class, ['label' => 'Cambia la denominación', 'required' => false])
            ->add('cambiaObjetivos', CheckboxType::class, ['label' => 'Cambia los objetivos generales', 'required' => false])
            ->add('nombre', TextType::class, [
                'constraints' => [
                    new NotBlank([], 'Este valor no debe estar en blanco.')
                ]
            ])
            ->add('nombreCoordinador', TextType::class, [
                'label' => 'Nombre y apellidos',
                'constraints' => [
                    new NotBlank([], 'Este valor no debe estar en blanco.')
                ]
            ])
            ->add('correoCoordinador', EmailType::class, [
                'label' => 'Correo',
                'constraints' => [
                    new NotBlank([], 'Este valor no debe estar en blanco.')
                ]
            ])
            ->add('telefonoCoordinador', TextType::class, [
                'label' => 'Teléfono',
                "attr" => [
                    "data-inputmask" => '"mask": "(99) 9 999-99"',
                    "data-mask" => ''
                ],
                'required' => false
            ])
            ->add('docPrograma', FileType::class, [
                'label' => 'Adjuntar programa',
                'mapped' => false,
                'required' => $options['action'] == 'registrar',
                'constraints' => [new File(maxSize: '10M', mimeTypes: ['application/pdf'], mimeTypesMessage: 'Solo se permiten documentos PDF.')],
            ])
            ->add('dictamenInstitucional', FileType::class, $this->evidenceOptions('Dictamen favorable de la comisión de posgrado o consejo científico'))
            ->add('nombramientoComite', FileType::class, $this->evidenceOptions('Nombramiento del comité académico y el claustro'))
            ->add('curriculosClaustro', FileType::class, $this->evidenceOptions('Currículos resumidos del claustro'))
            ->add('demandaEspecialidad', FileType::class, $this->evidenceOptions('Solicitud del organismo demandante'))
            ->add('autorizacionProgramaOrigen', FileType::class, $this->evidenceOptions('Autorización de la institución responsable del programa'))
            ->add('convenioColaboracion', FileType::class, $this->evidenceOptions('Convenio de colaboración o ejecución'))
            ->add('universidad', EntityType::class, [
                'class' => Estructura::class,
                'choice_label' => 'nombre',
                'label' => 'Institución solicitante',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->where('u.activo = true and u.centroAutorizadoPosgrado=true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null
            ])
            ->add('universidadesRed', EntityType::class, [
                'class' => Institucion::class,
                'label' => 'Instituciones que intervienen',
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->join('u.estructura', 'e')->where('u.activo = true and e.centroAutorizadoPosgrado=true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null,
                'mapped' => false,
                'data' => $options['network_institutions'],
                'multiple' => true,
                'required' => false
            ])
            ->add('originalDe', EntityType::class, [
                'label' => 'Programa original de',
                'class' => Estructura::class,
                'required' => false,
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->join('u.estructura', 'e')->where('u.activo = true and e.centroAutorizadoPosgrado=true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null
            ])
            ->add('nombreExistente', EntityType::class, [
                'label' => 'Programas',
                'class' => SolicitudPrograma::class,
                'required' => false,
                'mapped' => false,
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) use ($options) {
                    $qb = $er->createQueryBuilder('u')->join('u.tipoPrograma', 'tp')->where('u.estadoPrograma=7 and u.activo = true');
                    $condition = 'LOWER(tp.nombre) LIKE :doctorado';
                    $qb->andWhere($options['academic_domain'] === 'grado_cientifico' ? $condition : 'NOT (' . $condition . ')')
                        ->setParameter('doctorado', '%doctor%');
                    return $qb->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null
            ])
            ->add('tipoPrograma', EntityType::class, [
                'label' => 'Tipo de programa',
                'class' => TipoPrograma::class,
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) use ($options) {
                    $qb = $er->createQueryBuilder('u')->where('u.activo = true');
                    $condition = 'LOWER(u.nombre) LIKE :doctorado';
                    $qb->andWhere($options['academic_domain'] === 'grado_cientifico' ? $condition : 'NOT (' . $condition . ')')
                        ->setParameter('doctorado', '%doctor%');
                    return $qb->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null
            ])
            ->add('tipoSolicitud', EntityType::class, [
                'label' => 'Tipo de solicitud',
                'class' => TipoSolicitud::class,
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->where('u.activo = true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null,
                'required' => false,
            ])
            ->add('tipoSolicitudClasificacion', EntityType::class, [
                'label' => 'Clasificación',
                'class' => TipoSolicitudClasificacion::class,
                'choice_label' => 'clasificacion',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->where('u.id > 0')->orderBy('u.clasificacion', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => 2,
                'required' => false

            ])
            ->add('ramaCiencia', EntityType::class, [
                'label' => 'Rama de la ciencia',
                'class' => RamaCiencia::class,
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->where('u.activo = true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null
            ])
            ->add('modalidadPrograma', EntityType::class, [
                'class' => ModalidadPrograma::class,
                'label' => 'Modalidad de dedicación',
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->where('u.activo = true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null
            ])
            ->add('presencialidadPrograma', EntityType::class, [
                'class' => PresencialidadPrograma::class,
                'label' => 'Modalidad de estudio',
                'choice_label' => 'nombre',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->where('u.activo = true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null,
                'multiple' => true,
                'mapped' => false
            ])
            ->add('duracionPrograma', IntegerType::class, [
                'label' => 'Duración del programa (meses)',
                'required' => false,
                'data' => 1,  // Valor inicial predeterminado
                'attr' => [
                    'min' => 1
                ]
            ])
            ->add('cantidadCreditos', IntegerType::class, [
                'label' => 'Cantidad de créditos',
                'required' => false,
                'data' => 1,  // Valor inicial predeterminado
                'attr' => [
                    'min' => 1
                ]
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SolicitudPrograma::class,
            'academic_domain' => 'postgrado',
            'network_institutions' => [],
        ]);
        $resolver->setAllowedValues('academic_domain', ['postgrado', 'grado_cientifico']);
        $resolver->setAllowedTypes('network_institutions', 'array');
    }

    private function evidenceOptions(string $label): array
    {
        return [
            'label' => $label,
            'mapped' => false,
            'required' => false,
            'constraints' => [new File(maxSize: '10M', mimeTypes: ['application/pdf'], mimeTypesMessage: 'Solo se permiten documentos PDF.')],
        ];
    }
}
