<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Date de fin d'adhésion apportée par chaque sponsoring annuel, en timestamp comme afup_cotisations.date_fin.
 * Reprise : le dernier jour du sponsoring. Les mois de cotisation à reporter sont ajoutés par update-company-member-state.
 */
final class SponsoringAnnuelFinAdhesion extends AbstractMigration
{
    public function up(): void
    {
        $this->table('afup_sponsoring_annuel')
            ->addColumn('fin_adhesion', 'integer', ['null' => true, 'after' => 'date_fin'])
            ->update();

        foreach ($this->fetchAll('SELECT id, date_fin FROM afup_sponsoring_annuel') as $sponsoring) {
            $fin = new DateTimeImmutable($sponsoring['date_fin'] . ' 23:59:59', new DateTimeZone('Europe/Paris'));
            $this->execute(sprintf('UPDATE afup_sponsoring_annuel SET fin_adhesion = %d WHERE id = %d', $fin->getTimestamp(), $sponsoring['id']));
        }
    }

    public function down(): void
    {
        $this->table('afup_sponsoring_annuel')->removeColumn('fin_adhesion')->update();
    }
}
