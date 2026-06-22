<?php
declare(strict_types=1);

$rootDir = dirname(__DIR__);
$reportsDir = $rootDir . DIRECTORY_SEPARATOR . 'reports';
$mergedCloverPath = $reportsDir . DIRECTORY_SEPARATOR . 'merged-clover.xml';
$mergedJunitPath = $reportsDir . DIRECTORY_SEPARATOR . 'merged-junit.xml';

$ignoreExactPaths = array_map(
    static fn(string $path): string => normalizePath($path),
    [
        $mergedCloverPath,
        $mergedJunitPath,
        $reportsDir . DIRECTORY_SEPARATOR . 'clover.xml',
        $reportsDir . DIRECTORY_SEPARATOR . 'junit.xml',
        $reportsDir . DIRECTORY_SEPARATOR . 'Student' . DIRECTORY_SEPARATOR . 'clover.xml',
        $reportsDir . DIRECTORY_SEPARATOR . 'Student' . DIRECTORY_SEPARATOR . 'junit.xml',
        $reportsDir . DIRECTORY_SEPARATOR . 'Staff' . DIRECTORY_SEPARATOR . 'clover.xml',
        $reportsDir . DIRECTORY_SEPARATOR . 'Staff' . DIRECTORY_SEPARATOR . 'junit.xml',
        $reportsDir . DIRECTORY_SEPARATOR . 'accounts' . DIRECTORY_SEPARATOR . 'merged-clover.xml',
        $reportsDir . DIRECTORY_SEPARATOR . 'accounts' . DIRECTORY_SEPARATOR . 'merged-junit.xml',
    ]
);

$cloverFiles = collectReportFiles($reportsDir, 'clover.xml', $ignoreExactPaths);
$junitFiles = collectReportFiles($reportsDir, 'junit.xml', $ignoreExactPaths);

mergeCloverReports($cloverFiles, $mergedCloverPath);
mergeJunitReports($junitFiles, $mergedJunitPath);

echo 'Merged ' . count($cloverFiles) . ' Clover files into ' . $mergedCloverPath . PHP_EOL;
echo 'Merged ' . count($junitFiles) . ' JUnit files into ' . $mergedJunitPath . PHP_EOL;

function collectReportFiles(string $reportsDir, string $targetFilename, array $ignoreExactPaths): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($reportsDir, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile() || strcasecmp($fileInfo->getFilename(), $targetFilename) !== 0) {
            continue;
        }

        $path = normalizePath($fileInfo->getPathname());
        if (str_contains($path, normalizePath(DIRECTORY_SEPARATOR . 'coverage' . DIRECTORY_SEPARATOR))) {
            continue;
        }

        if (in_array($path, $ignoreExactPaths, true)) {
            continue;
        }

        $files[] = $path;
    }

    sort($files, SORT_STRING);

    return $files;
}

function mergeCloverReports(array $files, string $outputPath): void
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = true;

    $coverage = $dom->createElement('coverage');
    $coverage->setAttribute('generated', (string) time());
    $project = $dom->createElement('project');
    $project->setAttribute('timestamp', (string) time());
    $coverage->appendChild($project);
    $dom->appendChild($coverage);

    $totals = [
        'files' => 0,
        'loc' => 0,
        'ncloc' => 0,
        'classes' => 0,
        'methods' => 0,
        'coveredmethods' => 0,
        'conditionals' => 0,
        'coveredconditionals' => 0,
        'statements' => 0,
        'coveredstatements' => 0,
        'elements' => 0,
        'coveredelements' => 0,
    ];

    $mergedFiles = [];

    foreach ($files as $filePath) {
        if (isEmptyXmlReport($filePath)) {
            continue;
        }

        $source = new DOMDocument();
        $source->load($filePath);

        foreach ($source->getElementsByTagName('file') as $fileNode) {
            if (!$fileNode instanceof DOMElement) {
                continue;
            }

            $fileName = normalizePath($fileNode->getAttribute('name'));
            if (!isset($mergedFiles[$fileName])) {
                $targetFileNode = $dom->createElement('file');
                $targetFileNode->setAttribute('name', $fileName);
                $project->appendChild($targetFileNode);
                $mergedFiles[$fileName] = [
                    'node' => $targetFileNode,
                    'lines' => [],
                    'classesImported' => false,
                    'metrics' => [
                        'loc' => 0,
                        'ncloc' => 0,
                        'classes' => 0,
                        'methods' => 0,
                        'coveredmethods' => 0,
                        'conditionals' => 0,
                        'coveredconditionals' => 0,
                        'statements' => 0,
                        'coveredstatements' => 0,
                        'elements' => 0,
                        'coveredelements' => 0,
                    ],
                ];
            }

            mergeCloverFileNode($dom, $fileNode, $mergedFiles[$fileName]);
        }
    }

    foreach ($mergedFiles as $fileData) {
        $metricsNode = $dom->createElement('metrics');
        foreach ($fileData['metrics'] as $attribute => $value) {
            $metricsNode->setAttribute($attribute, (string) $value);
            $totals[$attribute] += $value;
        }
        $fileData['node']->appendChild($metricsNode);
        $totals['files']++;
    }

    $metricsNode = $dom->createElement('metrics');
    foreach ($totals as $attribute => $value) {
        $metricsNode->setAttribute($attribute, (string) $value);
    }
    $project->appendChild($metricsNode);

    $dom->save($outputPath);
}

function mergeJunitReports(array $files, string $outputPath): void
{
    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = true;
    $testsuites = $dom->createElement('testsuites');
    $dom->appendChild($testsuites);

    $totals = [
        'tests' => 0,
        'assertions' => 0,
        'errors' => 0,
        'warnings' => 0,
        'failures' => 0,
        'skipped' => 0,
        'time' => 0.0,
    ];

    foreach ($files as $filePath) {
        if (isEmptyXmlReport($filePath)) {
            continue;
        }

        $source = new DOMDocument();
        $source->load($filePath);
        $root = $source->documentElement;

        if ($root === null) {
            continue;
        }

        if ($root->tagName === 'testsuite') {
            appendTestsuiteNode($dom, $testsuites, $root, $totals);
            continue;
        }

        foreach ($root->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->tagName !== 'testsuite') {
                continue;
            }

            appendTestsuiteNode($dom, $testsuites, $child, $totals);
        }
    }

    foreach ($totals as $attribute => $value) {
        $testsuites->setAttribute(
            $attribute,
            $attribute === 'time' ? number_format((float) $value, 6, '.', '') : (string) $value
        );
    }

    $dom->save($outputPath);
}

function appendTestsuiteNode(DOMDocument $targetDom, DOMElement $testsuites, DOMElement $testsuite, array &$totals): void
{
    $testsuites->appendChild($targetDom->importNode($testsuite, true));

    foreach (['tests', 'assertions', 'errors', 'warnings', 'failures', 'skipped'] as $attribute) {
        $totals[$attribute] += (int) $testsuite->getAttribute($attribute);
    }

    $totals['time'] += (float) $testsuite->getAttribute('time');
}

function normalizePath(string $path): string
{
    return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
}

function isEmptyXmlReport(string $filePath): bool
{
    return !is_file($filePath) || filesize($filePath) === 0;
}

function mergeCloverFileNode(DOMDocument $targetDom, DOMElement $sourceFileNode, array &$targetFileData): void
{
    if ($targetFileData['classesImported'] === false) {
        foreach ($sourceFileNode->childNodes as $childNode) {
            if (!$childNode instanceof DOMElement || $childNode->tagName !== 'class') {
                continue;
            }

            $targetFileData['node']->appendChild($targetDom->importNode($childNode, true));
        }
        $targetFileData['classesImported'] = true;
    }

    foreach ($sourceFileNode->childNodes as $childNode) {
        if (!$childNode instanceof DOMElement) {
            continue;
        }

        if ($childNode->tagName === 'line') {
            mergeCloverLineNode($targetDom, $childNode, $targetFileData);
            continue;
        }

        if ($childNode->tagName === 'metrics') {
            foreach ($targetFileData['metrics'] as $attribute => $value) {
                $targetFileData['metrics'][$attribute] = max(
                    $targetFileData['metrics'][$attribute],
                    (int) $childNode->getAttribute($attribute)
                );
            }
        }
    }
}

function mergeCloverLineNode(DOMDocument $targetDom, DOMElement $sourceLineNode, array &$targetFileData): void
{
    $lineKey = implode('|', [
        $sourceLineNode->getAttribute('num'),
        $sourceLineNode->getAttribute('type'),
        $sourceLineNode->getAttribute('name'),
        $sourceLineNode->getAttribute('visibility'),
    ]);

    if (!isset($targetFileData['lines'][$lineKey])) {
        $importedLine = $targetDom->importNode($sourceLineNode, true);
        $targetFileData['node']->appendChild($importedLine);
        $targetFileData['lines'][$lineKey] = $importedLine;
        return;
    }

    /** @var DOMElement $targetLine */
    $targetLine = $targetFileData['lines'][$lineKey];
    $sourceCount = (int) $sourceLineNode->getAttribute('count');
    $targetCount = (int) $targetLine->getAttribute('count');
    if ($sourceCount > $targetCount) {
        $targetLine->setAttribute('count', (string) $sourceCount);
    }

    foreach (['crap', 'complexity'] as $attribute) {
        $sourceValue = $sourceLineNode->getAttribute($attribute);
        if ($sourceValue !== '' && $targetLine->getAttribute($attribute) === '') {
            $targetLine->setAttribute($attribute, $sourceValue);
        }
    }
}
