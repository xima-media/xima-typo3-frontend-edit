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

namespace Xima\XimaTypo3FrontendEdit\Service\Configuration;

use Exception;
use Psr\Container\{ContainerExceptionInterface, NotFoundExceptionInterface};
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\{Site, SiteSettings};
use TYPO3\CMS\Core\Site\Set\SetRegistry;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3Fluid\Fluid\Core\Rendering\RenderingContextInterface;
use Xima\XimaTypo3FrontendEdit\Configuration;

use function array_map;
use function explode;
use function in_array;
use function trim;

/**
 * SettingsService.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class SettingsService
{
    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
        private SiteFinder $siteFinder,
        private SetRegistry $setRegistry,
    ) {}

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function isEnabled(ServerRequestInterface $request): bool
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || !$this->includesSiteSet($site)) {
            return false;
        }

        return (bool) $site->getSettings()->get('frontendEdit.enabled', false);
    }

    /**
     * For ViewHelpers: without a request in the rendering context there is no site to check.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function isEnabledInRenderingContext(?RenderingContextInterface $renderingContext): bool
    {
        if (null === $renderingContext || !$renderingContext->hasAttribute(ServerRequestInterface::class)) {
            return false;
        }

        return $this->isEnabled($renderingContext->getAttribute(ServerRequestInterface::class));
    }

    /**
     * @return array<int, string>
     */
    public function getIgnoredPids(ServerRequestInterface $request): array
    {
        return $this->parseCommaDelimitedSetting($request, 'frontendEdit.filter.ignorePids');
    }

    /**
     * @return array<int, int>
     */
    public function getIgnoredDoktypes(ServerRequestInterface $request): array
    {
        $values = $this->parseCommaDelimitedSetting($request, 'frontendEdit.filter.ignoreDoktypes');

        return array_map(intval(...), $values);
    }

    /**
     * @return array<int, string>
     */
    public function getIgnoredCTypes(ServerRequestInterface $request): array
    {
        return $this->parseCommaDelimitedSetting($request, 'frontendEdit.filter.ignoreCTypes');
    }

    /**
     * @return array<int, string>
     */
    public function getIgnoredListTypes(ServerRequestInterface $request): array
    {
        return $this->parseCommaDelimitedSetting($request, 'frontendEdit.filter.ignoreListTypes');
    }

    /**
     * @return array<int, int>
     */
    public function getIgnoredUids(ServerRequestInterface $request): array
    {
        $values = $this->parseCommaDelimitedSetting($request, 'frontendEdit.filter.ignoreUids');

        return array_map(intval(...), $values);
    }

    public function getColorScheme(ServerRequestInterface $request): string
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return 'auto';
        }

        $scheme = (string) $settings->get('frontendEdit.colorScheme', 'auto');

        return in_array($scheme, ['auto', 'light', 'dark'], true) ? $scheme : 'auto';
    }

    public function isShowContextMenu(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return true;
        }

        return (bool) $settings->get('frontendEdit.showContextMenu', true);
    }

    public function isShowStickyToolbar(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return true;
        }

        return (bool) $settings->get('frontendEdit.showStickyToolbar', true);
    }

    public function isShowInsertButtons(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return true;
        }

        return (bool) $settings->get('frontendEdit.showInsertButtons', true);
    }

    public function getToolbarPosition(ServerRequestInterface $request): string
    {
        $validPositions = [
            'top-left', 'top-center', 'top-right',
            'bottom-left', 'bottom-center', 'bottom-right',
            'left-top', 'left-center', 'left-bottom',
            'right-top', 'right-center', 'right-bottom',
        ];

        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return 'bottom-right';
        }

        $position = (string) $settings->get('frontendEdit.toolbarPosition', 'bottom-right');

        return in_array($position, $validPositions, true) ? $position : 'bottom-right';
    }

    public function isEnableOutline(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return true;
        }

        return (bool) $settings->get('frontendEdit.enableOutline', true);
    }

    public function isEnableScrollToElement(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return true;
        }

        return (bool) $settings->get('frontendEdit.enableScrollToElement', true);
    }

    public function isContextualEditingEnabled(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return false;
        }

        return (bool) $settings->get('frontendEdit.enableContextualEditing', false);
    }

    public function isDragAndDropEnabled(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return false;
        }

        return (bool) $settings->get('frontendEdit.enableDragAndDrop', false);
    }

    /**
     * Resolve the drag & drop flag by page id.
     *
     * Backend AJAX routes (e.g. the move endpoint) carry no "site" request
     * attribute, so the setting must be resolved via the page's site instead of
     * the request.
     */
    public function isDragAndDropEnabledForPage(int $pageId): bool
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return false;
        }

        return (bool) $site->getSettings()->get('frontendEdit.enableDragAndDrop', false);
    }

    /**
     * Backend AJAX routes resolve the "site" attribute from the "id" parameter, which
     * the frontend does not send, so the site settings would fall back to defaults.
     */
    public function withSiteOfPage(ServerRequestInterface $request, int $pageId): ServerRequestInterface
    {
        try {
            return $request->withAttribute('site', $this->siteFinder->getSiteByPageId($pageId));
        } catch (SiteNotFoundException) {
            return $request;
        }
    }

    public function isEnableFlashMessages(ServerRequestInterface $request): bool
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return true;
        }

        return (bool) $settings->get('frontendEdit.enableFlashMessages', true);
    }

    public function isFrontendDebugModeEnabled(): bool
    {
        try {
            $configuration = $this->extensionConfiguration->get(Configuration::EXT_KEY);

            return (bool) ($configuration['frontendDebugMode'] ?? false);
        } catch (Exception) {
            return false;
        }
    }

    /**
     * The value of frontendEdit.enabled alone is not enough: settings.yaml keeps it without
     * the set, but the TypoScript that gives backend users their own page cache entries only
     * ships with the set.
     */
    private function includesSiteSet(Site $site): bool
    {
        foreach ($this->setRegistry->getSets(...$site->getSets()) as $set) {
            if (Configuration::SITE_SET === $set->name) {
                return true;
            }
        }

        return false;
    }

    private function getSiteSettings(ServerRequestInterface $request): ?SiteSettings
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return null;
        }

        return $site->getSettings();
    }

    /**
     * @return array<int, string>
     */
    private function parseCommaDelimitedSetting(ServerRequestInterface $request, string $settingKey): array
    {
        $settings = $this->getSiteSettings($request);
        if (null === $settings) {
            return [];
        }

        $value = '';

        try {
            $value = (string) $settings->get($settingKey, '');
        } catch (NotFoundExceptionInterface|ContainerExceptionInterface) {
        }

        if ('' === $value) {
            return [];
        }

        return array_filter(array_map(trim(...), explode(',', $value)), static fn (string $item): bool => '' !== $item);
    }
}
