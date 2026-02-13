<?php

/**
 * Used to rename HTML files to MD files.
 * Adds a JSON file for Docusaurus index.
 * Organizes files into subdirectories based on namespace-like segments.
 */

function getDirContents(string $dir): array
{
    $results = [];
    $files = scandir($dir);

    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }

        $path = realpath($dir . DIRECTORY_SEPARATOR . $file);
        if ($path === false) {
            continue;
        }

        if (is_dir($path)) {
            $results = array_merge($results, getDirContents($path));
            continue;
        }

        if (!preg_match('/\.html$/', $path)) {
            continue;
        }

        $results[] = $path;
    }

    return $results;
}

function get_target_dir(): string
{
    $target = getcwd();
    $options = getopt('d::', ['dir::']);
    $option = $options['d'] ?? $options['dir'] ?? null;

    // Check if a directory argument is provided directly
    global $argv;
    if (isset($argv[1]) && is_dir($argv[1])) {
        $option = $argv[1];
    }

    echo 'Target directory: ' . $target . PHP_EOL;
    echo 'Option provided: ' . $option . PHP_EOL;

    if (empty($option)) {
        return $target;
    }

    if ($option[0] !== '/') {
        // relative path
        $target .= '/' . $option;
        echo sprintf('Relative path provided. Using %s as target directory.', $target) . PHP_EOL;
    } else {
        // absolute path
        $target = $option;
    }

    if (!is_readable($target) || !is_dir($target)) {
        echo sprintf('The directory provided (%s) is not a valid target directory.', $target) . PHP_EOL;
        echo 'This script requires a target working directory that can be provided using --dir="/path/to/docs"' . PHP_EOL;
        exit(1);
    }

    return $target;
}

function normalizeNamespaceSegment(string $segment): string
{
    $segment = preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $segment);
    return strtolower($segment ?? '');
}

/**
 * Organize App-Namespace-ClassName.html as namespace/classname.md
 * Example: App-Api-Resource-FaunaSurvey-Processor-MyClass.html
 *      => api/resource/fauna-survey/processor/MyClass.html
 */
function organizeFile(string $filePath, string $baseDir): string
{
    $fileName = basename($filePath);

    if (!preg_match('/^App-(.+)\.html$/', $fileName, $matches)) {
        return $filePath;
    }

    $parts = explode('-', $matches[1]);
    if (count($parts) <= 1) {
        return $filePath;
    }

    $className = array_pop($parts);
    $dirs = array_map('normalizeNamespaceSegment', $parts);
    $targetDir = rtrim($baseDir, '/') . '/' . implode('/', $dirs);

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $newPath = $targetDir . '/' . $className . '.html';
    rename($filePath, $newPath);

    return $newPath;
}

function generateJsonFile(string $dir, string $label, int $position, string $description): void
{
    $jsonContent = [
        'label' => $label,
        'position' => $position,
        'link' => [
            'type' => 'generated-index',
            'description' => $description,
        ],
    ];

    $jsonPath = $dir . '/_category_.json';

    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    file_put_contents($jsonPath, json_encode($jsonContent, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo "JSON file generated at: $jsonPath" . PHP_EOL;
}

$target = get_target_dir();
$files = getDirContents($target);

$position = 2;
$organizedDirectories = [];

foreach ($files as $file) {
    echo sprintf('Processing %s...', $file);
    $content = file_get_contents($file);

    if (empty(trim($content))) {
        echo 'Empty file. Deleting...';
        unlink($file);
        echo 'DONE' . PHP_EOL;
        continue;
    }

    $file = organizeFile($file, $target);

    $relativeDir = trim(str_replace(rtrim($target, '/'), '', dirname($file)), '/');
    if ($relativeDir !== '') {
        $organizedDirectories[$relativeDir] = true;
    }

    $content = str_replace('.html)', '.md)', $content);
    $content = preg_replace('/\.html(\#[\w\_]+)\)/', '.md$1)', $content);

    $mdFilePath = preg_replace('/\.html$/', '.md', $file);

    file_put_contents($file, $content);
    rename($file, $mdFilePath);
    echo 'DONE' . PHP_EOL;
}

foreach (array_keys($organizedDirectories) as $directory) {
    $path = $target . '/' . $directory;
    if (is_dir($path)) {
        $label = ucfirst(basename($directory)) . ' Documentation';
        $description = 'Browse documentation for ' . str_replace('/', ' / ', $directory) . '.';
        generateJsonFile($path, $label, $position++, $description);
    }
}
