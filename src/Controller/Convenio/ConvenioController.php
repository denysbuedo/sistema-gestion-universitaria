<?php

namespace App\Controller\Convenio;

use App\Entity\Convenio\Convenio;
use App\Entity\Convenio\ConvenioAccion;
use App\Entity\Estructura\Estructura;
use App\Entity\Institucion\Institucion;
use App\Entity\Personal\Persona;
use App\Form\Convenio\ConvenioAccionesType;
use App\Form\Convenio\ConvenioType;
use App\Repository\Convenio\ConvenioRepository;
use App\Repository\Convenio\ConvenioAccionRepository;
use App\Repository\Personal\PersonaRepository;
use App\Services\Utils;
use App\Services\UploadedDocumentStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_CONVENIO')"))]
#[Route('/convenio/convenio')]
class ConvenioController extends AbstractController
{

    /**
     * @param ConvenioRepository $convenioRepository
     * @return Response
     */
    #[Route('/', name: 'app_convenio_index', methods: ['GET'])]
    public function index(Request $request, Utils $utils, EntityManagerInterface $entityManager, ConvenioRepository $convenioRepository)
    {
        // 1. Validar usuario autenticado
        $user = $this->getUser();
        if (!$user) {
            throw $this->createAccessDeniedException('Usuario no autenticado.');
        }

        $isAdmin =   in_array('ROLE_ADMIN', $this->getUser()->getRoles());

        $registros = [];
        $idEntidad = -1;
        if (!$isAdmin) {
            $datosEstructuraUsuarioAutenticado = $utils->obtenerDatosEstructuraUsuarioAutenticado($user->getId());
            $idEntidad = $datosEstructuraUsuarioAutenticado['id_entidad'] ?? null;
            $registros = $idEntidad ? $convenioRepository->getByIdEntidad($idEntidad) : [];
        } else {
            $registros = $convenioRepository->findWithParticipants();
        }


        $paises = [];
        $instituciones = [];
        foreach ($registros as $registro) {
            foreach ($registro->getPaisesParticipantes() as $pais) {
                $paises[$pais->getId()] = $pais->getNombre();
            }
            foreach ($registro->getInstitucionesCubanas() as $institucion) {
                $instituciones[$institucion->getId()] = trim(($institucion->getSiglas() ? $institucion->getSiglas() . ' — ' : '') . $institucion->getNombre());
            }
        }
        asort($paises, SORT_NATURAL | SORT_FLAG_CASE);
        asort($instituciones, SORT_NATURAL | SORT_FLAG_CASE);
        $paisId = $request->query->getInt('pais');
        $institucionId = $request->query->getInt('institucion');
        $registros = array_values(array_filter($registros, static function (Convenio $registro) use ($paisId, $institucionId): bool {
            return (!$paisId || in_array($paisId, array_map(static fn ($pais) => $pais->getId(), $registro->getPaisesParticipantes()), true))
                && (!$institucionId || $registro->getInstitucionesCubanas()->exists(static fn ($key, $institucion) => $institucion->getId() === $institucionId));
        }));

        return $this->render('modules/convenio/convenio/index.html.twig', [
            'registros' => $registros,
            'paises' => $paises,
            'instituciones' => $instituciones,
            'paisId' => $paisId,
            'institucionId' => $institucionId,
            'entidad' => $entityManager->getRepository(Estructura::class)->find($idEntidad),
            'isAdmin' => $isAdmin
        ]);
    }

    /**
     * @param Request $request
     * @param ConvenioRepository $convenioRepository
     * @return Response
     */
    #[Route('/registrar', name: 'app_convenio_registrar', methods: ['GET', 'POST'])]
    public function registrar(Request $request, ConvenioRepository $convenioRepository, PersonaRepository $personaRepository, UploadedDocumentStorage $storage)
    {
        try {
            $entidad = new Convenio();
            $form = $this->createForm(ConvenioType::class, $entidad, ['action' => 'registrar']);
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {

                $entidad->setFechaSuscribe(\DateTime::createFromFormat('d/m/Y', $request->request->all()['convenio']['fechaSuscribe']));
                $entidad->setFechaCaducidad(\DateTime::createFromFormat('d/m/Y', $request->request->all()['convenio']['fechaCaducidad']));
                $entidad->setCreadoPor($personaRepository->findOneBy(['usuario' => $this->getUser()]));
                $entidad->setCreadoPorCuenta($this->getUser()->getUserIdentifier());

                if (($file = $form['documento']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $stored = $storage->store($file, 'uploads/convenio/intrumento_juridico/documento');
                    $entidad->setDocumento(basename($stored['path']));
                    $entidad->setDocumentoNombreOriginal(mb_substr($stored['originalName'], 0, 255));
                }

                $convenioRepository->add($entidad, true);
                $this->addFlash('success', 'El elemento ha sido creado satisfactoriamente.');
                if ($request->isXmlHttpRequest()) {
                    return $this->json(['redirect' => $this->generateUrl('app_convenio_index')]);
                }
                return $this->redirectToRoute('app_convenio_index', [], Response::HTTP_SEE_OTHER);
            }

            return $this->render('modules/convenio/convenio/new.html.twig', [
                'form' => $form->createView(),
            ]);
        } catch (\Exception $exception) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['error' => 'No se pudo guardar el instrumento. Revise los datos e inténtelo nuevamente.'], 422);
            }
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_convenio_registrar', [], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param Convenio $convenio
     * @param ConvenioRepository $convenioRepository
     * @return Response
     */
    #[Route('/{id}/modificar', name: 'app_convenio_modificar', methods: ['GET', 'POST'])]
    public function modificar(Request $request, Convenio $convenio, ConvenioRepository $convenioRepository, PersonaRepository $personaRepository, UploadedDocumentStorage $storage)
    {
        try {
            $form = $this->createForm(ConvenioType::class, $convenio, ['action' => 'modificar']);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $temp = explode('/', $request->request->all()['convenio']['fechaSuscribe']);
                $convenio->setFechaSuscribe(new \DateTime($temp[2] . '/' . $temp[1] . '/' . $temp[0]));

                $temp = explode('/', $request->request->all()['convenio']['fechaCaducidad']);
                $convenio->setFechaCaducidad(new \DateTime($temp[2] . '/' . $temp[1] . '/' . $temp[0]));
                $convenio->setModificadoPor($personaRepository->findOneBy(['usuario' => $this->getUser()]));


                if (($file = $form['documento']->getData()) instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
                    $convenio->setDocumento($storage->replace($file, 'uploads/convenio/intrumento_juridico/documento', $convenio->getDocumento()));
                    $convenio->setDocumentoNombreOriginal(mb_substr(basename($file->getClientOriginalName()), 0, 255));
                }


                $convenioRepository->edit($convenio);

                $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');
                if ($request->isXmlHttpRequest()) {
                    return $this->json(['redirect' => $this->generateUrl('app_convenio_index')]);
                }
                return $this->redirectToRoute('app_convenio_index', [], Response::HTTP_SEE_OTHER);
            }

            return $this->render('modules/convenio/convenio/edit.html.twig', [
                'form' => $form->createView(),
                'convenio' => $convenio
            ]);
        } catch (\Exception $exception) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['error' => 'No se pudo guardar el instrumento. Revise los datos e inténtelo nuevamente.'], 422);
            }
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_convenio_index', ['id' => $convenio->getId()], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Convenio $convenio
     * @param ConvenioAccionRepository $convenioAccionRepository
     * @return Response
     */
    #[Route('/{id}/detail', name: 'app_convenio_detail', methods: ['GET', 'POST'])]
    public function detail(Convenio $convenio, ConvenioAccionRepository $convenioAccionRepository)
    {
        return $this->render('modules/convenio/convenio/detail.html.twig', [
            'item' => $convenio,
            'acciones' => $convenioAccionRepository->findBy(['convenio' => $convenio->getId()])
        ]);
    }

    /**
     * @param Request $request
     * @param Convenio $convenio
     * @param ConvenioRepository $convenioRepository
     * @return Response
     */
    #[Route('/{id}/eliminar', name: 'app_convenio_eliminar', methods: ['GET'])]
    public function eliminar(Request $request, Convenio $convenio, ConvenioRepository $convenioRepository)
    {
        try {
            if ($convenioRepository->find($convenio) instanceof Convenio) {
                $convenioRepository->remove($convenio, true);
                $this->addFlash('success', 'El elemento ha sido eliminado satisfactoriamente.');
                return $this->redirectToRoute('app_convenio_index', [], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_convenio_index', [], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_convenio_index', [], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param Convenio $convenio
     * @param ConvenioAccionRepository $convenioAccionRepository
     * @return Response
     */
    #[Route('/{id}/acciones', name: 'app_convenio_acciones', methods: ['GET', 'POST'])]
    public function acciones(Request $request, Convenio $convenio, ConvenioAccionRepository $convenioAccionRepository)
    {
        try {
            $new = new ConvenioAccion();
            $new->setConvenio($convenio);
            $form = $this->createForm(ConvenioAccionesType::class, $new, [
                'action' => $this->generateUrl('app_convenio_acciones', ['id' => $convenio->getId()]),
                'convenio' => $convenio,
            ]);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $new->setConvenio($convenio);
                $convenioAccionRepository->add($new, true);

                $this->addFlash('success', 'La acción ha sido registrada satisfactoriamente.');
                return $this->redirectToRoute('app_convenio_acciones', ['id' => $convenio->getId()], Response::HTTP_SEE_OTHER);
            }

            return $this->render('modules/convenio/convenio/acciones.html.twig', [
                'form' => $form->createView(),
                'convenio' => $convenio,
                'acciones' => $convenioAccionRepository->findBy(['convenio' => $convenio->getId()])
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_convenio_acciones', ['id' => $convenio->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param ConvenioAccion $convenioAccion
     * @param ConvenioAccionRepository $convenioAccionRepository
     * @return Response
     */
    #[Route('/{id}/modificar_accion', name: 'app_convenio_modificar_accion', methods: ['GET', 'POST'])]
    public function modificarAccion(Request $request, ConvenioAccion $convenioAccion, ConvenioAccionRepository $repository): Response
    {
        $convenio = $convenioAccion->getConvenio();
        if (!$convenio) { throw $this->createNotFoundException(); }
        $form = $this->createForm(ConvenioAccionesType::class, $convenioAccion, [
            'action' => $this->generateUrl('app_convenio_modificar_accion', ['id' => $convenioAccion->getId()]),
            'convenio' => $convenio,
        ]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $repository->edit($convenioAccion);
            $this->addFlash('success', 'La acción ha sido actualizada satisfactoriamente.');
            return $this->redirectToRoute('app_convenio_acciones', ['id' => $convenio->getId()], Response::HTTP_SEE_OTHER);
        }
        return $this->render('modules/convenio/convenio/acciones.html.twig', [
            'form' => $form->createView(), 'convenio' => $convenio, 'accionEnEdicion' => $convenioAccion,
            'acciones' => $repository->findBy(['convenio' => $convenio->getId()]),
        ]);
    }

    #[Route('/{id}/eliminar_accion', name: 'app_convenio_eliminar_accion', methods: ['GET'])]
    public function eliminarAccion(Request $request, ConvenioAccion $convenioAccion, ConvenioAccionRepository $convenioAccionRepository)
    {
        $id = $convenioAccion->getConvenio()->getId();
        try {
            if ($convenioAccionRepository->find($convenioAccion) instanceof ConvenioAccion) {
                $convenioAccionRepository->remove($convenioAccion, true);
                $this->addFlash('success', 'El elemento ha sido eliminado satisfactoriamente.');
                return $this->redirectToRoute('app_convenio_acciones', ['id' => $id], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_convenio_acciones', ['id' => $id], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_convenio_acciones', ['id' => $id], Response::HTTP_SEE_OTHER);
        }

    }

}
