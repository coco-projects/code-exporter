<?php

    declare(strict_types = 1);

    use Coco\codeExporter\AiCodeExporter;

    require __DIR__ . '/../vendor/autoload.php';

    $name = '5017';
    $dir  = '/var/www/5017';

    $resultDir = __DIR__ . '/code_' . $name;
    $result    = AiCodeExporter::make()
        ->forAiReview()
        ->enableDebug()
        ->from($dir)
        ->to($resultDir)
        ->debugLogFile($resultDir . '/debug.txt')
        ->maxBundleBytes(1024 * 512)
        ->maxSourceFileBytes(1024 * 1024 * 2)
        ->debugAcceptedScanFiles(true, 30)
        ->bundleFilePrefix('code_')
        ->bundleFileExtension('.txt')
        ->includeRegexs([
            '#^/var/www/5017/public/plugins/demo/#',
        ])->excludePathFragments([
            '/public/plugins.backup/',
            '/runtimeLog/',
            '/i18n/',
            '/test-files/',
            '/public/plugins/',
        ])->excludeRegexs([
            '#/runtime/#',
        ])->excludeDirNames([])
        ->excludeExtensions([])
        ->export();

    print_r($result);