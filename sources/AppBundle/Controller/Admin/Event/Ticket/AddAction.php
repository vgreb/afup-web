<?php

declare(strict_types=1);

namespace AppBundle\Controller\Admin\Event\Ticket;

use AppBundle\AuditLog\Audit;
use AppBundle\Event\Invoice\EventInvoiceReferenceGenerator;
use AppBundle\Event\Form\TicketAdminWithInvoiceType;
use AppBundle\Event\Model\Event;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Model\Repository\EventRepository;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use AppBundle\Event\Model\TicketOffer;
use AppBundle\Event\Ticket\TicketOffers;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Webmozart\Assert\Assert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EVENT_WRITER')]
final class AddAction extends AbstractController
{
    public function __construct(
        private readonly TicketOffers $ticketOffers,
        private readonly TicketRepository $ticketRepository,
        private readonly EventRepository $eventRepository,
        private readonly FactureRepository $invoiceRepository,
        private readonly Audit $audit,
        private readonly EventInvoiceReferenceGenerator $referenceGenerator,
    ) {}

    public function __invoke(Request $request): Response
    {
        $eventId = $request->query->getInt('eventId');
        $event = $this->eventRepository->get($eventId);
        if (!$event instanceof Event) {
            throw $this->createNotFoundException(sprintf('Event not found with id "%s"', $eventId));
        }

        $offers = $this->ticketOffers->getAllOffersForEvent($event);

        $ticket = new Ticket();
        $facture = new Facture();
        $facture->typeReglement = Ticket::PAYMENT_NONE;
        $facture->dateReglement = new \DateTime();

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

            $ticketTypeId = $ticket->getTicketTypeId();
            $offer = array_find($offers, fn(TicketOffer $offer): bool => $offer->ticketTypeId === $ticketTypeId);
            if (!$offer instanceof TicketOffer) {
                throw $this->createNotFoundException(sprintf('Offer not found with ticketTypeId "%s"', $ticketTypeId));
            }

            $reference = $this->referenceGenerator->generate($event->getId(), $ticket->getLabel());
            if ($offer->ticketEventType) {
                $ticket->setTicketEventType($offer->ticketEventType);
            }
            $ticket->setForumId($event->getId());
            $ticket->setAmount($offer->price);
            $ticket->setDate(new \DateTime());
            $ticket->setReference($reference);

            $facture->reference = $reference;
            $facture->montant = (float) $ticket->getAmount();
            $facture->idForum = (int) $ticket->getForumId();
            $facture->etat = (int) $ticket->getStatus();
            $facture->facturation = true;
            $facture->dateFacture = $facture->dateReglement;

            $this->ticketRepository->save($ticket);
            $this->invoiceRepository->save($facture);

            $this->audit->log(sprintf("Ajout de l'inscription de %s (%d)", $ticket->getLabel(), $ticket->getId()));
            $this->addFlash('notice', "L'inscription a été ajoutée.");

            return $this->redirectToRoute('admin_event_ticket_list');
        }

        return $this->render('admin/event/ticket/add.html.twig', [
            'event' => $event,
            'form' => $form->createView(),
        ]);
    }
}
