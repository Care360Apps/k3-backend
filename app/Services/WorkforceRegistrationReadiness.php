<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Read-only registration availability, not production approval. */
final class WorkforceRegistrationReadiness
{
    public static function open(Request $request): bool
    {
        if (!config('workforce.enabled',false) || !RecruitmentNotice::details($request)) return false;
        try {
            foreach (['workforce_accounts','workforce_sessions','workforce_candidates','workforce_employers','workforce_verification_events'] as $table) {
                if (!Schema::hasTable($table)) return false;
            }
            return Schema::hasColumns('workforce_accounts',['recruitment_notice_version','recruitment_notice_accepted_at']);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
