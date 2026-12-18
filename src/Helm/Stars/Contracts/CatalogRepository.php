<?php

declare(strict_types=1);

namespace Helm\Stars\Contracts;

use Helm\Stars\CatalogSnapshot;

/**
 * Read the published systems and stars of the current Origin.
 *
 * @phpstan-import-type Manifest from CatalogSnapshot
 */
interface CatalogRepository
{
    /**
     * Read just the metadata needed to decide whether to download the sky.
     *
     * @return Manifest
     */
    public function manifest(): array;

    /**
     * Read the complete sky, including the exact bytes described by the manifest.
     */
    public function snapshot(): CatalogSnapshot;
}
