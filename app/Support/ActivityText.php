<?php

namespace App\Support;

/**
 * An activity row in the reader's language. The table keeps one English sentence (Imperium and the export read it too);
 * here the known ones are recognised and written in the language of the page. An unknown one, from another app on the same
 * table or from an old version, stays as it is.
 */
final class ActivityText
{
    private const SENTENCES = [
        '/^Changed profile photo$/' => 'Changed profile photo',
        '/^Created password$/' => 'Created password',
        '/^Changed password$/' => 'Changed password',
        '/^Ended all API keys with the password change: (?<count>\d+)$/' => 'Ended all API keys with the password change: :count',
        '/^Made announcement (?<id>\d+): (?<title>.*)$/su' => 'Made announcement :id: :title',
        '/^Changed announcement (?<id>\d+): (?<title>.*)$/su' => 'Changed announcement :id: :title',
        '/^Deleted announcement (?<id>\d+): (?<title>.*)$/su' => 'Deleted announcement :id: :title',
        '/^Added the app again: (?<app>[a-z0-9-]+)$/' => 'Added the app again: :app',
        '/^Added the app (?<app>[a-z0-9-]+)$/' => 'Added the app :app',
        '/^Made a new secret for the app (?<app>[a-z0-9-]+)$/' => 'Made a new secret for the app :app',
        '/^Switched the app (?<app>[a-z0-9-]+) (?<status>[a-z]+)$/' => 'Set the app :app to ":status"',
        '/^Suspended by (?<email>\S+)$/u' => 'Suspended by :email',
        '/^Reinstated by (?<email>\S+)$/u' => 'Reinstated by :email',
        '/^Gave the role (?<role>[a-z]+) to account (?<id>\d+)$/' => 'Gave the role :role to account :id',
        '/^Took the role (?<role>[a-z]+) from account (?<id>\d+)$/' => 'Took the role :role from account :id',
        '/^Deleted account (?<id>\d+)$/' => 'Deleted account :id',
    ];

    public static function of(?string $description): string
    {
        $text = (string) $description;
        if (preg_match('/^Updated profile: (.*)$/su', $text, $m) === 1) {
            return __('Updated profile: :changes', ['changes' => self::changes($m[1])]);
        }
        foreach (self::SENTENCES as $pattern => $sentence) {
            if (preg_match($pattern, $text, $m) === 1) {
                return __($sentence, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY));
            }
        }

        return $text;
    }

    /** "name: A → B, username: @a → @b", as ProfileController writes it. */
    private static function changes(string $list): string
    {
        $list = preg_replace_callback('/(^|, )email: asked to change (\S+) → (\S+), not confirmed yet/u',
            fn ($m) => $m[1].__('Email').': '.__(':from → :to, not confirmed yet', ['from' => $m[2], 'to' => $m[3]]), $list) ?? $list;

        return preg_replace_callback('/(^|, )(name|email|username): /u',
            fn ($m) => $m[1].['name' => __('Name'), 'email' => __('Email'), 'username' => __('Username')][$m[2]].': ', $list) ?? $list;
    }
}
