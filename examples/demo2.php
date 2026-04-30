<?php

    declare(strict_types = 1);

    use Coco\codeExporter\AiCodeExporter;

    require '../vendor/autoload.php';

    $exporter = new AiCodeExporter();

    $inputPaths = [
        '/var/www/6029',
        // '/var/www/6029/src',
        // '/var/www/6029/config',
        // '/var/www/6029/routes',
        // '/var/www/6029/composer.json',
    ];

    $options = [
        /**
         * 每个导出文件最多承载多少“处理后的正文代码行数”
         */
        'maxLinesPerFile'   => 8000,

        /**
         * 输出目录
         */
        'outputDir'         => './redis_ui_code',

        /**
         * 允许导出的文件类型
         *
         * 可选：
         * - '*' 表示所有文件都先进入候选集，再由各种排除规则过滤
         * - 或只写你关心的源码类型
         */
        'extensions'        => '*',
        // 'extensions' => [
        //     '.php',
        //     '.inc',
        //     '.js',
        //     '.ts',
        //     '.vue',
        //     '.json',
        //     '.md',
        //     '.yml',
        //     '.yaml',
        //     '.xml',
        //     '.env',
        // ],

        /**
         * 按扩展名排除
         *
         * 注意：
         * - 就算不传，这个类也会自动排除很多明显不适合导出的类型
         * - 这里传的是“额外想排除的”
         */
        'excludeExtensions' => [
            '.log',
            '.ttf',
            '.otf',
            '.woff',
            '.woff2',
            '.eot',
            '.png',
            '.jpg',
            '.jpeg',
            '.gif',
            '.bmp',
            '.webp',
            '.ico',
            '.pdf',
            '.zip',
            '.gz',
            '.tar',
            '.rar',
            '.7z',
            '.mp3',
            '.mp4',
            '.avi',
            '.mov',
            '.db',
            '.sqlite',
            '.sqlite3',
        ],

        /**
         * 按目录排除
         *
         * 建议传绝对路径
         */
        'excludeDirs'       => array_values(array_filter([
            realpath('/var/www/6029/vendor'),
            realpath('/var/www/6029/node_modules'),
            realpath('/var/www/6029/storage/logs'),
            realpath('/var/www/6029/public/build'),
            realpath('/var/www/6029/runtime'),
        ])),

        /**
         * 按单个文件排除
         *
         * 建议传绝对路径
         */
        'excludeFiles'      => array_values(array_filter([
            realpath('/var/www/6029/composer.lock'),
            realpath('/var/www/6029/package-lock.json'),
            realpath('/var/www/6029/yarn.lock'),
            realpath('/var/www/6029/storage/logs/laravel.log'),
            realpath('/var/www/6029/public/favicon.ico'),
        ])),

        /**
         * 按文件名排除
         *
         * 不需要绝对路径，只按 basename 命中
         */
        'excludeFileNames'  => [
            'composer.lock',
            'package-lock.json',
            'yarn.lock',
            'pnpm-lock.yaml',
            'bun.lockb',
            '.DS_Store',
            'Thumbs.db',
        ],

        /**
         * 按 glob 模式排除
         *
         * 支持：
         * - '*.min.js'
         * - '*.map'
         * - '*.log'
         * - '*a/storage/*.log'
         * - '/var/www/6029/storage/*.log'
         */

        'excludePatterns' => [
            '*.min.js',
            '*.min.css',
            '*.map',
            '*.log',
            '*.sql',
            '*.cache',
        ],

        /**
         * 压缩配置
         */
        'compress'        => [
            'enabled'    => true,

            /**
             * 这里只是“有资格进入压缩流程”的扩展名
             * 类内部还会再做安全限制
             */
            'extensions' => [
                '.php',
                '.js',
                '.ts',
                '.jsx',
                '.tsx',
                '.vue',
            ],

            'removeLeadingWhitespace' => true,
            'collapseBlankLines'      => true,
        ],

        /**
         * 输出文件格式相关配置
         */
        'output'          => [
            'addHeaderMeta' => true,
            'filePrefix'    => 'code',
            'fileExtension' => '.txt',
        ],
    ];

    $result = $exporter->export($inputPaths, $options);

    print_r($result);