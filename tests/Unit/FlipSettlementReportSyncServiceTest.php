<?php

namespace Tests\Unit;

use App\Models\PaymentGateway;
use App\Services\FlipSettlementReportSyncService;
use PHPUnit\Framework\TestCase;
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
    public function test_flip_xlsx_headers_are_mapped_to_the_correct_amount_fields(): void
    {
        $service = new FlipSettlementReportSyncService();
        $method = new ReflectionMethod($service, 'buildHeaderMap');
        $map = $method->invoke($service, [
            'settlement id', 'tanggal settlement', 'id transaksi', 'judul produk',
            'tanggal transaksi', 'nama pelanggan', 'channel', 'nominal bayar rp',
            'biaya admin rp', 'nominal settled rp', 'tipe settlement', 'issuer',
            'reference id', 'transaction reference no',
        ]);

        $this->assertSame(2, $map['payment_id']);
        $this->assertSame(7, $map['gross_amount']);
        $this->assertSame(8, $map['fee']);
        $this->assertSame(9, $map['net_amount']);
        $this->assertSame(12, $map['reference_id']);
        $this->assertSame(1, $map['settlement_date']);
    }

}
