<?php

declare(strict_types=1);

namespace AppBundle\Controller\Admin\Event\Ticket;

use AppBundle\AuditLog\Audit;
use AppBundle\Event\Form\TicketAdminWithInvoiceType;
use AppBundle\Event\Model\Event;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Model\Repository\EventRepository;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use AppBundle\Event\Ticket\TicketOffers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Webmozart\Assert\Assert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EVENT_WRITER')]
final class EditAction extends AbstractController
{
    public function __construct(
        private readonly TicketOffers $ticketOffers,
        private readonly TicketRepository $ticketRepository,
        private readonly EventRepository $eventRepository,
        private readonly FactureRepository $invoiceRepository,
        private readonly Audit $audit,
    ) {}

    public function __invoke(int $id, Request $request): Response
    {
        $ticket = $this->ticketRepository->get($id);
        if (!$ticket instanceof Ticket) {
            throw $this->createNotFoundException(sprintf('Ticket not found with id "%s"', $id));
        }
        $event = $this->eventRepository->get($ticket->getForumId());
        if (!$event instanceof Event) {
            throw $this->createNotFoundException(sprintf('Event not found with id "%s"', $ticket->getForumId()));
        }
        $facture = $this->invoiceRepository->getByReference((string) $ticket->getReference());
        if (!$facture instanceof Facture) {
            throw $this->createNotFoundException(sprintf('Invoice not found with id "%s"', $ticket->getReference()));
        }

        $offers = $this->ticketOffers->getAllOffersForEvent($event);

        $form = $this->createForm(TicketAdminWithInvoiceType::class, [
            'ticket' => $ticket,
            'invoice' => $facture,
        ], [
            'event' => $event,
            'offers' => $offers,
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            ['ticket' => $ticket, 'invoice' => $facture] = $form->getData();
            Assert::isInstanceOf($ticket, Ticket::class);
            Assert::isInstanceOf($facture, Facture::class);

            $facture->etat = (int) $ticket->getStatus();

            $this->ticketRepository->save($ticket);
            $this->invoiceRepository->save($facture);

            $this->audit->log(sprintf("Modification de l'inscription de %s (%d)", $ticket->getLabel(), $ticket->getId()));
            $this->addFlash('notice', "L'inscription a été modifiée.");

            return $this->redirectToRoute('admin_event_ticket_list');
        }

        return $this->render('admin/event/ticket/edit.html.twig', [
            'event' => $event,
            'ticket' => $ticket,
            'facture' => $facture,
            'form' => $form->createView(),
        ]);
    }
}
