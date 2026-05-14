<?php

    declare(strict_types=1);

    use Coco\codeExporter\AiCodeExporter;

    require __DIR__ . '/../vendor/autoload.php';

    $name = 'tgClient';
    $dir  = '/var/www/6026/coco-tgClient';

    $resultDir = __DIR__.'/code_'.$name;
    $result = AiCodeExporter::make()
        ->forAiReview()
        ->from($dir)
        ->to($resultDir)
        ->excludePathFragments([
            'tests/',
            'sessionData/',
        ]) ->excludeFileNames([
            'phpunit.xml',
        ])
        ->debugLogFile($resultDir.'/debug.txt')
        ->enableDebug()
        ->export();

    print_r($result);