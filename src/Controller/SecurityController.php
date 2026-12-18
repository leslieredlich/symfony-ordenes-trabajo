<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Login y logout. El controlador solo MUESTRA el formulario: quien procesa el
 * POST, compara la contraseña y crea la sesión es el firewall (form_login en
 * config/packages/security.yaml).
 */
final class SecurityController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute('work_order_index');
    }

    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('work_order_index');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    // Solo POST: cerrar sesión cambia el estado, así que no va por GET.
    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        // Nunca se ejecuta: el firewall intercepta esta ruta.
        throw new \LogicException('El firewall intercepta /logout.');
    }
}
