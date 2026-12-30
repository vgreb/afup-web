<?php

declare(strict_types=1);

namespace AppBundle\Association\SponsoringAnnuel;

use AppBundle\Association\Entity\SponsoringAnnuel;
use AppBundle\Doctrine\Type\UnixTimestampType;
use AppBundle\MembershipFee\Entity\Cotisation;

/**
 * Un sponsor annuel est membre pendant tout son sponsoring. Sa cotisation est alors en pause : les jours déjà payés
 * qui restaient au début du sponsoring sont reportés après sa fin.
 *
 * Exemple : cotisation jusqu'au 31/03/2027, sponsoring du 01/10/2026 au 30/09/2027 : membre jusqu'au 31/03/2028.
 */
final class CalculFinAdhesion
{
    /**
     * Renseigne la fin d'adhésion de chaque sponsoring d'une même entreprise.
     *
     * @param list<SponsoringAnnuel> $sponsorings
     * @param array<Cotisation> $cotisations
     *
     * @return list<SponsoringAnnuel> sponsorings dont la fin d'adhésion a changé
     */
    public static function appliquer(array $sponsorings, array $cotisations): array
    {
        usort($sponsorings, static fn(SponsoringAnnuel $a, SponsoringAnnuel $b): int => $a->dateDebut <=> $b->dateDebut);

        $modifies = [];
        $finAdhesion = null;
        $finSponsoring = null;
        foreach ($sponsorings as $sponsoring) {
            $debut = self::jour($sponsoring->dateDebut);
            $fin = self::jour($sponsoring->dateFin);
            $finPayee = self::finPayee($debut, $finAdhesion, $cotisations);

            // Deux sponsorings qui se chevauchent (renouvellement anticipé) : les jours communs ne comptent qu'une fois.
            $debutPause = $finSponsoring === null ? $debut : max($debut, $finSponsoring->modify('+1 day'));
            $finSponsoring = $finSponsoring === null ? $fin : max($fin, $finSponsoring);

            if ($debutPause > $fin) {
                $finAdhesion = max($fin, $finPayee ?? $fin);
            } elseif ($finPayee === null || $finPayee < $debutPause) {
                $finAdhesion = $fin;
            } else {
                // Du lendemain au lendemain, pour que le dernier jour d'un mois reste le dernier jour d'un mois.
                $finAdhesion = $finPayee->modify('+1 day')->add($debutPause->diff($fin->modify('+1 day')))->modify('-1 day');
            }

            $finDeJournee = $finAdhesion->setTime(23, 59, 59);
            if ($sponsoring->finAdhesion?->getTimestamp() !== $finDeJournee->getTimestamp()) {
                $sponsoring->finAdhesion = \DateTime::createFromImmutable($finDeJournee);
                $modifies[] = $sponsoring;
            }
        }

        return $modifies;
    }

    /**
     * Dernier jour déjà payé au début d'un sponsoring : adhésion du sponsoring précédent et cotisations commencées au plus tard ce jour-là,
     * avec celles payées d'avance à leur suite.
     *
     * @param array<Cotisation> $cotisations
     */
    private static function finPayee(\DateTimeImmutable $debut, ?\DateTimeImmutable $finPayee, array $cotisations): ?\DateTimeImmutable
    {
        usort($cotisations, static fn(Cotisation $a, Cotisation $b): int => $a->dateDebut <=> $b->dateDebut);

        foreach ($cotisations as $cotisation) {
            if ($cotisation->dateDebut === null || $cotisation->dateFin === null) {
                continue;
            }
            $debutCotisation = self::jour($cotisation->dateDebut);
            $payeeALaSuite = $finPayee !== null && $finPayee >= $debut && $debutCotisation <= $finPayee->modify('+1 day');
            if ($debutCotisation <= $debut || $payeeALaSuite) {
                $finPayee = max($finPayee ?? self::jour($cotisation->dateFin), self::jour($cotisation->dateFin));
            }
        }

        return $finPayee;
    }

    /**
     * Jour civil, à minuit : les dates lues en base sont déjà à l'heure de Paris.
     */
    private static function jour(\DateTimeInterface $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d'), new \DateTimeZone(UnixTimestampType::TIMEZONE));
    }
}
