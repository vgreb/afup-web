<?php

declare(strict_types=1);

namespace AppBundle\Event\Entity;

use Afup\Site\Utils\Pays;
use AppBundle\Doctrine\Type\UnixTimestampType;
use AppBundle\Event\Entity\Repository\FactureRepository;
use AppBundle\Event\Model\Ticket;
use AppBundle\Event\Validator\Constraints as AfupAssert;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Facture d'une commande de places pour un évènement : toutes les inscriptions
 * d'une même commande partagent sa référence.
 */
#[ORM\Entity(repositoryClass: FactureRepository::class)]
#[ORM\Table(name: 'afup_facturation_forum')]
class Facture
{
    #[ORM\Id]
    #[ORM\Column(length: 255)]
    public string $reference = '';

    #[ORM\Column(type: 'float', nullable: false)]
    public float $montant = 0.0;

    #[ORM\Column(name: 'date_reglement', type: UnixTimestampType::NAME, nullable: true)]
    public ?\DateTime $dateReglement = null;

    #[ORM\Column(name: 'type_reglement', nullable: false)]
    public int $typeReglement = 0;

    #[ORM\Column(name: 'informations_reglement', length: 255, nullable: true)]
    public ?string $informationsReglement = null;

    #[Assert\Email]
    #[ORM\Column(length: 100, nullable: false)]
    public string $email = '';

    #[ORM\Column(length: 40, nullable: true)]
    public ?string $societe = null;

    #[Assert\NotBlank]
    #[ORM\Column(length: 40, nullable: true)]
    public ?string $nom = null;

    #[Assert\NotBlank]
    #[ORM\Column(length: 40, nullable: true)]
    public ?string $prenom = null;

    #[Assert\NotBlank]
    #[ORM\Column(type: 'text', nullable: false)]
    public string $adresse = '';

    #[Assert\NotBlank]
    #[ORM\Column(name: 'code_postal', length: 10, nullable: false)]
    public string $codePostal = '';

    #[Assert\NotBlank]
    #[ORM\Column(length: 50, nullable: false)]
    public string $ville = '';

    #[Assert\NotBlank]
    #[ORM\Column(name: 'id_pays', length: 2, nullable: false)]
    public string $idPays = Pays::DEFAULT_ID;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $autorisation = null;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $transaction = null;

    #[ORM\Column(nullable: false)]
    public int $etat = 0;

    #[ORM\Column(nullable: false)]
    public bool $facturation = false;

    #[ORM\Column(name: 'id_forum', nullable: false)]
    public int $idForum = 0;

    #[ORM\Column(name: 'date_facture', type: UnixTimestampType::NAME, nullable: true)]
    public ?\DateTime $dateFacture = null;

    /**
     * Inscriptions saisies avec la commande, avant leur enregistrement (non persistées ici).
     *
     * @var array<Ticket>
     */
    #[Assert\Valid]
    #[AfupAssert\CorporateMember(groups: ['corporate'])]
    #[AfupAssert\TicketsCfpSubmitter]
    #[AfupAssert\EarlyBirdTicket]
    public array $inscriptions = [];

    public function estGratuite(): bool
    {
        return $this->montant === 0.0;
    }

    /**
     * @throws \RuntimeException
     */
    public function getLibelle(): string
    {
        $libelle = $this->societe ?? $this->nom ?? null;
        if (!$libelle) {
            throw new \RuntimeException('Could not generate label');
        }

        return $libelle;
    }
}
