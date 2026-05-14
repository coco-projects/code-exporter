<?php

    declare(strict_types=1);

    use Coco\codeExporter\AiCodeExporter;

    require __DIR__ . '/../vendor/autoload.php';

    $name = 'typesense';
    $dir  = '/var/www/6026/coco-typesense';

    $resultDir = __DIR__.'/code_'.$name;
    $result = AiCodeExporter::make()
        ->forAiReview()
        ->from($dir)
        ->to($resultDir)
        ->debugLogFile($resultDir.'/debug.txt')
        ->enableDebug()
        ->export();

    print_r($result);