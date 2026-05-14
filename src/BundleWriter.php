<?php

    declare(strict_types = 1);

    namespace Coco\codeExporter;

    use RuntimeException;

    /**
     * 导出分包写入器
     *
     * 职责：
     * - 按 cluster 优先进行聚合
     * - 再按最大 bundle 字节数分包
     * - 写出 bundle 文件、overview、manifest
     * - 在 manifest 顶部写 riskSummary
     */
    class BundleWriter
    {
        /**
         * 最大 bundle 字节数。
         */
        protected int $maxBundleBytes = 524288;

        /**
         * 导出文件名前缀。
         */
        protected string $bundleFilePrefix = 'bundle';

        /**
         * 导出文件扩展名。
         */
        protected string $bundleFileExtension = '.txt';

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
            'writtenBundleCount' => 0,
            'clusterCount'       => 0,
        ];

        /**
         * 告警信息。
         */
        protected array $warnings = [
            'oversizedBlocks' => [],
        ];

        /**
         * 构造方法。
         *
         * @param callable|null $debugLogger
         */
        public function __construct(?callable $debugLogger = null)
        {
            $this->debugLogger = $debugLogger;
        }

        /**
         * 写最终通过文件列表。
         *
         * 说明：
         * - 一行一个绝对路径
         * - 用于人工校验最终进入 bundle 的文件范围
         *
         * @param string $outputDir
         * @param array  $paths
         *
         * @return string
         */
        public function writeAcceptedFilesList(string $outputDir, array $paths): string
        {
            $filePath = $this->normalizePath($outputDir . DIRECTORY_SEPARATOR . 'accepted_files.txt');
            $content  = $this->buildPathListContent($paths);

            if (file_put_contents($filePath, $content) === false)
            {
                throw new RuntimeException("accepted_files.txt 写入失败: {$filePath}");
            }

            return $filePath;
        }

        /**
         * 写最终排除文件列表。
         *
         * 说明：
         * - 一行一个绝对路径
         * - 用于人工调试 exclude/include 正则规则
         *
         * @param string $outputDir
         * @param array  $paths
         *
         * @return string
         */
        public function writeExcludedFilesList(string $outputDir, array $paths): string
        {
            $filePath = $this->normalizePath($outputDir . DIRECTORY_SEPARATOR . 'excluded_files.txt');
            $content  = $this->buildPathListContent($paths);

            if (file_put_contents($filePath, $content) === false)
            {
                throw new RuntimeException("excluded_files.txt 写入失败: {$filePath}");
            }

            return $filePath;
        }

        /**
         * 构建路径清单文件内容。
         *
         * @param array $paths
         *
         * @return string
         */
        protected function buildPathListContent(array $paths): string
        {
            $normalized = [];

            foreach ($paths as $path)
            {
                $path = trim((string)$path);

                if ($path === '')
                {
                    continue;
                }

                $normalized[$this->normalizePath($path)] = true;
            }

            $rows = array_keys($normalized);
            sort($rows, SORT_STRING);

            return empty($rows) ? '' : implode("\n", $rows) . "\n";
        }


        protected function sortFilesWithinDirectoryTree(array $files): array
        {
            usort($files, function(array $a, array $b): int {
                $aDir = $this->normalizeDirectoryForSort($a['relativePath']);
                $bDir = $this->normalizeDirectoryForSort($b['relativePath']);

                $dirCompare = strcmp($aDir, $bDir);
                if ($dirCompare !== 0)
                {
                    return $dirCompare;
                }

                $aDepth = ($aDir === '__root__') ? 0 : substr_count($aDir, '/') + 1;
                $bDepth = ($bDir === '__root__') ? 0 : substr_count($bDir, '/') + 1;

                $depthCompare = $aDepth <=> $bDepth;
                if ($depthCompare !== 0)
                {
                    return $depthCompare;
                }

                $aFileRank = $this->detectFilePriorityRankForSingleBundle($a);
                $bFileRank = $this->detectFilePriorityRankForSingleBundle($b);

                $fileRankCompare = $aFileRank <=> $bFileRank;
                if ($fileRankCompare !== 0)
                {
                    return $fileRankCompare;
                }

                $priorityCompare = $b['priority'] <=> $a['priority'];
                if ($priorityCompare !== 0)
                {
                    return $priorityCompare;
                }

                return strcmp(strtolower($a['relativePath']), strtolower($b['relativePath']));
            });

            return $files;
        }

        protected function detectSingleBundleBucket(array $file): string
        {
            $relativePath = strtolower($this->normalizePath($file['relativePath'] ?? ''));
            $baseName     = strtolower(basename($relativePath));
            $role         = $file['role'] ?? 'text';

            if ($relativePath === 'composer.json' || $relativePath === 'package.json')
            {
                return '01_root_manifest';
            }

            if ($baseName === 'readme.md' || $baseName === 'readme.txt' || $baseName === 'readme.rst')
            {
                return '02_root_docs';
            }

            if ($relativePath === 'phpunit.xml' || $relativePath === 'phpunit.xml.dist')
            {
                return '03_root_test_config';
            }

            if ($relativePath === 'py/requirements.txt' || $relativePath === 'requirements.txt')
            {
                return '04_root_runtime_requirements';
            }

            if (in_array($relativePath, [
                'main.py',
                'py/main.py',
                'index.php',
                'bootstrap.php',
                'examples/bootstrap/bootstrap.php',
                'dockerfile',
                'makefile',
                'procfile',
            ], true))
            {
                return '05_root_runtime_entry';
            }

            if (str_starts_with($relativePath, 'config/'))
            {
                return '06_root_config';
            }

            if (str_starts_with($relativePath, 'py/config/'))
            {
                return '07_python_runtime_config';
            }

            if (str_starts_with($relativePath, 'src/'))
            {
                return '08_main_php_library';
            }

            if (str_starts_with($relativePath, 'py/src/'))
            {
                return '09_main_python_library';
            }

            if (str_starts_with($relativePath, 'examples/'))
            {
                return '10_examples';
            }

            if (str_starts_with($relativePath, 'py/resources/'))
            {
                return '11_resources';
            }

            if (str_starts_with($relativePath, 'usage/') || str_starts_with($relativePath, 'docs/'))
            {
                return '12_usage_docs';
            }

            if ($role === 'config')
            {
                return '13_other_config';
            }

            if ($role === 'translation')
            {
                return '14_translation';
            }

            return '15_other_text';
        }

        protected function detectDirectoryRankForSingleBundle(array $file): int
        {
            $relativePath = strtolower($this->normalizePath($file['relativePath'] ?? ''));

            return match (true)
            {
                str_starts_with($relativePath, 'src/config/')                => 10,
                str_starts_with($relativePath, 'src/contracts/')             => 20,
                str_starts_with($relativePath, 'src/exceptions/')            => 30,
                str_starts_with($relativePath, 'src/schema/')                => 40,
                str_starts_with($relativePath, 'src/support/')               => 50,
                str_starts_with($relativePath, 'src/')                       => 60,

                str_starts_with($relativePath, 'py/src/config/')             => 10,
                str_starts_with($relativePath, 'py/src/contracts/')          => 20,
                str_starts_with($relativePath, 'py/src/dto/')                => 30,
                str_starts_with($relativePath, 'py/src/infrastructure/')     => 40,
                str_starts_with($relativePath, 'py/src/processor/')          => 50,
                str_starts_with($relativePath, 'py/src/resources/')          => 60,
                str_starts_with($relativePath, 'py/src/support/')            => 70,
                str_starts_with($relativePath, 'py/src/task/')               => 80,
                str_starts_with($relativePath, 'py/src/app/')                => 90,
                str_starts_with($relativePath, 'py/src/cli/')                => 100,
                str_starts_with($relativePath, 'py/src/')                    => 110,

                str_starts_with($relativePath, 'examples/bootstrap/')        => 10,
                str_starts_with($relativePath, 'examples/system/')           => 20,
                str_starts_with($relativePath, 'examples/indexing/')         => 30,
                str_starts_with($relativePath, 'examples/search/')           => 40,
                str_starts_with($relativePath, 'examples/delete/')           => 50,
                str_starts_with($relativePath, 'examples/chinese/')          => 60,
                str_starts_with($relativePath, 'examples/data/')             => 70,
                str_starts_with($relativePath, 'examples/')                  => 80,

                str_starts_with($relativePath, 'py/resources/dictionaries/') => 10,
                str_starts_with($relativePath, 'py/resources/rules/')        => 20,
                str_starts_with($relativePath, 'py/resources/')              => 30,

                str_starts_with($relativePath, 'usage/')                     => 10,
                str_starts_with($relativePath, 'docs/')                      => 20,

                default                                                      => 999,
            };
        }

        protected function detectFilePriorityRankForSingleBundle(array $file): int
        {
            $relativePath = strtolower($this->normalizePath($file['relativePath'] ?? ''));
            $baseName     = strtolower(basename($relativePath));

            return match (true)
            {
                $relativePath === 'composer.json'       => 1,
                $relativePath === 'package.json'        => 2,
                $baseName === 'readme.md'               => 3,
                $relativePath === 'phpunit.xml'         => 4,
                $relativePath === 'py/requirements.txt' => 5,
                $relativePath === 'requirements.txt'    => 6,
                $relativePath === 'py/main.py'          => 7,
                $relativePath === 'main.py'             => 8,
                $baseName === '__init__.py'             => 20,
                str_contains($baseName, 'bootstrap')    => 30,
                str_contains($baseName, 'config')       => 40,
                str_contains($baseName, 'application')  => 50,
                str_contains($baseName, 'interface')    => 60,
                str_contains($baseName, 'abstract')     => 70,
                default                                 => 100,
            };
        }

        protected function normalizeDirectoryForSort(string $relativePath): string
        {
            $dir = strtolower($this->normalizePath(dirname($relativePath)));

            if ($dir === '.' || $dir === '/')
            {
                return '__root__';
            }

            return $dir;
        }


        /**
         * 写单个 bundle 文件。
         *
         * 要求：
         * - sourceFiles 顺序必须与实际写入 bundle 的文件块顺序完全一致
         * - 先生成最终写入顺序对应的文件块列表，再同时用于 buffer 和 sourceFiles
         *
         * @param string $outputDir
         * @param int    $groupIndex
         * @param array  $groupFiles
         *
         * @return array
         */
        protected function writeSingleBundleFile(string $outputDir, int $groupIndex, array $groupFiles): array
        {
            $fileName   = $this->bundleFilePrefix . $groupIndex . $this->bundleFileExtension;
            $outputPath = $this->normalizePath($outputDir . DIRECTORY_SEPARATOR . $fileName);

            $orderedFiles = [];
            $bodyBuffer   = '';

            foreach ($groupFiles as $file)
            {
                $file['blockText'] = $this->buildSourceFileBlock($file);
                $orderedFiles[]    = $file;
                $bodyBuffer        .= $file['blockText'];
            }

            $headerBuffer = $this->buildBundleHeader($groupIndex, $orderedFiles, $bodyBuffer);
            $buffer       = $headerBuffer . $bodyBuffer;

            if (file_put_contents($outputPath, $buffer) === false)
            {
                throw new RuntimeException("导出 bundle 文件写入失败: {$outputPath}");
            }

            $transformSummary = $this->buildTransformSummary($orderedFiles);
            $contentBytes     = strlen($bodyBuffer);
            $headerBytes      = strlen($headerBuffer);
            $totalBytes       = strlen($buffer);

            $this->stats['writtenBundleCount']++;

            $result = [
                'file'                => $outputPath,
                'sourceFiles'         => array_column($orderedFiles, 'relativePath'),
                'sourceFileCount'     => count($orderedFiles),
                'headerBytes'         => $headerBytes,
                'contentBytes'        => $contentBytes,
                'totalBytes'          => $totalBytes,
                'maxBundleBytes'      => $this->maxBundleBytes,
                'compactedFileCount'  => $transformSummary['compacted'],
                'normalizedOnlyCount' => $transformSummary['normalized_only'],
                'rawFileCount'        => $transformSummary['raw'],
                'transformSummary'    => $transformSummary['text'],
                'clusterKeys'         => array_values(array_unique(array_column($orderedFiles, 'clusterKey'))),
            ];

            $this->debug('bundle.file.written', [
                'bundleFile'      => $outputPath,
                'sourceFileCount' => $result['sourceFileCount'],
                'totalBytes'      => $result['totalBytes'],
                'clusterKeyCount' => count($result['clusterKeys']),
                'firstFiles'      => array_slice($result['sourceFiles'], 0, 10),
            ]);

            return $result;
        }


        /**
         * 写出 bundle 文件。
         *
         * 规则：
         * - 如果全部文件一次就能装进一个 bundle，则不再按 cluster 分段写
         * - 直接对全量文件做一次全局重排，优先保证同类型、同目录、同层级文件连续输出
         * - 如果无法一次装下，再回退到 cluster 优先分包策略
         *
         * @param string $outputDir
         * @param array  $processedFiles
         *
         * @return array
         */
        public function writeBundles(string $outputDir, array $processedFiles): array
        {
            $groups     = [];
            $groupIndex = 1;

            $globallyOrderedFiles = $this->sortFilesForSingleBundle($processedFiles);
            $fullBundleBytes      = $this->estimateBundleBytesWithFiles($globallyOrderedFiles);

            $this->debug('bundle.write.start', [
                'outputDir'          => $outputDir,
                'processedFileCount' => count($processedFiles),
                'maxBundleBytes'     => $this->maxBundleBytes,
                'fullBundleBytes'    => $fullBundleBytes,
            ]);

            if ($fullBundleBytes <= $this->maxBundleBytes)
            {
                $this->stats['clusterCount'] = count($this->collectClusterKeys($globallyOrderedFiles));

                $this->debug('bundle.single_bundle_mode', [
                    'groupIndex'      => $groupIndex,
                    'fileCount'       => count($globallyOrderedFiles),
                    'fullBundleBytes' => $fullBundleBytes,
                ]);

                $groups[] = $this->writeSingleBundleFile($outputDir, $groupIndex, $globallyOrderedFiles);

                $this->debug('bundle.write.finish', [
                    'groupCount'         => count($groups),
                    'writtenBundleCount' => $this->stats['writtenBundleCount'],
                    'mode'               => 'single_bundle_global_sort',
                ]);

                return $groups;
            }

            $clusters                    = $this->groupFilesByCluster($processedFiles);
            $this->stats['clusterCount'] = count($clusters);

            $currentGroupFiles = [];

            foreach ($clusters as $clusterKey => $clusterFiles)
            {
                $clusterEstimatedBytes = $this->estimateBundleBytesWithFiles($clusterFiles);

                $this->debug('bundle.cluster.inspect', [
                    'clusterKey'     => $clusterKey,
                    'fileCount'      => count($clusterFiles),
                    'estimatedBytes' => $clusterEstimatedBytes,
                ]);

                if ($clusterEstimatedBytes <= $this->maxBundleBytes)
                {
                    $estimatedBytesIfAppended = $this->estimateBundleBytesWithFiles(array_merge($currentGroupFiles, $clusterFiles));

                    if (!empty($currentGroupFiles) && $estimatedBytesIfAppended > $this->maxBundleBytes)
                    {
                        $this->debug('bundle.flush.current_group_before_append_cluster', [
                            'groupIndex'               => $groupIndex,
                            'currentFileCount'         => count($currentGroupFiles),
                            'appendingClusterKey'      => $clusterKey,
                            'estimatedBytesIfAppended' => $estimatedBytesIfAppended,
                        ]);

                        $groups[] = $this->writeSingleBundleFile($outputDir, $groupIndex, $currentGroupFiles);
                        $groupIndex++;
                        $currentGroupFiles = [];
                    }

                    $currentGroupFiles = array_merge($currentGroupFiles, $clusterFiles);
                    continue;
                }

                if (!empty($currentGroupFiles))
                {
                    $this->debug('bundle.flush.current_group_before_split_cluster', [
                        'groupIndex'            => $groupIndex,
                        'currentFileCount'      => count($currentGroupFiles),
                        'oversizedClusterKey'   => $clusterKey,
                        'clusterEstimatedBytes' => $clusterEstimatedBytes,
                    ]);

                    $groups[] = $this->writeSingleBundleFile($outputDir, $groupIndex, $currentGroupFiles);
                    $groupIndex++;
                    $currentGroupFiles = [];
                }

                foreach ($clusterFiles as $file)
                {
                    $singleBundleEstimatedBytes = $this->estimateBundleBytesWithFiles([$file]);

                    if ($singleBundleEstimatedBytes > $this->maxBundleBytes)
                    {
                        $warning = [
                            'absolutePath'   => $file['absolutePath'],
                            'relativePath'   => $file['relativePath'],
                            'bundleBytes'    => $singleBundleEstimatedBytes,
                            'maxBundleBytes' => $this->maxBundleBytes,
                        ];

                        $this->warnings['oversizedBlocks'][] = $warning;
                        $this->debug('bundle.file.oversized_single', $warning);

                        $groups[] = $this->writeSingleBundleFile($outputDir, $groupIndex, [$file]);
                        $groupIndex++;
                        continue;
                    }

                    $estimatedBytesIfAppended = $this->estimateBundleBytesWithFiles(array_merge($currentGroupFiles, [$file]));

                    if (!empty($currentGroupFiles) && $estimatedBytesIfAppended > $this->maxBundleBytes)
                    {
                        $this->debug('bundle.flush.current_group_before_append_file', [
                            'groupIndex'               => $groupIndex,
                            'currentFileCount'         => count($currentGroupFiles),
                            'appendingFile'            => $file['relativePath'],
                            'estimatedBytesIfAppended' => $estimatedBytesIfAppended,
                        ]);

                        $groups[] = $this->writeSingleBundleFile($outputDir, $groupIndex, $currentGroupFiles);
                        $groupIndex++;
                        $currentGroupFiles = [];
                    }

                    $currentGroupFiles[] = $file;
                }
            }

            if (!empty($currentGroupFiles))
            {
                $this->debug('bundle.flush.final_group', [
                    'groupIndex'       => $groupIndex,
                    'currentFileCount' => count($currentGroupFiles),
                ]);

                $groups[] = $this->writeSingleBundleFile($outputDir, $groupIndex, $currentGroupFiles);
            }

            $this->debug('bundle.write.finish', [
                'groupCount'         => count($groups),
                'writtenBundleCount' => $this->stats['writtenBundleCount'],
                'mode'               => 'cluster_bundle_mode',
            ]);

            return $groups;
        }

        /**
         * 将文件按 clusterKey 分组。
         *
         * 在多 bundle 场景下使用，用于尽量保持同类型同目录文件聚在一起。
         *
         * @param array $processedFiles
         *
         * @return array
         */
        protected function groupFilesByCluster(array $processedFiles): array
        {
            $clusterBuckets = [];

            foreach ($processedFiles as $file)
            {
                $clusterBuckets[$file['clusterKey']][] = $file;
            }

            foreach ($clusterBuckets as $clusterKey => $files)
            {
                $clusterBuckets[$clusterKey] = $this->sortFilesWithinDirectoryTree($files);
            }

            $clusterMeta = [];

            foreach ($clusterBuckets as $clusterKey => $files)
            {
                $parts     = explode('|', $clusterKey, 3);
                $typeGroup = $parts[0] ?? '99_unknown';
                $dirKey    = $parts[1] ?? '__root__';
                $dirDepth  = ($dirKey === '__root__') ? 0 : substr_count($dirKey, '/') + 1;

                $clusterMeta[] = [
                    'clusterKey'        => $clusterKey,
                    'typeGroup'         => $typeGroup,
                    'dirKey'            => $dirKey,
                    'dirDepth'          => $dirDepth,
                    'firstRelativePath' => strtolower($files[0]['relativePath'] ?? ''),
                    'clusterBucket'     => $this->detectSingleBundleBucket($files[0] ?? []),
                ];
            }

            usort($clusterMeta, function(array $a, array $b): int {
                $bucketCompare = strcmp($a['clusterBucket'], $b['clusterBucket']);

                if ($bucketCompare !== 0)
                {
                    return $bucketCompare;
                }

                $typeCompare = strcmp($a['typeGroup'], $b['typeGroup']);
                if ($typeCompare !== 0)
                {
                    return $typeCompare;
                }

                $dirCompare = strcmp($a['dirKey'], $b['dirKey']);
                if ($dirCompare !== 0)
                {
                    return $dirCompare;
                }

                $depthCompare = $a['dirDepth'] <=> $b['dirDepth'];
                if ($depthCompare !== 0)
                {
                    return $depthCompare;
                }

                return strcmp($a['firstRelativePath'], $b['firstRelativePath']);
            });

            $sortedClusters = [];

            foreach ($clusterMeta as $meta)
            {
                $sortedClusters[$meta['clusterKey']] = $clusterBuckets[$meta['clusterKey']];
            }

            return $sortedClusters;
        }

        /**
         * 对文件进行“单 bundle 全局排序”。
         *
         * 目标：
         * - 优先按类型组排序
         * - 同类型下优先按目录树聚合
         * - 同目录内文件名连续
         * - 避免根目录入口文件把整组 py/php 源码打散
         *
         * @param array $files
         *
         * @return array
         */
        protected function sortFilesForSingleBundle(array $files): array
        {
            usort($files, function(array $a, array $b): int {
                $aBucket = $this->detectSingleBundleBucket($a);
                $bBucket = $this->detectSingleBundleBucket($b);

                $bucketCompare = strcmp($aBucket, $bBucket);
                if ($bucketCompare !== 0)
                {
                    return $bucketCompare;
                }

                $aDirRank = $this->detectDirectoryRankForSingleBundle($a);
                $bDirRank = $this->detectDirectoryRankForSingleBundle($b);

                $dirRankCompare = $aDirRank <=> $bDirRank;
                if ($dirRankCompare !== 0)
                {
                    return $dirRankCompare;
                }

                $aDir = $this->normalizeDirectoryForSort($a['relativePath']);
                $bDir = $this->normalizeDirectoryForSort($b['relativePath']);

                $dirCompare = strcmp($aDir, $bDir);
                if ($dirCompare !== 0)
                {
                    return $dirCompare;
                }

                $aDepth = ($aDir === '__root__') ? 0 : substr_count($aDir, '/') + 1;
                $bDepth = ($bDir === '__root__') ? 0 : substr_count($bDir, '/') + 1;

                $depthCompare = $aDepth <=> $bDepth;
                if ($depthCompare !== 0)
                {
                    return $depthCompare;
                }

                $aFileRank = $this->detectFilePriorityRankForSingleBundle($a);
                $bFileRank = $this->detectFilePriorityRankForSingleBundle($b);

                $fileRankCompare = $aFileRank <=> $bFileRank;
                if ($fileRankCompare !== 0)
                {
                    return $fileRankCompare;
                }

                $priorityCompare = $b['priority'] <=> $a['priority'];
                if ($priorityCompare !== 0)
                {
                    return $priorityCompare;
                }

                $aFileName = strtolower(basename($a['relativePath']));
                $bFileName = strtolower(basename($b['relativePath']));

                $fileNameCompare = strcmp($aFileName, $bFileName);
                if ($fileNameCompare !== 0)
                {
                    return $fileNameCompare;
                }

                return strcmp(strtolower($a['relativePath']), strtolower($b['relativePath']));
            });

            return $files;
        }

        /**
         * 收集文件列表中的 clusterKey 去重结果。
         *
         * @param array $files
         *
         * @return array
         */
        protected function collectClusterKeys(array $files): array
        {
            return array_values(array_unique(array_column($files, 'clusterKey')));
        }

        /**
         * 解析 clusterKey。
         *
         * @param string $clusterKey
         *
         * @return array
         */
        protected function parseClusterKey(string $clusterKey): array
        {
            $parts = explode('|', $clusterKey, 3);

            return [
                'typeGroup' => $parts[0] ?? '99_unknown',
                'dirKey'    => $parts[1] ?? '__root__',
                'extension' => $parts[2] ?? '',
            ];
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


        /**
         * 设置最大 bundle 字节数。
         *
         * @param int $bytes
         *
         * @return void
         */
        public function setMaxBundleBytes(int $bytes): void
        {
            $this->maxBundleBytes = $bytes;
        }

        /**
         * 设置导出文件名前缀。
         *
         * @param string $prefix
         *
         * @return void
         */
        public function setBundleFilePrefix(string $prefix): void
        {
            $this->bundleFilePrefix = $prefix;
        }

        /**
         * 设置导出文件扩展名。
         *
         * @param string $extension
         *
         * @return void
         */
        public function setBundleFileExtension(string $extension): void
        {
            $this->bundleFileExtension = $extension;
        }


        /**
         * 写 overview 文件。
         *
         * @param string $outputDir
         * @param array  $inputPaths
         * @param array  $groups
         * @param array  $scanStats
         * @param array  $warnings
         * @param array  $riskSummary
         * @param array  $manifestMeta
         *
         * @return string
         */
        public function writeOverview(string $outputDir, array $inputPaths, array $groups, array $scanStats, array $warnings, array $riskSummary, array $manifestMeta): string
        {
            $overviewPath = $this->normalizePath($outputDir . DIRECTORY_SEPARATOR . '00_project_overview.txt');

            $lines   = [];
            $lines[] = 'AI Project Overview';
            $lines[] = 'generated_at: ' . date('Y-m-d H:i:s');
            $lines[] = 'input_paths:';

            foreach ($inputPaths as $path)
            {
                $lines[] = '  - ' . $path;
            }

            $lines[] = 'output_dir: ' . $this->normalizePath($outputDir);
            $lines[] = 'bundle_count: ' . count($groups);
            $lines[] = 'max_bundle_bytes: ' . $this->maxBundleBytes;
            $lines[] = 'risk_summary:';
            $lines[] = '  - high_risk_directory_hits: ' . count($riskSummary['highRiskDirectoryHits'] ?? []);
            $lines[] = '  - auto_excluded_by_signature: ' . count($riskSummary['autoExcludedByDirectorySignature'] ?? []);

            foreach (array_slice($riskSummary['highRiskDirectoryHits'] ?? [], 0, 10) as $item)
            {
                $lines[] = '  - risk: ' . $item['path'] . ' [' . $item['languageHint'] . ']';
            }

            foreach (array_slice($riskSummary['autoExcludedByDirectorySignature'] ?? [], 0, 10) as $item)
            {
                $lines[] = '  - auto_excluded: ' . $item['path'] . ' [' . $item['signature'] . ']';
            }

            $lines[] = 'scan_stats:';

            foreach ($scanStats as $key => $value)
            {
                $lines[] = '  - ' . $key . ': ' . $value;
            }

            $lines[] = 'warnings:';

            foreach ($warnings as $key => $items)
            {
                $lines[] = '  - ' . $key . ': ' . count($items);
            }

            $lines[] = 'manifest_meta:';

            foreach ($manifestMeta as $key => $value)
            {
                if (is_array($value))
                {
                    $lines[] = '  - ' . $key . ': ' . implode(', ', $value);
                }
                else
                {
                    $lines[] = '  - ' . $key . ': ' . (string)$value;
                }
            }

            $content = implode("\n", $lines) . "\n";

            if (file_put_contents($overviewPath, $content) === false)
            {
                throw new RuntimeException("项目概览文件写入失败: {$overviewPath}");
            }

            return $overviewPath;
        }

        /**
         * 写 manifest 文件。
         *
         * @param string $outputDir
         * @param array  $manifest
         *
         * @return string
         */
        public function writeManifest(string $outputDir, array $manifest): string
        {
            $manifestPath = $this->normalizePath($outputDir . DIRECTORY_SEPARATOR . 'manifest.json');
            $json         = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

            if ($json === false || file_put_contents($manifestPath, $json) === false)
            {
                throw new RuntimeException("manifest 文件写入失败: {$manifestPath}");
            }

            return $manifestPath;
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
            return $this->warnings;
        }


        /**
         * 构建 bundle 头部。
         *
         * @param int    $groupIndex
         * @param array  $groupFiles
         * @param string $bodyBuffer
         *
         * @return string
         */
        protected function buildBundleHeader(int $groupIndex, array $groupFiles, string $bodyBuffer): string
        {
            $bodyBytes        = strlen($bodyBuffer);
            $transformSummary = $this->buildTransformSummary($groupFiles);

            $buffer = '';
            $buffer .= "AI CODE BUNDLE\n";
            $buffer .= "generated_at: " . date('Y-m-d H:i:s') . "\n";
            $buffer .= "bundle_index: " . $groupIndex . "\n";
            $buffer .= "bundle_max_bytes: " . $this->maxBundleBytes . "\n";
            $buffer .= "bundle_content_bytes: " . $bodyBytes . "\n";
            $buffer .= "source_file_count: " . count($groupFiles) . "\n";
            $buffer .= "transform_summary: " . $transformSummary['text'] . "\n";
            $buffer .= "\n";

            return $buffer;
        }

        /**
         * 构建文件块。
         *
         * @param array $file
         *
         * @return string
         */
        protected function buildSourceFileBlock(array $file): string
        {
            $buffer = '';
            $buffer .= "=========== FILE START ===========\n";
            $buffer .= "path: " . $file['absolutePath'] . "\n";
            $buffer .= "role: " . $file['role'] . "\n";
            $buffer .= "transform_mode: " . $file['transformMode'] . "\n";
            $buffer .= "transformed: " . ($file['isTransformed'] ? 'yes' : 'no') . "\n";
            $buffer .= "original_lines: " . $file['originalLines'] . "\n";
            $buffer .= "processed_lines: " . $file['processedLines'] . "\n";
            $buffer .= "original_bytes: " . $file['originalBytes'] . "\n";
            $buffer .= "processed_bytes: " . $file['processedBytes'] . "\n";
            $buffer .= "----------- CONTENT -----------\n";
            $buffer .= $file['processedContent'];

            if ($file['processedContent'] !== '' && !preg_match("/\n$/", $file['processedContent']))
            {
                $buffer .= "\n";
            }

            $buffer .= "=========== FILE END ===========\n\n";

            return $buffer;
        }

        /**
         * 估算 bundle 总字节数。
         *
         * @param array $groupFiles
         *
         * @return int
         */
        protected function estimateBundleBytesWithFiles(array $groupFiles): int
        {
            $bodyBuffer = '';

            foreach ($groupFiles as $file)
            {
                $bodyBuffer .= $this->buildSourceFileBlock($file);
            }

            $headerBuffer = $this->buildBundleHeader(0, $groupFiles, $bodyBuffer);

            return strlen($headerBuffer . $bodyBuffer);
        }

        /**
         * 构建转换摘要。
         *
         * @param array $groupFiles
         *
         * @return array
         */
        protected function buildTransformSummary(array $groupFiles): array
        {
            $raw            = 0;
            $normalizedOnly = 0;
            $compacted      = 0;

            foreach ($groupFiles as $file)
            {
                if ($file['transformMode'] === ExportContentProcessor::TRANSFORM_MODE_RAW)
                {
                    $raw++;
                    continue;
                }

                if ($file['transformMode'] === ExportContentProcessor::TRANSFORM_MODE_NORMALIZED)
                {
                    $normalizedOnly++;
                    continue;
                }

                if ($file['transformMode'] === ExportContentProcessor::TRANSFORM_MODE_COMPACTED)
                {
                    $compacted++;
                }
            }

            return [
                'raw'             => $raw,
                'normalized_only' => $normalizedOnly,
                'compacted'       => $compacted,
                'text'            => 'compacted=' . $compacted . ', normalized_only=' . $normalizedOnly . ', raw=' . $raw,
            ];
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