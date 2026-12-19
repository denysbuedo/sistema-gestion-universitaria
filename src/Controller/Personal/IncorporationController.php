<?php
declare(strict_types=1);
namespace App\Controller\Personal;

use App\Entity\Personal\Persona;
use App\Form\Personal\IncorporationType;
use App\Integration\Incorporation\IncorporationException;
use App\Integration\Incorporation\IncorporationService;
use App\Integration\Incorporation\IncorporationVerification;
use App\Repository\Personal\PersonaRepository;
use App\Services\PersonaInstitutionResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_PERSON') or is_granted('ROLE_COTEJAR_IDENTIDAD')"))]
#[Route('/personal/persona/{id}/incorporacion', requirements: ['id' => '\\d+'])]
final class IncorporationController extends AbstractController
{
    public function __construct(private readonly IncorporationService $service, private readonly PersonaRepository $people, private readonly PersonaInstitutionResolver $institutions, private readonly IncorporationVerification $verification) {}

    #[Route('', name: 'app_persona_incorporacion', methods: ['GET', 'POST'])]
    public function index(int $id, Request $request): Response
    {
        $person = $this->authorizedPerson($id);
        $record = $this->service->find($id);
        $form = null;
        if ($record === null) {
            $form = $this->createForm(IncorporationType::class);
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                try {
                    $accountEvidence = null;
                    if ($form->get('requiresAccount')->getData()) {
                        $accountEvidence = [
                            'given_name' => trim((string) $form->get('givenName')->getData()),
                            'family_name' => trim((string) $form->get('familyName')->getData()),
                            'email' => trim((string) $form->get('activationEmail')->getData()),
                            'organization_ref' => trim((string) $form->get('organizationRef')->getData()) ?: null,
                            'verified_attributes' => [],
                        ];
                    }
                    $this->service->incorporate($person, (int) $this->getUser()->getId(), (bool) $form->get('requiresAccount')->getData(), $accountEvidence);
                    $this->addFlash('success', 'Solicitud institucional registrada. Puede consultar su estado desde esta página.');
                } catch (IncorporationException $exception) {
                    $this->addFlash('error', $exception->getMessage());
                }
                return $this->redirectToRoute('app_persona_incorporacion', ['id' => $id], Response::HTTP_SEE_OTHER);
            }
        } elseif ($request->isMethod('POST')) {
            // A repeated form submission cannot change its frozen intent.
            return $this->redirectToRoute('app_persona_incorporacion', ['id' => $id], Response::HTTP_SEE_OTHER);
        }
        $response = $this->render('modules/personal/persona/incorporacion.html.twig', [
            'persona' => $person, 'incorporacion' => $record, 'form' => $form?->createView(),
            'verification_available' => $this->verification->availableForPerson((int)$this->getUser()->getId(),$id),
            'verification' => $this->verification->availableForPerson((int)$this->getUser()->getId(),$id) ? $this->verification->latest($id) : null,
            'document_types' => $this->verification->documentTypes(),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }

    #[Route('/verificar', name: 'app_persona_incorporacion_verificar', methods: ['POST'])]
    public function verify(int $id, Request $request): Response
    {
        $person=$this->authorizedPerson($id);
        if (!$this->isCsrfTokenValid('incorporacion_verificar_'.$id,(string)$request->request->get('_token'))) throw $this->createAccessDeniedException();
        if ($request->request->get('identity_confirmed') !== '1' || $request->request->get('contact_authorized') !== '1') {
            $this->addFlash('error','Confirme el cotejo documental y la autorización del titular.');
        } else {
            $given=trim(implode(' ',array_filter([$person->getPrimerNombre(),$person->getSegundoNombre()])));
            $family=trim(implode(' ',array_filter([$person->getPrimerApellido(),$person->getSegundoApellido()])));
            try {
                $this->verification->begin($id,(int)$this->getUser()->getId(),$given,$family,(string)$request->request->get('email'),(string)$request->request->get('source_ref'),(string)$request->request->get('source_type'));
                $this->addFlash('success','Se registró el cotejo documental. Puede preparar la solicitud institucional.');
            } catch (IncorporationException $e) { $this->addFlash('error',$e->getMessage()); }
        }
        return $this->redirectToRoute('app_persona_incorporacion',['id'=>$id],Response::HTTP_SEE_OTHER);
    }

    #[Route('/{operation}', name: 'app_persona_incorporacion_operacion', requirements: ['operation' => 'estado|reintentar|desafio'], methods: ['POST'])]
    public function operation(int $id, string $operation, Request $request): Response
    {
        $this->authorizedPerson($id);
        if (!$this->isCsrfTokenValid('incorporacion_'.$id.'_'.$operation, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Solicitud no válida.');
        }
        try {
            $actorId = (int) $this->getUser()->getId();
            if ($operation === 'estado') $this->service->refresh($id, $actorId);
            elseif ($operation === 'desafio') $this->service->requestContactChallenge($id, $actorId);
            else $this->service->retry($id, $actorId);
            $this->addFlash('success', $operation === 'desafio' ? 'Solicitud de verificación registrada; consulte el estado de entrega.' : 'Estado institucional actualizado.');
        } catch (IncorporationException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        return $this->redirectToRoute('app_persona_incorporacion', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    private function authorizedPerson(int $id): Persona
    {
        // Check flag before resolving the person or touching the new persistence table.
        if (!$this->service->isEnabled()) throw $this->createNotFoundException();
        $person = $this->people->find($id);
        if (!$person || !$person->getActivo()) throw $this->createNotFoundException();
        if (!$this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_COTEJAR_IDENTIDAD')) {
            $operator = $this->people->findOneBy(['usuario' => $this->getUser()->getId()]);
            $ownInstitution = $operator ? $this->institutions->resolve($operator) : null;
            $targetInstitution = $this->institutions->resolve($person);
            if (!$operator || !$operator->getActivo() || !$ownInstitution || !$ownInstitution->getActivo() || !$targetInstitution || !$targetInstitution->getActivo() || $ownInstitution->getId() !== $targetInstitution->getId()) {
                throw $this->createAccessDeniedException();
            }
        }
        return $person;
    }
}
