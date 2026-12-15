<?php

use Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector;
use Rector\Config\RectorConfig;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;
use RectorLaravel\Rector\StaticCall\DispatchToHelperFunctionsRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    // PHP rules up to the version in composer.json, plus the Laravel and
    // Pest rules that match the installed versions.
    ->withPhpSets()
    ->withComposerBased(laravel: true, pest: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        privatization: true,
        earlyReturn: true,
        laravelCodeQuality: true,
        laravelCollection: true,
        laravelTypeDeclarations: true,
        laravelTesting: true,
    )
    ->withSkip([
        // Laravel's own code style has no `declare(strict_types=1)`.
        SafeDeclareStrictTypesRector::class,

        // `$value === null` reads better than `! $value instanceof Type`.
        ExplicitNullableObjectInstanceRector::class,

        // `Job::dispatch()` is the form the Laravel documentation uses.
        DispatchToHelperFunctionsRector::class,
    ]);
