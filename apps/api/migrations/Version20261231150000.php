<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Décision du 31/12/2026 : les lignes d'un extrait de la comptabilité
 * s'ajustent une à une depuis la fenêtre d'import (déduire un montant négatif,
 * revoir un rapprochement, écarter une ligne vide, corriger une valeur). La
 * décision est retenue sur la ligne d'origine, pour se rejouer à l'import
 * suivant. Aucune permission nouvelle : `budget.ecriture.corriger`.
 */
final class Version20261231150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajustements ligne par ligne à l\'import des engagements.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE ajustements_import (
                id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
                uuid CHAR(36) NOT NULL,
                empreinte VARCHAR(40) NOT NULL,
                rang INT UNSIGNED NOT NULL,
                origine JSON NOT NULL,
                action VARCHAR(20) NOT NULL,
                resume LONGTEXT NOT NULL,
                motif LONGTEXT DEFAULT NULL,
                valeurs JSON NOT NULL,
                cree_le DATETIME(3),
                modifie_le DATETIME(3),
                activite_id BIGINT UNSIGNED DEFAULT NULL,
                sous_activite_id BIGINT UNSIGNED DEFAULT NULL,
                engagement_origine_id BIGINT UNSIGNED DEFAULT NULL,
                engagement_remplacant_id BIGINT UNSIGNED DEFAULT NULL,
                ajuste_par_id BIGINT UNSIGNED NOT NULL,
                UNIQUE INDEX UNIQ_529B2377D17F50A6 (uuid),
                UNIQUE INDEX uniq_ajustement_ligne (empreinte, rang),
                INDEX IDX_529B23779B0F88B1 (activite_id),
                INDEX IDX_529B2377DB36FB82 (sous_activite_id),
                INDEX IDX_529B2377CDEAE73B (engagement_origine_id),
                INDEX IDX_529B2377CDB1058E (engagement_remplacant_id),
                INDEX IDX_529B23779BE0834B (ajuste_par_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql('ALTER TABLE ajustements_import ADD CONSTRAINT FK_529B23779B0F88B1 FOREIGN KEY (activite_id) REFERENCES activites (id)');
        $this->addSql('ALTER TABLE ajustements_import ADD CONSTRAINT FK_529B2377DB36FB82 FOREIGN KEY (sous_activite_id) REFERENCES sous_activites (id)');
        $this->addSql('ALTER TABLE ajustements_import ADD CONSTRAINT FK_529B2377CDEAE73B FOREIGN KEY (engagement_origine_id) REFERENCES engagements (id)');
        $this->addSql('ALTER TABLE ajustements_import ADD CONSTRAINT FK_529B2377CDB1058E FOREIGN KEY (engagement_remplacant_id) REFERENCES engagements (id)');
        $this->addSql('ALTER TABLE ajustements_import ADD CONSTRAINT FK_529B23779BE0834B FOREIGN KEY (ajuste_par_id) REFERENCES utilisateurs (id)');
        $this->addSql("ALTER TABLE ajustements_import ADD CONSTRAINT chk_ajustement_action CHECK (action IN ('ecarter', 'separer', 'apparier', 'modifier', 'deduire', 'retire'))");
        $this->addSql("ALTER TABLE ajustements_import ADD CONSTRAINT chk_ajustement_deduction CHECK ((action = 'deduire') = (engagement_origine_id IS NOT NULL))");
        $this->addSql('ALTER TABLE ajustements_import ADD CONSTRAINT chk_ajustement_cible CHECK (activite_id IS NULL OR sous_activite_id IS NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ajustements_import');
    }
}
