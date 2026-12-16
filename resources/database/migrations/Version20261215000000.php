<?php

declare(strict_types=1);

namespace Ladecadanse\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Colonne `bot_monitor.honeypot_at` : date du dernier passage de l'IP par le lien piège.
 *
 * `last_seen` ne convient pas, il avance à chaque page vue. `BotMonitor::recordHoneypot()`
 * renseigne la colonne, `BotMonitor::isBlocked()` la lit (drapeau `HONEYPOT_BLOCKING_ENABLED`).
 *
 * Les lignes déjà piégées gardent `NULL` : leur `last_seen` ne dit pas quand le piège a joué,
 * et le reprendre bloquerait des robots piégés avant une correction de `robots.txt`.
 *
 * À passer avant la mise en ligne du code : sans la colonne, le piège n'enregistre plus rien
 * et chaque page vue écrit un warning. `bot_monitor` est en InnoDB, l'ajout est instantané.
 */
final class Version20261215000000 extends AbstractMigration
{
    use MigrationDefaults;

    public function getDescription(): string
    {
        return 'bot_monitor.honeypot_at, date du dernier passage par le lien piège';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE `bot_monitor`
              ADD COLUMN `honeypot_at` DATETIME NULL DEFAULT NULL
                COMMENT 'dernier passage par le lien piège ; NULL = jamais, ou avant la colonne'
                AFTER `honeypot_triggered`
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `bot_monitor` DROP COLUMN `honeypot_at`');
    }
}
