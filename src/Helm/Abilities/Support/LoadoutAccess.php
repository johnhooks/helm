<?php

declare(strict_types=1);

namespace Helm\Abilities\Support;

use Helm\Core\ErrorCode;
use Helm\Database\Transaction;
use Helm\Exceptions\HelmException;
use Helm\ShipLink\LoadoutSnapshot;
use Helm\ShipLink\Refit;
use Psr\Log\LoggerInterface;
use RuntimeException;
use WP_Error;

/** Read the authorized pilot's installed and loose items in one transaction. */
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
        } catch (HelmException $error) {
            $response = $error->toWpError();
            $response->add_data(['status' => $error->errorCode->httpStatus()]);
            return $response;
        } catch (RuntimeException $error) {
            $this->logger->error('Could not read inventory for ship {ship_id}', [
                'ship_id' => $shipId,
                'exception' => $error,
            ]);
            return ErrorCode::LoadoutUnavailable->error(
                __('Unable to verify ship inventory.', 'helm'),
                ['status' => ErrorCode::LoadoutUnavailable->httpStatus()]
            );
        }
    }
}
