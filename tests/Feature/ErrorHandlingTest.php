<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorHandlingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/status/{status}', function (string $status) {
            abort((int) $status);
        });
        Route::get('/_test/internal-error', function () {
            throw new \RuntimeException('Sensitive database detail and server path');
        });
        Route::get('/_test/authentication-error', function () {
            throw new \Illuminate\Auth\AuthenticationException();
        });
        Route::get('/_test/authorization-error', function () {
            throw new \Illuminate\Auth\Access\AuthorizationException();
        });
        Route::get('/_test/token-mismatch', function () {
            throw new \Illuminate\Session\TokenMismatchException();
        });
        Route::post('/_test/validation-error', function (Request $request) {
            $request->validate(['name' => 'required']);

            return response()->noContent();
        });
    }

    public function test_html_errors_use_indonesian_messages_and_keep_their_status_codes(): void
    {
        $messages = [
            400 => 'Permintaan tidak dapat diproses.',
            401 => 'Silakan masuk ke akunmu',
            403 => 'Kamu tidak memiliki izin',
            404 => 'Data atau halaman yang kamu cari tidak ditemukan.',
            419 => 'Sesi Anda Telah Berakhir',
            422 => 'Data yang dikirim belum sesuai.',
            429 => 'Terlalu banyak permintaan.',
            503 => 'Layanan sedang tidak tersedia.',
        ];

        foreach ($messages as $status => $message) {
            $this->get("/_test/status/{$status}")
                ->assertStatus($status)
                ->assertSee($message);
        }

        $this->get('/_test/token-mismatch')
            ->assertStatus(419)
            ->assertSee('Sesi Anda Telah Berakhir');
    }

    public function test_json_errors_use_safe_indonesian_messages_and_keep_their_status_codes(): void
    {
        $this->getJson('/_test/status/503')
            ->assertStatus(503)
            ->assertExactJson([
                'message' => 'Layanan sedang tidak tersedia. Silakan coba kembali beberapa saat lagi.',
            ]);

        $this->getJson('/_test/authentication-error')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Silakan masuk ke akunmu untuk melanjutkan.']);

        $this->getJson('/_test/authorization-error')
            ->assertForbidden()
            ->assertExactJson(['message' => 'Kamu tidak memiliki izin untuk mengakses halaman ini.']);

        $this->getJson('/_test/token-mismatch')
            ->assertStatus(419)
            ->assertExactJson(['message' => 'Sesi Anda telah berakhir. Silakan muat ulang halaman.']);
    }

    public function test_unexpected_errors_never_expose_technical_details(): void
    {
        config(['app.debug' => true]);

        $this->get('/_test/internal-error')
            ->assertInternalServerError()
            ->assertSee('Maaf, permintaanmu belum dapat diproses.')
            ->assertDontSee('Sensitive database detail')
            ->assertDontSee('server path');
    }

    public function test_json_validation_errors_remain_field_specific_and_indonesian(): void
    {
        app()->setLocale('id');

        $this->postJson('/_test/validation-error', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name')
            ->assertJsonPath('errors.name.0', 'Nama wajib diisi.');
    }
}
