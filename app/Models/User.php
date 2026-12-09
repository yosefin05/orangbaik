<?php

namespace App\Models;

use App\Support\IndonesianPhoneNumber;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, MustVerifyEmailTrait;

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

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Keep the project's existing verification status behavior.
     * The Laravel MustVerifyEmail trait supplies the notification and
     * markEmailAsVerified methods used by both verification channels.
     */
    public function hasVerifiedEmail(): bool
    {
        return ! is_null($this->email_verified_at);
    }

    protected $fillable = [
        'name',
        'email',
        'password',
        'nomor',
        'foto_profil',
        'jenis_kelamin',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
