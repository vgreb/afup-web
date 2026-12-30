<?php

declare(strict_types=1);

namespace AppBundle\Tests\Association\SponsoringAnnuel;

use AppBundle\Association\Entity\CompanyMember;
use AppBundle\Association\Entity\SponsoringAnnuel;
use AppBundle\Association\Enum\NiveauSponsoring;
use AppBundle\Association\SponsoringAnnuel\CalculFinAdhesion;
use AppBundle\MembershipFee\Entity\Cotisation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CalculFinAdhesionTest extends TestCase
{
    /**
     * @param list<array{string, string}> $sponsorings
     * @param list<array{string, string}> $cotisations
     * @param list<string> $attendu fin d'adhésion par sponsoring, dans le même ordre
     */
    #[DataProvider('situations')]
    public function testFinAdhesion(array $sponsorings, array $cotisations, array $attendu): void
    {
        $sponsorings = self::sponsorings($sponsorings);
        CalculFinAdhesion::appliquer($sponsorings, self::cotisations($cotisations));

        self::assertSame(
            array_map(static fn(string $jour): string => $jour . ' 23:59:59 Europe/Paris', $attendu),
            array_map(static fn(SponsoringAnnuel $sponsoring): ?string => $sponsoring->finAdhesion?->format('Y-m-d H:i:s e'), $sponsorings),
        );
    }

    /**
     * @return iterable<string, array{list<array{string, string}>, list<array{string, string}>, list<string>}>
     */
    public static function situations(): iterable
    {
        $annee = ['2026-10-01', '2027-09-30'];
        $suivante = ['2027-10-01', '2028-09-30'];
        $acme = ['2026-04-01', '2027-03-31'];

        yield 'mois non consommés ajoutés après' => [[$annee], [$acme], ['2028-03-31']];
        yield 'sans cotisation' => [[$annee], [], ['2027-09-30']];
        yield 'cotisation expirée avant le sponsoring' => [[$annee], [['2025-04-01', '2026-03-31']], ['2027-09-30']];
        yield 'cotisation finie la veille du sponsoring' => [[$annee], [['2025-10-01', '2026-09-30']], ['2027-09-30']];
        yield 'un seul jour restant' => [[$annee], [['2025-10-02', '2026-10-01']], ['2027-10-01']];
        yield 'sponsoring renouvelé : reportés une seconde fois' => [[$annee, $suivante], [$acme], ['2028-03-31', '2029-03-31']];
        yield 'renouvelé, dans le désordre' => [[$suivante, $annee], [$acme], ['2029-03-31', '2028-03-31']];
        yield 'renouvelé, sans cotisation' => [[$annee, $suivante], [], ['2027-09-30', '2028-09-30']];
        yield 'renouvellement anticipé : jours communs comptés une fois' => [
            [$annee, ['2027-09-01', '2028-08-31']], [$acme], ['2028-03-31', '2029-02-28'],
        ];
        yield 'cotisation payée d\'avance avant le sponsoring' => [[$annee], [$acme, ['2027-04-01', '2028-03-31']], ['2029-03-31']];
        yield 'cotisation prise pendant le sponsoring, à la suite de l\'adhésion' => [[$annee], [$acme, ['2028-04-01', '2029-03-31']], ['2028-03-31']];
        yield 'puis sponsoring renouvelé' => [
            [$annee, $suivante], [$acme, ['2028-04-01', '2029-03-31']], ['2028-03-31', '2030-03-31'],
        ];
        yield 'cotisation commençant le même jour que le sponsoring' => [[$annee], [['2026-10-01', '2027-09-30']], ['2028-09-30']];
        yield 'cotisation payée d\'avance commençant le même jour' => [
            [$annee], [['2025-10-01', '2026-09-30'], ['2026-10-01', '2027-09-30']], ['2028-09-30'],
        ];
        yield 'cotisation prise pendant le sponsoring, puis renouvellement le même jour' => [
            [$annee, $suivante], [['2027-10-01', '2028-09-30']], ['2027-09-30', '2029-09-30'],
        ];
        yield 'année bissextile' => [[['2027-03-01', '2028-02-29']], [['2026-09-01', '2027-08-31']], ['2028-08-31']];
    }

    public function testSeulsLesSponsoringsModifiesSontRendus(): void
    {
        $sponsorings = self::sponsorings([['2026-10-01', '2027-09-30']]);
        $cotisations = self::cotisations([['2026-04-01', '2027-03-31']]);

        self::assertSame($sponsorings, CalculFinAdhesion::appliquer($sponsorings, $cotisations));
        self::assertSame([], CalculFinAdhesion::appliquer($sponsorings, $cotisations));

        $sponsorings[0]->dateFin = new \DateTimeImmutable('2027-12-31');
        self::assertSame($sponsorings, CalculFinAdhesion::appliquer($sponsorings, $cotisations));
        self::assertSame('2028-06-30', $sponsorings[0]->finAdhesion?->format('Y-m-d'));
    }

    /**
     * @param list<array{string, string}> $periodes
     *
     * @return list<SponsoringAnnuel>
     */
    private static function sponsorings(array $periodes): array
    {
        return array_map(static fn(array $periode): SponsoringAnnuel => new SponsoringAnnuel(
            new CompanyMember(),
            NiveauSponsoring::Chocolat,
            new \DateTimeImmutable($periode[0]),
            new \DateTimeImmutable($periode[1]),
        ), $periodes);
    }

    /**
     * @param list<array{string, string}> $periodes
     *
     * @return list<Cotisation>
     */
    private static function cotisations(array $periodes): array
    {
        return array_map(static function (array $periode): Cotisation {
            $cotisation = new Cotisation();
            $cotisation->dateDebut = new \DateTime($periode[0], new \DateTimeZone('Europe/Paris'));
            $cotisation->dateFin = new \DateTime($periode[1] . ' 23:59:59', new \DateTimeZone('Europe/Paris'));

            return $cotisation;
        }, $periodes);
    }
}
