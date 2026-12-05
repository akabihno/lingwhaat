<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205190000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Remove obsolete manuscript processing and letter frequency tables';
    }

    #[\Override]
    public function isTransactional(): bool
    {
        return false;
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS manuscript_alphabet_decode_result');
        $this->addSql('DROP TABLE IF EXISTS manuscript_character_group');
        $this->addSql('DROP TABLE IF EXISTS manuscript_pattern_match_result');
        $this->addSql('DROP TABLE IF EXISTS manuscript_pattern_match_schedule');
        $this->addSql('DROP TABLE IF EXISTS manuscript_pattern_match');
        $this->addSql('DROP TABLE IF EXISTS wikipedia_pattern_index_offset');
        $this->addSql('DROP TABLE IF EXISTS letter_frequency');
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The deleted tables and their data cannot be restored by this migration.');
    }
}
