<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Browser;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use Playwright\Network\RouteInterface;
use Playwright\Page\PageInterface;
use Playwright\Testing\PlaywrightTestCase;

/**
 * The site has to run with a Mercure hub.
 */
#[Group('e2e')]
#[CoversNothing]
final class PrivateChatTest extends PlaywrightTestCase
{
    private string $baseUrl;

    protected function setUp(): void
    {
        $baseUrl = $_SERVER['PLAYWRIGHT_BASE_URL'] ?? getenv('PLAYWRIGHT_BASE_URL');
        if (!\is_string($baseUrl) || '' === $baseUrl) {
            self::markTestSkipped('Set PLAYWRIGHT_BASE_URL to run browser tests.');
        }

        $this->baseUrl = rtrim($baseUrl, '/');
        parent::setUp();
    }

    protected function tearDown(): void
    {
        if (isset($this->context)) {
            parent::tearDown();
        }
    }

    public function testTwoPeopleTalkFromTwoBrowsers(): void
    {
        $otto = $this->page;
        $this->open($otto, $this->baseUrl.'/demos/turbo/private-chat');
        $luna = $this->browser->newContext(['timezoneId' => 'Asia/Tokyo'])->newPage();
        $this->open($luna, $otto->locator('[data-clipboarder-source-value]')->getAttribute('data-clipboarder-source-value'));
        $this->expect($otto->locator('nav .online-luna > span'))->toBeVisible();

        // The browser gives a name to the last two days
        $times = $otto->locator('[data-chat-target=time]:visible');
        $this->expect($times->filter(['hasText' => 'yesterday']))->toHaveCount(1);

        // Luna sees that Otto is typing, in the list and above the messages, then gets the message
        $field = $otto->getByLabel('Message to Luna');
        $field->fill('See you');
        $this->expect($luna->locator('.typing-otto > span'))->toHaveCount(2);
        $field->press('Shift+Enter');
        $field->pressSequentially('tonight');
        $field->press('Enter');
        foreach ([$otto, $luna] as $page) {
            $this->expect($page->locator('[id^=message-]:last-child [dir=auto]'))->toHaveText("See you\ntonight");
            $this->expect($page->locator('[id^=message-]')->filter(['hasText' => 'See you']))->toHaveCount(1);
        }
        $this->expect($times->last())->toContainText('today');
        $this->expect($luna->locator('.typing-otto > span'))->toHaveCount(0);

        // Luna lives in another time zone
        $time = $luna->locator('[data-chat-target=time]:visible time')->last();
        $this->expect($time)->toContainText((new \DateTimeImmutable($time->getAttribute('datetime')))->setTimezone(new \DateTimeZone('Asia/Tokyo'))->format('H:i'));

        // The field is ready for the next message
        $this->expect($field)->toHaveValue('');
        $this->expect($field)->toBeFocused();

        // Otto changes the message, without leaving the conversation
        $otto->locator('[id^=message-]:last-child a')->click();
        $otto->getByLabel('Edit your message')->fill('See you tomorrow');
        $otto->getByLabel('Edit your message')->press('Enter');
        $this->expect($luna->locator('[id^=message-]:last-child [dir=auto]'))->toHaveText('See you tomorrow');
        $this->expect($luna->locator('[id^=message-]:last-child small'))->toHaveText('edited');

        // Otto reads Mochi while Luna answers
        $otto->locator('a:has(#summary-mochi)')->click();
        $this->expect($otto->locator('#thread-mochi'))->toContainText('New messages');
        $luna->getByLabel('Message to Otto')->fill('Good night');
        $luna->getByLabel('Message to Otto')->press('Enter');
        $this->expect($otto->locator('#summary-luna'))->toContainText('1 unread');

        $otto->locator('a:has(#summary-luna)')->click();
        $this->expect($otto->locator('[data-chat-target=divider] + [data-chat-target=time] + li'))->toContainText('Good night');
    }

    public function testYouSeeYourOwnMessageWithoutMercure(): void
    {
        $this->page->route('**/.well-known/mercure*', static fn (RouteInterface $route) => $route->abort());
        $this->page->goto($this->baseUrl.'/demos/turbo/private-chat', ['waitUntil' => 'networkidle']);
        $this->expect($this->page->locator('turbo-mercure-stream-source[connected]'))->toHaveCount(0);

        $this->page->getByLabel('Message to Luna')->fill('Are you there?');
        $this->page->getByLabel('Message to Luna')->press('Enter');

        $this->expect($this->page->locator('[id^=message-]:last-child'))->toContainText('Are you there?');
        $this->expect($this->page->locator('#summary-luna'))->toContainText('You: Are you there?');
    }

    private function open(PageInterface $page, string $url): void
    {
        // The chat is a lazy Stimulus controller: it answers once the network is quiet
        $page->goto($url, ['waitUntil' => 'networkidle']);
        $this->expect($page->locator('turbo-mercure-stream-source[connected]'))->toBeAttached();
    }
}
