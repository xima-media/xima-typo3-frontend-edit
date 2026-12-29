<?php

declare(strict_types=1);

/*
 * This file is part of the "xima_typo3_frontend_edit" TYPO3 CMS extension.
 *
 * (c) 2024-2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Xima\XimaTypo3FrontendEdit\Tests\Unit\Fixtures;

use TYPO3\CMS\Core\Site\Set\{SetDefinition, SetRegistry};

use function array_map;
use function array_values;

/**
 * FakeSetRegistry.
 *
 * Stand-in for SetRegistry that knows every requested set and resolves no dependencies.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FakeSetRegistry extends SetRegistry
{
    public function __construct() {}

    public function getSets(string ...$setNames): array
    {
        return array_values(array_map(static fn (string $name): SetDefinition => new SetDefinition($name, $name), $setNames));
    }
}
