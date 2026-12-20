<?php

declare(strict_types=1);

namespace Helm\ShipLink;

use Helm\Core\ErrorCode;
use Helm\Database\LockUnavailableException;
use Helm\Database\QueryFailure;
use Helm\Database\Transaction;
use Helm\Database\WriteFailure;
use Helm\Exceptions\HelmException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

/** Share inventory transactions and failure responses across REST and abilities. */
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
            return $error->toRestError();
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
        if ($error instanceof WriteFailure) {
            return ErrorCode::LoadoutUnavailable->error(
                __('Unable to save the new loadout.', 'helm'),
                ['status' => ErrorCode::LoadoutUnavailable->httpStatus()]
            );
        }
        if ($error instanceof QueryFailure) {
            return ErrorCode::ShipReadFailed->error(
                __('Unable to load your ship. Try again later.', 'helm'),
                ['status' => ErrorCode::ShipReadFailed->httpStatus()]
            );
        }
        return ErrorCode::LoadoutUnavailable->error(
            __('Unable to verify ship inventory. Inspect the loadout again.', 'helm'),
            ['status' => ErrorCode::LoadoutUnavailable->httpStatus()]
        );
    }
}
