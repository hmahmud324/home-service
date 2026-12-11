<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A business-rule failure with a message that is safe to show to the user.
 * Thrown inside DB::transaction() so the whole operation rolls back.
 */
class BookingException extends RuntimeException
{
    /** Expected user-facing failures are not application errors; keep them out of the log. */
    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        return back()->withInput()->withErrors(['order' => $this->getMessage()]);
    }
}
