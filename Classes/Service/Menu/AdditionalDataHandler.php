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

namespace Xima\XimaTypo3FrontendEdit\Service\Menu;

use Doctrine\DBAL\Exception;
use Xima\XimaTypo3FrontendEdit\Configuration;
use Xima\XimaTypo3FrontendEdit\Enumerations\ButtonType;
use Xima\XimaTypo3FrontendEdit\Repository\ContentElementRepository;
use Xima\XimaTypo3FrontendEdit\Service\Authentication\BackendUserService;
use Xima\XimaTypo3FrontendEdit\Service\Ui\{IconService, UrlBuilderService};
use Xima\XimaTypo3FrontendEdit\Template\Component\Button;
use Xima\XimaTypo3FrontendEdit\Utility\StringUtility;

use function array_column;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_slice;
use function array_unique;
use function array_values;
use function in_array;
use function is_array;
use function is_int;
use function is_string;

/**
 * AdditionalDataHandler.
 *
 * @phpstan-type DataRecordLookup array{editable: array<string, array<int, array<string, mixed>>>, translated: array<string, array<int, array<string, mixed>>>}
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 * @license GPL-2.0-or-later
 */
final readonly class AdditionalDataHandler
{
    private const MAX_ENTRIES = 50;

    public function __construct(
        private BackendUserService $backendUserService,
        private UrlBuilderService $urlBuilderService,
        private IconService $iconService,
        private ContentElementRepository $contentElementRepository,
    ) {}

    /**
     * @param array<int, mixed>    $dataEntries
     * @param array<string, mixed> $contentElementConfig
     */
    public function handleData(
        Button $button,
        array $dataEntries,
        array $contentElementConfig,
        int $languageUid,
        string $returnUrlAnchor,
    ): void {
        if ([] === $dataEntries) {
            return;
        }

        $this->addDataDivider($button);

        $entries = [];
        foreach (array_slice($dataEntries, 0, self::MAX_ENTRIES, true) as $key => $dataEntry) {
            if (!is_array($dataEntry) || !$this->isValidDataEntry($dataEntry)) {
                continue;
            }

            $reference = $this->extractRecordReference($dataEntry);
            if (null !== $reference) {
                $entries[$key] = ['data' => $dataEntry, 'reference' => $reference];
            }
        }

        $records = $this->loadRecords(array_column($entries, 'reference'), $languageUid);

        foreach ($entries as $key => ['data' => $dataEntry, 'reference' => $reference]) {
            $recordUid = $this->resolveRecordUid($reference, $records, $languageUid);
            if (null === $recordUid) {
                continue;
            }

            $this->addDataButton($button, $dataEntry, $recordUid, $contentElementConfig, $languageUid, $returnUrlAnchor, $key);
        }
    }

    /**
     * One query per table for the records and one for their translations, instead of
     * one or two queries per entry. Only records the user may edit are kept, and only
     * their translations are looked up.
     *
     * @param list<array{table: string, uid: int}> $references
     *
     * @return DataRecordLookup
     *
     * @throws Exception
     */
    private function loadRecords(array $references, int $languageUid): array
    {
        $uidsByTable = [];
        foreach ($references as $reference) {
            $uidsByTable[$reference['table']][] = $reference['uid'];
        }

        $records = ['editable' => [], 'translated' => []];
        foreach ($uidsByTable as $table => $uids) {
            // Check access on the loaded rows: the entries come from the browser, so their
            // editlock and language values must not decide anything.
            $editable = array_filter(
                $this->contentElementRepository->fetchRecordsByUids($table, array_values(array_unique($uids))),
                fn (array $record): bool => $this->backendUserService->hasRecordEditAccess($table, $record),
            );
            $untranslatedUids = array_keys(array_filter(
                $editable,
                fn (array $record): bool => $this->needsTranslation($record, $languageUid),
            ));

            $records['editable'][$table] = $editable;
            $records['translated'][$table] = $this->contentElementRepository->getTranslatedRecords($table, $untranslatedUids, $languageUid);
        }

        return $records;
    }

    private function addDataDivider(Button $button): void
    {
        $button->appendChild(
            new Button(
                'LLL:EXT:'.Configuration::EXT_KEY.'/Resources/Private/Language/locallang.xlf:div_data',
                ButtonType::Divider,
                null,
                null,
                false,
            ),
            'div_data',
        );
    }

    /**
     * @param array<string, mixed> $dataEntry
     */
    private function isValidDataEntry(array $dataEntry): bool
    {
        $label = $dataEntry['label'] ?? null;
        if (!is_string($label) || '' === $label) {
            return false;
        }

        $url = $dataEntry['url'] ?? null;
        $icon = $dataEntry['icon'] ?? null;
        if ((null !== $url && !is_string($url)) || (null !== $icon && !is_string($icon))) {
            return false;
        }

        if (null !== $url && !$this->isSafeUrl($url)) {
            return false;
        }

        return null !== $this->extractRecordReference($dataEntry) || null !== $url;
    }

    /**
     * @param array<string, mixed> $dataEntry
     *
     * @return array{table: string, uid: int}|null
     */
    private function extractRecordReference(array $dataEntry): ?array
    {
        $table = $dataEntry['table'] ?? null;
        $uid = $dataEntry['uid'] ?? null;

        if (!is_string($table) || 1 !== preg_match('/^[a-z][a-z0-9_]*$/', $table)) {
            return null;
        }

        if (!is_int($uid) && !is_string($uid)) {
            return null;
        }

        $uid = filter_var($uid, \FILTER_VALIDATE_INT);
        if (false === $uid || $uid < 1) {
            return null;
        }

        return ['table' => $table, 'uid' => $uid];
    }

    /**
     * Validate a client-supplied edit URL before it is rendered into a menu link.
     *
     * The data attributes originate from the (untrusted) frontend, so an absolute
     * URL must use http(s); relative URLs are allowed. Script-executing schemes
     * (javascript:, data:, vbscript:, …), scheme-relative URLs pointing at a
     * foreign host and control-character obfuscation are rejected server-side
     * rather than relying on the client denylist alone.
     */
    private function isSafeUrl(string $url): bool
    {
        $url = trim($url);
        if ('' === $url) {
            return false;
        }

        // Control characters may be used to obfuscate a scheme (e.g. "java\tscript:").
        if (1 === preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

        // Scheme-relative URLs ("//host") carry no scheme but still point at a
        // foreign host. Browsers normalise backslashes to forward slashes in the
        // authority, so "\\host" and "/\host" resolve the same way.
        if (str_starts_with(strtr($url, '\\', '/'), '//')) {
            return false;
        }

        // Relative URLs carry no scheme and are considered safe.
        if (1 !== preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url)) {
            return true;
        }

        $scheme = strtolower((string) parse_url($url, \PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true);
    }

    /**
     * @param array{table: string, uid: int} $reference
     * @param DataRecordLookup               $records
     */
    private function resolveRecordUid(array $reference, array $records, int $languageUid): ?int
    {
        ['table' => $table, 'uid' => $recordUid] = $reference;
        $record = $records['editable'][$table][$recordUid] ?? null;
        if (null === $record) {
            return null;
        }

        if (!$this->needsTranslation($record, $languageUid)) {
            return $recordUid;
        }

        $translatedRecord = $records['translated'][$table][$recordUid] ?? null;

        // The access check above applied to the parent record; re-check it on the
        // resolved translation before its uid is turned into an edit link.
        if (null === $translatedRecord || !$this->backendUserService->hasRecordEditAccess($table, $translatedRecord)) {
            return null;
        }

        return (int) $translatedRecord['uid'];
    }

    /**
     * @param array<string, mixed> $record
     */
    private function needsTranslation(array $record, int $languageUid): bool
    {
        return array_key_exists('sys_language_uid', $record)
            && $record['sys_language_uid'] !== $languageUid;
    }

    /**
     * @param array<string, mixed> $dataEntry
     * @param array<string, mixed> $contentElementConfig
     */
    private function addDataButton(
        Button $button,
        array $dataEntry,
        int $recordUid,
        array $contentElementConfig,
        int $languageUid,
        string $returnUrlAnchor,
        string|int $key,
    ): void {
        $url = $this->buildDataUrl($dataEntry, $recordUid, $languageUid, $returnUrlAnchor);
        $icon = $this->resolveDataIcon($dataEntry, $contentElementConfig);

        $dataButton = new Button(
            StringUtility::shortenString($dataEntry['label']),
            ButtonType::Link,
            $url,
            $icon,
            false,
        );

        $button->appendChild($dataButton, 'data_'.$key);
    }

    /**
     * @param array<string, mixed> $dataEntry
     */
    private function buildDataUrl(array $dataEntry, int $recordUid, int $languageUid, string $returnUrlAnchor): string
    {
        if (null !== ($dataEntry['url'] ?? null)) {
            return $dataEntry['url'];
        }

        return $this->urlBuilderService->buildEditUrl(
            $recordUid,
            $dataEntry['table'],
            $languageUid,
            $returnUrlAnchor,
        );
    }

    /**
     * @param array<string, mixed> $dataEntry
     * @param array<string, mixed> $contentElementConfig
     */
    private function resolveDataIcon(array $dataEntry, array $contentElementConfig): \TYPO3\CMS\Core\Imaging\Icon
    {
        if (null !== ($dataEntry['icon'] ?? null)) {
            return $this->iconService->getIcon($dataEntry['icon']);
        }

        return $this->iconService->getIcon($contentElementConfig['icon']);
    }
}
