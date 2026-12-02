<?php

namespace Tests\Unit;

use App\Support\PublicWebsiteSeo;
use Tests\TestCase;

class PublicWebsiteSeoTest extends TestCase
{
    public function test_only_explicit_public_paths_are_listed(): void
    {
        $pages = PublicWebsiteSeo::pages();
        $this->assertContains('/patient', $pages);
        $this->assertContains('/workforce', $pages);
        $this->assertNotContains('/workforce/review', $pages);
        $this->assertNotContains('/user_profile', $pages);
        $this->assertNotContains('/booking', $pages);
        $this->assertNotContains('/reset-password', $pages);
    }

    public function test_configured_origin_rejects_non_https_and_untrusted_hosts(): void
    {
        foreach (['http://care360apps.com','https://care360apps.com.attacker.example','https://care360apps.com/path','https://name@care360apps.com','https://care360apps.com?token=x'] as $url) {
            config(['app.url'=>$url]);
            $this->assertNull(PublicWebsiteSeo::origin());
        }
        config(['app.url'=>'https://care360apps.com']);
        $this->assertSame('https://care360apps.com', PublicWebsiteSeo::origin());
    }

    public function test_testing_environment_does_not_index_public_pages(): void
    {
        config(['app.url'=>'https://care360apps.com']);
        $this->assertNull(PublicWebsiteSeo::metadata(\Illuminate\Http\Request::create('https://care360apps.com/patient')));
    }
}
