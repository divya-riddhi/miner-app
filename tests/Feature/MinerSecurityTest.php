<?php

namespace Tests\Feature;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MinerSecurityTest extends TestCase
{
    use RefreshDatabase;

    // Harmless marker instead of a real web shell, so antivirus doesn't quarantine this file
    private const PHP_PAYLOAD = '<?php echo "PAYLOAD_RAN"; ?>';

    private function minerFor(User $user, string $pool = 'stratum+tcp://pool.example.com:3333'): Miner
    {
        return $user->miners()->create([
            'name' => 'Rig 1',
            'ip_address' => '192.168.1.50',
            'pool_url' => $pool,
            'worker_name' => 'rig1',
        ]);
    }

    public function test_user_cannot_change_another_users_miner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $miner = $this->minerFor($owner);

        $this->actingAs($attacker)
            ->patch(route('miners.pool', $miner), ['pool_url' => 'stratum+tcp://evil.example.com:3333'])
            ->assertForbidden();

        $this->assertSame('stratum+tcp://pool.example.com:3333', $miner->fresh()->pool_url);
        $this->assertDatabaseCount('pool_change_logs', 0);
    }

    public function test_owner_can_change_pool_and_change_is_audited(): void
    {
        $owner = User::factory()->create();
        $miner = $this->minerFor($owner);

        $this->actingAs($owner)
            ->patch(route('miners.pool', $miner), ['pool_url' => 'stratum+ssl://pool2.example.com:4444'])
            ->assertRedirect();

        $this->assertSame('stratum+ssl://pool2.example.com:4444', $miner->fresh()->pool_url);
        $this->assertDatabaseHas('pool_change_logs', [
            'user_id' => $owner->id,
            'miner_id' => $miner->id,
            'old_pool_url' => 'stratum+tcp://pool.example.com:3333',
            'new_pool_url' => 'stratum+ssl://pool2.example.com:4444',
            'ip_address' => '127.0.0.1',
        ]);
    }

    public function test_invalid_pool_urls_are_rejected(): void
    {
        $owner = User::factory()->create();
        $miner = $this->minerFor($owner);

        foreach (['http://pool.example.com:3333', 'stratum+udp://pool.example.com:3333', 'stratum+tcp://pool.example.com', 'stratum+tcp://pool.example.com:3333/<script>','javascript:alert(1)'] as $bad) {
            $this->actingAs($owner)
                ->patch(route('miners.pool', $miner), ['pool_url' => $bad])
                ->assertSessionHasErrors('pool_url');
        }

        $this->assertDatabaseCount('pool_change_logs', 0);
    }

    public function test_pool_update_is_rate_limited(): void
    {
        $owner = User::factory()->create();
        $miner = $this->minerFor($owner);

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($owner)
                ->patch(route('miners.pool', $miner), ['pool_url' => "stratum+tcp://pool{$i}.example.com:3333"])
                ->assertRedirect();
        }

        $this->actingAs($owner)
            ->patch(route('miners.pool', $miner), ['pool_url' => 'stratum+tcp://pool6.example.com:3333'])
            ->assertStatus(429);
    }

    public function test_php_file_renamed_to_jpg_is_rejected(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $fake = UploadedFile::fake()->createWithContent('shell.jpg', self::PHP_PAYLOAD);

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => $fake])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_php_hidden_inside_a_real_image_is_neutralised(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        // A real, valid JPEG with PHP appended (polyglot): it passes the content checks
        $real = UploadedFile::fake()->image('photo.jpg', 100, 100);
        $polyglot = UploadedFile::fake()->createWithContent(
            'photo.jpg',
            file_get_contents($real->getRealPath()).self::PHP_PAYLOAD
        );

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => $polyglot])
            ->assertSessionHasNoErrors();

        $path = $user->fresh()->avatar_path;

        $this->assertMatchesRegularExpression('#^avatars/[0-9a-f-]{36}\.jpg$#', $path); // random name, never the client's
        Storage::disk('local')->assertExists($path);
        $this->assertStringNotContainsString('PAYLOAD_RAN', Storage::disk('local')->get($path)); // re-encoding stripped it
    }
}
