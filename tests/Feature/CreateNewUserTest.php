<?php

namespace Tests\Feature;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use OGame\Actions\Fortify\CreateNewUser;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Services\InitialUserDataService;
use Tests\IsolatedAccountTestCase;

/**
 * Creating a player while others register at the same moment.
 */
class CreateNewUserTest extends IsolatedAccountTestCase
{
    /**
     * Let another registration take the generated username the first $times times.
     */
    private function takeUsername(int $times, int &$attempts): void
    {
        $taken = User::query()->findOrFail($this->currentUserId)->username;
        User::creating(static function (User $user) use ($taken, $times, &$attempts): void {
            if (++$attempts <= $times) {
                $user->username = $taken;
            }
        });
    }

    public function testTakenUsernameIsReplacedByAnother(): void
    {
        $attempts = 0;
        $this->takeUsername(2, $attempts);
        $email = Str::random(12) . '@example.com';

        $user = resolve(CreateNewUser::class)->createPlayer($email, Hash::make('password'));

        $this->assertSame(3, $attempts);
        $this->assertSame([$user->id], User::query()->where('email', $email)->pluck('id')->all());
        $this->assertTrue(Planet::query()->where('user_id', $user->id)->exists());
    }

    public function testTakenEmailIsNotTriedAgain(): void
    {
        $attempts = 0;
        $this->takeUsername(0, $attempts);
        $email = User::query()->findOrFail($this->currentUserId)->email;

        try {
            resolve(CreateNewUser::class)->createPlayer($email, Hash::make('password'));
            $this->fail('A second player has the same email.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertSame('users_email_unique', $e->index);
        }
        $this->assertSame(1, $attempts);
    }

    /**
     * The user exists by then: another try could only fail on its email and would hide the real error.
     */
    public function testFailureAfterTheUserWasMadeIsNotTriedAgain(): void
    {
        $attempts = 0;
        $this->takeUsername(0, $attempts);
        $existing = User::query()->findOrFail($this->currentUserId)->username;
        $this->app->bind(InitialUserDataService::class, static fn () => new class ($existing) extends InitialUserDataService {
            public function __construct(private string $existing)
            {
            }

            public function createFor(User $user): void
            {
                $user->forceFill(['username' => $this->existing])->save();
            }
        });

        try {
            resolve(CreateNewUser::class)->createPlayer(Str::random(12) . '@example.com', Hash::make('password'));
            $this->fail('The username is taken.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertSame('users_username_unique', $e->index);
        }
        $this->assertSame(1, $attempts);
    }
}
