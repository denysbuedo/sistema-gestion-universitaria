<?php

namespace App\Controller\Postgrado;

use App\Entity\Postgrado\SolicitudPrograma;
use App\Entity\Postgrado\SolicitudProgramaVotacion;
use App\Repository\Personal\PersonaRepository;
use App\Repository\Postgrado\EstadoProgramaRepository;
use App\Repository\Postgrado\MiembrosCopepRepository;
use App\Repository\Postgrado\SolicitudProgramaPresencialidadRepository;
use App\Repository\Postgrado\SolicitudProgramaDocumentoRepository;
use App\Repository\Postgrado\SolicitudProgramaRepository;
use App\Repository\Postgrado\SolicitudProgramaVotacionRepository;
use App\Services\PostgradoSolicitudWorkflow;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\ExpressionLanguage\Expression;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_COPEP_VOTAR')"))]
#[Route('/postgrado/copep/participacion')]
class CopepParticipacionController extends AbstractController
{
    #[Route('/', name: 'app_copep_participacion_index', methods: ['GET'])]
    public function index(
        PersonaRepository $personas,
        MiembrosCopepRepository $miembros,
        SolicitudProgramaRepository $programas,
        SolicitudProgramaVotacionRepository $votos,
    ): Response {
        $miembro = $this->buscarMiembroActual($personas, $miembros);
        $pendientes = $this->soloPosgrado($programas->findBy(['estadoPrograma' => 4], ['fechaPresentacion' => 'ASC']));
        $aprobados = $this->soloPosgrado($programas->findBy(['estadoPrograma' => 7], ['fechaDecision' => 'DESC'], 100));
        $votosPropios = [];
        if ($miembro) {
            foreach ($votos->findBy(['miembrosCopep' => $miembro]) as $voto) {
                $votosPropios[$voto->getSolicitudPrograma()->getId()] = $voto;
            }
        }

        return $this->render('modules/postgrado/copep/participacion/index.html.twig', [
            'miembro' => $miembro,
            'pendientes' => $pendientes,
            'aprobados' => $aprobados,
            'votos_propios' => $votosPropios,
        ]);
    }

    #[Route('/{id}', name: 'app_copep_participacion_revisar', methods: ['GET'])]
    public function revisar(
        SolicitudPrograma $solicitudPrograma,
        PersonaRepository $personas,
        MiembrosCopepRepository $miembros,
        SolicitudProgramaVotacionRepository $votos,
        SolicitudProgramaPresencialidadRepository $presencialidades,
        SolicitudProgramaDocumentoRepository $documentos,
    ): Response {
        $miembro = $this->buscarMiembroActual($personas, $miembros);
        if (!in_array($solicitudPrograma->getEstadoPrograma()?->getId(), [4, 5, 6, 7], true)) {
            throw $this->createAccessDeniedException('El expediente todavía no ha sido elevado a la COPEP.');
        }
        $todos = $votos->findBy(['solicitudPrograma' => $solicitudPrograma], ['creado' => 'ASC']);
        $propio = $miembro ? $votos->findOneBy(['solicitudPrograma' => $solicitudPrograma, 'miembrosCopep' => $miembro]) : null;
        $modalidades = array_map(static fn ($item) => $item->getPresencialidadPrograma()->getNombre(), $presencialidades->findBy(['solicitudPrograma' => $solicitudPrograma]));

        return $this->render('modules/postgrado/copep/participacion/revisar.html.twig', [
            'solicitudPrograma' => $solicitudPrograma,
            'miembro' => $miembro,
            'voto_propio' => $propio,
            'votos' => $todos,
            'total_miembros' => count($miembros->getMiembros()),
            'presencialidades' => implode(', ', $modalidades),
            'documentos' => $documentos->findBy(['solicitudPrograma' => $solicitudPrograma, 'vigente' => true], ['creado' => 'ASC']),
            'cerrada' => $solicitudPrograma->getEstadoPrograma()?->getId() !== 4,
            'puede_votar' => $miembro !== null,
        ]);
    }

    #[Route('/{id}/votar', name: 'app_copep_participacion_votar', methods: ['POST'])]
    public function votar(
        Request $request,
        SolicitudPrograma $solicitudPrograma,
        PersonaRepository $personas,
        MiembrosCopepRepository $miembros,
        SolicitudProgramaVotacionRepository $votos,
        EstadoProgramaRepository $estados,
        EntityManagerInterface $entityManager,
        PostgradoSolicitudWorkflow $workflow,
    ): Response {
        if (!$this->isCsrfTokenValid('copep_voto_' . $solicitudPrograma->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('La sesión del formulario expiró.');
        }
        $valor = $request->request->get('voto');
        if (!in_array($valor, ['0', '1'], true)) {
            $this->addFlash('error', 'Seleccione una decisión válida.');
            return $this->redirectToRoute('app_copep_participacion_revisar', ['id' => $solicitudPrograma->getId()]);
        }
        $miembro = $this->miembroActual($personas, $miembros);

        try {
            $entityManager->wrapInTransaction(function () use ($solicitudPrograma, $miembro, $valor, $votos, $miembros, $estados, $entityManager, $workflow): void {
                $entityManager->lock($solicitudPrograma, LockMode::PESSIMISTIC_WRITE);
                if ($solicitudPrograma->getEstadoPrograma()?->getId() !== 4) {
                    throw new \DomainException('La votación ya fue cerrada.');
                }
                if ($votos->findOneBy(['solicitudPrograma' => $solicitudPrograma, 'miembrosCopep' => $miembro])) {
                    throw new \DomainException('Su voto ya fue registrado y es definitivo.');
                }
                $voto = new SolicitudProgramaVotacion();
                $voto->setSolicitudPrograma($solicitudPrograma);
                $voto->setMiembrosCopep($miembro);
                $voto->setVoto($valor === '1');
                $entityManager->persist($voto);
                $entityManager->flush();

                $total = count($miembros->getMiembros());
                $mayoria = intdiv($total, 2) + 1;
                $positivos = $votos->count(['solicitudPrograma' => $solicitudPrograma, 'voto' => true]);
                $negativos = $votos->count(['solicitudPrograma' => $solicitudPrograma, 'voto' => false]);
                $estadoAnterior = $solicitudPrograma->getEstadoPrograma()?->getNombre();
                if ($positivos >= $mayoria) {
                    $solicitudPrograma->setEstadoPrograma($estados->find(5));
                    $workflow->registrarEvento($solicitudPrograma, 'DICTAMEN_FAVORABLE_COPEP', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), 'Mayoría absoluta favorable de la COPEP.', $this->getUser()?->getUserIdentifier());
                } elseif ($negativos >= $mayoria) {
                    $solicitudPrograma->setEstadoPrograma($estados->find(6));
                    $workflow->registrarEvento($solicitudPrograma, 'DICTAMEN_NO_FAVORABLE_COPEP', $estadoAnterior, $solicitudPrograma->getEstadoPrograma()?->getNombre(), 'Mayoría absoluta no favorable de la COPEP.', $this->getUser()?->getUserIdentifier());
                }
                $entityManager->flush();
            });
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
            return $this->redirectToRoute('app_copep_participacion_revisar', ['id' => $solicitudPrograma->getId()]);
        }

        $this->addFlash('success', 'Su voto fue registrado de forma definitiva.');
        return $this->redirectToRoute('app_copep_participacion_revisar', ['id' => $solicitudPrograma->getId()]);
    }

    private function miembroActual(PersonaRepository $personas, MiembrosCopepRepository $miembros)
    {
        $miembro = $this->buscarMiembroActual($personas, $miembros);
        if (!$miembro) {
            throw $this->createAccessDeniedException('El usuario no integra la COPEP activa.');
        }
        return $miembro;
    }

    private function buscarMiembroActual(PersonaRepository $personas, MiembrosCopepRepository $miembros)
    {
        $persona = $personas->findOneBy(['usuario' => $this->getUser()?->getId()]);
        $id = $persona ? $miembros->getMiembroCopepDadoIdPersona($persona->getId()) : null;
        return $id ? $miembros->find($id) : null;
    }

    private function soloPosgrado(array $programas): array
    {
        return array_values(array_filter($programas, static fn (SolicitudPrograma $p) => !str_contains(mb_strtolower((string) $p->getTipoPrograma()?->getNombre()), 'doctor')));
    }
}
