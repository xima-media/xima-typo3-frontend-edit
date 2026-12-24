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

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContext;
use Xima\XimaTypo3FrontendEdit\Configuration;

/**
 * FrontendEditRenderingContext.
 *
 * Rendering context whose request belongs to a site with frontend edit switched on or off.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final class FrontendEditRenderingContext
{
    public static function create(bool $enabled): RenderingContext
    {
        $site = new Site('test', 1, [
            'dependencies' => [Configuration::SITE_SET],
            'settings' => ['frontendEdit' => ['enabled' => $enabled]],
        ]);
        $renderingContext = new RenderingContext();
        $renderingContext->setAttribute(
            ServerRequestInterface::class,
            (new ServerRequest('https://example.com/'))->withAttribute('site', $site),
        );

        return $renderingContext;
    }
}
