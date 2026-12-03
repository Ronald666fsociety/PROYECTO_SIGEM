<?php

namespace App\Models;

use Database\Factories\AsistenciaMensualFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsistenciaMensual extends Model
{
    /** @use HasFactory<AsistenciaMensualFactory> */
    use HasFactory;

    protected $table = 'asistencias_mensuales';

    protected $fillable = ['iglesia_id', 'anio', 'mes', 'total_asistencias', 'numero_reuniones', 'registrado_por', 'fecha_registro', 'fuente_datos', 'es_sintetico'];

    protected function casts(): array
    {
        return ['fecha_registro' => 'date', 'es_sintetico' => 'boolean', 'total_asistencias' => 'integer', 'numero_reuniones' => 'integer'];
    }

    public function iglesia(): BelongsTo
    {
        return $this->belongsTo(Iglesia::class);
    }

    public function registrador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function scopeVisiblesPara(Builder $query, User $user): Builder
    {
        if ($user->hasAccesoDistrito()) {
            return $query;
        }
        if ($user->isLocal() && $user->iglesia_id) {
            return $query->where('iglesia_id', $user->iglesia_id);
        }
        if ($user->isCircuito() && $user->circuito_id) {
            return $query->whereHas('iglesia', fn (Builder $churches) => $churches->where('circuito_id', $user->circuito_id));
        }

        return $query->whereRaw('1 = 0');
    }
}
