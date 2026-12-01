<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Site;
use App\Entity\User;
use App\Exception\BusinessRuleException;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office actions that go through the business services (loans, reservations, transfers, incidents).
 *
 * Row actions are sent as POST forms with a CSRF token in their URL; refusals of the business rules are shown
 * as flash messages.
 */
trait CirculationActionsTrait
{
    private const CSRF_TOKEN_ID = 'admin-circulation';

    /** A one-click row action sent as POST to an #[AdminRoute] of this controller, e.g. « Retour ». */
    private function postAction(string $name, string $label, string $icon, string $route, callable $displayIf): Action
    {
        return Action::new($name, $label, $icon)
            ->linkToRoute($route, fn (object $entity): array => [
                'id' => $entity->getId(),
                '_token' => $this->container->get('security.csrf.token_manager')->getToken(self::CSRF_TOKEN_ID)->getValue(),
            ])
            ->renderAsForm()
            ->displayIf($displayIf);
    }

    private function denyUnlessCsrfTokenValid(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->query->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide : rechargez la page et recommencez.');
        }
    }

    /**
     * Runs a business operation: its success message, or the refusal of the rules, becomes a flash message.
     *
     * @param callable(): string $operation returns the success message
     */
    private function attempt(callable $operation): bool
    {
        try {
            $this->addFlash('success', $operation());

            return true;
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());

            return false;
        }
    }

    /** The site of the logged-in librarian (the desk where the operation happens), else $fallback. */
    private function deskSite(?Site $fallback = null): ?Site
    {
        $user = $this->getUser();

        return ($user instanceof User ? $user->getSite() : null) ?? $fallback;
    }

    private function renderCirculationForm(FormInterface $form, string $title, string $submitLabel, string $backRoute, ?string $help = null): Response
    {
        return $this->render('admin/circulation_form.html.twig', [
            'form' => $form,
            'title' => $title,
            'submit_label' => $submitLabel,
            'back_url' => $this->generateUrl($backRoute),
            'help' => $help,
        ]);
    }
}
