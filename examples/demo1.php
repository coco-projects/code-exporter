<?php

    declare(strict_types = 1);

    use Coco\codeExporter\AiCodeExporter;

    require '../vendor/autoload.php';

    $exporter = new AiCodeExporter();

    $inputPaths = [
        realpath('/var/www/6026/coco-typesense'),

        //        realpath(__DIR__ . '/../../6026/coco-typesense/examples'),
        //        realpath(__DIR__ . '/../../6026/coco-typesense/py'),
        //        realpath(__DIR__ . '/../../6026/coco-typesense/src'),
        //        realpath(__DIR__ . '/../../6026/coco-typesense/composer.json'),
    ];

    $options = [
        /**
         * 每个输出合并文件允许承载的“正文代码行数”上限。
         *
         * 说明：
         * - 这里按“处理后的代码正文行数”分组，不按原始行数。
         * - 不包含输出包装行：
         *   - group 头信息
         *   - 每个源文件的 start / end 标记
         *   - 每个源文件块前面的元信息行
         *
         * 作用：
         * - 控制导出后每个 codeN.txt 的体积，避免单文件太大，不方便发给 AI。
         *
         * 不加时默认：
         * - 5000
         *
         * 建议：
         * - 如果你要发给 AI，常用 5000 ~ 12000 之间
         * - 你现在用 8000 比较合适
         */
        'maxLinesPerFile' => 8000,

        /**
         * 导出文件输出目录。
         *
         * 说明：
         * - 所有合并后的结果文件都会写到这个目录中
         * - 如果目录不存在，类会自动创建
         * - 输出文件名由 output.filePrefix + 序号 + output.fileExtension 组成
         *
         * 作用：
         * - 指定导出结果保存位置
         *
         * 不加时默认：
         * - ./code
         *
         * 当前示例效果：
         * - 会输出到 ./typesense_search_code
         * - 例如生成：
         *   - ./typesense_search_code/code1.txt
         *   - ./typesense_search_code/code2.txt
         */
        'outputDir'       => './typesense_search_code',

        /**
         * 允许扫描并导出的文件扩展名列表。
         *
         * 说明：
         * - 这里只决定“哪些文件会进入扫描结果”
         * - 不决定这些文件是否会执行压缩
         * - 扩展名大小写不敏感，内部会标准化成小写
         * - 写 '.php' 或 'php' 都可以，建议统一写带点形式
         *
         * 作用：
         * - 过滤你真正想发给 AI 的文件类型
         *
         * 不加时默认：
         * - ['.php', '.inc']
         *
         * 如果写成：
         * - '*'
         * 表示扫描所有文件
         *
         * 影响：
         * - 这里包含的文件才可能进入最终导出
         * - 即使 compress.enabled = true，不在这里的文件也不会被导出
         */
        'extensions'      => [
            // PHP 源码
            '.php',
            // JSON 配置
            '.json',
            // Python 源码
            '.py',
            // 纯文本资源 / 词典 / 说明文件
            '.txt',
        ],

        /**
         * 手动排除的目录绝对路径列表。
         *
         * 说明：
         * - 这里每一项都应该是“目录的绝对路径”
         * - 命中这些目录本身，或其子目录 / 子文件，都会被跳过
         * - 不存在的目录不会报 fatal error，只会进入 warnings.invalidExcludeDirs
         *
         * 作用：
         * - 在自动排除目录之外，再额外排除你明确不想扫描的位置
         *
         * 不加时默认：
         * - []
         *
         * 默认自动排除仍然会生效，即使你这里不传也会自动忽略一些常见且高可信的非业务目录，例如：
         * - vendor
         * - node_modules
         * - .git
         * - __pycache__
         * - .idea
         * - .vscode
         * - .svn
         * - .hg
         * - .pytest_cache
         * - .mypy_cache
         * - .tox
         *
         * 注意：
         * - 像 build、dist 这类可能被业务正常使用的目录名，当前不会默认自动排除
         * - 如果你确实要排除它们，建议通过 excludeDirs 传绝对路径精确排除
         *
         */
        'excludeDirs'     => [
//            realpath('/var/www/6026/coco-typesense/vendor'),
        ],

        /**
         * 压缩配置。
         *
         * 说明：
         * - 这里的“压缩”不是 minify，不会把代码合成一行
         * - 当前类的目标只是为了发给 AI，去掉明显无意义空白
         *
         * 当前压缩规则：
         * 1. 统一换行符为 \n
         * 2. 去掉每一行最前面的空格 / tab
         * 3. 多个连续空白行压缩成一个空白行
         *
         * 注意：
         * - 为避免误伤缩进敏感语言，类内部已经硬性限制：
         *   只有 PHP / JS / TS 一类文件才会真正执行“去前导空白”
         * - 即使你这里传入别的扩展名，内部也会自动过滤掉不安全类型
         */
        'compress'        => [

            /**
             * 是否开启压缩。
             *
             * 作用：
             * - true：对允许压缩的文件执行“去前导空白 + 合并空白行”
             * - false：不执行压缩，这些文件只会统一换行符
             *
             * 不加时默认：
             * - false
             *
             * 影响：
             * - true 时，PHP / JS 等代码体积会明显下降，更适合发给 AI
             * - false 时，输出更接近原始文件格式，但 token 更大
             */
            'enabled'                 => true,

            /**
             * 允许执行压缩的扩展名列表。
             *
             * 说明：
             * - 这里只决定“哪些扩展名有资格进入压缩流程”
             * - 但最终是否真压缩，还会被类内部安全规则再过滤一次
             * - 当前类内部只允许压缩：
             *   - .php
             *   - .js
             *   - .ts
             *   - .jsx
             *   - .tsx
             *   - .mjs
             *   - .cjs
             *   - .vue
             *
             * 所以像：
             * - .py
             * - .json
             * 即使你写进来，也不会做“去前导空白”
             *
             * 不加时默认：
             * - ['.php', '.js']
             *
             * 建议：
             * - 一般保持默认即可
             */
            'extensions'              => [
                '.php',
                '.js',
            ],

            /**
             * 是否去掉每一行最前面的空白字符。
             *
             * 说明：
             * - 只去掉行首空格 / tab
             * - 不删除行中间空格
             * - 不删除注释
             * - 不删除换行
             *
             * 作用：
             * - 这是当前减少 token 的主要来源
             *
             * 不加时默认：
             * - true
             *
             * 影响：
             * - true：像 PHP / JS 的缩进会被去掉，明显减小体积
             * - false：保留原始缩进，仅在需要时做其他压缩动作
             */
            'removeLeadingWhitespace' => true,

            /**
             * 是否把多个连续空白行压缩成一个空白行。
             *
             * 说明：
             * - 例如原来连续 3 个空白行
             * - 最终只保留 1 个空白行
             * - 不会直接删到完全没有空白行
             *
             * 作用：
             * - 继续减少无意义 token
             * - 同时尽量保留代码的大结构分段感
             *
             * 不加时默认：
             * - true
             *
             * 影响：
             * - true：更紧凑
             * - false：保留原始空白段落数量
             */
            'collapseBlankLines'      => true,
        ],

        /**
         * 输出文件格式相关配置。
         *
         * 作用：
         * - 控制最终 codeN.txt 的文件名和是否写头信息
         */
        'output'          => [

            /**
             * 是否在每个导出文件顶部添加头信息。
             *
             * 头信息包含：
             * - 生成时间
             * - 是否开启压缩
             * - 压缩扩展名
             * - 压缩规则
             * - 源文件数量
             * - 总正文行数
             * - 总正文字节数
             * - transform_summary
             * - wrapper_line_count
             *
             * 作用：
             * - 方便你查看导出文件整体情况
             * - 也方便 AI 理解这是一个“合并导出包”
             *
             * 不加时默认：
             * - true
             *
             * 影响：
             * - true：输出更清晰，但会多一点包装文字
             * - false：文件更纯粹，只保留每个源文件块
             */
            'addHeaderMeta' => true,

            /**
             * 输出文件名前缀。
             *
             * 说明：
             * - 最终文件名格式：
             *   filePrefix + 序号 + fileExtension
             *
             * 例如：
             * - code1.txt
             * - code2.txt
             *
             * 不加时默认：
             * - code
             */
            'filePrefix'    => 'code',

            /**
             * 输出文件扩展名。
             *
             * 说明：
             * - 如果不写点，类内部会自动补成带点形式
             *
             * 例如：
             * - '.txt'
             * - 'txt'
             * 都可以
             *
             * 不加时默认：
             * - .txt
             */
            'fileExtension' => '.txt',
        ],
    ];

    $result = $exporter->export($inputPaths, $options);

    print_r($result);