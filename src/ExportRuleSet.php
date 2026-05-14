<?php

    declare(strict_types = 1);

    namespace Coco\codeExporter;

    /**
     * 导出规则集
     *
     * 职责：
     * - 保存默认规则与用户追加规则
     * - 提供多语言源码/配置/文本文件的默认支持范围
     * - 提供默认强排除目录、高风险目录、敏感文件、后缀、扩展等规则
     * - 提供内容处理能力矩阵，例如哪些类型允许去前导空白，哪些只允许合并空白行
     */
    class ExportRuleSet
    {
        /**
         * 允许扫描/导出的扩展名白名单。
         *
         * 当 scanAllFiles=false 时，仅这些扩展名可进入处理流程。
         */
        protected array $allowedExtensions = [
            '.php',
            '.inc',
            '.py',
            '.pyi',
            '.go',
            '.java',
            '.kt',
            '.kts',
            '.groovy',
            '.scala',
            '.c',
            '.h',
            '.cpp',
            '.cxx',
            '.cc',
            '.hpp',
            '.hh',
            '.hxx',
            '.rs',
            '.cs',
            '.swift',
            '.rb',
            '.js',
            '.ts',
            '.jsx',
            '.tsx',
            '.vue',
            '.css',
            '.less',
            '.scss',
            '.sass',
            '.json',
            '.json5',
            '.md',
            '.txt',
            '.yml',
            '.yaml',
            '.xml',
            '.html',
            '.htm',
            '.twig',
            '.ini',
            '.rst',
            '.toml',
            '.cfg',
            '.conf',
            '.properties',
            '.sh',
            '.bash',
            '.zsh',
            '.ps1',
            '.bat',
            '.cmd',
        ];

        /**
         * 允许导出的特殊无扩展文件名列表。
         *
         * 用于支持没有后缀但对工程理解有价值的文件。
         */
        protected array $allowedSpecialFileNames = [
            'dockerfile',
            'makefile',
            'procfile',
        ];

        /**
         * 默认排除扩展名列表。
         *
         * 主要用于屏蔽图片、音视频、字体、压缩包、二进制、证书、办公文档、构建产物等。
         */
        protected array $defaultExcludeExtensions = [
            '.neon',
            '.png',
            '.jpg',
            '.jpeg',
            '.gif',
            '.bmp',
            '.webp',
            '.ico',
            '.svg',
            '.tif',
            '.tiff',
            '.tga',
            '.heic',
            '.heif',
            '.raw',
            '.dng',
            '.cr2',
            '.cr3',
            '.nef',
            '.nrw',
            '.arw',
            '.srf',
            '.sr2',
            '.orf',
            '.raf',
            '.rw2',
            '.pef',
            '.srw',
            '.x3f',
            '.kdc',
            '.dcr',
            '.erf',
            '.mrw',
            '.mp3',
            '.aac',
            '.ogg',
            '.flac',
            '.wma',
            '.m4a',
            '.mp4',
            '.avi',
            '.mov',
            '.wav',
            '.3gp',
            '.3g2',
            '.asf',
            '.flv',
            '.m2ts',
            '.m4v',
            '.mkv',
            '.mpeg',
            '.mpe',
            '.mpg',
            '.mts',
            '.ogv',
            '.vob',
            '.webm',
            '.wmv',
            '.f4v',
            '.ttf',
            '.otf',
            '.woff',
            '.woff2',
            '.eot',
            '.zip',
            '.gz',
            '.tar',
            '.rar',
            '.7z',
            '.xz',
            '.bz2',
            '.lz',
            '.lz4',
            '.zst',
            '.tgz',
            '.tbz',
            '.tbz2',
            '.txz',
            '.iso',
            '.dmg',
            '.jar',
            '.war',
            '.ear',
            '.whl',
            '.egg',
            '.apk',
            '.aab',
            '.ipa',
            '.xcarchive',
            '.br',
            '.parquet',
            '.feather',
            '.npy',
            '.npz',
            '.pickle',
            '.pkl',
            '.exe',
            '.dll',
            '.so',
            '.dylib',
            '.bin',
            '.class',
            '.pyc',
            '.pyo',
            '.o',
            '.obj',
            '.a',
            '.lib',
            '.swf',
            '.wasm',
            '.pdb',
            '.mmdb',
            '.cur',
            '.cab',
            '.nmf',
            '.pexe',
            '.mem',
            '.res',
            '.xod',
            '.bcmap',
            '.db',
            '.sqlite',
            '.sqlite3',
            '.pem',
            '.key',
            '.crt',
            '.cer',
            '.p12',
            '.pfx',
            '.csr',
            '.pub',
            '.doc',
            '.docx',
            '.docm',
            '.dot',
            '.dotm',
            '.dotx',
            '.xls',
            '.xlsx',
            '.xlsm',
            '.xlsb',
            '.ppt',
            '.pptx',
            '.pps',
            '.ppsx',
            '.pdf',
            '.odt',
            '.ods',
            '.odp',
            '.msg',
            '.mpp',
            '.vsd',
            '.vsdx',
            '.djvu',
            '.xps',
            '.epub',
            '.psd',
            '.psb',
            '.sketch',
            '.ai',
            '.eps',
            '.ps',
            '.dae',
            '.dwg',
            '.dxf',
            '.dwf',
            '.dwfx',
            '.skp',
            '.stl',
            '.fbx',
            '.nwc',
            '.drawio',
            '.eml',
            '.mht',
            '.mhtml',
            '.km',
            '.pos',
            '.oexe',
            '.rom',
            '.nes',
            '.sav',
            '.st0',
            '.stn',
            '.vlp',
            '.torrent',
            '.magnet',
        ];

        /**
         * 默认排除后缀列表。
         *
         * 用于快速识别派生文件、压缩资源、source map、数据库日志、构建切片等。
         */
        protected array $defaultExcludeSuffixes = [
            '.db-shm',
            '.db-wal',
            '.sqlite-shm',
            '.sqlite-wal',
            '.binlog',
            '.binlog.new',
            '.min.js',
            '.min.css',
            '.js.gz',
            '.css.gz',
            '.umd.min.js',
            '.map',
            '.bundle.js',
            '.chunk.js',
            '.chunk.css',
            '.dSYM',
            '.gcda',
            '.gcno',
            '.coverage',
            '.cover',
        ];

        /**
         * 默认排除文件名列表。
         *
         * 多为系统隐藏文件、版本控制配置、lock 文件、占位文件、覆盖率文件等。
         */
        protected array $defaultExcludeFileNames = [
            '.ds_store',
            'thumbs.db',
            'desktop.ini',
            '.gitignore',
            '.gitattributes',
            '.editorconfig',
            '.npmignore',
            '.prettierignore',
            '.stylelintignore',
            '.stylelintrc',
            '.babelrc',
            '.eslintrc',
            '.all-contributorsrc',
            '.gitkeep',
            '.placeholder',
            '.semver',
            '.whitesource',
            'composer.lock',
            'package-lock.json',
            'yarn.lock',
            'pnpm-lock.yaml',
            'bun.lockb',
            'poetry.lock',
            'pipfile.lock',
            '.coverage',
            'coverage.xml',
            'gradlew',
            'gradlew.bat',
            '.npmrc',
            '.yarnrc',
            '.yarnrc.yml',
            '.pypirc',
            'thumbs.db:encryptable',
            'ehthumbs.db',
        ];

        /**
         * 默认排除通配符模式列表。
         *
         * 用于排除压缩资源、映射文件、日志、缓存、临时文件、历史目录等。
         */
        protected array $defaultExcludePatterns = [
            '*.min.js',
            '*.min.css',
            '*.map',
            '*.log',
            '*.cache',
            '*.bak',
            '*.tmp',
            '.history_*',
            '.recycle_*',
            '*-sources.jar',
            '*-javadoc.jar',
        ];

        /**
         * 默认敏感文件匹配模式。
         *
         * 用于识别真实环境变量文件、私钥、证书、公钥、签名请求等高风险文件。
         */
        protected array $defaultSensitivePatterns = [
            '.env',
            '.env.*',
            'id_rsa',
            'id_ed25519',
            'private.key',
            '*.pem',
            '*.key',
            '*.crt',
            '*.cer',
            '*.p12',
            '*.pfx',
            '*.csr',
            '*.pub',
            '.npmrc',
            '.pypirc',
        ];

        /**
         * 默认强排除目录名列表。
         *
         * 这一组目录默认排除是安全的，基本不会误伤业务代码。
         */
        protected array $defaultStrongExcludeDirNames = [
            'node_modules',
            '.git',
            '.svn',
            '.hg',
            '__pycache__',
            '.idea',
            '.vscode',
            '.github',
            '.pytest_cache',
            '.mypy_cache',
            '.ruff_cache',
            '.tox',
            '.nox',
            '.pnpm-store',
            '.yarn',
            '.next',
            '.nuxt',
            '.svelte-kit',
            '.turbo',
            '.ipynb_checkpoints',
            '.gradle',
            'cmakefiles',
            'cmake-build-debug',
            'cmake-build-release',
            'venv',
            '.venv',
            '.direnv',
            'site-packages',
            '.parcel-cache',
            '.angular',
            '.expo',
            '.serverless',
            '.terraform',
            '.terragrunt-cache',
            '.dart_tool',
            'pods',
            'carthage',
            '.build',
        ];

        /**
         * 默认高风险目录名列表。
         *
         * 这类目录名可能是依赖目录、构建目录，也可能是业务目录。
         * 默认不直接排除，只在风险摘要中提示。
         */
        protected array $defaultHighRiskDirNames = [
            'vendor',
            'target',
            'build',
            'dist',
        ];

        /**
         * 允许执行安全瘦身的扩展名列表。
         *
         * 只对这些文件类型做轻量内容处理。
         */
        protected array $compactibleExtensions = [
            '.php',
            '.inc',
            '.py',
            '.pyi',
            '.go',
            '.java',
            '.kt',
            '.kts',
            '.groovy',
            '.scala',
            '.c',
            '.h',
            '.cpp',
            '.cxx',
            '.cc',
            '.hpp',
            '.hh',
            '.hxx',
            '.rs',
            '.cs',
            '.swift',
            '.rb',
            '.js',
            '.ts',
            '.jsx',
            '.tsx',
            '.vue',
            '.css',
            '.less',
            '.scss',
            '.sass',
            '.html',
            '.htm',
            '.twig',
            '.yml',
            '.yaml',
            '.json',
            '.json5',
            '.xml',
            '.ini',
            '.toml',
            '.cfg',
            '.conf',
            '.properties',
            '.sh',
            '.bash',
            '.zsh',
            '.ps1',
            '.bat',
            '.cmd',
        ];

        /**
         * 允许移除每行前导空白的扩展名列表。
         *
         * 仅适用于缩进不影响语义的语言或文本格式。
         */
        protected array $leadingWhitespaceSafeExtensions = [
            '.php',
            '.inc',
            '.go',
            '.java',
            '.kt',
            '.kts',
            '.groovy',
            '.scala',
            '.c',
            '.h',
            '.cpp',
            '.cxx',
            '.cc',
            '.hpp',
            '.hh',
            '.hxx',
            '.rs',
            '.cs',
            '.swift',
            '.rb',
            '.js',
            '.ts',
            '.jsx',
            '.tsx',
            '.vue',
            '.css',
            '.less',
            '.scss',
            '.sass',
            '.html',
            '.htm',
            '.twig',
        ];

        /**
         * 是否仅保留主要语言翻译文件。
         */
        protected bool $keepOnlyPrimaryTranslations = false;

        /**
         * 主要保留的翻译语言列表。
         */
        protected array $primaryTranslations = [
            'en',
            'en_us',
            'zh',
            'zh-cn',
            'zh_cn',
            'zh-hans',
            'zh_hans',
            'zh-tw',
            'zh_tw',
        ];

        /**
         * 用户自定义排除扩展名列表。
         */
        protected array $excludeExtensions = [];

        /**
         * 用户自定义排除后缀列表。
         */
        protected array $excludeSuffixes = [];

        /**
         * 用户自定义排除目录名列表。
         */
        protected array $excludeDirNames = [];

        /**
         * 用户自定义排除文件名列表。
         */
        protected array $excludeFileNames = [];

        /**
         * 用户自定义排除模式列表。
         */
        protected array $excludePatterns = [];

        /**
         * 用户自定义排除路径片段列表。
         */
        protected array $excludePathFragments = [];

        /**
         * 用户自定义包含正则列表。
         */
        protected array $includeRegexs = [];

        /**
         * 用户自定义排除正则列表。
         */
        protected array $excludeRegexs = [];

        /**
         * 返回允许扩展白名单。
         *
         * @return array
         */
        public function getAllowedExtensions(): array
        {
            return $this->allowedExtensions;
        }

        /**
         * 设置允许扩展白名单。
         *
         * @param array $extensions
         *
         * @return void
         */
        public function setAllowedExtensions(array $extensions): void
        {
            $this->allowedExtensions = $this->normalizeExtensions($extensions);
        }

        /**
         * 返回允许的特殊无扩展文件名。
         *
         * @return array
         */
        public function getAllowedSpecialFileNames(): array
        {
            return $this->allowedSpecialFileNames;
        }

        /**
         * 返回默认排除扩展名列表。
         *
         * @return array
         */
        public function getDefaultExcludeExtensions(): array
        {
            return $this->defaultExcludeExtensions;
        }

        /**
         * 返回默认排除后缀列表。
         *
         * @return array
         */
        public function getDefaultExcludeSuffixes(): array
        {
            return $this->defaultExcludeSuffixes;
        }

        /**
         * 返回默认排除文件名列表。
         *
         * @return array
         */
        public function getDefaultExcludeFileNames(): array
        {
            return $this->defaultExcludeFileNames;
        }

        /**
         * 返回默认排除模式列表。
         *
         * @return array
         */
        public function getDefaultExcludePatterns(): array
        {
            return $this->defaultExcludePatterns;
        }

        /**
         * 返回默认敏感模式列表。
         *
         * @return array
         */
        public function getDefaultSensitivePatterns(): array
        {
            return $this->defaultSensitivePatterns;
        }

        /**
         * 返回默认强排除目录名列表。
         *
         * @return array
         */
        public function getDefaultStrongExcludeDirNames(): array
        {
            return $this->defaultStrongExcludeDirNames;
        }

        /**
         * 返回默认高风险目录名列表。
         *
         * @return array
         */
        public function getDefaultHighRiskDirNames(): array
        {
            return $this->defaultHighRiskDirNames;
        }

        /**
         * 返回允许瘦身的扩展名列表。
         *
         * @return array
         */
        public function getCompactibleExtensions(): array
        {
            return $this->compactibleExtensions;
        }

        /**
         * 返回允许移除前导空白的扩展名列表。
         *
         * @return array
         */
        public function getLeadingWhitespaceSafeExtensions(): array
        {
            return $this->leadingWhitespaceSafeExtensions;
        }

        /**
         * 设置仅保留主要翻译语言。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setKeepOnlyPrimaryTranslations(bool $enabled): void
        {
            $this->keepOnlyPrimaryTranslations = $enabled;
        }

        /**
         * 返回是否仅保留主要翻译语言。
         *
         * @return bool
         */
        public function shouldKeepOnlyPrimaryTranslations(): bool
        {
            return $this->keepOnlyPrimaryTranslations;
        }

        /**
         * 设置主要翻译语言列表。
         *
         * @param array $translations
         *
         * @return void
         */
        public function setPrimaryTranslations(array $translations): void
        {
            $normalized = [];

            foreach ($translations as $locale)
            {
                $locale = strtolower(trim((string)$locale));

                if ($locale === '')
                {
                    continue;
                }

                $normalized[] = str_replace('-', '_', $locale);
                $normalized[] = str_replace('_', '-', $locale);
                $normalized[] = $locale;
            }

            $this->primaryTranslations = array_values(array_unique($normalized));
        }

        /**
         * 返回主要翻译语言列表。
         *
         * @return array
         */
        public function getPrimaryTranslations(): array
        {
            return $this->primaryTranslations;
        }

        /**
         * 追加用户排除扩展名。
         *
         * @param array $extensions
         *
         * @return void
         */
        public function addExcludeExtensions(array $extensions): void
        {
            $this->excludeExtensions = array_values(array_unique(array_merge($this->excludeExtensions, $this->normalizeExtensions($extensions))));
        }

        /**
         * 返回用户排除扩展名。
         *
         * @return array
         */
        public function getExcludeExtensions(): array
        {
            return $this->excludeExtensions;
        }

        /**
         * 追加用户排除后缀。
         *
         * @param array $suffixes
         *
         * @return void
         */
        public function addExcludeSuffixes(array $suffixes): void
        {
            foreach ($suffixes as $suffix)
            {
                $suffix = strtolower(trim((string)$suffix));

                if ($suffix === '')
                {
                    continue;
                }

                $this->excludeSuffixes[$suffix] = true;
            }
        }

        /**
         * 返回用户排除后缀列表。
         *
         * @return array
         */
        public function getExcludeSuffixes(): array
        {
            return array_keys($this->excludeSuffixes);
        }

        /**
         * 追加用户排除目录名。
         *
         * @param array $dirNames
         *
         * @return void
         */
        public function addExcludeDirNames(array $dirNames): void
        {
            foreach ($dirNames as $dirName)
            {
                $dirName = strtolower(trim((string)$dirName));

                if ($dirName === '')
                {
                    continue;
                }

                $this->excludeDirNames[$dirName] = true;
            }
        }

        /**
         * 返回用户排除目录名列表。
         *
         * @return array
         */
        public function getExcludeDirNames(): array
        {
            return array_keys($this->excludeDirNames);
        }

        /**
         * 追加用户排除文件名。
         *
         * @param array $fileNames
         *
         * @return void
         */
        public function addExcludeFileNames(array $fileNames): void
        {
            foreach ($fileNames as $fileName)
            {
                $fileName = strtolower(trim((string)$fileName));

                if ($fileName === '')
                {
                    continue;
                }

                $this->excludeFileNames[$fileName] = true;
            }
        }

        /**
         * 返回用户排除文件名列表。
         *
         * @return array
         */
        public function getExcludeFileNames(): array
        {
            return array_keys($this->excludeFileNames);
        }

        /**
         * 追加用户排除模式。
         *
         * @param array $patterns
         *
         * @return void
         */
        public function addExcludePatterns(array $patterns): void
        {
            foreach ($patterns as $pattern)
            {
                $pattern = trim((string)$pattern);

                if ($pattern === '')
                {
                    continue;
                }

                $this->excludePatterns[$pattern] = true;
            }
        }

        /**
         * 返回用户排除模式列表。
         *
         * @return array
         */
        public function getExcludePatterns(): array
        {
            return array_keys($this->excludePatterns);
        }

        /**
         * 追加用户排除路径片段。
         *
         * @param array $fragments
         *
         * @return void
         */
        public function addExcludePathFragments(array $fragments): void
        {
            foreach ($fragments as $fragment)
            {
                $fragment = trim((string)$fragment);

                if ($fragment === '')
                {
                    continue;
                }

                $fragment = $this->normalizePath($fragment);

                if ($fragment[0] !== '/')
                {
                    $fragment = '/' . ltrim($fragment, '/');
                }

                $this->excludePathFragments[$fragment] = strtolower($fragment);
            }
        }

        /**
         * 返回用户排除路径片段列表。
         *
         * @return array
         */
        public function getExcludePathFragments(): array
        {
            return array_values($this->excludePathFragments);
        }

        /**
         * 追加用户包含正则。
         *
         * @param array $patterns
         *
         * @return void
         */
        public function addIncludeRegexs(array $patterns): void
        {
            foreach ($patterns as $pattern)
            {
                $pattern = trim((string)$pattern);

                if ($pattern === '')
                {
                    continue;
                }

                $this->includeRegexs[$pattern] = true;
            }
        }

        /**
         * 返回用户包含正则列表。
         *
         * @return array
         */
        public function getIncludeRegexs(): array
        {
            return array_keys($this->includeRegexs);
        }

        /**
         * 追加用户排除正则。
         *
         * @param array $patterns
         *
         * @return void
         */
        public function addExcludeRegexs(array $patterns): void
        {
            foreach ($patterns as $pattern)
            {
                $pattern = trim((string)$pattern);

                if ($pattern === '')
                {
                    continue;
                }

                $this->excludeRegexs[$pattern] = true;
            }
        }

        /**
         * 返回用户排除正则列表。
         *
         * @return array
         */
        public function getExcludeRegexs(): array
        {
            return array_keys($this->excludeRegexs);
        }

        /**
         * 判断扩展名是否属于允许白名单。
         *
         * @param string $extension
         *
         * @return bool
         */
        public function isAllowedExtension(string $extension): bool
        {
            return in_array($extension, $this->allowedExtensions, true);
        }

        /**
         * 判断无扩展文件名是否属于允许白名单。
         *
         * @param string $baseName
         *
         * @return bool
         */
        public function isAllowedSpecialFileName(string $baseName): bool
        {
            return in_array(strtolower($baseName), $this->allowedSpecialFileNames, true);
        }

        /**
         * 判断扩展名是否允许瘦身。
         *
         * @param string $extension
         *
         * @return bool
         */
        public function isCompactibleExtension(string $extension): bool
        {
            return in_array($extension, $this->compactibleExtensions, true);
        }

        /**
         * 判断扩展名是否允许移除前导空白。
         *
         * @param string $extension
         *
         * @return bool
         */
        public function isLeadingWhitespaceSafeExtension(string $extension): bool
        {
            return in_array($extension, $this->leadingWhitespaceSafeExtensions, true);
        }

        /**
         * 规范化扩展名数组。
         *
         * @param array $extensions
         *
         * @return array
         */
        protected function normalizeExtensions(array $extensions): array
        {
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
         * 统一路径分隔符为斜杠。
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