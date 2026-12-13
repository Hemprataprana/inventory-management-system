<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Services\AuditLogger;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditTrail
{
    /** "METHOD route-uri" => [action, readable text, subject type] */
    private const LABELS = [
        // users
        'POST api/admin/users/{user}/approve'   => ['user.approve', 'Approved user', 'User'],
        'POST api/admin/users/{user}/reject'    => ['user.reject', 'Rejected user', 'User'],
        'POST api/admin/users/{user}/block'     => ['user.block', 'Blocked user', 'User'],
        'POST api/admin/users/{user}/unblock'   => ['user.unblock', 'Unblocked user', 'User'],
        // stores
        'POST api/admin/stores'                 => ['store.create', 'Created store', 'Store'],
        'PUT api/admin/stores/{store}'          => ['store.update', 'Updated store', 'Store'],
        'DELETE api/admin/stores/{store}'       => ['store.delete', 'Deleted store', 'Store'],
        // categories
        'POST api/admin/categories'             => ['category.create', 'Created category', 'Category'],
        'PUT api/admin/categories/{category}'   => ['category.update', 'Updated category', 'Category'],
        'DELETE api/admin/categories/{category}' => ['category.delete', 'Deleted category', 'Category'],
        // products
        'POST api/admin/products'               => ['product.create', 'Created product', 'Product'],
        'PUT api/admin/products/{product}'      => ['product.update', 'Updated product', 'Product'],
        'DELETE api/admin/products/{product}'   => ['product.delete', 'Deleted product', 'Product'],
        // warehouse
        'POST api/admin/warehouse/receive'      => ['warehouse.receive', 'Received stock into the warehouse', 'StockMovement'],
        'POST api/admin/warehouse/adjust'       => ['warehouse.adjust', 'Adjusted warehouse stock', 'StockMovement'],
        // allocations
        'POST api/admin/allocations'            => ['allocation.create', 'Created allocation', 'Allocation'],
        'POST api/admin/allocations/{allocation}/cancel' => ['allocation.cancel', 'Cancelled allocation', 'Allocation'],
        'POST api/store/allocations/{id}/receive' => ['allocation.receive', 'Confirmed receipt of allocation', 'Allocation'],
        'POST api/store/allocations/{id}/reject'  => ['allocation.reject', 'Rejected allocation', 'Allocation'],
        // stock requests
        'POST api/store/stock-requests'         => ['request.create', 'Raised stock request', 'StockRequest'],
        'POST api/store/stock-requests/{id}/cancel' => ['request.cancel', 'Cancelled stock request', 'StockRequest'],
        'POST api/admin/stock-requests/{stockRequest}/approve' => ['request.approve', 'Approved stock request', 'StockRequest'],
        'POST api/admin/stock-requests/{stockRequest}/reject'  => ['request.reject', 'Rejected stock request', 'StockRequest'],
        // store stock operations
        'POST api/store/stock-out'              => ['stock.out', 'Recorded stock out', 'StockMovement'],
        'POST api/store/damage-reports'         => ['stock.damage', 'Reported damaged or expired stock', 'DamageReport'],
        // profile
        'PUT api/profile'                       => ['profile.update', 'Updated own profile', 'User'],
        'POST api/profile/password'             => ['profile.password', 'Changed own password', 'User'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && $response->isSuccessful()) {
            try {
                $this->record($request, $response);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return $response;
    }

    private function record(Request $request, Response $response): void
    {
        $route = $request->route();
        $key = $request->method() . ' ' . $route->uri();
        [$action, $text, $subjectType] = self::LABELS[$key]
            ?? [strtolower($request->method()) . '.' . $route->uri(), $key, null];
       $params = $route->parameters();
        $first = $params ? reset($params) : null;
        $subjectId = null;
        $label = null;
        if ($first instanceof Model) {
            $subjectId = $first->getKey();
            $label = $first->getAttribute('reference_no') ?? $first->getAttribute('name');
        } elseif (is_scalar($first)) {
            $subjectId = $first;
        }
        $json = json_decode((string) $response->getContent(), true);
        $data = (is_array($json) && isset($json['data']) && is_array($json['data'])) ? $json['data'] : [];
        $subjectId ??= $data['id'] ?? null;
        $label ??= $data['reference_no'] ?? $data['name'] ?? null;
        $description = $text;
        if ($label) {
            $description .= ' ' . $label;
        } elseif ($subjectId !== null && $subjectType !== 'StockMovement') {
            $description .= ' #' . $subjectId;
        }
        if ($request->filled('product_id') && $request->filled('quantity')) {
            $productId = (int) $request->input('product_id');
            $name = Product::withTrashed()->whereKey($productId)->value('name') ?? 'product #' . $productId;
            $description .= ' (' . $name . ' x ' . (int) $request->input('quantity') . ')';
        }
        AuditLogger::record($action, $description, null, $subjectType, $subjectId, [
            'method' => $request->method(),
            'path'   => $request->path(),
            'status' => $response->getStatusCode(),
        ]);
    }
}