<?php

    declare(strict_types = 1);

    namespace Coco\codeExporter;

    use InvalidArgumentException;
    use RuntimeException;

    /**
     * AI 代码导出器
     *
     * 职责：
     * - 提供链式配置入口
     * - 组织规则集、扫描器、判定器、内容处理器、分包写入器
     * - 输出统一的导出结果结构
     */
    class AiCodeExporter
    {
        /**
         * 是否记录扫描阶段每个 accepted 文件的调试日志。
         */
        protected bool $debugLogAcceptedScanFiles = false;

        /**
         * scan.file.accepted 最多记录多少条。
         * 仅在 debugLogAcceptedScanFiles=true 时生效。
         */
        protected int $debugLogAcceptedScanFilesLimit = 100;

        /**
         * 是否启用调试日志。
         */
        protected bool $debugEnabled = false;

        /**
         * 调试日志文件路径。
         */
        protected ?string $debugLogFile = null;

        /**
         * 输入路径集合。
         */
        protected array $inputPaths = [];

        /**
         * 输出目录。
         */
        protected string $outputDir = './code';

        /**
         * 单个 bundle 最大字节数。
         */
        protected int $maxBundleBytes = 524288;

        /**
         * 单个源文件最大字节数。
         */
        protected int $maxSourceFileBytes = 2097152;

        /**
         * 二进制检测采样字节数。
         */
        protected int $binarySampleBytes = 8192;

        /**
         * 导出文件名前缀。
         */
        protected string $bundleFilePrefix = '__bundle_';

        /**
         * 导出文件扩展名。
         */
        protected string $bundleFileExtension = '.txt';

        /**
         * 是否扫描所有文件。
         */
        protected bool $scanAllFiles = false;

        /**
         * 是否仅保留文本文件。
         */
        protected bool $textFilesOnly = true;

        /**
         * 是否启用二进制检测。
         */
        protected bool $detectBinaryFiles = true;

        /**
         * 是否跳过大文件。
         */
        protected bool $skipLargeFiles = true;

        /**
         * 是否排除敏感文件。
         */
        protected bool $excludeSensitiveFiles = true;

        /**
         * 是否启用瘦身。
         */
        protected bool $compactionEnabled = true;

        /**
         * 是否允许移除前导空白。
         */
        protected bool $compactionRemoveLeadingWhitespace = true;

        /**
         * 是否允许合并连续空白行。
         */
        protected bool $compactionCollapseBlankLines = true;

        /**
         * 用户指定排除目录路径。
         */
        protected array $excludeDirs = [];

        /**
         * 用户指定排除文件路径。
         */
        protected array $excludeFiles = [];

        /**
         * 规则集。
         */
        protected ExportRuleSet $ruleSet;

        /**
         * 构造方法。
         */
        public function __construct()
        {
            $this->ruleSet = new ExportRuleSet();
        }


        public function debugAcceptedScanFiles(bool $enabled = true, int $limit = 100): static
        {
            if ($limit <= 0)
            {
                throw new InvalidArgumentException('debugAcceptedScanFiles limit 必须大于 0');
            }

            $this->debugLogAcceptedScanFiles      = $enabled;
            $this->debugLogAcceptedScanFilesLimit = $limit;

            return $this;
        }

        public function shouldDebugAcceptedScanFiles(): bool
        {
            return $this->debugLogAcceptedScanFiles;
        }

        public function getDebugAcceptedScanFilesLimit(): int
        {
            return $this->debugLogAcceptedScanFilesLimit;
        }

        /**
         * 追加排除模式。
         *
         * @param array $patterns
         *
         * @return static
         */
        public function excludePatterns(array $patterns): static
        {
            $this->ruleSet->addExcludePatterns($patterns);

            return $this;
        }

        /**
         * 追加排除路径片段。
         *
         * @param array $fragments
         *
         * @return static
         */
        public function excludePathFragments(array $fragments): static
        {
            $this->ruleSet->addExcludePathFragments($fragments);

            return $this;
        }

        /**
         * 追加包含正则。
         *
         * 说明：
         * - 正则直接匹配绝对路径
         * - 不做大小写转换
         * - 命中后会强制包含文件，忽略所有 excludeXXX 规则
         *
         * @param array $patterns
         *
         * @return static
         */
        public function includeRegexs(array $patterns): static
        {
            $this->ruleSet->addIncludeRegexs($patterns);

            return $this;
        }

        /**
         * 追加排除正则。
         *
         * 说明：
         * - 正则直接匹配绝对路径
         * - 不做大小写转换
         *
         * @param array $patterns
         *
         * @return static
         */
        public function excludeRegexs(array $patterns): static
        {
            $this->ruleSet->addExcludeRegexs($patterns);

            return $this;
        }

        /**
         * 执行导出。
         *
         * @return array
         */
        public function export(): array
        {
            if (empty($this->inputPaths))
            {
                throw new InvalidArgumentException('必须先设置输入路径 from()');
            }

            $this->initializeDebugLog();
            $outputDir = $this->prepareOutputDir($this->outputDir);
            $this->excludeDirs([$outputDir]);

            $normalizedExcludeDirs  = $this->normalizeExcludeDirs(array_keys($this->excludeDirs));
            $normalizedExcludeFiles = $this->normalizeExcludeFiles(array_keys($this->excludeFiles));

            $scanner    = new ProjectFileScanner($this->ruleSet, [
                $this,
                'debugLog',
            ]);
            $scanResult = $scanner->scan(array_keys($this->inputPaths), $normalizedExcludeDirs['valid'], $normalizedExcludeFiles['valid'], $outputDir);

            $decider = new FileSelectionDecider($this->ruleSet, [
                $this,
                'debugLog',
            ]);
            $decider->setScanAllFiles($this->scanAllFiles);
            $decider->setTextFilesOnly($this->textFilesOnly);
            $decider->setDetectBinaryFiles($this->detectBinaryFiles);
            $decider->setSkipLargeFiles($this->skipLargeFiles);
            $decider->setExcludeSensitiveFiles($this->excludeSensitiveFiles);
            $decider->setMaxSourceFileBytes($this->maxSourceFileBytes);
            $decider->setBinarySampleBytes($this->binarySampleBytes);

            $acceptedFiles = [];

            foreach ($scanResult['files'] as $fileMeta)
            {
                if ($decider->shouldAccept($fileMeta, $normalizedExcludeDirs['valid'], $normalizedExcludeFiles['valid']))
                {
                    $acceptedFiles[] = $fileMeta;
                }
            }

            usort($acceptedFiles, function(array $a, array $b): int {
                $clusterCompare = strcmp($a['clusterKey'], $b['clusterKey']);

                if ($clusterCompare !== 0)
                {
                    return $clusterCompare;
                }

                $priorityCompare = $b['priority'] <=> $a['priority'];

                if ($priorityCompare !== 0)
                {
                    return $priorityCompare;
                }

                return strcmp($a['absolutePath'], $b['absolutePath']);
            });

            $processor = new ExportContentProcessor($this->ruleSet, [
                $this,
                'debugLog',
            ]);
            $processor->setCompactionEnabled($this->compactionEnabled);
            $processor->setCompactionRemoveLeadingWhitespace($this->compactionRemoveLeadingWhitespace);
            $processor->setCompactionCollapseBlankLines($this->compactionCollapseBlankLines);

            $processedFiles = [];

            foreach ($acceptedFiles as $fileMeta)
            {
                $processed = $processor->process($fileMeta);

                if ($processed !== null)
                {
                    $processedFiles[] = $processed;
                }
            }

            $writer = new BundleWriter([
                $this,
                'debugLog',
            ]);
            $writer->setMaxBundleBytes($this->maxBundleBytes);
            $writer->setBundleFilePrefix($this->bundleFilePrefix);
            $writer->setBundleFileExtension($this->bundleFileExtension);

            $groups                = $writer->writeBundles($outputDir, $processedFiles);
            $acceptedFilesListFile = $writer->writeAcceptedFilesList($outputDir, $decider->getAcceptedFiles());
            $excludedFilesListFile = $writer->writeExcludedFilesList($outputDir, $decider->getExcludedFiles());

            $deciderWarnings = $decider->getWarnings();

            $warnings = [
                'missingInputPaths'    => $scanResult['missingInputPaths'],
                'invalidExcludeDirs'   => $normalizedExcludeDirs['invalid'],
                'invalidExcludeFiles'  => $normalizedExcludeFiles['invalid'],
                'unreadableFiles'      => array_values(array_unique(array_merge($deciderWarnings['unreadableFiles'], $processor->getWarnings()['unreadableFiles']))),
                'skippedBinaryFiles'   => $deciderWarnings['skippedBinaryFiles'],
                'skippedLargeFiles'    => $deciderWarnings['skippedLargeFiles'],
                'invalidIncludeRegexs' => $deciderWarnings['invalidIncludeRegexs'],
                'invalidExcludeRegexs' => $deciderWarnings['invalidExcludeRegexs'],
                'oversizedBlocks'      => $writer->getWarnings()['oversizedBlocks'],
            ];

            $scanStats = array_merge([
                'inputPathCount' => count($this->inputPaths),
            ], $scanResult['scanStats'], $decider->getStats(), $processor->getStats(), $writer->getStats());

            $selectionReport = $decider->getSelectionReport();

            $manifestMeta = [
                'allowedExtensions'               => $this->ruleSet->getAllowedExtensions(),
                'allowedSpecialFileNames'         => $this->ruleSet->getAllowedSpecialFileNames(),
                'leadingWhitespaceSafeExtensions' => $this->ruleSet->getLeadingWhitespaceSafeExtensions(),
                'compactibleExtensions'           => $this->ruleSet->getCompactibleExtensions(),
            ];

            $riskSummary                        = $scanResult['riskSummary'];
            $riskSummary['selectionSummary']    = $selectionReport['selectionSummary'];
            $riskSummary['selectionDetails']    = [
                'acceptedFilesListFile' => $acceptedFilesListFile,
                'excludedFilesListFile' => $excludedFilesListFile,
                'acceptedFileDetails'   => $selectionReport['acceptedFileDetails'],
                'excludedFileDetails'   => $selectionReport['excludedFileDetails'],
            ];
            $riskSummary['excludedByReason']    = $selectionReport['excludedByReason'];
            $riskSummary['includeMatchSummary'] = $selectionReport['includeMatchSummary'];
            $riskSummary['excludeMatchSummary'] = $selectionReport['excludeMatchSummary'];

            $overviewFile = $writer->writeOverview($outputDir, array_keys($this->inputPaths), $groups, $scanStats, $warnings, $riskSummary, $manifestMeta);

            $manifest = [
                'riskSummary'                       => $riskSummary,
                'generatedAt'                       => date('Y-m-d H:i:s'),
                'inputPaths'                        => array_keys($this->inputPaths),
                'outputDir'                         => $this->normalizePath($outputDir),
                'maxBundleBytes'                    => $this->maxBundleBytes,
                'maxSourceFileBytes'                => $this->maxSourceFileBytes,
                'scanAllFiles'                      => $this->scanAllFiles,
                'textFilesOnly'                     => $this->textFilesOnly,
                'detectBinaryFiles'                 => $this->detectBinaryFiles,
                'excludeSensitiveFiles'             => $this->excludeSensitiveFiles,
                'compactionEnabled'                 => $this->compactionEnabled,
                'compactionRemoveLeadingWhitespace' => $this->compactionRemoveLeadingWhitespace,
                'compactionCollapseBlankLines'      => $this->compactionCollapseBlankLines,
                'keepOnlyPrimaryTranslations'       => $this->ruleSet->shouldKeepOnlyPrimaryTranslations(),
                'primaryTranslations'               => $this->ruleSet->getPrimaryTranslations(),
                'allowedExtensions'                 => $this->ruleSet->getAllowedExtensions(),
                'allowedSpecialFileNames'           => $this->ruleSet->getAllowedSpecialFileNames(),
                'compactibleExtensions'             => $this->ruleSet->getCompactibleExtensions(),
                'leadingWhitespaceSafeExtensions'   => $this->ruleSet->getLeadingWhitespaceSafeExtensions(),
                'excludeExtensions'                 => $this->ruleSet->getExcludeExtensions(),
                'excludeSuffixes'                   => $this->ruleSet->getExcludeSuffixes(),
                'excludeDirNames'                   => $this->ruleSet->getExcludeDirNames(),
                'excludeFileNames'                  => $this->ruleSet->getExcludeFileNames(),
                'excludePatterns'                   => $this->ruleSet->getExcludePatterns(),
                'excludePathFragments'              => $this->ruleSet->getExcludePathFragments(),
                'includeRegexs'                     => $this->ruleSet->getIncludeRegexs(),
                'excludeRegexs'                     => $this->ruleSet->getExcludeRegexs(),
                'bundleCount'                       => count($groups),
                'scanStats'                         => $scanStats,
                'warnings'                          => $warnings,
                'groups'                            => $groups,
            ];

            $manifestFile = $writer->writeManifest($outputDir, $manifest);

            return [
                'outputDir'             => $this->normalizePath($outputDir),
                'overviewFile'          => $overviewFile,
                'manifestFile'          => $manifestFile,
                'acceptedFilesListFile' => $acceptedFilesListFile,
                'excludedFilesListFile' => $excludedFilesListFile,
                'debugLogFile'          => $this->debugLogFile,
                'groupCount'            => count($groups),
                'fileCount'             => count($acceptedFiles),
                'scanStats'             => $scanStats,
                'warnings'              => $warnings,
                'riskSummary'           => $riskSummary,
                'groups'                => $groups,
            ];
        }


        /**
         * 创建实例。
         *
         * @return static
         */
        public static function make(): static
        {
            return new static();
        }

        /**
         * 应用面向 AI 审查的默认策略。
         *
         * @return static
         */
        public function forAiReview(): static
        {
            $this->scanAllFiles                      = false;
            $this->textFilesOnly                     = true;
            $this->detectBinaryFiles                 = true;
            $this->skipLargeFiles                    = true;
            $this->excludeSensitiveFiles             = true;
            $this->compactionEnabled                 = true;
            $this->compactionRemoveLeadingWhitespace = true;
            $this->compactionCollapseBlankLines      = true;

            $this->ruleSet->setKeepOnlyPrimaryTranslations(true);
            $this->ruleSet->setPrimaryTranslations([
                'en',
                'en_us',
                'zh',
                'zh-cn',
                'zh_cn',
                'zh-hans',
                'zh_hans',
                'zh-tw',
                'zh_tw',
            ]);

            return $this;
        }

        /**
         * 设置输入路径。
         *
         * @param string|array $paths
         *
         * @return static
         */
        public function from(string|array $paths): static
        {
            foreach ((array)$paths as $path)
            {
                $this->addPath((string)$path);
            }

            return $this;
        }

        /**
         * 追加输入路径。
         *
         * @param string $path
         *
         * @return static
         */
        public function addPath(string $path): static
        {
            $path = trim($path);

            if ($path !== '')
            {
                $this->inputPaths[$path] = true;
            }

            return $this;
        }

        /**
         * 设置输出目录。
         *
         * @param string $outputDir
         *
         * @return static
         */
        public function to(string $outputDir): static
        {
            $outputDir = trim($outputDir);

            if ($outputDir === '')
            {
                throw new InvalidArgumentException('输出目录不能为空');
            }

            $this->outputDir = $outputDir;

            return $this;
        }

        /**
         * 设置 bundle 最大字节数。
         *
         * @param int $bytes
         *
         * @return static
         */
        public function maxBundleBytes(int $bytes): static
        {
            if ($bytes <= 0)
            {
                throw new InvalidArgumentException('maxBundleBytes 必须大于 0');
            }

            $this->maxBundleBytes = $bytes;

            return $this;
        }

        /**
         * 设置源文件最大字节数。
         *
         * @param int $bytes
         *
         * @return static
         */
        public function maxSourceFileBytes(int $bytes): static
        {
            if ($bytes <= 0)
            {
                throw new InvalidArgumentException('maxSourceFileBytes 必须大于 0');
            }

            $this->maxSourceFileBytes = $bytes;

            return $this;
        }

        /**
         * 设置二进制检测采样字节数。
         *
         * @param int $bytes
         *
         * @return static
         */
        public function binarySampleBytes(int $bytes): static
        {
            if ($bytes <= 0)
            {
                throw new InvalidArgumentException('binarySampleBytes 必须大于 0');
            }

            $this->binarySampleBytes = $bytes;

            return $this;
        }

        /**
         * 设置导出文件名前缀。
         *
         * @param string $prefix
         *
         * @return static
         */
        public function bundleFilePrefix(string $prefix): static
        {
            $prefix = trim($prefix);

            if ($prefix === '')
            {
                throw new InvalidArgumentException('bundleFilePrefix 不能为空');
            }

            $this->bundleFilePrefix = $prefix;

            return $this;
        }

        /**
         * 设置导出文件扩展名。
         *
         * @param string $extension
         *
         * @return static
         */
        public function bundleFileExtension(string $extension): static
        {
            $extension = trim($extension);

            if ($extension === '')
            {
                throw new InvalidArgumentException('bundleFileExtension 不能为空');
            }

            if ($extension[0] !== '.')
            {
                $extension = '.' . $extension;
            }

            $this->bundleFileExtension = strtolower($extension);

            return $this;
        }

        /**
         * 设置是否扫描所有文件。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function scanAllFiles(bool $enabled = true): static
        {
            $this->scanAllFiles = $enabled;

            return $this;
        }

        /**
         * 设置是否仅保留文本文件。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function textFilesOnly(bool $enabled = true): static
        {
            $this->textFilesOnly = $enabled;

            return $this;
        }

        /**
         * 设置是否启用二进制检测。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function detectBinaryFiles(bool $enabled = true): static
        {
            $this->detectBinaryFiles = $enabled;

            return $this;
        }

        /**
         * 设置是否跳过大文件。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function skipLargeFiles(bool $enabled = true): static
        {
            $this->skipLargeFiles = $enabled;

            return $this;
        }

        /**
         * 设置是否排除敏感文件。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function excludeSensitiveFiles(bool $enabled = true): static
        {
            $this->excludeSensitiveFiles = $enabled;

            return $this;
        }

        /**
         * 设置允许扩展白名单。
         *
         * @param array $extensions
         *
         * @return static
         */
        public function includeExtensions(array $extensions): static
        {
            $this->ruleSet->setAllowedExtensions($extensions);
            $this->scanAllFiles = false;

            return $this;
        }

        /**
         * 追加排除扩展名。
         *
         * @param array $extensions
         *
         * @return static
         */
        public function excludeExtensions(array $extensions): static
        {
            $this->ruleSet->addExcludeExtensions($extensions);

            return $this;
        }

        /**
         * 追加排除后缀。
         *
         * @param array $suffixes
         *
         * @return static
         */
        public function excludeSuffixes(array $suffixes): static
        {
            $this->ruleSet->addExcludeSuffixes($suffixes);

            return $this;
        }

        /**
         * 追加排除目录路径。
         *
         * @param array $dirs
         *
         * @return static
         */
        public function excludeDirs(array $dirs): static
        {
            foreach ($dirs as $dir)
            {
                $dir = trim((string)$dir);

                if ($dir === '')
                {
                    continue;
                }

                $this->excludeDirs[$dir] = true;
            }

            return $this;
        }

        /**
         * 追加排除目录名。
         *
         * @param array $dirNames
         *
         * @return static
         */
        public function excludeDirNames(array $dirNames): static
        {
            $this->ruleSet->addExcludeDirNames($dirNames);

            return $this;
        }

        /**
         * 追加排除文件路径。
         *
         * @param array $files
         *
         * @return static
         */
        public function excludeFiles(array $files): static
        {
            foreach ($files as $file)
            {
                $file = trim((string)$file);

                if ($file === '')
                {
                    continue;
                }

                $this->excludeFiles[$file] = true;
            }

            return $this;
        }

        /**
         * 追加排除文件名。
         *
         * @param array $fileNames
         *
         * @return static
         */
        public function excludeFileNames(array $fileNames): static
        {
            $this->ruleSet->addExcludeFileNames($fileNames);

            return $this;
        }


        /**
         * 设置主要翻译语言。
         *
         * @param array $locales
         *
         * @return static
         */
        public function keepPrimaryTranslations(array $locales): static
        {
            $this->ruleSet->setKeepOnlyPrimaryTranslations(true);
            $this->ruleSet->setPrimaryTranslations($locales);

            return $this;
        }

        /**
         * 设置是否启用瘦身。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function enableCompaction(bool $enabled = true): static
        {
            $this->compactionEnabled = $enabled;

            return $this;
        }

        /**
         * 设置是否移除前导空白。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function removeLeadingWhitespace(bool $enabled = true): static
        {
            $this->compactionRemoveLeadingWhitespace = $enabled;

            return $this;
        }

        /**
         * 设置是否合并连续空白行。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function collapseBlankLines(bool $enabled = true): static
        {
            $this->compactionCollapseBlankLines = $enabled;

            return $this;
        }

        /**
         * 设置调试开关。
         *
         * @param bool $enabled
         *
         * @return static
         */
        public function enableDebug(bool $enabled = true): static
        {
            $this->debugEnabled = $enabled;

            return $this;
        }

        /**
         * 设置调试日志路径。
         *
         * @param string $filePath
         *
         * @return static
         */
        public function debugLogFile(string $filePath): static
        {
            $filePath = trim($filePath);

            if ($filePath === '')
            {
                throw new InvalidArgumentException('debugLogFile 不能为空');
            }

            $this->debugLogFile = $filePath;

            return $this;
        }

        /**
         * 初始化调试日志。
         *
         * @return void
         */
        protected function initializeDebugLog(): void
        {
            if (!$this->debugEnabled)
            {
                return;
            }

            if ($this->debugLogFile === null)
            {
                $this->debugLogFile = $this->normalizePath(dirname(__DIR__) . '/runtime/debug/ai_code_exporter.log');
            }

            $dir = dirname($this->debugLogFile);

            if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir))
            {
                throw new RuntimeException("调试日志目录创建失败: {$dir}");
            }

            if (file_put_contents($this->debugLogFile, '') === false)
            {
                throw new RuntimeException("调试日志文件初始化失败: {$this->debugLogFile}");
            }
        }

        /**
         * 写调试日志。
         *
         * @param string $tag
         * @param array  $context
         *
         * @return void
         */
        public function debugLog(string $tag, array $context = []): void
        {
            if (!$this->debugEnabled || $this->debugLogFile === null)
            {
                return;
            }

            $line = '[' . date('Y-m-d H:i:s') . '] ' . $tag . ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

            echo $line;

            file_put_contents($this->debugLogFile, $line, FILE_APPEND);
        }

        /**
         * 规范化排除目录路径。
         *
         * @param array $excludeDirs
         *
         * @return array
         */
        protected function normalizeExcludeDirs(array $excludeDirs): array
        {
            $valid   = [];
            $invalid = [];

            foreach ($excludeDirs as $dir)
            {
                if (!file_exists($dir) || !is_dir($dir))
                {
                    $invalid[] = $dir;
                    continue;
                }

                $realDir = realpath($dir);

                if ($realDir === false)
                {
                    $invalid[] = $dir;
                    continue;
                }

                $valid[$this->normalizePath($realDir)] = true;
            }

            return [
                'valid'   => array_keys($valid),
                'invalid' => $invalid,
            ];
        }

        /**
         * 规范化排除文件路径。
         *
         * @param array $excludeFiles
         *
         * @return array
         */
        protected function normalizeExcludeFiles(array $excludeFiles): array
        {
            $valid   = [];
            $invalid = [];

            foreach ($excludeFiles as $file)
            {
                if (!file_exists($file) || !is_file($file))
                {
                    $invalid[] = $file;
                    continue;
                }

                $realFile = realpath($file);

                if ($realFile === false)
                {
                    $invalid[] = $file;
                    continue;
                }

                $valid[$this->normalizePath($realFile)] = true;
            }

            return [
                'valid'   => array_keys($valid),
                'invalid' => $invalid,
            ];
        }

        /**
         * 准备输出目录。
         *
         * @param string $outputDir
         *
         * @return string
         */
        protected function prepareOutputDir(string $outputDir): string
        {
            $realOutputDir = realpath($outputDir);

            if ($realOutputDir !== false)
            {
                return $realOutputDir;
            }

            if (!is_dir($outputDir) && !mkdir($outputDir, 0777, true) && !is_dir($outputDir))
            {
                throw new RuntimeException("输出目录创建失败: {$outputDir}");
            }

            $realOutputDir = realpath($outputDir);

            if ($realOutputDir === false)
            {
                throw new RuntimeException("无法获取输出目录绝对路径: {$outputDir}");
            }

            return $realOutputDir;
        }

        /**
         * 规范化路径。
         *
         * @param string $path
         *
         * @return string
         */
        protected function normalizePath(string $path): string
        {
            return str_replace('\\', '/', $path);
        }
    }