<?php

namespace App\Controller\Personal;


use App\Entity\Estructura\Provincia;
use App\Entity\Informatizacion\LineaCelular;
use App\Entity\Informatizacion\LineaCelularResponsable;
use App\Entity\Informatizacion\TelefonoCelular;
use App\Entity\Informatizacion\TelefonoCelularResponsable;
use App\Entity\Personal\Persona;
use App\Entity\Personal\PersonaOrganizacion;
use App\Entity\Personal\Plantilla;
use App\Entity\Personal\Responsable;
use App\Entity\Security\User;
use App\Entity\Traza\ConfiguracionTraza;
use App\Export\Personal\ExportListPersonaToPdf;
use App\Form\Personal\PersonaType;
use App\Form\Personal\PlantillaType;
use App\Repository\Estructura\CategoriaEstructuraRepository;
use App\Repository\Estructura\EstructuraRepository;
use App\Repository\Estructura\MunicipioRepository;
use App\Repository\Estructura\ProvinciaRepository;
use App\Repository\Estructura\ResponsabilidadRepository;
use App\Repository\Personal\OrganizacionRepository;
use App\Repository\Personal\PersonaOrganizacionRepository;
use App\Repository\Personal\PersonaRepository;
use App\Repository\Personal\PlantillaRepository;
use App\Repository\Personal\ResponsableRepository;
use App\Repository\Personal\SexoRepository;
use App\Repository\Personal\TipoOrganizacionRepository;
use App\Repository\Pregrado\SolicitudProgramaAcademicoRepository;
use App\Repository\Security\UserRepository;
use App\Services\DoctrineHelper;
use App\Services\HandlerFop;
use App\Services\Utils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON') or is_granted('ROLE_GEST_LINEA_CELULAR') or is_granted('ROLE_GEST_TELEFONO_CELULAR') or is_granted('ROLE_GEST_NAUTA_HOGAR')"))]
#[Route('/personal/persona')]
class PersonaController extends AbstractController
{

    /**
     * @param PersonaRepository $personaRepository
     * @return Response
     */
    #[Route('/', name: 'app_persona_index', methods: ['GET'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON')"))]
    public function index(Request $request, PersonaRepository $personaRepository, ResponsableRepository $responsableRepository, Utils $utils, \App\Integration\Incorporation\IncorporationService $incorporation)
    {
        try {
            $request->getSession()->remove('usuario_modificado');
            $request->getSession()->remove('datos_fuc');
            $estructurasNegocio = $utils->procesarRolesUsuarioAutenticado($this->getUser()->getId());
            $registros = $personaRepository->gePersonasDadoArrayEstructuras($estructurasNegocio);

            $responsablesIds = $responsableRepository->getIdsPersonasResponsables();
            foreach ($registros as $value) {
                $value->esResponsable = in_array($value->getId(), $responsablesIds);
            }
            return $this->render('modules/personal/persona/index.html.twig', [
                'registros' => $registros,
                'incorporation_enabled' => $incorporation->isEnabled(),
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Utils $utils
     * @param TipoOrganizacionRepository $tipoOrganizacionRepository
     * @param $origin
     * @param ProvinciaRepository $provinciaRepository
     * @param OrganizacionRepository $organizacionRepository
     * @param SexoRepository $sexoRepository
     * @param EntityManagerInterface $em
     * @param Request $request
     * @param UserPasswordHasherInterface $encoder
     * @param PersonaRepository $personaRepository
     * @param MunicipioRepository $municipioRepository
     * @param EstructuraRepository $estructuraRepository
     * @param ResponsabilidadRepository $responsabilidadRepository
     * @return Response
     */
    #[Route('/{origin}/registrar', name: 'app_persona_registrar', methods: ['GET', 'POST'], defaults: ['origin' => 'default'])]
    public function registrar(Utils $utils, TipoOrganizacionRepository $tipoOrganizacionRepository, $origin, ProvinciaRepository $provinciaRepository, OrganizacionRepository $organizacionRepository, SexoRepository $sexoRepository, EntityManagerInterface $em, Request $request, UserPasswordHasherInterface $encoder, PersonaRepository $personaRepository, MunicipioRepository $municipioRepository, EstructuraRepository $estructuraRepository, ResponsabilidadRepository $responsabilidadRepository)
    {
        $origenesInformatizacion = ['responsable_linea_celular', 'responsable_telefono_celular', 'responsable_nauta_hogar'];
        if (!$this->isGranted('ROLE_ADMIN') && !$this->isGranted('ROLE_GEST_PERSON') && !in_array($origin, $origenesInformatizacion, true)) {
            throw $this->createAccessDeniedException('El alta de personas solo está permitida desde el proceso de asignación correspondiente.');
        }
        $datosFuc = $request->getSession()->get('datos_fuc');
        if (empty($datosFuc)) {
            $this->addFlash('error', 'Primero debe localizar la persona por su número de identidad en la FUC.');
            if ('responsable_nauta_hogar' === $origin) {
                return $this->redirectToRoute('app_nauta_hogar_registrar', [], Response::HTTP_SEE_OTHER);
            }
            if ('responsable_linea_celular' === $origin && $request->getSession()->has('idLineaCelular')) {
                return $this->redirectToRoute('app_linea_celular_responsable', ['id' => $request->getSession()->get('idLineaCelular')], Response::HTTP_SEE_OTHER);
            }
            if ('responsable_telefono_celular' === $origin && $request->getSession()->has('idTelefonoCelular')) {
                return $this->redirectToRoute('app_telefono_celular_responsable', ['id' => $request->getSession()->get('idTelefonoCelular')], Response::HTTP_SEE_OTHER);
            }
            return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
        }

        $persona = new Persona();
        $utils->asignarDatosFuc($persona, $datosFuc);

        $content = $utils->getPersonaFotoFuc($datosFuc['id']);
        $directory = $this->getParameter('kernel.project_dir') . '/public/uploads/images/personas/';
        $filesystem = new Filesystem();

        try {
            $imageInfo = is_string($content) && $content !== '' ? @getimagesizefromstring($content) : false;
            $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
            $extension = $imageInfo ? ($extensions[$imageInfo[2]] ?? null) : null;
            if ($extension !== null) {
                if (!$filesystem->exists($directory)) {
                    $filesystem->mkdir($directory, 0755);
                }
                foreach (['jpg', 'jpeg', 'png', 'gif', 'webp'] as $oldExtension) {
                    $filesystem->remove($directory . $datosFuc['identidad_numero'] . '.' . $oldExtension);
                }
                $photoFilename = $datosFuc['identidad_numero'] . '.' . $extension;
                $filesystem->dumpFile($directory . $photoFilename, $content);
                $persona->setFoto($photoFilename);
            }
        } catch (IOExceptionInterface $exception) {
            // La foto es opcional: la persona se registra con el avatar institucional.
        }


        $choices = [
            'provincia_choices' => -1,
            'estructura_choices' => -1,
            'categoria_estructura_choices' => -1,
            'accion' => 'registrar'
        ];
        $form = $this->createForm(PersonaType::class, $persona, $choices);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
//            if (!empty($form['foto']->getData())) {
//                $file = $form['foto']->getData();
//                $ext = $file->guessExtension();
//                $file_name = md5(uniqid()) . "." . $ext;
//                $persona->setFoto($file_name);
//                $file->move("uploads/images/personas", $file_name);
//            }

            if (!empty($request->request->all()['persona']['municipio'])) {
                $persona->setMunicipio($municipioRepository->find($request->request->all()['persona']['municipio']));
            }
            $persona->setFechaNacimiento(\DateTime::createFromFormat('d/m/Y', $request->request->all()['persona']['fechaNacimiento']));

            $estructura = $estructuraRepository->find($request->request->all()['persona']['estructura']);
            $persona->setEstructura($estructura);
            $entidadPersona = $estructura;
            $visitadas = [];
            while ($entidadPersona && !$entidadPersona->getEsEntidad() && !isset($visitadas[$entidadPersona->getId()])) {
                $visitadas[$entidadPersona->getId()] = true;
                $entidadPersona = $entidadPersona->getEstructura();
            }
            if ($entidadPersona?->getEsEntidad()) {
                $persona->setEntidad($entidadPersona);
            }
            $persona->setCategoriaEstructura($estructura->getCategoriaEstructura());
            $responsabilidad = null;
            if (!empty($request->request->all()['persona']['responsabilidad'])) {
                $responsabilidad = $responsabilidadRepository->find($request->request->all()['persona']['responsabilidad']);
            }
            $persona->setResponsabilidad($responsabilidad);

            $usuario = new User();
            $usuario->setEmail($request->request->all()['persona']['usuario']);
            $encodedPassword = $encoder->hashPassword($usuario, $request->request->all()['persona']['contrasena']);
            $usuario->setPassword($encodedPassword);
            $usuario->setActivo(true);
            $usuario->setRole('ROLE_USER');
            $usuario->setPasswordChangeFirstTime(true);
            $em->persist($usuario);


            $persona->setUsuario($usuario);
            $personaRepository->add($persona, true);
            $em->persist($usuario);


            $plantilla = new Plantilla();
            $plantilla->setActivo(true);
            $plantilla->setPersona($persona);
            $plantilla->setEstructura($estructura);
            $plantilla->setResponsabilidad($responsabilidad);
            $em->persist($plantilla);

            if (isset($request->request->all()['persona']['organizacion']) && is_array($request->request->all()['persona']['organizacion'])) {
                foreach ($request->request->all()['persona']['organizacion'] as $value) {
                    $personaOrganizacion = new PersonaOrganizacion();
                    $personaOrganizacion->setPersona($persona);
                    $personaOrganizacion->setOrganizacion($organizacionRepository->find($value));
                    $em->persist($personaOrganizacion);
                }
            }

            $newConfiguracionTraza = new ConfiguracionTraza();
            $newConfiguracionTraza->setActivo(true);
            $newConfiguracionTraza->setPersona($persona);
            $em->persist($newConfiguracionTraza);

            $em->flush();

            $this->addFlash('success', 'El elemento ha sido creado satisfactoriamente.');
            $request->getSession()->remove('datos_fuc');

            if ('responsable_telefono_celular' == $origin) {
                $new = new TelefonoCelularResponsable();
                $new->setResponsable($persona);
                $new->setTelefonoCelular($em->getRepository(TelefonoCelular::class)->find($request->getSession()->get('idTelefonoCelular')));
                $em->persist($new);
                $em->flush();
                return $this->redirectToRoute('app_telefono_celular_responsable', ['id' => $request->getSession()->get('idTelefonoCelular')], Response::HTTP_SEE_OTHER);
            }
            if ('responsable_linea_celular' == $origin) {
                $new = new LineaCelularResponsable();
                $new->setResponsable($persona);
                $new->setLineaCelular($em->getRepository(LineaCelular::class)->find($request->getSession()->get('idLineaCelular')));
                $em->persist($new);
                $em->flush();
                return $this->redirectToRoute('app_linea_celular_responsable', ['id' => $request->getSession()->get('idLineaCelular')], Response::HTTP_SEE_OTHER);
            }
            if ('responsable_nauta_hogar' == $origin) {
                return $this->redirectToRoute('app_nauta_hogar_registrar_v2', ['id' => $persona->getId()], Response::HTTP_SEE_OTHER);
            }
            if ('ficha_salida' == $origin) {
                return $this->redirectToRoute('app_ficha_salida_registrar_v2', ['id' => $persona->getId()], Response::HTTP_SEE_OTHER);
            } else {
                return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
            }

        }


        $temp = explode('-', $datosFuc['nacimiento_fecha']);
        $datosFuc['nacimiento_fecha'] = $temp[2] . "/" . $temp[1] . "/" . $temp[0];

        return $this->render('modules/personal/persona/new.html.twig', [
            'form' => $form->createView(),
            'organizaciones' => $organizacionRepository->findBy(['activo' => true], ['tipoOrganizacion' => 'asc', 'nombre' => 'asc']),
            'tipoOrganizacion' => $tipoOrganizacionRepository->findBy([], ['nombre' => 'asc']),
            'provincia' => $persona->getProvincia()->getId(),
            'municipio' => $persona->getMunicipio()->getId(),
            'foto' => $persona->getFoto(),
            'fechaNacimiento' => $datosFuc['nacimiento_fecha'],
        ]);

    }


    /**
     * @param TipoOrganizacionRepository $tipoOrganizacionRepository
     * @param OrganizacionRepository $organizacionRepository
     * @param UserRepository $userRepository
     * @param PlantillaRepository $plantillaRepository
     * @param UserPasswordHasherInterface $encoder
     * @param EntityManagerInterface $em
     * @param Request $request
     * @param Persona $persona
     * @param PersonaRepository $personaRepository
     * @param MunicipioRepository $municipioRepository
     * @param EstructuraRepository $estructuraRepository
     * @param ResponsabilidadRepository $responsabilidadRepository
     * @return Response
     */
    #[Route('/{id}/modificar', name: 'app_persona_modificar', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON')"))]
    public function modificar(PersonaOrganizacionRepository $personaOrganizacionRepository, TipoOrganizacionRepository $tipoOrganizacionRepository,
                              OrganizacionRepository        $organizacionRepository, UserRepository $userRepository, PlantillaRepository $plantillaRepository,
                              UserPasswordHasherInterface  $encoder, EntityManagerInterface $em, Request $request, Persona $persona, PersonaRepository $personaRepository,
                              MunicipioRepository           $municipioRepository, EstructuraRepository $estructuraRepository, ResponsabilidadRepository $responsabilidadRepository, Utils $utils, SolicitudProgramaAcademicoRepository $solicitudProgramaAcademicoRepository)
    {
        $choices = [
            'provincia_choices' => $persona->getProvincia()->getId(),
            'estructura_choices' => $persona->getEstructura()->getId(),
            'categoria_estructura_choices' => $persona->getCategoriaEstructura()->getId(),
            'accion' => 'editar'
        ];

        $form = $this->createForm(PersonaType::class, $persona, $choices);
        $form->handleRequest($request);
        $organizacionesAsociadas = $personaOrganizacionRepository->findBy(['persona' => $persona->getId()]);

        if ($form->isSubmitted()) {
            try {
                $email = $persona->getUsuario()->getEmail();
                if ($email != $request->request->all()['persona']['usuario']) {
                    if ((empty($request->request->all()['persona']['contrasena'])) || empty($request->request->all()['persona']['contrasena2'])) {
                        $request->getSession()->set('usuario_modificado', $request->request->all()['persona']['usuario']);
                        $this->addFlash('error', 'Usted ha modificado el usuario, y requiere definir una nueva contraseña.');
                        return $this->redirectToRoute('app_persona_modificar', ['id' => $persona->getId()], Response::HTTP_SEE_OTHER);
                    }
                }

                if ($email != $request->request->all()['persona']['usuario'] && (!empty($request->request->all()['persona']['contrasena'])) && !empty($request->request->all()['persona']['contrasena2'])) {
                    $persona->getUsuario()->setEmail($request->request->all()['persona']['usuario']);
                    $encodedPassword = $encoder->hashPassword($persona->getUsuario(), $request->request->all()['persona']['contrasena']);
                    if ($request->request->all()['persona']['contrasena'] == $request->request->all()['persona']['contrasena2']) {
                        $persona->getUsuario()->setPassword($encodedPassword);
                    }
                    $em->persist($persona->getUsuario());

                    $usuario = $userRepository->findOneBy(['email' => $email]);
                    $usuario->setEmail($request->request->all()['persona']['usuario']);
                    if ($request->request->all()['persona']['contrasena'] == $request->request->all()['persona']['contrasena2']) {
                        $usuario->setPassword($encodedPassword);
                    }
                    $em->persist($usuario);
                    $em->flush();
                }

                if (!empty($request->request->all()['persona']['municipio'])) {
                    $persona->setMunicipio($municipioRepository->find($request->request->all()['persona']['municipio']));
                }

                $fechaNacimientoStr = trim($request->request->all()['persona']['fechaNacimiento'] ?? '');
                $fechaNacimiento = \DateTime::createFromFormat('d/m/Y', $fechaNacimientoStr);
                if ($fechaNacimiento !== false) {
                    $persona->setFechaNacimiento($fechaNacimiento);
                }

                $estructura = $estructuraRepository->find($request->request->all()['persona']['estructura']);
                $persona->setEstructura($estructura);

                $responsabilidad = null;
                if (!empty($request->request->all()['persona']['responsabilidad'])) {
                    $responsabilidad = $responsabilidadRepository->find($request->request->all()['persona']['responsabilidad']);
                }
                $persona->setResponsabilidad($responsabilidad);

                $personaRepository->edit($persona);

                if (!empty($request->request->all()['persona']['responsabilidad']) && $persona->getResponsabilidad()->getId() != $request->request->all()['persona']['responsabilidad'] || $persona->getEstructura()->getId()) {
                    $plantillas = $plantillaRepository->findBy(['persona' => $persona]);
                    foreach ($plantillas as $value) {
                        $value->setActivo(false);
                        $em->persist($value);
                    }
                    $plantilla = new Plantilla();
                    $plantilla->setActivo(true);
                    $plantilla->setPersona($persona);
                    $plantilla->setEstructura($estructura);
                    $plantilla->setResponsabilidad($responsabilidad);
                    $em->persist($plantilla);
                }

                if (isset($request->request->all()['persona']['organizacion']) && is_array($request->request->all()['persona']['organizacion'])) {
                    foreach ($organizacionesAsociadas as $value) {
                        $em->remove($value);
                    }
                    $em->flush();

                    foreach ($request->request->all()['persona']['organizacion'] as $value) {
                        $personaOrganizacion = new PersonaOrganizacion();
                        $personaOrganizacion->setPersona($persona);
                        $personaOrganizacion->setOrganizacion($organizacionRepository->find($value));
                        $em->persist($personaOrganizacion);
                    }
                }
                $em->flush();
                $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');

                return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
            } catch (\Exception $exception) {
                $this->addFlash('error', $exception->getMessage());
                return $this->redirectToRoute('app_persona_modificar', ['id' => $persona->getId()], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('modules/personal/persona/edit.html.twig', [
            'form' => $form->createView(),
            'persona' => $persona,
            'usuarioPersona' => $request->getSession()->has('usuario_modificado') ? $request->getSession()->get('usuario_modificado') : $persona->getUsuario()->getEmail(),
            'organizaciones' => $organizacionRepository->findBy(['activo' => true], ['tipoOrganizacion' => 'asc', 'nombre' => 'asc']),
            'tipoOrganizacion' => $tipoOrganizacionRepository->findBy([], ['nombre' => 'asc']),
            'organizacionesAsociadas' => $utils->procesarOrganizaciones($organizacionesAsociadas),
            'foto' => $persona->getFoto(),
        ]);
    }

    /**
     * @param Persona $persona
     * @param PersonaRepository $personaRepository
     * @return Response
     */
    #[Route('/{id}/eliminar', name: 'app_persona_eliminar', methods: ['GET'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON')"))]
    public function eliminar(Persona $persona, PersonaRepository $personaRepository, PlantillaRepository $plantillaRepository)
    {
        try {
            if ($personaRepository->find($persona) instanceof Persona) {
                $plantilla = $plantillaRepository->findBy(['persona' => $persona->getId()]);
                if (is_array($plantilla)) {
                    foreach ($plantilla as $value) {
                        $plantillaRepository->remove($value, true);
                    }
                }

                $personaRepository->remove($persona, true);
                $this->addFlash('success', 'El elemento ha sido eliminado satisfactoriamente.');

                return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            pr($exception->getMessage());
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param User $persona
     * @param CategoriaDocenteRepository $categoriaDocenteRepository
     * @return Response
     */
    #[Route('/{id}/detail', name: 'app_persona_detail', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON')"))]
    public function detail(Request $request, Persona $persona, PlantillaRepository $plantillaRepository)
    {
        $plantillas = $plantillaRepository->findBy(['persona' => $persona], ['activo' => 'desc']);
        return $this->render('modules/personal/persona/detail.html.twig', [
            'item' => $persona,
            'plantillas' => $plantillas
        ]);
    }

    /**
     * @param Request $request
     * @param PersonaRepository $personaRepository
     * @return Response
     */
    #[Route('/existe_ci', name: 'app_persona_existe_ci', methods: ['GET', 'POST'])]
    public function existeCI(Request $request, PersonaRepository $personaRepository)
    {
        try {
            $exist = $personaRepository->findBy(['carnetIdentidad' => $request->request->get('carnetIdentidad')]);
            return $this->json(isset($exist[0]));
        } catch (\Exception $exception) {
            return $this->json(true);
        }
    }

    /**
     * @param Request $request
     * @param PersonaRepository $personaRepository
     * @return Response
     */
    #[Route('/existe_serie_ci', name: 'app_persona_existe_serie_ci', methods: ['GET', 'POST'])]
    public function existeSerieCI(Request $request, PersonaRepository $personaRepository)
    {
        try {
            $exist = $personaRepository->findBy(['numeroSerieCarnetIdentidad' => $request->request->get('numeroSerieCarnetIdentidad')]);
            return $this->json(isset($exist[0]));
        } catch (\Exception $exception) {
            return $this->json(true);
        }
    }

    /**
     * @param Request $request
     * @param PersonaRepository $personaRepository
     * @return Response
     */
    #[Route('/existe_usuario', name: 'app_persona_existe_usuario', methods: ['GET', 'POST'])]
    public function existeUsuario(Request $request, UserRepository $userRepository)
    {
        try {
            $exist = $userRepository->findBy(['email' => $request->request->get('email')]);
            return $this->json(isset($exist[0]));
        } catch (\Exception $exception) {
            return $this->json(true);
        }
    }


    /**
     * @param PlantillaRepository $plantillaRepository
     * @param EntityManagerInterface $em
     * @param Request $request
     * @param Persona $persona
     * @return Response
     */
    #[Route('/{id}/modificar_estructura_responsabilidad', name: 'app_persona_modificar_estructura_responsabilidad', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON')"))]
    public function modificarEstructuraResponsabiliadd(CategoriaEstructuraRepository $categoriaEstructuraRepository, PlantillaRepository $plantillaRepository, EntityManagerInterface $em, Request $request, Persona $persona, EstructuraRepository $estructuraRepository, ResponsabilidadRepository $responsabilidadRepository)
    {
        $plantilla = new Plantilla();
        $form = $this->createForm(PlantillaType::class, $plantilla);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
//            if ($persona->getResponsabilidad()->getId() == $plantilla->getResponsabilidad()->getId() &&
//                $persona->getEstructura()->getId() == $plantilla->getEstructura()->getId()) {
//                $this->addFlash('error', 'La plantilla que intenta asignar ya existe.');
//                return $this->redirectToRoute('app_persona_modificar_estructura_responsabilidad', ['id' => $persona->getId()], Response::HTTP_SEE_OTHER);
//            }

            $plantillas = $plantillaRepository->findBy(['persona' => $persona]);
            foreach ($plantillas as $value) {
                $value->setActivo(false);
                $em->persist($value);
            }
            $plantilla->setPersona($persona);
            $plantillaRepository->add($plantilla, true);

            $categoriaEstructura = $categoriaEstructuraRepository->find($request->request->all()['plantilla']['categoriaEstructura']);
            $persona->setCategoriaEstructura($categoriaEstructura);
            $persona->setEstructura($plantilla->getEstructura());
            $persona->setResponsabilidad($plantilla->getResponsabilidad());
            $em->persist($persona);
            $em->flush();

            $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');
            return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('modules/personal/persona/edit_estructura_responsabilidad.html.twig', [
            'form' => $form->createView(),
            'persona' => $persona
        ]);
    }

    /**
     * @param Request $request
     * @param Persona $persona
     * @param PersonaRepository $personaRepository
     * @param Responsable $responsableRepository
     * @return Response
     */
    #[Route('/{id}/definir_responsable', name: 'app_persona_definir_responsable', methods: ['GET'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON')"))]
    public function definirResponsable(Request $request, Persona $persona, PersonaRepository $personaRepository, ResponsableRepository $responsableRepository)
    {
        try {
            if ($personaRepository->find($persona) instanceof Persona) {

                $responsable = new Responsable();
                $responsable->setPersona($persona);
                $responsable->setActivo(true);
                $responsableRepository->add($responsable, true);
                $this->addFlash('success', 'La pesona ha sido definida como responsable satisfactoriamente.');
                return $this->redirectToRoute('app_responsable_index', [], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_persona_index', [], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param PersonaRepository $personaRepository
     * @return Response
     */
    #[Route('/validar_usuario', name: 'app_persona_validar_usuario', methods: ['GET', 'POST'])]
    public function validarUsuario(Request $request, PersonaRepository $personaRepository)
    {
        try {
            $valido = false;
            if (strpos($request->request->get('usuario'), '@mes.gob.cu') !== false) {
                $valido = true;
            }

            return $this->json($valido);
        } catch (\Exception $exception) {
            return $this->json(false);
        }
    }


    /**
     * @param HandlerFop $handFop
     * @param PersonaRepository $personaRepository
     * @param Utils $utils
     * @return Response
     */
    #[Route('/exportar_pdf', name: 'app_persona_exportar_pdf', methods: ['GET', 'POST'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON')"))]
    public function exportarPdf(HandlerFop $handFop, PersonaRepository $personaRepository, Utils $utils)
    {
        $estructurasNegocio = $utils->procesarRolesUsuarioAutenticado($this->getUser()->getId());
        $export = $personaRepository->getExportarListado($estructurasNegocio);
        $export = DoctrineHelper::toArray($export);
        return $handFop->exportToPdf(new ExportListPersonaToPdf($export));
    }


    /**
     * @param Request $request
     * @return Response
     */
    #[Route('/validar_fuc', name: 'app_persona_validar_fuc', methods: ['GET', 'POST'])]
    public function validarFUC(Request $request, Utils $utils, PersonaRepository $personaRepository)
    {
        try {
            $ci = trim((string) $request->request->get('ci'));

            if (!preg_match('/^\d{11}$/', $ci)) {
                return $this->json([
                    'msg' => 'El número de identidad debe contener exactamente 11 dígitos.',
                    'status' => false,
                    'reason' => 'invalid_ci',
                ]);
            }

            $exist = $personaRepository->findOneBy(['carnetIdentidad' => $ci]);
            if ($exist !== null) {
                return $this->json([
                    'msg' => 'La persona ya está registrada en SGU. Regrese a la búsqueda y selecciónela.',
                    'status' => false,
                    'reason' => 'already_exists',
                ]);
            }

            $result = $utils->consultarPersonaFuc($ci);
            if ($result['status'] === 'ok') {
                $request->getSession()->set('datos_fuc', $result['data']);
                return $this->json(['msg' => null, 'status' => true, 'reason' => 'ok']);
            }

            if ($result['status'] === 'not_found') {
                return $this->json([
                    'msg' => 'La persona no está registrada en la FUC. Verifique el número de identidad o solicite su incorporación a la fuente oficial.',
                    'status' => false,
                    'reason' => 'not_found',
                ]);
            }

            return $this->json([
                'msg' => 'La FUC no está disponible en este momento. Intente nuevamente o contacte al administrador si el problema continúa.',
                'status' => false,
                'reason' => $result['status'],
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        } catch (\Exception $exception) {
            return $this->json([
                'msg' => 'No fue posible completar la consulta a la FUC.',
                'status' => false,
                'reason' => 'unexpected_error',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

}
