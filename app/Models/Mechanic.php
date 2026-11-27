<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Modelo Mechanic (Personal técnico del taller).
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $first_name
 * @property string $last_name
 * @property string $document_number
 * @property string $phone
 * @property string|null $email
 * @property string|null $specialty
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Mechanic extends Model
{
    use HasFactory;

    protected $table = 'mechanics';

    protected $fillable = [
        'user_id',
        'document_type',
        'name',
        'first_name',
        'last_name',
        'document_number',
        'phone',
        'email',
        'specialty',
        'status',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Mechanic $mechanic) {
            if ($mechanic->name && (! $mechanic->first_name || ! $mechanic->last_name)) {
                $parts = explode(' ', trim((string) $mechanic->name), 2);
                $mechanic->first_name = $mechanic->first_name ?: ($parts[0] ?? '');
                $mechanic->last_name = $mechanic->last_name ?: ($parts[1] ?? $parts[0] ?? '');
            } elseif (($mechanic->first_name || $mechanic->last_name) && ! $mechanic->name) {
                $mechanic->name = trim("{$mechanic->first_name} {$mechanic->last_name}");
            }

            if ($mechanic->is_active !== null) {
                $mechanic->status = $mechanic->is_active ? 'Activo' : 'Inactivo';
            } elseif ($mechanic->status !== null) {
                $mechanic->is_active = in_array(strtolower((string) $mechanic->status), ['active', 'activo'], true);
            }
        });
    }

    /**
     * Nombre completo formateado del mecánico.
     */
    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /**
     * Vínculo opcional 1:1 con cuenta de usuario.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Órdenes de servicio en las que participa el mecánico (N:M).
     */
    public function orders(): BelongsToMany
    {
        return $this->belongsToMany(Order::class, 'order_mechanic')
            ->withPivot('assigned_at', 'notes')
            ->withTimestamps();
    }

    /**
     * Registros individuales en tabla pivote order_mechanic.
     */
    public function orderMechanics(): HasMany
    {
        return $this->hasMany(OrderMechanic::class, 'mechanic_id');
    }

    /**
     * Scope para consultar solo mecánicos disponibles/activos.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
