<?php

declare(strict_types=1);

namespace AppBundle\IntegrationTests\Event\Entity\Repository;

use Afup\Tests\Support\IntegrationTestCase;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Invoice\FactureAvecEvenement;
use AppBundle\Event\Model\Ticket;
use Doctrine\DBAL\Connection;

final class FactureRepositoryTest extends IntegrationTestCase
{
    private FactureRepository $factureRepository;
    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->factureRepository = self::getContainer()->get(FactureRepository::class);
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

        $facture = $this->factureRepository->getByReference('REF-1');

        self::assertInstanceOf(Facture::class, $facture);
        self::assertSame('REF-1', $facture->reference);
        self::assertEqualsWithDelta(123.45, $facture->montant, 0.001);
        self::assertSame(1_700_000_000, $facture->dateReglement?->getTimestamp());
        self::assertSame(1_700_086_400, $facture->dateFacture?->getTimestamp());
        self::assertSame(Ticket::PAYMENT_BANKWIRE, $facture->typeReglement);
        self::assertSame('virement du 14/11', $facture->informationsReglement);
        self::assertSame('compta@example.com', $facture->email);
        self::assertSame('Acme', $facture->societe);
        self::assertSame('Dupont', $facture->nom);
        self::assertSame('Jeanne', $facture->prenom);
        self::assertSame('1 rue de la Paix', $facture->adresse);
        self::assertSame('75001', $facture->codePostal);
        self::assertSame('Paris', $facture->ville);
        self::assertSame('BE', $facture->idPays);
        self::assertSame('AUT1', $facture->autorisation);
        self::assertSame('TRX1', $facture->transaction);
        self::assertSame(Ticket::STATUS_PAID, $facture->etat);
        self::assertTrue($facture->facturation);
        self::assertSame(42, $facture->idForum);

        self::assertNull($this->factureRepository->getByReference('INCONNUE'));
    }

    public function testSaveWritesDatesAsTimestamps(): void
    {
        $facture = new Facture();
        $facture->reference = 'REF-SAVE';
        $facture->idForum = 42;
        $facture->montant = 80.5;
        $facture->typeReglement = Ticket::PAYMENT_CREDIT_CARD;
        $facture->etat = Ticket::STATUS_CREATED;
        $facture->email = 'a@example.com';
        $facture->nom = 'Martin';
        $facture->prenom = 'Paul';
        $facture->adresse = '2 rue Haute';
        $facture->codePostal = '69001';
        $facture->ville = 'Lyon';
        $facture->idPays = 'FR';
        $facture->facturation = false;
        $facture->dateReglement = new \DateTime('@1700000000');

        $this->factureRepository->save($facture);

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

        self::assertSame(['REF-A', 'REF-B', 'REF-C'], $this->references($this->factureRepository->getByEventId(42)));
        self::assertSame(['REF-A', 'REF-B', 'REF-C'], $this->references($this->factureRepository->getByEventId(42, 'societe', 'asc')));
        self::assertSame(['REF-C', 'REF-B', 'REF-A'], $this->references($this->factureRepository->getByEventId(42, 'reference', 'desc')));
        self::assertSame(['REF-B'], $this->references($this->factureRepository->getByEventId(42, 'date_facture', 'desc', 'Bet')));
        // La table est en utf8mb4_bin : le filtre est sensible à la casse
        self::assertSame([], $this->references($this->factureRepository->getByEventId(42, 'date_facture', 'desc', 'bet')));
        self::assertSame(['REF-C'], $this->references($this->factureRepository->getByEventId(42, 'date_facture', 'desc', 'REF-C')));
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

        self::assertSame(
            ['VIR-1', 'VIR-2'],
            array_map(static fn(Facture $facture): string => $facture->reference, $this->factureRepository->getPendingBankwires(42)),
        );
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

        $resultat = $this->factureRepository->getWithEventDataByReference('REF-PDF');

        self::assertInstanceOf(FactureAvecEvenement::class, $resultat);
        $facture = $resultat->facture;
        self::assertSame('REF-PDF', $facture->reference);
        self::assertSame('Acme', $facture->societe);
        self::assertSame('Dupont', $facture->nom);
        self::assertSame('Jeanne', $facture->prenom);
        self::assertSame('1 rue de la Paix', $facture->adresse);
        self::assertSame('75001', $facture->codePostal);
        self::assertSame('Paris', $facture->ville);
        self::assertSame('FR', $facture->idPays);
        self::assertSame(1_700_086_400, $facture->dateFacture?->getTimestamp());
        self::assertSame('Forum PHP 2026', $resultat->titreEvenement);
        self::assertTrue($resultat->prixAvecTva);

        self::assertNull($this->factureRepository->getWithEventDataByReference('INCONNUE'));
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
        foreach ($this->factureRepository->searchAllPastEventsInvoices('Acme') as $resultat) {
            $results[$resultat->facture->reference] = $resultat;
        }
        ksort($results);

        self::assertSame(['REF-S1', 'REF-S2', 'REF-S3'], array_keys($results));
        self::assertSame('Forum PHP 2026', $results['REF-S1']->titreEvenement);
        self::assertSame('Acme', $results['REF-S1']->facture->societe);
        self::assertEqualsWithDelta(250.0, $results['REF-S1']->facture->montant, 0.001);
        self::assertSame(1_700_000_000, $results['REF-S1']->facture->dateReglement?->getTimestamp());
    }

    /**
     * @param list<Facture> $factures
     *
     * @return list<string>
     */
    private function references(array $factures): array
    {
        return array_map(static fn(Facture $facture): string => $facture->reference, $factures);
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
