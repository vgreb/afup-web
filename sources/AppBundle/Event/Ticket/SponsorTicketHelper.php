<?php

declare(strict_types=1);

namespace AppBundle\Event\Ticket;

use AppBundle\Event\Model\InvoiceFactory;
use AppBundle\Event\Entity\Repository\SponsorTicketRepository;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Entity\SponsorTicket;
use AppBundle\Event\Model\Ticket;
use CCMBenchmark\Ting\Exception;
use Doctrine\DBAL\Exception as DBALException;

class SponsorTicketHelper
{
    public function __construct(
        private readonly InvoiceFactory $invoiceFactory,
        private readonly FactureRepository $invoiceRepository,
        private readonly TicketRepository $ticketRepository,
        private readonly SponsorTicketRepository $sponsorTicketRepository,
    ) {}

    public function addTicketToSponsor(SponsorTicket $sponsorTicket, Ticket $ticket): void
    {
        $facture = $this->invoiceFactory->createInvoiceFromSponsorTicket($sponsorTicket);
        $isNewTicket = $ticket->getId() === null;

        if ($isNewTicket) {
            // Réservée hors transaction Ting (connexion Doctrine distincte) :
            // en cas d'échec entre les deux écritures, le compteur surestime, sans risque de dépasser le quota
            $sponsorTicket->usedInvitations++;
            $this->sponsorTicketRepository->save($sponsorTicket);
        }

        // La facture (Doctrine) et l'inscription (Ting) n'utilisent pas la même connexion :
        // la facture sponsor est partagée par toutes les inscriptions du token, elle n'est donc pas supprimée en cas d'échec
        try {
            $this->invoiceRepository->save($facture);
            $this->ticketRepository->save($ticket);
        } catch (Exception|DBALException) {
            if ($isNewTicket) {
                $sponsorTicket->usedInvitations--;
                $this->sponsorTicketRepository->save($sponsorTicket);
            }
        }
    }

    public function removeTicketFromSponsor(SponsorTicket $sponsorTicket, Ticket $ticket): void
    {
        $facture = $this->invoiceFactory->createInvoiceFromSponsorTicket($sponsorTicket);
        if ($facture->reference !== $ticket->getReference()) {
            throw new \RuntimeException('Erreur: le ticket n\'est pas rattaché à ce token');
        }
        try {
            $this->ticketRepository->startTransaction();
            $this->ticketRepository->delete($ticket);
            $this->ticketRepository->commit();
        } catch (Exception) {
            $this->ticketRepository->rollback();

            return;
        }

        // Libérée seulement après le commit Ting (connexion Doctrine distincte) :
        // si cette écriture échoue, le compteur surestime, sans risque de dépasser le quota
        $sponsorTicket->usedInvitations--;
        $this->sponsorTicketRepository->save($sponsorTicket);
    }

    public function doesTicketBelongsToSponsor(SponsorTicket $sponsorTicket, Ticket $ticket): bool
    {
        $facture = $this->invoiceFactory->createInvoiceFromSponsorTicket($sponsorTicket);
        return ($ticket->getReference() === $facture->reference);
    }

    public function getRegisteredTickets(SponsorTicket $sponsorTicket)
    {
        $facture = $this->invoiceFactory->createInvoiceFromSponsorTicket($sponsorTicket);
        return $this->ticketRepository->getByReference($facture->reference);
    }
}
