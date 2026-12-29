<?php

namespace Tests\Feature;

use App\Http\Controllers\SuperAdmin\AdminController;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminLoginDatabaseConfigTest extends TestCase
{
    public function test_configured_database_shows_login_with_no_authenticated_session(): void
    {
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'synthetic_configured_database']);
        Auth::shouldReceive('check')->once()->andReturn(false);

        $view = (new AdminController)->admin_login();

        $this->assertSame('superAdmin.auth.login', $view->name());
    }

    public function test_unconfigured_database_shows_installation_gate(): void
    {
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => '']);

        $view = (new AdminController)->admin_login();

        $this->assertSame('first_page', $view->name());
    }

    public function test_configured_database_keeps_installer_closed(): void
    {
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'synthetic_configured_database']);

        try {
            (new AdminController)->installer();
            $this->fail('Installer must not be exposed on an installed instance.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }
}
