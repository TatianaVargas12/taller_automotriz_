<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Modelo OrderStatusHistory (Bitácora inmutable de transiciones de estado).
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $user_id
 * @property string|null $previous_status
 * @property string $new_status
 * @property string|null $reason
 * @property Carbon $created_at
 */
class OrderStatusHistory extends Model
{
    use HasFactory;

    protected $table = 'order_status_history';

    // Inmutable: no cuenta con updated_at
    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'user_id',
        'changed_by',
        'previous_status',
        'from_status',
        'new_status',
        'to_status',
        'reason',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (OrderStatusHistory $history) {
            if ($history->user_id && ! $history->changed_by) {
                $history->changed_by = $history->user_id;
            } elseif ($history->changed_by && ! $history->user_id) {
                $history->user_id = $history->changed_by;
            }

            if ($history->previous_status && ! $history->from_status) {
                $history->from_status = is_object($history->previous_status) ? $history->previous_status->value : (string) $history->previous_status;
            } elseif ($history->from_status && ! $history->previous_status) {
                $history->previous_status = $history->from_status;
            }

            if ($history->new_status && ! $history->to_status) {
                $history->to_status = is_object($history->new_status) ? $history->new_status->value : (string) $history->new_status;
            } elseif ($history->to_status && ! $history->new_status) {
                $history->new_status = $history->to_status;
            }

            if (! $history->created_at) {
                $history->created_at = now();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'previous_status' => OrderStatus::class,
            'new_status' => OrderStatus::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * Orden sobre la cual ocurrió la transición.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    /**
     * Usuario que autorizó o ejecutó la transición.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
