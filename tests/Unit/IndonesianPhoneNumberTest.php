<?php

namespace Tests\Unit;

use App\Models\Donasi;
use App\Models\Penggalang_Dana;
use App\Models\User;
use App\Support\IndonesianPhoneNumber;
use PHPUnit\Framework\TestCase;

class IndonesianPhoneNumberTest extends TestCase
{
    public function test_indonesian_mobile_formats_are_normalized_to_local_08_format(): void
    {
        foreach ([
            '081234567890' => '081234567890',
            '81234567890' => '081234567890',
            '6281234567890' => '081234567890',
            '+62 812-3456-7890' => '081234567890',
            '0062 812 3456 7890' => '081234567890',
        ] as $input => $expected) {
            $this->assertSame($expected, IndonesianPhoneNumber::toLocal($input));
        }
    }

    public function test_invalid_and_non_mobile_values_are_preserved_without_data_loss(): void
    {
        $this->assertNull(IndonesianPhoneNumber::toLocal(null));
        $this->assertSame('021123456', IndonesianPhoneNumber::toLocal('021123456'));
        $this->assertSame('not a phone', IndonesianPhoneNumber::toLocal('not a phone'));
    }

    public function test_international_whatsapp_format_remains_compatible(): void
    {
        $this->assertSame('6281234567890', IndonesianPhoneNumber::toInternational('081234567890'));
        $this->assertSame('6281234567890', IndonesianPhoneNumber::toInternational('+62 812-3456-7890'));
        $this->assertNull(IndonesianPhoneNumber::toInternational('021123456'));
    }

    public function test_phone_model_mutators_store_local_format(): void
    {
        $user = new User(['nomor' => '+62 812-3456-7890']);
        $donasi = new Donasi(['no_hp' => '6281234567890']);
        $penggalang = new Penggalang_Dana(['no_telepon' => '81234567890']);

        $this->assertSame('081234567890', $user->getAttributes()['nomor']);
        $this->assertSame('081234567890', $donasi->getAttributes()['no_hp']);
        $this->assertSame('081234567890', $penggalang->getAttributes()['no_telepon']);
        $this->assertSame('081234567890', $penggalang->no_telepon_lokal);
    }
}
