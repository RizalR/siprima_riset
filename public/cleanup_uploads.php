<?php
declare(strict_types=1);

/**
 * Temporary browser-triggered cleanup for June 2026 upload folders.
 * Delete this file after use.
 */

const CLEANUP_TOKEN = 'cleanup-june-2026-7f0c93b42d6e4a18';

$token = $_GET['token'] ?? '';
if (!hash_equals(CLEANUP_TOKEN, $token)) {
    http_response_code(403);
    echo "Forbidden\n";
    exit;
}

set_time_limit(0);

$base = dirname(__DIR__, 2);
$web = $base . '/public_html';
$logDir = $base . '/backups/siprima/logs';
$logFile = $logDir . '/cleanup_uploads_june_2026_web.log';

$sources = [
    $web . '/public/user/uploads',
    $web . '/public/user_ahlak/uploads',
    $web . '/public/user_rs/uploads',
    $web . '/public/user_kua/uploads',
];

$operatorDocumentSources = [
    $web . '/public/uploads/email_delivery',
    $web . '/public/uploads/hasil_permohonan',
];

$months = [
    '202606',
];

if (!is_dir($logDir)) {
    mkdir($logDir, 0700, true);
}

function cleanup_log(string $message): void
{
    global $logFile;
    file_put_contents($logFile, $message . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function cleanup_path_is_safe(string $path, string $web): bool
{
    $realPath = realpath($path);
    if ($realPath === false || is_link($path)) {
        return false;
    }

    $normalized = str_replace('\\', '/', $realPath);
    $allowedRoots = [
        $web . '/public/user/uploads',
        $web . '/public/user_ahlak/uploads',
        $web . '/public/user_rs/uploads',
        $web . '/public/user_kua/uploads',
    ];

    foreach ($allowedRoots as $root) {
        $realRoot = realpath($root);
        if ($realRoot === false) {
            continue;
        }

        $prefix = str_replace('\\', '/', $realRoot) . '/';
        if (!str_starts_with($normalized, $prefix)) {
            continue;
        }

        $relative = substr($normalized, strlen($prefix));
        if ($relative !== false && substr_count($relative, '/') >= 1) {
            return true;
        }
    }

    return false;
}

function cleanup_remove_dir(string $dir): bool
{
    if (!is_dir($dir)) {
        return true;
    }

    $items = scandir($dir);
    if ($items === false) {
        return false;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            if (!cleanup_remove_dir($path)) {
                return false;
            }
        } elseif (!unlink($path)) {
            return false;
        }
    }

    return rmdir($dir);
}

function cleanup_operator_file_is_safe(string $path, array $allowedRoots): bool
{
    $realPath = realpath($path);
    if ($realPath === false || !is_file($realPath) || is_link($path)) {
        return false;
    }

    $normalized = str_replace('\\', '/', $realPath);
    foreach ($allowedRoots as $root) {
        $realRoot = realpath($root);
        if ($realRoot === false) {
            continue;
        }

        $prefix = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
        if (str_starts_with($normalized, $prefix)) {
            return true;
        }
    }

    return false;
}

cleanup_log('==================================================');
cleanup_log('START cleanup uploads June 2026 web: ' . date('Y-m-d H:i:s'));
cleanup_log('Mode: delete');

$totalFound = 0;
$totalRemoved = 0;
$totalFailed = 0;
$totalSkipped = 0;

foreach ($sources as $source) {
    if (!is_dir($source)) {
        cleanup_log('SKIP source not found: ' . $source);
        $totalSkipped++;
        continue;
    }

    cleanup_log('Checking source: ' . $source);
    $categories = glob($source . '/*', GLOB_ONLYDIR) ?: [];

    foreach ($categories as $category) {
        if (is_link($category)) {
            cleanup_log('SKIP symlink category: ' . $category);
            $totalSkipped++;
            continue;
        }

        foreach ($months as $month) {
            $targets = glob($category . '/*_' . $month . '[0-3][0-9]*', GLOB_ONLYDIR) ?: [];

            foreach ($targets as $target) {
                $totalFound++;

                if (!cleanup_path_is_safe($target, $web)) {
                    cleanup_log('SKIP unsafe path: ' . $target);
                    $totalSkipped++;
                    continue;
                }

                cleanup_log('DELETE attempt: ' . $target);

                if (cleanup_remove_dir($target) && !is_dir($target)) {
                    cleanup_log('SUCCESS removed: ' . $target);
                    $totalRemoved++;
                } else {
                    cleanup_log('ERROR failed to remove: ' . $target);
                    $totalFailed++;
                }
            }
        }
    }
}

foreach ($operatorDocumentSources as $source) {
    if (!is_dir($source)) {
        cleanup_log('SKIP operator document source not found: ' . $source);
        $totalSkipped++;
        continue;
    }

    cleanup_log('Checking operator documents: ' . $source);
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->isLink()) {
            continue;
        }

        $filename = $file->getFilename();
        $matchedMonth = null;

        foreach ($months as $month) {
            $timestampPattern = '/'
                . preg_quote($month, '/')
                . '[0-3][0-9]_[0-2][0-9][0-5][0-9][0-5][0-9]/';
            if (preg_match($timestampPattern, $filename) === 1) {
                $matchedMonth = $month;
                break;
            }
        }

        if ($matchedMonth === null) {
            continue;
        }

        $target = $file->getPathname();
        $totalFound++;

        if (!cleanup_operator_file_is_safe($target, $operatorDocumentSources)) {
            cleanup_log('SKIP unsafe operator document: ' . $target);
            $totalSkipped++;
            continue;
        }

        cleanup_log('DELETE operator document (' . $matchedMonth . '): ' . $target);
        if (unlink($target)) {
            cleanup_log('SUCCESS removed operator document: ' . $target);
            $totalRemoved++;
        } else {
            cleanup_log('ERROR failed to remove operator document: ' . $target);
            $totalFailed++;
        }
    }
}

if ($totalFound === 0) {
    cleanup_log('No matching June 2026 upload folders or operator documents found');
}

cleanup_log('Found: ' . $totalFound);
cleanup_log('Removed: ' . $totalRemoved);
cleanup_log('Failed: ' . $totalFailed);
cleanup_log('Skipped: ' . $totalSkipped);
cleanup_log('FINISH cleanup uploads June 2026 web: ' . date('Y-m-d H:i:s'));
cleanup_log('');

header('Content-Type: text/plain; charset=UTF-8');
echo "Cleanup selesai.\n";
echo "Found: {$totalFound}\n";
echo "Removed: {$totalRemoved}\n";
echo "Failed: {$totalFailed}\n";
echo "Skipped: {$totalSkipped}\n";
echo "Log: {$logFile}\n";

if ($totalFailed > 0) {
    http_response_code(500);
}
