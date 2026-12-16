<?php

namespace App\Services;

/**
 * Two-level list used by the Work Experience Sheet. A sub-item is stored as a
 * description with a leading tab. A list with sub-items reads "A. / 1."; a flat
 * list keeps plain bullets. public/js/outline-list.js mirrors these rules.
 */
class OutlineList
{
    const MAX_LENGTH = 255; // description column, including the leading tab

    /** Submitted items ({level, text} or plain strings) to stored descriptions. */
    public static function toDescriptions($items): array
    {
        $descriptions = [];
        foreach (is_array($items) ? $items : [] as $item) {
            $text = trim((string) (is_array($item) ? ($item['text'] ?? '') : $item));
            if ($text === '') {
                continue;
            }
            $is_sub = is_array($item) && (int) ($item['level'] ?? 1) === 2 && $descriptions;
            $descriptions[] = ($is_sub ? "\t" : '') . $text;
        }
        return $descriptions;
    }

    /** 1-based position of the first description that does not fit the column, or null. */
    public static function firstTooLong(array $descriptions): ?int
    {
        foreach (array_values($descriptions) as $i => $description) {
            if (mb_strlen($description) > self::MAX_LENGTH) {
                return $i + 1;
            }
        }
        return null;
    }

    /** Stored descriptions to rows of level, marker and text, ready to display. */
    public static function rows(array $descriptions): array
    {
        $rows = [];
        foreach ($descriptions as $description) {
            $is_sub = $rows && substr($description, 0, 1) === "\t";
            $rows[] = ['level' => $is_sub ? 2 : 1, 'marker' => '•', 'text' => trim($description)];
        }

        if (!in_array(2, array_column($rows, 'level'), true)) {
            return $rows;
        }

        $letter = 'A';
        $number = 0;
        foreach ($rows as &$row) {
            if ($row['level'] === 1) {
                $row['marker'] = $letter++ . '.';
                $number = 0;
            } else {
                $row['marker'] = ++$number . '.';
            }
        }
        unset($row);

        return $rows;
    }
}
