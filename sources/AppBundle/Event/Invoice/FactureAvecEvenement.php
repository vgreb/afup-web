<?php

declare(strict_types=1);

namespace AppBundle\Event\Invoice;

use AppBundle\Event\Entity\Facture;

final readonly class FactureAvecEvenement
{
    public function __construct(
        public Facture $facture,
        public ?string $titreEvenement,
        public bool $prixAvecTva,
    ) {}
}
