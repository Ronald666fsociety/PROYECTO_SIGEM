<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Comunicacion extends Model
{
    use HasFactory;

    protected $table = 'comunicaciones';

    protected $fillable = [
        'remitente_id', 'tipo', 'nivel', 'iglesia_id', 'circuito_id', 'titulo',
        'contenido', 'imagen_evidencia', 'prioridad', 'estado', 'fecha_envio',
    ];

    protected $appends = [
        'tiene_imagen',
        'imagen_url',
    ];

    protected $casts = [
        'fecha_envio' => 'datetime',
    ];

    public function getTieneImagenAttribute(): bool
    {
        return filled($this->imagen_evidencia);
    }

    public function getImagenUrlAttribute(): ?string
    {
        if (! $this->imagen_evidencia) {
            return null;
        }

        return route('comunicaciones.archivo', $this);
    }

    public function imagenUrlApi(): ?string
    {
        return $this->tiene_imagen
            ? route('api.v1.circulares.archivo', $this, absolute: false)
            : null;
    }

    public function scopeVisiblesPara(Builder $query, User $user): Builder
    {
        $query->where('tipo', 'circular')->where('estado', 'enviada');
        if ($user->hasAccesoDistrito()) {
            return $query;
        }
        $circuitoId = $user->isLocal() ? $user->iglesia()->value('circuito_id') : $user->circuito_id;

        return $query->whereHas('destinatarios', fn (Builder $q) => $q->where('destinatario_id', $user->id))
            ->where(function (Builder $scope) use ($user, $circuitoId): void {
                $scope->where('nivel', 'distrito')
                    ->orWhere(function (Builder $circuit) use ($circuitoId): void {
                        $circuit->where('nivel', 'circuito')->where('circuito_id', $circuitoId);
                    })
                    ->orWhere(function (Builder $church) use ($user): void {
                        $church->where('nivel', 'iglesia')
                            ->whereHas('iglesia', fn (Builder $q) => $user->filtrarIglesias($q));
                    });
            });
    }

    public function remitente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'remitente_id');
    }

    public function destinatarios(): HasMany
    {
        return $this->hasMany(ComunicacionDestinatario::class);
    }

    public function registrarLectura(User $user): void
    {
        $this->destinatarios()
            ->where('destinatario_id', $user->id)
            ->where('leido', false)
            ->update(['leido' => true, 'fecha_lectura' => now()]);
    }

    public function iglesia(): BelongsTo
    {
        return $this->belongsTo(Iglesia::class);
    }

    public function circuito(): BelongsTo
    {
        return $this->belongsTo(Circuito::class);
    }
}
