<?php

declare(strict_types=1);

namespace Helm\ShipLink\Models;

use DateTimeImmutable;
use DateTimeZone;
use Helm\Lib\Date;
use Helm\ShipLink\ActionStatus;
use Helm\ShipLink\ActionType;
use Helm\StellarWP\Models\Model;
use Helm\StellarWP\Models\ModelPropertyDefinition;
use InvalidArgumentException;
use WP_Error;

/**
 * Represents a ship action in the helm_ship_actions table.
 *
 * Params capture intent once; runtime state holds mutable execution bookkeeping;
 * result collects public state during execution. Status determines finality.
 * See docs/dev/ship-actions.md for the field contract.
 *
 * @property int|null $id
 * @property int $ship_post_id
 * @property ActionType $type
 * @property array<string, mixed> $params Command and context; unchanged after initialization
 * @property ActionStatus $status Lifecycle state; determines whether execution is final
 * @property DateTimeImmutable|null $deferred_until Next processing checkpoint due time
 * @property DateTimeImmutable|null $processing_at Timestamp lock for concurrent workers
 * @property DateTimeImmutable|null $retry_at Earliest technical retry
 * @property int $attempts Consecutive technical failures at this checkpoint
 * @property array<string, mixed>|null $result Accumulated public state; available before and after completion
 * @property array<string, mixed>|null $runtime_state Private execution bookkeeping; excluded from public resources
 * @property DateTimeImmutable $created_at
 * @property DateTimeImmutable $updated_at
 */
final class Action extends Model
{
    public const RETRY_DELAYS = [60, 120, 300];
    public const MAX_ATTEMPTS = 4;
    public const LEASE_SECONDS = 300;

    /**
     * @inheritDoc
     */
    protected static function properties(): array
    {
        return [
            'id' => (new ModelPropertyDefinition())
                ->type('int')
                ->nullable(),

            'ship_post_id' => (new ModelPropertyDefinition())
                ->type('int')
                ->required(),

            'type' => (new ModelPropertyDefinition())
                ->type(ActionType::class)
                ->castWith(static fn ($v) => ActionType::from($v))
                ->required(),

            'params' => (new ModelPropertyDefinition())
                ->type('array')
                ->castWith(static fn ($v) => self::castJson($v))
                ->default(static fn () => []),

            'status' => (new ModelPropertyDefinition())
                ->type(ActionStatus::class)
                ->castWith(static fn ($v) => $v instanceof ActionStatus ? $v : ActionStatus::from($v))
                ->default(static fn () => ActionStatus::Pending),

            'deferred_until' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->nullable()
                ->castWith(static fn ($v) => self::castDateTime($v)),

            'processing_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->nullable()
                ->castWith(static fn ($v) => self::castDateTime($v)),

            'retry_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->nullable()
                ->castWith(static fn ($v) => self::castDateTime($v)),

            'attempts' => (new ModelPropertyDefinition())
                ->type('int')
                ->default(0),

            'result' => (new ModelPropertyDefinition())
                ->type('array')
                ->nullable()
                ->castWith(static fn ($v) => self::castJson($v)),

            'runtime_state' => (new ModelPropertyDefinition())
                ->type('array')
                ->nullable()
                ->castWith(static fn ($v) => self::castJson($v)),

            'created_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->castWith(static fn ($v) => self::castDateTime($v)),

            'updated_at' => (new ModelPropertyDefinition())
                ->type(DateTimeImmutable::class)
                ->castWith(static fn ($v) => self::castDateTime($v)),
        ];
    }

    /**
     * Get a parameter value.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->params[$key] ?? $default;
    }

    /**
     * Check if this action is ready to process.
     */
    public function isReady(?DateTimeImmutable $now = null, ?DateTimeImmutable $gameNow = null): bool
    {
        $now ??= Date::now();
        return !$this->status->isFinalState()
            && !$this->isBlocked()
            && ($this->processing_at === null || $this->processing_at < Date::subSeconds($now, self::LEASE_SECONDS))
            && ($this->deferred_until === null || $this->deferred_until <= ($gameNow ?? $now))
            && ($this->retry_at === null || $this->retry_at <= $now)
            && ($this->status === ActionStatus::Pending || $this->deferred_until !== null
                || $this->retry_at !== null || $this->processing_at !== null);
    }

    /**
     * Unreadable rows require repair. Exhausted actions with a retry time
     * can still be claimed to finish failure cleanup.
     */
    public function isBlocked(): bool
    {
        return !$this->status->isFinalState() && $this->attempts >= self::MAX_ATTEMPTS && $this->retry_at === null;
    }

    /**
     * Check if action requires time to complete.
     */
    public function requiresTime(): bool
    {
        return $this->type->requiresTime();
    }

    /**
     * Mark the action as fulfilled.
     *
     * If result is provided, it merges into the existing result.
     * If not provided (null), keeps the existing result as-is.
     *
     * @param array<string, mixed>|null $result
     */
    public function fulfill(?array $result = null): self
    {
        $this->status = ActionStatus::Fulfilled;
        if ($result !== null) {
            $this->result = array_merge($this->result ?? [], $result);
        }
        $this->processing_at = null;
        return $this;
    }

    /**
     * Finish the action with a partial outcome; this is a terminal state.
     *
     * If result is provided, it merges into the existing result.
     *
     * @param array<string, mixed> $result
     */
    public function partial(array $result): self
    {
        $this->status = ActionStatus::Partial;
        $this->result = array_merge($this->result ?? [], $result);
        $this->processing_at = null;
        return $this;
    }

    /**
     * Mark the action as failed with an error.
     *
     * Serializes the WP_Error using REST conventions and stores in result.error.
     */
    public function fail(WP_Error $error): self
    {
        $this->status = ActionStatus::Failed;
        $this->retry_at = null;
        $this->result = array_merge($this->result ?? [], [
            'error' => rest_convert_error_to_response($error)->get_data(),
        ]);
        $this->processing_at = null;
        return $this;
    }

    /**
     * Mark the action as running and set processing lock.
     */
    public function start(): self
    {
        $this->status = ActionStatus::Running;
        $this->processing_at = Date::now();
        return $this;
    }

    /**
     * Check if action is currently being processed.
     */
    public function isProcessing(): bool
    {
        return $this->processing_at !== null;
    }

    /**
     * Check if processing lock has expired.
     */
    public function isProcessingStale(int $timeoutSeconds = self::LEASE_SECONDS): bool
    {
        if ($this->processing_at === null) {
            return false;
        }

        $staleThreshold = Date::subSeconds(Date::now(), $timeoutSeconds);
        return $this->processing_at < $staleThreshold;
    }

    /**
     * Cleanup retries do not count as additional gameplay attempts.
     */
    public function nextAttempt(): int
    {
        return min(self::MAX_ATTEMPTS, $this->attempts + 1);
    }

    /**
     * Release the processing lock for retry.
     */
    public function releaseForRetry(DateTimeImmutable $retryAt): self
    {
        $this->processing_at = null;
        $this->retry_at = $retryAt;
        $this->attempts = $this->nextAttempt();
        return $this;
    }

    /**
     * Clear the processing lock.
     */
    public function clearProcessingLock(): self
    {
        $this->processing_at = null;
        return $this;
    }

    /** Reflect a persisted claim release without marking unrelated edits as saved. */
    public function recordClaimRelease(DateTimeImmutable $releasedAt): void
    {
        $this->clearProcessingLock();
        $this->updated_at = $releasedAt;
        $this->propertyCollection->getOrFail('processing_at')->commitChanges();
        $this->propertyCollection->getOrFail('updated_at')->commitChanges();
    }

    /**
     * Cast a value to DateTimeImmutable (UTC).
     */
    private static function castDateTime(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value === null || $value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }

        if (!is_string($value)) {
            return null;
        }

        $result = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        return $result !== false ? $result : null;
    }

    /**
     * Cast a value to array (from JSON).
     *
     * @return array<string, mixed>
     */
    private static function castJson(mixed $json): array
    {
        if (is_array($json)) {
            /** @var array<string, mixed> */
            return $json;
        }

        if ($json === null || $json === '') {
            return [];
        }

        if (!is_string($json)) {
            return [];
        }

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR) ?? [];
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Expected an action JSON object or array.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
