<?php

declare(strict_types=1);

namespace AppBundle\Event\Model;

use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Entity\SponsorTicket;

class InvoiceFactory
{
    public function __construct(private readonly FactureRepository $invoiceRepository) {}

    public function createInvoiceFromSponsorTicket(SponsorTicket $sponsorTicket): Facture
    {
        $reference = 'SPONSOR-' . $sponsorTicket->eventId . '-' . $sponsorTicket->id;
        $facture = $this->invoiceRepository->getByReference($reference);
        if ($facture !== null) {
            return $facture;
        }

        $facture = new Facture();
        $facture->idForum = $sponsorTicket->eventId;
        $facture->montant = 0.0;
        $facture->reference = $reference;
        $facture->societe = $sponsorTicket->societe;
        $facture->typeReglement = Ticket::PAYMENT_NONE;
        $facture->email = 'bureau@afup.org';
        $facture->adresse = 'N/A';
        $facture->codePostal = 'N/A';
        $facture->ville = 'N/A';
        $facture->idPays = 'FR';
        $facture->etat = Ticket::STATUS_GUEST;
        $facture->facturation = false;

        return $facture;
    }

    public function createInvoiceForEvent(Event $event): Facture
    {
        $facture = new Facture();
        $facture->idForum = (int) $event->getId();
        $facture->etat = Ticket::STATUS_CREATED;
        $facture->typeReglement = Ticket::PAYMENT_CREDIT_CARD;
        $facture->facturation = false;

        return $facture;
    }
}
