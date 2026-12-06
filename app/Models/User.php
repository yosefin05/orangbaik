<?php

namespace App\Models;

use App\Support\IndonesianPhoneNumber;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    public function berita()
    {
        return $this->hasMany(Berita::class);
    }
    public function testimoni()
    {
        return $this->hasMany(Testimoni::class);
    }
    public function campaignUpdates()
    {
        return $this->hasMany(Campaign_Update::class);
    }
    public function campaignFundraisers()
    {
        return $this->hasMany(Campaign_Fundraiser::class);
    }
    public function penggalangDana()
    {
        return $this->hasOne(Penggalang_Dana::class);
    }
    public function donasi()
    {
        return $this->hasMany(Donasi::class);
    }

    public function setNomorAttribute($value): void
    {
        $this->attributes['nomor'] = IndonesianPhoneNumber::toLocal($value);
    }

    /**
     * Cek apakah user adalah admin.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function hasVerifiedEmail()
    {
        return !is_null($this->email_verified_at);
    }

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'nomor',
        'foto_profil',
        'jenis_kelamin',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
