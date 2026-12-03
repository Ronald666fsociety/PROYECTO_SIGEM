<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLES_DISTRITALES = ['admin', 'distrito'];

    protected $fillable = [
        'name', 'email', 'password', 'rol',
        'iglesia_id', 'circuito_id', 'telefono', 'estado',
    ];

    protected $hidden = [
        'password', 'remember_token', 'mobile_token_hash', 'mobile_token_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mobile_token_expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty(['password', 'estado', 'rol', 'iglesia_id', 'circuito_id'])) {
                $user->mobile_token_hash = null;
                $user->mobile_token_expires_at = null;
            }
        });
    }

    public function puedeRegistrarIglesia(Iglesia $iglesia): bool
    {
        return $this->estado === 'activo' && $iglesia->estado === 'activo' && ($this->hasAccesoDistrito()
            || ($this->isLocal() && (int) $this->iglesia_id === (int) $iglesia->id));
    }

    public function puedeValidarConteos(): bool
    {
        return $this->estado === 'activo' && $this->hasAccesoDistrito();
    }

    public function puedePublicarCirculares(): bool
    {
        return $this->estado === 'activo' && $this->hasAccesoDistrito();
    }

    public function filtrarIglesias(Builder $query): Builder
    {
        if ($this->hasAccesoDistrito()) {
            return $query;
        }
        if ($this->isCircuito() && $this->circuito_id) {
            return $query->where('circuito_id', $this->circuito_id);
        }
        if ($this->isLocal() && $this->iglesia_id) {
            return $query->whereKey($this->iglesia_id);
        }

        return $query->whereRaw('1 = 0');
    }

    public function iglesia(): BelongsTo
    {
        return $this->belongsTo(Iglesia::class);
    }

    public function circuito(): BelongsTo
    {
        return $this->belongsTo(Circuito::class);
    }

    public function comunicacionesEnviadas(): HasMany
    {
        return $this->hasMany(Comunicacion::class, 'remitente_id');
    }

    public function isAdmin(): bool
    {
        return $this->rol === 'admin';
    }

    public function isDistrito(): bool
    {
        return $this->rol === 'distrito';
    }

    public function isCircuito(): bool
    {
        return $this->rol === 'circuito';
    }

    public function isLocal(): bool
    {
        return $this->rol === 'local';
    }

    public function hasAccesoDistrito(): bool
    {
        return in_array($this->rol, self::ROLES_DISTRITALES, true);
    }

    public function puedeGestionarIglesia(Iglesia $iglesia): bool
    {
        if ($this->hasAccesoDistrito()) {
            return true;
        }

        if ($this->isCircuito()) {
            return (int) $this->circuito_id === (int) $iglesia->circuito_id;
        }

        return $this->isLocal() && (int) $this->iglesia_id === (int) $iglesia->id;
    }

    public function puedeGestionarCircuito(Circuito $circuito): bool
    {
        return $this->hasAccesoDistrito()
            || ($this->isCircuito() && (int) $this->circuito_id === (int) $circuito->id);
    }

    public function getRolDisplayAttribute(): string
    {
        return match ($this->rol) {
            'admin' => 'Administrador',
            'distrito' => 'Coordinador distrital',
            'circuito' => 'Pastor distrital · consulta de circuito',
            'local' => 'Pastor local',
            default => 'Sin Rol',
        };
    }
}
