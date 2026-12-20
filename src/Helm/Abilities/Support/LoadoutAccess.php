<?php

declare(strict_types=1);

namespace Helm\Abilities\Support;

use Helm\Core\ErrorCode;
use Helm\Database\LockUnavailableException;
use Helm\Database\Transaction;
use Helm\Exceptions\HelmException;
use Helm\ShipLink\LoadoutSnapshot;
use Helm\ShipLink\Refit;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

/** Map inventory operations to the same errors for all ship abilities. */
final readonly class LoadoutAccess
{
    public function __construct(
        private Refit $refit,
        private LoggerInterface $logger,
    ) {
    }

    public function read(int $shipId): LoadoutSnapshot|WP_Error
    {
        try {
            return Transaction::run(fn () => $this->refit->read($shipId, get_current_user_id()));
        } catch (RuntimeException $error) {
            return $this->failure('read', $shipId, $error);
        }
    }

    public function swap(int $shipId, string $revision, string $slot, int $itemId): LoadoutSnapshot|WP_Error
    {
        try {
            return $this->refit->swap($shipId, get_current_user_id(), $revision, $slot, $itemId);
        } catch (RuntimeException $error) {
            return $this->failure('swap', $shipId, $error);
        }
    }

    private function failure(string $operation, int $shipId, RuntimeException $error): WP_Error
    {
        if ($error instanceof HelmException) {
            $response = $error->toWpError();
            $response->add_data(['status' => $error->errorCode->httpStatus()]);
            return $response;
        }
        if ($error instanceof LockUnavailableException) {
            return ErrorCode::LoadoutBusy->error(
                __('Ship is busy. Refresh to try again.', 'helm'),
                ['status' => ErrorCode::LoadoutBusy->httpStatus()]
            );
        }
        $this->logger->error('Ship inventory {operation} failed for ship {ship_id}', [
            'operation' => $operation,
            'ship_id' => $shipId,
            'exception' => $error,
        ]);
        return ErrorCode::LoadoutUnavailable->error(
            __('Unable to verify ship inventory. Inspect the loadout again.', 'helm'),
            ['status' => ErrorCode::LoadoutUnavailable->httpStatus()]
        );
    }
}
