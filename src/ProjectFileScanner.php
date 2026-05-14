<?php

    declare(strict_types = 1);

    namespace Coco\codeExporter;

    use Symfony\Component\Finder\Finder;
    use Symfony\Component\Finder\SplFileInfo;

    /**
     * 项目文件扫描器
     *
     * 职责：
     * - 使用 Symfony Finder 扫描输入目录
     * - 在扫描阶段做目录级强排除
     * - 识别高风险目录命中信息
     * - 识别目录签名自动排除信息
     * - 输出基础候选文件元数据
     */
    class ProjectFileScanner
    {
        /**
         * 已记录的 scan.file.accepted 数量。
         */
        protected int $acceptedScanDebugCount = 0;

        /**
         * 是否已经输出过 accepted 日志被截断提示。
         */
        protected bool $acceptedScanDebugLimitReached = false;

        /**
         * 规则集。
         */
        protected ExportRuleSet $ruleSet;

        /**
         * 调试日志回调。
         *
         * @var callable|null
         */
        protected $debugLogger;

        /**
         * 风险摘要。
         */
        protected array $riskSummary = [
            'highRiskDirectoryHits'            => [],
            'autoExcludedByDirectorySignature' => [],
        ];

        /**
         * 扫描统计信息。
         */
        protected array $scanStats = [
            'visitedFileCount'          => 0,
            'matchedFileCount'          => 0,
            'excludedByDirCount'        => 0,
            'excludedBySignatureCount'  => 0,
            'duplicateFileCount'        => 0,
            'missingInputPathCount'     => 0,
            'highRiskDirectoryHitCount' => 0,
        ];

        /**
         * 缺失输入路径列表。
         */
        protected array $missingInputPaths = [];

        /**
         * 已记录过的高风险目录集合。
         */
        protected array $seenHighRiskDirectories = [];

        /**
         * 已记录过的签名排除目录集合。
         */
        protected array $seenSignatureExcludedDirectories = [];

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

        /**
         * 扫描候选文件。
         *
         * @param array  $inputPaths
         * @param array  $excludeDirs
         * @param array  $excludeFiles
         * @param string $outputDir
         *
         * @return array
         */
        public function scan(array $inputPaths, array $excludeDirs, array $excludeFiles, string $outputDir): array
        {
            $allFiles = [];
            $seen     = [];

            $this->debug('scan.start', [
                'inputPaths'           => $inputPaths,
                'outputDir'            => $outputDir,
                'excludeDirs'          => $excludeDirs,
                'excludeFilesCount'    => count($excludeFiles),
                'excludePathFragments' => $this->ruleSet->getExcludePathFragments(),
            ]);

            foreach ($inputPaths as $inputPath)
            {
                if (!file_exists($inputPath))
                {
                    $this->scanStats['missingInputPathCount']++;
                    $this->missingInputPaths[] = $inputPath;
                    $this->debug('input.missing', ['path' => $inputPath]);
                    continue;
                }

                $realPath = realpath($inputPath);

                if ($realPath === false)
                {
                    $this->scanStats['missingInputPathCount']++;
                    $this->missingInputPaths[] = $inputPath;
                    $this->debug('input.realpath_failed', ['path' => $inputPath]);
                    continue;
                }

                $normalizedRootPath = rtrim($this->normalizePath($realPath), '/');

                $this->debug('scan.root.start', [
                    'inputPath' => $inputPath,
                    'rootPath'  => $normalizedRootPath,
                    'isFile'    => is_file($realPath),
                ]);

                if (is_file($realPath))
                {
                    $this->scanStats['visitedFileCount']++;

                    $fileMeta = $this->buildCandidateMetaIfAccepted($normalizedRootPath, $normalizedRootPath, $excludeDirs, $excludeFiles);

                    if ($fileMeta !== null && !isset($seen[$fileMeta['absolutePath']]))
                    {
                        $allFiles[]                      = $fileMeta;
                        $seen[$fileMeta['absolutePath']] = true;
                        $this->scanStats['matchedFileCount']++;

                        $this->debugAcceptedScanFile($fileMeta);
                    }

                    continue;
                }

                $this->scanRootDirectory($normalizedRootPath, $excludeDirs, $excludeFiles, $outputDir, $allFiles, $seen);

                $this->debug('scan.root.finish', [
                    'rootPath'                  => $normalizedRootPath,
                    'visitedFileCount'          => $this->scanStats['visitedFileCount'],
                    'matchedFileCount'          => $this->scanStats['matchedFileCount'],
                    'highRiskDirectoryHitCount' => $this->scanStats['highRiskDirectoryHitCount'],
                    'excludedBySignatureCount'  => $this->scanStats['excludedBySignatureCount'],
                ]);
            }

            $this->debug('scan.finish', [
                'visitedFileCount'          => $this->scanStats['visitedFileCount'],
                'matchedFileCount'          => $this->scanStats['matchedFileCount'],
                'highRiskDirectoryHitCount' => $this->scanStats['highRiskDirectoryHitCount'],
                'excludedBySignatureCount'  => $this->scanStats['excludedBySignatureCount'],
                'missingInputPathCount'     => $this->scanStats['missingInputPathCount'],
            ]);

            return [
                'files'             => $allFiles,
                'scanStats'         => $this->scanStats,
                'riskSummary'       => $this->riskSummary,
                'missingInputPaths' => $this->missingInputPaths,
            ];
        }

        protected function debugAcceptedScanFile(array $fileMeta): void
        {
            if ($this->debugLogger === null)
            {
                return;
            }

            $enabled = false;
            $limit   = 0;

            if (is_array($this->debugLogger) && isset($this->debugLogger[0]) && $this->debugLogger[0] instanceof AiCodeExporter)
            {
                $exporter = $this->debugLogger[0];
                $enabled  = $exporter->shouldDebugAcceptedScanFiles();
                $limit    = $exporter->getDebugAcceptedScanFilesLimit();
            }

            if (!$enabled)
            {
                return;
            }

            if ($this->acceptedScanDebugCount >= $limit)
            {
                if (!$this->acceptedScanDebugLimitReached)
                {
                    $this->acceptedScanDebugLimitReached = true;
                    $this->debug('scan.file.accepted.limit_reached', [
                        'limit' => $limit,
                    ]);
                }

                return;
            }

            $this->acceptedScanDebugCount++;

            $this->debugAcceptedScanFile($fileMeta);
        }

        protected function isPathExcludedByPathFragments(string $path): bool
        {
            /**
             * 当前版本说明：
             * - scanner 阶段不再应用用户 excludePathFragments
             * - 否则 includeRegexs 无法把路径片段命中的文件捞回来
             * - 路径片段排除统一交给 FileSelectionDecider
             */
            return false;
        }

        protected function passesScannerPreFilter(string $filePath): bool
        {
            /**
             * 说明：
             * - 扫描阶段尽量放宽，不在这里执行用户的路径/文件/正则排除
             * - 否则后续 decider 中的 includeRegexs 无法把文件捞回来
             * - 这里只保留默认可靠预过滤，避免明显无意义文件进入后续流程
             */
            $fileName  = strtolower(basename($filePath));
            $extension = $this->getExtension($filePath);
            $pathLower = strtolower($this->normalizePath($filePath));

            if ($fileName !== '' && in_array($fileName, $this->ruleSet->getDefaultExcludeFileNames(), true))
            {
                return false;
            }

            if ($extension !== '' && in_array($extension, $this->ruleSet->getDefaultExcludeExtensions(), true))
            {
                return false;
            }

            foreach ($this->ruleSet->getDefaultExcludeSuffixes() as $suffix)
            {
                if (str_ends_with($pathLower, strtolower($suffix)))
                {
                    return false;
                }
            }

            foreach ($this->ruleSet->getDefaultExcludePatterns() as $pattern)
            {
                if (fnmatch($pattern, $fileName, FNM_CASEFOLD) || fnmatch($pattern, $pathLower, FNM_CASEFOLD))
                {
                    return false;
                }
            }

            return true;
        }

        protected function isPathUnderExcludedDirs(string $path, array $excludeDirs): bool
        {
            $normalizedPath = $this->normalizePath($path);

            foreach ($excludeDirs as $excludeDir)
            {
                $excludeDir = rtrim($this->normalizePath($excludeDir), '/');

                if ($normalizedPath === $excludeDir || str_starts_with($normalizedPath, $excludeDir . '/'))
                {
                    return true;
                }
            }

            /**
             * 注意：
             * - 当前版本不再在 scanner 阶段应用 excludePathFragments
             * - 也就是这里不再调用 isPathExcludedByPathFragments()
             */
            return $this->isPathUnderSignatureExcludedDirs($normalizedPath);
        }

        /**
         * 构建根目录对应的 Finder。
         *
         * @param string $rootPath
         * @param string $outputDir
         *
         * @return Finder
         */
        protected function buildFinderForRoot(string $rootPath, string $outputDir): Finder
        {
            $finder = new Finder();
            $finder->files()->in($rootPath)->ignoreUnreadableDirs();

            /**
             * 仅保留默认强排除目录和用户显式目录名排除。
             *
             * 注意：
             * - 这里不能再把 excludePathFragments 转成 notPath
             * - 否则文件会在扫描阶段直接消失，includeRegexs 无法捞回
             */
            $finder->exclude($this->ruleSet->getDefaultStrongExcludeDirNames());
            $finder->exclude($this->ruleSet->getExcludeDirNames());

            $normalizedRoot      = rtrim($this->normalizePath($rootPath), '/');
            $normalizedOutputDir = rtrim($this->normalizePath($outputDir), '/');

            if ($normalizedOutputDir === $normalizedRoot || str_starts_with($normalizedOutputDir, $normalizedRoot . '/'))
            {
                $relativeOutput = ltrim(substr($normalizedOutputDir, strlen($normalizedRoot)), '/');

                if ($relativeOutput !== '')
                {
                    $finder->notPath('#^' . preg_quote($relativeOutput, '#') . '(/|$)#i');
                }
            }

            return $finder;
        }

        /**
         * 构建 Finder 的 notPath 模式列表。
         *
         * 说明：
         * - 当前版本不再把 excludePathFragments 下沉到 Finder 层
         * - 否则 includeRegexs 无法覆盖路径片段排除
         *
         * @param string $normalizedRoot
         *
         * @return array
         */
        protected function buildFinderNotPathPatterns(string $normalizedRoot): array
        {
            return [];
        }

        protected function detectHighRiskLanguageHint(string $dirPath, string $dirName, string $rootPath): string
        {
            $indicators = $this->detectHighRiskIndicators($dirPath, $dirName, $rootPath);

            if ($dirName === 'vendor' && in_array('autoload.php', $indicators, true) && in_array('composer/', $indicators, true))
            {
                return 'composer_vendor_candidate';
            }

            if ($dirName === 'target' && in_array('cargo.toml', $indicators, true))
            {
                return 'rust_target_candidate';
            }

            if ($dirName === 'target' && in_array('pom.xml', $indicators, true))
            {
                return 'java_maven_candidate';
            }

            if ($dirName === 'build' && (in_array('build.gradle', $indicators, true) || in_array('build.gradle.kts', $indicators, true)))
            {
                return 'java_gradle_candidate';
            }

            if ($dirName === 'dist' && in_array('package.json', $indicators, true))
            {
                return 'node_dist_candidate';
            }

            return 'generic_high_risk_dir';
        }

        protected function detectHighRiskIndicators(string $dirPath, string $dirName, string $rootPath): array
        {
            $indicators = [];
            $current    = $dirPath;

            while ($current !== '' && $current !== '/' && strlen($current) >= strlen($rootPath))
            {
                if (is_file($current . '/go.mod'))
                {
                    $indicators[] = 'go.mod';
                }

                if (is_file($current . '/pom.xml'))
                {
                    $indicators[] = 'pom.xml';
                }

                if (is_file($current . '/Cargo.toml'))
                {
                    $indicators[] = 'cargo.toml';
                }

                if (is_file($current . '/build.gradle'))
                {
                    $indicators[] = 'build.gradle';
                }

                if (is_file($current . '/build.gradle.kts'))
                {
                    $indicators[] = 'build.gradle.kts';
                }

                if (is_file($current . '/package.json'))
                {
                    $indicators[] = 'package.json';
                }

                if (is_file($current . '/CMakeLists.txt'))
                {
                    $indicators[] = 'cmakelists.txt';
                }

                if (is_file($current . '/autoload.php'))
                {
                    $indicators[] = 'autoload.php';
                }

                if (is_dir($current . '/composer'))
                {
                    $indicators[] = 'composer/';
                }

                if ($current === $rootPath)
                {
                    break;
                }

                $parent = dirname($current);
                $parent = $this->normalizePath($parent);

                if ($parent === $current)
                {
                    break;
                }

                $current = $parent;
            }

            if ($dirName === 'target')
            {
                foreach ([
                             'classes',
                             'generated-sources',
                             'maven-status',
                             'surefire-reports',
                             'debug',
                             'release',
                             '.fingerprint',
                             'incremental',
                         ] as $name)
                {
                    if (is_dir($dirPath . '/' . $name))
                    {
                        $indicators[] = $name . '/';
                    }
                }
            }

            if ($dirName === 'build')
            {
                foreach ([
                             'classes',
                             'generated',
                             'tmp',
                             'reports',
                             'libs',
                         ] as $name)
                {
                    if (is_dir($dirPath . '/' . $name))
                    {
                        $indicators[] = $name . '/';
                    }
                }
            }

            return array_values(array_unique($indicators));
        }

        protected function isPythonVirtualEnvDirectory(string $dirPath, string $dirName): bool
        {
            if (!in_array($dirName, [
                'venv',
                '.venv',
                'env',
                '.env',
                'virtualenv',
            ], true))
            {
                return false;
            }

            return !empty($this->detectPythonVirtualEnvIndicators($dirPath));
        }

        protected function detectPythonVirtualEnvIndicators(string $dirPath): array
        {
            $indicators = [];

            if (is_file($dirPath . '/pyvenv.cfg'))
            {
                $indicators[] = 'pyvenv.cfg';
            }

            if (is_file($dirPath . '/bin/python'))
            {
                $indicators[] = 'bin/python';
            }

            if (is_file($dirPath . '/bin/activate'))
            {
                $indicators[] = 'bin/activate';
            }

            if (is_file($dirPath . '/Scripts/python.exe'))
            {
                $indicators[] = 'Scripts/python.exe';
            }

            if (is_dir($dirPath . '/Lib/site-packages'))
            {
                $indicators[] = 'Lib/site-packages/';
            }

            if (is_dir($dirPath . '/lib/site-packages'))
            {
                $indicators[] = 'lib/site-packages/';
            }

            $libPythonDirs = glob($dirPath . '/lib/python*/site-packages', GLOB_ONLYDIR);

            if (is_array($libPythonDirs))
            {
                foreach ($libPythonDirs as $libPythonDir)
                {
                    $normalized   = $this->normalizePath($libPythonDir);
                    $indicators[] = ltrim(substr($normalized, strlen($this->normalizePath($dirPath))), '/');
                }
            }

            return array_values(array_unique($indicators));
        }

        protected function isRustTargetDirectory(string $dirPath, string $dirName, string $rootPath): bool
        {
            if ($dirName !== 'target')
            {
                return false;
            }

            $indicators = $this->detectRustTargetIndicators($dirPath, $rootPath);

            return in_array('cargo.toml', $indicators, true) && (in_array('debug/', $indicators, true) || in_array('release/', $indicators, true) || in_array('.fingerprint/', $indicators, true) || in_array('incremental/', $indicators, true));
        }

        protected function detectRustTargetIndicators(string $dirPath, string $rootPath): array
        {
            $indicators = [];

            if ($this->hasAncestorFile($dirPath, $rootPath, 'Cargo.toml'))
            {
                $indicators[] = 'cargo.toml';
            }

            foreach ([
                         'debug',
                         'release',
                         '.fingerprint',
                         'incremental',
                     ] as $name)
            {
                if (is_dir($dirPath . '/' . $name))
                {
                    $indicators[] = $name . '/';
                }
            }

            return array_values(array_unique($indicators));
        }

        protected function isJavaMavenTargetDirectory(string $dirPath, string $dirName, string $rootPath): bool
        {
            if ($dirName !== 'target')
            {
                return false;
            }

            $indicators = $this->detectJavaMavenTargetIndicators($dirPath, $rootPath);

            return in_array('pom.xml', $indicators, true) && (in_array('classes/', $indicators, true) || in_array('generated-sources/', $indicators, true) || in_array('maven-status/', $indicators, true) || in_array('surefire-reports/', $indicators, true));
        }

        protected function detectJavaMavenTargetIndicators(string $dirPath, string $rootPath): array
        {
            $indicators = [];

            if ($this->hasAncestorFile($dirPath, $rootPath, 'pom.xml'))
            {
                $indicators[] = 'pom.xml';
            }

            foreach ([
                         'classes',
                         'generated-sources',
                         'maven-status',
                         'surefire-reports',
                     ] as $name)
            {
                if (is_dir($dirPath . '/' . $name))
                {
                    $indicators[] = $name . '/';
                }
            }

            return array_values(array_unique($indicators));
        }

        protected function isJavaGradleBuildDirectory(string $dirPath, string $dirName, string $rootPath): bool
        {
            if ($dirName !== 'build')
            {
                return false;
            }

            $indicators = $this->detectJavaGradleBuildIndicators($dirPath, $rootPath);

            return (in_array('build.gradle', $indicators, true) || in_array('build.gradle.kts', $indicators, true)) && (in_array('classes/', $indicators, true) || in_array('generated/', $indicators, true) || in_array('tmp/', $indicators, true) || in_array('reports/', $indicators, true) || in_array('libs/', $indicators, true));
        }

        protected function detectJavaGradleBuildIndicators(string $dirPath, string $rootPath): array
        {
            $indicators = [];

            if ($this->hasAncestorFile($dirPath, $rootPath, 'build.gradle'))
            {
                $indicators[] = 'build.gradle';
            }

            if ($this->hasAncestorFile($dirPath, $rootPath, 'build.gradle.kts'))
            {
                $indicators[] = 'build.gradle.kts';
            }

            foreach ([
                         'classes',
                         'generated',
                         'tmp',
                         'reports',
                         'libs',
                     ] as $name)
            {
                if (is_dir($dirPath . '/' . $name))
                {
                    $indicators[] = $name . '/';
                }
            }

            return array_values(array_unique($indicators));
        }

        protected function hasAncestorFile(string $dirPath, string $rootPath, string $fileName): bool
        {
            $current        = $dirPath;
            $normalizedRoot = rtrim($this->normalizePath($rootPath), '/');

            while ($current !== '' && $current !== '/' && strlen($current) >= strlen($normalizedRoot))
            {
                if (is_file($current . '/' . $fileName))
                {
                    return true;
                }

                if ($current === $normalizedRoot)
                {
                    break;
                }

                $parent = dirname($current);
                $parent = $this->normalizePath($parent);

                if ($parent === $current)
                {
                    break;
                }

                $current = $parent;
            }

            return false;
        }

        protected function isPathUnderSignatureExcludedDirs(string $path): bool
        {
            $normalizedPath = $this->normalizePath($path);

            foreach ($this->seenSignatureExcludedDirectories as $signatureExcludedDir => $value)
            {
                $signatureExcludedDir = rtrim($this->normalizePath($signatureExcludedDir), '/');

                if ($normalizedPath === $signatureExcludedDir || str_starts_with($normalizedPath, $signatureExcludedDir . '/'))
                {
                    return true;
                }
            }

            return false;
        }

        /**
         * 扫描单个根目录。
         *
         * @param string $rootPath
         * @param array  $excludeDirs
         * @param array  $excludeFiles
         * @param string $outputDir
         * @param array  $allFiles
         * @param array  $seen
         *
         * @return void
         */
        protected function scanRootDirectory(string $rootPath, array $excludeDirs, array $excludeFiles, string $outputDir, array &$allFiles, array &$seen): void
        {
            $this->debug('scan.root.collect_risk_summary.start', [
                'rootPath' => $rootPath,
            ]);

            $this->collectDirectoryRiskSummary($rootPath);

            $this->debug('scan.root.collect_risk_summary.finish', [
                'rootPath'                  => $rootPath,
                'highRiskDirectoryHitCount' => $this->scanStats['highRiskDirectoryHitCount'],
                'excludedBySignatureCount'  => $this->scanStats['excludedBySignatureCount'],
            ]);

            $finder = $this->buildFinderForRoot($rootPath, $outputDir);

            /**
             * @var SplFileInfo $fileInfo
             */
            foreach ($finder as $fileInfo)
            {
                $filePath = $this->normalizePath($fileInfo->getRealPath() ? : $fileInfo->getPathname());
                $this->scanStats['visitedFileCount']++;

                $fileMeta = $this->buildCandidateMetaIfAccepted($filePath, $rootPath, $excludeDirs, $excludeFiles);

                if ($fileMeta === null)
                {
                    continue;
                }

                if (isset($seen[$fileMeta['absolutePath']]))
                {
                    $this->scanStats['duplicateFileCount']++;
                    $this->debug('scan.file.duplicate', [
                        'file' => $fileMeta['absolutePath'],
                    ]);
                    continue;
                }

                $allFiles[]                      = $fileMeta;
                $seen[$fileMeta['absolutePath']] = true;
                $this->scanStats['matchedFileCount']++;

                $this->debugAcceptedScanFile($fileMeta);
            }
        }

        /**
         * 识别并记录目录签名自动排除信息。
         *
         * @param string $dirPath
         * @param string $dirName
         * @param string $rootPath
         *
         * @return bool
         */
        protected function detectAndRecordDirectorySignature(string $dirPath, string $dirName, string $rootPath): bool
        {
            if (isset($this->seenSignatureExcludedDirectories[$dirPath]))
            {
                return true;
            }

            if ($dirName === 'vendor' && is_file($dirPath . '/autoload.php') && is_dir($dirPath . '/composer'))
            {
                $record = [
                    'dirName'           => $dirName,
                    'path'              => $this->getRelativePath($dirPath, $rootPath) ?? $dirPath,
                    'signature'         => 'composer_vendor_detected',
                    'matchedIndicators' => [
                        'autoload.php',
                        'composer/',
                    ],
                ];

                $this->riskSummary['autoExcludedByDirectorySignature'][] = $record;
                $this->seenSignatureExcludedDirectories[$dirPath]        = true;
                $this->scanStats['excludedBySignatureCount']++;

                $this->debug('scan.dir.signature_excluded', $record);

                return true;
            }

            if ($this->isPythonVirtualEnvDirectory($dirPath, $dirName))
            {
                $record = [
                    'dirName'           => $dirName,
                    'path'              => $this->getRelativePath($dirPath, $rootPath) ?? $dirPath,
                    'signature'         => 'python_virtualenv_detected',
                    'matchedIndicators' => $this->detectPythonVirtualEnvIndicators($dirPath),
                ];

                $this->riskSummary['autoExcludedByDirectorySignature'][] = $record;
                $this->seenSignatureExcludedDirectories[$dirPath]        = true;
                $this->scanStats['excludedBySignatureCount']++;

                $this->debug('scan.dir.signature_excluded', $record);

                return true;
            }

            if ($this->isRustTargetDirectory($dirPath, $dirName, $rootPath))
            {
                $record = [
                    'dirName'           => $dirName,
                    'path'              => $this->getRelativePath($dirPath, $rootPath) ?? $dirPath,
                    'signature'         => 'rust_target_detected',
                    'matchedIndicators' => $this->detectRustTargetIndicators($dirPath, $rootPath),
                ];

                $this->riskSummary['autoExcludedByDirectorySignature'][] = $record;
                $this->seenSignatureExcludedDirectories[$dirPath]        = true;
                $this->scanStats['excludedBySignatureCount']++;

                $this->debug('scan.dir.signature_excluded', $record);

                return true;
            }

            if ($this->isJavaMavenTargetDirectory($dirPath, $dirName, $rootPath))
            {
                $record = [
                    'dirName'           => $dirName,
                    'path'              => $this->getRelativePath($dirPath, $rootPath) ?? $dirPath,
                    'signature'         => 'java_maven_target_detected',
                    'matchedIndicators' => $this->detectJavaMavenTargetIndicators($dirPath, $rootPath),
                ];

                $this->riskSummary['autoExcludedByDirectorySignature'][] = $record;
                $this->seenSignatureExcludedDirectories[$dirPath]        = true;
                $this->scanStats['excludedBySignatureCount']++;

                $this->debug('scan.dir.signature_excluded', $record);

                return true;
            }

            if ($this->isJavaGradleBuildDirectory($dirPath, $dirName, $rootPath))
            {
                $record = [
                    'dirName'           => $dirName,
                    'path'              => $this->getRelativePath($dirPath, $rootPath) ?? $dirPath,
                    'signature'         => 'java_gradle_build_detected',
                    'matchedIndicators' => $this->detectJavaGradleBuildIndicators($dirPath, $rootPath),
                ];

                $this->riskSummary['autoExcludedByDirectorySignature'][] = $record;
                $this->seenSignatureExcludedDirectories[$dirPath]        = true;
                $this->scanStats['excludedBySignatureCount']++;

                $this->debug('scan.dir.signature_excluded', $record);

                return true;
            }

            return false;
        }

        /**
         * 收集目录风险摘要。
         *
         * @param string $rootPath
         *
         * @return void
         */
        protected function collectDirectoryRiskSummary(string $rootPath): void
        {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($rootPath, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);

            foreach ($iterator as $item)
            {
                if (!$item->isDir())
                {
                    continue;
                }

                $dirPath = $this->normalizePath($item->getPathname());
                $dirName = strtolower($item->getBasename());

                if (in_array($dirName, $this->ruleSet->getDefaultStrongExcludeDirNames(), true))
                {
                    continue;
                }

                /**
                 * 注意：
                 * - 当前版本不再在 scanner 风险扫描阶段应用 excludePathFragments
                 * - 否则 includeRegexs 想包含的目录会在这里被整棵树跳过
                 */

                if ($this->isPathUnderSignatureExcludedDirs($dirPath))
                {
                    continue;
                }

                if ($this->detectAndRecordDirectorySignature($dirPath, $dirName, $rootPath))
                {
                    continue;
                }

                if (!in_array($dirName, $this->ruleSet->getDefaultHighRiskDirNames(), true))
                {
                    continue;
                }

                if (isset($this->seenHighRiskDirectories[$dirPath]))
                {
                    continue;
                }

                $hit = [
                    'dirName'           => $dirName,
                    'path'              => $this->getRelativePath($dirPath, $rootPath) ?? $dirPath,
                    'languageHint'      => $this->detectHighRiskLanguageHint($dirPath, $dirName, $rootPath),
                    'autoExcluded'      => false,
                    'matchedIndicators' => $this->detectHighRiskIndicators($dirPath, $dirName, $rootPath),
                ];

                $this->riskSummary['highRiskDirectoryHits'][] = $hit;
                $this->seenHighRiskDirectories[$dirPath]      = true;
                $this->scanStats['highRiskDirectoryHitCount']++;

                $this->debug('scan.dir.high_risk_hit', $hit);
            }
        }

        /**
         * 如果文件通过扫描级规则，则构建候选元数据。
         *
         * @param string $filePath
         * @param string $rootPath
         * @param array  $excludeDirs
         * @param array  $excludeFiles
         *
         * @return array|null
         */
        protected function buildCandidateMetaIfAccepted(string $filePath, string $rootPath, array $excludeDirs, array $excludeFiles): ?array
        {
            /**
             * 说明：
             * - 这里仍然保留“用户手动指定的绝对排除目录/文件”
             * - 但不处理 ruleSet 里的普通 exclude 规则
             * - 普通 exclude 规则统一交给 FileSelectionDecider
             */
            if ($this->isPathUnderExcludedDirs($filePath, $excludeDirs))
            {
                $this->scanStats['excludedByDirCount']++;

                return null;
            }

            if (in_array($filePath, $excludeFiles, true))
            {
                return null;
            }

            if (!$this->passesScannerPreFilter($filePath))
            {
                return null;
            }

            $role         = $this->detectRole($filePath);
            $priority     = $this->computePriority($filePath);
            $relativePath = $this->getRelativePath($filePath, $rootPath);

            /**
             * 单文件输入场景修复：
             * - 当 inputPath 本身就是文件时，rootPath === filePath
             * - 此时 getRelativePath() 会返回空字符串
             * - 为了保证 bundle 中 path 不为空，这里回退为 basename
             */
            if ($relativePath === null || $relativePath === '')
            {
                $relativePath = basename($filePath);
            }

            $clusterKey = $this->buildClusterKey($filePath, $role, $relativePath);

            return [
                'absolutePath' => $filePath,
                'relativePath' => $relativePath,
                'projectRoot'  => $rootPath,
                'extension'    => $this->getExtension($filePath),
                'priority'     => $priority,
                'role'         => $role,
                'clusterKey'   => $clusterKey,
            ];
        }

        /**
         * 构建 clusterKey。
         *
         * @param string $filePath
         * @param string $role
         * @param string $relativePath
         *
         * @return string
         */
        protected function buildClusterKey(string $filePath, string $role, string $relativePath): string
        {
            $extension = ltrim($this->getExtension($filePath), '.');
            $parentDir = strtolower($this->normalizePath(dirname($relativePath)));

            if ($parentDir === '.' || $parentDir === '/')
            {
                $parentDir = '__root__';
            }

            $typeGroup = $this->detectTypeGroup($filePath, $role);

            return $typeGroup . '|' . $parentDir . '|' . $extension;
        }

        /**
         * 检测 cluster 类型组。
         *
         * @param string $filePath
         * @param string $role
         *
         * @return string
         */
        protected function detectTypeGroup(string $filePath, string $role): string
        {
            $extension = $this->getExtension($filePath);
            $baseName  = strtolower(basename($filePath));

            return match ($role)
            {
                'entry'           => '01_entry',
                'config'          => '02_config',
                'business_source' => '03_php_source',
                'python_source'   => '04_python_source',
                'go_source'       => '05_go_source',
                'java_source'     => '06_java_source',
                'c_source'        => '07_c_source',
                'cpp_source'      => '08_cpp_source',
                'rust_source'     => '09_rust_source',
                'csharp_source'   => '10_csharp_source',
                'template'        => '11_template',
                'frontend_source' => in_array($extension, [
                    '.css',
                    '.less',
                    '.scss',
                    '.sass',
                ], true) ? '13_frontend_style' : '12_frontend_script',
                'translation'     => '14_translation',
                default           => (in_array($baseName, [
                    'dockerfile',
                    'makefile',
                    'procfile',
                ], true) ? '15_special_text' : '16_text'),
            };
        }

        /**
         * 计算文件排序优先级。
         *
         * @param string $path
         *
         * @return int
         */
        protected function computePriority(string $path): int
        {
            $priority   = 0;
            $baseName   = strtolower(basename($path));
            $normalized = strtolower($this->normalizePath($path));

            $entryNames = [
                'index.php',
                'bootstrap.php',
                'composer.json',
                'package.json',
                'plugin.json',
                'manifest.inc.php',
                'global.php',
                'config.php',
                'kernel.php',
                'app.php',
                'console',
                'main.py',
                'dockerfile',
                'makefile',
                'procfile',
            ];

            if (in_array($baseName, $entryNames, true))
            {
                $priority += 300;
            }

            foreach ([
                         '/src',
                         '/app',
                         '/config',
                         '/modules',
                         '/plugins',
                     ] as $fragment)
            {
                if (str_contains($normalized, $fragment))
                {
                    $priority += 200;
                }
            }

            foreach ([
                         '/controller/',
                         '/model/',
                         '/entity/',
                         '/eventlistener/',
                         '/event/',
                         '/helper/',
                         '/service/',
                         '/security/',
                         '/form/',
                         '/command/',
                         '/integration/',
                         '/bundle/',
                         '/views/',
                     ] as $keyword)
            {
                if (str_contains($normalized, $keyword))
                {
                    $priority += 100;
                }
            }

            if (str_contains($normalized, '/config/'))
            {
                $priority += 80;
            }

            if (str_ends_with($baseName, '.twig') || str_ends_with($baseName, '.mjml.twig') || str_ends_with($baseName, '.vue'))
            {
                $priority += 120;
            }

            return $priority;
        }

        /**
         * 检测文件角色。
         *
         * @param string $path
         *
         * @return string
         */
        protected function detectRole(string $path): string
        {
            $normalized = strtolower($this->normalizePath($path));
            $baseName   = strtolower(basename($path));
            $extension  = $this->getExtension($path);

            if (in_array($baseName, [
                'index.php',
                'bootstrap.php',
                'composer.json',
                'package.json',
                'plugin.json',
                'manifest.inc.php',
                'dockerfile',
                'makefile',
                'procfile',
                'main.py',
            ], true))
            {
                return 'entry';
            }

            if (str_contains($normalized, '/config/'))
            {
                return 'config';
            }

            if (str_ends_with($baseName, '.twig') || str_ends_with($baseName, '.mjml.twig') || str_ends_with($baseName, '.vue'))
            {
                return 'template';
            }

            if (in_array($extension, [
                '.js',
                '.ts',
                '.jsx',
                '.tsx',
                '.vue',
                '.css',
                '.less',
                '.scss',
                '.sass',
            ], true))
            {
                return 'frontend_source';
            }

            if (in_array($extension, [
                '.php',
                '.inc',
            ], true))
            {
                return 'business_source';
            }

            if (in_array($extension, [
                '.py',
                '.pyi',
            ], true))
            {
                return 'python_source';
            }

            if ($extension === '.go')
            {
                return 'go_source';
            }

            if (in_array($extension, [
                '.java',
                '.kt',
                '.kts',
                '.groovy',
                '.scala',
            ], true))
            {
                return 'java_source';
            }

            if (in_array($extension, [
                '.c',
                '.h',
            ], true))
            {
                return 'c_source';
            }

            if (in_array($extension, [
                '.cpp',
                '.cxx',
                '.cc',
                '.hpp',
                '.hh',
                '.hxx',
            ], true))
            {
                return 'cpp_source';
            }

            if ($extension === '.rs')
            {
                return 'rust_source';
            }

            if ($extension === '.cs')
            {
                return 'csharp_source';
            }

            return 'text';
        }

        /**
         * 获取相对路径。
         *
         * @param string $path
         * @param string $rootPath
         *
         * @return string|null
         */
        protected function getRelativePath(string $path, string $rootPath): ?string
        {
            $normalizedPath = $this->normalizePath($path);
            $normalizedRoot = rtrim($this->normalizePath($rootPath), '/');

            if ($normalizedPath === $normalizedRoot)
            {
                return '';
            }

            if (!str_starts_with($normalizedPath, $normalizedRoot . '/'))
            {
                return null;
            }

            return substr($normalizedPath, strlen($normalizedRoot) + 1);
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
         * 统一路径分隔符。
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