<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Décision de l'UGP du 30/12/2026 : le « gestionnaire budgétaire » devient le
 * « responsable administratif et financier » (RAF). Seul le libellé change —
 * celui que voient les utilisateurs, dans les écrans, les exports et les
 * courriels.
 *
 * Le code `gestionnaire_budgetaire` ne bouge pas. Il n'apparaît nulle part
 * dans l'interface, il est référencé par les comptes déjà attribués, les
 * tests et la configuration des alertes : le renommer coûterait une migration
 * de données et une vingtaine de fichiers pour un gain nul côté utilisateur.
 *
 * `app:amorcer` ne sème le référentiel que sur une base vierge : sans cette
 * migration, les bases déjà en service garderaient l'ancien libellé.
 * Rejouable sans effet.
 */
final class Version20261230100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Le gestionnaire budgétaire devient responsable administratif et financier (RAF).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "UPDATE roles SET libelle = 'Responsable administratif et financier' WHERE code = 'gestionnaire_budgetaire'"
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "UPDATE roles SET libelle = 'Gestionnaire budgétaire' WHERE code = 'gestionnaire_budgetaire'"
        );
    }
}
