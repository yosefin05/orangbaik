<?php

namespace Tests\Unit;

use Illuminate\Support\Str;
use Tests\TestCase;

class SessionConfigurationTest extends TestCase
{
    public function test_default_session_cookie_is_scoped_to_the_application_host(): void
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        $this->assertNotEmpty($host);
        $this->assertSame(
            Str::slug((string) config('app.name')) . '-' . Str::slug($host) . '-session',
            config('session.cookie')
        );
    }

    public function test_default_session_lifetime_is_a_normal_workday(): void
    {
        $this->assertSame(720, config('session.lifetime'));
    }
}
