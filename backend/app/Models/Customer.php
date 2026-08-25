<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Customer extends Model
{
    use HasFactory;

    /**
     * Valid values for original_priority / effective priority.
     */
    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_PRIORITY = 'priority';
    public const PRIORITY_EMERGENCY = 'emergency';

    public const PRIORITIES = [
        self::PRIORITY_NORMAL,
        self::PRIORITY_PRIORITY,
        self::PRIORITY_EMERGENCY,
    ];

    /**
     * Valid values for status.
     */
    public const STATUS_WAITING = 'waiting';
    public const STATUS_BEING_SERVED = 'being_served';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_WAITING,
        self::STATUS_BEING_SERVED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'name',
        'service_required',
        'arrival_at',
        'original_priority',
        'status',
    ];

    protected $casts = [
        'arrival_at' => 'datetime',
    ];

    /**
     * Only customers currently Waiting are eligible for the queue.
     */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_WAITING);
    }

    /**
     * Only customers currently Being Served.
     */
    public function scopeBeingServed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_BEING_SERVED);
    }
}
