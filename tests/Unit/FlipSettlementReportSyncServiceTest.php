<?php

namespace Tests\\Unit;

use App\\Models\\PaymentGateway;
use App\\Services\\FlipSettlementReportSyncService;
use PHPUnit\\Framework\\TestCase;
use ReflectionMethod;

class FlipSettlementReportSyncServiceTest extends TestCase
{
    public function test_sandbox_uses_the_accept_payment_api_base_url(): void
    {
        $service = new FlipSettlementReportSyncService();
        $gateway = new PaymentGateway();

        $method = new ReflectionMethod($service, 'baseUrl');

        $this->assertSame(
            'https://api-sandbox.flip.id/api',
            $method->invoke($service, $gateway, 'sandbox')
        );
    }
}
