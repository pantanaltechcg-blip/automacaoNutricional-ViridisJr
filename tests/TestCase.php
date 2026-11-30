<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected bool $authenticateByDefault = true;

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->authenticateByDefault && Schema::hasTable('users') && Schema::hasColumn('users', 'role')) {
            $user = User::query()->firstOrCreate(
                ['email' => 'suite-admin@rotulonutri.local'],
                [
                    'name' => 'Suite Admin',
                    'password' => Hash::make('suite-secret-password'),
                    'role' => User::ROLE_ADMIN,
                    'is_active' => true,
                ],
            );

            $this->actingAs($user);
        }
    }
}
