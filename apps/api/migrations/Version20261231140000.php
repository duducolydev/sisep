<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

/**
 * Décision du 31/12/2026 : un code comptable inconnu s'associe à une ligne du
 * PTBA depuis la fenêtre d'import, une fois pour toutes. Table des
 * correspondances et permission `budget.code_comptable.associer`, réservée au
 * responsable suivi-évaluation.
 *
 * Même catalogue que ReferentielApplicatif, appliqué à une base déjà en
 * service. La permission est sans effet sur une base neuve, rejouable sans effet.
 */
final class Version20261231140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Codes comptables associés à une ligne du PTBA depuis l\'import, et permission budget.code_comptable.associer.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE correspondances_comptables (
                id BIGINT UNSIGNED AUTO_INCREMENT NOT NULL,
                uuid CHAR(36) NOT NULL,
                code VARCHAR(5) NOT NULL,
                libelle_comptable VARCHAR(255) DEFAULT NULL,
                ligne_ptba LONGTEXT NOT NULL,
                cree_le DATETIME(3),
                modifie_le DATETIME(3),
                activite_id BIGINT UNSIGNED DEFAULT NULL,
                sous_activite_id BIGINT UNSIGNED DEFAULT NULL,
                associe_par_id BIGINT UNSIGNED NOT NULL,
                UNIQUE INDEX UNIQ_61B345BE77153098 (code),
                UNIQUE INDEX UNIQ_61B345BED17F50A6 (uuid),
                INDEX IDX_61B345BE9B0F88B1 (activite_id),
                INDEX IDX_61B345BEDB36FB82 (sous_activite_id),
                INDEX IDX_61B345BE276FAE2C (associe_par_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4',
        );
        $this->addSql('ALTER TABLE correspondances_comptables ADD CONSTRAINT FK_61B345BE9B0F88B1 FOREIGN KEY (activite_id) REFERENCES activites (id)');
        $this->addSql('ALTER TABLE correspondances_comptables ADD CONSTRAINT FK_61B345BEDB36FB82 FOREIGN KEY (sous_activite_id) REFERENCES sous_activites (id)');
        $this->addSql('ALTER TABLE correspondances_comptables ADD CONSTRAINT FK_61B345BE276FAE2C FOREIGN KEY (associe_par_id) REFERENCES utilisateurs (id)');
        $this->addSql('ALTER TABLE correspondances_comptables ADD CONSTRAINT chk_correspondance_cible CHECK ((activite_id IS NULL) <> (sous_activite_id IS NULL))');

        $libelle = "Associer un code comptable à une ligne du PTBA, à l'import des engagements";
        $this->addSql(
            'INSERT INTO permissions (uuid, code, groupe, libelle)
             SELECT ?, ?, ?, ? FROM DUAL
             WHERE EXISTS (SELECT 1 FROM roles WHERE code = \'responsable_suivi_evaluation\')
               AND NOT EXISTS (SELECT 1 FROM permissions WHERE code = ?)',
            [Uuid::v4()->toRfc4122(), 'budget.code_comptable.associer', 'budget', $libelle, 'budget.code_comptable.associer'],
        );
        $this->addSql(
            "INSERT INTO role_permissions (role_id, permission_id)
             SELECT r.id, p.id FROM roles r JOIN permissions p ON p.code = 'budget.code_comptable.associer'
             WHERE r.code = 'responsable_suivi_evaluation'
               AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id)",
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "DELETE rp FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id
             WHERE p.code = 'budget.code_comptable.associer'",
        );
        $this->addSql("DELETE FROM permissions WHERE code = 'budget.code_comptable.associer'");
        $this->addSql('DROP TABLE correspondances_comptables');
    }
}
