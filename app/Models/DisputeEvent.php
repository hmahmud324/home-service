<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Written by a database trigger; append-only. */
class DisputeEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<Dispute, $this> */
    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_admin_id');
    }

    /** @return BelongsTo<User, $this> */
    public function previousAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_assigned_admin_id');
    }

    /** @return BelongsTo<User, $this> */
    public function newAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_assigned_admin_id');
    }
}
