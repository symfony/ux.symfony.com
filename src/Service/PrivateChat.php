<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Service;

use App\Entity\PrivateMessage;
use App\Enum\PenPal;
use App\Model\Conversation;
use App\Repository\PrivateMessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Four pen pals who write to each other. A visitor plays one of them in each browser.
 */
final class PrivateChat
{
    private const MAX_MESSAGES = 200;

    /**
     * More than one minute: browsers slow down the timers of a hidden tab.
     */
    private const ONLINE_SECONDS = 70;

    private const FIRST_MESSAGES = [
        ['-1 month -130 minutes', PenPal::Luna, PenPal::Otto, 'Hi Otto! I saw you floating on your back.'],
        ['-1 month -127 minutes', PenPal::Otto, PenPal::Luna, 'That is how I nap. Do you swim?'],
        ['-1 month -125 minutes', PenPal::Luna, PenPal::Otto, 'No, but I can count the stars while you sleep.'],
        ['-1 week -66 minutes', PenPal::Otto, PenPal::Luna, 'How many stars are there?'],
        ['-1 week -61 minutes', PenPal::Luna, PenPal::Otto, 'I stopped at 212. You snore very loudly.'],
        ['-3 days -89 minutes', PenPal::Otto, PenPal::Luna, 'Can you count again tonight? I will be quiet.'],
        ['-3 days -88 minutes', PenPal::Luna, PenPal::Otto, 'With pleasure!'],
        ['-1 day -9 minutes', PenPal::Luna, PenPal::Otto, '1,024 stars, and a shooting star.'],
        ['-1 day', PenPal::Otto, PenPal::Luna, 'Did you make a wish?'],
        ['-2 minutes', PenPal::Luna, PenPal::Otto, 'Yes, but it is a secret.'],

        ['-1 week -35 minutes', PenPal::Rex, PenPal::Otto, 'I found your ball!'],
        ['-3 days -14 minutes', PenPal::Otto, PenPal::Rex, 'Thank you! Can you give it back?'],

        ['-1 month -52 minutes', PenPal::Mochi, PenPal::Otto, 'Do you like bamboo?'],
        ['-1 month -48 minutes', PenPal::Otto, PenPal::Mochi, 'I have never tried it.'],
        ['-1 week -97 minutes', PenPal::Mochi, PenPal::Otto, 'I saved some for you. Then I ate it.'],
        ['-1 week -95 minutes', PenPal::Otto, PenPal::Mochi, 'Thank you for telling me.'],
        ['-1 week -23 minutes', PenPal::Otto, PenPal::Mochi, 'Can I borrow some bamboo for my raft?'],
    ];

    /**
     * Otto has not read these messages yet.
     */
    private const NEW_MESSAGES = [
        ['-3 days -47 minutes', PenPal::Mochi, PenPal::Otto, 'Hi Otto!'],
        ['-3 days -46 minutes', PenPal::Mochi, PenPal::Otto, 'You know that I share everything.'],
        ['-3 days -41 minutes', PenPal::Mochi, PenPal::Otto, 'Well, everything except bamboo.'],
        ['-1 day -2 minutes', PenPal::Mochi, PenPal::Otto, 'I can lend you one leaf.'],
        ['-1 day', PenPal::Mochi, PenPal::Otto, 'A small one.'],
        ['-52 minutes', PenPal::Mochi, PenPal::Otto, 'I ate it.'],
        ['-51 minutes', PenPal::Mochi, PenPal::Otto, 'Sorry.'],
        ['-3 minutes', PenPal::Mochi, PenPal::Otto, 'Do you want a rock?'],
        ['-1 minute', PenPal::Mochi, PenPal::Otto, 'Otto? Are you awake?'],
    ];

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly PrivateMessageRepository $messageRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * The chat of this browser. Its id is random: only a link can bring somebody else here.
     */
    public function id(): Uuid
    {
        $session = $this->requestStack->getSession();
        if (!$session->has('private_chat_id')) {
            $session->set('private_chat_id', Uuid::v4()->toString());
        }

        return Uuid::fromString($session->get('private_chat_id'));
    }

    public function join(Uuid $id): void
    {
        $this->requestStack->getSession()->set('private_chat_id', $id->toString());
    }

    /**
     * Writes the first messages of an empty chat.
     */
    public function start(): void
    {
        if ($this->messageRepository->count(['chat' => $this->id()])) {
            return;
        }

        foreach (self::FIRST_MESSAGES as $message) {
            $this->write(...$message)->markAsRead();
        }
        foreach (self::NEW_MESSAGES as $message) {
            $this->write(...$message);
        }
        $this->entityManager->flush();
    }

    /**
     * The private channel of one person.
     */
    public function topic(PenPal $person): string
    {
        return \sprintf('private-chat/%s/%s', $this->id(), $person->value);
    }

    /**
     * @return list<string>
     */
    public function topics(): array
    {
        return array_map($this->topic(...), PenPal::cases());
    }

    /**
     * @return list<PrivateMessage>
     */
    public function messages(PenPal $me, PenPal $contact): array
    {
        return array_reverse($this->messageRepository->findBetween($this->id(), $me, $contact, self::MAX_MESSAGES));
    }

    public function conversation(PenPal $me, PenPal $contact): Conversation
    {
        return new Conversation(
            $contact,
            $this->messageRepository->findBetween($this->id(), $me, $contact, 1)[0] ?? null,
            $this->messageRepository->countUnread($this->id(), $me, $contact),
        );
    }

    public function find(Uuid $id, PenPal $author, PenPal $recipient): ?PrivateMessage
    {
        return $this->messageRepository->findOneBy(['id' => $id, 'chat' => $this->id(), 'author' => $author, 'recipient' => $recipient]);
    }

    public function send(PenPal $me, PenPal $contact, string $text): PrivateMessage
    {
        $message = $this->write('now', $me, $contact, $text);
        $this->entityManager->flush();

        return $message;
    }

    public function edit(PrivateMessage $message, string $text): void
    {
        $message->edit($text);
        $this->entityManager->flush();
    }

    public function markAsRead(PenPal $me, PenPal $contact, Uuid $last): void
    {
        $this->messageRepository->markAsRead($this->id(), $me, $contact, $last);
    }

    public function markAsOnline(PenPal $me): void
    {
        $item = $this->cache->getItem($this->onlineKey($me));
        $this->cache->save($item->set(true)->expiresAfter(self::ONLINE_SECONDS));
    }

    public function isOnline(PenPal $person): bool
    {
        return $this->cache->hasItem($this->onlineKey($person));
    }

    private function write(string $date, PenPal $author, PenPal $recipient, string $text): PrivateMessage
    {
        $message = new PrivateMessage($this->id(), $author, $recipient, $text, new \DateTimeImmutable($date));
        $this->entityManager->persist($message);

        return $message;
    }

    private function onlineKey(PenPal $person): string
    {
        return \sprintf('private_chat_online_%s_%s', $this->id(), $person->value);
    }
}
