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

    public function test_zoom_and_test_notification_logs_do_not_include_credentials_or_upstream_payloads(): void
    {
        $zoom = file_get_contents(base_path('app/Http/Controllers/Doctor/ZoomOAuthController.php'));
        $this->assertDoesNotMatchRegularExpression('/\b(?:info|report)\(\s*\$[^)]*\)/', $zoom);
        foreach (['Zoom meeting creation failed.', 'Zoom OAuth callback failed.', 'Zoom token refresh failed.', 'Zoom meeting email delivery failed.'] as $message) {
            $this->assertStringContainsString("logger()->warning('{$message}');", $zoom);
        }
        $custom = file_get_contents(base_path('app/Http/Controllers/SuperAdmin/CustomController.php'));
        $start = strpos($custom, 'public function sendTestNotification(');
        $end = strpos($custom, 'protected function getAppointmentRangesForDate(', $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $notification = substr($custom, $start, $end - $start);
        foreach (['App ID: ', 'Rest API Key: ', 'User Auth Key: ', "info('Failed to send push notification."] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $notification);
        }
        $this->assertStringContainsString("logger()->warning('Test push notification failed.');", $notification);
    }
}
