<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Core\ErrorCode;
use Helm\Origin\Origin;
use Helm\Stars\Contracts\CatalogRepository;
use Psr\Log\LoggerInterface;
use Throwable;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Serve the exact bytes hashed by the Origin, without REST re-encoding them.
 */
final readonly class CatalogController
{
    private const PATH = '/star-catalog/';

    public function __construct(
        private CatalogRepository $repository,
        private Origin $origin,
        private LoggerInterface $logger,
    ) {
    }

    public function register(): void
    {
        register_rest_route(Provider::REST_NAMESPACE, self::PATH . '(?P<digest>[a-f0-9]{64})', [
            'methods' => 'GET',
            'callback' => [$this, 'show'],
            'permission_callback' => 'is_user_logged_in',
        ]);
    }

    /**
     * @return array<string, string|int>|null
     */
    public function manifest(): ?array
    {
        try {
            if (! wp_using_ext_object_cache() || ! $this->origin->isInitialized()) {
                return null;
            }

            $manifest = ['origin' => $this->origin->config()->id] + $this->repository->manifest();
        } catch (Throwable $error) {
            $this->logFailure($error);
            return null;
        }

        $manifest['url'] = rest_url(Provider::REST_NAMESPACE . self::PATH . $manifest['sha256']);
        return $manifest;
    }

    /**
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function show(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $digest = $request->get_url_params()['digest'];
        $snapshot = null;
        if (($this->manifest()['sha256'] ?? null) === $digest) {
            try {
                $snapshot = $this->repository->snapshot();
            } catch (Throwable $error) {
                $this->logFailure($error);
            }
        }

        // A rebuild after eviction can produce a newer catalog than the requested URL.
        if ($snapshot === null || $snapshot->sha256 !== $digest) {
            return ErrorCode::StarCatalogNotFound->error(
                __('This star catalog is no longer available.', 'helm'),
                ['status' => ErrorCode::StarCatalogNotFound->httpStatus()],
            );
        }

        return new WP_REST_Response($snapshot->json, 200, ['Cache-Control' => 'private, no-store']);
    }

    private function logFailure(Throwable $error): void
    {
        $this->logger->error('Operation {event} failed', [
            'event' => 'catalog.build_failed',
            'exception' => $error,
        ]);
    }

    /**
     * @param WP_REST_Request<array<string, mixed>> $request
     */
    public function serve(bool $served, WP_HTTP_Response $response, WP_REST_Request $request): bool
    {
        if (
            $served || ! $request->is_method('GET') || $response->get_status() !== 200 ||
            ! str_starts_with($request->get_route(), '/' . Provider::REST_NAMESPACE . self::PATH)
        ) {
            return $served;
        }

        $json = $response->get_data();
        if (! is_string($json) || hash('sha256', $json) !== ($request->get_url_params()['digest'] ?? null)) {
            return false;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Verified JSON, already encoded by CatalogSnapshot.
        echo $json;
        return true;
    }
}
