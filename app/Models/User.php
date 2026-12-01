<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $primaryKey = 'user_id';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['password_hash', 'api_token_hash'];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'password_hash' => 'hashed',
        ];
    }

    /** ERD menyimpan hash kata sandi di kolom password_hash, bukan kolom bawaan Laravel. */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /** ERD tidak punya kolom remember-token, jadi fitur "ingat saya" tidak disediakan. */
    public function getRememberTokenName(): string
    {
        return '';
    }

    public function patient(): HasOne
    {
        return $this->hasOne(Patient::class, 'user_id', 'user_id');
    }

    public function staff(): HasOne
    {
        return $this->hasOne(Staff::class, 'user_id', 'user_id');
    }
}
