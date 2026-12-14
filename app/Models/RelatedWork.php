<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RelatedWork extends Model
{
    use HasFactory;

    protected $connection = 'mysql';
    protected $table = 'related_work';

    public $timestamps = false;

    /**
     * Related work for an application, most recent first: by end date
     * ("Present" = newest), then start date. Duration is stored as
     * "Month D, YYYY - Month D, YYYY|Present".
     */
    public static function recentFirst($workId)
    {
        $parse = function ($duration) {
            $parts = array_map('trim', explode(' - ', (string) $duration, 2));
            $from = strtotime($parts[0] ?? '') ?: 0;
            $toRaw = $parts[1] ?? '';
            $to = strcasecmp($toRaw, 'Present') === 0 ? PHP_INT_MAX : (strtotime($toRaw) ?: $from);
            return [$to, $from];
        };

        return static::where('work_id', $workId)->orderBy('id')->get()
            ->sort(function ($a, $b) use ($parse) {
                return $parse($b->duration) <=> $parse($a->duration);
            })
            ->values();
    }
}
