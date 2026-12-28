<?php

use App\Models\User;
use App\Support\Avatar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
 * A photo over the limit gets one clear message, both when PHP dropped the upload
 * (over upload_max_filesize) and when it arrived but is over the avatar limit.
 */
test('a photo PHP refused for its size is reported as too large', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $path = tempnam(sys_get_temp_dir(), 'av');
    file_put_contents($path, 'x');
    $file = new UploadedFile($path, 'huge.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

    $this->actingAs($user)->withSession(['2fa_verified' => true])->from('/settings')
        ->post('/profile/avatar', ['avatar' => $file])
        ->assertRedirect('/settings')
        ->assertSessionHasErrors(['avatar' => __('That photo is too large. Use one up to :max.', ['max' => Avatar::maxLabel()])]);
});

test('a photo over the avatar limit is reported as too large', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $file = UploadedFile::fake()->image('big.jpg', 100, 100)->size(Avatar::maxKb() + 100);

    $this->actingAs($user)->withSession(['2fa_verified' => true])->from('/settings')
        ->post('/profile/avatar', ['avatar' => $file])
        ->assertSessionHasErrors(['avatar' => __('That photo is too large. Use one up to :max.', ['max' => Avatar::maxLabel()])]);
    expect($user->fresh()->avatar_path)->toBeNull();
});
