<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\ScanFocus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Actions\SystemOperationValidator;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;
use RuntimeException;

/** Validate an ephemeral command and quote the current ship without creating an action. */
final class Preview
{
    public function __construct(
        private readonly Validator $validator,
        private readonly Rules $rules,
        private readonly SystemOperationValidator $systems,
        private readonly DiscoveryRepository $repository,
        private readonly DiscoveryService $discoveries,
    ) {
    }

    /** @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function forShip(Ship $ship, array $params): array
    {
        $action = new Action(['ship_post_id' => $ship->getId(), 'type' => ActionType::Survey, 'params' => $params]);
        $this->validator->validate($action, $ship);
        $command = Params::fromArray($action->params);
        $node = (int) $command->nodeId;
        try {
            $quote = $this->quote($ship, $node, $command->focus);
            $coverage = $this->discoveries->surveyCoverage($ship->getOwnerId(), $node);
        } catch (RuntimeException $error) {
            $this->systems->failTargetRead($ship, $error);
        }

        return [
            ...$quote,
            'node_id' => $node,
            'focus' => $command->focus->value,
            'survey_complete' => $coverage->complete(),
        ];
    }

    /**
     * Quote saved work independently of launch eligibility.
     * Remote records keep the existing rates without projecting local ship readings.
     *
     * @return array<string, mixed>
     */
    public function quote(Ship $ship, int $node, ScanFocus $focus): array
    {
        $work = $this->repository->scanWork($ship->getOwnerId(), $node, $focus->value);
        if ($node !== $ship->getState()->node_id) {
            return $this->rules->quote($ship, $focus, $work);
        }

        $search = $focus === ScanFocus::System ? $this->discoveries->searchWork($ship->getOwnerId(), $node) : [];
        $level = $ship->power()->getCurrentPower();
        return [
            ...$this->rules->quote($ship, $focus, $work, $level),
            ...$search,
            'retained_work' => $work,
            'initial_power' => $level,
            'maximum_power' => $ship->power()->getMaxPower(),
            'recharge_per_hour' => $ship->power()->getRegenRate(),
        ];
    }
}
