<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Stars\Contracts\CatalogRepository;

/**
 * Build or check a local file against the current Origin.
 */
final readonly class CatalogExport
{
    public function __construct(private CatalogRepository $repository)
    {
    }

    public function build(string $path): CatalogSnapshot
    {
        $snapshot = $this->repository->snapshot();
        $directory = realpath(dirname($path));
        if ($directory === false || ! is_dir($directory) || ! wp_is_writable($directory)) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('Catalog directory is not writable.', 'helm'));
        }

        $temporary = tempnam($directory, '.helm-');
        if ($temporary === false) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('Cannot create a temporary catalog.', 'helm'));
        }

        try {
            if (
                dirname($temporary) !== $directory ||
                file_put_contents($temporary, $snapshot->json) !== strlen($snapshot->json) ||
                ! $this->matches($temporary, $snapshot) ||
                ! rename($temporary, $path)
            ) {
                throw new HelmException(ErrorCode::StarCatalogInvalid, __('Could not replace the star catalog.', 'helm'));
            }
        } finally {
            if (file_exists($temporary)) {
                wp_delete_file($temporary);
            }
        }

        return $snapshot;
    }

    public function validate(string $path): CatalogSnapshot
    {
        $snapshot = $this->repository->snapshot();
        if (! $this->matches($path, $snapshot)) {
            throw new HelmException(
                ErrorCode::StarCatalogInvalid,
                __('Catalog is missing, unreadable or different from this Origin.', 'helm'),
            );
        }

        return $snapshot;
    }

    private function matches(string $path, CatalogSnapshot $snapshot): bool
    {
        return is_file($path) && is_readable($path) && hash_file('sha256', $path) === $snapshot->sha256;
    }
}
