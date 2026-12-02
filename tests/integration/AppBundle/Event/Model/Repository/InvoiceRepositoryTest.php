<?php

declare(strict_types=1);

namespace AppBundle\IntegrationTests\Event\Model\Repository;

use Afup\Tests\Support\IntegrationTestCase;
use AppBundle\Event\Model\Event;
use AppBundle\Event\Model\Invoice;
use AppBundle\Event\Model\Repository\InvoiceRepository;
use AppBundle\Event\Model\Ticket;
use Doctrine\DBAL\Connection;

final class InvoiceRepositoryTest extends IntegrationTestCase
{
    private InvoiceRepository $invoiceRepository;
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->invoiceRepository = self::getContainer()->get(InvoiceRepository::class);
        $this->connection = self::getContainer()->get(Connection::class);
    }

    public function testGetByReferenceHydratesAllColumns(): void
    {
        $this->insertInvoice('REF-1', 42, Ticket::STATUS_PAID, [
            'montant' => 123.45,
            'date_reglement' => 1_700_000_000,
            'date_facture' => 1_700_086_400,
            'type_reglement' => Ticket::PAYMENT_BANKWIRE,
            'informations_reglement' => 'virement du 14/11',
            'email' => 'compta@example.com',
            'societe' => 'Acme',
            'nom' => 'Dupont',
            'prenom' => 'Jeanne',
            'adresse' => '1 rue de la Paix',
            'code_postal' => '75001',
            'ville' => 'Paris',
            'id_pays' => 'BE',
            'autorisation' => 'AUT1',
            'transaction' => 'TRX1',
            'facturation' => 1,
        ]);

        $invoice = $this->invoiceRepository->getByReference('REF-1');

        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertSame('REF-1', $invoice->getReference());
        self::assertEqualsWithDelta(123.45, $invoice->getAmount(), 0.001);
        self::assertSame(1_700_000_000, $invoice->getPaymentDate()?->getTimestamp());
        self::assertSame(1_700_086_400, $invoice->getInvoiceDate()?->getTimestamp());
        self::assertSame(Ticket::PAYMENT_BANKWIRE, $invoice->getPaymentType());
        self::assertSame('virement du 14/11', $invoice->getPaymentInfos());
        self::assertSame('compta@example.com', $invoice->getEmail());
        self::assertSame('Acme', $invoice->getCompany());
        self::assertSame('Dupont', $invoice->getLastname());
        self::assertSame('Jeanne', $invoice->getFirstname());
        self::assertSame('1 rue de la Paix', $invoice->getAddress());
        self::assertSame('75001', $invoice->getZipcode());
        self::assertSame('Paris', $invoice->getCity());
        self::assertSame('BE', $invoice->getCountryId());
        self::assertSame('AUT1', $invoice->getAuthorization());
        self::assertSame('TRX1', $invoice->getTransaction());
        self::assertSame(Ticket::STATUS_PAID, $invoice->getStatus());
        self::assertTrue($invoice->getInvoice());
        self::assertSame(42, $invoice->getForumId());

        self::assertNull($this->invoiceRepository->getByReference('INCONNUE'));
    }

    public function testSaveWritesDatesAsTimestamps(): void
    {
        $invoice = (new Invoice())
            ->setReference('REF-SAVE')
            ->setForumId(42)
            ->setAmount(80.5)
            ->setPaymentType(Ticket::PAYMENT_CREDIT_CARD)
            ->setStatus(Ticket::STATUS_CREATED)
            ->setEmail('a@example.com')
            ->setLastname('Martin')
            ->setFirstname('Paul')
            ->setAddress('2 rue Haute')
            ->setZipcode('69001')
            ->setCity('Lyon')
            ->setCountryId('FR')
            ->setInvoice(false)
            ->setPaymentDate(new \DateTime('@1700000000'))
        ;

        $this->invoiceRepository->save($invoice);

        $row = $this->connection->fetchAssociative('SELECT * FROM afup_facturation_forum WHERE reference = ?', ['REF-SAVE']);

        self::assertIsArray($row);
        self::assertSame(1_700_000_000, (int) $row['date_reglement']);
        self::assertNull($row['date_facture']);
        self::assertEqualsWithDelta(80.5, (float) $row['montant'], 0.001);
        self::assertSame(0, (int) $row['facturation']);
        self::assertNull($row['societe']);
    }

    public function testGetByEventIdFiltersStatusesAndSorts(): void
    {
        $this->insertInvoice('REF-B', 42, Ticket::STATUS_PAID, ['societe' => 'Beta', 'date_facture' => 200]);
        $this->insertInvoice('REF-A', 42, Ticket::STATUS_WAITING, ['societe' => 'Alpha', 'date_facture' => 300]);
        $this->insertInvoice('REF-C', 42, Ticket::STATUS_CONFIRMED, ['societe' => 'Gamma', 'date_facture' => 100]);
        // Exclues : état non facturable, autre événement
        $this->insertInvoice('REF-D', 42, Ticket::STATUS_CREATED, ['societe' => 'Delta']);
        $this->insertInvoice('REF-E', 43, Ticket::STATUS_PAID, ['societe' => 'Epsilon']);

        self::assertSame(['REF-A', 'REF-B', 'REF-C'], $this->references($this->invoiceRepository->getByEventId(42)));
        self::assertSame(['REF-A', 'REF-B', 'REF-C'], $this->references($this->invoiceRepository->getByEventId(42, 'societe', 'asc')));
        self::assertSame(['REF-C', 'REF-B', 'REF-A'], $this->references($this->invoiceRepository->getByEventId(42, 'reference', 'desc')));
        self::assertSame(['REF-B'], $this->references($this->invoiceRepository->getByEventId(42, 'date_facture', 'desc', 'Bet')));
        // La table est en utf8mb4_bin : le filtre est sensible à la casse
        self::assertSame([], $this->references($this->invoiceRepository->getByEventId(42, 'date_facture', 'desc', 'bet')));
        self::assertSame(['REF-C'], $this->references($this->invoiceRepository->getByEventId(42, 'date_facture', 'desc', 'REF-C')));
    }

    public function testGetPendingBankwiresKeepsBankwiresWithTickets(): void
    {
        $this->insertInvoice('VIR-2', 42, Ticket::STATUS_WAITING, ['type_reglement' => Ticket::PAYMENT_BANKWIRE]);
        $this->insertInvoice('VIR-1', 42, Ticket::STATUS_CREATED, ['type_reglement' => Ticket::PAYMENT_BANKWIRE]);
        // Exclues : déjà réglée, payée par carte, sans inscription, autre événement
        $this->insertInvoice('VIR-PAYEE', 42, Ticket::STATUS_PAID, ['type_reglement' => Ticket::PAYMENT_BANKWIRE]);
        $this->insertInvoice('CB-1', 42, Ticket::STATUS_WAITING, ['type_reglement' => Ticket::PAYMENT_CREDIT_CARD]);
        $this->insertInvoice('VIR-SANS', 42, Ticket::STATUS_WAITING, ['type_reglement' => Ticket::PAYMENT_BANKWIRE]);
        $this->insertInvoice('VIR-AUTRE', 43, Ticket::STATUS_WAITING, ['type_reglement' => Ticket::PAYMENT_BANKWIRE]);

        $this->insertTicket('VIR-1', 42, 'Durand', 'Ana');
        $this->insertTicket('VIR-2', 42, 'Petit', 'Léo');
        $this->insertTicket('VIR-2', 42, 'Grand', 'Zoé');
        foreach (['VIR-PAYEE', 'CB-1', 'VIR-AUTRE'] as $reference) {
            $this->insertTicket($reference, 42, 'Autre', 'Personne');
        }

        $event = new Event();
        $event->setId(42);

        $pending = [];
        foreach ($this->invoiceRepository->getPendingBankwires($event) as $row) {
            $pending[$row['invoices']->getReference()] = array_map(
                static fn(Ticket $ticket): string => $ticket->getLabel(),
                $row['.aggregation']['inscriptions'],
            );
        }

        self::assertSame([
            'VIR-1' => ['Ana Durand'],
            'VIR-2' => ['Léo Petit', 'Zoé Grand'],
        ], $pending);
    }

    public function testGetWithEventDataByReference(): void
    {
        $this->connection->insert('afup_forum', ['id' => 42, 'titre' => 'Forum PHP 2026', 'has_prices_defined_with_vat' => 1]);
        $this->insertInvoice('REF-PDF', 42, Ticket::STATUS_PAID, [
            'societe' => 'Acme',
            'nom' => 'Dupont',
            'prenom' => 'Jeanne',
            'adresse' => '1 rue de la Paix',
            'code_postal' => '75001',
            'ville' => 'Paris',
            'id_pays' => 'FR',
            'date_facture' => 1_700_086_400,
        ]);

        $data = $this->invoiceRepository->getWithEventDataByReference('REF-PDF');

        self::assertIsArray($data);
        self::assertSame('REF-PDF', $data['reference']);
        self::assertSame('Acme', $data['societe']);
        self::assertSame('Dupont', $data['nom']);
        self::assertSame('Jeanne', $data['prenom']);
        self::assertSame('1 rue de la Paix', $data['adresse']);
        self::assertSame('75001', $data['code_postal']);
        self::assertSame('Paris', $data['ville']);
        self::assertSame('FR', $data['id_pays']);
        self::assertSame(1_700_086_400, (int) $data['date_facture']);
        self::assertSame('Forum PHP 2026', $data['event_name']);
        self::assertSame(1, (int) $data['event_has_prices_defined_with_vat']);

        self::assertNull($this->invoiceRepository->getWithEventDataByReference('INCONNUE'));
    }

    public function testSearchAllPastEventsInvoices(): void
    {
        $this->connection->insert('afup_forum', ['id' => 42, 'titre' => 'Forum PHP 2026']);
        $this->insertInvoice('REF-S1', 42, Ticket::STATUS_PAID, ['societe' => 'Acme', 'montant' => 250.0, 'date_reglement' => 1_700_000_000]);
        $this->insertInvoice('REF-S2', 42, Ticket::STATUS_PAID, ['email' => 'jeanne@Acme.example']);
        $this->insertInvoice('REF-S3', 42, Ticket::STATUS_PAID, ['transaction' => 'Acme-TRX']);
        $this->insertInvoice('REF-S4', 42, Ticket::STATUS_PAID, ['societe' => 'Autre']);
        // La table est en utf8mb4_bin : la recherche est sensible à la casse
        $this->insertInvoice('REF-S5', 42, Ticket::STATUS_PAID, ['societe' => 'ACME']);

        $results = [];
        foreach ($this->invoiceRepository->searchAllPastEventsInvoices('Acme') as $row) {
            $results[$row['reference']] = $row;
        }
        ksort($results);

        self::assertSame(['REF-S1', 'REF-S2', 'REF-S3'], array_keys($results));
        self::assertSame('Forum PHP 2026', $results['REF-S1']['forum_titre']);
        self::assertSame('Acme', $results['REF-S1']['societe']);
        self::assertEqualsWithDelta(250.0, (float) $results['REF-S1']['montant'], 0.001);
        self::assertSame(1_700_000_000, (int) $results['REF-S1']['date_reglement']);
    }

    /**
     * @param iterable<Invoice> $invoices
     *
     * @return list<string>
     */
    private function references(iterable $invoices): array
    {
        $references = [];
        foreach ($invoices as $invoice) {
            $references[] = $invoice->getReference();
        }

        return $references;
    }

    /**
     * @param array<string, mixed> $columns
     */
    private function insertInvoice(string $reference, int $forumId, int $status, array $columns = []): void
    {
        $this->connection->insert('afup_facturation_forum', $columns + [
            'reference' => $reference,
            'id_forum' => $forumId,
            'etat' => $status,
            'adresse' => '',
        ]);
    }

    private function insertTicket(string $reference, int $forumId, string $lastname, string $firstname): void
    {
        $this->connection->insert('afup_inscription_forum', [
            'reference' => $reference,
            'id_forum' => $forumId,
            'nom' => $lastname,
            'prenom' => $firstname,
            'date' => 1_700_000_000,
        ]);
    }
}
