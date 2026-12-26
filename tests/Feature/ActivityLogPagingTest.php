<?php

use App\Models\ActivityLog;
use App\Models\User;

/* Settings, Activity log: 25 entries a page with Back and Next, a type filter, and the date filter kept on every page. */

function hubActivityRows(User $user, int $count, string $action = 'updated', ?string $at = null): void
{
    foreach (range(1, $count) as $i) {
        ActivityLog::create(['user_id' => $user->id, 'action' => $action, 'model' => 'User', 'model_id' => $user->id, 'description' => "Entry {$action} {$i}"])
            ->forceFill(['created_at' => $at ? now()->parse($at) : now()->subMinutes($i)])->save();
    }
}

it('shows 25 entries a page with Back and Next', function () {
    $user = User::factory()->create();
    hubActivityRows($user, 30);
    $this->actingAs($user);

    $first = $this->get(route('settings'))->assertOk();
    expect($first->viewData('activityLogs'))->toHaveCount(25);
    expect($first->getContent())->toContain('rel="next"')->not->toContain('rel="prev"')->toContain('activity_page=2');

    $second = $this->get(route('settings', ['activity_page' => 2]));
    expect($second->viewData('activityLogs'))->toHaveCount(5);
    expect($second->getContent())->toContain('rel="prev"')->not->toContain('rel="next"');
});

it('filters by type, offers only the types the log holds, and keeps the filters in the page links', function () {
    $user = User::factory()->create();
    hubActivityRows($user, 30, 'updated', '2026-12-20 10:00:00');
    hubActivityRows($user, 3, 'created', '2026-12-20 11:00:00');
    $this->actingAs($user);

    $response = $this->get(route('settings', ['activity_type' => 'updated', 'activity_from' => '2026-12-19', 'activity_to' => '2026-12-21']));
    expect($response->viewData('activityTypes'))->toBe(['created', 'updated'])
        ->and($response->viewData('activityLogs')->pluck('action')->unique()->all())->toBe(['updated']);
    $html = $response->getContent();
    expect($html)->toMatch('/<option value="updated" selected>/')->not->toContain('<option value="suspended"');
    preg_match('/href="([^"]*activity_page=2[^"]*)"/', $html, $m);
    expect(html_entity_decode($m[1]))->toContain('activity_type=updated')->toContain('activity_from=2026-12-19')->toContain('activity_to=2026-12-21')->toEndWith('#activity');

    expect($this->get(route('settings', ['activity_type' => 'created']))->viewData('activityLogs'))->toHaveCount(3);
    expect($this->get(route('settings', ['activity_type' => 'nonsense']))->viewData('activityLogs'))->toHaveCount(25);
});

it('has the paging words in every language', function () {
    foreach (['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $lang) {
        $d = json_decode(file_get_contents(base_path("lang/{$lang}.json")), true);
        foreach (['Type', 'All', 'Back', 'Next', 'Page :page', 'Activity log pages', '25 actions a page, newest first. Pick a type or dates to narrow the list.'] as $key) {
            expect($d[$key] ?? '')->not->toBe('', "{$lang}: {$key}");
        }
    }
});
