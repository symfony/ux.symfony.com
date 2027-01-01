<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Repository;

use App\Entity\PrivateMessage;
use App\Enum\PenPal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<PrivateMessage>
 */
class PrivateMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PrivateMessage::class);
    }

    /**
     * @return list<PrivateMessage> the latest messages first
     */
    public function findBetween(Uuid $chat, PenPal $me, PenPal $contact, int $limit): array
    {
        return $this->findBy(['chat' => $chat, 'author' => [$me, $contact], 'recipient' => [$me, $contact]], ['id' => 'DESC'], $limit);
    }

    public function countUnread(Uuid $chat, PenPal $me, PenPal $contact): int
    {
        return $this->count(['chat' => $chat, 'author' => $contact, 'recipient' => $me, 'readAt' => null]);
    }

    /**
     * Marks what the contact wrote to me as read, up to the last message that I have seen.
     */
    public function markAsRead(Uuid $chat, PenPal $me, PenPal $contact, Uuid $last): void
    {
        $this->createQueryBuilder('message')
            ->update()
            ->set('message.readAt', ':now')
            ->where('message.chat = :chat', 'message.author = :contact', 'message.recipient = :me')
            ->andWhere('message.id <= :last', 'message.readAt IS NULL')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('chat', $chat, UuidType::NAME)
            ->setParameter('contact', $contact)
            ->setParameter('me', $me)
            ->setParameter('last', $last, UuidType::NAME)
            ->getQuery()
            ->execute();
    }
}
