<?php

use App\Models\User;
use App\Models\UsernameHistory;
use App\Services\UserDeletion;
use App\Support\Username;
use Illuminate\Support\Facades\Queue;

/*
 * Usernames: held for 90 days after an account is deleted, three changes in 30 days, and only names that were really used are held.
 */

function unUser(string $name, int $daysOld = 100): User
{
    return tap(User::factory()->create(['username' => $name]), fn ($u) => $u->forceFill(['created_at' => now()->subDays($daysOld)])->saveQuietly())->fresh();
}

function unRename(User $user, string $name)
{
    test()->flushSession();

    return test()->actingAs($user->fresh())->withSession(['2fa_verified' => true])->patch('/profile', ['name' => $user->name, 'email' => $user->email, 'username' => $name]);
}

beforeEach(fn () => Queue::fake());

test('the username of a deleted account, and the one it left before, stay held for 90 days without saying whose they were', function () {
    $user = unUser('famous');
    $user->changeUsername('famous-two');
    $user->save();
    $this->travel(5)->days();
    app(UserDeletion::class)->delete($user->fresh());

    expect(UsernameHistory::pluck('user_id')->filter()->all())->toBe([])
        ->and(Username::problem('famous'))->toBe('That username was used recently and is not available yet.')
        ->and(Username::problem('famous-two'))->toBe('That username was used recently and is not available yet.');
    $other = unUser('somebody');
    unRename($other, 'famous-two')->assertSessionHasErrors('username');
    $this->travel(86)->days();
    expect(Username::problem('famous'))->toBeNull()->and(Username::problem('famous-two'))->not->toBeNull();
    $this->travel(5)->days();
    expect(Username::problem('famous-two'))->toBeNull();
    $this->artisan('hop:prune-logs')->assertSuccessful();
    expect(UsernameHistory::count())->toBe(0);
});

test('a name that was used for a day or less is free again at once', function () {
    $user = unUser('longtime');
    unRename($user, 'mistake')->assertSessionHasNoErrors();
    $this->travel(2)->hours();
    unRename($user, 'corrected')->assertSessionHasNoErrors();
    expect(Username::problem('mistake'))->toBeNull()->and(Username::problem('longtime'))->not->toBeNull();

    $young = unUser('oneday', 0);
    app(UserDeletion::class)->delete($young);
    expect(Username::problem('oneday'))->toBeNull();
});

test('three changes in 30 days, then the page says when the next one is possible', function () {
    $user = unUser('name-zero');
    $page = fn () => $this->withoutVite()->actingAs($user->fresh())->withSession(['2fa_verified' => true])->get('/settings');
    $page()->assertSee('You can change it 3 times in 30 days. Changes left: 3.');
    foreach (['name-one', 'name-two', 'name-three'] as $i => $name) {
        $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->getJson('/profile/username-check?u='.$name)
            ->assertJson(['ok' => true, 'message' => '@'.$name.' is available. Saving uses one of your changes; left after that: '.(2 - $i).'.']);
        unRename($user, $name)->assertSessionHasNoErrors();
        $this->travel(1)->hours();
    }
    unRename($user, 'name-four')->assertSessionHasErrors('username');
    expect($user->fresh()->username)->toBe('name-three')->and(Username::changesLeft($user))->toBe(0);
    $page()->assertSee('You changed your username 3 times in the last 30 days.')->assertSee('readonly', false);
    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->getJson('/profile/username-check?u=name-four')->assertJsonPath('ok', false);
    // The rest of the profile can still be saved.
    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->patch('/profile', ['name' => 'Other Name', 'email' => $user->email, 'username' => 'name-three'])->assertSessionHasNoErrors();
    expect($user->fresh()->name)->toBe('Other Name');

    // An admin or a command is not held to it.
    $user = $user->fresh();
    $user->changeUsername('by-admin');
    $user->save();
    expect($user->fresh()->username)->toBe('by-admin');

    $this->travel(31)->days();
    unRename($user, 'name-four')->assertSessionHasNoErrors();
});

test('choosing the first username uses no change', function () {
    $user = User::factory()->create(['username' => null]);
    unRename($user, 'first-name')->assertSessionHasNoErrors();
    expect(Username::changesLeft($user->fresh()))->toBe(3);
});
