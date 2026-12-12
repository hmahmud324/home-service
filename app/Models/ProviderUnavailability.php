<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A provider's own calendar block (DECISIONS.md #20). Applies to new assignments only:
 * existing orders keep their provider and can still be completed.
 */
class ProviderUnavailability extends Model
{
    use SoftDeletes;

    protected $table = 'provider_unavailability';

    // provider_id is set by trusted code (the provider's own controller), never from request input.
    protected $fillable = ['unavailable_on', 'time_slot_id', 'reason'];

    protected function casts(): array
    {
        return ['unavailable_on' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Provider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /** @return BelongsTo<TimeSlot, $this> */
    public function timeSlot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class);
    }

    public function isWholeDay(): bool
    {
        return $this->time_slot_id === null;
    }
}
