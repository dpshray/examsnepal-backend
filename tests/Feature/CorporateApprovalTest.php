<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CorporateApprovalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'corp_approval_testing',
            'database.connections.corp_approval_testing' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'cache.default' => 'array',
        ]);
        DB::purge('corp_approval_testing');
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin'],
            ['id' => 5, 'name' => 'corporate'],
        ]);

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username')->unique();
            $t->string('slug')->nullable()->unique();
            $t->string('fullname');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('org')->nullable();
            $t->string('image')->nullable();
            $t->string('banner_image')->nullable();
            $t->string('location')->nullable();
            $t->string('password');
            $t->unsignedBigInteger('role_id');
            $t->boolean('is_disabled')->default(false);
            $t->timestamp('disabled_at')->nullable();
            $t->boolean('is_approved')->default(true);
            $t->timestamp('approved_at')->nullable();
            $t->string('created_date')->nullable();
            $t->rememberToken();
        });

        Schema::create('institute_students', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institute_id');
        });

        Schema::create('institute_reviews', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institute_id');
            $t->boolean('is_published')->default(true);
            $t->unsignedTinyInteger('rating')->default(5);
        });

        Schema::create('classes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('institute_id');
            $t->string('name');
            $t->softDeletes();
        });

        Schema::create('class_students', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('class_id');
            $t->unsignedBigInteger('institute_student_id');
        });

        Schema::create('corporate_exams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('corporate_id');
            $t->boolean('is_published')->default(false);
        });

        Schema::create('exams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
        });

        RateLimiter::clear('127.0.0.1');
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'username' => 'himalaya_prep',
            'fullname' => 'Himalaya Prep Institute',
            'email' => 'info@himalayaprep.edu.np',
            'phone' => '+977 9800000001',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
            'website' => '',
            'form_duration_ms' => 5000,
        ], $overrides);
    }

    private function makeAdmin(): User
    {
        $admin = new User([
            'username' => 'admin_user',
            'fullname' => 'Site Admin',
            'email' => 'admin@examsnepal.com',
            'password' => Hash::make('AdminPass123'),
            'role_id' => 1,
        ]);
        $admin->forceFill(['is_approved' => true, 'is_disabled' => false])->save();

        return $admin;
    }

    public function test_new_corporate_signup_starts_pending_blocked_from_login_and_hidden_publicly(): void
    {
        $res = $this->postJson('/api/corporate/register', $this->validPayload());
        $res->assertOk()->assertJsonPath('status', true);

        $user = User::where('email', 'info@himalayaprep.edu.np')->firstOrFail();
        $this->assertFalse($user->is_approved);
        $this->assertSame('+977 9800000001', $user->phone);

        // Pending account cannot log in.
        $this->postJson('/api/corporate/login', [
            'email' => 'info@himalayaprep.edu.np',
            'password' => 'StrongPass123',
        ])->assertStatus(403);

        // Hidden from public /api/institutes directory.
        $this->getJson('/api/institutes')
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        // Hidden from direct public profile URL.
        $this->getJson("/api/institute/{$user->slug}", ['X-App-Client' => 'first-party'])
            ->assertNotFound();
    }

    public function test_bots_are_rejected_by_honeypot_timing_url_name_and_per_ip_rate_limit(): void
    {
        // Filled honeypot.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->postJson('/api/corporate/register', $this->validPayload([
                'website' => 'https://spam.example',
            ]))->assertStatus(422);

        // Too-fast form duration.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.11'])
            ->postJson('/api/corporate/register', $this->validPayload([
                'form_duration_ms' => 500,
            ]))->assertStatus(422);

        // Missing form duration (direct script POST).
        $noDuration = $this->validPayload();
        unset($noDuration['form_duration_ms']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.12'])
            ->postJson('/api/corporate/register', $noDuration)->assertStatus(422);

        // URL inside fullname.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.13'])
            ->postJson('/api/corporate/register', $this->validPayload([
                'fullname' => 'Buy cheap pills https://spam.example',
            ]))->assertStatus(422);

        // Per-IP rate limit blocks rotating-email bots (2 per minute limit).
        $ip = '203.0.113.42';
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/corporate/register', $this->validPayload([
                'username' => 'bot_one',
                'email' => 'bot1@example.com',
            ]))->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/corporate/register', $this->validPayload([
                'username' => 'bot_two',
                'email' => 'bot2@example.com',
            ]))->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/corporate/register', $this->validPayload([
                'username' => 'bot_three',
                'email' => 'bot3@example.com',
            ]))->assertStatus(429);
    }

    public function test_admin_can_approve_and_bulk_delete_corporate_accounts(): void
    {
        $admin = $this->makeAdmin();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/api/corporate/register', $this->validPayload([
                'username' => 'real_academy',
                'fullname' => 'Real Academy',
                'email' => 'real@academy.edu.np',
            ]))->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->postJson('/api/corporate/register', $this->validPayload([
                'username' => 'spam_bot_1',
                'fullname' => 'Spam Bot One',
                'email' => 'spam1@example.com',
            ]))->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.3'])
            ->postJson('/api/corporate/register', $this->validPayload([
                'username' => 'spam_bot_2',
                'fullname' => 'Spam Bot Two',
                'email' => 'spam2@example.com',
            ]))->assertOk();

        $real = User::where('username', 'real_academy')->firstOrFail();
        $spam1 = User::where('username', 'spam_bot_1')->firstOrFail();
        $spam2 = User::where('username', 'spam_bot_2')->firstOrFail();

        // Pending filter lists all 3.
        $this->actingAs($admin, 'users')
            ->getJson('/api/admin/institutes?status=pending')
            ->assertOk()
            ->assertJsonCount(3, 'data.data');

        // Approve the legitimate institute.
        $this->actingAs($admin, 'users')
            ->postJson("/api/admin/institutes/{$real->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.is_approved', true);

        // Now it appears publicly and can log in.
        $this->getJson('/api/institutes')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.username', 'real_academy');

        // Bulk delete the two spam accounts (admin ID included to ensure non-corporate users are never deleted).
        $this->actingAs($admin, 'users')
            ->postJson('/api/admin/institutes/bulk-delete', [
                'ids' => [$spam1->id, $spam2->id, $admin->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted', 2);

        $this->assertDatabaseMissing('users', ['id' => $spam1->id]);
        $this->assertDatabaseMissing('users', ['id' => $spam2->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
