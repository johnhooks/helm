<?php

declare(strict_types=1);

namespace Helm\View;

/** Build metadata is only available after the frontend bundles are compiled. */
final class AssetManifest
{
    /** @return array{dependencies: list<string>, version: string}|null */
    public static function load(string $entry): ?array
    {
        $file = HELM_PATH . "build/{$entry}.asset.php";

        return is_file($file) ? require $file : null;
    }
}
