<?php

declare(strict_types=1);

namespace Helm\Stars;

use Helm\Navigation\NodeVisibility;
use DateTimeImmutable;
use DateTimeZone;
use Helm\Celestials\CelestialType;
use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\Navigation\Node;
use JsonException;

/**
 * Encode already authorized systems and their star summaries for the Bridge.
 * See docs/dev/star-catalog.md for the versioned JSON contract.
 *
 * @phpstan-type Manifest array{version: int, systems: int, stars: int, bytes: int, sha256: string}
 */
final readonly class CatalogSnapshot
{
    public const VERSION = 1;
    private const SCALE = 10000;
    private const MAX_INTEGER = 9007199254740991;
    private const MAX_ROWS = 100000;
    private const MAX_BYTES = 16777216;

    public string $sha256;

    private function __construct(
        public string $json,
        public int $systems,
        public int $stars,
    ) {
        $this->sha256 = hash('sha256', $json);
    }

    /**
     * @param Node[] $systems
     * @param array<int, list<array<string, mixed>>> $starsByNode From CelestialService::serializeStarsForNodes().
     */
    public static function encode(array $systems, array $starsByNode): self
    {
        self::check(count($systems) <= self::MAX_ROWS);
        $nodes = [];
        $stars = [];
        foreach ($systems as $node) {
            $id = self::id($node->id);
            self::check($node->isSystem() && $node->visibility === NodeVisibility::Public && !isset($nodes[$id]));
            $nodes[$id] = [
                $id,
                self::position($node->x),
                self::position($node->y),
                self::position($node->z),
                self::timestamp($node->createdAt),
            ];
        }

        foreach ($starsByNode as $nodeId => $group) {
            self::check(isset($nodes[$nodeId]));
            [, $x, $y, $z] = $nodes[$nodeId];
            foreach ($group as $star) {
                $id = self::id($star['id'] ?? null);
                self::check(!isset($stars[$id]) && count($stars) < self::MAX_ROWS);
                self::check(($star['node_id'] ?? null) === $nodeId);
                self::check(($star['post_type'] ?? null) === CelestialType::Star->value);
                self::check(is_bool($star['is_primary'] ?? null));
                self::check(is_string($star['title'] ?? null));
                self::check(is_string($star['catalog_id'] ?? null) && $star['catalog_id'] !== '');
                $spectral = $star['spectral_class'] ?? null;
                self::check($spectral === null || is_string($spectral));
                $stars[$id] = [
                    $id,
                    $nodeId,
                    $star['title'] === $star['catalog_id'] ? null : $star['title'],
                    $star['catalog_id'],
                    $spectral,
                    self::measurement($star['radius'] ?? null),
                    self::measurement($star['mass'] ?? null),
                    (int) $star['is_primary'],
                    self::position($star['x'] ?? null, $x),
                    self::position($star['y'] ?? null, $y),
                    self::position($star['z'] ?? null, $z),
                ];
            }
        }

        ksort($nodes);
        ksort($stars);
        $payload = ['version' => self::VERSION, 'systems' => array_values($nodes), 'stars' => array_values($stars)];

        // Keep mass and radius round-trippable and the digest independent of php.ini.
        $precision = ini_get('serialize_precision');
        if (
            $precision !== '-1' && (
                $precision === false ||
                !function_exists('ini_set') ||
                ini_set('serialize_precision', '-1') === false
            )
        ) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('Cannot set star catalog precision.', 'helm'));
        }
        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $error) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('Cannot encode the star catalog.', 'helm'), $error);
        } finally {
            if ($precision !== '-1') {
                ini_set('serialize_precision', $precision);
            }
        }
        self::check(strlen($json) <= self::MAX_BYTES);
        return new self($json, count($nodes), count($stars));
    }

    /**
     * Restore the raw object-cache entry only if its bytes still match.
     *
     * @param Manifest $manifest
     */
    public static function fromCache(string $json, array $manifest): ?self
    {
        $snapshot = new self($json, $manifest['systems'], $manifest['stars']);

        return $snapshot->sha256 === $manifest['sha256'] && strlen($json) === $manifest['bytes'] ? $snapshot : null;
    }

    /**
     * @return Manifest
     */
    public function manifest(): array
    {
        return [
            'version' => self::VERSION,
            'systems' => $this->systems,
            'stars' => $this->stars,
            'bytes' => strlen($this->json),
            'sha256' => $this->sha256,
        ];
    }

    private static function id(mixed $value): int
    {
        self::check(is_int($value) && $value > 0 && $value <= self::MAX_INTEGER);
        return $value;
    }

    private static function position(mixed $value, int $origin = 0): int
    {
        self::check(is_float($value) || is_int($value));
        $scaled = round($value * self::SCALE);
        self::check(abs($scaled) <= self::MAX_INTEGER && $scaled / self::SCALE === (float) $value);
        $offset = (int) $scaled - $origin;
        self::check(abs($offset) <= self::MAX_INTEGER);
        return $offset;
    }

    private static function measurement(mixed $value): ?float
    {
        self::check($value === null || is_int($value) || (is_float($value) && is_finite($value)));
        return $value;
    }

    private static function timestamp(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }
        self::check(!str_contains($value, "\0"));
        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        self::check($time && $time->format('Y-m-d H:i:s') === $value);
        return $time->getTimestamp();
    }

    /** @phpstan-assert true $valid */
    private static function check(bool $valid): void
    {
        if (!$valid) {
            throw new HelmException(ErrorCode::StarCatalogInvalid, __('Invalid star catalog data.', 'helm'));
        }
    }
}
