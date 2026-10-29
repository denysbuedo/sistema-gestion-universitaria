<?php

namespace App\Controller\Postgrado;

use App\Entity\NotificacionesUsuario;
use App\Entity\Personal\Persona;
use App\Entity\Personal\Plantilla;
use App\Entity\Traza\ConfiguracionTraza;
use App\Entity\Postgrado\PresencialidadPrograma;
use App\Entity\Postgrado\SolicitudPrograma;
use App\Entity\Postgrado\SolicitudProgramaComision;
use App\Entity\Postgrado\SolicitudProgramaDictamen;
use App\Entity\Postgrado\SolicitudProgramaInstitucion;
use App\Entity\Postgrado\SolicitudProgramaPresencialidad;
use App\Entity\Postgrado\SolicitudProgramaVotacion;
use App\Entity\Security\User;
use App\Form\Postgrado\AprobarProgramaType;
use App\Form\Postgrado\CambioEstadoProgramaType;
use App\Form\Postgrado\ComisionProgramaType;
use App\Form\Postgrado\NoAprobarProgramaType;
use App\Form\Postgrado\RevisionDictamenType;
use App\Form\Postgrado\SolicitudProgramaDictamenType;
use App\Form\Postgrado\SolicitudProgramaType;
use App\Repository\Institucion\InstitucionFumRepository;
use App\Repository\Institucion\InstitucionRepository;
use App\Repository\NotificacionesUsuarioRepository;
use App\Repository\Personal\PersonaRepository;
use App\Repository\Postgrado\ComisionRepository;
use App\Repository\Postgrado\EstadoProgramaRepository;
use App\Repository\Postgrado\MiembrosComisionRepository;
use App\Repository\Postgrado\MiembrosCopepRepository;
use App\Repository\Postgrado\PresencialidadProgramaRepository;
use App\Repository\Postgrado\RolComisionRepository;
use App\Repository\Postgrado\SolicitudProgramaComisionRepository;
use App\Repository\Postgrado\SolicitudProgramaDictamenRepository;
use App\Repository\Postgrado\SolicitudProgramaDocumentoRepository;
use App\Repository\Postgrado\SolicitudProgramaHistorialRepository;
use App\Repository\Postgrado\SolicitudProgramaInstitucionRepository;
use App\Repository\Postgrado\SolicitudProgramaPresencialidadRepository;
use App\Repository\Postgrado\SolicitudProgramaRepository;
use App\Repository\Postgrado\SolicitudProgramaVotacionRepository;
use App\Services\DoctrineHelper;
use App\Services\TraceService;
use App\Services\UploadedDocumentStorage;
use App\Services\PostgradoSolicitudWorkflow;
use App\Services\Utils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Serializer\SerializerInterface;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_SOLPROGRAM')"))]
#[Route('/postgrado/solicitud_programa')]
class SolicitudProgramaController extends AbstractController
{

    /**
     * @param SolicitudProgramaRepository $solicitudProgramaRepository
     * @return Response
     */
    #[Route('/', name: 'app_solicitud_programa_index', methods: ['GET'])]
    public function index(SolicitudProgramaRepository $solicitudProgramaRepository, PersonaRepository $personaRepository, MiembrosCopepRepository $miembrosCopepRepository)
    {
        $registros = $solicitudProgramaRepository->getSolicitudes(false);
        $isAdmin = $this->isAdministradorPosgrado();
        if (!$isAdmin) {
            $personaAutenticada = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
            $registros = array_values(array_filter($registros, static fn (SolicitudPrograma $item) => $personaAutenticada?->getEntidad()?->getId() === $item->getUniversidad()?->getId()));
            $miembroCopep = $personaAutenticada ? $miembrosCopepRepository->getMiembroCopepDadoIdPersona($personaAutenticada->getId()) : [];
            //si es miembro de la copep activa
            if (!empty($miembroCopep)) {
                //listar todas las solicitudes donde no ha votado
                $registros = $solicitudProgramaRepository->getSolicitudesSinVotacion(false);
//                pr(count($registros));
            }
        }
        return $this->render('modules/postgrado/solicitud_programa/index.html.twig', [
            'registros' => $registros,
            'academic_domain' => 'postgrado',
            'can_administer' => $isAdmin,
        ]);
    }

    /**
     * @param Request $request
     * @param TraceService $traceService
     * @param SolicitudProgramaRepository $solicitudProgramaRepository
     * @param EstadoProgramaRepository $estadoProgramaRepository
     * @return Response
     */
    #[Route('/registrar', name: 'app_solicitud_programa_registrar', methods: ['GET', 'POST'])]
    public function registrar(Request $request, EntityManagerInterface $entityManager, PresencialidadProgramaRepository $presencialidadProgramaRepository, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, SolicitudProgramaInstitucionRepository $solicitudProgramaInstitucionRepository, InstitucionRepository $institucionRepository, PersonaRepository $personaRepository, TraceService $traceService, SolicitudProgramaRepository $solicitudProgramaRepository, EstadoProgramaRepository $estadoProgramaRepository, UploadedDocumentStorage $storage, PostgradoSolicitudWorkflow $workflow)
    {
        $academicDomain = $request->query->get('ambito') === 'grado_cientifico' ? 'grado_cientifico' : 'postgrado';
        $indexRoute = $academicDomain === 'grado_cientifico' ? 'app_grado_cientifico_solicitud_index' : 'app_solicitud_programa_index';
        try {
            $solicitudPrograma = new SolicitudPrograma();
            $personaAutenticada = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
            $form = $this->createForm(SolicitudProgramaType::class, $solicitudPrograma, [
                'operation' => 'registrar',
                'academic_domain' => $academicDomain,
                'can_choose_institution' => $this->isAdministradorPosgrado(),
                'institution_id' => $this->isAdministradorPosgrado() ? null : $personaAutenticada?->getEntidad()?->getId(),
            ]);
            $form->handleRequest($request);
            $post = $request->request->all();

            if ($form->isSubmitted() && $form->isValid()) {
                if (!$this->isAdministradorPosgrado()) {
                    if (!$personaAutenticada?->getEntidad()) {
                        throw $this->createAccessDeniedException('El usuario no tiene una universidad asociada.');
                    }
                    $solicitudPrograma->setUniversidad($personaAutenticada->getEntidad());
                }
                $solicitudPrograma->setNivelCine($this->nivelCine($solicitudPrograma));
                $this->sincronizarCoordinador($solicitudPrograma);
                $solicitudPrograma->setFechaPresentacion(new \DateTimeImmutable());
                $naturaleza = $solicitudPrograma->getNaturalezaSolicitud();
                $programaReferencia = $solicitudPrograma->getProgramaReferencia();
                if (in_array($naturaleza, ['IMPARTIR_EXISTENTE', 'NUEVA_VERSION'], true) && !$programaReferencia) {
                    $this->addFlash('error', 'Debe seleccionar el programa aprobado de referencia.');
                    return $this->redirectToRoute('app_solicitud_programa_registrar', $academicDomain === 'grado_cientifico' ? ['ambito' => 'grado_cientifico'] : [], Response::HTTP_SEE_OTHER);
                }
                if ($programaReferencia) {
                    $solicitudPrograma->setTipoPrograma($programaReferencia->getTipoPrograma());
                    $solicitudPrograma->setRamaCiencia($programaReferencia->getRamaCiencia());
                    $solicitudPrograma->setOriginalDe($programaReferencia->getUniversidad());
                }
                if ($naturaleza === 'NUEVA_VERSION' && (($solicitudPrograma->getPorcentajeModificacion() ?? 0) <= 50) && !$solicitudPrograma->isCambiaDenominacion() && !$solicitudPrograma->isCambiaObjetivos()) {
                    $this->addFlash('error', 'Una nueva versión requiere modificar más del 50 % de los créditos, la denominación o los objetivos generales.');
                    return $this->redirectToRoute('app_solicitud_programa_registrar', $academicDomain === 'grado_cientifico' ? ['ambito' => 'grado_cientifico'] : [], Response::HTTP_SEE_OTHER);
                }

                $requiredEvidence = [
                    'dictamenInstitucional' => 'Debe adjuntar el dictamen institucional favorable.',
                    'nombramientoComite' => 'Debe adjuntar el nombramiento del comité académico y el claustro.',
                    'curriculosClaustro' => 'Debe adjuntar los currículos resumidos del claustro.',
                ];
                if (stripos((string) $solicitudPrograma->getTipoPrograma()?->getNombre(), 'especialidad') !== false) {
                    $requiredEvidence['demandaEspecialidad'] = 'Las especialidades requieren la solicitud del organismo demandante.';
                    if (!$solicitudPrograma->getOrganismoDemandante()) {
                        $this->addFlash('error', 'Debe identificar el organismo o entidad demandante de la especialidad.');
                        return $this->redirectToRoute('app_solicitud_programa_registrar', [], Response::HTTP_SEE_OTHER);
                    }
                }
                if ($naturaleza === 'IMPARTIR_EXISTENTE') $requiredEvidence['autorizacionProgramaOrigen'] = 'Debe adjuntar la autorización de la institución responsable del programa.';
                if (in_array($naturaleza, ['RED', 'NACIONAL'], true)) $requiredEvidence['convenioColaboracion'] = 'Debe adjuntar el convenio de colaboración o ejecución.';
                foreach ($requiredEvidence as $field => $message) {
                    if (!$form[$field]->getData()) {
                        $this->addFlash('error', $message);
                        return $this->redirectToRoute('app_solicitud_programa_registrar', $academicDomain === 'grado_cientifico' ? ['ambito' => 'grado_cientifico'] : [], Response::HTTP_SEE_OTHER);
                    }
                }

                if (in_array($naturaleza, ['RED', 'NACIONAL'], true)) {
                    foreach ($form['universidadesRed']->getData() as $institucion) {
                        $item = new SolicitudProgramaInstitucion();
                        $item->setSolicitudPrograma($solicitudPrograma);
                        $item->setInstitucion($institucion);
                        $solicitudProgramaInstitucionRepository->add($item);
                    }
                }

                if (false && $this->getParameter('id_tipo_solicitud_red') == ($post['solicitud_programa']['tipoSolicitud'] ?? null)) {//flujo histórico deshabilitado
                    if (isset($post['solicitud_programa']['universidadesRed']) && count($post['solicitud_programa']['universidadesRed']) > 0) {
                        foreach ($post['solicitud_programa']['universidadesRed'] as $value) {
                            $item = new SolicitudProgramaInstitucion();
                            $item->setSolicitudPrograma($solicitudPrograma);
                            $item->setInstitucion($institucionRepository->find($value));
                            $solicitudProgramaInstitucionRepository->add($item);
                        }

                        if (isset($post['solicitud_programa']['universidad']) && is_array($post['solicitud_programa']['universidad']) && count($post['solicitud_programa']['universidad']) > 0) {
                            foreach ($post['solicitud_programa']['universidad'] as $value) {
                                $item = new SolicitudProgramaInstitucion();
                                $item->setSolicitudPrograma($solicitudPrograma);
                                $item->setInstitucion($institucionRepository->find($value));
                                $solicitudProgramaInstitucionRepository->add($item);
                            }
                        }

                    } else {
                        $this->addFlash('error', 'El campo Instituciones que intervienen es obligatorio.');
                        return $this->redirectToRoute('app_solicitud_programa_registrar', $academicDomain === 'grado_cientifico' ? ['ambito' => 'grado_cientifico'] : [], Response::HTTP_SEE_OTHER);
                    }
                } else if (false && $this->getParameter('id_tipo_solicitud_propio') == ($post['solicitud_programa']['tipoSolicitud'] ?? null)) {//flujo histórico deshabilitado
                    if ($this->getParameter('id_tipo_solicitud_clasificacion_exitente') == $post['solicitud_programa']['tipoSolicitudClasificacion']) {//clasificacion es existente
                        $programaExistenteId = $post['solicitud_programa']['nombreExistente'] ?? null;
                        $existente = $programaExistenteId ? $solicitudProgramaRepository->find($programaExistenteId) : null;
                        if (!$existente) {
                            $this->addFlash('error', 'Debe seleccionar el programa existente que origina la solicitud.');
                            return $this->redirectToRoute('app_solicitud_programa_registrar', $academicDomain === 'grado_cientifico' ? ['ambito' => 'grado_cientifico'] : [], Response::HTTP_SEE_OTHER);
                        }
                        $solicitudPrograma->setTipoPrograma($existente->getTipoPrograma());
                        $solicitudPrograma->setRamaCiencia($existente->getRamaCiencia());
                        $solicitudPrograma->setOriginalDe($existente->getOriginalDe());

                        if (!empty($post['solicitud_programa']['originalDe'])) {
                            $item = new SolicitudProgramaInstitucion();
                            $item->setSolicitudPrograma($solicitudPrograma);
                            $item->setInstitucion($institucionRepository->find($post['solicitud_programa']['originalDe']));
                            $solicitudProgramaInstitucionRepository->add($item);
                        } else {
//                            $this->addFlash('error', 'El campo Programa original de es obligatorio.');
//                            return $this->redirectToRoute('app_solicitud_programa_registrar', [], Response::HTTP_SEE_OTHER);
                        }
                    } else {//clasificacion es nuevo
                        $solicitudPrograma->setOriginalDe($solicitudPrograma->getUniversidad());
                    }
                }


                if (($file = $form['docPrograma']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $solicitudPrograma->setDocPrograma($storage->storeName($file, 'uploads/postgrado/solicitud_programa'));
                    $solicitudPrograma->setEstadoPrograma($estadoProgramaRepository->find(1));
                }

                if (isset($post['solicitud_programa']['nombreExistente']) && !empty($post['solicitud_programa']['nombreExistente'])) {
                    $solicitudPrograma->setDescripcion($post['solicitud_programa']['nombreExistente']);
                }

                $solicitudProgramaRepository->add($solicitudPrograma, true);

                if (!empty($post['solicitud_programa']['presencialidadPrograma'])) {
                    foreach ($post['solicitud_programa']['presencialidadPrograma'] as $value) {
                        $presencialidad = new SolicitudProgramaPresencialidad();
                        $presencialidad->setSolicitudPrograma($solicitudPrograma);
                        $presencialidad->setPresencialidadPrograma($presencialidadProgramaRepository->find($value));
                        $entityManager->persist($presencialidad);
                    }
                }
                $entityManager->flush();

                $usuario = $this->getUser()?->getUserIdentifier();
                $workflow->registrarDocumento($solicitudPrograma, 'PROGRAMA', $solicitudPrograma->getDocPrograma(), $usuario);
                $evidenceMap = [
                    'dictamenInstitucional' => 'DICTAMEN_INSTITUCIONAL',
                    'nombramientoComite' => 'NOMBRAMIENTO_COMITE_CLAUSTRO',
                    'curriculosClaustro' => 'CURRICULOS_CLAUSTRO',
                    'demandaEspecialidad' => 'DEMANDA_ESPECIALIDAD',
                    'autorizacionProgramaOrigen' => 'AUTORIZACION_PROGRAMA_ORIGEN',
                    'convenioColaboracion' => 'CONVENIO_COLABORACION',
                ];
                foreach ($evidenceMap as $field => $documentType) {
                    if (($evidence = $form[$field]->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                        $path = $storage->storeName($evidence, 'uploads/postgrado/solicitud_programa/evidencias');
                        $workflow->registrarDocumento($solicitudPrograma, $documentType, $path, $usuario);
                    }
                }
                $workflow->registrarEvento($solicitudPrograma, 'REGISTRO', null, $solicitudPrograma->getEstadoPrograma()?->getNombre(), 'Solicitud registrada por la institución.', $usuario);

                $traceService->registrar($this->getParameter('accion_registrar'), $this->getParameter('objeto_solicitud_programa'), null, DoctrineHelper::toArray($solicitudPrograma));

                $this->addFlash('success', 'El elemento ha sido creado satisfactoriamente.');
                return $this->redirectToRoute($indexRoute, [], Response::HTTP_SEE_OTHER);
            }

            return $this->render('modules/postgrado/solicitud_programa/new.html.twig', [
                'form' => $form->createView(),
                'id_tipo_solicitud_red' => $this->getParameter('id_tipo_solicitud_red'),
                'id_tipo_solicitud_propio' => $this->getParameter('id_tipo_solicitud_propio'),
                'id_tipo_solicitud_clasificacion_nuevo' => $this->getParameter('id_tipo_solicitud_clasificacion_nuevo'),
                'id_tipo_solicitud_clasificacion_exitente' => $this->getParameter('id_tipo_solicitud_clasificacion_exitente'),
                'academic_domain' => $academicDomain,
            ]);
        } catch (\Throwable $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute($indexRoute, [], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param TraceService $traceService
     * @param SolicitudPrograma $solicitudPrograma
     * @param SolicitudProgramaRepository $solicitudProgramaRepository
     * @return Response
     */
    #[Route('/{id}/modificar', name: 'app_solicitud_programa_modificar', methods: ['GET', 'POST'])]
    public function modificar(Request $request, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, PresencialidadProgramaRepository $presencialidadProgramaRepository, EntityManagerInterface $entityManager, SolicitudProgramaInstitucionRepository $solicitudProgramaInstitucionRepository, InstitucionRepository $institucionRepository, PersonaRepository $personaRepository, TraceService $traceService, SolicitudPrograma $solicitudPrograma, SolicitudProgramaRepository $solicitudProgramaRepository, UploadedDocumentStorage $storage, PostgradoSolicitudWorkflow $workflow)
    {
        $esAdministrador = $this->isAdministradorPosgrado();
        $persona = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
        if (!$esAdministrador && ($solicitudPrograma->getUniversidad()?->getId() !== $persona?->getEntidad()?->getId() || $solicitudPrograma->getEstadoPrograma()?->getId() !== 8)) {
            throw $this->createAccessDeniedException('Solo puede subsanar expedientes devueltos de su universidad.');
        }
        try {
            $dataAnterior = DoctrineHelper::toArray($solicitudPrograma);
            $academicDomain = stripos((string) $solicitudPrograma->getTipoPrograma()?->getNombre(), 'doctor') !== false ? 'grado_cientifico' : 'postgrado';
            $institucionesActuales = array_map(static fn (SolicitudProgramaInstitucion $relacion) => $relacion->getInstitucion(), $solicitudProgramaInstitucionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]));
            $form = $this->createForm(SolicitudProgramaType::class, $solicitudPrograma, [
                'operation' => 'modificar',
                'academic_domain' => $academicDomain,
                'network_institutions' => $institucionesActuales,
                'can_choose_institution' => $esAdministrador,
                'institution_id' => $esAdministrador ? null : $persona?->getEntidad()?->getId(),
            ]);
            $form->handleRequest($request);
            $post = $request->request->all();
            $presencialidadesArray = [];
            $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            foreach ($presencialidades as $v) {
                $presencialidadesArray[] = $v->getPresencialidadPrograma()->getId();
            }

            if ($form->isSubmitted() && $form->isValid()) {
                $solicitudPrograma->setNivelCine($this->nivelCine($solicitudPrograma));
                $this->sincronizarCoordinador($solicitudPrograma);
                $institucionIntervienen = $solicitudProgramaInstitucionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
                if (is_array($institucionIntervienen)) {
                    foreach ($institucionIntervienen as $value) {
                        $solicitudProgramaInstitucionRepository->remove($value, true);
                    }
                }

                if (in_array($solicitudPrograma->getNaturalezaSolicitud(), ['RED', 'NACIONAL'], true)) {
                    foreach ($form['universidadesRed']->getData() as $institucion) {
                        $item = new SolicitudProgramaInstitucion();
                        $item->setSolicitudPrograma($solicitudPrograma);
                        $item->setInstitucion($institucion);
                        $solicitudProgramaInstitucionRepository->add($item);
                    }
                }

                if (false && $this->getParameter('id_tipo_solicitud_red') == ($post['solicitud_programa']['tipoSolicitud'] ?? null)) {//flujo histórico deshabilitado
                    if (isset($post['solicitud_programa']['universidadesRed']) && count($post['solicitud_programa']['universidadesRed']) > 0) {

                        foreach ($post['solicitud_programa']['universidadesRed'] as $value) {
                            $item = new SolicitudProgramaInstitucion();
                            $item->setSolicitudPrograma($solicitudPrograma);
                            $item->setInstitucion($institucionRepository->find($value));
                            $solicitudProgramaInstitucionRepository->add($item);
                        }
                    } else {
                        $this->addFlash('error', 'El campo Instituciones que intervienen es obligatorio.');
                        return $this->redirectToRoute('app_solicitud_programa_registrar', [], Response::HTTP_SEE_OTHER);
                    }
                } else if (false && $this->getParameter('id_tipo_solicitud_propio') == ($post['solicitud_programa']['tipoSolicitud'] ?? null)) {//flujo histórico deshabilitado
                    if ($this->getParameter('id_tipo_solicitud_clasificacion_exitente') == $post['solicitud_programa']['tipoSolicitudClasificacion']) {//clasificacion es existente
                        if (!empty($post['solicitud_programa']['originalDe'])) {
                            $item = new SolicitudProgramaInstitucion();
                            $item->setSolicitudPrograma($solicitudPrograma);
                            $item->setInstitucion($institucionRepository->find($post['solicitud_programa']['originalDe']));
                            $solicitudProgramaInstitucionRepository->add($item);
                        }
                    }
                }

                if (($file = $form['docPrograma']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $solicitudPrograma->setDocPrograma($storage->replace($file, 'uploads/postgrado/solicitud_programa', $solicitudPrograma->getDocPrograma()));
                }
                if (isset($post['solicitud_programa']['nombreExistente']) && !empty($post['solicitud_programa']['nombreExistente'])) {
                    $solicitudPrograma->setDescripcion($post['solicitud_programa']['nombreExistente']);
                }

                if (!empty($post['solicitud_programa']['presencialidadPrograma'])) {
                    foreach ($presencialidades as $value) {
                        $solicitudProgramaPresencialidadRepository->remove($value, true);
                    }
                    foreach ($post['solicitud_programa']['presencialidadPrograma'] as $value) {
                        $presencialidad = new SolicitudProgramaPresencialidad();
                        $presencialidad->setSolicitudPrograma($solicitudPrograma);
                        $presencialidad->setPresencialidadPrograma($presencialidadProgramaRepository->find($value));
                        $entityManager->persist($presencialidad);
                        $entityManager->flush();
                    }
                }


                $estadoAnterior = $solicitudPrograma->getEstadoPrograma()?->getNombre();
                if (!$esAdministrador && $solicitudPrograma->getEstadoPrograma()?->getId() === 8) {
                    $solicitudPrograma->setEstadoPrograma($entityManager->getReference(\App\Entity\Postgrado\EstadoPrograma::class, 1));
                    $solicitudPrograma->setFechaPresentacion(new \DateTimeImmutable());
                }
                $solicitudProgramaRepository->edit($solicitudPrograma, true);
                $usuario = $this->getUser()?->getUserIdentifier();
                $workflow->registrarDocumento($solicitudPrograma, 'PROGRAMA', $solicitudPrograma->getDocPrograma(), $usuario);
                foreach (['dictamenInstitucional' => 'DICTAMEN_INSTITUCIONAL', 'nombramientoComite' => 'NOMBRAMIENTO_COMITE_CLAUSTRO', 'curriculosClaustro' => 'CURRICULOS_CLAUSTRO', 'demandaEspecialidad' => 'DEMANDA_ESPECIALIDAD', 'autorizacionProgramaOrigen' => 'AUTORIZACION_PROGRAMA_ORIGEN', 'convenioColaboracion' => 'CONVENIO_COLABORACION'] as $field => $tipoDocumento) {
                    if (($evidence = $form[$field]->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                        $workflow->registrarDocumento($solicitudPrograma, $tipoDocumento, $storage->storeName($evidence, 'uploads/postgrado/solicitud_programa/evidencias'), $usuario);
                    }
                }
                $workflow->registrarEvento($solicitudPrograma, $estadoAnterior !== $solicitudPrograma->getEstadoPrograma()?->getNombre() ? 'SUBSANACION_ENVIADA' : 'MODIFICACION', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), $estadoAnterior !== $solicitudPrograma->getEstadoPrograma()?->getNombre() ? 'Expediente corregido y reenviado a la DEP.' : 'Datos del expediente actualizados.', $usuario);
                $traceService->registrar($this->getParameter('accion_modificar'), $this->getParameter('objeto_solicitud_programa'), $dataAnterior, DoctrineHelper::toArray($solicitudPrograma));


                $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');
                return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
            }
            $institucionIntervienen = $solicitudProgramaInstitucionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            $arr = [];
            if (is_array($institucionIntervienen)) {
                foreach ($institucionIntervienen as $value) {
                    $arr[] = $value->getInstitucion()->getId();
                }
            }
            return $this->render('modules/postgrado/solicitud_programa/new.html.twig', [
                'form' => $form->createView(),
                'solicitudPrograma' => $solicitudPrograma,
                'editing' => true,
                'academic_domain' => $academicDomain,
                'presencialidades' => json_encode($presencialidadesArray),
                'institucionIntervienen' => json_encode($arr),
                'id_tipo_solicitud_red' => $this->getParameter('id_tipo_solicitud_red'),
                'id_tipo_solicitud_propio' => $this->getParameter('id_tipo_solicitud_propio'),
                'id_tipo_solicitud_clasificacion_nuevo' => $this->getParameter('id_tipo_solicitud_clasificacion_nuevo'),
                'id_tipo_solicitud_clasificacion_exitente' => $this->getParameter('id_tipo_solicitud_clasificacion_exitente')
            ]);
        } catch (\Throwable $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_index', ['id' => $solicitudPrograma->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    #[Route('/{id}/solicitar-subsanacion', name: 'app_solicitud_programa_subsanar', methods: ['GET', 'POST'])]
    public function solicitarSubsanacion(Request $request, SolicitudPrograma $solicitudPrograma, EstadoProgramaRepository $estadoProgramaRepository, SolicitudProgramaRepository $solicitudProgramaRepository, PostgradoSolicitudWorkflow $workflow): Response
    {
        if (!$this->isAdministradorPosgrado()) {
            throw $this->createAccessDeniedException('La revisión DEP corresponde al administrador de Posgrado.');
        }
        if (!in_array($solicitudPrograma->getEstadoPrograma()?->getId(), [1, 2, 3], true)) {
            throw $this->createNotFoundException('El expediente ya superó la etapa de revisión técnica.');
        }
        $form = $this->createFormBuilder()
            ->add('observacion', TextareaType::class, ['label' => 'Correcciones requeridas', 'attr' => ['rows' => 6], 'constraints' => [new NotBlank()]])
            ->getForm();
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $estadoAnterior = $solicitudPrograma->getEstadoPrograma()?->getNombre();
            $solicitudPrograma->setEstadoPrograma($estadoProgramaRepository->find(8));
            $solicitudProgramaRepository->edit($solicitudPrograma, true);
            $workflow->registrarEvento($solicitudPrograma, 'SUBSANACION_REQUERIDA', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), $form->get('observacion')->getData(), $this->getUser()?->getUserIdentifier());
            $this->addFlash('success', 'El expediente fue devuelto a la universidad para subsanación.');
            return $this->redirectToRoute('app_solicitud_programa_index');
        }
        return $this->render('modules/postgrado/solicitud_programa/subsanacion.html.twig', ['form' => $form->createView(), 'solicitudPrograma' => $solicitudPrograma]);
    }

    #[Route('/coordinador/buscar-fuc', name: 'app_solicitud_programa_coordinador_buscar_fuc', methods: ['POST'])]
    public function buscarCoordinadorFuc(Request $request, PersonaRepository $personaRepository, Utils $utils): Response
    {
        if (!$this->isCsrfTokenValid('postgrado_coordinador', (string) $request->request->get('_token'))) {
            return $this->json(['ok' => false, 'message' => 'La sesión del formulario expiró. Actualice la página.'], Response::HTTP_FORBIDDEN);
        }
        $ci = trim((string) $request->request->get('ci'));
        if (!preg_match('/^\d{11}$/', $ci)) {
            return $this->json(['ok' => false, 'message' => 'Introduzca un número de identidad válido de 11 dígitos.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($existente = $personaRepository->findOneBy(['carnetIdentidad' => $ci])) {
            $personaAutenticada = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
            if (!$this->isAdministradorPosgrado()
                && $existente->getEntidad()?->getId() !== $personaAutenticada?->getEntidad()?->getId()) {
                return $this->json([
                    'ok' => false,
                    'message' => 'La persona ya está registrada en otra institución. Solicite al administrador de Posgrado su revisión.',
                ], Response::HTTP_FORBIDDEN);
            }
            return $this->json(['ok' => true, 'existing' => true, 'id' => $existente->getId(), 'name' => $this->nombrePersona($existente)]);
        }
        $datos = $utils->getPersonaFuc($ci);
        if (!$datos) {
            return $this->json(['ok' => false, 'message' => 'No fue posible consultar la FUC. Verifique el CI o contacte al administrador si el servicio continúa sin responder.'], Response::HTTP_BAD_GATEWAY);
        }
        $request->getSession()->set('datos_fuc_posgrado', $datos);
        return $this->json([
            'ok' => true,
            'existing' => false,
            'name' => trim(implode(' ', array_filter([$datos['primer_nombre'] ?? null, $datos['segundo_nombre'] ?? null, $datos['primer_apellido'] ?? null, $datos['segundo_apellido'] ?? null]))),
            'ci' => $ci,
        ]);
    }

    #[Route('/coordinador/registrar', name: 'app_solicitud_programa_coordinador_registrar', methods: ['POST'])]
    public function registrarCoordinador(Request $request, PersonaRepository $personaRepository, UserPasswordHasherInterface $hasher, EntityManagerInterface $entityManager, Utils $utils): Response
    {
        if (!$this->isCsrfTokenValid('postgrado_coordinador', (string) $request->request->get('_token'))) {
            return $this->json(['ok' => false, 'message' => 'La sesión del formulario expiró. Actualice la página.'], Response::HTTP_FORBIDDEN);
        }
        $datos = $request->getSession()->get('datos_fuc_posgrado');
        $personaAutenticada = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
        $entidad = $personaAutenticada?->getEntidad();
        if (!$datos || !$entidad) {
            return $this->json(['ok' => false, 'message' => 'No existen datos FUC válidos o el usuario no tiene universidad asociada.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $ci = (string) ($datos['identidad_numero'] ?? '');
        if ($ci !== '' && $personaRepository->findOneBy(['carnetIdentidad' => $ci])) {
            return $this->json(['ok' => false, 'message' => 'La persona ya fue registrada. Realice nuevamente la búsqueda para seleccionarla.'], Response::HTTP_CONFLICT);
        }
        $email = mb_strtolower(trim((string) $request->request->get('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['ok' => false, 'message' => 'Introduzca un correo electrónico válido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($entityManager->getRepository(User::class)->findOneBy(['email' => $email])) {
            return $this->json(['ok' => false, 'message' => 'El correo ya está asociado a otro usuario.'], Response::HTTP_CONFLICT);
        }

        $persona = new Persona();
        $utils->asignarDatosFuc($persona, $datos);
        if (!$persona->getCarnetIdentidad() || !$persona->getPrimerNombre() || !$persona->getPrimerApellido()) {
            return $this->json(['ok' => false, 'message' => 'La FUC devolvió datos incompletos y no fue posible registrar la persona.'], Response::HTTP_BAD_GATEWAY);
        }
        $persona->setEmail($email);
        $persona->setTelefono(trim((string) $request->request->get('telefono')) ?: null);
        $persona->setEntidad($entidad);
        $persona->setEstructura($entidad);
        $persona->setCategoriaEstructura($entidad->getCategoriaEstructura());

        $usuario = (new User())->setEmail($email)->setActivo(true)->setRole('ROLE_USER')->setPasswordChangeFirstTime(true);
        $usuario->setPassword($hasher->hashPassword($usuario, bin2hex(random_bytes(24))));
        $persona->setUsuario($usuario);
        $entityManager->persist($usuario);
        $entityManager->persist($persona);

        $plantilla = (new Plantilla())->setActivo(true)->setPersona($persona)->setEstructura($entidad);
        $entityManager->persist($plantilla);
        $configuracionTraza = (new ConfiguracionTraza())->setActivo(true)->setPersona($persona);
        $entityManager->persist($configuracionTraza);
        $entityManager->flush();
        $request->getSession()->remove('datos_fuc_posgrado');

        return $this->json(['ok' => true, 'id' => $persona->getId(), 'name' => $this->nombrePersona($persona)]);
    }


    /**
     * @param SolicitudPrograma $solicitudPrograma
     * @return Response
     */
    #[Route('/{id}/detail', name: 'app_solicitud_programa_detail', methods: ['GET', 'POST'])]
    public function detail(SolicitudPrograma $solicitudPrograma, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, SolicitudProgramaDocumentoRepository $documentoRepository, SolicitudProgramaHistorialRepository $historialRepository)
    {
        $presencialidadesArray = [];
        $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
        foreach ($presencialidades as $v) {
            $presencialidadesArray[] = $v->getPresencialidadPrograma()->getNombre();
        }

        return $this->render('modules/postgrado/solicitud_programa/detail.html.twig', [
            'item' => $solicitudPrograma,
            'presencialidades' => implode(", ", $presencialidadesArray),
            'documentos' => $documentoRepository->findBy(['solicitudPrograma' => $solicitudPrograma, 'vigente' => true], ['id' => 'ASC']),
            'historial' => $historialRepository->findBy(['solicitudPrograma' => $solicitudPrograma], ['id' => 'DESC']),
        ]);
    }

    /**
     * @param SolicitudPrograma $solicitudPrograma
     * @param SolicitudProgramaRepository $solicitudProgramaRepository
     * @param TraceService $traceService
     * @return Response
     */
    #[Route('/{id}/eliminar', name: 'app_solicitud_programa_eliminar', methods: ['GET'])]
    public function eliminar(SolicitudPrograma $solicitudPrograma, SolicitudProgramaRepository $solicitudProgramaRepository, PersonaRepository $personaRepository, TraceService $traceService)
    {
        $persona = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
        if (!in_array($solicitudPrograma->getEstadoPrograma()?->getId(), [1, 8], true)
            || (!$this->isAdministradorPosgrado() && $solicitudPrograma->getUniversidad()?->getId() !== $persona?->getEntidad()?->getId())) {
            throw $this->createAccessDeniedException('El expediente ya fue incorporado al proceso y no puede eliminarse.');
        }
        try {
            if ($solicitudProgramaRepository->find($solicitudPrograma) instanceof SolicitudPrograma) {
                $solicitudProgramaRepository->remove($solicitudPrograma, true);
                $this->addFlash('success', 'El elemento ha sido eliminado satisfactoriamente.');

                $traceService->registrar($this->getParameter('accion_eliminar'), $this->getParameter('objeto_solicitud_programa'), null, DoctrineHelper::toArray($solicitudPrograma));
                return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param EstadoProgramaRepository $estadoProgramaRepository
     * @param SolicitudPrograma $solicitudPrograma
     * @param SolicitudProgramaRepository $solicitudProgramaRepository
     * @return Response
     */
    #[Route('/{id}/aprobar', name: 'app_solicitud_programa_aprobar', methods: ['GET', 'POST'])]
    #[Route('/{id}/completar-informacion', name: 'app_solicitud_programa_completar_informacion', methods: ['GET', 'POST'])]
    public function aprobar(Request $request, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, EstadoProgramaRepository $estadoProgramaRepository, SolicitudPrograma $solicitudPrograma, SolicitudProgramaRepository $solicitudProgramaRepository, UploadedDocumentStorage $storage, PostgradoSolicitudWorkflow $workflow)
    {
        $esCompletarInformacion = $request->attributes->get('_route') === 'app_solicitud_programa_completar_informacion';
        $estadoPermitido = $esCompletarInformacion ? 7 : 5;
        if (!$this->isAdministradorPosgrado() || $solicitudPrograma->getEstadoPrograma()?->getId() !== $estadoPermitido) {
            throw $this->createAccessDeniedException($esCompletarInformacion
                ? 'Solo puede completarse información de programas previamente aprobados.'
                : 'La resolución ministerial solo puede registrarse después del dictamen favorable de la COPEP.');
        }
        try {
            $choices = [
                'resolucionPrograma' => empty($solicitudPrograma->getResolucionPrograma()) ? 'registrar' : 'modificar',
                'dictamenFinal' => empty($solicitudPrograma->getDictamenFinal()) ? 'registrar' : 'modificar',
                'completion_mode' => $esCompletarInformacion,
            ];

            $form = $this->createForm(AprobarProgramaType::class, $solicitudPrograma, $choices);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $estadoAnterior = $solicitudPrograma->getEstadoPrograma()?->getNombre();
                $fechaProximaAcreditacion = $request->request->all()['aprobar_programa']['fechaProximaAcreditacion'] ?? null;
                if (!empty($fechaProximaAcreditacion)) {
                    $solicitudPrograma->setFechaProximaAcreditacion(\DateTime::createFromFormat('d/m/Y', $fechaProximaAcreditacion));
                }

                $fechaAprobacion = $request->request->all()['aprobar_programa']['fechaAprobacion'] ?? null;
                if (!empty($fechaAprobacion)) {
                    $solicitudPrograma->setFechaAprobacion(\DateTime::createFromFormat('d/m/Y', $fechaAprobacion));
                }

                if (!$esCompletarInformacion && ($file = $form['resolucionPrograma']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $solicitudPrograma->setResolucionPrograma($storage->replace($file, 'uploads/postgrado/resolucion_programa', $solicitudPrograma->getResolucionPrograma()));
                }
                if (!$esCompletarInformacion && ($file = $form['dictamenFinal']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $solicitudPrograma->setDictamenFinal($storage->replace($file, 'uploads/postgrado/dictamen_final', $solicitudPrograma->getDictamenFinal()));
                }

                $solicitudPrograma->setEstadoPrograma($estadoProgramaRepository->find(7));
                $solicitudPrograma->setNivelCine($this->nivelCine($solicitudPrograma));
                if (!$esCompletarInformacion) {
                    $solicitudPrograma->setCodigoPrograma($solicitudProgramaRepository->generarCodigoNacional($solicitudPrograma));
                    $solicitudPrograma->setFechaDecision(new \DateTimeImmutable());
                }

                $solicitudProgramaRepository->edit($solicitudPrograma, true);
                $usuario = $this->getUser()?->getUserIdentifier();
                if (!$esCompletarInformacion) {
                    $workflow->registrarDocumento($solicitudPrograma, 'RESOLUCION_MINISTERIAL', $solicitudPrograma->getResolucionPrograma(), $usuario);
                    $workflow->registrarDocumento($solicitudPrograma, 'DICTAMEN_FINAL', $solicitudPrograma->getDictamenFinal(), $usuario);
                }
                $workflow->registrarEvento($solicitudPrograma, $esCompletarInformacion ? 'ACTUALIZACION_INFORMACION' : 'APROBACION', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), $esCompletarInformacion ? 'Información complementaria del programa aprobado actualizada por el MES.' : 'Programa aprobado por el MES.', $usuario);
                $this->addFlash('success', $esCompletarInformacion ? 'La información complementaria fue actualizada satisfactoriamente.' : 'El programa fue aprobado satisfactoriamente.');
                return $this->redirectToRoute($esCompletarInformacion ? 'app_posgrado_formacion_academica_index' : 'app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
            }


            $presencialidadesArray = [];
            $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            foreach ($presencialidades as $v) {
                $presencialidadesArray[] = $v->getPresencialidadPrograma()->getNombre();
            }


            return $this->render('modules/postgrado/solicitud_programa/aprobar.html.twig', [
                'form' => $form->createView(),
                'solicitudPrograma' => $solicitudPrograma,
                'presencialidades' => implode(", ", $presencialidadesArray),
                'completion_mode' => $esCompletarInformacion,
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute($esCompletarInformacion ? 'app_posgrado_formacion_academica_index' : 'app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param EstadoProgramaRepository $estadoProgramaRepository
     * @param SolicitudPrograma $solicitudPrograma
     * @param SolicitudProgramaRepository $solicitudProgramaRepository
     * @return Response
     */
    #[Route('/{id}/no-aprobar', name: 'app_solicitud_programa_no_aprobar', methods: ['GET', 'POST'])]
    public function noAprobar(Request $request, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, EstadoProgramaRepository $estadoProgramaRepository, SolicitudPrograma $solicitudPrograma, SolicitudProgramaRepository $solicitudProgramaRepository, UploadedDocumentStorage $storage, PostgradoSolicitudWorkflow $workflow)
    {
        if (!$this->isAdministradorPosgrado() || $solicitudPrograma->getEstadoPrograma()?->getId() !== 6) {
            throw $this->createAccessDeniedException('Solo el administrador de Posgrado puede formalizar el dictamen no favorable de la COPEP.');
        }
        try {
            $form = $this->createForm(NoAprobarProgramaType::class, $solicitudPrograma);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $estadoAnterior = $solicitudPrograma->getEstadoPrograma()?->getNombre();
                if (($file = $form['dictamenFinal']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $solicitudPrograma->setDictamenFinal($storage->replace($file, 'uploads/postgrado/dictamen_final', $solicitudPrograma->getDictamenFinal()));
                }

                $solicitudPrograma->setEstadoPrograma($estadoProgramaRepository->find(6));
                $solicitudPrograma->setFechaDecision(new \DateTimeImmutable());

                $solicitudProgramaRepository->edit($solicitudPrograma, true);
                $usuario = $this->getUser()?->getUserIdentifier();
                $workflow->registrarDocumento($solicitudPrograma, 'DICTAMEN_FINAL', $solicitudPrograma->getDictamenFinal(), $usuario);
                $workflow->registrarEvento($solicitudPrograma, 'RECHAZO', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), 'Solicitud no aprobada por el MES.', $usuario);
                $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');
                return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
            }
            $presencialidadesArray = [];
            $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            foreach ($presencialidades as $v) {
                $presencialidadesArray[] = $v->getPresencialidadPrograma()->getNombre();
            }
            return $this->render('modules/postgrado/solicitud_programa/no_aprobar.html.twig', [
                'form' => $form->createView(),
                'solicitudPrograma' => $solicitudPrograma,
                'presencialidades' => implode(", ", $presencialidadesArray)
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param MiembrosComisionRepository $miembrosComisionRepository
     * @param NotificacionesUsuarioRepository $notificacionesUsuarioRepository
     * @param SolicitudProgramaRepository $solicitudProgramaRepository
     * @param EstadoProgramaRepository $estadoProgramaRepository
     * @param SolicitudPrograma $solicitudPrograma
     * @param ComisionRepository $comisionRepository
     * @param SolicitudProgramaComisionRepository $solicitudProgramaComisionRepository
     * @return Response
     */
    #[Route('/{id}/{tipo}/asignar_comision', name: 'app_solicitud_programa_asignar_comision', methods: ['GET', 'POST'], defaults: ['tipo' => 1])]
    public function asignarComision(Request $request, MiembrosComisionRepository $miembrosComisionRepository, NotificacionesUsuarioRepository $notificacionesUsuarioRepository, SolicitudProgramaRepository $solicitudProgramaRepository, EstadoProgramaRepository $estadoProgramaRepository, SolicitudPrograma $solicitudPrograma, ComisionRepository $comisionRepository, SolicitudProgramaComisionRepository $solicitudProgramaComisionRepository, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, PostgradoSolicitudWorkflow $workflow, $tipo = '1')
    {
        if (!$this->isAdministradorPosgrado()) {
            throw $this->createAccessDeniedException('La asignación de la evaluación técnica corresponde a la DEP.');
        }
        try {
            $form = $this->createForm(ComisionProgramaType::class, null, ['idTipoComision' => $tipo]);

            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $estadoAnterior = $solicitudPrograma->getEstadoPrograma()?->getNombre();
                $comisiones = $solicitudProgramaComisionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
                if (is_array($comisiones) && count($comisiones) > 0) {
                    foreach ($comisiones as $values) {
                        if (1 == $values->getComision()->getTipoComision()->getId()) {
                            $solicitudProgramaComisionRepository->remove($values, true);
                        }
                    }
                }

                foreach ($request->request->all()['comision_programa']['comision'] as $value) {
                    $nueva = new SolicitudProgramaComision();
                    $nueva->setSolicitudPrograma($solicitudPrograma);
                    $nueva->setComision($comisionRepository->find($value));
                    $solicitudProgramaComisionRepository->add($nueva, true);

                    if (1 == $tipo) {//si la comision es estandar
                        /*Notificacion*/
                        $miembros = $miembrosComisionRepository->findBy(['comision' => $value]);
                        if (is_array($miembros)) {
                            foreach ($miembros as $valueMiembros) {
                                $nuevaNotificacion = new NotificacionesUsuario();
                                $nuevaNotificacion->setUsuarioRecive($valueMiembros->getMiembro()->getUsuario());
                                $nuevaNotificacion->setLeido(false);
                                $nuevaNotificacion->setTexto('La solicitud del programa: ' . $solicitudPrograma->getNombre() . ' le ha sido asignada para revisión.');
                                $nuevaNotificacion->setUsuarioEnvia($this->getUser());
                                $notificacionesUsuarioRepository->add($nuevaNotificacion, true);
                            }
                        }
                        $solicitudPrograma->setEstadoPrograma($estadoProgramaRepository->find(2));
                    }

                }

                $solicitudProgramaRepository->edit($solicitudPrograma, true);
                $workflow->registrarEvento($solicitudPrograma, 'REVISION_DEP_INICIADA', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), 'La DEP asignó la evaluación técnica del expediente.', $this->getUser()?->getUserIdentifier());

                $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');
                return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
            }
            $temp = $solicitudProgramaComisionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            $comisionesAsignadas = [];
            foreach ($temp as $value) {
                $comisionesAsignadas[] = (string)$value->getComision()->getId();
            }
            $comisiones = implode(',', $comisionesAsignadas);

            $presencialidadesArray = [];
            $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            foreach ($presencialidades as $v) {
                $presencialidadesArray[] = $v->getPresencialidadPrograma()->getNombre();
            }

            return $this->render('modules/postgrado/solicitud_programa/asignar_comision.html.twig', [
                'form' => $form->createView(),
                'solicitudPrograma' => $solicitudPrograma,
                'comisiones' => $comisiones,
                'presencialidades' => implode(", ", $presencialidadesArray)
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param SolicitudProgramaComisionRepository $solicitudProgramaComisionRepository
     * @param PersonaRepository $personaRepository
     * @param ComisionRepository $comisionRepository
     * @param RolComisionRepository $rolComisionRepository
     * @param SolicitudPrograma $solicitudPrograma
     * @param SolicitudProgramaDictamenRepository $solicitudProgramaDictamenRepository
     * @param SolicitudProgramaComisionRepository $solicitudProgramaComisionRepository
     * @return Response
     */
    #[Route('/{id}/asociar_dictamen', name: 'app_solicitud_programa_asociar_dictamen', methods: ['GET', 'POST'])]
    public function asociarDictamen(Request $request, MiembrosCopepRepository $miembrosCopepRepository, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, NotificacionesUsuarioRepository $notificacionesUsuarioRepository, SolicitudProgramaRepository $solicitudProgramaRepository, EstadoProgramaRepository $estadoProgramaRepository, SolicitudProgramaComisionRepository $solicitudProgramaComisionRepository, PersonaRepository $personaRepository, ComisionRepository $comisionRepository, RolComisionRepository $rolComisionRepository, SolicitudPrograma $solicitudPrograma, SolicitudProgramaDictamenRepository $solicitudProgramaDictamenRepository, UploadedDocumentStorage $storage)
    {
        try {
            $entidad = new SolicitudProgramaDictamen();
            $comisiones = $solicitudProgramaComisionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            $array = [];
            foreach ($comisiones as $values) {
                if (!in_array($values->getComision()->getId(), $array)) {
                    $array[] = $values->getComision()->getId();
                }
            }
            $choices = [
                'arrayIdsComision' => $array
            ];

            $form = $this->createForm(SolicitudProgramaDictamenType::class, $entidad, $choices);
            $form->handleRequest($request);
            $personaAutenticada = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
            if ($form->isSubmitted() && $form->isValid()) {
                $exist = $solicitudProgramaDictamenRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId(), 'rolComision' => $request->request->all()['solicitud_programa_dictamen']['rolComision'], 'comision' => $request->request->all()['solicitud_programa_dictamen']['comision']]);
                if (empty($exist)) {
                    if (($file = $form['dictamen']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                        $entidad->setDictamen($storage->storeName($file, 'uploads/postgrado/solicitud_programa/dictamen'));
                    }


                    $entidad->setPropietarioDictamen($personaAutenticada);
                    $entidad->setSolicitudPrograma($solicitudPrograma);
                    $entidad->setComision($comisionRepository->find($request->request->all()['solicitud_programa_dictamen']['comision']));
                    $entidad->setRolComision($rolComisionRepository->find($request->request->all()['solicitud_programa_dictamen']['rolComision']));
                    $solicitudProgramaDictamenRepository->add($entidad, true);

                    //validar que la cantidad de dictamenes asignados con el rol de jefe de comision sea igual que la cantidad de comision
                    $cantidadComisiones = count($solicitudProgramaComisionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]));
                    $cantidadDictamenRolJefe = count($solicitudProgramaDictamenRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId(), 'rolComision' => 1]));

                    if ($cantidadComisiones == $cantidadDictamenRolJefe) {
                        $solicitudPrograma->setEstadoPrograma($estadoProgramaRepository->find(3)); //Analizado por comisión
                        $solicitudProgramaRepository->edit($solicitudPrograma, true);
                    }
                    /*Notificacion (Notificar a la presidenta y al secretario del la copep)*/
                    $presidentaSecretarioCopep = $miembrosCopepRepository->getPresidenteSecretario([1, 2]);
                    foreach ($presidentaSecretarioCopep as $valueMiembros) {
                        $nuevaNotificacion = new NotificacionesUsuario();
                        $nuevaNotificacion->setUsuarioRecive($valueMiembros->getMiembro()->getUsuario());
                        $nuevaNotificacion->setLeido(false);
                        $nuevaNotificacion->setTexto('La solicitud del programa: ' . $solicitudPrograma->getNombre() . ' ya tiene todos los dictamenes correspondiente y estan listos para revisar.');
                        $nuevaNotificacion->setUsuarioEnvia($this->getUser());
                        $notificacionesUsuarioRepository->add($nuevaNotificacion, true);
                    }


                    $this->addFlash('success', 'El elemento ha sido creado satisfactoriamente.');
                    return $this->redirectToRoute('app_solicitud_programa_asociar_dictamen', ['id' => $solicitudPrograma->getId()], Response::HTTP_SEE_OTHER);
                }
                $this->addFlash('error', 'El elemento ya existe.');
                return $this->redirectToRoute('app_solicitud_programa_asociar_dictamen', ['id' => $solicitudPrograma->getId()], Response::HTTP_SEE_OTHER);
            }
            $presencialidadesArray = [];
            $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            foreach ($presencialidades as $v) {
                $presencialidadesArray[] = $v->getPresencialidadPrograma()->getNombre();
            }
            return $this->render('modules/postgrado/solicitud_programa/asociar_dictamen.html.twig', [
                'form' => $form->createView(),
                'solicitudPrograma' => $solicitudPrograma,
                'personaAutenticada' => $personaAutenticada,
                'registros' => $solicitudProgramaDictamenRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]),
                'presencialidades' => implode(", ", $presencialidadesArray)
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_asociar_dictamen', ['id' => $solicitudPrograma->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param SolicitudProgramaDictamen $solicitudProgramaDictamen
     * @param SolicitudProgramaDictamenRepository $solicitudProgramaDictamenRepository
     * @return Response
     */
    #[Route('/{id}/eliminar_dictamen', name: 'app_solicitud_programa_eliminar_dictamen', methods: ['GET'])]
    public function eliminarDictamen(Request $request, SolicitudProgramaRepository $solicitudProgramaRepository, EstadoProgramaRepository $estadoProgramaRepository, SolicitudProgramaComisionRepository $solicitudProgramaComisionRepository, SolicitudProgramaDictamen $solicitudProgramaDictamen, SolicitudProgramaDictamenRepository $solicitudProgramaDictamenRepository, UploadedDocumentStorage $storage)
    {
        try {
            if ($solicitudProgramaDictamen instanceof SolicitudProgramaDictamen) {
                $storage->delete('uploads/postgrado/solicitud_programa/dictamen', $solicitudProgramaDictamen->getDictamen());
                $solicitudProgramaDictamenRepository->remove($solicitudProgramaDictamen, true);

                $cantidadComisiones = count($solicitudProgramaComisionRepository->findBy(['solicitudPrograma' => $solicitudProgramaDictamen->getSolicitudPrograma()->getId()]));
                $cantidadDictamenRolJefe = count($solicitudProgramaDictamenRepository->findBy(['solicitudPrograma' => $solicitudProgramaDictamen->getSolicitudPrograma()->getId(), 'rolComision' => 1]));

                if ($cantidadComisiones != $cantidadDictamenRolJefe) {
                    $solicitudProgramaDictamen->getSolicitudPrograma()->setEstadoPrograma($estadoProgramaRepository->find(2));
                    $solicitudProgramaRepository->edit($solicitudProgramaDictamen->getSolicitudPrograma(), true);
                }

                $this->addFlash('success', 'El elemento ha sido eliminado satisfactoriamente.');
                return $this->redirectToRoute('app_solicitud_programa_asociar_dictamen', ['id' => $solicitudProgramaDictamen->getSolicitudPrograma()->getId()], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_solicitud_programa_asociar_dictamen', ['id' => $solicitudProgramaDictamen->getSolicitudPrograma()->getId()], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_asociar_dictamen', ['id' => $solicitudProgramaDictamen->getSolicitudPrograma()->getId()], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param SolicitudPrograma $solicitudPrograma
     * @return Response
     */
    #[Route('/{id}/revisar_dictamenes', name: 'app_solicitud_programa_revisar_dictamenes', methods: ['GET', 'POST'])]
    public function revisionDictamen(Request $request, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, SolicitudProgramaDictamenRepository $solicitudProgramaDictamenRepository, EstadoProgramaRepository $estadoProgramaRepository, SolicitudProgramaRepository $solicitudProgramaRepository, NotificacionesUsuarioRepository $notificacionesUsuarioRepository, SolicitudPrograma $solicitudPrograma, MiembrosCopepRepository $miembrosCopepRepository, UploadedDocumentStorage $storage, PostgradoSolicitudWorkflow $workflow)
    {
        if (!$this->isAdministradorPosgrado()) {
            throw $this->createAccessDeniedException('La elevación a la COPEP corresponde a la administración de Posgrado.');
        }
        try {
            $form = $this->createForm(RevisionDictamenType::class, $solicitudPrograma);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $estadoAnterior = $solicitudPrograma->getEstadoPrograma()?->getNombre();
                if (($file = $form['dictamenGeneral']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $solicitudPrograma->setDictamenFinal($storage->replace($file, 'uploads/postgrado/solicitud_programa/dictamen_general', $solicitudPrograma->getDictamenFinal()));
                }

                /*Notificacion*/
                $presidentaSecretarioCopep = $miembrosCopepRepository->getMiembros();
                foreach ($presidentaSecretarioCopep as $valueMiembros) {
                    $nuevaNotificacion = new NotificacionesUsuario();
                    $nuevaNotificacion->setUsuarioRecive($valueMiembros->getMiembro()->getUsuario());
                    $nuevaNotificacion->setLeido(false);
                    $nuevaNotificacion->setTexto('La solicitud del programa: ' . $solicitudPrograma->getNombre() . ' esta lista para someter a votación.');
                    $nuevaNotificacion->setUsuarioEnvia($this->getUser());
                    $notificacionesUsuarioRepository->add($nuevaNotificacion, true);
                }

                $solicitudPrograma->setEstadoPrograma($estadoProgramaRepository->find(4));//Revisado
                $solicitudProgramaRepository->edit($solicitudPrograma, true);
                $workflow->registrarDocumento($solicitudPrograma, 'DICTAMEN_TECNICO_DEP', $solicitudPrograma->getDictamenFinal(), $this->getUser()?->getUserIdentifier());
                $workflow->registrarEvento($solicitudPrograma, 'ELEVACION_COPEP', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), 'La DEP concluyó la revisión y elevó el expediente a la COPEP.', $this->getUser()?->getUserIdentifier());

                $this->addFlash('success', 'El elemento ha sido creado satisfactoriamente.');
                return $this->redirectToRoute('app_solicitud_programa_index', [], Response::HTTP_SEE_OTHER);

            }
            $presencialidadesArray = [];
            $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            foreach ($presencialidades as $v) {
                $presencialidadesArray[] = $v->getPresencialidadPrograma()->getNombre();
            }
            return $this->render('modules/postgrado/solicitud_programa/revisar_dictamen.html.twig', ['form' => $form->createView(),
                    'solicitudPrograma' => $solicitudPrograma,
                    'registros' => $solicitudProgramaDictamenRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]),
                    'presencialidades' => implode(", ", $presencialidadesArray)
                ]
            );
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_revisar_dictamenes', ['id' => $solicitudPrograma->getId()], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param SolicitudProgramaVotacionRepository $solicitudProgramaVotacionRepository
     * @param SolicitudPrograma $solicitudPrograma
     * @return Response
     */
    #[Route('/{id}/votacion', name: 'app_solicitud_programa_votacion', methods: ['GET', 'POST'])]
    public function votacion(SolicitudProgramaVotacionRepository $solicitudProgramaVotacionRepository, SolicitudProgramaPresencialidadRepository $solicitudProgramaPresencialidadRepository, PersonaRepository $personaRepository, SolicitudPrograma $solicitudPrograma, MiembrosCopepRepository $miembrosCopepRepository)
    {
        try {
            $personaAutenticada = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
            $miembroCopep = $miembrosCopepRepository->getMiembroCopepDadoIdPersona($personaAutenticada->getId());
            $presencialidadesArray = [];
            $presencialidades = $solicitudProgramaPresencialidadRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()]);
            foreach ($presencialidades as $v) {
                $presencialidadesArray[] = $v->getPresencialidadPrograma()->getNombre();
            }

            return $this->render('modules/postgrado/solicitud_programa/votacion.html.twig', [
                    'solicitudPrograma' => $solicitudPrograma,
                    'miembroCopep' => $miembroCopep,
//                    'existeVoto' => $solicitudProgramaVotacionRepository->existeVoto($personaAutenticada->getId()),
                    'registros' => $solicitudProgramaVotacionRepository->findBy(['solicitudPrograma' => $solicitudPrograma->getId()], ['creado' => 'desc']),
                    'presencialidades' => implode(", ", $presencialidadesArray)
                ]
            );
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_solicitud_programa_votacion', ['id' => $solicitudPrograma->getId()], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @return Response
     */
    #[Route('/votar', name: 'app_solicitud_programa_votacion_guardar', methods: ['GET', 'POST'])]
    public function votar(Request $request, EstadoProgramaRepository $estadoProgramaRepository, SolicitudProgramaVotacionRepository $solicitudProgramaVotacionRepository, SolicitudProgramaRepository $solicitudProgramaRepository, MiembrosCopepRepository $miembrosCopepRepository, PersonaRepository $personaRepository, PostgradoSolicitudWorkflow $workflow)
    {
        try {
            $allPost = $request->request->all();
            $persona = $personaRepository->findOneBy(['usuario' => $this->getUser()->getId()]);
            $miembroCopepId = $persona ? $miembrosCopepRepository->getMiembroCopepDadoIdPersona($persona->getId()) : null;
            if (!$miembroCopepId) {
                return $this->json(['error' => 'El usuario no integra la COPEP activa.'], Response::HTTP_FORBIDDEN);
            }
            $existe = $solicitudProgramaVotacionRepository->findBy(['miembrosCopep' => $miembroCopepId, 'solicitudPrograma' => $allPost['solicitudPrograma']]);

            if (isset($existe[0])) {
                $solicitudProgramaVotacionRepository->remove($existe[0], true);
            }

            $solicitudProgramaEntidad = $solicitudProgramaRepository->find($allPost['solicitudPrograma']);
            if (!$solicitudProgramaEntidad || $solicitudProgramaEntidad->getEstadoPrograma()?->getId() !== 4) {
                return $this->json(['error' => 'El expediente no está pendiente de decisión de la COPEP.'], Response::HTTP_CONFLICT);
            }
            $estadoAnterior = $solicitudProgramaEntidad->getEstadoPrograma()?->getNombre();
            $nuevo = new SolicitudProgramaVotacion();
            $nuevo->setSolicitudPrograma($solicitudProgramaEntidad);
            $nuevo->setVoto(boolval($allPost['voto']));
            $nuevo->setMiembrosCopep($miembrosCopepRepository->find($miembroCopepId));
            $solicitudProgramaVotacionRepository->add($nuevo, true);


            $cantidadMiembrosCopep = count($miembrosCopepRepository->getMiembros());
            $cantidadVotosSi = count($solicitudProgramaVotacionRepository->findBy(['solicitudPrograma' => $allPost['solicitudPrograma'], 'voto' => true]));
            $cantidadVotosNo = count($solicitudProgramaVotacionRepository->findBy(['solicitudPrograma' => $allPost['solicitudPrograma'], 'voto' => false]));


            if ($cantidadVotosSi > ($cantidadMiembrosCopep / 2)) {
                $solicitudProgramaEntidad->setEstadoPrograma($estadoProgramaRepository->find(5));// 'Pendiente de aprobación'
                $solicitudProgramaRepository->edit($solicitudProgramaEntidad, true);
                $workflow->registrarEvento($solicitudProgramaEntidad, 'DICTAMEN_FAVORABLE_COPEP', $estadoAnterior, $solicitudProgramaEntidad->getEstadoPrograma()?->getNombre(), 'La COPEP emitió dictamen favorable. Pendiente de resolución ministerial.', $this->getUser()?->getUserIdentifier());

            } else if ($cantidadVotosNo > ($cantidadMiembrosCopep / 2)) {
                $solicitudProgramaEntidad->setEstadoPrograma($estadoProgramaRepository->find(6));// 'Rechazado'
                $solicitudProgramaRepository->edit($solicitudProgramaEntidad, true);
                $workflow->registrarEvento($solicitudProgramaEntidad, 'DICTAMEN_NO_FAVORABLE_COPEP', $estadoAnterior, $solicitudProgramaEntidad->getEstadoPrograma()?->getNombre(), 'La COPEP emitió dictamen no favorable.', $this->getUser()?->getUserIdentifier());
            }


            return $this->json(true);
        } catch (\Exception $exception) {
            return $this->json($exception->getMessage());
        }
    }


    /**
     * @param Request $request
     * @return Response
     */
    #[Route('/get-programa-detalles', name: 'app_solicitud_programa_get_programa', methods: ['GET', 'POST'])]
    public function asociarPersona(Request $request, SolicitudProgramaRepository $solicitudProgramaRepository)
    {
        try {
            $idPrograma = $request->request->get('id_programa');
            $solicitud = $solicitudProgramaRepository->find($idPrograma);
            $data['tipoPrograma'] = $solicitud->getTipoPrograma()->getId();
            $data['originalDe'] = method_exists($solicitud->getOriginalDe(), 'getId') ? $solicitud->getOriginalDe()->getId() : null;
            $data['ramaCiencia'] = $solicitud->getRamaCiencia()->getId();
            return $this->json($data);
        } catch (\Exception $exception) {
            return $this->json(true);
        }
    }

    private function isAdministradorPosgrado(): bool
    {
        if (in_array('ROLE_ADMIN', $this->getUser()?->getRoles() ?? [], true)) {
            return true;
        }
        foreach ($this->getUser()?->getUserRoles() ?? [] as $rol) {
            if (in_array($rol->getRoleKey(), ['ROL_POSGRADO', 'ROL_GRADO_CIENTIFICO'], true)) {
                return true;
            }
        }
        return false;
    }

    private function sincronizarCoordinador(SolicitudPrograma $solicitudPrograma): void
    {
        $persona = $solicitudPrograma->getCoordinadorPersona();
        if (!$persona) {
            return;
        }
        $solicitudPrograma->setNombreCoordinador(trim(implode(' ', array_filter([
            $persona->getPrimerNombre(), $persona->getSegundoNombre(),
            $persona->getPrimerApellido(), $persona->getSegundoApellido(),
        ]))));
        $solicitudPrograma->setCorreoCoordinador($persona->getEmail() ?: $persona->getUsuario()?->getEmail() ?: 'sin-correo@mes.gob.cu');
        $solicitudPrograma->setTelefonoCoordinador($persona->getTelefono() ?: $persona->getCelular());
    }

    private function nombrePersona(Persona $persona): string
    {
        return trim(implode(' ', array_filter([$persona->getPrimerNombre(), $persona->getSegundoNombre(), $persona->getPrimerApellido(), $persona->getSegundoApellido()])));
    }

    private function nivelCine(SolicitudPrograma $programa): int
    {
        return str_contains(mb_strtolower((string) $programa->getTipoPrograma()?->getNombre()), 'doctor') ? 8 : 7;
    }
}



