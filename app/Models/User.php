<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $attributes = ['status' => true];
    protected $guard_name = 'web';
    protected $fillable = ['name', 'email', 'phone', 'password', 'gender', 'birth_date', 'avatar', 'default_branch_id'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'status' => 'boolean', 'birth_date' => 'date:Y-m-d', 'email_verified_at' => 'datetime', 'last_login_at' => 'datetime'];
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function managedBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'managed_branch_id');
    }

    public function customerNotifications(): HasMany
    {
        return $this->hasMany(CustomerNotification::class);
    }
}
