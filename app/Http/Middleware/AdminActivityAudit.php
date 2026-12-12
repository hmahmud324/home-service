<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\AdminActivityLog;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use App\Support\AuditContext;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AdminActivityAudit
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $actor = $request->user();
        $route = $request->route();

        if (! $actor instanceof User || ! $actor->isAdmin() || ! $actor->is_active || $route === null) {
            return $next($request);
        }

        $action = $route->getName() ?? $route->uri();
        $subject = $this->resolveSubject($route->parameters());
        $details = $this->safeDetails($action, $subject, $request);
        $response = $next($request);
        $subject ??= collect($route->parameters())
            ->first(fn (mixed $parameter) => $parameter instanceof Model);

        DB::transaction(function () use ($actor, $action, $subject, $request, $response, $details) {
            AuditContext::set($actor, "Admin action request: {$action}");
            AdminActivityLog::forceCreate([
                'actor_admin_id' => $actor->id,
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'details' => $details ?: null,
                'method' => $request->method(),
                'response_status' => $response->getStatusCode(),
            ]);
        });

        return $response;
    }

    /** @param array<string, mixed> $parameters */
    private function resolveSubject(array $parameters): ?Model
    {
        foreach ($parameters as $key => $value) {
            if ($value instanceof Model) {
                return $value;
            }

            if (! is_scalar($value)) {
                continue;
            }

            $subjectId = (string) $value;
            $model = match ($key) {
                'user' => ctype_digit($subjectId) ? User::query()->find((int) $subjectId) : null,
                'provider' => ctype_digit($subjectId) ? Provider::query()->find((int) $subjectId) : null,
                'order' => Order::query()->where('order_number', $subjectId)->first(),
                'dispute' => ctype_digit($subjectId) ? Dispute::query()->find((int) $subjectId) : null,
                'coupon' => ctype_digit($subjectId) ? Coupon::query()->find((int) $subjectId) : null,
                'category' => ctype_digit($subjectId) ? Category::query()->find((int) $subjectId) : null,
                'service' => ctype_digit($subjectId) ? Service::query()->find((int) $subjectId) : null,
                'area' => ctype_digit($subjectId) ? ServiceArea::query()->find((int) $subjectId) : null,
                'timeSlot' => ctype_digit($subjectId) ? TimeSlot::query()->find((int) $subjectId) : null,
                default => null,
            };

            if ($model instanceof Model) {
                return $model;
            }
        }

        return null;
    }

    /**
     * Only record explicit, non-sensitive state changes. Never persist raw request bodies.
     *
     * @return array<string, string|bool>
     */
    private function safeDetails(string $action, ?Model $subject, Request $request): array
    {
        if ($action === 'admin.users.update' && $subject instanceof User) {
            $newRole = UserRole::tryFrom((string) $request->input('role'));

            return [
                'old_role' => $subject->role->value,
                'new_role' => $newRole->value ?? '',
                'old_is_active' => $subject->is_active,
                'new_is_active' => $request->boolean('is_active'),
            ];
        }

        if ($action === 'admin.providers.status' && $subject instanceof Provider) {
            return [
                'old_status' => $subject->verification_status->value,
                'new_status' => (string) $request->input('status'),
            ];
        }

        return [];
    }
}
