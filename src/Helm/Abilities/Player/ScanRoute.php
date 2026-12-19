<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\ActionSubmission;
use Helm\Abilities\Support\Schemas;
use Helm\Abilities\Support\PlayerPermissions;
use Helm\ShipLink\Actions\ScanRoute\Params;
use Helm\ShipLink\ActionType;
use WP_Error;

final class ScanRoute
{
    public function __construct(
        private readonly ActionSubmission $submission,
        private readonly PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        wp_register_ability('helm/scan-route', [
            'label' => __('Submit a route scan', 'helm'),
            'description' => __('Queue a real route scan from your ship\'s current position. Use the intensity chosen in preview-route-scan. Omission uses normal. Optional source_node_id must match the ship position; omit it to use the current position. Busy-ship, timing, and power rules apply. Distant searches remain possible but may be impractically slow. Returns an action immediately; use get-action after deferred_until to check progress. Submission is not idempotent: do not blindly retry after a transport timeout; inspect the ship\'s current action first.', 'helm'),
            'category' => 'helm',
            'input_schema' => Schemas::routeScanInput(),
            'output_schema' => Schemas::action(),
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => [
                    'readonly' => false,
                    'destructive' => true,
                    'idempotent' => false,
                ],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        return $this->submission->submit(
            (int) $input['ship_id'],
            ActionType::ScanRoute,
            Params::fromArray($input)->toArray()
        );
    }
}
