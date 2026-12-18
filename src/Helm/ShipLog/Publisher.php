<?php

declare(strict_types=1);

namespace Helm\ShipLog;

use Helm\Celestials\CelestialService;
use Helm\Database\Contracts\Transactions;
use Helm\Lib\Date;
use Helm\ShipLink\Actions\Jump\Params;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Contracts\ActionRepository;
use Helm\ShipLog\Contracts\Narrator;
use Helm\ShipLog\Contracts\VisitRepository;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Publish a single approved comment on the primary star the ship left.
 */
final readonly class Publisher
{
    public function __construct(
        private ActionRepository $actions,
        private CelestialService $celestials,
        private Transactions $transactions,
        private VisitRepository $visits,
        private Narrator $narrator,
        private LoggerInterface $logger,
    ) {
    }

    public function publish(int $jumpId): void
    {
        $jump = $this->actions->find($jumpId);
        $entry = $jump?->runtime_state['departure'] ?? null;
        if (
            $jump === null || $jump->type !== ActionType::Jump || !isset($entry['visit'], $entry['publishAt'])
            || !isset($jump->result['phases'][0]) || $entry['publishAt'] > Date::now()->getTimestamp()
        ) {
            return;
        }

        $origin = Params::fromArray($jump->params)->fromNodeId;
        $star = $origin === null ? null : $this->celestials->getStarAtNode($origin);
        if ($star === null || $star->post()->post_status !== 'publish' || $star->post()->post_password !== '') {
            return;
        }

        $visit = Visit::fromArray($entry['visit']);
        if (
            $visit->jumpId !== $jumpId || $visit->node !== $origin || $visit->shipId !== $jump->ship_post_id
            || sanitize_text_field($visit->shipName) === '' || get_post_status($visit->shipId) !== 'publish'
            || $this->visits->delivered($visit)
        ) {
            return;
        }

        $starId = $star->postId();
        $history = $this->visits->history($visit, $starId);
        $text = $this->narrate($visit, $history);
        $this->transactions->run(function () use ($jumpId, $entry, $starId, $visit, $text): void {
            // Serialize duplicate deliveries without rewriting the action's timestamps.
            $current = $this->actions->findForUpdate($jumpId);
            if (($current?->runtime_state['departure'] ?? null) !== $entry || $this->visits->delivered($visit)) {
                return;
            }
            $this->visits->publish($visit, $starId, $text);
        });
    }

    private function narrate(Visit $visit, SystemHistory $history): string
    {
        try {
            $text = sanitize_text_field($this->narrator->narrate($visit->facts, $history));
            if ($text === '') {
                throw new RuntimeException('The narrator returned an empty entry.');
            }
            return $text;
        } catch (Throwable $error) {
            $this->logger->warning('Narration failed for jump {action_id}', [
                'action_id' => $visit->jumpId,
                'exception' => $error,
            ]);
            return (new ProceduralNarrator())->narrate($visit->facts, $history);
        }
    }
}
