<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * email_verified_at と remember_token は使わない（docs/design/data.md DD-07）。
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'password' => 'hashed',
    ];

    /** アバターの文字。表示名の先頭2文字（screens.md 3-2 No.8、SD-15） */
    public function avatarInitials(): string
    {
        return mb_substr($this->name, 0, 2);
    }

    /**
     * アバターの地色のクラス。`users.id` を4で割った余りで決める（SD-15）。
     * 余り1→1番目（クラスなし）、2→2番目、3→3番目、0→4番目。同じ人は、どの画面でも同じ色
     */
    public function avatarClass(): string
    {
        return match ($this->id % 4) {
            2 => 'avatar--b',
            3 => 'avatar--c',
            0 => 'avatar--d',
            default => '',
        };
    }
}
