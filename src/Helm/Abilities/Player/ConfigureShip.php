<?php

declare(strict_types=1);

namespace Helm\Abilities\Player;

use Helm\Abilities\Support\PlayerPermissions;
use Helm\Core\ErrorCode;
use Helm\Exceptions\HelmException;
use Helm\ShipLink\Components\PowerMode;
use Helm\ShipLink\Resources\ShipStateResource;
use Helm\ShipLink\ShipConfiguration;
use WP_Error;

final readonly class ConfigureShip
{
    public function __construct(
        private ShipConfiguration $configuration,
        private PlayerPermissions $permissions,
    ) {
    }

    public function register(): void
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $mode = ['type' => 'string', 'enum' => PowerMode::slugs()];
        wp_register_ability('helm/configure-ship', [
            'label' => __('Configure my ship', 'helm'),
            'description' => __('Change power mode while preserving stored charge. Returns updated ship state. Wait for any overdue checkpoint before changing modes.', 'helm'),
            'category' => 'helm',
            'input_schema' => [
                'type' => 'object',
                'properties' => ['ship_id' => $id, 'power_mode' => $mode],
                'required' => ['ship_id', 'power_mode'],
                'additionalProperties' => false,
            ],
            'output_schema' => [
                'type' => 'object',
                'properties' => ['id' => $id, 'power_mode' => $mode],
                'required' => ['id', 'power_mode'],
            ],
            'execute_callback' => [$this, 'execute'],
            'permission_callback' => [$this->permissions, 'ship'],
            'meta' => [
                'show_in_rest' => true,
                'public' => true,
                'mcp' => ['public' => true],
                'annotations' => ['readonly' => false, 'destructive' => false, 'idempotent' => true],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>|WP_Error
     */
    public function execute(array $input): array|WP_Error
    {
        $mode = PowerMode::fromSlug((string) $input['power_mode']);
        if ($mode === null) {
            return ErrorCode::ShipInvalidPowerMode->error(__('Invalid power mode.', 'helm'), ['status' => 400]);
        }

        try {
            $state = $this->configuration->setPowerMode((int) $input['ship_id'], $mode);
            return (new ShipStateResource($state))->resolve();
        } catch (HelmException $error) {
            $response = $error->toWpError();
            $response->add_data(['status' => $error->errorCode->httpStatus()]);
            return $response;
        }
    }
}
