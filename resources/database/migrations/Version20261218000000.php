<?php

declare(strict_types=1);

namespace Ladecadanse\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Table `event_source` : où un lieu ou un organisateur publie ses événements (site, Facebook,
 * OpenAgenda, flux iCal…). Données internes, réservées à l'équipe éditoriale (#313).
 *
 * Une source appartient soit à un lieu, soit à un organisateur : deux clés étrangères nullables
 * plutôt qu'un couple `entity_type`/`entity_id`, pour qu'InnoDB tienne l'intégrité, et un CHECK
 * qui exige exactement l'une des deux. Premières clés étrangères du schéma : leurs colonnes
 * reprennent à l'identique le type de la clé visée, `smallint unsigned` pour `lieu.idLieu`,
 * `mediumint` signé pour `organisateur.idOrganisateur`.
 *
 * `platform` est un varchar et non un ENUM : la liste vit dans `EventSourcePlatform`, et lui
 * ajouter une valeur ne demande pas de migration.
 *
 * `priority` ordonne les sources d'une même entité : 1 pour la principale, 2 pour la suivante…
 * Deux sources de même rang restent permises, l'id les départage. Les index des propriétaires
 * la suivent, pour lire les sources d'une fiche déjà triées.
 *
 * À passer avant la mise en ligne du code : création d'une table vide, que l'ancien code ignore.
 */
final class Version20261218000000 extends AbstractMigration
{
    use MigrationDefaults;

    public function getDescription(): string
    {
        return 'Table event_source, où chaque lieu ou organisateur publie ses événements';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE `event_source` (
              `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
              `lieu_id` smallint(5) unsigned NULL DEFAULT NULL,
              `organisateur_id` mediumint(9) NULL DEFAULT NULL,
              `priority` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT '1 = source principale',
              `url` varchar(255) NOT NULL,
              `platform` varchar(20) NOT NULL DEFAULT 'website' COMMENT 'valeur de EventSourcePlatform',
              `note` varchar(255) NULL DEFAULT NULL,
              `last_checked_at` datetime NULL DEFAULT NULL COMMENT 'dernier passage de l''équipe ou d''un import ; NULL = jamais',
              `created` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `es_lieu_id` (`lieu_id`, `priority`),
              KEY `es_organisateur_id` (`organisateur_id`, `priority`),
              KEY `es_last_checked_at` (`last_checked_at`),
              CONSTRAINT `es_fk_lieu` FOREIGN KEY (`lieu_id`) REFERENCES `lieu` (`idLieu`) ON DELETE CASCADE,
              CONSTRAINT `es_fk_organisateur` FOREIGN KEY (`organisateur_id`) REFERENCES `organisateur` (`idOrganisateur`) ON DELETE CASCADE,
              CONSTRAINT `es_one_owner` CHECK ((`lieu_id` IS NULL) <> (`organisateur_id` IS NULL))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE `event_source`');
    }
}
