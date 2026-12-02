<?php

declare(strict_types=1);

namespace AppBundle\IntegrationTests\Event\Model\Repository;

use Afup\Tests\Support\IntegrationTestCase;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Event;
use AppBundle\Event\Model\Repository\TicketRepository;
use AppBundle\Event\Model\Ticket;
use AppBundle\Event\Model\TicketAggregate;
use Doctrine\DBAL\Connection;

final class TicketRepositoryTest extends IntegrationTestCase
{
    public function testGetByEventWithAllAttachesInvoiceAndSearchesOnCompany(): void
    {
        $ticketRepository = self::getContainer()->get(TicketRepository::class);
        $factureRepository = self::getContainer()->get(FactureRepository::class);
        $connection = self::getContainer()->get(Connection::class);

        $connection->insert('afup_facturation_forum', [
            'reference' => 'REF-ACME', 'id_forum' => 42, 'societe' => 'Acme', 'adresse' => '',
            'type_reglement' => Ticket::PAYMENT_BANKWIRE,
        ]);
        $connection->insert('afup_facturation_forum', [
            'reference' => 'REF-ZETA', 'id_forum' => 42, 'societe' => 'Zeta', 'adresse' => '',
        ]);
        foreach (['REF-ACME' => 'Durand', 'REF-ZETA' => 'Martin', 'REF-ORPHELINE' => 'Petit'] as $reference => $lastname) {
            $connection->insert('afup_inscription_forum', [
                'reference' => $reference, 'id_forum' => 42, 'nom' => $lastname, 'prenom' => 'Ana', 'date' => 1_700_000_000,
            ]);
        }

        $event = new Event();
        $event->setId(42);

        $companies = static fn(array $aggregates): array => array_map(
            static fn(TicketAggregate $aggregate): array => [$aggregate->ticket->getLastname(), $aggregate->facture?->societe],
            $factureRepository->enrichTicketAggregates($aggregates),
        );

        self::assertSame(
            [['Durand', 'Acme'], ['Martin', 'Zeta'], ['Petit', null]],
            $companies($ticketRepository->getByEventWithAll($event, null, 'label', 'asc')),
        );
        self::assertSame(
            [['Durand', 'Acme']],
            $companies($ticketRepository->getByEventWithAll($event, 'acm', null, 'asc')),
        );

        $aggregates = $factureRepository->enrichTicketAggregates($ticketRepository->getByEventWithAll($event, 'acme', null, 'asc'));
        self::assertSame(Ticket::PAYMENT_BANKWIRE, $aggregates[0]->facture?->typeReglement);
    }
}
