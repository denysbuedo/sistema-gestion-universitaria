<?php

namespace App\Controller\Informatizacion;

use App\Entity\Informatizacion\LineaCelular;
use App\Entity\Informatizacion\LineaCelularRecargas;
use App\Entity\Informatizacion\LineaCelularResponsable;
use App\Entity\Personal\Persona;
use App\Entity\Pregrado\ComisionNacional;
use App\Entity\Pregrado\MiembrosComisionNacional;
use App\Form\Informatizacion\LineaCelularRecargarType;
use App\Form\Informatizacion\LineaCelularType;
use App\Form\Pregrado\ComisionNacionalType;
use App\Repository\Informatizacion\LineaCelularRecargasRepository;
use App\Repository\Informatizacion\LineaCelularRepository;
use App\Repository\Informatizacion\LineaCelularResponsableRepository;
use App\Repository\Personal\PersonaRepository;
use App\Services\Informatizacion\InformatizacionScope;
use App\Repository\Postgrado\MiembrosComisionRepository;
use App\Repository\Postgrado\RolComisionRepository;
use App\Repository\Pregrado\ComisionNacionalRepository;
use App\Repository\Pregrado\MiembrosComisionNacionalRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_LINEA_CELULAR')"))]
#[Route('/informatizacion/linea_celular')]
class LineaCelularController extends AbstractController
{

    /**
     * @param LineaCelularRepository $LineaCelularRepository
     * @return Response
     */
    #[Route('/', name: 'app_linea_celular_index', methods: ['GET'])]
    public function index(LineaCelularRepository $LineaCelularRepository, InformatizacionScope $scope)
    {
        $institution = $scope->institution($this->getUser());
        return $this->render('modules/informatizacion/lineaCelular/index.html.twig', [
            'registros' => $LineaCelularRepository->findBy($scope->criteria($this->getUser()), ['id' => 'desc']),
            'alcance' => $institution?->getNombre() ?? 'Todas las universidades',
            'es_admin_informatizacion' => $institution === null,
        ]);
    }

    /**
     * @param Request $request
     * @param LineaCelularRepository $lineaCelularRepository
     * @return Response
     */
    #[Route('/registrar', name: 'app_linea_celular_registrar', methods: ['GET', 'POST'])]
    public function registrar(Request $request, PersonaRepository $personaRepository, LineaCelularRepository $lineaCelularRepository, InformatizacionScope $scope)
    {
        try {
            $entidad = new LineaCelular();
            $institution = $scope->institution($this->getUser());
            if ($institution !== null) {
                $entidad->setEstructura($institution);
            }
            $form = $this->createForm(LineaCelularType::class, $entidad, ['action' => 'registrar', 'institution_id' => $institution?->getId()]);
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $lineaCelularRepository->add($entidad, true);
                $this->addFlash('success', 'El elemento ha sido creado satisfactoriamente.');
                return $this->redirectToRoute('app_linea_celular_index', [], Response::HTTP_SEE_OTHER);
            }

            return $this->render('modules/informatizacion/lineaCelular/new.html.twig', [
                'form' => $form->createView(),
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_linea_celular_registrar', [], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param LineaCelular $lineaCelular
     * @param LineaCelularRepository $lineaCelularRepository
     * @return Response
     */
    #[Route('/{id}/modificar', name: 'app_linea_celular_modificar', methods: ['GET', 'POST'])]
    public function modificar(Request $request, PersonaRepository $personaRepository, LineaCelular $lineaCelular, LineaCelularRepository $lineaCelularRepository, InformatizacionScope $scope)
    {
        $scope->assertCanManage($this->getUser(), $lineaCelular);
        try {
            $institution = $scope->institution($this->getUser());
            $form = $this->createForm(LineaCelularType::class, $lineaCelular, ['action' => 'modificar', 'institution_id' => $institution?->getId()]);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $lineaCelularRepository->edit($lineaCelular);
                $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');
                return $this->redirectToRoute('app_linea_celular_index', [], Response::HTTP_SEE_OTHER);
            }

            return $this->render('modules/informatizacion/lineaCelular/edit.html.twig', [
                'form' => $form->createView(),
                'lineaCelular' => $lineaCelular
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_linea_celular_modificar', ['id' => $lineaCelular->getId()], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param lineaCelular $lineaCelular
     * @return Response
     */
    #[Route('/{id}/detail', name: 'app_linea_celular_detail', methods: ['GET', 'POST'])]
    public function detail(LineaCelular $lineaCelular, LineaCelularRecargasRepository $lineaCelularRecargasRepository, LineaCelularResponsableRepository $lineaCelularResponsableRepository, InformatizacionScope $scope)
    {
        $scope->assertCanManage($this->getUser(), $lineaCelular);
        $asignadas = [];
        $temp = $lineaCelularResponsableRepository->findBy(['lineaCelular' => $lineaCelular->getId()], ['id' => 'desc']);
        foreach ($temp as $value) {
            $asignadas[] = $value->getResponsable();
        }

        $recargas = $lineaCelularRecargasRepository->findBy(['lineaCelular' => $lineaCelular->getId()], ['id' => 'desc']);
        return $this->render('modules/informatizacion/lineaCelular/detail.html.twig', [
            'item' => $lineaCelular,
            'recargas' => $recargas,
            'asignadas' => $asignadas
        ]);
    }

    /**
     * @param LineaCelular $lineaCelular
     * @param LineaCelularRepository $lineaCelularRepository
     * @return Response
     */
    #[Route('/{id}/eliminar', name: 'app_linea_celular_eliminar', methods: ['GET'])]
    public function eliminar(LineaCelular $lineaCelular, LineaCelularRepository $lineaCelularRepository, InformatizacionScope $scope)
    {
        $scope->assertCanManage($this->getUser(), $lineaCelular);
        try {
            if ($lineaCelularRepository->find($lineaCelular) instanceof LineaCelular) {
                $lineaCelularRepository->remove($lineaCelular, true);
                $this->addFlash('success', 'El elemento ha sido eliminado satisfactoriamente.');
                return $this->redirectToRoute('app_linea_celular_index', [], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_linea_celular_index', [], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_linea_celular_index', [], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param LineaCelular $lineaCelular
     * @param LineaCelularRepository $lineaCelularRepository
     * @return Response
     */
    #[Route('/{id}/recargar', name: 'app_linea_celular_recargar', methods: ['GET', 'POST'])]
    public function recargar(Request $request, LineaCelular $lineaCelular, LineaCelularRepository $lineaCelularRepository, LineaCelularRecargasRepository $lineaCelularRecargasRepository, InformatizacionScope $scope)
    {
        $scope->assertCanManage($this->getUser(), $lineaCelular);
        try {
            $recarga = new LineaCelularRecargas();
            $form = $this->createForm(LineaCelularRecargarType::class, $recarga, ['action' => 'modificar']);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $recarga->setLineaCelular($lineaCelular);
                $lineaCelularRecargasRepository->edit($recarga);


                if (!empty($recarga->getPlanDatos())) {
                    $lineaCelular->setPlanDatos($recarga->getPlanDatos());
                }
                if (!empty($recarga->getPlanSms())) {
                    $lineaCelular->setPlanSms($recarga->getPlanSms());
                }
                if (!empty($recarga->getPlanVoz())) {
                    $lineaCelular->setPlanVoz($recarga->getPlanVoz());
                }
                $lineaCelularRepository->edit($lineaCelular, true);
                $this->addFlash('success', 'El elemento ha sido actualizado satisfactoriamente.');
                return $this->redirectToRoute('app_linea_celular_recargar', ['id' => $lineaCelular->getId()], Response::HTTP_SEE_OTHER);
            }
            $recargas = $lineaCelularRecargasRepository->findBy(['lineaCelular' => $lineaCelular->getId()], ['id' => 'desc']);
            return $this->render('modules/informatizacion/lineaCelular/recargar.html.twig', [
                'form' => $form->createView(),
                'lineaCelular' => $lineaCelular,
                'recargas' => $recargas
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_linea_celular_index', ['id' => $lineaCelular->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    /**
     * @param Request $request
     * @param LineaCelular $lineaCelular
     * @param LineaCelularRepository $lineaCelularRepository
     * @return Response
     */
    #[Route('/{id}/responsable', name: 'app_linea_celular_responsable', methods: ['GET', 'POST'])]
    public function responsable(Request $request, LineaCelular $lineaCelular, LineaCelularResponsableRepository $lineaCelularResopnsableRepository, PersonaRepository $personaRepository, LineaCelularRepository $lineaCelularRepository, LineaCelularRecargasRepository $lineaCelularRecargasRepository, InformatizacionScope $scope)
    {
        $scope->assertCanManage($this->getUser(), $lineaCelular);
        try {
            $arrayIdAsignados = [];
            $asignadas = [];
            $temp = $lineaCelularResopnsableRepository->findBy(['lineaCelular' => $lineaCelular->getId()], ['id' => 'desc']);
            foreach ($temp as $value) {
                $arrayIdAsignados[] = $value->getResponsable()->getId();
                $asignadas[] = $value->getResponsable();
            }
            $request->getSession()->set('idLineaCelular', $lineaCelular->getId());
            $institution = $scope->institution($this->getUser());
            $personas = $personaRepository->getPersonasNoAsignadasDadoArrayIdPersonas($arrayIdAsignados, $institution?->getId());
            return $this->render('modules/informatizacion/lineaCelular/responsable.html.twig', [
                'lineaCelular' => $lineaCelular,
                'personas' => $personas,
                'asignadas' => $asignadas,
            ]);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_linea_celular_index', ['id' => $lineaCelular->getId()], Response::HTTP_SEE_OTHER);
        }
    }


    /**
     * @param Request $request
     * @param PersonaRepository $personaRepository
     * @param EntityManagerInterface $em
     * @return Response
     */
    #[Route('/asociar_responsable', name: 'app_linea_celular_asociar_responsable', methods: ['GET', 'POST'])]
    public function asociarResponsable(Request $request, PersonaRepository $personaRepository, LineaCelularRepository $lineaCelularRepository, EntityManagerInterface $em, InformatizacionScope $scope)
    {
        $linea = $lineaCelularRepository->find($request->getSession()->get('idLineaCelular'));
        if (!$linea instanceof LineaCelular) {
            throw $this->createNotFoundException();
        }
        $scope->assertCanManage($this->getUser(), $linea);
        try {
            $arrayIds = $request->request->all('arrayId');
            if (is_array($arrayIds)) {
                foreach ($arrayIds as $value) {
                    $person = $personaRepository->find($value['id_persona']);
                    if (!$person instanceof Persona) {
                        throw $this->createNotFoundException();
                    }
                    $scope->assertCanAssignPerson($this->getUser(), $person);
                    $responsable = new LineaCelularResponsable();
                    $responsable->setResponsable($person);
                    $responsable->setLineaCelular($linea);
                    $em->persist($responsable);
                }
                $em->flush();
            }
            return $this->json('OK');
        } catch (\Exception $exception) {
            return $this->json(['msg' => 'No fue posible asociar las personas seleccionadas.'], Response::HTTP_BAD_REQUEST);
        }
    }

    /**
     * @param Request $request
     * @param Persona $persona
     * @param PersonaRepository $personaRepository
     * @param LineaCelularResponsableRepository $lineaCelularResponsableRepository
     * @return Response
     */
    #[Route('/{id}/eliminar_responsable', name: 'app_linea_celular_eliminar_responsable', methods: ['GET'])]
    public function eliminarResponsable(Request $request, Persona $persona, PersonaRepository $personaRepository, LineaCelularResponsableRepository $lineaCelularResponsableRepository, LineaCelularRepository $lineaCelularRepository, InformatizacionScope $scope)
    {
        $lineaCelular = $request->getSession()->get('idLineaCelular');
        $linea = $lineaCelularRepository->find($lineaCelular);
        if (!$linea instanceof LineaCelular) {
            throw $this->createNotFoundException();
        }
        $scope->assertCanManage($this->getUser(), $linea);
        try {
            if ($personaRepository->find($persona->getId()) instanceof Persona) {
                $miembro = $lineaCelularResponsableRepository->findOneBy(['responsable' => $persona->getId(), 'lineaCelular' => $lineaCelular]);
                $lineaCelularResponsableRepository->remove($miembro, true);
                $this->addFlash('success', 'El elemento ha sido eliminado satisfactoriamente.');
                return $this->redirectToRoute('app_linea_celular_responsable', ['id' => $lineaCelular], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('error', 'Error en la entrada de datos');
            return $this->redirectToRoute('app_linea_celular_responsable', ['id' => $lineaCelular], Response::HTTP_SEE_OTHER);
        } catch (\Exception $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_linea_celular_responsable', ['id' => $lineaCelular], Response::HTTP_SEE_OTHER);
        }
    }
}
