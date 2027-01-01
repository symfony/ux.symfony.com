<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Functional;

use App\Entity\PrivateMessage;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Exception\RuntimeException as MercureException;
use Symfony\Component\Mercure\Jwt\LcobucciFactory;
use Symfony\Component\Mercure\Jwt\StaticTokenProvider;
use Symfony\Component\Mercure\MockHub;
use Symfony\Component\Mercure\Update;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PrivateChatDemoTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const URL = '/demos/turbo/private-chat';

    private KernelBrowser $client;
    private bool $mercureIsDown = false;

    /** @var list<Update> */
    private array $published = [];

    protected function setUp(): void
    {
        // Each test has its own rate limit
        $this->client = self::createClient(server: ['REMOTE_ADDR' => long2ip(random_int(0, 2 ** 32 - 1))]);
        // Keeps the hub below from one request to the next
        $this->client->disableReboot();

        self::getContainer()->set('mercure.hub.default.traceable', new MockHub(
            'https://mercure.test/.well-known/mercure',
            new StaticTokenProvider('token'),
            function (Update $update): string {
                if ($this->mercureIsDown) {
                    throw new MercureException('Failed to send an update.');
                }
                $this->published[] = $update;

                return 'id';
            },
            new LcobucciFactory('a-secret-key-that-is-long-enough'),
            'http://localhost/.well-known/mercure',
        ));
    }

    public function testTheVisitorIsOttoAndHasThreeContacts(): void
    {
        $this->open();

        self::assertSelectorTextSame('h1', 'Private Chat');
        self::assertSelectorTextSame('#chat h2', 'Otto’s screen');
        self::assertSelectorTextContains('#chat a[aria-current]', 'Luna');
        self::assertSelectorTextContains('#summary-luna', 'Yes, but it is a secret.');
        self::assertSelectorTextContains('#summary-mochi', '9 unread');
        self::assertSelectorTextContains('#summary-rex', 'You: Thank you! Can you give it back?');
        self::assertSelectorCount(10, '#thread-luna [id^=message-]');
        self::assertSelectorTextContains('#thread-luna [id^=message-]', 'Luna: Hi Otto!');
        self::assertSelectorTextSame('label[for=message_text]', 'Message to Luna');
    }

    public function testThePageListensToOnePersonOnly(): void
    {
        $this->open();

        $source = $this->client->getCrawler()->filter('turbo-mercure-stream-source')->attr('src');
        self::assertStringContainsString(rawurlencode($this->topic('otto')), $source);
        self::assertStringNotContainsString(rawurlencode($this->topic('luna')), $source);
    }

    public function testEachReaderReceivesTheirOwnVersion(): void
    {
        $this->open();
        $this->send('otto', 'luna', 'I <3 the stars');

        // The answer shows the message to Otto, without waiting for Mercure
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('targets="#thread-luna"', $this->client->getResponse()->getContent());
        self::assertStringContainsString('You: I &lt;3 the stars', $this->client->getResponse()->getContent());

        self::assertCount(2, $this->published);
        foreach (['otto' => 'luna', 'luna' => 'otto'] as $reader => $contact) {
            $update = array_shift($this->published);
            self::assertSame([$this->topic($reader)], $update->getTopics());
            self::assertTrue($update->isPrivate());
            self::assertStringContainsString(\sprintf('targets="#thread-%s"', $contact), $update->getData());
            self::assertStringContainsString('I &lt;3 the stars', $update->getData());
            // Only the author can edit the message, and only the other person has to read it
            self::assertSame('otto' === $reader, str_contains($update->getData(), '/edit/'));
            self::assertSame('otto' === $reader, str_contains($update->getData(), 'You: I &lt;3 the stars'));
            self::assertSame('luna' === $reader, str_contains($update->getData(), 'data-chat-target="unread"'));
            self::assertSame('luna' === $reader, str_contains($update->getData(), 'targets=".typing-otto"'));
        }

        $this->open('luna', 'otto');
        self::assertSelectorTextContains('#thread-otto [id^=message-]:last-child', 'I <3 the stars');
    }

    public function testAnotherBrowserJoinsWithTheLink(): void
    {
        $link = $this->open()->filter('[data-clipboarder-source-value]')->attr('data-clipboarder-source-value');
        $topics = $this->topics();
        $this->send('otto', 'luna', 'Is it you?');

        $this->client->restart();
        $this->client->request('GET', $link);
        self::assertResponseRedirects(self::URL.'/luna/otto');
        $this->client->followRedirect();

        self::assertSelectorTextSame('#chat h2', 'Luna’s screen');
        self::assertSelectorTextContains('#thread-otto [id^=message-]:last-child', 'Is it you?');
        self::assertEqualsCanonicalizing($topics, $this->topics());
    }

    public function testEachVisitorHasTheirOwnConversations(): void
    {
        $this->open();
        $topics = $this->topics();
        $this->send('otto', 'luna', 'Our secret');

        $this->client->restart();
        $this->open();

        self::assertSame([], array_intersect($topics, $this->topics()));
        self::assertSelectorTextNotContains('#chat', 'Our secret');
    }

    public function testAConversationOpensOnTheFirstMissedMessage(): void
    {
        $this->open('otto', 'mochi');
        self::assertSelectorCount(1, '[data-chat-target=divider]');
        self::assertSelectorTextContains('[data-chat-target=divider] + [data-chat-target=time] + li', 'Hi Otto!');

        $unread = $this->client->getCrawler()->filter('[data-chat-target=unread]');
        self::assertCount(9, $unread);

        // The browser only saw the first messages
        $this->client->request('POST', $unread->eq(2)->attr('data-read-url'));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame([$this->topic('otto')], $this->published[0]->getTopics());
        self::assertStringContainsString('6<span class="sr-only"> unread', $this->published[0]->getData());

        $this->client->request('POST', $unread->last()->attr('data-read-url'));
        $this->open('otto', 'mochi');
        self::assertSelectorNotExists('[data-chat-target=divider], [data-chat-target=unread]');
        self::assertSelectorTextNotContains('#summary-mochi', 'unread');
    }

    public function testTheAuthorEditsAMessageInPlace(): void
    {
        $crawler = $this->open();
        $message = $crawler->filter('#thread-luna [id^=message-]')->eq(1)->attr('id');

        $this->client->click($crawler->filter("#$message a")->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(10, '#thread-luna [id^=message-]');
        self::assertSelectorTextSame("#$message label", 'Edit your message');

        $form = $this->client->getCrawler()->filter("#$message turbo-frame form")->form();
        $field = key($form->getValues());
        self::assertSame('That is how I nap. Do you swim?', $form->getValues()[$field]);
        $this->client->submit($form, [$field => "Do you swim?\nI do."]);

        self::assertResponseRedirects(self::URL);
        foreach (['otto', 'luna'] as $i => $reader) {
            self::assertSame([$this->topic($reader)], $this->published[$i]->getTopics());
            self::assertTrue($this->published[$i]->isPrivate());
            self::assertStringContainsString(\sprintf('action="replace" targets="#%s"', $message), $this->published[$i]->getData());
            self::assertStringContainsString("Do you swim?\nI do.", $this->published[$i]->getData());
        }

        $this->client->followRedirect();
        self::assertSelectorTextContains("#$message", 'Do you swim? I do. edited');
        self::assertSelectorNotExists("#$message form");
    }

    public function testNobodyEditsTheMessageOfSomebodyElse(): void
    {
        $edit = $this->open()->filter('#thread-luna a')->attr('href');

        // Luna cannot edit what Otto wrote...
        $this->client->request('GET', str_replace('/otto/luna/', '/luna/otto/', $edit));
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        // ...and another visitor cannot either
        $this->client->restart();
        $this->client->request('GET', $edit);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testTheTimeShowsAfterABreak(): void
    {
        $this->open('otto', 'mochi');

        // The browser needs the exact time of each message: it knows the time zone
        self::assertSelectorCount(14, '#thread-mochi [data-chat-target=time] time[datetime]');
        self::assertSelectorCount(7, '#thread-mochi [data-chat-target=time]:not([hidden])');

        $this->send('otto', 'mochi', 'I prefer the leaf.');
        self::assertStringContainsString('datetime="'.date('Y-m-d'), $this->published[0]->getData());
    }

    #[TestWith([1, ' ', 'This value should not be blank.'])]
    #[TestWith([501, 'a', 'This value is too long. It should have 500 characters or less.'])]
    public function testAnInvalidMessageIsNotSent(int $length, string $character, string $expectedError): void
    {
        $this->open();
        $this->send('otto', 'luna', str_repeat($character, $length));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('targets="#errors"', $this->client->getResponse()->getContent());
        self::assertStringContainsString($expectedError, $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('targets="#thread-luna"', $this->client->getResponse()->getContent());
        self::assertSame([], $this->published);

        $this->open();
        self::assertSelectorCount(10, '#thread-luna [id^=message-]');
    }

    public function testTheNumberOfMessagesIsLimited(): void
    {
        $this->open();
        for ($i = 1; $i <= 60; ++$i) {
            $this->send('otto', 'luna', "Message $i");
        }
        self::assertResponseIsSuccessful();
        $this->published = [];

        $this->send('otto', 'luna', 'Message 61');
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('You write too fast.', $this->client->getResponse()->getContent());
        self::assertSame([], $this->published);
    }

    public function testOnlyTheContactKnowsThatYouAreTyping(): void
    {
        $this->open('luna', 'otto');
        // In the list of contacts and above the messages
        self::assertSelectorCount(2, '.typing-otto');

        $this->client->request('POST', self::URL.'/otto/luna/typing');

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertCount(1, $this->published);
        self::assertSame([$this->topic('luna')], $this->published[0]->getTopics());
        self::assertTrue($this->published[0]->isPrivate());
        self::assertStringContainsString('targets=".typing-otto"', $this->published[0]->getData());
    }

    public function testYourContactsSeeThatYouAreOnline(): void
    {
        $this->open();
        self::assertSelectorNotExists('.online-luna > *');

        $this->client->request('POST', self::URL.'/luna/online');
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertCount(1, $this->published);
        self::assertSame($this->topics(), $this->published[0]->getTopics());
        self::assertTrue($this->published[0]->isPrivate());
        self::assertStringContainsString('targets=".online-luna"', $this->published[0]->getData());

        // In the list of contacts and above the messages
        $this->open();
        self::assertSelectorCount(2, '.online-luna > *');
        self::assertSelectorNotExists('.online-mochi > *');
    }

    public function testAMessageIsNotLostWhenMercureIsDown(): void
    {
        $this->open();
        $this->mercureIsDown = true;
        $this->send('otto', 'luna', 'Can you hear me?');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Can you hear me?', $this->client->getResponse()->getContent());
        $this->open();
        self::assertSelectorTextContains('#thread-luna [id^=message-]:last-child', 'Can you hear me?');
    }

    public function testTheChatWorksWithoutJavaScript(): void
    {
        $this->open('otto', 'rex');
        $this->client->submitForm('Send', ['message[text]' => 'Good dog']);

        self::assertResponseRedirects(self::URL.'/otto/rex');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#thread-rex [id^=message-]:last-child', 'Good dog');

        $this->client->submitForm('Send', ['message[text]' => ' ']);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSelectorTextContains('#errors', 'This value should not be blank.');
        self::assertSelectorTextContains('#thread-rex [id^=message-]:last-child', 'Good dog');
    }

    #[TestWith(['otto', 'otto'])]
    #[TestWith(['otto', 'nobody'])]
    #[TestWith(['nobody', 'otto'])]
    public function testThereIsNoConversationWithYourselfOrAStranger(string $me, string $contact): void
    {
        $this->client->request('GET', self::URL."/$me/$contact");

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testAChatIsDeletedAfterOneHourWithoutAMessage(): void
    {
        $this->open();
        $this->send('otto', 'luna', 'Still here');

        // The first messages are several days old, but this chat is active
        $this->deleteOldChats();
        $this->open();
        self::assertSelectorTextContains('#thread-luna [id^=message-]:last-child', 'Still here');
        self::assertSelectorTextContains('#summary-rex', 'You: Thank you! Can you give it back?');

        self::getContainer()->get(EntityManagerInterface::class)
            ->createQuery('UPDATE '.PrivateMessage::class.' m SET m.sentAt = :date WHERE m.sentAt > :date')
            ->execute(['date' => new \DateTimeImmutable('-61 minutes')]);
        $this->deleteOldChats();
        $this->open();
        self::assertSelectorTextNotContains('#thread-luna', 'Still here');
    }

    private function open(string $me = 'otto', string $contact = 'luna'): Crawler
    {
        $crawler = $this->client->request('GET', self::URL."/$me/$contact");
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function deleteOldChats(): void
    {
        $command = new CommandTester((new Application(self::$kernel))->find('app:load-data'));
        $command->execute([]);
        $command->assertCommandIsSuccessful();
    }

    private function send(string $me, string $contact, string $text): void
    {
        $this->client->request('POST', self::URL."/$me/$contact/send", ['message' => ['text' => $text]], server: [
            'HTTP_ACCEPT' => 'text/vnd.turbo-stream.html',
        ]);
    }

    /**
     * @return list<string> the private topics that the hub delivers to this browser
     */
    private function topics(): array
    {
        $jwt = $this->client->getCookieJar()->get('mercureAuthorization', '/.well-known/mercure')->getValue();
        $payload = json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);

        return $payload['mercure']['subscribe'];
    }

    private function topic(string $person): string
    {
        return array_find($this->topics(), static fn (string $topic) => str_ends_with($topic, "/$person"));
    }
}
