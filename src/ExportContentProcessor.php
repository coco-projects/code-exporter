<?php

    declare(strict_types = 1);

    namespace Coco\codeExporter;

    /**
     * 导出内容处理器
     *
     * 职责：
     * - 读取文件内容
     * - 执行换行规范化
     * - 执行安全瘦身
     * - 根据不同语言/扩展决定是否允许移除前导空白
     * - 生成处理后的文件元信息
     */
    class ExportContentProcessor
    {
        /**
         * 原样输出模式。
         */
        public const TRANSFORM_MODE_RAW = 'raw';

        /**
         * 标准化输出模式。
         */
        public const TRANSFORM_MODE_NORMALIZED = 'normalized';

        /**
         * 安全瘦身输出模式。
         */
        public const TRANSFORM_MODE_COMPACTED = 'compacted';

        /**
         * 规则集。
         */
        protected ExportRuleSet $ruleSet;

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
         * 调试日志回调。
         *
         * @var callable|null
         */
        protected $debugLogger;

        /**
         * 告警信息。
         */
        protected array $warnings = [
            'unreadableFiles' => [],
        ];

        /**
         * 统计信息。
         */
        protected array $stats = [
            'processedFileCount'      => 0,
            'rawFileCount'            => 0,
            'normalizedOnlyFileCount' => 0,
            'compactedFileCount'      => 0,
            'transformedFileCount'    => 0,
            'originalBytesTotal'      => 0,
            'processedBytesTotal'     => 0,
            'savedBytesTotal'         => 0,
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

        /**
         * 设置是否启用瘦身。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setCompactionEnabled(bool $enabled): void
        {
            $this->compactionEnabled = $enabled;
        }

        /**
         * 设置是否移除前导空白。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setCompactionRemoveLeadingWhitespace(bool $enabled): void
        {
            $this->compactionRemoveLeadingWhitespace = $enabled;
        }

        /**
         * 设置是否合并连续空白行。
         *
         * @param bool $enabled
         *
         * @return void
         */
        public function setCompactionCollapseBlankLines(bool $enabled): void
        {
            $this->compactionCollapseBlankLines = $enabled;
        }

        /**
         * 处理单个文件。
         *
         * @param array $fileMeta
         *
         * @return array|null
         */
        public function process(array $fileMeta): ?array
        {
            $content = @file_get_contents($fileMeta['absolutePath']);

            if ($content === false)
            {
                $this->warnings['unreadableFiles'][] = $fileMeta['absolutePath'];
                $this->debug('file.read_failed', ['file' => $fileMeta['absolutePath']]);

                return null;
            }

            $originalContent   = $content;
            $normalizedContent = $this->normalizeLineBreaks($content);
            $processedContent  = $normalizedContent;
            $transformMode     = ($normalizedContent !== $originalContent) ? static::TRANSFORM_MODE_NORMALIZED : static::TRANSFORM_MODE_RAW;

            if ($this->shouldCompactFile($fileMeta))
            {
                $compactedContent = $this->compactContent($normalizedContent, $fileMeta);

                if ($compactedContent !== $normalizedContent)
                {
                    $processedContent = $compactedContent;
                    $transformMode    = static::TRANSFORM_MODE_COMPACTED;
                }
            }

            $originalBytes  = strlen($originalContent);
            $processedBytes = strlen($processedContent);
            $originalLines  = $this->countLines($originalContent);
            $processedLines = $this->countLines($processedContent);

            $this->stats['processedFileCount']++;
            $this->stats['originalBytesTotal']  += $originalBytes;
            $this->stats['processedBytesTotal'] += $processedBytes;
            $this->stats['savedBytesTotal']     = $this->stats['originalBytesTotal'] - $this->stats['processedBytesTotal'];

            if ($transformMode === static::TRANSFORM_MODE_RAW)
            {
                $this->stats['rawFileCount']++;
            }
            elseif ($transformMode === static::TRANSFORM_MODE_NORMALIZED)
            {
                $this->stats['normalizedOnlyFileCount']++;
                $this->stats['transformedFileCount']++;
            }
            else
            {
                $this->stats['compactedFileCount']++;
                $this->stats['transformedFileCount']++;
            }

            return [
                'absolutePath'     => $fileMeta['absolutePath'],
                'relativePath'     => $fileMeta['relativePath'],
                'projectRoot'      => $fileMeta['projectRoot'],
                'extension'        => $fileMeta['extension'],
                'role'             => $fileMeta['role'],
                'priority'         => $fileMeta['priority'],
                'clusterKey'       => $fileMeta['clusterKey'],
                'processedContent' => $processedContent,
                'originalBytes'    => $originalBytes,
                'processedBytes'   => $processedBytes,
                'originalLines'    => $originalLines,
                'processedLines'   => $processedLines,
                'transformMode'    => $transformMode,
                'isCompacted'      => $transformMode === static::TRANSFORM_MODE_COMPACTED,
                'isTransformed'    => $transformMode !== static::TRANSFORM_MODE_RAW,
            ];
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
         * 判断是否允许瘦身。
         *
         * @param array $fileMeta
         *
         * @return bool
         */
        protected function shouldCompactFile(array $fileMeta): bool
        {
            if (!$this->compactionEnabled)
            {
                return false;
            }

            $baseName = strtolower(basename($fileMeta['absolutePath']));

            if ($fileMeta['extension'] === '' && in_array($baseName, [
                    'dockerfile',
                    'makefile',
                    'procfile',
                ], true))
            {
                return true;
            }

            return $this->ruleSet->isCompactibleExtension($fileMeta['extension']);
        }

        /**
         * 执行瘦身。
         *
         * @param string $content
         * @param array  $fileMeta
         *
         * @return string
         */
        protected function compactContent(string $content, array $fileMeta): string
        {
            $content          = $this->normalizeLineBreaks($content);
            $lines            = explode("\n", $content);
            $baseName         = strtolower(basename($fileMeta['absolutePath']));
            $allowLeadingTrim = $this->isLeadingWhitespaceTrimAllowed($fileMeta['extension'], $baseName);

            if ($this->compactionRemoveLeadingWhitespace && $allowLeadingTrim)
            {
                foreach ($lines as $index => $line)
                {
                    $lines[$index] = ltrim($line, " \t");
                }
            }

            if ($this->compactionCollapseBlankLines)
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
         * 判断是否允许移除前导空白。
         *
         * @param string $extension
         * @param string $baseName
         *
         * @return bool
         */
        protected function isLeadingWhitespaceTrimAllowed(string $extension, string $baseName): bool
        {
            if ($extension === '')
            {
                return false;
            }

            if (in_array($baseName, [
                'dockerfile',
                'makefile',
                'procfile',
            ], true))
            {
                return false;
            }

            return $this->ruleSet->isLeadingWhitespaceSafeExtension($extension);
        }

        /**
         * 统一换行符。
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
         * 统计行数。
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