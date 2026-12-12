<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * PostgreSQL triggers cannot see Laravel's authenticated user, so we hand the
 * actor and reason over as transaction-local settings (spec 4.8 / gotcha 11).
 * The order and dispute audit triggers read app.current_user_id and app.status_reason.
 */
final class AuditContext
{
    public static function set(?User $actor, ?string $reason = null): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('AuditContext::set() must run inside a database transaction.');
        }

        DB::select(
            "select set_config('app.current_user_id', ?, true), set_config('app.status_reason', ?, true)",
            [$actor ? (string) $actor->id : '', $reason ?? '']
        );
    }
}
