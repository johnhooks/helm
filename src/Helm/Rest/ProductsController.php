<?php

declare(strict_types=1);

namespace Helm\Rest;

use Helm\Core\ErrorCode;
use Helm\Products\Contracts\ProductRepository;
use Helm\Products\Models\Product;
use Helm\Products\ProductResource;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for products (catalog).
 *
 * GET /helm/v1/products - List all products
 * GET /helm/v1/products/{id} - Get single product
 */
final class ProductsController
{
    public function __construct(
        private readonly ProductRepository $repository,
    ) {
    }

    /**
     * Register REST routes.
     */
    public function register(): void
    {
        register_rest_route(
            Provider::REST_NAMESPACE,
            '/products',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'index'],
                'permission_callback' => '__return_true',
                'args'                => [
                    'type' => [
                        'description' => __('Filter by product type.', 'helm'),
                        'type'        => 'string',
                        'enum'        => ['core', 'drive', 'sensor', 'shield', 'nav'],
                    ],
                ],
            ]
        );

        register_rest_route(
            Provider::REST_NAMESPACE,
            '/products/(?P<id>\d+)',
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => '__return_true',
            ]
        );
    }

    /**
     * List products.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response
     */
    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $type = $request->get_param('type');

        if ($type !== null) {
            $products = $this->repository->findAllByType($type);
        } else {
            $products = $this->repository->findAll();
        }

        $data = array_map(
            fn (Product $product) => (new ProductResource($product))->resolve(),
            $products
        );

        return new WP_REST_Response($data);
    }

    /**
     * Get single product.
     *
     * @param WP_REST_Request<array<string, mixed>> $request
     * @return WP_REST_Response|WP_Error
     */
    public function show(WP_REST_Request $request)
    {
        $id = (int) $request->get_param('id');
        $product = $this->repository->find($id);

        if ($product === null) {
            return ErrorCode::ProductNotFound->error(
                __('Product not found.', 'helm'),
                ['status' => ErrorCode::ProductNotFound->httpStatus()]
            );
        }

        $response = new WP_REST_Response((new ProductResource($product))->resolve());
        $response->add_links($this->prepareLinks($product));

        return $response;
    }

    /**
     * Prepare links for a product.
     *
     * @return array<string, array<string, mixed>>
     */
    private function prepareLinks(Product $product): array
    {
        return [
            'self' => [
                'href' => rest_url(Provider::REST_NAMESPACE . '/products/' . $product->id),
            ],
            'collection' => [
                'href' => rest_url(Provider::REST_NAMESPACE . '/products'),
            ],
        ];
    }
}
