<?php

declare(strict_types=1);

namespace AppBundle\Controller\Admin\Event\Ticket;

use AppBundle\AuditLog\Audit;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EVENT_WRITER')]
final class DeleteAction extends AbstractController
{
    public function __construct(
        private readonly TicketRepository $ticketRepository,
        private readonly FactureRepository $invoiceRepository,
        private readonly Audit $audit,
    ) {}

    public function __invoke(int $id, Request $request): Response
    {
        $ticket = $this->ticketRepository->get($id);
        if (!$ticket instanceof Ticket) {
            throw $this->createNotFoundException(sprintf('Ticket not found with id "%s"', $id));
        }

        $facture = $this->invoiceRepository->getByReference((string) $id);
        if ($facture instanceof Facture) {
            $this->invoiceRepository->delete($facture);
        }
        $this->ticketRepository->delete($ticket);

        $this->audit->log("Suppression de l'inscription " . $id);
        $this->addFlash('notice', "L'inscription a été supprimée");

        return $this->redirectToRoute('admin_event_ticket_list');
    }
}
