<?php

declare(strict_types=1);

namespace AppBundle\MembershipFee\Entity\Repository;

use AppBundle\Association\Entity\SponsoringAnnuel;
use AppBundle\Association\MemberType;
use AppBundle\Controller\Admin\Membership\MembershipFeePayment;
use AppBundle\Doctrine\EntityRepository;
use AppBundle\MembershipFee\Entity\Cotisation;
use DateTime;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends EntityRepository<Cotisation>
 */
class CotisationRepository extends EntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Cotisation::class);
    }

    public function getMembershipStartingDate(MemberType $typePersonne, int $idPersonne): DateTime
    {
        return $this->getFinAdhesion($typePersonne, $idPersonne) ?? new DateTime();
    }

    /**
     * Fin d'adhésion d'un membre : la plus tardive entre sa dernière cotisation et ses sponsorings annuels commencés.
     */
    public function getFinAdhesion(MemberType $typePersonne, int $idPersonne): ?DateTime
    {
        $finCotisation = $this->getLatestByUserTypeAndId($typePersonne, $idPersonne)?->dateFin;
        if ($typePersonne !== MemberType::MemberCompany) {
            return $finCotisation;
        }

        $sponsoring = $this->getEntityManager()->createQueryBuilder()
            ->select('s')
            ->from(SponsoringAnnuel::class, 's')
            ->where('s.entreprise = :entreprise')
            ->andWhere('s.dateDebut <= CURRENT_DATE()')
            ->setParameter('entreprise', $idPersonne)
            ->orderBy('s.finAdhesion', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
        $finSponsoring = $sponsoring instanceof SponsoringAnnuel ? $sponsoring->finAdhesion : null;

        return max($finCotisation, $finSponsoring);
    }

    public function generateInvoiceNumber(): string
    {
        $result = $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->select('MAX(CAST(SUBSTRING_INDEX(numero_facture, \'-\', -1) AS UNSIGNED)) + 1 as number')
            ->from('afup_cotisations')
            ->where('LEFT(numero_facture, 4) = :date')
            ->orWhere('LEFT(numero_facture, 10) = :prefixed_date')
            ->setParameter('date', date('Y'))
            ->setParameter('prefixed_date', 'COTIS-' . date('Y'))
            ->executeQuery()
            ->fetchOne();

        return 'COTIS-' . date('Y') . '-' . (is_numeric($result) ? (int) $result : 1);
    }

    public function updatePayment(int $id, MembershipFeePayment $typeReglement, string $informationsReglement): bool
    {
        $cotisation = $this->find($id);
        if (!$cotisation instanceof Cotisation) {
            return false;
        }

        $cotisation->typeReglement = $typeReglement;
        $cotisation->informationsReglement = $informationsReglement;
        $this->save($cotisation);

        return true;
    }

    public function getLatestByUserTypeAndId(MemberType $typePersonne, int $idPersonne): ?Cotisation
    {
        return $this->findOneBy(
            ['typePersonne' => $typePersonne, 'idPersonne' => $idPersonne],
            ['dateFin' => 'DESC'],
        );
    }

    /**
     * @return Cotisation[]
     */
    public function getListByUserTypeAndId(MemberType $typePersonne, int $idPersonne): array
    {
        return $this->findBy(
            ['typePersonne' => $typePersonne, 'idPersonne' => $idPersonne],
            ['dateFin' => 'DESC'],
        );
    }
}
