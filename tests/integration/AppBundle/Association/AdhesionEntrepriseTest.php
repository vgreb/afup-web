<?php

declare(strict_types=1);

namespace AppBundle\IntegrationTests\Association;

use Afup\Tests\Support\IntegrationTestCase;
use AppBundle\AssembleeGenerale\Entity\Repository\PresenceRepository;
use AppBundle\Association\Entity\CompanyMember;
use AppBundle\Association\Entity\Repository\CompanyMemberRepository;
use AppBundle\Association\MemberType;
use AppBundle\Association\Model\Repository\UserRepository;
use AppBundle\Association\Model\User;
use AppBundle\Event\Entity\Repository\InscriptionRepository;
use AppBundle\Event\Model\Event;
use AppBundle\Veille\Entity\Repository\NewsletterInscriptionRepository;
use Doctrine\DBAL\Connection;

/**
 * Date de fin d'adhésion d'une entreprise et de ses personnes rattachées, partout où elle est lue.
 */
final class AdhesionEntrepriseTest extends IntegrationTestCase
{
    private const int ENTREPRISE = 10;
    private const int SALARIE = 20;
    private const int PARTICULIER = 21;
    private const int EVENEMENT = 30;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = self::getContainer()->get(Connection::class);
        $this->connection->insert('afup_personnes_morales', [
            'id' => self::ENTREPRISE, 'raison_sociale' => 'Acme', 'adresse' => '', 'etat' => 1, 'max_members' => 3,
            'logo_url' => 'acme.png', 'public_profile_enabled' => 1,
        ]);
        foreach ([self::SALARIE => self::ENTREPRISE, self::PARTICULIER => 0] as $id => $entrepriseId) {
            $this->connection->insert('afup_personnes_physiques', [
                'id' => $id, 'id_personne_morale' => $entrepriseId, 'login' => 'user' . $id, 'mot_de_passe' => '',
                'nom' => 'Nom' . $id, 'prenom' => 'Prénom', 'email' => 'user' . $id . '@example.com', 'adresse' => '',
                'code_postal' => '', 'ville' => '', 'roles' => '[]', 'etat' => 1,
            ]);
            $this->connection->insert('afup_techletter_subscriptions', ['user_id' => $id, 'subscription_date' => '2020-01-01 00:00:00']);
        }
        $this->inscrire('BILLET-ENTREPRISE', 'inconnu@example.com', MemberType::MemberCompany, self::ENTREPRISE);
        $this->inscrire('BILLET-SALARIE', 'user20@example.com');
    }

    public function testLaCotisationDeLEntrepriseVautPourSesPersonnesRattachees(): void
    {
        $fin = new \DateTimeImmutable('+15 days 12:00');
        $this->cotiser(MemberType::MemberCompany, self::ENTREPRISE, new \DateTimeImmutable('-1 year'), $fin);

        $this->assertFinAdhesion($fin);
        self::assertTrue($this->entreprise()->hasUpToDateMembershipFee());
        self::assertSame(['Acme'], $this->annuaire());
        self::assertSame(['user20@example.com'], $this->abonnesVeille());
        self::assertSame([self::SALARIE], $this->votants());
        self::assertSame([self::SALARIE], $this->finissantLe($fin, MemberType::MemberCompany));
        self::assertSame([], $this->finissantLe($fin, MemberType::MemberPhysical));
    }

    public function testUneCotisationExpireeNeVautPlusRien(): void
    {
        $fin = new \DateTimeImmutable('-30 days 12:00');
        $this->cotiser(MemberType::MemberCompany, self::ENTREPRISE, new \DateTimeImmutable('-1 year'), $fin);

        $this->assertFinAdhesion($fin);
        self::assertFalse($this->entreprise()->hasUpToDateMembershipFee());
        self::assertSame([], $this->annuaire());
        self::assertSame([], $this->abonnesVeille());
        self::assertSame([], $this->votants());
    }

    public function testSansCotisationIlNyAPasDeDateDeFin(): void
    {
        $this->assertFinAdhesion(null);
        self::assertSame([], $this->annuaire());
        self::assertSame([], $this->abonnesVeille());
        self::assertSame([], $this->votants());
    }

    public function testLaCotisationDUnParticulierNeVautQuePourLui(): void
    {
        $fin = new \DateTimeImmutable('+15 days 12:00');
        $this->cotiser(MemberType::MemberPhysical, self::PARTICULIER, new \DateTimeImmutable('-1 year'), $fin);

        self::assertSame($fin->getTimestamp(), $this->utilisateur(self::PARTICULIER)->getLastSubscription()?->getTimestamp());
        $this->assertFinAdhesion(null);
        self::assertSame(['user21@example.com'], $this->abonnesVeille());
        self::assertSame([self::PARTICULIER], $this->votants());
        self::assertSame([self::PARTICULIER], $this->finissantLe($fin, MemberType::MemberPhysical));
        self::assertSame([], $this->finissantLe($fin, MemberType::MemberCompany));
    }

    /**
     * Même date pour l'entreprise, son salarié, et les billets de l'une et de l'autre.
     */
    private function assertFinAdhesion(?\DateTimeImmutable $fin): void
    {
        $attendu = $fin?->getTimestamp();
        self::assertSame($attendu, $this->entreprise()->lastSubscription?->getTimestamp(), 'entreprise');
        self::assertSame($attendu, $this->utilisateur(self::SALARIE)->getLastSubscription()?->getTimestamp(), 'salarié');

        $evenement = new Event()->setId(self::EVENEMENT);
        $billets = self::getContainer()->get(InscriptionRepository::class)->getByEventWithAll($evenement, null, null, null);
        self::assertCount(2, $billets);
        foreach ($billets as $billet) {
            self::assertSame($attendu, $billet->lastSubscription?->getTimestamp(), (string) $billet->ticket->reference);
        }
    }

    private function entreprise(): CompanyMember
    {
        $entreprise = self::getContainer()->get(CompanyMemberRepository::class)->findWithLastSubscription(self::ENTREPRISE);
        self::assertInstanceOf(CompanyMember::class, $entreprise);

        return $entreprise;
    }

    private function utilisateur(int $id): User
    {
        return self::getContainer()->get(UserRepository::class)->loadUserByUsername('user' . $id);
    }

    /**
     * @return list<string>
     */
    private function annuaire(): array
    {
        return array_map(
            static fn(CompanyMember $entreprise): string => $entreprise->companyName,
            self::getContainer()->get(CompanyMemberRepository::class)->findDisplayableCompanies(),
        );
    }

    /**
     * @return list<string>
     */
    private function abonnesVeille(): array
    {
        $repository = self::getContainer()->get(NewsletterInscriptionRepository::class);
        $emails = array_column($repository->getSubscribedEmails(), 'email');
        self::assertSame($emails, array_column($repository->getAllSubscriptionsWithUser(), 'email'));

        return $emails;
    }

    /**
     * @return list<int>
     */
    private function votants(): array
    {
        return array_values(self::getContainer()->get(PresenceRepository::class)->getValidAttendeeIds(new \DateTimeImmutable()));
    }

    /**
     * @return list<int>
     */
    private function finissantLe(\DateTimeImmutable $jour, MemberType $type): array
    {
        $ids = [];
        foreach (self::getContainer()->get(UserRepository::class)->getUsersByEndOfMembership($jour, $type) as $user) {
            $ids[] = $user->getId();
        }

        return $ids;
    }

    private function cotiser(MemberType $type, int $id, \DateTimeImmutable $debut, \DateTimeImmutable $fin, float $montant = 150): void
    {
        $this->connection->insert('afup_cotisations', [
            'type_personne' => $type->value, 'id_personne' => $id, 'montant' => $montant,
            'date_debut' => $debut->getTimestamp(), 'date_fin' => $fin->getTimestamp(),
        ]);
    }

    private function inscrire(string $reference, string $email, ?MemberType $type = null, ?int $membreId = null): void
    {
        $this->connection->insert('afup_inscription_forum', [
            'reference' => $reference, 'email' => $email, 'nom' => $reference, 'prenom' => '', 'id_forum' => self::EVENEMENT,
            'date' => time(), 'member_type' => $type?->value, 'id_member' => $membreId,
        ]);
    }
}
