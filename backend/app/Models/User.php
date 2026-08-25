<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Not used anywhere in this application - the brief explicitly excludes
 * authentication/user management. Kept only because it is part of
 * Laravel's default skeleton (auth config, password-reset tables) and
 * removing it entirely would require rewriting framework defaults that
 * add no value here.
 */
class User extends Authenticatable
{
    use Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];
}
