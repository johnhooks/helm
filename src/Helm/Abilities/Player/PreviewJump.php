<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\PlayerPermissions;
use Helm\Abilities\Support\Schemas;
use Helm\Core\ErrorCode;
use Helm\ShipLink\ActionException;
use Helm\ShipLink\Actions\Jump\Params;
use Helm\ShipLink\Actions\Jump\Preview;
use Helm\ShipLink\ShipFactory;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

final readonly class PreviewJump
{
    public function __construct(
        private PlayerPermissions $permissions,
        private ShipFactory $ships,
        private Preview $preview,
        private LoggerInterface $logger,
    ) {
    }

    public function register(): void
    {
        $integer = ['type' => 'integer'];
        $number = ['type' => 'number'];
        $leg = [
            'edge_id' => $integer,
            'from_node_id' => $integer,
            'to_node_id' => $integer,
            'distance_ly' => $number,
            'duration_seconds' => $integer,
            'power_mj' => $number,
            'core_cost' => $number,
            'core_wear' => $integer,
        ];
        $properties = [
            'legs' => [
                'type' => 'array',
                'items' => ['type' => 'object', 'properties' => $leg, 'required' => array_keys($leg)],
            ],
            'first_leg_seconds' => $integer,
            'sufficient_core' => ['type' => 'boolean'],
            'total_distance_ly' => $number,
            'total_duration_seconds' => $integer,
            'total_power_mj' => $number,
            'total_core_cost' => $number,
            'total_core_wear' => $integer,
            'first_infeasible_leg' => ['type' => ['integer', 'null']],
            'reason' => ['type' => ['string', 'null'], 'enum' => ['insufficient_power', 'insufficient_core', null]],
        ];
        wp_register_ability('helm/preview-jump', [
            'label' => __('Preview a jump', 'helm'),
            'description' => __('Estimate an explicit known route without departing. Includes recharge between legs and rounded core wear. The first leg short of power or core life is numbered from one, or null if resources suffice. Submission rechecks the ship.', 'helm'),
            'category' => 'helm',
            'input_schema' => Schemas::jumpInput(),
            'output_schema' => [
                'type' => 'object',
                'properties' => $properties,
                'required' => array_keys($properties),
            ],
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => ['readonly' => true, 'destructive' => false, 'idempotent' => true],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        $ship = $this->ships->existing((int) $input['ship_id']);
        if ($ship === null) {
            return ErrorCode::ShipInvalidState->error(__('Ship state is unavailable.', 'helm'));
        }
        try {
            return $this->preview->forecast($ship, Params::fromArray($input));
        } catch (ActionException $error) {
            $response = $error->toWpError();
            $response->add_data(['status' => $error->errorCode->httpStatus()]);
            return $response;
        } catch (RuntimeException $error) {
            $this->logger->error('Operation {event} failed', [
                'event' => 'navigation.jump_preview_failed',
                'ship_id' => $ship->getId(),
                'exception' => $error,
            ]);
            return ErrorCode::NavigationEdgeReadFailed->error(
                __('Could not load your discovered routes.', 'helm'),
                ['status' => ErrorCode::NavigationEdgeReadFailed->httpStatus()]
            );
        }
    }
}
