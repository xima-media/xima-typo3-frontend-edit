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

namespace Xima\XimaTypo3FrontendEdit\Tests\Unit\Service\Menu;

use Doctrine\DBAL\Result;
use Generator;
use KonradMichalik\Ttt\Attribute\{WithGlobal, WithSingleton};
use PHPUnit\Framework\Attributes\{CoversClass, DataProvider, Test};
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\{Expression\ExpressionBuilder, QueryBuilder, Restriction\DefaultRestrictionContainer};
use TYPO3\CMS\Core\Imaging\{Icon, IconFactory};
use TYPO3\CMS\Core\Utility\GeneralUtility;
use Xima\XimaTypo3FrontendEdit\Enumerations\ButtonType;
use Xima\XimaTypo3FrontendEdit\Repository\ContentElementRepository;
use Xima\XimaTypo3FrontendEdit\Service\Authentication\BackendUserService;
use Xima\XimaTypo3FrontendEdit\Service\Menu\AdditionalDataHandler;
use Xima\XimaTypo3FrontendEdit\Service\Ui\{IconService, UrlBuilderService};
use Xima\XimaTypo3FrontendEdit\Template\Component\Button;
use Xima\XimaTypo3FrontendEdit\Tests\Unit\Fixtures\{FakeBackendUser, FakeUriBuilder};

/**
 * AdditionalDataHandlerTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
#[CoversClass(AdditionalDataHandler::class)]
#[WithGlobal('BE_USER', new FakeBackendUser(admin: true, recordEditAccess: true))]
#[WithSingleton(UriBuilder::class, new FakeUriBuilder())]
final class AdditionalDataHandlerTest extends TestCase
{
    private (ConnectionPool&MockObject)|null $connectionPool = null;

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        unset($GLOBALS['BE_USER'], $GLOBALS['TCA']);
    }

    #[Test]
    public function handleDataDoesNothingForEmptyEntries(): void
    {
        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $handler->handleData($button, [], ['icon' => 'content-text'], 0, '#anchor');

        self::assertSame([], $button->getChildren());
    }

    #[Test]
    public function handleDataAddsDividerAndSkipsInvalidEntries(): void
    {
        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => null, 'table' => 'pages', 'uid' => 1, 'url' => null, 'icon' => null],
            ['label' => '', 'table' => 'pages', 'uid' => 1, 'url' => null, 'icon' => null],
            ['label' => 'No target', 'table' => null, 'uid' => null, 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        $children = $button->getChildren();
        self::assertArrayHasKey('div_data', $children);
        self::assertCount(1, $children);
        self::assertSame(ButtonType::Divider, $children['div_data']->getType());
    }

    #[Test]
    public function handleDataSkipsEntryWithoutTableAndUidResolution(): void
    {
        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Url only', 'table' => null, 'uid' => null, 'url' => '/some/url', 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        $children = $button->getChildren();
        self::assertArrayHasKey('div_data', $children);
        self::assertArrayNotHasKey('data_0', $children);
    }

    #[Test]
    #[WithGlobal('BE_USER', new FakeBackendUser())]
    public function handleDataSkipsEntryWhenNoEditAccess(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        $children = $button->getChildren();
        self::assertArrayHasKey('div_data', $children);
        self::assertArrayNotHasKey('data_0', $children);
    }

    #[Test]
    public function handleDataAddsButtonForResolvedRecord(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => 'content-image'],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        $children = $button->getChildren();
        self::assertArrayHasKey('data_0', $children);
        self::assertSame(ButtonType::Link, $children['data_0']->getType());
    }

    #[Test]
    public function handleDataUsesEntryUrlWhenPresent(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => '/custom/url', 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertSame('/custom/url', $button->getChildren()['data_0']->getUrl());
    }

    #[Test]
    public function handleDataRejectsUnsafeEntryUrl(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        // table/uid must be set, otherwise the entry is already dropped by the
        // record lookup and the url would never be reached.
        $entries = [
            ['label' => 'Evil', 'table' => 'pages', 'uid' => 5, 'url' => 'javascript:alert(1)', 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayNotHasKey('data_0', $button->getChildren());
    }

    #[Test]
    #[DataProvider('schemeRelativeUrlProvider')]
    public function handleDataRejectsSchemeRelativeEntryUrl(string $url): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        // table/uid must be set, otherwise the entry is already dropped by the
        // record lookup and the url would never be reached.
        $entries = [
            ['label' => 'Evil', 'table' => 'pages', 'uid' => 5, 'url' => $url, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayNotHasKey('data_0', $button->getChildren());
    }

    /**
     * @return Generator<string, array{string}>
     */
    public static function schemeRelativeUrlProvider(): Generator
    {
        yield 'protocol relative' => ['//evil.example.com/edit'];
        yield 'protocol relative with credentials' => ['//user@evil.example.com'];
        yield 'backslashes normalised by browsers' => ['\\\\evil.example.com/edit'];
        yield 'mixed slash and backslash' => ['/\\evil.example.com'];
    }

    #[Test]
    public function handleDataAcceptsSafeAbsoluteEntryUrl(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'External', 'table' => 'pages', 'uid' => 5, 'url' => 'https://example.com/edit', 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertSame('https://example.com/edit', $button->getChildren()['data_0']->getUrl());
    }

    #[Test]
    public function handleDataToleratesEntryWithMissingKeys(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        // Crafted entry missing the optional url/icon keys must not raise warnings.
        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayHasKey('data_0', $button->getChildren());
    }

    #[Test]
    public function handleDataSkipsWhenRecordNotFound(): void
    {
        $this->registerRecordLookup(false);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayNotHasKey('data_0', $button->getChildren());
    }

    #[Test]
    public function handleDataResolvesTranslatedRecord(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0], ['uid' => 99, 'sys_language_uid' => 1, 'l10n_parent' => 5]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 1, '#anchor');

        self::assertArrayHasKey('data_0', $button->getChildren());
    }

    #[Test]
    public function handleDataSkipsTranslatedRecordWhenAccessDenied(): void
    {
        // Access is granted for the parent (uid 5) but denied for the translation (uid 99).
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->user = ['uid' => 1];
        if (method_exists(BackendUserAuthentication::class, 'checkRecordEditAccess')) {
            $backendUser->method('checkRecordEditAccess')->willReturnCallback(
                static fn (string $table, array $record): \TYPO3\CMS\Core\Authentication\AccessCheckResult => new \TYPO3\CMS\Core\Authentication\AccessCheckResult(99 !== ($record['uid'] ?? 0)),
            );
        }
        $backendUser->method('isAdmin')->willReturn(true);
        $backendUser->method('recordEditAccessInternals')->willReturnCallback(
            static fn (string $table, array $record): bool => 99 !== ($record['uid'] ?? 0),
        );
        $GLOBALS['BE_USER'] = $backendUser;

        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0], ['uid' => 99, 'sys_language_uid' => 1, 'l10n_parent' => 5]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 1, '#anchor');

        self::assertArrayNotHasKey('data_0', $button->getChildren());
    }

    #[Test]
    public function handleDataSkipsWhenTranslationMissing(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0], false);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 1, '#anchor');

        self::assertArrayNotHasKey('data_0', $button->getChildren());
    }

    /**
     * @param array<string, mixed> $entry
     */
    #[Test]
    #[DataProvider('malformedEntryProvider')]
    public function handleDataSkipsMalformedEntries(array $entry): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $handler->handleData($button, [$entry], ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayNotHasKey('data_0', $button->getChildren());
    }

    public static function malformedEntryProvider(): Generator
    {
        $valid = ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null];

        yield 'table is an array' => [[...$valid, 'table' => ['pages']]];
        yield 'table with invalid characters' => [[...$valid, 'table' => 'pages; DROP']];
        yield 'uid is not numeric' => [[...$valid, 'uid' => 'abc']];
        yield 'uid is an array' => [[...$valid, 'uid' => [5]]];
        yield 'uid is zero' => [[...$valid, 'uid' => 0]];
        yield 'uid is negative' => [[...$valid, 'uid' => -5]];
        yield 'label is an array' => [[...$valid, 'label' => ['x']]];
        yield 'url is an array' => [[...$valid, 'url' => ['/x']]];
        yield 'icon is an array' => [[...$valid, 'icon' => ['x']]];
    }

    #[Test]
    public function handleDataSkipsNonArrayEntries(): void
    {
        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $handler->handleData($button, ['not-an-array', 5], ['icon' => 'content-text'], 0, '#anchor');

        self::assertSame(['div_data'], array_keys($button->getChildren()));
    }

    #[Test]
    public function handleDataAcceptsNumericStringUid(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => '5', 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayHasKey('data_0', $button->getChildren());
    }

    #[Test]
    public function handleDataChecksAccessAgainstDatabaseRow(): void
    {
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->user = ['uid' => 1];
        $denyLockedRecord = static fn (string $table, array $record): bool => 1 !== ($record['editlock'] ?? 0);
        if (method_exists(BackendUserAuthentication::class, 'checkRecordEditAccess')) {
            $backendUser->method('checkRecordEditAccess')->willReturnCallback(
                static fn (string $table, array $record) => new \TYPO3\CMS\Core\Authentication\AccessCheckResult($denyLockedRecord($table, $record)),
            );
        }
        $backendUser->method('recordEditAccessInternals')->willReturnCallback($denyLockedRecord);
        $GLOBALS['BE_USER'] = $backendUser;
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0, 'editlock' => 1]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        // The client-supplied entry carries no editlock, only the database row does.
        $entries = [
            ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
        ];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayNotHasKey('data_0', $button->getChildren());
    }

    #[Test]
    public function handleDataIgnoresEntriesBeyondTheLimit(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);

        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = array_fill(0, 50, ['label' => '']);
        $entries[] = ['label' => 'Record', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null];

        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertArrayNotHasKey('data_50', $button->getChildren());
    }

    #[Test]
    public function handleDataLoadsAllRecordsOfATableWithOneQuery(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);
        $this->connectionPool = $this->createConnectionPool([
            ['uid' => 5, 'sys_language_uid' => 0],
            ['uid' => 6, 'sys_language_uid' => 0],
        ]);
        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'First', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
            ['label' => 'Second', 'table' => 'pages', 'uid' => 6, 'url' => null, 'icon' => null],
            ['label' => 'Duplicate', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
        ];

        $this->connectionPool->expects(self::once())->method('getQueryBuilderForTable');
        $handler->handleData($button, $entries, ['icon' => 'content-text'], 0, '#anchor');

        self::assertSame(['div_data', 'data_0', 'data_1', 'data_2'], array_keys($button->getChildren()));
    }

    #[Test]
    public function handleDataLoadsAllTranslationsOfATableWithOneQuery(): void
    {
        $this->registerRecordLookup(['uid' => 5, 'sys_language_uid' => 0]);
        $this->connectionPool = $this->createConnectionPool(
            [['uid' => 5, 'sys_language_uid' => 0], ['uid' => 6, 'sys_language_uid' => 0]],
            [['uid' => 99, 'sys_language_uid' => 1, 'l10n_parent' => 5], ['uid' => 100, 'sys_language_uid' => 1, 'l10n_parent' => 6]],
        );
        $handler = $this->createHandler(new BackendUserService());
        $button = $this->createButton();

        $entries = [
            ['label' => 'First', 'table' => 'pages', 'uid' => 5, 'url' => null, 'icon' => null],
            ['label' => 'Second', 'table' => 'pages', 'uid' => 6, 'url' => null, 'icon' => null],
        ];

        $this->connectionPool->expects(self::exactly(2))->method('getQueryBuilderForTable');
        $handler->handleData($button, $entries, ['icon' => 'content-text'], 1, '#anchor');

        self::assertSame(['div_data', 'data_0', 'data_1'], array_keys($button->getChildren()));
    }

    /**
     * @param array<string, mixed>|false $record      row returned for the requested uid
     * @param array<string, mixed>|false $translation row returned by the translation query
     */
    private function registerRecordLookup(array|false $record, array|false $translation = false): void
    {
        $GLOBALS['TCA']['pages'] = ['ctrl' => []];
        $this->registerTcaSchemaFactory();
        $this->connectionPool = $this->createConnectionPool(
            false === $record ? [] : [$record],
            false === $translation ? [] : [$translation],
        );
    }

    private function registerTcaSchemaFactory(): void
    {
        if (!class_exists(\TYPO3\CMS\Core\Schema\TcaSchemaFactory::class)) {
            return;
        }

        $schemaFactory = $this->createMock(\TYPO3\CMS\Core\Schema\TcaSchemaFactory::class);
        $schemaFactory->method('has')->willReturn(true);
        $schemaFactory->method('get')->willReturn($this->createMock(\TYPO3\CMS\Core\Schema\TcaSchema::class));
        GeneralUtility::addInstance(\TYPO3\CMS\Core\Schema\TcaSchemaFactory::class, $schemaFactory);
        GeneralUtility::addInstance(
            \TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction::class,
            $this->createMock(\TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction::class),
        );
    }

    /**
     * @param list<array<string, mixed>> ...$rowsPerQuery rows of the consecutive queries
     */
    private function createConnectionPool(array ...$rowsPerQuery): ConnectionPool&MockObject
    {
        $result = $this->createMock(Result::class);
        $result->method('fetchAllAssociative')->willReturnOnConsecutiveCalls(...array_values([...$rowsPerQuery, [], []]));

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('getRestrictions')->willReturn($this->createMock(DefaultRestrictionContainer::class));
        $queryBuilder->method('select')->willReturnSelf();
        $queryBuilder->method('from')->willReturnSelf();
        $queryBuilder->method('where')->willReturnSelf();
        $queryBuilder->method('andWhere')->willReturnSelf();
        $queryBuilder->method('expr')->willReturn($this->createMock(ExpressionBuilder::class));
        $queryBuilder->method('createNamedParameter')->willReturn(':dcValue');
        $queryBuilder->method('executeQuery')->willReturn($result);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->method('getQueryBuilderForTable')->willReturn($queryBuilder);

        return $connectionPool;
    }

    private function createIconFactory(): IconFactory
    {
        $iconFactory = $this->createMock(IconFactory::class);
        $iconFactory->method('getIcon')->willReturn($this->createMock(Icon::class));

        return $iconFactory;
    }

    private function createButton(): Button
    {
        return new Button('root', ButtonType::Link, null, null, false);
    }

    private function createHandler(BackendUserService $backendUserService): AdditionalDataHandler
    {
        return new AdditionalDataHandler(
            $backendUserService,
            new UrlBuilderService(),
            new IconService($this->createIconFactory()),
            new ContentElementRepository($this->connectionPool ?? $this->createConnectionPool()),
        );
    }
}
