<?php

declare(strict_types=1);

namespace AppBundle\Association\SponsoringAnnuel;

use AppBundle\Association\Entity\CompanyMember;
use AppBundle\Association\Entity\Repository\SponsoringAnnuelRepository;
use AppBundle\Association\MemberType;
use AppBundle\MembershipFee\Entity\Repository\CotisationRepository;

/**
 * Tient à jour la fin d'adhésion apportée par les sponsorings annuels : voir CalculFinAdhesion.
 */
final readonly class AdhesionSponsors
{
    public function __construct(
        private SponsoringAnnuelRepository $sponsoringAnnuelRepository,
        private CotisationRepository $cotisationRepository,
    ) {}

    /**
     * À appeler quand un sponsoring de l'entreprise est ajouté, modifié ou supprimé.
     */
    public function recalculer(CompanyMember $entreprise): void
    {
        $modifies = CalculFinAdhesion::appliquer(
            $this->sponsoringAnnuelRepository->findByEntreprise($entreprise),
            $this->cotisationRepository->getListByUserTypeAndId(MemberType::MemberCompany, $entreprise->id),
        );
        foreach ($modifies as $sponsoring) {
            $this->sponsoringAnnuelRepository->save($sponsoring);
        }
    }

    /**
     * Prend en compte les cotisations ajoutées, modifiées ou supprimées depuis le dernier calcul.
     */
    public function recalculerTout(): void
    {
        $entreprises = [];
        foreach ($this->sponsoringAnnuelRepository->findAll() as $sponsoring) {
            $entreprises[$sponsoring->entreprise->id] = $sponsoring->entreprise;
        }
        foreach ($entreprises as $entreprise) {
            $this->recalculer($entreprise);
        }
    }
}
