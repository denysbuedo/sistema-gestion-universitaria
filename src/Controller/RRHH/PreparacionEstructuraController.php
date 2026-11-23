<?php
namespace App\Controller\RRHH;

use App\Entity\Personal\Persona;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\ExpressionLanguage\Expression;

#[IsGranted(new Expression("is_granted('ROLE_ADMIN') or is_granted('ROLE_GEST_ESTRUCT')"))]
final class PreparacionEstructuraController extends AbstractController
{
    public function __construct(private bool $initialStructureEnabled = false) {}
    #[Route('/rrhh/preparacion-estructura/', name: 'app_rrhh_preparacion_estructura', methods: ['GET','POST'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->initialStructureEnabled) { throw $this->createNotFoundException(); }
        $admin = $this->isGranted('ROLE_ADMIN');
        foreach ($this->getUser()->getUserRoles() as $role) {
            if ($role->getActivo() && $role->getRoleKey() === 'ROL_RRHH') { $admin = true; }
        }
        $entidadId = null;
        if (!$admin) {
            $persona = $em->getRepository(Persona::class)->findOneBy(['usuario'=>$this->getUser()->getId()]);
            $entidadId = $persona?->getEntidad()?->getId();
            if (!$entidadId) { throw $this->createAccessDeniedException('Su persona debe estar asociada a una entidad.'); }
        }
        $db = $em->getConnection();
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('preparacion_estructura', (string)$request->request->get('_token'))) {
                throw $this->createAccessDeniedException('La operación ha expirado.');
            }
            $id = $request->request->getInt('entidad');
            if (!$admin && $id !== $entidadId) { throw $this->createAccessDeniedException(); }
            if (!$db->fetchOne('SELECT id FROM estructura.tbd_estructura WHERE id = ? AND es_entidad = true AND activo = true', [$id])) {
                throw $this->createNotFoundException();
            }
            $accion = (string)$request->request->get('accion');
            $motivo = trim((string)$request->request->get('motivo'));
            if (!in_array($accion, ['lista_revision','en_carga'], true) || $motivo === '' || ($accion === 'en_carga' && !$admin)) {
                $this->addFlash('error','Seleccione una acción permitida e indique el motivo.');
                return $this->redirectToRoute('app_rrhh_preparacion_estructura');
            }
            $db->transactional(function ($db) use ($id, $accion, $motivo) {
                $db->executeStatement('INSERT INTO rrhh.tbd_preparacion_estructura (entidad_id) VALUES (?) ON CONFLICT DO NOTHING', [$id]);
                $anterior = $db->fetchOne('SELECT estado FROM rrhh.tbd_preparacion_estructura WHERE entidad_id = ? FOR UPDATE', [$id]);
                if ($anterior === $accion) { return; }
                $db->executeStatement('UPDATE rrhh.tbd_preparacion_estructura SET estado = ?, observaciones = ?, actualizado = CURRENT_TIMESTAMP WHERE entidad_id = ?', [$accion,$motivo,$id]);
                $db->insert('rrhh.tbd_preparacion_estructura_evento', ['entidad_id'=>$id,'usuario_id'=>$this->getUser()->getId(),'estado_anterior'=>$anterior,'estado_nuevo'=>$accion,'motivo'=>$motivo]);
            });
            $this->addFlash('success','Estado de preparación actualizado. La estructura actual sigue disponible para completar y corregir.');
            return $this->redirectToRoute('app_rrhh_preparacion_estructura');
        }
        $where = $admin ? '' : ' AND e.id = :entidad';
        $rows = $db->fetchAllAssociative("SELECT e.id, e.nombre, COALESCE(p.estado,'en_carga') estado, p.observaciones, p.actualizado FROM estructura.tbd_estructura e LEFT JOIN rrhh.tbd_preparacion_estructura p ON p.entidad_id = e.id WHERE e.es_entidad = true AND e.activo = true".$where.' ORDER BY e.nombre', $admin ? [] : ['entidad'=>$entidadId]);
        return $this->render('modules/rrhh/preparacion_estructura/index.html.twig', ['registros'=>$rows,'administrador'=>$admin]);
    }
}
