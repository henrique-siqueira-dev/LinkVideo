<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MasterSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'linkvideo.master_password' => 'INSECURE-master-test',
            'linkvideo.admin_password' => 'INSECURE-admin-test',
        ]);
    }

    public function test_admin_uses_its_own_password(): void
    {
        $this->seed();

        $admin = User::where('email', 'admin@linkvideo.com')->sole();
        $this->assertTrue($admin->isMaster());
        $this->assertTrue(Hash::check('INSECURE-admin-test', $admin->password));
        $this->assertSame(count(config('linkvideo.masters')) + 1, User::count());
    }

    public function test_seeding_again_keeps_a_changed_password(): void
    {
        $this->seed();
        $admin = User::where('email', 'admin@linkvideo.com')->sole();
        $admin->update(['password' => 'INSECURE-changed']);

        $this->seed();

        $this->assertTrue(Hash::check('INSECURE-changed', $admin->fresh()->password));
    }

    public function test_without_admin_password_only_the_masters_are_created(): void
    {
        config(['linkvideo.admin_password' => null]);

        $this->seed();

        $this->assertSame(count(config('linkvideo.masters')), User::count());
    }
}
