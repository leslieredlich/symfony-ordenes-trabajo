<?php

namespace App\Controller;

use App\Entity\User;
use App\Entity\WorkOrder;
use App\Form\WorkOrderType;
use App\Repository\WorkOrderRepository;
use App\Security\Voter\WorkOrderVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * CRUD de órdenes de trabajo.
 *
 * Las rutas se declaran con atributos junto al método (en Laravel irían en
 * routes/web.php). Los permisos se declaran con #[IsGranted]: si el Voter
 * niega, Symfony responde 403 antes de entrar al método.
 */
#[Route('/ordenes')]
final class WorkOrderController extends AbstractController
{
    #[Route('', name: 'work_order_index', methods: ['GET'])]
    public function index(WorkOrderRepository $repository, #[CurrentUser] User $user): Response
    {
        return $this->render('work_order/index.html.twig', [
            'work_orders' => $repository->findVisibleTo($user, $this->isGranted('ROLE_ADMIN')),
        ]);
    }

    #[Route('/nueva', name: 'work_order_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')] // crear es un permiso por rol: no depende de una OT concreta
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $workOrder = new WorkOrder();
        $form = $this->createForm(WorkOrderType::class, $workOrder, ['allow_assignment' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($workOrder); // "Doctrine, empieza a seguir este objeto"
            $em->flush();             // "ahora escribe todos los cambios pendientes"

            $this->addFlash('success', 'Orden de trabajo creada.');

            return $this->redirectToRoute('work_order_show', ['id' => $workOrder->getId()], Response::HTTP_SEE_OTHER);
        }

        // Al pasar el $form (no $form->createView()), Symfony responde 422 si no es válido.
        return $this->render('work_order/new.html.twig', ['form' => $form]);
    }

    /*
     * {id} se convierte solo en la entidad WorkOrder (EntityValueResolver), como el
     * route model binding de Laravel. Si no existe, responde 404.
     */
    #[Route('/{id}', name: 'work_order_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted(WorkOrderVoter::VIEW, subject: 'workOrder')]
    public function show(WorkOrder $workOrder): Response
    {
        return $this->render('work_order/show.html.twig', ['work_order' => $workOrder]);
    }

    #[Route('/{id}/editar', name: 'work_order_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(WorkOrderVoter::EDIT, subject: 'workOrder')]
    public function edit(Request $request, WorkOrder $workOrder, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(WorkOrderType::class, $workOrder, [
            'allow_assignment' => $this->isGranted('ROLE_ADMIN'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Sin persist(): Doctrine ya sigue este objeto porque lo cargó de la BD.
            $em->flush();

            $this->addFlash('success', 'Orden de trabajo actualizada.');

            return $this->redirectToRoute('work_order_show', ['id' => $workOrder->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('work_order/edit.html.twig', [
            'work_order' => $workOrder,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'work_order_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(WorkOrderVoter::DELETE, subject: 'workOrder')]
    public function delete(Request $request, WorkOrder $workOrder, EntityManagerInterface $em): Response
    {
        // Formulario suelto (no es un FormType): el token CSRF se valida a mano.
        $token = $request->getPayload()->getString('_token');
        if (!$this->isCsrfTokenValid('delete-work-order-'.$workOrder->getId(), $token)) {
            $this->addFlash('danger', 'El formulario expiró. Vuelve a intentarlo.');

            return $this->redirectToRoute('work_order_show', ['id' => $workOrder->getId()], Response::HTTP_SEE_OTHER);
        }

        $em->remove($workOrder);
        $em->flush();

        $this->addFlash('success', 'Orden de trabajo eliminada.');

        return $this->redirectToRoute('work_order_index', [], Response::HTTP_SEE_OTHER);
    }
}
