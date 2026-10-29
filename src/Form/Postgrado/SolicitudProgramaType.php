<?php

namespace App\Form\Postgrado;

use App\Entity\Estructura\Estructura;
use App\Entity\Institucion\Institucion;
use App\Entity\Postgrado\ModalidadPrograma;
use App\Entity\Postgrado\PresencialidadPrograma;
use App\Entity\Postgrado\RamaCiencia;
use App\Entity\Postgrado\CampoCine;
use App\Entity\Postgrado\SolicitudPrograma;
use App\Entity\Postgrado\TipoPrograma;
use App\Entity\Personal\Persona;
use App\Repository\Pregrado\OrganismoDemandanteRepository;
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
    public function __construct(private readonly OrganismoDemandanteRepository $organismosDemandantes)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $organismos = [];
        foreach ($this->organismosDemandantes->findBy(['activo' => true], ['nombre' => 'ASC']) as $organismo) {
            $organismos[$organismo->getNombre()] = $organismo->getNombre();
        }
        $organismoActual = $builder->getData()?->getOrganismoDemandante();
        if ($organismoActual && !in_array($organismoActual, $organismos, true)) {
            $organismos[$organismoActual] = $organismoActual;
        }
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
            ->add('organismoDemandante', ChoiceType::class, [
                'label' => 'Organismo o entidad demandante',
                'choices' => $organismos,
                'placeholder' => 'Seleccione',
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
            ->add('coordinadorPersona', EntityType::class, [
                'label' => 'Coordinador del programa',
                'class' => Persona::class,
                'choice_label' => static fn (Persona $persona) => trim(implode(' ', array_filter([$persona->getPrimerNombre(), $persona->getSegundoNombre(), $persona->getPrimerApellido(), $persona->getSegundoApellido()]))),
                'query_builder' => function (EntityRepository $er) use ($options) {
                    $qb = $er->createQueryBuilder('p')->where('p.activo = true')->orderBy('p.primerApellido', 'ASC')->addOrderBy('p.primerNombre', 'ASC');
                    if ($options['institution_id']) {
                        $qb->andWhere('p.entidad = :entidad')->setParameter('entidad', $options['institution_id']);
                    }
                    return $qb;
                },
                'placeholder' => 'Seleccione una persona registrada',
                'constraints' => [new NotBlank([], 'Debe seleccionar el coordinador del programa.')],
            ])
            ->add('docPrograma', FileType::class, [
                'label' => 'Adjuntar programa',
                'mapped' => false,
                'required' => $options['operation'] === 'registrar',
                'attr' => ['accept' => 'application/pdf', 'class' => 'sgu-pdf-input'],
                'constraints' => [new File(maxSize: '10M', mimeTypes: ['application/pdf'], mimeTypesMessage: 'Solo se permiten documentos PDF.')],
            ])
            ->add('dictamenInstitucional', FileType::class, $this->evidenceOptions('Dictamen favorable de la comisión de posgrado o consejo científico'))
            ->add('nombramientoComite', FileType::class, $this->evidenceOptions('Nombramiento del comité académico y el claustro'))
            ->add('curriculosClaustro', FileType::class, $this->evidenceOptions('Currículos resumidos del claustro'))
            ->add('demandaEspecialidad', FileType::class, $this->evidenceOptions('Solicitud del organismo demandante'))
            ->add('autorizacionProgramaOrigen', FileType::class, $this->evidenceOptions('Autorización de la institución responsable del programa'))
            ->add('convenioColaboracion', FileType::class, $this->evidenceOptions('Convenio de colaboración o ejecución'));

        if ($options['can_choose_institution']) {
            $builder->add('universidad', EntityType::class, [
                'class' => Estructura::class,
                'choice_label' => 'nombre',
                'label' => 'Institución solicitante',
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('u')->where('u.activo = true and u.centroAutorizadoPosgrado=true')->orderBy('u.nombre', 'ASC');
                },
                'placeholder' => 'Seleccione',
                'empty_data' => null
            ]);
        }

        $builder->add('universidadesRed', EntityType::class, [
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
            ->add('campoCine', EntityType::class, [
                'label' => 'Campo detallado CINE-F 2013',
                'class' => CampoCine::class,
                'choice_label' => 'etiqueta',
                'query_builder' => static fn (EntityRepository $er) => $er->createQueryBuilder('c')->where('c.activo = true')->orderBy('c.codigo', 'ASC'),
                'placeholder' => 'Seleccione el campo internacional',
                'required' => $options['operation'] === 'registrar',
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
            'operation' => 'registrar',
            'can_choose_institution' => false,
            'institution_id' => null,
        ]);
        $resolver->setAllowedValues('academic_domain', ['postgrado', 'grado_cientifico']);
        $resolver->setAllowedTypes('network_institutions', 'array');
        $resolver->setAllowedValues('operation', ['registrar', 'modificar']);
        $resolver->setAllowedTypes('can_choose_institution', 'bool');
        $resolver->setAllowedTypes('institution_id', ['null', 'int']);
    }

    private function evidenceOptions(string $label): array
    {
        return [
            'label' => $label,
            'mapped' => false,
            'required' => false,
            'attr' => ['accept' => 'application/pdf', 'class' => 'sgu-pdf-input'],
            'constraints' => [new File(maxSize: '10M', mimeTypes: ['application/pdf'], mimeTypesMessage: 'Solo se permiten documentos PDF.')],
        ];
    }
}
