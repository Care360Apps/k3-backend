<?php

namespace App\Console\Commands;

use App\Services\RecruitmentNotice;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

final class WorkforceReadiness extends Command
{
    protected $signature = 'workforce:readiness';
    protected $description = 'Read-only Workforce activation configuration and schema checks; not production approval';

    public function handle(): int
    {
        $checks = [
            'Workforce registration enabled' => (bool) config('workforce.enabled'),
            'Local demo disabled' => !config('workforce.local_demo'),
            'Approved recruitment notice configuration' => false,
            'Career workflows enabled' => (bool) config('career.enabled'),
            'Reviewed deletion policy configured' => (bool) config('career.deletion_policy_approved'),
            'Application key configured' => trim((string) config('app.key')) !== '',
        ];
        // A synthetic non-loopback request cannot accidentally satisfy the local demo gate.
        $notice = RecruitmentNotice::details(Request::create('https://care360apps.com/', 'GET', [], [], [], ['REMOTE_ADDR'=>'192.0.2.1']));
        $checks['Approved recruitment notice configuration'] = !empty($notice['url']);
        $tables = [
            'workforce_accounts','workforce_sessions','workforce_candidates','workforce_employers',
            'workforce_verification_events','workforce_invitations','workforce_messages','workforce_reports',
            'career_password_resets','career_privacy_requests','career_portfolios','career_documents',
            'career_recruiters','career_jobs','career_applications','career_interviews',
            'career_notifications','career_workflow_events','training_courses','training_enrollments',
            'training_organization_requests',
        ];
        try {
            foreach ($tables as $table) {
                $checks['Schema: '.$table] = Schema::hasTable($table);
            }
            $checks['Versioned recruitment consent schema'] = $checks['Schema: workforce_accounts']
                && Schema::hasColumns('workforce_accounts', ['recruitment_notice_version','recruitment_notice_accepted_at']);
        } catch (\Throwable $error) {
            $checks['Database schema inspection completed'] = false;
        }
        foreach ($checks as $label => $passed) {
            $this->line(($passed ? 'PASS ' : 'BLOCK ').$label);
        }
        $this->warn('Manual evidence required: notice content and public HTTPS availability; matching signed mobile configuration; reviewer access and privacy policy; backups, migrations, synthetic end-to-end tests, document security and operational sign-off.');
        $this->line('No records, configuration, flags, or credentials changed or displayed.');
        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
