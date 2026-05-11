<?php

    namespace Coco\codeExporter;

    use FilesystemIterator;
    use InvalidArgumentException;
    use RecursiveDirectoryIterator;
    use RecursiveIteratorIterator;
    use RuntimeException;

    class AiCodeExporter
    {
        protected const TRANSFORM_MODE_RAW        = 'raw';
        protected const TRANSFORM_MODE_NORMALIZED = 'normalized';
        protected const TRANSFORM_MODE_COMPRESSED = 'compressed';

        /**
         * 不传 excludeDirs 时自动生效的默认排除目录名
         *
         * 规则：
         * - 仅按目录名命中
         * - 例如 /a/b/vendor、/a/b/.git、/a/b/c/__pycache__
         * - 这里只保留“几乎可以确定不是业务源码目录”的名称
         * - 避免像 build、dist 这种可能被业务正常使用的目录名被误排除
         */
        protected array $defaultAutoExcludeDirNames = [
            'vendor',
            'node_modules',
            '.git',
            '__pycache__',
            '.idea',
            '.vscode',
            '.svn',
            '.hg',
            '.pytest_cache',
            '.mypy_cache',
            '.tox',
        ];

        /**
         * 不传 excludeExtensions 时自动生效的默认排除文件后缀
         */
        protected array $defaultAutoExcludeExtensions = [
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
            '.exe',
            '.dll',
            '.so',
            '.bin',
            '.class',
            '.pyc',
            '.pyo',
            '.db',
            '.sqlite',
            '.sqlite3',
        ];

        /**
         * 不传 excludeFileNames 时自动生效的默认排除文件名
         */
        protected array $defaultAutoExcludeFileNames = [
            'composer.lock',
            'package-lock.json',
            'yarn.lock',
            'favicon.ico',
            'pnpm-lock.yaml',
            'bun.lockb',
            '.ds_store',
            'thumbs.db',
        ];

        /**
         * 不传 excludePatterns 时自动生效的默认排除模式
         */
        protected array $defaultAutoExcludePatterns = [
            '*.min.js',
            '*.min.css',
            '*.map',
        ];

        /**
         * 默认配置
         */
        protected array $defaultOptions = [
            'maxLinesPerFile'   => 5000,
            'outputDir'         => './code',
            'extensions'        => [
                '.php',
                '.inc',
            ],
            'excludeExtensions' => [],
            'excludeDirs'       => [],
            'excludeFiles'      => [],
            'excludeFileNames'  => [],
            'excludePatterns'   => [],

            'compress' => [
                'enabled'                 => false,
                'extensions'              => [
                    '.php',
                    '.js',
                ],
                'removeLeadingWhitespace' => true,
                'collapseBlankLines'      => true,
            ],

            'output' => [
                'addHeaderMeta' => true,
                'filePrefix'    => 'code',
                'fileExtension' => '.txt',
            ],
        ];

        /**
         * 主入口
         *
         * @param array $inputPaths
         * @param array $options
         *
         * @return array
         */
        public function export(array $inputPaths, array $options = []): array
        {
            $config = $this->normalizeOptions($options);

            $outputDir = $this->prepareOutputDir($config['outputDir']);

            $normalizedInputPaths        = $this->normalizeInputPaths($inputPaths);
            $normalizedExcludeDirs       = $this->normalizeExcludeDirs($config['excludeDirs']);
            $normalizedExcludeFiles      = $this->normalizeExcludeFiles($config['excludeFiles']);
            $normalizedExcludeExtensions = $config['excludeExtensions'];
            $normalizedExcludeFileNames  = $config['excludeFileNames'];
            $normalizedExcludePatterns   = $config['excludePatterns'];

            $scanStats = [
                'inputPathCount'                  => count($inputPaths),
                'normalizedInputPathCount'        => count($normalizedInputPaths),
                'visitedFileCount'                => 0,
                'matchedFileCount'                => 0,
                'excludedByDirCount'              => 0,
                'excludedByFileCount'             => 0,
                'excludedByFileNameCount'         => 0,
                'excludedByPatternCount'          => 0,
                'excludedByExtensionCount'        => 0,
                'excludedByExcludeExtensionCount' => 0,
                'missingInputPathCount'           => 0,
                'duplicateFileCount'              => 0,
            ];

            $warnings = [
                'missingInputPaths'   => [],
                'invalidExcludeDirs'  => $normalizedExcludeDirs['invalid'],
                'invalidExcludeFiles' => $normalizedExcludeFiles['invalid'],
                'unreadableFiles'     => [],
            ];

            $allFiles = [];
            $seen     = [];

            foreach ($normalizedInputPaths as $path)
            {
                if (!file_exists($path))
                {
                    $scanStats['missingInputPathCount']++;
                    $warnings['missingInputPaths'][] = $path;
                    continue;
                }

                $realPath = realpath($path);
                if ($realPath === false)
                {
                    $scanStats['missingInputPathCount']++;
                    $warnings['missingInputPaths'][] = $path;
                    continue;
                }

                $normalizedRealPath = $this->normalizePath($realPath);

                if ($this->isExcludedByDirs($normalizedRealPath, $normalizedExcludeDirs['valid']) || $this->isAutoExcludedByDirName($normalizedRealPath))
                {
                    $scanStats['excludedByDirCount']++;
                    continue;
                }

                if (is_file($realPath))
                {
                    $scanStats['visitedFileCount']++;

                    $this->collectFile(
                        $realPath,
                        $config,
                        $normalizedExcludeDirs['valid'],
                        $normalizedExcludeFiles['valid'],
                        $normalizedExcludeExtensions,
                        $normalizedExcludeFileNames,
                        $normalizedExcludePatterns,
                        $allFiles,
                        $seen,
                        $scanStats
                    );

                    continue;
                }

                if (is_dir($realPath))
                {
                    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($realPath, FilesystemIterator::SKIP_DOTS));

                    foreach ($iterator as $fileInfo)
                    {
                        if (!$fileInfo->isFile())
                        {
                            continue;
                        }

                        $scanStats['visitedFileCount']++;

                        $this->collectFile(
                            $fileInfo->getPathname(),
                            $config,
                            $normalizedExcludeDirs['valid'],
                            $normalizedExcludeFiles['valid'],
                            $normalizedExcludeExtensions,
                            $normalizedExcludeFileNames,
                            $normalizedExcludePatterns,
                            $allFiles,
                            $seen,
                            $scanStats
                        );
                    }
                }
            }

            usort($allFiles, function(array $a, array $b) {
                return strcmp($a['absolutePath'], $b['absolutePath']);
            });

            $groupIndex                   = 1;
            $currentGroup                 = [];
            $currentGroupContentLineCount = 0;

            $groups = [];

            $transformStats = [
                'rawFileCount'            => 0,
                'normalizedOnlyFileCount' => 0,
                'compressedFileCount'     => 0,
                'transformedFileCount'    => 0,
                'originalBytes'           => 0,
                'processedBytes'          => 0,
                'savedBytes'              => 0,
                'originalLines'           => 0,
                'processedLines'          => 0,
                'savedLines'              => 0,
            ];

            foreach ($allFiles as $fileMeta)
            {
                $processedFile = $this->buildProcessedFile($fileMeta, $config, $warnings);

                if ($processedFile === null)
                {
                    continue;
                }

                $transformStats['originalBytes']  += $processedFile['originalBytes'];
                $transformStats['processedBytes'] += $processedFile['processedBytes'];
                $transformStats['originalLines']  += $processedFile['originalLines'];
                $transformStats['processedLines'] += $processedFile['processedLines'];

                if ($processedFile['transformMode'] === static::TRANSFORM_MODE_RAW)
                {
                    $transformStats['rawFileCount']++;
                }
                elseif ($processedFile['transformMode'] === static::TRANSFORM_MODE_NORMALIZED)
                {
                    $transformStats['normalizedOnlyFileCount']++;
                    $transformStats['transformedFileCount']++;
                }
                elseif ($processedFile['transformMode'] === static::TRANSFORM_MODE_COMPRESSED)
                {
                    $transformStats['compressedFileCount']++;
                    $transformStats['transformedFileCount']++;
                }

                if (!empty($currentGroup) && ($currentGroupContentLineCount + $processedFile['processedLines'] > $config['maxLinesPerFile']))
                {
                    $groupInfo = $this->writeGroupFile($outputDir, $groupIndex, $currentGroup, $config);
                    $groups[]  = $groupInfo;

                    $groupIndex++;
                    $currentGroup                 = [];
                    $currentGroupContentLineCount = 0;
                }

                $currentGroup[]               = $processedFile;
                $currentGroupContentLineCount += $processedFile['processedLines'];
            }

            if (!empty($currentGroup))
            {
                $groupInfo = $this->writeGroupFile($outputDir, $groupIndex, $currentGroup, $config);
                $groups[]  = $groupInfo;
            }

            $transformStats['savedBytes'] = $transformStats['originalBytes'] - $transformStats['processedBytes'];
            $transformStats['savedLines'] = $transformStats['originalLines'] - $transformStats['processedLines'];

            return [
                'outputDir'      => $this->normalizePath($outputDir),
                'groupCount'     => count($groups),
                'fileCount'      => count($allFiles),
                'scanStats'      => $scanStats,
                'transformStats' => $transformStats,
                'warnings'       => $warnings,
                'groups'         => $groups,
            ];
        }

        /**
         * 标准化配置
         *
         * @param array $options
         *
         * @return array
         */
        protected function normalizeOptions(array $options): array
        {
            $config = array_replace_recursive($this->defaultOptions, $options);

            if (!isset($config['maxLinesPerFile']) || (int)$config['maxLinesPerFile'] <= 0)
            {
                throw new InvalidArgumentException('maxLinesPerFile 必须大于 0');
            }

            $config['maxLinesPerFile'] = (int)$config['maxLinesPerFile'];

            if (!isset($config['outputDir']) || !is_string($config['outputDir']) || trim($config['outputDir']) === '')
            {
                throw new InvalidArgumentException('outputDir 不能为空');
            }

            $config['extensions']        = $this->normalizeExtensions($config['extensions']);
            $config['excludeExtensions'] = $this->normalizeExcludeExtensions($config['excludeExtensions'] ?? []);
            $config['excludeDirs']       = is_array($config['excludeDirs']) ? $config['excludeDirs'] : [];
            $config['excludeFiles']      = is_array($config['excludeFiles']) ? $config['excludeFiles'] : [];
            $config['excludeFileNames']  = $this->normalizeFileNames($config['excludeFileNames'] ?? []);
            $config['excludePatterns']   = $this->normalizePatterns($config['excludePatterns'] ?? []);

            if (!isset($config['compress']) || !is_array($config['compress']))
            {
                $config['compress'] = $this->defaultOptions['compress'];
            }

            $config['compress']['enabled']                 = !empty($config['compress']['enabled']);
            $config['compress']['removeLeadingWhitespace'] = !empty($config['compress']['removeLeadingWhitespace']);
            $config['compress']['collapseBlankLines']      = !empty($config['compress']['collapseBlankLines']);
            $config['compress']['extensions']              = $this->normalizeExtensions($config['compress']['extensions']);
            $config['compress']['extensions']              = $this->restrictCompressExtensions($config['compress']['extensions']);

            if (!isset($config['output']) || !is_array($config['output']))
            {
                $config['output'] = $this->defaultOptions['output'];
            }

            $config['output']['addHeaderMeta'] = !empty($config['output']['addHeaderMeta']);
            $config['output']['filePrefix']    = isset($config['output']['filePrefix']) && trim((string)$config['output']['filePrefix']) !== '' ? trim((string)$config['output']['filePrefix']) : 'code';
            $config['output']['fileExtension'] = isset($config['output']['fileExtension']) && trim((string)$config['output']['fileExtension']) !== '' ? trim((string)$config['output']['fileExtension']) : '.txt';

            if ($config['output']['fileExtension'][0] !== '.')
            {
                $config['output']['fileExtension'] = '.' . $config['output']['fileExtension'];
            }

            return $config;
        }

        /**
         * 压缩扩展名硬限制
         *
         * @param array|string $extensions
         *
         * @return array
         */
        protected function restrictCompressExtensions($extensions): array
        {
            $allowed = [
                '.php' => true,
                '.js'  => true,
                '.ts'  => true,
                '.jsx' => true,
                '.tsx' => true,
                '.mjs' => true,
                '.cjs' => true,
                '.vue' => true,
            ];

            if ($extensions === '*')
            {
                return array_keys($allowed);
            }

            $result = [];

            foreach ((array)$extensions as $extension)
            {
                $extension = strtolower(trim((string)$extension));
                if ($extension === '')
                {
                    continue;
                }

                if (isset($allowed[$extension]))
                {
                    $result[$extension] = true;
                }
            }

            return array_keys($result);
        }

        /**
         * 标准化扩展名
         *
         * @param mixed $extensions
         *
         * @return array|string
         */
        protected function normalizeExtensions($extensions)
        {
            if ($extensions === '*' || $extensions === ['*'])
            {
                return '*';
            }

            if (!is_array($extensions))
            {
                throw new InvalidArgumentException('extensions 必须是数组或 *');
            }

            $result = [];

            foreach ($extensions as $extension)
            {
                $extension = strtolower(trim((string)$extension));

                if ($extension === '')
                {
                    continue;
                }

                if ($extension === '*')
                {
                    return '*';
                }

                if ($extension[0] !== '.')
                {
                    $extension = '.' . $extension;
                }

                $result[$extension] = true;
            }

            if (empty($result))
            {
                throw new InvalidArgumentException('extensions 不能为空');
            }

            return array_keys($result);
        }

        /**
         * 标准化排除扩展名
         *
         * @param mixed $extensions
         *
         * @return array
         */
        protected function normalizeExcludeExtensions($extensions): array
        {
            if ($extensions === null || $extensions === '')
            {
                return [];
            }

            if (!is_array($extensions))
            {
                throw new InvalidArgumentException('excludeExtensions 必须是数组');
            }

            $result = [];

            foreach ($extensions as $extension)
            {
                $extension = strtolower(trim((string)$extension));

                if ($extension === '')
                {
                    continue;
                }

                if ($extension[0] !== '.')
                {
                    $extension = '.' . $extension;
                }

                $result[$extension] = true;
            }

            return array_keys($result);
        }

        /**
         * 标准化文件名列表
         *
         * @param mixed $fileNames
         *
         * @return array
         */
        protected function normalizeFileNames($fileNames): array
        {
            if ($fileNames === null || $fileNames === '')
            {
                return [];
            }

            if (!is_array($fileNames))
            {
                throw new InvalidArgumentException('excludeFileNames 必须是数组');
            }

            $result = [];

            foreach ($fileNames as $fileName)
            {
                $fileName = trim((string)$fileName);

                if ($fileName === '')
                {
                    continue;
                }

                $result[strtolower($fileName)] = true;
            }

            return array_keys($result);
        }

        /**
         * 标准化模式列表
         *
         * @param mixed $patterns
         *
         * @return array
         */
        protected function normalizePatterns($patterns): array
        {
            if ($patterns === null || $patterns === '')
            {
                return [];
            }

            if (!is_array($patterns))
            {
                throw new InvalidArgumentException('excludePatterns 必须是数组');
            }

            $result = [];

            foreach ($patterns as $pattern)
            {
                $pattern = trim((string)$pattern);

                if ($pattern === '')
                {
                    continue;
                }

                $result[$pattern] = true;
            }

            return array_keys($result);
        }

        /**
         * 规范化输入路径
         *
         * @param array $inputPaths
         *
         * @return array
         */
        protected function normalizeInputPaths(array $inputPaths): array
        {
            $result = [];

            foreach ($inputPaths as $path)
            {
                if (!is_string($path) || trim($path) === '')
                {
                    continue;
                }

                $result[] = trim($path);
            }

            return array_values(array_unique($result));
        }

        /**
         * 标准化排除目录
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
                if (!is_string($dir) || trim($dir) === '')
                {
                    continue;
                }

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
         * 标准化排除文件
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
                if (!is_string($file) || trim($file) === '')
                {
                    continue;
                }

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
         * 准备输出目录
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
         * 收集符合条件的文件
         *
         * @param string $filePath
         * @param array  $config
         * @param array  $excludeDirs
         * @param array  $excludeFiles
         * @param array  $excludeExtensions
         * @param array  $excludeFileNames
         * @param array  $excludePatterns
         * @param array  $allFiles
         * @param array  $seen
         * @param array  $scanStats
         *
         * @return void
         */
        protected function collectFile(
            string $filePath,
            array $config,
            array $excludeDirs,
            array $excludeFiles,
            array $excludeExtensions,
            array $excludeFileNames,
            array $excludePatterns,
            array &$allFiles,
            array &$seen,
            array &$scanStats
        ): void
        {
            $realPath = realpath($filePath);

            if ($realPath === false)
            {
                return;
            }

            $normalizedPath = $this->normalizePath($realPath);

            if (isset($seen[$normalizedPath]))
            {
                $scanStats['duplicateFileCount']++;

                return;
            }

            if ($this->isExcludedByDirs($normalizedPath, $excludeDirs) || $this->isAutoExcludedByDirName($normalizedPath))
            {
                $scanStats['excludedByDirCount']++;

                return;
            }

            if ($this->isExcludedFile($normalizedPath, $excludeFiles))
            {
                $scanStats['excludedByFileCount']++;

                return;
            }

            if ($this->isExcludedByFileName($normalizedPath, $excludeFileNames) || $this->isAutoExcludedByFileName($normalizedPath))
            {
                $scanStats['excludedByFileNameCount']++;

                return;
            }

            if ($this->isExcludedByPattern($normalizedPath, $excludePatterns) || $this->isAutoExcludedByPattern($normalizedPath))
            {
                $scanStats['excludedByPatternCount']++;

                return;
            }

            if ($this->isExcludedByExtensions($normalizedPath, $excludeExtensions) || $this->isAutoExcludedByExtension($normalizedPath))
            {
                $scanStats['excludedByExcludeExtensionCount']++;

                return;
            }

            if (!$this->matchesExtensions($normalizedPath, $config['extensions']))
            {
                $scanStats['excludedByExtensionCount']++;

                return;
            }

            $allFiles[] = [
                'absolutePath' => $normalizedPath,
                'extension'    => $this->getExtension($normalizedPath),
            ];

            $seen[$normalizedPath] = true;
            $scanStats['matchedFileCount']++;
        }

        /**
         * 构建处理后的文件信息
         *
         * @param array $fileMeta
         * @param array $config
         * @param array $warnings
         *
         * @return array|null
         */
        protected function buildProcessedFile(array $fileMeta, array $config, array &$warnings): ?array
        {
            $content = file_get_contents($fileMeta['absolutePath']);

            if ($content === false)
            {
                $warnings['unreadableFiles'][] = $fileMeta['absolutePath'];

                return null;
            }

            $originalContent  = $content;
            $processedContent = $content;
            $transformMode    = static::TRANSFORM_MODE_RAW;

            if ($this->shouldCompressFile($fileMeta['extension'], $config))
            {
                $processedContent = $this->compressContent($processedContent, $config);
                $transformMode    = static::TRANSFORM_MODE_COMPRESSED;
            }
            else
            {
                $normalizedContent = $this->normalizeLineBreaks($processedContent);
                $processedContent  = $normalizedContent;
                $transformMode     = ($normalizedContent === $originalContent) ? static::TRANSFORM_MODE_RAW : static::TRANSFORM_MODE_NORMALIZED;
            }

            return [
                'absolutePath'     => $fileMeta['absolutePath'],
                'extension'        => $fileMeta['extension'],
                'originalContent'  => $originalContent,
                'processedContent' => $processedContent,
                'originalBytes'    => strlen($originalContent),
                'processedBytes'   => strlen($processedContent),
                'originalLines'    => $this->countLines($originalContent),
                'processedLines'   => $this->countLines($processedContent),
                'transformMode'    => $transformMode,
                'isCompressed'     => $transformMode === static::TRANSFORM_MODE_COMPRESSED,
                'isTransformed'    => $transformMode !== static::TRANSFORM_MODE_RAW,
            ];
        }

        /**
         * 判断文件是否应压缩
         *
         * @param string $extension
         * @param array  $config
         *
         * @return bool
         */
        protected function shouldCompressFile(string $extension, array $config): bool
        {
            if (empty($config['compress']['enabled']))
            {
                return false;
            }

            if (empty($config['compress']['removeLeadingWhitespace']) && empty($config['compress']['collapseBlankLines']))
            {
                return false;
            }

            return $this->matchesExtensionsByExtension($extension, $config['compress']['extensions']);
        }

        /**
         * 压缩内容
         *
         * @param string $content
         * @param array  $config
         *
         * @return string
         */
        protected function compressContent(string $content, array $config): string
        {
            $content = $this->normalizeLineBreaks($content);

            $lines = explode("\n", $content);

            if (!empty($config['compress']['removeLeadingWhitespace']))
            {
                foreach ($lines as $index => $line)
                {
                    $lines[$index] = ltrim($line, " \t");
                }
            }

            if (!empty($config['compress']['collapseBlankLines']))
            {
                $collapsed     = [];
                $previousBlank = false;

                foreach ($lines as $line)
                {
                    $isBlank = trim($line) === '';

                    if ($isBlank)
                    {
                        if ($previousBlank)
                        {
                            continue;
                        }

                        $collapsed[]   = '';
                        $previousBlank = true;
                        continue;
                    }

                    $collapsed[]   = $line;
                    $previousBlank = false;
                }

                $lines = $collapsed;
            }

            return implode("\n", $lines);
        }

        /**
         * 统一换行符
         *
         * @param string $content
         *
         * @return string
         */
        protected function normalizeLineBreaks(string $content): string
        {
            return preg_replace("/\r\n|\r|\n/", "\n", $content) ?? $content;
        }

        /**
         * 统计行数
         *
         * @param string $content
         *
         * @return int
         */
        protected function countLines(string $content): int
        {
            if ($content === '')
            {
                return 0;
            }

            return count(explode("\n", $this->normalizeLineBreaks($content)));
        }

        /**
         * 写出分组文件
         *
         * @param string $outputDir
         * @param int    $groupIndex
         * @param array  $groupFiles
         * @param array  $config
         *
         * @return array
         */
        protected function writeGroupFile(string $outputDir, int $groupIndex, array $groupFiles, array $config): array
        {
            $fileName   = $config['output']['filePrefix'] . $groupIndex . $config['output']['fileExtension'];
            $outputPath = $this->normalizePath($outputDir . DIRECTORY_SEPARATOR . $fileName);

            $buffer           = '';
            $contentLineCount = 0;

            foreach ($groupFiles as $file)
            {
                $contentLineCount += $file['processedLines'];
            }

            if (!empty($config['output']['addHeaderMeta']))
            {
                $buffer .= $this->buildGroupHeader($groupFiles, $config, $contentLineCount);
            }

            foreach ($groupFiles as $file)
            {
                $buffer .= $this->buildSourceFileBlock($file);
            }

            file_put_contents($outputPath, $buffer);

            $totalLineCount   = $this->countLines($buffer);
            $wrapperLineCount = max(0, $totalLineCount - $contentLineCount);

            $transformSummary = $this->buildTransformSummary($groupFiles);

            return [
                'file'                => $outputPath,
                'sourceFiles'         => array_column($groupFiles, 'absolutePath'),
                'sourceFileCount'     => count($groupFiles),
                'contentLineCount'    => $contentLineCount,
                'wrapperLineCount'    => $wrapperLineCount,
                'totalLineCount'      => $totalLineCount,
                'bytes'               => strlen($buffer),
                'compressedFileCount' => $transformSummary['compressed'],
                'normalizedOnlyCount' => $transformSummary['normalized_only'],
                'rawFileCount'        => $transformSummary['raw'],
                'transformSummary'    => $transformSummary['text'],
            ];
        }

        /**
         * 构建分组头信息
         *
         * @param array $groupFiles
         * @param array $config
         * @param int   $contentLineCount
         *
         * @return string
         */
        protected function buildGroupHeader(array $groupFiles, array $config, int $contentLineCount): string
        {
            $totalProcessedBytes = 0;

            foreach ($groupFiles as $file)
            {
                $totalProcessedBytes += $file['processedBytes'];
            }

            $compressEnabled    = !empty($config['compress']['enabled']) ? 'yes' : 'no';
            $compressExtensions = empty($config['compress']['extensions']) ? 'none' : implode(',', $config['compress']['extensions']);

            $rules = [];
            if (!empty($config['compress']['removeLeadingWhitespace']))
            {
                $rules[] = 'remove-leading-whitespace';
            }
            if (!empty($config['compress']['collapseBlankLines']))
            {
                $rules[] = 'collapse-multiple-blank-lines-to-one';
            }

            $transformSummary = $this->buildTransformSummary($groupFiles);

            $buffer = "# AI Code Export\n";
            $buffer .= "# generated_at: " . date('Y-m-d H:i:s') . "\n";
            $buffer .= "# compressed: " . $compressEnabled . "\n";
            $buffer .= "# compress_extensions: " . $compressExtensions . "\n";
            $buffer .= "# compress_rules: " . (!empty($rules) ? implode(',', $rules) : 'none') . "\n";
            $buffer .= "# source_file_count: " . count($groupFiles) . "\n";
            $buffer .= "# total_processed_lines: " . $contentLineCount . "\n";
            $buffer .= "# total_processed_bytes: " . $totalProcessedBytes . "\n";
            $buffer .= "# transform_summary: " . $transformSummary['text'] . "\n";
            $buffer .= "# wrapper_line_count: " . $this->estimateHeaderWrapperLineCount() . " + per-file wrappers\n";
            $buffer .= "\n";

            return $buffer;
        }

        /**
         * 构建单个源文件块
         *
         * @param array $file
         *
         * @return string
         */
        protected function buildSourceFileBlock(array $file): string
        {
            $buffer = "----------- start: " . $file['absolutePath'] . " -----------\n";
            $buffer .= "# transform_mode: " . $file['transformMode'] . "\n";
            $buffer .= "# transformed: " . ($file['isTransformed'] ? 'yes' : 'no') . "\n";
            $buffer .= "# original_lines: " . $file['originalLines'] . "\n";
            $buffer .= "# processed_lines: " . $file['processedLines'] . "\n";
            $buffer .= "# original_bytes: " . $file['originalBytes'] . "\n";
            $buffer .= "# processed_bytes: " . $file['processedBytes'] . "\n";
            $buffer .= $file['processedContent'];

            if ($file['processedContent'] !== '' && !preg_match("/\n$/", $file['processedContent']))
            {
                $buffer .= "\n";
            }

            $buffer .= "----------- end: " . $file['absolutePath'] . " -----------\n\n";

            return $buffer;
        }

        /**
         * 构建分组转换摘要
         *
         * @param array $groupFiles
         *
         * @return array
         */
        protected function buildTransformSummary(array $groupFiles): array
        {
            $raw            = 0;
            $normalizedOnly = 0;
            $compressed     = 0;

            foreach ($groupFiles as $file)
            {
                if (($file['transformMode'] ?? '') === static::TRANSFORM_MODE_RAW)
                {
                    $raw++;
                    continue;
                }

                if (($file['transformMode'] ?? '') === static::TRANSFORM_MODE_NORMALIZED)
                {
                    $normalizedOnly++;
                    continue;
                }

                if (($file['transformMode'] ?? '') === static::TRANSFORM_MODE_COMPRESSED)
                {
                    $compressed++;
                }
            }

            return [
                'raw'             => $raw,
                'normalized_only' => $normalizedOnly,
                'compressed'      => $compressed,
                'text'            => 'compressed=' . $compressed . ', normalized_only=' . $normalizedOnly . ', raw=' . $raw,
            ];
        }

        /**
         * 头部自身固定包装行估算
         *
         * @return int
         */
        protected function estimateHeaderWrapperLineCount(): int
        {
            return 10;
        }

        /**
         * 判断路径是否在排除目录内
         *
         * @param string $path
         * @param array  $excludeDirs
         *
         * @return bool
         */
        protected function isExcludedByDirs(string $path, array $excludeDirs): bool
        {
            $normalizedPath = $this->normalizePath($path);

            foreach ($excludeDirs as $excludeDir)
            {
                $excludeDir = rtrim($this->normalizePath($excludeDir), '/');

                if ($normalizedPath === $excludeDir)
                {
                    return true;
                }

                if (strpos($normalizedPath, $excludeDir . '/') === 0)
                {
                    return true;
                }
            }

            return false;
        }

        /**
         * 判断是否命中排除文件
         *
         * @param string $path
         * @param array  $excludeFiles
         *
         * @return bool
         */
        protected function isExcludedFile(string $path, array $excludeFiles): bool
        {
            $normalizedPath = $this->normalizePath($path);

            return in_array($normalizedPath, $excludeFiles, true);
        }

        /**
         * 默认自动排除目录名判断
         *
         * @param string $path
         *
         * @return bool
         */
        protected function isAutoExcludedByDirName(string $path): bool
        {
            $normalizedPath = trim($this->normalizePath($path), '/');

            if ($normalizedPath === '')
            {
                return false;
            }

            $segments = explode('/', $normalizedPath);

            foreach ($segments as $segment)
            {
                if (in_array($segment, $this->defaultAutoExcludeDirNames, true))
                {
                    return true;
                }
            }

            return false;
        }

        /**
         * 判断文件是否命中排除扩展名
         *
         * @param string $filePath
         * @param array  $excludeExtensions
         *
         * @return bool
         */
        protected function isExcludedByExtensions(string $filePath, array $excludeExtensions): bool
        {
            if (empty($excludeExtensions))
            {
                return false;
            }

            $extension = $this->getExtension($filePath);

            return in_array($extension, $excludeExtensions, true);
        }

        /**
         * 默认自动排除扩展名判断
         *
         * @param string $path
         *
         * @return bool
         */
        protected function isAutoExcludedByExtension(string $path): bool
        {
            $extension = $this->getExtension($path);

            if ($extension === '')
            {
                return false;
            }

            return in_array($extension, $this->defaultAutoExcludeExtensions, true);
        }

        /**
         * 判断是否命中文件名排除
         *
         * @param string $path
         * @param array  $excludeFileNames
         *
         * @return bool
         */
        protected function isExcludedByFileName(string $path, array $excludeFileNames): bool
        {
            if (empty($excludeFileNames))
            {
                return false;
            }

            $fileName = strtolower(basename($path));

            return in_array($fileName, $excludeFileNames, true);
        }

        /**
         * 默认自动排除文件名判断
         *
         * @param string $path
         *
         * @return bool
         */
        protected function isAutoExcludedByFileName(string $path): bool
        {
            $fileName = strtolower(basename($path));

            return in_array($fileName, $this->defaultAutoExcludeFileNames, true);
        }

        /**
         * 判断是否命中模式排除
         *
         * 说明：
         * - 同时对 basename(path) 和完整 normalized path 做匹配
         * - 例如：
         *   - *.min.js
         *   - *.map
         *   - /var/www/project/storage/*.log
         *
         * @param string $path
         * @param array  $patterns
         *
         * @return bool
         */
        protected function isExcludedByPattern(string $path, array $patterns): bool
        {
            if (empty($patterns))
            {
                return false;
            }

            $normalizedPath = $this->normalizePath($path);
            $baseName       = basename($normalizedPath);

            foreach ($patterns as $pattern)
            {
                if (fnmatch($pattern, $baseName) || fnmatch($pattern, $normalizedPath))
                {
                    return true;
                }
            }

            return false;
        }

        /**
         * 默认自动排除模式判断
         *
         * @param string $path
         *
         * @return bool
         */
        protected function isAutoExcludedByPattern(string $path): bool
        {
            return $this->isExcludedByPattern($path, $this->defaultAutoExcludePatterns);
        }

        /**
         * 判断路径是否匹配扩展名
         *
         * @param string       $filePath
         * @param array|string $extensions
         *
         * @return bool
         */
        protected function matchesExtensions(string $filePath, $extensions): bool
        {
            if ($extensions === '*')
            {
                return true;
            }

            $extension = $this->getExtension($filePath);

            return in_array($extension, $extensions, true);
        }

        /**
         * 通过扩展名判断是否命中
         *
         * @param string       $extension
         * @param array|string $extensions
         *
         * @return bool
         */
        protected function matchesExtensionsByExtension(string $extension, $extensions): bool
        {
            if ($extensions === '*')
            {
                return true;
            }

            return in_array(strtolower($extension), (array)$extensions, true);
        }

        /**
         * 获取扩展名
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
         * 统一路径分隔符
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