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

namespace Xima\XimaTypo3FrontendEdit\Tests\Unit\ViewHelpers;

use KonradMichalik\Ttt\Attribute\WithGlobal;
use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, Test};
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3FrontendEdit\Configuration;
use Xima\XimaTypo3FrontendEdit\Service\Authentication\BackendUserService;
use Xima\XimaTypo3FrontendEdit\Service\Configuration\SettingsService;
use Xima\XimaTypo3FrontendEdit\Tests\Unit\Fixtures\{FakeBackendUser, FrontendEditRenderingContext};
use Xima\XimaTypo3FrontendEdit\Tests\Unit\Fixtures\FakeSetRegistry;
use Xima\XimaTypo3FrontendEdit\ViewHelpers\ColumnTargetViewHelper;

/**
 * ColumnTargetViewHelperTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
#[CoversClass(ColumnTargetViewHelper::class)]
final class ColumnTargetViewHelperTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['BE_USER']);
    }

    /**
     * Without the site set the page cache is shared with visitors, see #374.
     */
    #[Test]
    #[WithGlobal('BE_USER', new FakeBackendUser())]
    public function renderReturnsEmptyStringWhenFrontendEditIsDisabledForTheSite(): void
    {
        $viewHelper = $this->createViewHelper(false);
        $viewHelper->setArguments(['colPos' => 0, 'containerUid' => null]);

        self::assertSame('', $viewHelper->render());
    }

    #[Test]
    public function renderReturnsEmptyStringWhenNoBackendUser(): void
    {
        unset($GLOBALS['BE_USER']);

        $viewHelper = $this->createViewHelper();
        $viewHelper->setArguments(['colPos' => 0, 'containerUid' => null]);

        self::assertSame('', $viewHelper->render());
    }

    /**
     * All backend users share one page cache entry, so the output must not depend on the
     * personal switch or the UserTSconfig. ToolRendererMiddleware and the JavaScript apply them.
     *
     * @param array<string, mixed> $uc
     * @param array<string, mixed> $tsConfig
     */
    #[Test]
    #[DataProvider('personalSettingsDataProvider')]
    public function renderIgnoresPersonalSettingsOfTheBackendUser(array $uc, array $tsConfig): void
    {
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->user = ['uid' => 1];
        $backendUser->uc = $uc;
        $backendUser->method('getTSConfig')->willReturn($tsConfig);
        $GLOBALS['BE_USER'] = $backendUser;

        $viewHelper = $this->createViewHelper();
        $viewHelper->setArguments(['colPos' => 0, 'containerUid' => null]);

        self::assertSame('<div data-xfe-colpos="0" hidden></div>', $viewHelper->render());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function personalSettingsDataProvider(): iterable
    {
        yield 'personal switch off' => [[Configuration::UC_KEY_DISABLED => true], []];
        yield 'disabled by UserTSconfig' => [[], [Configuration::USER_TSCONFIG_KEY => [Configuration::USER_TSCONFIG_DISABLED => '1']]];
    }

    #[Test]
    #[WithGlobal('BE_USER', new FakeBackendUser())]
    public function renderReturnsHiddenDivWithColPos(): void
    {
        $viewHelper = $this->createViewHelper();
        $viewHelper->setArguments(['colPos' => 3, 'containerUid' => null]);

        $result = $viewHelper->render();

        self::assertSame('<div data-xfe-colpos="3" hidden></div>', $result);
    }

    #[Test]
    #[WithGlobal('BE_USER', new FakeBackendUser())]
    public function renderIncludesContainerUidAttribute(): void
    {
        $viewHelper = $this->createViewHelper();
        $viewHelper->setArguments(['colPos' => 200, 'containerUid' => 42]);

        $result = $viewHelper->render();

        self::assertSame('<div data-xfe-colpos="200" data-xfe-container="42" hidden></div>', $result);
    }

    #[Test]
    #[WithGlobal('BE_USER', new FakeBackendUser())]
    public function renderOmitsContainerAttributeWhenNull(): void
    {
        $viewHelper = $this->createViewHelper();
        $viewHelper->setArguments(['colPos' => 0, 'containerUid' => null]);

        $result = $viewHelper->render();

        self::assertStringNotContainsString('data-xfe-container', $result);
    }

    private function createViewHelper(bool $frontendEditEnabled = true): ColumnTargetViewHelper
    {
        $viewHelper = new ColumnTargetViewHelper(new BackendUserService(), new SettingsService(self::createStub(ExtensionConfiguration::class), self::createStub(SiteFinder::class), new FakeSetRegistry()));
        $viewHelper->setRenderingContext(FrontendEditRenderingContext::create($frontendEditEnabled));
        $viewHelper->initializeArguments();

        return $viewHelper;
    }
}
