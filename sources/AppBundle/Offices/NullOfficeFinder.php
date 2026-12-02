<?php

declare(strict_types=1);

namespace AppBundle\Offices;

use AppBundle\Association\Model\User;
use AppBundle\Event\Entity\Facture;

class NullOfficeFinder extends OfficeFinder
{
    #[\Override]
    public function findOffice(Facture $facture, ?User $user = null): ?string
    {
        return null;
    }
}
