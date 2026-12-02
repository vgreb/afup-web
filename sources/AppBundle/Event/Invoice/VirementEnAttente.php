<?php

declare(strict_types=1);

namespace AppBundle\Event\Invoice;

use AppBundle\Event\Entity\Facture;
use AppBundle\Event\Model\Ticket;

final readonly class VirementEnAttente
{
    /**
     * @param list<Ticket> $inscriptions
     */
    public function __construct(
        public Facture $facture,
        public array $inscriptions,
    ) {}
}
