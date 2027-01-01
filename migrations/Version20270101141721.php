<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101141721 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Creates the table of the private chat demo';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE private_message (id BLOB NOT NULL, sent_at DATETIME NOT NULL, read_at DATETIME DEFAULT NULL, edited BOOLEAN NOT NULL, chat BLOB NOT NULL, author VARCHAR(255) NOT NULL, recipient VARCHAR(255) NOT NULL, text VARCHAR(500) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_4744FC9B659DF2AA ON private_message (chat)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE private_message');
    }
}
