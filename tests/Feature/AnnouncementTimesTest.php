<?php

use App\Models\Announcement;
use App\Models\User;
use Hop\Ui\Format;
use Illuminate\Support\Carbon;

test('the times of an announcement are the owner\'s own, and the form says which', function () {
    Carbon::setTestNow('2026-12-28 12:00:00');
    $owner = User::factory()->owner()->create(['timezone' => 'Asia/Jakarta']);
    $this->withoutVite()->actingAs($owner)->withSession(['2fa_verified' => true]);
    $this->post('/admin/announcements', ['title' => 'Maintenance', 'body' => 'x', 'level' => 'info', 'published_at' => '2026-12-29T09:00', 'expires_at' => '2026-12-30T18:30'])->assertSessionHasNoErrors();
    $made = Announcement::firstOrFail();
    expect($made->published_at->toIso8601String())->toBe('2026-12-29T02:00:00+00:00')->and($made->expires_at->toIso8601String())->toBe('2026-12-30T11:30:00+00:00');
    $this->get('/admin/announcements')->assertOk()->assertSee('Asia/Jakarta')->assertSee(Format::date($made->published_at->copy()->setTimezone('Asia/Jakarta'), true));
});

test('an end can be set together with Publish now and on a draft, and an end in the past is refused', function () {
    Carbon::setTestNow('2026-12-28 12:00:00');
    $this->actingAs(User::factory()->owner()->create(['timezone' => 'UTC']))->withSession(['2fa_verified' => true]);
    $base = ['title' => 'A', 'body' => 'x', 'level' => 'info'];
    $this->post('/admin/announcements', $base + ['publish_now' => '1', 'expires_at' => '2026-12-29T09:00'])->assertSessionHasNoErrors();
    $this->post('/admin/announcements', $base + ['expires_at' => '2026-12-29T09:00'])->assertSessionHasNoErrors();
    expect(Announcement::count())->toBe(2)->and(Announcement::live()->count())->toBe(1);
    $this->post('/admin/announcements', $base + ['publish_now' => '1', 'expires_at' => '2026-12-28T09:00'])->assertSessionHasErrors('expires_at');
    $this->post('/admin/announcements', $base + ['published_at' => '2026-12-30T09:00', 'expires_at' => '2026-12-29T09:00'])->assertSessionHasErrors('expires_at');
    expect(Announcement::count())->toBe(2);
});
