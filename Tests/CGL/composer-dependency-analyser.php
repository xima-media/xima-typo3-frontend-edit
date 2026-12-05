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

use Composer\Autoload;
use ShipMonk\ComposerDependencyAnalyser;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$rootPath = dirname(__DIR__, 2);

/** @var Autoload\ClassLoader $loader */
$loader = require $rootPath.'/vendor/autoload.php';
$loader->register();

$configuration = new ComposerDependencyAnalyser\Config\Configuration();
$configuration
    ->addPathsToScan([
        $rootPath.'/Classes',
        $rootPath.'/Configuration',
    ], false)
    ->addPathsToScan([
        $rootPath.'/Tests/Unit',
        $rootPath.'/Tests/Functional',
    ], true)
    ->addPathsToExclude([
        $rootPath.'/Tests/CGL',
    ])
    // b13/container is a deliberately optional integration: ContainerContextResolver
    // takes a nullable Registry (Configuration/Services.yaml wires it via the Symfony
    // "@?" optional service reference), so a site without EXT:container still boots and
    // simply rejects container-column moves. Moving it to "require" would force every
    // consumer to install EXT:container even when they never use it.
    ->ignoreErrorsOnPackage('b13/container', [ErrorType::DEV_DEPENDENCY_IN_PROD])
;

// A freshly generated extension has no classes yet, so nothing in production code uses the core.
$hasClasses = is_dir($rootPath.'/Classes') && [] !== array_filter(
    iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootPath.'/Classes', FilesystemIterator::SKIP_DOTS))),
    static fn (SplFileInfo $file): bool => 'php' === $file->getExtension(),
);
if (!$hasClasses) {
    $configuration
        ->ignoreErrorsOnPackage('typo3/cms-core', [ErrorType::UNUSED_DEPENDENCY, ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])
        ->disableReportingUnmatchedIgnores()
    ;
}

return $configuration;
