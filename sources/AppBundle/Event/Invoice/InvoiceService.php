<?php

declare(strict_types=1);

namespace AppBundle\Event\Invoice;

use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use DateTime;
use Psr\Log\LoggerInterface;

class InvoiceService
{
    public function __construct(
        private readonly FactureRepository $invoiceRepository,
        private readonly TicketRepository $ticketRepository,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Enregistre une commande et ses inscriptions.
     *
     * La facture (Doctrine) et les inscriptions (Ting) n'utilisent pas la même connexion :
     * si l'enregistrement des inscriptions échoue, la facture est supprimée pour ne pas
     * laisser de commande sans inscription.
     */
    public function saveWithTickets(Facture $facture): void
    {
        $montantTotal = 0.0;
        $inscriptions = [];

        $etat = $facture->typeReglement === Ticket::PAYMENT_BANKWIRE ? Ticket::STATUS_WAITING : Ticket::STATUS_CREATED;
        $facture->etat = $etat;

        foreach ($facture->inscriptions as $inscription) {
            if ($inscription->getTicketEventType() === null) {
                continue;
            }

            $inscription
                ->setTransportMode(null)
                ->setTransportDistance(null)
                ->setReference($facture->reference)
                ->setDate(new DateTime())
                ->setAmount($inscription->getTicketEventType()->price ?? 0.0)
                ->setStatus($etat)
                ->setInvoiceStatus(Ticket::INVOICE_TODO)
                ->setForumId($facture->idForum)
                ->setComments('<tag>' . implode(';', $inscription->getTags()) . '</tag>')
            ;
            $montantTotal += $inscription->getAmount();
            $inscriptions[] = $inscription;
        }

        $facture->montant = $montantTotal;
        $this->invoiceRepository->save($facture);

        try {
            $this->ticketRepository->startTransaction();
            foreach ($inscriptions as $inscription) {
                $this->ticketRepository->save($inscription);
            }
            $this->ticketRepository->commit();
        } catch (\Throwable $exception) {
            $this->ticketRepository->rollback();
            $this->logger->error('Échec de l\'enregistrement des inscriptions de la commande {reference}, la facture est supprimée', [
                'reference' => $facture->reference,
                'exception' => $exception,
            ]);
            $this->invoiceRepository->delete($facture);

            throw $exception;
        }
    }

    public function handleInvoicing(
        string $reference,
        int $paymentType,
        ?string $paymentInfos,
        ?\DateTime $paymentDate,
        string $email,
        ?string $company,
        ?string $lastname,
        ?string $firstname,
        string $address,
        string $zipcode,
        string $city,
        string $countryId,
        int $eventId,
        ?string $oldReference = null,
        ?string $authorization = null,
        ?string $transaction = null,
        int $status = Ticket::STATUS_CREATED,
    ): void {
        $tickets = $this->ticketRepository->getByReference($reference);
        $amount = 0.0;
        foreach ($tickets as $ticket) {
            $amount = round($amount + $ticket->getAmount(), 2);
        }
        $nbTickets = count($tickets);
        $oldFacture = null;
        if ($oldReference === '') {
            $oldReference = null;
        }
        if (null !== $oldReference) {
            $oldFacture = $this->invoiceRepository->getByReference($oldReference);
        }
        // Si la reference n'existe pas on l'ajoute sinon on la met à jour...
        if ($nbTickets === 0 || null === $oldFacture) {
            $facture = new Facture();
            $facture->reference = $reference;
            $facture->facturation = false;
        } else {
            $facture = $oldFacture;
            $facture->facturation = true;
        }
        $facture->montant = $amount;
        $facture->typeReglement = $paymentType;
        $facture->informationsReglement = $paymentInfos;
        $facture->dateReglement = $paymentDate;
        $facture->societe = $company;
        $facture->nom = $lastname;
        $facture->prenom = $firstname;
        $facture->email = $email;
        $facture->adresse = $address;
        $facture->codePostal = $zipcode;
        $facture->ville = $city;
        $facture->idPays = $countryId;
        $facture->autorisation = $authorization;
        $facture->transaction = $transaction;
        $facture->etat = $status;
        $facture->idForum = $eventId;
        $this->invoiceRepository->save($facture);
        // Si on change de reference
        if (null !== $oldFacture && $oldReference !== $reference) {
            $this->deleteInvoice($oldFacture);
        }
    }

    public function markAsInvoiced(Facture $facture): void
    {
        if ($facture->facturation) {
            return;
        }

        $tickets = $this->ticketRepository->getByReference($facture->reference);
        foreach ($tickets as $ticket) {
            $ticket->setInvoiceStatus(Ticket::INVOICE_SENT);
            $this->ticketRepository->save($ticket);
        }

        $facture->facturation = true;
        $facture->dateFacture = new DateTime();
        $this->invoiceRepository->save($facture);
    }

    public function deleteInvoice(Facture $facture): void
    {
        $tickets = $this->ticketRepository->getByReference($facture->reference);
        if (0 === count($tickets)) {
            $this->invoiceRepository->delete($facture);

            return;
        }
        $amount = 0.0;
        foreach ($tickets as $ticket) {
            $amount = round($amount + $ticket->getAmount(), 2);
        }
        $facture->montant = $amount;
        $this->invoiceRepository->save($facture);
    }
}
