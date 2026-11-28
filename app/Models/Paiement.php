<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Paiement extends Model
{
    use HasFactory;
    protected $guarded = [];

    protected $casts = [
        'statut' => 'integer',
        'annule_at' => 'datetime',
    ];

    /**
     * Paiements actifs (non annulés). Les anciens enregistrements sans statut
     * sont considérés comme actifs.
     */
    public function scopeActifs($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('paiements.statut')->orWhere('paiements.statut', '<>', 2);
        });
    }

    public function estAnnule(): bool
    {
        return (int) $this->statut === 2;
    }

    // 🔗 Relations
    public function dossier()
    {
        return $this->belongsTo(Dossier::class, 'id_dossier');
    }

    public function caisseOuverture()
    {
        return $this->belongsTo(CaisseOuverture::class, 'caisse_ouverture_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Ventilation du paiement (source de vérité pour Sage X3).
     */
    public function lignes()
    {
        return $this->hasMany(PaiementLigne::class, 'paiement_id');
    }
}
