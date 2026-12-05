<?php

namespace App\Controller\Evaluacion;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Repository\Evaluacion\SolicitudRepository;
use App\Repository\Personal\PersonaRepository;
use App\Services\PersonaInstitutionResolver;
use App\Services\EvaluacionAccreditationDashboard;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_HOME_EVALUACION')"))]
#[Route('/evaluacion/portada')]
class PortadaController extends AbstractController
{

    /**
     * @return Response
     */
    #[Route('', name: 'app_evaluacion_portada', methods: ['GET'])]
    public function index(SolicitudRepository $solicitudes, PersonaRepository $personas, PersonaInstitutionResolver $resolver, EvaluacionAccreditationDashboard $accreditations)
    {
        $nacional = $this->isGranted('ROLE_ADMIN');
        foreach ($this->getUser()->getUserRoles() as $rol) {
            if ($rol->getActivo() && $rol->getRoleKey() === 'ROL_EVALUACION') { $nacional = true; }
        }
        $persona = $personas->findOneBy(['usuario' => $this->getUser()]);
        $entidad = $persona ? $resolver->resolve($persona) : null;
        $entityId = $nacional ? null : ($entidad?->getId() ?? 0);
        return $this->render('modules/evaluacion/portada/index.html.twig', [
            'summary' => $solicitudes->getDashboardSummary($entityId),
            'accreditations' => $accreditations->getSummary($entityId),
            'alcance' => $nacional ? 'Vista nacional' : ($entidad?->getNombre() ?? 'Sin entidad asociada'),
        ]);

    }


}
