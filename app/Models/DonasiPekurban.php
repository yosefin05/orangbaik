<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DonasiPekurban extends Model
{
    protected $table = 'donasi_pekurban';

    protected $fillable = [
        'donasi_id',
        'urutan',
        'nama_pekurban',
    ];

    protected $casts = [
        'urutan' => 'integer',
    ];

    public function donasi()
    {
        return $this->belongsTo(Donasi::class);
    }
}
