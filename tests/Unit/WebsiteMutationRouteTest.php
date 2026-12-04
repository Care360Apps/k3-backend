<?php

namespace Tests\Unit;

use Tests\TestCase;

class WebsiteMutationRouteTest extends TestCase
{
    public function test_sensitive_website_mutations_are_post_only(): void
    {
        foreach (['addBookmark/{doctor_id}', 'delete_account', 'logout_all_doctors', 'logout_all_patients', 'login-as-doctor/{id}', 'login-as-patient/{id}', 'logout-user/{id}', 'course/restore/{id}', 'address_delete/{address_id}', 'remove_single_item/{id}', 'spatie-cache-clear', 'clear-cache', 'delete_appointment/{delete_id}', 'acceptAppointment/{appointment_id}', 'cancelAppointment/{appointment_id}', 'completeAppointment/{appointment_id}', 'addCart', 'withdrawal_requests/{id}/approve'] as $uri) {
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
