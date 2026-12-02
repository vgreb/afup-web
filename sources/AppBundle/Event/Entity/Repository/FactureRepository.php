<?php

declare(strict_types=1);

namespace AppBundle\Event\Entity\Repository;

use AppBundle\Doctrine\EntityRepository;
use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Invoice\FactureAvecEvenement;
use AppBundle\Event\Model\Ticket;
use AppBundle\Event\Model\TicketAggregate;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends EntityRepository<Facture>
 */
final class FactureRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Facture::class);
    }

    public function getByReference(string $reference): ?Facture
    {
        return $this->find($reference);
    }

    public function getWithEventDataByReference(string $reference): ?FactureAvecEvenement
    {
        $resultats = $this->getWithEventData('WHERE f.reference = :reference', ['reference' => $reference]);

        return $resultats[0] ?? null;
    }

    /**
     * La table est en utf8mb4_bin : la recherche est sensible à la casse.
     *
     * @return list<FactureAvecEvenement>
     */
    public function searchAllPastEventsInvoices(string $search): array
    {
        return $this->getWithEventData(
            'WHERE f.reference LIKE :like
            OR f.informations_reglement LIKE :like
            OR f.email LIKE :like
            OR f.societe LIKE :like
            OR f.nom LIKE :like
            OR f.prenom LIKE :like
            OR f.autorisation LIKE :like
            OR f.transaction LIKE :like',
            ['like' => '%' . $search . '%'],
        );
    }

    /**
     * Factures réglées, en attente de règlement ou confirmées d'un évènement.
     *
     * @param 'date_facture'|'reference'|'societe'|'montant'|'etat'|'facturation' $sort
     * @param 'asc'|'desc' $direction
     *
     * @return list<Facture>
     */
    public function getByEventId(int $eventId, string $sort = 'date_facture', string $direction = 'desc', string $filter = ''): array
    {
        $queryBuilder = $this->createQueryBuilder('f')
            ->where('f.idForum = :idForum')
            ->andWhere('f.etat IN (:etats)')
            ->setParameter('idForum', $eventId)
            ->setParameter('etats', [Ticket::STATUS_PAID, Ticket::STATUS_WAITING, Ticket::STATUS_CONFIRMED])
            ->orderBy(match ($sort) {
                'reference' => 'f.reference',
                'societe' => 'f.societe',
                'montant' => 'f.montant',
                'etat' => 'f.etat',
                'facturation' => 'f.facturation',
                'date_facture' => 'f.dateFacture',
            }, $direction);

        if ($filter !== '') {
            // La table est en utf8mb4_bin : le filtre est sensible à la casse
            $queryBuilder
                ->andWhere('f.societe LIKE :filtre OR f.reference LIKE :filtre')
                ->setParameter('filtre', '%' . $filter . '%');
        }

        /** @var list<Facture> */
        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Factures réglées par virement et en attente de paiement, ayant au moins une inscription.
     *
     * @return list<Facture>
     */
    public function getPendingBankwires(int $eventId): array
    {
        $rsm = $this->createResultSetMappingBuilder('f');

        $query = $this->getEntityManager()->createNativeQuery(
            sprintf(
                'SELECT %s
                FROM afup_facturation_forum f
                WHERE f.id_forum = :idForum
                AND f.type_reglement = :typeReglement
                AND f.etat IN (:etats)
                AND EXISTS (
                    SELECT 1 FROM afup_inscription_forum i WHERE i.reference = f.reference
                )
                ORDER BY f.reference',
                $rsm->generateSelectClause(),
            ),
            $rsm,
        );
        $query->setParameters([
            'idForum' => $eventId,
            'typeReglement' => Ticket::PAYMENT_BANKWIRE,
            'etats' => [Ticket::STATUS_CREATED, Ticket::STATUS_WAITING],
        ]);

        /** @var list<Facture> */
        return $query->getResult();
    }

    /**
     * Complète les agrégats d'inscriptions produits par TicketRepository avec leur facture.
     *
     * @param array<TicketAggregate> $ticketAggregates
     *
     * @return list<TicketAggregate>
     */
    public function enrichTicketAggregates(array $ticketAggregates): array
    {
        $references = array_values(array_unique(array_map(
            static fn(TicketAggregate $ticketAggregate): string => (string) $ticketAggregate->ticket->getReference(),
            $ticketAggregates,
        )));

        $factures = [];
        if ($references !== []) {
            foreach ($this->findBy(['reference' => $references]) as $facture) {
                $factures[$facture->reference] = $facture;
            }
        }

        $enriched = [];
        foreach ($ticketAggregates as $ticketAggregate) {
            $enriched[] = new TicketAggregate(
                $ticketAggregate->ticket,
                $ticketAggregate->ticketType,
                $factures[(string) $ticketAggregate->ticket->getReference()] ?? null,
                $ticketAggregate->lastSubscription,
            );
        }

        return $enriched;
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return list<FactureAvecEvenement>
     */
    private function getWithEventData(string $where, array $parameters): array
    {
        $rsm = $this->createResultSetMappingBuilder('f');
        $rsm->addScalarResult('titre_evenement', 'titreEvenement');
        $rsm->addScalarResult('prix_avec_tva', 'prixAvecTva', 'boolean');

        $query = $this->getEntityManager()->createNativeQuery(
            sprintf(
                'SELECT %s, evenement.titre AS titre_evenement, evenement.has_prices_defined_with_vat AS prix_avec_tva
                FROM afup_facturation_forum f
                LEFT JOIN afup_forum evenement ON evenement.id = f.id_forum
                %s',
                $rsm->generateSelectClause(),
                $where,
            ),
            $rsm,
        );
        $query->setParameters($parameters);

        /** @var list<array{0: Facture, titreEvenement: ?string, prixAvecTva: ?bool}> $lignes */
        $lignes = $query->getResult();

        $resultats = [];
        foreach ($lignes as $ligne) {
            $resultats[] = new FactureAvecEvenement($ligne[0], $ligne['titreEvenement'], (bool) $ligne['prixAvecTva']);
        }

        return $resultats;
    }
}
