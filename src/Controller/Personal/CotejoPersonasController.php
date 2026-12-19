<?php
declare(strict_types=1);
namespace App\Controller\Personal;

use App\Integration\Incorporation\IncorporationService;
use App\Integration\Incorporation\IncorporationVerification;
use App\Repository\Personal\PersonaRepository;
use App\Services\PersonaInstitutionResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_COTEJAR_IDENTIDAD')]
final class CotejoPersonasController extends AbstractController
{
    #[Route('/personal/cotejo-personas', name: 'app_cotejo_personas', methods: ['GET'])]
    public function index(PersonaRepository $people, PersonaInstitutionResolver $resolver, IncorporationService $incorporation, IncorporationVerification $verification): Response
    {
        $operator=$people->findOneBy(['usuario'=>$this->getUser()->getId()]);
        $entity=$operator && $operator->getActivo() ? $resolver->resolve($operator) : null;
        if ($entity && !$entity->getActivo()) $entity=null;
        $enabled=$incorporation->isEnabled();
        $response=$this->render('modules/personal/persona/cotejo.html.twig',[
            'entidad'=>$entity,
            'incorporation_enabled'=>$enabled,
            'verification_available'=>$enabled && $entity && $verification->availableForPerson((int)$this->getUser()->getId(),(int)$operator->getId()),
            'personas'=>$enabled && $entity ? $people->findActivasParaCotejo($entity) : [],
        ]);
        $response->headers->set('Cache-Control','no-store, private');
        return $response;
    }
}
