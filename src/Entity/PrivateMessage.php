<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity;

use App\Enum\PenPal;
use App\Repository\PrivateMessageRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: PrivateMessageRepository::class)]
#[ORM\Index(fields: ['chat'])]
class PrivateMessage
{
    /**
     * Ids grow with time: the order of the ids is the order of the messages.
     */
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $readAt = null;

    #[ORM\Column]
    public private(set) bool $edited = false;

    public function __construct(
        #[ORM\Column(type: UuidType::NAME)]
        public private(set) Uuid $chat,
        #[ORM\Column]
        public private(set) PenPal $author,
        #[ORM\Column]
        public private(set) PenPal $recipient,
        #[ORM\Column(length: 500)]
        public private(set) string $text,
        #[ORM\Column]
        public private(set) \DateTimeImmutable $sentAt = new \DateTimeImmutable(),
    ) {
        $this->id = Uuid::v7();
    }

    public function markAsRead(): void
    {
        $this->readAt ??= new \DateTimeImmutable();
    }

    public function edit(string $text): void
    {
        $this->edited = $this->edited || $text !== $this->text;
        $this->text = $text;
    }
}
