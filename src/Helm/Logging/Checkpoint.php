<?php

declare(strict_types=1);

namespace Helm\Logging;

use DateTimeImmutable;
use Helm\Database\Transaction;
use Helm\Lib\ClockSample;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\ClaimLostException;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use Throwable;

/** One attempt. Only scalar projections survive the transaction boundary. */
final class Checkpoint
{
    private readonly int $started;
    private readonly ?DateTimeImmutable $due;
    private bool $ownsCommit = false;
    private int $depth = 0;
    private bool $prepared = false;

    /** @var array<string, mixed> */
    private array $data;

    public function __construct(
        private readonly Diagnostics $diagnostics,
        Action $claim,
        ?ClockSample $sample,
    ) {
        $this->started = hrtime(true);
        $this->due = $claim->deferred_until;
        $this->data = [
            'attempt_id' => getmypid() . '-' . $this->started,
            'ship_id' => $claim->ship_post_id,
            'action_id' => $claim->id,
            'attempt' => $claim->attempts + 1,
            'clock' => $sample?->toArray(),
            'checkpoint_at' => $this->due?->format(DATE_ATOM),
            'game_lag_seconds' => $sample !== null && $this->due !== null
                ? (float) $sample->game->format('U.u') - $this->due->getTimestamp()
                : null,
            'processing_at' => $claim->processing_at?->format(DATE_ATOM),
            'retry_at' => $claim->retry_at?->format(DATE_ATOM),
        ];
    }

    public function attemptId(): string
    {
        return $this->data['attempt_id'];
    }

    /** @param array<string, scalar|null> $facts */
    public function add(string $section, array $facts): void
    {
        $this->data[$section] = array_replace($this->data[$section] ?? [], $facts);
    }

    public function before(Action $action, Ship $ship): void
    {
        $this->depth = Transaction::depth();
        $this->ownsCommit = Transaction::ownsCommit();
        $this->freeze('before', $action, $ship, $this->due);
    }

    public function after(Action $action, Ship $ship): void
    {
        $this->prepared = true;
        $final = $action->status->isFinalState();
        $effective = $final && $action->type === ActionType::Survey ? $action->deferred_until ?? $this->due : $this->due;
        $this->data['effective_at'] = $effective?->format(DATE_ATOM);
        $this->data['next_checkpoint_at'] = $final ? null : $action->deferred_until?->format(DATE_ATOM);
        $this->freeze('after', $action, $ship, $effective);
    }

    private function freeze(string $stage, Action $action, Ship $ship, ?DateTimeImmutable $at): void
    {
        try {
            $this->data[$stage] = [
                'action' => ActionProcessor::snapshot($action),
                'ship' => ShipProcessor::snapshot($ship, $at),
            ];
        } catch (Throwable) {
            $this->data[$stage] = ['snapshot_error' => 'unavailable'];
        }
    }

    public function finish(?Throwable $error = null): void
    {
        $this->data['execution_ms'] = (hrtime(true) - $this->started) / 1e6;
        $this->data['outcome'] = match (true) {
            $error instanceof ClaimLostException => 'skipped',
            $error !== null && !$this->prepared && Transaction::depth() < $this->depth => 'rolled_back',
            $error !== null || !$this->ownsCommit => 'unknown',
            default => 'committed',
        };
        if ($error !== null) {
            $this->data['error_type'] = $error::class;
        }
        $this->diagnostics->record('action.checkpoint', $this->data);
    }
}
