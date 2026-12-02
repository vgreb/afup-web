<?php

declare(strict_types=1);

namespace AppBundle\IntegrationTests\Event\Ticket;

use Afup\Tests\Support\IntegrationTestCase;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Entity\Repository\SponsorTicketRepository;
use AppBundle\Event\Entity\SponsorTicket;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use AppBundle\Event\Ticket\SponsorTicketHelper;

final class SponsorTicketHelperTest extends IntegrationTestCase
{
    public function testAddAndRemoveTicketsShareTheSponsorInvoice(): void
    {
        $helper = self::getContainer()->get(SponsorTicketHelper::class);
        $factureRepository = self::getContainer()->get(FactureRepository::class);
        $ticketRepository = self::getContainer()->get(TicketRepository::class);
        $sponsorTicketRepository = self::getContainer()->get(SponsorTicketRepository::class);

        $sponsorTicket = new SponsorTicket();
        $sponsorTicket->societe = 'Acme';
        $sponsorTicket->token = 'token-acme';
        $sponsorTicket->contactEmail = 'contact@acme.example';
        $sponsorTicket->maxInvitations = 3;
        $sponsorTicket->eventId = 42;
        $sponsorTicket->createdOn = new \DateTimeImmutable();
        $sponsorTicket->editedOn = new \DateTimeImmutable();
        $sponsorTicket->creatorId = 1;
        $sponsorTicketRepository->save($sponsorTicket);

        $reference = 'SPONSOR-42-' . $sponsorTicket->id;

        $first = $this->newTicket($reference, 'Durand');
        $helper->addTicketToSponsor($sponsorTicket, $first);
        $second = $this->newTicket($reference, 'Martin');
        $helper->addTicketToSponsor($sponsorTicket, $second);

        $facture = $factureRepository->getByReference($reference);
        self::assertInstanceOf(Facture::class, $facture);
        self::assertSame('Acme', $facture->societe);
        self::assertSame(Ticket::STATUS_GUEST, $facture->etat);
        self::assertSame(Ticket::PAYMENT_NONE, $facture->typeReglement);
        self::assertSame(42, $facture->idForum);
        self::assertCount(2, $helper->getRegisteredTickets($sponsorTicket));
        self::assertSame(2, $sponsorTicket->usedInvitations);
        self::assertTrue($helper->doesTicketBelongsToSponsor($sponsorTicket, $first));

        $helper->removeTicketFromSponsor($sponsorTicket, $first);

        self::assertCount(1, $ticketRepository->getByReference($reference));
        self::assertSame(1, $sponsorTicket->usedInvitations);
        self::assertInstanceOf(Facture::class, $factureRepository->getByReference($reference));
    }

    private function newTicket(string $reference, string $lastname): Ticket
    {
        return new Ticket()
            ->setReference($reference)
            ->setForumId(42)
            ->setDate(new \DateTime())
            ->setAmount(0)
            ->setTicketTypeId(Ticket::TYPE_SPONSOR)
            ->setLastname($lastname)
            ->setFirstname('Ana')
            ->setEmail(strtolower($lastname) . '@acme.example')
            ->setStatus(Ticket::STATUS_GUEST)
            ->setInvoiceStatus(Ticket::INVOICE_TODO);
    }
}
