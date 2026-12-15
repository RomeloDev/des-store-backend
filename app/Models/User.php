<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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

    public function panelPermissions(): array
    {
        $staff = ['orders.view', 'orders.update', 'inventory.manage', 'inquiries.view', 'inquiries.update'];
        $cms = ['cms.slides.view', 'cms.slides.edit', 'cms.slides.publish'];

        return match ($this->role) {
            'admin' => [...$staff, ...$cms, 'users.manage'],
            'staff' => $staff,
            'content_creator' => $cms,
            default => [],
        };
    }
}
