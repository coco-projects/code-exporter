<?php

    declare(strict_types = 1);

    namespace Coco\codeExporter;

    /**
     * 文件选择判定器
     *
     * 职责：
     * - 对扫描到的候选文件执行单文件级过滤
     * - 第 1 步：强规则绝对排除（敏感/大文件/二进制）
     * - 第 2 步：执行 includeRegexs，对命中文件打强制包含标签
     * - 第 3 步：执行所有 exclude 规则；若已被强制包含，则忽略所有 exclude 结果
     */
    class FileSelectionDecider
    {


        /**
         * 告警信息。
         */
        protected array $warnings = [
            'unreadableFiles'      => [],
            'skippedBinaryFiles'   => [],
            'skippedLargeFiles'    => [],
            'invalidIncludeRegexs' => [],
            'invalidExcludeRegexs' => [],
        ];

        /**
         * 最终通过的文件绝对路径。
         */
        protected array $acceptedFiles = [];

        /**
         * 最终通过文件明细。
         */
        protected array $acceptedFileDetails = [];

        /**
         * 最终排除的文件绝对路径。
         */
        protected array $excludedFiles = [];

        /**
         * 最终排除文件明细。
         */
        protected array $excludedFileDetails = [];

        /**
         * include 命中统计。
         */
        protected array $includeMatchCounter = [];

        /**
         * exclude 命中统计。
         */
        protected array $excludeMatchCounter = [
            'excludePathFragments' => [],
            'excludeRegexs'        => [],
        ];

        /**
         * 非法 include 正则缓存。
         */
        protected array $invalidIncludeRegexMap = [];

        /**
         * 非法 exclude 正则缓存。
         */
        protected array $invalidExcludeRegexMap = [];

        /**
         * force include 覆盖 exclude 的文件数。
         */
        protected int $forceIncludedOverrideExcludeCount = 0;

        /**
         * 规则集。
         */
        protected ExportRuleSet $ruleSet;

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
         * 单个源文件允许处理的最大字节数。
         */
        protected int $maxSourceFileBytes = 2097152;

        /**
         * 二进制检测采样字节数。
         */
        protected int $binarySampleBytes = 8192;

        /**
         * 调试日志回调。
         *
         * @var callable|null
         */
        protected $debugLogger;

        /**
         * 统计信息。
         */
        protected array $stats = [
            'acceptedFileCount'               => 0,
            'excludedFileCount'               => 0,
            'forceIncludedCount'              => 0,
            'excludedByFileCount'             => 0,
            'excludedByFileNameCount'         => 0,
            'excludedByPatternCount'          => 0,
            'excludedByPathFragmentCount'     => 0,
            'excludedByAllowedExtensionCount' => 0,
            'excludedByBlockedExtensionCount' => 0,
            'excludedBySuffixCount'           => 0,
            'excludedByBinaryDetectionCount'  => 0,
            'excludedBySizeCount'             => 0,
            'excludedByTranslationCount'      => 0,
            'excludedByRegexCount'            => 0,
            'excludedByDirCount'              => 0,
            'excludedByDirNameCount'          => 0,
        ];

        /**
         * 构造方法。
         *
         * @param ExportRuleSet $ruleSet
         * @param callable|null $debugLogger
         */
        public function __construct(ExportRuleSet $ruleSet, ?callable $debugLogger = null)
        {
            $this->ruleSet     = $ruleSet;
            $this->debugLogger = $debugLogger;
        }


        public function getAcceptedFileDetails(): array
        {
            return array_values($this->acceptedFileDetails);
        }

        public function getExcludedFileDetails(): array
        {
            return array_values($this->excludedFileDetails);
        }


        /**
         * 设置是否扫描所有文件。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setScanAllFiles(bool $enabled): void
        {
            $this->scanAllFiles = $enabled;
        }

        /**
         * 设置是否仅保留文本文件。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setTextFilesOnly(bool $enabled): void
        {
            $this->textFilesOnly = $enabled;
        }

        /**
         * 设置是否启用二进制检测。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setDetectBinaryFiles(bool $enabled): void
        {
            $this->detectBinaryFiles = $enabled;
        }

        /**
         * 设置是否跳过大文件。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setSkipLargeFiles(bool $enabled): void
        {
            $this->skipLargeFiles = $enabled;
        }

        /**
         * 设置是否排除敏感文件。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setExcludeSensitiveFiles(bool $enabled): void
        {
            $this->excludeSensitiveFiles = $enabled;
        }

        /**
         * 设置最大源文件字节数。
         *
         * @param int $bytes
         *
         * @return void
         */
        public function setMaxSourceFileBytes(int $bytes): void
        {
            $this->maxSourceFileBytes = $bytes;
        }

        /**
         * 设置二进制采样字节数。
         *
         * @param int $bytes
         *
         * @return void
         */
        public function setBinarySampleBytes(int $bytes): void
        {
            $this->binarySampleBytes = $bytes;
        }

        /**
         * 判断文件是否允许进入导出流程。
         *
         * 规则顺序：
         * 1. 强规则绝对排除：敏感 / 大文件 / 二进制
         * 2. includeRegexs：命中则打强制包含标签
         * 3. 统一执行所有 exclude 规则
         * 4. 若命中 includeRegexs，则忽略所有 exclude 规则，最终放行
         *
         * @param array $fileMeta
         * @param array $excludeDirs
         * @param array $excludeFiles
         *
         * @return bool
         */
        public function shouldAccept(array $fileMeta, array $excludeDirs, array $excludeFiles): bool
        {
            $filePath = $fileMeta['absolutePath'];

            /**
             * 第 1 步：强规则绝对排除
             */
            $strongRejectReason = $this->matchStrongRejectReason($filePath);

            if ($strongRejectReason !== null)
            {
                $this->recordExcludedFile($fileMeta, $strongRejectReason);

                return false;
            }

            /**
             * 第 2 步：includeRegexs 命中则打标签
             * 说明：
             * - 必须匹配绝对路径
             * - 不做大小写转换
             */
            $forceIncluded         = false;
            $matchedIncludePattern = $this->matchIncludeRegex($filePath);

            if ($matchedIncludePattern !== null)
            {
                $forceIncluded = true;
                $this->stats['forceIncludedCount']++;
                $this->includeMatchCounter[$matchedIncludePattern] = ($this->includeMatchCounter[$matchedIncludePattern] ?? 0) + 1;

                $this->debug('file.force_included', [
                    'file'           => $filePath,
                    'includePattern' => $matchedIncludePattern,
                ]);
            }

            /**
             * allowedExtensions 规则：
             * - 普通文件仍然受白名单限制
             * - 命中 includeRegexs 的文件忽略 allowedExtensions
             */
            if (!$forceIncluded && !$this->matchesAllowedExtensions($filePath))
            {
                $this->stats['excludedByAllowedExtensionCount']++;
                $this->recordExcludedFile($fileMeta, [
                    'reason' => 'excludedByAllowedExtension',
                    'rule'   => 'allowedExtensions',
                ]);

                return false;
            }

            if ($this->ruleSet->shouldKeepOnlyPrimaryTranslations() && $this->isTranslationFile($filePath) && !$this->isPrimaryTranslationFile($filePath))
            {
                $this->stats['excludedByTranslationCount']++;

                if (!$forceIncluded)
                {
                    $this->recordExcludedFile($fileMeta, [
                        'reason' => 'excludedByTranslation',
                        'rule'   => 'primaryTranslations',
                    ]);

                    return false;
                }
            }

            /**
             * 第 3 步：统一执行所有 exclude 规则
             * 若已命中 includeRegexs，则最终忽略所有 exclude 结果。
             */
            $excludeReason         = $this->matchAnyExcludeReason($filePath, $excludeDirs, $excludeFiles);
            $overrideExclude       = false;
            $matchedExcludedReason = null;

            if ($excludeReason !== null)
            {
                if (!$forceIncluded)
                {
                    $this->recordExcludedFile($fileMeta, $excludeReason);

                    return false;
                }

                $overrideExclude       = true;
                $matchedExcludedReason = $excludeReason;
                $this->forceIncludedOverrideExcludeCount++;

                $this->debug('file.force_included_override_exclude', [
                    'file'                  => $filePath,
                    'includePattern'        => $matchedIncludePattern,
                    'matchedExcludedReason' => $matchedExcludedReason,
                ]);
            }

            $this->recordAcceptedFile($fileMeta, [
                'forceIncluded'         => $forceIncluded,
                'includePattern'        => $matchedIncludePattern,
                'overrideExclude'       => $overrideExclude,
                'matchedExcludedReason' => $matchedExcludedReason,
            ]);

            return true;
        }

        /**
         * 返回统计信息。
         *
         * @return array
         */
        public function getStats(): array
        {
            return $this->stats;
        }

        /**
         * 返回告警信息。
         *
         * @return array
         */
        public function getWarnings(): array
        {
            return [
                'unreadableFiles'      => array_values(array_unique($this->warnings['unreadableFiles'])),
                'skippedBinaryFiles'   => array_values(array_unique($this->warnings['skippedBinaryFiles'])),
                'skippedLargeFiles'    => array_values(array_unique($this->warnings['skippedLargeFiles'])),
                'invalidIncludeRegexs' => array_values(array_keys($this->warnings['invalidIncludeRegexs'])),
                'invalidExcludeRegexs' => array_values(array_keys($this->warnings['invalidExcludeRegexs'])),
            ];
        }

        /**
         * 返回最终通过的文件列表。
         *
         * @return array
         */
        public function getAcceptedFiles(): array
        {
            return array_values(array_keys($this->acceptedFiles));
        }

        /**
         * 返回最终排除的文件列表。
         *
         * @return array
         */
        public function getExcludedFiles(): array
        {
            return array_values(array_keys($this->excludedFiles));
        }

        /**
         * 返回选择报告摘要。
         *
         * @return array
         */
        public function getSelectionReport(): array
        {
            return [
                'selectionSummary'    => [
                    'acceptedFileCount'                 => count($this->acceptedFiles),
                    'excludedFileCount'                 => count($this->excludedFiles),
                    'forceIncludedCount'                => $this->stats['forceIncludedCount'],
                    'forceIncludedOverrideExcludeCount' => $this->forceIncludedOverrideExcludeCount,
                ],
                'excludedByReason'    => [
                    'excludedByFileCount'             => $this->stats['excludedByFileCount'],
                    'excludedByFileNameCount'         => $this->stats['excludedByFileNameCount'],
                    'excludedByPatternCount'          => $this->stats['excludedByPatternCount'],
                    'excludedByPathFragmentCount'     => $this->stats['excludedByPathFragmentCount'],
                    'excludedByAllowedExtensionCount' => $this->stats['excludedByAllowedExtensionCount'],
                    'excludedByBlockedExtensionCount' => $this->stats['excludedByBlockedExtensionCount'],
                    'excludedBySuffixCount'           => $this->stats['excludedBySuffixCount'],
                    'excludedByBinaryDetectionCount'  => $this->stats['excludedByBinaryDetectionCount'],
                    'excludedBySizeCount'             => $this->stats['excludedBySizeCount'],
                    'excludedByTranslationCount'      => $this->stats['excludedByTranslationCount'],
                    'excludedByRegexCount'            => $this->stats['excludedByRegexCount'],
                    'excludedByDirCount'              => $this->stats['excludedByDirCount'],
                    'excludedByDirNameCount'          => $this->stats['excludedByDirNameCount'],
                ],
                'includeMatchSummary' => $this->formatCounterAsList($this->includeMatchCounter),
                'excludeMatchSummary' => [
                    'excludePathFragments' => $this->formatCounterAsList($this->excludeMatchCounter['excludePathFragments']),
                    'excludeRegexs'        => $this->formatCounterAsList($this->excludeMatchCounter['excludeRegexs']),
                ],
                'acceptedFileDetails' => $this->getAcceptedFileDetails(),
                'excludedFileDetails' => $this->getExcludedFileDetails(),
            ];
        }

        protected function isValidRegexPattern(string $pattern, string $type): bool
        {
            if ($type === 'include')
            {
                if (isset($this->invalidIncludeRegexMap[$pattern]))
                {
                    return false;
                }

                $result = @preg_match($pattern, '');

                if ($result === false)
                {
                    $this->invalidIncludeRegexMap[$pattern]           = true;
                    $this->warnings['invalidIncludeRegexs'][$pattern] = true;

                    $this->debug('regex.invalid_include', [
                        'pattern' => $pattern,
                    ]);

                    return false;
                }

                return true;
            }

            if (isset($this->invalidExcludeRegexMap[$pattern]))
            {
                return false;
            }

            $result = @preg_match($pattern, '');

            if ($result === false)
            {
                $this->invalidExcludeRegexMap[$pattern]           = true;
                $this->warnings['invalidExcludeRegexs'][$pattern] = true;

                $this->debug('regex.invalid_exclude', [
                    'pattern' => $pattern,
                ]);

                return false;
            }

            return true;
        }

        /**
         * 判断强规则绝对排除原因。
         *
         * @param string $filePath
         *
         * @return array|null
         */
        protected function matchStrongRejectReason(string $filePath): ?array
        {
            $fileName      = basename($filePath);
            $fileNameLower = strtolower($fileName);

            if ($this->excludeSensitiveFiles)
            {
                if ($fileNameLower !== '.env.example' && $fileNameLower !== '.env.dist')
                {
                    if ($this->matchesPatterns($fileName, $this->ruleSet->getDefaultSensitivePatterns()))
                    {
                        return [
                            'reason' => 'excludedBySensitiveFile',
                            'rule'   => 'defaultSensitivePatterns',
                        ];
                    }
                }
            }

            if ($this->skipLargeFiles && is_file($filePath))
            {
                $size = @filesize($filePath);

                if (is_int($size) && $size > $this->maxSourceFileBytes)
                {
                    $this->stats['excludedBySizeCount']++;
                    $this->warnings['skippedLargeFiles'][] = $filePath;

                    return [
                        'reason' => 'excludedBySize',
                        'rule'   => 'maxSourceFileBytes',
                    ];
                }
            }

            if ($this->textFilesOnly && $this->detectBinaryFiles && !$this->isLikelyTextFile($filePath))
            {
                $this->stats['excludedByBinaryDetectionCount']++;
                $this->warnings['skippedBinaryFiles'][] = $filePath;

                return [
                    'reason' => 'excludedByBinaryDetection',
                    'rule'   => 'binaryDetection',
                ];
            }

            return null;
        }

        /**
         * 匹配 includeRegexs。
         *
         * 说明：
         * - 直接对绝对路径做 preg_match
         * - 不做大小写转换
         *
         * @param string $filePath
         *
         * @return string|null
         */
        protected function matchIncludeRegex(string $filePath): ?string
        {
            foreach ($this->ruleSet->getIncludeRegexs() as $pattern)
            {
                if (!$this->isValidRegexPattern($pattern, 'include'))
                {
                    continue;
                }

                $result = preg_match($pattern, $filePath);

                if ($result === 1)
                {
                    return $pattern;
                }
            }

            return null;
        }

        /**
         * 匹配任意排除原因。
         *
         * @param string $filePath
         * @param array  $excludeDirs
         * @param array  $excludeFiles
         *
         * @return array|null
         */
        protected function matchAnyExcludeReason(string $filePath, array $excludeDirs, array $excludeFiles): ?array
        {
            $fileReason = $this->matchExcludedByFile($filePath, $excludeFiles);

            if ($fileReason !== null)
            {
                $this->stats['excludedByFileCount']++;

                return $fileReason;
            }

            $dirReason = $this->matchExcludedByDirs($filePath, $excludeDirs);

            if ($dirReason !== null)
            {
                $this->stats['excludedByDirCount']++;

                return $dirReason;
            }

            $dirNameReason = $this->matchExcludedByDirName($filePath);

            if ($dirNameReason !== null)
            {
                $this->stats['excludedByDirNameCount']++;

                return $dirNameReason;
            }

            $fileNameReason = $this->matchExcludedByFileName($filePath);

            if ($fileNameReason !== null)
            {
                $this->stats['excludedByFileNameCount']++;

                return $fileNameReason;
            }

            $pathFragmentReason = $this->matchExcludedByPathFragments($filePath);

            if ($pathFragmentReason !== null)
            {
                $this->stats['excludedByPathFragmentCount']++;

                return $pathFragmentReason;
            }

            $patternReason = $this->matchExcludedByPatterns($filePath);

            if ($patternReason !== null)
            {
                $this->stats['excludedByPatternCount']++;

                return $patternReason;
            }

            $regexReason = $this->matchExcludedByRegexs($filePath);

            if ($regexReason !== null)
            {
                $this->stats['excludedByRegexCount']++;

                return $regexReason;
            }

            $suffixReason = $this->matchExcludedBySuffixes($filePath);

            if ($suffixReason !== null)
            {
                $this->stats['excludedBySuffixCount']++;

                return $suffixReason;
            }

            $extensionReason = $this->matchExcludedByExtensions($filePath);

            if ($extensionReason !== null)
            {
                $this->stats['excludedByBlockedExtensionCount']++;

                return $extensionReason;
            }

            return null;
        }

        /**
         * 判断路径片段排除。
         *
         * @param string $path
         *
         * @return array|null
         */
        protected function matchExcludedByPathFragments(string $path): ?array
        {
            $normalizedPath = strtolower($this->normalizePath($path));

            foreach ($this->ruleSet->getExcludePathFragments() as $fragment)
            {
                if (str_contains($normalizedPath, strtolower($fragment)))
                {
                    $this->excludeMatchCounter['excludePathFragments'][$fragment] = ($this->excludeMatchCounter['excludePathFragments'][$fragment] ?? 0) + 1;

                    return [
                        'reason' => 'excludedByPathFragment',
                        'rule'   => $fragment,
                    ];
                }
            }

            return null;
        }

        /**
         * 判断绝对排除文件。
         *
         * @param string $path
         * @param array  $excludeFiles
         *
         * @return array|null
         */
        protected function matchExcludedByFile(string $path, array $excludeFiles): ?array
        {
            if (in_array($path, $excludeFiles, true))
            {
                return [
                    'reason' => 'excludedByFile',
                    'rule'   => $path,
                ];
            }

            return null;
        }

        /**
         * 判断绝对排除目录。
         *
         * @param string $path
         * @param array  $excludeDirs
         *
         * @return array|null
         */
        protected function matchExcludedByDirs(string $path, array $excludeDirs): ?array
        {
            $normalizedPath = $this->normalizePath($path);

            foreach ($excludeDirs as $excludeDir)
            {
                $excludeDir = rtrim($this->normalizePath($excludeDir), '/');

                if ($normalizedPath === $excludeDir || str_starts_with($normalizedPath, $excludeDir . '/'))
                {
                    return [
                        'reason' => 'excludedByDir',
                        'rule'   => $excludeDir,
                    ];
                }
            }

            return null;
        }

        /**
         * 判断目录名排除。
         *
         * @param string $path
         *
         * @return array|null
         */
        protected function matchExcludedByDirName(string $path): ?array
        {
            $directoryPath = dirname($this->normalizePath($path));
            $directoryPath = trim($directoryPath, '/');

            if ($directoryPath === '' || $directoryPath === '.')
            {
                return null;
            }

            $parts = explode('/', $directoryPath);

            foreach ($parts as $part)
            {
                $part = strtolower(trim($part));

                if ($part === '')
                {
                    continue;
                }

                if (in_array($part, $this->ruleSet->getExcludeDirNames(), true))
                {
                    return [
                        'reason' => 'excludedByDirName',
                        'rule'   => $part,
                    ];
                }
            }

            return null;
        }

        /**
         * 判断文件名排除。
         *
         * @param string $path
         *
         * @return array|null
         */
        protected function matchExcludedByFileName(string $path): ?array
        {
            $fileName      = basename($path);
            $fileNameLower = strtolower($fileName);

            if (in_array($fileNameLower, $this->ruleSet->getExcludeFileNames(), true))
            {
                return [
                    'reason' => 'excludedByFileName',
                    'rule'   => $fileName,
                ];
            }

            if (in_array($fileNameLower, $this->ruleSet->getDefaultExcludeFileNames(), true))
            {
                return [
                    'reason' => 'excludedByFileName',
                    'rule'   => $fileName,
                ];
            }

            if ($fileNameLower === '.htaccess')
            {
                return [
                    'reason' => 'excludedByFileName',
                    'rule'   => '.htaccess',
                ];
            }

            return null;
        }

        /**
         * 判断通配符模式排除。
         *
         * @param string $path
         *
         * @return array|null
         */
        protected function matchExcludedByPatterns(string $path): ?array
        {
            $baseName = basename($path);

            foreach ($this->ruleSet->getExcludePatterns() as $pattern)
            {
                if (fnmatch($pattern, $baseName, FNM_CASEFOLD) || fnmatch($pattern, $path, FNM_CASEFOLD))
                {
                    return [
                        'reason' => 'excludedByPattern',
                        'rule'   => $pattern,
                    ];
                }
            }

            foreach ($this->ruleSet->getDefaultExcludePatterns() as $pattern)
            {
                if (fnmatch($pattern, $baseName, FNM_CASEFOLD) || fnmatch($pattern, $path, FNM_CASEFOLD))
                {
                    return [
                        'reason' => 'excludedByPattern',
                        'rule'   => $pattern,
                    ];
                }
            }

            return null;
        }

        /**
         * 判断后缀排除。
         *
         * @param string $path
         *
         * @return array|null
         */
        protected function matchExcludedBySuffixes(string $path): ?array
        {
            $pathLower = strtolower($path);

            foreach ($this->ruleSet->getDefaultExcludeSuffixes() as $suffix)
            {
                if (str_ends_with($pathLower, strtolower($suffix)))
                {
                    return [
                        'reason' => 'excludedBySuffix',
                        'rule'   => $suffix,
                    ];
                }
            }

            foreach ($this->ruleSet->getExcludeSuffixes() as $suffix)
            {
                if (str_ends_with($pathLower, strtolower($suffix)))
                {
                    return [
                        'reason' => 'excludedBySuffix',
                        'rule'   => $suffix,
                    ];
                }
            }

            return null;
        }

        /**
         * 判断扩展排除。
         *
         * @param string $path
         *
         * @return array|null
         */
        protected function matchExcludedByExtensions(string $path): ?array
        {
            $extension = $this->getExtension($path);

            if ($extension === '')
            {
                return null;
            }

            if (in_array($extension, $this->ruleSet->getDefaultExcludeExtensions(), true))
            {
                return [
                    'reason' => 'excludedByExtension',
                    'rule'   => $extension,
                ];
            }

            if (in_array($extension, $this->ruleSet->getExcludeExtensions(), true))
            {
                return [
                    'reason' => 'excludedByExtension',
                    'rule'   => $extension,
                ];
            }

            return null;
        }

        /**
         * 判断正则排除。
         *
         * 说明：
         * - 直接对绝对路径做 preg_match
         * - 不做大小写转换
         *
         * @param string $path
         *
         * @return array|null
         */
        protected function matchExcludedByRegexs(string $path): ?array
        {
            foreach ($this->ruleSet->getExcludeRegexs() as $pattern)
            {
                if (!$this->isValidRegexPattern($pattern, 'exclude'))
                {
                    continue;
                }

                $result = preg_match($pattern, $path);

                if ($result === 1)
                {
                    $this->excludeMatchCounter['excludeRegexs'][$pattern] = ($this->excludeMatchCounter['excludeRegexs'][$pattern] ?? 0) + 1;

                    return [
                        'reason' => 'excludedByRegex',
                        'rule'   => $pattern,
                    ];
                }
            }

            return null;
        }

        /**
         * 判断是否命中允许白名单。
         *
         * @param string $path
         *
         * @return bool
         */
        protected function matchesAllowedExtensions(string $path): bool
        {
            if ($this->scanAllFiles)
            {
                return true;
            }

            $extension = $this->getExtension($path);

            if ($extension !== '' && $this->ruleSet->isAllowedExtension($extension))
            {
                return true;
            }

            $baseName = strtolower(basename($path));

            if ($baseName === '.env')
            {
                return false;
            }

            if ($baseName === '.htaccess')
            {
                return false;
            }

            if ($baseName === '.env.example' || $baseName === '.env.dist')
            {
                return true;
            }

            if (str_ends_with($baseName, '.mjml.twig'))
            {
                return true;
            }

            if ($extension === '' && $this->ruleSet->isAllowedSpecialFileName($baseName))
            {
                return true;
            }

            return false;
        }

        /**
         * 判断是否为翻译文件。
         *
         * @param string $path
         *
         * @return bool
         */
        protected function isTranslationFile(string $path): bool
        {
            $normalizedPath = strtolower($this->normalizePath($path));

            return str_contains($normalizedPath, '/translations/') || str_contains($normalizedPath, '/translation/') || str_contains($normalizedPath, '/lang/') || str_contains($normalizedPath, '/locale/') || str_contains($normalizedPath, '/locales/');
        }

        /**
         * 判断是否属于主要翻译文件。
         *
         * @param string $path
         *
         * @return bool
         */
        protected function isPrimaryTranslationFile(string $path): bool
        {
            $normalizedPath = strtolower(str_replace('-', '_', $this->normalizePath($path)));

            foreach ($this->ruleSet->getPrimaryTranslations() as $locale)
            {
                $locale = strtolower(str_replace('-', '_', $locale));

                if (str_contains($normalizedPath, '/' . $locale . '/'))
                {
                    return true;
                }

                if (preg_match('/[._-]' . preg_quote($locale, '/') . '\./i', $normalizedPath))
                {
                    return true;
                }
            }

            return false;
        }

        /**
         * 判断文件是否大概率为文本。
         *
         * @param string $filePath
         *
         * @return bool
         */
        protected function isLikelyTextFile(string $filePath): bool
        {
            $handle = @fopen($filePath, 'rb');

            if ($handle === false)
            {
                $this->warnings['unreadableFiles'][] = $filePath;

                return false;
            }

            $sample = fread($handle, $this->binarySampleBytes);
            fclose($handle);

            if ($sample === false)
            {
                $this->warnings['unreadableFiles'][] = $filePath;

                return false;
            }

            if ($sample === '')
            {
                return true;
            }

            if (str_contains($sample, "\0"))
            {
                return false;
            }

            $length         = strlen($sample);
            $printableCount = 0;

            for ($i = 0; $i < $length; $i++)
            {
                $ord = ord($sample[$i]);

                if ($ord === 9 || $ord === 10 || $ord === 13)
                {
                    $printableCount++;
                    continue;
                }

                if ($ord >= 32)
                {
                    $printableCount++;
                }
            }

            $ratio = $printableCount / max(1, $length);

            return $ratio >= 0.85;
        }

        /**
         * 获取扩展名。
         *
         * @param string $filePath
         *
         * @return string
         */
        protected function getExtension(string $filePath): string
        {
            $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

            return $extension === '' ? '' : '.' . $extension;
        }

        /**
         * 判断模式命中。
         *
         * @param string $subject
         * @param array  $patterns
         *
         * @return bool
         */
        protected function matchesPatterns(string $subject, array $patterns): bool
        {
            foreach ($patterns as $pattern)
            {
                if (fnmatch($pattern, $subject, FNM_CASEFOLD))
                {
                    return true;
                }
            }

            return false;
        }

        /**
         * 记录最终通过文件。
         *
         * @param string $filePath
         *
         * @return void
         */
        protected function recordAcceptedFile(array $fileMeta, array $context = []): void
        {
            $filePath = $fileMeta['absolutePath'];

            $this->acceptedFiles[$filePath]   = true;
            $this->stats['acceptedFileCount'] = count($this->acceptedFiles);

            $this->acceptedFileDetails[$filePath] = [
                'absolutePath'          => $filePath,
                'relativePath'          => $fileMeta['relativePath'] ?? basename($filePath),
                'forceIncluded'         => (bool)($context['forceIncluded'] ?? false),
                'includePattern'        => $context['includePattern'] ?? null,
                'overrideExclude'       => (bool)($context['overrideExclude'] ?? false),
                'matchedExcludedReason' => $context['matchedExcludedReason'] ?? null,
            ];
        }

        /**
         * 记录最终排除文件。
         *
         * @param string $filePath
         * @param array  $reason
         *
         * @return void
         */
        protected function recordExcludedFile(array $fileMeta, array $reason): void
        {
            $filePath = $fileMeta['absolutePath'];

            $this->excludedFiles[$filePath]   = true;
            $this->stats['excludedFileCount'] = count($this->excludedFiles);

            $this->excludedFileDetails[$filePath] = [
                'absolutePath' => $filePath,
                'relativePath' => $fileMeta['relativePath'] ?? basename($filePath),
                'reason'       => $reason['reason'] ?? 'unknown',
                'rule'         => $reason['rule'] ?? null,
            ];

            $this->debug('file.excluded', [
                'file'   => $filePath,
                'reason' => $reason['reason'] ?? 'unknown',
                'rule'   => $reason['rule'] ?? null,
            ]);
        }

        /**
         * 将计数器格式化为摘要列表。
         *
         * @param array $counter
         *
         * @return array
         */
        protected function formatCounterAsList(array $counter): array
        {
            $result = [];

            foreach ($counter as $rule => $count)
            {
                $result[] = [
                    'rule'         => $rule,
                    'matchedCount' => $count,
                ];
            }

            usort($result, function(array $a, array $b): int {
                $countCompare = $b['matchedCount'] <=> $a['matchedCount'];

                if ($countCompare !== 0)
                {
                    return $countCompare;
                }

                return strcmp((string)$a['rule'], (string)$b['rule']);
            });

            return $result;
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

        /**
         * 写调试日志。
         *
         * @param string $tag
         * @param array  $context
         *
         * @return void
         */
        protected function debug(string $tag, array $context = []): void
        {
            if ($this->debugLogger === null)
            {
                return;
            }

            call_user_func($this->debugLogger, $tag, $context);
        }
    }