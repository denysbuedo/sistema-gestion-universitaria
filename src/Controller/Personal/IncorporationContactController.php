<?php
declare(strict_types=1);
namespace App\Controller\Personal;
use App\Integration\Incorporation\IncorporationVerification;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
final class IncorporationContactController extends AbstractController
{
    #[Route('/incorporacion/verificar-correo/{challenge}', name:'app_incorporacion_verificar_correo', methods:['GET','POST'])]
    public function verify(string $challenge, Request $request, IncorporationVerification $verification): Response
    {
        $result=null;
        if ($request->isMethod('POST')) {
            $result=$this->isCsrfTokenValid('incorporacion_contacto_'.$challenge,(string)$request->request->get('_token')) && $verification->consume($challenge,(string)$request->request->get('code'));
        }
        $response=$this->render('modules/personal/persona/verificar_correo.html.twig',['challenge'=>$challenge,'result'=>$result]);
        $response->headers->set('Cache-Control','no-store, private');
        $response->headers->set('Referrer-Policy','no-referrer');
        return $response;
    }
}
