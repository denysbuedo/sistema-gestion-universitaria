<?php

namespace App\Controller\Client;

use App\Repository\Convenio\ConvenioRepository;
use App\Repository\Economia\ConceptoGastoRepository;
use App\Repository\Economia\ObsequioRepository;
use App\Repository\Tramite\DocumentoSalidaRepository;
use App\Repository\Tramite\FichaSalidaRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class InternacionalizacionController extends AbstractController
{
    #[Route('/internacionalizacion', name: 'app_internacionalizacion_portada', methods: ['GET'])]
    #[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_HOME_TRAMITES') or is_granted('ROLE_HOME_CONVENIO') or is_granted('ROLE_HOME_ECONOMIA')"))]
    public function index(ConvenioRepository $convenios, FichaSalidaRepository $fichas, DocumentoSalidaRepository $documentos, ConceptoGastoRepository $gastos, ObsequioRepository $obsequios): Response
    {
        $indicators = [];
        $charts = [];
        if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_HOME_CONVENIO')) {
            $indicators[] = ['title' => 'Instrumentos jurídicos', 'value' => $convenios->count([]), 'icon' => 'handshake', 'group' => 'Convenios'];
            $charts[] = ['id' => 'international-agreements', 'title' => 'Instrumentos por tipo', 'description' => 'Composición de los instrumentos jurídicos registrados.', 'type' => 'bar', 'data' => $convenios->getConveniosPorTipo()];
        }
        if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_HOME_TRAMITES')) {
            $indicators[] = ['title' => 'Fichas de salida', 'value' => $fichas->count([]), 'icon' => 'passport', 'group' => 'Trámites internacionales'];
            $indicators[] = ['title' => 'Documentos de salida', 'value' => $documentos->count([]), 'icon' => 'file-alt', 'group' => 'Trámites internacionales'];
            $charts[] = ['id' => 'international-status', 'title' => 'Fichas de salida por estado', 'description' => 'Estados activos del flujo de movilidad internacional.', 'type' => 'bar', 'data' => array_map(static fn (array $row): array => ['name' => $row['label'], 'y' => (int) $row['value']], $fichas->countGroupedByStatus())];
            $start = (new \DateTimeImmutable('first day of -11 months'))->setTime(0, 0);
            $end = (new \DateTimeImmutable('first day of next month'))->setTime(0, 0);
            $monthly = $fichas->countByMonth($start, $end);
            $trend = [];
            $months = [1 => 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
            for ($month = $start; $month < $end; $month = $month->modify('+1 month')) {
                $trend[] = ['name' => $months[(int) $month->format('n')] . ' ' . $month->format('Y'), 'y' => (int) ($monthly[$month->format('Y-m')] ?? 0)];
            }
            $charts[] = ['id' => 'international-trend', 'title' => 'Evolución de las fichas de salida', 'description' => 'Fichas registradas por mes · Últimos doce meses, incluido el actual.', 'type' => 'areaspline', 'data' => $trend];
        }
        if ($this->isGranted('ROLE_ADMIN') || $this->isGranted('ROLE_HOME_ECONOMIA')) {
            $indicators[] = ['title' => 'Conceptos de gasto', 'value' => $gastos->count([]), 'icon' => 'calculator', 'group' => 'Economía'];
            $indicators[] = ['title' => 'Obsequios registrados', 'value' => $obsequios->count([]), 'icon' => 'gift', 'group' => 'Economía'];
        }
        return $this->render('modules/internacionalizacion/index.html.twig', ['indicators' => $indicators, 'charts' => $charts]);
    }
}
