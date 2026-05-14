# coco-project/code-exporter

将一个项目中的代码、配置和文本文件扫描出来，按规则过滤、按大小分包，并输出为适合直接提供给 AI 阅读的 bundle 文本文件。

适用于：

- 代码审查
- 项目结构理解
- 给 AI 提供上下文
- 排除依赖、构建产物、二进制和敏感文件后导出源码

---

## 功能概览

- 支持扫描单个目录或多个目录/文件
- 支持按白名单扩展名导出
- 支持强制包含 `includeRegexs`
- 支持多种排除规则：
    - 排除目录路径
    - 排除文件路径
    - 排除目录名
    - 排除文件名
    - 排除扩展名
    - 排除后缀
    - 排除通配符
    - 排除路径片段
    - 排除正则
- 支持跳过：
    - 敏感文件
    - 二进制文件
    - 超大文件
- 支持只保留主要语言翻译文件
- 支持安全瘦身：
    - 统一换行
    - 移除部分文件类型的前导空白
    - 合并连续空白行
- 支持按 bundle 最大字节数自动分包
- 输出：
    - bundle 文本文件
    - `manifest.json`
    - `00_project_overview.txt`
    - `accepted_files.txt`
    - `excluded_files.txt`
    - 可选调试日志

---

## 安装

```bash
composer require coco-project/code-exporter
```

---

## 最小使用示例

```php
<?php

declare(strict_types=1);

use Coco\codeExporter\AiCodeExporter;

require __DIR__ . '/vendor/autoload.php';

$result = AiCodeExporter::make()
    ->forAiReview()
    ->from('/path/to/project')
    ->to(__DIR__ . '/code_output')
    ->export();

print_r($result);
```

---

## 常见使用示例

### 1）按 AI 审查默认策略导出

```php
<?php

declare(strict_types=1);

use Coco\codeExporter\AiCodeExporter;

require __DIR__ . '/vendor/autoload.php';

$result = AiCodeExporter::make()
    ->forAiReview()
    ->from('/var/www/my-project')
    ->to(__DIR__ . '/code_my_project')
    ->export();

print_r($result);
```

### 2）指定 include / exclude 规则

```php
<?php

declare(strict_types=1);

use Coco\codeExporter\AiCodeExporter;

require __DIR__ . '/vendor/autoload.php';

$result = AiCodeExporter::make()
    ->forAiReview()
    ->from('/var/www/my-project')
    ->to(__DIR__ . '/code_my_project')
    ->includeRegexs([
        '#^/var/www/my-project/plugins/demo/#',
    ])
    ->excludePathFragments([
        '/runtime/',
        '/cache/',
        '/uploads/',
        '/public/plugins/',
    ])
    ->excludeRegexs([
        '#/tests/#',
    ])
    ->excludeFileNames([
        'phpunit.xml',
    ])
    ->export();

print_r($result);
```

### 3）开启调试日志

```php
<?php

declare(strict_types=1);

use Coco\codeExporter\AiCodeExporter;

require __DIR__ . '/vendor/autoload.php';

$outputDir = __DIR__ . '/code_debug';

$result = AiCodeExporter::make()
    ->forAiReview()
    ->enableDebug()
    ->debugLogFile($outputDir . '/debug.txt')
    ->debugAcceptedScanFiles(true, 30)
    ->from('/var/www/my-project')
    ->to($outputDir)
    ->export();

print_r($result);
```

### 4）多个输入路径

```php
<?php

declare(strict_types=1);

use Coco\codeExporter\AiCodeExporter;

require __DIR__ . '/vendor/autoload.php';

$result = AiCodeExporter::make()
    ->forAiReview()
    ->from([
        '/var/www/project/src',
        '/var/www/project/config',
        '/var/www/project/composer.json',
    ])
    ->to(__DIR__ . '/code_partial')
    ->export();

print_r($result);
```

### 5）自定义 bundle 大小和源文件大小限制

```php
<?php

declare(strict_types=1);

use Coco\codeExporter\AiCodeExporter;

require __DIR__ . '/vendor/autoload.php';

$result = AiCodeExporter::make()
    ->forAiReview()
    ->from('/var/www/my-project')
    ->to(__DIR__ . '/code_my_project')
    ->maxBundleBytes(1024 * 512)
    ->maxSourceFileBytes(1024 * 1024 * 2)
    ->export();

print_r($result);
```

---

## 导出结果

执行 `export()` 后，输出目录中通常会得到：

- `00_project_overview.txt`
- `manifest.json`
- `accepted_files.txt`
- `excluded_files.txt`
- `__bundle_1.txt`
- `__bundle_2.txt`
- ...
- 调试日志文件（如果开启）

---

## bundle 文件格式

每个 bundle 文件由头部和多个文件块组成。

示例：

```txt
AI CODE BUNDLE
generated_at: 2026-05-14 17:24:03
bundle_index: 1
bundle_max_bytes: 524288
bundle_content_bytes: 135677
source_file_count: 14
transform_summary: compacted=12, normalized_only=2, raw=0

=========== FILE START ===========
path: /absolute/path/to/file.php
role: business_source
transform_mode: compacted
transformed: yes
original_lines: 120
processed_lines: 100
original_bytes: 5000
processed_bytes: 4200
----------- CONTENT -----------
<?php
// file content
=========== FILE END ===========
```

---

## 输出结果返回值

`export()` 返回数组，结构大致如下：

```php
[
    'outputDir'             => '/absolute/output/path',
    'overviewFile'          => '/absolute/output/path/00_project_overview.txt',
    'manifestFile'          => '/absolute/output/path/manifest.json',
    'acceptedFilesListFile' => '/absolute/output/path/accepted_files.txt',
    'excludedFilesListFile' => '/absolute/output/path/excluded_files.txt',
    'debugLogFile'          => '/absolute/path/to/debug.txt',
    'groupCount'            => 3,
    'fileCount'             => 120,
    'scanStats'             => [...],
    'warnings'              => [...],
    'riskSummary'           => [...],
    'groups'                => [...],
]
```

---

## 使用流程总览

整个处理流程分为 5 步：

1. 配置导出器
2. 扫描候选文件
3. 执行文件选择判定
4. 处理文件内容
5. 分包并写出结果

---

## 内部处理流程

## 1. 扫描阶段 `ProjectFileScanner`

扫描器负责：

- 遍历输入路径
- 识别缺失输入路径
- 扫描目录树
- 统计高风险目录
- 自动识别并排除某些“明显属于依赖/构建产物”的目录
- 输出候选文件元信息

### 扫描阶段会做什么

#### 会直接排除的内容

扫描阶段会直接排除以下内容：

1. 用户显式指定的绝对排除目录 `excludeDirs`
2. 用户显式指定的绝对排除文件 `excludeFiles`
3. 默认强排除目录名，例如：
    - `node_modules`
    - `.git`
    - `.svn`
    - `.idea`
    - `.vscode`
    - `__pycache__`
    - `venv`
    - `.venv`
    - `.next`
    - `.nuxt`
    - `.terraform`
    - 等
4. 默认明显无意义文件：
    - 默认排除文件名
    - 默认排除扩展名
    - 默认排除后缀
    - 默认排除通配符模式

#### 会识别但不一定直接排除的内容

- 高风险目录名：
    - `vendor`
    - `target`
    - `build`
    - `dist`

这些目录会记录到 `riskSummary` 中。

#### 会自动按目录签名排除的目录

扫描器会通过目录特征自动识别并排除：

- Composer `vendor`
- Python 虚拟环境目录
- Rust `target`
- Java Maven `target`
- Java Gradle `build`

这些信息会记录到：

- `riskSummary.autoExcludedByDirectorySignature`

### 重要说明

扫描阶段**不会**应用以下规则：

- `excludePathFragments`
- `excludeRegexs`
- 普通 `excludePatterns`
- 普通 `excludeFileNames`
- 普通 `excludeExtensions`

这些规则统一在后续 `FileSelectionDecider` 中执行。这样做的目的是：

- 避免文件在扫描阶段就消失
- 让 `includeRegexs` 仍然有机会把文件“捞回来”

---

## 2. 选择判定阶段 `FileSelectionDecider`

这是最终决定文件是否进入导出的核心阶段。

判定顺序非常重要。

## 文件选择顺序

对每个候选文件，按以下顺序处理：

### 第 1 步：强规则绝对排除

先执行这些无法被 `includeRegexs` 覆盖的规则：

1. 敏感文件排除
2. 大文件排除
3. 二进制检测排除

#### 1）敏感文件排除

当 `excludeSensitiveFiles=true` 时，会排除敏感文件，例如：

- `.env`
- `.env.*`
- `id_rsa`
- `id_ed25519`
- `private.key`
- `*.pem`
- `*.key`
- `*.crt`
- `*.cer`
- `*.p12`
- `*.pfx`
- `*.csr`
- `*.pub`
- `.npmrc`
- `.pypirc`

但以下例外允许通过白名单逻辑继续处理：

- `.env.example`
- `.env.dist`

#### 2）大文件排除

当 `skipLargeFiles=true` 且文件大小超过 `maxSourceFileBytes` 时，直接排除。

#### 3）二进制排除

当：

- `textFilesOnly=true`
- `detectBinaryFiles=true`

同时满足时，会采样文件内容判断是否可能为二进制文件。命中则排除。

---

### 第 2 步：执行 `includeRegexs`

- 直接对**绝对路径**做 `preg_match`
- **不做大小写转换**
- 命中后，文件会被标记为 `forceIncluded=true`

作用：

- 可以覆盖后面的普通排除规则
- 不能覆盖前面的强规则绝对排除

也就是说：

- 可以覆盖：扩展名排除、文件名排除、路径片段排除、排除正则等
- 不能覆盖：敏感文件、大文件、二进制排除

---

### 第 3 步：allowedExtensions 白名单检查

如果：

- 没有命中 `includeRegexs`
- 且 `scanAllFiles=false`

那么文件必须满足扩展名白名单或特殊文件名白名单，否则排除。

#### 默认允许扩展名示例

- `.php`
- `.py`
- `.go`
- `.java`
- `.js`
- `.ts`
- `.vue`
- `.css`
- `.json`
- `.md`
- `.txt`
- `.yml`
- `.yaml`
- `.xml`
- `.html`
- `.twig`
- `.ini`
- `.toml`
- `.sh`
- `.bat`
- 等

#### 默认允许的特殊无扩展文件名

- `dockerfile`
- `makefile`
- `procfile`

#### 特殊处理

- `.env` 永远不作为允许文件
- `.htaccess` 永远不作为允许文件
- `.env.example` / `.env.dist` 可允许
- `*.mjml.twig` 可允许

---

### 第 4 步：翻译文件筛选

如果启用了：

```php
->keepPrimaryTranslations([...])
```

或者调用了：

```php
->forAiReview()
```

那么当文件路径看起来是翻译文件时，只保留主语言文件。

翻译目录识别关键字：

- `/translations/`
- `/translation/`
- `/lang/`
- `/locale/`
- `/locales/`

主语言匹配示例：

- `/en/`
- `/zh/`
- 文件名中的 `.en.`
- 文件名中的 `_zh-cn.`
- 等

如果文件不是主语言翻译文件：

- 未命中 `includeRegexs`：排除
- 命中 `includeRegexs`：保留

---

### 第 5 步：执行所有普通排除规则

若前面未被排除，则按以下顺序匹配普通排除规则：

1. `excludeFiles`
2. `excludeDirs`
3. `excludeDirNames`
4. `excludeFileNames`
5. `excludePathFragments`
6. `excludePatterns`
7. `excludeRegexs`
8. `excludeSuffixes`
9. `excludeExtensions`

如果命中：

- 未命中 `includeRegexs`：排除
- 已命中 `includeRegexs`：忽略排除，最终保留

---

## 规则优先级总结

### 绝对最高优先级：强规则排除

这些规则命中后，文件一定被排除：

- 敏感文件
- 大文件
- 二进制文件

### 次高优先级：`includeRegexs`

可以覆盖后面的普通排除规则，但不能覆盖强规则排除。

### 最后执行：普通排除规则

包括：

- `excludeFiles`
- `excludeDirs`
- `excludeDirNames`
- `excludeFileNames`
- `excludePathFragments`
- `excludePatterns`
- `excludeRegexs`
- `excludeSuffixes`
- `excludeExtensions`

---

## 3. 内容处理阶段 `ExportContentProcessor`

每个被接受的文件会读取内容并做处理。

处理顺序：

1. 读取文件内容
2. 统一换行符为 `\n`
3. 判断是否允许瘦身
4. 执行瘦身
5. 统计处理前后信息

### transform_mode 说明

每个文件最终会有一个 `transform_mode`：

- `raw`
    - 完全未变化
- `normalized`
    - 只做了换行统一
- `compacted`
    - 做了瘦身

### 瘦身内容

#### 1）统一换行

所有换行统一为 `\n`

#### 2）移除前导空白

只有在以下条件同时满足时才会执行：

- `enableCompaction(true)`
- `removeLeadingWhitespace(true)`
- 文件扩展名属于“允许移除前导空白”的类型

允许移除前导空白的类型主要是：

- `.php`
- `.go`
- `.java`
- `.js`
- `.ts`
- `.css`
- `.html`
- `.twig`
- 等

不会移除前导空白的典型文件：

- `.py`
- `.yml`
- `.yaml`
- `.json`
- `dockerfile`
- `makefile`
- `procfile`

原因是这些格式对缩进或前导空白更敏感。

#### 3）合并连续空白行

当 `collapseBlankLines(true)` 时，会把多个连续空白行合并为 1 行。

### 哪些文件允许瘦身

默认允许瘦身的扩展名包括：

- `.php`
- `.py`
- `.go`
- `.java`
- `.js`
- `.ts`
- `.vue`
- `.css`
- `.json`
- `.xml`
- `.yml`
- `.yaml`
- `.ini`
- `.toml`
- `.sh`
- 等

特殊无扩展文件中：

- `dockerfile`
- `makefile`
- `procfile`

也允许瘦身，但不会移除前导空白。

---

## 4. 分包阶段 `BundleWriter`

处理后的文件会被分组并写成多个 bundle 文件。

### 分包逻辑

#### 情况 1：所有文件能放进一个 bundle

如果全量文件总大小不超过 `maxBundleBytes`：

- 不按 cluster 拆分
- 对所有文件做一次全局排序
- 直接写成 1 个 bundle

#### 情况 2：一个 bundle 放不下

则进入 cluster 分包模式：

- 先按 `clusterKey` 聚合
- 尽量让同类型、同目录的文件放在一起
- 再按 `maxBundleBytes` 切分成多个 bundle

#### 情况 3：单个文件块本身就超过 bundle 限制

如果某个单文件块单独都超过 `maxBundleBytes`：

- 仍会单独写出一个 bundle
- 并在 `warnings.oversizedBlocks` 中记录

---

## 文件排序逻辑

为了让 AI 更容易理解项目，bundle 中的文件会尽量按“阅读友好”的顺序输出。

### 单 bundle 模式优先顺序

大致优先级如下：

1. 根目录清单文件
    - `composer.json`
    - `package.json`
2. 根目录说明文档
    - `README.md`
3. 测试配置
    - `phpunit.xml`
4. 运行时依赖文件
    - `requirements.txt`
5. 入口文件
    - `index.php`
    - `bootstrap.php`
    - `main.py`
    - `dockerfile`
    - `makefile`
6. 配置目录
    - `config/`
7. 主源码目录
    - `src/`
    - `py/src/`
8. 示例目录
    - `examples/`
9. 文档目录
    - `docs/`
    - `usage/`
10. 其他文本

---

## 风险摘要 `riskSummary`

导出结果中会包含风险摘要，便于识别可能的依赖目录或构建产物。

主要包含：

- `highRiskDirectoryHits`
    - 命中的高风险目录
- `autoExcludedByDirectorySignature`
    - 根据目录签名自动排除的目录
- `selectionSummary`
    - 接受/排除数量、force include 情况
- `selectionDetails`
    - 接受文件列表、排除文件列表、明细
- `excludedByReason`
    - 各类排除原因统计
- `includeMatchSummary`
    - include 正则命中次数
- `excludeMatchSummary`
    - exclude 路径片段 / exclude 正则命中次数

---

## API 说明

## 创建实例

### `AiCodeExporter::make(): static`

创建导出器实例。

```php
$exporter = AiCodeExporter::make();
```

---

## 预设策略

### `forAiReview(): static`

应用面向 AI 审查的默认策略：

- `scanAllFiles(false)`
- `textFilesOnly(true)`
- `detectBinaryFiles(true)`
- `skipLargeFiles(true)`
- `excludeSensitiveFiles(true)`
- `enableCompaction(true)`
- `removeLeadingWhitespace(true)`
- `collapseBlankLines(true)`
- 启用“只保留主要翻译文件”
- 默认主要翻译语言：
    - `en`
    - `en_us`
    - `zh`
    - `zh-cn`
    - `zh_cn`
    - `zh-hans`
    - `zh_hans`
    - `zh-tw`
    - `zh_tw`

```php
$exporter->forAiReview();
```

---

## 输入输出

### `from(string|array $paths): static`

设置输入路径，支持：

- 单个路径
- 多个路径数组

参数：

- `$paths`：目录或文件路径

```php
->from('/var/www/project')
->from(['/var/www/project/src', '/var/www/project/config'])
```

### `addPath(string $path): static`

追加一个输入路径。

参数：

- `$path`：目录或文件路径

```php
->addPath('/var/www/project/src')
```

### `to(string $outputDir): static`

设置输出目录。

参数：

- `$outputDir`：导出输出目录

不能为空。

```php
->to(__DIR__ . '/code_output')
```

---

## bundle 相关

### `maxBundleBytes(int $bytes): static`

设置单个 bundle 最大字节数。

参数：

- `$bytes`：必须大于 0

默认值：

- `524288`（512 KB）

```php
->maxBundleBytes(1024 * 512)
```

### `bundleFilePrefix(string $prefix): static`

设置 bundle 文件名前缀。

参数：

- `$prefix`：不能为空

默认值：

- `__bundle_`

```php
->bundleFilePrefix('code_')
```

### `bundleFileExtension(string $extension): static`

设置 bundle 文件扩展名。

参数：

- `$extension`：不能为空，可以写 `txt` 或 `.txt`

默认值：

- `.txt`

会自动补全前导点并转为小写。

```php
->bundleFileExtension('.txt')
->bundleFileExtension('txt')
```

---

## 源文件限制

### `maxSourceFileBytes(int $bytes): static`

设置单个源文件最大允许字节数。

参数：

- `$bytes`：必须大于 0

默认值：

- `2097152`（2 MB）

```php
->maxSourceFileBytes(1024 * 1024 * 2)
```

### `binarySampleBytes(int $bytes): static`

设置二进制检测采样字节数。

参数：

- `$bytes`：必须大于 0

默认值：

- `8192`

```php
->binarySampleBytes(8192)
```

---

## 扫描/选择开关

### `scanAllFiles(bool $enabled = true): static`

是否扫描并允许所有扩展名文件进入后续流程。

默认值：

- `false`

说明：

- `true` 时，`allowedExtensions` 白名单失效
- 但仍然会受其他排除规则影响

```php
->scanAllFiles(true)
```

### `textFilesOnly(bool $enabled = true): static`

是否只保留文本文件。

默认值：

- `true`

```php
->textFilesOnly(true)
```

### `detectBinaryFiles(bool $enabled = true): static`

是否启用二进制检测。

默认值：

- `true`

通常与 `textFilesOnly(true)` 配合。

```php
->detectBinaryFiles(true)
```

### `skipLargeFiles(bool $enabled = true): static`

是否跳过超大文件。

默认值：

- `true`

```php
->skipLargeFiles(true)
```

### `excludeSensitiveFiles(bool $enabled = true): static`

是否排除敏感文件。

默认值：

- `true`

```php
->excludeSensitiveFiles(true)
```

---

## 包含规则

### `includeExtensions(array $extensions): static`

设置允许扩展名白名单。

参数：

- `$extensions`：扩展名数组，可写 `php` 或 `.php`

说明：

- 会覆盖默认允许扩展名白名单
- 调用后会自动设置 `scanAllFiles=false`

```php
->includeExtensions(['php', 'md', '.json'])
```

### `includeRegexs(array $patterns): static`

追加包含正则。

参数：

- `$patterns`：正则数组

说明：

- 直接匹配**绝对路径**
- 不做大小写转换
- 命中后会强制包含
- 可覆盖普通排除规则
- 不可覆盖强规则绝对排除

```php
->includeRegexs([
    '#^/var/www/project/plugins/demo/#',
])
```

---

## 排除规则

### `excludeExtensions(array $extensions): static`

追加排除扩展名。

参数：

- `$extensions`：扩展名数组，可写 `log` 或 `.log`

```php
->excludeExtensions(['log', '.sql'])
```

### `excludeSuffixes(array $suffixes): static`

追加排除后缀。

参数：

- `$suffixes`：后缀数组

示例：

```php
->excludeSuffixes([
    '.generated.php',
    '.snapshot',
])
```

### `excludeDirs(array $dirs): static`

追加排除目录路径。

参数：

- `$dirs`：目录绝对路径或相对路径数组

说明：

- 只对真实存在且可解析为目录的路径生效
- 无效目录会记录到 warnings 中

```php
->excludeDirs([
    '/var/www/project/runtime',
    '/var/www/project/storage',
])
```

### `excludeDirNames(array $dirNames): static`

追加排除目录名。

参数：

- `$dirNames`：目录名数组

示例：

```php
->excludeDirNames([
    'runtime',
    'cache',
    'logs',
])
```

### `excludeFiles(array $files): static`

追加排除文件路径。

参数：

- `$files`：文件路径数组

说明：

- 只对真实存在且可解析为文件的路径生效
- 无效文件会记录到 warnings 中

```php
->excludeFiles([
    '/var/www/project/config/local.php',
])
```

### `excludeFileNames(array $fileNames): static`

追加排除文件名。

参数：

- `$fileNames`：文件名数组

示例：

```php
->excludeFileNames([
    'phpunit.xml',
    'secrets.txt',
])
```

### `excludePatterns(array $patterns): static`

追加排除通配符模式。

参数：

- `$patterns`：通配符数组

说明：

- 使用 `fnmatch`
- 同时匹配 basename 和 path

示例：

```php
->excludePatterns([
    '*.log',
    '*.cache',
    '*.bak',
])
```

### `excludePathFragments(array $fragments): static`

追加排除路径片段。

参数：

- `$fragments`：路径片段数组

说明：

- 内部统一为 `/` 分隔符
- 会转小写后比较
- 只要路径中包含该片段就会命中
- 该规则在 `FileSelectionDecider` 中执行，不在扫描阶段执行

示例：

```php
->excludePathFragments([
    '/runtime/',
    '/cache/',
    '/public/uploads/',
])
```

### `excludeRegexs(array $patterns): static`

追加排除正则。

参数：

- `$patterns`：正则数组

说明：

- 直接匹配**绝对路径**
- 不做大小写转换
- 非法正则会记录到 warnings 中

示例：

```php
->excludeRegexs([
    '#/tests/#',
    '#/storage/logs/#',
])
```

---

## 翻译文件相关

### `keepPrimaryTranslations(array $locales): static`

设置仅保留主要翻译语言。

参数：

- `$locales`：语言列表

说明：

- 会启用“只保留主要翻译文件”
- 支持自动兼容 `-` 和 `_` 形式

示例：

```php
->keepPrimaryTranslations([
    'en',
    'zh-cn',
    'zh-tw',
])
```

---

## 内容瘦身相关

### `enableCompaction(bool $enabled = true): static`

是否启用瘦身。

默认值：

- `true`

```php
->enableCompaction(true)
```

### `removeLeadingWhitespace(bool $enabled = true): static`

是否允许移除每行前导空白。

默认值：

- `true`

注意：

- 只有“允许移除前导空白”的文件类型才会真正执行

```php
->removeLeadingWhitespace(true)
```

### `collapseBlankLines(bool $enabled = true): static`

是否合并连续空白行。

默认值：

- `true`

```php
->collapseBlankLines(true)
```

---

## 调试相关

### `enableDebug(bool $enabled = true): static`

开启调试日志。

默认值：

- `false`

```php
->enableDebug(true)
```

### `debugLogFile(string $filePath): static`

设置调试日志输出文件。

参数：

- `$filePath`：日志文件路径，不能为空

如果未设置但开启了调试，默认日志文件路径为：

```txt
{项目目录}/runtime/debug/ai_code_exporter.log
```

```php
->debugLogFile(__DIR__ . '/code_output/debug.txt')
```

### `debugAcceptedScanFiles(bool $enabled = true, int $limit = 100): static`

是否记录扫描阶段被接受的候选文件日志。

参数：

- `$enabled`：是否开启
- `$limit`：最多记录多少条，必须大于 0

```php
->debugAcceptedScanFiles(true, 50)
```

---

## 执行导出

### `export(): array`

执行完整导出流程。

在调用前必须先设置：

- `from(...)`

否则会抛出异常。

示例：

```php
$result = AiCodeExporter::make()
    ->forAiReview()
    ->from('/var/www/project')
    ->to(__DIR__ . '/code_output')
    ->export();
```

---

## 默认规则说明

## 默认允许导出的扩展名

主要包括：

- 后端源码：
    - `.php`
    - `.py`
    - `.go`
    - `.java`
    - `.kt`
    - `.scala`
    - `.c`
    - `.cpp`
    - `.rs`
    - `.cs`
    - `.rb`
- 前端源码：
    - `.js`
    - `.ts`
    - `.jsx`
    - `.tsx`
    - `.vue`
    - `.css`
    - `.less`
    - `.scss`
    - `.sass`
- 配置与文本：
    - `.json`
    - `.json5`
    - `.md`
    - `.txt`
    - `.yml`
    - `.yaml`
    - `.xml`
    - `.html`
    - `.htm`
    - `.twig`
    - `.ini`
    - `.rst`
    - `.toml`
    - `.cfg`
    - `.conf`
    - `.properties`
    - `.sh`
    - `.bash`
    - `.zsh`
    - `.ps1`
    - `.bat`
    - `.cmd`

## 默认允许的无扩展文件名

- `dockerfile`
- `makefile`
- `procfile`

## 默认强排除目录名

主要包括：

- `node_modules`
- `.git`
- `.svn`
- `.hg`
- `__pycache__`
- `.idea`
- `.vscode`
- `.github`
- `.pytest_cache`
- `.mypy_cache`
- `.ruff_cache`
- `.tox`
- `.nox`
- `.pnpm-store`
- `.yarn`
- `.next`
- `.nuxt`
- `.svelte-kit`
- `.turbo`
- `.gradle`
- `venv`
- `.venv`
- `.direnv`
- `site-packages`
- `.terraform`
- `pods`
- `carthage`
- `.build`

## 默认高风险目录名

- `vendor`
- `target`
- `build`
- `dist`

## 默认敏感文件模式

- `.env`
- `.env.*`
- `id_rsa`
- `id_ed25519`
- `private.key`
- `*.pem`
- `*.key`
- `*.crt`
- `*.cer`
- `*.p12`
- `*.pfx`
- `*.csr`
- `*.pub`
- `.npmrc`
- `.pypirc`

---

## 异常说明

可能抛出的主要异常：

### `InvalidArgumentException`

常见场景：

- 未设置 `from()` 就调用 `export()`
- `to('')`
- `maxBundleBytes(<=0)`
- `maxSourceFileBytes(<=0)`
- `binarySampleBytes(<=0)`
- `bundleFilePrefix('')`
- `bundleFileExtension('')`
- `debugLogFile('')`
- `debugAcceptedScanFiles(true, 0)`

### `RuntimeException`

常见场景：

- 输出目录创建失败
- 调试日志目录创建失败
- 调试日志文件初始化失败
- bundle 文件写入失败
- `manifest.json` 写入失败
- `accepted_files.txt` / `excluded_files.txt` 写入失败
- overview 文件写入失败

---

## 推荐实践

### 推荐用于 AI 审查

```php
AiCodeExporter::make()
    ->forAiReview()
    ->from('/path/to/project')
    ->to('/path/to/output')
    ->export();
```

### 推荐排除测试、缓存、运行目录

```php
AiCodeExporter::make()
    ->forAiReview()
    ->from('/path/to/project')
    ->to('/path/to/output')
    ->excludePathFragments([
        '/tests/',
        '/runtime/',
        '/cache/',
        '/storage/logs/',
    ])
    ->excludeFileNames([
        'phpunit.xml',
    ])
    ->export();
```

### 推荐对插件目录做“包含优先”

```php
AiCodeExporter::make()
    ->forAiReview()
    ->from('/path/to/project')
    ->to('/path/to/output')
    ->includeRegexs([
        '#^/path/to/project/plugins/my-plugin/#',
    ])
    ->excludePathFragments([
        '/plugins/',
    ])
    ->export();
```

上面这种写法表示：

- 默认排除整个 `/plugins/`
- 但强制保留 `/plugins/my-plugin/`

注意：

- 如果该插件中有敏感文件、二进制文件或超大文件，仍然不会被保留

---

## 一句话理解规则顺序

可以把它记成：

```txt
先挡掉绝对不能给 AI 的文件
再标记必须保留的文件
再检查是否属于允许导出的类型
再过滤翻译文件
最后执行所有普通排除规则
```

更精确一点：

```txt
强规则排除
-> includeRegexs
-> allowedExtensions
-> primaryTranslations
-> excludeFiles
-> excludeDirs
-> excludeDirNames
-> excludeFileNames
-> excludePathFragments
-> excludePatterns
-> excludeRegexs
-> excludeSuffixes
-> excludeExtensions
-> 内容处理
-> 分包输出
```

---

## 完整示例

```php
<?php

declare(strict_types=1);

use Coco\codeExporter\AiCodeExporter;

require __DIR__ . '/vendor/autoload.php';

$name = 'my_project';
$dir  = '/var/www/my_project';

$resultDir = __DIR__ . '/code_' . $name;

$result = AiCodeExporter::make()
    ->forAiReview()
    ->from($dir)
    ->to($resultDir)
    ->enableDebug()
    ->debugLogFile($resultDir . '/debug.txt')
    ->debugAcceptedScanFiles(true, 30)
    ->maxBundleBytes(1024 * 512)
    ->maxSourceFileBytes(1024 * 1024 * 2)
    ->binarySampleBytes(8192)
    ->bundleFilePrefix('code_')
    ->bundleFileExtension('.txt')
    ->includeRegexs([
        '#^/var/www/my_project/public/plugins/demo/#',
    ])
    ->excludePathFragments([
        '/public/plugins.backup/',
        '/runtime/',
        '/i18n/',
        '/test-files/',
        '/public/plugins/',
    ])
    ->excludeRegexs([
        '#/storage/logs/#',
        '#/runtime/#',
    ])
    ->excludeDirNames([
        'cache',
    ])
    ->excludeFileNames([
        'phpunit.xml',
    ])
    ->excludeExtensions([
        '.log',
    ])
    ->export();

print_r($result);
```

---

## License

MIT