<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Paramètres des alertes d'exécution budgétaire par trimestre (demande de
 * l'UGP du 31/12/2026).
 *
 * `RetardsTrimestriels` retombe sur ses valeurs par défaut quand le paramètre
 * est absent, comme tous les seuils depuis le § 5.3 : les alertes partiraient
 * donc sans cette migration. Mais /admin/parametres ne liste que ce qui est en
 * base, et un seuil que la coordination ne voit pas est un seuil qu'elle ne
 * peut pas régler — c'est précisément ce que le P6 refusait.
 *
 * `ON DUPLICATE KEY UPDATE` ne fait rien quand le paramètre existe
 * déjà : la migration est rejouable, et elle n'écrase pas un seuil que la
 * coordination aurait réglé avant de l'appliquer.
 *
 * Sur une base neuve, elle n'insère rien : `app:amorcer` y sème tout le
 * référentiel, ces trois paramètres compris, et s'arrêtait sur un doublon
 * quand la migration les avait posés avant lui. « Neuve » s'entend comme pour
 * lui : aucune permission en base.
 */
final class Version20261231090000 extends AbstractMigration
{
    private const PARAMETRES = [
        ['alertes.trimestre_jours', '30,7,0', "Jours restants avant la fin du trimestre déclenchant une alerte d'exécution budgétaire"],
        ['alertes.trimestre_seuil_depense', '-0.20', 'Écart consommation du trimestre / part du trimestre écoulée en-deçà duquel la dépense est jugée trop faible'],
        ['alertes.trimestre_reste_minimum', '1000000', "Reliquat minimal (FCFA) d'engagements non décaissés signalé en fin de trimestre"],
    ];

    public function getDescription(): string
    {
        return "Seuils des alertes d'exécution budgétaire trimestrielle, réglables depuis l'administration.";
    }

    public function up(Schema $schema): void
    {
        foreach (self::PARAMETRES as [$code, $valeur, $description]) {
            $this->addSql(
                'INSERT INTO parametres (code, valeur, description)
                 SELECT :code, :valeur, :description FROM DUAL
                 WHERE EXISTS (SELECT 1 FROM permissions)
                 ON DUPLICATE KEY UPDATE code = parametres.code',
                ['code' => $code, 'valeur' => $valeur, 'description' => $description],
            );
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::PARAMETRES as [$code]) {
            $this->addSql('DELETE FROM parametres WHERE code = :code', ['code' => $code]);
        }
    }
}
