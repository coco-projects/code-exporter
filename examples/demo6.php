<?php

    declare(strict_types=1);

    use Coco\codeExporter\AiCodeExporter;

    require __DIR__ . '/../vendor/autoload.php';

    $name = 'redisManager';
    $dir  = '/var/www/6110';

    $resultDir = __DIR__.'/code_'.$name;
    $result = AiCodeExporter::make()
        ->forAiReview()
        ->from($dir)
        ->to($resultDir)
        ->excludePathFragments([
            'tests/',
        ]) ->excludeFileNames([
            'phpunit.xml',
        ])
        ->debugLogFile($resultDir.'/debug.txt')
        ->enableDebug()
        ->export();

    print_r($result);