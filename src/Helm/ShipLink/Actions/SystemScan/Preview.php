<?php

declare(strict_types=1);

namespace Helm\ShipLink\Actions\SystemScan;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Discovery\Systems\DiscoveryService;
use Helm\Discovery\Systems\ScanFocus;
use Helm\ShipLink\ActionType;
use Helm\ShipLink\Models\Action;
use Helm\ShipLink\Ship;

/** Validate an ephemeral command and quote the current ship without creating an action. */
final class Preview
{
    public function __construct(
        private readonly Validator $validator,
        private readonly Rules $rules,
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
        $work = $this->repository->scanWork($ship->getOwnerId(), $node, $command->focus->value);
        return [
            ...$this->rules->quote($ship, $command->focus, $work),
            ...($command->focus === ScanFocus::System ? $this->discoveries->searchWork($ship->getOwnerId(), $node) : []),
            'node_id' => $node,
            'focus' => $command->focus->value,
            'survey_complete' => $this->discoveries->surveyComplete($ship->getOwnerId(), $node),
            'retained_work' => $work,
            'initial_power' => $ship->power()->getCurrentPower(),
            'maximum_power' => $ship->power()->getMaxPower(),
            'recharge_per_hour' => $ship->power()->getRegenRate(),
        ];
    }
}
