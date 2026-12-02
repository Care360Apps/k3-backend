<?php

namespace Tests\Unit;

use Tests\TestCase;

class WebsiteMutationRouteTest extends TestCase
{
    public function test_sensitive_website_mutations_are_post_only(): void
    {
        foreach (['addBookmark/{doctor_id}', 'delete_account'] as $uri) {
            $routes = collect(app('router')->getRoutes()->getRoutes())
                ->filter(fn ($route) => $route->uri() === $uri);
            $this->assertNotEmpty($routes, $uri);
            foreach ($routes as $route) {
                $this->assertContains('POST', $route->methods(), $uri);
                $this->assertNotContains('GET', $route->methods(), $uri);
                $this->assertNotContains('HEAD', $route->methods(), $uri);
                $this->assertContains('web', $route->gatherMiddleware(), $uri);
            }
        }
    }
}
