<?php

namespace App\Controller\Postgrado;

use App\Entity\Postgrado\CampoCine;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_RAMCIENC')"))]
#[Route('/postgrado/campo-cine')]
class CampoCineController extends AbstractController
{
    #[Route('/', name: 'app_campo_cine_index', methods: ['GET'])]
    public function index(EntityManagerInterface $entityManager): Response
    {
        return $this->render('modules/postgrado/campo_cine/index.html.twig', [
            'registros' => $entityManager->getRepository(CampoCine::class)->findBy([], ['codigo' => 'ASC']),
        ]);
    }
}
