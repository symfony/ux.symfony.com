<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Model;

use App\Entity\PrivateMessage;
use App\Enum\PenPal;

/**
 * What the list of contacts shows about one of them.
 */
final class Conversation
{
    public function __construct(
        public readonly PenPal $contact,
        public readonly ?PrivateMessage $lastMessage,
        public readonly int $unread,
    ) {
    }
}
