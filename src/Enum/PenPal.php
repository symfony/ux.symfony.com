<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Enum;

enum PenPal: string
{
    case Otto = 'otto';
    case Luna = 'luna';
    case Mochi = 'mochi';
    case Rex = 'rex';

    public function emoji(): string
    {
        return match ($this) {
            self::Otto => '🦦',
            self::Luna => '🦉',
            self::Mochi => '🐼',
            self::Rex => '🐕',
        };
    }

    /**
     * @return list<self>
     */
    public function contacts(): array
    {
        return array_values(array_filter(self::cases(), fn (self $person) => $person !== $this));
    }
}
