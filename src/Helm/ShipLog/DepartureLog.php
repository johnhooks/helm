<?php

declare(strict_types=1);

namespace Helm\ShipLog;

use Helm\Celestials\CelestialService;
use Helm\Database\Contracts\Transactions;
use Helm\Lib\Date;
use Helm\ShipLog\Contracts\VisitRepository;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Capture the story in the first transfer's transaction. Later legs in
 * the same order are transit stops with no opportunity to scan.
 */
final readonly class DepartureLog
{
    public const HOOK = 'helm_publish_departure_log';

    public function __construct(
        private VisitHistory $history,
        private VisitRepository $visits,
        private Transactions $transactions,
        private CelestialService $celestials,
        private LoggerInterface $logger,
    ) {
    }

    public function arrive(Action $jump, Ship $ship, int $from, int $node): void
    {
        try {
            $star = $this->celestials->getStarAtNode($node);
            $pilot = $ship->getOwnerId();
            $firsts = $star === null ? [] : $this->transactions->run(
                fn (): array => $this->visits->arrive($star->postId(), $pilot, $jump->id)
            );
            $jump->runtime_state = [
                ...($jump->runtime_state ?? []),
                'arrival' => [
                    'from' => $from,
                    'node' => $node,
                    'pilot' => $pilot,
                    'at' => Date::toString($jump->deferred_until ?? $ship->now()),
                    'firstVisit' => $firsts['firstVisit'] ?? false,
                    'firstArrival' => $firsts['firstArrival'] ?? false,
                ],
            ];
        } catch (Throwable $error) {
            $this->logger->error('Could not record arrival for jump {action_id}', [
                'action_id' => $jump->id,
                'node_id' => $node,
                'exception' => $error,
            ]);
        }
    }

    public function record(Action $jump, Ship $ship, int $origin): void
    {
        try {
            $visit = $this->history->capture($ship, $jump->id, $origin, $jump->deferred_until ?? $ship->now());
            if ($visit === null) {
                return;
            }

            // Round up to the next UTC hour after a full hour of silence.
            $now = Date::now()->getTimestamp();
            $publishAt = (int) ceil($now / HOUR_IN_SECONDS) * HOUR_IN_SECONDS + HOUR_IN_SECONDS;
            $jump->runtime_state = [
                ...($jump->runtime_state ?? []),
                'departure' => [
                    'publishAt' => $publishAt,
                    'visit' => $visit->toArray(),
                ],
            ];
            // Scheduler uniqueness is per hook and group. Each ship needs its own delivery.
            if (as_schedule_single_action($publishAt, self::HOOK, [$jump->id], 'helm') === 0) {
                throw new RuntimeException('Action Scheduler did not accept the departure log.');
            }
        } catch (Throwable $error) {
            $this->logger->error('Could not schedule departure log for jump {action_id}', [
                'action_id' => $jump->id,
                'ship_id' => $ship->getId(),
                'exception' => $error,
            ]);
        }
    }
}
