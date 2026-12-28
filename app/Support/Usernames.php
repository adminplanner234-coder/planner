<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The username an account starts with: the name, then the area.
 * Same rules as suggestUsername() in public/assets/js/core/data.js.
 */
class Usernames
{
    /**
     * Maria Clara + NC Tubigon -> mariaclarancTubigon. If that's taken, a number is added at the end.
     *
     * @param  array<int, string>  $taken
     */
    public static function suggest(string $name, string $area = '', array $taken = []): string
    {
        $person = mb_strtolower(implode('', self::words($name)));
        if ($person === '') {
            return '';
        }
        $place = implode('', array_map(
            fn (string $word) => preg_match('/^[A-Z0-9]{2,}$/', $word) ? strtolower($word) : ucfirst($word),
            self::words($area),
        ));
        $used = array_map(mb_strtolower(...), $taken);
        $username = $person.$place;
        for ($n = 2; in_array(mb_strtolower($username), $used, true); $n++) {
            $username = $person.$place.$n;
        }

        return $username;
    }

    /**
     * @return array<int, string>
     */
    private static function words(string $text): array
    {
        return preg_split('/[^A-Za-z0-9]+/', Str::ascii($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
