<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261203175455 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'create alert rules and their channels';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE "alert_rules" (last_fired_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, window_started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, window_hits INT NOT NULL, id UUID NOT NULL, trigger VARCHAR(30) NOT NULL, config JSONB NOT NULL, cooldown_seconds INT NOT NULL, enabled BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, service_id UUID NOT NULL, check_id UUID DEFAULT NULL, log_source_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_63C06ED7ED5CA9E6 ON "alert_rules" (service_id)');
        $this->addSql('CREATE INDEX IDX_63C06ED7709385E7 ON "alert_rules" (check_id)');
        $this->addSql('CREATE INDEX IDX_63C06ED7833E80EF ON "alert_rules" (log_source_id)');
        $this->addSql('CREATE TABLE "alert_rule_channels" (alert_rule_id UUID NOT NULL, notification_channel_id UUID NOT NULL, PRIMARY KEY (alert_rule_id, notification_channel_id))');
        $this->addSql('CREATE INDEX IDX_8FFAC895EA1DA493 ON "alert_rule_channels" (alert_rule_id)');
        $this->addSql('CREATE INDEX IDX_8FFAC89589870488 ON "alert_rule_channels" (notification_channel_id)');
        $this->addSql('ALTER TABLE "alert_rules" ADD CONSTRAINT FK_63C06ED7ED5CA9E6 FOREIGN KEY (service_id) REFERENCES "services" (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE "alert_rules" ADD CONSTRAINT FK_63C06ED7709385E7 FOREIGN KEY (check_id) REFERENCES "checks" (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE "alert_rules" ADD CONSTRAINT FK_63C06ED7833E80EF FOREIGN KEY (log_source_id) REFERENCES "log_sources" (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE "alert_rule_channels" ADD CONSTRAINT FK_8FFAC895EA1DA493 FOREIGN KEY (alert_rule_id) REFERENCES "alert_rules" (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE "alert_rule_channels" ADD CONSTRAINT FK_8FFAC89589870488 FOREIGN KEY (notification_channel_id) REFERENCES "notification_channels" (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "alert_rules" DROP CONSTRAINT FK_63C06ED7ED5CA9E6');
        $this->addSql('ALTER TABLE "alert_rules" DROP CONSTRAINT FK_63C06ED7709385E7');
        $this->addSql('ALTER TABLE "alert_rules" DROP CONSTRAINT FK_63C06ED7833E80EF');
        $this->addSql('ALTER TABLE "alert_rule_channels" DROP CONSTRAINT FK_8FFAC895EA1DA493');
        $this->addSql('ALTER TABLE "alert_rule_channels" DROP CONSTRAINT FK_8FFAC89589870488');
        $this->addSql('DROP TABLE "alert_rules"');
        $this->addSql('DROP TABLE "alert_rule_channels"');
    }
}
