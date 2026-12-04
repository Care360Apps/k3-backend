<?php

namespace Tests\Feature;

use Tests\TestCase;

class WorkforceReadinessTest extends TestCase
{
    public function test_disabled_configuration_is_reported_without_enabling_workforce(): void
    {
        config([
            'database.default'=>'sqlite',
            'database.connections.sqlite.database'=>':memory:',
            'workforce.enabled'=>false,
            'workforce.local_demo'=>false,
            'workforce.notice_approved'=>false,
            'career.enabled'=>false,
            'career.deletion_policy_approved'=>false,
        ]);
        $this->artisan('workforce:readiness')
            ->expectsOutput('BLOCK Workforce registration enabled')
            ->expectsOutput('BLOCK Approved recruitment notice configuration')
            ->expectsOutput('BLOCK Career workflows enabled')
            ->assertExitCode(1);
        $this->assertFalse(config('workforce.enabled'));
        $this->assertFalse(config('career.enabled'));
    }
}
