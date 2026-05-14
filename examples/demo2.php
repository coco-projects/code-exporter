<?php

    declare(strict_types=1);

    use Coco\codeExporter\AiCodeExporter;

    require __DIR__ . '/../vendor/autoload.php';

    $name = 'python_search';
    $dir  = '/var/projects_other/python/search';

    $resultDir = __DIR__.'/code_'.$name;
    $result = AiCodeExporter::make()
        ->forAiReview()
        ->from($dir)
        ->to($resultDir)
        ->debugLogFile($resultDir.'/debug.txt')
        ->enableDebug()
        ->export();

    print_r($result);