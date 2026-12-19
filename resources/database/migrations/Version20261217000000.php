<?php

declare(strict_types=1);

namespace Ladecadanse\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Colonne `bot_monitor.crawler_verified` : l'adresse appartient-elle bien au moteur que son
 * User-Agent annonce (Google, Bing), d'après une double résolution DNS ?
 *
 * `BotMonitor::verdict()` la renseigne la première fois qu'un tel robot dépasse le débit
 * permis (drapeau `RATE_LIMIT_ENABLED`), puis la relit : la résolution ne se refait pas à
 * chaque page. `NULL` = jamais vérifiée.
 *
 * À passer avant la mise en ligne du code : sans la colonne, la lecture du verdict échoue dès
 * qu'un des deux refus est actif (`HONEYPOT_BLOCKING_ENABLED`, `RATE_LIMIT_ENABLED`), la page
 * est servie sans refus et chaque page vue écrit un warning. `bot_monitor` est en InnoDB,
 * l'ajout est instantané.
 */
final class Version20261217000000 extends AbstractMigration
{
    use MigrationDefaults;

    public function getDescription(): string
    {
        return 'bot_monitor.crawler_verified, robot de moteur vérifié par DNS';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE `bot_monitor`
              ADD COLUMN `crawler_verified` TINYINT(1) NULL DEFAULT NULL
                COMMENT 'adresse confirmée par DNS pour le moteur annoncé ; NULL = jamais vérifiée'
                AFTER `is_crawler_detect`
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `bot_monitor` DROP COLUMN `crawler_verified`');
    }
}
