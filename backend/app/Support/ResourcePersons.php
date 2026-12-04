<?php

namespace App\Support;

/**
 * A training's Resource Persons and the topics each delivers.
 *
 * Stored on training_programs as `resource_persons` (["Name", …], in order)
 * and `topics` ([{name, duration, resource_person}, …]). The older single
 * text field `resource_person_name` ("A; B; C") is kept in sync for the
 * poster, certificate, master list and anything else that prints it.
 */
class ResourcePersons
{
    /** "A; B\nC" → ["A", "B", "C"] (trimmed, blanks and case-insensitive repeats dropped). */
    public static function split(?string $names): array
    {
        $out = [];
        foreach (preg_split('/[;\n]/', (string) $names) as $name) {
            $name = preg_replace('/\s+/', ' ', trim($name));
            if ($name !== '' && ! isset($out[mb_strtolower($name)])) {
                $out[mb_strtolower($name)] = $name;
            }
        }

        return array_values($out);
    }

    public static function join(array $names): ?string
    {
        $joined = implode('; ', array_filter(array_map('trim', $names)));

        return $joined === '' ? null : mb_substr($joined, 0, 255);
    }

    /** Topic text compared loosely: lowercase, no "(1 hr)"/time suffix, letters and digits only. */
    public static function topicKey(?string $topic): string
    {
        $t = mb_strtolower((string) $topic);
        $t = preg_replace('/\([^()]*\)\s*$/u', '', $t);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $t);
    }

    /** The RP name from `$names` matching `$name` case-insensitively, or null. */
    public static function match(array $names, ?string $name): ?string
    {
        foreach ($names as $n) {
            if (mb_strtolower(trim($n)) === mb_strtolower(trim((string) $name))) {
                return $n;
            }
        }

        return null;
    }
}
