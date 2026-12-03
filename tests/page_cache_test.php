<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Xao\Cache\PageCache;

$dir = tempnam(sys_get_temp_dir(), 'xao-cache-');
unlink($dir);
mkdir($dir, 0700);
try {
    $cache = new PageCache($dir, 60, 'release-a');
    $miss = static function (): string { return 'rendered'; };
    $unexpected = static function (): string { throw new RuntimeException('unexpected render'); };
    if ($cache->remember('page', $miss) !== 'rendered' || $cache->remember('page', $unexpected) !== 'rendered') {
        throw new RuntimeException('miss or hit failed');
    }
    if ((new PageCache($dir, 60, 'release-b'))->get('page') !== null) {
        throw new RuntimeException('cross-release hit');
    }
    if ((new PageCache($dir, 0, 'release-a'))->get('page') !== null) {
        throw new RuntimeException('disabled cache read');
    }
    sleep(2);
    $short = new PageCache($dir, 1, 'release-a');
    if ($short->get('page') !== null) {
        throw new RuntimeException('stale entry returned');
    }
    try {
        $short->remember('page', $unexpected);
        throw new LogicException('expected render exception');
    } catch (RuntimeException $expected) {
        if ($short->get('page') !== null) {
            throw new LogicException('failed render cached');
        }
    }
} finally {
    foreach (glob($dir . '/*.page') as $file) {
        unlink($file);
    }
    rmdir($dir);
}
echo "page_cache_test: ok\n";
