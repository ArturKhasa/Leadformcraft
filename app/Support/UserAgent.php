<?php

namespace App\Support;

/**
 * Грубое определение устройства по заголовку User-Agent для аналитики.
 */
final class UserAgent
{
    /**
     * @return array{platform: string, os: string, browser: string}
     */
    public static function parse(?string $userAgent): array
    {
        $userAgent = (string) $userAgent;

        return [
            'platform' => self::platform($userAgent),
            'os' => self::firstMatch($userAgent, [
                'Windows' => '/Windows/i',
                'iOS' => '/iPhone|iPad|iPod/i',
                'Android' => '/Android/i',
                'macOS' => '/Macintosh|Mac OS X/i',
                'Linux' => '/Linux/i',
            ]),
            'browser' => self::firstMatch($userAgent, [
                'Яндекс Браузер' => '/YaBrowser/i',
                'Edge' => '/Edg(e|A|iOS)?\//i',
                'Opera' => '/OPR\/|Opera/i',
                'Samsung Internet' => '/SamsungBrowser/i',
                'Firefox' => '/Firefox|FxiOS/i',
                'Chrome' => '/Chrome|CriOS/i',
                'Safari' => '/Safari/i',
            ]),
        ];
    }

    private static function platform(string $userAgent): string
    {
        if ($userAgent === '') {
            return 'Неизвестно';
        }

        if (preg_match('/iPad|Tablet/i', $userAgent) === 1) {
            return 'Планшет';
        }

        if (preg_match('/Mobi|iPhone|Android/i', $userAgent) === 1) {
            return 'Смартфон';
        }

        return 'Компьютер';
    }

    /**
     * @param  array<string, string>  $patterns
     */
    private static function firstMatch(string $userAgent, array $patterns): string
    {
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $userAgent) === 1) {
                return $name;
            }
        }

        return 'Неизвестно';
    }
}
