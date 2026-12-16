<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Designated DTR printers.
 *
 * A user whose tdh_user.user_priv level (syscode hris) is "Printer" views and
 * prints the DTRs of everyone in their own section. A "Schedule" level user does
 * the same for the sections assigned to them in hris.schedule_user_sections
 * (their view/print scope comes from the schedule role in DTRController).
 * Once a section has at least one of either, its regular employees can no
 * longer print their own DTR - admins,
 * their section/division head, schedule managers of the section and the
 * printers themselves are exempt.
 */
class DtrPrintAssignmentService
{
    public const PRINTER_LEVEL = 'printer';
    public const SCHEDULE_LEVEL = 'schedule';

    public function __construct(private PermissionService $permissions) {}

    /** Sections this user prints DTRs for: their own section when their level is Printer. */
    public function printSectionIds(int $userId): array
    {
        if ($this->permissions->getUserLevel($userId) !== self::PRINTER_LEVEL) {
            return [];
        }

        $sectionId = (int) DB::table('tdh_user.users')->where('id', $userId)->value('section');

        return $sectionId > 0 ? [$sectionId] : [];
    }

    /** The print sections as {id, description, division} rows for filter dropdowns. */
    public function printSectionOptions(int $userId): array
    {
        $sectionIds = $this->printSectionIds($userId);
        if (empty($sectionIds)) {
            return [];
        }

        return DB::table('tdh_user.section as s')
            ->leftJoin('tdh_user.division as d', 'd.id', '=', 's.division')
            ->whereIn('s.id', $sectionIds)
            ->orderBy('s.description')
            ->get(['s.id', 's.description', 'd.description as division'])
            ->all();
    }

    public function isSelfPrintBlocked(int $userId): bool
    {
        $user = DB::table('tdh_user.users')->where('id', $userId)->first(['section', 'division']);
        $sectionId = (int) ($user->section ?? 0);
        if ($sectionId <= 0) {
            return false;
        }

        $printerIds = $this->printersInSection($sectionId)->pluck('id')->map(fn($id) => (int) $id)->all();
        if (empty($printerIds) || in_array($userId, $printerIds, true)) {
            return false;
        }

        if ($this->permissions->getUserLevel($userId) === 'admin') {
            return false;
        }

        $isSectionHead = DB::table('tdh_user.section')->where('id', $sectionId)->where('head', $userId)->exists();
        $isDivisionHead = DB::table('tdh_user.division')->where('id', (int) $user->division)->where('head', $userId)->exists();
        $managesSchedule = DB::table('hris.schedule_user_sections')
            ->where('user_id', $userId)->where('section_id', $sectionId)->exists();

        return !($isSectionHead || $isDivisionHead || $managesSchedule);
    }

    /** Display names of the Printer/Schedule users who print for the given user's section. */
    public function printerNamesForUser(int $userId): array
    {
        $sectionId = (int) DB::table('tdh_user.users')->where('id', $userId)->value('section');
        if ($sectionId <= 0) {
            return [];
        }

        return $this->printersInSection($sectionId)
            ->map(fn($u) => trim($u->fname . ' ' . $u->lname))
            ->all();
    }

    /** Printer-level users of the section plus Schedule-level users assigned to it. */
    private function printersInSection(int $sectionId)
    {
        return DB::table('tdh_user.users as u')
            ->join('tdh_user.user_priv as up', 'up.user_id', '=', 'u.id')
            ->where('up.syscode', 'hris')
            ->where(function ($query) use ($sectionId) {
                $query->where(function ($printer) use ($sectionId) {
                    $printer->whereRaw('LOWER(up.level) = ?', [self::PRINTER_LEVEL])
                        ->where('u.section', $sectionId);
                })->orWhere(function ($schedule) use ($sectionId) {
                    $schedule->whereRaw('LOWER(up.level) = ?', [self::SCHEDULE_LEVEL])
                        ->whereExists(function ($assigned) use ($sectionId) {
                            $assigned->selectRaw('1')
                                ->from('hris.schedule_user_sections as sus')
                                ->whereColumn('sus.user_id', 'u.id')
                                ->where('sus.section_id', $sectionId);
                        });
                });
            })
            ->orderBy('u.lname')
            ->get(['u.id', 'u.fname', 'u.lname']);
    }
}
